<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Member Share beginning balances (sub-ledger only, no GL posting) and
 * members_share rebuild from share_transaction.
 *
 * Beginning balance rows in share_transaction:
 *   trans_type = CR, paymethod = ADJUSTMENT, system_comment = BEGINNING BALANCE,
 *   comment = "Beginning Balance as of 12/31/2024 . Deposit on Shares . BB-SH-..."
 *   createdon = as-of date 08:00:00
 * The amount is stored as a deposit: members_share.remainbalance (whole shares are
 * derived with fmod when the deposit reaches the cost of one share).
 */
class Share_bb_model extends CI_Model {

    const GL_ACCOUNT = '30300';
    const DEFAULT_AS_OF = '2024-12-31';

    function __construct() {
        parent::__construct();
        $this->load->helper('share_bb');
        $this->load->helper('sl_comment');
        $this->load->model('share_model');
        $this->load->model('setting_model');
    }

    function pin() {
        $u = current_user();
        return $u ? $u->PIN : 0;
    }

    function user_id() {
        return (int) $this->session->userdata('user_id');
    }

    function tables_ready() {
        return $this->db->table_exists('share_bb_batch') && $this->db->table_exists('share_bb_batch_row');
    }

    function cost_per_share() {
        $s = $this->setting_model->share_setting_info();
        return ($s && isset($s->amount) && floatval($s->amount) > 0) ? floatval($s->amount) : 0;
    }

    // ------------------------------------------------------------------
    // File handling
    // ------------------------------------------------------------------

    /**
     * Read an uploaded file into parsed rows.
     */
    function read_file($path, $original_name) {
        $ext = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
        $sheet = '';
        if ($ext === 'csv' || $ext === 'txt') {
            $grid = share_bb_read_csv_grid($path);
        } elseif ($ext === 'xlsx' || $ext === 'xls') {
            $res = share_bb_read_excel_grid($path);
            if (!$res['ok']) {
                return array('ok' => false, 'error' => $res['error']);
            }
            $grid = $res['grid'];
            $sheet = $res['sheet'];
        } else {
            return array('ok' => false, 'error' => 'Unsupported file type. Upload .xlsx, .xls or .csv.');
        }
        $parsed = share_bb_extract_rows($grid);
        if (!$parsed['ok']) {
            return array('ok' => false, 'error' => $parsed['error']);
        }
        $parsed['sheet'] = $sheet;
        return $parsed;
    }

    // ------------------------------------------------------------------
    // Validation / preview
    // ------------------------------------------------------------------

    function members_by_member_id() {
        $rows = $this->db->query('SELECT PID, member_id, firstname, middlename, lastname, status, member_status FROM members WHERE PIN = ?', array($this->pin()))->result();
        $map = array();
        foreach ($rows as $r) {
            $map[trim((string) $r->member_id)] = $r;
        }
        return $map;
    }

    /**
     * Members that already have a (non-voided) beginning balance row.
     */
    function members_with_bb() {
        $rows = $this->db->query(
            "SELECT DISTINCT member_id FROM share_transaction st
             WHERE st.PIN = ? AND UPPER(st.system_comment) = 'BEGINNING BALANCE'
               AND NOT EXISTS (SELECT 1 FROM share_transaction v WHERE v.PIN = st.PIN AND v.comment LIKE CONCAT('VOID-', st.receipt, '%'))",
            array($this->pin())
        )->result();
        $out = array();
        foreach ($rows as $r) {
            $out[trim((string) $r->member_id)] = true;
        }
        return $out;
    }

    function posted_batch_by_hash($hash) {
        return $this->db->query("SELECT * FROM share_bb_batch WHERE PIN = ? AND file_hash = ? AND status = 'posted' ORDER BY id DESC LIMIT 1", array($this->pin(), $hash))->row();
    }

    /**
     * Validate parsed rows against members.
     *
     * Row status: MATCHED, NAME_REVIEW (id matches, name differs - needs confirm),
     * UNMATCHED, DUPLICATE, INVALID, EXISTS, BLANK_ID.
     */
    function validate_rows($rows, $as_of) {
        $members = $this->members_by_member_id();
        $has_bb = $this->members_with_bb();
        $seen = array();
        $out = array();
        $summary = array(
            'total_rows' => 0, 'matched' => 0, 'name_review' => 0, 'unmatched' => 0, 'duplicate' => 0,
            'invalid' => 0, 'exists' => 0, 'blank_id' => 0,
            'file_total' => 0.0, 'postable_total' => 0.0, 'postable_rows' => 0,
        );
        foreach ($rows as $r) {
            $summary['total_rows']++;
            $mid = trim((string) $r['member_id']);
            $status = 'MATCHED';
            $message = '';
            $pid = null;
            $db_name = '';
            $amount = $r['amount'];

            if ($mid === '') {
                $status = 'BLANK_ID';
                $message = 'No member ID in the ID NUMBER column.';
            } elseif ($amount === FALSE) {
                $status = 'INVALID';
                $message = 'Amount is not a number (' . $r['raw_amount'] . ').';
            } elseif ($amount === NULL) {
                $status = 'INVALID';
                $message = 'Amount is blank.';
            } elseif ($amount < 0) {
                $status = 'INVALID';
                $message = 'Amount is negative.';
            } elseif (!isset($members[$mid])) {
                $status = 'UNMATCHED';
                $message = 'Member ID not found in members.';
            } else {
                $m = $members[$mid];
                $pid = $m->PID; // PID 0 is a valid PID
                $db_name = trim($m->firstname . ' ' . $m->middlename . ' ' . $m->lastname);
                $db_name = preg_replace('/\s+/', ' ', $db_name);
                if (isset($seen[$mid])) {
                    $status = 'DUPLICATE';
                    $message = 'Member ID already appears on row ' . $seen[$mid] . '.';
                } elseif (isset($has_bb[$mid])) {
                    $status = 'EXISTS';
                    $message = 'Member already has a beginning balance.';
                } else {
                    $sim = share_bb_name_similarity($r['sheet_name'], $m->lastname, $m->firstname, $m->middlename);
                    if ($r['sheet_name'] !== '' && $sim < 0.6) {
                        $status = 'NAME_REVIEW';
                        $message = 'Name on the sheet differs from the member record. Confirm to accept.';
                    }
                }
                if (!isset($seen[$mid])) {
                    $seen[$mid] = $r['row_no'];
                }
            }

            if (is_float($amount) || is_int($amount)) {
                $summary['file_total'] += (float) $amount;
            }
            $key = strtolower($status);
            if (isset($summary[$key])) {
                $summary[$key]++;
            }
            if ($status === 'MATCHED' || $status === 'NAME_REVIEW') {
                $summary['postable_rows']++;
                $summary['postable_total'] += (float) $amount;
            }

            $out[] = array(
                'row_no' => $r['row_no'],
                'member_id' => $mid,
                'sheet_name' => $r['sheet_name'],
                'db_name' => $db_name,
                'PID' => $pid,
                'amount' => (is_float($amount) || is_int($amount)) ? round((float) $amount, 2) : null,
                'status' => $status,
                'message' => $message,
            );
        }
        $summary['file_total'] = round($summary['file_total'], 2);
        $summary['postable_total'] = round($summary['postable_total'], 2);
        return array('rows' => $out, 'summary' => $summary);
    }

    // ------------------------------------------------------------------
    // GL reconciliation (read only)
    // ------------------------------------------------------------------

    function gl_balance($account = self::GL_ACCOUNT, $as_of = null) {
        $sql = 'SELECT COALESCE(SUM(credit),0) - COALESCE(SUM(debit),0) AS bal, COUNT(*) AS n FROM general_ledger WHERE account = ? AND PIN = ?';
        $params = array($account, $this->pin());
        if ($as_of) {
            $sql .= ' AND date <= ?';
            $params[] = $as_of;
        }
        $row = $this->db->query($sql, $params)->row();
        return array('balance' => $row ? round((float) $row->bal, 2) : 0.0, 'lines' => $row ? (int) $row->n : 0);
    }

    function bb_subledger_total() {
        $row = $this->db->query(
            "SELECT COUNT(*) AS n, COALESCE(SUM(st.amount),0) AS total FROM share_transaction st
             WHERE st.PIN = ? AND UPPER(st.system_comment) = 'BEGINNING BALANCE' AND st.trans_type = 'CR'
               AND NOT EXISTS (SELECT 1 FROM share_transaction v WHERE v.PIN = st.PIN AND v.comment LIKE CONCAT('VOID-', st.receipt, '%'))",
            array($this->pin())
        )->row();
        return array('rows' => $row ? (int) $row->n : 0, 'total' => $row ? round((float) $row->total, 2) : 0.0);
    }

    // ------------------------------------------------------------------
    // Batches
    // ------------------------------------------------------------------

    function next_batch_no($as_of) {
        $prefix = 'BB-SH-' . date('Y-m-d', strtotime($as_of)) . '-';
        $row = $this->db->query('SELECT COUNT(*) AS n FROM share_bb_batch WHERE PIN = ? AND batch_no LIKE ?', array($this->pin(), $prefix . '%'))->row();
        return $prefix . str_pad(((int) $row->n) + 1, 3, '0', STR_PAD_LEFT);
    }

    function batches() {
        if (!$this->tables_ready()) {
            return array();
        }
        return $this->db->query('SELECT b.*, u.username AS posted_username FROM share_bb_batch b LEFT JOIN users u ON u.id = b.posted_by WHERE b.PIN = ? ORDER BY b.id DESC', array($this->pin()))->result();
    }

    function batch($id) {
        return $this->db->query('SELECT * FROM share_bb_batch WHERE id = ? AND PIN = ?', array((int) $id, $this->pin()))->row();
    }

    function batch_rows($id) {
        return $this->db->query('SELECT * FROM share_bb_batch_row WHERE batch_id = ? ORDER BY row_no', array((int) $id))->result();
    }

    /**
     * Post validated rows as beginning balances, in one DB transaction.
     *
     * @param array $validated output of validate_rows()
     * @param array $confirmed_rows row_no list of NAME_REVIEW rows the user confirmed
     * @return array
     */
    function post_batch($meta, $validated, $confirmed_rows, $as_of) {
        $pin = $this->pin();
        $as_of = date('Y-m-d', strtotime($as_of));
        $cost = $this->cost_per_share();
        if ($cost <= 0) {
            return array('success' => false, 'message' => 'Share settings (cost per share) are not configured.');
        }

        $dup = $this->posted_batch_by_hash($meta['file_hash']);
        if ($dup) {
            return array('success' => false, 'message' => 'This file was already imported as batch ' . $dup->batch_no . ' (posted ' . $dup->posted_at . '). Void that batch first if you need to import it again.');
        }

        $confirmed = array();
        foreach ((array) $confirmed_rows as $rn) {
            $confirmed[(int) $rn] = true;
        }

        $to_post = array();
        $blocked = array();
        foreach ($validated['rows'] as $r) {
            if ($r['status'] === 'MATCHED') {
                $to_post[] = $r;
            } elseif ($r['status'] === 'NAME_REVIEW') {
                if (isset($confirmed[(int) $r['row_no']])) {
                    $to_post[] = $r;
                } else {
                    $blocked[] = $r;
                }
            } elseif (in_array($r['status'], array('UNMATCHED', 'DUPLICATE', 'INVALID', 'BLANK_ID'), true)) {
                $blocked[] = $r;
            }
            // EXISTS rows are skipped (already imported earlier).
        }
        if (!empty($blocked)) {
            return array('success' => false, 'message' => count($blocked) . ' row(s) are not ready to post (unmatched, duplicate, invalid, or name review not confirmed). Fix the file or confirm the rows first.');
        }
        if (empty($to_post)) {
            return array('success' => false, 'message' => 'There are no rows to post.');
        }

        $batch_no = $this->next_batch_no($as_of);
        $now = date('Y-m-d H:i:s');
        $uid = $this->user_id();

        $this->db->trans_begin();

        $total = 0.0;
        foreach ($to_post as $r) {
            $total += (float) $r['amount'];
        }
        $this->db->insert('share_bb_batch', array(
            'batch_no' => $batch_no,
            'as_of_date' => $as_of,
            'file_name' => substr($meta['file_name'], 0, 255),
            'file_hash' => $meta['file_hash'],
            'gl_account' => self::GL_ACCOUNT,
            'row_count' => count($to_post),
            'total_amount' => round($total, 2),
            'status' => 'posted',
            'created_by' => $uid,
            'created_at' => $now,
            'posted_by' => $uid,
            'posted_at' => $now,
            'PIN' => $pin,
        ));
        // Not insert_id(): the activity-log hook inserts its own row afterwards and changes it.
        $row = $this->db->query('SELECT id FROM share_bb_batch WHERE batch_no = ? AND PIN = ? ORDER BY id DESC LIMIT 1', array($batch_no, $pin))->row();
        $batch_id = $row ? (int) $row->id : 0;
        if ($batch_id <= 0) {
            $this->db->trans_rollback();
            return array('success' => false, 'message' => 'Could not create the batch record.');
        }

        $posted = 0;
        $posted_total = 0.0;
        foreach ($to_post as $r) {
            $amount = round((float) $r['amount'], 2);
            list($whole, $whole_amount, $remain) = share_bb_split_amount($amount, $cost);

            // members_share: add the deposit (create the row when missing).
            $ms = $this->db->query('SELECT * FROM members_share WHERE PID = ? AND member_id = ? AND PIN = ? LIMIT 1', array($r['PID'], $r['member_id'], $pin))->row();
            if ($ms) {
                $prev_balance = round(floatval($ms->amount) + floatval($ms->remainbalance), 2);
                $prev_share = (int) $ms->totalshare;
                $combined = round(floatval($ms->remainbalance) + $amount, 2);
                list($add_whole, $add_amount, $new_remain) = share_bb_split_amount($combined, $cost);
                $this->db->query('UPDATE members_share SET amount = amount + ?, totalshare = totalshare + ?, remainbalance = ? WHERE id = ?',
                    array($add_amount, $add_whole, $new_remain, $ms->id));
                $whole = $add_whole;
            } else {
                $prev_balance = 0.0;
                $prev_share = 0;
                $this->db->insert('members_share', array(
                    'PID' => $r['PID'],
                    'member_id' => $r['member_id'],
                    'amount' => $whole_amount,
                    'totalshare' => $whole,
                    'remainbalance' => $remain,
                    'PIN' => $pin,
                ));
            }

            $receipt = $this->share_model->receiptNo();
            $comment = sl_comment_build_share_beginning_balance($as_of, $batch_no);
            $this->db->insert('share_transaction', array(
                'receipt' => $receipt,
                'PID' => $r['PID'],
                'member_id' => $r['member_id'],
                'paymethod' => 'ADJUSTMENT',
                'cheque_num' => '',
                'amount' => $amount,
                'trans_type' => 'CR',
                'comment' => $comment,
                'system_comment' => 'BEGINNING BALANCE',
                'createdon' => $as_of . ' 08:00:00',
                'createdby' => $uid,
                'transfer_from_to_PID' => 0,
                'previous_share' => $prev_share,
                'cost_per_share' => $cost,
                'share_no' => $whole,
                'previous_balance' => $prev_balance,
                'PIN' => $pin,
            ));
            if ($this->db->affected_rows() <= 0) {
                $this->db->trans_rollback();
                return array('success' => false, 'message' => 'Failed to save the beginning balance for ' . $r['member_id'] . '. Nothing was posted.');
            }

            try {
                $ok = $this->db->insert('share_bb_batch_row', array(
                    'batch_id' => $batch_id,
                    'as_of_date' => $as_of,
                    'row_no' => $r['row_no'],
                    'member_id' => $r['member_id'],
                    'PID' => $r['PID'],
                    'sheet_name' => substr($r['sheet_name'], 0, 150),
                    'amount' => $amount,
                    'status' => 'posted',
                    'active' => 1,
                    'receipt' => $receipt,
                    'message' => $r['status'] === 'NAME_REVIEW' ? 'Name difference confirmed by user' : '',
                ));
            } catch (Exception $e) {
                $ok = false;
            }
            if (!$ok || $this->db->_error_number()) {
                $this->db->trans_rollback();
                return array('success' => false, 'message' => 'Member ' . $r['member_id'] . ' already has an active beginning balance for ' . $as_of . '. Nothing was posted.');
            }
            $posted++;
            $posted_total += $amount;
        }

        // Record skipped rows (EXISTS etc.) for audit.
        foreach ($validated['rows'] as $r) {
            if ($r['status'] === 'EXISTS') {
                $this->db->insert('share_bb_batch_row', array(
                    'batch_id' => $batch_id,
                    'as_of_date' => $as_of,
                    'row_no' => $r['row_no'],
                    'member_id' => $r['member_id'],
                    'PID' => $r['PID'],
                    'sheet_name' => substr($r['sheet_name'], 0, 150),
                    'amount' => $r['amount'] === null ? 0 : $r['amount'],
                    'status' => 'skipped',
                    'active' => null,
                    'receipt' => null,
                    'message' => $r['message'],
                ));
            }
        }

        if ($this->db->trans_status() === FALSE) {
            $this->db->trans_rollback();
            return array('success' => false, 'message' => 'Database error while posting. Nothing was posted.');
        }
        $this->db->trans_commit();

        return array(
            'success' => true,
            'batch_id' => $batch_id,
            'batch_no' => $batch_no,
            'posted' => $posted,
            'total' => round($posted_total, 2),
            'message' => 'Batch ' . $batch_no . ' posted: ' . $posted . ' beginning balances totalling ' . number_format($posted_total, 2) . '.',
        );
    }

    /**
     * Later (non-void) share transactions for a member after the BB row.
     */
    function later_transactions($pid, $member_id, $after_id) {
        $rows = $this->db->query('SELECT * FROM share_transaction WHERE PIN = ? AND PID = ? AND member_id = ? AND id > ? ORDER BY id',
            array($this->pin(), $pid, $member_id, (int) $after_id))->result();
        $n = 0;
        foreach ($rows as $row) {
            if ($this->share_model->is_void_entry($row)) {
                continue;
            }
            if (strtoupper(trim($row->system_comment)) === 'BEGINNING BALANCE') {
                continue;
            }
            if ($this->share_model->is_share_transaction_voided($row->receipt)) {
                continue;
            }
            $n++;
        }
        return $n;
    }

    /**
     * Can this batch be voided? Blocked when a member has later share activity
     * that is not part of the loan-release history already present before the import
     * ... see note in controller: later rows are replayed by the rebuild instead.
     */
    function void_batch($batch_id, $reason) {
        $pin = $this->pin();
        $reason = trim((string) $reason);
        if ($reason === '') {
            return array('success' => false, 'message' => 'A reason is required to void a batch.');
        }
        $batch = $this->batch($batch_id);
        if (!$batch) {
            return array('success' => false, 'message' => 'Batch not found.');
        }
        if ($batch->status !== 'posted') {
            return array('success' => false, 'message' => 'Only a posted batch can be voided.');
        }
        $rows = $this->db->query("SELECT * FROM share_bb_batch_row WHERE batch_id = ? AND status = 'posted'", array((int) $batch_id))->result();

        // Block when a member has share activity after the beginning balance was posted.
        $blocked = array();
        foreach ($rows as $br) {
            $tx = $this->db->query('SELECT * FROM share_transaction WHERE receipt = ? AND PIN = ? LIMIT 1', array($br->receipt, $pin))->row();
            if ($tx && $this->later_transactions($tx->PID, $tx->member_id, $tx->id) > 0) {
                $blocked[] = $tx->member_id;
            }
        }
        if (!empty($blocked)) {
            return array('success' => false, 'message' => 'Cannot void this batch: ' . count($blocked) . ' member(s) have later share transactions (' . implode(', ', array_slice($blocked, 0, 10)) . (count($blocked) > 10 ? ', ...' : '') . '). Void those transactions first.');
        }

        $this->db->trans_begin();
        $count = 0;
        foreach ($rows as $br) {
            $tx = $this->db->query('SELECT * FROM share_transaction WHERE receipt = ? AND PIN = ? LIMIT 1', array($br->receipt, $pin))->row();
            if (!$tx) {
                continue;
            }
            if ($this->share_model->is_share_transaction_voided($tx->receipt)) {
                continue;
            }
            // Reversing DR row.
            $receipt = $this->share_model->receiptNo();
            $this->db->insert('share_transaction', array(
                'receipt' => $receipt,
                'PID' => $tx->PID,
                'member_id' => $tx->member_id,
                'paymethod' => $tx->paymethod,
                'cheque_num' => '',
                'amount' => $tx->amount,
                'trans_type' => 'DR',
                'comment' => 'VOID-' . $tx->receipt . ' - Void batch ' . $batch->batch_no . ': ' . substr($reason, 0, 120),
                'system_comment' => 'VOID BEGINNING BALANCE | ORIG_TYPE:CR | ORIG_METHOD:' . $tx->paymethod,
                'createdon' => $tx->createdon,
                'createdby' => $this->user_id(),
                'transfer_from_to_PID' => 0,
                'previous_share' => $tx->previous_share,
                'cost_per_share' => $tx->cost_per_share,
                'share_no' => $tx->share_no,
                'previous_balance' => $tx->amount,
                'PIN' => $pin,
            ));
            $this->db->query("UPDATE share_bb_batch_row SET status = 'voided', active = NULL WHERE id = ?", array($br->id));
            $count++;
        }
        $this->db->query("UPDATE share_bb_batch SET status = 'voided', voided_by = ?, voided_at = ?, void_reason = ? WHERE id = ?",
            array($this->user_id(), date('Y-m-d H:i:s'), substr($reason, 0, 255), (int) $batch_id));

        // Recompute members_share from the remaining ledger rows.
        $rebuild = $this->rebuild(false, true);

        if ($this->db->trans_status() === FALSE) {
            $this->db->trans_rollback();
            return array('success' => false, 'message' => 'Database error while voiding the batch. Nothing was changed.');
        }
        $this->db->trans_commit();
        return array('success' => true, 'message' => 'Batch ' . $batch->batch_no . ' voided (' . $count . ' beginning balances reversed). members_share recalculated: ' . $rebuild['changed'] . ' row(s) updated.');
    }

    // ------------------------------------------------------------------
    // Rebuild members_share from share_transaction
    // ------------------------------------------------------------------

    /**
     * Recompute members_share from share_transaction.
     * Balance = sum(CR) - sum(DR), excluding voided originals and their VOID- rows.
     *
     * @param bool $dry_run only compute the diff
     * @param bool $in_transaction caller already opened a transaction
     */
    function rebuild($dry_run = true, $in_transaction = false) {
        $pin = $this->pin();
        $cost = $this->cost_per_share();
        $result = array('success' => false, 'message' => '', 'cost' => $cost, 'dry_run' => (bool) $dry_run,
            'rows' => array(), 'changed' => 0, 'inserted' => 0, 'unchanged' => 0, 'deleted' => 0,
            'ledger_total' => 0.0, 'current_total' => 0.0, 'new_total' => 0.0, 'tx_count' => 0, 'members' => 0);
        if ($cost <= 0) {
            $result['message'] = 'Share settings (cost per share) are not configured.';
            return $result;
        }

        $txs = $this->db->query('SELECT * FROM share_transaction WHERE PIN = ? ORDER BY id', array($pin))->result();
        $voided = array();
        foreach ($txs as $t) {
            if (strpos((string) $t->comment, 'VOID-') === 0 && preg_match('/^VOID-([^ ]+)/', $t->comment, $m)) {
                $voided[$m[1]] = true;
            }
        }
        $ledger = array();
        foreach ($txs as $t) {
            if (strpos((string) $t->comment, 'VOID-') === 0) {
                continue; // reversing entry
            }
            if (isset($voided[$t->receipt])) {
                continue; // voided original
            }
            $key = $t->PID . '|' . trim($t->member_id);
            if (!isset($ledger[$key])) {
                $ledger[$key] = array('PID' => $t->PID, 'member_id' => trim($t->member_id), 'balance' => 0.0, 'tx' => 0);
            }
            $amt = round((float) $t->amount, 2);
            $ledger[$key]['balance'] += (strtoupper(trim($t->trans_type)) === 'DR') ? -$amt : $amt;
            $ledger[$key]['tx']++;
            $result['tx_count']++;
        }

        $current = array();
        foreach ($this->db->query('SELECT * FROM members_share WHERE PIN = ?', array($pin))->result() as $ms) {
            $current[$ms->PID . '|' . trim($ms->member_id)] = $ms;
            $result['current_total'] += floatval($ms->amount) + floatval($ms->remainbalance);
        }

        $names = array();
        foreach ($this->db->query('SELECT PID, member_id, firstname, lastname FROM members WHERE PIN = ?', array($pin))->result() as $m) {
            $names[trim($m->member_id)] = trim($m->lastname . ', ' . $m->firstname);
        }

        $keys = array_unique(array_merge(array_keys($ledger), array_keys($current)));
        $plan = array();
        foreach ($keys as $key) {
            $bal = isset($ledger[$key]) ? round($ledger[$key]['balance'], 2) : 0.0;
            list($whole, $whole_amount, $remain) = share_bb_split_amount(max($bal, 0), $cost);
            $cur = isset($current[$key]) ? $current[$key] : null;
            $parts = explode('|', $key, 2);
            $pid = isset($ledger[$key]) ? $ledger[$key]['PID'] : $cur->PID;
            $mid = isset($ledger[$key]) ? $ledger[$key]['member_id'] : trim($cur->member_id);

            $cur_amount = $cur ? round(floatval($cur->amount), 2) : null;
            $cur_share = $cur ? (int) $cur->totalshare : null;
            $cur_remain = $cur ? round(floatval($cur->remainbalance), 2) : null;
            $cur_total = $cur ? round($cur_amount + $cur_remain, 2) : null;

            $action = 'unchanged';
            if (!$cur) {
                $action = ($bal > 0.004 || isset($ledger[$key])) ? 'insert' : 'unchanged';
                if ($action === 'insert' && $bal <= 0.004 && (!isset($ledger[$key]) || $ledger[$key]['tx'] == 0)) {
                    $action = 'unchanged';
                }
            } elseif (!isset($ledger[$key]) || ($bal <= 0.004 && $ledger[$key]['tx'] == 0)) {
                $action = 'zero';
            } elseif (abs($cur_amount - $whole_amount) > 0.004 || abs($cur_remain - $remain) > 0.004 || $cur_share !== $whole || abs($cur_total - $bal) > 0.004) {
                $action = 'update';
            }

            $result['ledger_total'] += $bal;
            $result['new_total'] += $bal;
            $result['members']++;
            $row = array(
                'PID' => $pid, 'member_id' => $mid,
                'name' => isset($names[$mid]) ? $names[$mid] : '',
                'tx' => isset($ledger[$key]) ? $ledger[$key]['tx'] : 0,
                'ledger_balance' => $bal,
                'current_amount' => $cur_amount, 'current_share' => $cur_share, 'current_remain' => $cur_remain, 'current_total' => $cur_total,
                'new_amount' => $whole_amount, 'new_share' => $whole, 'new_remain' => $remain,
                'negative' => $bal < -0.004,
                'action' => $action,
                'current_id' => $cur ? $cur->id : null,
            );
            $result['rows'][] = $row;
            if ($action === 'unchanged') {
                $result['unchanged']++;
            }
        }
        usort($result['rows'], function ($a, $b) {
            return strcasecmp($a['name'] . $a['member_id'], $b['name'] . $b['member_id']);
        });
        $result['ledger_total'] = round($result['ledger_total'], 2);
        $result['current_total'] = round($result['current_total'], 2);
        $result['new_total'] = round($result['new_total'], 2);

        if ($dry_run) {
            $changes = 0;
            foreach ($result['rows'] as $r) {
                if ($r['action'] !== 'unchanged') {
                    $changes++;
                }
            }
            $result['changed'] = $changes;
            $result['success'] = true;
            $result['message'] = 'Dry run: ' . $changes . ' member share balance(s) would change.';
            return $result;
        }

        if (!$in_transaction) {
            $this->db->trans_begin();
        }
        foreach ($result['rows'] as $r) {
            if ($r['action'] === 'unchanged') {
                continue;
            }
            if ($r['action'] === 'insert') {
                $this->db->insert('members_share', array(
                    'PID' => $r['PID'], 'member_id' => $r['member_id'],
                    'amount' => $r['new_amount'], 'totalshare' => $r['new_share'], 'remainbalance' => $r['new_remain'],
                    'PIN' => $pin,
                ));
                $result['inserted']++;
            } else {
                $this->db->query('UPDATE members_share SET amount = ?, totalshare = ?, remainbalance = ? WHERE id = ? AND PIN = ?',
                    array($r['new_amount'], $r['new_share'], $r['new_remain'], $r['current_id'], $pin));
                if ($r['action'] === 'zero') {
                    $result['deleted']++;
                }
            }
            $result['changed']++;
        }
        if (!$in_transaction) {
            if ($this->db->trans_status() === FALSE) {
                $this->db->trans_rollback();
                $result['message'] = 'Database error during rebuild. Nothing was changed.';
                return $result;
            }
            $this->db->trans_commit();
        }
        $result['success'] = true;
        $result['message'] = 'Rebuild complete: ' . $result['changed'] . ' member share balance(s) updated (' . $result['inserted'] . ' created).';
        return $result;
    }

    function members_share_totals() {
        $row = $this->db->query('SELECT COUNT(*) AS n, COALESCE(SUM(amount),0) AS amount, COALESCE(SUM(remainbalance),0) AS remain, COALESCE(SUM(totalshare),0) AS shares FROM members_share WHERE PIN = ?', array($this->pin()))->row();
        return array(
            'rows' => (int) $row->n,
            'amount' => round((float) $row->amount, 2),
            'remain' => round((float) $row->remain, 2),
            'shares' => (int) $row->shares,
            'total' => round((float) $row->amount + (float) $row->remain, 2),
        );
    }
}
