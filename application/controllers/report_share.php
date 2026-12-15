<?php

/*
 * To change this license header, choose License Headers in Project Properties.
 * To change this template file, choose Tools | Templates
 * and open the template in the editor.
 */

/**
 * Description of report_share
 *
 * @author miltone
 */
class Report_Share extends CI_Controller {

    //put your code here

    function __construct() {
        parent::__construct();


        if (!$this->ion_auth->logged_in()) {
            //redirect them to the login page
            redirect('auth/login', 'refresh');
        }
        $this->form_validation->set_error_delimiters('<div class="error_message">', '</div>');

        $this->data['current_title'] = lang('page_report');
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
        $this->load->model('report_model');
    }

    function delete_report_share($link, $id = null) {
        if (!is_null($id)) {
            $id = decode_id($id);
            $this->db->delete('report_table_share', array('id' => $id));
            redirect(current_lang() . '/report_share/share_report/' . $link);
        }
        redirect(current_lang() . '/report_share/share_report/' . $link);
    }

    function share_report($link, $id = null) {

        if ($link == 1) {
            $this->data['title'] = lang('report_share_balance');
        } else if ($link == 2) {
            $this->data['title'] = lang('report_share_statement');
        } else if ($link == 3) {
            $this->data['title'] = lang('report_share_transactions');
        } else if ($link == 4) {
            $this->data['title'] = lang('report_share_transactions_summary');
        }

        $this->data['id'] = $id;
        $this->data['link_cat'] = $link;
        if (!is_null($id)) {
            $id = decode_id($id);
        }

        $this->data['reportlist'] = $this->report_model->report_share(null, $link)->result();
        $this->data['content'] = 'report/share/share_report_title';
        $this->load->view('template', $this->data);
    }

    function create_share_report_title($link, $id = null) {
        if ($link == 1) {
            $this->data['title'] = lang('report_share_balance');
        } else if ($link == 2) {
            $this->data['title'] = lang('report_share_statement');
        } else if ($link == 3) {
            $this->data['title'] = lang('report_share_transactions');
        } else if ($link == 4) {
            $this->data['title'] = lang('report_share_transactions_summary');
        }
        
        $this->data['id'] = $id;
        $this->data['link_cat'] = $link;
        if (!is_null($id)) {
            $id = decode_id($id);
        }

        $this->form_validation->set_rules('fromdate', ($link == 1 ? 'Member Joined From' : 'From'), 'required|valid_date');
        $this->form_validation->set_rules('todate', 'Until', 'required|valid_date');
        $this->form_validation->set_rules('description', 'Description', 'required');

        if ($this->form_validation->run() == TRUE) {
            $from = format_date(trim($this->input->post('fromdate')));
            $to = format_date(trim($this->input->post('todate')));
            $description = trim($this->input->post('description'));
            $page = trim($this->input->post('page'));
            if ($from <= $to) {
                $array = array(
                    'fromdate' => $from,
                    'todate' => $to,
                    'description' => $description,
                    'link' => $link,
                    'page' => $page,
                    'PIN' => current_user()->PIN,
                    'user' => $this->session->userdata('user_id')
                );

                if (is_null($id)) {
                    $this->db->insert('report_table_share', $array);
                } else {
                    $this->db->update('report_table_share', $array, array('id' => $id));
                }

                redirect(current_lang() . '/report_share/share_report/' . $link, 'refresh');
            } else {
                $this->data['warning'] = 'From date is greater than until date';
            }
        }


        if (!is_null($id)) {
            $this->data['reportinfo'] = $this->report_model->report_share($id)->row();
        }

        $this->data['content'] = 'report/share/create_share_report_title';
        $this->load->view('template', $this->data);
    }

    // ------------------------------------------------------------------
    // Member Share Balance report (as-of date) - rebuilt
    // ------------------------------------------------------------------

    /**
     * Read report options from the query string.
     * as_of defaults to the report's "Until" date (todate).
     */
    private function share_balance_options($reportinfo) {
        $as_of = trim((string) $this->input->get('as_of'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $as_of) || strtotime($as_of) === false) {
            $as_of = !empty($reportinfo->todate) ? $reportinfo->todate : date('Y-m-d');
        }
        $members = $this->input->get('members') === 'all' ? 'all' : 'active';
        $hide_zero_param = $this->input->get('hide_zero');
        $hide_zero = ($hide_zero_param === null || $hide_zero_param === false || $hide_zero_param === '') ? true : ($hide_zero_param === '1');
        $sort = $this->input->get('sort') === 'id' ? 'id' : 'name';
        return array(
            'as_of' => $as_of,
            'members' => $members,
            'hide_zero' => $hide_zero,
            'sort' => $sort,
            'include_inactive' => ($members === 'all'),
        );
    }

    private function share_balance_report_data($link, $id) {
        $this->data['title'] = lang('report_share_balance');
        $this->data['link_cat'] = $link;
        $this->data['id'] = $id;
        $decoded = !is_null($id) ? decode_id($id) : null;
        $reportinfo = $this->report_model->report_share($decoded)->row();
        if (empty($reportinfo)) {
            show_error('Report not found.', 404);
        }
        $this->load->model('share_balance_report_model');
        $opts = $this->share_balance_options($reportinfo);
        $this->data['reportinfo'] = $reportinfo;
        $this->data['opts'] = $opts;
        $this->data['report'] = $this->share_balance_report_model->build($opts['as_of'], $opts);
        return $reportinfo;
    }

    function share_balance_view($link, $id) {
        $this->share_balance_report_data($link, $id);
        $this->data['content'] = 'report/share/share_list_balance';
        $this->load->view('template', $this->data);
    }

    function share_balance_print($link, $id) {
        $reportinfo = $this->share_balance_report_data($link, $id);
        $html = $this->load->view('report/share/print/share_list_balance_print', $this->data, true);
        $this->export_to_pdf($html, 'Share_balance', $reportinfo->page);
    }

    function share_balance_excel($link, $id) {
        $reportinfo = $this->share_balance_report_data($link, $id);
        $report = $this->data['report'];
        $opts = $this->data['opts'];

        $this->load->library('excel');
        $prev = error_reporting();
        error_reporting($prev & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);

        $xls = new PHPExcel();
        $sheet = $xls->setActiveSheetIndex(0);
        $sheet->setTitle('Share Balance');
        $company = company_info();
        $sheet->setCellValue('A1', $company ? $company->name : '');
        $sheet->setCellValue('A2', 'Member Share Balance as of ' . date('F d, Y', strtotime($report['as_of'])));
        $sheet->setCellValue('A3', 'Report: ' . $reportinfo->description . ' | Members: ' . ($opts['members'] === 'all' ? 'all' : 'active only')
            . ' | Zero balances: ' . ($opts['hide_zero'] ? 'hidden' : 'shown') . ' | Sorted by ' . ($opts['sort'] === 'id' ? 'member ID' : 'name'));
        $sheet->getStyle('A1:A2')->getFont()->setBold(true);

        $headers = array('No.', 'Member ID', 'Member Name', 'No. of Shares', 'Paid-up Share Amount', 'Deposit on Shares', 'Total Share Capital', 'Last Transaction Date');
        $col = 0;
        foreach ($headers as $h) {
            $sheet->setCellValueByColumnAndRow($col, 5, $h);
            $col++;
        }
        $sheet->getStyle('A5:H5')->getFont()->setBold(true);

        $row = 6;
        $no = 1;
        foreach ($report['rows'] as $r) {
            $sheet->setCellValueByColumnAndRow(0, $row, $no++);
            $sheet->setCellValueExplicitByColumnAndRow(1, $row, (string) $r['member_id'], PHPExcel_Cell_DataType::TYPE_STRING);
            $sheet->setCellValueByColumnAndRow(2, $row, $r['name'] . ($r['inactive'] ? ' (inactive)' : ''));
            $sheet->setCellValueByColumnAndRow(3, $row, $r['shares']);
            $sheet->setCellValueByColumnAndRow(4, $row, $r['paid_up']);
            $sheet->setCellValueByColumnAndRow(5, $row, $r['deposit']);
            $sheet->setCellValueByColumnAndRow(6, $row, $r['total']);
            $sheet->setCellValueByColumnAndRow(7, $row, $r['last_trans'] ? substr($r['last_trans'], 0, 10) : '');
            $row++;
        }
        $s = $report['summary'];
        $sheet->setCellValueByColumnAndRow(2, $row, 'TOTAL (' . $s['members'] . ' members)');
        $sheet->setCellValueByColumnAndRow(3, $row, $s['shares']);
        $sheet->setCellValueByColumnAndRow(4, $row, $s['paid_up']);
        $sheet->setCellValueByColumnAndRow(5, $row, $s['deposit']);
        $sheet->setCellValueByColumnAndRow(6, $row, $s['total']);
        $sheet->getStyle('A' . $row . ':H' . $row)->getFont()->setBold(true);
        if ($row > 6) {
            $sheet->getStyle('E6:G' . $row)->getNumberFormat()->setFormatCode('#,##0.00');
        }

        $row += 2;
        $gl = $report['gl'];
        $sheet->setCellValueByColumnAndRow(2, $row, 'GL reconciliation as of ' . $report['as_of']);
        $sheet->getStyle('C' . $row)->getFont()->setBold(true);
        $row++;
        $sheet->setCellValueByColumnAndRow(2, $row, 'Account');
        $sheet->setCellValueByColumnAndRow(3, $row, 'GL balance');
        $sheet->setCellValueByColumnAndRow(4, $row, 'Sub-ledger');
        $sheet->setCellValueByColumnAndRow(5, $row, 'Difference');
        $row++;
        $sheet->setCellValueByColumnAndRow(2, $row, '30130 Paid-up Share Capital');
        $sheet->setCellValueByColumnAndRow(3, $row, $gl['paid_up_gl']['balance']);
        $sheet->setCellValueByColumnAndRow(4, $row, $s['paid_up']);
        $sheet->setCellValueByColumnAndRow(5, $row, $gl['paid_up_diff']);
        $row++;
        $sheet->setCellValueByColumnAndRow(2, $row, '30300 Deposit for Share Capital');
        $sheet->setCellValueByColumnAndRow(3, $row, $gl['deposit_gl']['balance']);
        $sheet->setCellValueByColumnAndRow(4, $row, $s['deposit']);
        $sheet->setCellValueByColumnAndRow(5, $row, $gl['deposit_diff']);
        $row++;
        $sheet->setCellValueByColumnAndRow(2, $row, '30130 + 30300 combined');
        $sheet->setCellValueByColumnAndRow(3, $row, $gl['combined_gl']);
        $sheet->setCellValueByColumnAndRow(4, $row, $s['total']);
        $sheet->setCellValueByColumnAndRow(5, $row, $gl['combined_diff']);

        foreach (range('A', 'H') as $c) {
            $sheet->getColumnDimension($c)->setAutoSize(true);
        }

        $filename = 'Member_Share_Balance_' . $report['as_of'] . '.xls';
        while (@ob_end_clean());
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="' . $filename . '"');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Pragma: public');
        header('Expires: 0');
        $writer = PHPExcel_IOFactory::createWriter($xls, 'Excel5');
        $writer->save('php://output');
        error_reporting($prev);
        exit();
    }

    function share_statement_view($link, $id) {
        $this->data['title'] = lang('report_share_statement');
        $this->data['link_cat'] = $link;
        $this->data['id'] = $id;
        if (!is_null($id)) {
            $id = decode_id($id);
        }

        $reportinfo = $this->report_model->report_share($id)->row();
        $this->data['reportinfo'] = $reportinfo;
        $this->data['transaction'] = $this->report_model->share_statement($reportinfo->fromdate, $reportinfo->todate, $reportinfo->description);

        $this->data['content'] = 'report/share/share_statement';
        $this->load->view('template', $this->data);
    }
    
    
    function share_statement_print($link, $id) {
        $this->data['title'] = lang('report_share_statement');
        $this->data['link_cat'] = $link;
        $this->data['id'] = $id;
        if (!is_null($id)) {
            $id = decode_id($id);
        }

        $reportinfo = $this->report_model->report_share($id)->row();
        $this->data['reportinfo'] = $reportinfo;
        $this->data['transaction'] = $this->report_model->share_statement($reportinfo->fromdate, $reportinfo->todate, $reportinfo->description);

        
        $html = $this->load->view('report/share/print/share_statement_print', $this->data, true);
        $this->export_to_pdf($html, 'share_statement', $reportinfo->page);
    }
    
    
    
    
    
    function share_transaction_view($link, $id) {
        $this->data['title'] = lang('report_share_transactions');
        $this->data['link_cat'] = $link;
        $this->data['id'] = $id;
        if (!is_null($id)) {
            $id = decode_id($id);
        }

        $reportinfo = $this->report_model->report_share($id)->row();
        $this->data['reportinfo'] = $reportinfo;
        $this->data['transaction'] = $this->report_model->share_transactions($reportinfo->fromdate, $reportinfo->todate);
        
        $this->data['content'] = 'report/share/share_transactions';
        $this->load->view('template', $this->data);
        
    }
    
    function share_transaction_print($link, $id) {
        $this->data['title'] = lang('member_share_transactions');
        $this->data['link_cat'] = $link;
        $this->data['id'] = $id;
        if (!is_null($id)) {
            $id = decode_id($id);
        }

        $reportinfo = $this->report_model->report_share($id)->row();
        $this->data['reportinfo'] = $reportinfo;
        $this->data['transaction'] = $this->report_model->share_transactions($reportinfo->fromdate, $reportinfo->todate);
        
       
        $html = $this->load->view('report/share/print/share_transactions_print', $this->data, true);
        $this->export_to_pdf($html, 'Contribution_Transactions', $reportinfo->page);
        
    }
    
    
    function share_transaction_summary_view($link, $id) {
        $this->data['title'] = lang('report_share_transactions_summary');
        $this->data['link_cat'] = $link;
        $this->data['id'] = $id;
        if (!is_null($id)) {
            $id = decode_id($id);
        }

        $reportinfo = $this->report_model->report_share($id)->row();
        $this->data['reportinfo'] = $reportinfo;
        $this->data['transaction'] = $this->report_model->share_transactions_summary($reportinfo->fromdate, $reportinfo->todate);
        
        $this->data['content'] = 'report/share/share_transactions_summary';
        $this->load->view('template', $this->data);
    }
    function share_transaction_summary_print($link, $id) {
        $this->data['title'] = lang('report_share_transactions_summary');
        $this->data['link_cat'] = $link;
        $this->data['id'] = $id;
        if (!is_null($id)) {
            $id = decode_id($id);
        }

        $reportinfo = $this->report_model->report_share($id)->row();
        $this->data['reportinfo'] = $reportinfo;
        $this->data['transaction'] = $this->report_model->share_transactions_summary($reportinfo->fromdate, $reportinfo->todate);
        
       
        $html = $this->load->view('report/share/print/share_transactions_summary_print', $this->data, true);
        $this->export_to_pdf($html, 'share_trans_summary', $reportinfo->page);
    }
            
    
    
                function export_to_pdf($html, $filename, $page_orientation = null) {
        //$html = "Tanzania";
        $this->load->library('pdf1');
        $pdf = $this->pdf1->load($page_orientation);
        $header = '<div style="border-bottom:1px solid #000; text-align:center;">
                <table style="display:inline-block;"><tr><td valign="top"><img style="height:50px; display:inline-block;" src="' . base_url() . 'logo/' . company_info()->logo . '"/></td>
                    <td><h2 style="padding: 0px; margin: 0px;font-size:25px;"><strong>' . company_info()->name . '</strong></h2>
                        <h5 style="padding: 0px; margin: 0px; font-size:15px;"><strong> P.O.Box' . strtoupper(company_info()->box) . ' , ' . strtoupper(lang('clientaccount_label_phone')) . ':' . company_info()->mobile . '</strong></h5></td></tr></table> 
                </div>';
        $pdf->SetHTMLHeader($header);
        $pdf->SetFooter('|{PAGENO}|' . date('d-m-Y H:i:s'));
        $pdf->WriteHTML($html); // write the HTML into the PDF
        $pdf->Output($filename, 'I'); // save to file because we can  
    }

}
