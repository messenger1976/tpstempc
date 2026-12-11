<?php

/*
 * To change this template, choose Tools | Templates
 * and open the template in the editor.
 */

/**
 * Description of contribution
 *
 * @author miltone
 */
class Contribution extends CI_Controller {

    //put your code here

    function __construct() {
        parent::__construct();


        if (!$this->ion_auth->logged_in()) {
            //redirect them to the login page
            redirect('auth/login', 'refresh');
        }
        $this->form_validation->set_error_delimiters('<div class="error_message">', '</div>');

        $this->data['current_title'] = lang('page_contribution');
        $this->lang->load('member');
        $this->lang->load('finance');
        $this->load->model('finance_model');
        $this->load->model('member_model');
        $this->load->model('contribution_model');
        $this->load->model('setting_model');
    }

    function automatic_contribution_process() {
        $this->data['title'] = 'Automatic CBU Payment';
        $this->form_validation->set_rules('date_month', 'Months', 'required|valid_month');

        if ($this->form_validation->run() == TRUE) {
            $month = trim($this->input->post('date_month'));
            $exp = explode('-', $month);
            
            $selected = $exp[1] . $exp[0];
            $current = date('Ym');
            if ($selected <= $current) {
                $member_list = $this->member_model->member_basic_info()->result();
                foreach ($member_list as $key => $value) {
                    $monthly_contribution = 0;
                    $contr_setup = $this->db->get_where('contribution_settings', array('PID' => $value->PID))->row();
                    if ($contr_setup) {
                       
                        $monthly_contribution = $contr_setup->amount;
                    } else {
                        $contr_setup = $this->db->get('contribution_global')->row();
                        $monthly_contribution = $contr_setup->amount;
                    }

                    $this->contribution_model->contribution_transaction('CR', $value->PID, $value->member_id, $monthly_contribution, 'CASH', '', '', $selected, 1);
                }
                
                $this->data['message'] ='Payment process successfully';
            } else {
                $this->data['warning'] = 'Invalid month';
            }
        }

        $this->data['content'] = 'contribution/contribution_autmatic';
        $this->load->view('template', $this->data);
    }

    function contribute_setting() {
        $this->load->library('pagination');
        $this->data['title'] = lang('contribution_setting_list');

        if (!$this->ion_auth->logged_in()) {
            //redirect them to the login page
            redirect('auth/login', 'refresh');
        }


        if (isset($_GET['row_per_pg'])) {
            $this->session->set_userdata('PER_PAGE', $_GET['row_per_pg']);
        } else if (!$this->session->userdata('PER_PAGE')) {
            $this->session->set_userdata('PER_PAGE', 40);
        }

        $config["per_page"] = $this->session->userdata('PER_PAGE');

        $key = null;
        if ($this->input->post('key') && $this->input->post('key') != '') {
            $raw_key = trim($this->input->post('key'));
            if (strpos($raw_key, ' - ') !== false) {
                $explode = explode(' - ', $raw_key);
                $key = trim($explode[0]);
            } else {
                $explode = explode('-', $raw_key);
                $key = trim($explode[0]);
            }
        } else if ($this->input->get('key')) {
            $raw_key = trim($this->input->get('key'));
            if (strpos($raw_key, ' - ') !== false) {
                $explode = explode(' - ', $raw_key);
                $key = trim($explode[0]);
            } else if (strpos($raw_key, '==>') !== false) {
                $explode = explode('-', $raw_key);
                $key = trim($explode[0]);
            } else {
                $key = $raw_key;
            }
        }
        $this->data['key'] = $key;

        $status = null;
        if ($this->input->post('status') !== FALSE) {
            $post_status = $this->input->post('status');
            if ($post_status === '0' || $post_status === '1') {
                $status = $post_status;
            }
        } else if ($this->input->get('status') !== FALSE) {
            $get_status = $this->input->get('status');
            if ($get_status === '0' || $get_status === '1') {
                $status = $get_status;
            }
        }
        $this->data['status'] = $status;

        $query_params = array();
        if (!is_null($key) && $key != '') {
            $query_params['key'] = $key;
        }
        if (!is_null($status) && ($status === '0' || $status === '1')) {
            $query_params['status'] = $status;
        }

        $query_string = http_build_query($query_params);
        if ($query_string) {
            $config['suffix'] = '?' . $query_string;
            $config['first_url'] = site_url(current_lang() . '/contribution/contribute_setting/?' . $query_string);
        }


        $config["base_url"] = site_url(current_lang() . '/contribution/contribute_setting');
        $config["total_rows"] = $this->contribution_model->count_contribution_setting($key, $status);
        $config["uri_segment"] = 4;

        $config['full_tag_open'] = '<div class="pagination member-pagination">';
        $config['full_tag_close'] = '</div>';

        $config['num_tag_open'] = '<div class="link-pagination">';
        $config['num_tag_close'] = '</div>';

        $config['prev_tag_open'] = '<div class="link-pagination nav-btn">';
        $config['prev_tag_close'] = '</div>';

        $config['next_tag_open'] = '<div class="link-pagination nav-btn">';
        $config['next_tag_close'] = '</div>';

        $config['last_tag_open'] = '<div class="link-pagination nav-btn">';
        $config['last_tag_close'] = '</div>';

        $config['first_tag_open'] = '<div class="link-pagination nav-btn">';
        $config['first_tag_close'] = '</div>';

        $config['first_link'] = '&laquo;';
        $config['last_link'] = '&raquo;';
        $config['next_link'] = 'Next &rsaquo;';
        $config['prev_link'] = '&lsaquo; Prev';
        $config['cur_tag_open'] = '<div class="link-pagination current">';
        $config['cur_tag_close'] = '</div>';


        $config["num_links"] = 5;


        $this->pagination->initialize($config);
        $page = ($this->uri->segment(4) ? $this->uri->segment(4) : 0);
        $this->data['links'] = $this->pagination->create_links();
        $this->data['total_rows'] = $config["total_rows"];
        $this->data['page_start'] = $page;
        $this->data['per_page'] = $config["per_page"];

        $this->data['contribution_setting'] = $this->contribution_model->search_contribution_setting($key, $config["per_page"], $page, $status);


        $this->data['content'] = 'contribution/contribute_setting_list';
        $this->load->view('template', $this->data);
    }

    function masterfile_list() {
        if (!has_role(2, 'Contribution_masterfile_list')) {
            $this->session->set_flashdata('warning', lang('access_denied'));
            redirect(current_lang() . '/dashboard', 'refresh');
        }

        $this->load->library('pagination');
        $this->data['title'] = lang('contribution_masterfile_list');

        if (isset($_GET['row_per_pg'])) {
            $this->session->set_userdata('PER_PAGE', $_GET['row_per_pg']);
        } else if (!$this->session->userdata('PER_PAGE')) {
            $this->session->set_userdata('PER_PAGE', 40);
        }

        $config["per_page"] = $this->session->userdata('PER_PAGE');

        $key = null;
        if ($this->input->post('key') && $this->input->post('key') != '') {
            $raw_key = trim($this->input->post('key'));
            if (strpos($raw_key, ' - ') !== false) {
                $explode = explode(' - ', $raw_key);
                $key = trim($explode[0]);
            } else {
                $explode = explode('-', $raw_key);
                $key = trim($explode[0]);
            }
        } else if ($this->input->get('key')) {
            $raw_key = trim($this->input->get('key'));
            if (strpos($raw_key, ' - ') !== false) {
                $explode = explode(' - ', $raw_key);
                $key = trim($explode[0]);
            } else if (strpos($raw_key, '==>') !== false) {
                $explode = explode('-', $raw_key);
                $key = trim($explode[0]);
            } else {
                $key = $raw_key;
            }
        }
        $this->data['key'] = $key;

        $status = null;
        if ($this->input->post('status') !== FALSE) {
            $post_status = $this->input->post('status');
            if ($post_status === '0' || $post_status === '1') {
                $status = $post_status;
            }
        } else if ($this->input->get('status') !== FALSE) {
            $get_status = $this->input->get('status');
            if ($get_status === '0' || $get_status === '1') {
                $status = $get_status;
            }
        }
        $this->data['status'] = $status;

        $query_params = array();
        if (!is_null($key) && $key != '') {
            $query_params['key'] = $key;
        }
        if (!is_null($status) && ($status === '0' || $status === '1')) {
            $query_params['status'] = $status;
        }

        $query_string = http_build_query($query_params);
        if ($query_string) {
            $config['suffix'] = '?' . $query_string;
            $config['first_url'] = site_url(current_lang() . '/contribution/masterfile_list/?' . $query_string);
        }

        $config["base_url"] = site_url(current_lang() . '/contribution/masterfile_list');
        $config["total_rows"] = $this->contribution_model->count_masterfile_list($key, $status);
        $config["uri_segment"] = 4;

        $config['full_tag_open'] = '<div class="pagination member-pagination">';
        $config['full_tag_close'] = '</div>';
        $config['num_tag_open'] = '<div class="link-pagination">';
        $config['num_tag_close'] = '</div>';
        $config['prev_tag_open'] = '<div class="link-pagination nav-btn">';
        $config['prev_tag_close'] = '</div>';
        $config['next_tag_open'] = '<div class="link-pagination nav-btn">';
        $config['next_tag_close'] = '</div>';
        $config['last_tag_open'] = '<div class="link-pagination nav-btn">';
        $config['last_tag_close'] = '</div>';
        $config['first_tag_open'] = '<div class="link-pagination nav-btn">';
        $config['first_tag_close'] = '</div>';
        $config['first_link'] = '&laquo;';
        $config['last_link'] = '&raquo;';
        $config['next_link'] = 'Next &rsaquo;';
        $config['prev_link'] = '&lsaquo; Prev';
        $config['cur_tag_open'] = '<div class="link-pagination current">';
        $config['cur_tag_close'] = '</div>';
        $config["num_links"] = 5;

        $this->pagination->initialize($config);
        $page = ($this->uri->segment(4) ? $this->uri->segment(4) : 0);
        $this->data['links'] = $this->pagination->create_links();
        $this->data['total_rows'] = $config["total_rows"];
        $this->data['page_start'] = $page;
        $this->data['per_page'] = $config["per_page"];
        $this->data['masterfile_list'] = $this->contribution_model->search_masterfile_list($key, $config["per_page"], $page, $status);

        $this->data['content'] = 'contribution/masterfile_list';
        $this->load->view('template', $this->data);
    }

    function cbu_ledger_ajax() {
        if (!has_role(2, 'Contribution_masterfile_list')) {
            echo json_encode(array('success' => false, 'message' => lang('access_denied')));
            return;
        }

        $pid = trim((string) $this->input->post('pid'));
        $member_id = trim((string) $this->input->post('member_id'));

        if ($member_id === '') {
            echo json_encode(array('success' => false, 'message' => 'Member ID is required.'));
            return;
        }

        $member = $this->member_model->member_basic_info(null, ($pid !== '' ? $pid : null), $member_id)->row();
        $member_name = '';
        if ($member) {
            $member_name = trim($member->firstname . ' ' . $member->middlename . ' ' . $member->lastname);
            if ($pid === '' && isset($member->PID)) {
                $pid = $member->PID;
            }
        }

        $balance_row = $this->contribution_model->contribution_balance($pid, trim($member_id));
        $current_balance = ($balance_row && isset($balance_row->balance)) ? (float) $balance_row->balance : 0;

        $transactions = $this->contribution_model->cbu_ledger_transactions($member_id, $pid);
        // Batch-enrich legacy comments (Loan Disbursement LNxxx / Cash Disbursement CD-xxx).
        $this->load->helper('sl_comment');
        $comment_map = sl_comment_legacy_map($transactions);
        $rows = array();
        $running = 0;
        $total_debit = 0;
        $total_credit = 0;

        foreach ($transactions as $value) {
            $debit = (float) $value->debit;
            $credit = (float) $value->credit;
            if ($debit > 0) {
                $running -= $debit;
                $total_debit += $debit;
            } else if ($credit > 0) {
                $running += $credit;
                $total_credit += $credit;
            }
            $dt = explode(' ', $value->createdon);
            $description = trim($value->system_comment);
            if ($description === '' && isset($value->comment)) {
                $description = trim($value->comment);
            }
            if (!empty($value->paymethod)) {
                $description .= ($description !== '' ? ' [' . $value->paymethod . ']' : $value->paymethod);
            }
            $rows[] = array(
                'date' => isset($dt[0]) ? format_date($dt[0], FALSE) : '',
                'description' => $description,
                // Meaningful comment (Loan Release LN.. (Product) · LD-.. · CD-..) shown first;
                // 'description' (DEPOSIT [CASH DISBURSEMENT]) stays as the muted type/source tag.
                'comment' => sl_comment_rich(isset($value->comment) ? $value->comment : '', $comment_map),
                'debit' => $debit > 0 ? number_format($debit, 2) : '',
                'credit' => $credit > 0 ? number_format($credit, 2) : '',
                'balance' => number_format($running, 2),
            );
        }

        echo json_encode(array(
            'success' => true,
            'member_id' => $member_id,
            'pid' => $pid,
            'member_name' => $member_name,
            'current_balance' => number_format($current_balance, 2),
            'total_debit' => number_format($total_debit, 2),
            'total_credit' => number_format($total_credit, 2),
            'rows' => $rows,
        ));
    }

    function contribute_setting_create($id = null) {
        $this->data['title'] = lang('contribute_setting');
        $this->data['id'] = $id;
        $global_contribution = $this->setting_model->global_contribution_info();
        if (!is_null($id)) {
            $id = decode_id($id);
        }

        if ($this->input->post('open_balance')) {
            $initial = $this->input->post('open_balance');
            $_POST['open_balance'] = str_replace(',', '', $initial);
        }
        $this->form_validation->set_rules('pid', lang('member_pid'), 'required');
        $this->form_validation->set_rules('member_id', lang('member_member_id'), 'required');
        $this->form_validation->set_rules('contribution_source', lang('contribution_source'), 'required');
        $this->form_validation->set_rules('open_balance', lang('contribution_amount'), 'required|numeric');

        if ($this->form_validation->run() == TRUE) {

            // Handle member IDs with dashes (e.g., "2005-00173 - BRENDALOU SALES")
            $pid_value = trim($this->input->post('pid'));
            $member_id_value = trim($this->input->post('member_id'));
            
            // Extract PID - check for " - " separator first
            if (strpos($pid_value, ' - ') !== false) {
                $PID_initial = explode(' - ', $pid_value);
                $PID = trim($PID_initial[0]);
            } else if (preg_match('/^[\d\-]+/', $pid_value, $matches)) {
                $PID = trim($matches[0]);
            } else {
                $PID_initial = explode('-', $pid_value);
                $PID = trim($PID_initial[0]);
            }
            
            // Extract member_id - check for " - " separator first
            if (strpos($member_id_value, ' - ') !== false) {
                $member_id_initial = explode(' - ', $member_id_value);
                $member_id = trim($member_id_initial[0]);
            } else if (preg_match('/^[\d\-]+/', $member_id_value, $matches)) {
                $member_id = trim($matches[0]);
            } else {
                $member_id_initial = explode('-', $member_id_value);
                $member_id = trim($member_id_initial[0]);
            }
            $posting_date = date("Y-m-d",strtotime($this->input->post('posting_date')));
            $source = $this->input->post('contribution_source');
            $amount = trim($this->input->post('open_balance'));
            if ($global_contribution->amount <= $amount) {
                $info = array(
                    'PID' => $PID,
                    'member_id' => $member_id,
                    'contribute_source' => $source,
                    'posting_date' => $posting_date,
                    'amount' => $amount,
                    'createdby' => current_user()->id,
                    'PIN' => current_user()->PIN,
                );
                $accountdata = $this->contribution_model->contribution_setting($info, $id);
                if ($accountdata) {
                    $this->session->set_flashdata('message', lang('contribution_setting_success'));
                    redirect(current_lang() . '/contribution/contribute_setting_create/' . $this->data['id'], 'refresh');
                } else {
                    $this->data['warning'] = lang('contribution_setting_exist');
                }
            } else {
                $this->data['warning'] = lang('contribution_minimum_required') . ' ' . number_format($global_contribution->amount, 2);
            }
        }

        if (!is_null($id)) {
            $this->data['contr'] = $this->contribution_model->contribution_setting_info($id)->row();
        }
        $this->data['contribution_source_list'] = $this->contribution_model->contribution_source()->result();
        $this->data['content'] = 'contribution/setting_new_contribution';
        $this->load->view('template', $this->data);
    }

    function contribution_payment() {
        $this->data['title'] = lang('contribution_service');
        $this->data['paymenthod'] = $this->finance_model->paymentmenthod();
        if ($this->input->post('amount')) {
            $initial = $this->input->post('amount');
            $_POST['amount'] = str_replace(',', '', $initial);
        }
        $this->form_validation->set_rules('pid', lang('member_pid'), 'required');
        $this->form_validation->set_rules('member_id', lang('member_member_id'), 'required');
        $this->form_validation->set_rules('trans_type', lang('transaction_type'), 'required');
        $this->form_validation->set_rules('trans_date', lang('transaction_date'), 'required|valid_date');
        $this->form_validation->set_rules('amount', lang('amount'), 'required|numeric');
        $this->form_validation->set_rules('paymenthod', lang('paymentmethod'), 'required');
        $this->form_validation->set_rules('comment', lang('comment'), '');
        $check_number_received = '';
        if ($this->input->post('paymenthod')) {
            $is_cheque = $this->input->post('paymenthod');
            if ($is_cheque == 'CHEQUE') {
                $this->form_validation->set_rules('cheque', lang('cheque_no'), 'required');
                $check_number_received = trim($this->input->post('cheque'));
            }
        }
        if ($this->form_validation->run() == TRUE) {
            // Handle member IDs with dashes (e.g., "2005-00173 - BRENDALOU SALES")
            $pid_value = trim($this->input->post('pid'));
            $member_id_value = trim($this->input->post('member_id'));
            
            // Extract PID - check for " - " separator first
            if (strpos($pid_value, ' - ') !== false) {
                $PID_initial = explode(' - ', $pid_value);
                $pid = trim($PID_initial[0]);
            } else if (preg_match('/^[\d\-]+/', $pid_value, $matches)) {
                $pid = trim($matches[0]);
            } else {
                $PID_initial = explode('-', $pid_value);
                $pid = trim($PID_initial[0]);
            }
            
            // Extract member_id - check for " - " separator first
            if (strpos($member_id_value, ' - ') !== false) {
                $member_id_initial = explode(' - ', $member_id_value);
                $member_id = trim($member_id_initial[0]);
            } else if (preg_match('/^[\d\-]+/', $member_id_value, $matches)) {
                $member_id = trim($matches[0]);
            } else {
                $member_id_initial = explode('-', $member_id_value);
                $member_id = trim($member_id_initial[0]);
            }



            $trans_type = $this->input->post('trans_type');
            $trans_date = format_date(trim($this->input->post('trans_date'))) . ' ' . date('H:i:s');

            $comment = trim($this->input->post('comment'));
            $paymethod = trim($this->input->post('paymenthod'));
            $amount = trim($this->input->post('amount'));
            $customer_name = trim($this->input->post('customer_name'));
            $continue = true;
            if ($trans_type == 'DR') {
                $account_balance = $this->contribution_model->contribution_balance($pid, $member_id);
                if ($account_balance) {
                    $remaining = $account_balance->balance - $amount;
                    if ($remaining < 1) {
                        $continue = FALSE;
                    }
                } else {
                    $continue = FALSE;
                }
            }

            if ($continue) {
                //now finalize
                $receipt = $this->contribution_model->contribution_transaction($trans_type, $pid, $member_id, $amount, $paymethod, $comment, $check_number_received, '', 0, $trans_date);
                if ($receipt) {
                    $gl_result = $this->contribution_model->post_contribution_receipt_to_gl($receipt);
                    if (empty($gl_result['success'])) {
                        $this->session->set_flashdata('warning', isset($gl_result['message']) ? $gl_result['message'] : 'CBU saved but GL posting failed. Use Post to GL on the transaction list.');
                    }
                    $this->session->set_flashdata('next_customer', site_url(current_lang() . '/contribution/contribution_payment'));
                    $this->session->set_flashdata('next_customer_label', lang('next_deposit_withdrawal'));
                    redirect(current_lang() . '/contribution/receipt_view/' . $receipt, 'refresh');
                } else {
                    $this->data['warning'] = lang('transaction_fail');
                }
            } else {
                //insufficient balance
                //echo 'dddd';
                $this->data['warning'] = lang('insufficient_balance');
            }
        }
        $this->data['content'] = 'contribution/contribute';
        $this->load->view('template', $this->data);
    }

    function receipt_view($receipt) {
        $this->lang->load('setting');
        $trans = $this->contribution_model->get_transaction($receipt);
        if ($trans) {
            $this->data['title'] = lang('view_receipt');
            $this->data['trans'] = $trans;
            $this->data['content'] = 'contribution/receipt_contribute';
            $this->load->view('template', $this->data);
        } else {
            return show_error('Transaction id not exist..', 500, 'INVALID RECEIPT NUMBER');
        }
    }

    function print_receipt($receipt) {
        // Suppress PHP warnings/errors for TCPDF compatibility (PHP 7.3+ issues)
        $old_error_reporting = error_reporting(0);
        $old_display_errors = ini_set('display_errors', 0);
        
        // Start output buffering to prevent any output before PDF
        if (ob_get_level()) {
            ob_end_clean();
        }
        ob_start();
        
        $this->lang->load('setting');
        $trans = $this->contribution_model->get_transaction($receipt);
        if ($trans) {
            // Clear any output that might have been generated
            ob_clean();
            
            // Suppress warnings for TCPDF library
            @include 'include/receipt_contribution.php';
            
            // Restore settings
            error_reporting($old_error_reporting);
            if ($old_display_errors !== false) {
                ini_set('display_errors', $old_display_errors);
            }
            exit;
        } else {
            // Clean output buffer before showing error
            ob_end_clean();
            // Restore settings
            error_reporting($old_error_reporting);
            if ($old_display_errors !== false) {
                ini_set('display_errors', $old_display_errors);
            }
            return show_error('Transaction id not exist..', 500, 'INVALID RECEIPT NUMBER');
        }
    }

    function contribution_transaction() {
        $this->load->library('pagination');
        $this->data['title'] = lang('saving_transaction_search');

        if (isset($_GET['reset']) && $_GET['reset'] == '1') {
            $this->session->unset_userdata('contribution_transaction_key');
            $this->session->unset_userdata('contribution_transaction_from');
            $this->session->unset_userdata('contribution_transaction_upto');
            $this->session->unset_userdata('contribution_transaction_source');
            $this->session->unset_userdata('contribution_transaction_posted');
            redirect(current_lang() . '/contribution/contribution_transaction', 'refresh');
            return;
        }

        if (isset($_GET['row_per_pg'])) {
            $this->session->set_userdata('PER_PAGE', $_GET['row_per_pg']);
        } else if (!$this->session->userdata('PER_PAGE')) {
            $this->session->set_userdata('PER_PAGE', 30);
        }

        $config["per_page"] = $this->session->userdata('PER_PAGE');

        $key = null;
        $key1 = null;
        $from = null;
        $to = null;

        $extract_search_key = function ($raw) {
            $raw = trim((string) $raw);
            if ($raw === '') {
                return '';
            }
            if (strpos($raw, ' - ') !== false) {
                $parts = explode(' - ', $raw);
                return trim($parts[0]);
            }
            return $raw;
        };
        
        // Handle POST submission - save to session or clear if empty
        if (isset($_POST['key'])) {
            if ($_POST['key'] != '') {
                $key = $_POST['key'];
                $key1 = $extract_search_key($key);
                $this->session->set_userdata('contribution_transaction_key', $key);
            } else {
                // Clear session if empty value submitted
                $this->session->unset_userdata('contribution_transaction_key');
            }
        } else if (isset($_GET['key'])) {
            // GET parameter takes priority - use it even if empty
            if ($_GET['key'] != '') {
                $key = $_GET['key'];
                $key1 = $extract_search_key($key);
                $this->session->set_userdata('contribution_transaction_key', $key);
            } else {
                // Clear session if GET is empty
                $this->session->unset_userdata('contribution_transaction_key');
            }
        } else if ($this->session->userdata('contribution_transaction_key')) {
            // Use session value if no GET/POST
            $key = $this->session->userdata('contribution_transaction_key');
            $key1 = $extract_search_key($key);
        }

        // If Member ID is provided, ignore date filters
        // Otherwise, use date filters
        if (empty($key1) || $key1 == '0') {
            // Member ID is blank/empty, use date filters
            if (isset($_POST['from'])) {
                if ($_POST['from'] != '') {
                    $from = format_date($_POST['from']);
                    $this->session->set_userdata('contribution_transaction_from', format_date($_POST['from'], FALSE));
                } else {
                    // Clear session if empty value submitted and set default
                    $this->session->unset_userdata('contribution_transaction_from');
                    $from = date('Y-m-d');
                }
            } else if (isset($_GET['from'])) {
                // GET parameter takes priority - use it even if empty
                if ($_GET['from'] != '') {
                    $from = format_date($_GET['from']);
                    $this->session->set_userdata('contribution_transaction_from', format_date($_GET['from'], FALSE));
                } else {
                    // Clear session if GET is empty and set default
                    $this->session->unset_userdata('contribution_transaction_from');
                    $from = date('Y-m-d');
                }
            } else if ($this->session->userdata('contribution_transaction_from')) {
                // Use session value if no GET/POST
                $from = format_date($this->session->userdata('contribution_transaction_from'));
            } else {
                $from = date('Y-m-d');
            }

            if (isset($_POST['upto'])) {
                if ($_POST['upto'] != '') {
                    $upto = format_date($_POST['upto']);
                    $this->session->set_userdata('contribution_transaction_upto', format_date($_POST['upto'], FALSE));
                } else {
                    // Clear session if empty value submitted and set default
                    $this->session->unset_userdata('contribution_transaction_upto');
                    $upto = date('Y-m-d');
                }
            } else if (isset($_GET['upto'])) {
                // GET parameter takes priority - use it even if empty
                if ($_GET['upto'] != '') {
                    $upto = format_date($_GET['upto']);
                    $this->session->set_userdata('contribution_transaction_upto', format_date($_GET['upto'], FALSE));
                } else {
                    // Clear session if GET is empty and set default
                    $this->session->unset_userdata('contribution_transaction_upto');
                    $upto = date('Y-m-d');
                }
            } else if ($this->session->userdata('contribution_transaction_upto')) {
                // Use session value if no GET/POST
                $upto = format_date($this->session->userdata('contribution_transaction_upto'));
            } else {
                $upto = date('Y-m-d');
            }
        } else {
            // Member ID is provided, ignore date filters
            $from = null;
            $upto = null;
        }

        // Source Type filter
        $source_options = $this->contribution_model->contribution_source_filter_options();
        $source = 'all';
        if (isset($_POST['source_type'])) {
            $source = strtolower(trim((string) $_POST['source_type']));
            if (!isset($source_options[$source])) {
                $source = 'all';
            }
            $this->session->set_userdata('contribution_transaction_source', $source);
        } else if (isset($_GET['source_type'])) {
            $source = strtolower(trim((string) $_GET['source_type']));
            if (!isset($source_options[$source])) {
                $source = 'all';
            }
            $this->session->set_userdata('contribution_transaction_source', $source);
        } else if ($this->session->userdata('contribution_transaction_source')) {
            $source = strtolower(trim((string) $this->session->userdata('contribution_transaction_source')));
            if (!isset($source_options[$source])) {
                $source = 'all';
            }
        }

        // Posted? filter
        $posted_allowed = array('all' => 1, 'posted' => 1, 'unposted' => 1);
        $posted = 'all';
        if (isset($_POST['posted_filter'])) {
            $posted = strtolower(trim((string) $_POST['posted_filter']));
            if (!isset($posted_allowed[$posted])) {
                $posted = 'all';
            }
            $this->session->set_userdata('contribution_transaction_posted', $posted);
        } else if (isset($_GET['posted_filter'])) {
            $posted = strtolower(trim((string) $_GET['posted_filter']));
            if (!isset($posted_allowed[$posted])) {
                $posted = 'all';
            }
            $this->session->set_userdata('contribution_transaction_posted', $posted);
        } else if ($this->session->userdata('contribution_transaction_posted')) {
            $posted = strtolower(trim((string) $this->session->userdata('contribution_transaction_posted')));
            if (!isset($posted_allowed[$posted])) {
                $posted = 'all';
            }
        }

        $suffix_array = array();

        if (!is_null($key) && $key != '') {
            $suffix_array['key'] = $key;
        }

        if (!is_null($from) && $from != '') {
            $suffix_array['from'] = $from;
        }

        if (!is_null($upto) && $upto != '') {
            $suffix_array['upto'] = $upto;
        }

        if (!empty($source) && $source !== 'all') {
            $suffix_array['source_type'] = $source;
        }

        if (!empty($posted) && $posted !== 'all') {
            $suffix_array['posted_filter'] = $posted;
        }

        $this->data['jxy'] = $suffix_array;
        $this->data['source_type'] = $source;
        $this->data['posted_filter'] = $posted;
        $this->data['source_type_options'] = $source_options;

        if (count($suffix_array) > 0) {
            $query_string = http_build_query($suffix_array, '', '&');
            $config['suffix'] = '?' . $query_string;
            $config['first_url'] = site_url(current_lang() . '/contribution/contribution_transaction') . '?' . $query_string;
        }

        $config["base_url"] = site_url(current_lang() . '/contribution/contribution_transaction');
        $config["total_rows"] = $this->contribution_model->count_transaction($key1, $from, $upto, $source, $posted);
        $config["uri_segment"] = 4;

        $config['full_tag_open'] = '<div class="pagination member-pagination">';
        $config['full_tag_close'] = '</div>';

        $config['num_tag_open'] = '<div class="link-pagination">';
        $config['num_tag_close'] = '</div>';

        $config['prev_tag_open'] = '<div class="link-pagination nav-btn">';
        $config['prev_tag_close'] = '</div>';

        $config['next_tag_open'] = '<div class="link-pagination nav-btn">';
        $config['next_tag_close'] = '</div>';

        $config['last_tag_open'] = '<div class="link-pagination nav-btn">';
        $config['last_tag_close'] = '</div>';

        $config['first_tag_open'] = '<div class="link-pagination nav-btn">';
        $config['first_tag_close'] = '</div>';

        $config['first_link'] = '&laquo;';
        $config['last_link'] = '&raquo;';
        $config['next_link'] = 'Next &rsaquo;';
        $config['prev_link'] = '&lsaquo; Prev';
        $config['cur_tag_open'] = '<div class="link-pagination current">';
        $config['cur_tag_close'] = '</div>';


        $config["num_links"] = 5;


        $this->pagination->initialize($config);
        $page = ($this->uri->segment(4) ? $this->uri->segment(4) : 0);
        $this->data['links'] = $this->pagination->create_links();
        $this->data['total_rows'] = $config["total_rows"];
        $this->data['page_start'] = $page;
        $this->data['per_page'] = $config["per_page"];

        // Pass key1 (can be null if empty) and date filters
        $transactions = $this->contribution_model->search_transaction($key1, $from, $upto, $config["per_page"], $page, $source, $posted);
        if (is_array($transactions)) {
            foreach ($transactions as $trans) {
                $trans->transaction_source = $this->contribution_model->contribution_transaction_source($trans);
                $receipt = isset($trans->receipt) ? $trans->receipt : null;
                $comment_u = strtoupper(trim(isset($trans->comment) ? (string) $trans->comment : ''));
                $pay_u = strtoupper(trim(isset($trans->paymethod) ? (string) $trans->paymethod : ''));
                $is_beginning = (strpos($comment_u, 'BEGINNING BALANCE') !== FALSE);

                if ($is_beginning) {
                    // Beginning balance GL is keyed to contribution_settings, not the receipt
                    $trans->is_gl_posted = $this->contribution_model->is_contribution_beginning_balance_posted(
                        isset($trans->PID) ? $trans->PID : null,
                        isset($trans->member_id) ? $trans->member_id : null
                    );
                    $trans->can_post_to_gl = false;
                } else {
                    $trans->is_gl_posted = (!empty($receipt)) ? $this->contribution_model->is_contribution_receipt_posted_to_gl($receipt) : false;
                    $trans->can_post_to_gl = (!$trans->is_gl_posted
                        && strpos($comment_u, 'VOID') !== 0
                        && $pay_u !== 'JOURNAL'
                        && strpos($pay_u, 'JOURNAL') === FALSE
                        && strpos($pay_u, 'CASH RECEIPT') === FALSE
                        && strpos($pay_u, 'CASH DISBURSEMENT') === FALSE);
                }
            }
        } else {
            $transactions = array();
        }
        $this->data['transactionlist'] = $transactions;

        // Meaningful Comment column: batch-enrich legacy "Loan Disbursement LNxxx" comments.
        $this->load->helper('sl_comment');
        $this->data['sl_comment_map'] = sl_comment_legacy_map($transactions);

        $this->data['content'] = 'contribution/transaction_history';
        $this->load->view('template', $this->data);
    }

    function delete_transaction($receipt) {
        // Verify receipt is provided
        if (empty($receipt)) {
            $this->session->set_flashdata('warning', 'Invalid transaction receipt');
            redirect(current_lang() . '/contribution/contribution_transaction', 'refresh');
            return;
        }

        if ($this->contribution_model->is_contribution_receipt_posted_to_gl($receipt)) {
            $this->session->set_flashdata('warning', lang('contribution_gl_already_posted_delete'));
            redirect(current_lang() . '/contribution/contribution_transaction', 'refresh');
            return;
        }
        
        // Delete the transaction
        $result = $this->contribution_model->delete_transaction($receipt);
        
        if ($result) {
            $this->session->set_flashdata('message', 'Transaction deleted successfully');
        } else {
            $this->session->set_flashdata('warning', 'Failed to delete transaction. Transaction may not exist or you may not have permission.');
        }
        
        // Redirect back to transaction list
        redirect(current_lang() . '/contribution/contribution_transaction', 'refresh');
    }

    /**
     * Post a manual CBU Contribute receipt to the General Ledger.
     */
    function post_receipt_to_gl($receipt = null) {
        if (!$this->ion_auth->logged_in()) {
            redirect('auth/login', 'refresh');
        }

        if (!has_role(2, 'Contribution_transaction')) {
            $this->session->set_flashdata('warning', lang('access_denied'));
            redirect(current_lang() . '/contribution/contribution_transaction', 'refresh');
            return;
        }

        if (!$receipt) {
            $this->session->set_flashdata('warning', lang('invalid_receipt'));
            redirect(current_lang() . '/contribution/contribution_transaction', 'refresh');
            return;
        }

        $result = $this->contribution_model->post_contribution_receipt_to_gl($receipt);
        if (!empty($result['success'])) {
            $this->session->set_flashdata('message', isset($result['message']) ? $result['message'] : lang('contribution_gl_posted'));
        } else {
            $this->session->set_flashdata('warning', isset($result['message']) ? $result['message'] : lang('contribution_gl_post_failed'));
        }

        redirect(current_lang() . '/contribution/contribution_transaction', 'refresh');
    }

    function contribution_post_to_gl(){
        $this->load->model('contribution_model');
        $id = $this->input->post('id');
        $posted = $this->input->post('posted')?0:1;

        // Void / unpost posted beginning balance with reversing entry
        if ((string) $this->input->post('posted') === '1' || intval($this->input->post('posted')) === 1) {
            if (!has_role(2, 'void_transaction')) {
                echo json_encode(array(
                    'id' => $id,
                    'success' => 'N',
                    'message' => lang('access_denied'),
                    'posted' => 1,
                ));
                return;
            }
            $reason = trim((string) $this->input->post('void_reason'));
            $result = $this->contribution_model->void_contribution_beginning_balance($id, $reason);
            $status = array(
                'id' => $id,
                'success' => !empty($result['success']) ? 'Y' : 'N',
                'message' => !empty($result['message']) ? $result['message'] : 'Void failed',
                'posted' => !empty($result['success']) ? 0 : 1,
            );
            echo json_encode($status);
            return;
        }

        // Repair orphan: Posted Yes but Masterfile Balance 0 / missing BB sub-ledger.
        if ((string) $this->input->post('repair') === '1' || intval($this->input->post('repair')) === 1) {
            if (!$this->ion_auth->is_admin() && !has_role(2, 'Contribution_setting')) {
                echo json_encode(array(
                    'id' => $id,
                    'success' => 'N',
                    'message' => lang('access_denied'),
                    'posted' => 1,
                ));
                return;
            }
            $result = $this->contribution_model->repair_posted_cbu_beginning_balance($id);
            echo json_encode(array(
                'id' => $id,
                'success' => !empty($result['success']) ? 'Y' : 'N',
                'message' => !empty($result['message']) ? $result['message'] : 'Repair failed',
                'posted' => 1,
            ));
            return;
        }

        $resultset = $this->contribution_model->search_contribution_setting_id($id);

        $pid = trim($resultset->PID);
        $member_id = trim($resultset->member_id);
        
        $trans_date = date("Y-m-d",strtotime($resultset->posting_date));

        $trans_type = $posted ? 'CR' : 'DR';

        $comment = 'BEGINNING BALANCE';
        $paymethod = 'ADJUSTMENT';
        $amount = trim($resultset->amount);
        $continue = true;
        if ($trans_type == 'DR') {
            $account_balance = $this->contribution_model->contribution_balance($pid, $member_id);
            if ($account_balance) {
                $remaining = $account_balance->balance - $amount;
                if ($remaining < 1) {
                    $continue = FALSE;
                }
            } else {
                $continue = FALSE;
            }
        }
        $status = array();
        if ($continue) {
            //now finalize
            $receipt = $this->contribution_model->contribution_transaction($trans_type, $pid, $member_id, $amount, $paymethod, $comment, '','',0, $trans_date);
            if ($receipt) {
                // Update posted status
                $ifposted = $this->contribution_model->post_to_gl($id, $posted);
                
                // Post to General Ledger
                if ($ifposted && $posted == 1) {
                    $gl_posted = $this->contribution_model->post_contribution_to_gl($id, $posted, $pid, $member_id, $amount, $trans_date);
                    if (!$gl_posted) {
                        $status['message'] = 'Transaction recorded but GL posting failed. Please check Capital Build Up Account setting.';
                        $status['success'] = 'W'; // Warning
                    } else {
                        $status['message'] = 'Successfully posted to GL';
                        $status['success'] = 'Y';
                    }
                } else {
                    $status['success'] = 'Y';
                    $status['message'] = 'Posted successfully';
                }
                $status['posted'] = $posted;
            } else {
                $status['message'] = lang('transaction_fail');
                $status['success'] = 'N';
                $status['posted'] = $this->input->post('posted');
            }
        } else {
            //insufficient balance
            $status['message'] = lang('insufficient_balance');
            $status['success'] = 'N';
            $status['posted'] = $this->input->post('posted');
        }
        $status['id'] = $id;
        
        echo json_encode($status);
    }

    /**
     * CBU Beginning Balances list + GL migration tools (admin).
     */
    function cbu_beginning_balance_list() {
        $this->load->library('pagination');
        $this->data['title'] = lang('cbu_beginning_balance_list');

        if (!$this->ion_auth->is_admin()) {
            $this->session->set_flashdata('warning', lang('access_denied'));
            redirect('dashboard', 'refresh');
            return;
        }

        if (isset($_GET['row_per_pg'])) {
            $this->session->set_userdata('PER_PAGE', $_GET['row_per_pg']);
        } else if (!$this->session->userdata('PER_PAGE')) {
            $this->session->set_userdata('PER_PAGE', 40);
        }

        $key = null;
        if (isset($_POST['key']) && $_POST['key'] != '') {
            $explode = explode('-', $_POST['key']);
            $key = trim($explode[0]);
        } else if (isset($_GET['key']) && $_GET['key'] != '') {
            $key = trim($_GET['key']);
        }

        $bb_as_of = $this->input->get_post('bb_as_of');
        if (!$bb_as_of) {
            $bb_as_of = $this->contribution_model->cbu_bb_default_as_of_date();
        } else {
            $bb_as_of = date('Y-m-d', strtotime($bb_as_of));
        }

        $config["per_page"] = $this->session->userdata('PER_PAGE');
        $config["base_url"] = site_url(current_lang() . '/contribution/cbu_beginning_balance_list');
        $config["total_rows"] = $this->contribution_model->count_cbu_with_beginning_balance($key);
        $config["uri_segment"] = 4;
        $config['full_tag_open'] = '<div class="pagination">';
        $config['full_tag_close'] = '</div>';
        $config['first_link'] = 'First';
        $config['first_tag_open'] = '<div class="link-pagination">';
        $config['first_tag_close'] = '</div>';
        $config['last_link'] = 'Last';
        $config['last_tag_open'] = '<div class="link-pagination">';
        $config['last_tag_close'] = '</div>';
        $config['next_link'] = 'Next';
        $config['next_tag_open'] = '<div class="link-pagination">';
        $config['next_tag_close'] = '</div>';
        $config['prev_link'] = 'Previous';
        $config['prev_tag_open'] = '<div class="link-pagination">';
        $config['prev_tag_close'] = '</div>';
        $config['cur_tag_open'] = '<div class="link-pagination current">';
        $config['cur_tag_close'] = '</div>';
        $config["num_links"] = 10;
        $this->pagination->initialize($config);
        $page = ($this->uri->segment(4) ? $this->uri->segment(4) : 0);

        $this->data['links'] = $this->pagination->create_links();
        $this->data['jxy'] = ($key !== null && $key !== '') ? array('key' => $key) : array();
        $this->data['bb_as_of'] = $bb_as_of;
        $this->data['bb_coa_summary'] = $this->contribution_model->get_cbu_bb_coa_summary($bb_as_of);
        $this->data['cbu_accounts'] = $this->contribution_model->search_cbu_with_beginning_balance($key, $config["per_page"], $page);
        $this->data['total_cbu_amount'] = $this->contribution_model->total_cbu_balance();
        $this->data['content'] = 'contribution/cbu_beginning_balance_list';
        $this->load->view('template', $this->data);
    }

    function tag_cbu_bb_as_of() {
        if (!$this->ion_auth->is_admin()) {
            $this->session->set_flashdata('warning', lang('access_denied'));
            redirect('dashboard', 'refresh');
            return;
        }
        $as_of = $this->input->post('bb_as_of');
        if (!$as_of) {
            $as_of = $this->contribution_model->cbu_bb_default_as_of_date();
        }
        $as_of = date('Y-m-d', strtotime($as_of));
        $result = $this->contribution_model->tag_contribution_transactions_as_beginning_balance($as_of);
        $msg = sprintf(
            lang('cbu_bb_tag_result'),
            $as_of,
            intval($result['total']),
            intval($result['tagged']),
            intval($result['already_bb']),
            intval($result['skipped_void']),
            intval($result['skipped_journal'])
        );
        if (!empty($result['errors'])) {
            $msg .= ' ' . implode('; ', array_slice($result['errors'], 0, 5));
            $this->session->set_flashdata('warning', $msg);
        } else {
            $this->session->set_flashdata('message', $msg);
        }
        redirect(current_lang() . '/contribution/cbu_beginning_balance_list?bb_as_of=' . urlencode($as_of), 'refresh');
    }

    function strip_cbu_bb_gl_offsets() {
        if (!$this->ion_auth->is_admin()) {
            $this->session->set_flashdata('warning', lang('access_denied'));
            redirect('dashboard', 'refresh');
            return;
        }
        $as_of = $this->input->post('bb_as_of');
        if (!$as_of) {
            $as_of = $this->contribution_model->cbu_bb_default_as_of_date();
        }
        $as_of = date('Y-m-d', strtotime($as_of));
        $result = $this->contribution_model->strip_cbu_bb_gl_offset_sides($as_of);
        $msg = sprintf(
            lang('cbu_bb_strip_result'),
            $as_of,
            intval($result['stripped_receipts']),
            intval($result['lines_removed']),
            intval($result['skipped'])
        );
        if (!empty($result['errors'])) {
            $msg .= ' ' . implode('; ', array_slice($result['errors'], 0, 5));
            $this->session->set_flashdata('warning', $msg);
        } else {
            $this->session->set_flashdata('message', $msg);
        }
        redirect(current_lang() . '/contribution/cbu_beginning_balance_list?bb_as_of=' . urlencode($as_of), 'refresh');
    }

    function post_cbu_bb_to_gl() {
        if (!$this->ion_auth->is_admin()) {
            $this->session->set_flashdata('warning', lang('access_denied'));
            redirect('dashboard', 'refresh');
            return;
        }
        $as_of = $this->input->post('bb_as_of');
        if (!$as_of) {
            $as_of = $this->contribution_model->cbu_bb_default_as_of_date();
        }
        $as_of = date('Y-m-d', strtotime($as_of));
        $result = $this->contribution_model->post_unposted_cbu_beginning_balances_to_gl($as_of);
        $coa_bits = array();
        if (!empty($result['coa_totals']) && is_array($result['coa_totals'])) {
            foreach ($result['coa_totals'] as $coa => $amt) {
                $coa_bits[] = $coa . '=' . number_format(floatval($amt), 2, '.', ',');
            }
        }
        $msg = sprintf(
            lang('cbu_bb_post_result'),
            $as_of,
            intval($result['posted']),
            intval($result['failed']),
            !empty($coa_bits) ? implode(', ', $coa_bits) : '-'
        );
        if (!empty($result['errors'])) {
            $msg .= ' ' . implode('; ', array_slice($result['errors'], 0, 8));
            $this->session->set_flashdata('warning', $msg);
        } else {
            $this->session->set_flashdata('message', $msg);
        }
        redirect(current_lang() . '/contribution/cbu_beginning_balance_list?bb_as_of=' . urlencode($as_of), 'refresh');
    }

}

?>
