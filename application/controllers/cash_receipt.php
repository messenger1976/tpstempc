<?php

/**
 * Cash Receipt Controller
 * Manages cash receipt transactions for the accounting system
 */
class Cash_receipt extends CI_Controller {

    function __construct() {
        parent::__construct();

        if (!$this->ion_auth->logged_in()) {
            redirect('auth/login', 'refresh');
        }
        
        $this->form_validation->set_error_delimiters('<div class="error_message">', '</div>');
        $this->data['current_title'] = lang('page_cash_receipt');
        $this->lang->load('setting');
        $this->lang->load('finance');
        $this->lang->load('loan');
        $this->load->helper('text');
        $this->load->model('cash_receipt_model');
        $this->load->model('finance_model');
        $this->load->model('member_model');
        $this->load->model('setting_model');
    }

    /**
     * Default index - redirects to cash receipt list
     */
    function index() {
        redirect(current_lang() . '/cash_receipt/cash_receipt_list', 'refresh');
    }

    /**
     * Display list of all cash receipts
     * Defaults date_from/date_to to current date. Persists selected dates in session when navigating away and back.
     */
    function cash_receipt_list() {
        $this->data['title'] = lang('cash_receipt_list');
        
        $today = date('Y-m-d');
        $date_from = $this->input->get('date_from');
        $date_to = $this->input->get('date_to');
        $clear = $this->input->get('clear') === '1' || $this->input->get('clear') === 1;

        if ($clear) {
            $this->session->unset_userdata(array('cash_receipt_list_date_from', 'cash_receipt_list_date_to'));
            redirect(current_lang() . '/cash_receipt/cash_receipt_list?date_from=' . $today . '&date_to=' . $today, 'refresh');
            return;
        } elseif (!empty($date_from) || !empty($date_to)) {
            $date_from = !empty($date_from) ? $date_from : $today;
            $date_to = !empty($date_to) ? $date_to : $today;
            $this->session->set_userdata('cash_receipt_list_date_from', $date_from);
            $this->session->set_userdata('cash_receipt_list_date_to', $date_to);
        } else {
            $stored_from = $this->session->userdata('cash_receipt_list_date_from');
            $stored_to = $this->session->userdata('cash_receipt_list_date_to');
            if (!empty($stored_from) || !empty($stored_to)) {
                $date_from = !empty($stored_from) ? $stored_from : $today;
                $date_to = !empty($stored_to) ? $stored_to : $today;
            } else {
                $date_from = $today;
                $date_to = $today;
            }
        }
        
        $this->data['date_from'] = $date_from;
        $this->data['date_to'] = $date_to;
        
        $receipts = $this->cash_receipt_model->get_cash_receipts(null, null, $date_from, $date_to)->result();
        
        // Load payment methods lookup for ID to name conversion
        $this->load->model('payment_method_config_model');
        $payment_methods_list = $this->payment_method_config_model->get_all_payment_methods();
        $payment_methods_by_id = array();
        foreach ($payment_methods_list as $pm) {
            $payment_methods_by_id[$pm->id] = $pm->name;
        }
        
        foreach ($receipts as $receipt) {
            $receipt->is_posted = $this->cash_receipt_model->is_receipt_posted_to_gl($receipt->id);
            
            // If payment_method is an integer (ID), lookup the name from paymentmenthod table
            if (is_numeric($receipt->payment_method) && isset($payment_methods_by_id[(int)$receipt->payment_method])) {
                $receipt->payment_method_display = $payment_methods_by_id[(int)$receipt->payment_method];
            } else {
                $receipt->payment_method_display = $receipt->payment_method;
            }
        }
        $this->data['cash_receipts'] = $receipts;
        
        $this->data['content'] = 'cash_receipt/cash_receipt_list';
        $this->load->view('template', $this->data);
    }

    /**
     * Create new cash receipt
     */
    function cash_receipt_create() {
        $this->data['title'] = lang('cash_receipt_create');
        $this->_load_payment_methods();

        $cancelled = $this->input->post('cancelled') == '1';
        $this->form_validation->set_rules('receipt_date', lang('cash_receipt_date'), 'required');
        $this->form_validation->set_rules('receipt_no', lang('cash_receipt_no'), 'required|callback_check_receipt_no');
        $this->form_validation->set_rules('received_from_type', lang('cash_receipt_received_from_type'), 'required');
        $this->form_validation->set_rules('received_from', lang('cash_receipt_received_from'), 'required');
        $this->form_validation->set_rules('payment_method', lang('cash_receipt_payment_method'), 'required');
        $this->form_validation->set_rules('description', lang('cash_receipt_description'), 'required');
        if (!$cancelled) {
            $this->form_validation->set_rules('account[]', lang('cash_receipt_account'), 'required');
        }

        $gl_lock_block = false;
        if ($this->input->post('receipt_date')) {
            $lock_msg = function_exists('gl_reject_closed_date')
                ? gl_reject_closed_date(date('Y-m-d', strtotime($this->input->post('receipt_date'))))
                : false;
            if ($lock_msg) {
                $this->data['warning'] = $lock_msg;
                $gl_lock_block = true;
            }
        }

        if ($this->form_validation->run() == TRUE && !$gl_lock_block) {
            $received_from_type = $this->_normalize_received_from_type($this->input->post('received_from_type'));
            $loan_allocations = array();
            $loan_repayment_lid = '';
            if ($received_from_type === 'loan_repayment') {
                $loan_allocations = $this->_parse_loan_repayment_allocations();
                if (!empty($loan_allocations)) {
                    $loan_repayment_lid = $loan_allocations[0]['LID'];
                } else {
                    $loan_repayment_lid = trim((string) $this->input->post('loan_repayment_lid'));
                    if ($loan_repayment_lid !== '') {
                        $loan_allocations = array(array('LID' => $loan_repayment_lid, 'amount' => 0));
                    }
                }
            }

            $payment_method_id = $this->input->post('payment_method');
            $payment_method_name = '';
            if (!empty($payment_method_id) && isset($this->data['payment_methods_by_id'][$payment_method_id])) {
                $payment_method_name = $this->data['payment_methods_by_id'][$payment_method_id]->name;
            } else {
                $payment_method_name = $payment_method_id;
            }

            $receipt_data = array(
                'receipt_no' => $this->input->post('receipt_no'),
                'receipt_date' => date('Y-m-d', strtotime($this->input->post('receipt_date'))),
                'received_from' => $this->input->post('received_from'),
                'received_from_type' => $received_from_type,
                'payment_method' => $payment_method_name,
                'cheque_no' => $this->input->post('cheque_no'),
                'bank_name' => $this->input->post('bank_name'),
                'description' => $this->input->post('description'),
                'total_amount' => 0,
                'cancelled' => $cancelled ? 1 : 0,
                'loan_repayment_lid' => ($received_from_type === 'loan_repayment' && $loan_repayment_lid !== '') ? $loan_repayment_lid : null,
                'createdby' => current_user()->id,
                'PIN' => current_user()->PIN,
                'created_at' => date('Y-m-d H:i:s')
            );

            $line_items = array();
            $total_debit = 0;
            $total_credit = 0;
            if (!$cancelled) {
                $accounts = $this->input->post('account');
                $debits = $this->input->post('debit');
                $credits = $this->input->post('credit');
                $line_descriptions = $this->input->post('line_description');
                if (is_array($accounts)) {
                    foreach ($accounts as $key => $account) {
                        $debit = isset($debits[$key]) ? floatval(str_replace(',', '', $debits[$key])) : 0;
                        $credit = isset($credits[$key]) ? floatval(str_replace(',', '', $credits[$key])) : 0;
                        if (!empty($account) && ($debit > 0 || $credit > 0)) {
                            $line_items[] = array(
                                'account' => $account,
                                'debit' => $debit,
                                'credit' => $credit,
                                'amount' => $debit + $credit,
                                'description' => isset($line_descriptions[$key]) ? $line_descriptions[$key] : ''
                            );
                            $total_debit += $debit;
                            $total_credit += $credit;
                        }
                    }
                }
            }
            if (!$cancelled && $received_from_type === 'loan_repayment') {
                if (empty($loan_allocations)) {
                    $this->data['warning'] = lang('cash_receipt_loan_repayment_required');
                } else {
                    $this->load->model('loan_model');
                    $alloc_sum = 0;
                    $lid_labels = array();
                    foreach ($loan_allocations as $idx => $alloc) {
                        $alloc_lid = $alloc['LID'];
                        $alloc_amount = isset($alloc['amount']) ? round((float) $alloc['amount'], 2) : 0;
                        if ($alloc_amount <= 0 && count($loan_allocations) === 1) {
                            $alloc_amount = round((float) $total_debit, 2);
                            $loan_allocations[$idx]['amount'] = $alloc_amount;
                        }
                        $loan = $this->loan_model->loan_info($alloc_lid)->row();
                        if (!$loan || (string) $loan->PIN !== (string) current_user()->PIN) {
                            $this->data['warning'] = lang('cash_receipt_loan_not_found');
                            break;
                        }
                        if ($alloc_amount <= 0) {
                            $this->data['warning'] = lang('cash_receipt_loan_repayment_required');
                            break;
                        }
                        $apply_error = $this->_loan_repayment_save_error(
                            $alloc_lid,
                            $receipt_data['receipt_date'],
                            $alloc_amount,
                            null,
                            $this->_allocation_override_for_plan($loan_allocations[$idx])
                        );
                        if ($apply_error !== '') {
                            $this->data['warning'] = $apply_error;
                            break;
                        }
                        $alloc_sum += $alloc_amount;
                        $lid_labels[] = $alloc_lid;
                    }
                    if (empty($this->data['warning']) && empty($receipt_data['description'])) {
                        $receipt_data['description'] = 'Loan Repayment ' . implode(', ', $lid_labels);
                    }
                    unset($alloc_sum);
                }
            }
            $receipt_data['total_amount'] = max($total_debit, $total_credit);

            $receipt_id = empty($this->data['warning']) ? $this->cash_receipt_model->create_cash_receipt($receipt_data, $line_items) : false;

            if ($receipt_id) {
                if ($received_from_type === 'loan_repayment' && !empty($loan_allocations)) {
                    $this->cash_receipt_model->replace_loan_allocations($receipt_id, $loan_allocations);
                } else {
                    $this->cash_receipt_model->replace_loan_allocations($receipt_id, array());
                }
                $this->session->set_flashdata('message', lang('cash_receipt_create_success'));
                redirect(current_lang() . '/cash_receipt/cash_receipt_view/' . encode_id($receipt_id), 'refresh');
            } else if (empty($this->data['warning'])) {
                $this->data['warning'] = lang('cash_receipt_create_fail');
            }
        }

        $this->data['next_receipt_no'] = $this->cash_receipt_model->get_next_receipt_no();
        $this->data['account_list'] = $this->finance_model->account_chart_by_accounttype();
        $this->data['selected_received_from_type'] = set_value('received_from_type');
        $this->data['selected_loan_repayment_lid'] = set_value('loan_repayment_lid');
        $this->data['selected_loan_allocations'] = $this->_parse_loan_repayment_allocations();
        $this->data['selected_member_pid'] = set_value('member_pid');

        $this->data['content'] = 'cash_receipt/cash_receipt_form';
        $this->load->view('template', $this->data);
    }

    /**
     * Edit existing cash receipt
     */
    function cash_receipt_edit($id) {
        $this->data['id'] = $id;
        $id = decode_id($id);
        
        $this->data['title'] = lang('cash_receipt_edit');
        $this->_load_payment_methods();
        
        // Get receipt data
        $receipt = $this->cash_receipt_model->get_cash_receipt($id);
        
        if (!$receipt) {
            $this->session->set_flashdata('warning', lang('cash_receipt_not_found'));
            redirect(current_lang() . '/cash_receipt/cash_receipt_list', 'refresh');
        }
        
        if ($this->cash_receipt_model->is_receipt_posted_to_gl($id)) {
            $this->session->set_flashdata('warning', lang('cash_receipt_cannot_edit_posted'));
            redirect(current_lang() . '/cash_receipt/cash_receipt_list', 'refresh');
        }
        if (!empty($receipt->received_from_type) && $receipt->received_from_type === 'loan_restructure') {
            $this->load->model('loan_model');
            $worksheet_lid = !empty($receipt->loan_release_lid) ? (string) $receipt->loan_release_lid : '';
            if ($worksheet_lid === '') {
                $linked = $this->db->where('PIN', current_user()->PIN)
                    ->where('cash_receipt_id', (int) $id)
                    ->order_by('id', 'DESC')
                    ->limit(1)
                    ->get('loan_contract_disburse')
                    ->row();
                if ($linked && !empty($linked->LID)) {
                    $worksheet_lid = (string) $linked->LID;
                }
            }
            if ($worksheet_lid !== '') {
                $this->session->set_flashdata('message', lang('loan_restructure_edit_on_worksheet'));
                redirect(current_lang() . '/loan/loan_disburse_entry/' . encode_id($worksheet_lid), 'refresh');
                return;
            }
            $this->session->set_flashdata('warning', lang('loan_restructure_edit_locked'));
            redirect(current_lang() . '/cash_receipt/cash_receipt_view/' . encode_id($id), 'refresh');
            return;
        }
        
        // Form validation rules
        $this->form_validation->set_rules('receipt_date', lang('cash_receipt_date'), 'required');
        $this->form_validation->set_rules('receipt_no', lang('cash_receipt_no'), 'required');
        $this->form_validation->set_rules('received_from_type', lang('cash_receipt_received_from_type'), 'required');
        $this->form_validation->set_rules('received_from', lang('cash_receipt_received_from'), 'required');
        $this->form_validation->set_rules('payment_method', lang('cash_receipt_payment_method'), 'required');
        $this->form_validation->set_rules('description', lang('cash_receipt_description'), 'required');
        
        // Check if cancelled
        $cancelled = $this->input->post('cancelled') == '1';
        if (!$cancelled) {
            $this->form_validation->set_rules('account[]', lang('cash_receipt_account'), 'required');
        }

        $gl_lock_block = false;
        if ($this->input->post('receipt_date')) {
            $lock_msg = function_exists('gl_reject_closed_date')
                ? gl_reject_closed_date(date('Y-m-d', strtotime($this->input->post('receipt_date'))))
                : false;
            if ($lock_msg) {
                $this->data['warning'] = $lock_msg;
                $gl_lock_block = true;
            }
        }

        if ($this->form_validation->run() == TRUE && !$gl_lock_block) {
            $received_from_type = $this->_normalize_received_from_type($this->input->post('received_from_type'));
            $loan_allocations = array();
            $loan_repayment_lid = '';
            if ($received_from_type === 'loan_repayment') {
                $loan_allocations = $this->_parse_loan_repayment_allocations();
                if (!empty($loan_allocations)) {
                    $loan_repayment_lid = $loan_allocations[0]['LID'];
                } else {
                    $loan_repayment_lid = trim((string) $this->input->post('loan_repayment_lid'));
                    if ($loan_repayment_lid !== '') {
                        $loan_allocations = array(array('LID' => $loan_repayment_lid, 'amount' => 0));
                    }
                }
            }

            // Convert payment method ID to name
            $payment_method_id = $this->input->post('payment_method');
            $payment_method_name = '';
            if (!empty($payment_method_id) && isset($this->data['payment_methods_by_id'][$payment_method_id])) {
                $payment_method_name = $this->data['payment_methods_by_id'][$payment_method_id]->name;
            } elseif (!empty($payment_method_id) && $payment_method_id < 0) {
                // Temporary entry (removed from config) - use as-is
                $payment_method_name = isset($this->data['payment_methods'][$payment_method_id]) ? $this->data['payment_methods'][$payment_method_id] : '';
            }
            // Fallback to existing value or 'Cash'
            if (empty($payment_method_name) && isset($receipt->payment_method)) {
                $payment_method_name = trim($receipt->payment_method);
            }
            if (empty($payment_method_name)) {
                $payment_method_name = 'Cash';
            }
            // Prepare receipt data
            $receipt_data = array(
                'receipt_no' => $this->input->post('receipt_no'),
                'receipt_date' => date('Y-m-d', strtotime($this->input->post('receipt_date'))),
                'received_from' => $this->input->post('received_from'),
                'received_from_type' => $received_from_type,
                'payment_method' => $payment_method_name,
                'cheque_no' => $this->input->post('cheque_no'),
                'bank_name' => $this->input->post('bank_name'),
                'description' => $this->input->post('description'),
                'total_amount' => 0,
                'cancelled' => $cancelled ? 1 : 0,
                'loan_repayment_lid' => ($received_from_type === 'loan_repayment' && $loan_repayment_lid !== '') ? $loan_repayment_lid : null,
                'updated_at' => date('Y-m-d H:i:s')
            );

            // Get line items (skip when cancelled - just record document reference)
            $line_items = array();
            $total_debit = 0;
            $total_credit = 0;
            
            if (!$cancelled) {
                $accounts = $this->input->post('account');
                $debits = $this->input->post('debit');
                $credits = $this->input->post('credit');
                $line_descriptions = $this->input->post('line_description');
                
                if (is_array($accounts)) {
                    foreach ($accounts as $key => $account) {
                        $debit = isset($debits[$key]) ? floatval(str_replace(',', '', $debits[$key])) : 0;
                        $credit = isset($credits[$key]) ? floatval(str_replace(',', '', $credits[$key])) : 0;
                        if (!empty($account) && ($debit > 0 || $credit > 0)) {
                            $line_items[] = array(
                                'account' => $account,
                                'debit' => $debit,
                                'credit' => $credit,
                                'amount' => $debit + $credit,
                                'description' => isset($line_descriptions[$key]) ? $line_descriptions[$key] : ''
                            );
                            $total_debit += $debit;
                            $total_credit += $credit;
                        }
                    }
                }
            }
            
            $receipt_data['total_amount'] = max($total_debit, $total_credit);

            if (!$cancelled && $received_from_type === 'loan_repayment') {
                if (empty($loan_allocations)) {
                    $this->data['warning'] = lang('cash_receipt_loan_repayment_required');
                } else {
                    $this->load->model('loan_model');
                    foreach ($loan_allocations as $idx => $alloc) {
                        $alloc_lid = $alloc['LID'];
                        $alloc_amount = isset($alloc['amount']) ? round((float) $alloc['amount'], 2) : 0;
                        if ($alloc_amount <= 0 && count($loan_allocations) === 1) {
                            $alloc_amount = round((float) $total_debit, 2);
                            $loan_allocations[$idx]['amount'] = $alloc_amount;
                        }
                        $loan = $this->loan_model->loan_info($alloc_lid)->row();
                        if (!$loan || (string) $loan->PIN !== (string) current_user()->PIN) {
                            $this->data['warning'] = lang('cash_receipt_loan_not_found');
                            break;
                        }
                        if ($alloc_amount <= 0) {
                            $this->data['warning'] = lang('cash_receipt_loan_repayment_required');
                            break;
                        }
                        $apply_error = $this->_loan_repayment_save_error(
                            $alloc_lid,
                            $receipt_data['receipt_date'],
                            $alloc_amount,
                            $id,
                            $this->_allocation_override_for_plan($loan_allocations[$idx])
                        );
                        if ($apply_error !== '') {
                            $this->data['warning'] = $apply_error;
                            break;
                        }
                    }
                }
            }

            // Update cash receipt
            $result = empty($this->data['warning']) ? $this->cash_receipt_model->update_cash_receipt($id, $receipt_data, $line_items) : false;
            
            if ($result) {
                if ($received_from_type === 'loan_repayment' && !empty($loan_allocations)) {
                    $this->cash_receipt_model->replace_loan_allocations($id, $loan_allocations);
                } else {
                    $this->cash_receipt_model->replace_loan_allocations($id, array());
                }
                $this->session->set_flashdata('message', lang('cash_receipt_update_success'));
                redirect(current_lang() . '/cash_receipt/cash_receipt_view/' . encode_id($id), 'refresh');
            } else {
                $this->data['warning'] = lang('cash_receipt_update_fail');
            }
        }

        $this->data['receipt'] = $receipt;
        $this->data['line_items'] = $this->cash_receipt_model->get_line_items_for_edit($id);
        $this->data['account_list'] = $this->finance_model->account_chart_by_accounttype();
        $this->data['selected_received_from_type'] = set_value('received_from_type', $this->_resolve_received_from_type($receipt));
        $this->data['selected_loan_repayment_lid'] = set_value('loan_repayment_lid', !empty($receipt->loan_repayment_lid) ? $receipt->loan_repayment_lid : '');
        $posted_allocs = $this->_parse_loan_repayment_allocations();
        if (!empty($posted_allocs)) {
            $this->data['selected_loan_allocations'] = $posted_allocs;
        } else {
            $saved_allocs = $this->cash_receipt_model->get_loan_allocations($id);
            $this->data['selected_loan_allocations'] = array();
            foreach ($saved_allocs as $row) {
                $alloc_row = array(
                    'LID' => $row->LID,
                    'amount' => round((float) $row->amount, 2),
                );
                if (!empty($row->override_enabled)) {
                    $alloc_row['override_enabled'] = 1;
                    $alloc_row['override_principal'] = round((float) $row->override_principal, 2);
                    $alloc_row['override_interest'] = round((float) $row->override_interest, 2);
                    $alloc_row['override_penalty'] = round((float) $row->override_penalty, 2);
                    $alloc_row['override_note'] = isset($row->override_note) ? (string) $row->override_note : '';
                }
                $this->data['selected_loan_allocations'][] = $alloc_row;
            }
            if (empty($this->data['selected_loan_allocations']) && !empty($receipt->loan_repayment_lid)) {
                $this->data['selected_loan_allocations'][] = array(
                    'LID' => $receipt->loan_repayment_lid,
                    'amount' => isset($receipt->total_amount) ? round((float) $receipt->total_amount, 2) : 0,
                );
            }
        }
        $this->data['selected_member_pid'] = set_value('member_pid');
        if ($this->data['selected_member_pid'] === '' && !empty($this->data['selected_loan_repayment_lid'])) {
            $this->load->model('loan_model');
            $loan_for_pid = $this->loan_model->loan_info($this->data['selected_loan_repayment_lid'])->row();
            if ($loan_for_pid && !empty($loan_for_pid->PID)) {
                $this->data['selected_member_pid'] = $loan_for_pid->PID;
            }
        }

        // If saved payment method is not in the table (e.g. was removed from config), still show it so it can be selected
        if (!empty($receipt->payment_method)) {
            $saved_method_lower = strtolower(trim($receipt->payment_method));
            if (!isset($this->data['payment_method_id_by_name'][$saved_method_lower])) {
                $temp_id = -999;
                $this->data['payment_methods'][$temp_id] = $receipt->payment_method;
            }
        }

        $this->data['content'] = 'cash_receipt/cash_receipt_edit';
        $this->load->view('template', $this->data);
    }

    /**
     * View cash receipt details
     */
    function cash_receipt_view($id) {
        $this->data['id'] = $id;
        $id = decode_id($id);
        
        $this->data['title'] = lang('cash_receipt_view');
        
        // Get receipt data
        $receipt = $this->cash_receipt_model->get_cash_receipt($id);
        
        if (!$receipt) {
            $this->session->set_flashdata('warning', lang('cash_receipt_not_found'));
            redirect(current_lang() . '/cash_receipt/cash_receipt_list', 'refresh');
        }
        
        // Lookup payment method name if stored as ID
        if (!empty($receipt->payment_method) && is_numeric($receipt->payment_method)) {
            $this->load->model('payment_method_config_model');
            $pm = $this->db->query('SELECT name FROM paymentmenthod WHERE id = ? AND PIN = ? LIMIT 1', array((int)$receipt->payment_method, current_user()->PIN))->row();
            if ($pm) {
                $receipt->payment_method_display = $pm->name;
            } else {
                $receipt->payment_method_display = $receipt->payment_method;
            }
        } else {
            $receipt->payment_method_display = $receipt->payment_method;
        }
        
        $journal_id = $this->cash_receipt_model->get_journal_entry_id_for_receipt($id);
        $receipt->journal_entry_id = $journal_id;
        $receipt->is_posted_to_gl = $journal_id ? $this->finance_model->is_journal_entry_posted_to_gl($journal_id) : false;
        $receipt->can_link_loan_ledger = $this->cash_receipt_model->can_link_to_loan_ledger($id);
        $receipt->loan_allocations = $this->cash_receipt_model->get_loan_allocations($id);
        $this->data['receipt'] = $receipt;
        $this->data['line_items'] = $this->cash_receipt_model->get_receipt_items($id);
        
        // Get accounting entries (built from current receipt data, not from stored journal)
        $this->data['accounting_entries'] = $this->cash_receipt_model->get_journal_entries_by_receipt($id);
        
        // Render a minimal layout when opened inside a popup iframe
        if ($this->input->get('popup')) {
            $this->data['is_popup'] = true;
            $this->load->view('cash_receipt/cash_receipt_view_popup', $this->data);
            return;
        }
        
        $this->data['content'] = 'cash_receipt/cash_receipt_view';
        $this->load->view('template', $this->data);
    }

    /**
     * Retro-link a posted cash receipt to Loan Ledger (no second GL posting).
     */
    function link_loan_ledger($id) {
        $encoded_id = $id;
        $this->data['id'] = $encoded_id;
        $id = decode_id($id);

        $receipt = $this->cash_receipt_model->get_cash_receipt($id);
        if (!$receipt) {
            $this->session->set_flashdata('warning', lang('cash_receipt_not_found'));
            redirect(current_lang() . '/cash_receipt/cash_receipt_list', 'refresh');
            return;
        }

        if (!$this->cash_receipt_model->can_link_to_loan_ledger($id)) {
            if (!empty($receipt->loan_repayment_applied)) {
                $this->session->set_flashdata('message', lang('cash_receipt_link_loan_already'));
            } else {
                $this->session->set_flashdata('warning', lang('cash_receipt_link_loan_not_posted'));
            }
            redirect(current_lang() . '/cash_receipt/cash_receipt_view/' . $encoded_id, 'refresh');
            return;
        }

        $this->data['title'] = lang('cash_receipt_link_loan_title');
        $this->data['receipt'] = $receipt;

        if (strtoupper($this->input->server('REQUEST_METHOD')) === 'POST') {
            $allocations = $this->_parse_loan_repayment_allocations();
            $received_from = trim((string) $this->input->post('received_from'));
            if ($received_from === '') {
                $received_from = isset($receipt->received_from) ? $receipt->received_from : null;
            }
            $result = $this->cash_receipt_model->link_to_loan_ledger($id, $allocations, $received_from);
            if (!empty($result['success'])) {
                $this->session->set_flashdata('message', $result['message']);
                redirect(current_lang() . '/cash_receipt/cash_receipt_view/' . $encoded_id, 'refresh');
                return;
            }
            $this->data['warning'] = !empty($result['message']) ? $result['message'] : lang('cash_receipt_link_loan_fail');
            $this->data['selected_member_pid'] = trim((string) $this->input->post('member_pid'));
            $this->data['selected_received_from'] = $received_from;
            $this->data['posted_allocations'] = $allocations;
        } else {
            $this->data['selected_member_pid'] = '';
            $this->data['selected_received_from'] = isset($receipt->received_from) ? $receipt->received_from : '';
            $this->data['posted_allocations'] = array();
            // Pre-select member from receipt "Received From" so loans load without a broken full-name search.
            if ($this->data['selected_received_from'] !== '') {
                $matched = $this->member_model->find_member_by_display_name($this->data['selected_received_from']);
                if ($matched && !empty($matched->PID)) {
                    $this->data['selected_member_pid'] = $matched->PID;
                    $this->data['selected_received_from'] = trim(preg_replace(
                        '/\s+/',
                        ' ',
                        $matched->firstname . ' ' . $matched->middlename . ' ' . $matched->lastname
                    ));
                }
            }
        }

        $this->data['content'] = 'cash_receipt/link_loan_ledger';
        $this->load->view('template', $this->data);
    }

    /**
     * Undo Loan Ledger apply for a linked cash receipt (GL unchanged) so index amounts can be re-entered.
     */
    function unlink_loan_ledger($id) {
        $encoded_id = $id;
        $id = decode_id($id);
        if (!has_role(6, 'Edit_cash_receipt')) {
            $this->session->set_flashdata('warning', lang('cash_receipt_unlink_loan_fail'));
            redirect(current_lang() . '/cash_receipt/cash_receipt_view/' . $encoded_id, 'refresh');
            return;
        }
        $result = $this->cash_receipt_model->unlink_from_loan_ledger($id);
        if (!empty($result['success'])) {
            $this->session->set_flashdata('message', $result['message']);
            redirect(current_lang() . '/cash_receipt/link_loan_ledger/' . $encoded_id, 'refresh');
            return;
        }
        $this->session->set_flashdata('warning', !empty($result['message']) ? $result['message'] : lang('cash_receipt_unlink_loan_fail'));
        redirect(current_lang() . '/cash_receipt/cash_receipt_view/' . $encoded_id, 'refresh');
    }

    /**
     * Print cash receipt
     */
    function cash_receipt_print($id) {
        $id = decode_id($id);
        
        $this->data['title'] = lang('cash_receipt');
        
        // Get receipt data
        $receipt = $this->cash_receipt_model->get_cash_receipt($id);
        
        if (!$receipt) {
            $this->session->set_flashdata('warning', lang('cash_receipt_not_found'));
            redirect(current_lang() . '/cash_receipt/cash_receipt_list', 'refresh');
        }
        
        $this->data['receipt'] = $receipt;
        $this->data['line_items'] = $this->cash_receipt_model->get_receipt_items($id);
        
        $this->load->view('cash_receipt/print/cash_receipt_print', $this->data);
    }

    /**
     * Delete cash receipt
     */
    function cash_receipt_delete($id) {
        $id = decode_id($id);
        
        if ($this->cash_receipt_model->is_receipt_posted_to_gl($id)) {
            $this->session->set_flashdata('warning', lang('cash_receipt_cannot_delete_posted'));
            redirect(current_lang() . '/cash_receipt/cash_receipt_list', 'refresh');
            return;
        }

        $receipt = $this->cash_receipt_model->get_cash_receipt($id);
        if ($receipt && !empty($receipt->received_from_type) && $receipt->received_from_type === 'loan_restructure') {
            $this->load->model('loan_model');
            $this->loan_model->void_restructure_for_cash_receipt($id, 'Deleted unposted restructuring receipt');
        }
        
        // Delete receipt
        $result = $this->cash_receipt_model->delete_cash_receipt($id);
        
        if ($result) {
            $this->session->set_flashdata('message', lang('cash_receipt_delete_success'));
        } else {
            $this->session->set_flashdata('warning', lang('cash_receipt_delete_fail'));
        }
        
        redirect(current_lang() . '/cash_receipt/cash_receipt_list', 'refresh');
    }

    /**
     * Export cash receipts to Excel
     */
    function cash_receipt_export() {
        // Clear ALL output buffers first
        if (ob_get_level()) {
            ob_end_clean();
        }
        while (@ob_end_clean());
        
        // Load Excel library
        $this->load->library('excel');
        
        // Get date range filters from GET parameters
        $date_from = $this->input->get('date_from');
        $date_to = $this->input->get('date_to');
        
        // Get cash receipts data with optional date range filter
        $cash_receipts = $this->cash_receipt_model->get_cash_receipts(null, null, $date_from, $date_to)->result();
        
        if (empty($cash_receipts)) {
            if (ob_get_level()) {
                ob_end_clean();
            }
            $this->session->set_flashdata('warning', 'No data available to export');
            redirect(current_lang() . '/cash_receipt/cash_receipt_list', 'refresh');
            exit();
        }
        
        // Create new PHPExcel object
        $objPHPExcel = new PHPExcel();
        
        // Set document properties
        $objPHPExcel->getProperties()->setCreator(company_info()->name)
                                     ->setTitle("Cash Receipts")
                                     ->setSubject("Cash Receipts Export")
                                     ->setDescription("Cash Receipts exported from " . company_info()->name);
        
        // Set active sheet
        $objPHPExcel->setActiveSheetIndex(0);
        $sheet = $objPHPExcel->getActiveSheet();
        
        // Set sheet title
        $sheet->setTitle('Cash Receipts');
        
        // Add header row
        $sheet->setCellValue('A1', 'Receipt No');
        $sheet->setCellValue('B1', 'Date');
        $sheet->setCellValue('C1', 'Received From');
        $sheet->setCellValue('D1', 'Payment Method');
        $sheet->setCellValue('E1', 'Description');
        $sheet->setCellValue('F1', 'Total Amount');
        
        // Style header row
        $headerStyle = array(
            'font' => array('bold' => true),
            'fill' => array(
                'type' => PHPExcel_Style_Fill::FILL_SOLID,
                'color' => array('rgb' => 'E0E0E0')
            )
        );
        $sheet->getStyle('A1:F1')->applyFromArray($headerStyle);
        
        // Add data rows
        $row = 2;
        foreach ($cash_receipts as $receipt) {
            $sheet->setCellValue('A' . $row, $receipt->receipt_no);
            $sheet->setCellValue('B' . $row, date('d-m-Y', strtotime($receipt->receipt_date)));
            $sheet->setCellValue('C' . $row, $receipt->received_from);
            $sheet->setCellValue('D' . $row, $receipt->payment_method);
            $sheet->setCellValue('E' . $row, $receipt->description);
            $sheet->setCellValue('F' . $row, number_format($receipt->total_amount, 2));
            $row++;
        }
        
        // Auto-size columns
        foreach (range('A', 'F') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
        
        // Set headers for download
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="cash_receipts_' . date('Y-m-d') . '.xls"');
        header('Cache-Control: max-age=0');
        
        // Write file
        $objWriter = PHPExcel_IOFactory::createWriter($objPHPExcel, 'Excel5');
        $objWriter->save('php://output');
        exit();
    }

    /**
     * Report Summary: Trial Balance format - accounts used in cash receipt module with totals
     */
    function cash_receipt_report_summary() {
        $date_from = $this->input->get('date_from');
        $date_to = $this->input->get('date_to');
        $this->data['date_from'] = $date_from;
        $this->data['date_to'] = $date_to;
        $this->data['summary'] = $this->cash_receipt_model->get_account_summary($date_from, $date_to);
        $this->data['title'] = lang('cash_receipt_report_summary');
        $this->load->view('cash_receipt/cash_receipt_report_summary', $this->data);
    }

    /**
     * Export Report Summary to Excel (Trial Balance format)
     */
    function cash_receipt_report_summary_export() {
        if (ob_get_level()) { ob_end_clean(); }
        while (@ob_end_clean());
        $this->load->library('excel');
        $date_from = $this->input->get('date_from');
        $date_to = $this->input->get('date_to');
        $summary = $this->cash_receipt_model->get_account_summary($date_from, $date_to);
        if (empty($summary)) {
            $this->session->set_flashdata('warning', 'No data available to export');
            redirect(current_lang() . '/cash_receipt/cash_receipt_list', 'refresh');
            exit();
        }
        $grand_debit = 0;
        $grand_credit = 0;
        foreach ($summary as $r) {
            $grand_debit += isset($r->total_debit) ? floatval($r->total_debit) : 0;
            $grand_credit += isset($r->total_credit) ? floatval($r->total_credit) : 0;
        }
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->getProperties()->setCreator(company_info()->name)
            ->setTitle(lang('cash_receipt_report_summary'))
            ->setSubject('Cash Receipt Report Summary');
        $sheet = $objPHPExcel->setActiveSheetIndex(0);
        $sheet->setTitle('Report Summary');
        $sheet->setCellValue('A1', lang('account_code'));
        $sheet->setCellValue('B1', lang('account_name'));
        $sheet->setCellValue('C1', lang('journalentry_debit'));
        $sheet->setCellValue('D1', lang('journalentry_credit'));
        $headerStyle = array('font' => array('bold' => true), 'fill' => array('type' => PHPExcel_Style_Fill::FILL_SOLID, 'color' => array('rgb' => 'E0E0E0')));
        $sheet->getStyle('A1:D1')->applyFromArray($headerStyle);
        $row = 2;
        foreach ($summary as $r) {
            $debit = isset($r->total_debit) ? floatval($r->total_debit) : 0;
            $credit = isset($r->total_credit) ? floatval($r->total_credit) : 0;
            if ($debit <= 0 && $credit <= 0) continue;
            $sheet->setCellValue('A' . $row, $r->account);
            $sheet->setCellValue('B' . $row, $r->account_name);
            $sheet->setCellValue('C' . $row, $debit);
            $sheet->setCellValue('D' . $row, $credit);
            $row++;
        }
        $sheet->setCellValue('A' . $row, '');
        $sheet->setCellValue('B' . $row, lang('total'));
        $sheet->setCellValue('C' . $row, $grand_debit);
        $sheet->setCellValue('D' . $row, $grand_credit);
        $sheet->getStyle('C2:D' . $row)->getNumberFormat()->setFormatCode('#,##0.00');
        foreach (range('A', 'D') as $col) { $sheet->getColumnDimension($col)->setAutoSize(true); }
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="cash_receipt_report_summary_' . date('Y-m-d') . '.xls"');
        header('Cache-Control: max-age=0');
        $objWriter = PHPExcel_IOFactory::createWriter($objPHPExcel, 'Excel5');
        $objWriter->save('php://output');
        exit();
    }

    /**
     * Report Details: Line-by-line detail of all accounts used in cash receipt module
     */
    function cash_receipt_report_details() {
        $date_from = $this->input->get('date_from');
        $date_to = $this->input->get('date_to');
        $this->data['date_from'] = $date_from;
        $this->data['date_to'] = $date_to;
        $this->data['details'] = $this->cash_receipt_model->get_account_details($date_from, $date_to);
        $this->data['title'] = lang('cash_receipt_report_details');
        $this->load->view('cash_receipt/cash_receipt_report_details', $this->data);
    }

    /**
     * Export Report Details to Excel (grouped by transaction, trial balance layout)
     */
    function cash_receipt_report_details_export() {
        if (ob_get_level()) { ob_end_clean(); }
        while (@ob_end_clean());
        $this->load->library('excel');
        $date_from = $this->input->get('date_from');
        $date_to = $this->input->get('date_to');
        $details = $this->cash_receipt_model->get_account_details($date_from, $date_to);
        if (empty($details)) {
            $this->session->set_flashdata('warning', 'No data available to export');
            redirect(current_lang() . '/cash_receipt/cash_receipt_list', 'refresh');
            exit();
        }
        $grouped = array();
        foreach ($details as $row) {
            $key = $row->receipt_no;
            if (!isset($grouped[$key])) {
                $grouped[$key] = array('receipt_no' => $row->receipt_no, 'receipt_date' => $row->receipt_date, 'received_from' => $row->received_from, 'payment_method' => $row->payment_method, 'receipt_description' => isset($row->receipt_description) ? $row->receipt_description : '', 'lines' => array());
            }
            $grouped[$key]['lines'][] = $row;
        }
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->getProperties()->setCreator(company_info()->name)
            ->setTitle(lang('cash_receipt_report_details'))
            ->setSubject('Cash Receipt Report Details');
        $sheet = $objPHPExcel->setActiveSheetIndex(0);
        $sheet->setTitle('Report Details');
        $sheet->setCellValue('A1', lang('cash_receipt_no'));
        $sheet->setCellValue('B1', lang('cash_receipt_date'));
        $sheet->setCellValue('C1', lang('cash_receipt_received_from'));
        $sheet->setCellValue('D1', lang('cash_receipt_payment_method'));
        $sheet->setCellValue('E1', lang('account_code'));
        $sheet->setCellValue('F1', lang('account_name'));
        $sheet->setCellValue('G1', lang('journalentry_debit'));
        $sheet->setCellValue('H1', lang('journalentry_credit'));
        $headerStyle = array('font' => array('bold' => true), 'fill' => array('type' => PHPExcel_Style_Fill::FILL_SOLID, 'color' => array('rgb' => 'E0E0E0')));
        $sheet->getStyle('A1:H1')->applyFromArray($headerStyle);
        $row = 2;
        foreach ($grouped as $txn) {
            $lines = $txn['lines'];
            foreach ($lines as $l) {
                $debit = isset($l->debit) ? floatval($l->debit) : 0;
                $credit = isset($l->credit) ? floatval($l->credit) : 0;
                $sheet->setCellValue('A' . $row, $txn['receipt_no']);
                $sheet->setCellValue('B' . $row, date('d-m-Y', strtotime($txn['receipt_date'])));
                $sheet->setCellValue('C' . $row, $txn['received_from']);
                $sheet->setCellValue('D' . $row, $txn['payment_method']);
                $sheet->setCellValue('E' . $row, $l->account);
                $sheet->setCellValue('F' . $row, $l->account_name . (!empty($l->line_description) ? ' — ' . $l->line_description : ''));
                $sheet->setCellValue('G' . $row, $debit);
                $sheet->setCellValue('H' . $row, $credit);
                $row++;
            }
        }
        $sheet->getStyle('G2:H' . ($row - 1))->getNumberFormat()->setFormatCode('#,##0.00');
        foreach (range('A', 'H') as $col) { $sheet->getColumnDimension($col)->setAutoSize(true); }
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="cash_receipt_report_details_' . date('Y-m-d') . '.xls"');
        header('Cache-Control: max-age=0');
        $objWriter = PHPExcel_IOFactory::createWriter($objPHPExcel, 'Excel5');
        $objWriter->save('php://output');
        exit();
    }

    /**
     * Check if receipt number already exists
     */
    function check_receipt_no($receipt_no) {
        $id = $this->input->post('id');
        
        if ($this->cash_receipt_model->receipt_no_exists($receipt_no, $id)) {
            $this->form_validation->set_message('check_receipt_no', lang('cash_receipt_no_exists'));
            return FALSE;
        }
        return TRUE;
    }

    /**
     * Search members for cash receipt form
     * Returns JSON response with member data
     */
    function search_member() {
        $key = trim(preg_replace('/\s+/', ' ', (string) $this->input->get('key')));
        $limit = 20;
        $status = array();
        
        if ($key === '') {
            $status['success'] = 'N';
            $status['error'] = 'Please enter search keyword';
            echo json_encode($status);
            return;
        }
        
        // Full-name aware search (supports "EMMA JABAGAT", empty middlename, etc.)
        $members = $this->member_model->suggest_members($key, 1, 1, $limit);
        if (empty($members)) {
            $members = $this->member_model->suggest_members($key, null, null, $limit);
        }
        
        if (!empty($members)) {
            $status['success'] = 'Y';
            $status['data'] = array();
            
            foreach ($members as $member) {
                $status['data'][] = array(
                    'PID' => $member->PID,
                    'member_id' => $member->member_id,
                    'fullname' => trim(preg_replace('/\s+/', ' ', $member->firstname . ' ' . $member->middlename . ' ' . $member->lastname)),
                    'firstname' => $member->firstname,
                    'middlename' => $member->middlename,
                    'lastname' => $member->lastname
                );
            }
        } else {
            $status['success'] = 'N';
            $status['error'] = 'No members found';
        }
        
        echo json_encode($status);
    }

    /**
     * Get Accounts Receivable account code
     * Returns JSON response with AR account
     */
    function get_ar_account() {
        $this->load->model('finance_model');
        
        // Search for Accounts Receivable account
        $this->db->where('PIN', current_user()->PIN);
        $this->db->group_start();
        $this->db->like('name', 'Accounts Receivable', 'both');
        $this->db->or_like('name', 'Account Receivable', 'both');
        $this->db->or_like('name', 'AR', 'both');
        $this->db->or_like('name', 'Receivable', 'both');
        $this->db->group_end();
        $this->db->where_in('account_type', array(1, 10000)); // Asset type
        $this->db->limit(1);
        
        $account = $this->db->get('account_chart')->row();
        
        $status = array();
        if ($account) {
            $status['success'] = 'Y';
            $status['account'] = $account->account;
            $status['name'] = $account->name;
        } else {
            $status['success'] = 'N';
            $status['error'] = 'Accounts Receivable account not found in chart of accounts';
        }
        
        echo json_encode($status);
    }

    /**
     * Suggested debit/credit lines for Cash Receipt → Loan Repayment.
     */
    function loan_repayment_worksheet() {
        $lid = trim((string) $this->input->get('lid'));
        $payment_method_id = (int) $this->input->get('payment_method');
        $receipt_date = trim((string) $this->input->get('receipt_date'));
        $amount = $this->input->get('amount');
        $override = array();
        if ($this->input->get('override_enabled')) {
            $override = array(
                'enabled' => 1,
                'principal' => $this->input->get('override_principal'),
                'interest' => $this->input->get('override_interest'),
                'penalty' => $this->input->get('override_penalty'),
                'note' => $this->input->get('override_note'),
            );
        }
        $paydate = date('Y-m-d');
        if ($receipt_date !== '') {
            $parts = explode('-', str_replace('/', '-', $receipt_date));
            if (count($parts) === 3 && strlen($parts[0]) === 2 && strlen($parts[2]) === 4) {
                $paydate = $parts[2] . '-' . $parts[1] . '-' . $parts[0];
            } else if (count($parts) === 3 && strlen($parts[0]) === 4) {
                $paydate = $parts[0] . '-' . $parts[1] . '-' . $parts[2];
            }
        }
        $status = array('success' => 'N', 'error' => lang('cash_receipt_loan_not_found'));
        if ($lid === '') {
            echo json_encode($status);
            return;
        }
        $this->load->model('loan_model');
        $sheet = $this->loan_model->get_cash_receipt_repayment_worksheet($lid, $payment_method_id, $paydate, $amount, array(), $override);
        if (!empty($sheet)) {
            $status = array('success' => 'Y', 'data' => $sheet);
        } else if (!empty($override['enabled'])) {
            // Surface planner validation (e.g. missing reason note) when override is on.
            $norm = $this->loan_model->normalize_index_override($override);
            if (is_array($norm)) {
                $preview = $this->loan_model->preview_loan_repayment_application($lid, $norm['amount'], $paydate, array(), $norm);
                if (empty($preview['success']) && !empty($preview['message'])) {
                    $status['error'] = $preview['message'];
                }
            } else if ($norm === false) {
                $status['error'] = 'Invalid index override amounts.';
            }
        }
        echo json_encode($status);
    }

    /**
     * GL account mapped to a payment method (for auto-picking the cash/bank line).
     */
    function payment_method_gl_account() {
        $id = (int) $this->input->get('id');
        $status = array('success' => 'N', 'error' => lang('cash_receipt_payment_method_account_missing'));
        if ($id <= 0) {
            echo json_encode($status);
            return;
        }
        $this->load->model('loan_model');
        $account = $this->loan_model->get_credit_account_for_payment_method($id);
        if (!empty($account)) {
            $status = array('success' => 'Y', 'account' => $account);
        }
        echo json_encode($status);
    }

    function search_supplier() {
        $key = trim((string) $this->input->get('key'));
        $status = array('success' => 'N', 'error' => lang('cash_receipt_no_suppliers_found'));
        if (strlen($key) < 2) {
            $status['error'] = lang('cash_receipt_search_min_chars');
            echo json_encode($status);
            return;
        }
        $this->load->model('supplier_model');
        $rows = $this->supplier_model->search_supplier($key, 20, 0);
        if (!empty($rows)) {
            $status['success'] = 'Y';
            $status['data'] = array();
            foreach ($rows as $row) {
                $status['data'][] = array(
                    'supplierid' => isset($row->supplierid) ? $row->supplierid : '',
                    'name' => isset($row->name) ? $row->name : '',
                );
            }
            unset($status['error']);
        }
        echo json_encode($status);
    }

    function search_customer() {
        $key = trim((string) $this->input->get('key'));
        $status = array('success' => 'N', 'error' => lang('cash_receipt_no_customers_found'));
        if (strlen($key) < 2) {
            $status['error'] = lang('cash_receipt_search_min_chars');
            echo json_encode($status);
            return;
        }
        $this->load->model('customer_model');
        $rows = $this->customer_model->search_customer($key, 20, 0);
        if (!empty($rows)) {
            $status['success'] = 'Y';
            $status['data'] = array();
            foreach ($rows as $row) {
                $status['data'][] = array(
                    'customerid' => isset($row->customerid) ? $row->customerid : '',
                    'name' => isset($row->name) ? $row->name : '',
                );
            }
            unset($status['error']);
        }
        echo json_encode($status);
    }

    /**
     * List repayable loans for a member (Received From → Loan Repayment).
     */
    function member_repayable_loans() {
        $pid = trim((string) $this->input->get('pid'));
        $exclude_id = (int) $this->input->get('exclude_id');
        $status = array('success' => 'N', 'error' => lang('cash_receipt_no_repayable_loans'));
        if ($pid === '') {
            echo json_encode($status);
            return;
        }
        $this->load->model('loan_model');
        $rows = $this->loan_model->get_member_repayable_loans($pid, $exclude_id > 0 ? $exclude_id : null);
        if (!empty($rows)) {
            $status['success'] = 'Y';
            $status['data'] = $rows;
            unset($status['error']);
        }
        echo json_encode($status);
    }

    /**
     * Get Accounts Payable account code (supplier refunds).
     */
    function get_ap_account() {
        $this->db->where('PIN', current_user()->PIN);
        $this->db->group_start();
        $this->db->like('name', 'Accounts Payable', 'both');
        $this->db->or_like('name', 'Account Payable', 'both');
        $this->db->or_like('name', 'AP', 'both');
        $this->db->or_like('name', 'Payable', 'both');
        $this->db->group_end();
        $this->db->where_in('account_type', array(2, 20000));
        $this->db->limit(1);

        $account = $this->db->get('account_chart')->row();

        $status = array();
        if ($account) {
            $status['success'] = 'Y';
            $status['account'] = $account->account;
            $status['name'] = $account->name;
        } else {
            $status['success'] = 'N';
            $status['error'] = 'Accounts Payable account not found in chart of accounts';
        }

        echo json_encode($status);
    }

    /**
     * Issue the Official Receipt for a saved restructuring release.
     * Lines come from the release worksheet. Cash out releases are refused.
     */
    function loan_restructure($loanid) {
        $this->load->model('loan_model');
        $this->load->helper('loan_restructure');
        $pin = current_user()->PIN;
        $LID = decode_id($loanid);
        $loan = $this->loan_model->loan_info($LID)->row();
        if (!$loan || (string) $loan->PIN !== (string) $pin) {
            $this->session->set_flashdata('warning', lang('loan_evaluation_error'));
            redirect(current_lang() . '/loan/loan_viewlist', 'refresh');
            return;
        }
        $release = $this->loan_model->get_pending_release($LID, $pin);
        if (!$release) {
            $this->session->set_flashdata('warning', lang('loan_restructure_no_release'));
            redirect(current_lang() . '/loan/loan_disburse_entry/' . $loanid, 'refresh');
            return;
        }
        if (!empty($release->cash_receipt_id)) {
            $this->session->set_flashdata('message', lang('loan_restructure_already_issued'));
            redirect(current_lang() . '/cash_receipt/cash_receipt_view/' . encode_id($release->cash_receipt_id), 'refresh');
            return;
        }
        if (!empty($release->cash_disbursement_id) || (isset($release->release_status) && $release->release_status === 'draft')) {
            $this->session->set_flashdata('warning', lang('loan_release_linked_to_cd'));
            redirect(current_lang() . '/loan/loan_viewlist', 'refresh');
            return;
        }
        $lines = $this->loan_model->get_disbursement_gl_items($LID, $pin);
        if (restructure_document_from_lines($lines) !== 'cash_receipt') {
            $this->session->set_flashdata('warning', lang('loan_restructure_use_disbursement'));
            redirect(current_lang() . '/loan/loan_viewlist', 'refresh');
            return;
        }
        if ($this->loan_model->release_has_pending_waiver($LID, $pin)) {
            $this->session->set_flashdata('warning', lang('loan_waiver_pending_block'));
            redirect(current_lang() . '/loan/loan_disburse_entry/' . $loanid, 'refresh');
            return;
        }
        $offset_ids = array();
        if (!empty($release->offset_loan_ids)) {
            $decoded = json_decode($release->offset_loan_ids, true);
            if (is_array($decoded)) {
                $offset_ids = $decoded;
            }
        }
        foreach ($offset_ids as $old_lid) {
            $pending = $this->cash_receipt_model->get_unposted_loan_repayment_for_loan($old_lid);
            if ($pending) {
                $this->session->set_flashdata('warning', sprintf(lang('loan_repay_pending_cash_receipt'), $pending->receipt_no));
                redirect(current_lang() . '/loan/loan_disburse_entry/' . $loanid, 'refresh');
                return;
            }
        }

        $member = $this->member_model->member_basic_info(null, $loan->PID, $loan->member_id)->row();
        $received_from = $member
            ? trim($member->firstname . ' ' . $member->middlename . ' ' . $member->lastname)
            : (string) $loan->member_id;
        $default_date = !empty($release->disbursedate) ? date('d-m-Y', strtotime($release->disbursedate)) : date('d-m-Y');

        if ($this->input->post('issue_restructure')) {
            $receipt_no = trim((string) $this->input->post('receipt_no'));
            $receipt_date_raw = trim((string) $this->input->post('receipt_date'));
            $description = trim((string) $this->input->post('description'));
            if ($description === '') {
                $description = 'Entry Restructuring of Loans';
            }
            $receipt_date = $receipt_date_raw !== '' ? format_date($receipt_date_raw) : '';
            $lock_msg = ($receipt_date !== '' && function_exists('gl_reject_closed_date'))
                ? gl_reject_closed_date($receipt_date) : false;
            if ($receipt_no === '' || $receipt_date === '' || $receipt_date === '0000-00-00') {
                $this->data['warning'] = lang('loan_restructure_required');
            } elseif ($lock_msg) {
                $this->data['warning'] = $lock_msg;
            } elseif ($this->cash_receipt_model->receipt_no_exists($receipt_no)) {
                $this->data['warning'] = lang('cash_receipt_no_exists');
            } elseif (empty($lines)) {
                $this->data['warning'] = lang('loan_disburse_entries_required');
            } else {
                $stored = array();
                foreach ($lines as $line) {
                    $debit = isset($line['debit']) ? round((float) $line['debit'], 2) : 0.0;
                    $credit = isset($line['credit']) ? round((float) $line['credit'], 2) : 0.0;
                    if ($debit <= 0.009 && $credit <= 0.009) {
                        continue;
                    }
                    $stored[] = array(
                        'account' => $line['account'],
                        'debit' => $debit,
                        'credit' => $credit,
                        'amount' => round($debit + $credit, 2),
                        'description' => isset($line['description']) ? $line['description'] : '',
                    );
                }
                $receipt_data = array(
                    'receipt_no' => $receipt_no,
                    'receipt_date' => $receipt_date,
                    'received_from' => $received_from,
                    'received_from_type' => 'loan_restructure',
                    'loan_release_lid' => $LID,
                    'loan_repayment_lid' => null,
                    'payment_method' => !empty($release->payment_method) ? $release->payment_method : 'Cash',
                    'cheque_no' => '',
                    'bank_name' => '',
                    'description' => $description,
                    'total_amount' => restructure_cash_in_from_lines($stored),
                    'cancelled' => 0,
                    'createdby' => current_user()->id,
                    'PIN' => $pin,
                    'created_at' => date('Y-m-d H:i:s'),
                );
                $receipt_id = $this->cash_receipt_model->create_cash_receipt($receipt_data, $stored);
                if (!$receipt_id || !$this->loan_model->link_pending_release_to_cash_receipt($LID, $receipt_id)) {
                    if ($receipt_id) {
                        $this->cash_receipt_model->delete_cash_receipt($receipt_id);
                    }
                    $this->data['warning'] = lang('loan_restructure_issue_fail');
                } else {
                    $this->session->set_flashdata('message', lang('loan_restructure_issued'));
                    redirect(current_lang() . '/cash_receipt/cash_receipt_view/' . encode_id($receipt_id), 'refresh');
                    return;
                }
            }
        }

        $this->data['title'] = 'Entry Restructuring of Loans';
        $this->data['loan'] = $loan;
        $this->data['release'] = $release;
        $this->data['lines'] = $lines;
        $this->data['received_from'] = $received_from;
        $this->data['cash_in'] = restructure_cash_in_from_lines($lines);
        $this->data['next_receipt_no'] = $this->cash_receipt_model->get_next_receipt_no();
        $this->data['default_date'] = $default_date;
        $this->data['loanid'] = $loanid;
        $this->data['content'] = 'cash_receipt/loan_restructure_issue';
        $this->load->view('template', $this->data);
    }

    private function _load_payment_methods() {
        $this->load->model('payment_method_config_model');
        $payment_methods = $this->payment_method_config_model->get_all_payment_methods();
        $this->data['payment_methods'] = array();
        $this->data['payment_methods_by_id'] = array();
        $this->data['payment_method_id_by_name'] = array();
        foreach ($payment_methods as $method) {
            $this->data['payment_methods'][$method->id] = $method->name;
            $this->data['payment_methods_by_id'][$method->id] = $method;
            $this->data['payment_method_id_by_name'][strtolower(trim($method->name))] = $method->id;
            if (strtolower(trim($method->name)) === 'cash') {
                $this->data['default_cash_id'] = $method->id;
            }
        }
    }

    private function _loan_repayment_save_error($lid, $paydate, $amount, $exclude_receipt_id = null, $override = array()) {
        $this->load->model('loan_model');
        $pending = $this->cash_receipt_model->get_unposted_loan_repayment_for_loan($lid, $exclude_receipt_id);
        if ($pending) {
            return sprintf(lang('loan_repay_pending_cash_receipt'), $pending->receipt_no);
        }
        $plan = $this->loan_model->plan_loan_repayment_applications($lid, $amount, $paydate, array(), $override);
        if (empty($plan['success'])) {
            return isset($plan['message']) ? $plan['message'] : lang('cash_receipt_loan_not_found');
        }
        return '';
    }

    /**
     * Parse multi-loan allocation POST fields into list of LID + amount (+ optional index override).
     * Expects loan_alloc_lid[] / loan_alloc_amount[] and parallel override fields.
     */
    private function _parse_loan_repayment_allocations() {
        $lids = $this->input->post('loan_alloc_lid');
        $amounts = $this->input->post('loan_alloc_amount');
        $ov_enabled = $this->input->post('loan_override_enabled');
        $ov_principal = $this->input->post('loan_override_principal');
        $ov_interest = $this->input->post('loan_override_interest');
        $ov_penalty = $this->input->post('loan_override_penalty');
        $ov_note = $this->input->post('loan_override_note');
        $out = array();
        $seen = array();
        if (is_array($lids)) {
            foreach ($lids as $i => $lid) {
                $lid = trim((string) $lid);
                if ($lid === '' || isset($seen[$lid])) {
                    continue;
                }
                $amount = 0;
                if (is_array($amounts) && array_key_exists($i, $amounts)) {
                    $amount = floatval(str_replace(',', '', (string) $amounts[$i]));
                } elseif (is_array($amounts) && array_key_exists($lid, $amounts)) {
                    $amount = floatval(str_replace(',', '', (string) $amounts[$lid]));
                }
                $amount = round($amount, 2);
                $enabled = false;
                if (is_array($ov_enabled) && !empty($ov_enabled[$i])) {
                    $enabled = true;
                } elseif (is_array($ov_enabled) && !empty($ov_enabled[$lid])) {
                    $enabled = true;
                }
                $row = array('LID' => $lid, 'amount' => $amount);
                if ($enabled) {
                    $principal = is_array($ov_principal) && isset($ov_principal[$i]) ? floatval(str_replace(',', '', (string) $ov_principal[$i])) : 0;
                    $interest = is_array($ov_interest) && isset($ov_interest[$i]) ? floatval(str_replace(',', '', (string) $ov_interest[$i])) : 0;
                    $penalty = is_array($ov_penalty) && isset($ov_penalty[$i]) ? floatval(str_replace(',', '', (string) $ov_penalty[$i])) : 0;
                    $note = is_array($ov_note) && isset($ov_note[$i]) ? trim((string) $ov_note[$i]) : '';
                    $row['override_enabled'] = 1;
                    $row['override_principal'] = round($principal, 2);
                    $row['override_interest'] = round($interest, 2);
                    $row['override_penalty'] = round($penalty, 2);
                    $row['override_note'] = $note;
                    $row['amount'] = round($principal + $interest + $penalty, 2);
                    $amount = $row['amount'];
                }
                if ($amount <= 0) {
                    continue;
                }
                $seen[$lid] = true;
                $out[] = $row;
            }
        }
        return $out;
    }

    private function _allocation_override_for_plan($alloc) {
        if (empty($alloc['override_enabled'])) {
            return array();
        }
        return array(
            'enabled' => 1,
            'principal' => isset($alloc['override_principal']) ? $alloc['override_principal'] : 0,
            'interest' => isset($alloc['override_interest']) ? $alloc['override_interest'] : 0,
            'penalty' => isset($alloc['override_penalty']) ? $alloc['override_penalty'] : 0,
            'note' => isset($alloc['override_note']) ? $alloc['override_note'] : '',
        );
    }

    private function _normalize_received_from_type($type) {
        $type = strtolower(trim((string) $type));
        $allowed = array('loan_repayment', 'loan_restructure', 'member', 'supplier', 'customer', 'miscellaneous');
        if (!in_array($type, $allowed, true)) {
            return 'miscellaneous';
        }
        return $type;
    }

    private function _resolve_received_from_type($receipt) {
        if ($receipt && !empty($receipt->received_from_type)) {
            return $this->_normalize_received_from_type($receipt->received_from_type);
        }
        if ($receipt && !empty($receipt->loan_repayment_lid)) {
            return 'loan_repayment';
        }
        return 'miscellaneous';
    }
}
