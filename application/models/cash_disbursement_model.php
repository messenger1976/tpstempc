<?php

/**
 * Cash Disbursement Model
 * Handles database operations for cash disbursement module
 */
class Cash_disbursement_model extends CI_Model {

    /** Reason the last delete/update returned false (shown to the user), '' when none. */
    public $last_error = '';

    function __construct() {
        parent::__construct();
    }

    function ensure_loan_release_columns() {
        if ($this->db->table_exists('cash_disbursements')) {
            $columns = array(
                'loan_release_lid' => "VARCHAR(50) NULL DEFAULT NULL",
                'paid_to_type' => "VARCHAR(32) NULL DEFAULT NULL",
            );
            foreach ($columns as $col => $definition) {
                if (!$this->db->query("SHOW COLUMNS FROM cash_disbursements LIKE '" . $this->db->escape_str($col) . "'")->row()) {
                    $this->db->query("ALTER TABLE cash_disbursements ADD COLUMN `$col` $definition");
                }
            }
        }
    }

    /**
     * Member subsidiary-ledger links on cash disbursement lines and the journal
     * rows copied from them. Also stores the payee member on the header.
     */
    function ensure_sl_link_columns() {
        static $done = false;
        if ($done) {
            return true;
        }
        $item_columns = array(
            'savings_account' => "VARCHAR(50) NULL DEFAULT NULL",
            'link_type' => "VARCHAR(20) NULL DEFAULT NULL",
            'member_pid' => "VARCHAR(50) NULL DEFAULT NULL",
            'member_id' => "VARCHAR(50) NULL DEFAULT NULL",
        );
        foreach (array('cash_disbursement_items', 'journal_entry_items') as $table) {
            if (!$this->db->table_exists($table)) {
                continue;
            }
            foreach ($item_columns as $col => $definition) {
                if (!$this->db->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $this->db->escape_str($col) . "'")->row()) {
                    $this->db->query("ALTER TABLE `" . $table . "` ADD COLUMN `$col` $definition");
                }
            }
        }
        if ($this->db->table_exists('cash_disbursements')) {
            foreach (array('member_pid', 'member_id') as $col) {
                if (!$this->db->query("SHOW COLUMNS FROM cash_disbursements LIKE '" . $this->db->escape_str($col) . "'")->row()) {
                    $this->db->query("ALTER TABLE cash_disbursements ADD COLUMN `$col` VARCHAR(50) NULL DEFAULT NULL");
                }
            }
        }
        $done = true;
        return true;
    }

    /**
     * Get all cash disbursements
     */
    function get_cash_disbursements($id = null, $disburse_no = null, $date_from = null, $date_to = null) {
        $this->db->where('PIN', current_user()->PIN);
        
        if (!is_null($id)) {
            $this->db->where('id', $id);
        }
        
        if (!is_null($disburse_no)) {
            $this->db->where('disburse_no', $disburse_no);
        }
        
        if (!empty($date_from)) {
            $this->db->where('disburse_date >=', $date_from);
        }
        
        if (!empty($date_to)) {
            $this->db->where('disburse_date <=', $date_to);
        }
        
        $this->db->order_by('disburse_date', 'DESC');
        $this->db->order_by('id', 'DESC');
        
        return $this->db->get('cash_disbursements');
    }

    /**
     * Get single cash disbursement
     */
    function get_cash_disbursement($id) {
        $this->ensure_loan_release_columns();
        $this->db->where('PIN', current_user()->PIN);
        $this->db->where('id', $id);
        
        return $this->db->get('cash_disbursements')->row();
    }

    /**
     * Get disbursement items/line items (with debit/credit like journal entry)
     */
    function get_disburse_items($disburse_id) {
        $this->ensure_sl_link_columns();
        $pin = current_user()->PIN;
        $has_debit = $this->db->query("SHOW COLUMNS FROM cash_disbursement_items LIKE 'debit'")->row();
        $has_credit = $this->db->query("SHOW COLUMNS FROM cash_disbursement_items LIKE 'credit'")->row();
        if ($has_debit && $has_credit) {
            $sql = "SELECT cdi.*, COALESCE(cdi.debit, cdi.amount) as debit, COALESCE(cdi.credit, 0) as credit
                    FROM cash_disbursement_items cdi
                    WHERE cdi.disbursement_id = ?
                    ORDER BY cdi.id ASC";
        } else {
            $sql = "SELECT cdi.*, COALESCE(cdi.amount, 0) as debit, 0 as credit
                    FROM cash_disbursement_items cdi
                    WHERE cdi.disbursement_id = ?
                    ORDER BY cdi.id ASC";
        }
        $items = $this->db->query($sql, array($disburse_id))->result();
        foreach ($items as $item) {
            $row = $this->db->query(
                'SELECT name FROM account_chart WHERE account = ? AND PIN = ? LIMIT 1',
                array($item->account, $pin)
            )->row();
            $item->account_name = $row ? $row->name : 'Unknown Account';
        }
        return $items;
    }

    /**
     * Get line items for edit form. For legacy disbursements (debits-only), prepends Cash/Bank credit to balance.
     */
    function get_line_items_for_edit($disburse_id) {
        $disburse = $this->get_cash_disbursement($disburse_id);
        if (!$disburse) {
            return array();
        }
        $line_items = $this->get_disburse_items($disburse_id);
        $total_debit = 0;
        $total_credit = 0;
        foreach ($line_items as $item) {
            $total_debit += isset($item->debit) ? floatval($item->debit) : (isset($item->amount) ? floatval($item->amount) : 0);
            $total_credit += isset($item->credit) ? floatval($item->credit) : 0;
        }
        // Legacy disbursements: add Cash/Bank credit to balance when debits exceed credits
        if ($total_debit > $total_credit && abs($total_debit - $total_credit) > 0.001) {
            $cash_account = $this->get_cash_account($disburse->payment_method);
            if ($cash_account) {
                $acct_row = $this->db->query('SELECT name FROM account_chart WHERE account = ? AND PIN = ? LIMIT 1', array($cash_account, current_user()->PIN))->row();
                $credit_amount = $total_debit - $total_credit;
                $cash_line = (object) array(
                    'account' => $cash_account,
                    'account_name' => $acct_row ? $acct_row->name : $cash_account,
                    'description' => 'Disbursement to: ' . (isset($disburse->paid_to) ? $disburse->paid_to : ''),
                    'debit' => 0,
                    'credit' => $credit_amount,
                    'amount' => $credit_amount
                );
                array_unshift($line_items, $cash_line);
            }
        }
        return $line_items;
    }

    /**
     * Create new cash disbursement
     */
    function create_cash_disbursement($disburse_data, $line_items) {
        $this->ensure_loan_release_columns();
        $this->ensure_sl_link_columns();
        // Start transaction
        $this->db->trans_start();
        
        // Insert disbursement header
        $this->db->insert('cash_disbursements', $disburse_data);
        if ($this->db->affected_rows() != 1) {
            $this->db->trans_complete();
            return false;
        }
        // Get actual insert ID by querying the last inserted record for this PIN
        // (Workaround for persistent connection stale insert_id issue - same as cash_receipt_model)
        $disburse = $this->db->where('PIN', current_user()->PIN)
                             ->order_by('id', 'DESC')
                             ->limit(1)
                             ->get('cash_disbursements')
                             ->row();
        if (!$disburse) {
            $this->db->trans_complete();
            return false;
        }
        $disburse_id = $disburse->id;
        
        // Insert disbursement items (with debit/credit)
        if ($disburse_id && !empty($line_items)) {
            foreach ($line_items as $item) {
                $row = array(
                    'disbursement_id' => $disburse_id,
                    'account' => $item['account'],
                    'description' => isset($item['description']) ? $item['description'] : '',
                    'amount' => isset($item['amount']) ? $item['amount'] : (isset($item['debit']) ? $item['debit'] : 0) + (isset($item['credit']) ? $item['credit'] : 0),
                    'PIN' => current_user()->PIN
                );
                if (isset($item['debit'])) $row['debit'] = $item['debit'];
                if (isset($item['credit'])) $row['credit'] = $item['credit'];
                $this->_copy_sl_link_columns($row, $item, 'cash_disbursement_items');
                $this->db->insert('cash_disbursement_items', $row);
            }
        }

        if (!empty($disburse_data['loan_release_lid'])) {
            $this->load->model('loan_model');
            $this->loan_model->link_pending_release_to_cash_disbursement($disburse_data['loan_release_lid'], $disburse_id);
        }
        
        // Create journal entry only when not cancelled (cancelled disbursements are document references only, no GL)
        if (empty($disburse_data['cancelled'])) {
            $this->create_journal_entry($disburse_id, $disburse_data, $line_items);
        }
        
        // Complete transaction
        $this->db->trans_complete();
        
        if ($this->db->trans_status() === FALSE) {
            return false;
        }
        
        return $disburse_id;
    }

    /**
     * Update existing cash disbursement (header, line items, and journal entry).
     * Changing payment method or line items replaces the accounting entry with a new one.
     */
    function update_cash_disbursement($id, $disburse_data, $line_items) {
        $id = (int) $id;
        $pin = current_user()->PIN;
        $this->ensure_loan_release_columns();
        $this->ensure_sl_link_columns();
        if ($id <= 0) {
            return false;
        }

        $this->last_error = '';
        // Schema ensure runs BEFORE the transaction (ALTER TABLE would implicitly commit it).
        $this->load->model('loan_model');
        $this->loan_model->ensure_release_workflow_columns();

        // Start transaction
        $this->db->trans_start();

        // This edit replaces the accounting entry and is only allowed while the disbursement is
        // not posted. Reverse any Savings / Share / CBU rows still carrying its number first
        // (while the header still has its current disburse_no), otherwise a later repost would
        // post them a second time.
        $sl_rev = $this->loan_model->reverse_cash_disbursement_subledgers($id, 'Cash disbursement edited');
        if (empty($sl_rev['success'])) {
            $this->last_error = !empty($sl_rev['message']) ? $sl_rev['message'] : 'Failed to reverse the member sub-ledger entries.';
            $this->db->_trans_status = FALSE;
            $this->db->trans_complete();
            return false;
        }

        // Remove old journal entry FIRST (while header still has current disburse_no so description lookup works)
        $this->_delete_journal_entries_for_disbursement($id);

        // Update payment_method in its own query so it always saves (avoids being skipped or lost in combined UPDATE)
        $payment_val = isset($disburse_data['payment_method']) ? trim((string) $disburse_data['payment_method']) : '';
        if ($payment_val !== '') {
            $this->db->query(
                'UPDATE cash_disbursements SET payment_method = ?, updated_at = ? WHERE id = ? AND PIN = ?',
                array($payment_val, isset($disburse_data['updated_at']) ? $disburse_data['updated_at'] : date('Y-m-d H:i:s'), $id, $pin)
            );
        }

        // Update remaining disbursement header fields (payment_method already done above)
        $existing = $this->get_cash_disbursement($id);
        $allowed = array('disburse_no', 'disburse_date', 'paid_to', 'paid_to_type', 'cheque_no', 'bank_name', 'description', 'total_amount', 'cancelled', 'updated_at', 'loan_release_lid', 'member_pid', 'member_id');
        $set_parts = array();
        $params = array();
        foreach ($allowed as $col) {
            if (!array_key_exists($col, $disburse_data)) {
                continue;
            }
            $val = $disburse_data[$col];
            if (is_string($val)) {
                $val = trim($val);
            }
            $set_parts[] = '`' . $col . '` = ?';
            $params[] = $val;
        }
        if (!empty($set_parts)) {
            $params[] = $id;
            $params[] = $pin;
            $this->db->query(
                'UPDATE cash_disbursements SET ' . implode(', ', $set_parts) . ' WHERE id = ? AND PIN = ?',
                $params
            );
        }

        // Delete existing line items (direct query)
        $this->db->query('DELETE FROM cash_disbursement_items WHERE disbursement_id = ?', array($id));

        // Insert new line items (with debit/credit)
        if (!empty($line_items)) {
            foreach ($line_items as $item) {
                $row = array(
                    'disbursement_id' => $id,
                    'account' => $item['account'],
                    'description' => isset($item['description']) ? $item['description'] : '',
                    'amount' => isset($item['amount']) ? $item['amount'] : (isset($item['debit']) ? $item['debit'] : 0) + (isset($item['credit']) ? $item['credit'] : 0),
                    'PIN' => $pin
                );
                if (isset($item['debit'])) $row['debit'] = $item['debit'];
                if (isset($item['credit'])) $row['credit'] = $item['credit'];
                $this->_copy_sl_link_columns($row, $item, 'cash_disbursement_items');
                $this->db->insert('cash_disbursement_items', $row);
            }
        }

        // Keep loan-release link in sync when payee type / LID changes on edit.
        $this->load->model('loan_model');
        $new_lid = array_key_exists('loan_release_lid', $disburse_data) ? $disburse_data['loan_release_lid'] : null;
        $old_lid = ($existing && !empty($existing->loan_release_lid)) ? $existing->loan_release_lid : null;
        if ($old_lid && (empty($new_lid) || (string) $new_lid !== (string) $old_lid)) {
            $this->loan_model->unlink_pending_release_cash_disbursement($id);
        }
        if (!empty($new_lid)) {
            $this->loan_model->link_pending_release_to_cash_disbursement($new_lid, $id);
        }

        // Complete transaction so disbursement + items are committed even if journal creation fails
        $this->db->trans_complete();

        if ($this->db->trans_status() === false) {
            return false;
        }

        // Create journal entry only when not cancelled (cancelled disbursements are document references only, no GL)
        if (empty($disburse_data['cancelled'])) {
            $this->create_journal_entry($id, $disburse_data, $line_items);
        }

        return true;
    }

    /**
     * Delete cash disbursement (header, line items, and linked journal entry).
     */
    function delete_cash_disbursement($id) {
        $id = (int) $id;
        $pin = current_user()->PIN;
        $this->ensure_loan_release_columns();
        if ($id <= 0) {
            return false;
        }

        $this->last_error = '';
        // Schema ensure runs BEFORE the transaction (ALTER TABLE would implicitly commit it).
        $this->load->model('loan_model');
        $this->loan_model->ensure_release_workflow_columns();

        // Start transaction
        $this->db->trans_start();

        $disburse = $this->get_cash_disbursement($id);

        // Reverse the member Savings / Share / CBU rows this disbursement posted, in this same
        // transaction (the controller only allows delete while the GL is not posted, so these
        // are orphans). Any failure rolls the whole delete back.
        if ($disburse) {
            $sl_rev = $this->loan_model->reverse_cash_disbursement_subledgers($id, 'Cash disbursement deleted');
            if (empty($sl_rev['success'])) {
                $this->last_error = !empty($sl_rev['message']) ? $sl_rev['message'] : 'Failed to reverse the member sub-ledger entries.';
                $this->db->_trans_status = FALSE;
                $this->db->trans_complete();
                return false;
            }
        }

        // Delete linked journal entry and its items first (may block FK or leave orphans)
        $this->_delete_journal_entries_for_disbursement($id);

        // Delete disbursement line items (direct query to avoid builder state)
        $this->db->query('DELETE FROM cash_disbursement_items WHERE disbursement_id = ?', array($id));

        // Delete disbursement header (direct query so builder state from earlier deletes cannot affect it)
        $this->db->query('DELETE FROM cash_disbursements WHERE id = ? AND PIN = ?', array($id, $pin));

        if ($disburse && !empty($disburse->loan_release_lid)) {
            $this->load->model('loan_model');
            $this->loan_model->unlink_pending_release_cash_disbursement($id);
        }

        // Complete transaction
        $this->db->trans_complete();

        return $this->db->trans_status();
    }

    /**
     * Delete journal entry (and its items) for a disbursement. Works whether journal_entry
     * has reference_type/reference_id or only description.
     */
    private function _delete_journal_entries_for_disbursement($disburse_id) {
        $pin = current_user()->PIN;
        $disburse_id = (int) $disburse_id;
        $entry_ids = array();

        $has_ref_type = $this->db->query("SHOW COLUMNS FROM journal_entry LIKE 'reference_type'")->row();
        $has_ref_id = $this->db->query("SHOW COLUMNS FROM journal_entry LIKE 'reference_id'")->row();
        if ($has_ref_type && $has_ref_id) {
            $rows = $this->db->query(
                'SELECT id FROM journal_entry WHERE reference_type = ? AND reference_id = ? AND PIN = ?',
                array('cash_disbursement', $disburse_id, $pin)
            )->result();
            foreach ($rows as $r) {
                $entry_ids[] = $r->id;
            }
        }
        if (empty($entry_ids)) {
            $d = $this->db->query('SELECT disburse_no FROM cash_disbursements WHERE id = ? AND PIN = ? LIMIT 1', array($disburse_id, $pin))->row();
            if ($d) {
                $like = 'Cash Disbursement: ' . $this->db->escape_like_str($d->disburse_no) . '%';
                $rows = $this->db->query(
                    'SELECT id FROM journal_entry WHERE description LIKE ? AND PIN = ?',
                    array($like, $pin)
                )->result();
                foreach ($rows as $r) {
                    $entry_ids[] = $r->id;
                }
            }
        }
        if (empty($entry_ids) && $has_ref_id) {
            $rows = $this->db->query(
                'SELECT id FROM journal_entry WHERE reference_id = ? AND PIN = ?',
                array($disburse_id, $pin)
            )->result();
            foreach ($rows as $r) {
                $entry_ids[] = $r->id;
            }
        }

        if (empty($entry_ids)) {
            return;
        }

        $this->_delete_journal_entry_rows($entry_ids, $disburse_id, $pin);
    }

    /**
     * Get the journal entry ID for a cash disbursement (if any).
     * Used to check if disbursement has been posted to GL.
     */
    function get_journal_entry_id_for_disbursement($disburse_id) {
        $this->ensure_loan_release_columns();
        $pin = current_user()->PIN;
        $disburse_id = (int) $disburse_id;
        $has_ref_type = $this->db->query("SHOW COLUMNS FROM journal_entry LIKE 'reference_type'")->row();
        $has_ref_id = $this->db->query("SHOW COLUMNS FROM journal_entry LIKE 'reference_id'")->row();
        if ($has_ref_type && $has_ref_id) {
            $row = $this->db->query(
                'SELECT id FROM journal_entry WHERE reference_type = ? AND reference_id = ? AND PIN = ? LIMIT 1',
                array('cash_disbursement', $disburse_id, $pin)
            )->row();
            if ($row) {
                return (int) $row->id;
            }
        }
        $d = $this->db->query('SELECT disburse_no FROM cash_disbursements WHERE id = ? AND PIN = ? LIMIT 1', array($disburse_id, $pin))->row();
        if ($d) {
            $like = 'Cash Disbursement: ' . $this->db->escape_like_str($d->disburse_no) . '%';
            $row = $this->db->query(
                'SELECT id FROM journal_entry WHERE description LIKE ? AND PIN = ? LIMIT 1',
                array($like, $pin)
            )->row();
            if ($row) {
                return (int) $row->id;
            }
        }
        if ($has_ref_id) {
            $row = $this->db->query(
                'SELECT id FROM journal_entry WHERE reference_id = ? AND PIN = ? LIMIT 1',
                array($disburse_id, $pin)
            )->row();
            if ($row) {
                return (int) $row->id;
            }
        }
        return null;
    }

    /**
     * Check if a cash disbursement has been posted to the general ledger.
     */
    function is_disbursement_posted_to_gl($disburse_id) {
        $journal_id = $this->get_journal_entry_id_for_disbursement($disburse_id);
        if (!$journal_id) {
            return false;
        }
        $this->load->model('finance_model');
        return $this->finance_model->is_journal_entry_posted_to_gl($journal_id);
    }

    function has_linked_loan_release($disburse_id) {
        $disburse = $this->get_cash_disbursement($disburse_id);
        return ($disburse && !empty($disburse->loan_release_lid));
    }

    /**
     * Delete journal entry rows (items and header). Used by _delete_journal_entries_for_disbursement.
     */
    private function _delete_journal_entry_rows($entry_ids, $disburse_id, $pin) {
        $has_journal_id = $this->db->query("SHOW COLUMNS FROM journal_entry_items LIKE 'journal_id'")->row();
        $has_entry_id = $this->db->query("SHOW COLUMNS FROM journal_entry_items LIKE 'entry_id'")->row();
        $link_col = $has_journal_id ? 'journal_id' : ($has_entry_id ? 'entry_id' : null);
        if ($link_col && !empty($entry_ids)) {
            $placeholders = implode(',', array_fill(0, count($entry_ids), '?'));
            $this->db->query(
                'DELETE FROM journal_entry_items WHERE ' . $link_col . ' IN (' . $placeholders . ')',
                $entry_ids
            );
        }
        $has_ref_type = $this->db->query("SHOW COLUMNS FROM journal_entry LIKE 'reference_type'")->row();
        $has_ref_id = $this->db->query("SHOW COLUMNS FROM journal_entry LIKE 'reference_id'")->row();
        if ($has_ref_type && $has_ref_id) {
            $this->db->query(
                'DELETE FROM journal_entry WHERE reference_type = ? AND reference_id = ? AND PIN = ?',
                array('cash_disbursement', $disburse_id, $pin)
            );
        } else {
            if (!empty($entry_ids)) {
                $placeholders = implode(',', array_fill(0, count($entry_ids), '?'));
                $params = array_merge($entry_ids, array($pin));
                $this->db->query(
                    'DELETE FROM journal_entry WHERE id IN (' . $placeholders . ') AND PIN = ?',
                    $params
                );
            }
        }
    }

    /**
     * Check if disbursement number already exists
     */
    function disburse_no_exists($disburse_no, $exclude_id = null) {
        $this->db->where('PIN', current_user()->PIN);
        $this->db->where('disburse_no', $disburse_no);
        
        if (!is_null($exclude_id)) {
            $this->db->where('id !=', $exclude_id);
        }
        
        $count = $this->db->count_all_results('cash_disbursements');
        
        return ($count > 0);
    }

    /**
     * Get next disbursement number
     */
    function get_next_disburse_no() {
        $this->db->where('PIN', current_user()->PIN);
        $this->db->order_by('id', 'DESC');
        $this->db->limit(1);
        
        $last_disburse = $this->db->get('cash_disbursements')->row();
        
        if ($last_disburse && !empty($last_disburse->disburse_no)) {
            // Extract number from disbursement number
            preg_match('/\d+/', $last_disburse->disburse_no, $matches);
            if (!empty($matches)) {
                $next_num = intval($matches[0]) + 1;
                return 'CD-' . str_pad($next_num, 5, '0', STR_PAD_LEFT);
            }
        }
        
        // Default first disbursement number
        return 'CD-00001';
    }

    /**
     * Create journal entry for cash disbursement (uses line items directly - each has account, debit, credit).
     */
    private function create_journal_entry($disburse_id, $disburse_data, $line_items) {
        log_message('debug', 'create_journal_entry for disbursement ID: ' . $disburse_id . ', items: ' . count($line_items));
        
        $entry_date = isset($disburse_data['disburse_date']) ? $disburse_data['disburse_date'] : date('Y-m-d');
        $journal_data = array(
            'entry_date' => $entry_date,
            'description' => 'Cash Disbursement: ' . $disburse_data['disburse_no'] . ' - ' . (isset($disburse_data['description']) ? $disburse_data['description'] : ''),
            'createdby' => current_user()->id,
            'PIN' => current_user()->PIN,
            'created_at' => date('Y-m-d H:i:s')
        );
        if ($this->db->query("SHOW COLUMNS FROM journal_entry LIKE 'reference_type'")->row()) {
            $journal_data['reference_type'] = 'cash_disbursement';
            $journal_data['reference_id'] = $disburse_id;
        }
        
        $this->db->insert('journal_entry', $journal_data);
        // Do not trust insert_id() here: activity_logs (and other inserts) can
        // pollute mysqli insert_id and orphan journal_entry_items under the wrong id.
        $journal_id = 0;
        if (!empty($journal_data['reference_type']) && isset($journal_data['reference_id'])) {
            $found = $this->db->query(
                'SELECT id FROM journal_entry WHERE reference_type = ? AND reference_id = ? AND PIN = ? ORDER BY id DESC LIMIT 1',
                array($journal_data['reference_type'], $journal_data['reference_id'], current_user()->PIN)
            )->row();
            if ($found) {
                $journal_id = (int) $found->id;
            }
        }
        if (!$journal_id) {
            $found = $this->db->query(
                'SELECT id FROM journal_entry WHERE description = ? AND PIN = ? ORDER BY id DESC LIMIT 1',
                array($journal_data['description'], current_user()->PIN)
            )->row();
            if ($found) {
                $journal_id = (int) $found->id;
            }
        }
        if (!$journal_id) {
            log_message('error', 'Failed to create journal_entry header for disbursement: ' . $disburse_id);
            return false;
        }
        
        $items_table_has_journal_id = $this->db->query("SHOW COLUMNS FROM journal_entry_items LIKE 'journal_id'")->row();
        $items_table_has_entry_id = $this->db->query("SHOW COLUMNS FROM journal_entry_items LIKE 'entry_id'")->row();
        $items_table_has_description = $this->db->query("SHOW COLUMNS FROM journal_entry_items LIKE 'description'")->row();
        $items_table_has_reference_type = $this->db->query("SHOW COLUMNS FROM journal_entry_items LIKE 'reference_type'")->row();
        $link_key = $items_table_has_journal_id ? 'journal_id' : ($items_table_has_entry_id ? 'entry_id' : 'journal_id');
        
        foreach ($line_items as $item) {
            $debit = isset($item['debit']) ? floatval($item['debit']) : 0;
            $credit = isset($item['credit']) ? floatval($item['credit']) : 0;
            if (empty($item['account']) || ($debit <= 0 && $credit <= 0)) continue;
            $line_desc = isset($item['description']) ? $item['description'] : '';
            $insert_item = array(
                $link_key => $journal_id,
                'account' => $item['account'],
                'debit' => $debit,
                'credit' => $credit,
                'PIN' => current_user()->PIN
            );
            if ($items_table_has_description) $insert_item['description'] = $line_desc;
            if ($items_table_has_reference_type) $insert_item['reference_type'] = 'cash_disbursement';
            $this->_copy_sl_link_columns($insert_item, $item, 'journal_entry_items');
            $this->db->insert('journal_entry_items', $insert_item);
        }
        
        log_message('debug', 'Journal entry created for disbursement ID: ' . $disburse_id . ', journal_id: ' . $journal_id);
        return true;
    }

    /**
     * If the journal header exists but has no line items (common when insert_id
     * was polluted by activity_logs), rebuild items from the cash disbursement.
     */
    function repair_missing_journal_entry_items($disburse_id) {
        $disburse_id = (int) $disburse_id;
        if ($disburse_id <= 0) {
            return false;
        }
        if ($this->is_disbursement_posted_to_gl($disburse_id)) {
            return false;
        }
        $journal_id = $this->get_journal_entry_id_for_disbursement($disburse_id);
        if (!$journal_id) {
            $disburse = $this->get_cash_disbursement($disburse_id);
            if (!$disburse || !empty($disburse->cancelled)) {
                return false;
            }
            $lines = array();
            foreach ($this->get_disburse_items($disburse_id) as $item) {
                $lines[] = array(
                    'account' => $item->account,
                    'debit' => isset($item->debit) ? floatval($item->debit) : 0,
                    'credit' => isset($item->credit) ? floatval($item->credit) : 0,
                    'description' => isset($item->description) ? $item->description : '',
                );
            }
            if (empty($lines)) {
                return false;
            }
            return $this->create_journal_entry($disburse_id, (array) $disburse, $lines);
        }

        $pin = current_user()->PIN;
        $count = $this->db->query(
            'SELECT COUNT(*) AS c FROM journal_entry_items WHERE journal_id = ? AND PIN = ?',
            array($journal_id, $pin)
        )->row();
        if ($count && intval($count->c) > 0) {
            return true;
        }

        $items = $this->get_disburse_items($disburse_id);
        if (empty($items)) {
            return false;
        }
        $has_desc = $this->db->query("SHOW COLUMNS FROM journal_entry_items LIKE 'description'")->row();
        $has_ref = $this->db->query("SHOW COLUMNS FROM journal_entry_items LIKE 'reference_type'")->row();
        foreach ($items as $item) {
            $debit = isset($item->debit) ? floatval($item->debit) : 0;
            $credit = isset($item->credit) ? floatval($item->credit) : 0;
            if (empty($item->account) || ($debit <= 0 && $credit <= 0)) {
                continue;
            }
            $row = array(
                'journal_id' => $journal_id,
                'account' => $item->account,
                'debit' => $debit,
                'credit' => $credit,
                'PIN' => $pin,
            );
            if ($has_desc) {
                $row['description'] = isset($item->description) ? $item->description : '';
            }
            if ($has_ref) {
                $row['reference_type'] = 'cash_disbursement';
            }
            $this->_copy_sl_link_columns($row, $item, 'journal_entry_items');
            $this->db->insert('journal_entry_items', $row);
        }
        log_message('error', 'repair_missing_journal_entry_items: rebuilt items for journal_entry ' . $journal_id . ' (cash_disbursement ' . $disburse_id . ')');
        return true;
    }

    /**
     * Get journal/accounting entries for a cash disbursement (for display on view page).
     * Built from line items. For legacy disbursements (debits-only), adds Cash/Bank credit to balance.
     */
    function get_journal_entries_by_disbursement($disburse_id) {
        $pin = current_user()->PIN;
        $disburse_id = (int) $disburse_id;

        $disburse = $this->get_cash_disbursement($disburse_id);
        if (!$disburse) {
            return array('journal' => null, 'items' => array());
        }

        $line_items = $this->get_disburse_items($disburse_id);
        $display_items = array();
        $total_debit = 0;
        $total_credit = 0;
        
        foreach ($line_items as $item) {
            $debit = isset($item->debit) ? floatval($item->debit) : (isset($item->amount) ? floatval($item->amount) : 0);
            $credit = isset($item->credit) ? floatval($item->credit) : 0;
            $display_items[] = (object) array(
                'account' => $item->account,
                'account_name' => isset($item->account_name) ? $item->account_name : $item->account,
                'debit' => $debit,
                'credit' => $credit,
                'description' => isset($item->description) ? $item->description : ''
            );
            $total_debit += $debit;
            $total_credit += $credit;
        }
        
        // Legacy disbursements: line items had debits only; Cash/Bank credit was auto-generated, not in line items
        if ($total_debit > $total_credit && abs($total_debit - $total_credit) > 0.001) {
            $cash_account = $this->get_cash_account($disburse->payment_method);
            if ($cash_account) {
                $cash_name_row = $this->db->query('SELECT name FROM account_chart WHERE account = ? AND PIN = ? LIMIT 1', array($cash_account, $pin))->row();
                $credit_amount = $total_debit - $total_credit;
                array_unshift($display_items, (object) array(
                    'account' => $cash_account,
                    'account_name' => $cash_name_row ? $cash_name_row->name : $cash_account,
                    'debit' => 0,
                    'credit' => $credit_amount,
                    'description' => 'Disbursement to: ' . (isset($disburse->paid_to) ? $disburse->paid_to : '')
                ));
            }
        }
        
        $journal_display = (object) array(
            'id' => 0,
            'description' => 'Cash Disbursement: ' . $disburse->disburse_no . ' - ' . (isset($disburse->description) ? $disburse->description : ''),
            'reference_type' => 'cash_disbursement',
            'reference_id' => $disburse_id
        );
        return array('journal' => $journal_display, 'items' => $display_items);
    }

    /**
     * Get cash/bank account based on payment method.
     * 1) Try payment method config (paymentmenthod.gl_account_code) if set.
     * 2) Try account_chart by payment method name (for any method from paymentmenthod).
     * 3) Fallback: known method names (Cash, Cheque, etc.) then generic Cash/Bank asset.
     */
    private function get_cash_account($payment_method) {
        $pin = current_user()->PIN;
        $payment_method = trim((string) $payment_method);
        if ($payment_method === '') {
            $payment_method = 'Cash';
        }

        // 1) Prefer GL account from paymentmenthod (case-insensitive match in model)
        if ($this->db->table_exists('paymentmenthod')) {
            $this->load->model('payment_method_config_model');
            $config = $this->payment_method_config_model->get_account_for_payment_method($payment_method, $pin);
            if ($config && !empty($config->gl_account_code)) {
                $ac = $this->db->query('SELECT account FROM account_chart WHERE account = ? AND PIN = ? LIMIT 1', array($config->gl_account_code, $pin))->row();
                if ($ac) {
                    return $ac->account;
                }
            }
        }

        // 2) Find in account_chart by payment method name (e.g. "BANK DEPOSIT" -> name LIKE %BANK DEPOSIT%)
        $account = $this->db->query(
            'SELECT account FROM account_chart WHERE PIN = ? AND name LIKE ? AND account_type IN (1, 10000) LIMIT 1',
            array($pin, '%' . $this->db->escape_like_str($payment_method) . '%')
        )->row();
        if ($account) {
            return $account->account;
        }

        // 3) Known method name mapping
        $account_mapping = array(
            'Cash' => 'Cash',
            'Cheque' => 'Bank',
            'Bank Transfer' => 'Bank',
            'Mobile Money' => 'Mobile Money',
            'BANK DEPOSIT' => 'Bank',
            'Bank Deposit' => 'Bank'
        );
        $account_name = isset($account_mapping[$payment_method]) ? $account_mapping[$payment_method] : 'Cash';
        $account = $this->db->query(
            'SELECT account FROM account_chart WHERE PIN = ? AND name LIKE ? AND account_type IN (1, 10000) LIMIT 1',
            array($pin, '%' . $this->db->escape_like_str($account_name) . '%')
        )->row();

        if ($account) {
            return $account->account;
        }

        // 4) Last resort: any asset account with Cash or Bank in name
        $account = $this->db->query(
            'SELECT account FROM account_chart WHERE PIN = ? AND (name LIKE ? OR name LIKE ?) AND account_type IN (1, 10000) LIMIT 1',
            array($pin, '%Cash%', '%Bank%')
        )->row();

        if (!$account) {
            log_message('error', 'No cash/bank account in account_chart for payment method: ' . $payment_method . ', PIN: ' . $pin);
        }
        return $account ? $account->account : null;
    }

    /**
     * Get cash disbursements by date range
     */
    function get_disbursements_by_date($start_date, $end_date) {
        $this->db->where('PIN', current_user()->PIN);
        $this->db->where('disburse_date >=', $start_date);
        $this->db->where('disburse_date <=', $end_date);
        $this->db->order_by('disburse_date', 'DESC');
        
        return $this->db->get('cash_disbursements')->result();
    }

    /**
     * Get total disbursements for a period
     */
    function get_total_disbursements($start_date = null, $end_date = null) {
        $this->db->select_sum('total_amount');
        $this->db->where('PIN', current_user()->PIN);
        
        if (!is_null($start_date)) {
            $this->db->where('disburse_date >=', $start_date);
        }
        
        if (!is_null($end_date)) {
            $this->db->where('disburse_date <=', $end_date);
        }
        
        $result = $this->db->get('cash_disbursements')->row();
        
        return $result ? $result->total_amount : 0;
    }

    /**
     * Get account summary for cash disbursement module (Trial Balance style).
     * Aggregates from get_account_details (same logic as transaction view). Returns total_debit and total_credit per account.
     * Excludes cancelled disbursements.
     */
    function get_account_summary($date_from = null, $date_to = null) {
        $details = $this->get_account_details($date_from, $date_to);
        $by_account = array();
        foreach ($details as $row) {
            $key = $row->account;
            if (!isset($by_account[$key])) {
                $by_account[$key] = (object) array('account' => $row->account, 'account_name' => $row->account_name, 'total_debit' => 0, 'total_credit' => 0);
            }
            $by_account[$key]->total_debit += isset($row->debit) ? floatval($row->debit) : 0;
            $by_account[$key]->total_credit += isset($row->credit) ? floatval($row->credit) : 0;
        }
        usort($by_account, function ($a, $b) { return strcmp($a->account, $b->account); });
        return array_values($by_account);
    }

    /**
     * Get detailed lines for cash disbursement report (all disbursement items with header info).
     * Uses same logic as get_journal_entries_by_disbursement/transaction view: actual debit/credit per line,
     * plus Cash/Bank credit when legacy (debits-only). Excludes cancelled disbursements.
     */
    function get_account_details($date_from = null, $date_to = null) {
        $pin = current_user()->PIN;
        $this->db->select('id, disburse_no, disburse_date, paid_to, payment_method, description');
        $this->db->from('cash_disbursements');
        $this->db->where('PIN', $pin);
        $this->db->where('cancelled', 0);
        if (!empty($date_from)) {
            $this->db->where('disburse_date >=', $date_from);
        }
        if (!empty($date_to)) {
            $this->db->where('disburse_date <=', $date_to);
        }
        $this->db->order_by('disburse_date ASC');
        $this->db->order_by('id ASC');
        $disbursements = $this->db->get()->result();

        $details = array();
        foreach ($disbursements as $cd) {
            $ae = $this->get_journal_entries_by_disbursement($cd->id);
            $items = isset($ae['items']) ? $ae['items'] : array();
            foreach ($items as $item) {
                $row = (object) array(
                    'disburse_no' => $cd->disburse_no,
                    'disburse_date' => $cd->disburse_date,
                    'paid_to' => $cd->paid_to,
                    'payment_method' => $cd->payment_method,
                    'disburse_description' => isset($cd->description) ? $cd->description : '',
                    'account' => isset($item->account) ? $item->account : '',
                    'account_name' => isset($item->account_name) ? $item->account_name : '',
                    'line_description' => isset($item->description) ? $item->description : '',
                    'debit' => isset($item->debit) ? floatval($item->debit) : 0,
                    'credit' => isset($item->credit) ? floatval($item->credit) : 0,
                    'amount' => (isset($item->debit) ? floatval($item->debit) : 0) + (isset($item->credit) ? floatval($item->credit) : 0)
                );
                $details[] = $row;
            }
        }
        return $details;
    }

    /**
     * Copy savings / CBU / share link columns when the table has them.
     *
     * @param array $row
     * @param array|object $item
     * @param string $table
     */
    private function _copy_sl_link_columns(&$row, $item, $table) {
        if (is_object($item)) {
            $item = get_object_vars($item);
        }
        if (!is_array($item) || !$this->db->table_exists($table)) {
            return;
        }
        foreach (array('savings_account', 'link_type', 'member_pid', 'member_id') as $col) {
            if (!$this->db->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $this->db->escape_str($col) . "'")->row()) {
                continue;
            }
            $value = isset($item[$col]) ? trim((string) $item[$col]) : '';
            $row[$col] = ($value === '') ? null : $value;
        }
    }

    /**
     * Chart accounts that post to a member or loan subsidiary ledger.
     *
     * @return array
     */
    function sl_catalog() {
        $this->load->helper('cash_disbursement_sl');
        $this->load->model('finance_model');
        $this->load->model('setting_model');
        $cbu = '';
        $global = $this->setting_model->global_contribution_info();
        if ($global && !empty($global->capital_build_up_account)) {
            $cbu = trim((string) $global->capital_build_up_account);
        }
        return cd_sl_catalog(
            $this->finance_model->savings_coa_list(),
            $cbu,
            cd_sl_share_accounts(),
            $this->finance_model->loan_receivable_coa_list()
        );
    }

    /**
     * Catalog shaped for the cash disbursement line editor.
     *
     * @return array
     */
    function sl_catalog_for_form() {
        $catalog = $this->sl_catalog();
        return array(
            'savings' => $catalog['savings'],
            'cbu' => $catalog['cbu'],
            'share' => $catalog['share'],
            'loan' => $catalog['loan_receivable'],
        );
    }

    /**
     * Active savings, CBU, and share position for one member.
     *
     * @param string $pid
     * @param string $member_id
     * @param string $lid loan id used when pid is still blank
     * @return array
     */
    function member_sl_state($pid, $member_id, $lid = '') {
        $this->load->helper('cash_disbursement_sl');
        $this->load->model('finance_model');
        $pin = current_user()->PIN;
        $pid = trim((string) $pid);
        $member_id = trim((string) $member_id);
        $lid = trim((string) $lid);
        if ($pid === '' && $lid !== '') {
            $loan = $this->db->query(
                'SELECT PID, member_id FROM loan_contract WHERE LID = ? AND PIN = ? LIMIT 1',
                array($lid, $pin)
            )->row();
            if ($loan) {
                $pid = trim((string) $loan->PID);
                if ($member_id === '' && isset($loan->member_id)) {
                    $member_id = trim((string) $loan->member_id);
                }
            }
        }
        $name = '';
        if ($pid !== '') {
            $member = $this->db->query(
                'SELECT firstname, middlename, lastname FROM members WHERE PID = ? AND PIN = ? LIMIT 1',
                array($pid, $pin)
            )->row();
            if ($member) {
                $name = trim(preg_replace('/\s+/', ' ', trim((string) $member->firstname . ' ' . (isset($member->middlename) ? $member->middlename : '') . ' ' . (isset($member->lastname) ? $member->lastname : ''))));
            }
        }
        $savings_by_coa = array();
        if ($pid !== '') {
            foreach ($this->finance_model->savings_member_account_list() as $sa) {
                if ((string) $sa->PID !== (string) $pid) {
                    continue;
                }
                if ($member_id !== '' && isset($sa->member_id) && trim((string) $sa->member_id) !== '' && trim((string) $sa->member_id) !== $member_id) {
                    continue;
                }
                $coa = isset($sa->coa_account) ? trim((string) $sa->coa_account) : '';
                if ($coa === '') {
                    continue;
                }
                if (!isset($savings_by_coa[$coa])) {
                    $savings_by_coa[$coa] = array();
                }
                $type_name = !empty($sa->account_type_name) ? trim((string) $sa->account_type_name) : 'Savings';
                $label = $type_name . ' — ' . $sa->account;
                if (!empty($sa->old_members_acct)) {
                    $label = $type_name . ' — ' . $sa->old_members_acct . ' (' . $sa->account . ')';
                }
                $label .= ' — ' . number_format((float) $sa->balance, 2);
                $savings_by_coa[$coa][] = array(
                    'account' => (string) $sa->account,
                    'label' => $label,
                );
            }
        }
        $cbu_open = false;
        $cbu_id = '';
        $cbu_member_id = '';
        if ($pid !== '' && $this->db->table_exists('contribution_settings')) {
            $cbu_row = $this->db->query(
                'SELECT id, member_id FROM contribution_settings WHERE PIN = ? AND PID = ? LIMIT 1',
                array($pin, $pid)
            )->row();
            $cbu_open = (bool) $cbu_row;
            if ($cbu_row) {
                $cbu_id = trim((string) $cbu_row->id);
                $cbu_member_id = isset($cbu_row->member_id) ? trim((string) $cbu_row->member_id) : '';
            }
        }
        // CBU subsidiary ledger balance (members_contribution). Legacy rows can
        // carry PIN = 0, so match on PID / member_id like contribution_balance().
        $cbu_balance = 0.0;
        $cbu_ledger_found = false;
        if ($pid !== '' && $this->db->table_exists('members_contribution')) {
            $cbu_lookup_mid = ($member_id !== '') ? $member_id : $cbu_member_id;
            $cbu_balance_row = null;
            if ($cbu_lookup_mid !== '') {
                $cbu_balance_row = $this->db->query(
                    'SELECT id, balance FROM members_contribution WHERE PID = ? AND TRIM(member_id) = ? ORDER BY id ASC LIMIT 1',
                    array($pid, $cbu_lookup_mid)
                )->row();
            }
            if (!$cbu_balance_row) {
                $cbu_balance_row = $this->db->query(
                    'SELECT id, balance FROM members_contribution WHERE PID = ? ORDER BY id ASC LIMIT 1',
                    array($pid)
                )->row();
            }
            if ($cbu_balance_row) {
                $cbu_ledger_found = true;
                $cbu_balance = (float) $cbu_balance_row->balance;
            }
        }
        if ($cbu_member_id === '') {
            $cbu_member_id = $member_id;
        }
        $cbu_label = '';
        if ($cbu_open) {
            $cbu_label = 'Capital Build Up — ' . ($cbu_member_id !== '' ? $cbu_member_id : $pid) . ' (PID ' . $pid . ')';
            $cbu_label .= ' — ' . ($cbu_ledger_found ? number_format($cbu_balance, 2) : '0.00');
        }
        $share_configured = false;
        $share_balance = 0.0;
        $this->load->model('setting_model');
        $share_setup = $this->setting_model->share_setting_info();
        if ($share_setup && isset($share_setup->amount) && (float) $share_setup->amount > 0) {
            $share_configured = true;
        }
        $share_open = false;
        $share_id = '';
        if ($pid !== '' && $member_id !== '') {
            $this->load->model('share_model');
            $share_info = $this->share_model->share_member_info($pid, $member_id);
            if ($share_info) {
                $share_open = true;
                $share_id = isset($share_info->id) ? trim((string) $share_info->id) : '';
                $share_balance = (float) $share_info->amount + (float) $share_info->remainbalance;
            }
        }
        $share_label = '';
        if ($pid !== '') {
            $share_label = 'Paid-up Capital — ' . ($member_id !== '' ? $member_id : $pid) . ' (PID ' . $pid . ')';
            $share_label .= ' — ' . number_format($share_balance, 2);
        }
        $catalog = $this->sl_catalog();
        return array(
            'success' => true,
            'pid' => $pid,
            'member_id' => $member_id,
            'name' => $name,
            'savings_by_coa' => empty($savings_by_coa) ? new stdClass() : $savings_by_coa,
            'cbu_open' => $cbu_open,
            'cbu_account' => $catalog['cbu'],
            'cbu_id' => $cbu_id,
            'cbu_member_id' => $cbu_member_id,
            'cbu_balance' => round($cbu_balance, 2),
            'cbu_label' => $cbu_label,
            'share_configured' => $share_configured,
            'share_open' => $share_open,
            'share_id' => $share_id,
            'share_balance' => round($share_balance, 2),
            'share_label' => $share_label,
        );
    }

    /**
     * Pure posting decision for these lines and this member.
     *
     * @return array
     */
    function evaluate_member_lines($lines, $pid, $member_id, $is_loan_release, $is_reversal = false, $already_posted = false, $member_name = '', $cancelled = false) {
        $this->load->helper('cash_disbursement_sl');
        $state = $this->member_sl_state($pid, $member_id, '');
        if (trim((string) $member_name) !== '') {
            $state['name'] = trim((string) $member_name);
        }
        $savings_by_coa = $state['savings_by_coa'];
        if (is_object($savings_by_coa)) {
            $savings_by_coa = array();
        }
        $context = array(
            'member_linked' => trim((string) $state['pid']) !== '',
            'member_pid' => $state['pid'],
            'member_id' => $state['member_id'],
            'member_name' => $state['name'],
            'is_loan_release' => (bool) $is_loan_release,
            'is_reversal' => (bool) $is_reversal,
            'cancelled' => (bool) $cancelled,
            'savings_by_coa' => $savings_by_coa,
            'cbu_open' => !empty($state['cbu_open']),
            'share_configured' => !empty($state['share_configured']),
            'share_balance' => isset($state['share_balance']) ? (float) $state['share_balance'] : 0,
        );
        return cd_sl_posting_decision($already_posted, $lines, $this->sl_catalog(), $context);
    }

    /**
     * Block general-ledger posting when a subsidiary-ledger line is not linked.
     * Does not insert anything.
     *
     * @param int $disburse_id
     * @param array $journal_lines
     * @param bool $is_reversal
     * @return array
     */
    function guard_disbursement_sl($disburse_id, $journal_lines, $is_reversal = false) {
        $this->load->helper('cash_disbursement_sl');
        $this->ensure_sl_link_columns();
        $disburse = $this->get_cash_disbursement($disburse_id);
        if (!$disburse) {
            return array(
                'ok' => false,
                'message' => 'Cash disbursement was not found. The General Ledger was not posted.',
                'lines' => array(),
                'decision' => array('action' => 'block', 'sl' => array(), 'lines' => array()),
                'finalize_loan_release' => false,
                'lid' => '',
                'paymethod' => 'Cash',
                'disburse_no' => '',
            );
        }
        $pin = current_user()->PIN;
        $lid = !empty($disburse->loan_release_lid) ? trim((string) $disburse->loan_release_lid) : '';
        $pid = !empty($disburse->member_pid) ? trim((string) $disburse->member_pid) : '';
        $mid = !empty($disburse->member_id) ? trim((string) $disburse->member_id) : '';
        if ($lid !== '') {
            $loan = $this->db->query(
                'SELECT PID, member_id FROM loan_contract WHERE LID = ? AND PIN = ? LIMIT 1',
                array($lid, $pin)
            )->row();
            if ($loan) {
                $pid = trim((string) $loan->PID);
                $mid = isset($loan->member_id) ? trim((string) $loan->member_id) : $mid;
            }
        }
        $cd_lines = array();
        foreach ($this->get_disburse_items($disburse_id) as $it) {
            $cd_lines[] = array(
                'account' => $it->account,
                'debit' => isset($it->debit) ? (float) $it->debit : 0,
                'credit' => isset($it->credit) ? (float) $it->credit : 0,
                'description' => isset($it->description) ? $it->description : '',
                'savings_account' => isset($it->savings_account) ? $it->savings_account : '',
                'link_type' => isset($it->link_type) ? $it->link_type : '',
                'member_pid' => isset($it->member_pid) ? $it->member_pid : '',
                'member_id' => isset($it->member_id) ? $it->member_id : '',
            );
        }
        $loan_lines = array();
        if ($lid !== '') {
            $this->load->model('loan_model');
            $loan_lines = $this->loan_model->get_disbursement_gl_items($lid, $pin);
        }
        $merged = cd_sl_overlay_links($journal_lines, $loan_lines);
        $merged = cd_sl_overlay_links($merged, $cd_lines);
        $name = isset($disburse->paid_to) ? (string) $disburse->paid_to : '';
        $draft_release = false;
        if (!$is_reversal && $lid !== '' && empty($disburse->cancelled)) {
            $this->load->model('loan_model');
            $this->loan_model->ensure_release_workflow_columns();
            $release = $this->db->where('PIN', $pin)
                ->where('cash_disbursement_id', (int) $disburse_id)
                ->where('release_status', 'draft')
                ->get('loan_contract_disburse')
                ->row();
            $draft_release = (bool) $release;
        }
        // Loan receivable lines are allowed only when release finalization will
        // update the loan subsidiary ledger (or when reversing an old voucher).
        $decision = $this->evaluate_member_lines(
            $merged,
            $pid,
            $mid,
            $draft_release || $is_reversal,
            $is_reversal,
            false,
            $name,
            !empty($disburse->cancelled)
        );
        $ok = ($decision['action'] !== 'block');
        $message = '';
        if (!$ok && !empty($decision['errors'])) {
            $message = implode(' ', $decision['errors']);
        }
        $finalize = $ok && $draft_release;
        return array(
            'ok' => $ok,
            'message' => $message,
            'lines' => isset($decision['lines']) ? $decision['lines'] : array(),
            'decision' => $decision,
            'finalize_loan_release' => $finalize,
            'lid' => $lid,
            'paymethod' => !empty($disburse->payment_method) ? $disburse->payment_method : 'Cash',
            'disburse_no' => isset($disburse->disburse_no) ? $disburse->disburse_no : '',
        );
    }
}
