<?php

/*
 * To change this template, choose Tools | Templates
 * and open the template in the editor.
 */

/**
 * Description of loan
 *
 * @author miltone
 */
class Loan extends CI_Controller {

    //put your code here
    public $loan_allowed = 0;

    //put your code here
    function __construct() {
        parent::__construct();


        if (!$this->ion_auth->logged_in()) {
            //redirect them to the login page
            redirect('auth/login', 'refresh');
        }
        $this->form_validation->set_error_delimiters('<div class="error_message">', '</div>');

        $this->data['current_title'] = lang('page_loan');
        $this->lang->load('member');
        $this->lang->load('finance');
        $this->lang->load('loan');
        $this->lang->load('setting');
        $this->lang->load('customer');
        $this->load->library('loanbase');
        $this->load->model('finance_model');
        $this->load->model('member_model');
        $this->load->model('contribution_model');
        $this->load->model('setting_model');
        $this->load->model('customer_model');
        $this->load->model('loan_model');
        $this->load->model('share_model');
    }

    /*
     * Function to uploads files to server
     * @author Miltone Urassa
     * @Contact miltoneurassa@yahoo.com
     */

    function upload_file($array, $name, $folder) {
        if (!isset($array[$name]['tmp_name']) || !is_uploaded_file($array[$name]['tmp_name'])) {
            return 0;
        }

        $original = basename($array[$name]['name']);
        $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $original);
        if ($safe === '' || $safe === '.' || $safe === '..') {
            $safe = 'document';
        }
        $filename = time() . '_' . $safe;

        $dir = FCPATH . $folder . '/';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $path = $dir . $filename;
        if (move_uploaded_file($array[$name]['tmp_name'], $path)) {
            return $filename;
        }
        return 0;
    }

    /*
     *  @author Miltone Urassa
     *  @Contact : miltoneurassa@yahoo.com
     *  function Name :  getExtension
     *  Description : File extension
     *  @parm filename
     *  @return file extension in lower case
     * 
     */

    function getExtension($str) {
        $i = strrpos($str, ".");
        if (!$i) {
            return "";
        }
        $l = strlen($str) - $i;
        $ext = substr($str, $i + 1, $l);
        return strtolower($ext);
    }
    
    
    
    function automatic_repayment_process(){
        
        $this->data['title'] = 'Automatic Loan Repayment';
        $this->form_validation->set_rules('date_month', 'Months', 'required|valid_month');

        if ($this->form_validation->run() == TRUE) {
            $month = trim($this->input->post('date_month'));
            $exp = explode('-', $month);
            $selected = $exp[1] . $exp[0];
            $current = date('Ym');
            if ($selected <= $current) {
                
                
                
                
            }else {
                $this->data['warning'] = 'Invalid month';
            }
        }

        $this->data['content'] = 'loan/loan_autmatic';
        $this->load->view('template', $this->data);
        
    }
            
    

    function loan_application() {
        $pin = current_user()->PIN;
        $this->data['title'] = lang('loan_create_new');

        if ($this->input->post('amount')) {
            $_POST['amount'] = str_replace(',', '', $_POST['amount']);
            $_POST['income'] = str_replace(',', '', $_POST['income']);
            $_POST['procesingfee'] = str_replace(',', '', $_POST['procesingfee']);
        }
        if ($this->input->post('installment') !== FALSE && $this->input->post('installment') !== '') {
            $_POST['installment'] = str_replace(',', '', $this->input->post('installment'));
        }
        $this->form_validation->set_rules('applicationdate', lang('loan_applicationdate'), 'required|valid_dae');
        $this->form_validation->set_rules('product', lang('loan_product'), 'required');
        $this->form_validation->set_rules('amount', lang('loan_applied_amount'), 'required|numeric');
        $this->form_validation->set_rules('installment', lang('loan_installment'), 'required|numeric');
        $this->form_validation->set_rules('source', lang('loan_paysource'), 'required');
        $this->form_validation->set_rules('purpose', lang('loan_purpose'), 'required');
        $this->form_validation->set_rules('pid', lang('member_pid'), 'required');
        $this->form_validation->set_rules('member_id', lang('member_member_id'), 'required');
        $this->form_validation->set_rules('income', 'Monthly Income', 'required|numeric');
        $this->form_validation->set_rules('procesingfee', 'Loan Processing Fee', 'required|numeric');

        if ($this->form_validation->run() == TRUE) {
            // Handle autocomplete format: "2005-00173 - Member Name" or plain "2005-00173"
            $pid_value = trim($this->input->post('pid'));
            $member_id_value = trim($this->input->post('member_id'));
            if (strpos($pid_value, ' - ') !== false) {
                $parts = explode(' - ', $pid_value, 2);
                $pid = trim($parts[0]);
            } else {
                $pid = $pid_value;
            }
            if (strpos($member_id_value, ' - ') !== false) {
                $parts = explode(' - ', $member_id_value, 2);
                $member_id = trim($parts[0]);
            } else {
                $member_id = $member_id_value;
            }
            if ($this->ion_auth->in_group('Members')) {
                // A member may only apply for themselves, whatever the form posted.
                $self = $this->member_model->member_basic_info(null, null, current_user()->member_id)->row();
                $pid = $self ? $self->PID : '';
                $member_id = $self ? $self->member_id : '';
            }
            $PID = $pid;

            $product_id = $this->input->post('product');
            $product = $this->setting_model->loanproduct($product_id)->row();

            $date = format_date(trim($this->input->post('applicationdate')));
            $amount = $this->input->post('amount');
            $installment = trim($this->input->post('installment'));
            $source = trim($this->input->post('source'));
            $purpose = trim($this->input->post('purpose'));
            $processingfee = $this->input->post('procesingfee');
            $lid_input = trim($this->input->post('lid'));
            if (empty($lid_input)) {
                $lid_input = $this->loan_model->get_next_ln_number();
            }

            $createloan = array(
                'LID' => $lid_input,
                'PID' => $pid,
                'member_id' => $member_id,
                'product_type' => $product_id,
                'rate' => $product->interest_rate,
                'interval' => $product->interval,
                'basic_amount' => $amount,
                'number_istallment' => $installment,
                'pay_source' => $source,
                'applicationdate' => $date,
                'loan_purpose' => $purpose,
                'monthly_income' => trim($this->input->post('income')),
                'createdby' => current_user()->id,
                'PIN' => $pin,
            );



            $quoted = $this->loanbase->quote_contract($product->interest_rate, $amount, $installment, $product->interest_method, $product->interval, $lid_input, $product_id, $product->name);
            if (empty($quoted['ok'])) {
                $this->data['warning'] = $this->_loan_quote_warning($quoted);
            } else if ($product->maxmum_time >= $installment) {
                //start validating

                $share_info = $this->share_model->share_member_info($pid, $member_id);

                $saving_account = $this->finance_model->saving_account_balance_PID($pid, $member_id);
                $contribution = $this->contribution_model->contribution_balance($pid, $member_id);

                $installment_amount = $quoted['installment_amount'];

                if ($this->maximum_loan_allowed($product, $amount, $contribution, $pid) == TRUE  && $this->maximum_contributions_times($product, $amount, $contribution) == TRUE && $this->pass_share_condition($product, $share_info) == TRUE && $this->pass_contribution_condition($product, $contribution) == TRUE && $this->pass_saving_condition($product, $saving_account) == TRUE) {

                    $createloan['installment_amount'] = $quoted['installment_amount'];
                    $createloan['total_interest_amount'] = $quoted['total_interest_amount'];
                    $createloan['total_loan'] = $quoted['total_loan'];
                    $insert = $this->loan_model->add_newloan($createloan,$processingfee);
                    if ($insert) {
                        //notify user
                        $recipient = array();
                        $expl = explode(',', NEW_LOAN);
                        foreach ($expl as $key => $value) {
                            $std = new stdClass();
                            $std->mobile = $value;
                            $recipient[] = $std;
                        }

                        $member_name = $this->member_model->member_name(null, $pid);
                        $message = 'Notification, New loan ' . $insert . ' created for ' . $member_name;
                        if (count($recipient) > 0) {
                            //send SMS=====================================================
                            //$this->smssending->send_sms(SENDER, $message, $recipient);
                        }

                        $this->session->set_flashdata('message', lang('loan_saved_success'));
                        redirect(current_lang() . '/loan/loan_editing/' . encode_id($insert), 'refresh');
                    } else {
                        $this->data['warning'] = lang('loan_add_fail');
                    }
                } else {
                    if (!$this->pass_contribution_condition($product, $contribution)) {
                        $this->data['warning'] = lang('loan_contribution_insufficient');
                    }
                    if (!$this->pass_saving_condition($product, $saving_account)) {
                        $this->data['warning'] = lang('loan_saving_insufficient');
                    }else if (!$this->pass_share_condition($product, $share_info)) {
                        $this->data['warning'] = lang('loan_share_insufficient');
                    }else if (!$this->maximum_contributions_times($product, $amount, $contribution)) {
                        $this->data['warning'] = lang('loan_contribution_times_exceed');
                    }
                    /*else if (!$this->pass_monthly_income($createloan['monthly_income'], $pid, $installment_amount)) {
                        $this->data['warning'] = lang('loan_contribution_exceed_one_third');
                    }*/
                    else if (!$this->maximum_loan_allowed($product, $amount, $contribution, $pid)) {
                        $this->data['warning'] = lang('loan_not_allowed', number_format($this->loan_allowed, 2));
                    }
                }
            } else {
                $this->data['warning'] = lang('loan_maximum_duration');
            }
        }


        $this->data['paysource_list'] = $this->contribution_model->contribution_source()->result();
        $this->data['loan_product_list'] = $this->setting_model->loanproduct()->result();
        $this->data['next_ln_number'] = $this->loan_model->get_next_ln_number();
        $this->data['content'] = 'loan/loan_application_step1';
        $this->load->view('template', $this->data);
    }

    function member_existing_loans() {
        header('Content-Type: application/json; charset=UTF-8');
        $pid = trim((string) $this->input->post('pid'));
        $member_id = trim((string) $this->input->post('member_id'));

        if ($pid === '' && $member_id !== '') {
            $member = $this->member_model->member_basic_info(null, null, $member_id)->row();
            if ($member && isset($member->PID) && $member->PID !== '') {
                $pid = $member->PID;
            }
        }

        if ($pid === '') {
            echo json_encode(array('success' => 'N', 'loans' => array()));
            return;
        }

        $rows = $this->loan_model->list_member_loans($pid);
        $today = date('Y-m-d');
        $loans = array();
        foreach ($rows as $row) {
            $penalty = 0;
            $past_due_interest = 0;
            $is_bb = !empty($row->is_beginning_balance);
            if ($is_bb) {
                $penalty = (float) $row->penalty;
                $past_due_interest = (float) $row->past_due_interest;
            } else if (!empty($row->LID) && isset($row->disburse) && ((string) $row->disburse === '1' || $row->disburse === 1)) {
                $due = $this->loan_model->calculate_repayment_due($row->LID, $today);
                $penalty = isset($due->total_penalty) ? (float) $due->total_penalty : 0;
                if (!empty($due->items)) {
                    foreach ($due->items as $item) {
                        if (isset($item->status) && $item->status === 'overdue') {
                            $past_due_interest += isset($item->interest) ? (float) $item->interest : 0;
                        }
                    }
                }
            }

            $status_code = isset($row->status) ? (string) $row->status : '';
            $status_name = !empty($row->status_name) ? $row->status_name : '';
            if ($status_name === '' && $status_code !== '' && function_exists('loan_status')) {
                $mapped = loan_status($status_code);
                if (!empty($mapped)) {
                    $status_name = $mapped;
                }
            }
            $status_date = $this->loan_model->member_loan_status_date($row);
            $loan_date_raw = isset($status_date['date']) ? substr(trim((string) $status_date['date']), 0, 10) : '';
            $loan_date = '';
            if ($loan_date_raw !== '' && $loan_date_raw !== '0000-00-00' && function_exists('format_date')) {
                $loan_date = format_date($loan_date_raw, false);
            } else if ($loan_date_raw !== '' && $loan_date_raw !== '0000-00-00') {
                $loan_date = $loan_date_raw;
            }
            $loans[] = array(
                'lid' => $row->LID,
                'product' => !empty($row->product_name) ? $row->product_name : '',
                'status' => $status_name,
                'status_code' => $status_code,
                'loan_date_label' => !empty($status_date['label']) ? $status_date['label'] : 'Loan Date',
                'loan_date' => $loan_date,
                'loan_amount' => number_format((float) $row->basic_amount, 2, '.', ','),
                'total_amount' => number_format((float) $row->total_loan, 2, '.', ','),
                'penalty' => number_format($penalty, 2, '.', ','),
                'past_due_interest' => number_format($past_due_interest, 2, '.', ','),
            );
        }

        echo json_encode(array('success' => 'Y', 'loans' => $loans));
    }

    function member_cbu_summary() {
        header('Content-Type: application/json; charset=UTF-8');
        $pid = trim((string) $this->input->post('pid'));
        $member_id = trim((string) $this->input->post('member_id'));
        $pin = current_user()->PIN;

        if ($pid === '' && $member_id !== '') {
            $member = $this->member_model->member_basic_info(null, null, $member_id)->row();
            if ($member && isset($member->PID) && $member->PID !== '') {
                $pid = $member->PID;
                if ($member_id === '' && !empty($member->member_id)) {
                    $member_id = $member->member_id;
                }
            }
        }

        if ($pid === '') {
            echo json_encode(array('success' => 'N', 'has_record' => 'N'));
            return;
        }
        if ($member_id === '') {
            $member = $this->member_model->member_basic_info(null, $pid)->row();
            if ($member && !empty($member->member_id)) {
                $member_id = $member->member_id;
            }
        }

        $balance_row = $this->contribution_model->contribution_balance($pid, $member_id);
        $setting = $this->contribution_model->contribution_setting_info(null, $pid, $member_id)->row();
        if (!$setting) {
            $this->db->where('PIN', $pin);
            $setting = $this->db->get('contribution_global')->row();
        }

        $has_record = ($balance_row || $setting) ? 'Y' : 'N';
        $source = '';
        if ($setting) {
            if (!empty($setting->contribute_source)) {
                $source = $setting->contribute_source;
            } else if (!empty($setting->source)) {
                $source = $setting->source;
            }
        }
        echo json_encode(array(
            'success' => 'Y',
            'has_record' => $has_record,
            'balance' => number_format($balance_row && isset($balance_row->balance) ? (float) $balance_row->balance : 0, 2, '.', ','),
            'monthly_amount' => number_format($setting && isset($setting->amount) ? (float) $setting->amount : 0, 2, '.', ','),
            'source' => $source,
        ));
    }

    // Application rules live in Loan_eligibility so the Member Loan App applies the same ones.
    private function _eligibility() {
        $this->load->library('loan_eligibility');
        return $this->loan_eligibility;
    }

    private function pass_monthly_income($monthy_income, $pid, $newinstall = 0, $exclude_lid = null) {
        return $this->_eligibility()->pass_monthly_income($monthy_income, $pid, $newinstall, $exclude_lid);
    }

    private function pass_share_condition($product, $share) {
        return $this->_eligibility()->pass_share_condition($product, $share);
    }

    private function pass_saving_condition($product, $saving) {
        return $this->_eligibility()->pass_saving_condition($product, $saving);
    }

    private function maximum_loan_allowed($product, $loan_amount, $contribution, $pid) {
        $ok = $this->_eligibility()->maximum_loan_allowed($product, $loan_amount, $contribution, $pid);
        $this->loan_allowed = $this->_eligibility()->loan_allowed;
        return $ok;
    }

    private function maximum_contributions_times($product, $loan_amount, $contribution) {
        return $this->_eligibility()->maximum_contributions_times($product, $loan_amount, $contribution);
    }

    private function pass_contribution_condition($product, $contribution) {
        return $this->_eligibility()->pass_contribution_condition($product, $contribution);
    }

    private function _loan_schedule_row_count($LID) {
        $pin = current_user()->PIN;
        $row = $this->db->query(
            'SELECT COUNT(*) AS cnt FROM loan_contract_repayment_schedule WHERE LID = ? AND PIN = ?',
            array($LID, $pin)
        )->row();
        return $row ? (int) $row->cnt : 0;
    }

    /**
     * Interest method and interval the release poster will use for a product.
     * @return array{interest_method:int,interval:int}
     */
    private function _schedule_rules_for_product($product) {
        // Same fallback as the release poster: unknown method is declining
        // balance, and a missing interval is monthly. A missing product cannot
        // be scheduled, so the contract stays editable until a product is chosen.
        if (!$product) {
            return array('interest_method' => 1, 'interval' => 0);
        }
        $method = isset($product->interest_method) ? $product->interest_method : 1;
        $interval = isset($product->interval) ? $product->interval : 1;
        return $this->loanbase->gl_schedule_params($method, $interval);
    }

    private function _loan_product_schedule_rules($loaninfo) {
        $product = ($loaninfo && !empty($loaninfo->product_type))
            ? $this->setting_model->loanproduct($loaninfo->product_type)->row() : null;
        return $this->_schedule_rules_for_product($product);
    }

    /**
     * Flag each contract row with show_loan_edit using loan_list_shows_edit().
     * Beginning-balance rows that are not yet a contract keep the flag off.
     */
    private function _mark_loan_list_edit($rows) {
        if (empty($rows) || !is_array($rows)) {
            return $rows;
        }
        $pin = current_user()->PIN;
        $lids = array();
        $product_ids = array();
        foreach ($rows as $row) {
            if (!empty($row->is_beginning_balance) || empty($row->LID)) {
                continue;
            }
            $lids[(string) $row->LID] = (string) $row->LID;
            if (!empty($row->product_type)) {
                $product_ids[(int) $row->product_type] = (int) $row->product_type;
            }
        }

        $schedule_counts = array();
        if (!empty($lids)) {
            $escaped = array();
            foreach ($lids as $lid) {
                $escaped[] = $this->db->escape($lid);
            }
            $counted = $this->db->query(
                'SELECT LID, COUNT(*) AS cnt FROM loan_contract_repayment_schedule WHERE PIN = ? AND LID IN (' . implode(',', $escaped) . ') GROUP BY LID',
                array($pin)
            )->result();
            foreach ($counted as $counted_row) {
                $schedule_counts[(string) $counted_row->LID] = (int) $counted_row->cnt;
            }
        }

        $products = array();
        if (!empty($product_ids)) {
            $this->db->where('PIN', $pin);
            $this->db->where_in('id', array_values($product_ids));
            foreach ($this->db->get('loan_product')->result() as $product) {
                $products[(int) $product->id] = $product;
            }
        }

        foreach ($rows as $row) {
            if (!empty($row->is_beginning_balance) || empty($row->LID)) {
                $row->show_loan_edit = 0;
                continue;
            }
            $product = (!empty($row->product_type) && isset($products[(int) $row->product_type]))
                ? $products[(int) $row->product_type] : null;
            $rules = $this->_schedule_rules_for_product($product);
            $schedule_rows = isset($schedule_counts[(string) $row->LID]) ? $schedule_counts[(string) $row->LID] : 0;
            $row->schedule_rows = $schedule_rows;
            $row->show_loan_edit = $this->loanbase->loan_list_shows_edit(
                isset($row->disburse) ? $row->disburse : 0,
                isset($row->edit) ? $row->edit : 0,
                $schedule_rows,
                isset($row->installment_amount) ? $row->installment_amount : 0,
                isset($row->rate) ? $row->rate : 0,
                isset($row->number_istallment) ? $row->number_istallment : 0,
                isset($row->basic_amount) ? $row->basic_amount : 0,
                $rules['interest_method'],
                $rules['interval'],
                isset($row->product_type) ? $row->product_type : null,
                $product ? $product->name : null
            ) ? 1 : 0;
        }
        return $rows;
    }

    private function _loan_terms_view_state($loaninfo) {
        $out = array('can_edit' => false, 'needs_recalc' => false);
        if (!$loaninfo) {
            return $out;
        }
        $product = !empty($loaninfo->product_type) ? $this->setting_model->loanproduct($loaninfo->product_type)->row() : null;
        $rules = $this->_schedule_rules_for_product($product);
        $amortises = $this->loanbase->stored_contract_amortises(
            $loaninfo->installment_amount,
            $loaninfo->rate,
            $loaninfo->number_istallment,
            $loaninfo->basic_amount,
            $rules['interest_method'],
            $rules['interval'],
            $loaninfo->LID,
            $loaninfo->product_type,
            $product ? $product->name : null
        );
        $out['can_edit'] = $this->loanbase->terms_can_be_edited(
            $loaninfo->disburse,
            $loaninfo->edit,
            $this->_loan_schedule_row_count($loaninfo->LID),
            $amortises
        );
        $out['needs_recalc'] = $out['can_edit'] && !$amortises;
        return $out;
    }

    private function _loan_quote_warning($quoted) {
        $reason = isset($quoted['reason']) ? $quoted['reason'] : '';
        if ($reason === 'locked') {
            return lang('loan_terms_locked');
        }
        if ($reason === 'zero_rate') {
            return lang('loan_terms_zero_rate');
        }
        if ($reason === 'no_interval') {
            return lang('loan_terms_no_interval');
        }
        if ($reason === 'decimal_not_allowed') {
            $msg = lang('loan_terms_decimal_not_allowed');
            return $msg ? $msg : 'Decimal installment terms are only allowed for Bonus Loan.';
        }
        if ($reason === 'overrun' && !empty($quoted['overrun'])) {
            return sprintf(
                lang('loan_schedule_overrun'),
                number_format($quoted['overrun']['total_principle'], 2),
                number_format(isset($quoted['principal']) ? (float) $quoted['principal'] : 0, 2)
            );
        }
        return lang('loan_terms_incomplete');
    }

    function loan_editing($loanid) {
        $this->data['loanid'] = $loanid;
        $LID = decode_id($loanid);

        $info = $this->loan_model->loan_info($LID)->row();

        if ($this->input->post('amount')) {
            $_POST['amount'] = str_replace(',', '', $_POST['amount']);

            $_POST['income'] = str_replace(',', '', $_POST['income']);
        }
        if ($this->input->post('installment') !== FALSE && $this->input->post('installment') !== '') {
            $_POST['installment'] = str_replace(',', '', $this->input->post('installment'));
        }
        $this->form_validation->set_rules('applicationdate', lang('loan_applicationdate'), 'required|valid_dae');
        $this->form_validation->set_rules('product', lang('loan_product'), 'required');
        $this->form_validation->set_rules('amount', lang('loan_applied_amount'), 'required|numeric');
        $this->form_validation->set_rules('installment', lang('loan_installment'), 'required|numeric');
        $this->form_validation->set_rules('source', lang('loan_paysource'), 'required');
        $this->form_validation->set_rules('purpose', lang('loan_purpose'), 'required');
        $this->form_validation->set_rules('income', 'Monthly Income', 'required|numeric');

        if ($this->form_validation->run() == TRUE) {


            $pid = $PID = $info->PID;
            $member_id = $info->member_id;

            $product_id = $this->input->post('product');
            $product = $this->setting_model->loanproduct($product_id)->row();

            $date = format_date(trim($this->input->post('applicationdate')));
            $amount = $this->input->post('amount');
            $installment = trim($this->input->post('installment'));
            $source = trim($this->input->post('source'));
            $purpose = trim($this->input->post('purpose'));
            $pin = current_user()->PIN;
            $createloan = array(
                'product_type' => $product_id,
                'rate' => $product->interest_rate,
                'interval' => $product->interval,
                'basic_amount' => $amount,
                'number_istallment' => $installment,
                'pay_source' => $source,
                'applicationdate' => $date,
                'monthly_income' => trim($this->input->post('income')),
                'loan_purpose' => $purpose,
                'PIN' => $pin,
            );



            $stored_product = !empty($info->product_type) ? $this->setting_model->loanproduct($info->product_type)->row() : null;
            $stored_rules = $this->_schedule_rules_for_product($stored_product);
            // Posted installment_amount is never read. The schedule is rebuilt
            // from the principal, term, rate and product, then refused unless
            // schedule_overrun() accepts it — the same guard Cash Disbursement uses.
            $prepared = $this->loanbase->prepare_edited_contract(
                array(
                    'LID' => $LID,
                    'disburse' => $info->disburse,
                    'edit' => $info->edit,
                    'installment_amount' => $info->installment_amount,
                    'rate' => $info->rate,
                    'term' => $info->number_istallment,
                    'principal' => $info->basic_amount,
                    'interest_method' => $stored_rules['interest_method'],
                    'interval' => $stored_rules['interval'],
                    'product_type' => $info->product_type,
                    'product_name' => $stored_product ? $stored_product->name : null,
                ),
                $this->_loan_schedule_row_count($LID),
                array(
                    'rate' => $product->interest_rate,
                    'principal' => $amount,
                    'term' => $installment,
                    'interest_method' => $product->interest_method,
                    'interval' => $product->interval,
                    'product_type' => $product_id,
                    'product_name' => $product->name,
                )
            );

            if (empty($prepared['ok'])) {
                $this->data['warning'] = $this->_loan_quote_warning($prepared);
            } else if ($product->maxmum_time >= $installment) {
                //start validating

                $share_info = $this->share_model->share_member_info($pid, $member_id);

                $saving_account = $this->finance_model->saving_account_balance_PID($pid, $member_id);
                $contribution = $this->contribution_model->contribution_balance($pid, $member_id);

                $installment_amount = $prepared['installment_amount'];

                // TEMPORARILY DISABLED: one-third monthly income check — remove comment to re-enable pass_monthly_income()
                if ($this->maximum_loan_allowed($product, $amount, $contribution, $pid) == TRUE && $this->maximum_contributions_times($product, $amount, $contribution) == TRUE && $this->pass_share_condition($product, $share_info) == TRUE && $this->pass_contribution_condition($product, $contribution) == TRUE && $this->pass_saving_condition($product, $saving_account) == TRUE) {
                    // && $this->pass_monthly_income($createloan['monthly_income'], $pid, $installment_amount, $LID) == TRUE

                    $createloan['installment_amount'] = $prepared['installment_amount'];
                    $createloan['total_interest_amount'] = $prepared['total_interest_amount'];
                    $createloan['total_loan'] = $prepared['total_loan'];

                    $insert = $this->loan_model->edit_loan_info($createloan, $LID);
                    if ($insert) {
                        $this->session->set_flashdata('message', lang('loan_saved_success'));
                        redirect(current_lang() . '/loan/loan_editing/' . encode_id($insert), 'refresh');
                    } else {
                        $this->data['warning'] = lang('loan_add_fail');
                    }
                } else {
                    if (!$this->pass_contribution_condition($product, $contribution)) {
                        $this->data['warning'] = lang('loan_contribution_insufficient');
                    }else if (!$this->pass_saving_condition($product, $saving_account)) {
                        $this->data['warning'] = lang('loan_saving_insufficient');
                    }else if (!$this->pass_share_condition($product, $share_info)) {
                        $this->data['warning'] = lang('loan_share_insufficient');
                    }else if (!$this->maximum_contributions_times($product, $amount, $contribution)) {
                        $this->data['warning'] = lang('loan_contribution_times_exceed');
                    /* TEMPORARILY DISABLED: one-third monthly income check — uncomment to re-enable
                    }else if (!$this->pass_monthly_income($createloan['monthly_income'], $pid, $installment_amount, $LID)) {
                        $this->data['warning'] = lang('loan_contribution_exceed_one_third');
                    */
                    }else if (!$this->maximum_loan_allowed($product, $amount, $contribution, $pid)) {
                        $this->data['warning'] = lang('loan_not_allowed', number_format($this->loan_allowed, 2));
                    }
                }
            } else {
                $this->data['warning'] = lang('loan_maximum_duration');
            }
        }


        $this->data['basicinfo'] = $this->member_model->member_basic_info(null, $info->PID, $info->member_id)->row();
        $this->data['contactinfo'] = $this->member_model->member_contact($info->PID);
        $this->data['loaninfo'] = $this->loan_model->loan_info($LID)->row();
        $terms_state = $this->_loan_terms_view_state($this->data['loaninfo']);
        $this->data['can_edit_terms'] = $terms_state['can_edit'];
        $this->data['terms_need_recalc'] = $terms_state['needs_recalc'];
        $this->data['paysource_list'] = $this->contribution_model->contribution_source()->result();
        $this->data['loan_product_list'] = $this->setting_model->loanproduct()->result();
        $this->data['title'] = lang('loan_edit');
        $this->data['content'] = 'loan/loan_editing';
        $this->load->view('template', $this->data);
    }

    function loan_security($loanid) {
        $this->data['loanid'] = $loanid;
        $LID = decode_id($loanid);

        $info = $this->loan_model->loan_info($LID)->row();
        $this->form_validation->set_rules('declaration', lang('loan_security_declaration'), 'required');
        $this->form_validation->set_rules('comment', lang('loan_supporting_document_comment'), '');
        $upload_photo = TRUE;
        $file_name = 0;
        $comment = trim((string) $this->input->post('comment'));
        $has_file = isset($_FILES['file']['name']) && is_string($_FILES['file']['name']) && $_FILES['file']['name'] !== '';
        $file_error = (isset($_FILES['file']['error'])) ? (int) $_FILES['file']['error'] : UPLOAD_ERR_NO_FILE;

        if ($has_file || ($file_error !== UPLOAD_ERR_NO_FILE && $file_error !== UPLOAD_ERR_OK)) {
            if ($file_error !== UPLOAD_ERR_OK) {
                $this->data['logo_error'] = lang('loan_supporting_document_upload_failed');
                $upload_photo = FALSE;
            } else {
                $file_name = $this->upload_file($_FILES, 'file', 'uploads/document');
                if ($file_name == 0) {
                    $this->data['logo_error'] = lang('loan_supporting_document_upload_failed');
                    $upload_photo = FALSE;
                }
            }
        } else if ($comment !== '') {
            $this->data['logo_error'] = 'The ' . lang('loan_supporting_document_attach') . ' field is required';
            $upload_photo = FALSE;
        }
        $pin = current_user()->PIN;
        if ($this->form_validation->run() == TRUE && $upload_photo == true) {
            $declaration = array(
                'declaration' => trim($this->input->post('declaration')),
                'LID' => $LID,
                'PIN' => $pin
            );
            $this->loan_model->loan_declaration($declaration);
            if ($file_name != 0) {
                $original_name = isset($_FILES['file']['name']) ? $_FILES['file']['name'] : '';
                $doc = array(
                    'comment' => ($comment !== '') ? $comment : $original_name,
                    'file' => $file_name,
                    'LID' => $LID,
                    'PIN' => $pin
                );
                $this->loan_model->loan_supporting_doc($doc);
            }

            $this->data['message'] = lang('loan_info_saved');
        }

        $this->data['basicinfo'] = $this->member_model->member_basic_info(null, $info->PID, $info->member_id)->row();
        $this->data['contactinfo'] = $this->member_model->member_contact($info->PID);
        $this->data['loaninfo'] = $this->loan_model->loan_info($LID)->row();
        $this->data['declaration'] = $this->loan_model->get_declaration($LID);
        $this->data['supporting_doc'] = $this->loan_model->get_supporting_doc($LID);
        $this->data['title'] = lang('loan_security');
        $this->data['content'] = 'loan/loan_security';
        $this->load->view('template', $this->data);
    }

    /**
     * Printable loan forms: TPSTEMPC-12 (Application for Loan) and TPSTEMPC-13
     * (Co-Makers Statement & Promissory Note / Pledge & Authority).
     *
     * Values are prefilled from the loan record. The fields the paper form
     * leaves blank (PASSBOOK No., MIGS, Consumer Balance, ...) are saved here as
     * overrides and reused by the PDF output of the same loan.
     */
    function loan_forms($loanid) {
        $this->data['title'] = lang('loan_forms');
        $this->data['loanid'] = $loanid;
        $LID = decode_id($loanid);

        $forms = $this->loan_model->loan_form_prefill($LID);
        if (!$forms) {
            show_404();
            return;
        }

        if (strtoupper((string) $this->input->server('REQUEST_METHOD')) === 'POST') {
            $posted = $this->input->post('f');
            $known = $forms['values'];
            $saved = 0;
            $failed = 0;
            if (is_array($posted)) {
                foreach ($posted as $form_code => $fields) {
                    $form_code = trim((string) $form_code);
                    if (!isset($known[$form_code]) || !is_array($fields)) {
                        continue;
                    }
                    // Store only what differs from the derived value, so untouched
                    // fields keep following the loan record. A field typed back to
                    // the derived value drops its stored override instead.
                    $saved_map = (isset($forms['saved'][$form_code]) && is_array($forms['saved'][$form_code]))
                        ? $forms['saved'][$form_code] : array();
                    $upsert = array();
                    $remove = array();
                    foreach ($fields as $key => $value) {
                        if (!array_key_exists($key, $known[$form_code])) {
                            continue;
                        }
                        $new_value = is_array($value) ? '' : trim((string) $value);
                        if ($new_value !== trim((string) $known[$form_code][$key])) {
                            $upsert[$key] = $new_value;
                        } else if (array_key_exists($key, $saved_map)) {
                            $remove[] = $key;
                        }
                    }
                    // Unchecked checkboxes are never submitted.
                    foreach ($known[$form_code] as $key => $known_value) {
                        if (strpos($key, 'loan_type_') !== 0 || array_key_exists($key, $fields)) {
                            continue;
                        }
                        if (trim((string) $known_value) !== '') {
                            $upsert[$key] = '';
                        } else if (array_key_exists($key, $saved_map)) {
                            $remove[] = $key;
                        }
                    }

                    $touched = !empty($upsert) || !empty($remove);
                    if (!$touched) {
                        continue;
                    }

                    $ok = TRUE;
                    if (!empty($remove)) {
                        $ok = ($this->loan_model->delete_loan_form_data($LID, $form_code, null, $remove) !== FALSE) && $ok;
                    }
                    if (!empty($upsert)) {
                        $ok = $this->loan_model->save_loan_form_data($LID, $form_code, $upsert) && $ok;
                    }

                    if ($ok) {
                        $saved++;
                    } else {
                        $failed++;
                    }
                }
            }
            if ($saved > 0) {
                $this->session->set_flashdata('message', lang('loan_form_saved'));
            } else if ($failed > 0) {
                $this->session->set_flashdata('warning', lang('loan_form_save_failed'));
            }
            redirect(current_lang() . '/loan/loan_forms/' . $loanid, 'refresh');
            return;
        }

        $this->data['forms'] = $forms;
        $this->data['loaninfo'] = $forms['loan'];
        $this->data['basicinfo'] = $forms['member'];
        $this->data['contactinfo'] = $forms['contact'];
        $this->data['product'] = $forms['product'];
        $this->data['maker'] = $forms['maker'];
        $this->data['co_makers'] = $forms['co_makers'];
        $this->data['schedule'] = $forms['schedule'];
        $this->data['form_values'] = $forms['values'];
        $this->data['content'] = 'loan/loan_forms';
        $this->load->view('template', $this->data);
    }

    /**
     * Clear the saved overrides of one loan (optionally of a single form) so the
     * forms go back to the values derived from the loan record.
     */
    function loan_form_reset($loanid, $form_code = null) {
        $LID = decode_id($loanid);
        $loaninfo = $this->loan_model->loan_info($LID)->row();
        if (!$loaninfo) {
            show_404();
            return;
        }

        $allowed = array('application', 'comakers', 'pledge', 'disclosure');
        if ($form_code !== null && in_array($form_code, $allowed, TRUE)) {
            $this->loan_model->delete_loan_form_data($LID, $form_code);
        } else {
            $this->loan_model->delete_loan_form_data($LID);
        }

        $this->session->set_flashdata('message', lang('loan_form_reset_done'));
        redirect(current_lang() . '/loan/loan_forms/' . $loanid, 'refresh');
    }

    /**
     * Printable loan forms as stand-alone HTML pages: the browser preview that
     * is printed with Ctrl+P / Print Form. Uses the same markup and print CSS as
     * the source documents, so the sheet looks exactly like the designed form.
     */
    function print_loan_application_html($loanid) {
        $data = $this->_loan_form_view_data($loanid, 'application');
        if ($data === null) {
            show_404();
            return;
        }
        $this->load->view('loan/print/loan_application_print', $data);
    }

    /**
     * TPSTEMPC-13 - Co-Makers Statement & Promissory Note (HTML preview).
     */
    function print_comakers_promissory_html($loanid) {
        $data = $this->_loan_form_view_data($loanid, 'comakers');
        if ($data === null) {
            show_404();
            return;
        }
        $this->load->view('loan/print/loan_comakers_promissory_print', $data);
    }

    /**
     * TPSTEMPC-13 - Pledge & Authority (HTML preview).
     */
    function print_pledge_authority_html($loanid) {
        $data = $this->_loan_form_view_data($loanid, 'pledge');
        if ($data === null) {
            show_404();
            return;
        }
        $this->load->view('loan/print/loan_pledge_authority_print', $data);
    }

    /**
     * Disclosure Statement (HTML preview): two copies on one sheet with a cut mark.
     */
    function print_loan_disclosure_html($loanid) {
        $data = $this->_loan_form_view_data($loanid, 'disclosure');
        if ($data === null) {
            show_404();
            return;
        }
        $this->load->view('loan/print/loan_disclosure_print', $data);
    }

    /**
     * Disclosure Statement (PDF): one copy per page.
     */
    function print_loan_disclosure_pdf($loanid) {
        $this->_loan_form_pdf_download($loanid, 'disclosure');
    }

    /**
     * Form metadata: route methods, printed form number, preview view and header
     * form number. Single source for the preview toolbar URLs, the direct PDF
     * download and the buttons on the Loan Forms hub.
     */
    private function _loan_form_meta() {
        return array(
            'application' => array(
                'no' => 'TPSTEMPC-12',
                'name' => 'Application for Loan',
                'pdf' => 'print_loan_application_pdf',
                'html' => 'print_loan_application_html',
                'view' => 'loan_application_print',
                'header_form_no' => 'TPSTEMPC-12',
            ),
            'comakers' => array(
                'no' => 'TPSTEMPC-13',
                'name' => 'Co-Makers Statement & Promissory Note',
                'pdf' => 'print_comakers_promissory_pdf',
                'html' => 'print_comakers_promissory_html',
                'view' => 'loan_comakers_promissory_print',
                'header_form_no' => '',
            ),
            'pledge' => array(
                'no' => 'TPSTEMPC-13',
                'name' => 'Pledge & Authority',
                'pdf' => 'print_pledge_authority_pdf',
                'html' => 'print_pledge_authority_html',
                'view' => 'loan_pledge_authority_print',
                'header_form_no' => '',
            ),
            'disclosure' => array(
                'no' => 'DS',
                'name' => 'Disclosure Statement',
                'pdf' => 'print_loan_disclosure_pdf',
                'html' => 'print_loan_disclosure_html',
                'view' => 'loan_disclosure_print',
                'header_form_no' => '',
            ),
        );
    }

    /**
     * View data for the HTML loan forms: the resolved values of one form plus the
     * letterhead data and the links shown on the preview toolbar.
     */
    private function _loan_form_view_data($loanid, $form_code) {
        $forms = $this->_loan_form_print_data($loanid);
        if ($forms === null) {
            return null;
        }

        $meta = $this->_loan_form_meta();
        if (!isset($meta[$form_code])) {
            return null;
        }

        $member_id = ($forms['member'] && !empty($forms['member']->member_id)) ? $forms['member']->member_id : '';
        $product_name = ($forms['product'] && !empty($forms['product']->name)) ? $forms['product']->name : '';

        return array(
            'loanid' => $loanid,
            'company' => $forms['company'],
            'loaninfo' => $forms['loan'],
            'member' => $forms['member'],
            'contact' => $forms['contact'],
            'product' => $forms['product'],
            'maker' => $forms['maker'],
            'co_makers' => $forms['co_makers'],
            'schedule' => $forms['schedule'],
            'form' => isset($forms['values'][$form_code]) ? $forms['values'][$form_code] : array(),
            'form_code' => $form_code,
            'form_no' => $meta[$form_code]['no'],
            'form_name' => $meta[$form_code]['name'],
            'form_no_header' => $meta[$form_code]['header_form_no'],
            'page_title' => 'TAPSTEMCO - Form ' . $meta[$form_code]['no'] . ' ' . $meta[$form_code]['name'],
            'reference' => 'Member: ' . $forms['maker']['name'] . ($member_id !== '' ? ' (' . $member_id . ')' : '')
                . '   |   Loan No.: ' . $forms['loan']->LID
                . ($product_name !== '' ? '   |   Product: ' . $product_name : ''),
            // Direct PDF download: the server prints this same preview page with a
            // headless browser, so the file keeps the exact form layout (and the
            // long bond sheet size from the form's @page rule). When no browser can
            // be launched the route falls back to the preview in print mode.
            'pdf_url' => site_url(current_lang() . '/loan/' . $meta[$form_code]['pdf'] . '/' . $loanid),
            'forms_url' => site_url(current_lang() . '/loan/loan_forms/' . $loanid),
        );
    }

    /**
     * Load the shared TCPDF helpers used by the printable loan forms.
     * Included by absolute path because a relative include from inside another
     * included file is resolved against the including file, not the controller.
     *
     * @return bool false when the helper file is missing (caller should stop)
     */
    private function _loan_form_renderer() {
        if (function_exists('loan_form_pdf_start')) {
            return TRUE;
        }

        $helper = dirname(__FILE__) . '/pdf/loan_form_common.php';
        if (!is_file($helper)) {
            show_error('Loan form renderer is missing: ' . $helper, 500);
            return FALSE;
        }

        include_once $helper;

        if (!function_exists('loan_form_pdf_start')) {
            show_error('Loan form renderer could not be loaded: ' . $helper, 500);
            return FALSE;
        }

        return TRUE;
    }

    /**
     * Direct PDF download of one loan form.
     *
     * The file is produced by a headless browser printing the very same preview
     * page, so the download matches the on-screen form and the long bond sheet
     * size declared by the form's @page rule. If no headless browser can be
     * launched the request falls back to the preview in print mode, which lets the
     * operator save the same layout as a PDF from the print dialog.
     */
    private function _loan_form_pdf_download($loanid, $form_code) {
        $meta = $this->_loan_form_meta();
        if (!isset($meta[$form_code])) {
            show_404();
            return;
        }
        $data = $this->_loan_form_view_data($loanid, $form_code);
        if ($data === null) {
            show_404();
            return;
        }
        if (!$this->_loan_form_renderer()) {
            return;
        }

        $html = $this->load->view('loan/print/' . $meta[$form_code]['view'], $data, TRUE);
        $pdf_file = loan_form_html_to_pdf($html);

        if ($pdf_file === false) {
            log_message('error', 'Loan form PDF: headless render unavailable for ' . $form_code . ' / ' . $loanid . '; falling back to print mode.');
            redirect(site_url(current_lang() . '/loan/' . $meta[$form_code]['html'] . '/' . $loanid . '?autoprint=1'), 'refresh');
            return;
        }

        $lid = isset($data['loaninfo']->LID) ? (string) $data['loaninfo']->LID : '';
        $filename = $meta[$form_code]['no'] . '-'
            . trim(preg_replace('/[^A-Za-z0-9]+/', '-', $meta[$form_code]['name']), '-')
            . ($lid !== '' ? '-' . trim(preg_replace('/[^A-Za-z0-9]+/', '-', $lid), '-') : '')
            . '.pdf';

        $this->output
            ->set_content_type('application/pdf')
            ->set_header('Content-Disposition: attachment; filename="' . $filename . '"')
            ->set_header('Content-Length: ' . filesize($pdf_file))
            ->set_output(file_get_contents($pdf_file));

        @unlink($pdf_file);
    }

    /**
     * Shared data for the printable loan form PDFs.
     */
    private function _loan_form_print_data($loanid) {
        $LID = decode_id($loanid);
        $forms = $this->loan_model->loan_form_prefill($LID);
        if (!$forms) {
            return null;
        }
        $forms['company'] = function_exists('company_info') ? company_info() : null;
        return $forms;
    }

    /**
     * TPSTEMPC-12 - Application for Loan (PDF).
     */
    function print_loan_application_pdf($loanid) {
        $this->_loan_form_pdf_download($loanid, 'application');
    }

    /**
     * TPSTEMPC-13 - Co-Makers Statement & Promissory Note (PDF).
     */
    function print_comakers_promissory_pdf($loanid) {
        $this->_loan_form_pdf_download($loanid, 'comakers');
    }

    /**
     * TPSTEMPC-13 - Pledge & Authority (PDF).
     */
    function print_pledge_authority_pdf($loanid) {
        $this->_loan_form_pdf_download($loanid, 'pledge');
    }

    function deletedoc($loanid, $id) {
        $this->db->delete('loan_contract_supportdoc', array('id' => $id));
        redirect(current_lang() . '/loan/loan_security/' . $loanid, 'refresh');
    }

    function remove_guarantor($loanid, $id) {
        $this->db->delete('loan_contract_guarantor', array('id' => $id));
        redirect(current_lang() . '/loan/loan_guarantor/' . $loanid, 'refresh');
    }

    function loan_guarantor($loanid, $edit = null) {
        $this->data['loanid'] = $loanid;
        $LID = decode_id($loanid);

        $info = $this->loan_model->loan_info($LID)->row();
        $this->form_validation->set_rules('customerid', lang('loan_quarantor_name'), 'required');
        if (!$this->ion_auth->in_group('Members')) {
            $this->form_validation->set_rules('relationship', lang('loan_quarantor_relationship'), 'required');
            $this->form_validation->set_rules('asset', lang('loan_quarantor_asset'), 'required');
            if (trim((string) $this->input->post('relationship')) === 'Others') {
                $this->form_validation->set_rules('relationship_other', lang('loan_quarantor_relationship_other'), 'required');
            }
        }
        $upload_photo = TRUE;
        $file_name = 0;

        if (isset($_FILES['file']['name']) && $_FILES['file']['name'] != '') {
            $extension = $this->getExtension($_FILES['file']['name']);
            $file_name = $this->upload_file($_FILES, 'file', 'uploads/document');
            $upload_photo = TRUE;
        }

$pin = current_user()->PIN;
        if ($this->form_validation->run() == TRUE && $upload_photo == true) {
            $relationship = trim((string) $this->input->post('relationship'));
            if ($relationship === 'Others') {
                $relationship = trim((string) $this->input->post('relationship_other'));
            }
            $guarantor = array(
                'LID' => $LID,
                'PID' => trim($this->input->post('customerid')),
                'relationship' => $relationship,
                'declaration' => trim($this->input->post('asset')),
                'PIN' => $pin
            );
            if ($file_name != 0) {
                $guarantor['file'] = $file_name;
            }
            if ($this->ion_auth->in_group('Members')) {
                $guarantor['request'] = 1;
                //================================SMS NOTIFICATION=====================================
                //notify guarantor requested
                $contact = $this->member_model->member_contact($guarantor['PID']);
                if ($contact->phone1 <> '') {
                    $loaninfo = $this->loan_model->loan_info($guarantor['LID'])->row();
                    $memberinfo = $this->member_model->member_basic_info(null, $loaninfo->PID)->row();
                    $message = str_replace('LOAN_NUMBER', $guarantor['LID'], REQUEST_GUARANTOR);
                    $message1 = str_replace('MEMBER_NAME', $memberinfo->firstname . ' ' . $memberinfo->lastname, $message);
                   // $this->smssending->send_sms_single(SENDER, $message1, $contact->phone1);
                }

                //=====================================================================================
            }

            $this->loan_model->add_guarantor($guarantor, $edit);
            $this->session->set_flashdata('message', lang('loan_info_saved'));
            redirect(current_lang() . '/loan/loan_guarantor/' . $loanid . '/' . $edit, 'refresh');
        }

        $this->data['basicinfo'] = $this->member_model->member_basic_info(null, $info->PID, $info->member_id)->row();
        $this->data['contactinfo'] = $this->member_model->member_contact($info->PID);
        $this->data['loaninfo'] = $this->loan_model->loan_info($LID)->row();
        $this->data['guarantor_list'] = $this->loan_model->get_guarantor(null, $LID)->result();
        $selected_guarantor_pid = trim((string) set_value('customerid'));
        $selected_guarantor = null;
        if ($selected_guarantor_pid !== '') {
            $selected_guarantor = $this->member_model->member_basic_info(null, $selected_guarantor_pid)->row();
        }
        $this->data['selected_guarantor'] = $selected_guarantor;
        $this->data['exclude_pid'] = $info->PID;
        $this->data['title'] = lang('loan_guarantors');
        $this->data['content'] = 'loan/loan_guarantor';
        $this->load->view('template', $this->data);
    }

    function loan_evaluation() {
        $this->load->library('pagination');
        $this->data['title'] = lang('loan_evaluation_list');

        if (isset($_GET['row_per_pg'])) {
            $this->session->set_userdata('PER_PAGE', $_GET['row_per_pg']);
        } else if (!$this->session->userdata('PER_PAGE')) {
            $this->session->set_userdata('PER_PAGE', 40);
        }

        $config["per_page"] = $this->session->userdata('PER_PAGE');

        $key = null;
        if (isset($_POST['key']) && $_POST['key'] != '') {
            $key = $_POST['key'];
        } else if (isset($_GET['key']) && $_GET['key'] != '') {
            $key = $_GET['key'];
        }
        if (!is_null($key) && strpos($key, ' - ') !== FALSE) {
            $expl = explode(' - ', $key, 2);
            $key = trim($expl[0]);
        }

        $suffix_array = array();
        if (!is_null($key) && $key !== '') {
            $suffix_array['key'] = $key;
        }
        if (count($suffix_array) > 0) {
            $query_string = http_build_query($suffix_array, '', '&');
            $config['suffix'] = '?' . $query_string;
            $config['first_url'] = site_url(current_lang() . '/loan/loan_evaluation') . '?' . $query_string;
        }

        $config["base_url"] = site_url(current_lang() . '/loan/loan_evaluation/');
        $config["total_rows"] = $this->loan_model->count_loan_wait_evaluation($key);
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
        $this->data['total_rows'] = (int) $config["total_rows"];
        $this->data['page_start'] = (int) $page;
        $this->data['per_page'] = (int) $config["per_page"];
        $this->data['search_key'] = $key;
        $this->data['loan_wait'] = $this->loan_model->loan_wait_evaluation($key, $config["per_page"], $page);
        $this->data['content'] = 'loan/loan_evaluationlist';
        $this->load->view('template', $this->data);
    }

    function loan_guarantor_request() {
        $this->data['title'] = 'Loan Guarantor Request';
        $member = $this->member_model->member_basic_info(null, null, current_user()->member_id)->row();
        $this->data['request'] = $this->db->query("SELECT * FROM loan_contract_guarantor WHERE PID='$member->PID' AND request_status=0")->result();
        $this->data['content'] = 'loan/loan_guarantor_request';
        $this->load->view('template', $this->data);
    }

    function loan_guarantor_respond($id) {
        if (isset($_GET['s'])) {
            if ($_GET['s'] == 'reject') {
                $id = decode_id($id);
                $this->db->update('loan_contract_guarantor', array('request_status' => 2), array('id' => $id));
                $g = $this->db->get_where('loan_contract_guarantor', array('id' => $id))->row();

                $memberinfo = $this->member_model->member_basic_info(null, $g->PID)->row();

                //==================================REJECT NOTFICATION=================================================
                $loaninfo = $this->loan_model->loan_info($g->LID)->row();
                $contact = $this->member_model->member_contact($loaninfo->PID);

                if ($contact->phone1 <> '') {

                    $message = str_replace('LOAN_NUMBER', $g->LID, REQUEST_GUARANTOR_RESPOND);
                    $message1 = str_replace('MEMBER_NAME', $memberinfo->firstname . ' ' . $memberinfo->lastname, $message);
                    $message2 = str_replace('ACTION', 'reject', $message1);
                   // $this->smssending->send_sms_single(SENDER, $message2, $contact->phone1);
                }
                //========================================================================================
                redirect(current_lang() . '/loan/loan_guarantor_request', 'refresh');
            } else if ($_GET['s'] == 'accept') {
                $this->data['id'] = $id;
                $this->data['title'] = 'Loan guarantor responding';
                $id = decode_id($id);

                $this->form_validation->set_rules('relationship', lang('loan_quarantor_relationship'), 'required');
                $this->form_validation->set_rules('asset', lang('loan_quarantor_asset'), 'required');

                $upload_photo = TRUE;
                $file_name = 0;

                if (isset($_FILES['file']['name']) && $_FILES['file']['name'] != '') {
                    $extension = $this->getExtension($_FILES['file']['name']);
                    $file_name = $this->upload_file($_FILES, 'file', 'uploads/document');
                    $upload_photo = TRUE;
                }

$pin = current_user()->PIN;
                if ($this->form_validation->run() == TRUE && $upload_photo == true) {
                    $guarantor = array(
                        'relationship' => trim($this->input->post('relationship')),
                        'declaration' => trim($this->input->post('asset')),
                        'PIN' => $pin
                    );
                    if ($file_name != 0) {
                        $guarantor['file'] = $file_name;
                    }
                    $guarantor['request_status'] = 1;

                    $g = $this->db->get_where('loan_contract_guarantor', array('id' => $id))->row();
                    $memberinfo = $this->member_model->member_basic_info(null, $g->PID)->row();

                    //==================================REJECT NOTFICATION=================================================
                    $loaninfo = $this->loan_model->loan_info($g->LID)->row();
                    $contact = $this->member_model->member_contact($loaninfo->PID);

                    if ($contact->phone1 <> '') {

                        $message = str_replace('LOAN_NUMBER', $g->LID, REQUEST_GUARANTOR_RESPOND);
                        $message1 = str_replace('MEMBER_NAME', $memberinfo->firstname . ' ' . $memberinfo->lastname, $message);
                        $message2 = str_replace('ACTION', 'accept', $message1);
                        //$this->smssending->send_sms_single(SENDER, $message2, $contact->phone1);
                    }


                    $this->loan_model->add_guarantor($guarantor, $id);
                    $this->session->set_flashdata('message', lang('loan_info_saved'));
                    redirect(current_lang() . '/loan/loan_guarantor_request/', 'refresh');
                }

                $g = $this->db->get_where('loan_contract_guarantor', array('id' => $id))->row();
                $loaninfo = $this->loan_model->loan_info($g->LID)->row();
                $this->data['loaninfo'] = $loaninfo;
                $this->data['basicinfo'] = $this->member_model->member_basic_info(null, $loaninfo->PID)->row();
                $this->data['content'] = 'loan/guarantor_respond_accept';
                $this->load->view('template', $this->data);
            }
        } else {
            redirect(base_url(), 'refresh');
        }
    }

    function member_loan_list() {
        $pin = current_user()->PIN;
        $this->data['title'] = 'Loan List';
        $member_id = current_user()->member_id;
        $sql = "SELECT loan_contract.*,loan_status.name FROM loan_contract INNER JOIN members ON members.PID=loan_contract.PID ";
        $sql .= " INNER JOIN loan_status ON loan_status.code=loan_contract.status WHERE loan_contract.member_id='$member_id' AND loan_contract.PIN='$pin'";

        $sql.= " ORDER BY loan_contract.applicationdate ASC";

        $this->data['loan_list'] = $this->_mark_loan_list_edit($this->db->query($sql)->result());
        $this->data['content'] = 'loan/member_loan_list';
        $this->load->view('template', $this->data);
    }

    function loan_evaluation_action($loanid) {
        $pin = current_user()->PIN;
        $this->data['title'] = lang('loan_evaluation_inaction');
        $this->data['loanid'] = $loanid;
        $LID = decode_id($loanid);
        $this->form_validation->set_rules('status', lang('loan_status'), 'required');
        $this->form_validation->set_rules('comment', lang('loan_comment'), 'required');
        if ($this->form_validation->run() == TRUE) {
            $array_data = array(
                'LID' => $LID,
                'status' => $this->input->post('status'),
                'comment' => $this->input->post('comment'),
                'createdby' => current_user()->id,
                'PIN' => $pin,
                
            );

            $create = $this->db->insert('loan_contract_evaluation', $array_data);
            if ($create) {
                //load data
                $evst = $this->input->post('status');
                $up = array('evaluated' => $evst, 'status' => $evst);
                if ($evst == 1) {
                    $up['edit'] = 1;
                }


                //notify user
                $recipient = array();
                if ($evst == 1) {
                    $expl = explode(',', APROVE_LOAN);
                    foreach ($expl as $key => $value) {
                        $std = new stdClass();
                        $std->mobile = $value;
                        $recipient[] = $std;
                    }
                }
                $loaninfo = $this->loan_model->loan_info($LID)->row();
                $member_contact = $this->member_model->member_contact($loaninfo->PID);
                if ($member_contact->phone1 <> '') {
                    $std = new stdClass();
                    $std->mobile = $member_contact->phone1;
                    $recipient[] = $std;
                }
                $member_name = $this->member_model->member_name(null, $loaninfo->PID);
                $message = 'Notification, Loan ' . $loaninfo->PID . '=>' . $member_name . ' Evaluated, STATUS:' . str_replace('&', ' and', $this->db->get_where('loan_status', array('code' => $evst))->row()->name);
                if (count($recipient) > 0) {
                    //$this->smssending->send_sms(SENDER, $message, $recipient);
                }



                $this->db->update('loan_contract', $up, array('LID' => $LID));
                $this->session->set_flashdata('message', lang('loan_info_saved'));
                redirect(current_lang() . '/loan/loan_evaluation_action/' . $loanid, 'refresh');
            }
        }
        if (validation_errors()) {
            $this->data['warning'] = lang('loan_evaluation_error');
        }
        $this->data['loaninfo'] = $this->loan_model->loan_info($LID)->row();
        $this->data['basicinfo'] = $this->member_model->member_basic_info(null, $this->data['loaninfo']->PID, $this->data['loaninfo']->member_id)->row();
        $this->data['contactinfo'] = $this->member_model->member_contact($this->data['loaninfo']->PID);
        $this->data['content'] = 'loan/evaluation_acction';
        $this->load->view('template', $this->data);
    }

    function loan_approval() {
        $this->load->library('pagination');
        $this->data['title'] = lang('loan_approval_list');

        if (isset($_GET['row_per_pg'])) {
            $this->session->set_userdata('PER_PAGE', $_GET['row_per_pg']);
        } else if (!$this->session->userdata('PER_PAGE')) {
            $this->session->set_userdata('PER_PAGE', 40);
        }

        $config["per_page"] = $this->session->userdata('PER_PAGE');

        $key = null;
        if (isset($_POST['key']) && $_POST['key'] != '') {
            $key = $_POST['key'];
        } else if (isset($_GET['key']) && $_GET['key'] != '') {
            $key = $_GET['key'];
        }
        if (!is_null($key) && strpos($key, ' - ') !== FALSE) {
            $expl = explode(' - ', $key, 2);
            $key = trim($expl[0]);
        }

        $date_from_raw = trim((string) $this->input->get_post('date_from'));
        $date_to_raw = trim((string) $this->input->get_post('date_to'));
        $date_from = ($date_from_raw !== '') ? format_date($date_from_raw) : null;
        $date_to = ($date_to_raw !== '') ? format_date($date_to_raw) : null;

        $product_id = trim((string) $this->input->get_post('product_id'));
        if ($product_id === '') {
            $product_id = 'all';
        }

        $suffix_array = array();
        if (!is_null($key) && $key !== '') {
            $suffix_array['key'] = $key;
        }
        if ($date_from_raw !== '') {
            $suffix_array['date_from'] = $date_from_raw;
        }
        if ($date_to_raw !== '') {
            $suffix_array['date_to'] = $date_to_raw;
        }
        if ($product_id !== '' && $product_id !== 'all') {
            $suffix_array['product_id'] = $product_id;
        }
        if (count($suffix_array) > 0) {
            $query_string = http_build_query($suffix_array, '', '&');
            $config['suffix'] = '?' . $query_string;
            $config['first_url'] = site_url(current_lang() . '/loan/loan_approval') . '?' . $query_string;
        }

        $config["base_url"] = site_url(current_lang() . '/loan/loan_approval/');
        $config["total_rows"] = $this->loan_model->count_loan_wait_approval($key, $date_from, $date_to, $product_id);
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
        $this->data['total_rows'] = (int) $config["total_rows"];
        $this->data['page_start'] = (int) $page;
        $this->data['per_page'] = (int) $config["per_page"];
        $this->data['search_key'] = $key;
        $this->data['date_from'] = $date_from_raw;
        $this->data['date_to'] = $date_to_raw;
        $this->data['selected_product_id'] = $product_id;
        $this->data['loan_products'] = $this->setting_model->loanproduct()->result();
        $this->data['loan_wait'] = $this->loan_model->loan_wait_approval($key, $date_from, $date_to, $product_id, $config["per_page"], $page);
        $this->data['content'] = 'loan/loan_wait_toapprove';
        $this->load->view('template', $this->data);
    }

    function loan_approval_action($loanid) {
        $pin = current_user()->PIN;
        $this->data['title'] = lang('loan_approval_inaction');
        $this->data['loanid'] = $loanid;
        $LID = decode_id($loanid);
        $this->form_validation->set_rules('status', lang('loan_status'), 'required');
        $this->form_validation->set_rules('comment', lang('loan_comment'), 'required');
        if ($this->form_validation->run() == TRUE) {
            $array_data = array(
                'LID' => $LID,
                'status' => $this->input->post('status'),
                'comment' => $this->input->post('comment'),
                'createdby' => current_user()->id,
                'PIN' => $pin,
            );

            $create = $this->db->insert('loan_contract_approve', $array_data);
            if ($create) {
                //load data
                $evst = $this->input->post('status');
                $up = array('approval' => $evst, 'status' => $evst);

                $recipient = array();
                if ($evst == 4) {
                    $expl = explode(',', DISBURSE_LOAN);
                    foreach ($expl as $key => $value) {
                        $std = new stdClass();
                        $std->mobile = $value;
                        $recipient[] = $std;
                    }
                }
                
                $loaninfo = $this->loan_model->loan_info($LID)->row();
                $member_contact = $this->member_model->member_contact($loaninfo->PID);
                if ($member_contact->phone1 <> '') {
                    $std = new stdClass();
                    $std->mobile = $member_contact->phone1;
                    $recipient[] = $std;
                }
                $member_name = $this->member_model->member_name(null, $loaninfo->PID);
                $message = 'Notification, Loan ' . $loaninfo->PID . '=>' . $member_name . ' Approved, STATUS:' . str_replace('&', 'and', $this->db->get_where('loan_status', array('code' => $evst))->row()->name);
                if (count($recipient) > 0) {
                   // $this->smssending->send_sms(SENDER, $message, $recipient);
                }

                $this->db->update('loan_contract', $up, array('LID' => $LID));
                $this->session->set_flashdata('message', lang('loan_info_saved'));
                redirect(current_lang() . '/loan/loan_approval_action/' . $loanid, 'refresh');
            }
        }
        if (validation_errors()) {
            $this->data['warning'] = lang('loan_evaluation_error');
        }
        $this->data['loaninfo'] = $this->loan_model->loan_info($LID)->row();
        $this->data['basicinfo'] = $this->member_model->member_basic_info(null, $this->data['loaninfo']->PID, $this->data['loaninfo']->member_id)->row();
        $this->data['contactinfo'] = $this->member_model->member_contact($this->data['loaninfo']->PID);
        $this->data['content'] = 'loan/loan_approval_action';
        $this->load->view('template', $this->data);
    }

    function loan_disbursement() {
        $this->load->library('pagination');
        $this->data['title'] = lang('loan_disbursement');

        if (isset($_GET['row_per_pg'])) {
            $this->session->set_userdata('PER_PAGE', $_GET['row_per_pg']);
        } else if (!$this->session->userdata('PER_PAGE')) {
            $this->session->set_userdata('PER_PAGE', 40);
        }

        $config["per_page"] = $this->session->userdata('PER_PAGE');

        $pid = trim((string) $this->input->get('pid'));
        $product_id = trim((string) $this->input->get('product_id'));
        if ($product_id === '') {
            $product_id = 'all';
        }

        $date_from_raw = trim((string) $this->input->get('date_from'));
        $date_to_raw = trim((string) $this->input->get('date_to'));
        $date_from = ($date_from_raw !== '') ? format_date($date_from_raw) : null;
        $date_to = ($date_to_raw !== '') ? format_date($date_to_raw) : null;

        $this->data['selected_pid'] = $pid;
        $this->data['selected_product_id'] = $product_id;
        $this->data['date_from'] = $date_from_raw;
        $this->data['date_to'] = $date_to_raw;
        $this->data['selected_member_text'] = '';
        if ($pid !== '') {
            $member = $this->member_model->member_basic_info(null, $pid)->row();
            if ($member) {
                $this->data['selected_member_text'] = $member->member_id . ' : '
                    . trim($member->firstname . ' ' . $member->middlename . ' ' . $member->lastname);
            }
        }

        $suffix_array = array();
        if ($pid !== '') {
            $suffix_array['pid'] = $pid;
        }
        if ($product_id !== '' && $product_id !== 'all') {
            $suffix_array['product_id'] = $product_id;
        }
        if ($date_from_raw !== '') {
            $suffix_array['date_from'] = $date_from_raw;
        }
        if ($date_to_raw !== '') {
            $suffix_array['date_to'] = $date_to_raw;
        }
        if (count($suffix_array) > 0) {
            $query_string = http_build_query($suffix_array, '', '&');
            $config['suffix'] = '?' . $query_string;
            $config['first_url'] = site_url(current_lang() . '/loan/loan_disbursement') . '?' . $query_string;
        }

        $config["base_url"] = site_url(current_lang() . '/loan/loan_disbursement/');
        $config["total_rows"] = $this->loan_model->count_loan_wait_disburse(
            $pid !== '' ? $pid : null,
            $product_id,
            $date_from,
            $date_to
        );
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
        $this->data['total_rows'] = (int) $config["total_rows"];
        $this->data['page_start'] = (int) $page;
        $this->data['per_page'] = (int) $config["per_page"];
        $this->data['loan_products'] = $this->setting_model->loanproduct()->result();
        $this->data['loan_wait'] = $this->loan_model->loan_wait_disburse(
            $pid !== '' ? $pid : null,
            $product_id,
            $date_from,
            $date_to,
            $config["per_page"],
            $page
        );
        $this->data['content'] = 'loan/loan_wait_disburse';
        $this->load->view('template', $this->data);
    }

    /**
     * Select2 AJAX member search for loan disbursement filters.
     */
    function search_member_select2() {
        $term = trim((string) $this->input->get('q'));
        $exclude_pid = trim((string) $this->input->get('exclude_pid'));
        $limit = 20;
        $results = array();

        if ($term !== '') {
            $members = $this->member_model->search_member($term, 1, 1, $limit, 0);
            if (!empty($members)) {
                foreach ($members as $member) {
                    if ($exclude_pid !== '' && (string) $member->PID === $exclude_pid) {
                        continue;
                    }
                    $fullname = trim($member->firstname . ' ' . $member->middlename . ' ' . $member->lastname);
                    $results[] = array(
                        'id' => $member->PID,
                        'text' => $member->member_id . ' : ' . $fullname
                    );
                }
            }
        }

        header('Content-Type: application/json');
        echo json_encode(array('results' => $results));
    }

    /**
     * New loan disbursement entry (Option A + B): payment method dropdown + editable accounting lines.
     * Credit account comes from selected payment method; user can edit/add/remove lines.
     */
    function loan_disburse_entry($loanid) {
        $pin = current_user()->PIN;
        $this->data['title'] = lang('loan_disburse_inaction');
        $this->data['loanid'] = $loanid;
        $LID = decode_id($loanid);
        $loaninfo = $this->loan_model->loan_info($LID)->row();
        if (!$loaninfo || $loaninfo->PIN != $pin) {
            $this->session->set_flashdata('warning', lang('loan_evaluation_error'));
            redirect(current_lang() . '/loan/loan_disbursement', 'refresh');
            return;
        }
        if ((int) $loaninfo->status !== 4) {
            $this->session->set_flashdata('warning', lang('loan_release_not_approved'));
            redirect(current_lang() . '/loan/loan_disbursement', 'refresh');
            return;
        }
        if ((string) $loaninfo->disburse !== '0' && (int) $loaninfo->disburse !== 0) {
            $this->session->set_flashdata('warning', lang('loan_release_already_disbursed'));
            redirect(current_lang() . '/loan/loan_disbursement', 'refresh');
            return;
        }

        $existing_release = $this->loan_model->get_pending_release($LID, $pin);
        if ($existing_release && isset($existing_release->release_status) && $existing_release->release_status === 'draft') {
            // Cash Disbursement draft stays locked here. A restructuring OR draft
            // may be edited on the worksheet while the receipt is still unposted.
            if (!empty($existing_release->cash_disbursement_id)) {
                $cd_note = ' (Cash Disbursement ID ' . (int) $existing_release->cash_disbursement_id . ')';
                $this->session->set_flashdata('warning', lang('loan_release_linked_to_cd') . $cd_note);
                redirect(current_lang() . '/loan/loan_disbursement', 'refresh');
                return;
            }
            if (!empty($existing_release->cash_receipt_id)) {
                $this->load->model('cash_receipt_model');
                $linked_cr_id = (int) $existing_release->cash_receipt_id;
                if ($this->cash_receipt_model->is_receipt_posted_to_gl($linked_cr_id)) {
                    $this->session->set_flashdata('warning', lang('loan_restructure_posted_edit_blocked'));
                    redirect(current_lang() . '/cash_receipt/cash_receipt_view/' . encode_id($linked_cr_id), 'refresh');
                    return;
                }
            } else {
                $this->session->set_flashdata('warning', lang('loan_release_linked_to_cd'));
                redirect(current_lang() . '/loan/loan_disbursement', 'refresh');
                return;
            }
        }
        // release_status=pending, or draft linked to an unposted restructuring OR:
        // allow re-open/edit of the worksheet.

        $this->form_validation->set_rules('disbursedate', lang('loan_disburse_date'), 'required|valid_date');
        $this->form_validation->set_rules('comment', lang('loan_comment'), 'required');
        $this->form_validation->set_rules('payment_method', lang('loan_disburse_payment_method'), 'required');
        if ($this->db->query("SHOW COLUMNS FROM loan_contract_disburse LIKE 'disburse_no'")->row()) {
            $this->form_validation->set_rules('disburse_no', lang('loan_disburse_no'), 'required|callback_check_loan_disburse_no');
        }

        $restructure_built = false;
        $release_document = 'cash_disbursement';
        if ($this->form_validation->run() == TRUE) {
            $accounts = $this->input->post('account');
            $debits = $this->input->post('debit');
            $credits = $this->input->post('credit');
            $line_descriptions = $this->input->post('line_description');
            $savings_accounts = $this->input->post('savings_account');
            $savings_coa_map = array();
            foreach ($this->finance_model->savings_coa_list() as $coa) {
                $savings_coa_map[(string) $coa] = true;
            }
            $line_items = array();
            $total_debit = 0;
            $total_credit = 0;
            if (is_array($accounts)) {
                foreach ($accounts as $key => $account) {
                    $debit = isset($debits[$key]) ? floatval(str_replace(',', '', $debits[$key])) : 0;
                    $credit = isset($credits[$key]) ? floatval(str_replace(',', '', $credits[$key])) : 0;
                    if (!empty($account) && ($debit > 0 || $credit > 0)) {
                        $savings_link = '';
                        if (is_array($savings_accounts) && isset($savings_accounts[$key])) {
                            $savings_link = trim((string) $savings_accounts[$key]);
                        }
                        if (isset($savings_coa_map[(string) $account]) && $savings_link === '') {
                            $this->data['warning'] = lang('loan_disburse_savings_link_required');
                        }
                        $line_items[] = array(
                            'account' => $account,
                            'debit' => $debit,
                            'credit' => $credit,
                            'description' => isset($line_descriptions[$key]) ? $line_descriptions[$key] : '',
                            'savings_account' => $savings_link,
                        );
                        $total_debit += $debit;
                        $total_credit += $credit;
                    }
                }
            }

            // Validate selected offset loans (same member, active, outstanding).
            // Each old loan may carry an override of its payoff: principal /
            // interest / penalty / other plus any waived penalty or interest.
            $offset_lids = $this->input->post('offset_loans');
            $offset_loans_selected = array();
            $offset_total = 0.0;
            $offset_breakdown = array();
            $offset_accounts = array();
            $waived_penalty_total = 0.0;
            $waived_interest_total = 0.0;
            if (is_array($offset_lids)) {
                foreach ($offset_lids as $old_lid) {
                    $old_lid = trim($old_lid);
                    if ($old_lid === '' || $old_lid === $LID) {
                        continue;
                    }
                    $old = $this->loan_model->loan_info($old_lid)->row();
                    if (!$old || (string) $old->PIN !== (string) $pin || (string) $old->PID !== (string) $loaninfo->PID) {
                        $this->data['warning'] = lang('loan_offset_invalid_loan') . ' (' . htmlspecialchars($old_lid) . ')';
                        $offset_loans_selected = array();
                        break;
                    }
                    if ((int) $old->status !== 4 || (int) $old->disburse !== 1) {
                        $this->data['warning'] = lang('loan_offset_invalid_loan') . ' (' . htmlspecialchars($old_lid) . ')';
                        $offset_loans_selected = array();
                        break;
                    }

                    // Assessed payoff for this old loan (no override yet).
                    $assessed = $this->loan_model->get_loan_outstanding_for_offset($old_lid);
                    if (!$assessed || $assessed['assessed'] <= 0.009) {
                        continue;
                    }

                    $row = array();
                    foreach (array('principal', 'interest', 'penalty', 'other', 'penalty_waived', 'interest_waived') as $key) {
                        $posted = $this->input->post('offset_' . $key);
                        if (is_array($posted) && array_key_exists($old_lid, $posted) && $posted[$old_lid] !== '') {
                            $row[$key] = round((float) str_replace(',', '', $posted[$old_lid]), 2);
                        } else {
                            // Fall back to the assessed figure for the components the
                            // worksheet does not submit (other / waived).
                            $default_key = ($key === 'principal') ? 'principal' : $key;
                            $row[$key] = isset($assessed[$default_key]) ? round((float) $assessed[$default_key], 2) : 0.0;
                        }
                    }
                    if (isset($assessed['penalty_days'])) {
                        $row['penalty_days'] = (int) $assessed['penalty_days'];
                    }
                    foreach (array('reason_code' => 'offset_reason', 'reason_note' => 'offset_reason_note') as $field => $post_key) {
                        $posted = $this->input->post($post_key);
                        if (is_array($posted) && !empty($posted[$old_lid])) {
                            $row[$field] = trim((string) $posted[$old_lid]);
                        }
                    }

                    $row['penalty_waived'] = min(max(0, $row['penalty_waived']), max(0, $row['penalty']));
                    $row['interest_waived'] = min(max(0, $row['interest_waived']), max(0, $row['interest']));
                    $row['principal'] = max(0, $row['principal']);
                    $row['interest'] = max(0, $row['interest']);
                    $row['penalty'] = max(0, $row['penalty']);
                    $row['other'] = max(0, $row['other']);

                    if (($row['penalty_waived'] > 0.009 || $row['interest_waived'] > 0.009)
                            && empty($row['reason_code'])) {
                        $this->data['warning'] = sprintf(lang('loan_waiver_reason_required'), htmlspecialchars($old_lid));
                    }

                    $row_payoff = round(
                        $row['principal'] + $row['interest'] + $row['penalty'] + $row['other']
                        - $row['penalty_waived'] - $row['interest_waived'],
                        2
                    );
                    if ($row_payoff <= 0.009) {
                        continue;
                    }

                    // Every payoff component with an amount needs its GL account.
                    // Without it the worksheet drops the credit leg while the net
                    // cash still falls by the payoff, leaving the entry unbalanced.
                    $offset_leg_accounts = array(
                        'principal' => 'principle_account',
                        'interest' => 'interest_account',
                        'penalty' => 'penalty_account',
                        'other' => 'principle_account',
                    );
                    foreach ($offset_leg_accounts as $leg_component => $leg_account_key) {
                        if ($row[$leg_component] > 0.009 && empty($assessed[$leg_account_key])) {
                            $this->data['warning'] = sprintf(
                                lang('loan_offset_account_missing'),
                                htmlspecialchars($old_lid . ' (' . $leg_component . ')')
                            );
                            break;
                        }
                    }

                    $this->load->model('cash_receipt_model');
                    $pending_receipt = $this->cash_receipt_model->get_unposted_loan_repayment_for_loan($old_lid);
                    if ($pending_receipt) {
                        $this->data['warning'] = sprintf(lang('loan_repay_pending_cash_receipt'), $pending_receipt->receipt_no);
                        $offset_loans_selected = array();
                        break;
                    }

                    $waived_penalty_total = round($waived_penalty_total + $row['penalty_waived'], 2);
                    $waived_interest_total = round($waived_interest_total + $row['interest_waived'], 2);
                    // Product accounts kept for waiver / settlement side effects.
                    $offset_accounts[(string) $old_lid] = array(
                        'principle_account' => isset($assessed['principle_account']) ? (string) $assessed['principle_account'] : '',
                        'penalty_account' => isset($assessed['penalty_account']) ? (string) $assessed['penalty_account'] : '',
                        'interest_account' => isset($assessed['interest_account']) ? (string) $assessed['interest_account'] : '',
                        'penalty_waived_account' => isset($assessed['penalty_waived_account']) ? (string) $assessed['penalty_waived_account'] : '',
                        'interest_waived_account' => isset($assessed['interest_waived_account']) ? (string) $assessed['interest_waived_account'] : '',
                    );
                    $offset_breakdown[(string) $old_lid] = $row;
                    $offset_loans_selected[] = array('LID' => $old_lid, 'breakdown' => $row, 'payoff' => $row_payoff);
                    $offset_total += $row_payoff;
                }
            }
            $offset_total = round($offset_total, 2);
            $waived_total = round($waived_penalty_total + $waived_interest_total, 2);

            // Offsetting an old loan: keep the Accounting Entries the operator
            // saved on the worksheet. Entry Restructuring of Loans (OR) and the
            // linked Cash Disbursement both copy those stored lines — do not
            // rebuild/replace them here.
            if (!empty($offset_loans_selected) && empty($this->data['warning'])) {
                $this->load->helper('loan_restructure');
                if (empty($line_items)) {
                    $this->data['warning'] = lang('loan_disburse_entries_required');
                } else {
                    $total_debit = 0.0;
                    $total_credit = 0.0;
                    foreach ($line_items as $item) {
                        $total_debit += isset($item['debit']) ? floatval($item['debit']) : 0;
                        $total_credit += isset($item['credit']) ? floatval($item['credit']) : 0;
                    }
                    $total_debit = round($total_debit, 2);
                    $total_credit = round($total_credit, 2);
                    $release_document = restructure_document_from_lines($line_items);
                    $restructure_built = true;
                }
            }

            // Legacy path for a waiver that did not go through the restructuring
            // builder. Offset releases are built above and must not reach this
            // block: it used to credit the waived income a second time.
            if (empty($restructure_built) && $waived_total > 0.009) {
                $waiver_contra_accounts = array();
                foreach ($offset_accounts as $acct) {
                    foreach (array('penalty_waived_account', 'interest_waived_account') as $acct_key) {
                        if (!empty($acct[$acct_key])) {
                            $waiver_contra_accounts[(string) $acct[$acct_key]] = true;
                        }
                    }
                }

                // Drop whatever waiver lines the client sent - both legs: the
                // contra debit by account, the recognised income by description.
                $kept_lines = array();
                foreach ($line_items as $item) {
                    $line_account = isset($item['account']) ? trim((string) $item['account']) : '';
                    $line_desc = isset($item['description']) ? trim((string) $item['description']) : '';
                    if ($line_account !== '' && isset($waiver_contra_accounts[$line_account])) {
                        continue;
                    }
                    if (preg_match('/^(penalty|interest) waived\b/i', $line_desc)) {
                        continue;
                    }
                    $kept_lines[] = $item;
                }
                $line_items = $kept_lines;

                $waiver_missing_account = '';
                foreach ($offset_breakdown as $breakdown_lid => $breakdown_row) {
                    $acct = isset($offset_accounts[(string) $breakdown_lid]) ? $offset_accounts[(string) $breakdown_lid] : array();
                    $waiver_pairs = array(
                        array(
                            'label' => 'Penalty',
                            'amount' => isset($breakdown_row['penalty_waived']) ? round((float) $breakdown_row['penalty_waived'], 2) : 0.0,
                            'contra' => isset($acct['penalty_waived_account']) ? (string) $acct['penalty_waived_account'] : '',
                            'income' => isset($acct['penalty_account']) ? (string) $acct['penalty_account'] : '',
                        ),
                        array(
                            'label' => 'Interest',
                            'amount' => isset($breakdown_row['interest_waived']) ? round((float) $breakdown_row['interest_waived'], 2) : 0.0,
                            'contra' => isset($acct['interest_waived_account']) ? (string) $acct['interest_waived_account'] : '',
                            'income' => isset($acct['interest_account']) ? (string) $acct['interest_account'] : '',
                        ),
                    );
                    foreach ($waiver_pairs as $waiver_pair) {
                        if ($waiver_pair['amount'] <= 0.009) {
                            continue;
                        }
                        if ($waiver_pair['contra'] === '' || $waiver_pair['income'] === '') {
                            $waiver_missing_account = $breakdown_lid . ' (' . strtolower($waiver_pair['label']) . ')';
                            continue;
                        }
                        // Recognise the income gross, then contra the concession.
                        $line_items[] = array(
                            'account' => $waiver_pair['contra'],
                            'debit' => $waiver_pair['amount'],
                            'credit' => 0,
                            'description' => $waiver_pair['label'] . ' waived ' . $breakdown_lid,
                        );
                        $line_items[] = array(
                            'account' => $waiver_pair['income'],
                            'debit' => 0,
                            'credit' => $waiver_pair['amount'],
                            'description' => $waiver_pair['label'] . ' waived ' . $breakdown_lid . ' (income recognised)',
                        );
                    }
                }

                if ($waiver_missing_account !== '') {
                    $this->data['warning'] = sprintf(
                        lang('loan_waiver_account_missing'),
                        htmlspecialchars($waiver_missing_account)
                    );
                }

                // Re-derive the totals so the balance check below sees the
                // normalised set rather than whatever the client submitted.
                $total_debit = 0.0;
                $total_credit = 0.0;
                foreach ($line_items as $item) {
                    $total_debit += isset($item['debit']) ? floatval($item['debit']) : 0;
                    $total_credit += isset($item['credit']) ? floatval($item['credit']) : 0;
                }
                $total_debit = round($total_debit, 2);
                $total_credit = round($total_credit, 2);
            }

            // Proceeds deductions are entered directly in Accounting Entries.
            $deduction_defs = loan_disbursement_default_deductions();
            $deduction_by_account = array();
            foreach ($deduction_defs as $ded) {
                $deduction_by_account[(string) $ded['account']] = $ded;
            }
            $deduction_total = 0.0;
            $deduction_labels = array();
            foreach ($line_items as $item) {
                $account = isset($item['account']) ? (string) $item['account'] : '';
                $credit = isset($item['credit']) ? floatval($item['credit']) : 0;
                if ($credit > 0.009 && isset($deduction_by_account[$account])) {
                    $deduction_total += $credit;
                    $deduction_labels[] = $deduction_by_account[$account]['label'] . ' ' . number_format($credit, 2);
                }
            }
            $deduction_total = round($deduction_total, 2);

            // A payoff larger than the new loan is allowed: the member covers the
            // difference in cash (a top-up debit line on the worksheet), so this is
            // an informational note rather than a block.
            if (($offset_total + $deduction_total) > (floatval($loaninfo->basic_amount) + 0.009)) {
                $this->data['info'] = sprintf(
                    lang('loan_offset_topup_needed'),
                    number_format(($offset_total + $deduction_total) - floatval($loaninfo->basic_amount), 2)
                );
            }

            if (!empty($this->data['warning'])) {
                // fall through to redisplay form
            } elseif (empty($line_items)) {
                $this->data['warning'] = lang('loan_disburse_entries_required');
            } elseif (abs($total_debit - $total_credit) > 0.01) {
                $this->data['warning'] = lang('debits_credits_not_balanced');
            } else {
                $payment_method_id = $this->input->post('payment_method');
                $payment_method_name = '';
                if (isset($this->data['payment_methods_by_id'][$payment_method_id])) {
                    $payment_method_name = $this->data['payment_methods_by_id'][$payment_method_id]->name;
                } else {
                    $this->load->model('payment_method_config_model');
                    $pm = $this->payment_method_config_model->get_payment_method_by_id($payment_method_id, $pin);
                    $payment_method_name = $pm ? $pm->name : 'Cash';
                }

                $disburse_date = format_date(trim($this->input->post('disbursedate')));
                $comment = $this->input->post('comment');
                $offset_ids = array();
                if (!empty($offset_loans_selected)) {
                    foreach ($offset_loans_selected as $o) {
                        $offset_ids[] = $o['LID'];
                    }
                    $comment = trim($comment . ' | Offset: ' . implode(', ', $offset_ids) . ' (Total ' . number_format($offset_total, 2) . ')');
                    $this->loan_model->ensure_offset_loans_column();
                }
                if ($waived_total > 0.009) {
                    $waiver_bits = array();
                    if ($waived_penalty_total > 0.009) {
                        $waiver_bits[] = 'penalty ' . number_format($waived_penalty_total, 2);
                    }
                    if ($waived_interest_total > 0.009) {
                        $waiver_bits[] = 'interest ' . number_format($waived_interest_total, 2);
                    }
                    $comment = trim($comment . ' | Waived: ' . implode(', ', $waiver_bits));
                }
                if ($deduction_total > 0 && !empty($deduction_labels)) {
                    $comment = trim($comment . ' | Deductions: ' . implode(', ', $deduction_labels));
                }
                $array_data = array(
                    'LID' => $LID,
                    'disbursedate' => $disburse_date,
                    'comment' => $comment,
                    'createdby' => current_user()->id,
                    'PIN' => $pin,
                );
                if ($this->db->query("SHOW COLUMNS FROM loan_contract_disburse LIKE 'disburse_no'")->row()) {
                    $array_data['disburse_no'] = trim($this->input->post('disburse_no'));
                }
                if ($this->db->query("SHOW COLUMNS FROM loan_contract_disburse LIKE 'payment_method'")->row()) {
                    $array_data['payment_method'] = $payment_method_name;
                }
                $array_data['offset_loan_ids'] = !empty($offset_ids) ? json_encode(array_values($offset_ids)) : null;

                $this->db->trans_start();
                $this->loan_model->ensure_release_workflow_columns();
                $this->loan_model->save_pending_release($LID, $array_data, $line_items);

                if (!empty($offset_loans_selected)) {
                    $this->db->where('LID', $LID)->where('PIN', $pin)->update('loan_contract', array(
                        'offset_loans' => implode(',', $offset_ids),
                    ));
                }

                // Persist the edited payoff so the settlement follows the GL.
                $this->loan_model->save_offset_breakdown($LID, $pin, $offset_breakdown);

                // Audit the waivers. Every waiver starts as pending and must be
                // approved by a Manager/Treasurer before the payout can be posted.
                $waiver_pending = 0;
                if ($waived_total > 0.009) {
                    $this->loan_model->ensure_loan_waiver_log_table();
                    foreach ($offset_breakdown as $old_lid => $row) {
                        foreach (array('penalty', 'interest') as $type) {
                            $waived_key = $type . '_waived';
                            $waived_amount = isset($row[$waived_key]) ? round((float) $row[$waived_key], 2) : 0.0;
                            if ($waived_amount <= 0.009) {
                                continue;
                            }
                            $collected = ($type === 'penalty')
                                ? round(max(0, (float) $row['penalty'] - $waived_amount), 2)
                                : round(max(0, (float) $row['interest'] - $waived_amount), 2);
                            $this->loan_model->create_loan_waiver(array(
                                'LID' => $old_lid,
                                'ref_lid' => $LID,
                                'source' => 'release_offset',
                                'waiver_type' => $type,
                                'assessed' => round($waived_amount + $collected, 2),
                                'waived' => $waived_amount,
                                'collected' => $collected,
                                'reason_code' => isset($row['reason_code']) ? $row['reason_code'] : '',
                                'reason_note' => isset($row['reason_note']) ? $row['reason_note'] : '',
                                'status' => 'pending',
                            ));
                            $waiver_pending++;
                        }
                    }
                }

                if (empty($this->data['warning'])) {
                    $this->db->trans_complete();

                    if ($this->db->trans_status() === FALSE) {
                        $this->data['warning'] = lang('loan_evaluation_error') . ' Transaction was rolled back. Please try again or contact support.';
                    } else {
                        $synced_cr = ($release_document === 'cash_receipt')
                            ? $this->loan_model->get_pending_release($LID, $pin)
                            : null;
                        if ($release_document === 'cash_receipt' && $synced_cr && !empty($synced_cr->cash_receipt_id)) {
                            $msg = lang('loan_restructure_worksheet_synced');
                        } elseif ($release_document === 'cash_receipt') {
                            $msg = lang('loan_restructure_saved_or');
                        } else {
                            $msg = lang('loan_release_saved');
                        }
                        if (!empty($offset_loans_selected)) {
                            $msg .= ' ' . sprintf(lang('loan_offset_pending'), count($offset_loans_selected), number_format($offset_total, 2));
                        }
                        if (!empty($waiver_pending)) {
                            $msg .= ' ' . sprintf(lang('loan_waiver_pending_notice'), $waiver_pending);
                        }
                        $this->session->set_flashdata('message', $msg);
                        if ($release_document === 'cash_receipt') {
                            if ($synced_cr && !empty($synced_cr->cash_receipt_id)) {
                                redirect(current_lang() . '/cash_receipt/cash_receipt_view/' . encode_id((int) $synced_cr->cash_receipt_id), 'refresh');
                            }
                            redirect(current_lang() . '/cash_receipt/loan_restructure/' . encode_id($LID), 'refresh');
                        } else {
                            redirect(current_lang() . '/loan/loan_disbursement', 'refresh');
                        }
                        return;
                    }
                }
                if ($this->db->trans_status() !== FALSE) {
                    $this->db->trans_complete();
                }
            }
        }

        $this->data['loaninfo'] = $loaninfo;
        $product = $this->setting_model->loanproduct($loaninfo->product_type)->row();
        $this->data['loan_principle_account'] = $product ? $product->loan_principle_account : '';
        $this->data['account_list'] = $this->finance_model->account_chart_by_accounttype();
        $this->load->model('payment_method_config_model');
        $payment_methods = $this->payment_method_config_model->get_all_payment_methods();
        $this->data['payment_methods'] = array();
        $this->data['payment_methods_by_id'] = array();
        $default_credit_account = null;
        $first_id = null;
        $cash_id = null;
        foreach ($payment_methods as $method) {
            $this->data['payment_methods'][$method->id] = $method->name;
            $this->data['payment_methods_by_id'][$method->id] = $method;
            if ($first_id === null) {
                $first_id = $method->id;
            }
            if ($cash_id === null && isset($method->name) && strcasecmp(trim($method->name), 'cash') === 0) {
                $cash_id = $method->id;
            }
        }
        $default_payment_method_id = $cash_id !== null ? $cash_id : $first_id;
        if ($default_payment_method_id !== null) {
            $default_credit_account = $this->loan_model->get_credit_account_for_payment_method($default_payment_method_id);
        }
        $this->data['default_credit_account'] = $default_credit_account;
        $this->data['default_payment_method_id'] = $default_payment_method_id;
        $this->data['show_disburse_no'] = (bool) $this->db->query("SHOW COLUMNS FROM loan_contract_disburse LIKE 'disburse_no'")->row();
        $this->data['next_disburse_no'] = $this->loan_model->get_next_loan_disburse_no();
        $this->data['existing_release'] = $existing_release;
        $this->data['existing_gl_items'] = array();
        if ($existing_release) {
            $this->data['existing_gl_items'] = $this->loan_model->get_disbursement_gl_items($LID, $pin);
            if (!empty($existing_release->disburse_no)) {
                $this->data['next_disburse_no'] = $existing_release->disburse_no;
            }
            if (!empty($existing_release->payment_method)) {
                $pm_name = strtolower(trim((string) $existing_release->payment_method));
                foreach ($payment_methods as $method) {
                    if (strtolower(trim((string) $method->name)) === $pm_name) {
                        $this->data['default_payment_method_id'] = $method->id;
                        $this->data['default_credit_account'] = $this->loan_model->get_credit_account_for_payment_method($method->id);
                        break;
                    }
                }
            }
            if (!empty($existing_release->offset_loan_ids)) {
                $decoded_offsets = json_decode($existing_release->offset_loan_ids, true);
                if (is_array($decoded_offsets) && empty($this->data['selected_offset_loans'])) {
                    // selected_offset_loans set below after post check; stash for later
                    $this->data['_release_offset_loans'] = $decoded_offsets;
                }
            }
        }
        $payment_method_credit_accounts = array();
        foreach ($payment_methods as $method) {
            $payment_method_credit_accounts[$method->id] = $this->loan_model->get_credit_account_for_payment_method($method->id);
        }
        $this->data['payment_method_credit_accounts'] = $payment_method_credit_accounts;

        // Default proceeds deduction templates (Filing Fee, Service Fee, etc.)
        $deductions = loan_disbursement_default_deductions();
        foreach ($deductions as $di => $ded) {
            $deductions[$di]['amount'] = 0;
        }
        $this->data['disburse_deductions'] = $deductions;

        // Offset / reloan: other active loans for this member.
        // Saved overrides are re-applied so the edited payoff survives a reopen.
        $saved_offset_breakdown = $existing_release ? $this->loan_model->decode_offset_breakdown($existing_release) : array();
        $this->data['offset_breakdown'] = $saved_offset_breakdown;
        $offsetable = $this->loan_model->get_offsetable_loans($loaninfo->PID, $LID, $saved_offset_breakdown);
        $this->data['offsetable_loans'] = $offsetable;
        $offset_json = array();
        foreach ($offsetable as $ol) {
            $offset_json[] = array(
                'LID' => $ol->LID,
                'principal' => floatval($ol->principal_outstanding),
                'interest' => floatval($ol->interest_outstanding),
                'penalty' => floatval($ol->penalty_outstanding),
                'other' => floatval($ol->other_outstanding),
                'penalty_waived' => floatval($ol->penalty_waived),
                'interest_waived' => floatval($ol->interest_waived),
                'penalty_days' => (int) $ol->penalty_days,
                'assessed' => floatval($ol->assessed_outstanding),
                'total' => floatval($ol->total_outstanding),
                'principle_account' => $ol->principle_account,
                'interest_account' => $ol->interest_account,
                'penalty_account' => $ol->penalty_account,
                'penalty_waived_account' => $ol->penalty_waived_account,
                'interest_waived_account' => $ol->interest_waived_account,
                'product_name' => $ol->product_name,
                'basic_amount' => floatval($ol->basic_amount),
            );
        }
        $this->data['offsetable_loans_json'] = $offset_json;

        // Payoff components the worksheet needs so it can rebuild the journal
        // lines (and the gross-then-waive pairs) without recomputing anything.
        $this->data['offset_new_amount'] = round(floatval($loaninfo->basic_amount), 2);
        $this->data['waiver_reason_codes'] = function_exists('loan_waiver_reason_codes') ? loan_waiver_reason_codes() : array();
        $this->data['can_approve_waiver'] = $this->loan_model->user_can_approve_waiver();
        $this->data['pending_waivers'] = $existing_release
            ? $this->loan_model->count_pending_waivers($LID, $pin, $LID)
            : 0;
        $posted_offsets = $this->input->post('offset_loans');
        if (is_array($posted_offsets)) {
            $this->data['selected_offset_loans'] = $posted_offsets;
        } elseif (!empty($this->data['_release_offset_loans']) && is_array($this->data['_release_offset_loans'])) {
            $this->data['selected_offset_loans'] = $this->data['_release_offset_loans'];
        } else {
            $this->data['selected_offset_loans'] = array();
        }
        unset($this->data['_release_offset_loans']);

        // Savings COA → member savings accounts for worksheet Link To dropdown.
        $savings_coa_list = $this->finance_model->savings_coa_list();
        $savings_accounts_by_coa = array();
        foreach ($savings_coa_list as $coa) {
            $savings_accounts_by_coa[(string) $coa] = array();
        }
        foreach ($this->finance_model->savings_member_account_list() as $sa) {
            if ((string) $sa->PID !== (string) $loaninfo->PID) {
                continue;
            }
            $coa_key = isset($sa->coa_account) ? trim((string) $sa->coa_account) : '';
            if ($coa_key === '' || !isset($savings_accounts_by_coa[$coa_key])) {
                continue;
            }
            $type_name = !empty($sa->account_type_name) ? $sa->account_type_name : 'Savings';
            $label = $sa->account;
            if (!empty($sa->old_members_acct)) {
                $label .= ' (' . $sa->old_members_acct . ')';
            }
            $label .= ' — bal ' . number_format(isset($sa->balance) ? (float) $sa->balance : 0, 2);
            $savings_accounts_by_coa[$coa_key][] = array(
                'account' => (string) $sa->account,
                'label' => $label,
                'type_name' => $type_name,
                'balance' => isset($sa->balance) ? (float) $sa->balance : 0,
            );
        }
        $this->data['savings_coa_list'] = $savings_coa_list;
        $this->data['savings_accounts_by_coa'] = $savings_accounts_by_coa;

        $this->data['basicinfo'] = $this->member_model->member_basic_info(null, $loaninfo->PID, $loaninfo->member_id)->row();
        $this->data['contactinfo'] = $this->member_model->member_contact($loaninfo->PID);
        $this->data['content'] = 'loan/loan_disburse_entry';
        $this->load->view('template', $this->data);
    }

    /**
     * Form validation callback: ensure loan disbursement number is unique for this PIN.
     */
    function check_loan_disburse_no($disburse_no) {
        if (empty(trim($disburse_no))) {
            return TRUE;
        }
        $loanid = $this->uri->segment(4);
        $exclude_lid = $loanid ? decode_id($loanid) : null;
        if ($this->loan_model->loan_disburse_no_exists(trim($disburse_no), $exclude_lid)) {
            $this->form_validation->set_message('check_loan_disburse_no', lang('loan_disburse_no_exists'));
            return FALSE;
        }
        return TRUE;
    }

    function loan_disburse_action($loanid) {
        $pin = current_user()->PIN;
        $this->data['title'] = lang('loan_disburse_inaction');
        $this->data['loanid'] = $loanid;
        $LID = decode_id($loanid);
        $this->form_validation->set_rules('disbursedate', lang('loan_disburse_date'), 'required|valid_date');
        $this->form_validation->set_rules('comment', lang('loan_comment'), 'required');
        if ($this->form_validation->run() == TRUE) {
            $array_data = array(
                'LID' => $LID,
                'disbursedate' => format_date(trim($this->input->post('disbursedate'))),
                'comment' => $this->input->post('comment'),
                'createdby' => current_user()->id,
                'PIN' => $pin,
            );

            // Validate the repayment schedule BEFORE anything is written. Building it
            // from the contract's own terms is the only way to know whether those terms
            // amortise; when they do not, the rows carry negative interest and both the
            // Amount Due panels and the GL split inherit it. Refuse the release here so
            // the terms are corrected instead of storing a schedule that cannot be posted.
            $infodata = $this->loan_model->loan_info($LID)->row();
            if (!$infodata) {
                $this->session->set_flashdata('warning', lang('loan_form_not_found'));
                redirect(current_lang() . '/loan/loan_disburse_action/' . $loanid, 'refresh');
                return;
            }
            $product = $this->setting_model->loanproduct($infodata->product_type)->row();
            if (!$product) {
                $this->session->set_flashdata('warning', lang('loan_beginning_balance_product_not_found'));
                redirect(current_lang() . '/loan/loan_disburse_action/' . $loanid, 'refresh');
                return;
            }
            // First installment falls due one period after the disbursement
            // (or the next May 15 / Nov 15 bonus date for Bonus Loans).
            $first_due = $this->loanbase->first_due_date($array_data['disbursedate'], $product->interval, $infodata->number_istallment, $infodata->product_type, $product->name);
            $schedule = $this->loanbase->create_repayment_schedule($infodata->installment_amount, $infodata->rate, $infodata->number_istallment, $first_due, $infodata->basic_amount, $LID, $product->interest_method, $product->interval, $infodata->product_type, $product->name);
            $overrun = $this->loanbase->schedule_overrun($schedule, $infodata->basic_amount);
            if (!$overrun['ok']) {
                $this->session->set_flashdata('warning', sprintf(
                    lang('loan_schedule_overrun'),
                    number_format($overrun['total_principle'], 2),
                    number_format((float) $infodata->basic_amount, 2)
                ));
                redirect(current_lang() . '/loan/loan_disburse_action/' . $loanid, 'refresh');
                return;
            }

            $this->db->trans_start();
            $create = $this->db->insert('loan_contract_disburse', $array_data);
            if ($create) {
                //load data

                $up = array('disburse' => 1);
                $this->db->update('loan_contract', $up, array('LID' => $LID));

                // insert repay schedule
                $infodata = $this->loan_model->loan_info($LID)->row();

                //loan disbursed now credit Bank account and debit Loan account
                $product = $this->setting_model->loanproduct($infodata->product_type)->row();


                //bank account
                $credit_account = 1010001;
                //ledger entry ID
                $ledger_entry = array('date' => $array_data['disbursedate'],'PIN'=>$pin);
                $this->db->insert('general_ledger_entry', $ledger_entry);
                $ledger_entry_id = $this->db->insert_id();

                //ledger data
                $ledger = array(
                    'journalID' => 4,
                    'entryid' => $ledger_entry_id,
                    'LID' => $LID,
                    'date' => $array_data['disbursedate'],
                    'description' => 'Loan Disbursed',
                    'linkto' => 'loan_contract.LID',
                    'fromtable' => 'loan_contract',
                    'paid' => 0,
                    'PID' => $infodata->PID,
                    'member_id' => $infodata->member_id,
                    'PIN' => $pin,
                );

                $ledger['account'] = $credit_account;
                $ledger['credit'] = $infodata->basic_amount;
                $accountinfo = account_row_info($ledger['account']);
                $ledger['account_type'] = $accountinfo->account_type;
                $ledger['sub_account_type'] = $accountinfo->sub_account_type;
                $this->db->insert('general_ledger', $ledger);

                $ledger['credit'] = 0;
                $ledger['debit'] = 0;

                //debit account
                $debit_account = $product->loan_principle_account;
                $ledger['debit'] = $infodata->basic_amount;
                $ledger['account'] = $debit_account;
               // $ledger['account_type'] = account_row_info($ledger['account'])->account_type;
                 $accountinfo = account_row_info($ledger['account']);
                $ledger['account_type'] = $accountinfo->account_type;
                $ledger['sub_account_type'] = $accountinfo->sub_account_type;
                $this->db->insert('general_ledger', $ledger);


                // The schedule was built and validated before the transaction opened.
                $this->db->insert_batch('loan_contract_repayment_schedule', $schedule);
                // }

                $this->db->trans_complete();

                $this->session->set_flashdata('message', lang('loan_info_saved'));
                redirect(current_lang() . '/loan/view_repayment_schedule/' . $loanid, 'refresh');
            }
            $this->db->trans_complete();
        }
        if (validation_errors()) {
            $this->data['warning'] = lang('loan_evaluation_error');
        }
        $this->data['loaninfo'] = $this->loan_model->loan_info($LID)->row();
        $this->data['content'] = 'loan/loan_disburse_action';
        $this->load->view('template', $this->data);
    }

    function loan_viewlist() {
        $this->load->library('pagination');
        $this->data['title'] = lang('loan_viewlist');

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
        if (isset($_POST['key']) && $_POST['key'] != '') {
            $key = $_POST['key'];
        } else if (isset($_GET['key']) && $_GET['key'] != '') {
            $key = $_GET['key'];
        }
        if (!is_null($key) && strpos($key, ' - ') !== FALSE) {
            $expl = explode(' - ', $key, 2);
            $key = trim($expl[0]);
        }

        $status_filter = null;
        if (isset($_POST['status_filter']) && $_POST['status_filter'] !== '') {
            $status_filter = $_POST['status_filter'];
        } else if (isset($_GET['status_filter']) && $_GET['status_filter'] !== '') {
            $status_filter = $_GET['status_filter'];
        }

        $product_id = 'all';
        if (isset($_POST['product_id']) && $_POST['product_id'] !== '') {
            $product_id = $_POST['product_id'];
        } else if (isset($_GET['product_id']) && $_GET['product_id'] !== '') {
            $product_id = $_GET['product_id'];
        }

        // Application date range filter. Default (empty) is "all".
        // Request values win and are copied into the session so the range survives
        // paging / leaving the page; ?clear=1 resets it back to "all".
        if ((string) $this->input->get('clear') === '1') {
            $this->session->unset_userdata(array('loan_viewlist_date_from', 'loan_viewlist_date_to'));
            redirect(current_lang() . '/loan/loan_viewlist', 'refresh');
            return;
        }

        $date_param_sent = array_key_exists('date_from', $_GET) || array_key_exists('date_from', $_POST)
                || array_key_exists('date_to', $_GET) || array_key_exists('date_to', $_POST);
        if ($date_param_sent) {
            $date_from_raw = trim((string) $this->input->get_post('date_from'));
            $date_to_raw = trim((string) $this->input->get_post('date_to'));
            $this->session->set_userdata('loan_viewlist_date_from', $date_from_raw);
            $this->session->set_userdata('loan_viewlist_date_to', $date_to_raw);
        } else {
            $date_from_raw = trim((string) $this->session->userdata('loan_viewlist_date_from'));
            $date_to_raw = trim((string) $this->session->userdata('loan_viewlist_date_to'));
        }
        $date_from = ($date_from_raw !== '') ? format_date($date_from_raw) : null;
        $date_to = ($date_to_raw !== '') ? format_date($date_to_raw) : null;

        $suffix_array = array();
        if (!is_null($key) && $key !== '') {
            $suffix_array['key'] = $key;
        }
        if ($status_filter !== null && $status_filter !== '') {
            $suffix_array['status_filter'] = $status_filter;
        }
        if ($date_from_raw !== '') {
            $suffix_array['date_from'] = $date_from_raw;
        }
        if ($date_to_raw !== '') {
            $suffix_array['date_to'] = $date_to_raw;
        }
        if ($product_id !== null && $product_id !== '' && $product_id !== 'all') {
            $suffix_array['product_id'] = $product_id;
        }
        if (count($suffix_array) > 0) {
            $query_string = http_build_query($suffix_array, '', '&');
            $config['suffix'] = '?' . $query_string;
            $config['first_url'] = site_url(current_lang() . '/loan/loan_viewlist') . '?' . $query_string;
        }

        $config["base_url"] = site_url(current_lang() . '/loan/loan_viewlist/');
        $config["total_rows"] = $this->loan_model->count_loan($key, $status_filter, $product_id, $date_from, $date_to);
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
        $this->data['total_rows'] = (int) $config["total_rows"];
        $this->data['page_start'] = (int) $page;
        $this->data['per_page'] = (int) $config["per_page"];

        $this->data['loan_list'] = $this->_mark_loan_list_edit($this->loan_model->search_loan($key, $config["per_page"], $page, $status_filter, $product_id, $date_from, $date_to));
        // Fix Closed loans that still have principal on the list page.
        if (!empty($this->data['loan_list'])) {
            foreach ($this->data['loan_list'] as $loan_row) {
                if (isset($loan_row->status) && (int) $loan_row->status === 5 && !empty($loan_row->LID)) {
                    $reopen = $this->loan_model->reopen_loan_if_unsettled($loan_row->LID);
                    if (!empty($reopen['reopened'])) {
                        $loan_row->status = 4;
                        if (function_exists('loan_status')) {
                            $loan_row->status_name = loan_status(4);
                        } else if (isset($loan_row->name)) {
                            $loan_row->name = 'Released';
                        }
                    }
                }
            }
        }
        $this->data['search_key'] = $key;

        $this->data['status_filter'] = $status_filter;
        $this->data['status_list'] = loan_status();
        $this->data['product_id'] = $product_id;
        $this->data['date_from'] = $date_from_raw;
        $this->data['date_to'] = $date_to_raw;
        $this->data['loan_products'] = $this->setting_model->loanproduct()->result();
        $this->data['content'] = 'loan/viewloanlist';
        $this->load->view('template', $this->data);
    }

    function view_indetail($loanid) {
        $this->data['title'] = lang('loan_viewdetails');
        $this->data['loanid'] = $loanid;
        $LID = decode_id($loanid);
        if (is_string($LID) && preg_match('/^[0-9]{3}/', $LID) && strpos($LID, '_') !== false) {
            $retry = decode_id($LID);
            if ($retry !== null && $retry !== '') {
                $LID = $retry;
            }
        }
        if (is_string($LID)) {
            $LID = trim($LID);
        }
        $loaninfo = ($LID !== null && $LID !== '') ? $this->loan_model->loan_info($LID)->row() : null;
        $bb = null;
        if ($LID !== null && $LID !== '') {
            $bb = $this->loan_model->get_beginning_balance_by_loan_id($LID);
        }
        if (!$bb && is_string($LID) && preg_match('/^BB-(\d+)$/', $LID, $m)) {
            $bb = $this->loan_model->loan_beginning_balance_list(null, (int) $m[1])->row();
        }
        if (!$loaninfo && $bb && !empty($bb->loan_id) && trim((string) $bb->loan_id) !== (string) $LID) {
            $loaninfo = $this->loan_model->loan_info(trim((string) $bb->loan_id))->row();
        }
        if (!$loaninfo) {
            // Unactivated BB rows on Loan List have no loan_contract yet.
            if ($bb && !$this->loan_model->is_loan_beginning_balance_activated($bb)) {
                $this->session->set_flashdata('warning', lang('loan_beginning_balance_detail_redirect'));
                $fy = !empty($bb->fiscal_year_id) ? ('?fiscal_year_id=' . (int) $bb->fiscal_year_id) : '';
                redirect(current_lang() . '/loan/loan_beginning_balance_list' . $fy, 'refresh');
                return;
            }
            if ($bb) {
                $this->session->set_flashdata('warning', lang('loan_beginning_balance_detail_missing_contract'));
                $fy = !empty($bb->fiscal_year_id) ? ('?fiscal_year_id=' . (int) $bb->fiscal_year_id) : '';
                redirect(current_lang() . '/loan/loan_beginning_balance_list' . $fy, 'refresh');
                return;
            }
            show_404();
            return;
        }
        $pin = current_user()->PIN;
        if ((string) $loaninfo->PIN !== (string) $pin) {
            show_404();
            return;
        }
        $this->data['loaninfo'] = $loaninfo;
        $this->data['basicinfo'] = $this->member_model->member_basic_info(null, $loaninfo->PID, $loaninfo->member_id)->row();
        $this->data['contactinfo'] = $this->member_model->member_contact($loaninfo->PID);
        $this->data['content'] = 'loan/loan_view_details';
        $this->load->view('template', $this->data);
    }

    /**
     * Loan Ledger page: loan info header + datatable of ledger transactions + total amount.
     */
    function loan_ledger($loanid) {
        $this->data['title'] = lang('loan_ledger');
        $this->data['loanid'] = $loanid;
        $LID = decode_id($loanid);
        // Double-encoded URL: first decode yields another encode payload (digits/_), not a LID.
        if (is_string($LID) && preg_match('/^[0-9]{3}/', $LID) && strpos($LID, '_') !== false) {
            $retry = decode_id($LID);
            if ($retry !== null && $retry !== '') {
                redirect(current_lang() . '/loan/loan_ledger/' . encode_id($retry), 'refresh');
                return;
            }
        }
        if ($LID === null || $LID === '') {
            $this->session->set_flashdata('warning', lang('loan_evaluation_error'));
            redirect(current_lang() . '/loan/loan_repayment', 'refresh');
            return;
        }
        $loaninfo = $this->loan_model->loan_info($LID)->row();
        if (!$loaninfo) {
            $this->session->set_flashdata('warning', lang('loan_evaluation_error'));
            redirect(current_lang() . '/loan/loan_repayment', 'refresh');
            return;
        }
        $pin = current_user()->PIN;
        if ((string) $loaninfo->PIN !== (string) $pin) {
            $this->session->set_flashdata('warning', lang('loan_evaluation_error'));
            redirect(current_lang() . '/loan/loan_repayment', 'refresh');
            return;
        }
        // Closed with ledger balance still due (e.g. interest-only index override) → reopen.
        $reopen = $this->loan_model->reopen_loan_if_unsettled($loaninfo->LID);
        if (!empty($reopen['reopened'])) {
            $loaninfo = $this->loan_model->loan_info($loaninfo->LID)->row();
            $this->session->set_flashdata('message', $reopen['message']);
        }
        $this->data['loanid'] = encode_id($loaninfo->LID);
        $this->data['loaninfo'] = $loaninfo;
        $this->data['basicinfo'] = $this->member_model->member_basic_info(null, $loaninfo->PID, $loaninfo->member_id)->row();
        $this->data['contactinfo'] = $this->member_model->member_contact($loaninfo->PID);
        $this->data['ledger_transactions'] = $this->loan_model->get_loan_ledger_transactions($loaninfo->LID);
        $this->data['content'] = 'loan/loan_ledger';
        $this->load->view('template', $this->data);
    }

    /**
     * Penalty / interest waiver approvals.
     *
     * Every waiver is queued as pending and must be approved by a Manager or
     * Treasurer (never the person who requested it) before the release payout or
     * repayment it belongs to may post.
     */
    function loan_waiver_list() {
        if (!has_role(5, 'Loan_waiver_approval') && !$this->loan_model->user_can_approve_waiver()) {
            $this->session->set_flashdata('warning', lang('loan_waiver_not_allowed'));
            redirect(current_lang() . '/dashboard', 'refresh');
            return;
        }
        $this->data['title'] = lang('loan_waiver_list_title');
        $this->data['can_approve'] = $this->loan_model->user_can_approve_waiver();
        $this->data['waivers'] = $this->loan_model->list_pending_waivers(200);
        $this->data['content'] = 'loan/loan_waiver_list';
        $this->load->view('template', $this->data);
    }

    /**
     * AJAX/POST: approve a pending waiver.
     */
    function loan_waiver_approve($id) {
        $this->output->set_content_type('application/json');
        if (strtoupper($this->input->server('REQUEST_METHOD')) !== 'POST') {
            $this->output->set_output(json_encode(array('success' => false, 'warning' => 'Invalid request.')));
            return;
        }
        if (!$this->loan_model->user_can_approve_waiver()) {
            $this->output->set_output(json_encode(array('success' => false, 'warning' => lang('loan_waiver_not_allowed'))));
            return;
        }
        $result = $this->loan_model->approve_loan_waiver((int) $id);
        if (empty($result['success'])) {
            $this->output->set_output(json_encode(array('success' => false, 'warning' => $result['message'])));
            return;
        }
        $this->output->set_output(json_encode(array(
            'success' => true,
            'message' => lang('loan_waiver_approved_ok'),
        )));
    }

    /**
     * AJAX/POST: reject a pending waiver with an optional note.
     */
    function loan_waiver_reject($id) {
        $this->output->set_content_type('application/json');
        if (strtoupper($this->input->server('REQUEST_METHOD')) !== 'POST') {
            $this->output->set_output(json_encode(array('success' => false, 'warning' => 'Invalid request.')));
            return;
        }
        if (!$this->loan_model->user_can_approve_waiver()) {
            $this->output->set_output(json_encode(array('success' => false, 'warning' => lang('loan_waiver_not_allowed'))));
            return;
        }
        $result = $this->loan_model->reject_loan_waiver((int) $id, null, (string) $this->input->post('note'));
        if (empty($result['success'])) {
            $this->output->set_output(json_encode(array('success' => false, 'warning' => $result['message'])));
            return;
        }
        $this->output->set_output(json_encode(array(
            'success' => true,
            'message' => lang('loan_waiver_rejected_ok'),
        )));
    }

    function loan_repayment() {
        $this->load->library('pagination');
        $this->data['title'] = lang('loan_repayment');

        if (isset($_GET['row_per_pg'])) {
            $this->session->set_userdata('PER_PAGE', $_GET['row_per_pg']);
        } else if (!$this->session->userdata('PER_PAGE')) {
            $this->session->set_userdata('PER_PAGE', 40);
        }
        $config["per_page"] = $this->session->userdata('PER_PAGE');

        $key = null;
        if (isset($_POST['key']) && $_POST['key'] != '') {
            $key = $_POST['key'];
        } else if (isset($_GET['key']) && $_GET['key'] != '') {
            $key = $_GET['key'];
        }
        if (!is_null($key) && strpos($key, ' - ') !== FALSE) {
            $expl = explode(' - ', $key, 2);
            $key = trim($expl[0]);
        }

        $date_from_raw = trim((string) $this->input->get_post('date_from'));
        $date_to_raw = trim((string) $this->input->get_post('date_to'));
        $date_from = ($date_from_raw !== '') ? format_date($date_from_raw) : null;
        $date_to = ($date_to_raw !== '') ? format_date($date_to_raw) : null;

        $product_id = trim((string) $this->input->get_post('product_id'));
        if ($product_id === '') {
            $product_id = 'all';
        }

        $suffix_array = array();
        if (!is_null($key) && $key !== '') {
            $suffix_array['key'] = $key;
        }
        if ($date_from_raw !== '') {
            $suffix_array['date_from'] = $date_from_raw;
        }
        if ($date_to_raw !== '') {
            $suffix_array['date_to'] = $date_to_raw;
        }
        if ($product_id !== '' && $product_id !== 'all') {
            $suffix_array['product_id'] = $product_id;
        }
        if (count($suffix_array) > 0) {
            $query_string = http_build_query($suffix_array, '', '&');
            $config['suffix'] = '?' . $query_string;
            $config['first_url'] = site_url(current_lang() . '/loan/loan_repayment') . '?' . $query_string;
        }

        $config["base_url"] = site_url(current_lang() . '/loan/loan_repayment/');
        $config["total_rows"] = $this->loan_model->count_loan_repayment_list_released_with_balance($key, $date_from, $date_to, $product_id);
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
        $this->data['total_rows'] = (int) $config["total_rows"];
        $this->data['page_start'] = (int) $page;
        $this->data['per_page'] = (int) $config["per_page"];
        $this->data['search_key'] = $key;
        $this->data['date_from'] = $date_from_raw;
        $this->data['date_to'] = $date_to_raw;
        $this->data['selected_product_id'] = $product_id;
        $this->data['loan_products'] = $this->setting_model->loanproduct()->result();
        $this->data['loan_list'] = $this->loan_model->loan_repayment_list_released_with_balance($key, $config["per_page"], $page, $date_from, $date_to, $product_id);

        $this->load->model('cash_receipt_model');
        $this->data['next_receipt_no'] = $this->cash_receipt_model->get_next_shared_receipt_no();
        $this->data['content'] = 'loan/loan_repayment';
        $this->load->view('template', $this->data);
    }

    /**
     * Full-page Process Payment form (like Cash Receipt create). Linked from Loan Repayment list.
     */
    function loan_repayment_entry($loanid) {
        $LID = decode_id($loanid);
        $loaninfo = $this->loan_model->loan_info($LID)->row();
        if (!$loaninfo) {
            show_404();
            return;
        }
        $pin = current_user()->PIN;
        if ((string) $loaninfo->PIN !== (string) $pin) {
            show_404();
            return;
        }
        $this->data['title'] = lang('loan_repayment') . ' - ' . lang('loan_repay_btn');
        $this->data['loaninfo'] = $loaninfo;
        $this->data['loanid'] = $loanid;

        // Shared receipt number series with Cash Receipt
        $this->load->model('cash_receipt_model');
        $this->data['next_receipt_no'] = $this->cash_receipt_model->get_next_shared_receipt_no();

        // Payment methods (for choosing cash/bank GL account instead of hard-coded 1010001)
        $this->load->model('payment_method_config_model');
        $payment_methods = $this->payment_method_config_model->get_all_payment_methods();
        $this->data['payment_methods'] = array();
        $default_payment_method_id = null;
        $cash_id = null;
        $first_id = null;
        foreach ($payment_methods as $pm) {
            $this->data['payment_methods'][$pm->id] = $pm->name;
            if ($first_id === null) {
                $first_id = $pm->id;
            }
            if ($cash_id === null && isset($pm->name) && strcasecmp(trim($pm->name), 'cash') === 0) {
                $cash_id = $pm->id;
            }
        }
        $default_payment_method_id = $cash_id !== null ? $cash_id : $first_id;
        $this->data['default_payment_method_id'] = $default_payment_method_id;

        // Account list for line items (same as cash receipt create)
        $this->data['account_list'] = $this->finance_model->account_chart_by_accounttype();

        // Pre-fill line items: debit = cash/bank (from payment method), credit = loan principle account
        $product = $this->setting_model->loanproduct($loaninfo->product_type)->row();
        $this->data['default_debit_account'] = $this->loan_model->get_credit_account_for_payment_method($default_payment_method_id);
        $this->data['loan_credit_account'] = $product ? $product->loan_principle_account : '';
        $this->data['payment_method_gl_accounts'] = array();
        foreach ($payment_methods as $pm) {
            $this->data['payment_method_gl_accounts'][$pm->id] = $this->loan_model->get_credit_account_for_payment_method($pm->id);
        }

        // Amount due as of today (recalculated in the page when repayment date changes)
        $paydate_default = date('Y-m-d');
        $this->data['repayment_due'] = $this->loan_model->calculate_repayment_due($LID, $paydate_default);

        // Pre-fill the Accounting Entries grid with the real split: the cash/bank
        // debit plus the loan principal / interest / penalty income credits from the
        // same resolver the Cash Receipt worksheet uses, so the GL matches the
        // loan_contract_repayment sub-ledger.
        $repayment_worksheet = $this->loan_model->get_cash_receipt_repayment_worksheet($LID, $default_payment_method_id, $paydate_default);
        $this->data['repayment_lines'] = (!empty($repayment_worksheet['line_items'])) ? $repayment_worksheet['line_items'] : array();
        // The workheet omits the cash line when the payment method has no GL account:
        // add it back (to the amount of the credit side) so the grid stays balanced.
        $has_debit_line = false;
        foreach ($this->data['repayment_lines'] as $ws_line) {
            if (isset($ws_line['debit']) && (float) $ws_line['debit'] > 0.009) {
                $has_debit_line = true;
                break;
            }
        }
        if (!$has_debit_line && !empty($this->data['repayment_lines'])) {
            $ws_credit_total = 0.0;
            foreach ($this->data['repayment_lines'] as $ws_line) {
                $ws_credit_total = round($ws_credit_total + (isset($ws_line['credit']) ? (float) $ws_line['credit'] : 0), 2);
            }
            array_unshift($this->data['repayment_lines'], array(
                'account' => $this->data['default_debit_account'],
                'debit' => $ws_credit_total > 0 ? $ws_credit_total : '',
                'credit' => '',
                'description' => 'Loan Repayment ' . $LID,
                'role' => 'cash',
            ));
        }

        $this->data['repayment_due_url'] = site_url(current_lang() . '/loan/loan_repayment_due_preview/' . $loanid);
        $this->data['collection_notice_url'] = site_url(current_lang() . '/loan/loan_collection_notice_print/' . $loanid);
        $this->data['waiver_reason_codes'] = function_exists('loan_waiver_reason_codes') ? loan_waiver_reason_codes() : array();
        $this->data['can_approve_waiver'] = $this->loan_model->user_can_approve_waiver();

        $this->data['basicinfo'] = $this->member_model->member_basic_info(null, $loaninfo->PID, $loaninfo->member_id)->row();
        $this->data['contactinfo'] = $this->member_model->member_contact($loaninfo->PID);

        $this->data['content'] = 'loan/loan_repayment_entry';
        $this->load->view('template', $this->data);
    }

    /**
     * AJAX: recalculate installment + overdue penalty due for a payment date.
     * GET/POST repaydate (dd-mm-yyyy or Y-m-d).
     */
    function loan_repayment_due_preview($loanid) {
        $this->output->set_content_type('application/json');
        $LID = decode_id($loanid);
        $loaninfo = $this->loan_model->loan_info($LID)->row();
        if (!$loaninfo) {
            $this->output->set_output(json_encode(array('success' => false, 'warning' => 'Loan not found.')));
            return;
        }
        $pin = current_user()->PIN;
        if ((string) $loaninfo->PIN !== (string) $pin) {
            $this->output->set_output(json_encode(array('success' => false, 'warning' => 'Loan not found.')));
            return;
        }

        $repaydate_raw = $this->input->get_post('repaydate');
        if ($repaydate_raw === null || $repaydate_raw === '') {
            $paydate = date('Y-m-d');
        } else {
            $paydate = format_date(trim($repaydate_raw));
            if (!$paydate || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $paydate)) {
                $this->output->set_output(json_encode(array('success' => false, 'warning' => lang('loan_schedule_invalid_date'))));
                return;
            }
        }

        $due = $this->loan_model->calculate_repayment_due($LID, $paydate);

        // Split of the payment as of this date (cash + principal / interest /
        // penalty / waiver lines) so the page can show and post the same figures.
        $amount_raw = $this->input->get_post('amount');
        $amount = ($amount_raw !== null && $amount_raw !== '') ? (float) str_replace(',', '', (string) $amount_raw) : null;
        $payment_method = (int) $this->input->get_post('payment_method');
        $waiver = array(
            'penalty' => round((float) str_replace(',', '', (string) $this->input->get_post('waive_penalty')), 2),
            'interest' => round((float) str_replace(',', '', (string) $this->input->get_post('waive_interest')), 2),
        );
        if ($waiver['penalty'] <= 0 && $waiver['interest'] <= 0) {
            $waiver = array();
        }
        $override = array();
        if ($this->input->get_post('override_enabled')) {
            $override = array(
                'enabled' => 1,
                'principal' => round((float) str_replace(',', '', (string) $this->input->get_post('override_principal')), 2),
                'interest' => round((float) str_replace(',', '', (string) $this->input->get_post('override_interest')), 2),
                'penalty' => round((float) str_replace(',', '', (string) $this->input->get_post('override_penalty')), 2),
                'note' => trim((string) $this->input->get_post('override_note')),
            );
            $waiver = array(); // override is authoritative
        }
        $worksheet = $this->loan_model->get_cash_receipt_repayment_worksheet($LID, $payment_method, $paydate, $amount, $waiver, $override);

        $this->output->set_output(json_encode(array(
            'success' => true,
            'due' => $due,
            'lines' => (!empty($worksheet['line_items'])) ? $worksheet['line_items'] : array(),
            'cash_account' => !empty($worksheet['cash_account']) ? $worksheet['cash_account'] : '',
            'payment_amount' => !empty($worksheet['payment_amount']) ? round((float) $worksheet['payment_amount'], 2) : 0,
            'index_override' => !empty($worksheet['index_override']),
            'system_suggested' => !empty($worksheet['system_suggested']) ? $worksheet['system_suggested'] : null,
            'preview_ok' => !empty($worksheet['preview_ok']),
            'preview_message' => !empty($worksheet['preview_message']) ? $worksheet['preview_message'] : '',
            'labels' => array(
                'installment' => lang('loan_installment'),
                'due_date' => lang('due_date'),
                'installment_amount' => lang('loan_installment_amount'),
                'penalty' => lang('loan_ledger_penalty'),
                'total' => lang('total'),
                'status_due' => lang('loan_repay_status_due'),
                'status_overdue' => lang('loan_repay_status_overdue'),
                'carry' => lang('loan_repay_carry_balance'),
                'net_due' => lang('loan_repay_net_due'),
                'total_due' => lang('loan_repay_total_due'),
                'no_due' => lang('loan_repay_nothing_due'),
                'explanation' => lang('loan_repay_due_explanation'),
            ),
        )));
    }

    /**
     * Printable collection notice: loan info + how total payable is computed as of repaydate.
     * GET repaydate optional (dd-mm-yyyy or Y-m-d). Opens in new window for print.
     */
    function loan_collection_notice_print($loanid) {
        $LID = decode_id($loanid);
        $loaninfo = $this->loan_model->loan_info($LID)->row();
        if (!$loaninfo) {
            show_404();
            return;
        }
        $pin = current_user()->PIN;
        if ((string) $loaninfo->PIN !== (string) $pin) {
            show_404();
            return;
        }

        $repaydate_raw = $this->input->get('repaydate');
        if ($repaydate_raw === null || $repaydate_raw === '') {
            $paydate = date('Y-m-d');
        } else {
            $paydate = format_date(trim($repaydate_raw));
            if (!$paydate || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $paydate)) {
                $paydate = date('Y-m-d');
            }
        }

        $product = $this->setting_model->loanproduct($loaninfo->product_type)->row();
        $interval = $this->setting_model->intervalinfo($loaninfo->interval)->row();
        $member = $this->member_model->member_basic_info(null, $loaninfo->PID)->row();
        $due = $this->loan_model->calculate_repayment_due($LID, $paydate);

        $disburse = null;
        if ($this->db->table_exists('loan_contract_disburse')) {
            $this->db->where('LID', $LID);
            $this->db->where('PIN', $pin);
            $this->db->order_by('disbursedate', 'ASC');
            $this->db->limit(1);
            $disburse = $this->db->get('loan_contract_disburse')->row();
        }

        $this->load->view('loan/print/loan_collection_notice_print', array(
            'loaninfo' => $loaninfo,
            'product' => $product,
            'interval' => $interval,
            'member' => $member,
            'disburse' => $disburse,
            'due' => $due,
            'paydate' => $paydate,
            'loanid' => $loanid,
        ));
    }

    /**
     * Process form submit from loan_repayment_entry. Validates, saves, redirects to receipt or back to entry.
     */
    function loan_repayment_process() {
        if (strtoupper($this->input->server('REQUEST_METHOD')) !== 'POST') {
            redirect(current_lang() . '/loan/loan_repayment', 'refresh');
            return;
        }
        $pin = current_user()->PIN;
        $this->form_validation->set_rules('loanid', lang('loan_LID'), 'required');
        $this->form_validation->set_rules('repaydate', lang('loan_repay_date'), 'required|valid_date');
        $this->form_validation->set_rules('receipt_no', lang('cash_receipt_no'), 'required');
        $this->form_validation->set_rules('payment_method', lang('cash_receipt_payment_method'), 'required');

        $LID = trim($this->input->post('loanid'));
        $loanid_encoded = encode_id($LID);
        $redirect_back = current_lang() . '/loan/loan_repayment_entry/' . $loanid_encoded;

        if ($this->form_validation->run() !== TRUE) {
            $this->session->set_flashdata('warning', validation_errors(' ', ' '));
            redirect($redirect_back, 'refresh');
            return;
        }

        $paydate = format_date(trim($this->input->post('repaydate')));
        $receipt_no = trim($this->input->post('receipt_no'));
        $payment_method_id = (int) $this->input->post('payment_method');

        $this->load->model('cash_receipt_model');
        $pending_cr = $this->cash_receipt_model->get_unposted_loan_repayment_for_loan($LID);
        if ($pending_cr) {
            $this->session->set_flashdata(
                'warning',
                sprintf(lang('loan_repay_pending_cash_receipt'), $pending_cr->receipt_no)
            );
            redirect($redirect_back, 'refresh');
            return;
        }
        if ($this->cash_receipt_model->receipt_no_exists($receipt_no)) {
            $this->session->set_flashdata('warning', lang('cash_receipt_no_exists'));
            redirect($redirect_back, 'refresh');
            return;
        }
        if ($this->loan_model->receipt_no_exists_loan_repayment($receipt_no)) {
            $this->session->set_flashdata('warning', lang('cash_receipt_no_exists'));
            redirect($redirect_back, 'refresh');
            return;
        }

        $loaninfo = $this->loan_model->loan_info($LID)->row();
        if (!$loaninfo) {
            $this->session->set_flashdata('warning', 'Loan not found.');
            redirect($redirect_back, 'refresh');
            return;
        }
        // Accounting Entries grid: what the user saved IS this receipt's general
        // ledger entry (same split of duties as the Cash Receipt flow). The cash /
        // bank debit is the amount applied to the loan schedule.
        $posted_lines = array();
        $line_accounts = $this->input->post('account');
        $line_debits = $this->input->post('debit');
        $line_credits = $this->input->post('credit');
        $line_descriptions = $this->input->post('line_description');
        $line_roles = $this->input->post('line_role');
        if (is_array($line_accounts)) {
            foreach ($line_accounts as $line_key => $line_account) {
                $posted_lines[] = array(
                    'account' => $line_account,
                    'debit' => isset($line_debits[$line_key]) ? $line_debits[$line_key] : 0,
                    'credit' => isset($line_credits[$line_key]) ? $line_credits[$line_key] : 0,
                    'description' => isset($line_descriptions[$line_key]) ? $line_descriptions[$line_key] : '',
                    'role' => isset($line_roles[$line_key]) ? $line_roles[$line_key] : '',
                );
            }
        }
        $validated_lines = $this->loan_model->validate_repayment_gl_lines($posted_lines);
        if (empty($validated_lines['success'])) {
            $this->session->set_flashdata('warning', $validated_lines['message']);
            redirect($redirect_back, 'refresh');
            return;
        }

        // Index-card override: Principal / Interest / Penalty from the manual record.
        $override = array();
        if ($this->input->post('override_enabled')) {
            $override = array(
                'enabled' => 1,
                'principal' => round((float) str_replace(',', '', (string) $this->input->post('override_principal')), 2),
                'interest' => round((float) str_replace(',', '', (string) $this->input->post('override_interest')), 2),
                'penalty' => round((float) str_replace(',', '', (string) $this->input->post('override_penalty')), 2),
                'note' => trim((string) $this->input->post('override_note')),
            );
            $norm = $this->loan_model->normalize_index_override($override);
            if ($norm === false || !is_array($norm)) {
                $this->session->set_flashdata('warning', 'Invalid index override amounts. Principal, interest, and penalty must total more than zero.');
                redirect($redirect_back, 'refresh');
                return;
            }
            $override = $norm;
        }

        // Optional penalty / interest waiver. A reason is mandatory and the
        // request is queued for Manager/Treasurer approval.
        // When index override is on, waiver is ignored (override is authoritative).
        $waiver = array();
        if (empty($override['enabled']) && ($this->input->post('waive_penalty') !== null || $this->input->post('waive_interest') !== null)) {
            $waiver = array(
                'penalty' => round((float) str_replace(',', '', (string) $this->input->post('waive_penalty')), 2),
                'interest' => round((float) str_replace(',', '', (string) $this->input->post('waive_interest')), 2),
                'reason_code' => trim((string) $this->input->post('waiver_reason_code')),
                'reason_note' => trim((string) $this->input->post('waiver_reason_note')),
                'require_approval' => true,
            );
            if ((!empty($waiver['penalty']) || !empty($waiver['interest'])) && $waiver['reason_code'] === '') {
                $this->session->set_flashdata('warning', sprintf(lang('loan_waiver_reason_required'), $LID));
                redirect($redirect_back, 'refresh');
                return;
            }
        }

        $applied = $this->loan_model->apply_loan_repayment_with_lines($LID, $posted_lines, $paydate, $receipt_no, array(
            'waiver' => $waiver,
            'override' => $override,
            'description' => 'Loan Repayment ' . $LID,
        ));
        if (empty($applied['success'])) {
            $this->session->set_flashdata('warning', !empty($applied['message']) ? $applied['message'] : 'Loan repayment save failed. Please try again.');
            redirect($redirect_back, 'refresh');
            return;
        }
        redirect(site_url(current_lang() . '/loan/view_loanreceipt/' . $applied['receipt']), 'refresh');
    }

    /**
     * Popup window form for adding a loan payment. Opens from loan_repayment list via window.open().
     */
    function loan_repayment_form($loanid) {
        $LID = decode_id($loanid);
        $loaninfo = $this->loan_model->loan_info($LID)->row();
        if (!$loaninfo) {
            show_404();
            return;
        }
        $this->load->model('cash_receipt_model');
        $data['loan_LID'] = $loaninfo->LID;
        $data['loanid'] = $loanid;
        $data['next_receipt_no'] = $this->cash_receipt_model->get_next_shared_receipt_no();
        $data['repayment_due'] = $this->loan_model->calculate_repayment_due($loaninfo->LID, date('Y-m-d'));
        $data['repayment_due_url'] = site_url(current_lang() . '/loan/loan_repayment_due_preview/' . $loanid);
        $this->load->view('loan/loan_repayment_form_popup', $data);
    }

    /**
     * AJAX: Save loan repayment from modal (Receipt No., Payment Date, Amount). Returns JSON.
     */
    function loan_repayment_save() {
        $this->output->set_content_type('application/json');
        if (strtoupper($this->input->server('REQUEST_METHOD')) !== 'POST') {
            $this->output->set_output(json_encode(array('success' => false, 'warning' => 'Invalid request.')));
            return;
        }
        $pin = current_user()->PIN;
        $amount_raw = $this->input->post('amount');
        if ($amount_raw !== null && $amount_raw !== '') {
            $_POST['amount'] = str_replace(',', '', $amount_raw);
        }
        $this->form_validation->set_rules('amount', lang('loan_repay_amount'), 'required|numeric');
        $this->form_validation->set_rules('loanid', lang('loan_LID'), 'required');
        $this->form_validation->set_rules('repaydate', lang('loan_repay_date'), 'required|valid_date');
        $this->form_validation->set_rules('receipt_no', lang('cash_receipt_no'), 'required');

        if ($this->form_validation->run() !== TRUE) {
            $this->output->set_output(json_encode(array('success' => false, 'warning' => validation_errors(' ', ' '), 'validation_errors' => $this->form_validation->error_array())));
            return;
        }

        $amount = trim($this->input->post('amount'));
        $LID = trim($this->input->post('loanid'));
        $paydate = format_date(trim($this->input->post('repaydate')));
        $receipt_no = trim($this->input->post('receipt_no'));

        $this->load->model('cash_receipt_model');
        $pending_cr = $this->cash_receipt_model->get_unposted_loan_repayment_for_loan($LID);
        if ($pending_cr) {
            $this->output->set_output(json_encode(array(
                'success' => false,
                'warning' => sprintf(lang('loan_repay_pending_cash_receipt'), $pending_cr->receipt_no),
            )));
            return;
        }
        if ($this->cash_receipt_model->receipt_no_exists($receipt_no)) {
            $this->output->set_output(json_encode(array('success' => false, 'warning' => lang('cash_receipt_no_exists'))));
            return;
        }
        if ($this->loan_model->receipt_no_exists_loan_repayment($receipt_no)) {
            $this->output->set_output(json_encode(array('success' => false, 'warning' => lang('cash_receipt_no_exists'))));
            return;
        }

        $applied = $this->loan_model->apply_loan_repayment($LID, $amount, $paydate, $receipt_no, null, array('post_gl' => true));
        if (empty($applied['success'])) {
            $this->output->set_output(json_encode(array(
                'success' => false,
                'warning' => !empty($applied['message']) ? $applied['message'] : 'Loan repayment save failed. Please try again.',
            )));
            return;
        }
        $redirect = site_url(current_lang() . '/loan/view_loanreceipt/' . $applied['receipt']);
        $this->output->set_output(json_encode(array('success' => true, 'redirect' => $redirect)));
        return;
        if (false) { // unreachable: apply_loan_repayment is the engine

        $loaninfo = $this->loan_model->loan_info($LID)->row();
        if (!$loaninfo) {
            $this->output->set_output(json_encode(array('success' => false, 'warning' => 'Loan not found.')));
            return;
        }
        $product = $this->setting_model->loanproduct($loaninfo->product_type)->row();
        $open_repayment = $this->loan_model->open_repayment_installment($LID);
        $previous_remain_balance = $this->loan_model->get_previous_remain_balance($LID);
        $amount_tmp = ($amount + $previous_remain_balance);

        if ($amount <= 0) {
            $this->output->set_output(json_encode(array('success' => false, 'warning' => 'Amount should be greater than 0')));
            return;
        }
        if ($loaninfo->status != 4) {
            $this->output->set_output(json_encode(array('success' => false, 'warning' => 'Invalid Operation, Loan Status does not allow Repayment process')));
            return;
        }
        if (count($open_repayment) < 1) {
            $open_repayment_check = $this->loan_model->open_repayment_installment($LID);
            if (count($open_repayment_check) < 1) {
                $this->db->update('loan_contract', array('status' => 5), array('LID' => $LID, 'status' => 4, 'disburse' => 1, 'PIN' => $pin));
            }
            $this->output->set_output(json_encode(array('success' => false, 'warning' => 'No open installment available for new payment')));
            return;
        }

        $due_preview = $this->loan_model->calculate_repayment_due($LID, $paydate);
        if (!empty($due_preview->items) && (float) $due_preview->minimum_to_apply > 0
            && round((float) $amount, 2) + 0.00001 < (float) $due_preview->minimum_to_apply) {
            $this->output->set_output(json_encode(array(
                'success' => false,
                'warning' => sprintf(lang('loan_repay_amount_insufficient'), number_format((float) $due_preview->minimum_to_apply, 2)),
            )));
            return;
        }

        $this->db->trans_start();
        $receipt = $this->loan_model->loan_repay_receipt($LID, $amount, $paydate, $receipt_no);
        $applied_any = false;
        foreach ($open_repayment as $key => $value) {
            $repay_amount_install = $loaninfo->installment_amount;
            if ($amount_tmp >= $repay_amount_install) {
                $grace_days = $this->loan_model->get_penalt_grace_days($product);
                $max_date = date("Y-m-d", strtotime(date("Y-m-d", strtotime($value->repaydate)) . " +" . $grace_days . " days"));
                if ($paydate <= $max_date) {
                    $repay_amount_install_to_pay_all_loan = round($value->repayamount + $value->balance, 2);
                    if ($amount_tmp >= $repay_amount_install_to_pay_all_loan) {
                        $new_principle = round($repay_amount_install_to_pay_all_loan - $value->interest, 2);
                        $amount_tmp -= $repay_amount_install_to_pay_all_loan;
                        $array_data = array(
                            'LID' => $LID, 'receipt' => $receipt, 'installment' => $value->installment_number,
                            'amount' => $repay_amount_install_to_pay_all_loan, 'paydate' => $paydate,
                            'interest' => $value->interest, 'principle' => $new_principle, 'duedate' => $value->repaydate,
                            'balance' => 0, 'iliyobaki' => round($amount_tmp, 2), 'createdby' => current_user()->id, 'PIN' => $pin,
                        );
                        $this->loan_model->record_loan_repayment_all($array_data, $value->id, $value->LID);
                        $applied_any = true;
                        break;
                    } else {
                        $amount_tmp -= $repay_amount_install;
                        $array_data = array(
                            'LID' => $LID, 'receipt' => $receipt, 'installment' => $value->installment_number,
                            'amount' => $repay_amount_install, 'paydate' => $paydate,
                            'interest' => $value->interest, 'principle' => $value->principle, 'duedate' => $value->repaydate,
                            'balance' => $value->balance, 'iliyobaki' => round($amount_tmp, 2), 'createdby' => current_user()->id, 'PIN' => $pin,
                        );
                        $this->loan_model->record_loan_repayment($array_data, $value->id);
                        $applied_any = true;
                    }
                } else {
                    // Product-driven penalty: method, percentage and grace all come from the
                    // loan product through the single source of truth (_penalty_state), so this
                    // legacy branch can never disagree with the due preview / allocation path.
                    $pen = $this->loan_model->_penalty_state($product, $value, $paydate);
                    $number_months = !empty($pen['penalty_months']) ? (int) $pen['penalty_months'] : 0;
                    $penalt_total = round((float) $pen['penalty'], 2);
                    $test_remain = round($repay_amount_install + $penalt_total, 2);
                    if ($amount_tmp >= $test_remain) {
                        $repay_amount_install_to_pay_all_loan = round($value->repayamount + $value->balance + $penalt_total, 2);
                        if ($amount_tmp >= $repay_amount_install_to_pay_all_loan) {
                            $new_principle = round($value->repayamount + $value->balance - $value->interest, 2);
                            $amount_tmp -= $repay_amount_install_to_pay_all_loan;
                            $array_data = array(
                                'LID' => $LID, 'receipt' => $receipt, 'installment' => $value->installment_number,
                                'amount' => $repay_amount_install_to_pay_all_loan, 'paydate' => $paydate,
                                'interest' => $value->interest, 'principle' => $new_principle, 'balance' => 0, 'duedate' => $value->repaydate,
                                'iliyobaki' => round($amount_tmp, 2), 'penalt' => $penalt_total, 'penalty_months' => $number_months,
                                'createdby' => current_user()->id, 'PIN' => $pin,
                            );
                            $this->loan_model->record_loan_repayment_all($array_data, $value->id, $value->LID);
                            $applied_any = true;
                            break;
                        } else {
                            $amount_tmp -= $test_remain;
                            $array_data = array(
                                'LID' => $LID, 'receipt' => $receipt, 'installment' => $value->installment_number,
                                'amount' => $repay_amount_install, 'paydate' => $paydate,
                                'interest' => $value->interest, 'principle' => $value->principle, 'balance' => $value->balance, 'duedate' => $value->repaydate,
                                'iliyobaki' => round($amount_tmp, 2), 'penalt' => $penalt_total, 'penalty_months' => $number_months,
                                'createdby' => current_user()->id, 'PIN' => $pin,
                            );
                            $this->loan_model->record_loan_repayment($array_data, $value->id);
                            $applied_any = true;
                        }
                    } else {
                        break;
                    }
                }
            } else {
                break;
            }
        }
        if ($amount_tmp > 0) {
            $this->loan_model->add_remain_balance($LID, round($amount_tmp, 2));
        } else {
            $this->loan_model->add_remain_balance($LID, 0);
        }
        if (!$applied_any) {
            $this->db->trans_rollback();
            $this->output->set_output(json_encode(array(
                'success' => false,
                'warning' => sprintf(lang('loan_repay_amount_insufficient'), number_format((float) $due_preview->minimum_to_apply, 2)),
            )));
            return;
        }
        $open_repayment_check = $this->loan_model->open_repayment_installment($LID);
        if (count($open_repayment_check) < 1) {
            $this->db->update('loan_contract', array('status' => 5), array('LID' => $LID, 'status' => 4, 'disburse' => 1, 'PIN' => $pin));
        }
        $this->db->trans_complete();
        $redirect = site_url(current_lang() . '/loan/view_loanreceipt/' . $receipt);
        $this->output->set_output(json_encode(array('success' => true, 'redirect' => $redirect)));
        } // end unreachable legacy block
    }

    function view_repayment_schedule($loanid) {
        $this->data['title'] = lang('loan_view_repayment_schedule');
        $this->data['loanid'] = $loanid;
        $LID = decode_id($loanid);
        $this->db->order_by('installment_number', 'ASC');
        $this->data['schedule'] = $this->db->get_where('loan_contract_repayment_schedule', array('LID' => $LID))->result();
        $this->data['loaninfo'] = $this->loan_model->loan_info($LID)->row();
        if ($this->data['loaninfo']) {
            $this->data['basicinfo'] = $this->member_model->member_basic_info(null, $this->data['loaninfo']->PID, $this->data['loaninfo']->member_id)->row();
            $this->data['contactinfo'] = $this->member_model->member_contact($this->data['loaninfo']->PID);
        }
        $this->data['schedule_edit_url'] = site_url(current_lang() . '/loan/update_repayment_schedule_row/' . $loanid);
        $this->data['content'] = 'loan/loan_repayment_schedule';
        $this->load->view('template', $this->data);
    }

    /**
     * Edit an open schedule row to match index-card installment / interest / principle.
     */
    function update_repayment_schedule_row($loanid) {
        $this->output->set_content_type('application/json');
        if (strtoupper($this->input->server('REQUEST_METHOD')) !== 'POST') {
            $this->output->set_output(json_encode(array('success' => false, 'message' => 'Invalid request.')));
            return;
        }
        $LID = decode_id($loanid);
        $loaninfo = $this->loan_model->loan_info($LID)->row();
        if (!$loaninfo || (string) $loaninfo->PIN !== (string) current_user()->PIN) {
            $this->output->set_output(json_encode(array('success' => false, 'message' => 'Loan not found.')));
            return;
        }
        $schedule_id = (int) $this->input->post('schedule_id');
        $row = $this->db->where('id', $schedule_id)->get('loan_contract_repayment_schedule')->row();
        if (!$row || (string) $row->LID !== (string) $LID) {
            $this->output->set_output(json_encode(array('success' => false, 'message' => 'Schedule row does not belong to this loan.')));
            return;
        }
        $result = $this->loan_model->update_open_schedule_row(
            $schedule_id,
            $this->input->post('repayamount'),
            $this->input->post('interest'),
            $this->input->post('principle'),
            $this->input->post('reason')
        );
        $this->output->set_output(json_encode($result));
    }

    /**
     * Repayment schedule for popup window - only the schedule table, no full page template
     */
    function view_repayment_schedule_popup($loanid) {
        $LID = decode_id($loanid);
        $loaninfo = $this->loan_model->loan_info($LID)->row();
        if (!$loaninfo) {
            show_404();
            return;
        }
        $this->db->order_by('installment_number', 'ASC');
        $data['schedule'] = $this->db->get_where('loan_contract_repayment_schedule', array('LID' => $LID, 'PIN' => $loaninfo->PIN))->result();
        $data['loaninfo'] = $loaninfo;
        $data['loanid'] = $loanid;
        $data['can_generate'] = in_array((string) $loaninfo->status, array('4', '5'), TRUE);
        // Default the first due date to one period AFTER the release (the coop's rule):
        // the application date can be months old for loans that waited in Pending Release,
        // which would create a schedule that is already overdue the moment it is generated.
        $first_due_default = $this->loan_model->loan_first_due_date($LID, $loaninfo->PIN);
        $release_date = $this->loan_model->loan_release_date($LID, $loaninfo->PIN);
        if (!empty($first_due_default)) {
            $data['schedule_start_default'] = $first_due_default;
        } else {
            $fallback_ref = !empty($release_date) ? $release_date : $loaninfo->applicationdate;
            $popup_product = !empty($loaninfo->product_type) ? $this->setting_model->loanproduct($loaninfo->product_type)->row() : null;
            $data['schedule_start_default'] = $this->loanbase->is_single_payment_bonus($loaninfo->number_istallment, $loaninfo->product_type, $popup_product ? $popup_product->name : null)
                ? $this->loanbase->first_due_date($fallback_ref, $loaninfo->interval, $loaninfo->number_istallment, $loaninfo->product_type, $popup_product ? $popup_product->name : null)
                : $fallback_ref;
        }
        $this->load->view('loan/loan_repayment_schedule_popup', $data);
    }

    /**
     * Build the repayment schedule for a released loan that has none, e.g. loans
     * migrated in without going through the disbursement flow that creates it.
     * Only the schedule is created; no disbursement or ledger entry is posted.
     */
    function generate_repayment_schedule($loanid) {
        $pin = current_user()->PIN;
        $LID = decode_id($loanid);
        $redirect = current_lang() . '/loan/view_repayment_schedule_popup/' . $loanid;

        $loaninfo = $this->loan_model->loan_info($LID)->row();
        if (!$loaninfo) {
            show_404();
            return;
        }
        if (strtoupper((string) $this->input->server('REQUEST_METHOD')) !== 'POST') {
            redirect($redirect);
            return;
        }
        if (!in_array((string) $loaninfo->status, array('4', '5'), TRUE)) {
            $this->session->set_flashdata('warning', lang('loan_schedule_not_released'));
            redirect($redirect);
            return;
        }
        if ($this->loan_model->is_bb_fixed_loan($loaninfo)) {
            $this->session->set_flashdata('warning', 'Beginning Balance loan: no repayment schedule is used. It owes the Beginning Balance principal, interest and penalty.');
            redirect($redirect);
            return;
        }

        $existing = $this->db->query(
            'SELECT COUNT(*) AS cnt FROM loan_contract_repayment_schedule WHERE LID = ? AND PIN = ?',
            array($LID, $pin)
        )->row();
        if ($existing && (int) $existing->cnt > 0) {
            $this->session->set_flashdata('warning', lang('loan_schedule_exists'));
            redirect($redirect);
            return;
        }

        $product = $this->setting_model->loanproduct($loaninfo->product_type)->row();
        $product_name = $product ? $product->name : null;
        $startdate = format_date(trim((string) $this->input->post('startdate')));
        $release_date = $this->loan_model->loan_release_date($LID, $pin);
        $first_due_default = $this->loan_model->loan_first_due_date($LID, $pin);
        if ($startdate === '') {
            // Default to one period after the release (or the next May 15 / Nov 15 bonus date for Bonus Loans).
            if (!empty($first_due_default)) {
                $startdate = $first_due_default;
            } else {
                $fallback_ref = !empty($release_date) ? $release_date : $loaninfo->applicationdate;
                $startdate = $this->loanbase->is_single_payment_bonus($loaninfo->number_istallment, $loaninfo->product_type, $product_name)
                    ? $this->loanbase->first_due_date($fallback_ref, $loaninfo->interval, $loaninfo->number_istallment, $loaninfo->product_type, $product_name)
                    : $fallback_ref;
            }
        }
        if (!preg_match('/^[0-9]{4}-[0-9]{1,2}-[0-9]{1,2}$/', $startdate) || strtotime($startdate) === FALSE) {
            $this->session->set_flashdata('warning', lang('loan_schedule_invalid_date'));
            redirect($redirect);
            return;
        }
        // A first installment cannot fall due before the money actually went out.
        if (!empty($release_date) && strtotime($startdate) < strtotime($release_date)) {
            $this->session->set_flashdata('warning', sprintf(
                lang('loan_schedule_before_release'),
                date('d M, Y', strtotime($release_date))
            ));
            redirect($redirect);
            return;
        }

        $term_val = (float) $loaninfo->number_istallment;
        $is_single_bonus = $this->loanbase->is_single_payment_bonus($term_val, $loaninfo->product_type, $product_name);
        if ((!$is_single_bonus && $term_val < 1) || $term_val <= 0 || (float) $loaninfo->installment_amount <= 0) {
            $this->session->set_flashdata('warning', lang('loan_schedule_incomplete_terms'));
            redirect($redirect);
            return;
        }

        $interest_method = ($product && ((int) $product->interest_method === 1 || (int) $product->interest_method === 2)) ? (int) $product->interest_method : 1;
        $interval = ($product && !empty($product->interval)) ? (int) $product->interval : (int) $loaninfo->interval;
        if ($interval !== 1 && $interval !== 2) {
            $interval = 1;
        }

        $schedule = $this->loanbase->create_repayment_schedule(
            $loaninfo->installment_amount, $loaninfo->rate, $loaninfo->number_istallment,
            $startdate, $loaninfo->basic_amount, $LID, $interest_method, $interval,
            $loaninfo->product_type, $product_name
        );
        if (empty($schedule)) {
            $this->session->set_flashdata('warning', lang('loan_schedule_generate_failed'));
            redirect($redirect);
            return;
        }

        // A schedule whose rows repay more principal than was lent cannot be posted:
        // its Interest column is negative and the GL split would credit principal that
        // the loan never had. Refuse it and let the terms be corrected first.
        $overrun = $this->loanbase->schedule_overrun($schedule, $loaninfo->basic_amount);
        if (!$overrun['ok']) {
            $this->session->set_flashdata('warning', sprintf(
                lang('loan_schedule_overrun'),
                number_format($overrun['total_principle'], 2),
                number_format((float) $loaninfo->basic_amount, 2)
            ));
            redirect($redirect);
            return;
        }

        foreach ($schedule as $key => $row) {
            $schedule[$key]['status'] = 0;
            $schedule[$key]['sms_sent'] = 0;
        }

        $this->db->trans_start();
        $this->db->insert_batch('loan_contract_repayment_schedule', $schedule);
        $this->db->trans_complete();

        if ($this->db->trans_status() === FALSE) {
            $this->session->set_flashdata('warning', lang('loan_schedule_generate_failed'));
        } else {
            $this->session->set_flashdata('message', sprintf(lang('loan_schedule_generated'), count($schedule)));
        }
        redirect($redirect);
    }

    /**
     * GL lines posted from a loan beginning balance (original + VOID + chart offsets).
     * @return array{lines:array,entryid:?int,gl_date:?string}
     */
    private function _loan_bb_gl_line_items($pin, $bb_id) {
        $out = array('lines' => array(), 'entryid' => null, 'gl_date' => null);
        $bb_id = (int) $bb_id;
        if ($bb_id < 1) {
            return $out;
        }
        $rows = $this->db->query(
            "SELECT gl.entryid, gl.date, gl.account, gl.debit, gl.credit, gl.description, ac.name as account_name
             FROM general_ledger gl
             LEFT JOIN account_chart ac ON ac.account = gl.account AND ac.PIN = gl.PIN
             WHERE gl.PIN = ?
               AND gl.fromtable IN (
                    'loan_beginning_balances',
                    'loan_beginning_balances_void',
                    'beginning_balances_loan_offset',
                    'beginning_balances_loan_offset_void'
               )
               AND gl.refferenceID = ?
             ORDER BY gl.date ASC, gl.id ASC",
            array($pin, $bb_id)
        )->result();
        foreach ($rows as $r) {
            if ($out['entryid'] === null && !empty($r->entryid)) {
                $out['entryid'] = $r->entryid;
            }
            if ($out['gl_date'] === null && !empty($r->date)) {
                $out['gl_date'] = $r->date;
            }
            $row = new stdClass();
            $row->account = $r->account;
            $row->account_name = $r->account_name;
            $row->description = $r->description;
            $row->debit = floatval($r->debit);
            $row->credit = floatval($r->credit);
            $out['lines'][] = $row;
        }
        return $out;
    }

    /**
     * Load loan disbursement voucher data (latest header + accounting lines).
     * @return array|null
     */
    private function _loan_disbursement_print_data($loanid) {
        $pin = current_user()->PIN;
        $LID = decode_id($loanid);
        $loaninfo = $this->loan_model->loan_info($LID)->row();
        if (!$loaninfo || (string) $loaninfo->PIN !== (string) $pin) {
            return null;
        }

        // Latest disbursement header for this loan
        $this->db->where('LID', $LID);
        $this->db->where('PIN', $pin);
        $this->db->order_by('createdon', 'DESC');
        $this->db->limit(1);
        $disburse = $this->db->get('loan_contract_disburse')->row();
        if (!$disburse) {
            return false;
        }

        $is_bb_journal = $this->loan_model->is_beginning_balance_activated_loan($loaninfo, $disburse);

        $line_items = array();
        $ledger_entry_id = null;

        if ($is_bb_journal) {
            $bb = $this->loan_model->get_beginning_balance_by_loan_id($LID);
            $bb_gl = $bb ? $this->_loan_bb_gl_line_items($pin, (int) $bb->id) : array('lines' => array(), 'entryid' => null);
            $line_items = $bb_gl['lines'];
            $ledger_entry_id = $bb_gl['entryid'];
        } else {
            $saved_items = $this->loan_model->get_disbursement_gl_items($LID, $pin);
            if (!empty($saved_items)) {
                foreach ($saved_items as $it) {
                    $row = new stdClass();
                    $row->account = isset($it['account']) ? $it['account'] : '';
                    $row->description = isset($it['description']) ? $it['description'] : '';
                    $row->debit = isset($it['debit']) ? floatval($it['debit']) : 0;
                    $row->credit = isset($it['credit']) ? floatval($it['credit']) : 0;
                    $row->account_name = '';
                    if (!empty($row->account)) {
                        $acc = $this->db->query('SELECT name FROM account_chart WHERE account = ? AND PIN = ? LIMIT 1', array($row->account, $pin))->row();
                        $row->account_name = $acc ? $acc->name : '';
                    }
                    $line_items[] = $row;
                }
            } else {
                $entry = $this->db->query(
                    'SELECT entryid FROM general_ledger WHERE PIN = ? AND journalID = 4 AND LID = ? ORDER BY entryid DESC LIMIT 1',
                    array($pin, $LID)
                )->row();
                if ($entry && !empty($entry->entryid)) {
                    $ledger_entry_id = $entry->entryid;
                    $rows = $this->db->query(
                        'SELECT gl.account, gl.debit, gl.credit, gl.description, ac.name as account_name
                         FROM general_ledger gl
                         LEFT JOIN account_chart ac ON ac.account = gl.account AND ac.PIN = gl.PIN
                         WHERE gl.PIN = ? AND gl.entryid = ?
                         ORDER BY gl.debit DESC, gl.id ASC',
                        array($pin, $ledger_entry_id)
                    )->result();
                    foreach ($rows as $r) {
                        $row = new stdClass();
                        $row->account = $r->account;
                        $row->account_name = $r->account_name;
                        $row->description = $r->description;
                        $row->debit = floatval($r->debit);
                        $row->credit = floatval($r->credit);
                        $line_items[] = $row;
                    }
                }
            }
        }

        return array(
            'loanid' => $loanid,
            'loaninfo' => $loaninfo,
            'disburse' => $disburse,
            'line_items' => $line_items,
            'ledger_entry_id' => $ledger_entry_id,
            'is_bb_journal' => $is_bb_journal,
            'document_title' => $is_bb_journal ? lang('loan_beginning_balance_journal') : lang('loan_disbursement_voucher'),
            'statement_title' => $is_bb_journal ? lang('loan_beginning_balance_journal_statement') : lang('loan_disbursement_statement'),
        );
    }

    /**
     * Print loan disbursement voucher (HTML, for cashier release).
     * Shows latest disbursement header + accounting entries.
     */
    function loan_disbursement_print($loanid) {
        $data = $this->_loan_disbursement_print_data($loanid);
        if ($data === null) {
            show_404();
            return;
        }
        if ($data === false) {
            return show_error('Loan disbursement not found.', 404);
        }
        $this->load->view('loan/print/loan_disbursement_print', $data);
    }

    /**
     * Print Loan Beginning Balance Journal from BB id (Account Ledger Ref #).
     * Works even when the BB is voided and no loan_contract remains.
     */
    function loan_beginning_balance_journal_print($id) {
        $pin = current_user()->PIN;
        $bb_id = decode_id($id);
        $balance = $this->loan_model->loan_beginning_balance_list(null, $bb_id)->row();
        if (!$balance) {
            show_404();
            return;
        }

        $member = $this->member_model->member_basic_info(null, null, $balance->member_id)->row();
        $pid = $member && !empty($member->PID) ? $member->PID : '';
        $LID = trim((string) $balance->loan_id);
        if ($LID === '') {
            $LID = 'BB-' . (int) $balance->id;
        }

        $bb_gl = $this->_loan_bb_gl_line_items($pin, (int) $balance->id);
        $gl_date = !empty($bb_gl['gl_date']) ? $bb_gl['gl_date'] : $balance->disbursement_date;

        $loaninfo = new stdClass();
        $loaninfo->LID = $LID;
        $loaninfo->PID = $pid;
        $loaninfo->member_id = $balance->member_id;
        $loaninfo->basic_amount = $balance->principal_balance;
        $loaninfo->PIN = $pin;

        $disburse = new stdClass();
        $disburse->disburse_no = 'BB-' . (int) $balance->id;
        $disburse->disbursedate = $gl_date;
        $disburse->payment_method = 'BEGINNING_BALANCE';
        $disburse->comment = 'Loan Beginning Balance Journal — GL posting (no cash disbursement).';
        $disburse->createdby = !empty($balance->posted_by) ? $balance->posted_by : (!empty($balance->created_by) ? $balance->created_by : null);

        $data = array(
            'loanid' => encode_id($LID),
            'loaninfo' => $loaninfo,
            'disburse' => $disburse,
            'line_items' => $bb_gl['lines'],
            'ledger_entry_id' => $bb_gl['entryid'],
            'is_bb_journal' => true,
            'document_title' => lang('loan_beginning_balance_journal'),
            'statement_title' => lang('loan_beginning_balance_journal_statement'),
        );
        $this->load->view('loan/print/loan_disbursement_print', $data);
    }

    /**
     * Stream loan disbursement voucher as PDF (for modal / PDF.js viewer).
     */
    function print_loan_disbursement($loanid) {
        $data = $this->_loan_disbursement_print_data($loanid);
        if ($data === null) {
            show_404();
            return;
        }
        if ($data === false) {
            return show_error('Loan disbursement not found.', 404);
        }
        $loaninfo = $data['loaninfo'];
        $disburse = $data['disburse'];
        $line_items = $data['line_items'];
        $ledger_entry_id = $data['ledger_entry_id'];
        $document_title = isset($data['document_title']) ? $data['document_title'] : lang('loan_disbursement_voucher');
        $statement_title = isset($data['statement_title']) ? $data['statement_title'] : lang('loan_disbursement_statement');
        include 'pdf/loan_disbursement.php';
    }

    function print_repayment_schedule($loanid) {
        $this->data['loanid'] = $loanid;
        $LID = decode_id($loanid);
        $this->db->order_by('installment_number', 'ASC');
        $schedule = $this->db->get_where('loan_contract_repayment_schedule', array('LID' => $LID))->result();
        $loaninfo = $this->loan_model->loan_info($LID)->row();
        include 'pdf/repayment_schedule.php';
    }

    /**
     * Export loan repayment schedule to Excel
     */
    function export_repayment_schedule($loanid) {
        $LID = decode_id($loanid);
        $loaninfo = $this->loan_model->loan_info($LID)->row();
        if (!$loaninfo) {
            $this->session->set_flashdata('warning', 'Loan not found.');
            redirect(current_lang() . '/loan/view_repayment_schedule/' . $loanid, 'refresh');
            return;
        }
        $this->db->order_by('installment_number', 'ASC');
        $schedule = $this->db->get_where('loan_contract_repayment_schedule', array('LID' => $LID))->result();

        $this->load->library('excel');
        $objPHPExcel = new PHPExcel();
        $objPHPExcel->getProperties()->setCreator(company_info()->name)
            ->setTitle(lang('loan_view_repayment_schedule') . ' - ' . $loaninfo->LID)
            ->setSubject('Loan Repayment Schedule Export');

        $sheet = $objPHPExcel->setActiveSheetIndex(0);
        $sheet->setTitle('Repayment Schedule');

        $row = 1;
        $sheet->setCellValue('A' . $row, lang('loan_view_repayment_schedule') . ' - ' . lang('loan_LID') . ' ' . $loaninfo->LID);
        $sheet->mergeCells('A' . $row . ':F' . $row);
        $sheet->getStyle('A' . $row)->getFont()->setBold(true);
        $row++;
        $sheet->setCellValue('A' . $row, lang('loan_applied_amount') . ': ' . number_format($loaninfo->basic_amount, 2));
        $sheet->mergeCells('A' . $row . ':F' . $row);
        $row += 2;

        $sheet->setCellValue('A' . $row, lang('sno'));
        $sheet->setCellValue('B' . $row, lang('due_date'));
        $sheet->setCellValue('C' . $row, lang('amount'));
        $sheet->setCellValue('D' . $row, 'Interest');
        $sheet->setCellValue('E' . $row, 'Principle');
        $sheet->setCellValue('F' . $row, lang('balance'));
        $sheet->getStyle('A' . $row . ':F' . $row)->getFont()->setBold(true);
        $sheet->getStyle('A' . $row . ':F' . $row)->getFill()->setFillType(PHPExcel_Style_Fill::FILL_SOLID);
        $sheet->getStyle('A' . $row . ':F' . $row)->getFill()->getStartColor()->setARGB('FFE0E0E0');
        $sheet->getStyle('A' . $row . ':F' . $row)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_CENTER);
        $row++;

        $sheet->setCellValue('A' . $row, '');
        $sheet->setCellValue('B' . $row, '');
        $sheet->setCellValue('C' . $row, '');
        $sheet->setCellValue('D' . $row, '');
        $sheet->setCellValue('E' . $row, '');
        $sheet->setCellValue('F' . $row, number_format($loaninfo->basic_amount, 2));
        $sheet->getStyle('F' . $row)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_RIGHT);
        $row++;

        $s = 1;
        foreach ($schedule as $value) {
            $sheet->setCellValue('A' . $row, $s++);
            $sheet->setCellValue('B' . $row, date('d M, Y', strtotime($value->repaydate)));
            $sheet->setCellValue('C' . $row, number_format($value->repayamount, 2));
            $sheet->setCellValue('D' . $row, number_format($value->interest, 2));
            $sheet->setCellValue('E' . $row, number_format($value->principle, 2));
            $sheet->setCellValue('F' . $row, number_format($value->balance, 2));
            $sheet->getStyle('C' . $row . ':F' . $row)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle('B' . $row)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_CENTER);
            $row++;
        }

        foreach (range('A', 'F') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $filename = 'Loan_Repayment_Schedule_' . $loaninfo->LID . '_' . date('Y-m-d_His') . '.xls';
        if (ob_get_level()) {
            ob_end_clean();
        }
        while (@ob_end_clean());
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="' . $filename . '"');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Pragma: public');
        header('Expires: 0');
        $objWriter = PHPExcel_IOFactory::createWriter($objPHPExcel, 'Excel5');
        $objWriter->save('php://output');
        exit();
    }

    function view_loanreceipt($receipt) {

        $this->lang->load('setting');
        $trans = $this->loan_model->get_transaction($receipt);
        if ($trans) {
            $this->data['title'] = lang('view_receipt');
            $this->data['trans'] = $trans;
            $this->data['content'] = 'loan/loan_receipt';
            $this->load->view('template', $this->data);
        } else {
            return show_error('Transaction id not exist..', 500, 'INVALID RECEIPT NUMBER');
        }
    }

    function print_receipt($receipt) {
        $this->lang->load('setting');
        $trans = $this->loan_model->get_transaction($receipt);
        if ($trans) {
            include 'include/loan_receipt.php';
            exit;
        } else {
            return show_error('Transaction id not exist..', 500, 'INVALID RECEIPT NUMBER');
        }
    }

    // Loan Beginning Balances Methods
    function loan_beginning_balance_list() {
        $this->data['title'] = lang('loan_beginning_balance_list');
        
        // Get all fiscal years
        $this->data['fiscal_years'] = $this->setting_model->fiscal_year_list()->result();
        
        // Get all loan products for filter
        $this->data['loan_products'] = $this->setting_model->loanproduct()->result();
       
        // Handle fiscal year selection with session + active fiscal year logic
        // Initialize variable
        $selected_fiscal_year_id = null;
        
        // 1. First, check POST/GET (user explicitly selected a fiscal year)
        $post_fiscal_year_id = $this->input->post('fiscal_year_id');
        $get_fiscal_year_id = $this->input->get('fiscal_year_id');
        
        if ($post_fiscal_year_id) {
            $selected_fiscal_year_id = $post_fiscal_year_id;
        } elseif ($get_fiscal_year_id) {
            $selected_fiscal_year_id = $get_fiscal_year_id;
        }

        // 2. If a fiscal year was selected via POST/GET, store it in session
        if ($selected_fiscal_year_id) {
            $this->session->set_userdata('loan_beginning_balance_fiscal_year_id', $selected_fiscal_year_id);
        } else {
            // 3. If nothing was selected in this request, try session value
            $session_fiscal_year_id = $this->session->userdata('loan_beginning_balance_fiscal_year_id');

            if ($session_fiscal_year_id) {
                $selected_fiscal_year_id = $session_fiscal_year_id;
            } else {
                // 4. If session is empty, fall back to the active fiscal year
                $active_fiscal_year = $this->setting_model->get_active_fiscal_year();
                if ($active_fiscal_year) {
                    $selected_fiscal_year_id = $active_fiscal_year->id;
                    // Store active fiscal year in session for future use
                    $this->session->set_userdata('loan_beginning_balance_fiscal_year_id', $selected_fiscal_year_id);
                }
            }
        }
        
        // Ensure selected_fiscal_year_id is an integer for proper comparison
        if ($selected_fiscal_year_id) {
            $selected_fiscal_year_id = (int)$selected_fiscal_year_id;
        }
        
        // Handle loan product filter
        $selected_loan_product_id = $this->input->post('loan_product_id');
        if (!$selected_loan_product_id && $this->input->get('loan_product_id')) {
            $selected_loan_product_id = $this->input->get('loan_product_id');
        }
        if (!$selected_loan_product_id) {
            $selected_loan_product_id = 'all'; // Default to 'all'
        }
        $this->data['selected_loan_product_id'] = $selected_loan_product_id;
        
        // Always set selected_fiscal_year_id in data array so view can use it for dropdown selection
        $this->data['selected_fiscal_year_id'] = $selected_fiscal_year_id;
        
        if ($selected_fiscal_year_id) {
            $this->data['fiscal_year'] = $this->setting_model->fiscal_year_list($selected_fiscal_year_id)->row();
        }
        $payload = $this->_loan_beginning_balance_list_payload($selected_fiscal_year_id, $selected_loan_product_id);
        $this->data['loan_beginning_balances'] = $payload['loan_beginning_balances'];
        $this->data['member_names'] = $payload['member_names'];
        $this->data['product_info'] = $payload['product_info'];
        $this->data['activated_map'] = $payload['activated_map'];
        
        $this->data['content'] = 'loan/loan_beginning_balance_list';
        $this->load->view('template', $this->data);
    }

    /**
     * AJAX: return beginning-balance table body HTML for the current FY / product filters.
     */
    function loan_beginning_balance_table_data() {
        if (!$this->input->is_ajax_request()) {
            show_404();
            return;
        }

        $selected_fiscal_year_id = $this->input->get_post('fiscal_year_id');
        $selected_loan_product_id = $this->input->get_post('loan_product_id');
        if ($selected_fiscal_year_id) {
            $selected_fiscal_year_id = (int) $selected_fiscal_year_id;
        }
        if (!$selected_loan_product_id) {
            $selected_loan_product_id = 'all';
        }

        $payload = $this->_loan_beginning_balance_list_payload($selected_fiscal_year_id, $selected_loan_product_id);
        $html = $this->load->view('loan/loan_beginning_balance_table_body', $payload, true);
        $count = is_array($payload['loan_beginning_balances']) ? count($payload['loan_beginning_balances']) : 0;

        $this->_loan_beginning_balance_json(true, '', array(
            'html' => $html,
            'count' => $count,
            'fiscal_year_id' => $selected_fiscal_year_id,
            'loan_product_id' => $selected_loan_product_id,
        ));
    }

    function loan_beginning_balance_create($id = null) {
        $encoded_id = '';
        if (!is_null($id) && $id !== '') {
            $encoded_id = $id;
            $id = decode_id($id);
        } else {
            $id = null;
        }
        $this->data['encoded_id'] = $encoded_id;
        
        if ($id) {
            $this->data['title'] = lang('loan_beginning_balance_edit');
            $this->data['balance'] = $this->loan_model->loan_beginning_balance_list(null, $id)->row();
            
            if (!$this->data['balance']) {
                $this->session->set_flashdata('warning', lang('loan_beginning_balance_not_found'));
                redirect(current_lang() . '/loan/loan_beginning_balance_list', 'refresh');
                return;
            }
            
            // Posted but not activated: allow full edit. Activated BBs cannot be edited here.
            if ($this->data['balance']->posted == 1
                && $this->loan_model->is_loan_beginning_balance_activated($this->data['balance'])) {
                $this->session->set_flashdata('warning', lang('loan_beginning_balance_already_activated'));
                redirect(current_lang() . '/loan/loan_beginning_balance_list?fiscal_year_id=' . $this->data['balance']->fiscal_year_id, 'refresh');
                return;
            }
            $this->data['posted_unlocked'] = ((int) $this->data['balance']->posted === 1);
        } else {
            $this->data['title'] = lang('loan_beginning_balance_create');
            $this->data['balance'] = null;
            $this->data['posted_unlocked'] = false;
        }
        
        // Get fiscal years and loan products
        $this->data['fiscal_years'] = $this->setting_model->fiscal_year_list()->result();
        $this->data['loan_products'] = $this->setting_model->loanproduct()->result();

        // Strip thousand separators before validation. Edit form values use number_format()
        // (e.g. 15,000.00) which fails CI's numeric rule and silently blocks save.
        if ($this->input->post()) {
            foreach (array('principal_balance', 'interest_balance', 'penalty_balance', 'loan_amount', 'monthly_amort') as $amt_field) {
                $raw = $this->input->post($amt_field);
                if ($raw !== FALSE && $raw !== null && $raw !== '') {
                    $_POST[$amt_field] = str_replace(',', '', trim((string) $raw));
                }
            }
        }
        
        // Form validation
        $this->form_validation->set_rules('fiscal_year_id', lang('fiscal_year'), 'required|numeric');
        $this->form_validation->set_rules('member_id', lang('loan_beginning_balance_member_id'), 'required');
        $this->form_validation->set_rules('loan_product_id', lang('loan_beginning_balance_loan_product'), 'required|numeric');
        $this->form_validation->set_rules('principal_balance', lang('loan_beginning_balance_principal'), 'numeric');
        $this->form_validation->set_rules('interest_balance', lang('loan_beginning_balance_interest'), 'numeric');
        $this->form_validation->set_rules('penalty_balance', lang('loan_beginning_balance_penalty'), 'numeric');
        
        if ($this->form_validation->run() == TRUE) {
            $fiscal_year_id = trim($this->input->post('fiscal_year_id'));
            $member_id_raw = trim($this->input->post('member_id'));
            $loan_product_id = trim($this->input->post('loan_product_id'));
            $loan_id = trim($this->input->post('loan_id'));
            $principal_balance = str_replace(',', '', trim($this->input->post('principal_balance')));
            $interest_balance = str_replace(',', '', trim($this->input->post('interest_balance')));
            $penalty_balance = str_replace(',', '', trim($this->input->post('penalty_balance')));
            $disbursement_date = format_date(trim($this->input->post('disbursement_date')));
            $loan_amount = str_replace(',', '', trim($this->input->post('loan_amount')));
            $monthly_amort = str_replace(',', '', trim($this->input->post('monthly_amort')));
            $last_date_paid = format_date(trim($this->input->post('last_date_paid')));
            $term = trim($this->input->post('term'));
            $description = trim($this->input->post('description'));
            
            // Clean member_id - extract just the ID if autocomplete format is used (e.g., "12345 - John Doe")
            $member_id = $member_id_raw;
            if (strpos($member_id_raw, ' - ') !== false) {
                $explode = explode(' - ', $member_id_raw);
                $member_id = trim($explode[0]);
            } else {
                // Extract numeric/alphanumeric part if there are any extra characters
                if (preg_match('/^[\w\-]+/', $member_id_raw, $matches)) {
                    $member_id = trim($matches[0]);
                }
            }
            
            // Ensure member_id is not empty after cleaning
            if (empty($member_id)) {
                $member_id = $member_id_raw; // Fallback to original if cleaning failed
            }
            
            // Validate amounts
            $principal_balance = $principal_balance ? floatval($principal_balance) : 0;
            $interest_balance = $interest_balance ? floatval($interest_balance) : 0;
            $penalty_balance = $penalty_balance ? floatval($penalty_balance) : 0;
            $loan_amount = $loan_amount ? floatval($loan_amount) : null;
            $monthly_amort = $monthly_amort ? floatval($monthly_amort) : null;
            $term = $term ? intval($term) : null;
            $total_balance = $principal_balance + $interest_balance + $penalty_balance;
            
            // Check if at least one amount is greater than zero
            if ($total_balance <= 0) {
                $this->data['warning'] = lang('loan_beginning_balance_amount_required');
            } else if (empty($member_id)) {
                $this->data['warning'] = lang('loan_beginning_balance_member_not_found');
            } else {
                // Check if member exists - ensure member_id is trimmed and not empty
                $member_id = trim($member_id);
                if (empty($member_id)) {
                    $this->data['warning'] = lang('loan_beginning_balance_member_not_found');
                } else {
                    $member_query = $this->member_model->member_basic_info(null, null, $member_id);
                    $member = $member_query->row();
                    if ($member_query->num_rows() == 0 || !$member) {
                        $this->data['warning'] = lang('loan_beginning_balance_member_not_found');
                    } else {
                        // Check if loan product exists
                        if (!$this->loan_model->is_loan_product_exist($loan_product_id)) {
                            $this->data['warning'] = lang('loan_beginning_balance_product_not_found');
                        } else {
                            $data = array(
                                'fiscal_year_id' => $fiscal_year_id,
                                'member_id' => $member_id,
                                'loan_id' => $loan_id ? $loan_id : null,
                                'loan_product_id' => $loan_product_id,
                                'principal_balance' => $principal_balance,
                                'interest_balance' => $interest_balance,
                                'penalty_balance' => $penalty_balance,
                                'total_balance' => $total_balance,
                                'disbursement_date' => $disbursement_date ? $disbursement_date : null,
                                'loan_amount' => $loan_amount,
                                'monthly_amort' => $monthly_amort,
                                'last_date_paid' => $last_date_paid ? $last_date_paid : null,
                                'term' => $term,
                                'description' => $description
                            );
                            
                            if (!$id) {
                                // Check if already exists
                                if ($this->loan_model->check_loan_beginning_balance_exists($fiscal_year_id, $member_id, $loan_product_id)) {
                                    $this->data['warning'] = lang('loan_beginning_balance_already_exists');
                                } else {
                                    $result = $this->loan_model->loan_beginning_balance_create($data);
                                    if ($result) {
                                        $this->session->set_flashdata('message', lang('loan_beginning_balance_create_success'));
                                        redirect(current_lang() . '/loan/loan_beginning_balance_list?fiscal_year_id=' . $fiscal_year_id, 'refresh');
                                    } else {
                                        $this->data['warning'] = lang('loan_beginning_balance_create_fail');
                                    }
                                }
                            } else {
                                $existing_row = $this->loan_model->loan_beginning_balance_list(null, $id)->row();
                                if ($existing_row && $this->loan_model->is_loan_beginning_balance_activated($existing_row)) {
                                    $this->data['warning'] = lang('loan_beginning_balance_already_activated');
                                } else {
                                    // Check if another record exists with same fiscal year, member and product
                                    $existing = $this->loan_model->loan_beginning_balance_list($fiscal_year_id)->result();
                                    $duplicate = false;
                                    foreach ($existing as $ex) {
                                        if ($ex->id != $id && $ex->member_id == $member_id && $ex->loan_product_id == $loan_product_id) {
                                            $duplicate = true;
                                            break;
                                        }
                                    }

                                    if ($duplicate) {
                                        $this->data['warning'] = lang('loan_beginning_balance_already_exists');
                                    } else {
                                        $data['updated_at'] = date('Y-m-d H:i:s');
                                        $result = $this->loan_model->loan_beginning_balance_update($data, $id);
                                        if ($result) {
                                            $this->session->set_flashdata('message', lang('loan_beginning_balance_update_success'));
                                            redirect(current_lang() . '/loan/loan_beginning_balance_list?fiscal_year_id=' . $fiscal_year_id, 'refresh');
                                        } else {
                                            $this->data['warning'] = lang('loan_beginning_balance_update_fail');
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
        
        $this->data['content'] = 'loan/loan_beginning_balance_form';
        $this->load->view('template', $this->data);
    }

    function loan_beginning_balance_delete($id) {
        $id = decode_id($id);
        $is_ajax = $this->input->is_ajax_request();
        
        $balance = $this->loan_model->loan_beginning_balance_list(null, $id)->row();
        
        if (!$balance) {
            if ($is_ajax) {
                $this->_loan_beginning_balance_json(false, lang('loan_beginning_balance_not_found'));
                return;
            }
            $this->session->set_flashdata('warning', lang('loan_beginning_balance_not_found'));
            redirect(current_lang() . '/loan/loan_beginning_balance_list', 'refresh');
            return;
        }
        
        // Check if already posted
        if ($balance->posted == 1) {
            if ($is_ajax) {
                $this->_loan_beginning_balance_json(false, lang('loan_beginning_balance_cannot_delete_posted'), array(
                    'fiscal_year_id' => $balance->fiscal_year_id,
                ));
                return;
            }
            $this->session->set_flashdata('warning', lang('loan_beginning_balance_cannot_delete_posted'));
            redirect(current_lang() . '/loan/loan_beginning_balance_list?fiscal_year_id=' . $balance->fiscal_year_id, 'refresh');
            return;
        }
        
        $result = $this->loan_model->loan_beginning_balance_delete($id);
        $success = (bool) $result;
        $message = $success ? lang('loan_beginning_balance_delete_success') : lang('loan_beginning_balance_delete_fail');

        if ($is_ajax) {
            $this->_loan_beginning_balance_json($success, $message, array(
                'fiscal_year_id' => $balance->fiscal_year_id,
            ));
            return;
        }
        
        if ($success) {
            $this->session->set_flashdata('message', $message);
        } else {
            $this->session->set_flashdata('warning', $message);
        }
        
        redirect(current_lang() . '/loan/loan_beginning_balance_list?fiscal_year_id=' . $balance->fiscal_year_id, 'refresh');
    }

    function loan_beginning_balance_export() {
        // Clear ALL output buffers first
        if (ob_get_level()) {
            ob_end_clean();
        }
        while (@ob_end_clean());
        
        // Disable CodeIgniter's output completely
        $this->output->enable_profiler(FALSE);
        // Prevent CodeIgniter from sending output
        $this->output->set_output('');
        
        // Check permission
        if (!$this->ion_auth->logged_in()) {
            redirect('auth/login', 'refresh');
        }
        
        if (!has_role(5, 'Loan_beginning_balances')) {
            $this->session->set_flashdata('warning', lang('access_denied'));
            redirect('dashboard', 'refresh');
            return;
        }
        
        // Load Excel library
        $this->load->library('excel');
        
        // Get fiscal year ID from GET or POST
        $selected_fiscal_year_id = $this->input->get('fiscal_year_id');
        if (!$selected_fiscal_year_id) {
            $selected_fiscal_year_id = $this->input->post('fiscal_year_id');
        }
        
        if (!$selected_fiscal_year_id) {
            // Clear buffers before redirect
            if (ob_get_level()) {
                ob_end_clean();
            }
            $this->session->set_flashdata('warning', lang('loan_beginning_balance_select_fiscal_year'));
            redirect(current_lang() . '/loan/loan_beginning_balance_list', 'refresh');
            exit();
        }
        
        // Get loan product filter from GET or POST
        $selected_loan_product_id = $this->input->get('loan_product_id');
        if (!$selected_loan_product_id) {
            $selected_loan_product_id = $this->input->post('loan_product_id');
        }
        if (!$selected_loan_product_id) {
            $selected_loan_product_id = 'all'; // Default to 'all'
        }
        
        // Get fiscal year info
        $fiscal_year = $this->setting_model->fiscal_year_list($selected_fiscal_year_id)->row();
        if (!$fiscal_year) {
            // Clear buffers before redirect
            if (ob_get_level()) {
                ob_end_clean();
            }
            $this->session->set_flashdata('warning', 'Fiscal year not found');
            redirect(current_lang() . '/loan/loan_beginning_balance_list', 'refresh');
            exit();
        }
        
        // Get balances with loan product filter
        $balances = $this->loan_model->loan_beginning_balance_list($selected_fiscal_year_id, null, $selected_loan_product_id)->result();
        
        // Pre-fetch member names and product info
        $member_names = array();
        $product_info = array();
        foreach ($balances as $balance) {
            if (!isset($member_names[$balance->member_id])) {
                try {
                    $member_names[$balance->member_id] = $this->member_model->member_name($balance->member_id);
                } catch (Exception $e) {
                    $member_names[$balance->member_id] = 'Unknown';
                }
            }
            if (!isset($product_info[$balance->loan_product_id])) {
                $product = $this->setting_model->loanproduct($balance->loan_product_id)->row();
                $product_info[$balance->loan_product_id] = $product ? $product->name : '-';
            }
        }
        
        // Check if we have data
        if (empty($balances) || !is_array($balances) || count($balances) == 0) {
            // Clear buffers before redirect
            if (ob_get_level()) {
                ob_end_clean();
            }
            $this->session->set_flashdata('warning', 'No data available to export');
            redirect(current_lang() . '/loan/loan_beginning_balance_list?fiscal_year_id=' . $selected_fiscal_year_id, 'refresh');
            exit();
        }
        
        // Create new PHPExcel object
        $objPHPExcel = new PHPExcel();
        
        // Set document properties
        $objPHPExcel->getProperties()->setCreator(company_info()->name)
                                     ->setTitle("Loan Beginning Balances")
                                     ->setSubject("Loan Beginning Balances Export")
                                     ->setDescription("Loan Beginning Balances exported from " . company_info()->name);
        
        // Set active sheet index to the first sheet
        $objPHPExcel->setActiveSheetIndex(0);
        $sheet = $objPHPExcel->getActiveSheet();
        
        // Set sheet title
        $sheet->setTitle('Loan Beginning Balances');
        
        // Add header info
        $sheet->setCellValue('A1', 'Fiscal Year: ' . $fiscal_year->name);
        $sheet->setCellValue('A2', 'Period: ' . date('M d, Y', strtotime($fiscal_year->start_date)) . ' - ' . date('M d, Y', strtotime($fiscal_year->end_date)));
        $sheet->setCellValue('A3', 'Export Date: ' . date('Y-m-d H:i:s'));
        
        // Set column headers (starting from row 5)
        $row = 5;
        $sheet->setCellValue('A' . $row, lang('sno'));
        $sheet->setCellValue('B' . $row, lang('loan_beginning_balance_member_id'));
        $sheet->setCellValue('C' . $row, lang('member_name'));
        $sheet->setCellValue('D' . $row, lang('loan_beginning_balance_loan_product'));
        $sheet->setCellValue('E' . $row, lang('loan_beginning_balance_loan_id'));
        $sheet->setCellValue('F' . $row, lang('loan_beginning_balance_loan_amount'));
        $sheet->setCellValue('G' . $row, lang('loan_beginning_balance_monthly_amort'));
        $sheet->setCellValue('H' . $row, lang('loan_beginning_balance_term'));
        $sheet->setCellValue('I' . $row, lang('loan_beginning_balance_last_date_paid'));
        $sheet->setCellValue('J' . $row, lang('loan_beginning_balance_disbursement_date'));
        $sheet->setCellValue('K' . $row, lang('loan_beginning_balance_principal'));
        $sheet->setCellValue('L' . $row, lang('loan_beginning_balance_interest'));
        $sheet->setCellValue('M' . $row, lang('loan_beginning_balance_penalty'));
        $sheet->setCellValue('N' . $row, lang('loan_beginning_balance_total'));
        $sheet->setCellValue('O' . $row, lang('status'));
        
        // Style header row
        $sheet->getStyle('A' . $row . ':O' . $row)->getFont()->setBold(true);
        $sheet->getStyle('A' . $row . ':O' . $row)->getFill()->setFillType(PHPExcel_Style_Fill::FILL_SOLID);
        $sheet->getStyle('A' . $row . ':O' . $row)->getFill()->getStartColor()->setARGB('FFCCCCCC');
        $sheet->getStyle('A' . $row . ':O' . $row)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_CENTER);
        
        // Add data rows
        $row = 6;
        $i = 1;
        foreach ($balances as $balance) {
            $member_info = isset($member_names[$balance->member_id]) ? $member_names[$balance->member_id] : 'Unknown';
            $product_name = isset($product_info[$balance->loan_product_id]) ? $product_info[$balance->loan_product_id] : '-';
            $status = ($balance->posted == 1) ? lang('loan_beginning_balance_posted') : lang('loan_beginning_balance_not_posted');
            
            $sheet->setCellValue('A' . $row, $i++);
            $sheet->setCellValue('B' . $row, $balance->member_id);
            $sheet->setCellValue('C' . $row, $member_info);
            $sheet->setCellValue('D' . $row, $product_name);
            $sheet->setCellValue('E' . $row, $balance->loan_id ? $balance->loan_id : '-');
            $sheet->setCellValue('F' . $row, $balance->loan_amount ? number_format($balance->loan_amount, 2) : '-');
            $sheet->setCellValue('G' . $row, $balance->monthly_amort ? number_format($balance->monthly_amort, 2) : '-');
            $sheet->setCellValue('H' . $row, $balance->term ? $balance->term . ' months' : '-');
            $sheet->setCellValue('I' . $row, $balance->last_date_paid ? date('d-m-Y', strtotime($balance->last_date_paid)) : '-');
            $sheet->setCellValue('J' . $row, $balance->disbursement_date ? date('d-m-Y', strtotime($balance->disbursement_date)) : '-');
            $sheet->setCellValue('K' . $row, number_format($balance->principal_balance, 2));
            $sheet->setCellValue('L' . $row, number_format($balance->interest_balance, 2));
            $sheet->setCellValue('M' . $row, number_format($balance->penalty_balance, 2));
            $sheet->setCellValue('N' . $row, number_format($balance->total_balance, 2));
            $sheet->setCellValue('O' . $row, $status);
            
            // Right align numeric columns
            $sheet->getStyle('F' . $row . ':N' . $row)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_RIGHT);
            
            $row++;
        }
        
        // Auto-size columns
        foreach (range('A', 'O') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
        
        // Set filename - ensure .xls extension
        $fiscal_year_name = preg_replace('/[^a-zA-Z0-9_-]/', '_', $fiscal_year->name);
        $filename = 'Loan_Beginning_Balances_' . $fiscal_year_name . '_' . date('Y-m-d_His') . '.xls';
        
        // Clear any remaining output buffers before sending headers
        if (ob_get_level()) {
            ob_end_clean();
        }
        while (@ob_end_clean());
        
        // Set headers - MUST be before any output
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="' . $filename . '"');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Pragma: public');
        header('Expires: 0');
        
        // Create writer and output directly
        $objWriter = PHPExcel_IOFactory::createWriter($objPHPExcel, 'Excel5');
        $objWriter->save('php://output');
        
        // Exit immediately to prevent any further output
        exit();
    }

    function loan_beginning_balance_post($id) {
        $id = decode_id($id);
        $is_ajax = $this->input->is_ajax_request();
        
        $balance = $this->loan_model->loan_beginning_balance_list(null, $id)->row();
        
        if (!$balance) {
            if ($is_ajax) {
                $this->_loan_beginning_balance_json(false, lang('loan_beginning_balance_not_found'));
                return;
            }
            $this->session->set_flashdata('warning', lang('loan_beginning_balance_not_found'));
            redirect(current_lang() . '/loan/loan_beginning_balance_list', 'refresh');
            return;
        }
        
        if ($balance->posted == 1) {
            if ($is_ajax) {
                $this->_loan_beginning_balance_json(false, lang('loan_beginning_balance_already_posted'), array(
                    'fiscal_year_id' => $balance->fiscal_year_id,
                ));
                return;
            }
            $this->session->set_flashdata('warning', lang('loan_beginning_balance_already_posted'));
            redirect(current_lang() . '/loan/loan_beginning_balance_list?fiscal_year_id=' . $balance->fiscal_year_id, 'refresh');
            return;
        }
        
        $result = $this->loan_model->loan_beginning_balance_post_to_ledger($id);

        $success = false;
        $message = lang('loan_beginning_balance_post_fail');
        if (is_array($result) && !empty($result['success'])) {
            $success = true;
            $message = !empty($result['message']) ? $result['message'] : lang('loan_beginning_balance_post_success');
        } elseif (is_array($result)) {
            $message = !empty($result['message']) ? $result['message'] : lang('loan_beginning_balance_post_fail');
        } elseif ($result) {
            $success = true;
            $message = lang('loan_beginning_balance_post_success');
        }

        if ($is_ajax) {
            $this->_loan_beginning_balance_json($success, $message, array(
                'fiscal_year_id' => $balance->fiscal_year_id,
            ));
            return;
        }

        if ($success) {
            $this->session->set_flashdata('message', $message);
        } else {
            $this->session->set_flashdata('warning', $message);
        }

        redirect(current_lang() . '/loan/loan_beginning_balance_list?fiscal_year_id=' . $balance->fiscal_year_id, 'refresh');
    }

    private function _loan_beginning_balance_list_payload($selected_fiscal_year_id, $selected_loan_product_id) {
        $payload = array(
            'loan_beginning_balances' => array(),
            'member_names' => array(),
            'product_info' => array(),
            'activated_map' => array(),
            'remaining_gl_map' => array(),
            'has_gl_map' => array(),
        );
        if (!$selected_fiscal_year_id) {
            return $payload;
        }

        $balances = $this->loan_model->loan_beginning_balance_list($selected_fiscal_year_id, null, $selected_loan_product_id)->result();
        $member_names = array();
        $product_info = array();
        foreach ($balances as $balance) {
            if (!isset($member_names[$balance->member_id])) {
                try {
                    $member_names[$balance->member_id] = $this->member_model->member_name($balance->member_id);
                } catch (Exception $e) {
                    $member_names[$balance->member_id] = 'Unknown';
                }
            }
            if (!isset($product_info[$balance->loan_product_id])) {
                $product = $this->setting_model->loanproduct($balance->loan_product_id)->row();
                $product_info[$balance->loan_product_id] = $product ? $product->name : '-';
            }
        }

        $activated_map = array();
        foreach ($balances as $balance) {
            $activated_map[$balance->id] = $this->loan_model->is_loan_beginning_balance_activated($balance);
        }

        $payload['loan_beginning_balances'] = $balances;
        $payload['member_names'] = $member_names;
        $payload['product_info'] = $product_info;
        $payload['activated_map'] = $activated_map;
        $bb_ids = array();
        foreach ($balances as $balance) {
            $bb_ids[] = (int) $balance->id;
        }
        $payload['remaining_gl_map'] = $this->loan_model->loan_bb_unreversed_gl_ids($bb_ids);
        $payload['has_gl_map'] = $this->loan_model->loan_bb_has_gl_ids($bb_ids);
        return $payload;
    }

    private function _loan_beginning_balance_json($success, $message, $extra = array()) {
        $payload = array_merge(array(
            'success' => $success ? 'Y' : 'N',
            'message' => $message,
        ), $extra);
        $this->output->set_content_type('application/json');
        $this->output->set_output(json_encode($payload));
    }

    /**
     * Void posted loan beginning balance with reversing GL.
     */
    function loan_beginning_balance_void($id) {
        $is_ajax = $this->input->is_ajax_request();
        if (!has_role(5, 'void_transaction')) {
            if ($is_ajax) {
                $this->_loan_beginning_balance_json(false, lang('access_denied'));
                return;
            }
            $this->session->set_flashdata('warning', lang('access_denied'));
            redirect(current_lang() . '/loan/loan_beginning_balance_list', 'refresh');
            return;
        }
        $id = decode_id($id);
        $balance = $this->loan_model->loan_beginning_balance_list(null, $id)->row();
        if (!$balance) {
            if ($is_ajax) {
                $this->_loan_beginning_balance_json(false, lang('loan_beginning_balance_not_found'));
                return;
            }
            $this->session->set_flashdata('warning', lang('loan_beginning_balance_not_found'));
            redirect(current_lang() . '/loan/loan_beginning_balance_list', 'refresh');
            return;
        }
        $result = $this->loan_model->void_loan_beginning_balance($id, 'Void from loan beginning balance list');
        $success = !empty($result['success']);
        $message = !empty($result['message']) ? $result['message'] : ($success ? 'Loan beginning balance voided with reversing GL entry.' : 'Void failed');
        if ($is_ajax) {
            $this->_loan_beginning_balance_json($success, $message, array(
                'fiscal_year_id' => $balance->fiscal_year_id,
            ));
            return;
        }
        if ($success) {
            $this->session->set_flashdata('message', $message);
        } else {
            $this->session->set_flashdata('warning', $message);
        }
        redirect(current_lang() . '/loan/loan_beginning_balance_list?fiscal_year_id=' . $balance->fiscal_year_id, 'refresh');
    }

    /**
     * Activate a posted beginning balance into Loan Management
     * (creates loan_contract + opening disburse + repayment schedule).
     */
    function loan_beginning_balance_activate($id) {
        $id = decode_id($id);
        $is_ajax = $this->input->is_ajax_request();
        $balance = $this->loan_model->loan_beginning_balance_list(null, $id)->row();
        if (!$balance) {
            if ($is_ajax) {
                $this->_loan_beginning_balance_json(false, lang('loan_beginning_balance_not_found'));
                return;
            }
            $this->session->set_flashdata('warning', lang('loan_beginning_balance_not_found'));
            redirect(current_lang() . '/loan/loan_beginning_balance_list', 'refresh');
            return;
        }

        $result = $this->loan_model->activate_loan_beginning_balance($id);
        $success = !empty($result['success']);
        $message = $success
            ? (!empty($result['message']) ? $result['message'] : lang('loan_beginning_balance_activate_success'))
            : (!empty($result['message']) ? $result['message'] : lang('loan_beginning_balance_activate_fail'));

        if ($is_ajax) {
            $this->_loan_beginning_balance_json($success, $message, array(
                'fiscal_year_id' => $balance->fiscal_year_id,
                'LID' => !empty($result['LID']) ? $result['LID'] : '',
            ));
            return;
        }

        if ($success) {
            $this->session->set_flashdata('message', $message);
            if (!empty($result['LID'])) {
                redirect(current_lang() . '/loan/view_indetail/' . encode_id($result['LID']), 'refresh');
                return;
            }
        } else {
            $this->session->set_flashdata('warning', $message);
        }
        redirect(current_lang() . '/loan/loan_beginning_balance_list?fiscal_year_id=' . $balance->fiscal_year_id, 'refresh');
    }

    /**
     * Bulk Post to GL from selected beginning-balance rows.
     */
    function loan_beginning_balance_bulk_post() {
        if (!$this->input->is_ajax_request()) {
            show_404();
            return;
        }
        $ids = $this->_decode_bb_id_list($this->input->post('ids'));
        if (empty($ids)) {
            $this->_loan_beginning_balance_json(false, lang('loan_beginning_balance_bulk_none'));
            return;
        }
        $ok = 0;
        $fail = 0;
        $fiscal_year_id = null;
        $errors = array();
        foreach ($ids as $id) {
            $balance = $this->loan_model->loan_beginning_balance_list(null, $id)->row();
            if ($balance && $fiscal_year_id === null) {
                $fiscal_year_id = $balance->fiscal_year_id;
            }
            if (!$balance) {
                $fail++;
                continue;
            }
            if (!empty($balance->posted) || $this->loan_model->is_loan_beginning_balance_activated($balance)) {
                $fail++;
                continue;
            }
            $result = $this->loan_model->loan_beginning_balance_post_to_ledger($id);
            $success = (is_array($result) && !empty($result['success'])) || (!is_array($result) && $result);
            if ($success) {
                $ok++;
            } else {
                $fail++;
                if (is_array($result) && !empty($result['message']) && count($errors) < 5) {
                    $errors[] = $balance->member_id . ': ' . $result['message'];
                }
            }
        }
        $message = $ok . ' posted to GL';
        if ($fail > 0) {
            $message .= ', ' . $fail . ' skipped or failed';
            if (!empty($errors)) {
                $message .= '. ' . implode(' ', $errors);
            }
        }
        $this->_loan_beginning_balance_json($ok > 0, $message, array(
            'fiscal_year_id' => $fiscal_year_id,
            'posted' => $ok,
            'failed' => $fail,
        ));
    }

    /**
     * Bulk Activate as Loan from selected posted beginning-balance rows.
     */
    function loan_beginning_balance_bulk_activate() {
        if (!$this->input->is_ajax_request()) {
            show_404();
            return;
        }
        $ids = $this->_decode_bb_id_list($this->input->post('ids'));
        if (empty($ids)) {
            $this->_loan_beginning_balance_json(false, lang('loan_beginning_balance_bulk_none'));
            return;
        }
        $ok = 0;
        $fail = 0;
        $fiscal_year_id = null;
        $errors = array();
        foreach ($ids as $id) {
            $balance = $this->loan_model->loan_beginning_balance_list(null, $id)->row();
            if ($balance && $fiscal_year_id === null) {
                $fiscal_year_id = $balance->fiscal_year_id;
            }
            if (!$balance || empty($balance->posted) || $this->loan_model->is_loan_beginning_balance_activated($balance)) {
                $fail++;
                continue;
            }
            $result = $this->loan_model->activate_loan_beginning_balance($id);
            if (!empty($result['success'])) {
                $ok++;
            } else {
                $fail++;
                if (!empty($result['message']) && count($errors) < 5) {
                    $errors[] = $balance->member_id . ': ' . $result['message'];
                }
            }
        }
        $message = $ok . ' activated as loan';
        if ($fail > 0) {
            $message .= ', ' . $fail . ' skipped or failed';
            if (!empty($errors)) {
                $message .= '. ' . implode(' ', $errors);
            }
        }
        $this->_loan_beginning_balance_json($ok > 0, $message, array(
            'fiscal_year_id' => $fiscal_year_id,
            'activated' => $ok,
            'failed' => $fail,
        ));
    }

    private function _decode_bb_id_list($encoded) {
        if (!is_array($encoded)) {
            $encoded = array();
        }
        $ids = array();
        foreach ($encoded as $enc) {
            $id = decode_id($enc);
            if ($id !== null && $id !== '') {
                $ids[] = (int) $id;
            }
        }
        return array_values(array_unique($ids));
    }

    /**
     * Undo Activate as Loan from the beginning-balance list (AJAX or full page).
     */
    function loan_beginning_balance_deactivate($id) {
        if (!has_role(5, 'void_transaction')) {
            if ($this->input->is_ajax_request()) {
                $this->_loan_beginning_balance_json(false, lang('access_denied'));
                return;
            }
            $this->session->set_flashdata('warning', lang('access_denied'));
            redirect(current_lang() . '/loan/loan_beginning_balance_list', 'refresh');
            return;
        }

        $id = decode_id($id);
        $is_ajax = $this->input->is_ajax_request();
        $balance = $this->loan_model->loan_beginning_balance_list(null, $id)->row();
        if (!$balance) {
            if ($is_ajax) {
                $this->_loan_beginning_balance_json(false, lang('loan_beginning_balance_not_found'));
                return;
            }
            $this->session->set_flashdata('warning', lang('loan_beginning_balance_not_found'));
            redirect(current_lang() . '/loan/loan_beginning_balance_list', 'refresh');
            return;
        }

        $LID = trim((string) $balance->loan_id);
        if ($LID === '') {
            if ($is_ajax) {
                $this->_loan_beginning_balance_json(false, lang('loan_beginning_balance_deactivate_fail'), array(
                    'fiscal_year_id' => $balance->fiscal_year_id,
                ));
                return;
            }
            $this->session->set_flashdata('warning', lang('loan_beginning_balance_deactivate_fail'));
            redirect(current_lang() . '/loan/loan_beginning_balance_list?fiscal_year_id=' . $balance->fiscal_year_id, 'refresh');
            return;
        }

        $result = $this->loan_model->deactivate_loan_beginning_balance_activation($LID, 'Undo activation from loan beginning balance list');
        $success = !empty($result['success']);
        $message = $success
            ? (!empty($result['message']) ? $result['message'] : lang('loan_beginning_balance_deactivate_success'))
            : (!empty($result['message']) ? $result['message'] : lang('loan_beginning_balance_deactivate_fail'));

        if ($is_ajax) {
            $this->_loan_beginning_balance_json($success, $message, array(
                'fiscal_year_id' => $balance->fiscal_year_id,
            ));
            return;
        }

        if ($success) {
            $this->session->set_flashdata('message', $message);
        } else {
            $this->session->set_flashdata('warning', $message);
        }
        redirect(current_lang() . '/loan/loan_beginning_balance_list?fiscal_year_id=' . $balance->fiscal_year_id, 'refresh');
    }

    /**
     * Void a loan repayment receipt with reversing GL.
     */
    function void_loan_repayment($receipt) {
        if (!has_role(5, 'void_transaction')) {
            $this->session->set_flashdata('warning', lang('access_denied'));
            redirect(current_lang() . '/loan/loan_repayment', 'refresh');
            return;
        }
        $receipt = rawurldecode($receipt);
        $result = $this->loan_model->void_loan_repayment_receipt($receipt, 'Void from loan ledger');
        if (!empty($result['success'])) {
            $this->session->set_flashdata('message', $result['message']);
        } else {
            $this->session->set_flashdata('warning', !empty($result['message']) ? $result['message'] : 'Void failed');
        }
        // Ledger void links pass ?LID=encode_id(raw_LID). Do NOT encode again or the
        // ledger URL double-encodes and decode_id returns garbage (blank/404 page).
        $lid_param = trim((string) $this->input->get('LID'));
        if ($lid_param !== '') {
            $decoded = decode_id($lid_param);
            if ($decoded !== null && $decoded !== '') {
                redirect(current_lang() . '/loan/loan_ledger/' . encode_id($decoded), 'refresh');
                return;
            }
            // Already a raw LID (or unusable encode) — only encode if it looks like a LID.
            if (preg_match('/^[A-Za-z0-9\-]+$/', $lid_param)) {
                redirect(current_lang() . '/loan/loan_ledger/' . encode_id($lid_param), 'refresh');
                return;
            }
        }
        if (!empty($result['LID'])) {
            redirect(current_lang() . '/loan/loan_ledger/' . encode_id($result['LID']), 'refresh');
            return;
        }
        redirect(current_lang() . '/loan/loan_repayment', 'refresh');
    }

    /**
     * Void loan disbursement with reversing GL + savings/share deduction sub-ledgers
     * (old-style Loan Disbursement posts only). Requires no active repayments.
     */
    function void_loan_disbursement($loanid) {
        if (!has_role(5, 'void_transaction')) {
            $this->session->set_flashdata('warning', lang('access_denied'));
            redirect(current_lang() . '/loan/loan_viewlist', 'refresh');
            return;
        }
        $LID = decode_id($loanid);
        if ($LID === null || $LID === '') {
            $this->session->set_flashdata('warning', lang('loan_evaluation_error'));
            redirect(current_lang() . '/loan/loan_viewlist', 'refresh');
            return;
        }
        $result = $this->loan_model->void_loan_disbursement($LID, 'Void loan disbursement');
        if (!empty($result['success'])) {
            $this->session->set_flashdata('message', $result['message']);
            // BB undo removes loan_contract — return to Beginning Balances list.
            if (!empty($result['bb_id']) || !empty($result['fiscal_year_id'])) {
                $fy = !empty($result['fiscal_year_id']) ? ('?fiscal_year_id=' . (int) $result['fiscal_year_id']) : '';
                redirect(current_lang() . '/loan/loan_beginning_balance_list' . $fy, 'refresh');
                return;
            }
        } else {
            $this->session->set_flashdata('warning', !empty($result['message']) ? $result['message'] : 'Void failed');
        }
        redirect(current_lang() . '/loan/view_indetail/' . encode_id($LID), 'refresh');
    }

    /**
     * Cancel an Accepted / Pending Release loan (not yet disbursed).
     * Sets status to Accepted && Rejected (8). POST only; requires comment.
     */
    function cancel_pending_release_loan($loanid) {
        if (!has_role(5, 'void_transaction')) {
            $this->session->set_flashdata('warning', lang('access_denied'));
            redirect(current_lang() . '/loan/loan_viewlist', 'refresh');
            return;
        }
        $LID = decode_id($loanid);
        if ($LID === null || $LID === '') {
            $this->session->set_flashdata('warning', lang('loan_evaluation_error'));
            redirect(current_lang() . '/loan/loan_viewlist', 'refresh');
            return;
        }
        if (strtoupper((string) $this->input->server('REQUEST_METHOD')) !== 'POST') {
            $this->session->set_flashdata('warning', lang('loan_cancel_comment_required'));
            redirect(current_lang() . '/loan/view_indetail/' . encode_id($LID) . '#loan-cancel-panel', 'refresh');
            return;
        }
        $comment = trim((string) $this->input->post('comment'));
        $result = $this->loan_model->cancel_pending_release_loan($LID, $comment);
        if (!empty($result['success'])) {
            $this->session->set_flashdata('message', $result['message']);
        } else {
            $this->session->set_flashdata('warning', !empty($result['message']) ? $result['message'] : lang('loan_cancel_fail'));
        }
        redirect(current_lang() . '/loan/view_indetail/' . encode_id($LID), 'refresh');
    }

    // Member Autosuggest Methods for Loan Beginning Balance
    function autosuggest_member($id) {
        $pin = current_user()->PIN;
        $q = strtolower($_GET["q"]);
        if (!$q)
            return;
        
        $auto = $this->db->query("SELECT PID, firstname, middlename, lastname, member_id FROM members WHERE PIN='$pin' AND (PID LIKE '$q%' OR member_id LIKE '$q%' OR firstname LIKE '$q%' OR lastname LIKE '$q%')")->result();

        foreach ($auto as $key => $value) {
            if ($id == 'pid') {
                echo $value->PID . ' - ' . $value->firstname . ' ' . $value->middlename . ' ' . $value->lastname . "\n";
            } else if ($id == 'mid') {
                echo $value->member_id . ' - ' . $value->firstname . ' ' . $value->middlename . ' ' . $value->lastname . "\n";
            }
        }
    }

    function search_member() {
        $value = trim($this->input->post('value'));
        $column = trim($this->input->post('column'));
        
        // Validate input
        if (empty($value) || empty($column)) {
            $status = array();
            $status['success'] = 'N';
            $status['error'] = lang('invalid_member_id');
            echo json_encode($status);
            return;
        }
        
        // Handle autocomplete format: "2005-00173 - BRENDALOU SALES" or just "2005-00173"
        // Check if value contains " - " (space-dash-space) which separates ID from name
        if (strpos($value, ' - ') !== false) {
            // Extract everything before " - " as the ID
            $explode = explode(' - ', $value);
            $value = trim($explode[0]);
        } else {
            // If no " - " separator, the value might be just the ID or formatted differently
            // Try to extract just the ID part if it contains dashes
            if (preg_match('/^[\d\-]+/', $value, $matches)) {
                $value = trim($matches[0]);
            }
        }
        
        if (empty($value)) {
            $status = array();
            $status['success'] = 'N';
            $status['error'] = lang('invalid_member_id');
            echo json_encode($status);
            return;
        }
        
        $pid = null;
        $member_id = null;
        $error = '';
        if ($column == 'PID') {
            $pid = trim($value);
            $error = lang('invalid_PID');
        } else if ($column == 'MID') {
            $member_id = trim($value);
            $error = lang('invalid_member_id');
        } else {
            $status = array();
            $status['success'] = 'N';
            $status['error'] = lang('invalid_member_id');
            echo json_encode($status);
            return;
        }
        
        // Ensure values are not empty after trimming
        if (($column == 'PID' && empty($pid)) || ($column == 'MID' && empty($member_id))) {
            $status = array();
            $status['success'] = 'N';
            $status['error'] = $error;
            echo json_encode($status);
            return;
        }
        
        // Query member using member_model method
        $member_query = $this->member_model->member_basic_info(null, $pid, $member_id);
        $member = $member_query->row();

        $status = array();
        // Check if member exists and has valid PID
        if ($member_query->num_rows() > 0 && $member && isset($member->PID) && !empty($member->PID)) {
            $contact = $this->member_model->member_contact($member->PID);
            $status['success'] = 'Y';
            $status['data'] = $member;
            $status['contact'] = $contact;
            echo json_encode($status);
        } else {
            $status['success'] = 'N';
            $status['error'] = $error;
            echo json_encode($status);
        }
    }

}

?>
