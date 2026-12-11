<?php

/*
 * To change this template, choose Tools | Templates
 * and open the template in the editor.
 */

/**
 * Description of saving
 *
 * @author miltone
 */
class Saving extends CI_Controller {

    //put your code here



    function __construct() {
        parent::__construct();

        // Defensive cleanup for unexpected pre-output from included files
        // that can break redirects/rendering on this module.
        if (function_exists('ob_get_length') && function_exists('ob_clean')) {
            $ob_len = @ob_get_length();
            if ($ob_len !== false && $ob_len > 0) {
                @ob_clean();
            }
        }

        if (!$this->ion_auth->logged_in()) {
            //redirect them to the login page
            redirect('auth/login', 'refresh');
        }
        $this->form_validation->set_error_delimiters('<div class="error_message">', '</div>');

        $this->data['current_title'] = lang('page_saving');
        $this->lang->load('member');
        $this->lang->load('finance');
        $this->load->model('member_model');
        $this->load->model('finance_model');
    }
 //Added by Herald
    function saving_account_list() {
        // Redirect to new URL while preserving all query parameters
        $query_string = '';
        if (!empty($_GET)) {
            $query_string = '?' . http_build_query($_GET);
        }
        redirect(current_lang() . '/saving/saving_account_listing' . $query_string, 'location', 301);
    }
    
    // New method: saving_account_listing (copy of saving_account_list)
    function saving_account_listing() {
        $this->load->library('pagination');
        $this->data['title'] = lang('saving_account_list');
        
        if (!$this->ion_auth->logged_in()) {
            //redirect them to the login page
            redirect('auth/login', 'refresh');
        }
        
        // Check permission
        if (!has_role(3, 'saving_account_list')) {
            $this->session->set_flashdata('warning', lang('access_denied'));
            redirect('dashboard', 'refresh');
            return;
        }
        
        
        if (isset($_GET['row_per_pg'])) {
            $this->session->set_userdata('PER_PAGE', $_GET['row_per_pg']);
        } else if (!$this->session->userdata('PER_PAGE')) {
            $this->session->set_userdata('PER_PAGE', 40);
        }
        
        $config["per_page"] = $this->session->userdata('PER_PAGE');
        
        $key = null;
        $raw_key = '';
        if (isset($_POST['key']) && $_POST['key'] != '') {
            $raw_key = trim($_POST['key']);
        } else if (isset($_GET['key']) && $_GET['key'] != '') {
            $raw_key = trim($_GET['key']);
        }
        if ($raw_key !== '') {
            if (strpos($raw_key, ' - ') !== false) {
                $parts = explode(' - ', $raw_key);
                $key = trim($parts[0]);
            } else {
                $key = $raw_key;
            }
        }
        
        $account_type_filter = null;
        if (isset($_POST['account_type_filter']) && $_POST['account_type_filter'] != '') {
            $account_type_filter = $_POST['account_type_filter'];
        } else if (isset($_GET['account_type_filter']) && $_GET['account_type_filter'] != '') {
            $account_type_filter = $_GET['account_type_filter'];
        }
        
        // GL posted filter (posted / not posted to General Ledger)
        $gl_posted_filter = null;
        if (isset($_POST['gl_posted_filter']) && $_POST['gl_posted_filter'] != '') {
            $gl_posted_filter = $_POST['gl_posted_filter'];
        } else if (isset($_GET['gl_posted_filter']) && $_GET['gl_posted_filter'] != '') {
            $gl_posted_filter = $_GET['gl_posted_filter'];
        }
        
        // Status filter - default to '1' (Active)
        $status_filter = '1'; // Default to Active
        if (isset($_POST['status_filter']) && $_POST['status_filter'] != '') {
            $status_filter = $_POST['status_filter'];
        } else if (isset($_GET['status_filter']) && $_GET['status_filter'] != '') {
            $status_filter = $_GET['status_filter'];
        }

        // As-of is session-scoped: reuse last chosen date; default to today if never set.
        $as_of_input = '';
        if (isset($_POST['as_of']) && $_POST['as_of'] != '') {
            $as_of_input = trim($_POST['as_of']);
        } else if (isset($_GET['as_of']) && $_GET['as_of'] != '') {
            $as_of_input = trim($_GET['as_of']);
        }
        if ($as_of_input !== '') {
            $as_of_date = $this->_resolve_saving_as_of_date($as_of_input);
            $this->session->set_userdata('saving_account_as_of', $as_of_date);
        } else {
            $as_of_date = $this->_resolve_saving_as_of_date($this->session->userdata('saving_account_as_of'));
        }
        
        $suffix_array = array();

        if (!is_null($key) && $key != '') {
            $suffix_array['key'] = $key;
        }
        
        if (!is_null($account_type_filter) && $account_type_filter != '') {
            $suffix_array['account_type_filter'] = $account_type_filter;
        }
        
        if (!is_null($gl_posted_filter) && $gl_posted_filter != '' && $gl_posted_filter != 'all') {
            $suffix_array['gl_posted_filter'] = $gl_posted_filter;
        }
        
        if ($status_filter != '') {
            $suffix_array['status_filter'] = $status_filter;
        }

        $suffix_array['as_of'] = format_date($as_of_date, false);
        
        $this->data['jxy'] = $suffix_array;
        $this->data['account_type_filter'] = $account_type_filter;
        $this->data['gl_posted_filter'] = $gl_posted_filter;
        $this->data['status_filter'] = $status_filter;
        $this->data['as_of_date'] = $as_of_date;
        $this->data['as_of_display'] = format_date($as_of_date, false);
        if (count($suffix_array) > 0) {
            $query_string = http_build_query($suffix_array, '', '&');
            $config['suffix'] = '?' . $query_string;
            $config['first_url'] = site_url(current_lang() . '/saving/saving_account_listing') . '?' . $query_string;
        }
        
        
        $config["base_url"] = site_url(current_lang() . '/saving/saving_account_listing');
        $config["total_rows"] = $this->finance_model->count_saving_account($key, $account_type_filter, $status_filter, $gl_posted_filter);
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
        
        $this->data['saving_accounts'] = $this->finance_model->search_saving_account($key, $config["per_page"], $page, $account_type_filter, $status_filter, $gl_posted_filter, $as_of_date);
        $this->data['total_savings_amount'] = $this->finance_model->get_total_savings_amount($key, $account_type_filter, $status_filter, $gl_posted_filter, $as_of_date);
        
        $this->data['content'] = 'saving/saving_account_listing';
        $this->load->view('template', $this->data);
    }
    
    function saving_account_list_export() {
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
        
        if (!has_role(3, 'saving_account_list')) {
            $this->session->set_flashdata('warning', lang('access_denied'));
            redirect('dashboard', 'refresh');
            return;
        }
        
        // Load Excel library
        $this->load->library('excel');
        
        // Get search parameters (same as saving_account_list)
        $key = null;
        if (isset($_GET['key']) && $_GET['key'] != '') {
            // Handle key extraction same as list function (in case it comes with dash separator)
            $explode = explode('-', $_GET['key']);
            $key = trim($explode[0]);
        }
        
        $account_type_filter = null;
        if (isset($_GET['account_type_filter']) && $_GET['account_type_filter'] != '' && $_GET['account_type_filter'] != 'all') {
            $account_type_filter = $_GET['account_type_filter'];
        }
        
        // GL posted filter for export
        $gl_posted_filter = null;
        if (isset($_GET['gl_posted_filter']) && $_GET['gl_posted_filter'] != '' && $_GET['gl_posted_filter'] != 'all') {
            $gl_posted_filter = $_GET['gl_posted_filter'];
        }
        
        // Status filter - must match saving_account_list logic exactly
        // Default to '1' (Active) if not provided
        $status_filter = '1'; // Default to Active
        if (isset($_GET['status_filter']) && $_GET['status_filter'] != '') {
            $status_filter = $_GET['status_filter'];
        }

        // Same session-scoped as-of as the listing (default today).
        if (isset($_GET['as_of']) && $_GET['as_of'] != '') {
            $as_of_date = $this->_resolve_saving_as_of_date(trim($_GET['as_of']));
            $this->session->set_userdata('saving_account_as_of', $as_of_date);
        } else {
            $as_of_date = $this->_resolve_saving_as_of_date($this->session->userdata('saving_account_as_of'));
        }
        
        // Get total count first to use as limit for export (get all records)
        $total_count = $this->finance_model->count_saving_account($key, $account_type_filter, $status_filter, $gl_posted_filter);
        
        // Get all accounts (use total count + 1000 as limit to ensure we get all records)
        // If total_count is 0, use a reasonable default limit
        $limit = ($total_count > 0) ? $total_count + 1000 : 10000;
        $saving_accounts = $this->finance_model->search_saving_account($key, $limit, 0, $account_type_filter, $status_filter, $gl_posted_filter, $as_of_date);
        $total_savings_amount = $this->finance_model->get_total_savings_amount($key, $account_type_filter, $status_filter, $gl_posted_filter, $as_of_date);
        
        // Check if we have data
        if (!$saving_accounts || !is_array($saving_accounts) || count($saving_accounts) == 0) {
            // Clear buffers before redirect
            if (ob_get_level()) {
                ob_end_clean();
            }
            $this->session->set_flashdata('warning', 'No data available to export');
            redirect(current_lang() . '/saving/saving_account_list', 'refresh');
            exit();
        }
        
        // Create new PHPExcel object
        $objPHPExcel = new PHPExcel();
        
        // Set document properties
        $objPHPExcel->getProperties()->setCreator(company_info()->name)
                                     ->setTitle("Saving Account List")
                                     ->setSubject("Saving Account List Export")
                                     ->setDescription("Saving Account List exported from " . company_info()->name);
        
        // Set active sheet index to the first sheet
        $objPHPExcel->setActiveSheetIndex(0);
        $sheet = $objPHPExcel->getActiveSheet();
        
        // Set sheet title
        $sheet->setTitle('Saving Account List');
        
        // Set column headers
        $sheet->setCellValue('A1', 'S/No');
        $sheet->setCellValue('B1', lang('account_number'));
        $sheet->setCellValue('C1', lang('member_member_id'));
        $sheet->setCellValue('D1', lang('member_fullname'));
        $sheet->setCellValue('E1', lang('member_old_account_no'));
        $sheet->setCellValue('F1', lang('account_type_name'));
        $sheet->setCellValue('G1', lang('balance'));
        $sheet->setCellValue('H1', lang('virtual_balance'));
        $sheet->setCellValue('I1', lang('account_status'));
        $sheet->setCellValue('J1', lang('saving_account_gl_status'));
        
        // Style header row
        $sheet->getStyle('A1:J1')->getFont()->setBold(true);
        $sheet->getStyle('A1:J1')->getFill()->setFillType(PHPExcel_Style_Fill::FILL_SOLID);
        $sheet->getStyle('A1:J1')->getFill()->getStartColor()->setARGB('FFCCCCCC');
        $sheet->getStyle('A1:J1')->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('A1:J1')->applyFromArray(array(
            'borders' => array(
                'allborders' => array(
                    'style' => PHPExcel_Style_Border::BORDER_THIN
                )
            )
        ));
        
        // Set column widths
        $sheet->getColumnDimension('A')->setWidth(10);
        $sheet->getColumnDimension('B')->setWidth(20);
        $sheet->getColumnDimension('C')->setWidth(20);
        $sheet->getColumnDimension('D')->setWidth(30);
        $sheet->getColumnDimension('E')->setWidth(20);
        $sheet->getColumnDimension('F')->setWidth(25);
        $sheet->getColumnDimension('G')->setWidth(15);
        $sheet->getColumnDimension('H')->setWidth(15);
        $sheet->getColumnDimension('I')->setWidth(15);
        $sheet->getColumnDimension('J')->setWidth(15);
        
        // Populate data
        $row = 2;
        $i = 1;
        foreach ($saving_accounts as $value) {
            // Get account holder name
            $account_holder_name = '-';
            if ($value->tablename == 'members_grouplist' && $value->group_name) {
                $account_holder_name = $value->group_name;
            } else if (($value->firstname || $value->lastname)) {
                $account_holder_name = trim($value->lastname . ', ' . $value->firstname . ' ' . $value->middlename);
            }
            
            // Get status text
            $status_value = isset($value->status) ? $value->status : '1';
            $status_text = ($status_value == '1' || $status_value === 1) ? lang('account_status_active') : lang('account_status_inactive');
            
            // Get GL posted status
            $gl_posted_count = isset($value->gl_posted_count) ? intval($value->gl_posted_count) : 0;
            $gl_status_text = $gl_posted_count > 0 ? lang('saving_account_gl_posted') : lang('saving_account_gl_not_posted');
            
            // Write data to cells
            $sheet->setCellValue('A' . $row, $i++);
            $sheet->setCellValue('B' . $row, $value->account);
            $sheet->setCellValue('C' . $row, $value->member_id_display);
            $sheet->setCellValue('D' . $row, $account_holder_name);
            $sheet->setCellValue('E' . $row, $value->old_members_acct ? $value->old_members_acct : '-');
            $sheet->setCellValue('F' . $row, $value->account_type_name_display ? $value->account_type_name_display : '-');
            $sheet->setCellValue('G' . $row, number_format($value->balance, 2, '.', ''));
            $sheet->setCellValue('H' . $row, number_format($value->virtual_balance, 2, '.', ''));
            $sheet->setCellValue('I' . $row, $status_text);
            $sheet->setCellValue('J' . $row, $gl_status_text);
            
            // Set alignment
            $sheet->getStyle('A' . $row)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle('B' . $row)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_LEFT);
            $sheet->getStyle('C' . $row)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_LEFT);
            $sheet->getStyle('D' . $row)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_LEFT);
            $sheet->getStyle('E' . $row)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_LEFT);
            $sheet->getStyle('F' . $row)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_LEFT);
            $sheet->getStyle('G' . $row)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle('H' . $row)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle('I' . $row)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('J' . $row)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_CENTER);
            
            // Add borders to cells
            $sheet->getStyle('A' . $row . ':J' . $row)->applyFromArray(array(
                'borders' => array(
                    'allborders' => array(
                        'style' => PHPExcel_Style_Border::BORDER_THIN
                    )
                )
            ));
            
            $row++;
        }
        
        // Add total row
        $sheet->setCellValue('F' . $row, 'Total:');
        $sheet->setCellValue('G' . $row, number_format($total_savings_amount, 2, '.', ''));
        $sheet->getStyle('F' . $row . ':G' . $row)->getFont()->setBold(true);
        $sheet->getStyle('F' . $row . ':G' . $row)->applyFromArray(array(
            'borders' => array(
                'allborders' => array(
                    'style' => PHPExcel_Style_Border::BORDER_THIN
                )
            )
        ));
        
        // Set filename
        $filename = 'Saving_Account_List_' . date('Y-m-d_His') . '.xls';
        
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
        exit();
    }
    
    /**
     * Post all unposted savings transactions for an account to the General Ledger.
     * Expects encoded members_account id.
     */
    function post_to_gl($id = null) {
        if (!$this->ion_auth->logged_in()) {
            redirect('auth/login', 'refresh');
        }
        if (!has_role(3, 'saving_account_list')) {
            $this->session->set_flashdata('warning', lang('access_denied'));
            redirect('dashboard', 'refresh');
            return;
        }
        if (empty($id)) {
            $this->session->set_flashdata('warning', lang('invalid_account'));
            redirect(current_lang() . '/saving/saving_account_list', 'refresh');
            return;
        }
        $decoded_id = decode_id($id);
        $account_info = $this->finance_model->get_saving_account_info($decoded_id);
        if (!$account_info || empty($account_info->account)) {
            $this->session->set_flashdata('warning', lang('invalid_account'));
            redirect(current_lang() . '/saving/saving_account_list', 'refresh');
            return;
        }
        $result = $this->finance_model->post_savings_account_to_gl($account_info->account);
        if ($result['posted'] > 0) {
            $msg = $result['posted'] . ' ' . ($result['posted'] == 1 ? lang('saving_account_post_to_gl_success_one') : lang('saving_account_post_to_gl_success_many'));
            if ($result['failed'] > 0) {
                $msg .= '. ' . $result['failed'] . ' ' . lang('saving_account_post_to_gl_partial_fail');
            }
            $this->session->set_flashdata('message', $msg);
        } elseif ($result['failed'] > 0) {
            $this->session->set_flashdata('warning', lang('saving_account_post_to_gl_fail'));
        } else {
            $this->session->set_flashdata('message', lang('saving_account_post_to_gl_none'));
        }
        redirect(current_lang() . '/saving/saving_account_list', 'refresh');
    }

    /**
     * Post all unposted savings transactions for multiple selected accounts to the General Ledger.
     * Expects POST ids[] = array of encoded members_account ids.
     */
    function post_selected_to_gl() {
        if (!$this->ion_auth->logged_in()) {
            redirect('auth/login', 'refresh');
        }
        if (!has_role(3, 'saving_account_list')) {
            $this->session->set_flashdata('warning', lang('access_denied'));
            redirect('dashboard', 'refresh');
            return;
        }
        $ids = $this->input->post('ids');
        if (!is_array($ids) || count($ids) == 0) {
            $this->session->set_flashdata('warning', lang('saving_account_post_to_gl_none'));
            $this->_redirect_saving_list();
            return;
        }
        $total_posted = 0;
        $total_failed = 0;
        $accounts_processed = 0;
        $errors = array();
        foreach ($ids as $encoded_id) {
            $encoded_id = trim($encoded_id);
            if (empty($encoded_id)) continue;
            $decoded_id = decode_id($encoded_id);
            $account_info = $this->finance_model->get_saving_account_info($decoded_id);
            if (!$account_info || empty($account_info->account)) continue;
            $result = $this->finance_model->post_savings_account_to_gl($account_info->account);
            $accounts_processed++;
            $total_posted += $result['posted'];
            $total_failed += $result['failed'];
            if (!empty($result['errors'])) {
                $errors = array_merge($errors, $result['errors']);
            }
        }
        if ($accounts_processed == 0) {
            $this->session->set_flashdata('warning', lang('invalid_account'));
        } elseif ($total_posted > 0) {
            $msg = $total_posted . ' ' . ($total_posted == 1 ? lang('saving_account_post_to_gl_success_one') : lang('saving_account_post_to_gl_success_many'));
            if ($total_failed > 0) {
                $msg .= '. ' . $total_failed . ' ' . lang('saving_account_post_to_gl_partial_fail');
            }
            $this->session->set_flashdata('message', $msg);
        } elseif ($total_failed > 0) {
            $this->session->set_flashdata('warning', lang('saving_account_post_to_gl_fail'));
        } else {
            $this->session->set_flashdata('message', lang('saving_account_post_to_gl_none'));
        }
        $this->_redirect_saving_list();
    }

    /**
     * Void/Reverse GL postings for multiple selected savings accounts.
     * This deletes the GL entries from general_ledger table for the selected accounts.
     */
    function void_selected_gl() {
        if (!$this->ion_auth->logged_in()) {
            redirect('auth/login', 'refresh');
        }
        if (!has_role(3, 'void_transaction')) {
            $this->session->set_flashdata('warning', lang('access_denied'));
            redirect('dashboard', 'refresh');
            return;
        }
        
        $ids = $this->input->post('void_ids');
        if (!is_array($ids) || count($ids) == 0) {
            $this->session->set_flashdata('warning', lang('saving_account_void_gl_none_selected'));
            $this->_redirect_saving_list();
            return;
        }
        
        $total_voided = 0;
        $total_failed = 0;
        $accounts_processed = 0;
        $errors = array();
        
        foreach ($ids as $encoded_id) {
            $encoded_id = trim($encoded_id);
            if (empty($encoded_id)) continue;
            
            $decoded_id = decode_id($encoded_id);
            $account_info = $this->finance_model->get_saving_account_info($decoded_id);
            
            if (!$account_info || empty($account_info->account)) continue;
            
            $result = $this->finance_model->void_savings_account_gl($account_info->account);
            
            $accounts_processed++;
            $total_voided += $result['voided'];
            $total_failed += $result['failed'];
            
            if (!empty($result['errors'])) {
                $errors = array_merge($errors, $result['errors']);
            }
        }
        
        if ($accounts_processed == 0) {
            $this->session->set_flashdata('warning', lang('invalid_account'));
        } elseif ($total_voided > 0) {
            $msg = $total_voided . ' ' . ($total_voided == 1 ? lang('saving_account_void_gl_success_one') : lang('saving_account_void_gl_success_many'));
            if ($total_failed > 0) {
                $msg .= '. ' . $total_failed . ' ' . lang('saving_account_void_gl_partial_fail');
            }
            $this->session->set_flashdata('message', $msg);
        } elseif ($total_failed > 0) {
            $warn = lang('saving_account_void_gl_fail');
            if (!empty($errors)) {
                $warn .= ' ' . $errors[0];
            }
            $this->session->set_flashdata('warning', $warn);
        } else {
            $this->session->set_flashdata('message', lang('saving_account_void_gl_nothing_to_void'));
        }
        
        $this->_redirect_saving_list();
    }

    private function _redirect_saving_list() {
        $query = array();
        if ($this->input->post('redirect_key') !== false && $this->input->post('redirect_key') !== '') $query['key'] = $this->input->post('redirect_key');
        if ($this->input->post('redirect_account_type_filter') !== false && $this->input->post('redirect_account_type_filter') !== '') $query['account_type_filter'] = $this->input->post('redirect_account_type_filter');
        if ($this->input->post('redirect_gl_posted_filter') !== false && $this->input->post('redirect_gl_posted_filter') !== '') $query['gl_posted_filter'] = $this->input->post('redirect_gl_posted_filter');
        if ($this->input->post('redirect_status_filter') !== false && $this->input->post('redirect_status_filter') !== '') $query['status_filter'] = $this->input->post('redirect_status_filter');
        $url = current_lang() . '/saving/saving_account_list';
        if (!empty($query)) $url .= '?' . http_build_query($query);
        redirect($url, 'refresh');
    }
    
    function edit_saving_account($id = null) {
        $this->data['title'] = lang('edit_saving_account');
        $this->data['id'] = $id;
        
        if (!$this->ion_auth->logged_in()) {
            //redirect them to the login page
            redirect('auth/login', 'refresh');
        }
        
        // Check permission - allow if user has either saving_account_list or Edit_saving_account permission
        if (!has_role(3, 'saving_account_list') && !has_role(3, 'Edit_saving_account')) {
            $this->session->set_flashdata('warning', lang('access_denied'));
            redirect('dashboard', 'refresh');
            return;
        }
        
        if (!is_null($id)) {
            $id = decode_id($id);
        }
        
        if (!is_null($id)) {
            $this->data['account_info'] = $this->finance_model->get_saving_account_info($id);
            if (!$this->data['account_info']) {
                $this->session->set_flashdata('warning', lang('invalid_account'));
                redirect(current_lang() . '/saving/saving_account_list', 'refresh');
                return;
            }
        } else {
            $this->session->set_flashdata('warning', lang('invalid_account'));
            redirect(current_lang() . '/saving/saving_account_list', 'refresh');
            return;
        }
        
        // Handle comma-formatted numbers
        if ($this->input->post('balance')) {
            $initial = $this->input->post('balance');
            $_POST['balance'] = str_replace(',', '', $initial);
        }
        if ($this->input->post('virtual_balance')) {
            $initial = $this->input->post('virtual_balance');
            $_POST['virtual_balance'] = str_replace(',', '', $initial);
        }
        
        $this->form_validation->set_rules('account', lang('account_number'), 'required');
        $this->form_validation->set_rules('member_id', lang('member_member_id'), 'required');
        $this->form_validation->set_rules('account_cat', lang('account_type'), 'required');
        $this->form_validation->set_rules('balance', lang('balance'), 'required|numeric');
        $this->form_validation->set_rules('virtual_balance', lang('virtual_balance'), 'numeric');
        $this->form_validation->set_rules('status', lang('account_status'), 'required|in_list[0,1]');
        $this->form_validation->set_rules('interest_frequency', lang('interest_frequency'), 'xss_clean');
        
        if ($this->form_validation->run() == TRUE) {
            $update_data = array(
                //'account' => trim($this->input->post('account')),
                'old_members_acct' => trim($this->input->post('account')),
                'member_id' => trim($this->input->post('member_id')),
                'account_cat' => trim($this->input->post('account_cat')),
                'balance' => trim($this->input->post('balance')),
                'virtual_balance' => trim($this->input->post('virtual_balance')) ? trim($this->input->post('virtual_balance')) : 0,
                'status' => trim($this->input->post('status')),
            );

            if ($this->db->field_exists('interest_frequency', 'members_account')) {
                $update_data['interest_frequency'] = $this->finance_model->normalize_interest_frequency_override($this->input->post('interest_frequency'));
            }
            
            $result = $this->finance_model->update_saving_account($update_data, $id);
            if ($result) {
                $this->session->set_flashdata('message', lang('account_updated_successfully'));
                redirect(current_lang() . '/saving/saving_account_list', 'refresh');
            } else {
                $this->data['warning'] = lang('account_update_failed');
            }
        }
        
        $this->data['account_list'] = $this->finance_model->saving_account_list()->result();
        $this->data['member_accounts'] = array();
        if (!empty($this->data['account_info']) && isset($this->data['account_info']->RFID)) {
            $this->data['member_accounts'] = $this->finance_model->list_member_saving_accounts($this->data['account_info']->RFID);
        }
        $this->data['content'] = 'saving/edit_account';
        $this->load->view('template', $this->data);
    }

    function create_saving_account() {
        $this->data['title'] = lang('create_saving_account');
        $this->data['account_list'] = $this->finance_model->saving_account_list()->result();
        $this->data['paymenthod'] = $this->finance_model->paymentmenthod();
        if ($this->input->post('open_balance')) {
            $initial = $this->input->post('open_balance');
            $_POST['open_balance'] = str_replace(',', '', $initial);
        }
        $this->form_validation->set_rules('pid', lang('member_pid'), 'required');
        $this->form_validation->set_rules('member_id', lang('member_member_id'), 'required');
        $this->form_validation->set_rules('saving_account', lang('member_saccos_saving_account_type'), 'required');
        $this->form_validation->set_rules('open_balance', lang('account_balance_open'), 'required|numeric');
        $this->form_validation->set_rules('paymenthod', lang('paymentmethod'), 'required');
        $this->form_validation->set_rules('comment', lang('comment'), '');
        $this->form_validation->set_rules('posting_date', lang('mortuary_transaction_date'), 'required|valid_date');
        $this->form_validation->set_rules('interest_frequency', lang('interest_frequency'), 'xss_clean');
        $check_number_received = '';
        if ($this->input->post('paymenthod')) {
            $is_cheque = $this->input->post('paymenthod');
            if ($is_cheque == 'CHEQUE') {
                $this->form_validation->set_rules('cheque', lang('cheque_no'), 'required');
                $check_number_received = trim($this->input->post('cheque'));
            }
        }
        if ($this->form_validation->run() == TRUE) {

            // The autocomplete leaves these fields as "<id> - <member name>", so keep only the
            // id part. Splitting on a bare '-' would truncate member ids such as 2005-00177.
            $PID_initial = explode(' - ', trim($this->input->post('pid')));
            $member_id_initial = explode(' - ', trim($this->input->post('member_id')));
            $PID = trim($PID_initial[0]);
            $member_id = trim($member_id_initial[0]);
            $posting_date = date("Y-m-d",strtotime($this->input->post('posting_date')));

            $account_type = $this->input->post('saving_account');
            $old_member_id = $this->input->post('old_member_id');
            $account_selected = $this->finance_model->saving_account_list(null, $account_type)->row();
            $opening_balance = trim($this->input->post('open_balance'));
            $account_selected->min_amount;
            $comment = trim($this->input->post('comment'));
            $paymethod = trim($this->input->post('paymenthod'));
            $interest_frequency = $this->finance_model->normalize_interest_frequency_override($this->input->post('interest_frequency'));


            if ($account_selected->min_amount <= $opening_balance) {

                $balance = $opening_balance - $account_selected->min_amount;
                $virtual_balance = $account_selected->min_amount;

                $accountdata = $this->finance_model->create_account($PID, $member_id, $account_type, $balance, $virtual_balance, $paymethod, $comment, $check_number_received, $posting_date, $old_member_id, $interest_frequency);
                if ($accountdata) {
                    $this->session->set_flashdata('next_customer', site_url(current_lang() . '/saving/create_saving_account'));
                    $this->session->set_flashdata('next_customer_label', lang('next_deposit_withdrawal'));
                    redirect(current_lang() . '/saving/receipt_view/' . $accountdata, 'refresh');
                } else {
                    $this->data['warning'] = lang('create_saving_account_error');
                }
            } else {
                $this->data['warning'] = lang('opening_balance_error') . ' ' . number_format($account_selected->min_amount, 2);
            }
        }
        $this->data['content'] = 'saving/create_account';
        $this->load->view('template', $this->data);
    }

    function receipt_view($receipt) {
        $this->lang->load('setting');
        $trans = $this->finance_model->get_transaction($receipt);
        if ($trans) {
            $this->data['title'] = lang('view_receipt');
            $this->data['trans'] = $trans;
            $this->data['content'] = 'saving/receipt';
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
        $trans = $this->finance_model->get_transaction($receipt);
        if ($trans) {
            // Clear any output that might have been generated
            ob_clean();
            
            // Suppress warnings for TCPDF library
            @include 'include/receipt.php';
            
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

    function credit_debit() {
        $this->data['title'] = lang('saving_account_credit_debit');
        $this->data['paymenthod'] = $this->finance_model->paymentmenthod();
        if ($this->input->post('amount')) {
            $initial = $this->input->post('amount');
            $_POST['amount'] = str_replace(',', '', $initial);
        }
        $this->form_validation->set_rules('pid', lang('member_pid'), 'required');
        $this->form_validation->set_rules('trans_type', lang('transaction_type'), 'required');
        $this->form_validation->set_rules('amount', lang('amount'), 'required|numeric');
        $this->form_validation->set_rules('paymenthod', lang('paymentmethod'), 'required');
        $this->form_validation->set_rules('comment', lang('comment'), '');
        $this->form_validation->set_rules('customer_name', lang('customer_name'), 'required');
        $this->form_validation->set_rules('posting_date', lang('mortuary_transaction_date'), 'required|valid_date');

        $check_number_received = '';
        if ($this->input->post('paymenthod')) {
            $is_cheque = $this->input->post('paymenthod');
            if ($is_cheque == 'CHEQUE') {
                $this->form_validation->set_rules('cheque', lang('cheque_no'), 'required');
                $check_number_received = trim($this->input->post('cheque'));
            }
        }
        if ($this->form_validation->run() == TRUE) {

            $account_initial = explode('-', trim($this->input->post('pid')));

            $account_number = $account_initial[0];
            $trans_type = $this->input->post('trans_type');

            $comment = trim($this->input->post('comment'));
            $paymethod = trim($this->input->post('paymenthod'));
            $amount = trim($this->input->post('amount'));
            $customer_name = trim($this->input->post('customer_name'));
            $posting_date = date("Y-m-d",strtotime($this->input->post('posting_date')));
            $refno = trim($this->input->post('refno'));

            $continue = true;
            if ($trans_type == 'DR') {
                $account_balance = $this->finance_model->saving_account_balance($account_number);
                if ($account_balance) {
                    $remaining = $account_balance->balance - $amount;
                    if ($remaining < 0) {
                        $continue = FALSE;
                    }
                } else {
                    $continue = FALSE;
                }
            }

            if ($continue) {
                //now finalize
                $receipt = $this->finance_model->add_saving_transaction($trans_type, $account_number, $amount, $paymethod, $comment, $check_number_received, $customer_name, $pid = null, $posting_date, $refno);
                if ($receipt) {
                    $this->session->set_flashdata('next_customer', site_url(current_lang() . '/saving/credit_debit'));
                    $this->session->set_flashdata('next_customer_label', lang('next_deposit_withdrawal'));
                    redirect(current_lang() . '/saving/receipt_view/' . $receipt, 'refresh');
                } else {
                    $this->data['warning'] = lang('transaction_fail');
                }
            } else {
                //insufficient balance
                $this->data['warning'] = lang('insufficient_balance');
            }
        }
        $this->data['content'] = 'saving/credit_debit';
        $this->load->view('template', $this->data);
    }

    function transaction_reset() {
        $this->session->unset_userdata('TRANS_SEARCH_KEY');
        $this->session->unset_userdata('TRANS_SEARCH_FROM');
        $this->session->unset_userdata('TRANS_SEARCH_UPTO');
        $this->session->unset_userdata('TRANS_SEARCH_TRANS_TYPE');
        $this->session->unset_userdata('TRANS_SEARCH_ACCOUNT_TYPE_FILTER');
        redirect(current_lang() . '/saving/transaction_search');
    }

    function transaction_search() {
        $this->load->library('pagination');
        $this->data['title'] = lang('saving_transaction_search');

        if (isset($_GET['row_per_pg'])) {
            $this->session->set_userdata('PER_PAGE', $_GET['row_per_pg']);
        } else if (!$this->session->userdata('PER_PAGE')) {
            $this->session->set_userdata('PER_PAGE', 30);
        }

        $config["per_page"] = $this->session->userdata('PER_PAGE');

        $key = null;
        $from = null;
        $to = null;
        $trans_type = 'ALL';
        $account_type_filter = null;
        
        // Empty Account # / Name means "ignore this filter" and keep date/type filters.
        // On POST, blank must clear any prior session key (do not fall back to session).
        if (isset($_POST['key'])) {
            $key = trim((string) $_POST['key']);
            if ($key !== '') {
                if (strpos($key, ' - ') !== FALSE) {
                    $expl = explode(' - ', $key, 2);
                    $key = $expl[0];
                }
                $this->session->set_userdata('TRANS_SEARCH_KEY', $key);
            } else {
                $key = null;
                $this->session->unset_userdata('TRANS_SEARCH_KEY');
            }
        } else if (isset($_GET['key']) && $_GET['key'] != '') {
            $key = $_GET['key'];
            $this->session->set_userdata('TRANS_SEARCH_KEY', $key);
        } else if ($this->session->userdata('TRANS_SEARCH_KEY')) {
            $key = $this->session->userdata('TRANS_SEARCH_KEY');
        } else {
            $key = null;
            $this->session->unset_userdata('TRANS_SEARCH_KEY');
        }

        if (isset($_POST['from']) && $_POST['from'] != '') {
            $from = format_date($_POST['from']);
            $this->session->set_userdata('TRANS_SEARCH_FROM', $from);
        } else if (isset($_GET['from'])) {
            $from = format_date($_GET['from']);
            $this->session->set_userdata('TRANS_SEARCH_FROM', $from);
        } else if ($this->session->userdata('TRANS_SEARCH_FROM')) {
            $from = $this->session->userdata('TRANS_SEARCH_FROM');
        } else {
            $from = date('Y-m-d');
            $this->session->set_userdata('TRANS_SEARCH_FROM', $from);
        }

        if (isset($_POST['upto']) && $_POST['upto'] != '') {
            $upto = format_date($_POST['upto']);
            $this->session->set_userdata('TRANS_SEARCH_UPTO', $upto);
        } else if (isset($_GET['upto'])) {
            $upto = format_date($_GET['upto']);
            $this->session->set_userdata('TRANS_SEARCH_UPTO', $upto);
        } else if ($this->session->userdata('TRANS_SEARCH_UPTO')) {
            $upto = $this->session->userdata('TRANS_SEARCH_UPTO');
        } else {
            $upto = date('Y-m-d');
            $this->session->set_userdata('TRANS_SEARCH_UPTO', $upto);
        }

        if (isset($_POST['trans_type']) && $_POST['trans_type'] != '') {
            $trans_type = strtoupper(trim($_POST['trans_type']));
            $this->session->set_userdata('TRANS_SEARCH_TRANS_TYPE', $trans_type);
        } else if (isset($_GET['trans_type']) && $_GET['trans_type'] != '') {
            $trans_type = strtoupper(trim($_GET['trans_type']));
            $this->session->set_userdata('TRANS_SEARCH_TRANS_TYPE', $trans_type);
        } else if ($this->session->userdata('TRANS_SEARCH_TRANS_TYPE')) {
            $trans_type = strtoupper(trim($this->session->userdata('TRANS_SEARCH_TRANS_TYPE')));
        }

        $allowed_trans_types = array('ALL', 'DEPOSIT', 'WITHDRAWAL', 'INTEREST');
        if (!in_array($trans_type, $allowed_trans_types)) {
            $trans_type = 'ALL';
        }

        // Account Type Filter
        if (isset($_POST['account_type_filter']) && $_POST['account_type_filter'] != '') {
            $account_type_filter = $_POST['account_type_filter'];
            $this->session->set_userdata('TRANS_SEARCH_ACCOUNT_TYPE_FILTER', $account_type_filter);
        } else if (isset($_GET['account_type_filter']) && $_GET['account_type_filter'] != '') {
            $account_type_filter = $_GET['account_type_filter'];
            $this->session->set_userdata('TRANS_SEARCH_ACCOUNT_TYPE_FILTER', $account_type_filter);
        } else if ($this->session->userdata('TRANS_SEARCH_ACCOUNT_TYPE_FILTER')) {
            $account_type_filter = $this->session->userdata('TRANS_SEARCH_ACCOUNT_TYPE_FILTER');
        }

        if ($trans_type === 'INTEREST' && $from === date('Y-m-d') && $upto === date('Y-m-d')) {
            $from = '2000-01-01';
            $upto = date('Y-m-d');
            $this->session->set_userdata('TRANS_SEARCH_FROM', $from);
            $this->session->set_userdata('TRANS_SEARCH_UPTO', $upto);
        }


        $suffix_array = array();

        if (!is_null($key) && $key !== '') {
            $suffix_array['key'] = $key;
        }

        if (!is_null($from)) {
            $suffix_array['from'] = $from;
        }

        if (!is_null($upto)) {
            $suffix_array['upto'] = $upto;
        }
        if (!is_null($trans_type) && $trans_type !== '') {
            $suffix_array['trans_type'] = $trans_type;
        }
        if (!is_null($account_type_filter) && $account_type_filter != '' && $account_type_filter != 'all') {
            $suffix_array['account_type_filter'] = $account_type_filter;
        }
        
        $this->data['jxy'] = $suffix_array;
        $this->data['selected_trans_type'] = $trans_type;
        $this->data['account_type_filter'] = $account_type_filter;

        if (count($suffix_array) > 0) {
            $query_string = http_build_query($suffix_array, '', '&');
            $config['suffix'] = '?' . $query_string;
            $config['first_url'] = site_url(current_lang() . '/saving/transaction_search') . '?' . $query_string;
        }

        $config["base_url"] = site_url(current_lang() . '/saving/transaction_search/');
        $config["total_rows"] = $this->finance_model->count_transaction($key, $from, $upto, $trans_type, $account_type_filter);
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

        $transactions = array();
        try {
            $result = $this->finance_model->search_transaction($key, $from, $upto, $config["per_page"], $page, $trans_type, $account_type_filter);
            $transactions = is_array($result) ? $result : array();

            // Add voided status and void entry information to each transaction
            foreach ($transactions as $trans) {
                $receipt = isset($trans->receipt) ? $trans->receipt : null;
                $trans->is_voided = (!empty($receipt)) ? $this->finance_model->is_savings_transaction_voided($receipt) : false;
                $trans->is_void_entry = $this->finance_model->is_void_entry($trans);
                $trans->voided_receipt = $this->finance_model->get_voided_receipt($trans);
                $trans->is_gl_posted = (!empty($receipt)) ? $this->finance_model->is_savings_receipt_posted_to_gl($receipt) : false;
                $trans->transaction_source = $this->finance_model->savings_transaction_source($trans);
                $trans->void_original_method = '';
                $trans->original_trans_date = '';
                $system_comment = isset($trans->system_comment) ? (string) $trans->system_comment : '';
                if ($trans->is_void_entry && $system_comment !== '') {
                    if (preg_match('/ORIG_METHOD:([^|]+)/', $system_comment, $matches)) {
                        $trans->void_original_method = trim($matches[1]);
                    }
                }
                if ($trans->is_void_entry && !empty($trans->voided_receipt)) {
                    $orig = $this->finance_model->get_transaction($trans->voided_receipt);
                    if ($orig && !empty($orig->trans_date)) {
                        $trans->original_trans_date = date('Y-m-d', strtotime($orig->trans_date));
                    }
                }
            }
        } catch (Throwable $e) {
            log_message('error', 'Savings transaction_search failed: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            $this->session->set_flashdata('warning', 'Transaction search encountered an error. Please try again or contact administrator.');
            $transactions = array();
        }

        $this->data['transactionlist'] = $transactions;

        // Meaningful Comment column: batch-enrich legacy "Loan Disbursement LNxxx" comments.
        $this->load->helper('sl_comment');
        $this->data['sl_comment_map'] = sl_comment_legacy_map($transactions);

        $this->data['content'] = 'saving/transaction_history';
        try {
            $this->load->view('template', $this->data);
        } catch (Throwable $e) {
            log_message('error', 'Savings transaction_search view render failed: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            show_error('Unable to load savings transaction page at the moment.', 500);
        }
    }

    /**
     * Void a savings transaction
     * This creates a reversing entry for the transaction
     */
    function void_transaction($receipt = null) {
        if (!$this->ion_auth->logged_in()) {
            redirect('auth/login', 'refresh');
        }

        // Check permission
        if (!has_role(3, 'void_transaction')) {
            $this->session->set_flashdata('warning', lang('access_denied'));
            redirect(current_lang() . '/saving/transaction_search', 'refresh');
            return;
        }

        if (!$receipt) {
            $this->session->set_flashdata('warning', lang('invalid_receipt'));
            redirect(current_lang() . '/saving/transaction_search', 'refresh');
            return;
        }

        // Check if transaction exists
        $trans = $this->finance_model->get_transaction($receipt);
        if (!$trans) {
            $this->session->set_flashdata('warning', lang('transaction_not_found'));
            redirect(current_lang() . '/saving/transaction_search', 'refresh');
            return;
        }

        // Check if already voided
        if ($this->finance_model->is_savings_transaction_voided($receipt)) {
            $this->session->set_flashdata('warning', lang('saving_void_already_done'));
            redirect(current_lang() . '/saving/transaction_search', 'refresh');
            return;
        }

        // Process void (void_date defaults to today in the model when empty)
        $reason = $this->input->post('void_reason') ? $this->input->post('void_reason') : 'Transaction voided by user';
        $void_date = $this->input->post('void_date');
        if ($void_date === FALSE || $void_date === null || trim((string) $void_date) === '') {
            $void_date = $this->input->get('void_date');
        }
        $result = $this->finance_model->void_savings_deposit_withdrawal_transaction($receipt, $reason, $void_date);

        if ($result['success']) {
            $this->session->set_flashdata('message', isset($result['message']) ? $result['message'] : lang('saving_void_success'));
        } else {
            $this->session->set_flashdata('warning', isset($result['message']) ? $result['message'] : lang('transaction_fail'));
        }

        redirect(current_lang() . '/saving/transaction_search', 'refresh');
    }

    /**
     * Correct the date on an existing savings void reversing entry (and its GL dates).
     */
    function edit_void_date($receipt = null) {
        if (!$this->ion_auth->logged_in()) {
            redirect('auth/login', 'refresh');
        }

        if (!has_role(3, 'void_transaction')) {
            $this->session->set_flashdata('warning', lang('access_denied'));
            redirect(current_lang() . '/saving/transaction_search', 'refresh');
            return;
        }

        if (!$receipt) {
            $this->session->set_flashdata('warning', lang('invalid_receipt'));
            redirect(current_lang() . '/saving/transaction_search', 'refresh');
            return;
        }

        $void_date = $this->input->post('void_date');
        if ($void_date === FALSE || $void_date === null || trim((string) $void_date) === '') {
            $void_date = $this->input->get('void_date');
        }

        $result = $this->finance_model->update_savings_void_entry_date($receipt, $void_date);

        if (!empty($result['success'])) {
            $this->session->set_flashdata('message', isset($result['message']) ? $result['message'] : lang('saving_void_date_updated'));
        } else {
            $this->session->set_flashdata('warning', isset($result['message']) ? $result['message'] : lang('transaction_fail'));
        }

        redirect(current_lang() . '/saving/transaction_search', 'refresh');
    }

    /**
     * Manually post a single savings transaction receipt to GL.
     */
    function post_receipt_to_gl($receipt = null) {
        if (!$this->ion_auth->logged_in()) {
            redirect('auth/login', 'refresh');
        }

        if (!has_role(3, 'saving_account_list')) {
            $this->session->set_flashdata('warning', lang('access_denied'));
            redirect(current_lang() . '/saving/transaction_search', 'refresh');
            return;
        }

        if (!$receipt) {
            $this->session->set_flashdata('warning', lang('invalid_receipt'));
            redirect(current_lang() . '/saving/transaction_search', 'refresh');
            return;
        }

        $result = $this->finance_model->post_savings_receipt_to_gl($receipt);

        if (isset($result['success']) && $result['success']) {
            $this->session->set_flashdata('message', isset($result['message']) ? $result['message'] : 'Transaction posted to GL successfully');
        } else {
            $this->session->set_flashdata('warning', isset($result['message']) ? $result['message'] : 'Failed to post transaction to GL');
        }

        redirect(current_lang() . '/saving/transaction_search', 'refresh');
    }

    
    function autosuggest($id) {
        $pin = current_user()->PIN;
        $q = strtolower($_GET["q"]);
        if (!$q)
            return;
        

        $auto = $this->db->query("SELECT PID,firstname, middlename, lastname,member_id FROM members WHERE PIN='$pin' AND ( PID LIKE '$q%' OR  member_id LIKE '$q%' OR firstname LIKE '$q%' OR lastname LIKE '$q%')")->result();
        //$auto = $this->db->query("SELECT PIDFROM members WHERE  PID LIKE '$q%' or member_id LIKE '$q%' AND PIN='$PIN'")->result();

        foreach ($auto as $key => $value) {
            if ($id == 'pid') {
                echo $value->PID . ' - ' . $value->firstname . ' ' . $value->middlename . ' ' . $value->lastname . "\n";
            } else if ($id == 'mid') {
                echo $value->member_id . ' - ' . $value->firstname . ' ' . $value->middlename . ' ' . $value->lastname . "\n";
            }
        }
    }

    function autosuggest_account($id) {
        $pin = current_user()->PIN;
        $q = strtolower($_GET["q"]);
        if (!$q)
            return;

        $auto = $this->db->query("SELECT a.account,a.old_members_acct,b.firstname, b.middlename, b.lastname, sat.name as account_type_name, sat.description as account_type_desc, sat.account_setup FROM members_account as a INNER JOIN members as b ON a.RFID=b.PID LEFT JOIN saving_account_type as sat ON a.account_cat = sat.account AND sat.PIN = a.PIN WHERE b.PIN='$pin' AND ( a.account LIKE '$q%'  OR b.firstname LIKE '$q%' OR b.lastname LIKE '$q%') ")->result();


        foreach ($auto as $key => $value) {
            $account_type = $this->detect_member_account_type($value->account_type_name, $value->account_type_desc, $value->account_setup);
            $type_label = '';
            if ($account_type === 'special') {
                $type_label = ' (Special)';
            } else if ($account_type === 'mso') {
                $type_label = ' (MSO)';
            }
            
            echo $value->account . ' - [' . $value->old_members_acct . '] ' . $value->firstname . ' ' . $value->middlename . ' ' . $value->lastname . $type_label . "\n";
        }
    }

    function autosuggest_account_list() {
        header('Content-Type: application/json; charset=UTF-8');
        $q = isset($_GET['q']) ? trim($_GET['q']) : '';
        if ($q === '') {
            echo json_encode(array());
            return;
        }

        $pin = current_user()->PIN;
        $like = $this->db->escape_like_str($q);
        // Match listing joins: PIN on both sides + members tablename only.
        // Deduplicate in PHP — saving_account_type can multiply rows when account codes collide.
        $this->db->select('ma.account, ma.old_members_acct, m.firstname, m.middlename, m.lastname, m.member_id, sat.name as account_type_name, sat.description as account_type_desc, sat.account_setup');
        $this->db->from('members_account ma');
        $this->db->join('members m', 'ma.RFID = m.PID AND m.PIN = ma.PIN', 'inner');
        $this->db->join('saving_account_type sat', 'ma.account_cat = sat.account AND sat.PIN = ma.PIN', 'left');
        $this->db->where('ma.PIN', $pin);
        $this->db->where('ma.tablename', 'members');
        $this->db->where("(ma.account LIKE '" . $like . "%' OR ma.old_members_acct LIKE '" . $like . "%' OR m.firstname LIKE '" . $like . "%' OR m.lastname LIKE '" . $like . "%' OR m.member_id LIKE '" . $like . "%')", NULL, FALSE);
        $this->db->order_by('m.lastname', 'ASC');
        $this->db->order_by('m.firstname', 'ASC');
        $this->db->order_by('ma.account', 'ASC');
        $this->db->limit(40);
        $rows = $this->db->get()->result();

        $out = array();
        $seen = array();
        foreach ($rows as $row) {
            $display_account = $row->old_members_acct ? $row->old_members_acct : $row->account;
            // One suggestion per visible account # (join fan-out was showing duplicates).
            $dedupe_key = strtolower(trim((string) $display_account));
            if ($dedupe_key === '' || isset($seen[$dedupe_key])) {
                continue;
            }
            $seen[$dedupe_key] = true;

            $type = $this->detect_member_account_type($row->account_type_name, $row->account_type_desc, $row->account_setup);
            $name = trim(preg_replace('/\s+/', ' ', $row->firstname . ' ' . $row->middlename . ' ' . $row->lastname));
            $type_label = '';
            if ($type === 'special') {
                $type_label = 'Special';
            } else if ($type === 'mso') {
                $type_label = 'MSO';
            }
            $out[] = array(
                'account' => $row->account,
                'old_account' => $row->old_members_acct,
                'member_id' => $row->member_id,
                'name' => $name,
                'type' => $type,
                'type_label' => $type_label,
                'display_account' => $display_account,
            );
            if (count($out) >= 15) {
                break;
            }
        }
        echo json_encode($out);
    }

    function autosuggest_account_all() {
        $pin = current_user()->PIN;
        $q = strtolower($_GET["q"]);
        if (!$q)
            return;

        $auto = $this->db->query("SELECT a.account,b.firstname, b.middlename, b.lastname FROM members_account as a INNER JOIN members as b ON a.RFID=b.PID   WHERE b.PIN='$pin' AND ( a.account LIKE '$q%'  OR b.firstname LIKE '$q%' OR b.lastname LIKE '$q%')")->result();
        $auto1 = $this->db->query("SELECT a.account,b.name FROM members_account as a INNER JOIN members_grouplist as b ON a.RFID=b.GID   WHERE a.PIN='$pin' AND ( a.account LIKE '$q%'  OR b.name LIKE '$q%' ) ")->result();


        foreach ($auto as $key => $value) {

            echo $value->account . ' - ' . $value->firstname . ' ' . $value->middlename . ' ' . $value->lastname . "\n";
        }
        foreach ($auto1 as $key => $value) {

            echo $value->account . ' - ' . $value->name . "\n";
        }
    }
    function autosuggest_member_id_all() {
        $pin = current_user()->PIN;
        $q = strtolower($_GET["q"]);
        if (!$q)
            return;

        $auto = $this->db->query("SELECT * FROM members WHERE PIN='$pin' AND  (PID LIKE '$q%'  OR firstname LIKE '$q%' OR lastname LIKE '$q%' OR member_id LIKE '$q%')")->result();
      

        foreach ($auto as $key => $value) {

            echo $value->PID . ' - '.$value->member_id.'  ==> ' . $value->firstname . ' ' . $value->middlename . ' ' . $value->lastname . "\n";
        }
      
    }
    
    
    

    function search_account() {
        // Set JSON header to ensure proper content type
        header('Content-Type: application/json');
        
        $value = $this->input->post('value');
        $column = $this->input->post('column');
        
        // Initialize status array
        $status = array();
        
        // Validate input
        if (empty($value) || empty($column)) {
            $status['success'] = 'N';
            $status['error'] = lang('invalid_account');
            echo json_encode($status);
            return;
        }
        
        // Handle autocomplete format: "2005-00173 - BRENDALOU SALES" or just "2005-00173"
        // Also handles formats like "Account#1 - NAME" or "18 - NAME"
        if (strpos($value, ' - ') !== false) {
            // Split on " - " (space-dash-space) to separate account number from name
            $explode = explode(' - ', $value);
            $value = trim($explode[0]);
        } else {
            // If no " - " separator, try splitting on dash (for formats like "18-NAME")
            // But preserve account numbers that contain dashes (like "2005-00173")
            $explode = explode('-', $value, 2); // Limit to 2 parts to preserve multi-dash account numbers
            $value = trim($explode[0]);
        }
        
        // Ensure we have a valid account number after extraction
        if (empty($value)) {
            $status['success'] = 'N';
            $status['error'] = lang('invalid_account');
            echo json_encode($status);
            return;
        }
        
        $account_pin = null;
        $error = '';
        if ($column == 'PID') {
            // Use the extracted value as the account number
            // Trim and ensure it's treated as a string to match database storage
            $account_pin = trim((string)$value);
            $error = lang('invalid_account');
        }
        
        // Ensure we have an account number to search for
        if (empty($account_pin)) {
            $status['success'] = 'N';
            $status['error'] = lang('invalid_account');
            echo json_encode($status);
            return;
        }
        
        // Query account info - try to match autocomplete query behavior
        // The autocomplete filters by member PIN, so we'll do the same
        $pin = current_user()->PIN;
        $this->db->select('ma.*');
        $this->db->from('members_account ma');
        $this->db->join('members m', 'ma.RFID = m.PID', 'inner');
        $this->db->where('ma.account', $account_pin);
        $this->db->where('m.PIN', $pin);
        $account_info = $this->db->get()->row();
        
        // If still not found with member PIN join, try the original method as fallback
        if (empty($account_info)) {
            $account_info = $this->finance_model->saving_account_balance($account_pin);
        }
        
        // Check if account_info is valid (returns object or null)
        if (!empty($account_info) && is_object($account_info)) {
            $status['accountinfo'] = $account_info;
            $member = $this->member_model->member_basic_info(null, $account_info->RFID, $account_info->member_id)->row();

            if (!empty($member) && isset($member->PID)) {
                $contact = $this->member_model->member_contact($member->PID);
                $account_type_data = $this->member_account_type_totals($member->PID, $account_info->account);
                $status['success'] = 'Y';
                $status['data'] = $member;
                $status['contact'] = $contact;
                $status['account_totals'] = $account_type_data['totals'];
                $status['selected_account_type'] = $account_type_data['selected_type'];
                echo json_encode($status);
            } else {
                $status['success'] = 'N';
                $status['error'] = $error;
                echo json_encode($status);
            }
        } else {
            $status['success'] = 'N';
            $status['error'] = $error;
            echo json_encode($status);
        }
    }

    private function detect_member_account_type($account_type_name = '', $account_type_desc = '', $account_setup = '') {
        $name = strtolower(trim((string) $account_type_name));
        $desc = strtolower(trim((string) $account_type_desc));
        $setup = trim((string) $account_setup);

        if (strpos($name, 'mso') !== false || strpos($desc, 'mso') !== false || strpos($setup, '40') === 0) {
            return 'mso';
        }

        if (strpos($name, 'special') !== false || strpos($desc, 'special') !== false || strpos($setup, '10') === 0) {
            return 'special';
        }

        return '';
    }

    private function member_account_type_totals($member_pid, $selected_account = null) {
        $pin = current_user()->PIN;
        $totals = array(
            'special' => 0,
            'mso' => 0,
        );
        $selected_type = '';

        $this->db->select('ma.account, ma.balance, sat.name as account_type_name, sat.description as account_type_desc, sat.account_setup');
        $this->db->from('members_account ma');
        $this->db->join('saving_account_type sat', 'ma.account_cat = sat.account AND sat.PIN = ma.PIN', 'left');
        $this->db->where('ma.PIN', $pin);
        $this->db->where('ma.RFID', $member_pid);
        $member_accounts = $this->db->get()->result();

        foreach ($member_accounts as $member_account) {
            $account_type_key = $this->detect_member_account_type($member_account->account_type_name, $member_account->account_type_desc, $member_account->account_setup);
            if ($account_type_key === '') {
                continue;
            }

            $totals[$account_type_key] += floatval($member_account->balance);
            if (!empty($selected_account) && (string) $member_account->account === (string) $selected_account) {
                $selected_type = $account_type_key;
            }
        }

        if ($selected_type === '') {
            if ($totals['special'] > 0) {
                $selected_type = 'special';
            } else if ($totals['mso'] > 0) {
                $selected_type = 'mso';
            }
        }

        return array(
            'totals' => $totals,
            'selected_type' => $selected_type,
        );
    }

    function search_member() {

        $value = trim($this->input->post('value'));
        $column = trim($this->input->post('column'));
        
        // Validate input. PID 0 is a real member, so compare against '' rather than using
        // empty(), which would treat "0" as missing.
        if ($value === '' || $column === '') {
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
            // Try to extract ID by splitting on first dash, but preserve member IDs with dashes
            // For member IDs like "2005-00173", we need to be smarter
            // Check if it looks like a member ID format (contains dash and has numbers)
            if (preg_match('/^[\d\-]+/', $value, $matches)) {
                // If it starts with digits and dashes, use the matched portion
                $value = trim($matches[0]);
            } else {
                // Fallback: split on first dash (old behavior for backward compatibility)
                $explode = explode('-', $value);
                $value = trim($explode[0]);
            }
        }
        
        if ($value === '') {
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
        if (($column == 'PID' && $pid === '') || ($column == 'MID' && $member_id === '')) {
            $status = array();
            $status['success'] = 'N';
            $status['error'] = $error;
            echo json_encode($status);
            return;
        }
        
        // Query member with proper null handling
        $member_query = $this->member_model->member_basic_info(null, $pid, $member_id);
        $member = $member_query->row();

        $status = array();
        // Check if member exists and has valid PID
        // Use num_rows() to check if query returned results, then check object properties
        if ($member_query->num_rows() > 0 && $member && isset($member->PID) && $member->PID !== ''){
            $contact = $this->member_model->member_contact($member->PID);
            $status['success'] = 'Y';
            $status['data'] = $member;
            $status['contact'] = $contact;
            echo json_encode($status);
        }else{
            $status['success'] = 'N';
            $status['error'] = $error;
            echo json_encode($status);
        }
    }

    function member_saving_accounts() {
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
            echo json_encode(array('success' => 'N', 'accounts' => array()));
            return;
        }

        $rows = $this->finance_model->list_member_saving_accounts($pid);
        $accounts = array();
        foreach ($rows as $row) {
            $status_value = isset($row->status) ? $row->status : '1';
            $is_active = ($status_value == '1' || $status_value === 1 || $status_value === null || $status_value === '');
            $accounts[] = array(
                'account' => $row->account,
                'old_account' => $row->old_members_acct,
                'type' => $row->account_type_name ? $row->account_type_name : '',
                'balance' => number_format((float) $row->balance, 2, '.', ','),
                'virtual_balance' => number_format((float) $row->virtual_balance, 2, '.', ','),
                'status' => $is_active ? lang('account_status_active') : lang('account_status_inactive'),
                'active' => $is_active ? 1 : 0,
            );
        }

        echo json_encode(array('success' => 'Y', 'accounts' => $accounts));
    }
    
    function search_member_share() {
        $this->load->model('share_model');
        $this->load->model('setting_model');
        $share_setting = $this->setting_model->share_setting_info();
        $value = trim($this->input->post('value'));
        $column = trim($this->input->post('column'));
        
        // Handle autocomplete format: "2005-00173 - BRENDALOU SALES" or just "2005-00173"
        if (strpos($value, ' - ') !== false) {
            $explode = explode(' - ', $value);
            $value = trim($explode[0]);
        } else if (preg_match('/^[\d\-]+/', $value, $matches)) {
            $value = trim($matches[0]);
        } else {
            $explode = explode('-', $value);
            $value = trim($explode[0]);
        }
        
        $pid = null;
        $member_id = null;
        $error = '';
        if ($column == 'PID') {
            $pid = $value;
            $error = lang('invalid_PID');
        } else if ($column == 'MID') {
            $member_id = $value;
            $error = lang('invalid_member_id');
        }
        $member = $this->member_model->member_basic_info(null, $pid, $member_id)->row();

        $status = array();
        $share_array = array('amount' => 0, 'share' => 0, 'max_share' => $share_setting->max_share, 'min_share' => $share_setting->min_share);

        if (!empty($member) && isset($member->PID)) {
            $current_share = $this->share_model->share_member_info($member->PID, $member->member_id);
            if ($current_share) {
                $share_array['share'] = $current_share->totalshare;
                $share_array['amount'] = ($current_share->amount + $current_share->remainbalance);
            }
            $contact = $this->member_model->member_contact($member->PID);
            $status['success'] = 'Y';
            $status['data'] = $member;
            $status['contact'] = $contact;
            $status['share'] = $share_array;
            echo json_encode($status);
        } else {
            $status['success'] = 'N';
            $status['error'] = $error;
            echo json_encode($status);
        }
    }
    
    function search_member_contribution() {
        $this->load->model('setting_model');
        $this->load->model('contribution_model');
        $share_setting = $this->setting_model->share_setting_info();
        $value = trim($this->input->post('value'));
        $column = trim($this->input->post('column'));
        
        // Handle autocomplete format: "2005-00173 - BRENDALOU SALES" or just "2005-00173"
        if (strpos($value, ' - ') !== false) {
            $explode = explode(' - ', $value);
            $value = trim($explode[0]);
        } else if (preg_match('/^[\d\-]+/', $value, $matches)) {
            $value = trim($matches[0]);
        } else {
            $explode = explode('-', $value);
            $value = trim($explode[0]);
        }
        
        $pid = null;
        $member_id = null;
        $error = '';
        if ($column == 'PID') {
            $pid = $value;
            $error = lang('invalid_PID');
        } else if ($column == 'MID') {
            $member_id = $value;
            $error = lang('invalid_member_id');
        }

        $member = $this->member_model->member_basic_info(null, $pid, $member_id)->row();


        $status = array();
        

        if (!empty($member) && isset($member->PID)) {
            $balance = 0;
            $current_share = $this->contribution_model->contribution_balance($member->PID, $member->member_id);
            if ($current_share) {
                $balance = $current_share->balance;
            }
            
            $contact = $this->member_model->member_contact($member->PID);
            $status['success'] = 'Y';
            $status['data'] = $member;
            $status['contact'] = $contact;
            $status['balance'] = $balance;
            echo json_encode($status);
        } else {
            $status['success'] = 'N';
            $status['error'] = $error;
            echo json_encode($status);
        }
    }
    
    function search_member_mortuary() {
        $this->load->model('setting_model');
        $this->load->model('contribution_model');
        $this->load->model('mortuary_model');
        $share_setting = $this->setting_model->share_setting_info();
        $value = trim($this->input->post('value'));
        $column = trim($this->input->post('column'));
        
        // Handle autocomplete format: "2005-00173 - BRENDALOU SALES" or just "2005-00173"
        if (strpos($value, ' - ') !== false) {
            $explode = explode(' - ', $value);
            $value = trim($explode[0]);
        } else if (preg_match('/^[\d\-]+/', $value, $matches)) {
            $value = trim($matches[0]);
        } else {
            $explode = explode('-', $value);
            $value = trim($explode[0]);
        }
        
        $pid = null;
        $member_id = null;
        $error = '';
        if ($column == 'PID') {
            $pid = $value;
            $error = lang('invalid_PID');
        } else if ($column == 'MID') {
            $member_id = $value;
            $error = lang('invalid_member_id');
        }
        
        $member = $this->member_model->member_basic_info(null, $pid, $member_id,1)->row();
        
        
        $status = array();
        
        
        if (!empty($member) && isset($member->PID)) {
            $balance = 0;
            $current_share = $this->contribution_model->contribution_balance($member->PID, $member->member_id);
            if ($current_share) {
                $balance = $current_share->balance;
            }
            
            $contact = $this->member_model->member_contact($member->PID);
            $status['success'] = 'Y';
            $status['data'] = $member;
            $status['contact'] = $contact;
            $status['balance'] = $balance;
            echo json_encode($status);
        } else {
            $status['success'] = 'N';
            $status['error'] = $error;
            echo json_encode($status);
        }
    }

    /**
     * Savings Beginning Balance List
     * Only accessible by admin users
     */
    function savings_beginning_balance_list() {
        $this->load->library('pagination');
        $this->data['title'] = lang('savings_beginning_balance_list');
        
        if (!$this->ion_auth->logged_in()) {
            redirect('auth/login', 'refresh');
        }
        
        // Check if user is admin - only admin can access this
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
        
        $config["per_page"] = $this->session->userdata('PER_PAGE');
        
        $key = null;
        if (isset($_POST['key']) && $_POST['key'] != '') {
            $explode = explode('-', $_POST['key']);
            $key = trim($explode[0]);
        } else if (isset($_GET['key']) && $_GET['key'] != '') {
            $key = trim($_GET['key']);
        }
        
        $account_type_filter = null;
        if (isset($_POST['account_type_filter']) && $_POST['account_type_filter'] != '') {
            $account_type_filter = $_POST['account_type_filter'];
        } else if (isset($_GET['account_type_filter']) && $_GET['account_type_filter'] != '') {
            $account_type_filter = $_GET['account_type_filter'];
        }
        
        $status_filter = '1'; // Default to Active
        if (isset($_POST['status_filter']) && $_POST['status_filter'] != '') {
            $status_filter = $_POST['status_filter'];
        } else if (isset($_GET['status_filter']) && $_GET['status_filter'] != '') {
            $status_filter = $_GET['status_filter'];
        }
        
        $suffix_array = array();
        if (!is_null($key) && $key != '') {
            $suffix_array['key'] = $key;
        }
        if (!is_null($account_type_filter) && $account_type_filter != '') {
            $suffix_array['account_type_filter'] = $account_type_filter;
        }
        if ($status_filter != '') {
            $suffix_array['status_filter'] = $status_filter;
        }
        
        $this->data['jxy'] = $suffix_array;
        $this->data['account_type_filter'] = $account_type_filter;
        $this->data['status_filter'] = $status_filter;
        
        $config["base_url"] = site_url(current_lang() . '/saving/savings_beginning_balance_list');
        // Count accounts with beginning balance transactions
        $config["total_rows"] = $this->finance_model->count_saving_account_with_beginning_balance($key, $account_type_filter, $status_filter);
        $config["per_page"] = $this->session->userdata('PER_PAGE');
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
        
        // Filter for beginning balance transactions only (system_comment contains 'BEGINNING BALANCE')
        $this->data['saving_accounts'] = $this->finance_model->search_saving_account_with_beginning_balance($key, $config["per_page"], $page, $account_type_filter, $status_filter);
        $this->data['total_savings_amount'] = $this->finance_model->get_total_savings_amount($key, $account_type_filter, $status_filter);

        $bb_as_of = $this->input->get_post('bb_as_of');
        if (!$bb_as_of) {
            $bb_as_of = $this->finance_model->savings_bb_default_as_of_date();
        } else {
            $bb_as_of = date('Y-m-d', strtotime($bb_as_of));
        }
        $this->data['bb_as_of'] = $bb_as_of;
        $this->data['bb_coa_summary'] = $this->finance_model->get_savings_bb_coa_summary($bb_as_of);
        
        // Load data for popup form
        $this->data['account_list'] = $this->finance_model->saving_account_list()->result();
        $this->data['paymenthod'] = $this->finance_model->paymentmenthod();
        
        $this->data['content'] = 'saving/savings_beginning_balance_list';
        $this->load->view('template', $this->data);
    }

    /**
     * Tag all savings transactions on the as-of date as BEGINNING BALANCE / ADJUSTMENT.
     * Admin only. Default as-of: 2024-12-31.
     */
    function tag_savings_bb_as_of() {
        if (!$this->ion_auth->logged_in() || !$this->ion_auth->is_admin()) {
            $this->session->set_flashdata('warning', lang('access_denied'));
            redirect('dashboard', 'refresh');
            return;
        }

        $as_of = $this->input->post('bb_as_of');
        if (!$as_of) {
            $as_of = $this->finance_model->savings_bb_default_as_of_date();
        }
        $as_of = date('Y-m-d', strtotime($as_of));
        $result = $this->finance_model->tag_savings_transactions_as_beginning_balance($as_of);

        $msg = sprintf(
            lang('savings_bb_tag_result'),
            $as_of,
            intval($result['total']),
            intval($result['tagged']),
            intval($result['already_bb']),
            intval($result['skipped_void'])
        );
        if (!empty($result['errors'])) {
            $msg .= ' ' . implode('; ', array_slice($result['errors'], 0, 5));
            $this->session->set_flashdata('warning', $msg);
        } else {
            $this->session->set_flashdata('message', $msg);
        }
        redirect(current_lang() . '/saving/savings_beginning_balance_list?bb_as_of=' . urlencode($as_of), 'refresh');
    }

    /**
     * Strip cash/equity offset GL lines from BB receipts on the as-of date (keep liability only).
     * Admin only.
     */
    function strip_savings_bb_gl_offsets() {
        if (!$this->ion_auth->logged_in() || !$this->ion_auth->is_admin()) {
            $this->session->set_flashdata('warning', lang('access_denied'));
            redirect('dashboard', 'refresh');
            return;
        }

        $as_of = $this->input->post('bb_as_of');
        if (!$as_of) {
            $as_of = $this->finance_model->savings_bb_default_as_of_date();
        }
        $as_of = date('Y-m-d', strtotime($as_of));
        $result = $this->finance_model->strip_savings_bb_gl_offset_sides($as_of);

        $msg = sprintf(
            lang('savings_bb_strip_result'),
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
        redirect(current_lang() . '/saving/savings_beginning_balance_list?bb_as_of=' . urlencode($as_of), 'refresh');
    }

    /**
     * Post unposted BEGINNING BALANCE savings txs on the as-of date as liability-only GL.
     * Admin only. Balancing side must come from Finance → Beginning Balances.
     */
    function post_savings_bb_to_gl() {
        if (!$this->ion_auth->logged_in() || !$this->ion_auth->is_admin()) {
            $this->session->set_flashdata('warning', lang('access_denied'));
            redirect('dashboard', 'refresh');
            return;
        }

        $as_of = $this->input->post('bb_as_of');
        if (!$as_of) {
            $as_of = $this->finance_model->savings_bb_default_as_of_date();
        }
        $as_of = date('Y-m-d', strtotime($as_of));
        $result = $this->finance_model->post_unposted_beginning_balances_to_gl($as_of);

        $coa_bits = array();
        if (!empty($result['coa_totals']) && is_array($result['coa_totals'])) {
            foreach ($result['coa_totals'] as $coa => $amt) {
                $coa_bits[] = $coa . '=' . number_format(floatval($amt), 2, '.', ',');
            }
        }
        $msg = sprintf(
            lang('savings_bb_post_result'),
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
        redirect(current_lang() . '/saving/savings_beginning_balance_list?bb_as_of=' . urlencode($as_of), 'refresh');
    }

    /**
     * Create Savings Beginning Balance (Popup)
     * Only accessible by admin users
     */
    function create_savings_beginning_balance() {
        // Check if user is admin - only admin can access this
        if (!$this->ion_auth->is_admin()) {
            // For AJAX requests, return JSON error
            if ($this->input->is_ajax_request()) {
                $this->output->set_content_type('application/json');
                echo json_encode(array('success' => 'N', 'message' => lang('access_denied')));
                return;
            }
            $this->session->set_flashdata('warning', lang('access_denied'));
            redirect('dashboard', 'refresh');
            return;
        }
        
        // Set output content type for JSON response
        $this->output->set_content_type('application/json');
        
        if ($this->input->post('beginning_balance')) {
            $initial = $this->input->post('beginning_balance');
            $_POST['beginning_balance'] = str_replace(',', '', $initial);
        }
        
        $this->form_validation->set_rules('pid', lang('member_pid'), 'required');
        $this->form_validation->set_rules('member_id', lang('member_member_id'), 'required');
        $this->form_validation->set_rules('saving_account', lang('member_saccos_saving_account_type'), 'required');
        $this->form_validation->set_rules('beginning_balance', lang('beginning_balance'), 'required|numeric');
        $this->form_validation->set_rules('comment', lang('comment'), '');
        $this->form_validation->set_rules('posting_date', lang('mortuary_transaction_date'), 'required|valid_date');
        
        // Beginning balances are adjustments, no payment method needed
        $paymethod = 'ADJUSTMENT';
        $check_number_received = '';
        
        if ($this->form_validation->run() == TRUE) {
            $PID_initial = explode('-', trim($this->input->post('pid')));
            $member_id_initial = explode('-', trim($this->input->post('member_id')));
            $PID = $PID_initial[0];
            $member_id = $member_id_initial[0].'-'.$member_id_initial[1];
            $posting_date = date("Y-m-d", strtotime($this->input->post('posting_date')));
            
            $account_type = $this->input->post('saving_account');
            $old_member_id = $this->input->post('old_member_id');
            $account_selected = $this->finance_model->saving_account_list(null, $account_type)->row();
            
            if (!$account_selected) {
                echo json_encode(array('success' => 'N', 'message' => lang('savings_beginning_balance_error')));
                return;
            }
            
            $beginning_balance = trim($this->input->post('beginning_balance'));
            $comment = trim($this->input->post('comment'));
            // Payment method is always 'ADJUSTMENT' for beginning balances (already set above)
            
            if ($account_selected->min_amount <= $beginning_balance) {
                $balance = $beginning_balance - $account_selected->min_amount;
                $virtual_balance = $account_selected->min_amount;
                
                // Use existing account if it exists, otherwise create new account
                $existing_account = $this->finance_model->saving_account_balance_by_member($PID, $member_id, $account_type);
                
                if ($existing_account) {
                    // Account exists - add beginning balance to existing account using credit directly with BEGINNING BALANCE comment
                    $customer_name = $this->finance_model->saving_account_name($existing_account->account);
                    $receipt = $this->finance_model->credit($existing_account->account, $beginning_balance, $paymethod, $comment ? $comment : 'Beginning Balance', $check_number_received, $customer_name, $PID, 'BEGINNING BALANCE', 0, $posting_date);
                    
                    if ($receipt) {
                        $this->session->set_flashdata('message', lang('savings_beginning_balance_success'));
                        echo json_encode(array('success' => 'Y', 'message' => lang('savings_beginning_balance_success'), 'receipt' => $receipt));
                        return;
                    } else {
                        echo json_encode(array('success' => 'N', 'message' => lang('savings_beginning_balance_error')));
                        return;
                    }
                } else {
                    // Create new account with beginning balance
                    $accountdata = $this->finance_model->create_account_with_beginning_balance($PID, $member_id, $account_type, $balance, $virtual_balance, $paymethod, $comment ? $comment : 'Beginning Balance', $check_number_received, $posting_date, $old_member_id);
                    
                    if ($accountdata) {
                        $this->session->set_flashdata('message', lang('savings_beginning_balance_success'));
                        echo json_encode(array('success' => 'Y', 'message' => lang('savings_beginning_balance_success'), 'receipt' => $accountdata));
                        return;
                    } else {
                        echo json_encode(array('success' => 'N', 'message' => lang('savings_beginning_balance_error')));
                        return;
                    }
                }
            } else {
                echo json_encode(array('success' => 'N', 'message' => lang('opening_balance_error') . ' ' . number_format($account_selected->min_amount, 2)));
                return;
            }
        } else {
            // Return validation errors
            $errors = validation_errors();
            echo json_encode(array('success' => 'N', 'message' => $errors));
            return;
        }
    }

    /**
     * Convert existing OPEN ACCOUNT records to BEGINNING BALANCE.
     * Tags the savings_transaction as BEGINNING BALANCE / ADJUSTMENT and removes
     * non-liability GL offset lines (cash/equity). Liability line is kept (Journal 8).
     * Balancing equity/cash belongs in Finance → Beginning Balances.
     *
     * Access: Admin only
     * URL: /saving/convert_open_account_to_beginning_balance
     */
    function convert_open_account_to_beginning_balance() {
        if (!$this->ion_auth->is_admin()) {
            $this->session->set_flashdata('warning', lang('access_denied'));
            redirect('dashboard', 'refresh');
            return;
        }

        $pin = current_user()->PIN;
        $results = array(
            'total_found' => 0,
            'converted' => 0,
            'skipped' => 0,
            'errors' => 0,
            'error_messages' => array(),
            'converted_receipts' => array(),
            'skipped_receipts' => array()
        );

        $this->db->where('PIN', $pin);
        $this->db->where('system_comment', 'OPEN ACCOUNT, NORMAL DEPOSIT');
        $transactions = $this->db->get('savings_transaction')->result();
        $results['total_found'] = count($transactions);

        if ($results['total_found'] == 0) {
            $this->session->set_flashdata('message', 'No OPEN ACCOUNT records found to convert.');
            redirect('saving/savings_beginning_balance_list', 'refresh');
            return;
        }

        foreach ($transactions as $transaction) {
            $this->db->trans_start();
            try {
                $receipt = $transaction->receipt;
                $savings_account = $this->finance_model->saving_account_balance($transaction->account);
                if (!$savings_account) {
                    $results['errors']++;
                    $results['error_messages'][] = "Receipt $receipt: Savings account not found";
                    $this->db->trans_complete();
                    continue;
                }

                $savings_account_type = $this->finance_model->saving_account_list(null, $savings_account->account_cat)->row();
                if (!$savings_account_type || empty($savings_account_type->account_setup)) {
                    $results['errors']++;
                    $results['error_messages'][] = "Receipt $receipt: Savings account type not configured";
                    $this->db->trans_complete();
                    continue;
                }
                $liability_account = trim((string) $savings_account_type->account_setup);

                $this->db->where('refferenceID', $receipt);
                $this->db->where('fromtable', 'savings_transaction');
                $this->db->where('PIN', $pin);
                $gl_entries = $this->db->get('general_ledger')->result();

                foreach ($gl_entries as $entry) {
                    if (trim((string) $entry->account) === $liability_account) {
                        $this->db->where('id', $entry->id);
                        $this->db->update('general_ledger', array(
                            'journalID' => 8,
                            'description' => 'Savings Beginning Balance - '
                                . ($transaction->customer_name ? $transaction->customer_name : 'Member ' . $transaction->member_id)
                                . ' (Account: ' . $transaction->account . ', Receipt: ' . $receipt . ')'
                        ));
                    } else {
                        $this->db->where('id', $entry->id);
                        $this->db->where('PIN', $pin);
                        $this->db->delete('general_ledger');
                    }
                }

                $this->db->where('receipt', $receipt);
                $this->db->where('PIN', $pin);
                $this->db->update('savings_transaction', array(
                    'system_comment' => 'BEGINNING BALANCE',
                    'paymethod' => 'ADJUSTMENT'
                ));

                if ($this->db->trans_status() === FALSE) {
                    $results['errors']++;
                    $results['error_messages'][] = "Receipt $receipt: Transaction failed";
                    $this->db->trans_complete();
                } else {
                    $this->db->trans_complete();
                    $results['converted']++;
                    $results['converted_receipts'][] = $receipt;
                }
            } catch (Exception $e) {
                $results['errors']++;
                $results['error_messages'][] = "Receipt " . (isset($receipt) ? $receipt : 'unknown') . ": " . $e->getMessage();
                $this->db->trans_complete();
            }
        }

        $message = "Conversion completed. Total found: {$results['total_found']}, Converted: {$results['converted']}, Skipped: {$results['skipped']}, Errors: {$results['errors']}";
        if ($results['errors'] > 0 && count($results['error_messages']) > 0) {
            $message .= "<br>Errors: " . implode("<br>", array_slice($results['error_messages'], 0, 10));
        }
        $this->session->set_flashdata('message', $message);
        redirect('saving/savings_beginning_balance_list', 'refresh');
    }

    /**
     * Batch interest posting (monthly/quarterly).
     * Computes interest per the account type's setup (rate, basis, minimum
     * balance), shows a preview, and posts the selected accounts as INT
     * transactions through the existing transaction/GL pipeline.
     */
    function interest_posting() {
        if (!has_role(3, 'Interest_posting')) {
            $this->session->set_flashdata('warning', lang('access_denied'));
            redirect('dashboard', 'refresh');
            return;
        }

        $this->data['title'] = lang('interest_posting');

        $types = $this->finance_model->interest_enabled_account_types();
        $this->data['interest_types'] = $types;

        $action = $this->input->post('action');
        $account_type = trim((string) $this->input->post('account_type'));
        $posting_frequency = strtoupper(trim((string) $this->input->post('posting_frequency')));
        if (!in_array($posting_frequency, array('MONTHLY', 'QUARTERLY'))) {
            $posting_frequency = '';
        }

        // Persist period/filters in session so they survive page reload / navigation
        if ($this->input->post('period_month') !== false || $this->input->post('period_quarter') !== false || $account_type !== '' || $posting_frequency !== '') {
            $session_data = array();
            if ($account_type !== '') {
                $session_data['interest_posting_account_type'] = $account_type;
            }
            if ($posting_frequency !== '') {
                $session_data['interest_posting_frequency'] = $posting_frequency;
            }
            $pm = trim((string) $this->input->post('period_month'));
            if ($pm !== '' && preg_match('/^\d{4}-\d{2}$/', $pm)) {
                $session_data['interest_posting_period_month'] = $pm;
            }
            $pq = trim((string) $this->input->post('period_quarter'));
            if ($pq !== '' && in_array((int) $pq, array(1, 2, 3, 4), true)) {
                $session_data['interest_posting_period_quarter'] = (int) $pq;
            }
            $py = trim((string) $this->input->post('period_year'));
            if ($py !== '' && preg_match('/^\d{4}$/', $py)) {
                $session_data['interest_posting_period_year'] = (int) $py;
            }
            if (!empty($session_data)) {
                $this->session->set_userdata($session_data);
            }
        }

        $this->data['saved_account_type'] = $this->session->userdata('interest_posting_account_type');
        $this->data['saved_posting_frequency'] = $this->session->userdata('interest_posting_frequency');
        $this->data['saved_period_month'] = $this->session->userdata('interest_posting_period_month');
        $this->data['saved_period_quarter'] = $this->session->userdata('interest_posting_period_quarter');
        $this->data['saved_period_year'] = $this->session->userdata('interest_posting_period_year');

        if ($account_type === '' && !empty($this->data['saved_account_type'])) {
            $account_type = $this->data['saved_account_type'];
        }
        if ($posting_frequency === '' && !empty($this->data['saved_posting_frequency'])) {
            $posting_frequency = strtoupper($this->data['saved_posting_frequency']);
            if (!in_array($posting_frequency, array('MONTHLY', 'QUARTERLY'))) {
                $posting_frequency = '';
            }
        }
        $this->data['posting_frequency'] = $posting_frequency;

        if (($action == 'preview' || $action == 'post' || $action == 'export') && $account_type != '') {
            $type = null;
            foreach ($types as $t) {
                if ((string) $t->account === $account_type) {
                    $type = $t;
                    break;
                }
            }

            // Allow posting against a type that only has per-account overrides
            // even if it was not in the "enabled" list for some edge case.
            if (!$type) {
                $type = $this->finance_model->saving_account_list(null, $account_type)->row();
                if ($type && (float) $type->interest_rate <= 0) {
                    $type = null;
                }
            }

            if (!$type) {
                $this->data['warning'] = lang('interest_invalid_account_type');
            } else {
                // Posting frequency is chosen explicitly; fall back to product default for old forms
                if ($posting_frequency === '') {
                    $posting_frequency = strtoupper(trim((string) $type->interest_frequency));
                }
                if (!in_array($posting_frequency, array('MONTHLY', 'QUARTERLY'))) {
                    $this->data['warning'] = lang('interest_invalid_posting_frequency');
                } else {
                    $this->data['posting_frequency'] = $posting_frequency;
                    $period = $this->resolve_interest_period($posting_frequency);
                    if (!$period) {
                        $this->data['warning'] = lang('interest_invalid_period');
                    } else {
                        $computations = $this->finance_model->compute_interest_for_period($type, $period['start'], $period['end'], $posting_frequency);
                        $this->data['selected_type'] = $type;
                        $this->data['period'] = $period;

                        if ($action == 'preview') {
                            $this->data['preview'] = $computations;
                        } else if ($action == 'export') {
                            $this->export_interest_preview_excel($type, $period, $posting_frequency, $computations);
                            return;
                        } else {
                            $selected = $this->input->post('accounts');
                            if (empty($selected) || !is_array($selected)) {
                                $this->data['warning'] = lang('interest_no_accounts_selected');
                                $this->data['preview'] = $computations;
                            } else {
                                $this->data['post_results'] = $this->post_interest_for_accounts($type, $period, $computations, $selected);
                            }
                        }
                    }
                }
            }
        }

        $this->data['content'] = 'saving/interest_posting';
        $this->load->view('template', $this->data);
    }

    /**
     * Export interest computation preview to Excel (.xls).
     */
    private function export_interest_preview_excel($type, $period, $posting_frequency, $computations) {
        if (empty($computations) || !is_array($computations)) {
            $this->session->set_flashdata('warning', lang('interest_export_no_data'));
            redirect(current_lang() . '/saving/interest_posting', 'refresh');
            return;
        }

        $this->load->library('excel');

        $objPHPExcel = new PHPExcel();
        $objPHPExcel->getProperties()->setCreator(company_info()->name)
            ->setTitle('Interest Posting Preview')
            ->setSubject('Interest Posting Preview Export')
            ->setDescription('Interest computation preview exported from ' . company_info()->name);

        $objPHPExcel->setActiveSheetIndex(0);
        $sheet = $objPHPExcel->getActiveSheet();
        $sheet->setTitle('Interest Preview');

        $freq_label = ($posting_frequency == 'QUARTERLY') ? lang('interest_frequency_quarterly') : lang('interest_frequency_monthly');
        $basis = strtoupper($type->interest_basis);
        if ($basis == 'LOWEST') {
            $basis_label = lang('interest_basis_lowest');
        } else if ($basis == 'EOP') {
            $basis_label = lang('interest_basis_eop');
        } else {
            $basis_label = lang('interest_basis_adb');
        }

        $sheet->setCellValue('A1', lang('interest_preview_title'));
        $sheet->mergeCells('A1:K1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        $sheet->setCellValue('A2', lang('interest_account_type') . ': ' . $type->name);
        $sheet->setCellValue('A3', lang('interest_period') . ': ' . $period['label'] . ' (' . $period['start'] . ' ' . lang('interest_to') . ' ' . $period['end'] . ')');
        $sheet->setCellValue('A4', lang('interest_posting_frequency') . ': ' . $freq_label . ' | ' . lang('interest_basis') . ': ' . $basis_label . ' | ' . lang('account_interest_rate') . ': ' . number_format((float) $type->interest_rate, 2) . '% p.a.');

        $headers = array(
            'A6' => lang('sno'),
            'B6' => lang('account_no'),
            'C6' => lang('member_id'),
            'D6' => lang('member_old_account_no'),
            'E6' => lang('customer_name'),
            'F6' => lang('interest_frequency'),
            'G6' => lang('interest_base_balance'),
            'H6' => lang('account_interest_rate') . ' (%)',
            'I6' => lang('interest_days'),
            'J6' => lang('interest_amount'),
            'K6' => lang('interest_status'),
        );
        foreach ($headers as $cell => $label) {
            $sheet->setCellValue($cell, $label);
        }
        $sheet->getStyle('A6:K6')->getFont()->setBold(true);
        $sheet->getStyle('A6:K6')->getFill()->setFillType(PHPExcel_Style_Fill::FILL_SOLID);
        $sheet->getStyle('A6:K6')->getFill()->getStartColor()->setARGB('FFCCCCCC');
        $sheet->getStyle('A6:K6')->applyFromArray(array(
            'borders' => array(
                'allborders' => array(
                    'style' => PHPExcel_Style_Border::BORDER_THIN
                )
            )
        ));

        $sheet->getColumnDimension('A')->setWidth(8);
        $sheet->getColumnDimension('B')->setWidth(14);
        $sheet->getColumnDimension('C')->setWidth(16);
        $sheet->getColumnDimension('D')->setWidth(18);
        $sheet->getColumnDimension('E')->setWidth(30);
        $sheet->getColumnDimension('F')->setWidth(14);
        $sheet->getColumnDimension('G')->setWidth(16);
        $sheet->getColumnDimension('H')->setWidth(14);
        $sheet->getColumnDimension('I')->setWidth(10);
        $sheet->getColumnDimension('J')->setWidth(16);
        $sheet->getColumnDimension('K')->setWidth(22);

        $row = 7;
        $i = 1;
        $eligible_total = 0;
        $eligible_count = 0;
        foreach ($computations as $item) {
            $ef = isset($item['effective_frequency']) ? $item['effective_frequency'] : $posting_frequency;
            $freq_text = ($ef == 'QUARTERLY') ? lang('interest_frequency_quarterly') : lang('interest_frequency_monthly');
            if (isset($item['frequency_source']) && $item['frequency_source'] == 'OVERRIDE') {
                $freq_text .= ' (' . lang('interest_frequency_override_label') . ')';
            }

            if ($item['skip_reason'] == 'ALREADY_POSTED') {
                $status = lang('interest_already_posted');
            } else if ($item['skip_reason'] == 'BELOW_MIN_BALANCE') {
                $status = lang('interest_below_min_balance');
            } else if ($item['skip_reason'] == 'ZERO_INTEREST') {
                $status = lang('interest_zero');
            } else {
                $status = lang('interest_eligible');
            }

            if (!empty($item['eligible'])) {
                $eligible_count++;
                $eligible_total += $item['interest'];
            }

            $sheet->setCellValue('A' . $row, $i++);
            $sheet->setCellValue('B' . $row, $item['account']);
            $sheet->setCellValue('C' . $row, $item['member_id']);
            $sheet->setCellValue('D' . $row, !empty($item['savings_account_no']) ? $item['savings_account_no'] : '-');
            $sheet->setCellValue('E' . $row, $item['holder_name']);
            $sheet->setCellValue('F' . $row, $freq_text);
            $sheet->setCellValue('G' . $row, number_format((float) $item['base_balance'], 2, '.', ''));
            $sheet->setCellValue('H' . $row, number_format((float) $item['annual_rate'], 2, '.', ''));
            $sheet->setCellValue('I' . $row, (int) $item['days']);
            $sheet->setCellValue('J' . $row, number_format((float) $item['interest'], 2, '.', ''));
            $sheet->setCellValue('K' . $row, $status);

            $sheet->getStyle('G' . $row)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle('H' . $row)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle('I' . $row)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle('J' . $row)->getAlignment()->setHorizontal(PHPExcel_Style_Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle('A' . $row . ':K' . $row)->applyFromArray(array(
                'borders' => array(
                    'allborders' => array(
                        'style' => PHPExcel_Style_Border::BORDER_THIN
                    )
                )
            ));
            $row++;
        }

        $sheet->setCellValue('I' . $row, lang('interest_total_eligible') . ' (' . $eligible_count . ')');
        $sheet->setCellValue('J' . $row, number_format($eligible_total, 2, '.', ''));
        $sheet->getStyle('I' . $row . ':J' . $row)->getFont()->setBold(true);

        $filename = 'Interest_Preview_' . preg_replace('/[^A-Za-z0-9_\-]/', '_', $period['label']) . '_' . date('Y-m-d_His') . '.xls';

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

    /**
     * Resolve the posting period from POST input based on the account type's
     * interest frequency. Only fully completed periods are accepted.
     *
     * @return array|false ('start','end','label','type') or FALSE if invalid
     */
    private function resolve_interest_period($frequency) {
        $frequency = strtoupper(trim($frequency));

        if ($frequency == 'MONTHLY') {
            $month = trim((string) $this->input->post('period_month'));
            if ($month === '') {
                $month = trim((string) $this->session->userdata('interest_posting_period_month'));
            }
            if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
                return FALSE;
            }
            $start = $month . '-01';
            $end = date('Y-m-t', strtotime($start));
            $label = strtoupper(date('M Y', strtotime($start)));
            $period_type = 'MONTHLY';
        } else if ($frequency == 'QUARTERLY') {
            $year = (int) $this->input->post('period_year');
            $quarter = (int) $this->input->post('period_quarter');
            if (!$year) {
                $year = (int) $this->session->userdata('interest_posting_period_year');
            }
            if (!$quarter) {
                $quarter = (int) $this->session->userdata('interest_posting_period_quarter');
            }
            if ($year < 2000 || $year > 2100 || $quarter < 1 || $quarter > 4) {
                return FALSE;
            }
            $start_month = (($quarter - 1) * 3) + 1;
            $start = sprintf('%04d-%02d-01', $year, $start_month);
            $end = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $year, $start_month + 2)));
            $label = 'Q' . $quarter . ' ' . $year;
            $period_type = 'QUARTERLY';
        } else {
            return FALSE;
        }

        // The period must be fully completed (its last day already passed)
        if (strtotime($end) >= strtotime(date('Y-m-d'))) {
            return FALSE;
        }

        return array('start' => $start, 'end' => $end, 'label' => $label, 'type' => $period_type);
    }

    /**
     * Post computed interest for the selected accounts and log each posting.
     *
     * @return array summary ('posted','skipped','failed','total_amount','messages')
     */
    private function post_interest_for_accounts($type, $period, $computations, $selected_accounts) {
        $results = array(
            'posted' => 0,
            'skipped' => 0,
            'failed' => 0,
            'total_amount' => 0,
            'messages' => array(),
        );

        foreach ($computations as $row) {
            if (!in_array((string) $row['account'], array_map('strval', $selected_accounts))) {
                continue;
            }

            if (!$row['eligible']) {
                $results['skipped']++;
                continue;
            }

            $rate_display = rtrim(rtrim(number_format($row['annual_rate'], 4, '.', ''), '0'), '.');
            $comment = 'INTEREST FOR ' . $period['label']
                . ' (' . $row['basis'] . ' ' . number_format($row['base_balance'], 2)
                . ' @ ' . $rate_display . '% p.a.)';

            $this->db->trans_start();

            $receipt = $this->finance_model->add_saving_transaction(
                'INT',
                $row['account'],
                $row['interest'],
                'SYSTEM',
                $comment,
                '',
                $row['holder_name'],
                null,
                $period['end'],
                ''
            );

            if ($receipt) {
                $this->finance_model->log_interest_posting(array(
                    'account' => $row['account'],
                    'account_cat' => $row['account_cat'],
                    'period_type' => $period['type'],
                    'period_start' => $period['start'],
                    'period_end' => $period['end'],
                    'basis' => $row['basis'],
                    'annual_rate' => $row['annual_rate'],
                    'base_balance' => $row['base_balance'],
                    'days' => $row['days'],
                    'interest_amount' => $row['interest'],
                    'receipt' => $receipt,
                ));
            }

            $this->db->trans_complete();

            if ($receipt && $this->db->trans_status() !== FALSE) {
                $results['posted']++;
                $results['total_amount'] += $row['interest'];
            } else {
                $results['failed']++;
                $results['messages'][] = 'Account ' . $row['account'] . ': posting failed';
                log_message('error', 'Interest posting failed for savings account ' . $row['account'] . ', period ' . $period['start'] . ' to ' . $period['end']);
            }
        }

        return $results;
    }

    /**
     * Interest posting history (audit log of automated interest postings).
     */
    function interest_posting_history() {
        if (!has_role(3, 'Interest_posting')) {
            $this->session->set_flashdata('warning', lang('access_denied'));
            redirect('dashboard', 'refresh');
            return;
        }

        $this->load->library('pagination');
        $this->data['title'] = lang('interest_posting_history');

        $account_type_filter = null;
        if (isset($_GET['account_type_filter']) && $_GET['account_type_filter'] != '') {
            $account_type_filter = trim($_GET['account_type_filter']);
        }

        $period_filter = null;
        if (isset($_GET['period_filter']) && $_GET['period_filter'] != '') {
            $period_candidate = trim($_GET['period_filter']);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $period_candidate)) {
                $period_filter = $period_candidate;
            }
        }

        $suffix_array = array();
        if (!is_null($account_type_filter)) {
            $suffix_array['account_type_filter'] = $account_type_filter;
        }
        if (!is_null($period_filter)) {
            $suffix_array['period_filter'] = $period_filter;
        }
        if (count($suffix_array) > 0) {
            $config['suffix'] = '?' . http_build_query($suffix_array, '', '&');
        }

        $config["base_url"] = site_url(current_lang() . '/saving/interest_posting_history/');
        $config["total_rows"] = $this->finance_model->count_interest_posting_history($account_type_filter, $period_filter);
        $config["per_page"] = 40;
        $config["uri_segment"] = 4;

        $config['full_tag_open'] = '<div class="pagination" style="background-color:#fff; margin-left:0px;">';
        $config['full_tag_close'] = '</div>';
        $config['num_tag_open'] = '<div class="link-pagination">';
        $config['num_tag_close'] = '</div>';
        $config['prev_tag_open'] = '<div class="link-pagination">';
        $config['prev_tag_close'] = '</div>';
        $config['next_tag_open'] = '<div class="link-pagination">';
        $config['next_tag_close'] = '</div>';
        $config['next_link'] = 'Next';
        $config['prev_link'] = 'Previous';
        $config['cur_tag_open'] = '<div class="link-pagination current">';
        $config['cur_tag_close'] = '</div>';
        $config["num_links"] = 10;

        $this->pagination->initialize($config);
        $page = ($this->uri->segment(4) ? $this->uri->segment(4) : 0);
        $this->data['links'] = $this->pagination->create_links();

        $this->data['account_type_filter'] = $account_type_filter;
        $this->data['period_filter'] = $period_filter;
        $this->data['interest_types'] = $this->finance_model->interest_enabled_account_types();
        $this->data['period_list'] = $this->finance_model->interest_posting_period_list($account_type_filter);
        $this->data['history'] = $this->finance_model->interest_posting_history($account_type_filter, $period_filter, $config["per_page"], $page);

        $this->data['content'] = 'saving/interest_posting_history';
        $this->load->view('template', $this->data);
    }

    /**
     * Normalize saving-account-list as-of date (YYYY-MM-DD or DD-MM-YYYY). Defaults to today.
     */
    private function _resolve_saving_as_of_date($raw) {
        if ($raw === null || $raw === false) {
            return date('Y-m-d');
        }
        $raw = trim((string) $raw);
        if ($raw === '') {
            return date('Y-m-d');
        }
        // Bootstrap datepicker posts DD-MM-YYYY; also accept YYYY-MM-DD.
        if (preg_match('/^\d{1,2}-\d{1,2}-\d{4}$/', $raw)) {
            $raw = format_date($raw, true);
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            $ts = strtotime($raw);
            if ($ts !== false) {
                $resolved = date('Y-m-d', $ts);
                // Do not allow future as-of dates.
                $today = date('Y-m-d');
                return ($resolved > $today) ? $today : $resolved;
            }
        }
        return date('Y-m-d');
    }

}

?>}


?>
