<?php

/**
 * Cash Disbursement Controller
 * Manages cash disbursement transactions for the accounting system
 */
class Cash_disbursement extends CI_Controller {

    function __construct() {
        parent::__construct();

        if (!$this->ion_auth->logged_in()) {
            redirect('auth/login', 'refresh');
        }
        
        $this->form_validation->set_error_delimiters('<div class="error_message">', '</div>');
        $this->data['current_title'] = lang('page_cash_disbursement');
        $this->lang->load('setting');
        $this->lang->load('finance');
        $this->load->helper('text');
        $this->load->model('cash_disbursement_model');
        $this->load->model('finance_model');
        $this->load->model('member_model');
        $this->load->model('setting_model');
    }

    /**
     * Default index - redirects to cash disbursement list
     */
    function index() {
        redirect(current_lang() . '/cash_disbursement/cash_disbursement_list', 'refresh');
    }

    /**
     * Display list of all cash disbursements
     * Defaults date_from/date_to to current date. Persists selected dates in session when navigating away and back.
     */
    function cash_disbursement_list() {
        $this->data['title'] = lang('cash_disbursement_list');
        
        $today = date('Y-m-d');
        $date_from = $this->input->get('date_from');
        $date_to = $this->input->get('date_to');
        $clear = $this->input->get('clear') === '1' || $this->input->get('clear') === 1;

        if ($clear) {
            $this->session->unset_userdata(array('cash_disbursement_list_date_from', 'cash_disbursement_list_date_to'));
            redirect(current_lang() . '/cash_disbursement/cash_disbursement_list?date_from=' . $today . '&date_to=' . $today, 'refresh');
            return;
        } elseif (!empty($date_from) || !empty($date_to)) {
            $date_from = !empty($date_from) ? $date_from : $today;
            $date_to = !empty($date_to) ? $date_to : $today;
            $this->session->set_userdata('cash_disbursement_list_date_from', $date_from);
            $this->session->set_userdata('cash_disbursement_list_date_to', $date_to);
        } else {
            $stored_from = $this->session->userdata('cash_disbursement_list_date_from');
            $stored_to = $this->session->userdata('cash_disbursement_list_date_to');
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
        
        $disbursements = $this->cash_disbursement_model->get_cash_disbursements(null, null, $date_from, $date_to)->result();
        
        // Load payment methods lookup for ID to name conversion
        $this->load->model('payment_method_config_model');
        $payment_methods_list = $this->payment_method_config_model->get_all_payment_methods();
        $payment_methods_by_id = array();
        foreach ($payment_methods_list as $pm) {
            $payment_methods_by_id[$pm->id] = $pm->name;
        }
        
        foreach ($disbursements as $disburse) {
            $disburse->is_posted = $this->cash_disbursement_model->is_disbursement_posted_to_gl($disburse->id);
            
            // If payment_method is an integer (ID), lookup the name from paymentmenthod table
            if (is_numeric($disburse->payment_method) && isset($payment_methods_by_id[(int)$disburse->payment_method])) {
                $disburse->payment_method_display = $payment_methods_by_id[(int)$disburse->payment_method];
            } else {
                $disburse->payment_method_display = $disburse->payment_method;
            }
        }
        $this->data['cash_disbursements'] = $disbursements;
        
        $this->data['content'] = 'cash_disbursement/cash_disbursement_list';
        $this->load->view('template', $this->data);
    }

    /**
     * Report Summary: Trial Balance format - accounts used in cash disbursement module with totals
     */
    function cash_disbursement_report_summary() {
        $date_from = $this->input->get('date_from');
        $date_to = $this->input->get('date_to');
        $this->data['date_from'] = $date_from;
        $this->data['date_to'] = $date_to;
        $this->data['summary'] = $this->cash_disbursement_model->get_account_summary($date_from, $date_to);
        $this->data['title'] = lang('cash_disbursement_report_summary');
        $this->load->view('cash_disbursement/cash_disbursement_report_summary', $this->data);
    }

    /**
     * Export Report Summary to Excel (Trial Balance format)
     */
    function cash_disbursement_report_summary_export() {
        if (ob_get_level()) { ob_end_clean(); }
        while (@ob_end_clean());
        $this->load->library('excel');
        $date_from = $this->input->get('date_from');
        $date_to = $this->input->get('date_to');
        $summary = $this->cash_disbursement_model->get_account_summary($date_from, $date_to);
        if (empty($summary)) {
            $this->session->set_flashdata('warning', 'No data available to export');
            redirect(current_lang() . '/cash_disbursement/cash_disbursement_list', 'refresh');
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
            ->setTitle(lang('cash_disbursement_report_summary'))
            ->setSubject('Cash Disbursement Report Summary');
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
        header('Content-Disposition: attachment;filename="cash_disbursement_report_summary_' . date('Y-m-d') . '.xls"');
        header('Cache-Control: max-age=0');
        $objWriter = PHPExcel_IOFactory::createWriter($objPHPExcel, 'Excel5');
        $objWriter->save('php://output');
        exit();
    }

    /**
     * Report Details: Line-by-line detail grouped by transaction, trial balance layout
     */
    function cash_disbursement_report_details() {
        $date_from = $this->input->get('date_from');
        $date_to = $this->input->get('date_to');
        $this->data['date_from'] = $date_from;
        $this->data['date_to'] = $date_to;
        $this->data['details'] = $this->cash_disbursement_model->get_account_details($date_from, $date_to);
        $this->data['title'] = lang('cash_disbursement_report_details');
        $this->load->view('cash_disbursement/cash_disbursement_report_details', $this->data);
    }

    /**
     * Export Report Details to Excel (grouped by transaction, trial balance layout)
     */
    function cash_disbursement_report_details_export() {
        if (ob_get_level()) { ob_end_clean(); }
        while (@ob_end_clean());
        $this->load->library('excel');
        $date_from = $this->input->get('date_from');
        $date_to = $this->input->get('date_to');
        $details = $this->cash_disbursement_model->get_account_details($date_from, $date_to);
        if (empty($details)) {
            $this->session->set_flashdata('warning', 'No data available to export');
            redirect(current_lang() . '/cash_disbursement/cash_disbursement_list', 'refresh');
            exit();
        }
        $grouped = array();
        foreach ($details as $row) {
            $key = $row->disburse_no;
            if (!isset($grouped[$key])) {
                $grouped[$key] = array('disburse_no' => $row->disburse_no, 'disburse_date' => $row->disburse_date, 'paid_to' => $row->paid_to, 'payment_method' => $row->payment_method, 'disburse_description' => isset($row->disburse_description) ? $row->disburse_description : '', 'lines' => array());
            }
            $grouped[$key]['lines'][] = $row;
        }
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->getProperties()->setCreator(company_info()->name)
            ->setTitle(lang('cash_disbursement_report_details'))
            ->setSubject('Cash Disbursement Report Details');
        $sheet = $objPHPExcel->setActiveSheetIndex(0);
        $sheet->setTitle('Report Details');
        $sheet->setCellValue('A1', lang('cash_disbursement_no'));
        $sheet->setCellValue('B1', lang('cash_disbursement_date'));
        $sheet->setCellValue('C1', lang('cash_disbursement_paid_to'));
        $sheet->setCellValue('D1', lang('cash_disbursement_payment_method'));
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
                $sheet->setCellValue('A' . $row, $txn['disburse_no']);
                $sheet->setCellValue('B' . $row, date('d-m-Y', strtotime($txn['disburse_date'])));
                $sheet->setCellValue('C' . $row, $txn['paid_to']);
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
        header('Content-Disposition: attachment;filename="cash_disbursement_report_details_' . date('Y-m-d') . '.xls"');
        header('Cache-Control: max-age=0');
        $objWriter = PHPExcel_IOFactory::createWriter($objPHPExcel, 'Excel5');
        $objWriter->save('php://output');
        exit();
    }

    /**
     * Create new cash disbursement
     */
    function cash_disbursement_create() {
        $this->data['title'] = lang('cash_disbursement_create');
        $this->load->model('loan_model');

        // Load payment methods early so create POST can resolve ID -> name.
        $this->load->model('payment_method_config_model');
        $payment_methods = $this->payment_method_config_model->get_all_payment_methods();
        $this->data['payment_methods'] = array();
        $this->data['payment_methods_by_id'] = array();
        foreach ($payment_methods as $method) {
            $this->data['payment_methods'][$method->id] = $method->name;
            $this->data['payment_methods_by_id'][$method->id] = $method;
            if (strtolower(trim($method->name)) === 'cash') {
                $this->data['default_cash_id'] = $method->id;
            }
        }
        
        // Form validation rules
        $this->form_validation->set_rules('disburse_date', lang('cash_disbursement_date'), 'required');
        $this->form_validation->set_rules('disburse_no', lang('cash_disbursement_no'), 'required|callback_check_disburse_no');
        $this->form_validation->set_rules('paid_to_type', lang('cash_disbursement_paid_to_type'), 'required');
        $this->form_validation->set_rules('paid_to', lang('cash_disbursement_paid_to'), 'required');
        $cancelled = $this->input->post('cancelled') == '1';
        $this->form_validation->set_rules('payment_method', lang('cash_disbursement_payment_method'), 'required');
        $this->form_validation->set_rules('description', lang('cash_disbursement_description'), 'required');
        if (!$cancelled) {
            $this->form_validation->set_rules('account[]', lang('cash_disbursement_account'), 'required');
        }

        $gl_lock_block = false;
        if ($this->input->post('disburse_date')) {
            $lock_msg = function_exists('gl_reject_closed_date')
                ? gl_reject_closed_date(date('Y-m-d', strtotime($this->input->post('disburse_date'))))
                : false;
            if ($lock_msg) {
                $this->data['warning'] = $lock_msg;
                $gl_lock_block = true;
            }
        }

        if ($this->form_validation->run() == TRUE && !$gl_lock_block) {
            $paid_to_type = $this->_normalize_paid_to_type($this->input->post('paid_to_type'));
            $loan_release_lid = '';
            if ($paid_to_type === 'loan_release') {
                $loan_release_lid = trim((string) $this->input->post('loan_release_lid'));
            }
            // Convert payment method ID to name
            $payment_method_id = $this->input->post('payment_method');
            $payment_method_name = '';
            if (!empty($payment_method_id) && isset($this->data['payment_methods_by_id'][$payment_method_id])) {
                $payment_method_name = $this->data['payment_methods_by_id'][$payment_method_id]->name;
            } else {
                // Fallback: use posted value if ID lookup fails (for backward compatibility)
                $payment_method_name = $payment_method_id;
            }
            
            // Prepare disbursement data
            $disburse_data = array(
                'disburse_no' => $this->input->post('disburse_no'),
                'disburse_date' => date('Y-m-d', strtotime($this->input->post('disburse_date'))),
                'paid_to' => $this->input->post('paid_to'),
                'paid_to_type' => $paid_to_type,
                'payment_method' => $payment_method_name,
                'cheque_no' => $this->input->post('cheque_no'),
                'bank_name' => $this->input->post('bank_name'),
                'description' => $this->input->post('description'),
                'total_amount' => 0,
                'cancelled' => $cancelled ? 1 : 0,
                'loan_release_lid' => ($paid_to_type === 'loan_release' && $loan_release_lid !== '') ? $loan_release_lid : null,
                'createdby' => current_user()->id,
                'PIN' => current_user()->PIN,
                'created_at' => date('Y-m-d H:i:s')
            );

            // Get line items (skip when cancelled - just record document reference)
            $line_items = array();
            $total_debit = 0;
            $total_credit = 0;
            $posted_lines = array();
            if (!$cancelled) {
                $accounts = $this->input->post('account');
                $debits = $this->input->post('debit');
                $credits = $this->input->post('credit');
                if (is_array($accounts)) {
                    foreach ($accounts as $key => $account) {
                        $debit = isset($debits[$key]) ? floatval(str_replace(',', '', $debits[$key])) : 0;
                        $credit = isset($credits[$key]) ? floatval(str_replace(',', '', $credits[$key])) : 0;
                        if (!empty($account) && ($debit > 0 || $credit > 0)) {
                            $line_items[] = $this->_cd_posted_line($key, $account, $debit, $credit);
                            $total_debit += $debit;
                            $total_credit += $credit;
                        }
                    }
                }
            }
            $posted_lines = $line_items;
            if (!$cancelled && $paid_to_type === 'loan_release') {
                if ($loan_release_lid === '') {
                    $this->data['warning'] = lang('cash_disbursement_loan_release_required');
                } else {
                    $release = $this->loan_model->get_pending_release($loan_release_lid, current_user()->PIN);
                    if (!$release) {
                        $this->data['warning'] = lang('cash_disbursement_release_not_found');
                    } elseif ($this->loan_model->release_has_pending_waiver($loan_release_lid, current_user()->PIN)) {
                        // A waiver on this release has not been approved yet. Posting
                        // now would recognise a concession nobody signed off on.
                        $this->data['warning'] = lang('loan_waiver_pending_block');
                    } else {
                        $draft_items = $this->loan_model->get_disbursement_gl_items($loan_release_lid, current_user()->PIN);
                        $this->load->helper('loan_restructure');
                        if (!empty($draft_items) && restructure_document_from_lines($draft_items) === 'cash_receipt') {
                            $this->data['warning'] = lang('loan_restructure_use_receipt');
                        } elseif (!empty($release->cash_receipt_id)) {
                            $this->data['warning'] = lang('loan_restructure_use_receipt');
                        }
                        if (empty($this->data['warning']) && !empty($release->offset_loan_ids)) {
                            $offset_ids = json_decode($release->offset_loan_ids, true);
                            if (is_array($offset_ids)) {
                                $this->load->model('cash_receipt_model');
                                foreach ($offset_ids as $old_lid) {
                                    $pending_receipt = $this->cash_receipt_model->get_unposted_loan_repayment_for_loan($old_lid);
                                    if ($pending_receipt) {
                                        $this->data['warning'] = sprintf(lang('loan_repay_pending_cash_receipt'), $pending_receipt->receipt_no);
                                        break;
                                    }
                                }
                            }
                        }
                        if (empty($this->data['warning']) && !empty($draft_items)) {
                            $line_items = array();
                            $total_debit = 0;
                            $total_credit = 0;
                            foreach ($draft_items as $item) {
                                $debit = isset($item['debit']) ? floatval($item['debit']) : 0;
                                $credit = isset($item['credit']) ? floatval($item['credit']) : 0;
                                if (empty($item['account']) || ($debit <= 0 && $credit <= 0)) {
                                    continue;
                                }
                                $line_items[] = array(
                                    'account' => $item['account'],
                                    'debit' => $debit,
                                    'credit' => $credit,
                                    'amount' => $debit + $credit,
                                    'description' => isset($item['description']) ? $item['description'] : '',
                                    'savings_account' => isset($item['savings_account']) ? $item['savings_account'] : '',
                                    'link_type' => isset($item['link_type']) ? $item['link_type'] : '',
                                    'member_pid' => isset($item['member_pid']) ? $item['member_pid'] : '',
                                    'member_id' => isset($item['member_id']) ? $item['member_id'] : '',
                                );
                                $total_debit += $debit;
                                $total_credit += $credit;
                            }
                        }
                        if (empty($disburse_data['description'])) {
                            $disburse_data['description'] = 'Loan Release ' . $loan_release_lid;
                        }
                    }
                }
            }
            if (!$cancelled && !empty($posted_lines)) {
                $this->load->helper('cash_disbursement_sl');
                $line_items = cd_sl_overlay_links($line_items, $posted_lines);
            }
            if (empty($this->data['warning'])) {
                list($sl_error, $prepared_lines, $member_pid, $member_id) = $this->_cd_apply_sl($line_items, $paid_to_type, $loan_release_lid, $cancelled);
                if ($sl_error !== '') {
                    $this->data['warning'] = $sl_error;
                } else {
                    $line_items = $prepared_lines;
                    $disburse_data['member_pid'] = $member_pid !== '' ? $member_pid : null;
                    $disburse_data['member_id'] = $member_id !== '' ? $member_id : null;
                }
            }
            $disburse_data['total_amount'] = max($total_debit, $total_credit);

            // Create cash disbursement
            $disburse_id = empty($this->data['warning']) ? $this->cash_disbursement_model->create_cash_disbursement($disburse_data, $line_items) : false;
            
            if ($disburse_id) {
                $this->session->set_flashdata('message', lang('cash_disbursement_create_success'));
                redirect(current_lang() . '/cash_disbursement/cash_disbursement_view/' . encode_id($disburse_id), 'refresh');
            } else if (empty($this->data['warning'])) {
                $this->data['warning'] = lang('cash_disbursement_create_fail');
            }
        }

        // Get next disbursement number
        $this->data['next_disburse_no'] = $this->cash_disbursement_model->get_next_disburse_no();
        
        // Get account list for dropdown
        $this->data['account_list'] = $this->finance_model->account_chart_by_accounttype();
        $this->data['selected_release_lid'] = set_value('loan_release_lid');
        $this->data['selected_paid_to_type'] = set_value('paid_to_type');
        list($form_pid, $form_mid) = $this->_cd_member_ids(
            $this->_normalize_paid_to_type($this->data['selected_paid_to_type']),
            trim((string) $this->data['selected_release_lid'])
        );
        $this->_cd_assign_sl_form($form_pid, $form_mid);

        $this->data['content'] = 'cash_disbursement/cash_disbursement_form';
        $this->load->view('template', $this->data);
    }

    /**
     * Edit existing cash disbursement
     */
    function cash_disbursement_edit($id) {
        $this->data['id'] = $id;
        $id = decode_id($id);
        $this->load->model('loan_model');
        
        $this->data['title'] = lang('cash_disbursement_edit');
        
        // Get disbursement data
        $disburse = $this->cash_disbursement_model->get_cash_disbursement($id);
        
        if (!$disburse) {
            $this->session->set_flashdata('warning', lang('cash_disbursement_not_found'));
            redirect(current_lang() . '/cash_disbursement/cash_disbursement_list', 'refresh');
        }
        
        if ($this->cash_disbursement_model->is_disbursement_posted_to_gl($id)) {
            $this->session->set_flashdata(
                'warning',
                lang('cash_disbursement_cannot_edit_posted') . ' Use Void GL Posting on the view page first if this posting was incomplete.'
            );
            redirect(current_lang() . '/cash_disbursement/cash_disbursement_view/' . encode_id($id), 'refresh');
        }

        // Rebuild missing JE lines (unposted only) so edit/repost has a complete journal.
        $this->cash_disbursement_model->repair_missing_journal_entry_items($id);

        // Load payment methods early so edit POST can resolve ID -> name.
        $this->load->model('payment_method_config_model');
        $payment_methods = $this->payment_method_config_model->get_all_payment_methods();
        $this->data['payment_methods'] = array();
        $this->data['payment_methods_by_id'] = array();
        $this->data['payment_method_id_by_name'] = array();
        foreach ($payment_methods as $method) {
            $this->data['payment_methods'][$method->id] = $method->name;
            $this->data['payment_methods_by_id'][$method->id] = $method;
            $this->data['payment_method_id_by_name'][strtolower(trim($method->name))] = $method->id;
        }
        if (!empty($disburse->payment_method)) {
            $saved_method_lower = strtolower(trim($disburse->payment_method));
            if (!isset($this->data['payment_method_id_by_name'][$saved_method_lower])) {
                $temp_id = -999;
                $this->data['payment_methods'][$temp_id] = $disburse->payment_method;
            }
        }
        
        // Form validation rules
        $this->form_validation->set_rules('disburse_date', lang('cash_disbursement_date'), 'required');
        $this->form_validation->set_rules('disburse_no', lang('cash_disbursement_no'), 'required');
        $this->form_validation->set_rules('paid_to_type', lang('cash_disbursement_paid_to_type'), 'required');
        $this->form_validation->set_rules('paid_to', lang('cash_disbursement_paid_to'), 'required');
        $this->form_validation->set_rules('payment_method', lang('cash_disbursement_payment_method'), 'required');
        $this->form_validation->set_rules('description', lang('cash_disbursement_description'), 'required');
        
        // Check if cancelled
        $cancelled = $this->input->post('cancelled') == '1';
        if (!$cancelled) {
            $this->form_validation->set_rules('account[]', lang('cash_disbursement_account'), 'required');
        }

        $gl_lock_block = false;
        if ($this->input->post('disburse_date')) {
            $lock_msg = function_exists('gl_reject_closed_date')
                ? gl_reject_closed_date(date('Y-m-d', strtotime($this->input->post('disburse_date'))))
                : false;
            if ($lock_msg) {
                $this->data['warning'] = $lock_msg;
                $gl_lock_block = true;
            }
        }

        if ($this->form_validation->run() == TRUE && !$gl_lock_block) {
            $paid_to_type = $this->_normalize_paid_to_type($this->input->post('paid_to_type'));
            $loan_release_lid = '';
            if ($paid_to_type === 'loan_release') {
                $loan_release_lid = trim((string) $this->input->post('loan_release_lid'));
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
            if (empty($payment_method_name) && !empty($disburse->payment_method)) {
                $payment_method_name = trim((string) $disburse->payment_method);
            }
            if (empty($payment_method_name)) {
                $payment_method_name = 'Cash';
            }
            // Prepare disbursement data
            $disburse_data = array(
                'disburse_no' => $this->input->post('disburse_no'),
                'disburse_date' => date('Y-m-d', strtotime($this->input->post('disburse_date'))),
                'paid_to' => $this->input->post('paid_to'),
                'paid_to_type' => $paid_to_type,
                'payment_method' => $payment_method_name,
                'cheque_no' => $this->input->post('cheque_no'),
                'bank_name' => $this->input->post('bank_name'),
                'description' => $this->input->post('description'),
                'total_amount' => 0,
                'cancelled' => $cancelled ? 1 : 0,
                'loan_release_lid' => ($paid_to_type === 'loan_release' && $loan_release_lid !== '') ? $loan_release_lid : null,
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
                if (is_array($accounts)) {
                    foreach ($accounts as $key => $account) {
                        $debit = isset($debits[$key]) ? floatval(str_replace(',', '', $debits[$key])) : 0;
                        $credit = isset($credits[$key]) ? floatval(str_replace(',', '', $credits[$key])) : 0;
                        if (!empty($account) && ($debit > 0 || $credit > 0)) {
                            $line_items[] = $this->_cd_posted_line($key, $account, $debit, $credit);
                            $total_debit += $debit;
                            $total_credit += $credit;
                        }
                    }
                }
            }
            $can_save = true;
            if (!$cancelled && $paid_to_type === 'loan_release') {
                if ($loan_release_lid === '') {
                    $this->data['warning'] = lang('cash_disbursement_loan_release_required');
                    $can_save = false;
                } else {
                    $release = $this->loan_model->get_pending_release($loan_release_lid, current_user()->PIN);
                    if (!$release) {
                        $this->data['warning'] = lang('cash_disbursement_release_not_found');
                        $can_save = false;
                    } elseif ($this->loan_model->release_has_pending_waiver($loan_release_lid, current_user()->PIN)) {
                        $this->data['warning'] = lang('loan_waiver_pending_block');
                        $can_save = false;
                    } else {
                        // Keep cashier edits. Subsidiary-ledger links are synced after validation.
                    }
                }
            }
            if ($can_save && empty($this->data['warning'])) {
                list($sl_error, $prepared_lines, $member_pid, $member_id) = $this->_cd_apply_sl($line_items, $paid_to_type, $loan_release_lid, $cancelled);
                if ($sl_error !== '') {
                    $this->data['warning'] = $sl_error;
                    $can_save = false;
                } else {
                    $line_items = $prepared_lines;
                    $disburse_data['member_pid'] = $member_pid !== '' ? $member_pid : null;
                    $disburse_data['member_id'] = $member_id !== '' ? $member_id : null;
                    if (!$cancelled && $paid_to_type === 'loan_release' && $loan_release_lid !== '') {
                        $this->loan_model->save_disbursement_gl_items(
                            $loan_release_lid,
                            current_user()->PIN,
                            $line_items
                        );
                    }
                }
            }
            
            if ($can_save) {
                $disburse_data['total_amount'] = max($total_debit, $total_credit);

                // Update cash disbursement
                $result = $this->cash_disbursement_model->update_cash_disbursement($id, $disburse_data, $line_items);
                
                if ($result) {
                    $this->session->set_flashdata('message', lang('cash_disbursement_update_success'));
                    redirect(current_lang() . '/cash_disbursement/cash_disbursement_view/' . encode_id($id), 'refresh');
                } else {
                    $detail = trim((string) $this->cash_disbursement_model->last_error);
                    $this->data['warning'] = lang('cash_disbursement_update_fail') . ($detail !== '' ? ': ' . $detail : '');
                }
            }
        }

        $this->data['disburse'] = $disburse;
        $this->data['line_items'] = $this->cash_disbursement_model->get_line_items_for_edit($id);
        $this->data['selected_release_lid'] = set_value('loan_release_lid', !empty($disburse->loan_release_lid) ? $disburse->loan_release_lid : '');
        $this->data['selected_paid_to_type'] = set_value('paid_to_type', $this->_resolve_paid_to_type($disburse));
        list($form_pid, $form_mid) = $this->_cd_member_ids(
            $this->_normalize_paid_to_type($this->data['selected_paid_to_type']),
            trim((string) $this->data['selected_release_lid']),
            !empty($disburse->member_pid) ? $disburse->member_pid : '',
            !empty($disburse->member_id) ? $disburse->member_id : ''
        );
        $this->_cd_assign_sl_form($form_pid, $form_mid);
        
        // Get account list for dropdown
        $this->data['account_list'] = $this->finance_model->account_chart_by_accounttype();

        $this->data['content'] = 'cash_disbursement/cash_disbursement_edit';
        $this->load->view('template', $this->data);
    }

    /**
     * View cash disbursement details
     */
    function cash_disbursement_view($id) {
        $this->data['id'] = $id;
        $id = decode_id($id);
        
        $this->data['title'] = lang('cash_disbursement_view');
        
        // Get disbursement data
        $disburse = $this->cash_disbursement_model->get_cash_disbursement($id);
        
        if (!$disburse) {
            $this->session->set_flashdata('warning', lang('cash_disbursement_not_found'));
            redirect(current_lang() . '/cash_disbursement/cash_disbursement_list', 'refresh');
        }
        
        // Lookup payment method name if stored as ID
        if (!empty($disburse->payment_method) && is_numeric($disburse->payment_method)) {
            $this->load->model('payment_method_config_model');
            $pm = $this->db->query('SELECT name FROM paymentmenthod WHERE id = ? AND PIN = ? LIMIT 1', array((int)$disburse->payment_method, current_user()->PIN))->row();
            if ($pm) {
                $disburse->payment_method_display = $pm->name;
            } else {
                $disburse->payment_method_display = $disburse->payment_method;
            }
        } else {
            $disburse->payment_method_display = $disburse->payment_method;
        }
        
        $journal_id = $this->cash_disbursement_model->get_journal_entry_id_for_disbursement($id);
        $disburse->journal_entry_id = $journal_id;
        $disburse->is_posted_to_gl = $journal_id ? $this->finance_model->is_journal_entry_posted_to_gl($journal_id) : false;
        $this->data['disburse'] = $disburse;
        if (!empty($disburse->loan_release_lid)) {
            $this->load->model('loan_model');
            $this->data['linked_release'] = $this->loan_model->loan_info($disburse->loan_release_lid)->row();
        }
        $this->data['line_items'] = $this->cash_disbursement_model->get_disburse_items($id);
        $this->data['accounting_entries'] = $this->cash_disbursement_model->get_journal_entries_by_disbursement($id);
        
        $this->data['content'] = 'cash_disbursement/cash_disbursement_view';
        $this->load->view('template', $this->data);
    }

    /**
     * Print cash disbursement
     */
    function cash_disbursement_print($id) {
        $id = decode_id($id);
        
        $this->data['title'] = lang('cash_disbursement');
        
        // Get disbursement data
        $disburse = $this->cash_disbursement_model->get_cash_disbursement($id);
        
        if (!$disburse) {
            $this->session->set_flashdata('warning', lang('cash_disbursement_not_found'));
            redirect(current_lang() . '/cash_disbursement/cash_disbursement_list', 'refresh');
        }
        
        $this->data['disburse'] = $disburse;
        $this->data['line_items'] = $this->cash_disbursement_model->get_disburse_items($id);
        
        $this->load->view('cash_disbursement/print/cash_disbursement_print', $this->data);
    }

    /**
     * Delete cash disbursement
     */
    function cash_disbursement_delete($id) {
        $id = decode_id($id);
        
        if ($this->cash_disbursement_model->is_disbursement_posted_to_gl($id)) {
            $this->session->set_flashdata('warning', lang('cash_disbursement_cannot_delete_posted'));
            redirect(current_lang() . '/cash_disbursement/cash_disbursement_list', 'refresh');
            return;
        }
        
        // Delete disbursement
        $result = $this->cash_disbursement_model->delete_cash_disbursement($id);
        
        if ($result) {
            $this->session->set_flashdata('message', lang('cash_disbursement_delete_success'));
        } else {
            $detail = trim((string) $this->cash_disbursement_model->last_error);
            $this->session->set_flashdata('warning', lang('cash_disbursement_delete_fail') . ($detail !== '' ? ': ' . $detail : ''));
        }
        
        redirect(current_lang() . '/cash_disbursement/cash_disbursement_list', 'refresh');
    }

    /**
     * Export cash disbursements to Excel
     */
    function cash_disbursement_export() {
        // Clear ALL output buffers first
        if (ob_get_level()) {
            ob_end_clean();
        }
        while (@ob_end_clean());
        
        // Load Excel library
        $this->load->library('excel');
        
        $date_from = $this->input->get('date_from');
        $date_to = $this->input->get('date_to');
        $cash_disbursements = $this->cash_disbursement_model->get_cash_disbursements(null, null, $date_from, $date_to)->result();
        
        if (empty($cash_disbursements)) {
            if (ob_get_level()) {
                ob_end_clean();
            }
            $this->session->set_flashdata('warning', 'No data available to export');
            redirect(current_lang() . '/cash_disbursement/cash_disbursement_list', 'refresh');
            exit();
        }
        
        // Create new PHPExcel object
        $objPHPExcel = new PHPExcel();
        
        // Set document properties
        $objPHPExcel->getProperties()->setCreator(company_info()->name)
                                     ->setTitle("Cash Disbursements")
                                     ->setSubject("Cash Disbursements Export")
                                     ->setDescription("Cash Disbursements exported from " . company_info()->name);
        
        // Set active sheet
        $objPHPExcel->setActiveSheetIndex(0);
        $sheet = $objPHPExcel->getActiveSheet();
        
        // Set sheet title
        $sheet->setTitle('Cash Disbursements');
        
        // Add header row
        $sheet->setCellValue('A1', 'Disbursement No');
        $sheet->setCellValue('B1', 'Date');
        $sheet->setCellValue('C1', 'Paid To');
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
        foreach ($cash_disbursements as $disburse) {
            $sheet->setCellValue('A' . $row, $disburse->disburse_no);
            $sheet->setCellValue('B' . $row, date('d-m-Y', strtotime($disburse->disburse_date)));
            $sheet->setCellValue('C' . $row, $disburse->paid_to);
            $sheet->setCellValue('D' . $row, $disburse->payment_method);
            $sheet->setCellValue('E' . $row, $disburse->description);
            $sheet->setCellValue('F' . $row, number_format($disburse->total_amount, 2));
            $row++;
        }
        
        // Auto-size columns
        foreach (range('A', 'F') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
        
        // Set headers for download
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="cash_disbursements_' . date('Y-m-d') . '.xls"');
        header('Cache-Control: max-age=0');
        
        // Write file
        $objWriter = PHPExcel_IOFactory::createWriter($objPHPExcel, 'Excel5');
        $objWriter->save('php://output');
        exit();
    }

    /**
     * Search members for cash disbursement form (paid_to)
     * Returns JSON response with member data
     */
    function member_sl_options() {
        $pid = trim((string) $this->input->get('pid'));
        $member_id = trim((string) $this->input->get('member_id'));
        $lid = trim((string) $this->input->get('lid'));
        echo json_encode($this->cash_disbursement_model->member_sl_state($pid, $member_id, $lid));
    }

    function search_member() {
        $key = trim($this->input->get('key'));
        $limit = 20;
        $start = 0;
        
        $status = array();
        
        if (empty($key)) {
            $status['success'] = 'N';
            $status['error'] = lang('cash_disbursement_search_keyword_required');
            echo json_encode($status);
            return;
        }
        
        $members = $this->member_model->search_member($key, 1, 1, $limit, $start);
        
        if (!empty($members)) {
            $status['success'] = 'Y';
            $status['data'] = array();
            
            foreach ($members as $member) {
                $status['data'][] = array(
                    'PID' => $member->PID,
                    'member_id' => $member->member_id,
                    'fullname' => trim($member->firstname . ' ' . $member->middlename . ' ' . $member->lastname),
                    'firstname' => $member->firstname,
                    'middlename' => $member->middlename,
                    'lastname' => $member->lastname
                );
            }
        } else {
            $status['success'] = 'N';
            $status['error'] = lang('cash_disbursement_no_members_found');
        }
        
        echo json_encode($status);
    }

    function pending_loan_releases() {
        $pid = trim((string) $this->input->get('pid'));
        $status = array('success' => 'N', 'error' => lang('cash_disbursement_release_not_found'));
        if ($pid === '') {
            echo json_encode($status);
            return;
        }
        $this->load->model('loan_model');
        $rows = $this->loan_model->get_member_pending_releases($pid);
        if (!empty($rows)) {
            $this->load->helper('loan_restructure');
            $payable = array();
            foreach ($rows as $row) {
                $items = isset($row->line_items) ? $row->line_items : array();
                if (restructure_document_from_lines($items) === 'cash_receipt') {
                    continue;
                }
                $payable[] = $row;
            }
            $rows = $payable;
        }
        if (!empty($rows)) {
            $status['success'] = 'Y';
            $status['data'] = $rows;
            unset($status['error']);
        }
        echo json_encode($status);
    }

    /**
     * List / search Loan Release Pending records (Paid To → Loan Release).
     * Empty key returns all pending releases for display.
     */
    function search_pending_loan_releases() {
        $key = trim((string) $this->input->get('key'));
        $cd_id = (int) $this->input->get('cash_disbursement_id');
        $status = array('success' => 'N', 'error' => lang('cash_disbursement_no_pending_releases'));
        $this->load->model('loan_model');
        $include_draft_for = $cd_id > 0 ? $cd_id : null;
        $rows = $this->loan_model->search_pending_releases($key, 50, $include_draft_for);
        // Create path must never surface draft/paid rows — keep pending only when not editing a linked CD.
        if ($include_draft_for === null && !empty($rows)) {
            $filtered = array();
            foreach ($rows as $row) {
                if (isset($row->release_status) && strtolower((string) $row->release_status) === 'pending') {
                    $filtered[] = $row;
                }
            }
            $rows = $filtered;
        }
        if (!empty($rows)) {
            $this->load->helper('loan_restructure');
            $payable = array();
            foreach ($rows as $row) {
                $items = isset($row->line_items) ? $row->line_items : array();
                if (restructure_document_from_lines($items) === 'cash_receipt') {
                    continue;
                }
                $payable[] = $row;
            }
            $rows = $payable;
        }
        if (!empty($rows)) {
            $status['success'] = 'Y';
            $status['data'] = $rows;
            unset($status['error']);
        }
        echo json_encode($status);
    }

    function search_supplier() {
        $key = trim((string) $this->input->get('key'));
        $status = array('success' => 'N', 'error' => lang('cash_disbursement_no_suppliers_found'));
        if (strlen($key) < 2) {
            $status['error'] = lang('cash_disbursement_search_min_chars');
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
        $status = array('success' => 'N', 'error' => lang('cash_disbursement_no_customers_found'));
        if (strlen($key) < 2) {
            $status['error'] = lang('cash_disbursement_search_min_chars');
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
     * Check if disbursement number already exists
     */
    function check_disburse_no($disburse_no) {
        $id = $this->input->post('id');
        
        if ($this->cash_disbursement_model->disburse_no_exists($disburse_no, $id)) {
            $this->form_validation->set_message('check_disburse_no', lang('cash_disbursement_no_exists'));
            return FALSE;
        }
        return TRUE;
    }

    private function _normalize_paid_to_type($type) {
        $type = strtolower(trim((string) $type));
        $allowed = array('loan_release', 'member', 'supplier', 'customer', 'miscellaneous');
        if (!in_array($type, $allowed, true)) {
            return 'miscellaneous';
        }
        return $type;
    }

    private function _cd_posted_line($key, $account, $debit, $credit) {
        $descriptions = $this->input->post('line_description');
        $savings = $this->input->post('savings_account');
        $links = $this->input->post('link_type');
        $pids = $this->input->post('line_member_pid');
        $mids = $this->input->post('line_member_id');
        return array(
            'account' => $account,
            'debit' => $debit,
            'credit' => $credit,
            'amount' => $debit + $credit,
            'description' => (is_array($descriptions) && isset($descriptions[$key])) ? $descriptions[$key] : '',
            'savings_account' => (is_array($savings) && isset($savings[$key])) ? trim((string) $savings[$key]) : '',
            'link_type' => (is_array($links) && isset($links[$key])) ? trim((string) $links[$key]) : '',
            'member_pid' => (is_array($pids) && isset($pids[$key])) ? trim((string) $pids[$key]) : '',
            'member_id' => (is_array($mids) && isset($mids[$key])) ? trim((string) $mids[$key]) : '',
        );
    }

    private function _cd_member_ids($paid_to_type, $loan_release_lid, $fallback_pid = '', $fallback_mid = '') {
        $pid = trim((string) $this->input->post('member_pid'));
        $mid = trim((string) $this->input->post('member_id'));
        if ($pid === '' && trim((string) $fallback_pid) !== '') {
            $pid = trim((string) $fallback_pid);
            $mid = trim((string) $fallback_mid);
        }
        if ($paid_to_type === 'loan_release' && trim((string) $loan_release_lid) !== '') {
            $loan = $this->db->query(
                'SELECT PID, member_id FROM loan_contract WHERE LID = ? AND PIN = ? LIMIT 1',
                array(trim((string) $loan_release_lid), current_user()->PIN)
            )->row();
            if ($loan) {
                $pid = trim((string) $loan->PID);
                $mid = isset($loan->member_id) ? trim((string) $loan->member_id) : $mid;
            }
        }
        return array($pid, $mid);
    }

    /**
     * @return array error message, prepared lines, member pid, member id
     */
    private function _cd_apply_sl($line_items, $paid_to_type, $loan_release_lid, $cancelled) {
        list($pid, $mid) = $this->_cd_member_ids($paid_to_type, $loan_release_lid);
        if ($cancelled) {
            return array('', $line_items, $pid, $mid);
        }
        $is_loan = ($paid_to_type === 'loan_release' && trim((string) $loan_release_lid) !== '');
        $name = trim((string) $this->input->post('paid_to'));
        $decision = $this->cash_disbursement_model->evaluate_member_lines(
            $line_items,
            $pid,
            $mid,
            $is_loan,
            false,
            false,
            $name,
            false
        );
        if ($decision['action'] === 'block') {
            $message = !empty($decision['errors'])
                ? implode(' ', $decision['errors'])
                : 'Subsidiary ledger link is missing.';
            return array($message, $line_items, $pid, $mid);
        }
        $prepared = isset($decision['lines']) ? $decision['lines'] : $line_items;
        return array('', $prepared, $pid, $mid);
    }

    private function _cd_assign_sl_form($pid, $member_id) {
        $this->data['selected_member_pid'] = $pid;
        $this->data['selected_member_id'] = $member_id;
        $this->data['sl_catalog'] = $this->cash_disbursement_model->sl_catalog_for_form();
        $this->data['sl_state'] = $this->cash_disbursement_model->member_sl_state($pid, $member_id, '');
    }

    private function _resolve_paid_to_type($disburse) {
        if ($disburse && !empty($disburse->paid_to_type)) {
            return $this->_normalize_paid_to_type($disburse->paid_to_type);
        }
        if ($disburse && !empty($disburse->loan_release_lid)) {
            return 'loan_release';
        }
        return 'miscellaneous';
    }
}
