<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Member Share Balance report (as-of date).
 *
 * Balances are computed from share_transaction up to the as-of date:
 *   balance = SUM(CR) - SUM(DR)   (voids are DR/CR rows and net out)
 * then split into whole shares and deposit with share_bb_split_amount()
 * (fmod-style, keeps decimals) using share_setting.amount as cost per share.
 *
 * members_share.amount        = whole shares x cost (paid-up share amount)
 * members_share.totalshare    = number of shares
 * members_share.remainbalance = deposit on shares (below one share)
 */
class Share_balance_report_model extends CI_Model {

    function __construct() {
        parent::__construct();
        $this->load->helper('share_bb');
        $this->load->model('setting_model');
    }

    function pin() {
        $u = current_user();
        return $u ? $u->PIN : 0;
    }

    function cost_per_share() {
        $s = $this->setting_model->share_setting_info();
        return ($s && isset($s->amount) && floatval($s->amount) > 0) ? round(floatval($s->amount), 2) : 0;
    }

    function min_shares() {
        $s = $this->setting_model->share_setting_info();
        return ($s && isset($s->min_share)) ? (int) $s->min_share : 0;
    }

    /**
     * Ledger balance per member up to and including $as_of.
     */
    function ledger_as_of($as_of) {
        return $this->db->query(
            "SELECT PID, member_id,
                    SUM(CASE WHEN UPPER(TRIM(trans_type)) = 'DR' THEN -amount ELSE amount END) AS balance,
                    MAX(createdon) AS last_trans,
                    COUNT(*) AS tx_count
             FROM share_transaction
             WHERE PIN = ? AND createdon <= ?
             GROUP BY PID, member_id",
            array($this->pin(), $as_of . ' 23:59:59')
        )->result();
    }

    function members_map() {
        $rows = $this->db->query(
            "SELECT PID, member_id, firstname, middlename, lastname, status, member_status, none_member
             FROM members WHERE PIN = ?",
            array($this->pin())
        )->result();
        $map = array();
        foreach ($rows as $r) {
            $map[$r->PID . '|' . trim($r->member_id)] = $r;
            $map[trim($r->member_id)] = $r;
        }
        return $map;
    }

    /**
     * Full report data.
     *
     * @param string $as_of Y-m-d
     * @param array $opts hide_zero, include_inactive, sort
     */
    function build($as_of, $opts = array()) {
        $cost = $this->cost_per_share();
        $ledger = $this->ledger_as_of($as_of);
        $members = $this->members_map();
        $built = share_balance_asof_rows($ledger, $members, $cost > 0 ? $cost : 0, $opts);

        $below_min = 0;
        $min = $this->min_shares();
        foreach ($built['rows'] as $r) {
            if ($r['shares'] < $min) {
                $below_min++;
            }
        }

        return array(
            'as_of' => $as_of,
            'cost' => $cost,
            'min_shares' => $min,
            'below_min' => $below_min,
            'rows' => $built['rows'],
            'summary' => $built['summary'],
            'gl' => $this->gl_reconciliation($as_of, $built['summary']),
            'crosscheck' => $this->members_share_crosscheck($as_of, $built['summary']),
            'opts' => $opts,
        );
    }

    function gl_balance($account, $as_of) {
        $row = $this->db->query(
            'SELECT COALESCE(SUM(credit),0) - COALESCE(SUM(debit),0) AS bal, COUNT(*) AS n FROM general_ledger WHERE account = ? AND PIN = ? AND date <= ?',
            array($account, $this->pin(), $as_of)
        )->row();
        return array('balance' => $row ? round((float) $row->bal, 2) : 0.0, 'lines' => $row ? (int) $row->n : 0);
    }

    /**
     * GL lines on an account up to the date, grouped by journal and source table.
     */
    function gl_breakdown($account, $as_of) {
        return $this->db->query(
            'SELECT journalID, fromtable, COUNT(*) AS n, ROUND(SUM(credit) - SUM(debit), 2) AS bal
             FROM general_ledger WHERE account = ? AND PIN = ? AND date <= ?
             GROUP BY journalID, fromtable ORDER BY journalID, fromtable',
            array($account, $this->pin(), $as_of)
        )->result();
    }

    function gl_reconciliation($as_of, $summary) {
        $paid = $this->gl_balance('30130', $as_of);
        $dep = $this->gl_balance('30300', $as_of);
        $cbu_account = '';
        $g = $this->db->query('SELECT capital_build_up_account FROM contribution_global WHERE PIN = ? LIMIT 1', array($this->pin()))->row();
        if ($g) {
            $cbu_account = trim((string) $g->capital_build_up_account);
        }
        $breakdown = $this->gl_breakdown('30130', $as_of);
        $cbu_part = 0.0;
        foreach ($breakdown as $b) {
            if ($b->fromtable === 'contribution_settings') {
                $cbu_part += (float) $b->bal;
            }
        }
        return array(
            'paid_up_gl' => $paid,
            'deposit_gl' => $dep,
            'paid_up_diff' => round($paid['balance'] - $summary['paid_up'], 2),
            'deposit_diff' => round($dep['balance'] - $summary['deposit'], 2),
            'combined_gl' => round($paid['balance'] + $dep['balance'], 2),
            'combined_diff' => round($paid['balance'] + $dep['balance'] - $summary['total'], 2),
            'cbu_account' => $cbu_account,
            'cbu_uses_30130' => ($cbu_account === '30130'),
            'cbu_part_30130' => round($cbu_part, 2),
            'breakdown_30130' => $breakdown,
        );
    }

    /**
     * Compare the ledger-based totals with members_share. Only meaningful when
     * the as-of date is today or later (members_share holds the current balance).
     */
    function members_share_crosscheck($as_of, $summary) {
        $row = $this->db->query(
            'SELECT COUNT(*) AS n, COALESCE(SUM(amount),0) AS amount, COALESCE(SUM(remainbalance),0) AS remain, COALESCE(SUM(totalshare),0) AS shares FROM members_share WHERE PIN = ?',
            array($this->pin())
        )->row();
        $latest = $this->db->query('SELECT MAX(createdon) AS d FROM share_transaction WHERE PIN = ?', array($this->pin()))->row();
        $applicable = ($as_of >= date('Y-m-d')) || ($latest && $latest->d && $as_of >= substr($latest->d, 0, 10));

        // members_share includes inactive members and zero rows; compare against the
        // unfiltered ledger so the check is independent of the report filters.
        $ledger = $this->ledger_as_of($as_of);
        $ledger_total = 0.0;
        foreach ($ledger as $l) {
            $ledger_total += round((float) $l->balance, 2);
        }
        $ms_total = round((float) $row->amount + (float) $row->remain, 2);
        return array(
            'applicable' => $applicable,
            'rows' => (int) $row->n,
            'amount' => round((float) $row->amount, 2),
            'remain' => round((float) $row->remain, 2),
            'shares' => (int) $row->shares,
            'total' => $ms_total,
            'ledger_total' => round($ledger_total, 2),
            'diff' => round($ledger_total - $ms_total, 2),
            'matches' => abs($ledger_total - $ms_total) < 0.005,
        );
    }
}
