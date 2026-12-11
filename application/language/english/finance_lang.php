<?php

/*
 * To change this template, choose Tools | Templates
 * and open the template in the editor.
 */

$lang['finance_account_create'] = 'Create New Account Chart';
$lang['finance_account_code'] = 'Account Number';
$lang['finance_account_name'] = 'Account Name';
$lang['finance_account_type'] = 'Account Type';
$lang['finance_account_description'] = 'Description';
$lang['finance_account_is_header'] = 'is Header ?';
$lang['YES'] = 'YES';
$lang['NO'] = 'NO';
$lang['btn_add_sub'] = 'Add sub';

$lang['finance_account_btncreate'] ='Create Account';
$lang['finance_account_btnedit'] ='Edit Account';

$lang['finance_account_create_success'] ='Account Information saved';
$lang['finance_account_create_fail'] ='Fail to save Account Information';

$lang['finance_account_edit_success'] ='Account Information Edited Successfully';
$lang['finance_account_edit_fail'] ='Fail to Edit Account';
$lang['finance_account_edit'] ='Edit Account Information';

$lang['finance_account_delete_success'] ='Chart of account deleted successfully';
$lang['finance_account_delete_fail'] ='Failed to delete chart of account';
$lang['finance_account_not_found'] ='Chart of account not found';
$lang['finance_account_has_transactions'] ='Cannot delete chart of account. This account has transactions in the general ledger or journal entries.';


//saving

$lang['account_balance_open'] = 'Open Balance';
$lang['invalid_PID'] = 'Invalid System Member ID';
$lang['invalid_member_id'] = 'Invalid Member ID';
$lang['member_fullname'] = 'Name';
$lang['opening_balance_error'] = 'Opening balance for selected account is ';
$lang['create_saving_account_error'] = 'Account fail to be created';
$lang['total_savings_amount'] = 'Total Savings Amount';
$lang['saving_account_list'] = 'Saving Account List';
$lang['saving_account_statement'] = 'Account Statement';
$lang['saving_account_transactions'] = 'Saving Accounts Transactions';
$lang['saving_account_transactions_summary'] = 'Saving  Transactions Summary';
$lang['account_type_code'] = 'Account Type Code';
$lang['account_type_name'] = 'Account Type Name';
$lang['account_status'] = 'Status';
$lang['account_status_active'] = 'Active';
$lang['account_status_inactive'] = 'Inactive';
$lang['all_status'] = 'All Status';
$lang['saving_account_gl_posted'] = 'Posted';
$lang['saving_account_gl_not_posted'] = 'Not posted';
$lang['saving_account_gl_filter_all'] = 'All (GL)';
$lang['saving_account_gl_status'] = 'GL Status';
$lang['saving_account_post_to_gl'] = 'Post to GL';
$lang['saving_account_post_to_gl_success_one'] = 'transaction posted to General Ledger';
$lang['saving_account_post_to_gl_success_many'] = 'transactions posted to General Ledger';
$lang['saving_account_post_to_gl_partial_fail'] = 'failed';
$lang['saving_account_post_to_gl_fail'] = 'Failed to post to General Ledger';
$lang['saving_account_post_to_gl_none'] = 'No unposted transactions for this account';
$lang['saving_account_post_to_gl_confirm'] = 'Post all unposted transactions for this account to the General Ledger?';
$lang['saving_account_post_selected_to_gl'] = 'Post selected to GL';
$lang['saving_account_select_all_post_gl'] = 'Select all (accounts with unposted transactions)';
$lang['saving_account_1_selected'] = '1 account selected';
$lang['saving_account_n_selected'] = 'accounts selected';
$lang['saving_account_post_selected_to_gl_confirm'] = 'Post all unposted transactions for the selected accounts to the General Ledger?';

// Void GL posting related keys
$lang['saving_account_void_selected_gl'] = 'Void selected GL postings';
$lang['saving_account_select_all_void_gl'] = 'Select all (accounts with posted transactions)';
$lang['saving_account_1_selected_void'] = '1 account selected for void';
$lang['saving_account_n_selected_void'] = 'accounts selected for void';
$lang['saving_account_void_selected_gl_confirm'] = 'Void/Reverse ALL General Ledger postings for the selected accounts? This action will delete GL entries. Are you sure?';
$lang['saving_account_void_gl_none_selected'] = 'No accounts selected for voiding';
$lang['saving_account_void_gl_success_one'] = 'GL posting voided';
$lang['saving_account_void_gl_success_many'] = 'GL postings voided';
$lang['saving_account_void_gl_partial_fail'] = 'failed to void';
$lang['saving_account_void_gl_fail'] = 'Failed to void GL postings';
$lang['saving_account_void_gl_nothing_to_void'] = 'No GL postings found to void for the selected accounts';
$lang['saving_account_no_unposted'] = 'No unposted transactions';
$lang['saving_account_no_posted_to_void'] = 'No posted transactions to void';


// general journal
$lang['account'] = 'Account';
$lang['debit'] = 'Debit';
$lang['credit'] = 'Credit';
$lang['journalentry_date'] ='Date';
$lang['journalentry_description'] ='Description';
$lang['journalentry_reference_no'] ='Reference #';
$lang['journalentry_reference_no_hint'] ='Auto-generated (JV-YYYY######). Counter resets each year.';
$lang['journalentry_document_no'] ='Document No.';
$lang['journalentry_document_no_hint'] ='Enter source document / voucher number';
$lang['journalentry_link_type'] ='Link To';
$lang['journalentry_link_entity'] ='Customer / Supplier / Loan / CBU / Member Account';
$lang['journalentry_link_none'] ='None (GL only)';
$lang['journalentry_link_customer'] ='Customer (AR)';
$lang['journalentry_link_supplier'] ='Supplier (AP)';
$lang['journalentry_link_loan'] ='Member Loan';
$lang['journalentry_link_cbu'] ='CBU Account';
$lang['journalentry_link_savings'] ='Member Account (Savings)';
$lang['journalentry_link_select'] ='Select…';
$lang['journalentry_link_help'] ='Optional: link a line to a Customer, Supplier, Loan, CBU, or Member Savings Account so it appears on that sub-ledger after posting. Selecting a savings liability (MSO/Special), Loan Receivable, or Capital Build Up COA auto-offers the matching Link To and entity list (savings accounts grouped by Savings Type; loans filtered/grouped by loan product for that receivable). On approval, CBU- and savings-linked lines also update the member sub-ledger balance/statement. Customer/Supplier/Loan links do not update invoice or loan schedules — use those modules for operational payments.';
$lang['journalentry_account'] ='Account';
$lang['journalentry_account_description'] ='Description';
$lang['description'] ='Description'; // Generic description key for beginning balances
$lang['journalentry_credit'] ='Credit';
$lang['journalentry_debit'] ='Debit';
$lang['journalentry_total'] ='Total';
$lang['journalentry_tax'] ='Tax';
$lang['add_row'] ='Add Row';
$lang['record_addbtn'] ='Record Journal';

// Chart Type
$lang['chart_type_list'] = 'Chart Type List';
$lang['chart_type_create'] = 'Create Chart Type';
$lang['chart_type_edit'] = 'Edit Chart Type';
$lang['chart_type_name'] = 'Chart Type Name';
$lang['chart_type_account'] = 'Account Number';
$lang['chart_type'] = 'Chart Type';
$lang['chart_type_create_success'] = 'Chart Type created successfully';
$lang['chart_type_create_fail'] = 'Failed to create Chart Type';
$lang['chart_type_update_success'] = 'Chart Type updated successfully';
$lang['chart_type_update_fail'] = 'Failed to update Chart Type';
$lang['chart_type_delete_success'] = 'Chart Type deleted successfully';
$lang['chart_type_delete_fail_in_use'] = 'Cannot delete Chart Type. It is being used or has sub types associated with it.';
$lang['chart_type_account_exists'] = 'Account number already exists';

// Chart Sub Type
$lang['chart_sub_type_list'] = 'Chart Sub Type List';
$lang['chart_sub_type_create'] = 'Create Chart Sub Type';
$lang['chart_sub_type_edit'] = 'Edit Chart Sub Type';
$lang['chart_sub_type_name'] = 'Chart Sub Type Name';
$lang['chart_sub_type_account'] = 'Sub Account Number';
$lang['chart_sub_type_create_success'] = 'Chart Sub Type created successfully';
$lang['chart_sub_type_create_fail'] = 'Failed to create Chart Sub Type';
$lang['chart_sub_type_update_success'] = 'Chart Sub Type updated successfully';
$lang['chart_sub_type_update_fail'] = 'Failed to update Chart Sub Type';
$lang['chart_sub_type_delete_success'] = 'Chart Sub Type deleted successfully';
$lang['chart_sub_type_delete_fail_in_use'] = 'Cannot delete Chart Sub Type. It is being used in account charts.';
$lang['chart_sub_type_account_exists'] = 'Sub account number already exists for this chart type';

// Beginning Balances
$lang['beginning_balance_list'] = 'Beginning Balances';
$lang['beginning_balance_create'] = 'Create Beginning Balance';
$lang['beginning_balance_edit'] = 'Edit Beginning Balance';
$lang['beginning_balance_debit'] = 'Debit';
$lang['beginning_balance_credit'] = 'Credit';
$lang['beginning_balance_btncreate'] = 'Create Beginning Balance';
$lang['beginning_balance_create_success'] = 'Beginning balance created successfully';
$lang['beginning_balance_create_fail'] = 'Failed to create beginning balance';
$lang['beginning_balance_update_success'] = 'Beginning balance updated successfully';
$lang['beginning_balance_update_fail'] = 'Failed to update beginning balance';
$lang['beginning_balance_delete_success'] = 'Beginning balance deleted successfully';
$lang['beginning_balance_delete_fail'] = 'Failed to delete beginning balance';
$lang['beginning_balance_not_found'] = 'Beginning balance not found';
$lang['beginning_balance_already_exists'] = 'Beginning balance already exists for this fiscal year and account';
$lang['beginning_balance_account_not_found'] = 'Account not found in chart of accounts';
$lang['beginning_balance_amount_required'] = 'Either debit or credit amount must be greater than zero';
$lang['beginning_balance_posted'] = 'Posted';
$lang['beginning_balance_not_posted'] = 'Not Posted';
$lang['beginning_balance_post'] = 'Post to General Ledger';
$lang['beginning_balance_post_success'] = 'Beginning balance posted to General Ledger successfully';
$lang['beginning_balance_post_fail'] = 'Failed to post beginning balance to General Ledger';
$lang['beginning_balance_already_posted'] = 'This beginning balance has already been posted to General Ledger';
$lang['beginning_balance_cannot_delete_posted'] = 'Cannot delete beginning balance that has been posted to General Ledger';
$lang['beginning_balance_no_edit'] = 'Cannot edit posted balance';
$lang['beginning_balance_post_confirm'] = 'Are you sure you want to post this beginning balance to General Ledger? This action cannot be undone.';
$lang['beginning_balance_delete_confirm'] = 'Are you sure you want to delete this beginning balance?';
$lang['beginning_balance_select_fiscal_year'] = 'Please select a fiscal year to view beginning balances';
$lang['select_fiscal_year'] = 'Select Fiscal Year';
$lang['fiscal_year'] = 'Fiscal Year';
$lang['status'] = 'Status';
$lang['are_you_sure'] = 'Are you sure?';
$lang['yes_delete'] = 'Yes, delete it!';
$lang['cancel'] = 'Cancel';
$lang['button_view'] = 'View';
$lang['button_update'] = 'Update';
$lang['button_cancel'] = 'Cancel';
$lang['cash_disbursement_release_not_found'] = 'No pending loan release found for the selected payee.';
$lang['loan_release_loan'] = 'Loan Release';
$lang['cash_disbursement_loan_release_required'] = 'Please select a pending loan release.';
$lang['cash_disbursement_no_pending_releases'] = 'No Loan Release Pending records found.';
$lang['cash_disbursement_sl_link'] = 'Member subsidiary ledger';

// Loan beginning balances (referenced in finance views)
$lang['loan_beginning_balance_list'] = 'Loan Beginning Balances';

$lang['gl_close_books'] = 'Close Books';
$lang['gl_close_books_help'] = 'Lock the general ledger through a date. Journal entries, cash receipts/disbursements, beginning balances, and voids dated on or before that date are rejected. To reopen a period, move the close date backward or clear the lock.';
$lang['gl_close_books_as_of'] = 'Closed through';
$lang['gl_close_books_as_of_hint'] = 'Inclusive. Leave blank and save to fully reopen (or use Remove lock).';
$lang['gl_close_books_note'] = 'Note';
$lang['gl_close_books_note_hint'] = 'Optional reason (shown in history)';
$lang['gl_close_books_save'] = 'Save close date';
$lang['gl_close_books_clear'] = 'Remove lock';
$lang['gl_close_books_clear_confirm'] = 'Remove the books close date and allow posting to all dates again?';
$lang['gl_close_books_status_closed'] = 'Closed through %s';
$lang['gl_close_books_status_open'] = 'Books are open';
$lang['gl_close_books_by_fiscal_year'] = 'Close by fiscal year';
$lang['gl_close_books_by_fiscal_year_help'] = 'Sets the close date to that fiscal year’s end date. Later years stay open until you close them too.';
$lang['gl_close_books_close_year'] = 'Close through year end';
$lang['gl_close_books_year_closed'] = 'Closed';
$lang['gl_close_books_year_open'] = 'Open';
$lang['gl_close_books_fy_confirm'] = 'Close books through %s (%s)? Posting and voids on or before that date will be blocked.';
$lang['gl_close_books_history'] = 'Recent close changes';
$lang['gl_close_books_action'] = 'Action';
$lang['gl_close_books_when'] = 'When';
$lang['gl_close_books_invalid_date'] = 'Please enter a valid close date.';
$lang['gl_close_books_fail'] = 'Failed to save books close date.';
$lang['gl_books_closed_block'] = 'Books are closed through {date}. You cannot post, void, or change GL transactions on or before that date. A user with Close Books permission can reopen by moving the close date back.';
$lang['gl_books_closed_banner'] = 'Books are closed through {date}. Dates on or before this cannot be posted, voided, or changed.';

?>
