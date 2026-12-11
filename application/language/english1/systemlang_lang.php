<?php

/*
 * To change this template, choose Tools | Templates
 * and open the template in the editor.
 */
//software name
$lang['software_name'] = 'VIKOBA PLUS';

//page title
$lang['page_home'] = 'Dashboard';
$lang['page_auth'] = 'Manage Users';
$lang['page_setting'] = 'Settings';
$lang['page_member'] = 'Members';
$lang['page_finance'] = 'Finance';
$lang['page_saving'] = 'Saving Accounts';
$lang['page_share'] = 'Member Shares';
$lang['page_contribution'] = 'Member Contribution';
$lang['page_customer'] = 'Customer';
$lang['page_loan'] = 'Loan Management';
$lang['page_report'] = 'Reports';
$lang['page_supplier'] = 'Supplier';
$lang['page_account'] = 'Client Account';


$lang['home'] = 'Home';


//button
$lang['button_add'] = 'Add';
$lang['button_edit'] = 'Edit';
$lang['button_view'] = 'View';
$lang['button_search'] = 'Search';
$lang['button_delete'] = 'Delete';
$lang['sno'] = 'S/No';

//action column
$lang['actioncolumn'] = 'Action';


//link title
$lang['setting_account'] = 'Settings';
$lang['setting_addaccount'] = 'Add New Company Profile';
$lang['seting_clientaccountlist'] = 'Company Profile List';
$lang['seting_accountinfo'] = 'Company  Information';
$lang['setting_share_setup'] = 'Share Setting';
$lang['saving_account_typelist'] = 'Saving Account Type';
$lang['contribution_minimum_setting'] = 'Contribution Amount';
$lang['contribution_minimum_setting1'] = 'Minimum Contribution Amount';
$lang['contribution_minimum_amount'] = 'Minimum Amount';
$lang['contribution_minimum_overdueamount'] = 'Monthly Overdue Charges';
$lang['contribution_minimum_success'] = 'Information saved successfully';
$lang['contribution_minimum_fail'] = 'Fail to save information';

//members link
$lang['members_home'] = 'Members Registration';
$lang['member_registration'] = 'Register New Member';
$lang['member_add_group'] = 'Add New Member Group';
$lang['member_list'] = 'Member List';
$lang['member_active'] = 'Active';
$lang['member_inactive'] = 'Inactive';
$lang['member_status'] = 'Status';
$lang['member_deactivated'] = 'Member deactivated';
$lang['member_activated'] = 'Member activated';

//input hint
$lang['select_default_text'] = 'SELECT';
$lang['row_per_page'] = 'Row per page';
$lang['hint_date'] = 'DD-MM-YYYY';

//assign previllege in group
$lang['privillege_heading'] = 'Group Privillege';
$lang['privillege_btn_save'] = 'Assign Previllege';
$lang['module'] = 'Module';
$lang['privillege_settings_success'] = 'Privillege successfully configured';


//finance link
$lang['finance_account_list'] = 'Account Chart List';
//

$lang['account_no'] = 'Account Number';
$lang['member_pid'] = 'System Member ID';
$lang['group_id'] = 'Group ID';
$lang['member_group_list'] = 'Member Group List';
$lang['data_not_found'] = 'No data found';

//saccoss accounts

$lang['member_saccos_saving_account_title'] = 'Saving Account Informations';
$lang['member_saccos_saving_account'] = 'Saving Account';
$lang['member_saccos_saving_account_type'] = 'Account Type';

$lang['alert_pid'] = 'Please, Fill System Member ID';
$lang['alert_member_id'] = 'Please, Fill Member ID';
$lang['please_wait'] = 'Please wait......';

//saving
$lang['create_saving_account'] = 'Create Account';
$lang['create_saving_account_another'] = 'Create another Account';
$lang['paymentmethod'] = 'Payment Method';
$lang['cheque_no'] = 'Cheque Number';
$lang['comment'] = 'Comment';
$lang['view_receipt'] = 'View Receipt';
$lang['saving_account_credit_debit'] = 'Deposit/Withdrawal';
$lang['saving_void_transaction'] = 'Void Transaction';


$lang['CR'] = 'CASH DEPOSIT';
$lang['DR'] = 'CASH WITHDRAWAL';
$lang['print_receipt'] = 'Print Receipt';
$lang['transaction_type'] = 'Transaction Type';
$lang['transaction_list'] = 'Transaction List';
$lang['transaction_details'] = 'Transaction Details';
$lang['transaction_date'] = 'Transaction Date';
$lang['saving_transaction_type_option'] = array('CR'=>'DEPOSIT','DR'=>'WITHDRAWAL');
$lang['balance'] = 'Balance';
$lang['amount'] = 'Amount';
$lang['customer_name'] = 'Customer Name';
$lang['record_btn'] = 'Record Information';
$lang['invalid_account'] = 'Invalid Account Number';
$lang['insufficient_balance'] = 'Insufficient Balance';
$lang['transaction_fail'] = 'Transaction fail';
$lang['next_deposit_withdrawal'] = 'Next Customer >>';
$lang['saving_transaction_search'] ='Search Transaction';
$lang['view_link'] ='View';
$lang['void_link'] ='Void';
$lang['saving_void_confirm'] = 'Confirm Void Transaction';
$lang['saving_void_transaction_warning'] = 'This action will reverse this transaction by creating a counter-entry. This action cannot be undone.';
$lang['saving_void_success'] = 'Transaction voided successfully';
$lang['saving_void_already_done'] = 'This transaction has already been voided';
$lang['saving_void_not_allowed'] = 'Only Deposit/Withdrawal transactions can be voided in this module';
$lang['saving_void_reason_required'] = 'Void reason is required';
$lang['enter_reason_for_void'] = 'Enter the reason for voiding this transaction';
$lang['void_reason_help'] = 'This reason will be recorded in the system for audit purposes.';
$lang['confirm_void_transaction'] = 'Confirm Void Transaction';
$lang['saving_void_final_confirm'] = 'Are you absolutely sure you want to void this transaction?';
$lang['saving_void_date'] = 'Void Date';
$lang['saving_void_date_help'] = 'Defaults to today. Set it to the original transaction date if you need to backdate the reversing entry.';
$lang['saving_void_date_required'] = 'Please enter a void date';
$lang['saving_void_date_invalid'] = 'Invalid void date';
$lang['saving_void_trans_date_label'] = 'Original transaction date';
$lang['saving_edit_void_date'] = 'Edit Void Date';
$lang['saving_edit_void_date_help'] = 'Change the date of this void reversing entry. GL posting dates will be updated to match.';
$lang['saving_void_date_updated'] = 'Void entry date updated successfully';
$lang['saving_current_void_date'] = 'Current void date';
$lang['invalid_receipt_number'] = 'Invalid receipt number';
$lang['date_from'] = 'From Date';
$lang['date_to'] = 'To Date';
$lang['search_key'] = 'Search';
$lang['search'] = 'Search';
$lang['reset'] = 'Reset';
$lang['name'] = 'Name';
$lang['payment_method'] = 'Payment Method';
$lang['records_per_page'] = 'Records Per Page';
$lang['no_record_found'] = 'No record found';
$lang['index_action_th'] = 'Action';
$lang['action'] = 'Action';
$lang['member_name'] = 'Member Name';
$lang['cheque_number'] = 'Cheque Number';
$lang['warning'] = 'Warning';

//label
$lang['index_account'] = 'Account No.';
$lang['index_receipt'] = 'Receipt No.';
$lang['index_name'] = 'Account Name.';
$lang['index_transtype'] = 'Trans Type.';
$lang['index_transmethod'] = 'Method';
$lang['index_chequeno'] = 'Cheque No';
$lang['index_amount'] = 'Amount';
$lang['index_trans_date'] = 'Trans. Date';

$lang['save_info_btn'] = 'Save Information';


//shares
$lang['share_buy'] = 'Buy Shares';
$lang['share_transfer'] = 'Sell/Transfer Share';
$lang['share_transaction_search'] = 'Share transaction Search';
$lang['share_payment_info_label'] = 'Share Payment Information';
$lang['share_max_reached'] = 'Maximum number of shares reached';
$lang['refund_share'] = 'Refund Share';
$lang['share_refund_info_label'] = 'Share Refund Information';
$lang['share_not_found'] = 'No share found for selected member';
$lang['share_amount_exceed_amount_available'] = 'Amount exceed total amount of your share available';


$lang['balance_share'] = 'Balance Share';
$lang['total_shareamount'] = 'Total Paid Amount';
$lang['max_share'] = 'Maximum Share';
$lang['min_share'] = 'Minimum Share';
$lang['remainshare'] = 'Maximum Remaning Share';
$lang['BUY'] = 'BUY SHARES';
$lang['SELL'] = 'SELL SHARES';

$lang['share_trans_fail'] = 'Fail to record information';
$lang['share_trans_success'] = 'Information successfully recorded';
$lang['share_void_transaction'] = 'Void Share Transaction';
$lang['share_void_transaction_warning'] = 'This will create a reversing share entry and restore the member share balance. Void newer transactions for this member first if needed. This cannot be undone.';
$lang['share_void_success'] = 'Share transaction voided successfully';
$lang['share_void_already_done'] = 'This share transaction has already been voided';
$lang['share_void_not_found'] = 'Share transaction not found';
$lang['share_void_not_allowed'] = 'Only buy/refund share transactions can be voided';
$lang['share_voided_label'] = 'VOIDED';
$lang['share_void_of'] = 'Void of';

$lang['saving_account_edit']='Edit Account Information';
$lang['account_name']='Account Name';
$lang['account_description']='Description';
$lang['account_charge']='Monthly Fee';
$lang['account_min_amount']='Minimum Amount';
$lang['saving_account_process_success']='Information saved successfully';
$lang['saving_account_process_fail']='Fail to save information';


//contribution
$lang['contribute_setting'] = 'Contribution Setting';
$lang['contribution_payment'] = 'Contribution Payment';
$lang['contribution_refund'] = 'Contribution Refund';
$lang['contribution_transaction'] = 'Contribution Transaction';
$lang['CONTRIBUTE'] = 'CONTRIBUTE';
$lang['REFUND'] = 'REFUND';

// customer
$lang['customer'] = 'Customer';

//sales item invoice
$lang['items_invoice'] = 'Sales/Purchase Invoice Items';


//tax
$lang['tax_code_list'] = 'Tax Code';
$lang['global_setting'] = 'Global Settings';
$lang['loan_product_list'] = 'Loan Product';


//loan
$lang['loan_application'] = 'New Loan Application';
$lang['loan_evaluation'] = 'Loan Evaluation';
$lang['loan_approval'] = 'Loan Approval';
$lang['loan_disbursement'] = 'Loan Release';
$lang['loan_repayment'] = 'Loan Repayment';
$lang['loan_viewlist'] = 'Loan List';
// Sidebar label. Needed here (not only loan_lang.php) because this file is in
// autoload['language'] and the sidebar renders on EVERY page, while loan_lang.php
// only loads in the Loan and Finance controllers - a label found nowhere else
// renders blank, making the menu entry invisible.
$lang['loan_waiver_list_title'] = 'Penalty & Interest Waivers';
$lang['loan_report'] = 'Loan Reports';


//report
$lang['loan_report_list'] = 'Loan Report List';
$lang['loan_report_collection'] = 'Loan Collection';
$lang['loan_report_statement'] = 'Loan Statement';
$lang['loan_report_statement'] = 'Loan Transaction';

$lang['member_report'] ='Member Report';
$lang['member_report_list'] ='Member List';
$lang['member_join_date_to'] = 'Joining up to';
$lang['member_join_date_from'] = 'Joining from';
$lang['member_report_btn'] = 'Generate Report';
$lang['member_memberlist_default'] = 'Click Generate button without specify date to generate report for all members';
$lang['member_list_report'] ='MEMBER LIST REPORT';
$lang['customersales_quote'] ='Sales Quote';

$lang['customersales_invoice'] ='Sales Invoice';



$lang['supplier_list'] = 'Supplier';
$lang['supplier_purchase_order'] = 'Purchase Orders';
$lang['supplier_purchase_invoice'] = 'Purchase Invoice';


//reports
$lang['ledger_transaction'] = 'General Ledger Transactions';
$lang['ledger_transaction_summary'] = 'General Ledger Summary';
$lang['ledger_trial_balance'] = 'Trial Balance';



//Journal Entry
$lang['journalentry'] = 'Journal Entry';
$lang['journal_review_ref_no'] = 'Ref No.';
$lang['journal_review_member_name'] = 'Member Name';
$lang['journal_review_search_placeholder'] = 'Entry ID, ref no., member name, description, source, user...';
$lang['void_transactions'] = 'Void Transactions';
$lang['gl_close_books'] = 'Close Books';
$lang['client_account'] = 'Client Account';
$lang['reseller_account_list'] = 'Reseller Account List';




//vendor
$lang['vendor'] = 'Helma Technologies Co LTD';
$lang['vendor_site'] = 'http://www.helmatechnologies.com/';
$lang['productname'] = 'VIKOBA PLUS';
$lang['vendor_mobile'] = '+255715878575';
$lang['right_reserved'] = 'All right reserved';
$lang['powered_by'] = 'Designed and Developed by';
$lang['edit'] = 'Edit';
$lang['delete'] = 'Delete';
$lang['view'] = 'View';
$lang['no'] ='No';
$lang['yes'] ='Yes';
$lang['all'] ='All';

//My Clients
$lang['myclient_religion_structure']='Create Client Account';
$lang['myclients_list']='Client List';
$lang['account_no']='Account#';

// Cash Receipt — loan panel terms
$lang['cash_receipt_loan_repayment_required'] = 'Please select at least one member loan and enter a payment amount.';
$lang['cash_receipt_loan_list_hint'] = 'Check one or more loans and enter a payment amount for each.';
$lang['cash_receipt_loan_multi_hint'] = 'Check each loan to include on this receipt and enter the payment amount. Line items update automatically.';
$lang['cash_receipt_loan_panel'] = 'Loans';
$lang['cash_receipt_loan_terms'] = 'Loan Terms';
$lang['cash_receipt_loan_term'] = 'Term';
$lang['cash_receipt_loan_amount'] = 'Loan Amount';
$lang['cash_receipt_loan_interest_rate'] = 'Interest Rate';
$lang['cash_receipt_loan_monthly_installment'] = 'Monthly Installment';
$lang['cash_receipt_loan_first_installment'] = 'First Installment';
$lang['cash_receipt_loan_total_obligation'] = 'Total Loan Obligation';
$lang['cash_receipt_loan_payment_amount'] = 'Payment amount';
$lang['cash_receipt_loan_selected_total'] = 'Selected total';
$lang['cash_receipt_loan_override_toggle'] = 'Override from index';
$lang['cash_receipt_loan_override_help'] = 'Enter Principal, Interest, and Penalty from the member index card. The payment amount becomes their sum.';
$lang['cash_receipt_loan_override_note'] = 'Override reason';
$lang['cash_receipt_loan_override_principal'] = 'Principal';
$lang['cash_receipt_loan_override_interest'] = 'Interest';
$lang['cash_receipt_loan_override_penalty'] = 'Penalty';
$lang['cash_receipt_link_loan_ledger'] = 'Link to Loan Ledger';
$lang['cash_receipt_link_loan_title'] = 'Link Cash Receipt to Loan Ledger';
$lang['cash_receipt_link_loan_help'] = 'This receipt is already posted to GL. Tag the member loan(s) below to create Loan Ledger / schedule repayments without posting GL again. Use Override from index when the receipt split Principal / Interest / Penalty across products.';
$lang['cash_receipt_link_loan_success'] = 'Cash receipt linked to Loan Ledger successfully. GL was not changed.';
$lang['cash_receipt_link_loan_fail'] = 'Failed to link cash receipt to Loan Ledger.';
$lang['cash_receipt_link_loan_cancelled'] = 'Cancelled receipts cannot be linked to Loan Ledger.';
$lang['cash_receipt_link_loan_already'] = 'This cash receipt is already linked to Loan Ledger.';
$lang['cash_receipt_link_loan_not_posted'] = 'Only receipts posted to GL can use this link tool. For drafts, set Received From Type to Loan Repayment before posting.';
$lang['cash_receipt_link_loan_amount_mismatch'] = 'Allocated loan total (%s) must equal the receipt total (%s).';
$lang['cash_receipt_link_loan_linked'] = 'Linked to Loan Ledger';
$lang['cash_receipt_link_loan_confirm'] = 'Link this receipt to the selected loan(s)? GL will not be posted again.';
$lang['cash_receipt_unlink_loan_ledger'] = 'Unlink from Loan Ledger';
$lang['cash_receipt_unlink_loan_confirm'] = 'Unlink this receipt from Loan Ledger? Schedule repayments will be reversed. GL will NOT be changed. You can then Link again with the correct index amounts.';
$lang['cash_receipt_unlink_loan_success'] = 'Cash receipt unlinked from Loan Ledger. GL was not changed. You can link again with the correct amounts.';
$lang['cash_receipt_unlink_loan_fail'] = 'Failed to unlink cash receipt from Loan Ledger.';
$lang['cash_receipt_unlink_loan_not_linked'] = 'This cash receipt is not linked to Loan Ledger.';

?>
