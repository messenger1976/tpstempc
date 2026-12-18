<?php

/*
 * To change this license header, choose License Headers in Project Properties.
 * To change this template file, choose Tools | Templates
 * and open the template in the editor.
 */

/**
 * Description of loan_model
 *
 * @author miltone
 */
class Loan_Model extends CI_Model {

    //put your code here

    function __construct() {
        parent::__construct();
    }

    function is_loan_product_exist($product_id) {
        $this->db->where('PIN', current_user()->PIN);
        $this->db->where('id', $product_id);
        $come = $this->db->get('loan_product')->row();
        if ($come) {
            return TRUE;
        }
        return FALSE;
    }

    function is_loan_exist($loan_id) {
        $this->db->where('PIN', current_user()->PIN);
        $this->db->where('LID', $loan_id);
        $come = $this->db->get('loan_contract')->row();
        if ($come) {
            return TRUE;
        }
        return FALSE;
    }

    function get_declaration($loanid) {
        $this->db->where('PIN', current_user()->PIN);
        $this->db->where('LID', $loanid);
        $come = $this->db->get('loan_contract_declaration')->row();
        if ($come) {
            return $come;
        } else {
            $new = new stdClass();
            $new->declaration = '--------';
            return $new;
        }
    }

    function get_supporting_doc($loanid) {
        $this->db->where('PIN', current_user()->PIN);
        $this->db->where('LID', $loanid);
        return $this->db->get('loan_contract_supportdoc')->result();
    }

    function loan_declaration($data) {
        $pin = current_user()->PIN;
        $check = $this->db->get_where('loan_contract_declaration', array('LID' => $data['LID'], 'PIN' => $pin))->row();
        if ($check) {
            return $this->db->update('loan_contract_declaration', $data, array('LID' => $data['LID'], 'PIN' => $pin));
        } else {
            return $this->db->insert('loan_contract_declaration', $data);
        }
    }

    function loan_evaluation_history($loanid) {
        $sql = "SELECT loan_contract_evaluation.*,loan_status.name,users.first_name,users.last_name FROM loan_contract_evaluation "
                . "INNER JOIN loan_status  ON loan_status.code = loan_contract_evaluation.status "
                . "INNER JOIN users  ON loan_contract_evaluation.createdby = users.id  WHERE loan_contract_evaluation.LID='$loanid'  order by loan_contract_evaluation.createdon desc";
        return $this->db->query($sql);
    }

    function loan_approval_history($loanid) {
        $sql = "SELECT loan_contract_approve.*,loan_status.name,users.first_name,users.last_name FROM loan_contract_approve "
                . "INNER JOIN loan_status  ON loan_status.code = loan_contract_approve.status "
                . "INNER JOIN users  ON loan_contract_approve.createdby = users.id  WHERE loan_contract_approve.LID='$loanid'  order by loan_contract_approve.createdon desc";
        return $this->db->query($sql);
    }

    function loan_disburse_history($loanid) {
        $sql = "SELECT loan_contract_disburse.*,users.first_name,users.last_name FROM loan_contract_disburse "
                . "INNER JOIN users  ON loan_contract_disburse.createdby = users.id  WHERE loan_contract_disburse.LID='$loanid'  order by loan_contract_disburse.createdon desc";
        return $this->db->query($sql);
    }

    function get_guarantor($id = null, $loanid = null) {
        $this->db->where('PIN', current_user()->PIN);
        if (!is_null($id)) {
            $this->db->where('id', $id);
        }

        if (!is_null($loanid)) {
            $this->db->where('LID', $loanid);
        }

        return $this->db->get('loan_contract_guarantor');
    }

    function add_guarantor($data, $edit = null) {
        $check = $this->db->get_where('loan_contract_declaration', array('LID' => $data['LID']))->row();
        if (!is_null($edit)) {
            return $this->db->update('loan_contract_guarantor', $data, array('id' => $edit));
        } else {
            return $this->db->insert('loan_contract_guarantor', $data);
        }
    }

    function loan_supporting_doc($data) {

        return $this->db->insert('loan_contract_supportdoc', $data);
    }

    function loan_info($loanid = null, $pin = null, $member_id = null) {
        $this->db->where('PIN', current_user()->PIN);
        if (!is_null($loanid)) {
            $this->db->where('LID', $loanid);
        }
        if (!is_null($pin)) {
            $this->db->where('PID', $pin);
        }
        if (!is_null($member_id)) {
            $this->db->where('member_id', $member_id);
        }

        return $this->db->get('loan_contract');
    }

    function list_member_loans($pid) {
        $pin = current_user()->PIN;
        if ($pid === null || $pid === '') {
            return array();
        }

        $this->db->select('lc.LID, lc.PID, lc.member_id, lc.basic_amount, lc.total_loan, lc.status, lc.disburse, lc.product_type, lc.applicationdate, ls.name as status_name, lp.name as product_name', FALSE);
        $this->db->select('0 as is_beginning_balance, 0 as penalty, 0 as past_due_interest', FALSE);
        $this->db->select('(SELECT MAX(e.createdon) FROM loan_contract_evaluation e WHERE e.LID = lc.LID AND e.PIN = lc.PIN) AS evaluation_date', FALSE);
        $this->db->select('(SELECT MAX(a.createdon) FROM loan_contract_approve a WHERE a.LID = lc.LID AND a.PIN = lc.PIN) AS approval_date', FALSE);
        $this->db->select('(SELECT MAX(d.disbursedate) FROM loan_contract_disburse d WHERE d.LID = lc.LID AND d.PIN = lc.PIN) AS disbursement_date', FALSE);
        $this->db->select('(SELECT MAX(r.paydate) FROM loan_contract_repayment r WHERE r.LID = lc.LID AND r.PIN = lc.PIN) AS last_repay_date', FALSE);
        $this->db->from('loan_contract lc');
        $this->db->join('loan_status ls', 'ls.code = lc.status', 'left');
        $this->db->join('loan_product lp', 'lp.id = lc.product_type AND lp.PIN = lc.PIN', 'left');
        $this->db->where('lc.PIN', $pin);
        $this->db->where('lc.PID', $pid);
        $this->db->order_by('lc.applicationdate', 'DESC');
        $contracts = $this->db->get()->result();

        $sql_bb = "SELECT
                COALESCE(lbb.loan_id, CONCAT('BB-', lbb.id)) AS LID,
                COALESCE(lbb.loan_amount, lbb.principal_balance) AS basic_amount,
                lbb.total_balance AS total_loan,
                'bb' AS status,
                0 AS disburse,
                lbb.loan_product_id AS product_type,
                lbb.disbursement_date AS applicationdate,
                'Beginning Balance' AS status_name,
                lp.name AS product_name,
                1 AS is_beginning_balance,
                lbb.id AS bb_id,
                lbb.posted AS bb_posted,
                lbb.fiscal_year_id AS bb_fiscal_year_id,
                lbb.member_id AS member_id,
                COALESCE(lbb.penalty_balance, 0) AS penalty,
                COALESCE(lbb.interest_balance, 0) AS past_due_interest,
                NULL AS evaluation_date,
                NULL AS approval_date,
                lbb.disbursement_date AS disbursement_date,
                NULL AS last_repay_date
            FROM loan_beginning_balances lbb
            INNER JOIN members m ON m.member_id = lbb.member_id AND m.PIN = lbb.PIN
            LEFT JOIN loan_product lp ON lp.id = lbb.loan_product_id AND lp.PIN = lbb.PIN
            WHERE lbb.PIN = ? AND m.PID = ?
              AND (lbb.loan_id IS NULL OR lbb.loan_id NOT IN (SELECT LID FROM loan_contract WHERE PIN = ?))
            ORDER BY lbb.disbursement_date DESC";
        $beginning = $this->db->query($sql_bb, array($pin, $pid, $pin))->result();

        return array_merge($contracts, $beginning);
    }

    /**
     * Disbursed, not-closed loans for a member that still have an outstanding balance.
     * Used by Cash Receipt → Received From → Loan Repayment.
     */
    function get_member_repayable_loans($pid, $exclude_receipt_id = null) {
        $pid = trim((string) $pid);
        if ($pid === '') {
            return array();
        }
        $this->load->model('setting_model');
        $this->load->model('cash_receipt_model');

        $rows = $this->list_member_loans($pid);
        $today = date('Y-m-d');
        $out = array();
        foreach ($rows as $row) {
            if (!empty($row->is_beginning_balance)) {
                continue;
            }
            $status = isset($row->status) ? (string) $row->status : '';
            $disbursed = isset($row->disburse) && ((string) $row->disburse === '1' || $row->disburse === 1);
            if (!$disbursed) {
                continue;
            }
            $lid = isset($row->LID) ? $row->LID : '';
            if ($lid === '') {
                continue;
            }
            // Closed-but-still-owing (bad close) → reopen so it can be repaid/linked.
            if ($status === '5') {
                $reopen = $this->reopen_loan_if_unsettled($lid);
                if (empty($reopen['reopened']) && empty($reopen['principal_outstanding'])) {
                    continue;
                }
                $status = '4';
                $row->status = 4;
                if (!empty($reopen['reopened'])) {
                    $row->status_name = function_exists('loan_status') ? loan_status(4) : 'Released';
                }
            }
            if ($this->cash_receipt_model->get_unposted_loan_repayment_for_loan($lid, $exclude_receipt_id)) {
                continue;
            }
            $breakdown = $this->get_loan_outstanding_for_offset($lid);
            $outstanding = $breakdown ? floatval($breakdown['total']) : 0;
            if ($outstanding <= 0.009) {
                continue;
            }
            $due = $this->calculate_repayment_due($lid, $today);
            $status_name = !empty($row->status_name) ? $row->status_name : '';
            if ($status_name === '' && $status !== '' && function_exists('loan_status')) {
                $mapped = loan_status($status);
                if (!empty($mapped)) {
                    $status_name = $mapped;
                }
            }
            $out[] = array(
                'LID' => $lid,
                'PID' => isset($row->PID) && $row->PID !== '' ? $row->PID : $pid,
                'member_id' => isset($row->member_id) ? $row->member_id : '',
                'product_name' => !empty($row->product_name) ? $row->product_name : ($breakdown ? $breakdown['product_name'] : ''),
                'status_name' => $status_name,
                'status' => $status,
                'basic_amount' => isset($row->basic_amount) ? floatval($row->basic_amount) : 0,
                'outstanding' => round($outstanding, 2),
                'principal_outstanding' => $breakdown ? round(floatval($breakdown['principal']), 2) : 0,
                'interest_outstanding' => $breakdown ? round(floatval($breakdown['interest']), 2) : 0,
                'amount_due' => isset($due->suggested_amount) ? round(floatval($due->suggested_amount), 2) : 0,
                'net_due' => isset($due->net_due) ? round(floatval($due->net_due), 2) : 0,
                'has_overdue' => !empty($due->has_overdue) ? 1 : 0,
            );
        }
        return $out;
    }

    /**
     * Suggested Cash Receipt line items for a loan repayment (editable on the form).
     * Debit: payment-method cash/bank. Credit: product principal / interest / penalty.
     */
    function get_cash_receipt_repayment_worksheet($lid, $payment_method_id = null, $paydate = null, $amount = null, $waiver = array(), $override = array()) {
        $lid = trim((string) $lid);
        $pin = current_user()->PIN;
        if ($lid === '') {
            return null;
        }
        $this->load->model('setting_model');
        $loan = $this->loan_info($lid)->row();
        if (!$loan || (string) $loan->PIN !== (string) $pin) {
            return null;
        }
        if (empty($paydate)) {
            $paydate = date('Y-m-d');
        }
        $product = $this->setting_model->loanproduct($loan->product_type)->row();
        $due = $this->calculate_repayment_due($lid, $paydate);
        $suggested = isset($due->suggested_amount) ? round((float) $due->suggested_amount, 2) : 0;
        $norm_override = $this->normalize_index_override($override);
        if (is_array($norm_override) && !empty($norm_override['enabled'])) {
            $payment_amount = $norm_override['amount'];
            $amount = $payment_amount;
        } else {
            $payment_amount = ($amount !== null && $amount !== '') ? round((float) $amount, 2) : $suggested;
            if ($payment_amount <= 0 && $suggested > 0) {
                $payment_amount = $suggested;
            }
        }
        $preview = $this->preview_loan_repayment_application($lid, $payment_amount, $paydate, $waiver, is_array($norm_override) ? $norm_override : array());
        $principal = 0.0;
        $interest = 0.0;
        $penalty = 0.0;
        if (!empty($preview['success'])) {
            $principal = isset($preview['principle']) ? round((float) $preview['principle'], 2) : 0;
            $interest = isset($preview['interest']) ? round((float) $preview['interest'], 2) : 0;
            $penalty = isset($preview['penalt']) ? round((float) $preview['penalt'], 2) : 0;
        } else if (!(is_array($norm_override) && !empty($norm_override['enabled'])) && $suggested > 0 && abs($payment_amount - $suggested) > 0.009) {
            $fallback = $this->preview_loan_repayment_application($lid, $suggested, $paydate, $waiver);
            if (!empty($fallback['success'])) {
                $payment_amount = $suggested;
                $principal = isset($fallback['principle']) ? round((float) $fallback['principle'], 2) : 0;
                $interest = isset($fallback['interest']) ? round((float) $fallback['interest'], 2) : 0;
                $penalty = isset($fallback['penalt']) ? round((float) $fallback['penalt'], 2) : 0;
                $preview = $fallback;
            }
        }
        $waived_penalty = !empty($preview['success']) && isset($preview['waived_penalty']) ? round((float) $preview['waived_penalty'], 2) : 0.0;
        $waived_interest = !empty($preview['success']) && isset($preview['waived_interest']) ? round((float) $preview['waived_interest'], 2) : 0.0;
        $waived_total = round($waived_penalty + $waived_interest, 2);
        $cash_total = round($principal + $interest + $penalty, 2);
        if ($cash_total <= 0 && $payment_amount > 0) {
            $cash_total = $payment_amount;
            $principal = $payment_amount;
        }

        $cash_account = null;
        $payment_method_id = (int) $payment_method_id;
        if ($payment_method_id > 0) {
            $cash_account = $this->get_credit_account_for_payment_method($payment_method_id);
        }

        $lines = array();
        if (!empty($cash_account)) {
            $lines[] = array(
                'account' => $cash_account,
                'debit' => $cash_total > 0 ? $cash_total : '',
                'credit' => '',
                'description' => 'Loan Repayment ' . $lid,
                'role' => 'cash',
            );
        }
        if ($product && !empty($product->loan_principle_account)) {
            $lines[] = array(
                'account' => $product->loan_principle_account,
                'debit' => '',
                'credit' => $principal > 0 ? $principal : '',
                'description' => 'Loan principal ' . $lid,
                'role' => 'principal',
            );
        }
        if ($product && !empty($product->loan_interest_account)) {
            $lines[] = array(
                'account' => $product->loan_interest_account,
                'debit' => '',
                'credit' => $interest > 0 ? $interest : '',
                'description' => 'Loan interest ' . $lid,
                'role' => 'interest',
            );
        }
        if ($product && !empty($product->loan_penalt_account) && $penalty > 0) {
            $lines[] = array(
                'account' => $product->loan_penalt_account,
                'debit' => '',
                'credit' => $penalty,
                'description' => 'Loan penalty ' . $lid,
                'role' => 'penalty',
            );
        }

        // Waived amounts are recognised then immediately contra'd, so penalty /
        // interest income stays gross in the books and the concession is visible.
        $waiver_pairs = array(
            array(
                'type' => 'penalty',
                'amount' => $waived_penalty,
                'contra' => $product && isset($product->loan_penalt_waived_account) ? $product->loan_penalt_waived_account : '',
                'income' => $product ? $product->loan_penalt_account : '',
            ),
            array(
                'type' => 'interest',
                'amount' => $waived_interest,
                'contra' => $product && isset($product->loan_interest_waived_account) ? $product->loan_interest_waived_account : '',
                'income' => $product ? $product->loan_interest_account : '',
            ),
        );
        $waived_posted = 0.0;
        foreach ($waiver_pairs as $pair) {
            if ($pair['amount'] <= 0.009 || empty($pair['contra']) || empty($pair['income'])) {
                continue;
            }
            $lines[] = array(
                'account' => $pair['contra'],
                'debit' => $pair['amount'],
                'credit' => '',
                'description' => ucfirst($pair['type']) . ' waived ' . $lid,
                'role' => 'waived_' . $pair['type'],
            );
            $lines[] = array(
                'account' => $pair['income'],
                'debit' => '',
                'credit' => $pair['amount'],
                'description' => ucfirst($pair['type']) . ' waived ' . $lid . ' (income recognised)',
                'role' => 'waived_' . $pair['type'] . '_income',
            );
            $waived_posted = round($waived_posted + $pair['amount'], 2);
        }
        // The pair is self-balancing: the waived amount is recognised as income and
        // immediately contra'd, so the cash/bank debit stays at what the member
        // actually pays (which is already net of the waiver).

        $status_name = '';
        if (isset($loan->status) && function_exists('loan_status')) {
            $mapped = loan_status((string) $loan->status);
            if (!empty($mapped)) {
                $status_name = $mapped;
            }
        }
        $breakdown = $this->get_loan_outstanding_for_offset($lid);

        // Loan terms for the collection panel: the cashier needs the contract
        // behind the balance (term, amount, rate, installment, first due date)
        // to answer the member's questions without leaving the receipt.
        $interval_label = '';
        if (isset($loan->interval) && $loan->interval !== '' && $loan->interval !== null) {
            $interval_row = $this->setting_model->intervalinfo($loan->interval)->row();
            if ($interval_row) {
                $interval_label = isset($interval_row->description) && $interval_row->description !== ''
                    ? $interval_row->description
                    : (isset($interval_row->name) ? $interval_row->name : '');
            }
        }
        // The first scheduled installment (earliest row), falling back to the
        // release + one period rule for a loan whose schedule was never built.
        $first_installment_date = '';
        $first_schedule = $this->db->select('repaydate')
            ->where('LID', $lid)
            ->where('PIN', $pin)
            ->order_by('installment_number', 'ASC')
            ->limit(1)
            ->get('loan_contract_repayment_schedule')
            ->row();
        if ($first_schedule && !empty($first_schedule->repaydate)) {
            $first_installment_date = $first_schedule->repaydate;
        } else {
            $fallback_first_due = $this->loan_first_due_date($lid, $pin);
            if (!empty($fallback_first_due)) {
                $first_installment_date = $fallback_first_due;
            }
        }

        return array(
            'LID' => $lid,
            'PID' => isset($loan->PID) ? $loan->PID : '',
            'member_id' => isset($loan->member_id) ? $loan->member_id : '',
            'product_name' => $product ? $product->name : '',
            'status_name' => $status_name,
            'loan_amount' => isset($loan->basic_amount) ? round(floatval($loan->basic_amount), 2) : 0,
            'interest_rate' => isset($loan->rate) && $loan->rate !== '' && $loan->rate !== null ? floatval($loan->rate) : 0,
            'term' => isset($loan->number_istallment) ? (float) $loan->number_istallment : 0,
            'interval_label' => $interval_label,
            'monthly_installment' => isset($loan->installment_amount) ? round(floatval($loan->installment_amount), 2) : 0,
            'first_installment_date' => $first_installment_date,
            'total_loan' => isset($loan->total_loan) ? round(floatval($loan->total_loan), 2) : 0,
            'outstanding' => $breakdown ? round(floatval($breakdown['total']), 2) : 0,
            'amount_due' => isset($due->suggested_amount) ? round(floatval($due->suggested_amount), 2) : $cash_total,
            'suggested_amount' => isset($due->suggested_amount) ? round(floatval($due->suggested_amount), 2) : $cash_total,
            'minimum_to_apply' => isset($due->minimum_to_apply) ? round(floatval($due->minimum_to_apply), 2) : 0,
            'payment_amount' => $payment_amount,
            'due' => $due,
            'preview_ok' => !empty($preview['success']),
            'preview_message' => !empty($preview['message']) ? $preview['message'] : '',
            'cash_account' => $cash_account,
            'waived_penalty' => $waived_penalty,
            'waived_interest' => $waived_interest,
            'waived_total' => $waived_total,
            'waived_posted' => $waived_posted,
            'waiver_capped' => !empty($preview['waiver_capped']),
            'index_override' => !empty($preview['index_override']),
            'system_suggested' => !empty($preview['system_suggested']) ? $preview['system_suggested'] : array(
                'principal' => isset($due->total_principle) ? round((float) $due->total_principle, 2) : $principal,
                'interest' => isset($due->total_interest) ? round((float) $due->total_interest, 2) : $interest,
                'penalty' => isset($due->total_penalty) ? round((float) $due->total_penalty, 2) : $penalty,
            ),
            'override_principal' => $principal,
            'override_interest' => $interest,
            'override_penalty' => $penalty,
            'line_items' => $lines,
        );
    }

    function member_loan_status_date($row) {
        $status = isset($row->status) ? (string) $row->status : '';
        $disburse = isset($row->disburse) && ((string) $row->disburse === '1' || $row->disburse === 1);
        $is_bb = !empty($row->is_beginning_balance);
        $application = isset($row->applicationdate) ? $row->applicationdate : '';
        $evaluation = isset($row->evaluation_date) ? $row->evaluation_date : '';
        $approval = isset($row->approval_date) ? $row->approval_date : '';
        $disbursement = isset($row->disbursement_date) ? $row->disbursement_date : '';
        $closed = isset($row->last_repay_date) ? $row->last_repay_date : '';

        if ($is_bb) {
            return array('label' => lang('loan_disburse_date'), 'date' => $disbursement ? $disbursement : $application);
        }
        if ($status === '5') {
            $date = $closed ? $closed : ($disbursement ? $disbursement : $approval);
            return array('label' => 'Closed Date', 'date' => $date);
        }
        if ($disburse || $status === '9') {
            return array('label' => lang('loan_disburse_date'), 'date' => $disbursement ? $disbursement : $application);
        }
        if ($status === '6') {
            if ($disbursement) {
                return array('label' => lang('loan_disburse_date'), 'date' => $disbursement);
            }
            return array('label' => 'Accepted Date', 'date' => $approval ? $approval : $application);
        }
        if ($status === '4') {
            return array('label' => 'Accepted Date', 'date' => $approval ? $approval : $application);
        }
        if ($status === '8') {
            return array('label' => 'Rejected Date', 'date' => $approval ? $approval : $evaluation);
        }
        if ($status === '1') {
            return array('label' => 'Evaluation Date', 'date' => $evaluation ? $evaluation : $application);
        }
        if ($status === '7' || $status === '2') {
            return array('label' => 'Rejected Date', 'date' => $evaluation ? $evaluation : ($approval ? $approval : $application));
        }
        return array('label' => lang('loan_applicationdate'), 'date' => $application);
    }

    function edit_loan_info($data, $loanid) {
        $clean = array();
        foreach ((array) $data as $key => $value) {
            $key = trim(str_replace("\t", '', (string) $key));
            if ($key === '') {
                continue;
            }
            $clean[$key] = $value;
        }
        if (empty($clean)) {
            return FALSE;
        }
        $ok = $this->db->update('loan_contract', $clean, array('LID' => $loanid));
        return $ok ? $loanid : FALSE;
    }

    /**
     * Get next LN number for display (does not increment auto_inc)
     */
    function get_next_ln_number() {
        $row = $this->db->get('auto_inc')->row();
        $next = $row ? ($row->loan + 1) : 1;
        return 'LN' . $next;
    }

    /**
     * @param bool $post_fee_gl FALSE for Member Loan App applications: the fee row
     *                          is kept (0) but no GL lines are written.
     */
    function add_newloan($data, $processingfee = 0, $post_fee_gl = true) {
        // Use LID from $data if provided and not empty; otherwise auto-generate
        if (!empty($data['LID'])) {
            $lid = trim($data['LID']);
            // Check uniqueness
            if ($this->is_loan_exist($lid)) {
                return FALSE;
            }
            $data['LID'] = $lid;
            // Ensure auto_inc stays ahead if LID is numeric (e.g. LN1234)
            if (preg_match('/^LN(\d+)$/', $lid, $m)) {
                $num = (int)$m[1];
                $current = $this->db->get('auto_inc')->row()->loan;
                if ($num >= $current) {
                    $this->db->set('loan', $num + 1, FALSE);
                    $this->db->update('auto_inc');
                }
            }
        } else {
            $loanid = $this->db->get('auto_inc')->row()->loan;
            $this->db->set('loan', 'loan+1', FALSE);
            $this->db->update('auto_inc');
            $data['LID'] = 'LN' . $loanid;
        }

        $insert = $this->db->insert('loan_contract', $data);
        if ($insert) {




            $array_registration = array(
                'PID' => $data['PID'],
                'member_id' => $data['member_id'],
                'amount' => $processingfee,
                'createdby' => current_user()->id,
                'PIN' => $data['PIN'],
                'LID' => $data['LID']
            );

            $this->db->insert('loanprocessing_fee', $array_registration);
            $refferenceid = $this->db->insert_id();
            if (!$post_fee_gl) {
                return $data['LID'];
            }
            //now insert to income journal
            $credit_account = 4000002;
            $debit_account = 1010003;

            $ledger_entry = array('date' => date('Y-m-d'));
            $this->db->insert('general_ledger_entry', $ledger_entry);
            $ledger_entry_id = $this->db->insert_id();

            //update ledger book
            $ledgerbook = array(
                'journalID' => 2,
                'refferenceID' => $refferenceid,
                'entryid' => $ledger_entry_id,
                'date' => date('Y-m-d'),
                'description' => 'Loan Processing Fee ',
                'linkto' => 'loanprocessing_fee.id',
                'fromtable' => 'loanprocessing_fee',
                'PID' => $data['PID'],
                'member_id' => $data['member_id'],
                'PIN' => $data['PIN']
            );

            $ledgerbook['account'] = $credit_account;
            $ledgerbook['credit'] = $processingfee;
            $infoaccount = account_row_info($ledgerbook['account']);
            $ledgerbook['account_type'] = $infoaccount->account_type;
            $ledgerbook['sub_account_type'] = $infoaccount->sub_account_type;
            $this->db->insert('general_ledger', $ledgerbook);

            $ledgerbook['credit'] = 0;
            $ledgerbook['debit'] = 0;
            //retain earning
            $ledgerbook['account'] = 3000002;
            $ledgerbook['credit'] = $processingfee;
            $infoaccount = account_row_info($ledgerbook['account']);
            $ledgerbook['account_type'] = $infoaccount->account_type;
            $ledgerbook['sub_account_type'] = $infoaccount->sub_account_type;
            $this->db->insert('general_ledger', $ledgerbook);

            $ledgerbook['credit'] = 0;
            $ledgerbook['debit'] = 0;
            $ledgerbook['account'] = $debit_account;
            $infoaccount = account_row_info($ledgerbook['account']);
            $ledgerbook['account_type'] = $infoaccount->account_type;
            $ledgerbook['sub_account_type'] = $infoaccount->sub_account_type;
            $ledgerbook['debit'] = $processingfee;
            $this->db->insert('general_ledger', $ledgerbook);


            return $data['LID'];
        }

        return FALSE;
    }

    function loan_wait_evaluation($key = null, $limit = null, $start = 0) {
        $pin = current_user()->PIN;
        $sql = "SELECT lc.*, lp.name AS product_name, ls.name AS status_name,
                       m.member_id, m.firstname, m.middlename, m.lastname
                FROM loan_contract lc
                INNER JOIN members m ON m.PID = lc.PID AND m.PIN = lc.PIN
                LEFT JOIN loan_product lp ON lp.id = lc.product_type AND lp.PIN = lc.PIN
                LEFT JOIN loan_status ls ON ls.code = lc.status
                WHERE lc.PIN = " . $this->db->escape($pin) . "
                  AND (lc.status = 0 OR lc.status = 3)";
        if (!is_null($key) && $key !== '') {
            $like = $this->db->escape('%' . $key . '%');
            $sql .= " AND (lc.LID LIKE $like OR m.member_id LIKE $like OR m.firstname LIKE $like
                      OR m.middlename LIKE $like OR m.lastname LIKE $like
                      OR CONCAT(m.firstname, ' ', m.lastname) LIKE $like
                      OR CONCAT(m.firstname, ' ', m.middlename, ' ', m.lastname) LIKE $like)";
        }
        $sql .= " ORDER BY lc.applicationdate DESC";
        if (!is_null($limit)) {
            $sql .= " LIMIT " . (int) $limit . " OFFSET " . (int) $start;
        }
        return $this->db->query($sql)->result();
    }

    function count_loan_wait_evaluation($key = null) {
        $pin = current_user()->PIN;
        $sql = "SELECT COUNT(lc.LID) AS total
                FROM loan_contract lc
                INNER JOIN members m ON m.PID = lc.PID AND m.PIN = lc.PIN
                WHERE lc.PIN = " . $this->db->escape($pin) . "
                  AND (lc.status = 0 OR lc.status = 3)";
        if (!is_null($key) && $key !== '') {
            $like = $this->db->escape('%' . $key . '%');
            $sql .= " AND (lc.LID LIKE $like OR m.member_id LIKE $like OR m.firstname LIKE $like
                      OR m.middlename LIKE $like OR m.lastname LIKE $like
                      OR CONCAT(m.firstname, ' ', m.lastname) LIKE $like
                      OR CONCAT(m.firstname, ' ', m.middlename, ' ', m.lastname) LIKE $like)";
        }
        $row = $this->db->query($sql)->row();
        return $row ? (int) $row->total : 0;
    }

    function loan_wait_approval($key = null, $date_from = null, $date_to = null, $product_id = null, $limit = null, $start = 0) {
        $pin = current_user()->PIN;
        $sql = "SELECT lc.*, lp.name AS product_name, ls.name AS status_name,
                       m.member_id, m.firstname, m.middlename, m.lastname
                FROM loan_contract lc
                INNER JOIN members m ON m.PID = lc.PID AND m.PIN = lc.PIN
                LEFT JOIN loan_product lp ON lp.id = lc.product_type AND lp.PIN = lc.PIN
                LEFT JOIN loan_status ls ON ls.code = lc.status
                WHERE lc.PIN = " . $this->db->escape($pin) . "
                  AND lc.status = 1";
        if (!is_null($key) && $key !== '') {
            $like = $this->db->escape('%' . $key . '%');
            $sql .= " AND (lc.LID LIKE $like OR m.member_id LIKE $like OR m.firstname LIKE $like
                      OR m.middlename LIKE $like OR m.lastname LIKE $like
                      OR CONCAT(m.firstname, ' ', m.lastname) LIKE $like
                      OR CONCAT(m.firstname, ' ', m.middlename, ' ', m.lastname) LIKE $like)";
        }
        if (!empty($date_from)) {
            $sql .= " AND DATE(lc.applicationdate) >= " . $this->db->escape($date_from);
        }
        if (!empty($date_to)) {
            $sql .= " AND DATE(lc.applicationdate) <= " . $this->db->escape($date_to);
        }
        if (!empty($product_id) && $product_id !== 'all') {
            $sql .= " AND lc.product_type = " . (int) $product_id;
        }
        $sql .= " ORDER BY lc.applicationdate DESC";
        if (!is_null($limit)) {
            $sql .= " LIMIT " . (int) $limit . " OFFSET " . (int) $start;
        }
        return $this->db->query($sql)->result();
    }

    function count_loan_wait_approval($key = null, $date_from = null, $date_to = null, $product_id = null) {
        $pin = current_user()->PIN;
        $sql = "SELECT COUNT(lc.LID) AS total
                FROM loan_contract lc
                INNER JOIN members m ON m.PID = lc.PID AND m.PIN = lc.PIN
                WHERE lc.PIN = " . $this->db->escape($pin) . "
                  AND lc.status = 1";
        if (!is_null($key) && $key !== '') {
            $like = $this->db->escape('%' . $key . '%');
            $sql .= " AND (lc.LID LIKE $like OR m.member_id LIKE $like OR m.firstname LIKE $like
                      OR m.middlename LIKE $like OR m.lastname LIKE $like
                      OR CONCAT(m.firstname, ' ', m.lastname) LIKE $like
                      OR CONCAT(m.firstname, ' ', m.middlename, ' ', m.lastname) LIKE $like)";
        }
        if (!empty($date_from)) {
            $sql .= " AND DATE(lc.applicationdate) >= " . $this->db->escape($date_from);
        }
        if (!empty($date_to)) {
            $sql .= " AND DATE(lc.applicationdate) <= " . $this->db->escape($date_to);
        }
        if (!empty($product_id) && $product_id !== 'all') {
            $sql .= " AND lc.product_type = " . (int) $product_id;
        }
        $row = $this->db->query($sql)->row();
        return $row ? (int) $row->total : 0;
    }

    function loan_wait_disburse($pid = null, $product_id = null, $date_from = null, $date_to = null, $limit = null, $start = 0) {
        $this->ensure_release_workflow_columns();
        $pin = current_user()->PIN;
        $sql = "SELECT lc.*, lp.name AS loan_product_name, lp.name AS product_name,
                       ls.name AS status_name,
                       m.member_id, m.firstname, m.middlename, m.lastname
                FROM loan_contract lc
                LEFT JOIN members m ON m.PID = lc.PID AND m.PIN = lc.PIN
                LEFT JOIN loan_product lp ON lp.id = lc.product_type AND lp.PIN = lc.PIN
                LEFT JOIN loan_status ls ON ls.code = lc.status
                WHERE lc.PIN = " . $this->db->escape($pin) . "
                  AND lc.status = 4
                  AND lc.disburse = 0
                  AND NOT EXISTS (
                      SELECT 1
                      FROM loan_contract_disburse lcd
                      WHERE lcd.LID = lc.LID
                        AND lcd.PIN = lc.PIN
                        AND (
                            (lcd.release_status = 'pending')
                            OR (lcd.release_status = 'draft')
                        )
                  )";
        if (!empty($pid)) {
            $sql .= " AND lc.PID = " . $this->db->escape($pid);
        }
        if (!empty($product_id) && $product_id !== 'all') {
            $sql .= " AND lc.product_type = " . (int) $product_id;
        }
        if (!empty($date_from)) {
            $sql .= " AND DATE(lc.applicationdate) >= " . $this->db->escape($date_from);
        }
        if (!empty($date_to)) {
            $sql .= " AND DATE(lc.applicationdate) <= " . $this->db->escape($date_to);
        }
        $sql .= " ORDER BY lc.applicationdate DESC";
        if (!is_null($limit)) {
            $sql .= " LIMIT " . (int) $limit . " OFFSET " . (int) $start;
        }
        return $this->db->query($sql)->result();
    }

    function count_loan_wait_disburse($pid = null, $product_id = null, $date_from = null, $date_to = null) {
        $this->ensure_release_workflow_columns();
        $pin = current_user()->PIN;
        $sql = "SELECT COUNT(lc.LID) AS total
                FROM loan_contract lc
                WHERE lc.PIN = " . $this->db->escape($pin) . "
                  AND lc.status = 4
                  AND lc.disburse = 0
                  AND NOT EXISTS (
                      SELECT 1
                      FROM loan_contract_disburse lcd
                      WHERE lcd.LID = lc.LID
                        AND lcd.PIN = lc.PIN
                        AND (
                            (lcd.release_status = 'pending')
                            OR (lcd.release_status = 'draft')
                        )
                  )";
        if (!empty($pid)) {
            $sql .= " AND lc.PID = " . $this->db->escape($pid);
        }
        if (!empty($product_id) && $product_id !== 'all') {
            $sql .= " AND lc.product_type = " . (int) $product_id;
        }
        if (!empty($date_from)) {
            $sql .= " AND DATE(lc.applicationdate) >= " . $this->db->escape($date_from);
        }
        if (!empty($date_to)) {
            $sql .= " AND DATE(lc.applicationdate) <= " . $this->db->escape($date_to);
        }
        $row = $this->db->query($sql)->row();
        return $row ? (int) $row->total : 0;
    }

    /**
     * Get GL account code for loan disbursement credit (source of funds) from payment method.
     * Uses paymentmenthod.gl_account_code if set, else fallback search by name in account_chart.
     */
    function get_credit_account_for_payment_method($payment_method_id) {
        $pin = current_user()->PIN;
        $payment_method_id = (int) $payment_method_id;
        if ($payment_method_id <= 0) {
            return null;
        }
        $this->load->model('payment_method_config_model');
        $pm = $this->payment_method_config_model->get_payment_method_by_id($payment_method_id, $pin);
        if (!$pm) {
            return null;
        }
        if (!empty($pm->gl_account_code)) {
            $ac = $this->db->query('SELECT account FROM account_chart WHERE account = ? AND PIN = ? LIMIT 1', array(trim($pm->gl_account_code), $pin))->row();
            if ($ac) {
                return $ac->account;
            }
        }
        $payment_method_name = trim((string) $pm->name);
        if ($payment_method_name === '') {
            $payment_method_name = 'Cash';
        }
        $account = $this->db->query(
            'SELECT account FROM account_chart WHERE PIN = ? AND name LIKE ? AND account_type IN (1, 10000) LIMIT 1',
            array($pin, '%' . $this->db->escape_like_str($payment_method_name) . '%')
        )->row();
        if ($account) {
            return $account->account;
        }
        $mapping = array('Cash' => 'Cash', 'Cheque' => 'Bank', 'Bank Transfer' => 'Bank', 'BANK DEPOSIT' => 'Bank', 'Bank Deposit' => 'Bank', 'M-PESA' => 'Mobile Money', 'TIGO PESA' => 'Mobile Money');
        $name = isset($mapping[$payment_method_name]) ? $mapping[$payment_method_name] : 'Cash';
        $account = $this->db->query(
            'SELECT account FROM account_chart WHERE PIN = ? AND name LIKE ? AND account_type IN (1, 10000) LIMIT 1',
            array($pin, '%' . $this->db->escape_like_str($name) . '%')
        )->row();
        if ($account) {
            return $account->account;
        }
        $account = $this->db->query(
            'SELECT account FROM account_chart WHERE PIN = ? AND (name LIKE ? OR name LIKE ?) AND account_type IN (1, 10000) LIMIT 1',
            array($pin, '%Cash%', '%Bank%')
        )->row();
        return $account ? $account->account : null;
    }

    /**
     * Get next loan disbursement number (e.g. LD-00001, LD-00002). Same pattern as cash disbursement.
     */
    function get_next_loan_disburse_no() {
        $pin = current_user()->PIN;
        if (!$this->db->query("SHOW COLUMNS FROM loan_contract_disburse LIKE 'disburse_no'")->row()) {
            return 'LD-00001';
        }
        $this->db->select('disburse_no');
        $this->db->where('PIN', $pin);
        $this->db->where('disburse_no IS NOT NULL');
        $this->db->where('disburse_no !=', '');
        $this->db->order_by('createdon', 'DESC');
        $this->db->limit(1);
        $last = $this->db->get('loan_contract_disburse')->row();
        if ($last && !empty($last->disburse_no)) {
            preg_match('/\d+/', $last->disburse_no, $matches);
            if (!empty($matches)) {
                $next_num = (int) $matches[0] + 1;
                return 'LD-' . str_pad($next_num, 5, '0', STR_PAD_LEFT);
            }
        }
        return 'LD-00001';
    }

    /**
     * Check if loan disbursement number already exists for this PIN.
     * @param string $disburse_no
     * @param string|null $exclude_lid Optional LID to exclude (e.g. when editing)
     */
    function loan_disburse_no_exists($disburse_no, $exclude_lid = null) {
        $pin = current_user()->PIN;
        if (!$this->db->query("SHOW COLUMNS FROM loan_contract_disburse LIKE 'disburse_no'")->row()) {
            return false;
        }
        $this->db->where('PIN', $pin);
        $this->db->where('disburse_no', $disburse_no);
        if ($exclude_lid !== null && $exclude_lid !== '') {
            $this->db->where('LID !=', $exclude_lid);
        }
        return $this->db->count_all_results('loan_contract_disburse') > 0;
    }

    /**
     * Ensure loan_disbursement_gl_items.savings_account exists (member SL link).
     */
    function ensure_disbursement_gl_savings_column() {
        if (!$this->db->table_exists('loan_disbursement_gl_items')) {
            return;
        }
        $columns = array(
            'savings_account' => "VARCHAR(50) NULL DEFAULT NULL",
            'link_type' => "VARCHAR(20) NULL DEFAULT NULL",
            'member_pid' => "VARCHAR(50) NULL DEFAULT NULL",
            'member_id' => "VARCHAR(50) NULL DEFAULT NULL",
        );
        foreach ($columns as $col => $definition) {
            if (!$this->db->query("SHOW COLUMNS FROM loan_disbursement_gl_items LIKE '" . $this->db->escape_str($col) . "'")->row()) {
                $after = '';
                if ($col === 'savings_account' && $this->db->query("SHOW COLUMNS FROM loan_disbursement_gl_items LIKE 'description'")->row()) {
                    $after = ' AFTER description';
                }
                $this->db->query("ALTER TABLE loan_disbursement_gl_items ADD COLUMN `$col` $definition" . $after);
            }
        }
    }

    /**
     * Save loan disbursement GL line items (for new disbursement entry UI).
     * $line_items = array of array('account' => ..., 'debit' => ..., 'credit' => ..., 'description' => ..., 'savings_account' => ...)
     */
    function save_disbursement_gl_items($LID, $pin, $line_items) {
        if (!$this->db->table_exists('loan_disbursement_gl_items')) {
            return true;
        }
        $this->ensure_disbursement_gl_savings_column();
        $this->load->helper('cash_disbursement_sl');
        $this->db->delete('loan_disbursement_gl_items', array('LID' => $LID, 'PIN' => $pin));
        $has = array();
        foreach (array('savings_account', 'link_type', 'member_pid', 'member_id') as $col) {
            $has[$col] = (bool) $this->db->query("SHOW COLUMNS FROM loan_disbursement_gl_items LIKE '" . $this->db->escape_str($col) . "'")->row();
        }
        foreach (cd_sl_loan_gl_rows($line_items) as $item) {
            $row = array(
                'LID' => $LID,
                'PIN' => $pin,
                'account' => $item['account'],
                'debit' => $item['debit'],
                'credit' => $item['credit'],
                'description' => $item['description'],
            );
            foreach ($has as $col => $present) {
                if ($present) {
                    $row[$col] = $item[$col];
                }
            }
            $this->db->insert('loan_disbursement_gl_items', $row);
        }
        return true;
    }

    function ensure_release_workflow_columns() {
        if ($this->db->table_exists('loan_contract_disburse')) {
            $columns = array(
                'release_status' => "VARCHAR(20) NULL DEFAULT NULL",
                'cash_disbursement_id' => "INT NULL DEFAULT NULL",
                'cash_receipt_id' => "INT NULL DEFAULT NULL",
                'payout_journal_entry_id' => "INT NULL DEFAULT NULL",
                'offset_loan_ids' => "TEXT NULL DEFAULT NULL",
                'offset_breakdown' => "TEXT NULL DEFAULT NULL",
                'payout_completed_at' => "DATETIME NULL DEFAULT NULL",
            );
            foreach ($columns as $col => $definition) {
                if (!$this->db->query("SHOW COLUMNS FROM loan_contract_disburse LIKE '" . $this->db->escape_str($col) . "'")->row()) {
                    $this->db->query("ALTER TABLE loan_contract_disburse ADD COLUMN `$col` $definition");
                }
            }
        }
    }

    /* =========================================================================
     * Penalty / interest waivers
     *
     * Every waiver is an auditable record: what was assessed, how much was
     * waived and collected, why, who asked and who approved. The GL legs are
     * posted "gross then waive" (credit the assessed penalty/interest income,
     * debit a contra account for the waived part) so waivers stay visible in
     * the books instead of disappearing into a net figure.
     * ========================================================================= */

    /**
     * Create the waiver audit log on first use (idempotent).
     */
    function ensure_loan_waiver_log_table() {
        if ($this->db->table_exists('loan_waiver_log')) {
            return true;
        }
        $this->db->query(
            "CREATE TABLE IF NOT EXISTS `loan_waiver_log` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `PIN` varchar(100) NOT NULL,
                `LID` varchar(50) NOT NULL COMMENT 'Loan whose penalty/interest is waived',
                `ref_lid` varchar(100) DEFAULT NULL COMMENT 'New loan LID (release offset) or receipt no. (repayment)',
                `source` varchar(30) NOT NULL DEFAULT 'release_offset' COMMENT 'release_offset|repayment',
                `waiver_type` varchar(20) NOT NULL DEFAULT 'penalty' COMMENT 'penalty|interest',
                `assessed` decimal(15,2) NOT NULL DEFAULT 0.00 COMMENT 'Total assessed before the waiver',
                `waived` decimal(15,2) NOT NULL DEFAULT 0.00 COMMENT 'Amount waived',
                `collected` decimal(15,2) NOT NULL DEFAULT 0.00 COMMENT 'Amount still collected for this component',
                `reason_code` varchar(40) NOT NULL DEFAULT '',
                `reason_note` varchar(255) NOT NULL DEFAULT '',
                `status` varchar(20) NOT NULL DEFAULT 'pending' COMMENT 'pending|approved|rejected|reversed',
                `requestedby` int(11) DEFAULT NULL,
                `requestedon` datetime DEFAULT NULL,
                `approvedby` int(11) DEFAULT NULL,
                `approvedon` datetime DEFAULT NULL,
                `journal_entry_id` int(11) DEFAULT NULL,
                `waived_on` date DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_waiver_lid` (`PIN`,`LID`),
                KEY `idx_waiver_ref` (`PIN`,`ref_lid`),
                KEY `idx_waiver_status` (`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        return $this->db->table_exists('loan_waiver_log');
    }

    /**
     * Add penalty_days to loan_contract_repayment so the days an overdue penalty
     * covers keep their count for audit. penalty_months is an INT and now always
     * stores 1 for an overdue row, because the penalty is a single flat charge
     * (see _penalty_state()).
     */
    function ensure_repayment_penalty_days_column() {
        if (!$this->db->table_exists('loan_contract_repayment')) {
            return false;
        }
        if (!$this->db->query("SHOW COLUMNS FROM loan_contract_repayment LIKE 'penalty_days'")->row()) {
            $this->db->query("ALTER TABLE loan_contract_repayment ADD COLUMN `penalty_days` INT NOT NULL DEFAULT 0 COMMENT 'Days past grace that the penalty covers (pro-rated)'");
        }
        return true;
    }

    /**
     * Whether the given user (defaults to the current user) may approve waivers.
     * Flat Manager/Treasurer role check for v1; amount tiers come later.
     */
    function user_can_approve_waiver($user_id = null) {
        if (!$this->ion_auth->logged_in()) {
            return false;
        }
        if ($user_id !== null && (int) $user_id !== (int) current_user()->id) {
            return false;
        }
        $allowed = array('admin');
        $configured = defined('TAPSTEMCO_WAIVER_APPROVER_GROUPS') ? TAPSTEMCO_WAIVER_APPROVER_GROUPS : '';
        foreach (explode(',', (string) $configured) as $group) {
            $group = trim($group);
            if ($group !== '') {
                $allowed[] = $group;
            }
        }
        return (bool) $this->ion_auth->in_group($allowed);
    }

    /**
     * Insert a waiver request. Returns the new id, or 0 on failure.
     */
    function create_loan_waiver($data) {
        $this->ensure_loan_waiver_log_table();
        $pin = current_user()->PIN;
        $row = array(
            'PIN' => $pin,
            'LID' => isset($data['LID']) ? (string) $data['LID'] : '',
            'ref_lid' => isset($data['ref_lid']) ? (string) $data['ref_lid'] : null,
            'source' => isset($data['source']) ? (string) $data['source'] : 'release_offset',
            'waiver_type' => (isset($data['waiver_type']) && $data['waiver_type'] === 'interest') ? 'interest' : 'penalty',
            'assessed' => isset($data['assessed']) ? round((float) $data['assessed'], 2) : 0,
            'waived' => isset($data['waived']) ? round((float) $data['waived'], 2) : 0,
            'collected' => isset($data['collected']) ? round((float) $data['collected'], 2) : 0,
            'reason_code' => isset($data['reason_code']) ? (string) $data['reason_code'] : '',
            'reason_note' => isset($data['reason_note']) ? substr((string) $data['reason_note'], 0, 255) : '',
            'status' => isset($data['status']) ? (string) $data['status'] : 'pending',
            'requestedby' => isset($data['requestedby']) ? (int) $data['requestedby'] : current_user()->id,
            'requestedon' => date('Y-m-d H:i:s'),
            'approvedby' => isset($data['approvedby']) ? (int) $data['approvedby'] : null,
            'approvedon' => isset($data['approvedby']) ? date('Y-m-d H:i:s') : null,
            'journal_entry_id' => isset($data['journal_entry_id']) ? (int) $data['journal_entry_id'] : null,
            'waived_on' => !empty($data['waived_on']) ? $data['waived_on'] : date('Y-m-d'),
        );
        if ($row['waived'] <= 0.009) {
            return 0;
        }
        if (!$this->db->insert('loan_waiver_log', $row)) {
            return 0;
        }
        return (int) $this->db->insert_id();
    }

    /**
     * Waivers for a loan (optionally a specific reference / source).
     */
    function get_loan_waivers($LID, $options = array()) {
        if (!$this->db->table_exists('loan_waiver_log')) {
            return array();
        }
        $pin = current_user()->PIN;
        $this->db->where('PIN', $pin);
        $this->db->where('LID', $LID);
        if (!empty($options['ref_lid'])) {
            $this->db->where('ref_lid', $options['ref_lid']);
        }
        if (!empty($options['source'])) {
            $this->db->where('source', $options['source']);
        }
        if (!empty($options['status']) && is_array($options['status'])) {
            $this->db->where_in('status', $options['status']);
        } elseif (!empty($options['status'])) {
            $this->db->where('status', $options['status']);
        }
        $this->db->order_by('id', 'DESC');
        return $this->db->get('loan_waiver_log')->result();
    }

    /**
     * Waiver requests awaiting approval, newest first.
     */
    function list_pending_waivers($limit = 100) {
        if (!$this->db->table_exists('loan_waiver_log')) {
            return array();
        }
        $pin = current_user()->PIN;
        $limit = max(1, min(500, (int) $limit));
        $sql = "SELECT w.*,
                       m.firstname, m.middlename, m.lastname, m.member_id,
                       lc.basic_amount, lc.product_type,
                       lp.name AS product_name,
                       CONCAT(IFNULL(u.first_name,''), ' ', IFNULL(u.last_name,'')) AS requested_by_name
                FROM loan_waiver_log w
                LEFT JOIN loan_contract lc ON lc.LID = w.LID AND lc.PIN = w.PIN
                LEFT JOIN members m ON m.PID = lc.PID AND m.PIN = lc.PIN
                LEFT JOIN loan_product lp ON lp.id = lc.product_type AND lp.PIN = lc.PIN
                LEFT JOIN users u ON u.id = w.requestedby
                WHERE w.PIN = ?
                  AND w.status = 'pending'
                ORDER BY w.id DESC
                LIMIT {$limit}";
        return $this->db->query($sql, array($pin))->result();
    }

    /**
     * Approve a pending waiver (approver must differ from the initiator).
     *
     * @return array{success:bool,message:string}
     */
    function approve_loan_waiver($id, $user_id = null, $journal_entry_id = null) {
        $this->ensure_loan_waiver_log_table();
        $pin = current_user()->PIN;
        $user_id = $user_id ? (int) $user_id : (int) current_user()->id;
        $row = $this->db->where('id', (int) $id)->where('PIN', $pin)->get('loan_waiver_log')->row();
        if (!$row) {
            return array('success' => false, 'message' => 'Waiver request not found.');
        }
        if ($row->status !== 'pending') {
            return array('success' => false, 'message' => 'This waiver request is already ' . $row->status . '.');
        }
        if ((int) $row->requestedby === $user_id) {
            return array('success' => false, 'message' => 'The person who requested a waiver cannot approve it.');
        }
        if (!$this->user_can_approve_waiver($user_id)) {
            return array('success' => false, 'message' => 'You are not allowed to approve penalty/interest waivers.');
        }
        $update = array(
            'status' => 'approved',
            'approvedby' => $user_id,
            'approvedon' => date('Y-m-d H:i:s'),
        );
        if (!empty($journal_entry_id)) {
            $update['journal_entry_id'] = (int) $journal_entry_id;
        }
        $this->db->where('id', (int) $id)->where('PIN', $pin)->update('loan_waiver_log', $update);
        return array('success' => true, 'message' => 'Waiver approved.');
    }

    /**
     * Reject a pending waiver.
     *
     * @return array{success:bool,message:string}
     */
    function reject_loan_waiver($id, $user_id = null, $note = '') {
        $this->ensure_loan_waiver_log_table();
        $pin = current_user()->PIN;
        $user_id = $user_id ? (int) $user_id : (int) current_user()->id;
        $row = $this->db->where('id', (int) $id)->where('PIN', $pin)->get('loan_waiver_log')->row();
        if (!$row) {
            return array('success' => false, 'message' => 'Waiver request not found.');
        }
        if ($row->status !== 'pending') {
            return array('success' => false, 'message' => 'This waiver request is already ' . $row->status . '.');
        }
        $reason_note = trim((string) $row->reason_note);
        if (trim((string) $note) !== '') {
            $reason_note = trim($reason_note . ' | Rejected: ' . trim((string) $note));
        }
        $this->db->where('id', (int) $id)->where('PIN', $pin)->update('loan_waiver_log', array(
            'status' => 'rejected',
            'approvedby' => $user_id,
            'approvedon' => date('Y-m-d H:i:s'),
            'reason_note' => substr($reason_note, 0, 255),
        ));
        return array('success' => true, 'message' => 'Waiver rejected.');
    }

    /**
     * Waivers still awaiting approval for a release / loan.
     */
    function count_pending_waivers($LID, $pin = null, $ref_lid = null) {
        if (!$this->db->table_exists('loan_waiver_log')) {
            return 0;
        }
        $pin = $pin ? $pin : current_user()->PIN;
        $this->db->where('PIN', $pin)->where('status', 'pending');
        if ($ref_lid !== null && $ref_lid !== '') {
            $this->db->where('ref_lid', $ref_lid);
        } else {
            $this->db->where('LID', $LID);
        }
        return (int) $this->db->count_all_results('loan_waiver_log');
    }

    /**
     * Mark the waivers created for a reference as reversed (release void).
     * Records are never deleted so the audit trail stays complete.
     */
    function reverse_loan_waivers($LID, $ref_lid = null, $note = '') {
        if (!$this->db->table_exists('loan_waiver_log')) {
            return 0;
        }
        $pin = current_user()->PIN;
        $this->db->where('PIN', $pin)->where('LID', $LID);
        if ($ref_lid !== null && $ref_lid !== '') {
            $this->db->where('ref_lid', $ref_lid);
        }
        $this->db->where_in('status', array('pending', 'approved'));
        $rows = $this->db->get('loan_waiver_log')->result();
        foreach ($rows as $row) {
            $reason_note = trim((string) $row->reason_note);
            $this->db->where('id', $row->id)->where('PIN', $pin)->update('loan_waiver_log', array(
                'status' => 'reversed',
                'reason_note' => substr(trim($reason_note . ' | Reversed ' . date('Y-m-d') . ($note !== '' ? ': ' . $note : '')), 0, 255),
            ));
        }
        return count($rows);
    }

    /**
     * Mark every waiver queued for a release reference (the new loan LID) as
     * reversed. A release can waive penalty/interest on several old loans, so
     * this filters on ref_lid alone — reverse_loan_waivers() scopes by LID and
     * would miss them. Records are never deleted so the audit trail stays complete.
     *
     * @return int number of rows reversed
     */
    function reverse_release_waivers($ref_lid, $note = '') {
        if (!$this->db->table_exists('loan_waiver_log')) {
            return 0;
        }
        $ref_lid = trim((string) $ref_lid);
        if ($ref_lid === '') {
            return 0;
        }
        $pin = current_user()->PIN;
        $rows = $this->db->where('PIN', $pin)
            ->where('ref_lid', $ref_lid)
            ->where_in('status', array('pending', 'approved'))
            ->get('loan_waiver_log')
            ->result();
        foreach ($rows as $row) {
            $reason_note = trim((string) $row->reason_note);
            $this->db->where('id', $row->id)->where('PIN', $pin)->update('loan_waiver_log', array(
                'status' => 'reversed',
                'reason_note' => substr(trim($reason_note . ' | Reversed ' . date('Y-m-d') . ($note !== '' ? ': ' . $note : '')), 0, 255),
            ));
        }
        return count($rows);
    }

    /**
     * Return the approved waiver total for a component, optionally restricted
     * to the waivers created by one reference (release or receipt).
     */
    function approved_waiver_total($LID, $waiver_type = null, $ref_lid = null) {
        if (!$this->db->table_exists('loan_waiver_log')) {
            return 0.0;
        }
        $pin = current_user()->PIN;
        $this->db->select('COALESCE(SUM(waived), 0) AS total', FALSE);
        $this->db->where('PIN', $pin)->where('LID', $LID);
        if ($waiver_type !== null && $waiver_type !== '') {
            $this->db->where('waiver_type', $waiver_type);
        }
        if ($ref_lid !== null && $ref_lid !== '') {
            $this->db->where('ref_lid', $ref_lid);
        }
        $this->db->where('status', 'approved');
        $row = $this->db->get('loan_waiver_log')->row();
        return $row ? round((float) $row->total, 2) : 0.0;
    }

    /* =========================================================================
     * Printable loan forms: TPSTEMPC-12 (Application for Loan),
     * TPSTEMPC-13 (Co-Makers Statement & Promissory Note) and
     * TPSTEMPC-13 (Pledge & Authority).
     *
     * Only the values that cannot be derived (PASSBOOK No., MIGS, consumer
     * balance, Net Pay overrides, ...) are stored, in loan_contract_formdata.
     * Everything else is resolved live by loan_form_prefill() so the forms
     * always follow the loan/member/schedule records.
     * ========================================================================= */

    /**
     * Create the override table on first use (idempotent).
     */
    function ensure_loan_form_data_table() {
        if ($this->db->table_exists('loan_contract_formdata')) {
            return true;
        }

        $this->db->query(
            "CREATE TABLE IF NOT EXISTS `loan_contract_formdata` (
                `id` INT NOT NULL AUTO_INCREMENT,
                `LID` VARCHAR(100) NOT NULL,
                `PIN` VARCHAR(50) NOT NULL,
                `form_code` VARCHAR(40) NOT NULL,
                `field_key` VARCHAR(120) NOT NULL,
                `field_value` TEXT NULL,
                `updatedby` INT NULL DEFAULT NULL,
                `updatedon` DATETIME NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `loan_formdata_key` (`PIN`, `LID`, `form_code`, `field_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8"
        );

        return $this->db->table_exists('loan_contract_formdata');
    }

    /**
     * Saved overrides of one loan, grouped by form code.
     *
     * @return array array($form_code => array($field_key => $field_value))
     */
    function get_loan_form_data($LID, $pin = null) {
        $pin = $pin ? $pin : current_user()->PIN;
        $LID = trim((string) $LID);
        $out = array();
        if ($LID === '' || !$this->db->table_exists('loan_contract_formdata')) {
            return $out;
        }

        $rows = $this->db->query(
            'SELECT form_code, field_key, field_value FROM loan_contract_formdata WHERE PIN = ? AND LID = ?',
            array($pin, $LID)
        )->result();

        foreach ($rows as $row) {
            $code = trim((string) $row->form_code);
            if (!isset($out[$code])) {
                $out[$code] = array();
            }
            $out[$code][trim((string) $row->field_key)] = (string) $row->field_value;
        }

        return $out;
    }

    /**
     * Save (upsert) the given fields of one form of one loan.
     * Only the submitted keys are written, so a panel that submits a subset of
     * the fields never clears the rest. A blank value is stored too, which keeps
     * a cleared field blank on the printed form instead of restoring the derived
     * value (use delete_loan_form_data() for that).
     *
     * @param array $values array($field_key => $value)
     * @return bool
     */
    function save_loan_form_data($LID, $form_code, $values, $pin = null, $updatedby = null) {
        $pin = $pin ? $pin : current_user()->PIN;
        $LID = trim((string) $LID);
        $form_code = trim((string) $form_code);
        if ($LID === '' || $form_code === '' || !is_array($values)) {
            return false;
        }
        if (!$this->ensure_loan_form_data_table()) {
            return false;
        }
        if ($updatedby === null) {
            $user = function_exists('current_user') ? current_user() : null;
            $updatedby = ($user && isset($user->id)) ? $user->id : null;
        }

        $now = date('Y-m-d H:i:s');
        $batch = array();
        foreach ($values as $key => $value) {
            $key = trim((string) $key);
            if ($key === '') {
                continue;
            }
            if (strlen($key) > 120) {
                $key = substr($key, 0, 120);
            }
            $batch[] = array(
                'LID' => $LID,
                'PIN' => $pin,
                'form_code' => $form_code,
                'field_key' => $key,
                'field_value' => is_array($value) ? '' : (string) $value,
                'updatedby' => $updatedby,
                'updatedon' => $now,
            );
        }

        $this->db->trans_start();
        if (!empty($batch)) {
            $saved_keys = array();
            foreach ($batch as $row) {
                $saved_keys[] = $row['field_key'];
            }
            $this->db->where('PIN', $pin)->where('LID', $LID)->where('form_code', $form_code)
                ->where_in('field_key', $saved_keys)
                ->delete('loan_contract_formdata');
            $this->db->insert_batch('loan_contract_formdata', $batch);
        }
        $this->db->trans_complete();

        return $this->db->trans_status() !== FALSE;
    }

    /**
     * Drop the saved overrides of one loan; pass a form code to limit it to a
     * single form and/or $keys to limit it to specific field keys. The forms
     * fall back to the derived values afterwards.
     */
    function delete_loan_form_data($LID, $form_code = null, $pin = null, $keys = null) {
        $pin = $pin ? $pin : current_user()->PIN;
        if (!$this->db->table_exists('loan_contract_formdata')) {
            return true;
        }
        $this->db->where('PIN', $pin)->where('LID', $LID);
        if ($form_code !== null && trim((string) $form_code) !== '') {
            $this->db->where('form_code', trim((string) $form_code));
        }
        if (is_array($keys)) {
            if (empty($keys)) {
                return true;
            }
            $this->db->where_in('field_key', $keys);
        }
        return $this->db->delete('loan_contract_formdata');
    }

    /**
     * Everything the printable forms need, resolved once for both the on-screen
     * "Loan Forms" tab and the TCPDF output. Saved overrides win over derived
     * values.
     *
     * @return array|null null when the loan does not exist for the current PIN
     */
    function loan_form_prefill($LID, $pin = null) {
        $pin = $pin ? $pin : current_user()->PIN;
        $LID = trim((string) $LID);

        $loan = $this->loan_info($LID)->row();
        if (!$loan) {
            return null;
        }

        $this->load->model('member_model');
        $this->load->model('setting_model');

        $member = $this->member_model->member_basic_info(null, $loan->PID, $loan->member_id)->row();
        $contact = $this->member_model->member_contact($loan->PID);
        $nextkin = $this->member_model->member_nextkin($loan->PID);
        $product = $this->setting_model->loanproduct($loan->product_type)->row();

        // Maker + co-makers ------------------------------------------------
        $maker = $this->_loan_form_person($loan->PID, $LID, '');
        $co_makers = array();
        foreach ($this->get_guarantor(null, $LID)->result() as $guarantor) {
            $co_makers[] = $this->_loan_form_person(
                $guarantor->PID,
                $LID,
                isset($guarantor->declaration) ? $guarantor->declaration : ''
            );
        }

        // Release / schedule ---------------------------------------------
        $release = null;
        if ($this->db->table_exists('loan_contract_disburse')) {
            $release = $this->db->where('LID', $LID)->where('PIN', $pin)
                ->order_by('createdon', 'DESC')->limit(1)
                ->get('loan_contract_disburse')->row();
        }
        $release_date = ($release && !empty($release->disbursedate)) ? $release->disbursedate : '';
        $pn_no = ($release && !empty($release->disburse_no)) ? trim((string) $release->disburse_no) : $LID;

        $first_due = '';
        $last_due = '';
        if ($this->db->table_exists('loan_contract_repayment_schedule')) {
            $row = $this->db->query(
                'SELECT MIN(repaydate) AS first_due, MAX(repaydate) AS last_due
                 FROM loan_contract_repayment_schedule WHERE PIN = ? AND LID = ?',
                array($pin, $LID)
            )->row();
            if ($row) {
                $first_due = !empty($row->first_due) ? $row->first_due : '';
                $last_due = !empty($row->last_due) ? $row->last_due : '';
            }
        }
        $schedule = array('first_due' => $first_due, 'last_due' => $last_due, 'release_date' => $release_date, 'pn_no' => $pn_no);

        $signatories = $this->_loan_form_signatories($LID);

        $defaults = array(
            'application' => $this->_loan_form_values_application($loan, $product, $maker, $co_makers, $signatories),
            'comakers' => $this->_loan_form_values_comakers($loan, $product, $maker, $co_makers, $schedule),
            'pledge' => $this->_loan_form_values_pledge($loan, $maker, $co_makers, $schedule),
            'disclosure' => $this->_loan_form_values_disclosure($loan, $maker, $signatories, $schedule, $release, $LID, $pin),
        );

        $saved = $this->get_loan_form_data($LID, $pin);
        $values = array();
        foreach ($defaults as $form_code => $form_defaults) {
            $overrides = isset($saved[$form_code]) && is_array($saved[$form_code]) ? $saved[$form_code] : array();
            $values[$form_code] = array_merge($form_defaults, $overrides);
        }

        return array(
            'LID' => $LID,
            'loan' => $loan,
            'member' => $member,
            'contact' => $contact,
            'nextkin' => $nextkin,
            'product' => $product,
            'release' => $release,
            'schedule' => $schedule,
            'signatories' => $signatories,
            'maker' => $maker,
            'co_makers' => $co_makers,
            'member_name' => ($member && isset($maker['name'])) ? $maker['name'] : '',
            'values' => $values,
            'saved' => $saved,
            'has_overrides' => !empty($saved),
        );
    }

    /**
     * Resolved person block shared by the maker and the co-makers.
     */
    private function _loan_form_person($pid, $exclude_LID = null, $assets = '') {
        $this->load->model('member_model');
        $this->load->model('finance_model');
        $this->load->model('contribution_model');

        $person = $this->member_model->member_basic_info(null, $pid)->row();
        $contact = $this->member_model->member_contact($pid);
        $nextkin = $this->member_model->member_nextkin($pid);

        $member_id = ($person && !empty($person->member_id)) ? $person->member_id : '';
        $name = $person ? trim($person->firstname . ' ' . $person->middlename . ' ' . $person->lastname) : '';
        $name = preg_replace('/\s+/', ' ', $name);

        $address = '';
        if ($contact) {
            foreach (array('physicaladdress', 'postaladdress', 'officeaddress') as $field) {
                if (!empty($contact->$field)) {
                    $address = trim($contact->$field);
                    break;
                }
            }
        }

        $annual_income = ($contact && isset($contact->annualincome) && is_numeric($contact->annualincome))
            ? (float) $contact->annualincome : 0;

        $cbu = 0;
        $cbu_row = $this->contribution_model->contribution_balance($pid, $member_id);
        if ($cbu_row && isset($cbu_row->balance)) {
            $cbu = (float) $cbu_row->balance;
        }

        $savings = 0;
        foreach ($this->finance_model->list_member_saving_accounts($pid, $member_id) as $account) {
            $savings += isset($account->balance) ? (float) $account->balance : 0;
        }

        $loan_balance = 0;
        foreach ($this->get_offsetable_loans($pid, $exclude_LID) as $open) {
            $loan_balance += isset($open->total_outstanding) ? (float) $open->total_outstanding : 0;
        }

        $spouse = '';
        $spouse_occupation = '';
        if ($nextkin && !empty($nextkin->name) && isset($nextkin->relationship)
                && strcasecmp(trim($nextkin->relationship), 'Spouse') === 0) {
            $spouse = trim($nextkin->name);
            $spouse_occupation = !empty($nextkin->sourceofincome) ? trim($nextkin->sourceofincome) : '';
        }

        return array(
            'PID' => $pid,
            'member_id' => $member_id,
            'name' => $name,
            'address' => $address,
            'employer' => ($contact && !empty($contact->officeaddress)) ? trim($contact->officeaddress) : '',
            'station' => ($contact && !empty($contact->assignedschool)) ? trim($contact->assignedschool) : '',
            'position' => ($contact && !empty($contact->occupation)) ? trim($contact->occupation) : '',
            'salary' => ($contact && !empty($contact->salary_grade)) ? trim($contact->salary_grade) : '',
            'net_pay' => ($annual_income > 0) ? number_format($annual_income / 12, 2, '.', ',') : '',
            'dependents' => ($contact && isset($contact->dependents) && $contact->dependents !== '') ? $contact->dependents : '',
            'spouse' => $spouse,
            'spouse_occupation' => $spouse_occupation,
            'cbu' => ($cbu > 0) ? number_format($cbu, 2, '.', ',') : '',
            'savings' => ($savings > 0) ? number_format($savings, 2, '.', ',') : '',
            'loan_balance' => ($loan_balance > 0) ? number_format($loan_balance, 2, '.', ',') : '',
            'collateral' => trim((string) $assets),
        );
    }

    /**
     * Loan officer (evaluator) + approval signatories, usable as defaults for
     * the signature blocks of the application form.
     */
    private function _loan_form_signatories($LID) {
        $out = array('loan_officer' => '', 'treasurer' => '', 'crecom_chairman' => '', 'manager' => '', 'chairman' => '');

        if ($this->db->table_exists('loan_contract_evaluation')) {
            foreach ($this->loan_evaluation_history($LID)->result() as $row) {
                if ((string) $row->status === '1') {
                    $out['loan_officer'] = trim($row->first_name . ' ' . $row->last_name);
                    break;
                }
            }
        }

        if ($this->db->table_exists('loan_contract_approve')) {
            $approvers = array();
            $history = array_reverse($this->loan_approval_history($LID)->result());
            foreach ($history as $row) {
                if ((string) $row->status !== '4' && (string) $row->status !== '9') {
                    continue;
                }
                $name = trim($row->first_name . ' ' . $row->last_name);
                if ($name !== '' && !in_array($name, $approvers)) {
                    $approvers[] = $name;
                }
            }
            $order = array('treasurer', 'crecom_chairman', 'manager', 'chairman');
            foreach ($order as $index => $role) {
                if (isset($approvers[$index])) {
                    $out[$role] = $approvers[$index];
                }
            }
        }

        return $out;
    }

    /**
     * TPSTEMPC-12 - Application for Loan fields.
     */
    private function _loan_form_values_application($loan, $product, $maker, $co_makers, $signatories) {
        $loan_types = array(
            'salary' => 'Salary Loan',
            'supervise' => 'Supervise Loan',
            'bonus' => 'Bonus Loan',
            'cashadvance' => 'Cash Advance',
            'emergency' => 'Emergency Loan',
            'gadget' => 'Gadget Loan',
            'car' => 'Car Loan',
        );

        $product_name = ($product && !empty($product->name)) ? trim((string) $product->name) : '';
        $matched = '';
        if ($product_name !== '') {
            $haystack = strtolower($product_name);
            foreach ($loan_types as $key => $label) {
                $needle = str_replace(' loan', '', strtolower($label));
                if ($needle !== '' && strpos($haystack, $needle) !== false) {
                    $matched = $key;
                    break;
                }
            }
        }

        $values = array(
            'loan_type_others' => ($matched === '' && $product_name !== '') ? $product_name : '',
            'passbook_no' => '',
            'date' => $this->_loan_form_date(isset($loan->applicationdate) ? $loan->applicationdate : ''),
            'amount' => number_format((float) $loan->basic_amount, 2, '.', ','),
            'period' => (string) $loan->number_istallment,
            'monthly_installment' => number_format((float) $loan->installment_amount, 2, '.', ','),
            'purpose' => trim((string) $loan->loan_purpose),
            'co_makers_security' => '',
            'maker_cbu' => $maker['cbu'],
            'maker_savings' => $maker['savings'],
            'maker_collateral' => '',
            'maker_loan_balance' => $maker['loan_balance'],
            'maker_consumer_balance' => '',
            'maker_migs' => '',
            'maker_other_info' => $maker['member_id'],
            'sign_loan_officer' => $signatories['loan_officer'],
            'sign_treasurer' => $signatories['treasurer'],
            'sign_crecom_chairman' => $signatories['crecom_chairman'],
            'sign_manager' => $signatories['manager'],
            'sign_chairman' => $signatories['chairman'],
        );
        foreach ($loan_types as $key => $label) {
            $values['loan_type_' . $key] = ($matched === $key) ? '1' : '';
        }

        $security = array();
        foreach ($co_makers as $index => $co_maker) {
            $slot = $index + 1;
            $values['comaker' . $slot . '_cbu'] = $co_maker['cbu'];
            $values['comaker' . $slot . '_savings'] = $co_maker['savings'];
            $values['comaker' . $slot . '_collateral'] = $co_maker['collateral'];
            $values['comaker' . $slot . '_loan_balance'] = $co_maker['loan_balance'];
            $values['comaker' . $slot . '_consumer_balance'] = '';
            $values['comaker' . $slot . '_migs'] = '';
            $values['comaker' . $slot . '_other_info'] = $co_maker['member_id'];

            $piece = 'Co-Maker ' . $slot . ': ' . $co_maker['name'];
            if ($co_maker['collateral'] !== '') {
                $piece .= ' (' . $co_maker['collateral'] . ')';
            }
            $security[] = $piece;
        }
        $values['co_makers_security'] = implode('; ', $security);

        return $values;
    }

    /**
     * TPSTEMPC-13 - Co-Makers Statement + Promissory Note fields.
     */
    private function _loan_form_values_comakers($loan, $product, $maker, $co_makers, $schedule) {
        $values = array(
            'date' => date('d-m-Y'),
            'amount' => number_format((float) $loan->basic_amount, 2, '.', ','),
            'date_released' => $this->_loan_form_date($schedule['release_date']),
            'date_due' => $this->_loan_form_date($schedule['last_due']),
            'pn_no' => $schedule['pn_no'],
            'pn_amount' => number_format((float) $loan->basic_amount, 2, '.', ','),
            'pn_interest_rate' => rtrim(rtrim(number_format((float) $loan->rate, 2, '.', ''), '0'), '.'),
            'pn_installments' => (string) $loan->number_istallment,
            'pn_monthly' => number_format((float) $loan->installment_amount, 2, '.', ','),
            'pn_penalty_rate' => '2',
            'pn_pay_start' => $this->_loan_form_date($schedule['first_due']),
            'pn_pay_end' => $this->_loan_form_date($schedule['last_due']),
            'maker_name' => $maker['name'],
            'maker_address' => $maker['address'],
            'remarks' => '',
        );

        if ($product && isset($product->penalt_percentage) && is_numeric($product->penalt_percentage)
                && (float) $product->penalt_percentage > 0) {
            $values['pn_penalty_rate'] = rtrim(rtrim(number_format((float) $product->penalt_percentage, 2, '.', ''), '0'), '.');
        }

        for ($slot = 1; $slot <= 2; $slot++) {
            $co_maker = isset($co_makers[$slot - 1]) ? $co_makers[$slot - 1] : null;
            $values['comaker' . $slot . '_name'] = $co_maker ? $co_maker['name'] : '';
            $values['comaker' . $slot . '_address'] = $co_maker ? $co_maker['address'] : '';
            $values['comaker' . $slot . '_employer'] = $co_maker ? $co_maker['employer'] : '';
            $values['comaker' . $slot . '_station'] = $co_maker ? $co_maker['station'] : '';
            $values['comaker' . $slot . '_position'] = $co_maker ? $co_maker['position'] : '';
            $values['comaker' . $slot . '_salary'] = $co_maker ? $co_maker['salary'] : '';
            $values['comaker' . $slot . '_net_pay'] = $co_maker ? $co_maker['net_pay'] : '';
            $values['comaker' . $slot . '_obligation_loan'] = $co_maker ? $co_maker['loan_balance'] : '';
            $values['comaker' . $slot . '_obligation_consumer'] = '';
            $values['comaker' . $slot . '_spouse'] = $co_maker ? $co_maker['spouse'] : '';
            $values['comaker' . $slot . '_spouse_occupation'] = $co_maker ? $co_maker['spouse_occupation'] : '';
            $values['comaker' . $slot . '_dependents'] = $co_maker ? $co_maker['dependents'] : '';
        }

        return $values;
    }

    /**
     * TPSTEMPC-13 - Pledge & Authority fields.
     */
    private function _loan_form_values_pledge($loan, $maker, $co_makers, $schedule) {
        $note_date = $schedule['release_date'] !== '' ? $schedule['release_date'] : (isset($loan->applicationdate) ? $loan->applicationdate : '');

        return array(
            'date' => date('d-m-Y'),
            'note_date' => $this->_loan_form_date($note_date),
            'note_year' => ($note_date !== '' && strtotime($note_date)) ? date('y', strtotime($note_date)) : '',
            'note_amount' => number_format((float) $loan->basic_amount, 2, '.', ','),
            'authority_amount' => number_format((float) $loan->basic_amount, 2, '.', ','),
            'maker_name' => $maker['name'],
            'comaker1_name' => isset($co_makers[0]) ? $co_makers[0]['name'] : '',
            'comaker2_name' => isset($co_makers[1]) ? $co_makers[1]['name'] : '',
            'spouse_name' => $maker['spouse'],
        );
    }

    /**
     * d-m-Y for a stored Y-m-d, '' when empty/invalid.
     */
    private function _loan_form_date($date) {
        $date = trim((string) $date);
        if ($date === '' || strpos($date, '0000-00-00') === 0) {
            return '';
        }
        return format_date($date, false);
    }

    /**
     * Money for a form field: formatted with thousands separators, '' when zero
     * (an empty cell reads better on a form than 0.00).
     */
    private function _loan_form_money($value) {
        $value = (float) $value;
        return ($value > 0.009) ? number_format($value, 2, '.', ',') : '';
    }

    /**
     * Proceeds deductions entered on the loan release worksheet, matched by GL
     * account against the coop's default deduction lines, plus the old loans
     * settled by offset.
     *
     * @return array deduction keys, 'financed_charges' (sum) and 'loan_balance'
     */
    private function _loan_form_release_figures($LID, $pin, $release) {
        $out = array(
            'filing_fee' => '',
            'service_fee' => '',
            'savings_deposit' => '',
            'paid_up_share' => '',
            'insurance' => '',
            'financed_charges' => '',
            'loan_balance' => '',
        );

        $key_by_account = array();
        if (function_exists('loan_disbursement_default_deductions')) {
            foreach (loan_disbursement_default_deductions() as $deduction) {
                $key_by_account[(string) $deduction['account']] = $deduction['key'];
            }
        }

        $charges = 0.0;
        foreach ($this->get_disbursement_gl_items($LID, $pin) as $item) {
            $account = (string) $item['account'];
            if (!isset($key_by_account[$account])) {
                continue;
            }
            $amount = ($item['credit'] > 0) ? (float) $item['credit'] : (float) $item['debit'];
            if ($amount <= 0.009) {
                continue;
            }
            $out[$key_by_account[$account]] = $this->_loan_form_money($amount);
            $charges += $amount;
        }
        $out['financed_charges'] = $this->_loan_form_money($charges);

        // Old loans settled from this release. The total is written by
        // Loan::loan_disburse_entry() on the release comment as
        // "| Offset: LID1, LID2 (Total 1,234.00)" and is the only persisted amount.
        if ($release && !empty($release->comment)
                && preg_match('/\(Total\s+([0-9][0-9,]*(?:\.[0-9]{1,2})?)\)/i', (string) $release->comment, $match)) {
            $out['loan_balance'] = $this->_loan_form_money((float) str_replace(',', '', $match[1]));
        }

        return $out;
    }

    /**
     * Disclosure Statement fields (no form number on the document itself).
     *
     * The statement is the release journal from the member's point of view: the
     * DEBIT side carries the loan granted, the CREDIT side the itemised
     * deductions and the net proceeds, so the two columns balance.
     */
    private function _loan_form_values_disclosure($loan, $maker, $signatories, $schedule, $release, $LID, $pin) {
        $figures = $this->_loan_form_release_figures($LID, $pin, $release);

        $amount = (float) $loan->basic_amount;
        $charges = (float) str_replace(',', '', $figures['financed_charges']);
        $offset = (float) str_replace(',', '', $figures['loan_balance']);
        $interest = (isset($loan->total_interest_amount) && (float) $loan->total_interest_amount > 0)
            ? (float) $loan->total_interest_amount : 0;

        // Total deductions = itemised charges + the offset of the old loan(s).
        $total_deductions = $charges + $offset;

        $release_date = !empty($schedule['release_date']) ? $schedule['release_date'] : (isset($loan->applicationdate) ? $loan->applicationdate : '');

        return array(
            'payee' => $maker['name'],
            'address' => $maker['address'],
            'no' => $schedule['pn_no'],
            'date' => $this->_loan_form_date($release_date),
            'loan_granted_dr' => $this->_loan_form_money($amount),
            'loan_granted_cr' => '',
            'financed_charges_dr' => '',
            'financed_charges_cr' => '',
            'interest_dr' => '',
            'interest_cr' => $this->_loan_form_money($interest),
            'filing_fee_dr' => '',
            'filing_fee_cr' => $figures['filing_fee'],
            'service_fee_dr' => '',
            'service_fee_cr' => $figures['service_fee'],
            'savings_deposit_dr' => '',
            'savings_deposit_cr' => $figures['savings_deposit'],
            'paid_up_share_dr' => '',
            'paid_up_share_cr' => $figures['paid_up_share'],
            'insurance_dr' => '',
            'insurance_cr' => $figures['insurance'],
            'loan_balance_dr' => '',
            'loan_balance_cr' => $figures['loan_balance'],
            'others_dr' => '',
            'others_cr' => '',
            'total_deductions_dr' => '',
            'total_deductions_cr' => $this->_loan_form_money($total_deductions),
            'net_proceeds_dr' => '',
            'net_proceeds_cr' => $this->_loan_form_money($amount - $total_deductions),
            'loan_officer' => $signatories['loan_officer'],
            'manager_chairman' => $signatories['manager'],
            'payee_conforme' => $maker['name'],
        );
    }

    function get_pending_release($LID, $pin = null) {
        $pin = $pin ? $pin : current_user()->PIN;
        $this->ensure_release_workflow_columns();
        // Use where_in (not or_where) so LID/PIN stay required — or_where without
        // grouping used to match any draft row in the table and block every Release click.
        $this->db->where('LID', $LID);
        $this->db->where('PIN', $pin);
        $this->db->where_in('release_status', array('pending', 'draft'));
        $this->db->order_by('disbursedate', 'DESC');
        $this->db->limit(1);
        return $this->db->get('loan_contract_disburse')->row();
    }

    function save_pending_release($LID, $row_data, $line_items) {
        $pin = current_user()->PIN;
        $this->ensure_release_workflow_columns();
        $existing = $this->get_pending_release($LID, $pin);
        $keep_cash_receipt_id = null;
        $keep_release_status = 'pending';
        if ($existing) {
            // Keep an unposted restructuring OR link so worksheet edits can sync
            // into the same cash receipt instead of orphaning it.
            if (!empty($existing->cash_receipt_id) && empty($existing->cash_disbursement_id)) {
                $this->load->model('cash_receipt_model');
                $cr_id = (int) $existing->cash_receipt_id;
                if ($cr_id > 0 && !$this->cash_receipt_model->is_receipt_posted_to_gl($cr_id)) {
                    $keep_cash_receipt_id = $cr_id;
                    $keep_release_status = 'draft';
                }
            }
            // The previous worksheet's waivers are no longer part of the deal.
            // Reusing the same ref_lid would otherwise strand a pending row and
            // permanently block the payout gate in cash_disbursement.
            $this->reverse_release_waivers($LID, 'Release worksheet replaced');
            $this->db->where('LID', $LID);
            $this->db->where('PIN', $pin);
            $this->db->where_in('release_status', array('pending', 'draft'));
            $this->db->delete('loan_contract_disburse');
        }
        $row_data['release_status'] = $keep_release_status;
        $row_data['cash_disbursement_id'] = null;
        $row_data['payout_journal_entry_id'] = null;
        $row_data['payout_completed_at'] = null;
        if ($this->db->query("SHOW COLUMNS FROM loan_contract_disburse LIKE 'cash_receipt_id'")->row()) {
            $row_data['cash_receipt_id'] = $keep_cash_receipt_id;
        }
        $this->db->insert('loan_contract_disburse', $row_data);
        $this->save_disbursement_gl_items($LID, $pin, $line_items);
        if ($keep_cash_receipt_id) {
            $this->sync_restructure_cash_receipt_from_worksheet($keep_cash_receipt_id, $LID, $row_data, $line_items);
        }
        return $this->db->affected_rows() >= 0;
    }

    /**
     * Copy the release worksheet lines onto the linked unposted restructuring OR.
     */
    function sync_restructure_cash_receipt_from_worksheet($cash_receipt_id, $LID, $release_row, $line_items) {
        $this->load->model('cash_receipt_model');
        $this->load->helper('loan_restructure');
        $cash_receipt_id = (int) $cash_receipt_id;
        if ($cash_receipt_id <= 0 || $this->cash_receipt_model->is_receipt_posted_to_gl($cash_receipt_id)) {
            return false;
        }
        $receipt = $this->cash_receipt_model->get_cash_receipt($cash_receipt_id);
        if (!$receipt || (isset($receipt->received_from_type) && $receipt->received_from_type !== 'loan_restructure')) {
            return false;
        }
        $stored = array();
        foreach ((array) $line_items as $line) {
            $debit = isset($line['debit']) ? round((float) $line['debit'], 2) : 0.0;
            $credit = isset($line['credit']) ? round((float) $line['credit'], 2) : 0.0;
            if ($debit <= 0.009 && $credit <= 0.009) {
                continue;
            }
            $stored[] = array(
                'account' => isset($line['account']) ? $line['account'] : '',
                'debit' => $debit,
                'credit' => $credit,
                'amount' => round($debit + $credit, 2),
                'description' => isset($line['description']) ? $line['description'] : '',
            );
        }
        $receipt_data = array(
            'receipt_date' => !empty($release_row['disbursedate']) ? $release_row['disbursedate'] : $receipt->receipt_date,
            'payment_method' => !empty($release_row['payment_method']) ? $release_row['payment_method'] : $receipt->payment_method,
            'loan_release_lid' => $LID,
            'received_from_type' => 'loan_restructure',
            'total_amount' => restructure_cash_in_from_lines($stored),
            'updated_at' => date('Y-m-d H:i:s'),
        );
        return $this->cash_receipt_model->update_cash_receipt($cash_receipt_id, $receipt_data, $stored);
    }

    function link_pending_release_to_cash_disbursement($LID, $cash_disbursement_id) {
        $pin = current_user()->PIN;
        $this->ensure_release_workflow_columns();
        $this->db->where('LID', $LID)
            ->where('PIN', $pin)
            ->where_in('release_status', array('pending', 'draft'))
            ->update('loan_contract_disburse', array(
                'release_status' => 'draft',
                'cash_disbursement_id' => (int) $cash_disbursement_id,
            ));
        return $this->db->affected_rows() >= 0;
    }

    function unlink_pending_release_cash_disbursement($cash_disbursement_id) {
        $pin = current_user()->PIN;
        $this->ensure_release_workflow_columns();
        $this->db->where('PIN', $pin)
            ->where('cash_disbursement_id', (int) $cash_disbursement_id)
            ->where('release_status', 'draft')
            ->update('loan_contract_disburse', array(
                'release_status' => 'pending',
                'cash_disbursement_id' => null,
            ));
        return $this->db->affected_rows() >= 0;
    }

    /**
     * Ensure loan_status rows used by cancel / mixed rejection labels exist.
     * Local DB historically had 0–6 only; helper already maps 7/8/9.
     */
    function ensure_loan_cancel_status_codes() {
        if (!$this->db->table_exists('loan_status')) {
            return;
        }
        $needed = array(
            7 => 'Evaluated && Rejected',
            8 => 'Accepted && Rejected',
            9 => 'Accepted && Disbursed',
        );
        foreach ($needed as $code => $name) {
            $exists = $this->db->where('code', $code)->limit(1)->get('loan_status')->row();
            if (!$exists) {
                $this->db->insert('loan_status', array('code' => $code, 'name' => $name));
            }
        }
    }

    /**
     * Cancel an Accepted loan that is not yet disbursed (Pending Release / Released not posted).
     * Sets status/approval to 8 (Accepted && Rejected). Deletes pending release worksheet if any.
     * Blocks when release is linked to a Cash Disbursement (draft).
     *
     * @return array{success:bool,message:string}
     */
    function cancel_pending_release_loan($LID, $comment) {
        $this->lang->load('loan');
        $pin = current_user()->PIN;
        $LID = trim((string) $LID);
        $comment = trim((string) $comment);

        if ($LID === '') {
            return array(
                'success' => false,
                'message' => $this->_loan_lang_message('loan_evaluation_error', 'Invalid loan.'),
            );
        }
        if ($comment === '') {
            return array(
                'success' => false,
                'message' => $this->_loan_lang_message(
                    'loan_cancel_comment_required',
                    'A comment is required to cancel this loan.'
                ),
            );
        }

        $loan = $this->db->where('LID', $LID)->where('PIN', $pin)->get('loan_contract')->row();
        if (!$loan) {
            return array(
                'success' => false,
                'message' => $this->_loan_lang_message(
                    'loan_cancel_not_eligible',
                    'This loan cannot be cancelled. Only accepted, undisbursed loans can be cancelled.'
                ),
            );
        }

        $status = (string) $loan->status;
        $disburse_zero = ((string) $loan->disburse === '0' || (int) $loan->disburse === 0);
        if (!in_array($status, array('4', '6', '9'), true) || !$disburse_zero) {
            return array(
                'success' => false,
                'message' => $this->_loan_lang_message(
                    'loan_cancel_not_eligible',
                    'This loan cannot be cancelled. Only accepted, undisbursed loans can be cancelled.'
                ),
            );
        }

        $this->ensure_release_workflow_columns();
        $open_release = $this->get_pending_release($LID, $pin);
        if ($open_release && isset($open_release->release_status) && $open_release->release_status === 'draft') {
            $cd_note = !empty($open_release->cash_disbursement_id)
                ? (' (Cash Disbursement ID ' . (int) $open_release->cash_disbursement_id . ')')
                : '';
            return array(
                'success' => false,
                'message' => $this->_loan_lang_message(
                    'loan_cancel_cd_linked',
                    'This loan release is linked to a Cash Disbursement. Delete the unposted Cash Disbursement in Finance first, then cancel the loan.'
                ) . $cd_note,
            );
        }

        $this->ensure_loan_cancel_status_codes();
        $this->db->trans_start();

        if ($open_release && isset($open_release->release_status) && $open_release->release_status === 'pending') {
            $this->reverse_release_waivers($LID, 'Loan cancelled');
            if ($this->db->table_exists('loan_disbursement_gl_items')) {
                $this->db->where('LID', $LID)->where('PIN', $pin)->delete('loan_disbursement_gl_items');
            }
            $this->db->where('LID', $LID)
                ->where('PIN', $pin)
                ->where('release_status', 'pending')
                ->delete('loan_contract_disburse');
        }

        $this->db->insert('loan_contract_approve', array(
            'LID' => $LID,
            'status' => 8,
            'comment' => $comment,
            'createdby' => current_user()->id,
            'PIN' => $pin,
        ));

        $this->db->where('LID', $LID)->where('PIN', $pin)->update('loan_contract', array(
            'status' => 8,
            'approval' => 8,
        ));

        $this->db->trans_complete();
        if ($this->db->trans_status() === FALSE) {
            return array(
                'success' => false,
                'message' => $this->_loan_lang_message(
                    'loan_cancel_fail',
                    'Failed to cancel the loan. Please try again.'
                ),
            );
        }

        return array(
            'success' => true,
            'message' => $this->_loan_lang_message(
                'loan_cancel_success',
                'Loan cancelled. Status is now Accepted && Rejected.'
            ),
        );
    }

    function get_member_pending_releases($pid) {
        $pin = current_user()->PIN;
        $this->ensure_release_workflow_columns();
        if ($pid === null || $pid === '') {
            return array();
        }
        $sql = "SELECT lcd.LID, lcd.disbursedate, lcd.comment, lcd.disburse_no, lcd.payment_method,
                       lcd.release_status, lcd.cash_disbursement_id,
                       lcd.offset_loan_ids,
                       lc.basic_amount, lc.member_id, lc.PID, lc.product_type, lc.installment_amount,
                       lp.name AS product_name,
                       m.firstname, m.middlename, m.lastname
                FROM loan_contract_disburse lcd
                INNER JOIN loan_contract lc ON lc.LID = lcd.LID AND lc.PIN = lcd.PIN
                LEFT JOIN loan_product lp ON lp.id = lc.product_type AND lp.PIN = lc.PIN
                LEFT JOIN members m ON m.PID = lc.PID AND m.PIN = lc.PIN
                WHERE lcd.PIN = ?
                  AND lc.PID = ?
                  AND lcd.release_status IN ('pending', 'draft')
                ORDER BY lcd.disbursedate DESC, lcd.LID DESC";
        $rows = $this->db->query($sql, array($pin, $pid))->result();
        return $this->_enrich_pending_release_rows($rows, $pin);
    }

    /**
     * Search / list loan releases waiting for Cash Disbursement (release_status=pending).
     * Empty $key returns the pending list (for display). Optionally include the draft
     * linked to $include_draft_for_cd_id (edit of the same CD only).
     */
    function search_pending_releases($key, $limit = 20, $include_draft_for_cd_id = null) {
        $pin = current_user()->PIN;
        $this->ensure_release_workflow_columns();
        $key = trim((string) $key);
        $limit = max(1, min(50, (int) $limit));
        $params = array($pin);
        $status_sql = "lcd.release_status = 'pending'";
        if ($include_draft_for_cd_id !== null && (int) $include_draft_for_cd_id > 0) {
            $status_sql = "(lcd.release_status = 'pending' OR (lcd.release_status = 'draft' AND lcd.cash_disbursement_id = ?))";
            $params[] = (int) $include_draft_for_cd_id;
        }
        $key_sql = '';
        if ($key !== '') {
            $like = '%' . $this->db->escape_like_str($key) . '%';
            $key_sql = " AND (
                    lcd.LID LIKE ?
                    OR IFNULL(lcd.disburse_no, '') LIKE ?
                    OR IFNULL(lc.member_id, '') LIKE ?
                    OR IFNULL(lc.PID, '') LIKE ?
                    OR IFNULL(m.firstname, '') LIKE ?
                    OR IFNULL(m.middlename, '') LIKE ?
                    OR IFNULL(m.lastname, '') LIKE ?
                    OR CONCAT(IFNULL(m.firstname,''), ' ', IFNULL(m.middlename,''), ' ', IFNULL(m.lastname,'')) LIKE ?
                  )";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        $sql = "SELECT lcd.LID, lcd.disbursedate, lcd.comment, lcd.disburse_no, lcd.payment_method,
                       lcd.release_status, lcd.cash_disbursement_id,
                       lcd.offset_loan_ids,
                       lc.basic_amount, lc.member_id, lc.PID, lc.product_type, lc.installment_amount,
                       lp.name AS product_name,
                       m.firstname, m.middlename, m.lastname
                FROM loan_contract_disburse lcd
                INNER JOIN loan_contract lc ON lc.LID = lcd.LID AND lc.PIN = lcd.PIN
                LEFT JOIN loan_product lp ON lp.id = lc.product_type AND lp.PIN = lc.PIN
                LEFT JOIN members m ON m.PID = lc.PID AND m.PIN = lc.PIN
                WHERE lcd.PIN = ?
                  AND {$status_sql}
                  {$key_sql}
                ORDER BY lcd.disbursedate DESC, lcd.LID DESC
                LIMIT {$limit}";
        $rows = $this->db->query($sql, $params)->result();
        return $this->_enrich_pending_release_rows($rows, $pin);
    }

    private function _enrich_pending_release_rows($rows, $pin) {
        foreach ($rows as $row) {
            $line_items = $this->get_disbursement_gl_items($row->LID, $pin);
            $net_cash = 0.0;
            $offset_total = 0.0;
            $offset_ids = array();
            $row->line_items = $line_items;
            if (!empty($row->offset_loan_ids)) {
                $decoded = json_decode($row->offset_loan_ids, true);
                if (is_array($decoded)) {
                    $offset_ids = $decoded;
                }
            }
            $offset_breakdown = $this->decode_offset_breakdown($row);
            foreach ($offset_ids as $old_lid) {
                $override = isset($offset_breakdown[(string) $old_lid]) ? $offset_breakdown[(string) $old_lid] : null;
                $bd = $this->get_loan_outstanding_for_offset($old_lid, null, $override);
                if ($bd && !empty($bd['total'])) {
                    $offset_total += floatval($bd['total']);
                }
            }
            $net_cash = max(0, floatval($row->basic_amount) - $offset_total);
            foreach ($line_items as $item) {
                $credit = isset($item['credit']) ? floatval($item['credit']) : 0;
                $account = isset($item['account']) ? (string) $item['account'] : '';
                if ($credit > 0.009 && $account !== '21110' && $account !== '30130' && !in_array($account, $offset_ids, true)) {
                    $net_cash = $credit;
                }
            }
            $row->offset_total = round($offset_total, 2);
            $row->net_cash = round($net_cash, 2);
        }
        return $rows;
    }

    /**
     * Release (disbursement) date of a loan, or null when it was never released.
     * A paid release wins over pending/draft worksheet rows, which may still hold a
     * provisional date.
     */
    function loan_release_date($LID, $pin = null) {
        $pin = $pin ? $pin : current_user()->PIN;
        $LID = trim((string) $LID);
        if ($LID === '') {
            return null;
        }
        $this->ensure_release_workflow_columns();
        $row = $this->db->query(
            "SELECT disbursedate FROM loan_contract_disburse
              WHERE LID = ? AND PIN = ?
                AND disbursedate IS NOT NULL AND disbursedate > '1000-01-01'
              ORDER BY (release_status = 'paid') DESC, disbursedate DESC, id DESC
              LIMIT 1",
            array($LID, $pin)
        )->row();
        return ($row && !empty($row->disbursedate)) ? $row->disbursedate : null;
    }

    /**
     * First installment due date for a released loan: one period AFTER the release
     * (1 month monthly / 7 days weekly), the same rule as Beginning Balance activation.
     * Returns null when the loan was never released.
     */
    function loan_first_due_date($LID, $pin = null) {
        $pin = $pin ? $pin : current_user()->PIN;
        $release = $this->loan_release_date($LID, $pin);
        if (empty($release)) {
            return null;
        }
        $loan = $this->db->where('LID', trim((string) $LID))->where('PIN', $pin)->get('loan_contract')->row();
        $this->load->library('loanbase');
        $product_name = null;
        if ($loan && !empty($loan->product_type)) {
            $prod = $this->db->where('id', (int) $loan->product_type)->get('loan_product')->row();
            if ($prod && isset($prod->name)) {
                $product_name = $prod->name;
            }
        }
        return $this->loanbase->first_due_date(
            $release,
            $loan ? $loan->interval : 1,
            $loan ? $loan->number_istallment : 1,
            $loan ? $loan->product_type : null,
            $product_name
        );
    }

    /**
     * Re-date the OPEN installments of a loan's schedule so the first one falls due
     * on $first_due, keeping the original spacing, amounts and row status.
     *
     * Used by the release finalization: a schedule generated before the payout
     * (Loan List -> Repayment Schedule) must not make a brand-new loan look overdue.
     * Never rewrites history - it refuses when the loan already has repayments - and
     * only ever moves dates LATER, so a deliberate grace period is preserved.
     *
     * @return array{success:bool,message:string,shifted:int}
     */
    function redate_open_schedule($LID, $pin, $first_due) {
        $pin = $pin ? $pin : current_user()->PIN;
        $LID = trim((string) $LID);
        $first_due = trim((string) $first_due);
        if ($LID === '' || $first_due === '' || strtotime($first_due) === FALSE) {
            return array('success' => false, 'message' => 'Invalid loan or first due date.', 'shifted' => 0);
        }

        $paid = $this->db->query(
            "SELECT COUNT(*) AS cnt FROM loan_contract_repayment WHERE LID = ? AND PIN = ?",
            array($LID, $pin)
        )->row();
        if ($paid && (int) $paid->cnt > 0) {
            return array(
                'success' => false,
                'message' => $this->_loan_lang_message('loan_schedule_repayments_exist', 'Schedule dates were left unchanged because this loan already has repayments.'),
                'shifted' => 0,
            );
        }

        $rows = $this->db->query(
            "SELECT id, repaydate FROM loan_contract_repayment_schedule
              WHERE LID = ? AND PIN = ? AND status = 0
              ORDER BY repaydate ASC, installment_number ASC, id ASC",
            array($LID, $pin)
        )->result();
        if (empty($rows)) {
            return array('success' => false, 'message' => 'No open schedule rows found.', 'shifted' => 0);
        }

        $start = date('Y-m-d', strtotime($first_due));
        if (strtotime($rows[0]->repaydate) >= strtotime($start)) {
            return array('success' => true, 'message' => 'Schedule already starts on or after the release date.', 'shifted' => 0);
        }

        // Weekly products step 7 days, monthly products step 1 month. Step from the
        // previous date (like Loanbase::create_repayment_schedule) so month-end start
        // dates behave exactly as a freshly generated schedule would.
        $loan = $this->db->where('LID', $LID)->where('PIN', $pin)->get('loan_contract')->row();
        $weekly = ($loan && (int) $loan->interval === 2);
        $increase = $weekly ? ' +7 days' : ' +1 month';

        $cursor = $start;
        $shifted = 0;
        $this->db->trans_start();
        foreach ($rows as $index => $row) {
            if ($index > 0) {
                $cursor = date('Y-m-d', strtotime($cursor . $increase));
            }
            $new_date = $cursor;
            if ($new_date === (string) $row->repaydate) {
                continue;
            }
            $this->db->where('id', (int) $row->id)->update('loan_contract_repayment_schedule', array(
                'repaydate' => $new_date,
                'month' => date('Ym', strtotime($new_date)),
            ));
            $shifted++;
        }
        $this->db->trans_complete();

        if ($this->db->trans_status() === FALSE) {
            return array('success' => false, 'message' => 'Failed to update the repayment schedule dates.', 'shifted' => 0);
        }
        return array('success' => true, 'message' => 'Schedule re-dated from ' . $start . '.', 'shifted' => $shifted);
    }

    function finalize_release_payout_by_cash_disbursement($cash_disbursement_id, $journal_entry_id = null, $entry_date = null) {
        $pin = current_user()->PIN;
        $this->ensure_release_workflow_columns();
        $this->load->model('setting_model');
        $this->load->model('cash_disbursement_model');
        $this->load->library('loanbase');
        $release = $this->db->where('PIN', $pin)
            ->where('cash_disbursement_id', (int) $cash_disbursement_id)
            ->where('release_status', 'draft')
            ->get('loan_contract_disburse')
            ->row();
        if (!$release) {
            // Not a linked loan-release payout (or already finalized).
            return array('success' => true);
        }

        return $this->_finalize_linked_loan_release($release, $journal_entry_id, $entry_date, (int) $cash_disbursement_id);
    }

    /**
     * Posted Official Receipt for a restructuring / top-up release.
     * Same settlement as a cash disbursement. A receipt that is not linked
     * to a draft release is ignored so ordinary receipts are unchanged.
     */
    function finalize_release_payout_by_cash_receipt($cash_receipt_id, $journal_entry_id = null, $entry_date = null) {
        $pin = current_user()->PIN;
        $this->ensure_release_workflow_columns();
        if (!$this->db->query("SHOW COLUMNS FROM loan_contract_disburse LIKE 'cash_receipt_id'")->row()) {
            return array('success' => false, 'message' => 'Loan release is missing the cash receipt link. Apply tools/install_loan_restructure.php on this database.');
        }
        $release = $this->db->where('PIN', $pin)
            ->where('cash_receipt_id', (int) $cash_receipt_id)
            ->where('release_status', 'draft')
            ->get('loan_contract_disburse')
            ->row();
        if (!$release) {
            return array('success' => true);
        }
        return $this->_finalize_linked_loan_release($release, $journal_entry_id, $entry_date, 0);
    }

    /**
     * Mark a pending release as drafted against an Official Receipt.
     * Refuses when the release is already linked to a receipt or a disbursement.
     */
    function link_pending_release_to_cash_receipt($LID, $cash_receipt_id) {
        $pin = current_user()->PIN;
        $this->ensure_release_workflow_columns();
        $release = $this->get_pending_release($LID, $pin);
        if (!$release || (isset($release->release_status) && $release->release_status !== 'pending')) {
            return false;
        }
        if (!empty($release->cash_disbursement_id) || !empty($release->cash_receipt_id)) {
            return false;
        }
        $this->db->where('LID', $LID)
            ->where('PIN', $pin)
            ->where('release_status', 'pending')
            ->update('loan_contract_disburse', array(
                'release_status' => 'draft',
                'cash_receipt_id' => (int) $cash_receipt_id,
            ));
        return $this->db->affected_rows() > 0;
    }

    function _finalize_linked_loan_release($release, $journal_entry_id, $entry_date, $cash_disbursement_id) {
        $pin = current_user()->PIN;
        $this->load->model('setting_model');
        $this->load->library('loanbase');
        $LID = $release->LID;
        $loaninfo = $this->loan_info($LID)->row();
        if (!$loaninfo || (string) $loaninfo->PIN !== (string) $pin) {
            return array('success' => false, 'message' => 'Linked loan release not found for payout finalization.');
        }
        $line_items = $this->get_disbursement_gl_items($LID, $pin);
        if (empty($line_items) && (int) $cash_disbursement_id > 0) {
            // Fallback to the cash disbursement journal lines used for GL posting.
            $this->load->model('cash_disbursement_model');
            $cd_items = $this->cash_disbursement_model->get_disburse_items((int) $cash_disbursement_id);
            foreach ($cd_items as $it) {
                $debit = isset($it->debit) ? floatval($it->debit) : (isset($it->amount) ? floatval($it->amount) : 0);
                $credit = isset($it->credit) ? floatval($it->credit) : 0;
                if (empty($it->account) || ($debit <= 0 && $credit <= 0)) {
                    continue;
                }
                $line_items[] = array(
                    'account' => $it->account,
                    'debit' => $debit,
                    'credit' => $credit,
                    'description' => isset($it->description) ? $it->description : '',
                    'savings_account' => isset($it->savings_account) ? $it->savings_account : '',
                    'link_type' => isset($it->link_type) ? $it->link_type : '',
                    'member_pid' => isset($it->member_pid) ? $it->member_pid : '',
                    'member_id' => isset($it->member_id) ? $it->member_id : '',
                );
            }
        }
        if (empty($line_items)) {
            return array('success' => false, 'message' => 'No accounting lines found to finalize the linked loan release.');
        }

        $pay_date = !empty($entry_date) ? $entry_date : $release->disbursedate;
        $payment_method = !empty($release->payment_method) ? $release->payment_method : 'Cash';

        $offset_ids = array();
        if (!empty($release->offset_loan_ids)) {
            $decoded = json_decode($release->offset_loan_ids, true);
            if (is_array($decoded)) {
                $offset_ids = $decoded;
            }
        }
        $offset_breakdown = $this->decode_offset_breakdown($release);
        foreach ($offset_ids as $old_lid) {
            $override = isset($offset_breakdown[(string) $old_lid]) ? $offset_breakdown[(string) $old_lid] : null;
            $settle = $this->settle_loan_by_offset($old_lid, $LID, $pay_date, null, $override);
            if (empty($settle['success'])) {
                return array(
                    'success' => false,
                    'message' => !empty($settle['message']) ? $settle['message'] : ('Failed to settle offset loan ' . $old_lid),
                );
            }
        }
        // Tie the approved waivers to the payout journal entry for the audit trail.
        if ($this->db->table_exists('loan_waiver_log') && $journal_entry_id) {
            $this->db->where('PIN', $pin)->where('ref_lid', $LID)->where('status', 'approved');
            $this->db->update('loan_waiver_log', array('journal_entry_id' => (int) $journal_entry_id));
        }

        $subledger = $this->post_disbursement_deduction_subledgers($LID, $loaninfo, $line_items, $pay_date, $payment_method, (int) $cash_disbursement_id);
        if (empty($subledger['success'])) {
            $detail = !empty($subledger['message'])
                ? $subledger['message']
                : 'Failed to post Savings/Share deduction sub-ledgers for the loan release.';
            return array(
                'success' => false,
                'message' => $detail,
            );
        }

        $product = $this->setting_model->loanproduct($loaninfo->product_type)->row();
        $product_name = $product ? $product->name : null;

        // The first installment falls due one period AFTER the release (1 month monthly /
        // 7 days weekly), or the next May 15 / Nov 15 bonus date for Bonus Loans.
        $first_due = $this->loanbase->first_due_date(
            $pay_date,
            $loaninfo->interval,
            $loaninfo->number_istallment,
            $loaninfo->product_type,
            $product_name
        );

        $schedule_exists = $this->db->where('LID', $LID)->where('PIN', $pin)->count_all_results('loan_contract_repayment_schedule');
        if (!$schedule_exists) {
            if (!$product) {
                return array('success' => false, 'message' => 'Loan product not found. Cannot create repayment schedule.');
            }
            $interest_method = (isset($product->interest_method) && ($product->interest_method == 1 || $product->interest_method == 2)) ? (int) $product->interest_method : 1;
            $interval = isset($product->interval) ? (int) $product->interval : 1;
            $schedule = $this->loanbase->create_repayment_schedule(
                $loaninfo->installment_amount,
                $loaninfo->rate,
                $loaninfo->number_istallment,
                $first_due,
                $loaninfo->basic_amount,
                $LID,
                $interest_method,
                $interval,
                $loaninfo->product_type,
                $product_name
            );
            if (empty($schedule)) {
                return array('success' => false, 'message' => 'Could not build the repayment schedule for ' . $LID . '.');
            }
            $overrun = $this->loanbase->schedule_overrun($schedule, $loaninfo->basic_amount);
            if (empty($overrun['ok'])) {
                return array(
                    'success' => false,
                    'message' => 'Repayment schedule does not amortise the new principal for ' . $LID . '.',
                );
            }
            foreach ($schedule as $sk => $srow) {
                if (!isset($schedule[$sk]['status'])) {
                    $schedule[$sk]['status'] = 0;
                }
                if (!isset($schedule[$sk]['sms_sent'])) {
                    $schedule[$sk]['sms_sent'] = 0;
                }
            }
            $this->db->insert_batch('loan_contract_repayment_schedule', $schedule);
        } else {
            // A schedule generated earlier (Loan List -> Repayment Schedule) can pre-date the
            // payout and make a brand-new loan look overdue. Align it with the first due date.
            // Refuses when repayments already exist (see redate_open_schedule).
            $redate = $this->redate_open_schedule($LID, $pin, $first_due);
            if (empty($redate['success'])) {
                log_message('error', 'finalize_release_payout: schedule for ' . $LID . ' was not re-dated - ' . $redate['message']);
            } elseif (!empty($redate['shifted'])) {
                log_message('info', 'finalize_release_payout: re-dated ' . $redate['shifted'] . ' installment(s) of ' . $LID . ' to start ' . $first_due . '.');
            }
        }

        $this->db->where('LID', $LID)->where('PIN', $pin)->update('loan_contract', array('disburse' => 1));
        $this->db->where('id', (int) $release->id)
            ->where('PIN', $pin)
            ->where('release_status', 'draft')
            ->update('loan_contract_disburse', array(
                'release_status' => 'paid',
                'payout_journal_entry_id' => $journal_entry_id ? (int) $journal_entry_id : null,
                'payout_completed_at' => date('Y-m-d H:i:s'),
            ));
        return array('success' => true);
    }

    /**
     * Undo a posted restructuring Official Receipt.
     * Refuses when the new loan already has a repayment. Reverses the offset
     * settlement, drops the unused new schedule, and returns the release to pending.
     * Does not reverse GL; the caller posts the reversing receipt journal.
     *
     * @return array{success:bool,message:string}
     */
    function void_restructure_for_cash_receipt($cash_receipt_id, $reason = '') {
        $pin = current_user()->PIN;
        $cash_receipt_id = (int) $cash_receipt_id;
        $reason = trim((string) $reason);
        if ($reason === '') {
            $reason = 'Void loan restructuring receipt';
        }
        $this->ensure_release_workflow_columns();
        if (!$this->db->query("SHOW COLUMNS FROM loan_contract_disburse LIKE 'cash_receipt_id'")->row()) {
            return array('success' => true, 'message' => 'No restructuring link on this receipt.');
        }
        $release = $this->db->where('PIN', $pin)
            ->where('cash_receipt_id', $cash_receipt_id)
            ->order_by('id', 'DESC')
            ->get('loan_contract_disburse')
            ->row();
        if (!$release) {
            return array('success' => true, 'message' => 'Receipt is not linked to a loan release.');
        }
        $status = isset($release->release_status) ? (string) $release->release_status : '';
        if ($status !== 'paid') {
            $this->db->where('id', (int) $release->id)->where('PIN', $pin)->update('loan_contract_disburse', array(
                'release_status' => 'pending',
                'cash_receipt_id' => null,
            ));
            return array('success' => true, 'message' => 'Restructuring receipt was not finalized. The release is pending again.');
        }

        $new_lid = (string) $release->LID;
        $has_voided = $this->db->query("SHOW COLUMNS FROM loan_contract_repayment LIKE 'is_voided'")->row();
        $paid_sql = "SELECT COUNT(*) AS cnt FROM loan_contract_repayment WHERE LID = ? AND PIN = ?";
        $paid_params = array($new_lid, $pin);
        if ($has_voided) {
            $paid_sql .= " AND (is_voided IS NULL OR is_voided = 0)";
        }
        $paid = $this->db->query($paid_sql, $paid_params)->row();
        if ($paid && (int) $paid->cnt > 0) {
            return array(
                'success' => false,
                'message' => 'The restructured loan already has a repayment. Void those repayments before voiding this receipt.',
            );
        }

        $offset_ids = array();
        if (!empty($release->offset_loan_ids)) {
            $decoded = json_decode($release->offset_loan_ids, true);
            if (is_array($decoded)) {
                $offset_ids = $decoded;
            }
        }
        $label = substr('OFFSET-' . $new_lid, 0, 20);
        $internal_receipts = array();
        if ($this->db->table_exists('loan_repayment_receipt')
                && $this->db->query("SHOW COLUMNS FROM loan_repayment_receipt LIKE 'receipt_no'")->row()) {
            $this->db->where('PIN', $pin);
            $this->db->where('receipt_no', $label);
            if ($this->db->query("SHOW COLUMNS FROM loan_repayment_receipt LIKE 'is_voided'")->row()) {
                $this->db->where('(is_voided IS NULL OR is_voided = 0)', null, false);
            }
            foreach ($this->db->get('loan_repayment_receipt')->result() as $row) {
                if (!empty($row->receipt)) {
                    $internal_receipts[] = (string) $row->receipt;
                }
            }
        }
        if (!empty($offset_ids) && empty($internal_receipts)) {
            return array(
                'success' => false,
                'message' => 'Could not find the offset settlement to reopen. The receipt was not voided.',
            );
        }

        $has_offset_column = (bool) $this->db->query("SHOW COLUMNS FROM loan_contract LIKE 'offset_loans'")->row();
        $this->db->trans_start();
        foreach ($internal_receipts as $internal) {
            $voided = $this->void_loan_repayment_receipt($internal, $reason, array(
                'reverse_gl' => false,
                'from_cash_receipt_void' => true,
            ));
            if (empty($voided['success'])) {
                $this->db->trans_rollback();
                return array(
                    'success' => false,
                    'message' => !empty($voided['message']) ? $voided['message'] : ('Failed to reopen offset loan for ' . $internal),
                );
            }
        }
        foreach ($offset_ids as $old_lid) {
            $this->db->where('LID', $old_lid)->where('PIN', $pin)->where('status', 5)
                ->update('loan_contract', array('status' => 4));
        }

        $this->db->where('LID', $new_lid)->where('PIN', $pin)->delete('loan_contract_repayment_schedule');
        $reopen = array('disburse' => 0);
        if ($has_offset_column) {
            $reopen['offset_loans'] = null;
        }
        $this->db->where('LID', $new_lid)->where('PIN', $pin)->update('loan_contract', $reopen);
        $this->reverse_release_waivers($new_lid, $reason);
        $this->db->where('id', (int) $release->id)->where('PIN', $pin)->update('loan_contract_disburse', array(
            'release_status' => 'pending',
            'cash_receipt_id' => null,
            'payout_journal_entry_id' => null,
            'payout_completed_at' => null,
        ));
        $this->db->trans_complete();
        if ($this->db->trans_status() === FALSE) {
            return array('success' => false, 'message' => 'Failed to reopen the loans for this restructuring receipt.');
        }
        return array('success' => true, 'message' => 'Restructuring loans reopened. The release is pending again.');
    }

    /**
     * Get saved loan disbursement GL line items for a loan (by LID).
     */
    function get_disbursement_gl_items($LID, $pin) {
        if (!$this->db->table_exists('loan_disbursement_gl_items')) {
            return array();
        }
        $this->ensure_disbursement_gl_savings_column();
        $this->db->where('LID', $LID);
        $this->db->where('PIN', $pin);
        $this->db->order_by('id', 'ASC');
        $rows = $this->db->get('loan_disbursement_gl_items')->result();
        $items = array();
        foreach ($rows as $r) {
            $items[] = array(
                'account' => $r->account,
                'debit' => floatval($r->debit),
                'credit' => floatval($r->credit),
                'description' => $r->description,
                'savings_account' => isset($r->savings_account) ? $r->savings_account : '',
                'link_type' => isset($r->link_type) ? $r->link_type : '',
                'member_pid' => isset($r->member_pid) ? $r->member_pid : '',
                'member_id' => isset($r->member_id) ? $r->member_id : '',
            );
        }
        return $items;
    }

    /**
     * Post loan disbursement accounting lines to general ledger.
     * $line_items = array of array('account' => ..., 'debit' => ..., 'credit' => ...)
     * $loan_info = row from loan_info() for LID (must have PID, member_id).
     */
    function post_loan_disbursement_to_gl($LID, $pin, $line_items, $disburse_date, $loan_info) {
        if (empty($line_items)) {
            return false;
        }
        $ledger_entry = array('date' => $disburse_date, 'PIN' => $pin);
        $this->db->insert('general_ledger_entry', $ledger_entry);
        $ledger_entry_id = $this->db->insert_id();
        if (!$ledger_entry_id) {
            return false;
        }
        $base_ledger = array(
            'journalID' => 4,
            'entryid' => $ledger_entry_id,
            'LID' => $LID,
            'date' => $disburse_date,
            'description' => 'Loan Disbursed',
            'linkto' => 'loan_contract.LID',
            'fromtable' => 'loan_contract',
            'paid' => 0,
            'PID' => $loan_info->PID,
            'member_id' => $loan_info->member_id,
            'PIN' => $pin,
        );
        foreach ($line_items as $item) {
            $debit = isset($item['debit']) ? floatval($item['debit']) : 0;
            $credit = isset($item['credit']) ? floatval($item['credit']) : 0;
            if (empty($item['account']) || ($debit <= 0 && $credit <= 0)) {
                continue;
            }
            $accountinfo = account_row_info($item['account']);
            if (!$accountinfo) {
                continue;
            }
            $ledger = $base_ledger;
            $ledger['account'] = $item['account'];
            $ledger['debit'] = $debit;
            $ledger['credit'] = $credit;
            $ledger['account_type'] = $accountinfo->account_type;
            $ledger['sub_account_type'] = isset($accountinfo->sub_account_type) ? $accountinfo->sub_account_type : null;
            $this->db->insert('general_ledger', $ledger);
        }
        return true;
    }

    /**
     * Post Savings and Paid-up Share effects from disbursement accounting lines
     * into member sub-ledgers. GL is already posted — savings uses a
     * system_comment that does not trigger a second GL post.
     *
     * Savings (every savings chart account, including 21110 and 21120), Capital
     * Build Up, and Paid-up Capital each post to their subsidiary ledger.
     * A savings line with no linked member account fails instead of posting
     * the general ledger alone.
     *
     * @return array{success:bool,message?:string}
     */
    function post_disbursement_deduction_subledgers($LID, $loan_info, $line_items, $disburse_date, $paymethod = 'Cash', $cash_disbursement_id = 0) {
        if (empty($loan_info) || empty($line_items)) {
            return array('success' => true);
        }

        // Finance JE Review does not load loan_lang by default.
        $this->lang->load('loan');
        $this->load->model('cash_disbursement_model');
        $decision = $this->cash_disbursement_model->evaluate_member_lines(
            $line_items,
            isset($loan_info->PID) ? $loan_info->PID : '',
            isset($loan_info->member_id) ? $loan_info->member_id : '',
            true,
            false,
            false,
            ''
        );
        if ($decision['action'] === 'block') {
            $detail = !empty($decision['errors'])
                ? implode(' ', $decision['errors'])
                : 'Subsidiary ledger link is missing. The General Ledger was not posted.';
            return array('success' => false, 'message' => $detail);
        }
        if (empty($decision['sl'])) {
            return array('success' => true);
        }
        $paymethod = $paymethod !== '' && $paymethod !== null ? $paymethod : 'Cash';
        // Meaningful SL comment: Loan Release LN1265 (Bonus Loan) · LD-00478 · CD-14981.
        // Void/reversal lookups use sl_comment_loan_match_sql(), which also matches
        // the legacy "Loan Disbursement LNxxx" comment.
        $this->load->helper('sl_comment');
        $details = sl_comment_loan_details(array($LID), (int) $cash_disbursement_id);
        $d = isset($details[$LID]) ? $details[$LID] : array('product' => '', 'release_no' => '', 'cd_no' => '');
        $sl_comment = sl_comment_build_loan_release($LID, $d['product'], $d['release_no'], $d['cd_no']);
        return $this->apply_member_sl_posts(
            $decision['sl'],
            $disburse_date,
            $paymethod,
            $sl_comment,
            $LID
        );
    }

    /**
     * Post the subsidiary-ledger operations for one cash disbursement or loan release.
     * Savings uses a system comment that does not post the general ledger again.
     *
     * @param array $posts
     * @param string $date
     * @param string $paymethod
     * @param string $comment
     * @param string $refno
     * @return array{success:bool,message?:string}
     */
    function apply_member_sl_posts($posts, $date, $paymethod, $comment, $refno = '') {
        if (empty($posts)) {
            return array('success' => true);
        }
        $this->lang->load('loan');
        $this->load->model('finance_model');
        $this->load->model('contribution_model');
        $paymethod = $paymethod !== '' && $paymethod !== null ? $paymethod : 'Cash';
        foreach ($posts as $post) {
            $kind = isset($post['kind']) ? $post['kind'] : '';
            $amount = isset($post['amount']) ? round((float) $post['amount'], 2) : 0;
            $direction = isset($post['direction']) ? $post['direction'] : 'credit';
            $pid = isset($post['member_pid']) ? $post['member_pid'] : '';
            $member_id = isset($post['member_id']) ? $post['member_id'] : '';
            $gl_account = isset($post['gl_account']) ? $post['gl_account'] : '';
            if ($amount <= 0) {
                continue;
            }
            if ($kind === 'savings') {
                $result = $this->_post_disbursement_savings_subledger(
                    $pid,
                    $member_id,
                    $gl_account,
                    $amount,
                    $paymethod,
                    $comment,
                    $date,
                    $refno,
                    isset($post['savings_account']) ? $post['savings_account'] : '',
                    $direction
                );
                if (empty($result['success'])) {
                    return $result;
                }
                continue;
            }
            if ($kind === 'cbu') {
                $debit = ($direction === 'debit') ? $amount : 0;
                $credit = ($direction === 'credit') ? $amount : 0;
                $receipt = $this->contribution_model->journal_cbu_subledger(
                    $pid,
                    $member_id,
                    $debit,
                    $credit,
                    $comment,
                    $date,
                    'cash_disbursement'
                );
                if (!$receipt) {
                    return array(
                        'success' => false,
                        'message' => 'Failed to post the CBU subsidiary ledger for GL ' . $gl_account . '.',
                    );
                }
                continue;
            }
            if ($kind === 'share') {
                if ($direction === 'debit') {
                    $result = $this->_refund_disbursement_share_subledger(
                        $pid, $member_id, $amount, $paymethod, $comment, $date, $gl_account
                    );
                } else {
                    $result = $this->_post_disbursement_share_subledger(
                        $pid, $member_id, $amount, $paymethod, $comment, $date
                    );
                }
                if (empty($result['success'])) {
                    return $result;
                }
            }
        }
        return array('success' => true);
    }

    function _loan_lang_message($key, $fallback, $sprintf_args = array()) {
        $msg = lang($key);
        if ($msg === false || $msg === '' || $msg === $key) {
            $msg = $fallback;
        }
        if (!empty($sprintf_args)) {
            return vsprintf($msg, $sprintf_args);
        }
        return $msg;
    }

    /**
     * Update member savings balance/transaction without posting GL again.
     *
     * @param string $explicit_savings_account members_account.account when linked on the worksheet
     * @param string $direction credit|debit
     */
    function _post_disbursement_savings_subledger($pid, $member_id, $gl_account, $amount, $paymethod, $comment, $disburse_date, $LID, $explicit_savings_account = '', $direction = 'credit') {
        $this->lang->load('loan');
        $this->load->model('finance_model');
        $amount = round((float) $amount, 2);
        $direction = strtolower(trim((string) $direction)) === 'debit' ? 'debit' : 'credit';
        $explicit_savings_account = trim((string) $explicit_savings_account);

        $member_account = null;
        if ($explicit_savings_account !== '') {
            $member_account = $this->finance_model->saving_account_balance($explicit_savings_account);
            if (!$member_account || empty($member_account->account)) {
                return array(
                    'success' => false,
                    'message' => $this->_loan_lang_message(
                        'loan_disburse_savings_link_missing',
                        'The linked savings account was not found. Pick the member savings account on the release worksheet.'
                    ),
                );
            }
            if ((string) $member_account->RFID !== (string) $pid
                    && (string) $member_account->member_id !== (string) $member_id) {
                return array(
                    'success' => false,
                    'message' => $this->_loan_lang_message(
                        'loan_disburse_savings_link_member',
                        'The linked savings account does not belong to this loan member.'
                    ),
                );
            }
        } else {
            $pin = current_user()->PIN;
            $this->db->where('PIN', $pin);
            $this->db->where('account_setup', $gl_account);
            $this->db->order_by('id', 'ASC');
            $account_type = $this->db->get('saving_account_type')->row();
            if (!$account_type || empty($account_type->account)) {
                return array(
                    'success' => false,
                    'message' => $this->_loan_lang_message(
                        'loan_disburse_savings_type_missing',
                        'No savings product is mapped to GL account %s. Map a savings account type (account_setup) before releasing with a Savings deduction.',
                        array($gl_account)
                    ),
                );
            }
            $member_account = $this->finance_model->saving_account_balance_by_member($pid, $member_id, $account_type->account);
            if (!$member_account || empty($member_account->account)) {
                return array(
                    'success' => false,
                    'message' => $this->_loan_lang_message(
                        'loan_disburse_savings_account_missing',
                        'This member has no savings account for the Savings Deposit product. Open a savings account first, then post the payout.'
                    ),
                );
            }
        }

        // System comment must NOT match NORMAL DEPOSIT / WITHDRAWAL or GL would double-post.
        // Debits are allowed even when SL balance is short (migration / catch-up posting
        // may leave the member temporarily negative; GL still posts from the CR/CD journal).
        $system_comment = 'LOAN DISBURSEMENT DEDUCTION';
        if ($direction === 'debit') {
            $receipt = $this->finance_model->debit(
                $member_account->account,
                $amount,
                $paymethod,
                $comment,
                '',
                '',
                $system_comment,
                $pid,
                $disburse_date,
                $LID
            );
            if (!$receipt) {
                return array(
                    'success' => false,
                    'message' => $this->_loan_lang_message(
                        'loan_disburse_savings_debit_fail',
                        'Failed to debit the member savings account for the release worksheet line.'
                    ),
                );
            }
        } else {
            $receipt = $this->finance_model->credit(
                $member_account->account,
                $amount,
                $paymethod,
                $comment,
                '',
                '',
                $pid,
                $system_comment,
                0,
                $disburse_date,
                $LID
            );
            if (!$receipt) {
                return array(
                    'success' => false,
                    'message' => $this->_loan_lang_message(
                        'loan_disburse_savings_post_fail',
                        'Failed to credit the member savings account for the Savings Deposit deduction.'
                    ),
                );
            }
        }
        return array('success' => true, 'receipt' => $receipt);
    }

    /**
     * Credit member share sub-ledger (members_share + share_transaction). No GL.
     */
    function _post_disbursement_share_subledger($pid, $member_id, $real_amount, $paymethod, $comment, $disburse_date) {
        $this->lang->load('loan');
        $this->load->model('setting_model');
        $this->load->model('share_model');

        $share_setup = $this->setting_model->share_setting_info();
        if (!$share_setup || empty($share_setup->amount) || floatval($share_setup->amount) <= 0) {
            return array(
                'success' => false,
                'message' => $this->_loan_lang_message(
                    'loan_disburse_share_setup_missing',
                    'Share settings (cost per share) are not configured. Configure Shares before releasing with a Paid-up Capital Share deduction.'
                ),
            );
        }

        $cost_per_share = floatval($share_setup->amount);
        $max_share = isset($share_setup->max_share) ? floatval($share_setup->max_share) : 0;
        $share_info = $this->share_model->share_member_info($pid, $member_id);
        $previous_share = $share_info ? floatval($share_info->totalshare) : 0;
        $combined = $real_amount;
        if ($share_info) {
            $combined = $real_amount + floatval($share_info->remainbalance);
        }

        // Match share_buy: whole shares and remainder from combined amount.
        $share_number = intval($combined / $cost_per_share);
        $remain_amount = fmod($combined, $cost_per_share);
        // Avoid float noise for money remainders.
        $remain_amount = round($remain_amount, 2);
        if (abs($remain_amount - $cost_per_share) < 0.009) {
            $share_number += 1;
            $remain_amount = 0;
        }

        if ($max_share > 0 && ($previous_share + $share_number) > $max_share) {
            return array(
                'success' => false,
                'message' => $this->_loan_lang_message(
                    'loan_disburse_share_max_reached',
                    'Paid-up Capital Share deduction would exceed the member maximum shares. Reduce the share deduction or raise the max.'
                ),
            );
        }

        $amountshare = round($share_number * $cost_per_share, 2);
        $add_share = $this->share_model->add_share(
            $pid,
            $member_id,
            $paymethod,
            $cost_per_share,
            $share_number,
            $amountshare,
            $remain_amount,
            $real_amount,
            $comment,
            '',
            $disburse_date
        );
        if (!$add_share) {
            return array(
                'success' => false,
                'message' => $this->_loan_lang_message(
                    'loan_disburse_share_post_fail',
                    'Failed to credit the member share sub-ledger for the Paid-up Capital Share deduction.'
                ),
            );
        }
        return array('success' => true, 'receipt' => $add_share);
    }

    /**
     * Debit member share sub-ledger for a paid-up capital refund. No GL.
     */
    function _refund_disbursement_share_subledger($pid, $member_id, $real_amount, $paymethod, $comment, $disburse_date, $gl_account = '30130') {
        $this->lang->load('loan');
        $this->load->model('setting_model');
        $this->load->model('share_model');
        $this->load->helper('cash_disbursement_sl');
        $gl_account = trim((string) $gl_account) !== '' ? trim((string) $gl_account) : '30130';
        $share_setup = $this->setting_model->share_setting_info();
        if (!$share_setup || empty($share_setup->amount) || floatval($share_setup->amount) <= 0) {
            return array('success' => false, 'message' => cd_sl_msg_share_setup($gl_account));
        }
        $share_info = $this->share_model->share_member_info($pid, $member_id);
        $balance = 0;
        if ($share_info) {
            $balance = floatval($share_info->amount) + floatval($share_info->remainbalance);
        }
        if (!$share_info || $balance <= 0.009) {
            return array('success' => false, 'message' => cd_sl_msg_share_missing('this member', $gl_account));
        }
        if ($balance + 0.009 < (float) $real_amount) {
            return array('success' => false, 'message' => cd_sl_msg_share_short('this member', $gl_account));
        }
        $cost = floatval($share_setup->amount);
        $parts = cd_sl_share_split($real_amount, $cost);
        $share_number = $parts[0];
        $remain_amount = $parts[1];
        $amountshare = round($share_number * $cost, 2);
        $receipt = $this->share_model->refund_share(
            $pid,
            $member_id,
            $paymethod,
            $cost,
            $share_number,
            $amountshare,
            $remain_amount,
            $real_amount,
            $comment,
            '',
            $disburse_date
        );
        if (!$receipt) {
            return array(
                'success' => false,
                'message' => 'Failed to debit the member share sub-ledger for GL ' . $gl_account . '.',
            );
        }
        return array('success' => true, 'receipt' => $receipt);
    }

    /**
     * Active disbursed loans for a member that can be offset by a new loan.
     * Excludes the new loan LID being disbursed.
     *
     * @param string $PID
     * @param string $exclude_LID
     * @param array  $offset_breakdown LID => saved override (optional)
     */
    function get_offsetable_loans($PID, $exclude_LID = null, $offset_breakdown = array()) {
        $pin = current_user()->PIN;
        $this->db->select('loan_contract.*');
        $this->db->from('loan_contract');
        $this->db->where('loan_contract.PIN', $pin);
        $this->db->where('loan_contract.PID', $PID);
        $this->db->where('loan_contract.status', 4);
        $this->db->where('loan_contract.disburse', 1);
        if ($exclude_LID !== null && $exclude_LID !== '') {
            $this->db->where('loan_contract.LID !=', $exclude_LID);
        }
        $this->db->order_by('loan_contract.applicationdate', 'ASC');
        $loans = $this->db->get()->result();
        $out = array();
        foreach ($loans as $loan) {
            $override = isset($offset_breakdown[(string) $loan->LID]) ? $offset_breakdown[(string) $loan->LID] : null;
            $breakdown = $this->get_loan_outstanding_for_offset($loan->LID, null, $override);
            if ($breakdown && $breakdown['total'] > 0.009) {
                $loan->principal_outstanding = $breakdown['principal'];
                $loan->interest_outstanding = $breakdown['interest'];
                $loan->penalty_outstanding = $breakdown['penalty'];
                $loan->other_outstanding = $breakdown['other'];
                $loan->penalty_waived = $breakdown['penalty_waived'];
                $loan->interest_waived = $breakdown['interest_waived'];
                $loan->penalty_days = $breakdown['penalty_days'];
                $loan->assessed_outstanding = $breakdown['assessed'];
                $loan->total_outstanding = $breakdown['total'];
                $loan->principle_account = $breakdown['principle_account'];
                $loan->interest_account = $breakdown['interest_account'];
                $loan->penalty_account = $breakdown['penalty_account'];
                $loan->penalty_waived_account = $breakdown['penalty_waived_account'];
                $loan->interest_waived_account = $breakdown['interest_waived_account'];
                $loan->product_name = $breakdown['product_name'];
                $loan->has_override = $breakdown['overridden'];
                $out[] = $loan;
            }
        }
        return $out;
    }

    /**
     * Decode the per-old-loan offset override saved with a release.
     *
     * @param object|array|string|null $release loan_contract_disburse row, its
     *                                   offset_breakdown value, or the raw JSON
     * @return array LID => breakdown
     */
    function decode_offset_breakdown($release) {
        $raw = null;
        if (is_object($release) && isset($release->offset_breakdown)) {
            $raw = $release->offset_breakdown;
        } elseif (is_array($release) && isset($release['offset_breakdown'])) {
            $raw = $release['offset_breakdown'];
        } elseif (is_string($release) && $release !== '') {
            $raw = $release;
        }
        if (empty($raw)) {
            return array();
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return array();
        }
        $out = array();
        foreach ($decoded as $lid => $row) {
            if (!is_array($row)) {
                continue;
            }
            $clean = array();
            foreach (array('principal', 'interest', 'penalty', 'other', 'penalty_waived', 'interest_waived') as $key) {
                if (array_key_exists($key, $row) && $row[$key] !== '' && $row[$key] !== null) {
                    $clean[$key] = round((float) $row[$key], 2);
                }
            }
            if (isset($row['penalty_days']) && $row['penalty_days'] !== '' && $row['penalty_days'] !== null) {
                $clean['penalty_days'] = (int) $row['penalty_days'];
            }
            foreach (array('reason_code', 'reason_note') as $key) {
                if (!empty($row[$key])) {
                    $clean[$key] = (string) $row[$key];
                }
            }
            $out[(string) $lid] = $clean;
        }
        return $out;
    }

    /**
     * Persist the per-old-loan offset override on the pending/draft release.
     * Empty rows are dropped; a release with no overrides stores NULL.
     *
     * @return bool
     */
    function save_offset_breakdown($LID, $pin, $rows) {
        $this->ensure_release_workflow_columns();
        if (!$this->db->table_exists('loan_contract_disburse')) {
            return false;
        }
        $clean = array();
        if (is_array($rows)) {
            foreach ($rows as $old_lid => $row) {
                if (!is_array($row)) {
                    continue;
                }
                $entry = array();
                foreach (array('principal', 'interest', 'penalty', 'other', 'penalty_waived', 'interest_waived') as $key) {
                    if (array_key_exists($key, $row) && $row[$key] !== '' && $row[$key] !== null) {
                        $entry[$key] = round((float) $row[$key], 2);
                    }
                }
                if (isset($row['penalty_days']) && $row['penalty_days'] !== '' && $row['penalty_days'] !== null) {
                    $entry['penalty_days'] = (int) $row['penalty_days'];
                }
                if (!empty($row['reason_code'])) {
                    $entry['reason_code'] = (string) $row['reason_code'];
                }
                if (!empty($row['reason_note'])) {
                    $entry['reason_note'] = substr((string) $row['reason_note'], 0, 255);
                }
                if (!empty($entry)) {
                    $clean[(string) $old_lid] = $entry;
                }
            }
        }
        $this->db->where('LID', $LID);
        $this->db->where('PIN', $pin);
        $this->db->where_in('release_status', array('pending', 'draft'));
        $this->db->update('loan_contract_disburse', array(
            'offset_breakdown' => empty($clean) ? null : json_encode($clean),
        ));
        return true;
    }

    /**
     * Whether the release has a waiver request still awaiting approval.
     * A pending waiver must block the payout: nothing may be posted that has not
     * been approved.
     */
    function release_has_pending_waiver($LID, $pin = null) {
        $pin = $pin ? $pin : current_user()->PIN;
        if (!$this->db->table_exists('loan_waiver_log')) {
            return false;
        }
        $count = $this->db->where('PIN', $pin)
            ->where('ref_lid', $LID)
            ->where('status', 'pending')
            ->count_all_results('loan_waiver_log');
        return $count > 0;
    }

    /**
     * Outstanding principal + unpaid schedule interest (+ accrued overdue penalty)
     * for offset calculation, honouring a saved override breakdown.
     *
     * The penalty used to be dropped here while the release worksheet could still
     * post one, which left the GL and the member ledger disagreeing. It is now
     * part of the payoff and can be waived on the worksheet.
     *
     * @param string     $LID
     * @param string     $paydate   Y-m-d the payoff is computed to (default today)
     * @param array|null $breakdown saved override: principal / interest / penalty /
     *                              other / penalty_waived / interest_waived
     * @return array|null
     */
    function get_loan_outstanding_for_offset($LID, $paydate = null, $breakdown = null) {
        $pin = current_user()->PIN;
        $loan = $this->loan_info($LID)->row();
        if (!$loan || (string) $loan->PIN !== (string) $pin) {
            return null;
        }
        $this->load->model('setting_model');
        $product = $this->setting_model->loanproduct($loan->product_type)->row();
        if (empty($paydate)) {
            $paydate = date('Y-m-d');
        }

        $is_bb_fixed = $this->is_bb_fixed_loan($loan);
        $open = $is_bb_fixed ? array() : $this->open_repayment_installment($LID);
        $principal = 0.0;
        $interest = 0.0;
        $bb_penalty = 0.0;
        if ($is_bb_fixed) {
            $bb_balance = $this->get_bb_loan_balance($LID);
            if ($bb_balance) {
                $principal = $bb_balance['principal'];
                $interest = $bb_balance['interest'];
                $bb_penalty = $bb_balance['penalty'];
            }
        } else if (!empty($open)) {
            foreach ($open as $row) {
                $principal += isset($row->principle) ? floatval($row->principle) : 0;
                $interest += isset($row->interest) ? floatval($row->interest) : 0;
            }
        } else {
            $paid_sql = "SELECT COALESCE(SUM(principle),0) AS paid FROM loan_contract_repayment WHERE LID=" . $this->db->escape($LID) . " AND PIN=" . $this->db->escape($pin);
            if ($this->db->query("SHOW COLUMNS FROM loan_contract_repayment LIKE 'is_voided'")->row()) {
                $paid_sql .= " AND (is_voided IS NULL OR is_voided = 0)";
            }
            $paid = floatval($this->db->query($paid_sql)->row()->paid);
            $principal = max(0, floatval($loan->basic_amount) - $paid);
        }

        // Accrued overdue penalty as of the payoff date (same formula as the
        // repayment screen so the two can never disagree). A fixed Beginning
        // Balance loan carries its own penalty and accrues none.
        $penalty = $bb_penalty;
        $penalty_days = 0;
        $penalty_months = 0;
        foreach ($open as $row) {
            $state = $this->_penalty_state($product, $row, $paydate);
            if (empty($state['is_overdue'])) {
                continue;
            }
            $penalty += (float) $state['penalty'];
            $penalty_days = max($penalty_days, (int) $state['days']);
            $penalty_months = max($penalty_months, (int) $state['penalty_months']);
        }

        $principal = round($principal, 2);
        $interest = round($interest, 2);
        $penalty = round($penalty, 2);
        $other = 0.0;
        $penalty_waived = 0.0;
        $interest_waived = 0.0;
        $overridden = false;

        if (is_array($breakdown) && !empty($breakdown)) {
            foreach (array('principal', 'interest', 'penalty', 'other', 'penalty_waived', 'interest_waived') as $key) {
                if (!array_key_exists($key, $breakdown) || $breakdown[$key] === '' || $breakdown[$key] === null) {
                    continue;
                }
                $value = round((float) $breakdown[$key], 2);
                ${$key} = $value;
                if (in_array($key, array('principal', 'interest', 'penalty', 'other'), true)) {
                    $overridden = true;
                }
            }
            if (isset($breakdown['penalty_days']) && $breakdown['penalty_days'] !== '' && $breakdown['penalty_days'] !== null) {
                $penalty_days = (int) $breakdown['penalty_days'];
            }
        }
        $penalty_waived = min($penalty_waived, $penalty);
        $interest_waived = min($interest_waived, $interest);

        // Payoff = what the member owes on this loan, waiver already deducted.
        $payoff = round(max(0, $principal + $interest + $penalty + $other - $penalty_waived - $interest_waived), 2);

        return array(
            'LID' => $LID,
            'principal' => $principal,
            'interest' => $interest,
            'penalty' => $penalty,
            'other' => $other,
            'penalty_waived' => round($penalty_waived, 2),
            'interest_waived' => round($interest_waived, 2),
            'penalty_days' => $penalty_days,
            'penalty_months' => $penalty_months,
            'assessed' => round($principal + $interest + $penalty + $other, 2),
            'total' => $payoff,
            'payoff' => $payoff,
            'overridden' => $overridden,
            'paydate' => $paydate,
            'principle_account' => $product ? $product->loan_principle_account : '',
            'interest_account' => $product ? $product->loan_interest_account : '',
            'penalty_account' => $product ? $product->loan_penalt_account : '',
            'penalty_waived_account' => $product && isset($product->loan_penalt_waived_account) ? $product->loan_penalt_waived_account : '',
            'interest_waived_account' => $product && isset($product->loan_interest_waived_account) ? $product->loan_interest_waived_account : '',
            'product_name' => $product ? $product->name : '',
            'basic_amount' => floatval($loan->basic_amount),
        );
    }

    /**
     * Ensure loan_contract has offset_loans column (comma-separated LIDs closed by this new loan).
     */
    function ensure_offset_loans_column() {
        if (!$this->db->query("SHOW COLUMNS FROM loan_contract LIKE 'offset_loans'")->row()) {
            $this->db->query("ALTER TABLE loan_contract ADD COLUMN offset_loans VARCHAR(255) NULL DEFAULT NULL COMMENT 'LIDs settled by offset reloan at disbursement'");
        }
    }

    /**
     * Operationally close an old loan as offset by a new loan.
     * Does NOT post cash GL (settlement is in the new loan disbursement journal).
     *
     * The sub-ledger follows the amounts actually posted to the GL: $override is
     * the per-old-loan breakdown saved with the release, so an edited payoff (and
     * any waived penalty/interest) is reflected here instead of being recomputed.
     *
     * @param string     $old_LID
     * @param string     $new_LID
     * @param string     $paydate
     * @param int|null   $createdby
     * @param array|null $override  breakdown row for this old loan
     * @return array{success:bool,message:string}
     */
    function settle_loan_by_offset($old_LID, $new_LID, $paydate, $createdby = null, $override = null) {
        $pin = current_user()->PIN;
        $createdby = $createdby ? $createdby : current_user()->id;
        $loan = $this->loan_info($old_LID)->row();
        if (!$loan || (string) $loan->PIN !== (string) $pin) {
            return array('success' => false, 'message' => 'Offset loan not found: ' . $old_LID);
        }
        if ((int) $loan->status !== 4 || (int) $loan->disburse !== 1) {
            return array('success' => false, 'message' => 'Loan ' . $old_LID . ' is not an active disbursed loan.');
        }

        $breakdown = $this->get_loan_outstanding_for_offset($old_LID, $paydate, $override);
        if (!$breakdown || $breakdown['total'] <= 0.009) {
            // Already clear — just force closed if needed
            $this->db->update('loan_contract', array('status' => 5), array('LID' => $old_LID, 'PIN' => $pin, 'status' => 4));
            return array('success' => true, 'message' => 'Loan already settled.');
        }

        $this->ensure_repayment_penalty_days_column();
        $is_bb_fixed = $this->is_bb_fixed_loan($loan);
        // A fixed Beginning Balance loan settles as one installment-0 row; its
        // schedule rows are only markers and are closed below.
        $open = $is_bb_fixed ? array() : $this->open_repayment_installment($old_LID);
        $receipt = $this->loan_repay_receipt($old_LID, $breakdown['total'], $paydate, substr('OFFSET-' . $new_LID, 0, 20));

        if (!empty($open)) {
            $this->load->model('setting_model');
            $product = $this->setting_model->loanproduct($loan->product_type)->row();

            // Assess every open installment so each component is spread over the
            // rows in proportion to what that row actually carries. The last row
            // takes the rounding remainder so the totals match the GL exactly.
            $rows = array();
            $assessed = array('principle' => 0.0, 'interest' => 0.0, 'penalty' => 0.0);
            foreach ($open as $sched) {
                $state = $this->_penalty_state($product, $sched, $paydate);
                $row = array(
                    'sched' => $sched,
                    'principle' => round((float) $sched->principle, 2),
                    'interest' => round((float) $sched->interest, 2),
                    'penalty' => !empty($state['is_overdue']) ? round((float) $state['penalty'], 2) : 0.0,
                    'months' => !empty($state['is_overdue']) ? (int) $state['penalty_months'] : 0,
                    'days' => !empty($state['is_overdue']) ? (int) $state['penalty_days'] : 0,
                );
                $assessed['principle'] = round($assessed['principle'] + $row['principle'], 2);
                $assessed['interest'] = round($assessed['interest'] + $row['interest'], 2);
                $assessed['penalty'] = round($assessed['penalty'] + $row['penalty'], 2);
                $rows[] = $row;
            }

            $interest_waived = isset($breakdown['interest_waived']) ? (float) $breakdown['interest_waived'] : 0.0;
            $target = array(
                'principle' => round($breakdown['principal'], 2),
                // Only the collected part is settled; a waiver is recorded in
                // loan_waiver_log and never becomes receivable. Penalty and
                // interest must be treated identically - the payoff total already
                // nets both, so leaving interest gross here overstated the
                // sub-ledger and broke principal + interest + penalty == payoff.
                'interest' => round(max(0, $breakdown['interest'] - $interest_waived), 2),
                'penalty' => round(max(0, $breakdown['penalty'] - $breakdown['penalty_waived']), 2),
            );
            $extra_other = round($breakdown['other'], 2);
            if ($extra_other > 0.009) {
                // 'Other' is not part of the schedule; fold it into the last row's
                // principal so the settled total still equals the payoff.
                $target['principle'] = round($target['principle'] + $extra_other, 2);
            }
            $allocated = array('principle' => 0.0, 'interest' => 0.0, 'penalty' => 0.0);
            $last_index = count($rows) - 1;
            foreach ($rows as $index => $row) {
                $is_last = ($index === $last_index);
                $values = array();
                foreach (array('principle', 'interest', 'penalty') as $component) {
                    $pool = ($component === 'principle') ? $assessed['principle'] : $assessed[$component];
                    if ($is_last) {
                        $values[$component] = round($target[$component] - $allocated[$component], 2);
                    } elseif ($pool > 0.009) {
                        $share = $row[$component] / $pool;
                        $values[$component] = round($target[$component] * $share, 2);
                    } else {
                        $values[$component] = 0.0;
                    }
                    $allocated[$component] = round($allocated[$component] + $values[$component], 2);
                }
                $sched = $row['sched'];
                $line_amount = round($values['principle'] + $values['interest'] + $values['penalty'], 2);
                $this->db->insert('loan_contract_repayment', array(
                    'LID' => $old_LID,
                    'receipt' => $receipt,
                    'installment' => $sched->installment_number,
                    'amount' => $line_amount,
                    'penalt' => $values['penalty'],
                    'paydate' => $paydate,
                    'interest' => $values['interest'],
                    'duedate' => $sched->repaydate,
                    'principle' => $values['principle'],
                    'balance' => 0,
                    'penalty_months' => $row['months'],
                    'penalty_days' => $row['days'],
                    'iliyobaki' => 0,
                    'createdby' => $createdby,
                    'month' => isset($sched->month) ? $sched->month : date('Ym', strtotime($paydate)),
                    'PIN' => $pin,
                ));
            }
            $this->db->where('LID', $old_LID);
            $this->db->where('PIN', $pin);
            $this->db->where('status', 0);
            $this->db->update('loan_contract_repayment_schedule', array('status' => 2));
        } else {
            $this->db->insert('loan_contract_repayment', array(
                'LID' => $old_LID,
                'receipt' => $receipt,
                'installment' => 0,
                'amount' => $breakdown['total'],
                'penalt' => round(max(0, $breakdown['penalty'] - $breakdown['penalty_waived']), 2),
                'paydate' => $paydate,
                'interest' => round(max(0, $breakdown['interest'] - (isset($breakdown['interest_waived']) ? (float) $breakdown['interest_waived'] : 0.0)), 2),
                'duedate' => $paydate,
                'principle' => round($breakdown['principal'] + $breakdown['other'], 2),
                'balance' => 0,
                'penalty_months' => $breakdown['penalty_months'],
                'penalty_days' => $breakdown['penalty_days'],
                'iliyobaki' => 0,
                'createdby' => $createdby,
                'month' => date('Ym', strtotime($paydate)),
                'PIN' => $pin,
            ));
            if ($is_bb_fixed) {
                $this->db->where('LID', $old_LID)->where('PIN', $pin)->where('status', 0)
                    ->update('loan_contract_repayment_schedule', array('status' => 2));
            }
        }

        $this->db->update('loan_contract', array('status' => 5), array(
            'LID' => $old_LID,
            'PIN' => $pin,
            'status' => 4,
            'disburse' => 1,
        ));

        return array(
            'success' => true,
            'message' => 'Offset settled ' . $old_LID,
            'receipt' => $receipt,
            'amount' => $breakdown['total'],
            'penalty_waived' => $breakdown['penalty_waived'],
            'interest_waived' => $breakdown['interest_waived'],
        );
    }

    function loan_repay_list() {
        $pin = current_user()->PIN;
        return $this->db->query("SELECT loan_contract.*,members.firstname,members.middlename,members.lastname  FROM loan_contract INNER JOIN members ON members.PID=loan_contract.PID WHERE loan_contract.PIN='$pin' AND loan_contract.status=4 AND loan_contract.disburse=1 ORDER BY loan_contract.LID ASC")->result();
    }

    /**
     * Count released loans (status=4, disburse=1) that still have outstanding balance (open installments).
     */
    function count_loan_repayment_list_released_with_balance($key = null, $date_from = null, $date_to = null, $product_id = null) {
        $pin = current_user()->PIN;
        $sql = "SELECT COUNT(DISTINCT lc.LID) AS cnt FROM loan_contract lc
                INNER JOIN members m ON m.PID = lc.PID
                INNER JOIN loan_contract_repayment_schedule rs ON rs.LID = lc.LID AND rs.status = 0 AND rs.PIN = " . (int)$pin . "
                WHERE lc.PIN = " . (int)$pin . " AND lc.status = 4 AND lc.disburse = 1";
        if (!is_null($key) && trim($key) !== '') {
            $key_esc = $this->db->escape_like_str($key);
            $sql .= " AND (lc.LID LIKE " . $this->db->escape($key_esc . '%') . " OR lc.member_id LIKE " . $this->db->escape($key_esc . '%') . " OR m.member_id LIKE " . $this->db->escape($key_esc . '%') . " OR m.firstname LIKE " . $this->db->escape('%' . $key_esc . '%') . " OR m.middlename LIKE " . $this->db->escape('%' . $key_esc . '%') . " OR m.lastname LIKE " . $this->db->escape('%' . $key_esc . '%') . " OR CONCAT(m.firstname, ' ', m.lastname) LIKE " . $this->db->escape('%' . $key_esc . '%') . " OR CONCAT(m.firstname, ' ', m.middlename, ' ', m.lastname) LIKE " . $this->db->escape('%' . $key_esc . '%') . ")";
        }
        if (!empty($date_from)) {
            $sql .= " AND DATE(lc.applicationdate) >= " . $this->db->escape($date_from);
        }
        if (!empty($date_to)) {
            $sql .= " AND DATE(lc.applicationdate) <= " . $this->db->escape($date_to);
        }
        if (!empty($product_id) && $product_id !== 'all') {
            $sql .= " AND lc.product_type = " . (int) $product_id;
        }
        $row = $this->db->query($sql)->row();
        return $row ? (int)$row->cnt : 0;
    }

    /**
     * Get released loans (status=4, disburse=1) that still have outstanding balance, for repayment list page (pagination).
     */
    function loan_repayment_list_released_with_balance($key = null, $limit = null, $start = 0, $date_from = null, $date_to = null, $product_id = null) {
        $pin = current_user()->PIN;
        $sql = "SELECT lc.*, m.member_id, m.firstname, m.middlename, m.lastname,
                       lp.name AS product_name
                FROM loan_contract lc
                INNER JOIN members m ON m.PID = lc.PID
                LEFT JOIN loan_product lp ON lp.id = lc.product_type AND lp.PIN = lc.PIN
                INNER JOIN loan_contract_repayment_schedule rs ON rs.LID = lc.LID AND rs.status = 0 AND rs.PIN = " . (int)$pin . "
                WHERE lc.PIN = " . (int)$pin . " AND lc.status = 4 AND lc.disburse = 1";
        if (!is_null($key) && trim($key) !== '') {
            $key_esc = $this->db->escape_like_str($key);
            $sql .= " AND (lc.LID LIKE " . $this->db->escape($key_esc . '%') . " OR lc.member_id LIKE " . $this->db->escape($key_esc . '%') . " OR m.member_id LIKE " . $this->db->escape($key_esc . '%') . " OR m.firstname LIKE " . $this->db->escape('%' . $key_esc . '%') . " OR m.middlename LIKE " . $this->db->escape('%' . $key_esc . '%') . " OR m.lastname LIKE " . $this->db->escape('%' . $key_esc . '%') . " OR CONCAT(m.firstname, ' ', m.lastname) LIKE " . $this->db->escape('%' . $key_esc . '%') . " OR CONCAT(m.firstname, ' ', m.middlename, ' ', m.lastname) LIKE " . $this->db->escape('%' . $key_esc . '%') . ")";
        }
        if (!empty($date_from)) {
            $sql .= " AND DATE(lc.applicationdate) >= " . $this->db->escape($date_from);
        }
        if (!empty($date_to)) {
            $sql .= " AND DATE(lc.applicationdate) <= " . $this->db->escape($date_to);
        }
        if (!empty($product_id) && $product_id !== 'all') {
            $sql .= " AND lc.product_type = " . (int) $product_id;
        }
        $sql .= " GROUP BY lc.LID ORDER BY lc.applicationdate DESC";
        if (!is_null($limit)) {
            $sql .= " LIMIT " . (int)$limit . " OFFSET " . (int)$start;
        }
        return $this->db->query($sql)->result();
    }

    /**
     * Lifecycle filter keys used on Loan List (derived; does not change loan_contract.status).
     */
    function loan_lifecycle_filter_keys() {
        return array('pending_release', 'released_unposted', 'active', 'past_due');
    }

    function is_loan_lifecycle_filter($status) {
        return $status !== null && $status !== '' && in_array((string) $status, $this->loan_lifecycle_filter_keys(), true);
    }

    function _loan_list_grace_days() {
        return defined('MAX_NUMBER_DAYS_OVERDUE_PENALT') ? (int) MAX_NUMBER_DAYS_OVERDUE_PENALT : 0;
    }

    function _sql_loan_has_open_release($lc_alias = 'loan_contract') {
        return "EXISTS (
            SELECT 1 FROM loan_contract_disburse lcd
            WHERE lcd.LID = {$lc_alias}.LID
              AND lcd.PIN = {$lc_alias}.PIN
              AND lcd.release_status IN ('pending', 'draft')
        )";
    }

    function _sql_loan_is_past_due($lc_alias = 'loan_contract') {
        $grace = $this->_loan_list_grace_days();
        return "(EXISTS (
            SELECT 1 FROM loan_contract_repayment_schedule rs
            WHERE rs.LID = {$lc_alias}.LID
              AND rs.PIN = {$lc_alias}.PIN
              AND rs.status = 0
              AND DATE_ADD(rs.repaydate, INTERVAL {$grace} DAY) < CURDATE()
        )" . $this->_sql_bb_fixed_past_due_or($lc_alias) . ")";
    }

    /**
     * SQL " AND ..." leaving fixed Beginning Balance loans out of schedule / penalty
     * reviews (they have neither). Empty when TAPSTEMCO_BB_FIXED_BALANCE is off.
     */
    function _sql_exclude_bb_fixed($lc_alias = 'loan_contract') {
        if (!defined('TAPSTEMCO_BB_FIXED_BALANCE') || !TAPSTEMCO_BB_FIXED_BALANCE) {
            return '';
        }
        return " AND ({$lc_alias}.evaluated IS NULL OR {$lc_alias}.evaluated <> 'BEGINNING_BALANCE')";
    }

    /**
     * SQL " OR ..." making a fixed Beginning Balance loan past due whenever a balance
     * remains (its schedule rows stay open, status 0, until the balance is zero).
     * Empty when TAPSTEMCO_BB_FIXED_BALANCE is off.
     */
    function _sql_bb_fixed_past_due_or($lc_alias = 'loan_contract') {
        if (!defined('TAPSTEMCO_BB_FIXED_BALANCE') || !TAPSTEMCO_BB_FIXED_BALANCE) {
            return '';
        }
        return " OR ({$lc_alias}.evaluated = 'BEGINNING_BALANCE' AND EXISTS (
            SELECT 1 FROM loan_contract_repayment_schedule rsb
            WHERE rsb.LID = {$lc_alias}.LID AND rsb.PIN = {$lc_alias}.PIN AND rsb.status = 0
        ))";
    }

    function _lifecycle_filter_sql($lifecycle, $lc_alias = 'loan_contract') {
        $lifecycle = (string) $lifecycle;
        $open_rel = $this->_sql_loan_has_open_release($lc_alias);
        $past_due = $this->_sql_loan_is_past_due($lc_alias);
        if ($lifecycle === 'pending_release') {
            return "{$lc_alias}.status IN (4,6,9) AND {$lc_alias}.disburse = 0 AND NOT ({$open_rel})";
        }
        if ($lifecycle === 'released_unposted') {
            return "{$lc_alias}.status IN (4,6,9) AND {$lc_alias}.disburse = 0 AND ({$open_rel})";
        }
        if ($lifecycle === 'active') {
            return "{$lc_alias}.status IN (4,6,9) AND {$lc_alias}.disburse = 1 AND NOT ({$past_due})";
        }
        if ($lifecycle === 'past_due') {
            return "{$lc_alias}.status IN (4,6,9) AND {$lc_alias}.disburse = 1 AND ({$past_due})";
        }
        return '1=0';
    }

    function _lifecycle_select_sql($lc_alias = 'loan_contract') {
        $grace = $this->_loan_list_grace_days();
        return ",
            (SELECT lcd.release_status FROM loan_contract_disburse lcd
             WHERE lcd.LID = {$lc_alias}.LID AND lcd.PIN = {$lc_alias}.PIN
               AND lcd.release_status IN ('pending','draft')
             ORDER BY lcd.id DESC LIMIT 1) AS open_release_status,
            (EXISTS (
                SELECT 1 FROM loan_contract_repayment_schedule rs
                WHERE rs.LID = {$lc_alias}.LID AND rs.PIN = {$lc_alias}.PIN
                  AND rs.status = 0
                  AND DATE_ADD(rs.repaydate, INTERVAL {$grace} DAY) < CURDATE()
            )" . $this->_sql_bb_fixed_past_due_or($lc_alias) . ") AS is_past_due_flag";
    }

    /**
     * Resolve display lifecycle for a loan_contract list row.
     * Approval statuses keep loan_status.name; Accepted/disbursed family show lifecycle labels.
     */
    function resolve_loan_lifecycle($row) {
        $this->lang->load('loan');
        $status = isset($row->status) ? (string) $row->status : '';
        $base_name = isset($row->name) ? $row->name : '';

        if ($status === 'bb' || !empty($row->is_beginning_balance)) {
            return array(
                'code' => 'bb',
                'name' => ($base_name !== '' ? $base_name : 'Beginning Balance'),
                'pill' => 'bb',
                'override_name' => false,
            );
        }

        if (in_array($status, array('0', '1', '2', '3', '5', '7', '8'), true)) {
            $pill = 'other';
            if ($status === '0') {
                $pill = 'new';
            } else if ($status === '1') {
                $pill = 'eval';
            } else if ($status === '2') {
                $pill = 'rejected';
            } else if ($status === '5') {
                $pill = 'closed';
            } else if ($status === '7' || $status === '8') {
                $pill = 'mixed';
            }
            return array(
                'code' => $status,
                'name' => $base_name,
                'pill' => $pill,
                'override_name' => false,
            );
        }

        $disburse = isset($row->disburse) && ((string) $row->disburse === '1' || $row->disburse === 1 || $row->disburse === true);
        $past_due = !empty($row->is_past_due_flag) && (string) $row->is_past_due_flag !== '0';
        $open_release = !empty($row->open_release_status);

        if ($disburse) {
            if ($past_due) {
                return array(
                    'code' => 'past_due',
                    'name' => $this->_loan_lang_message('loan_lifecycle_past_due', 'Past Due'),
                    'pill' => 'past-due',
                    'override_name' => true,
                );
            }
            return array(
                'code' => 'active',
                'name' => $this->_loan_lang_message('loan_lifecycle_active', 'Active'),
                'pill' => 'active',
                'override_name' => true,
            );
        }

        if ($open_release) {
            return array(
                'code' => 'released_unposted',
                'name' => $this->_loan_lang_message('loan_lifecycle_released_unposted', 'Released not posted'),
                'pill' => 'released-unposted',
                'override_name' => true,
            );
        }

        if (in_array($status, array('4', '6', '9'), true)) {
            return array(
                'code' => 'pending_release',
                'name' => $this->_loan_lang_message('loan_lifecycle_pending_release', 'Pending Release'),
                'pill' => 'pending-release',
                'override_name' => true,
            );
        }

        return array(
            'code' => $status,
            'name' => $base_name,
            'pill' => 'other',
            'override_name' => false,
        );
    }

    function enrich_loan_list_lifecycle($rows) {
        if (empty($rows) || !is_array($rows)) {
            return $rows;
        }
        foreach ($rows as $row) {
            $info = $this->resolve_loan_lifecycle($row);
            $row->lifecycle_code = $info['code'];
            $row->lifecycle_name = $info['name'];
            $row->lifecycle_pill = $info['pill'];
            if (!empty($info['override_name'])) {
                $row->name = $info['name'];
            }
        }
        return $rows;
    }

    private function _loan_list_product_sql($product_id, $source = 'contract') {
        if ($product_id === null || $product_id === '' || $product_id === 'all') {
            return '';
        }
        $id = (int) $product_id;
        if ($id < 1) {
            return '';
        }
        if ($source === 'bb') {
            return ' AND loan_beginning_balances.loan_product_id = ' . $id;
        }
        return ' AND loan_contract.product_type = ' . $id;
    }

    /**
     * Application date range filter for the Loan List.
     * Empty/null (the default) means "all" - no restriction on the application date.
     *
     * @param string|null $date_from Y-m-d lower bound (inclusive)
     * @param string|null $date_to   Y-m-d upper bound (inclusive)
     * @param string $column fully qualified date column to filter on
     * @return string SQL fragment starting with " AND " (empty when no range is set)
     */
    private function _loan_list_date_sql($date_from, $date_to, $column) {
        $sql = '';
        if (!empty($date_from)) {
            $sql .= " AND DATE($column) >= " . $this->db->escape($date_from);
        }
        if (!empty($date_to)) {
            $sql .= " AND DATE($column) <= " . $this->db->escape($date_to);
        }
        return $sql;
    }

    function count_loan($key = null, $status = null, $product_id = null, $date_from = null, $date_to = null) {
        $pin = current_user()->PIN;
        
        // Filter: Beginning Balance only (from loan_beginning_balances)
        if ($status !== null && $status !== '' && (string)$status === 'bb') {
            $sql_bb = "SELECT loan_beginning_balances.id FROM loan_beginning_balances INNER JOIN members ON members.member_id=loan_beginning_balances.member_id WHERE loan_beginning_balances.PIN='$pin' AND members.PIN='$pin'";
            $sql_bb .= " AND (loan_beginning_balances.loan_id IS NULL OR loan_beginning_balances.loan_id NOT IN (SELECT LID FROM loan_contract WHERE PIN='$pin'))";
            $sql_bb .= $this->_loan_list_product_sql($product_id, 'bb');
            $sql_bb .= $this->_loan_list_date_sql($date_from, $date_to, 'loan_beginning_balances.disbursement_date');
            if (!is_null($key)) {
                $sql_bb .= " AND (loan_beginning_balances.loan_id LIKE " . $this->db->escape($key . '%') . " OR loan_beginning_balances.member_id LIKE " . $this->db->escape($key . '%') . " OR members.firstname LIKE " . $this->db->escape($key . '%') . " OR members.lastname LIKE " . $this->db->escape($key . '%') . ")";
            }
            return $this->db->query($sql_bb)->num_rows();
        }

        // Lifecycle filters (derived from disburse / release / schedule)
        if ($this->is_loan_lifecycle_filter($status)) {
            $sql = "SELECT loan_contract.LID FROM loan_contract INNER JOIN members ON members.PID=loan_contract.PID WHERE loan_contract.PIN='$pin' AND (" . $this->_lifecycle_filter_sql($status, 'loan_contract') . ")";
            $sql .= $this->_loan_list_product_sql($product_id, 'contract');
            $sql .= $this->_loan_list_date_sql($date_from, $date_to, 'loan_contract.applicationdate');
            if (!is_null($key)) {
                $sql .= " AND (loan_contract.LID LIKE " . $this->db->escape($key . '%') . " OR loan_contract.member_id LIKE " . $this->db->escape($key . '%') . " OR members.firstname LIKE " . $this->db->escape($key . '%') . " OR members.lastname LIKE " . $this->db->escape($key . '%') . ")";
            }
            return $this->db->query($sql)->num_rows();
        }

        // When status filter is set, count only loan_contract with that status
        if ($status !== null && $status !== '') {
            $sql = "SELECT loan_contract.LID FROM loan_contract INNER JOIN members ON members.PID=loan_contract.PID WHERE loan_contract.PIN='$pin' AND loan_contract.status=" . $this->db->escape($status);
            $sql .= $this->_loan_list_product_sql($product_id, 'contract');
            $sql .= $this->_loan_list_date_sql($date_from, $date_to, 'loan_contract.applicationdate');
            if (!is_null($key)) {
                $sql .= " AND (loan_contract.LID LIKE " . $this->db->escape($key . '%') . " OR loan_contract.member_id LIKE " . $this->db->escape($key . '%') . " OR members.firstname LIKE " . $this->db->escape($key . '%') . " OR members.lastname LIKE " . $this->db->escape($key . '%') . ")";
            }
            return $this->db->query($sql)->num_rows();
        }
        
        // Count regular loans from loan_contract
        $sql = "SELECT loan_contract.* FROM loan_contract INNER JOIN members ON members.PID=loan_contract.PID WHERE loan_contract.PIN='$pin'  ";

        $sql .= $this->_loan_list_product_sql($product_id, 'contract');
        $sql .= $this->_loan_list_date_sql($date_from, $date_to, 'loan_contract.applicationdate');
        if (!is_null($key)) {
            $sql .= "  AND (loan_contract.LID LIKE '$key%' OR loan_contract.member_id LIKE '$key%' OR members.firstname LIKE '$key%' OR members.lastname LIKE '$key%')";
        }
        
        $count = count($this->db->query($sql)->result());
        
        // Count loan beginning balances
        $sql_bb = "SELECT loan_beginning_balances.* FROM loan_beginning_balances INNER JOIN members ON members.member_id=loan_beginning_balances.member_id WHERE loan_beginning_balances.PIN='$pin' AND members.PIN='$pin'";
        
        // Exclude beginning balances that already have corresponding loan_contract entries
        $sql_bb .= " AND (loan_beginning_balances.loan_id IS NULL OR loan_beginning_balances.loan_id NOT IN (SELECT LID FROM loan_contract WHERE PIN='$pin'))";
        $sql_bb .= $this->_loan_list_product_sql($product_id, 'bb');
        $sql_bb .= $this->_loan_list_date_sql($date_from, $date_to, 'loan_beginning_balances.disbursement_date');
        
        if (!is_null($key)) {
            $sql_bb .= " AND (loan_beginning_balances.loan_id LIKE '$key%' OR loan_beginning_balances.member_id LIKE '$key%' OR members.firstname LIKE '$key%' OR members.lastname LIKE '$key%')";
        }
        
        $count_bb = count($this->db->query($sql_bb)->result());
        
        return $count + $count_bb;
    }

    function search_loan($key, $limit, $start, $status = null, $product_id = null, $date_from = null, $date_to = null) {
        $pin = current_user()->PIN;
        $life_select = $this->_lifecycle_select_sql('loan_contract');
        
        // Filter: Beginning Balance only
        if ($status !== null && $status !== '' && (string)$status === 'bb') {
            $sql_bb = "SELECT 
                        COALESCE(loan_beginning_balances.loan_id, CONCAT('BB-', loan_beginning_balances.id)) as LID,
                        members.PID,
                        loan_beginning_balances.member_id,
                        COALESCE(loan_beginning_balances.loan_amount, loan_beginning_balances.principal_balance) as basic_amount,
                        loan_beginning_balances.term as number_istallment,
                        loan_beginning_balances.monthly_amort as installment_amount,
                        loan_beginning_balances.interest_balance as total_interest_amount,
                        loan_beginning_balances.total_balance as total_loan,
                        'Beginning Balance' as name,
                        'bb' as status,
                        1 as edit,
                        1 as is_beginning_balance,
                        loan_beginning_balances.id as bb_id,
                        loan_beginning_balances.posted as bb_posted,
                        loan_beginning_balances.fiscal_year_id as bb_fiscal_year_id,
                        COALESCE(loan_product.`interval`, 1) as `interval`,
                        loan_beginning_balances.disbursement_date as applicationdate,
                        loan_product.name as product_name,
                        loan_beginning_balances.created_at as createdon,
                        loan_beginning_balances.created_by as createdby,
                        TRIM(CONCAT(IFNULL(users.first_name,''), ' ', IFNULL(users.last_name,''))) as encoded_by_name
                    FROM loan_beginning_balances 
                    INNER JOIN members ON members.member_id=loan_beginning_balances.member_id 
                    LEFT JOIN loan_product ON loan_product.id=loan_beginning_balances.loan_product_id AND loan_product.PIN='$pin'
                    LEFT JOIN users ON users.id = loan_beginning_balances.created_by
                    WHERE loan_beginning_balances.PIN='$pin' AND members.PIN='$pin'";
            $sql_bb .= " AND (loan_beginning_balances.loan_id IS NULL OR loan_beginning_balances.loan_id NOT IN (SELECT LID FROM loan_contract WHERE PIN='$pin'))";
            $sql_bb .= $this->_loan_list_product_sql($product_id, 'bb');
            $sql_bb .= $this->_loan_list_date_sql($date_from, $date_to, 'loan_beginning_balances.disbursement_date');
            if (!is_null($key)) {
                $sql_bb .= " AND (loan_beginning_balances.loan_id LIKE '$key%' OR loan_beginning_balances.member_id LIKE '$key%' OR members.firstname LIKE '$key%' OR members.lastname LIKE '$key%')";
            }
            $sql_bb .= " ORDER BY loan_beginning_balances.disbursement_date DESC, loan_beginning_balances.created_at DESC LIMIT " . (int)$limit . " OFFSET " . (int)$start;
            return $this->enrich_loan_list_lifecycle($this->db->query($sql_bb)->result());
        }

        // Lifecycle filters
        if ($this->is_loan_lifecycle_filter($status)) {
            $sql = "SELECT loan_contract.*,loan_status.name,loan_product.name AS product_name" . $life_select . ", COALESCE(lbb.created_at, loan_contract.createdon) AS encoded_on, TRIM(CONCAT(IFNULL(encoded_user.first_name,''), ' ', IFNULL(encoded_user.last_name,''))) AS encoded_by_name FROM loan_contract INNER JOIN members ON members.PID=loan_contract.PID ";
            $sql .= " INNER JOIN loan_status ON loan_status.code=loan_contract.status ";
            $sql .= " LEFT JOIN loan_product ON loan_product.id=loan_contract.product_type AND loan_product.PIN='$pin' ";
            $sql .= " LEFT JOIN loan_beginning_balances lbb ON lbb.loan_id = loan_contract.LID AND lbb.PIN = loan_contract.PIN ";
            $sql .= " LEFT JOIN users encoded_user ON encoded_user.id = COALESCE(lbb.created_by, loan_contract.createdby) ";
            $sql .= " WHERE loan_contract.PIN='$pin' AND (" . $this->_lifecycle_filter_sql($status, 'loan_contract') . ")";
            $sql .= $this->_loan_list_product_sql($product_id, 'contract');
            $sql .= $this->_loan_list_date_sql($date_from, $date_to, 'loan_contract.applicationdate');
            if (!is_null($key)) {
                $sql .= " AND ( loan_contract.LID LIKE '$key%' OR loan_contract.member_id LIKE '$key%' OR members.firstname LIKE '$key%' OR members.lastname LIKE '$key%')";
            }
            $sql .= " ORDER BY loan_contract.applicationdate DESC LIMIT " . (int)$limit . " OFFSET " . (int)$start;
            return $this->enrich_loan_list_lifecycle($this->db->query($sql)->result());
        }

        // When status filter is set, get only loan_contract with that status (no beginning balances)
        if ($status !== null && $status !== '') {
            $sql = "SELECT loan_contract.*,loan_status.name,loan_product.name AS product_name" . $life_select . ", COALESCE(lbb.created_at, loan_contract.createdon) AS encoded_on, TRIM(CONCAT(IFNULL(encoded_user.first_name,''), ' ', IFNULL(encoded_user.last_name,''))) AS encoded_by_name FROM loan_contract INNER JOIN members ON members.PID=loan_contract.PID ";
            $sql .= " INNER JOIN loan_status ON loan_status.code=loan_contract.status ";
            $sql .= " LEFT JOIN loan_product ON loan_product.id=loan_contract.product_type AND loan_product.PIN='$pin' ";
            $sql .= " LEFT JOIN loan_beginning_balances lbb ON lbb.loan_id = loan_contract.LID AND lbb.PIN = loan_contract.PIN ";
            $sql .= " LEFT JOIN users encoded_user ON encoded_user.id = COALESCE(lbb.created_by, loan_contract.createdby) ";
            $sql .= " WHERE loan_contract.PIN='$pin' AND loan_contract.status=" . $this->db->escape($status);
            $sql .= $this->_loan_list_product_sql($product_id, 'contract');
            $sql .= $this->_loan_list_date_sql($date_from, $date_to, 'loan_contract.applicationdate');
            if (!is_null($key)) {
                $sql .= " AND ( loan_contract.LID LIKE '$key%' OR loan_contract.member_id LIKE '$key%' OR members.firstname LIKE '$key%' OR members.lastname LIKE '$key%')";
            }
            $sql .= " ORDER BY loan_contract.applicationdate DESC LIMIT " . (int)$limit . " OFFSET " . (int)$start;
            return $this->enrich_loan_list_lifecycle($this->db->query($sql)->result());
        }
        
        // Get regular loans from loan_contract
        $sql = "SELECT loan_contract.*,loan_status.name,loan_product.name AS product_name" . $life_select . ", COALESCE(lbb.created_at, loan_contract.createdon) AS encoded_on, TRIM(CONCAT(IFNULL(encoded_user.first_name,''), ' ', IFNULL(encoded_user.last_name,''))) AS encoded_by_name FROM loan_contract INNER JOIN members ON members.PID=loan_contract.PID ";
        $sql .= " INNER JOIN loan_status ON loan_status.code=loan_contract.status ";
        $sql .= " LEFT JOIN loan_product ON loan_product.id=loan_contract.product_type AND loan_product.PIN='$pin' ";
        $sql .= " LEFT JOIN loan_beginning_balances lbb ON lbb.loan_id = loan_contract.LID AND lbb.PIN = loan_contract.PIN ";
        $sql .= " LEFT JOIN users encoded_user ON encoded_user.id = COALESCE(lbb.created_by, loan_contract.createdby) ";
        $sql .= " WHERE loan_contract.PIN='$pin'";
        $sql .= $this->_loan_list_product_sql($product_id, 'contract');
        $sql .= $this->_loan_list_date_sql($date_from, $date_to, 'loan_contract.applicationdate');

        if (!is_null($key)) {
            $sql .= "  AND ( loan_contract.LID LIKE '$key%' OR loan_contract.member_id LIKE '$key%' OR members.firstname LIKE '$key%' OR members.lastname LIKE '$key%')";
        }

        $sql.= " ORDER BY loan_contract.applicationdate DESC";
        
        $regular_loans = $this->db->query($sql)->result();
        
        // Get loan beginning balances that don't have corresponding loan_contract entries
        $sql_bb = "SELECT 
                        COALESCE(loan_beginning_balances.loan_id, CONCAT('BB-', loan_beginning_balances.id)) as LID,
                        members.PID,
                        loan_beginning_balances.member_id,
                        COALESCE(loan_beginning_balances.loan_amount, loan_beginning_balances.principal_balance) as basic_amount,
                        loan_beginning_balances.term as number_istallment,
                        loan_beginning_balances.monthly_amort as installment_amount,
                        loan_beginning_balances.interest_balance as total_interest_amount,
                        loan_beginning_balances.total_balance as total_loan,
                        'Beginning Balance' as name,
                        'bb' as status,
                        1 as edit,
                        1 as is_beginning_balance,
                        loan_beginning_balances.id as bb_id,
                        loan_beginning_balances.posted as bb_posted,
                        loan_beginning_balances.fiscal_year_id as bb_fiscal_year_id,
                        COALESCE(loan_product.`interval`, 1) as `interval`,
                        loan_beginning_balances.disbursement_date as applicationdate,
                        loan_product.name as product_name,
                        loan_beginning_balances.created_at as createdon,
                        loan_beginning_balances.created_by as createdby,
                        TRIM(CONCAT(IFNULL(users.first_name,''), ' ', IFNULL(users.last_name,''))) as encoded_by_name
                    FROM loan_beginning_balances 
                    INNER JOIN members ON members.member_id=loan_beginning_balances.member_id 
                    LEFT JOIN loan_product ON loan_product.id=loan_beginning_balances.loan_product_id AND loan_product.PIN='$pin'
                    LEFT JOIN users ON users.id = loan_beginning_balances.created_by
                    WHERE loan_beginning_balances.PIN='$pin' AND members.PIN='$pin'";
        
        // Exclude beginning balances that already have corresponding loan_contract entries
        $sql_bb .= " AND (loan_beginning_balances.loan_id IS NULL OR loan_beginning_balances.loan_id NOT IN (SELECT LID FROM loan_contract WHERE PIN='$pin'))";
        $sql_bb .= $this->_loan_list_product_sql($product_id, 'bb');
        $sql_bb .= $this->_loan_list_date_sql($date_from, $date_to, 'loan_beginning_balances.disbursement_date');
        
        if (!is_null($key)) {
            $sql_bb .= " AND (loan_beginning_balances.loan_id LIKE '$key%' OR loan_beginning_balances.member_id LIKE '$key%' OR members.firstname LIKE '$key%' OR members.lastname LIKE '$key%')";
        }
        
        $sql_bb .= " ORDER BY loan_beginning_balances.disbursement_date DESC, loan_beginning_balances.created_at DESC";
        
        $beginning_balances = $this->db->query($sql_bb)->result();
        
        // Combine results
        $all_results = array_merge($regular_loans, $beginning_balances);
        
        // Sort by applicationdate DESC
        usort($all_results, function($a, $b) {
            $dateA = isset($a->applicationdate) ? strtotime($a->applicationdate) : 0;
            $dateB = isset($b->applicationdate) ? strtotime($b->applicationdate) : 0;
            return $dateB - $dateA;
        });
        
        // Apply pagination
        return $this->enrich_loan_list_lifecycle(array_slice($all_results, $start, $limit));
    }

    function open_repayment_installment($LID) {
        $this->db->where('LID', $LID);
        $this->db->where('status', 0);
        $this->db->order_by('installment_number', 'ASC');
        return $this->db->get('loan_contract_repayment_schedule')->result();
    }

    function get_previous_remain_balance($LID) {
        $this->db->where('PIN', current_user()->PIN);
        $this->db->where('LID', $LID);
        $val = $this->db->get('loan_balance_carry')->row();
        if ($val) {
            return $val->balance;
        }

        return 0;
    }

    /**
     * Resolve overdue grace days for a loan product.
     * Product penalt_grace_days (optional) overrides MAX_NUMBER_DAYS_OVERDUE_PENALT when set (>= 0).
     *
     * @param object|null $product loan_product row
     * @return int
     */
    function get_penalt_grace_days($product = null) {
        $default = defined('MAX_NUMBER_DAYS_OVERDUE_PENALT') ? (int) MAX_NUMBER_DAYS_OVERDUE_PENALT : 0;
        if (!$product) {
            return $default;
        }
        if (!isset($product->penalt_grace_days) || $product->penalt_grace_days === null || $product->penalt_grace_days === '') {
            return $default;
        }
        if (!is_numeric($product->penalt_grace_days)) {
            return $default;
        }
        $days = (int) $product->penalt_grace_days;
        return ($days >= 0) ? $days : $default;
    }

    /**
     * True when the product row carries an explicit penalty period (0 or N days).
     */
    function _product_sets_penalt_period($product) {
        return (bool) ($product
            && isset($product->penalt_period_days)
            && $product->penalt_period_days !== null
            && $product->penalt_period_days !== ''
            && is_numeric($product->penalt_period_days)
            && (int) $product->penalt_period_days >= 0);
    }

    /**
     * Penalty accrual period for a product, in days.
     * 0 = the penalty percentage is charged ONCE per overdue installment;
     * N>0 = charged per N days past the grace end (30 = monthly, 7 = weekly, 1 = daily).
     * The product's penalt_period_days wins; blank/NULL falls back to the system
     * default (TAPSTEMCO_PENALTY_PERIOD_DAYS, **0 = once** since the 2026-09-22
     * cooperative decision: no proration and no growth while an installment sits
     * unpaid). Only a product that explicitly stores a period of its own
     * re-enables the escalating reading, for that product only.
     *
     * @param object|null $product loan_product row
     * @return int days per penalty period (0 = once)
     */
    function get_penalt_period_days($product = null) {
        $default = defined('TAPSTEMCO_PENALTY_PERIOD_DAYS') ? (int) TAPSTEMCO_PENALTY_PERIOD_DAYS : 0;
        if ($default < 0) {
            $default = 0;
        }
        if (!$this->_product_sets_penalt_period($product)) {
            return $default;
        }
        return (int) $product->penalt_period_days;
    }

    /**
     * Penalty assessment for one open schedule row as of $paydate.
     *
     * Single source of truth for the penalty formula, used by both
     * calculate_repayment_due() (what is due / previews) and
     * plan_loan_repayment_applications() (what actually posts), so a preview can
     * never disagree with the posted amount.
     *
     * Grace = product penalt_grace_days when set, else MAX_NUMBER_DAYS_OVERDUE_PENALT.
     * Method 1 = % of the instalment principal, method 2 = % of principal + interest.
     *
     * The repayment date decides everything (cooperative decision 2026-09-22):
     *
     *   paydate <= due date + grace          -> not overdue, no penalty
     *   paydate >  due date + grace          -> OVERDUE, charged ONE full penalty on
     *                                           this installment, never a fraction of
     *                                           it and never more than once, however
     *                                           long the installment then sits unpaid
     *
     * With the system period at 0 a product inherits "once" (see
     * get_penalt_period_days()); a product that stores its own period of N days
     * charges whole N-day periods past the grace end, rounded up, and
     * TAPSTEMCO_PENALTY_PRORATE = FALSE keeps those whole too, so nothing is ever
     * billed as a fraction of a period.
     *
     * @param object|null $product loan_product row
     * @param object      $row     loan_contract_repayment_schedule row
     * @param string      $paydate Y-m-d
     * @param bool        $legacy  counterfactual for the recalibration review:
     *                             charge the escalating whole-period rule even when
     *                             the period resolves to 0 ("once"). Never set on a
     *                             live calculation path.
     * @return array
     */
    function _penalty_state($product, $row, $paydate, $legacy = false) {
        $grace_days = $this->get_penalt_grace_days($product);
        $due_date = isset($row->repaydate) ? (string) $row->repaydate : '';
        $grace_end = ($due_date !== '') ? date('Y-m-d', strtotime($due_date . ' +' . $grace_days . ' days')) : '';

        $state = array(
            'is_overdue' => false,
            'grace_end' => $grace_end,
            'days' => 0,
            'months' => 0.0,
            'penalty_months' => 0,
            'penalty_days' => 0,
            'penalt_unit' => 0.0,
            'penalty' => 0.0,
            'period_days' => $this->get_penalt_period_days($product),
            'is_once' => false,
        );
        if ($grace_end === '' || empty($paydate) || strtotime($paydate) <= strtotime($grace_end)) {
            return $state;
        }

        $days = (int) floor((strtotime($paydate) - strtotime($grace_end)) / 86400);
        if ($days < 1) {
            // Same calendar day after the grace end (time-of-day / DST rounding).
            $days = 1;
        }

        $penalt_method = $product ? (int) $product->penalt_method : 0;
        $penalt_percentage = ($product && $product->penalt_percentage !== '' && $product->penalt_percentage !== null)
            ? (float) $product->penalt_percentage : 0;

        $principal = isset($row->principle) ? (float) $row->principle : 0;
        $interest = isset($row->interest) ? (float) $row->interest : 0;
        $unit = 0.0;
        if ($penalt_method == 1) {
            $unit = ($penalt_percentage / 100) * $principal;
        } else if ($penalt_method == 2) {
            $unit = ($penalt_percentage / 100) * ($principal + $interest);
        }

        $period_days = $state['period_days'];
        $is_once = ($period_days === 0);
        if ($is_once && $legacy) {
            // Review tool only: show what the older escalating rule would charge on
            // a product that now charges once, so the cooperative can see the delta.
            $period_days = (defined('TAPSTEMCO_PENALTY_PERIOD_DAYS') && (int) TAPSTEMCO_PENALTY_PERIOD_DAYS > 0)
                ? (int) TAPSTEMCO_PENALTY_PERIOD_DAYS
                : 30;
        }
        if ($period_days === 0) {
            // Cooperative policy: charge the penalty ONCE per overdue installment.
            // The full percentage is billed the moment the grace end passes - it is
            // never pro-rated by days and never grows while the row stays open.
            $months = 1.0;
        } else {
            $prorate = (!$legacy) && (!defined('TAPSTEMCO_PENALTY_PRORATE') || TAPSTEMCO_PENALTY_PRORATE);
            if ($prorate) {
                $months = $days / $period_days;
            } else if (!$this->_product_sets_penalt_period($product)) {
                // Policy fallback when the product leaves the period blank: charge
                // one full period immediately after grace, then another per period.
                $d1 = new DateTime($grace_end);
                $d2 = new DateTime($paydate);
                $months = (float) (($d1->diff($d2)->m + ($d1->diff($d2)->y * 12)) + 1);
            } else {
                // Whole product periods past the grace end, rounded up.
                $months = max(1.0, (float) ceil($days / $period_days));
            }
        }

        $state['is_overdue'] = true;
        $state['days'] = $days;
        $state['months'] = round($months, 4);
        $state['penalty_months'] = (int) ceil($months);
        $state['penalty_days'] = $days;
        $state['penalt_unit'] = round($unit, 4);
        $state['penalty'] = round($unit * $months, 2);
        $state['is_once'] = $is_once;
        return $state;
    }

    /**
     * Amount that clears one schedule row: its own repayamount, falling back to the
     * flat loan instalment when the schedule row does not carry one.
     *
     * NOTE: a row's `balance` is the REMAINING PRINCIPAL after that instalment
     * (Loanbase::create_repayment_schedule sets balance = principal - principle), it is
     * NOT an arrears carry. Adding it here made every collection a full payoff
     * (instalment + the whole outstanding principal). The genuine "amount already on
     * account" carry is get_previous_remain_balance() and is subtracted in
     * calculate_repayment_due(). The payoff amount (plan_loan_repayment_applications)
     * is instalment + balance + this row's penalty + the interest and penalty of every
     * later instalment already due, so a payment short of that never closes the loan.
     */
    function _schedule_line_amount($row, $fallback_installment = 0) {
        $line = (isset($row->repayamount) ? (float) $row->repayamount : 0);
        if ($line <= 0.009) {
            $line = (float) $fallback_installment;
        }
        return round($line, 2);
    }

    /**
     * Amount due for a fixed Beginning Balance loan: one line carrying the remaining
     * Beginning Balance principal / interest / penalty. Nothing is computed from the
     * schedule and no penalty is assessed; any positive amount may be applied.
     */
    private function _bb_repayment_due($loaninfo, $paydate, $empty) {
        $balance = $this->get_bb_loan_balance($loaninfo->LID);
        $out = clone $empty;
        $out->is_bb_fixed = true;
        $out->bb_balance = $balance;
        $out->installment_amount = round((float) $loaninfo->installment_amount, 2);
        if (!$balance || $balance['total'] <= 0.009) {
            $out->suggested_amount = 0;
            return $out;
        }
        $first = $this->db->select_min('repaydate')
            ->where('LID', $loaninfo->LID)
            ->where('PIN', $loaninfo->PIN)
            ->get('loan_contract_repayment_schedule')
            ->row();
        $due_date = ($first && !empty($first->repaydate)) ? $first->repaydate : $paydate;
        $item = (object) array(
            'installment' => 0,
            'due_date' => $due_date,
            'grace_end' => $due_date,
            'status' => 'overdue',
            'is_bb_fixed' => true,
            'installment_amount' => round($balance['principal'] + $balance['interest'], 2),
            'scheduled_amount' => round($balance['principal'] + $balance['interest'], 2),
            'loan_installment_amount' => $out->installment_amount,
            'carry' => $balance['principal'],
            'principle' => $balance['principal'],
            'interest' => $balance['interest'],
            'penalty' => $balance['penalty'],
            'penalty_months' => 0,
            'penalty_days' => 0,
            'total' => $balance['total'],
        );
        $out->items = array($item);
        $out->total_installments = $item->installment_amount;
        $out->total_principle = $balance['principal'];
        $out->total_interest = $balance['interest'];
        $out->total_penalty = $balance['penalty'];
        $out->total_due = $balance['total'];
        $out->net_due = $balance['total'];
        $out->minimum_to_apply = 0;
        $out->suggested_amount = $balance['total'];
        $out->has_overdue = true;
        $out->overdue_count = 1;
        return $out;
    }

    /**
     * Calculate what is due as of $paydate for open schedule installments.
     * Matches loan_repayment_process / loan_repayment_save overdue rules:
     * grace = product penalt_grace_days if set, else MAX_NUMBER_DAYS_OVERDUE_PENALT; after grace, penalty months apply.
     *
     * @param string $LID
     * @param string $paydate Y-m-d
     * @param bool   $legacy_penalty force the legacy penalty month rule (review tool)
     * @return object
     */
    function calculate_repayment_due($LID, $paydate, $legacy_penalty = false) {
        $loaninfo = $this->loan_info($LID)->row();
        $empty = (object) array(
            'items' => array(),
            'total_installments' => 0,
            'total_penalty' => 0,
            'total_due' => 0,
            'carry_balance' => 0,
            'net_due' => 0,
            'minimum_to_apply' => 0,
            'suggested_amount' => 0,
            'grace_days' => defined('MAX_NUMBER_DAYS_OVERDUE_PENALT') ? (int) MAX_NUMBER_DAYS_OVERDUE_PENALT : 0,
            'penalt_percentage' => 0,
            'penalt_method' => 0,
            'penalt_period_days' => 0,
            'installment_amount' => 0,
            'paydate' => $paydate,
            'has_overdue' => false,
            'overdue_count' => 0,
        );
        if (!$loaninfo || empty($paydate)) {
            return $empty;
        }

        if ($this->is_bb_fixed_loan($loaninfo)) {
            return $this->_bb_repayment_due($loaninfo, $paydate, $empty);
        }

        $product = $this->setting_model->loanproduct($loaninfo->product_type)->row();
        $penalt_method = $product ? (int) $product->penalt_method : 0;
        $penalt_percentage = $product && $product->penalt_percentage !== '' && $product->penalt_percentage !== null
            ? (float) $product->penalt_percentage : 0;
        $grace_days = $this->get_penalt_grace_days($product);
        $period_days = $this->get_penalt_period_days($product);
        $installment_amount = round((float) $loaninfo->installment_amount, 2);
        $carry = round((float) $this->get_previous_remain_balance($LID), 2);
        $open = $this->open_repayment_installment($LID);

        $items = array();
        $total_installments = 0;
        $total_principle = 0;
        $total_interest = 0;
        $total_penalty = 0;
        $has_overdue = false;
        $overdue_count = 0;

        foreach ($open as $row) {
            $due_date = $row->repaydate;
            // Only installments whose due date has arrived as of payment date
            if (strtotime($due_date) > strtotime($paydate)) {
                break;
            }

            // Bill what this schedule row actually asks for (its own repayamount),
            // not the remaining principal and not the flat loan instalment.
            $line_amount = $this->_schedule_line_amount($row, $installment_amount);
            $pen = $this->_penalty_state($product, $row, $paydate, $legacy_penalty);
            $is_overdue = !empty($pen['is_overdue']);
            $penalty = $is_overdue ? (float) $pen['penalty'] : 0.0;
            $penalty_months = $is_overdue ? (int) $pen['penalty_months'] : 0;
            $penalty_days = $is_overdue ? (int) $pen['penalty_days'] : 0;
            if ($is_overdue) {
                $has_overdue = true;
                $overdue_count++;
            }

            $line_total = round($line_amount + $penalty, 2);
            // Component split of this installment (stored on the schedule row).
            $row_principle = round((float) $row->principle, 2);
            $row_interest = round((float) $row->interest, 2);
            $items[] = (object) array(
                'installment' => (int) $row->installment_number,
                'due_date' => $due_date,
                'grace_end' => $pen['grace_end'],
                'status' => $is_overdue ? 'overdue' : 'due',
                'installment_amount' => $line_amount,
                'scheduled_amount' => $line_amount,
                'loan_installment_amount' => $installment_amount,
                // Informational: this row's remaining principal, NOT the amount to collect.
                'carry' => round((float) $row->balance, 2),
                'principle' => $row_principle,
                'interest' => $row_interest,
                'penalty' => $penalty,
                'penalty_months' => $penalty_months,
                'penalty_days' => $penalty_days,
                'total' => $line_total,
            );
            $total_installments = round($total_installments + $line_amount, 2);
            $total_principle = round($total_principle + $row_principle, 2);
            $total_interest = round($total_interest + $row_interest, 2);
            $total_penalty = round($total_penalty + $penalty, 2);
        }

        $total_due = round($total_installments + $total_penalty, 2);
        $net_due = round(max(0, $total_due - $carry), 2);
        $minimum_to_apply = 0;
        if (!empty($items)) {
            $minimum_to_apply = round(max(0, (float) $items[0]->total - $carry), 2);
            // If carry alone covers first installment, still need a positive payment to process
            // when net of all due is > 0; minimum is first line after carry.
            if ($minimum_to_apply <= 0 && $net_due > 0) {
                // Carry covers first installment; next cash needed is remaining net due
                // but applying still requires paying at least the next uncovered portion.
                $covered = $carry;
                foreach ($items as $it) {
                    if ($covered >= $it->total) {
                        $covered = round($covered - $it->total, 2);
                        continue;
                    }
                    $minimum_to_apply = round($it->total - $covered, 2);
                    break;
                }
                if ($minimum_to_apply <= 0) {
                    $minimum_to_apply = $net_due;
                }
            } else if ($minimum_to_apply <= 0 && $total_due > 0 && $carry >= $total_due) {
                // Carry already covers everything due — no new cash required to clear due items
                $minimum_to_apply = 0;
            }
        }

        return (object) array(
            'items' => $items,
            'total_installments' => $total_installments,
            'total_principle' => $total_principle,
            'total_interest' => $total_interest,
            'total_penalty' => $total_penalty,
            'total_due' => $total_due,
            'carry_balance' => $carry,
            'net_due' => $net_due,
            'minimum_to_apply' => $minimum_to_apply,
            'suggested_amount' => ($net_due > 0 ? $net_due : $installment_amount),
            'grace_days' => $grace_days,
            'penalt_percentage' => $penalt_percentage,
            'penalt_method' => $penalt_method,
            'penalt_period_days' => $period_days,
            'installment_amount' => $installment_amount,
            'paydate' => $paydate,
            'has_overdue' => $has_overdue,
            'overdue_count' => $overdue_count,
        );
    }

    /**
     * Past-due loans compared under two readings of the Lending Policy penalty.
     * Read-only: nothing is written.
     *
     *   legacy  ("escalating") - whole penalty periods that keep growing while the
     *                            installment stays unpaid: one full period after the
     *                            grace end, then another per period (calendar month)
     *                            after that.
     *   current ("in force")   - what the system bills today, i.e. the normal
     *                            calculation path: since the 2026-09-22 cooperative
     *                            decision an overdue installment is charged ONE full
     *                            penalty of penalt_percentage x (principal + interest)
     *                            and never a fraction of it.
     *
     * The delta is therefore the penalty the cooperative deliberately does not
     * charge. The legacy column is produced by forcing the escalating rule through
     * calculate_repayment_due($LID, $paydate, TRUE); the array keys keep their
     * historical names so the view can stay stable. Re-read this table after any
     * change to the penalty rule before relying on it for billing.
     *
     * @param int $limit
     * @return array
     */
    function penalty_recalibration_review($limit = 500) {
        $pin = current_user()->PIN;
        $limit = max(1, min(2000, (int) $limit));
        $today = date('Y-m-d');
        $sql = "SELECT lc.LID, lc.PID, lc.member_id, lc.basic_amount, lc.installment_amount,
                       lc.product_type, lp.name AS product_name,
                       m.firstname, m.middlename, m.lastname
                FROM loan_contract lc
                LEFT JOIN loan_product lp ON lp.id = lc.product_type AND lp.PIN = lc.PIN
                LEFT JOIN members m ON m.PID = lc.PID AND m.PIN = lc.PIN
                WHERE lc.PIN = ?
                  AND lc.status = 4
                  AND lc.disburse = 1
                  AND EXISTS (
                        SELECT 1 FROM loan_contract_repayment_schedule rs
                        WHERE rs.LID = lc.LID AND rs.PIN = lc.PIN AND rs.status = 0
                          AND rs.repaydate < ?
                  )" . $this->_sql_exclude_bb_fixed('lc') . "
                ORDER BY lc.LID ASC
                LIMIT " . $limit;
        $rows = $this->db->query($sql, array($pin, $today))->result();
        $out = array();
        $totals = array('legacy_penalty' => 0.0, 'current_penalty' => 0.0, 'legacy_due' => 0.0, 'current_due' => 0.0);
        foreach ($rows as $row) {
            $legacy = $this->calculate_repayment_due($row->LID, $today, true);
            $current = $this->calculate_repayment_due($row->LID, $today);
            $legacy_penalty = round((float) $legacy->total_penalty, 2);
            $current_penalty = round((float) $current->total_penalty, 2);
            $legacy_due = round((float) $legacy->total_due, 2);
            $current_due = round((float) $current->total_due, 2);
            $totals['legacy_penalty'] = round($totals['legacy_penalty'] + $legacy_penalty, 2);
            $totals['current_penalty'] = round($totals['current_penalty'] + $current_penalty, 2);
            $totals['legacy_due'] = round($totals['legacy_due'] + $legacy_due, 2);
            $totals['current_due'] = round($totals['current_due'] + $current_due, 2);
            $out[] = array(
                'loan' => $row,
                'overdue_count' => (int) $current->overdue_count,
                'legacy_penalty' => $legacy_penalty,
                'current_penalty' => $current_penalty,
                'penalty_delta' => round($legacy_penalty - $current_penalty, 2),
                'legacy_due' => $legacy_due,
                'current_due' => $current_due,
                'due_delta' => round($legacy_due - $current_due, 2),
            );
        }
        $totals['penalty_delta'] = round($totals['legacy_penalty'] - $totals['current_penalty'], 2);
        $totals['due_delta'] = round($totals['legacy_due'] - $totals['current_due'], 2);
        return array('rows' => $out, 'totals' => $totals, 'count' => count($out), 'as_of' => $today);
    }

    /**
     * Loans whose stored repayment schedule does not amortise the contract: rows
     * carrying negative interest, or a schedule that repays more principal than was
     * lent. Read-only: nothing is written.
     *
     * These rows are exactly what the Amount Due panels print as Principal /
     * Interest, and what plan_loan_repayment_applications() posts, so such a loan is
     * crediting principal it never had and crediting interest income with a negative
     * amount. The audit list exists to correct the contract terms and regenerate the
     * schedule after the cooperative signs off.
     *
     * @param int $limit
     * @return array
     */
    function schedule_overrun_review($limit = 500) {
        $pin = current_user()->PIN;
        $limit = max(1, min(2000, (int) $limit));
        $CI =& get_instance();
        if (!isset($CI->loanbase) || !is_object($CI->loanbase)) {
            $CI->load->library('loanbase');
        }

        $select = "SELECT lc.LID, lc.PID, lc.member_id, lc.basic_amount, lc.installment_amount,
                       lc.number_istallment, lc.rate, lc.`interval`, lc.product_type,
                       lc.status, lc.disburse, lc.applicationdate,
                       lp.name AS product_name, lp.interest_method,
                       lp.`interval` AS product_interval,
                       m.firstname, m.middlename, m.lastname,
                       agg.total_rows, agg.negative_rows, agg.min_interest,
                       agg.open_rows, agg.paid_rows, agg.schedule_principle, agg.schedule_interest";
        $from = "FROM loan_contract lc
                INNER JOIN (
                    SELECT LID, PIN,
                           COUNT(*) AS total_rows,
                           SUM(CASE WHEN interest < 0 THEN 1 ELSE 0 END) AS negative_rows,
                           MIN(interest) AS min_interest,
                           SUM(CASE WHEN status = 0 THEN 1 ELSE 0 END) AS open_rows,
                           SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) AS paid_rows,
                           SUM(principle) AS schedule_principle,
                           SUM(interest) AS schedule_interest
                    FROM loan_contract_repayment_schedule
                    GROUP BY LID, PIN
                ) agg ON agg.LID = lc.LID AND agg.PIN = lc.PIN
                LEFT JOIN loan_product lp ON lp.id = lc.product_type AND lp.PIN = lc.PIN
                LEFT JOIN members m ON m.PID = lc.PID AND m.PIN = lc.PIN
                WHERE lc.PIN = ?
                  AND (agg.negative_rows > 0 OR agg.schedule_principle > lc.basic_amount + 0.05)" . $this->_sql_exclude_bb_fixed('lc') . "
                ORDER BY agg.min_interest ASC, lc.LID ASC";
        // True number of affected loans - the table below is capped by $limit, and the
        // headline must not be read as "only this many loans are wrong".
        $affected_total = (int) $this->db->query("SELECT COUNT(*) AS cnt " . $from, array($pin))->row()->cnt;
        $rows = $this->db->query($select . ' ' . $from . ' LIMIT ' . $limit, array($pin))->result();

        $out = array();
        $totals = array('lent' => 0.0, 'schedule_principle' => 0.0, 'overrun' => 0.0, 'negative_rows' => 0);
        foreach ($rows as $row) {
            $interval = !empty($row->product_interval) ? (int) $row->product_interval : (int) $row->interval;
            if ($interval !== 1 && $interval !== 2) {
                $interval = 1;
            }
            $method = ((int) $row->interest_method === 2) ? 2 : 1;
            $rate = (float) $row->rate;
            $term = (float) $row->number_istallment;
            // The installment these terms should carry. Guarded because get_installment()
            // divides by pow(1+rate,term)-1, which is zero for a 0% declining-balance loan.
            $correct = 0.0;
            if ($term > 0 && ($method === 2 || $rate > 0)) {
                $correct = $CI->loanbase->get_installment($rate, $row->basic_amount, $term, $method, $interval, isset($row->product_type) ? $row->product_type : null);
            }
            $lent = round((float) $row->basic_amount, 2);
            $schedule_principle = round((float) $row->schedule_principle, 2);
            $overrun = round(max(0, $schedule_principle - $lent), 2);

            $totals['lent'] = round($totals['lent'] + $lent, 2);
            $totals['schedule_principle'] = round($totals['schedule_principle'] + $schedule_principle, 2);
            $totals['overrun'] = round($totals['overrun'] + $overrun, 2);
            $totals['negative_rows'] += (int) $row->negative_rows;

            $out[] = array(
                'loan' => $row,
                'lent' => $lent,
                'schedule_principle' => $schedule_principle,
                'schedule_interest' => round((float) $row->schedule_interest, 2),
                'overrun' => $overrun,
                'negative_rows' => (int) $row->negative_rows,
                'min_interest' => round((float) $row->min_interest, 2),
                'open_rows' => (int) $row->open_rows,
                'paid_rows' => (int) $row->paid_rows,
                'correct_installment' => $correct,
                'installment_delta' => round((float) $row->installment_amount - $correct, 2),
            );
        }
        return array(
            'rows' => $out,
            'totals' => $totals,
            'count' => $affected_total,
            'shown' => count($out),
            'as_of' => date('Y-m-d'),
        );
    }

    function loan_repay_receipt($LID, $amount, $paydate, $receipt_no = null) {
        $pin = current_user()->PIN;
        $receipt = $this->receiptNo();
        $array = array(
            'LID' => $LID,
            'receipt' => $receipt,
            'amount' => $amount,
            'paydate' => $paydate,
            'createdby' => current_user()->id,
            'PIN' => $pin,
        );
        if ($receipt_no !== null && $receipt_no !== '') {
            $array['receipt_no'] = $receipt_no;
        }

        $this->db->insert('loan_repayment_receipt', $array);
        return $receipt;
    }

    function add_remain_balance($LID, $amount) {
        $pin = current_user()->PIN;
        $check = $this->db->get_where('loan_balance_carry', array('LID' => $LID, 'PIN' => $pin))->row();
        // Do not use count($check): PHP 8 throws TypeError on null/object.
        if ($check) {
            $this->db->where('LID', $LID);
            $this->db->where('PIN', $pin);
            $this->db->set('balance', $amount, FALSE);
            return $this->db->update('loan_balance_carry');
        }
        return $this->db->insert('loan_balance_carry', array('LID' => $LID, 'PIN' => $pin, 'balance' => $amount));
    }

    /**
     * Ensure loan_contract_repayment insert has NOT NULL columns (strict SQL).
     */
    function _normalize_repayment_row($array_data) {
        if (!is_array($array_data)) {
            return $array_data;
        }
        if (!array_key_exists('penalt', $array_data) || $array_data['penalt'] === null || $array_data['penalt'] === '') {
            $array_data['penalt'] = 0;
        }
        if (!array_key_exists('penalty_months', $array_data) || $array_data['penalty_months'] === null || $array_data['penalty_months'] === '') {
            $array_data['penalty_months'] = 0;
        }
        if (!array_key_exists('month', $array_data) || $array_data['month'] === null) {
            $array_data['month'] = '';
        }
        return $array_data;
    }

    /**
     * Plan a payment on a fixed Beginning Balance loan (no writes): penalty first,
     * then interest, then principal, out of the remaining Beginning Balance.
     * Waivers reduce the penalty / interest owed before the cash is applied.
     * A payment above what is owed is rejected; the carry balance is not used.
     *
     * @return array same shape as plan_loan_repayment_applications()
     */
    private function _plan_bb_repayment($loaninfo, $product, $amount, $paydate, $waiver = array()) {
        $LID = $loaninfo->LID;
        $due = $this->calculate_repayment_due($LID, $paydate);
        $balance = isset($due->bb_balance) ? $due->bb_balance : $this->get_bb_loan_balance($LID);
        if (!$balance || $balance['total'] <= 0.009) {
            return array(
                'success' => false,
                'message' => 'This Beginning Balance loan has no remaining balance.',
                'close_if_empty' => true,
                'loaninfo' => $loaninfo,
            );
        }
        if ($amount <= 0) {
            return array('success' => false, 'message' => 'Amount should be greater than 0', 'loaninfo' => $loaninfo);
        }

        $waiver_request = array(
            'penalty' => isset($waiver['penalty']) ? max(0, round((float) $waiver['penalty'], 2)) : 0.0,
            'interest' => isset($waiver['interest']) ? max(0, round((float) $waiver['interest'], 2)) : 0.0,
        );
        $waived = array(
            'penalty' => round(min($waiver_request['penalty'], $balance['penalty']), 2),
            'interest' => round(min($waiver_request['interest'], $balance['interest']), 2),
        );
        $waiver_capped = ($waived['penalty'] + 0.009 < $waiver_request['penalty'])
            || ($waived['interest'] + 0.009 < $waiver_request['interest']);

        $owed_penalty = round($balance['penalty'] - $waived['penalty'], 2);
        $owed_interest = round($balance['interest'] - $waived['interest'], 2);
        $owed_total = round($owed_penalty + $owed_interest + $balance['principal'], 2);
        if (round($amount, 2) > $owed_total + 0.009) {
            return array(
                'success' => false,
                'message' => 'Amount exceeds the remaining Beginning Balance of ' . number_format($owed_total, 2) . '.',
                'loaninfo' => $loaninfo,
                'product' => $product,
                'due' => $due,
            );
        }

        $cash = round($amount, 2);
        $pay_penalty = round(min($cash, $owed_penalty), 2);
        $cash = round($cash - $pay_penalty, 2);
        $pay_interest = round(min($cash, $owed_interest), 2);
        $cash = round($cash - $pay_interest, 2);
        $pay_principal = round(min($cash, $balance['principal']), 2);

        $row_waiver = array('penalty' => $waived['penalty'], 'interest' => $waived['interest']);
        $applications = array(array(
            'mode' => 'bb',
            'schedule_id' => null,
            'waiver' => $row_waiver,
            'data' => array(
                'LID' => $LID,
                'installment' => 0,
                'amount' => round($pay_penalty + $pay_interest + $pay_principal, 2),
                'paydate' => $paydate,
                'interest' => $pay_interest,
                'principle' => $pay_principal,
                'balance' => round($balance['principal'] - $pay_principal, 2),
                'duedate' => $paydate,
                'iliyobaki' => 0,
                'penalt' => $pay_penalty,
                'penalty_months' => 0,
                'penalty_days' => 0,
                'createdby' => current_user()->id,
                'PIN' => current_user()->PIN,
            ),
        ));

        return array(
            'success' => true,
            'is_bb_fixed' => true,
            'applications' => $applications,
            'amount_tmp' => 0,
            'loaninfo' => $loaninfo,
            'product' => $product,
            'due' => $due,
            'minimum_to_apply' => 0,
            'principle' => $pay_principal,
            'interest' => $pay_interest,
            'penalt' => $pay_penalty,
            'amount' => round($amount, 2),
            'remaining_after' => round($owed_total - $amount, 2),
            'closes' => round($owed_total - $amount, 2) <= 0.009,
            'waived_penalty' => $waived['penalty'],
            'waived_interest' => $waived['interest'],
            'waived_total' => round($waived['penalty'] + $waived['interest'], 2),
            'waiver_requested' => $waiver_request,
            'waiver_capped' => $waiver_capped,
        );
    }

    /**
     * Plan installment applications for a payment (no writes).
     * Same carry / grace / penalty / payoff rules as Loan Management → Loan Repayment.
     *
     * Interest/penalty waivers are expressed as requested amounts in $waiver
     * (array('penalty' => 0.00, 'interest' => 0.00)) and allocated oldest
     * installment first, capped at what each installment actually assessed.
     * The schedule (and therefore the sub-ledger) records only the collected
     * portion; the waived portion is posted separately to a contra account.
     *
     * @return array
     */
    /**
     * Normalize index-card override breakdown for repayment.
     * Returns null when override is off/empty; false when invalid.
     */
    function normalize_index_override($override) {
        if (!is_array($override)) {
            return null;
        }
        $enabled = !empty($override['enabled']) && (
            $override['enabled'] === true
            || $override['enabled'] === 1
            || $override['enabled'] === '1'
            || strtolower((string) $override['enabled']) === 'yes'
            || strtolower((string) $override['enabled']) === 'on'
        );
        if (!$enabled) {
            return null;
        }
        $principal = isset($override['principal']) ? round((float) $override['principal'], 2) : 0.0;
        $interest = isset($override['interest']) ? round((float) $override['interest'], 2) : 0.0;
        $penalty = isset($override['penalty']) ? round((float) $override['penalty'], 2) : 0.0;
        $note = isset($override['note']) ? trim((string) $override['note']) : '';
        if ($principal < -0.009 || $interest < -0.009 || $penalty < -0.009) {
            return false;
        }
        $principal = max(0, $principal);
        $interest = max(0, $interest);
        $penalty = max(0, $penalty);
        $amount = round($principal + $interest + $penalty, 2);
        if ($amount <= 0.009) {
            return false;
        }
        return array(
            'enabled' => true,
            'principal' => $principal,
            'interest' => $interest,
            'penalty' => $penalty,
            'note' => $note,
            'amount' => $amount,
        );
    }

    /**
     * Plan a repayment using explicit index-card Principal / Interest / Penalty.
     */
    function _plan_index_override_repayment($loaninfo, $product, $amount, $paydate, $override) {
        $pin = current_user()->PIN;
        $LID = $loaninfo->LID;
        $amount = round((float) $amount, 2);
        $override_amount = round((float) $override['amount'], 2);
        if ($amount <= 0) {
            $amount = $override_amount;
        }
        if (abs($amount - $override_amount) > 0.05) {
            return array(
                'success' => false,
                'message' => 'Override principal + interest + penalty (' . number_format($override_amount, 2) . ') must equal the payment amount (' . number_format($amount, 2) . ').',
                'loaninfo' => $loaninfo,
                'product' => $product,
            );
        }
        $amount = $override_amount;

        $due_preview = $this->calculate_repayment_due($LID, $paydate);
        $system_principal = isset($due_preview->total_principle) ? round((float) $due_preview->total_principle, 2) : 0.0;
        $system_interest = isset($due_preview->total_interest) ? round((float) $due_preview->total_interest, 2) : 0.0;
        $system_penalty = isset($due_preview->total_penalty) ? round((float) $due_preview->total_penalty, 2) : 0.0;
        if (empty($due_preview->items) && !$this->is_bb_fixed_loan($loaninfo)) {
            // Fall back to first open installment components when nothing is "due" yet.
            $open_early = $this->open_repayment_installment($LID);
            if (!empty($open_early)) {
                $first = $open_early[0];
                $system_principal = round((float) $first->principle, 2);
                $system_interest = round((float) $first->interest, 2);
                $system_penalty = 0.0;
            }
        }
        $differs = abs($override['principal'] - $system_principal) > 0.01
            || abs($override['interest'] - $system_interest) > 0.01
            || abs($override['penalty'] - $system_penalty) > 0.01;
        if ($differs && $override['note'] === '') {
            return array(
                'success' => false,
                'message' => 'A reason note is required when overriding installment, interest, or penalty from the index card.',
                'loaninfo' => $loaninfo,
                'product' => $product,
                'due' => $due_preview,
            );
        }

        $createdby = current_user()->id;
        $applications = array();

        if ($this->is_bb_fixed_loan($loaninfo)) {
            $bb = $this->get_bb_loan_balance($LID);
            $schedule_id = 0;
            $open_bb = $this->open_repayment_installment($LID);
            if (!empty($open_bb)) {
                $schedule_id = (int) $open_bb[0]->id;
            }
            $applications[] = array(
                'mode' => 'partial',
                'schedule_id' => $schedule_id,
                'waiver' => array('penalty' => 0.0, 'interest' => 0.0),
                'data' => array(
                    'LID' => $LID,
                    'installment' => !empty($open_bb) ? $open_bb[0]->installment_number : 1,
                    'amount' => $amount,
                    'paydate' => $paydate,
                    'interest' => $override['interest'],
                    'principle' => $override['principal'],
                    'duedate' => $paydate,
                    'balance' => $bb ? max(0, round((float) $bb['principal'] - $override['principal'], 2)) : 0,
                    'iliyobaki' => 0,
                    'penalt' => $override['penalty'],
                    'penalty_months' => $override['penalty'] > 0.009 ? 1 : 0,
                    'penalty_days' => 0,
                    'createdby' => $createdby,
                    'PIN' => $pin,
                ),
            );
        } else {
            $open_repayment = $this->open_repayment_installment($LID);
            if (count($open_repayment) < 1) {
                return array(
                    'success' => false,
                    'message' => 'No open installment available for new payment',
                    'close_if_empty' => true,
                    'loaninfo' => $loaninfo,
                );
            }
            $value = $open_repayment[0];
            $line_amount = $this->_schedule_line_amount($value, $loaninfo->installment_amount);
            $row_interest = round((float) $value->interest, 2);
            $remaining_principal = round($line_amount + (float) $value->balance - $row_interest, 2);
            if ($remaining_principal < 0) {
                $remaining_principal = 0;
            }
            $pen = $this->_penalty_state($product, $value, $paydate);
            // Full principal on this installment → settle/close schedule.
            // Less than full principal → keep installment open (do NOT mark paid).
            $mode = 'index_partial';
            if ($override['principal'] + 0.009 >= $remaining_principal && count($open_repayment) > 0) {
                $mode = (count($open_repayment) > 1) ? 'all' : 'partial';
            }
            $applications[] = array(
                'mode' => $mode,
                'schedule_id' => $value->id,
                'waiver' => array('penalty' => 0.0, 'interest' => 0.0),
                'data' => array(
                    'LID' => $LID,
                    'installment' => $value->installment_number,
                    'amount' => $amount,
                    'paydate' => $paydate,
                    'interest' => $override['interest'],
                    'principle' => $override['principal'],
                    'duedate' => $value->repaydate,
                    'balance' => ($mode === 'all' || $mode === 'partial') ? 0 : max(0, round($remaining_principal - $override['principal'], 2)),
                    'iliyobaki' => 0,
                    'penalt' => $override['penalty'],
                    'penalty_months' => !empty($pen['is_overdue']) && $override['penalty'] > 0.009 ? (int) $pen['penalty_months'] : ($override['penalty'] > 0.009 ? 1 : 0),
                    'penalty_days' => !empty($pen['is_overdue']) && $override['penalty'] > 0.009 ? (int) $pen['penalty_days'] : 0,
                    'createdby' => $createdby,
                    'PIN' => $pin,
                ),
            );
        }

        return array(
            'success' => true,
            'applications' => $applications,
            'amount_tmp' => 0,
            'loaninfo' => $loaninfo,
            'product' => $product,
            'due' => $due_preview,
            'minimum_to_apply' => 0,
            'principle' => $override['principal'],
            'interest' => $override['interest'],
            'penalt' => $override['penalty'],
            'amount' => $amount,
            'waived_penalty' => 0,
            'waived_interest' => 0,
            'waived_total' => 0,
            'waiver_requested' => array('penalty' => 0, 'interest' => 0),
            'waiver_capped' => false,
            'index_override' => true,
            'override' => $override,
            'system_suggested' => array(
                'principal' => $system_principal,
                'interest' => $system_interest,
                'penalty' => $system_penalty,
                'amount' => round($system_principal + $system_interest + $system_penalty, 2),
            ),
        );
    }

    function plan_loan_repayment_applications($LID, $amount, $paydate, $waiver = array(), $override = array()) {
        $pin = current_user()->PIN;
        $amount = round((float) $amount, 2);
        $loaninfo = $this->loan_info($LID)->row();
        if (!$loaninfo || (string) $loaninfo->PIN !== (string) $pin) {
            return array('success' => false, 'message' => 'Loan not found.');
        }
        if ((int) $loaninfo->status === 5) {
            $this->reopen_loan_if_unsettled($LID);
            $loaninfo = $this->loan_info($LID)->row();
        }
        if ((int) $loaninfo->status !== 4) {
            return array('success' => false, 'message' => 'Invalid Operation, Loan Status does not allow Repayment process');
        }
        $this->load->model('setting_model');
        $product = $this->setting_model->loanproduct($loaninfo->product_type)->row();

        $norm_override = $this->normalize_index_override($override);
        if ($norm_override === false) {
            return array(
                'success' => false,
                'message' => 'Invalid index override amounts. Principal, interest, and penalty must be zero or greater and total more than zero.',
                'loaninfo' => $loaninfo,
                'product' => $product,
            );
        }
        if (is_array($norm_override) && !empty($norm_override['enabled'])) {
            return $this->_plan_index_override_repayment($loaninfo, $product, $amount, $paydate, $norm_override);
        }

        if ($this->is_bb_fixed_loan($loaninfo)) {
            return $this->_plan_bb_repayment($loaninfo, $product, $amount, $paydate, $waiver);
        }
        $open_repayment = $this->open_repayment_installment($LID);
        if (count($open_repayment) < 1) {
            return array(
                'success' => false,
                'message' => 'No open installment available for new payment',
                'close_if_empty' => true,
                'loaninfo' => $loaninfo,
            );
        }
        if ($amount <= 0) {
            return array('success' => false, 'message' => 'Amount should be greater than 0', 'loaninfo' => $loaninfo);
        }

        $due_preview = $this->calculate_repayment_due($LID, $paydate);

        // Allocate the requested waiver across the installments that are due as of
        // the payment date, oldest first, capped at each installment's assessment.
        $waiver_request = array(
            'penalty' => isset($waiver['penalty']) ? max(0, round((float) $waiver['penalty'], 2)) : 0.0,
            'interest' => isset($waiver['interest']) ? max(0, round((float) $waiver['interest'], 2)) : 0.0,
        );
        $waiver_alloc = array();
        $waiver_granted = array('penalty' => 0.0, 'interest' => 0.0);
        $waiver_capped = false;
        foreach ((array) $due_preview->items as $item) {
            $installment_no = (int) $item->installment;
            $alloc = array('penalty' => 0.0, 'interest' => 0.0);
            foreach (array('penalty', 'interest') as $type) {
                $remaining = round($waiver_request[$type] - $waiver_granted[$type], 2);
                if ($remaining <= 0.009) {
                    continue;
                }
                $assessed = round((float) $item->$type, 2);
                if ($assessed <= 0.009) {
                    continue;
                }
                $take = min($remaining, $assessed);
                // Do not waive more than is actually assessed for this installment
                if ($take > 0.009) {
                    $alloc[$type] = round($take, 2);
                    $waiver_granted[$type] = round($waiver_granted[$type] + $take, 2);
                }
            }
            $waiver_alloc[$installment_no] = $alloc;
        }
        foreach (array('penalty', 'interest') as $type) {
            if (round($waiver_granted[$type], 2) + 0.009 < $waiver_request[$type]) {
                $waiver_capped = true;
            }
        }
        $waiver_total = round($waiver_granted['penalty'] + $waiver_granted['interest'], 2);

        $minimum = isset($due_preview->minimum_to_apply) ? (float) $due_preview->minimum_to_apply : 0;
        $minimum_after_waiver = round(max(0, $minimum - $waiver_total), 2);
        if (!empty($due_preview->items) && $minimum_after_waiver > 0 && round($amount, 2) + 0.00001 < $minimum_after_waiver) {
            return array(
                'success' => false,
                'message' => sprintf(lang('loan_repay_amount_insufficient'), number_format($minimum_after_waiver, 2)),
                'minimum_to_apply' => $minimum_after_waiver,
                'due' => $due_preview,
                'loaninfo' => $loaninfo,
                'product' => $product,
            );
        }

        $previous_remain_balance = $this->get_previous_remain_balance($LID);
        $amount_tmp = ($amount + $previous_remain_balance);
        $applications = array();
        $applied_any = false;
        $createdby = current_user()->id;

        // A full payoff must also settle every LATER installment already due as of the
        // payment date (its interest, plus its penalty when overdue). Without this, a
        // payment covering one installment + the remaining principal closed a loan whose
        // other overdue installments were never collected. Suffix totals per position.
        $open_list = array_values($open_repayment);
        $later_due = array();
        $running = array('interest' => 0.0, 'penalty' => 0.0, 'w_int' => 0.0, 'w_pen' => 0.0);
        for ($i = count($open_list) - 1; $i >= 0; $i--) {
            $later_due[$i] = $running;
            $row = $open_list[$i];
            if (empty($row->repaydate) || strtotime($row->repaydate) > strtotime($paydate)) {
                continue;
            }
            $row_no = (int) $row->installment_number;
            $row_int = round((float) $row->interest, 2);
            $row_pen_state = $this->_penalty_state($product, $row, $paydate);
            $row_pen = !empty($row_pen_state['is_overdue']) ? round((float) $row_pen_state['penalty'], 2) : 0.0;
            $row_w_int = isset($waiver_alloc[$row_no]['interest']) ? min((float) $waiver_alloc[$row_no]['interest'], $row_int) : 0.0;
            $row_w_pen = isset($waiver_alloc[$row_no]['penalty']) ? min((float) $waiver_alloc[$row_no]['penalty'], $row_pen) : 0.0;
            $running = array(
                'interest' => round($running['interest'] + $row_int, 2),
                'penalty' => round($running['penalty'] + $row_pen, 2),
                'w_int' => round($running['w_int'] + $row_w_int, 2),
                'w_pen' => round($running['w_pen'] + $row_w_pen, 2),
            );
        }

        foreach ($open_list as $position => $value) {
            $line_amount = $this->_schedule_line_amount($value, $loaninfo->installment_amount);
            if ($line_amount <= 0.009) {
                break;
            }
            $pen = $this->_penalty_state($product, $value, $paydate);
            $assessed_penalty = !empty($pen['is_overdue']) ? round((float) $pen['penalty'], 2) : 0.0;
            $row_interest = round((float) $value->interest, 2);

            $installment_no = (int) $value->installment_number;
            $w_pen = isset($waiver_alloc[$installment_no]['penalty']) ? (float) $waiver_alloc[$installment_no]['penalty'] : 0.0;
            $w_int = isset($waiver_alloc[$installment_no]['interest']) ? (float) $waiver_alloc[$installment_no]['interest'] : 0.0;
            // Never waive more than this installment assessed.
            $w_pen = min($w_pen, $assessed_penalty);
            $w_int = min($w_int, $row_interest);

            $penalt_recorded = round($assessed_penalty - $w_pen, 2);
            $interest_recorded = round($row_interest - $w_int, 2);
            $principle_recorded = round($line_amount - $row_interest, 2);
            if ($principle_recorded < 0) {
                $principle_recorded = 0;
            }
            // Cash needed to clear this installment after the waiver.
            $clear_amount = round($line_amount + $assessed_penalty - $w_pen - $w_int, 2);

            // Not even the installment itself is covered yet - stop here.
            $installment_cash = round($principle_recorded + $interest_recorded, 2);
            if ($amount_tmp + 0.00001 < $installment_cash) {
                break;
            }

            $row_waiver = array(
                'penalty' => round($w_pen, 2),
                'interest' => round($w_int, 2),
            );

            // Full payoff of the remaining loan: this installment, the whole outstanding
            // principal, this installment's penalty, and the interest + penalty of every
            // later installment already due (net of waivers). Interest of installments not
            // yet due is not charged. Only THIS case may close the rest of the schedule -
            // record_loan_repayment_all() marks every open row as paid.
            $later = isset($later_due[$position]) ? $later_due[$position] : array('interest' => 0.0, 'penalty' => 0.0, 'w_int' => 0.0, 'w_pen' => 0.0);
            $later_interest = round($later['interest'] - $later['w_int'], 2);
            $later_penalty = round($later['penalty'] - $later['w_pen'], 2);
            $payoff_interest = round($interest_recorded + $later_interest, 2);
            $payoff_penalty = round($penalt_recorded + $later_penalty, 2);
            $payoff_principle = round($line_amount + (float) $value->balance - $row_interest, 2);
            if ($payoff_principle < 0) {
                $payoff_principle = 0;
            }
            $payoff_amount = round($payoff_principle + $payoff_interest + $payoff_penalty, 2);
            if ($amount_tmp + 0.00001 >= $payoff_amount) {
                $amount_tmp -= $payoff_amount;
                $payoff_waiver = array(
                    'penalty' => round($row_waiver['penalty'] + $later['w_pen'], 2),
                    'interest' => round($row_waiver['interest'] + $later['w_int'], 2),
                );
                $applications[] = array(
                    'mode' => 'all',
                    'schedule_id' => $value->id,
                    'waiver' => $payoff_waiver,
                    'data' => array(
                        'LID' => $LID,
                        'installment' => $value->installment_number,
                        'amount' => $payoff_amount,
                        'paydate' => $paydate,
                        'interest' => $payoff_interest,
                        'principle' => $payoff_principle,
                        'duedate' => $value->repaydate,
                        'balance' => 0,
                        'iliyobaki' => round($amount_tmp, 2),
                        'penalt' => $payoff_penalty,
                        'penalty_months' => $assessed_penalty > 0.009 ? (int) $pen['penalty_months'] : 0,
                        'penalty_days' => $assessed_penalty > 0.009 ? (int) $pen['penalty_days'] : 0,
                        'createdby' => $createdby,
                        'PIN' => $pin,
                    ),
                );
                $applied_any = true;
                break;
            }

            // This installment (plus its penalty after any waiver) is covered: settle the
            // row and keep going, so one payment can clear several installments.
            if ($amount_tmp + 0.00001 >= $clear_amount) {
                $amount_tmp -= $clear_amount;
                $applications[] = array(
                    'mode' => 'partial',
                    'schedule_id' => $value->id,
                    'waiver' => $row_waiver,
                    'data' => array(
                        'LID' => $LID,
                        'installment' => $value->installment_number,
                        'amount' => $installment_cash,
                        'paydate' => $paydate,
                        'interest' => $interest_recorded,
                        'principle' => round($principle_recorded, 2),
                        'balance' => $value->balance,
                        'duedate' => $value->repaydate,
                        'iliyobaki' => round($amount_tmp, 2),
                        'penalt' => $penalt_recorded,
                        'penalty_months' => $assessed_penalty > 0.009 ? (int) $pen['penalty_months'] : 0,
                        'penalty_days' => $assessed_penalty > 0.009 ? (int) $pen['penalty_days'] : 0,
                        'createdby' => $createdby,
                        'PIN' => $pin,
                    ),
                );
                $applied_any = true;
                continue;
            }

            // The assessed penalty is not covered: leave this row open and let the
            // remainder become the member's carry (same as the legacy screen).
            break;
        }

        if (!$applied_any) {
            return array(
                'success' => false,
                'message' => sprintf(lang('loan_repay_amount_insufficient'), number_format($minimum_after_waiver, 2)),
                'minimum_to_apply' => $minimum_after_waiver,
                'due' => $due_preview,
                'loaninfo' => $loaninfo,
                'product' => $product,
            );
        }

        $principle_total = 0;
        $interest_total = 0;
        $penalt_total_sum = 0;
        $waived_penalty_applied = 0;
        $waived_interest_applied = 0;
        foreach ($applications as $app) {
            $principle_total += isset($app['data']['principle']) ? (float) $app['data']['principle'] : 0;
            $interest_total += isset($app['data']['interest']) ? (float) $app['data']['interest'] : 0;
            $penalt_total_sum += isset($app['data']['penalt']) ? (float) $app['data']['penalt'] : 0;
            $waived_penalty_applied += isset($app['waiver']['penalty']) ? (float) $app['waiver']['penalty'] : 0;
            $waived_interest_applied += isset($app['waiver']['interest']) ? (float) $app['waiver']['interest'] : 0;
        }

        return array(
            'success' => true,
            'applications' => $applications,
            'amount_tmp' => round($amount_tmp, 2),
            'loaninfo' => $loaninfo,
            'product' => $product,
            'due' => $due_preview,
            'minimum_to_apply' => $minimum_after_waiver,
            'principle' => round($principle_total, 2),
            'interest' => round($interest_total, 2),
            'penalt' => round($penalt_total_sum, 2),
            'amount' => $amount,
            'waived_penalty' => round($waived_penalty_applied, 2),
            'waived_interest' => round($waived_interest_applied, 2),
            'waived_total' => round($waived_penalty_applied + $waived_interest_applied, 2),
            'waiver_requested' => $waiver_request,
            'waiver_capped' => $waiver_capped,
        );
    }

    /**
     * Apply a loan repayment to the schedule (receipt, installments, carry, close).
     * When post_gl is false, sub-ledger only — Cash Receipt journal is the GL.
     *
     * @return array
     */
    function apply_loan_repayment($LID, $amount, $paydate, $receipt_no, $cash_account = null, $options = array()) {
        if (!is_array($options)) {
            $options = array();
        }
        $post_gl = !array_key_exists('post_gl', $options) || !empty($options['post_gl']);
        $manage_transaction = !array_key_exists('manage_transaction', $options) || !empty($options['manage_transaction']);
        $waiver = (isset($options['waiver']) && is_array($options['waiver'])) ? $options['waiver'] : array();
        $override = (isset($options['override']) && is_array($options['override'])) ? $options['override'] : array();
        $pin = current_user()->PIN;
        $amount = round((float) $amount, 2);

        $plan = $this->plan_loan_repayment_applications($LID, $amount, $paydate, $waiver, $override);
        if (empty($plan['success'])) {
            if (!empty($plan['close_if_empty'])) {
                $this->close_loan_if_settled($LID, $plan);
            }
            return array('success' => false, 'message' => isset($plan['message']) ? $plan['message'] : 'Loan repayment could not be applied.', 'plan' => $plan);
        }

        // Multi-loan Cash Receipts reuse one public receipt_no across several
        // loan_repayment_receipt rows; skip the uniqueness check in that case.
        $allow_duplicate_receipt_no = !empty($options['allow_duplicate_receipt_no']);
        if (!$allow_duplicate_receipt_no && $receipt_no !== null && $receipt_no !== '' && $this->receipt_no_exists_loan_repayment($receipt_no)) {
            return array('success' => false, 'message' => lang('cash_receipt_no_exists'));
        }

        if ($manage_transaction) {
            $this->db->trans_start();
        }
        $receipt = $this->loan_repay_receipt($LID, $amount, $paydate, $receipt_no);
        $this->log_index_override_audit($LID, $receipt, $plan);
        foreach ($plan['applications'] as $app) {
            $array_data = $app['data'];
            $array_data['receipt'] = $receipt;
            $row_waiver = isset($app['waiver']) && is_array($app['waiver']) ? $app['waiver'] : array();
            if ($app['mode'] === 'all') {
                $ok = $this->record_loan_repayment_all($array_data, $app['schedule_id'], $array_data['LID'], $cash_account, $post_gl, $row_waiver);
            } else if ($app['mode'] === 'index_partial') {
                // Index card paid less than full installment principal: keep schedule open.
                $ok = $this->record_loan_repayment($array_data, $app['schedule_id'], $cash_account, $post_gl, $row_waiver, false);
                if ($ok !== false) {
                    $this->_reduce_open_schedule_after_index_partial($app['schedule_id'], $array_data);
                }
            } else {
                $ok = $this->record_loan_repayment($array_data, $app['schedule_id'], $cash_account, $post_gl, $row_waiver, true);
            }
            if ($ok === false) {
                if ($manage_transaction) {
                    $this->db->trans_rollback();
                } else {
                    $this->db->_trans_status = FALSE;
                }
                return array('success' => false, 'message' => 'Loan repayment GL posting failed. Check payment method and loan product GL accounts.');
            }
            $this->log_repayment_waiver($LID, $receipt, $array_data, $row_waiver, $waiver);
        }
        if ($plan['amount_tmp'] > 0) {
            $this->add_remain_balance($LID, round($plan['amount_tmp'], 2));
        } else {
            $this->add_remain_balance($LID, 0);
        }
        $this->close_loan_if_settled($LID, $plan);
        if ($manage_transaction) {
            $this->db->trans_complete();
            if ($this->db->trans_status() === FALSE) {
                return array('success' => false, 'message' => 'Loan repayment save failed. Please try again.');
            }
        }
        return array(
            'success' => true,
            'receipt' => $receipt,
            'plan' => $plan,
            'waived_penalty' => isset($plan['waived_penalty']) ? $plan['waived_penalty'] : 0,
            'waived_interest' => isset($plan['waived_interest']) ? $plan['waived_interest'] : 0,
        );
    }

    /**
     * Principal still owed on a loan (basic_amount − non-voided principal repaid).
     */
    function get_principal_outstanding($LID) {
        $pin = current_user()->PIN;
        $loan = $this->loan_info($LID)->row();
        if (!$loan || (string) $loan->PIN !== (string) $pin) {
            return 0.0;
        }
        if ($this->is_bb_fixed_loan($loan)) {
            $bb = $this->get_bb_loan_balance($LID);
            return $bb ? round((float) $bb['principal'], 2) : 0.0;
        }
        $paid_sql = "SELECT COALESCE(SUM(principle),0) AS paid FROM loan_contract_repayment WHERE LID=" . $this->db->escape($LID) . " AND PIN=" . $this->db->escape($pin);
        if ($this->db->query("SHOW COLUMNS FROM loan_contract_repayment LIKE 'is_voided'")->row()) {
            $paid_sql .= " AND (is_voided IS NULL OR is_voided = 0)";
        }
        $paid = floatval($this->db->query($paid_sql)->row()->paid);
        return round(max(0, floatval($loan->basic_amount) - $paid), 2);
    }

    /**
     * Close a released loan (status 4 -> 5) once nothing is owed: no open schedule
     * rows AND principal outstanding is zero (or for a fixed Beginning Balance loan
     * a remaining balance of zero; leftover schedule rows are then status 2).
     */
    function close_loan_if_settled($LID, $plan = array()) {
        $pin = current_user()->PIN;
        $is_bb = !empty($plan['is_bb_fixed']) || $this->is_bb_fixed_loan($LID);
        if ($is_bb) {
            $balance = $this->get_bb_loan_balance($LID);
            if ($balance && $balance['total'] > 0.009) {
                return false;
            }
            $this->db->where('LID', $LID)->where('PIN', $pin)->where('status', 0)
                ->update('loan_contract_repayment_schedule', array('status' => 2));
        } else {
            if (count($this->open_repayment_installment($LID)) > 0) {
                return false;
            }
            // Never close while principal remains (e.g. interest-only index override
            // incorrectly marked the only installment paid).
            if ($this->get_principal_outstanding($LID) > 0.009) {
                return false;
            }
        }
        $this->db->update('loan_contract', array('status' => 5), array('LID' => $LID, 'status' => 4, 'disburse' => 1, 'PIN' => $pin));
        return true;
    }

    /**
     * Reopen a loan that was Closed while principal (or BB balance) still remains.
     * Also reopens a schedule row so further repayments can post.
     *
     * @return array success, message, reopened
     */
    function reopen_loan_if_unsettled($LID) {
        $pin = current_user()->PIN;
        $loan = $this->loan_info($LID)->row();
        if (!$loan || (string) $loan->PIN !== (string) $pin) {
            return array('success' => false, 'message' => 'Loan not found.', 'reopened' => false);
        }
        $is_bb = $this->is_bb_fixed_loan($loan);
        $still_owed = false;
        $principal_out = 0.0;
        if ($is_bb) {
            $bb = $this->get_bb_loan_balance($LID);
            $still_owed = $bb && $bb['total'] > 0.009;
            $principal_out = $bb ? round((float) $bb['principal'], 2) : 0.0;
        } else {
            $principal_out = $this->get_principal_outstanding($LID);
            $still_owed = $principal_out > 0.009;
        }
        if (!$still_owed) {
            return array('success' => true, 'message' => 'Loan is fully settled.', 'reopened' => false);
        }

        $changed = false;
        if (isset($loan->status) && (int) $loan->status === 5) {
            $this->db->where('LID', $LID)->where('PIN', $pin)
                ->update('loan_contract', array('status' => 4));
            $changed = true;
        }

        if (!$is_bb && count($this->open_repayment_installment($LID)) < 1) {
            // Reopen the latest paid/closed installment and align remaining principal.
            $this->db->where('LID', $LID);
            $this->db->where_in('status', array(1, 2));
            $this->db->order_by('installment_number', 'DESC');
            $this->db->limit(1);
            $row = $this->db->get('loan_contract_repayment_schedule')->row();
            if ($row) {
                $interest_paid_sql = "SELECT COALESCE(SUM(interest),0) AS paid FROM loan_contract_repayment
                    WHERE LID=" . $this->db->escape($LID) . " AND PIN=" . $this->db->escape($pin) . "
                    AND installment=" . $this->db->escape($row->installment_number);
                if ($this->db->query("SHOW COLUMNS FROM loan_contract_repayment LIKE 'is_voided'")->row()) {
                    $interest_paid_sql .= " AND (is_voided IS NULL OR is_voided = 0)";
                }
                $interest_paid = floatval($this->db->query($interest_paid_sql)->row()->paid);
                $orig_interest = isset($row->interest) ? floatval($row->interest) : 0.0;
                $remaining_interest = max(0, round($orig_interest - $interest_paid, 2));
                // Prefer original schedule interest remaining; principal = still owed.
                $update = array(
                    'status' => 0,
                    'principle' => $principal_out,
                );
                // Keep repayamount consistent with remaining P+I when possible.
                if (isset($row->repayamount)) {
                    $update['repayamount'] = round($principal_out + $remaining_interest, 2);
                }
                if (isset($row->interest)) {
                    $update['interest'] = $remaining_interest;
                }
                $this->db->where('id', $row->id)->update('loan_contract_repayment_schedule', $update);
                $changed = true;
            }
        } else if ($is_bb && count($this->open_repayment_installment($LID)) < 1) {
            $this->db->where('LID', $LID)->where('PIN', $pin)->where('status', 2)
                ->update('loan_contract_repayment_schedule', array('status' => 0));
            $changed = true;
        }

        return array(
            'success' => true,
            'message' => $changed
                ? 'Loan reopened because a balance is still outstanding.'
                : 'Loan already open with outstanding balance.',
            'reopened' => $changed,
            'principal_outstanding' => $principal_out,
        );
    }

    /**
     * Normalise + validate the Accounting Entries grid of the Loan Repayment
     * "Process Payment" screen (one row per account: debit OR credit).
     *
     * @param array $rows rows of array('account','debit','credit','description','role')
     * @return array
     */
    function validate_repayment_gl_lines($rows) {
        $lines = array();
        $total_debit = 0.0;
        $total_credit = 0.0;
        $cash_debit = 0.0;
        $has_role = false;
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $account = isset($row['account']) ? trim((string) $row['account']) : '';
                $debit = isset($row['debit']) ? round((float) str_replace(',', '', (string) $row['debit']), 2) : 0.0;
                $credit = isset($row['credit']) ? round((float) str_replace(',', '', (string) $row['credit']), 2) : 0.0;
                if ($account === '' || ($debit <= 0.009 && $credit <= 0.009)) {
                    continue;
                }
                if ($debit > 0.009 && $credit > 0.009) {
                    return array('success' => false, 'message' => 'An accounting entry line cannot have both a debit and a credit amount.');
                }
                if (!account_row_info($account)) {
                    return array('success' => false, 'message' => 'Account ' . $account . ' was not found in the chart of accounts.');
                }
                $role = isset($row['role']) ? trim((string) $row['role']) : '';
                if ($role !== '' && $role !== 'cash') {
                    $has_role = true;
                }
                if ($role === 'cash' && $debit > 0.009) {
                    $cash_debit = round($cash_debit + $debit, 2);
                }
                $lines[] = array(
                    'account' => $account,
                    'debit' => $debit > 0.009 ? $debit : 0.0,
                    'credit' => $credit > 0.009 ? $credit : 0.0,
                    // general_ledger.description is varchar(200).
                    'description' => (isset($row['description']) && $row['description'] !== '')
                        ? substr(trim((string) $row['description']), 0, 200) : '',
                    'role' => $role,
                );
                $total_debit = round($total_debit + $debit, 2);
                $total_credit = round($total_credit + $credit, 2);
            }
        }
        $no_items = lang('cash_receipt_no_items');
        if (!is_string($no_items) || $no_items === '') {
            $no_items = 'Add at least one line item with an account and an amount.';
        }
        $not_balanced = lang('debits_credits_not_balanced');
        if (!is_string($not_balanced) || $not_balanced === '') {
            $not_balanced = 'Total debits and credits must be equal.';
        }
        if (empty($lines)) {
            return array('success' => false, 'message' => $no_items);
        }
        if ($total_debit <= 0.009) {
            return array('success' => false, 'message' => 'The accounting entries need at least one debit line.');
        }
        if (abs($total_debit - $total_credit) > 0.01) {
            return array(
                'success' => false,
                'message' => $not_balanced . ' Debit: ' . number_format($total_debit, 2) . ', Credit: ' . number_format($total_credit, 2) . '.',
            );
        }
        // The amount actually received is the cash/bank debit. Waiver lines add a
        // contra debit, which must not be treated as money collected from the member.
        $amount = $cash_debit > 0.009 ? $cash_debit : $total_debit;
        return array(
            'success' => true,
            'lines' => $lines,
            'total_debit' => $total_debit,
            'total_credit' => $total_credit,
            'cash_debit' => $cash_debit,
            'has_role' => $has_role,
            'amount' => $amount,
        );
    }

    /**
     * Post a repayment journal to the general ledger exactly as entered on the
     * Accounting Entries grid (tagged like the schedule-driven posting so the
     * existing void/reversal path keeps working).
     *
     * @return int|false general_ledger_entry id
     */
    function post_repayment_gl_lines($LID, $paydate, $lines, $referenceID, $description = 'Loan Repayment') {
        $pin = current_user()->PIN;
        $infodata = $this->loan_info($LID)->row();
        $this->db->insert('general_ledger_entry', array('date' => $paydate, 'PIN' => $pin));
        $ledger_entry_id = $this->_last_gl_entry_id($pin);
        if (!$ledger_entry_id) {
            return false;
        }
        $ledger = array(
            'journalID' => 4,
            'refferenceID' => $referenceID,
            'entryid' => $ledger_entry_id,
            'LID' => $LID,
            'date' => $paydate,
            'description' => $description,
            'linkto' => 'loan_contract_repayment.id',
            'fromtable' => 'loan_contract_repayment',
            'paid' => 0,
            'PIN' => $pin,
            'PID' => $infodata ? $infodata->PID : null,
            'member_id' => $infodata ? $infodata->member_id : null,
        );
        $inserted = 0;
        foreach ($lines as $line) {
            $infoaccount = account_row_info($line['account']);
            if (!$infoaccount) {
                continue;
            }
            $ledger['account'] = $line['account'];
            $ledger['debit'] = $line['debit'];
            $ledger['credit'] = $line['credit'];
            $ledger['description'] = ($line['description'] !== '') ? $line['description'] : $description;
            $ledger['account_type'] = $infoaccount->account_type;
            $ledger['sub_account_type'] = isset($infoaccount->sub_account_type) ? $infoaccount->sub_account_type : null;
            if ($this->db->insert('general_ledger', $ledger)) {
                $inserted++;
            }
        }
        return $inserted > 0 ? $ledger_entry_id : false;
    }

    /**
     * Resolve the general_ledger_entry row just created for this tenant.
     * insert_id() cannot be trusted here: MY_DB_active_record logs every insert
     * into activity_logs on the same connection, which overwrites it (the same
     * reason _loan_repayment_insert_id() exists).
     */
    private function _last_gl_entry_id($pin) {
        $candidate = (int) $this->db->insert_id();
        if ($candidate > 0) {
            $hit = $this->db->query(
                'SELECT id FROM general_ledger_entry WHERE id = ? AND PIN = ? LIMIT 1',
                array($candidate, $pin)
            )->row();
            if ($hit) {
                return $candidate;
            }
        }
        $row = $this->db->query(
            'SELECT id FROM general_ledger_entry WHERE PIN = ? ORDER BY id DESC LIMIT 1',
            array($pin)
        )->row();
        return $row ? (int) $row->id : 0;
    }

    /**
     * "Process Payment" engine: post the Accounting Entries grid the user sees /
     * saved and apply it to the loan schedule sub-ledger WITHOUT a second
     * (schedule-derived) GL entry — same split of duties as the Cash Receipt flow.
     *
     * @param array $lines   rows: array('account','debit','credit','description','role')
     * @param array $options waiver, description, manage_transaction
     * @return array
     */
    function apply_loan_repayment_with_lines($LID, $lines, $paydate, $receipt_no = null, $options = array()) {
        if (!is_array($options)) {
            $options = array();
        }
        $waiver = (isset($options['waiver']) && is_array($options['waiver'])) ? $options['waiver'] : array();
        $override = (isset($options['override']) && is_array($options['override'])) ? $options['override'] : array();
        $description = !empty($options['description']) ? $options['description'] : 'Loan Repayment';
        $manage_transaction = !array_key_exists('manage_transaction', $options) || !empty($options['manage_transaction']);
        $pin = current_user()->PIN;

        $validated = $this->validate_repayment_gl_lines($lines);
        if (empty($validated['success'])) {
            return $validated;
        }
        $lines = $validated['lines'];
        $amount = $validated['amount'];

        $plan = $this->plan_loan_repayment_applications($LID, $amount, $paydate, $waiver, $override);
        if (empty($plan['success'])) {
            if (!empty($plan['close_if_empty'])) {
                $this->close_loan_if_settled($LID, $plan);
            }
            return array(
                'success' => false,
                'message' => isset($plan['message']) ? $plan['message'] : 'Loan repayment could not be applied.',
                'plan' => $plan,
            );
        }
        if ($receipt_no !== null && $receipt_no !== '' && $this->receipt_no_exists_loan_repayment($receipt_no)) {
            return array('success' => false, 'message' => lang('cash_receipt_no_exists'));
        }

        if ($manage_transaction) {
            $this->db->trans_start();
        }
        $receipt = $this->loan_repay_receipt($LID, $amount, $paydate, $receipt_no);
        $this->log_index_override_audit($LID, $receipt, $plan);
        foreach ($plan['applications'] as $app) {
            $array_data = $app['data'];
            $array_data['receipt'] = $receipt;
            $row_waiver = isset($app['waiver']) && is_array($app['waiver']) ? $app['waiver'] : array();
            // Sub-ledger only: the grid posted below IS the GL entry for this receipt.
            if ($app['mode'] === 'all') {
                $ok = $this->record_loan_repayment_all($array_data, $app['schedule_id'], $array_data['LID'], null, false, $row_waiver);
            } else if ($app['mode'] === 'index_partial') {
                $ok = $this->record_loan_repayment($array_data, $app['schedule_id'], null, false, $row_waiver, false);
                if ($ok !== false) {
                    $this->_reduce_open_schedule_after_index_partial($app['schedule_id'], $array_data);
                }
            } else {
                $ok = $this->record_loan_repayment($array_data, $app['schedule_id'], null, false, $row_waiver, true);
            }
            if ($ok === false) {
                if ($manage_transaction) {
                    $this->db->trans_rollback();
                } else {
                    $this->db->_trans_status = FALSE;
                }
                return array('success' => false, 'message' => 'Loan repayment schedule update failed. Check the loan product GL accounts.');
            }
            $this->log_repayment_waiver($LID, $receipt, $array_data, $row_waiver, $waiver);
        }

        // One GL entry per receipt, referenced to its first sub-ledger row so the
        // void path (fromtable + refferenceID) can reverse it.
        $gl_ref = $this->db->query(
            "SELECT id FROM loan_contract_repayment WHERE PIN = ? AND LID = ? AND receipt = ? ORDER BY id ASC LIMIT 1",
            array($pin, $LID, $receipt)
        )->row();
        if (!$gl_ref) {
            if ($manage_transaction) {
                $this->db->trans_rollback();
            }
            return array('success' => false, 'message' => 'Loan repayment could not be applied.');
        }
        if ($this->post_repayment_gl_lines($LID, $paydate, $lines, (int) $gl_ref->id, $description) === false) {
            log_message('error', 'apply_loan_repayment_with_lines: GL posting failed for ' . $LID . ' receipt ' . $receipt . ' (cash ' . number_format($amount, 2) . ')');
            if ($manage_transaction) {
                $this->db->trans_rollback();
            }
            return array('success' => false, 'message' => 'Loan repayment GL posting failed. Check the payment method and the accounts on the line items.');
        }

        if ($plan['amount_tmp'] > 0) {
            $this->add_remain_balance($LID, round($plan['amount_tmp'], 2));
        } else {
            $this->add_remain_balance($LID, 0);
        }
        $this->close_loan_if_settled($LID, $plan);
        if ($manage_transaction) {
            $this->db->trans_complete();
            if ($this->db->trans_status() === FALSE) {
                return array('success' => false, 'message' => 'Loan repayment save failed. Please try again.');
            }
        }
        return array(
            'success' => true,
            'receipt' => $receipt,
            'amount' => $amount,
            'plan' => $plan,
            'waived_penalty' => isset($plan['waived_penalty']) ? $plan['waived_penalty'] : 0,
            'waived_interest' => isset($plan['waived_interest']) ? $plan['waived_interest'] : 0,
        );
    }

    /**
     * Write the waiver audit rows for one applied repayment row.
     */
    private function log_repayment_waiver($LID, $receipt, $array_data, $row_waiver, $request) {
        if (empty($row_waiver) || !$this->db->table_exists('loan_waiver_log')) {
            return;
        }
        $context = array(
            'LID' => $LID,
            'ref_lid' => (string) $receipt,
            'source' => 'repayment',
            'reason_code' => isset($request['reason_code']) ? $request['reason_code'] : '',
            'reason_note' => isset($request['reason_note']) ? $request['reason_note'] : '',
            'status' => !empty($request['require_approval']) ? 'pending' : 'approved',
            'waived_on' => isset($array_data['paydate']) ? $array_data['paydate'] : date('Y-m-d'),
        );
        if ($context['status'] === 'approved') {
            $context['approvedby'] = current_user()->id;
        }
        foreach (array('penalty', 'interest') as $type) {
            $waived = isset($row_waiver[$type]) ? round((float) $row_waiver[$type], 2) : 0.0;
            if ($waived <= 0.009) {
                continue;
            }
            $collected = isset($array_data[$type === 'penalty' ? 'penalt' : 'interest'])
                ? round((float) $array_data[$type === 'penalty' ? 'penalt' : 'interest'], 2) : 0.0;
            $this->create_loan_waiver(array_merge($context, array(
                'waiver_type' => $type,
                'assessed' => round($waived + $collected, 2),
                'waived' => $waived,
                'collected' => $collected,
            )));
        }
    }

    /**
     * Post the "gross then waive" pair for a repayment waiver:
     *   Debit  the product's waived (contra) account
     *   Credit the penalty / interest income account
     * Net profit effect is nil, but the concession stays visible in the books.
     * When no contra account is configured the pair is skipped, which keeps the
     * entry balanced and simply leaves the waiver unrecognised.
     */
    private function _post_repayment_waiver_gl($ledger_entry_id, $referenceID, $array_data, $product, $pin, $infodata, $row_waiver) {
        $row_waiver = is_array($row_waiver) ? $row_waiver : array();
        $pairs = array(
            array(
                'amount' => isset($row_waiver['penalty']) ? round((float) $row_waiver['penalty'], 2) : 0.0,
                'contra' => $product && isset($product->loan_penalt_waived_account) ? $product->loan_penalt_waived_account : '',
                'income' => $product ? $product->loan_penalt_account : '',
                'description' => 'Penalty waived ' . (isset($array_data['LID']) ? $array_data['LID'] : ''),
            ),
            array(
                'amount' => isset($row_waiver['interest']) ? round((float) $row_waiver['interest'], 2) : 0.0,
                'contra' => $product && isset($product->loan_interest_waived_account) ? $product->loan_interest_waived_account : '',
                'income' => $product ? $product->loan_interest_account : '',
                'description' => 'Interest waived ' . (isset($array_data['LID']) ? $array_data['LID'] : ''),
            ),
        );
        $base = array(
            'journalID' => 4,
            'refferenceID' => $referenceID,
            'entryid' => $ledger_entry_id,
            'LID' => isset($array_data['LID']) ? $array_data['LID'] : '',
            'date' => isset($array_data['paydate']) ? $array_data['paydate'] : date('Y-m-d'),
            'linkto' => 'loan_contract_repayment.id',
            'fromtable' => 'loan_contract_repayment',
            'paid' => 0,
            'PIN' => $pin,
            'PID' => isset($infodata->PID) ? $infodata->PID : null,
            'member_id' => isset($infodata->member_id) ? $infodata->member_id : null,
        );
        foreach ($pairs as $pair) {
            if ($pair['amount'] <= 0.009) {
                continue;
            }
            if (empty($pair['contra']) || empty($pair['income'])) {
                continue;
            }
            $contra_info = account_row_info($pair['contra']);
            $income_info = account_row_info($pair['income']);
            if (!$contra_info || !$income_info) {
                continue;
            }
            $debit = $base;
            $debit['account'] = $pair['contra'];
            $debit['debit'] = $pair['amount'];
            $debit['credit'] = 0;
            $debit['description'] = $pair['description'];
            $debit['account_type'] = $contra_info->account_type;
            $debit['sub_account_type'] = isset($contra_info->sub_account_type) ? $contra_info->sub_account_type : null;
            $this->db->insert('general_ledger', $debit);

            $credit = $base;
            $credit['account'] = $pair['income'];
            $credit['debit'] = 0;
            $credit['credit'] = $pair['amount'];
            $credit['description'] = $pair['description'];
            $credit['account_type'] = $income_info->account_type;
            $credit['sub_account_type'] = isset($income_info->sub_account_type) ? $income_info->sub_account_type : null;
            $this->db->insert('general_ledger', $credit);
        }
        return true;
    }

    /**
     * Dry-run apply totals for Cash Receipt journal lines.
     */
    function preview_loan_repayment_application($LID, $amount, $paydate, $waiver = array(), $override = array()) {
        return $this->plan_loan_repayment_applications($LID, $amount, $paydate, $waiver, $override);
    }

    /**
     * Audit log for index-card repayment overrides.
     */
    function ensure_index_override_log_table() {
        if ($this->db->table_exists('loan_repayment_index_override_log')) {
            return true;
        }
        $this->db->query(
            "CREATE TABLE IF NOT EXISTS `loan_repayment_index_override_log` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `LID` VARCHAR(50) NOT NULL,
                `receipt` VARCHAR(50) NULL DEFAULT NULL,
                `paydate` DATE NULL DEFAULT NULL,
                `system_principal` DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                `system_interest` DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                `system_penalty` DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                `override_principal` DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                `override_interest` DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                `override_penalty` DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                `note` VARCHAR(255) NULL DEFAULT NULL,
                `createdby` INT NULL DEFAULT NULL,
                `PIN` VARCHAR(50) NOT NULL,
                `created_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_idxov_lid` (`PIN`,`LID`),
                KEY `idx_idxov_receipt` (`PIN`,`receipt`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8"
        );
        return $this->db->table_exists('loan_repayment_index_override_log');
    }

    function log_index_override_audit($LID, $receipt, $plan) {
        if (empty($plan['index_override']) || empty($plan['override'])) {
            return false;
        }
        $this->ensure_index_override_log_table();
        if (!$this->db->table_exists('loan_repayment_index_override_log')) {
            return false;
        }
        $ov = $plan['override'];
        $sys = isset($plan['system_suggested']) && is_array($plan['system_suggested']) ? $plan['system_suggested'] : array();
        return $this->db->insert('loan_repayment_index_override_log', array(
            'LID' => $LID,
            'receipt' => $receipt,
            'paydate' => isset($plan['applications'][0]['data']['paydate']) ? $plan['applications'][0]['data']['paydate'] : date('Y-m-d'),
            'system_principal' => isset($sys['principal']) ? round((float) $sys['principal'], 2) : 0,
            'system_interest' => isset($sys['interest']) ? round((float) $sys['interest'], 2) : 0,
            'system_penalty' => isset($sys['penalty']) ? round((float) $sys['penalty'], 2) : 0,
            'override_principal' => isset($ov['principal']) ? round((float) $ov['principal'], 2) : 0,
            'override_interest' => isset($ov['interest']) ? round((float) $ov['interest'], 2) : 0,
            'override_penalty' => isset($ov['penalty']) ? round((float) $ov['penalty'], 2) : 0,
            'note' => isset($ov['note']) ? substr((string) $ov['note'], 0, 255) : null,
            'createdby' => current_user()->id,
            'PIN' => current_user()->PIN,
            'created_at' => date('Y-m-d H:i:s'),
        ));
    }

    function ensure_schedule_edit_log_table() {
        if ($this->db->table_exists('loan_schedule_edit_log')) {
            return true;
        }
        $this->db->query(
            "CREATE TABLE IF NOT EXISTS `loan_schedule_edit_log` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `schedule_id` INT UNSIGNED NOT NULL,
                `LID` VARCHAR(50) NOT NULL,
                `old_repayamount` DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                `old_interest` DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                `old_principle` DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                `new_repayamount` DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                `new_interest` DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                `new_principle` DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                `reason` VARCHAR(255) NULL DEFAULT NULL,
                `createdby` INT NULL DEFAULT NULL,
                `PIN` VARCHAR(50) NOT NULL,
                `created_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_sched_edit_lid` (`PIN`,`LID`),
                KEY `idx_sched_edit_sid` (`schedule_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8"
        );
        return $this->db->table_exists('loan_schedule_edit_log');
    }

    /**
     * Update an open schedule row to match the index card (amount / interest / principle).
     */
    function update_open_schedule_row($schedule_id, $repayamount, $interest, $principle, $reason = '') {
        $pin = current_user()->PIN;
        $schedule_id = (int) $schedule_id;
        $repayamount = round((float) $repayamount, 2);
        $interest = round((float) $interest, 2);
        $principle = round((float) $principle, 2);
        $reason = trim((string) $reason);
        if ($schedule_id <= 0) {
            return array('success' => false, 'message' => 'Invalid schedule row.');
        }
        if ($repayamount < 0 || $interest < 0 || $principle < 0) {
            return array('success' => false, 'message' => 'Amounts must be zero or greater.');
        }
        if (abs(($principle + $interest) - $repayamount) > 0.05) {
            return array('success' => false, 'message' => 'Principal + Interest must equal the installment amount.');
        }
        if ($reason === '') {
            return array('success' => false, 'message' => 'A reason is required when editing a schedule row from the index card.');
        }
        $row = $this->db->where('id', $schedule_id)->get('loan_contract_repayment_schedule')->row();
        if (!$row) {
            return array('success' => false, 'message' => 'Schedule row not found.');
        }
        if (isset($row->status) && (int) $row->status !== 0) {
            return array('success' => false, 'message' => 'Only open (unpaid) schedule rows can be edited.');
        }
        $loan = $this->loan_info($row->LID)->row();
        if (!$loan || (string) $loan->PIN !== (string) $pin) {
            return array('success' => false, 'message' => 'Loan not found.');
        }

        $this->ensure_schedule_edit_log_table();
        $this->db->trans_start();
        if ($this->db->table_exists('loan_schedule_edit_log')) {
            $this->db->insert('loan_schedule_edit_log', array(
                'schedule_id' => $schedule_id,
                'LID' => $row->LID,
                'old_repayamount' => round((float) $row->repayamount, 2),
                'old_interest' => round((float) $row->interest, 2),
                'old_principle' => round((float) $row->principle, 2),
                'new_repayamount' => $repayamount,
                'new_interest' => $interest,
                'new_principle' => $principle,
                'reason' => substr($reason, 0, 255),
                'createdby' => current_user()->id,
                'PIN' => $pin,
                'created_at' => date('Y-m-d H:i:s'),
            ));
        }
        $this->db->where('id', $schedule_id)->update('loan_contract_repayment_schedule', array(
            'repayamount' => $repayamount,
            'interest' => $interest,
            'principle' => $principle,
        ));
        $this->db->trans_complete();
        if ($this->db->trans_status() === FALSE) {
            return array('success' => false, 'message' => 'Failed to update schedule row.');
        }
        return array('success' => true, 'message' => 'Schedule row updated from index card.');
    }

    /**
     * After Cash Receipt journal is posted to GL: apply schedule without a second cash posting.
     * Supports multi-loan allocations; falls back to header loan_repayment_lid for legacy receipts.
     */
    function finalize_loan_repayment_by_cash_receipt($cash_receipt_id, $journal_entry_id = null, $entry_date = null) {
        $this->load->model('cash_receipt_model');
        $this->cash_receipt_model->ensure_received_from_columns();
        $cash_receipt_id = (int) $cash_receipt_id;
        $receipt = $this->cash_receipt_model->get_cash_receipt($cash_receipt_id);
        if (!$receipt) {
            return array('success' => true);
        }
        $type = isset($receipt->received_from_type) ? strtolower(trim((string) $receipt->received_from_type)) : '';
        if ($type !== 'loan_repayment') {
            return array('success' => true);
        }
        if (!empty($receipt->loan_repayment_applied) && !empty($receipt->loan_repayment_receipt)) {
            return array('success' => true);
        }

        $paydate = !empty($receipt->receipt_date) ? $receipt->receipt_date : $entry_date;
        if (empty($paydate)) {
            $paydate = date('Y-m-d');
        }
        $receipt_no = isset($receipt->receipt_no) ? $receipt->receipt_no : null;
        $cash_account = null;
        if (!empty($receipt->payment_method)) {
            $this->load->model('payment_method_config_model');
            $pm = $this->payment_method_config_model->get_account_for_payment_method($receipt->payment_method);
            if ($pm && !empty($pm->gl_account_code)) {
                $cash_account = $pm->gl_account_code;
            }
            if (!$cash_account) {
                $methods = $this->payment_method_config_model->get_all_payment_methods();
                foreach ($methods as $method) {
                    if (isset($method->name) && strcasecmp(trim($method->name), trim($receipt->payment_method)) === 0) {
                        $cash_account = $this->get_credit_account_for_payment_method($method->id);
                        break;
                    }
                }
            }
        }

        $jobs = array();
        $allocations = $this->cash_receipt_model->get_loan_allocations($cash_receipt_id);
        if (!empty($allocations)) {
            foreach ($allocations as $alloc) {
                $alloc_lid = isset($alloc->LID) ? trim((string) $alloc->LID) : '';
                $alloc_amount = isset($alloc->amount) ? round((float) $alloc->amount, 2) : 0;
                if ($alloc_lid === '' || $alloc_amount <= 0) {
                    continue;
                }
                if (!empty($alloc->applied_receipt)) {
                    continue;
                }
                $override = array();
                if (!empty($alloc->override_enabled)) {
                    $override = array(
                        'enabled' => 1,
                        'principal' => isset($alloc->override_principal) ? (float) $alloc->override_principal : 0,
                        'interest' => isset($alloc->override_interest) ? (float) $alloc->override_interest : 0,
                        'penalty' => isset($alloc->override_penalty) ? (float) $alloc->override_penalty : 0,
                        'note' => isset($alloc->override_note) ? (string) $alloc->override_note : '',
                    );
                }
                $jobs[] = array(
                    'allocation_id' => isset($alloc->id) ? (int) $alloc->id : 0,
                    'LID' => $alloc_lid,
                    'amount' => $alloc_amount,
                    'override' => $override,
                );
            }
        }
        if (empty($jobs)) {
            $lid = isset($receipt->loan_repayment_lid) ? trim((string) $receipt->loan_repayment_lid) : '';
            if ($lid === '') {
                return array('success' => true);
            }
            $amount = isset($receipt->total_amount) ? round((float) $receipt->total_amount, 2) : 0;
            $jobs[] = array('allocation_id' => 0, 'LID' => $lid, 'amount' => $amount, 'override' => array());
        }

        $first_internal = null;
        foreach ($jobs as $job) {
            $apply_opts = array(
                'post_gl' => false,
                'manage_transaction' => false,
                'allow_duplicate_receipt_no' => true,
            );
            if (!empty($job['override'])) {
                $apply_opts['override'] = $job['override'];
            }
            $applied = $this->apply_loan_repayment($job['LID'], $job['amount'], $paydate, $receipt_no, $cash_account, $apply_opts);
            if (empty($applied['success'])) {
                return array(
                    'success' => false,
                    'message' => !empty($applied['message'])
                        ? $applied['message']
                        : 'Failed to apply loan repayment after GL posting for ' . $job['LID'] . '.',
                );
            }
            if (!empty($job['allocation_id']) && !empty($applied['receipt'])) {
                $this->cash_receipt_model->set_allocation_applied_receipt($job['allocation_id'], $applied['receipt']);
            }
            if ($first_internal === null && !empty($applied['receipt'])) {
                $first_internal = $applied['receipt'];
            }
        }

        if ($first_internal !== null) {
            $this->cash_receipt_model->mark_loan_repayment_applied($cash_receipt_id, $first_internal);
        }
        return array('success' => true, 'receipt' => $first_internal);
    }

    /**
     * @param bool $mark_schedule_paid When false (index partial), leave installment open.
     */
    function record_loan_repayment($array_data, $repay_schedule_ref, $cash_account = null, $post_gl = true, $row_waiver = array(), $mark_schedule_paid = true) {
        $pin = current_user()->PIN;
        $array_data = $this->_normalize_repayment_row($array_data);
        $this->ensure_repayment_penalty_days_column();
        $this->db->trans_start();
        $insert = $this->db->insert('loan_contract_repayment', $array_data);
        $referenceID = $this->_loan_repayment_insert_id($array_data);
        if ($post_gl) {
        $this->load->model('setting_model');
        //general entry id
        $ledger_entry = array('date' => $array_data['paydate'], 'PIN' => $pin);
        $this->db->insert('general_ledger_entry', $ledger_entry);
        $ledger_entry_id = $this->db->insert_id();

        $LID = $array_data['LID'];
        $infodata = $this->loan_model->loan_info($LID)->row();
        $product = $this->setting_model->loanproduct($infodata->product_type)->row();
        // Determine cash/bank account for this repayment (fallback to 11110 for backward compatibility)
        $debit_account = $cash_account ? $cash_account : 11110;
        //prepare to enter ledger
        //ledger data
        $ledger = array(
            'journalID' => 4,
            'refferenceID' => $referenceID,
            'entryid' => $ledger_entry_id,
            'LID' => $LID,
            'date' => $array_data['paydate'],
            'description' => 'Loan Repayment',
            'linkto' => 'loan_contract_repayment.id',
            'fromtable' => 'loan_contract_repayment',
            'paid' => 0,
            'PIN' => $pin,
            'PID' => $infodata->PID,
            'member_id' => $infodata->member_id,
        );

        $accounts_needed = array(
            $debit_account,
            $product ? $product->loan_principle_account : null,
            $product ? $product->loan_interest_account : null,
        );
        if (array_key_exists('penalt', $array_data) && floatval($array_data['penalt']) > 0) {
            $accounts_needed[] = $product ? $product->loan_penalt_account : null;
        }
        foreach ($accounts_needed as $acct) {
            if ($acct === null || $acct === '' || !account_row_info($acct)) {
                $this->db->_trans_status = FALSE;
                $this->db->trans_complete();
                return false;
            }
        }

        //bank account (cash/bank in from member)
        $ledger['account'] = $debit_account;
        $ledger['debit'] = $array_data['principle'];
        $infoaccount = account_row_info($ledger['account']);
        $ledger['account_type'] = $infoaccount->account_type;
        $ledger['sub_account_type'] = $infoaccount->sub_account_type;
        $this->db->insert('general_ledger', $ledger);


        $ledger['credit'] = 0;
        $ledger['debit'] = 0;
        $ledger['account'] = $product->loan_principle_account;
        $ledger['credit'] = $array_data['principle'];
         $infoaccount = account_row_info($ledger['account']);
        $ledger['account_type'] = $infoaccount->account_type;
      $ledger['sub_account_type'] = $infoaccount->sub_account_type;
        $this->db->insert('general_ledger', $ledger);

        //interest
        //debit account
        //bank account for interest cash-in
        $ledger['credit'] = 0;
        $ledger['debit'] = 0;
        $ledger['account'] = $debit_account;
        $ledger['debit'] = $array_data['interest'];
        //$ledger['account_type'] = account_row_info($ledger['account'])->account_type;
 $infoaccount = account_row_info($ledger['account']);
        $ledger['account_type'] = $infoaccount->account_type;
      $ledger['sub_account_type'] = $infoaccount->sub_account_type;
        $this->db->insert('general_ledger', $ledger);

        //credit Income account
        $ledger['credit'] = 0;
        $ledger['debit'] = 0;
        $ledger['account'] = $product->loan_interest_account;
        $ledger['credit'] = $array_data['interest'];
       // $ledger['account_type'] = account_row_info($ledger['account'])->account_type;
 $infoaccount = account_row_info($ledger['account']);
        $ledger['account_type'] = $infoaccount->account_type;
      $ledger['sub_account_type'] = $infoaccount->sub_account_type;
        $this->db->insert('general_ledger', $ledger);


        //check if penalty exist
        if (array_key_exists('penalt', $array_data) && floatval($array_data['penalt']) > 0) {
            $ledger['credit'] = 0;
            $ledger['debit'] = 0;
            $ledger['account'] = $debit_account;
            $ledger['debit'] = $array_data['penalt'];
            //$ledger['account_type'] = account_row_info($ledger['account'])->account_type;
 $infoaccount = account_row_info($ledger['account']);
        $ledger['account_type'] = $infoaccount->account_type;
      $ledger['sub_account_type'] = $infoaccount->sub_account_type;
            $this->db->insert('general_ledger', $ledger);

            //credit Income account
            $ledger['credit'] = 0;
            $ledger['debit'] = 0;
            $ledger['account'] = $product->loan_penalt_account;
            $ledger['credit'] = $array_data['penalt'];
           // $ledger['account_type'] = account_row_info($ledger['account'])->account_type;
 $infoaccount = account_row_info($ledger['account']);
        $ledger['account_type'] = $infoaccount->account_type;
      $ledger['sub_account_type'] = $infoaccount->sub_account_type;
            $this->db->insert('general_ledger', $ledger);
        }

            $this->_post_repayment_waiver_gl($ledger_entry_id, $referenceID, $array_data, $product, $pin, $infodata, $row_waiver);
        }


        if ($mark_schedule_paid && $repay_schedule_ref !== null && $repay_schedule_ref !== '') {
            $this->db->update('loan_contract_repayment_schedule', array('status' => 1), array('id' => $repay_schedule_ref));
        }
        $this->db->update('loan_repayment_receipt', array('affect_loan' => 1, 'installment' => $array_data['installment']), array('receipt' => $array_data['receipt']));
        $this->db->trans_complete();
        return $insert;
    }

    /**
     * After an index-card partial payment, reduce remaining principal/interest on the open schedule row.
     */
    private function _reduce_open_schedule_after_index_partial($schedule_id, $array_data) {
        $schedule_id = (int) $schedule_id;
        if ($schedule_id <= 0) {
            return;
        }
        $row = $this->db->where('id', $schedule_id)->get('loan_contract_repayment_schedule')->row();
        if (!$row || (int) $row->status !== 0) {
            return;
        }
        $pay_p = isset($array_data['principle']) ? round((float) $array_data['principle'], 2) : 0;
        $pay_i = isset($array_data['interest']) ? round((float) $array_data['interest'], 2) : 0;
        $new_p = max(0, round((float) $row->principle - $pay_p, 2));
        $new_i = max(0, round((float) $row->interest - $pay_i, 2));
        $update = array(
            'principle' => $new_p,
            'interest' => $new_i,
            'status' => 0,
        );
        if (isset($row->repayamount)) {
            $update['repayamount'] = round($new_p + $new_i, 2);
        }
        if ($new_p <= 0.009 && $new_i <= 0.009) {
            $update['status'] = 1;
            $update['principle'] = 0;
            $update['interest'] = 0;
            if (isset($row->repayamount)) {
                $update['repayamount'] = 0;
            }
        }
        $this->db->where('id', $schedule_id)->update('loan_contract_repayment_schedule', $update);
    }
    
    
    //paying all loan before the end of the given duration
    function record_loan_repayment_all($array_data, $repay_schedule_ref, $loan_id, $cash_account = null, $post_gl = true, $row_waiver = array()) {
        $pin = current_user()->PIN;
        $array_data = $this->_normalize_repayment_row($array_data);
        $this->ensure_repayment_penalty_days_column();
        $this->db->trans_start();
        $insert = $this->db->insert('loan_contract_repayment', $array_data);
        $referenceID = $this->_loan_repayment_insert_id($array_data);
        if ($post_gl) {
        $this->load->model('setting_model');
        //general entry id
        $ledger_entry = array('date' => $array_data['paydate'], 'PIN' => $pin);
        $this->db->insert('general_ledger_entry', $ledger_entry);
        $ledger_entry_id = $this->db->insert_id();

        $LID = $array_data['LID'];
        $infodata = $this->loan_model->loan_info($LID)->row();
        $product = $this->setting_model->loanproduct($infodata->product_type)->row();
        // Determine cash/bank account for this repayment (fallback to 11110 for backward compatibility)
        $debit_account = $cash_account ? $cash_account : 11110;
        //prepare to enter ledger
        //ledger data
        $ledger = array(
            'journalID' => 4,
            'refferenceID' => $referenceID,
            'entryid' => $ledger_entry_id,
            'LID' => $LID,
            'date' => $array_data['paydate'],
            'description' => 'Loan Repayment',
            'linkto' => 'loan_contract_repayment.id',
            'fromtable' => 'loan_contract_repayment',
            'paid' => 0,
            'PIN' => $pin,
            'PID' => $infodata->PID,
            'member_id' => $infodata->member_id,
        );

        //bank account (cash/bank in from member)
        $ledger['account'] = $debit_account;
        $ledger['debit'] = $array_data['principle'];
        $infoaccount = account_row_info($ledger['account']);
        $ledger['account_type'] = $infoaccount->account_type;
        $ledger['sub_account_type'] = $infoaccount->sub_account_type;
        $this->db->insert('general_ledger', $ledger);


        $ledger['credit'] = 0;
        $ledger['debit'] = 0;
        $ledger['account'] = $product->loan_principle_account;
        $ledger['credit'] = $array_data['principle'];
         $infoaccount = account_row_info($ledger['account']);
        $ledger['account_type'] = $infoaccount->account_type;
      $ledger['sub_account_type'] = $infoaccount->sub_account_type;
        $this->db->insert('general_ledger', $ledger);

        //interest
        //debit account
        //bank account for interest cash-in
        $ledger['credit'] = 0;
        $ledger['debit'] = 0;
        $ledger['account'] = $debit_account;
        $ledger['debit'] = $array_data['interest'];
        //$ledger['account_type'] = account_row_info($ledger['account'])->account_type;
 $infoaccount = account_row_info($ledger['account']);
        $ledger['account_type'] = $infoaccount->account_type;
      $ledger['sub_account_type'] = $infoaccount->sub_account_type;
        $this->db->insert('general_ledger', $ledger);

        //credit Income account
        $ledger['credit'] = 0;
        $ledger['debit'] = 0;
        $ledger['account'] = $product->loan_interest_account;
        $ledger['credit'] = $array_data['interest'];
       // $ledger['account_type'] = account_row_info($ledger['account'])->account_type;
 $infoaccount = account_row_info($ledger['account']);
        $ledger['account_type'] = $infoaccount->account_type;
      $ledger['sub_account_type'] = $infoaccount->sub_account_type;
        $this->db->insert('general_ledger', $ledger);


        //check if penalty exist
        if (array_key_exists('penalt', $array_data) && floatval($array_data['penalt']) > 0) {
            $ledger['credit'] = 0;
            $ledger['debit'] = 0;
            $ledger['account'] = $debit_account;
            $ledger['debit'] = $array_data['penalt'];
            //$ledger['account_type'] = account_row_info($ledger['account'])->account_type;
 $infoaccount = account_row_info($ledger['account']);
        $ledger['account_type'] = $infoaccount->account_type;
      $ledger['sub_account_type'] = $infoaccount->sub_account_type;
            $this->db->insert('general_ledger', $ledger);

            //credit Income account
            $ledger['credit'] = 0;
            $ledger['debit'] = 0;
            $ledger['account'] = $product->loan_penalt_account;
            $ledger['credit'] = $array_data['penalt'];
           // $ledger['account_type'] = account_row_info($ledger['account'])->account_type;
 $infoaccount = account_row_info($ledger['account']);
        $ledger['account_type'] = $infoaccount->account_type;
      $ledger['sub_account_type'] = $infoaccount->sub_account_type;
            $this->db->insert('general_ledger', $ledger);
        }

            $this->_post_repayment_waiver_gl($ledger_entry_id, $referenceID, $array_data, $product, $pin, $infodata, $row_waiver);
        }


        $this->db->update('loan_contract_repayment_schedule', array('status' => 1), array('id' => $repay_schedule_ref));       
        $this->db->update('loan_repayment_receipt', array('affect_loan' => 1, 'installment' => $array_data['installment']), array('receipt' => $array_data['receipt']));
        $this->db->update('loan_contract_repayment_schedule', array('status' => 2), array('LID' => $loan_id, 'status' => 0, 'pin' => $pin));
    
        $this->db->trans_complete();
        return $insert;
    }

    

    function receiptNo() {
        $query = $this->db->query("SELECT MAX(id) as id  FROM loan_repayment_receipt")->row();
        return alphaID(($query->id * time()), FALSE, 12);
    }

    function get_transaction($receipt) {
        $this->db->where('receipt', $receipt);
        return $this->db->get('loan_repayment_receipt')->row();
    }

    /**
     * Check if receipt_no already exists in loan_repayment_receipt (for shared series with Cash Receipt).
     */
    function receipt_no_exists_loan_repayment($receipt_no) {
        if (empty($receipt_no)) return false;
        $has = $this->db->query("SHOW COLUMNS FROM loan_repayment_receipt LIKE 'receipt_no'")->row();
        if (!$has) return false;
        $this->db->where('PIN', current_user()->PIN);
        $this->db->where('receipt_no', $receipt_no);
        return $this->db->count_all_results('loan_repayment_receipt') > 0;
    }

    function loan_holder_name($LID) {
        $sql = "SELECT CONCAT(members.firstname,' ',members.middlename,' ',members.lastname) as name FROM members INNER JOIN loan_contract ON members.PID=loan_contract.PID WHERE loan_contract.LID='$LID'";
        return $this->db->query($sql)->row()->name;
    }

    function installment_affected($receipt) {
        $min = $this->db->query("SELECT MIN(installment) as min  FROM loan_contract_repayment where receipt='$receipt'")->row();
        $max = $this->db->query("SELECT MAX(installment) as max  FROM loan_contract_repayment where receipt='$receipt'")->row();
        $installment = 0;
        if ($min->min == $max->max) {
            $installment = 'Installment No. ' . $max->max;
        } else {
            $installment = 'Installment No. ' . $min->min . ' - ' . $max->max;
        }

        return $installment;
    }

    /**
     * Get loan ledger transactions for a single loan (disbursement + repayments) in date order.
     * Returns array of objects: date, description, debit, credit, type ('disbursement'|'repayment'),
     * balance (running principal outstanding), and for repayments: schedule_installment, duedate,
     * interest, principle, penalt, amount_paid, receipt.
     *
     * Balance is principal outstanding only:
     * credit = principal released / beginning principal; debit = principal repaid.
     * Interest, penalty, and full cash collected stay in their own columns (amount_paid).
     */
    function get_loan_ledger_transactions($LID) {
        $pin = current_user()->PIN;
        $LID = $this->db->escape_str($LID);
        $rows = array();

        // Disbursement row(s) from loan_contract_disburse
        if ($this->db->table_exists('loan_contract_disburse')) {
            $this->db->select('lcd.disbursedate as date, lc.basic_amount, lcd.comment');
            $this->db->from('loan_contract_disburse lcd');
            $this->db->join('loan_contract lc', 'lc.LID = lcd.LID AND lc.PIN = lcd.PIN');
            $this->db->where('lcd.LID', $LID);
            $this->db->where('lcd.PIN', $pin);
            // Use a single AND (...) — CI2 group_start/or_where can become
            // "LID = X AND … OR release_status = paid" and pull other loans' paid releases.
            if ($this->db->query("SHOW COLUMNS FROM loan_contract_disburse LIKE 'release_status'")->row()) {
                $this->db->where('(lcd.release_status IS NULL OR lcd.release_status = \'paid\')', null, false);
            }
            $this->db->order_by('lcd.disbursedate', 'ASC');
            $this->db->order_by('lcd.id', 'ASC');
            $disburse = $this->db->get()->result();
            foreach ($disburse as $d) {
                $desc = lang('loan_ledger_disbursement');
                if (!empty($d->comment) && stripos($d->comment, 'Beginning Balance') !== FALSE) {
                    $desc = lang('loan_ledger_beginning_balance');
                }
                $rows[] = (object)array(
                    'date' => $d->date,
                    'description' => $desc,
                    'debit' => 0,
                    'credit' => isset($d->basic_amount) ? floatval($d->basic_amount) : 0,
                    'type' => 'disbursement',
                    'schedule_installment' => null,
                    'duedate' => null,
                    'interest' => null,
                    'principle' => null,
                    'penalt' => null,
                    'amount_paid' => null,
                    'receipt' => null,
                    'balance' => 0,
                );
            }
        }

        // Repayment rows from loan_contract_repayment (with full detail: schedule, interest, penalty, amount)
        $this->db->select('paydate as date, installment as schedule_installment, duedate, interest, principle, penalt, amount, receipt');
        $this->db->where('LID', $LID);
        $this->db->where('PIN', $pin);
        if ($this->db->query("SHOW COLUMNS FROM loan_contract_repayment LIKE 'is_voided'")->row()) {
            $this->db->where('(is_voided IS NULL OR is_voided = 0)', null, false);
        }
        $this->db->order_by('paydate', 'ASC');
        $repays = $this->db->get('loan_contract_repayment')->result();
        foreach ($repays as $r) {
            $amount = isset($r->amount) ? floatval($r->amount) : 0;
            $principal = isset($r->principle) ? floatval($r->principle) : 0;
            $rows[] = (object)array(
                'date' => $r->date,
                'description' => lang('loan_ledger_repayment') . ' #' . (isset($r->schedule_installment) ? $r->schedule_installment : ''),
                // Debit reduces principal outstanding only (not interest/penalty cash).
                'debit' => $principal,
                'credit' => 0,
                'type' => 'repayment',
                'schedule_installment' => isset($r->schedule_installment) ? $r->schedule_installment : null,
                'duedate' => isset($r->duedate) ? $r->duedate : null,
                'interest' => isset($r->interest) ? floatval($r->interest) : 0,
                'principle' => $principal,
                'penalt' => isset($r->penalt) ? floatval($r->penalt) : 0,
                'amount_paid' => $amount,
                'receipt' => isset($r->receipt) ? $r->receipt : null,
                'balance' => 0,
            );
        }

        // Sort all by date
        usort($rows, function ($a, $b) {
            return strcmp($a->date, $b->date);
        });

        // Attach running principal outstanding after each row.
        $running = 0.0;
        foreach ($rows as $row) {
            $running += (float) $row->credit - (float) $row->debit;
            $row->balance = round($running, 2);
        }

        return $rows;
    }

    // Loan Beginning Balances Methods
    /**
     * Find a beginning-balance row by its displayed loan_id (not yet activated as loan_contract).
     */
    function get_beginning_balance_by_loan_id($loan_id) {
        if ($loan_id === null || $loan_id === '') {
            return null;
        }
        $pin = current_user()->PIN;
        $this->db->where('PIN', $pin);
        $this->db->where('loan_id', $loan_id);
        $this->db->limit(1);
        return $this->db->get('loan_beginning_balances')->row();
    }

    function loan_beginning_balance_list($fiscal_year_id = null, $id = null, $loan_product_id = null) {
        $pin = current_user()->PIN;
        $this->db->where('PIN', $pin);

        if (!is_null($fiscal_year_id)) {
            $this->db->where('fiscal_year_id', $fiscal_year_id);
        }

        if (!is_null($id)) {
            $this->db->where('id', $id);
        }

        if (!is_null($loan_product_id) && $loan_product_id != '' && $loan_product_id != 'all') {
            $this->db->where('loan_product_id', $loan_product_id);
        }

        $this->db->order_by('created_at', 'DESC');
        return $this->db->get('loan_beginning_balances');
    }

    function loan_beginning_balance_create($data) {
        $pin = current_user()->PIN;
        $data['PIN'] = $pin;
        $data['created_by'] = current_user()->id;
        return $this->db->insert('loan_beginning_balances', $data);
    }

    function loan_beginning_balance_update($data, $id) {
        $pin = current_user()->PIN;
        $id = (int) $id;
        // Confirm row exists for this PIN (CI update() can return TRUE with 0 matches).
        $exists = $this->db->where('id', $id)->where('PIN', $pin)->count_all_results('loan_beginning_balances');
        if ($exists < 1) {
            return false;
        }
        $this->db->where('id', $id);
        $this->db->where('PIN', $pin);
        return $this->db->update('loan_beginning_balances', $data);
    }

    function loan_beginning_balance_delete($id) {
        if (empty($id)) {
            return false;
        }
        
        $pin = current_user()->PIN;
        
        // Check if already posted first
        $balance = $this->loan_beginning_balance_list(null, $id)->row();
        if ($balance && $balance->posted == 1) {
            return false; // Cannot delete if already posted
        }
        
        // Now set WHERE clauses and delete (must set WHERE before delete)
        $this->db->where('id', $id);
        $this->db->where('PIN', $pin);
        
        $result = $this->db->delete('loan_beginning_balances');
        return $result;
    }

    /**
     * Post loan beginning balance to GL (product receivable Drs) and offset
     * matching Finance chart beginning_balances when present.
     *
     * @return array{success:bool,message:string}
     */
    function loan_beginning_balance_post_to_ledger($id) {
        $pin = current_user()->PIN;
        $balance = $this->loan_beginning_balance_list(null, $id)->row();
        
        if (!$balance) {
            return array('success' => false, 'message' => lang('loan_beginning_balance_not_found'));
        }
        if ($balance->posted == 1) {
            return array('success' => false, 'message' => lang('loan_beginning_balance_already_posted'));
        }
        // Block re-post when unreversed GL already exists (posted flag can be 0 after a failed
        // update / partial void, which previously allowed duplicate receivable Drs).
        $remaining_gl = $this->loan_bb_unreversed_gl_ids(array((int) $id));
        if (!empty($remaining_gl[(int) $id])) {
            return array(
                'success' => false,
                'message' => lang('loan_beginning_balance_unreversed_gl'),
            );
        }
        
        // Get fiscal year info
        $fiscal_year = $this->db->where('id', $balance->fiscal_year_id)->get('fiscal_year')->row();
        if (!$fiscal_year) {
            return array('success' => false, 'message' => lang('loan_beginning_balance_post_fail'));
        }
        if (function_exists('gl_reject_closed_date')) {
            $lock_msg = gl_reject_closed_date($fiscal_year->start_date);
            if ($lock_msg) {
                return array('success' => false, 'message' => $lock_msg);
            }
        }
        
        // Get loan product info
        $product = $this->db->where('id', $balance->loan_product_id)->where('PIN', $pin)->get('loan_product')->row();
        if (!$product) {
            return array('success' => false, 'message' => lang('loan_beginning_balance_product_not_found'));
        }

        $this->db->trans_start();
        
        // Create ledger entry header
        $ledger_entry = array(
            'date' => $fiscal_year->start_date,
            'PIN' => $pin
        );
        $ledger_entry_result = $this->db->insert('general_ledger_entry', $ledger_entry);
        $ledger_entry_affected = $this->db->affected_rows();
        $ledger_entry_id = $this->db->insert_id();
        
        // Verify ledger entry header was created
        if (!$ledger_entry_result || $ledger_entry_affected != 1 || !$ledger_entry_id || $ledger_entry_id == 0) {
            log_message('error', 'Failed to create general_ledger_entry header for loan beginning balance ID: ' . $id);
            $this->db->trans_complete();
            return array('success' => false, 'message' => lang('loan_beginning_balance_post_fail'));
        }
        
        // Use LAST_INSERT_ID() as fallback if needed
        if (!$ledger_entry_id || $ledger_entry_id == 0) {
            $last_id_result = $this->db->query("SELECT LAST_INSERT_ID() as id")->row();
            if ($last_id_result && $last_id_result->id > 0) {
                $ledger_entry_id = $last_id_result->id;
            } else {
                log_message('error', 'Failed to get ledger_entry_id for loan beginning balance ID: ' . $id);
                $this->db->trans_complete();
                return array('success' => false, 'message' => lang('loan_beginning_balance_post_fail'));
            }
        }
        
        $ledger_items_inserted = 0;
        
        // Post principal balance if exists
        if ($balance->principal_balance > 0) {
            $ledger = array(
                'journalID' => 8, // Journal ID for Beginning Balance
                'refferenceID' => $id,
                'entryid' => $ledger_entry_id,
                'date' => $fiscal_year->start_date,
                'description' => 'Loan Beginning Balance - Principal - ' . $balance->member_id,
                'linkto' => 'loan_beginning_balances.id',
                'fromtable' => 'loan_beginning_balances',
                'account' => $product->loan_principle_account,
                'debit' => $balance->principal_balance,
                'credit' => 0,
                'member_id' => $balance->member_id,
                'PIN' => $pin
            );
            
            $infoaccount = account_row_info($product->loan_principle_account);
            if ($infoaccount) {
                $ledger['account_type'] = $infoaccount->account_type;
                $ledger['sub_account_type'] = isset($infoaccount->sub_account_type) ? $infoaccount->sub_account_type : null;
            } else {
                log_message('error', 'Account not found for principal: ' . $product->loan_principle_account);
                $this->db->trans_complete();
                return array('success' => false, 'message' => lang('loan_beginning_balance_post_fail'));
            }
            
            $insert_result = $this->db->insert('general_ledger', $ledger);
            $insert_affected = $this->db->affected_rows();
            
            if (!$insert_result || $insert_affected != 1) {
                log_message('error', 'Failed to insert principal ledger entry for loan beginning balance ID: ' . $id);
                $this->db->trans_complete();
                return array('success' => false, 'message' => lang('loan_beginning_balance_post_fail'));
            }
            $ledger_items_inserted++;
        }
        
        // Post interest balance if exists
        if ($balance->interest_balance > 0) {
            $ledger = array(
                'journalID' => 8,
                'refferenceID' => $id,
                'entryid' => $ledger_entry_id,
                'date' => $fiscal_year->start_date,
                'description' => 'Loan Beginning Balance - Interest - ' . $balance->member_id,
                'linkto' => 'loan_beginning_balances.id',
                'fromtable' => 'loan_beginning_balances',
                'account' => $product->loan_interest_account,
                'debit' => $balance->interest_balance,
                'credit' => 0,
                'member_id' => $balance->member_id,
                'PIN' => $pin
            );
            
            $infoaccount = account_row_info($product->loan_interest_account);
            if ($infoaccount) {
                $ledger['account_type'] = $infoaccount->account_type;
                $ledger['sub_account_type'] = isset($infoaccount->sub_account_type) ? $infoaccount->sub_account_type : null;
            } else {
                log_message('error', 'Account not found for interest: ' . $product->loan_interest_account);
                $this->db->trans_complete();
                return array('success' => false, 'message' => lang('loan_beginning_balance_post_fail'));
            }
            
            $insert_result = $this->db->insert('general_ledger', $ledger);
            $insert_affected = $this->db->affected_rows();
            
            if (!$insert_result || $insert_affected != 1) {
                log_message('error', 'Failed to insert interest ledger entry for loan beginning balance ID: ' . $id);
                $this->db->trans_complete();
                return array('success' => false, 'message' => lang('loan_beginning_balance_post_fail'));
            }
            $ledger_items_inserted++;
        }
        
        // Post penalty balance if exists
        if ($balance->penalty_balance > 0) {
            $ledger = array(
                'journalID' => 8,
                'refferenceID' => $id,
                'entryid' => $ledger_entry_id,
                'date' => $fiscal_year->start_date,
                'description' => 'Loan Beginning Balance - Penalty - ' . $balance->member_id,
                'linkto' => 'loan_beginning_balances.id',
                'fromtable' => 'loan_beginning_balances',
                'account' => $product->loan_penalt_account,
                'debit' => $balance->penalty_balance,
                'credit' => 0,
                'member_id' => $balance->member_id,
                'PIN' => $pin
            );
            
            $infoaccount = account_row_info($product->loan_penalt_account);
            if ($infoaccount) {
                $ledger['account_type'] = $infoaccount->account_type;
                $ledger['sub_account_type'] = isset($infoaccount->sub_account_type) ? $infoaccount->sub_account_type : null;
            } else {
                log_message('error', 'Account not found for penalty: ' . $product->loan_penalt_account);
                $this->db->trans_complete();
                return array('success' => false, 'message' => lang('loan_beginning_balance_post_fail'));
            }
            
            $insert_result = $this->db->insert('general_ledger', $ledger);
            $insert_affected = $this->db->affected_rows();
            
            if (!$insert_result || $insert_affected != 1) {
                log_message('error', 'Failed to insert penalty ledger entry for loan beginning balance ID: ' . $id);
                $this->db->trans_complete();
                return array('success' => false, 'message' => lang('loan_beginning_balance_post_fail'));
            }
            $ledger_items_inserted++;
        }
        
        // Verify at least one ledger item was inserted (if balances exist)
        $expected_items = 0;
        if ($balance->principal_balance > 0) $expected_items++;
        if ($balance->interest_balance > 0) $expected_items++;
        if ($balance->penalty_balance > 0) $expected_items++;
        
        if ($expected_items > 0 && $ledger_items_inserted != $expected_items) {
            log_message('error', 'Loan beginning balance ID ' . $id . ': Expected ' . $expected_items . ' ledger items, but inserted ' . $ledger_items_inserted);
            $this->db->trans_complete();
            return array('success' => false, 'message' => lang('loan_beginning_balance_post_fail'));
        }
        
        // Check transaction status before chart BB offset / posted update
        if ($this->db->_trans_status === FALSE) {
            log_message('error', 'Transaction status is FALSE before updating posted status for loan beginning balance ID: ' . $id);
            $this->db->trans_complete();
            return array('success' => false, 'message' => lang('loan_beginning_balance_post_fail'));
        }

        // Offset Finance chart beginning balances (same product GLs) when present
        $this->load->model('finance_model');
        $offset = $this->finance_model->deduct_chart_bb_for_loan_bb($balance, $product);
        if (empty($offset['success'])) {
            log_message('error', 'Loan BB #' . $id . ' chart BB offset failed: ' . (!empty($offset['message']) ? $offset['message'] : ''));
            $offset_message = lang('loan_beginning_balance_chart_bb_offset_fail');
            if (!empty($offset['code']) && $offset['code'] === 'insufficient') {
                $offset_message = sprintf(
                    lang('loan_beginning_balance_chart_bb_insufficient'),
                    $offset['account'],
                    number_format($offset['available'], 2),
                    number_format($offset['required'], 2)
                );
            } elseif (!empty($offset['message'])) {
                $offset_message = $offset['message'];
            }
            // Force rollback of receivable Drs already inserted in this transaction
            $this->db->_trans_status = FALSE;
            $this->db->trans_complete();
            return array('success' => false, 'message' => $offset_message);
        }
        
        // Update loan beginning balance as posted
        $update_data = array(
            'posted' => 1,
            'posted_date' => date('Y-m-d H:i:s'),
            'posted_by' => current_user()->id
        );
        $this->db->where('id', $id);
        $this->db->where('PIN', $pin);
        $update_result = $this->db->update('loan_beginning_balances', $update_data);
        $update_affected = $this->db->affected_rows();
        
        if (!$update_result || $update_affected != 1) {
            log_message('error', 'Failed to update loan beginning balance as posted for ID: ' . $id);
            $this->db->trans_complete();
            return array('success' => false, 'message' => lang('loan_beginning_balance_post_fail'));
        }
        
        $this->db->trans_complete();
        
        $transaction_status = $this->db->trans_status();
        
        if ($transaction_status === FALSE) {
            log_message('error', 'Loan beginning balance post to ledger failed - transaction rolled back for ID: ' . $id);
            return array('success' => false, 'message' => lang('loan_beginning_balance_post_fail'));
        }
        
        log_message('info', 'Loan beginning balance ID ' . $id . ' posted to general ledger successfully with ' . $ledger_items_inserted . ' ledger entries'
            . (!empty($offset['offsets']) ? (' and ' . $offset['offsets'] . ' chart BB offset(s)') : ''));
        
        return array('success' => true, 'message' => lang('loan_beginning_balance_post_success'));
    }

    /**
     * Whether a beginning balance has already been activated into a loan_contract.
     */
    function is_loan_beginning_balance_activated($balance) {
        if (!$balance || empty($balance->loan_id)) {
            return false;
        }
        return $this->is_loan_exist($balance->loan_id);
    }

    /**
     * Activate (promote) a loan beginning balance into Loan Management:
     * creates loan_contract (Accepted + disbursed), synthetic disburse row,
     * remaining repayment schedule, and links loan_beginning_balances.loan_id.
     * Does NOT post disbursement GL (opening receivable is already from BB post).
     *
     * @return array{success:bool,message:string,LID?:string}
     */
    function activate_loan_beginning_balance($id) {
        $pin = current_user()->PIN;
        $id = (int) $id;
        $balance = $this->loan_beginning_balance_list(null, $id)->row();

        if (!$balance) {
            return array('success' => false, 'message' => lang('loan_beginning_balance_not_found'));
        }
        if (empty($balance->posted)) {
            return array('success' => false, 'message' => lang('loan_beginning_balance_activate_must_post'));
        }
        if ($this->is_loan_beginning_balance_activated($balance)) {
            return array('success' => false, 'message' => lang('loan_beginning_balance_already_activated'), 'LID' => $balance->loan_id);
        }

        $principal = floatval($balance->principal_balance);
        if ($principal <= 0) {
            return array('success' => false, 'message' => lang('loan_beginning_balance_activate_no_principal'));
        }

        $this->load->model('member_model');
        $this->load->model('setting_model');
        $CI = &get_instance();
        $CI->load->library('loanbase');

        $member = $this->member_model->member_basic_info(null, null, $balance->member_id)->row();
        if (!$member) {
            return array('success' => false, 'message' => lang('loan_beginning_balance_member_not_found'));
        }

        $product = $this->setting_model->loanproduct($balance->loan_product_id)->row();
        if (!$product) {
            return array('success' => false, 'message' => lang('loan_beginning_balance_product_not_found'));
        }

        $interest_method = ((int) $product->interest_method === 1 || (int) $product->interest_method === 2)
            ? (int) $product->interest_method : 1;
        $interval = !empty($product->interval) ? (int) $product->interval : 1;
        if ($interval !== 1 && $interval !== 2) {
            $interval = 1;
        }
        $rate = floatval($product->interest_rate);

        $term = !empty($balance->term) ? (int) $balance->term : 0;
        $monthly_amort = !empty($balance->monthly_amort) ? floatval($balance->monthly_amort) : 0;

        if ($term < 1 && $monthly_amort > 0) {
            // Approximate remaining installments from principal / amort (min 1)
            $term = max(1, (int) ceil($principal / $monthly_amort));
        }
        if ($term < 1) {
            $term = !empty($product->maxmum_time) ? (int) $product->maxmum_time : 12;
        }
        if ($monthly_amort <= 0) {
            $monthly_amort = $CI->loanbase->get_installment($rate, $principal, $term, $interest_method, $interval);
        }
        if ($term < 1 || $monthly_amort <= 0) {
            return array('success' => false, 'message' => lang('loan_beginning_balance_activate_incomplete_terms'));
        }

        // Resolve LID: use BB loan_id if free, otherwise auto-generate
        $LID = trim((string) $balance->loan_id);
        if ($LID !== '') {
            if ($this->is_loan_exist($LID)) {
                return array('success' => false, 'message' => lang('loan_beginning_balance_already_activated'), 'LID' => $LID);
            }
        } else {
            $LID = $this->get_next_ln_number();
            // Reserve the auto_inc number
            if (preg_match('/^LN(\d+)$/', $LID, $m)) {
                $num = (int) $m[1];
                $current = $this->db->get('auto_inc')->row();
                if ($current && $num >= (int) $current->loan) {
                    $this->db->set('loan', $num + 1, FALSE);
                    $this->db->update('auto_inc');
                }
            }
        }

        $interest_balance = floatval($balance->interest_balance);
        $total_interest = $CI->loanbase->totalInterest($rate, $principal, $term, $monthly_amort, $interest_method, $interval);
        if ($total_interest <= 0 && $interest_balance > 0) {
            $total_interest = $interest_balance;
        }

        // Application / opening date must come from BB disbursement_date (never "today").
        // Without it, activate would stamp wrong dates on the loan and schedule.
        if (empty($balance->disbursement_date) || strtotime($balance->disbursement_date) === FALSE) {
            return array('success' => false, 'message' => lang('loan_beginning_balance_activate_need_disbursement_date'));
        }
        $disburse_date = $balance->disbursement_date;

        // First installment due date
        if (!empty($balance->last_date_paid) && strtotime($balance->last_date_paid) !== FALSE) {
            $startdate = date('Y-m-d', strtotime($balance->last_date_paid . ($interval == 2 ? ' +7 days' : ' +1 month')));
        } else {
            $startdate = date('Y-m-d', strtotime($disburse_date . ($interval == 2 ? ' +7 days' : ' +1 month')));
        }

        $purpose = trim((string) $balance->description);
        if ($purpose === '') {
            $purpose = 'Beginning Balance - Migrated Loan';
        }

        $contract = array(
            'LID' => $LID,
            'PID' => $member->PID,
            'member_id' => $balance->member_id,
            'product_type' => $balance->loan_product_id,
            'rate' => $rate,
            'interval' => $interval,
            'basic_amount' => $principal,
            'number_istallment' => $term,
            'pay_source' => 'CASH',
            'applicationdate' => $disburse_date,
            'monthly_income' => 0,
            'loan_purpose' => $purpose,
            'installment_amount' => $monthly_amort,
            'total_interest_amount' => $total_interest,
            'total_loan' => ($principal + $total_interest),
            'createdby' => current_user()->id,
            'edit' => 1,
            'status' => 4, // Accepted
            'evaluated' => 'BEGINNING_BALANCE',
            'approval' => 1,
            'disburse' => 1,
            'PIN' => $pin,
        );

        if (defined('TAPSTEMCO_BB_FIXED_BALANCE') && TAPSTEMCO_BB_FIXED_BALANCE) {
            // Fixed balance: no amortization. One marker row keeps the loan visible to
            // the open-installment / past-due queries; nothing is billed from it -
            // what is owed comes from get_bb_loan_balance().
            $penalty_balance = round(floatval($balance->penalty_balance), 2);
            $contract['total_interest_amount'] = round($interest_balance, 2);
            $contract['total_loan'] = round($principal + $interest_balance, 2);
            $schedule = array(array(
                'repaydate' => $startdate,
                'month' => date('Ym', strtotime($startdate)),
                'LID' => $LID,
                'PIN' => $pin,
                'installment_number' => 1,
                'repayamount' => round($principal + $interest_balance + $penalty_balance, 2),
                'interest' => round($interest_balance, 2),
                'principle' => round($principal, 2),
                'balance' => 0,
                'status' => 0,
                'sms_sent' => 0,
            ));
        } else {
            $schedule = $CI->loanbase->create_repayment_schedule(
                $monthly_amort, $rate, $term, $startdate, $principal, $LID, $interest_method, $interval
            );
            if (empty($schedule)) {
                return array('success' => false, 'message' => lang('loan_beginning_balance_activate_fail'));
            }
            foreach ($schedule as $key => $row) {
                $schedule[$key]['status'] = 0;
                $schedule[$key]['sms_sent'] = 0;
            }
        }

        $disburse_row = array(
            'LID' => $LID,
            'disbursedate' => $disburse_date,
            'comment' => 'Beginning Balance - Opening (no cash disbursement)',
            'createdby' => current_user()->id,
            'PIN' => $pin,
        );
        if ($this->db->query("SHOW COLUMNS FROM loan_contract_disburse LIKE 'disburse_no'")->row()) {
            $disburse_row['disburse_no'] = 'BB-' . $id;
        }
        if ($this->db->query("SHOW COLUMNS FROM loan_contract_disburse LIKE 'payment_method'")->row()) {
            $disburse_row['payment_method'] = 'BEGINNING_BALANCE';
        }

        $this->db->trans_start();

        if (!$this->db->insert('loan_contract', $contract)) {
            $this->db->trans_complete();
            return array('success' => false, 'message' => lang('loan_beginning_balance_activate_fail'));
        }

        if (!$this->db->insert('loan_contract_disburse', $disburse_row)) {
            $this->db->trans_complete();
            return array('success' => false, 'message' => lang('loan_beginning_balance_activate_fail'));
        }

        if (!$this->db->insert_batch('loan_contract_repayment_schedule', $schedule)) {
            $this->db->trans_complete();
            return array('success' => false, 'message' => lang('loan_beginning_balance_activate_fail'));
        }

        $bb_update = array(
            'loan_id' => $LID,
            'updated_at' => date('Y-m-d H:i:s'),
        );
        $this->db->where('id', $id);
        $this->db->where('PIN', $pin);
        if (!$this->db->update('loan_beginning_balances', $bb_update)) {
            $this->db->trans_complete();
            return array('success' => false, 'message' => lang('loan_beginning_balance_activate_fail'));
        }

        $this->db->trans_complete();

        if ($this->db->trans_status() === FALSE) {
            return array('success' => false, 'message' => lang('loan_beginning_balance_activate_fail'));
        }

        return array(
            'success' => true,
            'message' => sprintf(lang('loan_beginning_balance_activate_success'), $LID),
            'LID' => $LID,
        );
    }

    /**
     * Void a posted loan beginning balance with reversing GL entry.
     */
    function loan_bb_unreversed_gl_ids($ids) {
        $pin = current_user()->PIN;
        $out = array();
        if (empty($ids) || !is_array($ids)) {
            return $out;
        }
        $clean = array();
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $clean[$id] = $id;
            }
        }
        if (empty($clean)) {
            return $out;
        }
        $in = implode(',', $clean);
        $rows = $this->db->query(
            "SELECT refferenceID,
                    SUM(CASE WHEN fromtable = 'loan_beginning_balances' THEN debit - credit ELSE 0 END) AS orig_net,
                    SUM(CASE WHEN fromtable = 'loan_beginning_balances_void' THEN debit - credit ELSE 0 END) AS void_net
             FROM general_ledger
             WHERE PIN = ?
               AND fromtable IN ('loan_beginning_balances', 'loan_beginning_balances_void')
               AND refferenceID IN (" . $in . ")
             GROUP BY refferenceID",
            array($pin)
        )->result();
        foreach ($rows as $row) {
            $net = round(floatval($row->orig_net) + floatval($row->void_net), 2);
            if (abs($net) >= 0.01) {
                $out[(int) $row->refferenceID] = true;
            }
        }
        return $out;
    }

    function loan_bb_has_gl_ids($ids) {
        $pin = current_user()->PIN;
        $out = array();
        if (empty($ids) || !is_array($ids)) {
            return $out;
        }
        $clean = array();
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $clean[$id] = $id;
            }
        }
        if (empty($clean)) {
            return $out;
        }
        $in = implode(',', $clean);
        $rows = $this->db->query(
            "SELECT DISTINCT refferenceID
             FROM general_ledger
             WHERE PIN = ?
               AND fromtable IN (
                    'loan_beginning_balances',
                    'loan_beginning_balances_void',
                    'beginning_balances_loan_offset',
                    'beginning_balances_loan_offset_void'
               )
               AND refferenceID IN (" . $in . ")",
            array($pin)
        )->result();
        foreach ($rows as $row) {
            $out[(int) $row->refferenceID] = true;
        }
        return $out;
    }

    function void_loan_beginning_balance($id, $reason = '') {
        $pin = current_user()->PIN;
        $id = (int) $id;
        $balance = $this->loan_beginning_balance_list(null, $id)->row();
        if (!$balance) {
            return array('success' => false, 'message' => 'Loan beginning balance not found or not posted.');
        }
        $remaining = $this->loan_bb_unreversed_gl_ids(array($id));
        $has_remaining_gl = !empty($remaining[$id]);
        if (empty($balance->posted) && !$has_remaining_gl) {
            return array('success' => false, 'message' => 'Loan beginning balance not found or not posted.');
        }
        if ($this->is_loan_beginning_balance_activated($balance)) {
            return array(
                'success' => false,
                'message' => lang('loan_beginning_balance_cannot_void_activated'),
            );
        }
        $this->load->model('finance_model');
        $this->db->trans_start();
        // Use original BB GL date so FY reports net to zero (void dated "today" leaves opening balance in prior FY).
        $gl = $this->finance_model->void_gl_lines_with_reversal(
            'loan_beginning_balances',
            $id,
            $reason !== '' ? $reason : 'Void loan beginning balance',
            array('use_source_date' => true)
        );
        if (empty($gl['success'])) {
            $this->db->trans_complete();
            return array('success' => false, 'message' => !empty($gl['message']) ? $gl['message'] : 'GL reverse failed.');
        }
        $restore = $this->finance_model->restore_chart_bb_for_loan_bb($id);
        if (empty($restore['success'])) {
            $this->db->_trans_status = FALSE;
            $this->db->trans_complete();
            return array(
                'success' => false,
                'message' => !empty($restore['message']) ? $restore['message'] : 'Failed to restore chart beginning balance offsets.',
            );
        }
        $this->db->where('id', $id)->where('PIN', $pin)->update('loan_beginning_balances', array(
            'posted' => 0,
            'posted_date' => null,
            'posted_by' => null,
        ));
        $this->db->trans_complete();
        if ($this->db->trans_status() === FALSE) {
            return array('success' => false, 'message' => 'Void failed.');
        }
        return array('success' => true, 'message' => 'Loan beginning balance voided with reversing GL entry.');
    }

    /**
     * Resolve general_ledger.refferenceID for a loan_contract_repayment row.
     * Correct posts use repayment.id; older/polluted posts used a wrong insert_id
     * (often general_ledger_entry.id). Fall back by LID + pay date + description.
     */
    function resolve_repayment_gl_reference_id($row) {
        $pin = current_user()->PIN;
        $row_id = isset($row->id) ? (int) $row->id : 0;
        if ($row_id > 0) {
            $hit = $this->db->query(
                "SELECT id FROM general_ledger
                 WHERE PIN = ? AND fromtable = 'loan_contract_repayment' AND refferenceID = ?
                 LIMIT 1",
                array($pin, $row_id)
            )->row();
            if ($hit) {
                return $row_id;
            }
        }

        $lid = isset($row->LID) ? $row->LID : '';
        $paydate = isset($row->paydate) ? $row->paydate : '';
        if ($lid === '' || $paydate === '') {
            return $row_id > 0 ? $row_id : '';
        }

        $refs = $this->db->query(
            "SELECT DISTINCT refferenceID
             FROM general_ledger
             WHERE PIN = ?
               AND fromtable = 'loan_contract_repayment'
               AND LID = ?
               AND date = ?
               AND (description = 'Loan Repayment' OR description LIKE 'Loan %')
               AND (refferenceID IS NOT NULL AND refferenceID != '' AND refferenceID != '0')
             ORDER BY refferenceID ASC",
            array($pin, $lid, $paydate)
        )->result();

        if (count($refs) === 1) {
            return $refs[0]->refferenceID;
        }

        // Multiple same-day repayments: prefer ref whose debit total matches this row amount.
        $target = isset($row->amount) ? round(floatval($row->amount), 2) : 0;
        if ($target > 0 && !empty($refs)) {
            foreach ($refs as $ref) {
                $sum = $this->db->query(
                    "SELECT ROUND(COALESCE(SUM(debit),0), 2) AS total_debit
                     FROM general_ledger
                     WHERE PIN = ? AND fromtable = 'loan_contract_repayment'
                       AND refferenceID = ? AND LID = ? AND date = ?",
                    array($pin, $ref->refferenceID, $lid, $paydate)
                )->row();
                if ($sum && abs(floatval($sum->total_debit) - $target) < 0.02) {
                    return $ref->refferenceID;
                }
            }
        }

        if (!empty($refs)) {
            return $refs[0]->refferenceID;
        }
        return $row_id > 0 ? $row_id : '';
    }

    /**
     * Reliably get loan_contract_repayment.id after insert (insert_id can be polluted
     * by activity_logs / other inserts on the same connection).
     */
    function _loan_repayment_insert_id($array_data) {
        $pin = current_user()->PIN;
        $insert_id = (int) $this->db->insert_id();
        if ($insert_id > 0) {
            $check = $this->db->query(
                "SELECT id FROM loan_contract_repayment WHERE id = ? AND PIN = ? AND LID = ? LIMIT 1",
                array($insert_id, $pin, isset($array_data['LID']) ? $array_data['LID'] : '')
            )->row();
            if ($check) {
                return $insert_id;
            }
        }
        $found = $this->db->query(
            "SELECT id FROM loan_contract_repayment
             WHERE PIN = ? AND LID = ? AND receipt = ?
             ORDER BY id DESC LIMIT 1",
            array(
                $pin,
                isset($array_data['LID']) ? $array_data['LID'] : '',
                isset($array_data['receipt']) ? $array_data['receipt'] : '',
            )
        )->row();
        return $found ? (int) $found->id : $insert_id;
    }

    /**
     * Whether a loan is billed as a fixed Beginning Balance (TAPSTEMCO_BB_FIXED_BALANCE):
     * it owes only the Beginning Balance principal / interest / penalty less payments,
     * with no schedule-driven amounts and no computed penalty.
     *
     * @param string|object $loan LID or loan_contract row
     */
    function is_bb_fixed_loan($loan) {
        if (!defined('TAPSTEMCO_BB_FIXED_BALANCE') || !TAPSTEMCO_BB_FIXED_BALANCE) {
            return false;
        }
        if (!is_object($loan)) {
            $LID = trim((string) $loan);
            if ($LID === '') {
                return false;
            }
            $pin = current_user()->PIN;
            $loan = $this->db->where('LID', $LID)->where('PIN', $pin)->limit(1)->get('loan_contract')->row();
        }
        if (!$loan) {
            return false;
        }
        if (isset($loan->evaluated) && (string) $loan->evaluated === 'BEGINNING_BALANCE') {
            return true;
        }
        return $this->is_beginning_balance_activated_loan($loan) && (bool) $this->get_beginning_balance_by_loan_id($loan->LID);
    }

    /**
     * Remaining fixed balance of a Beginning Balance loan: the Beginning Balance
     * principal / interest / penalty less non-voided repayments and less waivers
     * that were not rejected or reversed.
     *
     * @return array|null null when the loan has no Beginning Balance record
     */
    function get_bb_loan_balance($LID) {
        $pin = current_user()->PIN;
        $bb = $this->get_beginning_balance_by_loan_id($LID);
        if (!$bb) {
            return null;
        }
        $voided_filter = $this->db->query("SHOW COLUMNS FROM loan_contract_repayment LIKE 'is_voided'")->row()
            ? ' AND (is_voided IS NULL OR is_voided = 0)' : '';
        $paid = $this->db->query(
            "SELECT COALESCE(SUM(principle),0) AS principal, COALESCE(SUM(interest),0) AS interest, COALESCE(SUM(penalt),0) AS penalty
             FROM loan_contract_repayment WHERE LID = ? AND PIN = ?" . $voided_filter,
            array($LID, $pin)
        )->row();

        $waived = array('penalty' => 0.0, 'interest' => 0.0);
        if ($this->db->table_exists('loan_waiver_log')) {
            $rows = $this->db->query(
                "SELECT waiver_type, COALESCE(SUM(waived),0) AS waived FROM loan_waiver_log
                 WHERE LID = ? AND PIN = ? AND status IN ('approved','pending') GROUP BY waiver_type",
                array($LID, $pin)
            )->result();
            foreach ($rows as $w) {
                if (isset($waived[$w->waiver_type])) {
                    $waived[$w->waiver_type] = round((float) $w->waived, 2);
                }
            }
        }

        $original = array(
            'principal' => round((float) $bb->principal_balance, 2),
            'interest' => round((float) $bb->interest_balance, 2),
            'penalty' => round((float) $bb->penalty_balance, 2),
        );
        $remaining = array(
            'principal' => round(max(0, $original['principal'] - (float) $paid->principal), 2),
            'interest' => round(max(0, $original['interest'] - (float) $paid->interest - $waived['interest']), 2),
            'penalty' => round(max(0, $original['penalty'] - (float) $paid->penalty - $waived['penalty']), 2),
        );
        return array(
            'bb_id' => (int) $bb->id,
            'original' => $original,
            'paid' => array(
                'principal' => round((float) $paid->principal, 2),
                'interest' => round((float) $paid->interest, 2),
                'penalty' => round((float) $paid->penalty, 2),
            ),
            'waived' => $waived,
            'principal' => $remaining['principal'],
            'interest' => $remaining['interest'],
            'penalty' => $remaining['penalty'],
            'total' => round($remaining['principal'] + $remaining['interest'] + $remaining['penalty'], 2),
        );
    }

    /**
     * Whether a disbursed loan was created via Beginning Balance Activate (no cash GL).
     */
    function is_beginning_balance_activated_loan($loan, $release = null) {
        if ($loan && isset($loan->evaluated) && (string) $loan->evaluated === 'BEGINNING_BALANCE') {
            return true;
        }
        if ($release) {
            if (isset($release->payment_method) && (string) $release->payment_method === 'BEGINNING_BALANCE') {
                return true;
            }
            if (!empty($release->comment) && stripos($release->comment, 'Beginning Balance - Opening') !== false) {
                return true;
            }
            if (!empty($release->disburse_no) && strpos((string) $release->disburse_no, 'BB-') === 0) {
                return true;
            }
        }
        if ($loan && !empty($loan->LID)) {
            $bb = $this->get_beginning_balance_by_loan_id($loan->LID);
            if ($bb && !empty($bb->posted) && $this->is_loan_beginning_balance_activated($bb)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Undo Activate as Loan: remove contract/schedule/disburse, clear BB.loan_id.
     * Does not reverse BB opening GL (row stays Posted so it can be re-activated
     * after correcting dates/terms). Use BB list Void to reverse GL if needed.
     *
     * @return array{success:bool,message:string,fiscal_year_id?:int}
     */
    function deactivate_loan_beginning_balance_activation($LID, $reason = '') {
        $pin = current_user()->PIN;
        $LID = trim((string) $LID);
        $reason = trim((string) $reason);
        if ($reason === '') {
            $reason = 'Undo beginning balance activation';
        }

        $loan = $this->db->where('LID', $LID)->where('PIN', $pin)->get('loan_contract')->row();
        if (!$loan || empty($loan->disburse)) {
            return array('success' => false, 'message' => 'Loan not found or not disbursed.');
        }

        $release = $this->db->where('LID', $LID)->where('PIN', $pin)
            ->order_by('id', 'DESC')->limit(1)
            ->get('loan_contract_disburse')->row();
        if (!$this->is_beginning_balance_activated_loan($loan, $release)) {
            return array('success' => false, 'message' => 'This loan is not a beginning-balance activation.');
        }

        $has_voided_col = $this->db->query("SHOW COLUMNS FROM loan_contract_repayment LIKE 'is_voided'")->row();
        if ($has_voided_col) {
            $paid = $this->db->query(
                "SELECT COUNT(*) AS cnt FROM loan_contract_repayment WHERE LID = ? AND PIN = ? AND (is_voided IS NULL OR is_voided = 0)",
                array($LID, $pin)
            )->row();
        } else {
            $paid = $this->db->query(
                "SELECT COUNT(*) AS cnt FROM loan_contract_repayment WHERE LID = ? AND PIN = ?",
                array($LID, $pin)
            )->row();
        }
        if ($paid && intval($paid->cnt) > 0) {
            return array('success' => false, 'message' => 'Cannot undo activation while repayments exist. Void repayments first.');
        }

        $bb = $this->get_beginning_balance_by_loan_id($LID);
        $bb_needs_link = false;
        if (!$bb && $loan) {
            $this->db->where('PIN', $pin);
            $this->db->where('member_id', $loan->member_id);
            $this->db->where('loan_product_id', $loan->product_type);
            $this->db->where('posted', 1);
            $this->db->limit(1);
            $bb = $this->db->get('loan_beginning_balances')->row();
            $bb_needs_link = (bool) $bb;
        }
        $fiscal_year_id = $bb ? (int) $bb->fiscal_year_id : null;

        $this->db->trans_start();

        $this->db->where('LID', $LID)->where('PIN', $pin)->delete('loan_contract_repayment_schedule');
        if ($this->db->table_exists('loan_disbursement_gl_items')) {
            $this->db->where('LID', $LID)->where('PIN', $pin)->delete('loan_disbursement_gl_items');
        }
        $this->db->where('LID', $LID)->where('PIN', $pin)->delete('loan_contract_disburse');
        if ($this->db->table_exists('loan_contract_evaluation')) {
            $this->db->where('LID', $LID)->where('PIN', $pin)->delete('loan_contract_evaluation');
        }
        if ($this->db->table_exists('loan_contract_approve')) {
            $this->db->where('LID', $LID)->where('PIN', $pin)->delete('loan_contract_approve');
        }
        $this->db->where('LID', $LID)->where('PIN', $pin)->delete('loan_contract');

        // Keep/restore BB.loan_id so re-activate can reuse the same LID. Not-activated = loan_contract gone.
        if ($bb) {
            $bb_upd = array('updated_at' => date('Y-m-d H:i:s'));
            if ($bb_needs_link || empty($bb->loan_id)) {
                $bb_upd['loan_id'] = $LID;
            }
            $this->db->where('id', (int) $bb->id)->where('PIN', $pin)->update('loan_beginning_balances', $bb_upd);
        }

        $this->db->trans_complete();
        if ($this->db->trans_status() === FALSE) {
            return array('success' => false, 'message' => 'Failed to undo beginning balance activation.');
        }

        return array(
            'success' => true,
            'message' => lang('loan_beginning_balance_deactivate_success'),
            'fiscal_year_id' => $fiscal_year_id,
            'bb_id' => $bb ? (int) $bb->id : null,
        );
    }

    /**
     * Void a loan repayment receipt: reverse GL for each repayment row and reopen schedule(s).
     */
    function void_loan_repayment_receipt($receipt, $reason = '', $options = array()) {
        $pin = current_user()->PIN;
        $receipt = trim((string) $receipt);
        $reason = trim((string) $reason);
        if (!is_array($options)) {
            $options = array();
        }
        $reverse_gl = !array_key_exists('reverse_gl', $options) || !empty($options['reverse_gl']);
        $from_cash_receipt_void = !empty($options['from_cash_receipt_void']);
        if ($receipt === '') {
            return array('success' => false, 'message' => 'Invalid receipt.');
        }

        $this->load->model('cash_receipt_model');
        $linked_cr = $this->cash_receipt_model->get_cash_receipt_by_loan_repayment_receipt($receipt);
        if ($linked_cr && !$from_cash_receipt_void) {
            return array(
                'success' => false,
                'message' => 'This repayment was posted from Cash Receipt. Void it from Journal Entry Review so the cash voucher and loan schedule reverse together.',
            );
        }

        // Ensure void column
        if (!$this->db->query("SHOW COLUMNS FROM loan_contract_repayment LIKE 'is_voided'")->row()) {
            $this->db->query("ALTER TABLE loan_contract_repayment ADD COLUMN is_voided TINYINT(1) NOT NULL DEFAULT 0");
        }
        if (!$this->db->query("SHOW COLUMNS FROM loan_repayment_receipt LIKE 'is_voided'")->row()) {
            $this->db->query("ALTER TABLE loan_repayment_receipt ADD COLUMN is_voided TINYINT(1) NOT NULL DEFAULT 0");
        }

        $rcpt = $this->db->where('receipt', $receipt)->get('loan_repayment_receipt')->row();
        if ($rcpt && !empty($rcpt->is_voided)) {
            if ($from_cash_receipt_void) {
                return array('success' => true, 'message' => 'This repayment receipt is already voided.', 'LID' => isset($rcpt->LID) ? $rcpt->LID : null);
            }
            return array('success' => false, 'message' => 'This repayment receipt is already voided.');
        }

        $rows = $this->db->where('receipt', $receipt)->where('(is_voided IS NULL OR is_voided = 0)', null, false)->get('loan_contract_repayment')->result();
        if (empty($rows)) {
            // legacy rows without is_voided filter
            $rows = $this->db->where('receipt', $receipt)->get('loan_contract_repayment')->result();
        }
        if (empty($rows)) {
            return array('success' => false, 'message' => 'No repayment lines found for this receipt.');
        }

        $this->load->model('finance_model');
        $this->db->trans_start();
        $LID = null;
        foreach ($rows as $row) {
            if (!empty($row->is_voided)) {
                continue;
            }
            $LID = $row->LID;
            if ($reverse_gl) {
                $gl_ref = $this->resolve_repayment_gl_reference_id($row);
                $gl = $this->finance_model->void_gl_lines_with_reversal(
                    'loan_contract_repayment',
                    $gl_ref,
                    $reason !== '' ? $reason : ('Void repayment ' . $receipt)
                );
                if (empty($gl['success']) && (string) $gl_ref !== (string) $row->id) {
                    // Retry with repayment row id in case some installs stored it correctly.
                    $gl = $this->finance_model->void_gl_lines_with_reversal(
                        'loan_contract_repayment',
                        $row->id,
                        $reason !== '' ? $reason : ('Void repayment ' . $receipt)
                    );
                }
                if (empty($gl['success'])) {
                    $no_lines = !empty($gl['message']) && stripos($gl['message'], 'No GL lines found') !== false;
                    if (!$no_lines) {
                        $this->db->_trans_status = FALSE;
                        $this->db->trans_complete();
                        return array('success' => false, 'message' => !empty($gl['message']) ? $gl['message'] : ('GL reverse failed for repayment #' . $row->id));
                    }
                }
            }
            $this->db->where('id', $row->id)->update('loan_contract_repayment', array('is_voided' => 1));
            // Reopen matching schedule installment
            if (!empty($row->installment)) {
                $this->db->where('LID', $row->LID);
                $this->db->where('installment_number', $row->installment);
                $this->db->where_in('status', array(1, 2));
                $this->db->update('loan_contract_repayment_schedule', array('status' => 0));
            }
        }
        if ($LID) {
            // Reopen any status=2 leftovers if no active (non-void) repayments remain after this void for later installments
            $active = $this->db->query(
                "SELECT COUNT(*) AS cnt FROM loan_contract_repayment WHERE LID = ? AND (is_voided IS NULL OR is_voided = 0)",
                array($LID)
            )->row();
            if ($active && intval($active->cnt) === 0) {
                $this->db->where('LID', $LID)->where('status', 2)->update('loan_contract_repayment_schedule', array('status' => 0));
            }
            // The carry (amount on account) belonged to the voided receipt; restore the
            // leftover of the latest repayment still active, or 0 when none remain, so a
            // re-posted payment does not count the voided leftover twice.
            $carry_row = $this->db->query(
                "SELECT iliyobaki FROM loan_contract_repayment WHERE LID = ? AND PIN = ? AND (is_voided IS NULL OR is_voided = 0) ORDER BY id DESC LIMIT 1",
                array($LID, $pin)
            )->row();
            $this->add_remain_balance($LID, $carry_row ? round(max(0, (float) $carry_row->iliyobaki), 2) : 0);
            // If loan was marked completed (5), reopen to released (4)
            $loan = $this->db->where('LID', $LID)->get('loan_contract')->row();
            if ($loan && isset($loan->status) && intval($loan->status) === 5) {
                $this->db->where('LID', $LID)->update('loan_contract', array('status' => 4));
            }
        }
        // Repayment waivers are logged with ref_lid = receipt; voiding the
        // receipt must reverse them or they linger as approved-but-unbacked.
        if ($LID) {
            $this->reverse_loan_waivers($LID, $receipt, 'Repayment voided');
            // A fixed Beginning Balance loan's schedule rows only mark it as open
            // (the Loan Repayment list joins on status 0), so reopen them whenever
            // a balance is owed again.
            if ($this->is_bb_fixed_loan($LID)) {
                $bb_balance = $this->get_bb_loan_balance($LID);
                if ($bb_balance && $bb_balance['total'] > 0.009) {
                    $this->db->where('LID', $LID)->where('PIN', $pin)->where('status', 2)
                        ->update('loan_contract_repayment_schedule', array('status' => 0));
                }
            }
        }
        $this->db->where('receipt', $receipt)->update('loan_repayment_receipt', array('is_voided' => 1, 'affect_loan' => 0));
        $this->db->trans_complete();
        if ($this->db->trans_status() === FALSE) {
            return array('success' => false, 'message' => 'Void failed.');
        }
        return array('success' => true, 'message' => 'Loan repayment voided with reversing GL entry.', 'LID' => $LID);
    }

    /**
     * Void loan disbursement GL (by LID) when no repayments exist.
     * Also reverses Savings/Share sub-ledgers created by loan disbursement deductions
     * (without a second GL post — loan GL reversal already covers 21110/30130).
     * Old-style posts only (loan_contract / "Loan Disbursed"). New-flow paid/draft
     * releases linked to Cash Disbursement are blocked.
     */
    function void_loan_disbursement($LID, $reason = '') {
        $pin = current_user()->PIN;
        $LID = trim((string) $LID);
        $reason = trim((string) $reason);
        if ($reason === '') {
            $reason = 'Void loan disbursement';
        }
        $loan = $this->db->where('LID', $LID)->where('PIN', $pin)->get('loan_contract')->row();
        if (!$loan || empty($loan->disburse)) {
            return array('success' => false, 'message' => 'Loan not found or not disbursed.');
        }

        $this->ensure_release_workflow_columns();
        $release = $this->db->where('LID', $LID)->where('PIN', $pin)
            ->order_by('id', 'DESC')->limit(1)
            ->get('loan_contract_disburse')->row();
        if ($release && isset($release->release_status)
            && in_array($release->release_status, array('draft', 'paid'), true)) {
            return array(
                'success' => false,
                'message' => 'This loan was paid through Cash Disbursement / Journal Entry Review. Automatic void is not available; create a manual reversing journal instead.',
            );
        }

        $has_voided_col = $this->db->query("SHOW COLUMNS FROM loan_contract_repayment LIKE 'is_voided'")->row();
        if ($has_voided_col) {
            $paid = $this->db->query(
                "SELECT COUNT(*) AS cnt FROM loan_contract_repayment WHERE LID = ? AND PIN = ? AND (is_voided IS NULL OR is_voided = 0)",
                array($LID, $pin)
            )->row();
        } else {
            $paid = $this->db->query(
                "SELECT COUNT(*) AS cnt FROM loan_contract_repayment WHERE LID = ? AND PIN = ?",
                array($LID, $pin)
            )->row();
        }
        if ($paid && intval($paid->cnt) > 0) {
            return array('success' => false, 'message' => 'Cannot void disbursement while repayments exist. Void repayments first.');
        }

        // Beginning-balance activate posts no cash "Loan Disbursed" GL — undo activation instead.
        if ($this->is_beginning_balance_activated_loan($loan, $release)) {
            return $this->deactivate_loan_beginning_balance_activation($LID, $reason);
        }

        $this->load->model('finance_model');
        $this->load->model('share_model');
        $this->load->model('contribution_model');
        $this->db->trans_start();

        $savings_rev = $this->_reverse_disbursement_savings_subledgers($LID, $reason);
        if (empty($savings_rev['success'])) {
            $this->db->trans_rollback();
            return $savings_rev;
        }

        $share_rev = $this->_reverse_disbursement_share_subledgers($LID, $reason);
        if (empty($share_rev['success'])) {
            $this->db->trans_rollback();
            return $share_rev;
        }

        // CBU (members_contribution / contribution_transaction) deductions of the release.
        $cbu_rev = $this->_reverse_disbursement_cbu_subledgers($LID, $reason);
        if (empty($cbu_rev['success'])) {
            $this->db->trans_rollback();
            return $cbu_rev;
        }

        // Disbursement GL often keyed by LID without refferenceID — filter by LID + description
        $gl = $this->finance_model->void_gl_lines_with_reversal('loan_contract', $LID, $reason, array(
            'LID' => $LID,
            'description' => 'Loan Disbursed',
            'ignore_refferenceID' => 1,
        ));
        if (empty($gl['success'])) {
            // Try with refferenceID = LID if that was stored
            $gl = $this->finance_model->void_gl_lines_with_reversal('loan_contract', $LID, $reason);
        }
        if (empty($gl['success'])) {
            $this->db->trans_rollback();
            return array('success' => false, 'message' => !empty($gl['message']) ? $gl['message'] : 'No disbursement GL found to reverse.');
        }

        $this->db->where('LID', $LID)->where('PIN', $pin)->delete('loan_contract_repayment_schedule');
        if ($this->db->table_exists('loan_disbursement_gl_items')) {
            $this->db->where('LID', $LID)->where('PIN', $pin)->delete('loan_disbursement_gl_items');
        }
        $this->db->where('LID', $LID)->where('PIN', $pin)->delete('loan_contract_disburse');
        $upd = array('disburse' => 0);
        if ($this->db->query("SHOW COLUMNS FROM loan_contract LIKE 'offset_loans'")->row()) {
            $upd['offset_loans'] = null;
        }
        $this->db->where('LID', $LID)->where('PIN', $pin)->update('loan_contract', $upd);

        $this->db->trans_complete();
        if ($this->db->trans_status() === FALSE) {
            return array('success' => false, 'message' => 'Void failed.');
        }

        $extra = array();
        if (!empty($savings_rev['count'])) {
            $extra[] = $savings_rev['count'] . ' savings';
        }
        if (!empty($share_rev['count'])) {
            $extra[] = $share_rev['count'] . ' share';
        }
        if (!empty($cbu_rev['count'])) {
            $extra[] = $cbu_rev['count'] . ' CBU';
        }
        $msg = 'Loan disbursement voided with reversing GL entry.';
        if (!empty($extra)) {
            $msg .= ' Also reversed ' . implode(' and ', $extra) . ' deduction sub-ledger(s).';
        }
        $msg .= ' Loan is ready for Loan Release → Cash Disbursement.';
        return array('success' => true, 'message' => $msg);
    }

    /**
     * Reverse savings CR/DR posted from loan disbursement / restructure lines (no second GL).
     */
    function _reverse_disbursement_savings_subledgers($LID, $reason = '', $match_sql = null) {
        $pin = current_user()->PIN;
        $this->load->model('finance_model');
        $this->load->helper('sl_comment');
        // $match_sql: optional comment condition (Cash Disbursement reversal); default is the loan.
        $rows = $this->db->where('PIN', $pin)
            ->where($match_sql !== null ? $match_sql : sl_comment_loan_match_sql($this->db, $LID), NULL, FALSE)
            ->where('system_comment', 'LOAN DISBURSEMENT DEDUCTION')
            ->where_in('trans_type', array('CR', 'DR'))
            ->order_by('id', 'ASC')
            ->get('savings_transaction')
            ->result();
        $count = 0;
        foreach ($rows as $trans) {
            if ($this->finance_model->is_savings_transaction_voided($trans->receipt)) {
                continue;
            }
            $acct = $this->finance_model->saving_account_balance($trans->account);
            if (!$acct) {
                return array(
                    'success' => false,
                    'message' => 'Savings account for disbursement savings line not found (receipt ' . $trans->receipt . ').',
                );
            }
            $trans_type = strtoupper(trim((string) $trans->trans_type));
            $amount = floatval($trans->amount);
            // CR deduction → reverse with DR; DR application → reverse with CR.
            if ($trans_type === 'CR') {
                if (floatval($acct->balance) + 0.009 < $amount) {
                    return array(
                        'success' => false,
                        'message' => 'Cannot reverse Savings deduction: account balance is less than the disbursement credit of '
                            . number_format($amount, 2) . '. Adjust savings first.',
                    );
                }
                $void_receipt = $this->finance_model->debit(
                    $trans->account,
                    $amount,
                    !empty($trans->paymethod) ? $trans->paymethod : 'Cash',
                    'VOID-' . $trans->receipt . ' - ' . $reason,
                    isset($trans->cheque_num) ? $trans->cheque_num : '',
                    isset($trans->customer_name) ? $trans->customer_name : '',
                    'LOAN DISBURSEMENT VOID',
                    $trans->PID,
                    date('Y-m-d'),
                    $LID
                );
            } else {
                $void_receipt = $this->finance_model->credit(
                    $trans->account,
                    $amount,
                    !empty($trans->paymethod) ? $trans->paymethod : 'Cash',
                    'VOID-' . $trans->receipt . ' - ' . $reason,
                    isset($trans->cheque_num) ? $trans->cheque_num : '',
                    isset($trans->customer_name) ? $trans->customer_name : '',
                    $trans->PID,
                    'LOAN DISBURSEMENT VOID',
                    0,
                    date('Y-m-d'),
                    $LID
                );
            }
            if (!$void_receipt) {
                return array(
                    'success' => false,
                    'message' => 'Failed to reverse savings receipt ' . $trans->receipt . '.',
                );
            }
            $count++;
        }
        return array('success' => true, 'count' => $count);
    }

    /**
     * Reverse share buys posted as loan disbursement deductions.
     */
    function _reverse_disbursement_share_subledgers($LID, $reason = '', $match_sql = null, $trans_types = array('CR')) {
        $pin = current_user()->PIN;
        $this->load->model('share_model');
        $this->load->helper('sl_comment');
        // $match_sql / $trans_types: Cash Disbursement reversal also covers refund (DR) lines.
        $rows = $this->db->where('PIN', $pin)
            ->where($match_sql !== null ? $match_sql : sl_comment_loan_match_sql($this->db, $LID), NULL, FALSE)
            ->where_in('trans_type', $trans_types)
            ->order_by('id', 'DESC')
            ->get('share_transaction')
            ->result();
        $count = 0;
        foreach ($rows as $trans) {
            if (method_exists($this->share_model, 'is_share_transaction_voided')
                && $this->share_model->is_share_transaction_voided($trans->receipt)) {
                continue;
            }
            if (method_exists($this->share_model, 'is_void_entry')
                && $this->share_model->is_void_entry($trans)) {
                continue;
            }
            $result = $this->share_model->void_share_transaction($trans->receipt, $reason);
            if (empty($result['success'])) {
                return array(
                    'success' => false,
                    'message' => !empty($result['message'])
                        ? ('Share deduction reverse failed: ' . $result['message'])
                        : ('Failed to reverse share receipt ' . $trans->receipt),
                );
            }
            $count++;
        }
        return array('success' => true, 'count' => $count);
    }

    /**
     * Reverse the CBU (Capital Build Up) entries a loan release posted, by adding
     * an opposite contribution_transaction row and adjusting members_contribution
     * (no second GL: the GL side is reversed by the caller's void_gl_lines_with_reversal).
     *
     * - Finds the release rows with sl_comment_loan_match_sql(), so both the legacy
     *   "Loan Disbursement LNxxx" and the new "Loan Release LNxxx (...) . LD-.. . CD-.." match.
     * - Does NOT filter by PID/PIN of members_contribution (legacy rows can carry PIN = 0).
     * - Idempotent: a row already carrying a "... VOID-<receipt>" reversal is skipped.
     * - Must run inside the caller's DB transaction.
     *
     * @return array{success:bool,count?:int,message?:string}
     */
    function _reverse_disbursement_cbu_subledgers($LID, $reason = '', $match_sql = null) {
        $pin = current_user()->PIN;
        $this->load->model('contribution_model');
        $this->load->helper('sl_comment');
        $rows = $this->db->where('PIN', $pin)
            ->where($match_sql !== null ? $match_sql : sl_comment_loan_match_sql($this->db, $LID), NULL, FALSE)
            ->where_in('trans_type', array('CR', 'DR'))
            ->order_by('id', 'DESC')
            ->get('contribution_transaction')
            ->result();
        if (empty($rows)) {
            return array('success' => true, 'count' => 0);
        }
        $details = (trim((string) $LID) !== '') ? sl_comment_loan_details(array($LID)) : array();
        $d = isset($details[$LID]) ? $details[$LID] : array();
        $count = 0;
        foreach ($rows as $trans) {
            $stored = trim((string) $trans->comment);
            if (stripos($stored, 'void') === 0) {
                continue; // a reversing row, never reverse it again
            }
            $already = $this->db->where('PIN', $pin)
                ->where(sl_comment_void_match_sql($this->db, $trans->receipt), NULL, FALSE)
                ->count_all_results('contribution_transaction');
            if ($already > 0) {
                continue;
            }
            $amount = round(floatval($trans->amount), 2);
            if ($amount <= 0) {
                continue;
            }
            $reverse = sl_comment_reverse_type($trans->trans_type);
            $void_comment = sl_comment_void_loan_release($stored, $LID, $d, $trans->receipt);
            $paymethod = !empty($trans->paymethod) ? $trans->paymethod : 'CASH DISBURSEMENT';
            $now = date('Y-m-d H:i:s');
            if ($reverse === 'DR') {
                // The release credited CBU: take it back, but never below zero.
                $bal = $this->contribution_model->contribution_balance($trans->PID, $trans->member_id);
                $balance = $bal ? floatval($bal->balance) : 0;
                if ($balance + 0.009 < $amount) {
                    return array(
                        'success' => false,
                        'message' => 'Cannot reverse CBU deduction: the member CBU balance (' . number_format($balance, 2)
                            . ') is less than the loan release credit of ' . number_format($amount, 2)
                            . ' (receipt ' . $trans->receipt . '). Adjust CBU first.',
                    );
                }
                $void_receipt = $this->contribution_model->debit(
                    $trans->PID, $trans->member_id, $paymethod, $amount, $void_comment, '', $now, 'LOAN DISBURSEMENT VOID'
                );
            } else {
                // The release debited CBU (offset / refund line): give it back.
                $void_receipt = $this->contribution_model->credit(
                    $trans->PID, $trans->member_id, $paymethod, $amount, $void_comment, '', '', 0, $now, 'LOAN DISBURSEMENT VOID'
                );
            }
            if (!$void_receipt) {
                return array(
                    'success' => false,
                    'message' => 'Failed to reverse CBU receipt ' . $trans->receipt . '.',
                );
            }
            $count++;
        }
        return array('success' => true, 'count' => $count);
    }

    /**
     * Reverse the member sub-ledger rows (Savings, Share, CBU) a Cash Disbursement posted,
     * for the Cash Disbursement delete / edit paths. No GL here: those paths only run for a
     * disbursement that is NOT posted to the GL, so any SL row still carrying its number is
     * an orphan (e.g. left by an older, partly failed posting) and would double-post if the
     * disbursement were reposted.
     *
     * Matches by CD number, delimited so CD-14 never matches CD-149:
     *   "Cash Disbursement CD-xxxx . <text>" and "Loan Release LNx (..) . LD-.. . CD-xxxx".
     * The legacy "Loan Disbursement LNxxx" comment has no CD number; it is only reversed
     * when this disbursement is the loan's one and only release.
     *
     * Idempotent (reversed rows are skipped), keeps the balance guards of the individual
     * reversals, and must run inside the caller's DB transaction (the caller rolls back on
     * failure). A release that is already 'paid' is refused: the loan is disbursed, so the
     * loan void (not a sub-ledger-only reversal) has to be used.
     *
     * @return array{success:bool,savings?:int,share?:int,cbu?:int,message?:string}
     */
    function reverse_cash_disbursement_subledgers($cash_disbursement_id, $reason = '') {
        $pin = current_user()->PIN;
        $cash_disbursement_id = (int) $cash_disbursement_id;
        $reason = trim((string) $reason);
        if ($reason === '') {
            $reason = 'Cash disbursement removed';
        }
        $empty = array('success' => true, 'savings' => 0, 'share' => 0, 'cbu' => 0);
        $this->load->model('cash_disbursement_model');
        $this->load->helper('sl_comment');
        $cd = $this->cash_disbursement_model->get_cash_disbursement($cash_disbursement_id);
        if (!$cd) {
            return $empty;
        }
        $cd_no = trim((string) (isset($cd->disburse_no) ? $cd->disburse_no : ''));
        if ($cd_no === '') {
            return $empty;
        }
        $lid = trim((string) (isset($cd->loan_release_lid) ? $cd->loan_release_lid : ''));
        $match = sl_comment_cd_match_sql($this->db, $cd_no);

        if ($lid !== '' && $this->db->field_exists('cash_disbursement_id', 'loan_contract_disburse')) {
            $release = $this->db->where('PIN', $pin)
                ->where('cash_disbursement_id', $cash_disbursement_id)
                ->order_by('id', 'DESC')
                ->limit(1)
                ->get('loan_contract_disburse')
                ->row();
            if ($release) {
                if (isset($release->release_status) && $release->release_status === 'paid') {
                    return array(
                        'success' => false,
                        'message' => 'The loan release for ' . $cd_no . ' is already paid. Void the loan release first; its sub-ledger entries cannot be reversed on their own.',
                    );
                }
                $releases = $this->db->where('PIN', $pin)->where('LID', $lid)->count_all_results('loan_contract_disburse');
                if ($releases <= 1) {
                    $match = '(' . $match . ' OR ' . sl_comment_loan_legacy_match_sql($this->db, $lid) . ')';
                }
            }
        }
        $ref = $lid !== '' ? $lid : $cd_no;

        $savings = $this->_reverse_disbursement_savings_subledgers($ref, $reason, $match);
        if (empty($savings['success'])) {
            return $savings;
        }
        $share = $this->_reverse_disbursement_share_subledgers($ref, $reason, $match, array('CR', 'DR'));
        if (empty($share['success'])) {
            return $share;
        }
        $cbu = $this->_reverse_disbursement_cbu_subledgers($lid, $reason, $match);
        if (empty($cbu['success'])) {
            return $cbu;
        }
        return array(
            'success' => true,
            'savings' => (int) (isset($savings['count']) ? $savings['count'] : 0),
            'share' => (int) (isset($share['count']) ? $share['count'] : 0),
            'cbu' => (int) (isset($cbu['count']) ? $cbu['count'] : 0),
        );
    }

    /**
     * Void loan processing fee GL.
     */
    function void_loan_processing_fee($fee_id, $reason = '') {
        $pin = current_user()->PIN;
        $fee_id = (int) $fee_id;
        $fee = $this->db->where('id', $fee_id)->where('PIN', $pin)->get('loanprocessing_fee')->row();
        if (!$fee) {
            return array('success' => false, 'message' => 'Processing fee not found.');
        }
        if (!$this->db->query("SHOW COLUMNS FROM loanprocessing_fee LIKE 'is_voided'")->row()) {
            $this->db->query("ALTER TABLE loanprocessing_fee ADD COLUMN is_voided TINYINT(1) NOT NULL DEFAULT 0");
        }
        if (!empty($fee->is_voided)) {
            return array('success' => false, 'message' => 'Processing fee already voided.');
        }
        $this->load->model('finance_model');
        $this->db->trans_start();
        $gl = $this->finance_model->void_gl_lines_with_reversal('loanprocessing_fee', $fee_id, $reason !== '' ? $reason : 'Void loan processing fee');
        if (empty($gl['success'])) {
            $this->db->trans_complete();
            return array('success' => false, 'message' => !empty($gl['message']) ? $gl['message'] : 'GL reverse failed.');
        }
        $this->db->where('id', $fee_id)->update('loanprocessing_fee', array('is_voided' => 1));
        $this->db->trans_complete();
        return array('success' => true, 'message' => 'Loan processing fee voided with reversing GL entry.');
    }

    function check_loan_beginning_balance_exists($fiscal_year_id, $member_id, $loan_product_id) {
        $pin = current_user()->PIN;
        $this->db->where('PIN', $pin);
        $this->db->where('fiscal_year_id', $fiscal_year_id);
        $this->db->where('member_id', $member_id);
        $this->db->where('loan_product_id', $loan_product_id);
        $result = $this->db->get('loan_beginning_balances');
        return $result->num_rows() > 0;
    }

}
