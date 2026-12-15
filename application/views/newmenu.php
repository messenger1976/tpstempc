<?php
$active = ($this->uri->segment(2)) ? $this->uri->segment(2) : 'X';
$activefunction = ($this->uri->segment(3)) ? $this->uri->segment(3) : 'X';
$company_info = function_exists('company_info') ? company_info() : null;
$company_logo = ($company_info && isset($company_info->logo) && $company_info->logo !== '') ? $company_info->logo : 'logo.png';
$company_detail = function_exists('company_info_detail') ? company_info_detail() : null;
$company_brand = ($company_detail && isset($company_detail->name) && $company_detail->name !== '')
    ? $company_detail->name
    : (($company_info && isset($company_info->name) && $company_info->name !== '') ? $company_info->name : lang('app_name'));
$current_user_data = function_exists('current_user') ? current_user() : null;
$current_member_id = ($current_user_data && isset($current_user_data->member_id)) ? $current_user_data->member_id : '';
?>
<div class="sidebar-collapse">
    <ul class="nav metismenu" id="side-menu">
        <li class="nav-header">
            <div class="dropdown profile-element">
                <span>
                    <img alt="<?php echo htmlspecialchars($company_brand, ENT_QUOTES, 'UTF-8'); ?>" src="<?php echo base_url(); ?>logo/<?php echo htmlspecialchars($company_logo, ENT_QUOTES, 'UTF-8'); ?>" />
                </span>
                <span class="brand-name"><?php echo htmlspecialchars($company_brand, ENT_QUOTES, 'UTF-8'); ?></span>
                <span class="brand-tag">Cooperative Portal</span>
            </div>
            <div class="logo-element">
                <?php echo lang('app_name'); ?>
            </div>
        </li>
        
        
        <li class="<?php echo ($active == 'X' ? 'active' : ''); ?>">
            <a href="<?php echo site_url($this->lang->lang()); ?>"><i class="fa fa-th-large"></i> <span class="nav-label">Dashboards</span></a>

        </li>
        <li class="<?php echo ($active == 'calculator' ? 'active' : ''); ?>">
                <a href="<?php echo site_url($this->lang->lang() . '/calculator/index'); ?>"><i class="fa fa-delicious"></i> <span class="nav-label">Loan Calculator</span></a>

        </li>
        <li class="<?php echo ($active == 'collector_map' ? 'active' : ''); ?>">
                <a href="<?php echo site_url(current_lang() . '/collector_map/index'); ?>"><i class="fa fa-map-marker"></i> <span class="nav-label">Collector Map</span></a>
        </li>        
        <?php
        if(!is_resseller()){ 
        if (!$this->ion_auth->in_group('Members')) {
            if (access_module(1)) {
                ?>
                <li class="<?php echo ($active == 'member' ? 'active' : ''); ?>">
                    <a href="#"><i class="fa fa-user-md"></i> <span class="nav-label"><?php echo lang('members_home'); ?></span><span class="fa arrow"></span></a>
                    <ul class="nav nav-second-level">
                        <?php if (has_role(1, 'Register_new_member')) { ?>
                            <li class="<?php echo ($activefunction == 'new_member' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/member/new_member'); ?>"><?php echo lang('member_registration'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(1, 'Register_none_member')) { ?>
                            <li class="<?php echo ($activefunction == 'none_member' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/member/none_member'); ?>"><?php echo lang('member_none_registration'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(1, 'View_member_list')) { ?>
                            <li class="<?php echo ($activefunction == 'member_list' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/member/member_list'); ?>"><?php echo lang('member_list'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(1, 'View_membership_documents')) { ?>
                            <?php /* Member's PDS / Application for Membership / Subscription Agreement.
                                     Served by the membership_documents controller; the $active test is
                                     forward-looking (no controller sets $active today, so no menu entry
                                     highlights - existing behaviour, not specific to this link). */ ?>
                            <li class="<?php echo ($active == 'membership_documents' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/membership_documents/page'); ?>"><?php echo lang('member_membership_documents'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(1, 'Manage_member_group')) { ?>
                            <li class="<?php echo ($activefunction == 'add_group' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/member/add_group'); ?>"><?php echo lang('member_add_group'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(1, 'View_member_group')) { ?>
                            <li class="<?php echo ($activefunction == 'member_group_list' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/member/member_group_list'); ?>"><?php echo lang('member_group_list'); ?></a></li>
                        <?php } ?>
                             <?php if (has_role(1, 'View_member_current_state')) { ?>
                            <li class="<?php echo ($activefunction == 'member_current_state' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/member/member_current_state'); ?>"><?php echo lang('member_current_state'); ?></a></li>
                        <?php } ?>
                    </ul>
                </li>

            <?php } ?>
            <?php if (access_module(12)) { ?>

                <li class="<?php echo ($active == 'mortuary' ? 'active' : ''); ?>">
                    <a href="#"><i class="fa fa-folder"></i> <span class="nav-label"><?php echo lang('page_mortuary'); ?></span><span class="fa arrow"></span></a>
                    <ul class="nav nav-second-level">
                        <?php if (has_role(12, 'mortuary_master_list')) { ?>
                            <li class="<?php echo ($activefunction == 'mortuary_master_list' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/mortuary/mortuary_master_list'); ?>"><?php echo lang('mortuary_master_list'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(12, 'Create_mortuary_account')) { ?>
                            <li class="<?php echo ($activefunction == 'mortuary_account_list' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/mortuary/mortuary_account_list'); ?>"><?php echo lang('mortuary_account_list'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(12, 'Deposit_Withdrawal')) { ?>
                            <li class="<?php echo ($activefunction == 'mortuary_payment' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/mortuary/mortuary_payment'); ?>"><?php echo lang('mortuary_payment'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(12, 'Mortuary_transaction')) { ?>
                            <li class="<?php echo ($activefunction == 'mortuary_transaction' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/mortuary/mortuary_transaction'); ?>"><?php echo lang('mortuary_transaction'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(12, 'automatic_mortuary_process')) { ?>
                            <li class="<?php echo ($activefunction == 'automatic_mortuary_process' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/mortuary/automatic_mortuary_process'); ?>"><?php echo 'Automatic Payment'; ?></a></li>
                        <?php } ?>
                        
                    </ul>
                </li>

            <?php } ?>

            <?php if (access_module(2)) { ?>

                <li class="<?php echo ($active == 'contribution' ? 'active' : ''); ?>">
                    <a href="#"><i class="fa fa-folder"></i> <span class="nav-label"><?php echo lang('page_contribution'); ?></span><span class="fa arrow"></span></a>
                    <ul class="nav nav-second-level">
                        <?php if (has_role(2, 'Contribution_setting')) { ?>
                            <li class="<?php echo (($activefunction == 'contribute_setting' || $activefunction == 'contribute_setting_create') ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/contribution/contribute_setting'); ?>"><?php echo lang('contribute_setting'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(2, 'Contribution_masterfile_list')) { ?>
                            <li class="<?php echo ($activefunction == 'masterfile_list' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/contribution/masterfile_list'); ?>"><?php echo lang('contribution_masterfile_list'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(2, 'Contribution_payment')) { ?>
                            <li class="<?php echo ($activefunction == 'contribution_payment' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/contribution/contribution_payment'); ?>"><?php echo lang('contribution_payment'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(2, 'Contribution_transaction')) { ?>
                            <li class="<?php echo ($activefunction == 'contribution_transaction' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/contribution/contribution_transaction'); ?>"><?php echo lang('contribution_transaction'); ?></a></li>
                        <?php } ?>
                        <?php if ($this->ion_auth->is_admin()) { ?>
                            <li class="<?php echo (($activefunction == 'cbu_beginning_balance_list' || $activefunction == 'tag_cbu_bb_as_of' || $activefunction == 'post_cbu_bb_to_gl') ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/contribution/cbu_beginning_balance_list'); ?>"><?php echo lang('cbu_beginning_balance_list'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(2, 'automatic_contribution_process')) { ?>
                           <!-- <li class="<?php echo ($activefunction == 'automatic_contribution_process' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/contribution/automatic_contribution_process'); ?>"><?php echo 'Automatic Payment'; ?></a></li>-->
                        <?php } ?>
                    </ul>
                </li>

            <?php } ?>

            <?php if (access_module(3)) { ?>
                <li class="<?php echo ($active == 'saving' ? 'active' : ''); ?>">
                    <a href="#"><i class="fa fa-credit-card"></i> <span class="nav-label"><?php echo lang('page_saving'); ?></span><span class="fa arrow"></span></a>
                    <ul class="nav nav-second-level">
                        <?php if (has_role(3, 'saving_account_list')) { ?>
                            <li class="<?php echo ($activefunction == 'saving_account_listing' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/saving/saving_account_listing'); ?>"><?php echo lang('saving_account_list'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(3, 'Create_saving_account')) { ?>
                            <li class="<?php echo ($activefunction == 'create_saving_account' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/saving/create_saving_account'); ?>"><?php echo lang('create_saving_account'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(3, 'Deposit_Withdrawal')) { ?>
                            <li class="<?php echo ($activefunction == 'credit_debit' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/saving/credit_debit'); ?>"><?php echo lang('saving_account_credit_debit'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(3, 'Savings_transactions')) { ?>
                            <li class="<?php echo ($activefunction == 'transaction_search' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/saving/transaction_search'); ?>"><?php echo lang('saving_transaction_search'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(3, 'Interest_posting')) { ?>
                            <li class="<?php echo (($activefunction == 'interest_posting' || $activefunction == 'interest_posting_history') ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/saving/interest_posting'); ?>"><?php echo lang('interest_posting'); ?></a></li>
                        <?php } ?>
                        <?php if ($this->ion_auth->is_admin()) { ?>
                            <li class="<?php echo (($activefunction == 'savings_beginning_balance_list' || $activefunction == 'create_savings_beginning_balance') ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/saving/savings_beginning_balance_list'); ?>"><?php echo lang('savings_beginning_balance_list'); ?></a></li>
                        <?php } ?>
                    </ul>
                </li>

            <?php } ?>

            <?php if (access_module(4)) { ?>
                <li class="<?php echo ($active == 'share' ? 'active' : ''); ?>">
                    <a href="#"><i class="fa fa-suitcase"></i> <span class="nav-label"><?php echo lang('page_share'); ?></span><span class="fa arrow"></span></a>
                    <ul class="nav nav-second-level">
                        <?php if (has_role(4, 'Buy_shares')) { ?>
                            <li class="<?php echo ($activefunction == 'share_buy' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/share/share_buy'); ?>"><?php echo lang('share_buy'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(4, 'Refund_shares')) { ?>
                            <li class="<?php echo ($activefunction == 'refund_share' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/share/refund_share'); ?>"><?php echo lang('refund_share'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(4, 'Share_transaction')) { ?>
                            <li class="<?php echo ($activefunction == 'share_transaction_search' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/share/share_transaction_search'); ?>"><?php echo lang('share_transaction_search'); ?></a></li>
                        <?php } ?>
                        <?php if ($this->ion_auth->is_admin() || has_role(4, 'Share_beginning_balance')) { ?>
                            <li class="<?php echo ($this->uri->segment(1) == 'share_bb' || $this->uri->segment(2) == 'share_bb' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/share_bb'); ?>">Beginning Balances</a></li>
                        <?php } ?>

                    </ul>
                </li>

            <?php } ?>

            <?php if (access_module(5)) { ?>
                <li class="<?php echo (($active == 'loan' || $active == 'cic') ? 'active' : ''); ?>">
                    <a href="#"><i class="fa fa-book"></i> <span class="nav-label"><?php echo lang('page_loan'); ?></span><span class="fa arrow"></span></a>
                    <ul class="nav nav-second-level">
                        <?php if (has_role(5, 'View_loan_list')) { ?>
                            <li class="<?php echo ($activefunction == 'loan_viewlist' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/loan/loan_viewlist'); ?>"><?php echo lang('loan_viewlist'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(5, 'Create_new_loan')) { ?>
                            <li class="<?php echo ($activefunction == 'loan_application' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/loan/loan_application'); ?>"><?php echo lang('loan_application'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(5, 'Evaluate_loan')) { ?>
                            <li class="<?php echo ($activefunction == 'loan_evaluation' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/loan/loan_evaluation'); ?>"><?php echo lang('loan_evaluation'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(5, 'Approve_loan')) { ?>
                            <li class="<?php echo ($activefunction == 'loan_approval' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/loan/loan_approval'); ?>"><?php echo lang('loan_approval'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(5, 'Disburse_loan')) { ?>
                            <li class="<?php echo ($activefunction == 'loan_disbursement' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/loan/loan_disbursement'); ?>"><?php echo lang('loan_disbursement'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(5, 'Loan_repayment')) { ?>
                            <li class="<?php echo ($activefunction == 'loan_repayment' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/loan/loan_repayment'); ?>"><?php echo lang('loan_repayment'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(5, 'Loan_waiver_approval') || (function_exists('can_approve_waivers') && can_approve_waivers())) { ?>
                            <li class="<?php echo ($activefunction == 'loan_waiver_list' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/loan/loan_waiver_list'); ?>"><?php echo lang('loan_waiver_list_title'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(5, 'Loan_beginning_balances')) { ?>
                            <li class="<?php echo (($activefunction == 'loan_beginning_balance_list' || $activefunction == 'loan_beginning_balance_create' || $activefunction == 'loan_beginning_balance_activate') ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/loan/loan_beginning_balance_list'); ?>"><?php echo lang('loan_beginning_balance_list'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(5, 'Export_CIC')) { ?>
                            <li class="<?php echo (($active == 'cic') ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/cic/index'); ?>"><?php echo lang('cic_export_menu'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(5, 'Online_loan_payments') || $this->ion_auth->is_admin()) { ?>
                            <li class="<?php echo ($active == 'member_app' && $activefunction == 'payments' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/member_app/payments'); ?>">Online Loan Payments</a></li>
                        <?php } ?>
                        <?php if (has_role(1, 'Member_app_access') || $this->ion_auth->is_admin()) { ?>
                            <li class="<?php echo ($active == 'member_app' && $activefunction == 'access' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/member_app/access'); ?>">Member App Access</a></li>
                        <?php } ?>
                        <?php if (has_role(5, 'automatic_repayment_process')) { ?>
                           <!-- <li class="<?php echo ($activefunction == 'automatic_repayment_process' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/loan/automatic_repayment_process'); ?>"><?php echo 'Automatic Loan Repayment'; ?></a></li>-->
                        <?php } ?>
                    </ul>
                </li>

            <?php } ?>



            <?php if (can_access_cashiering()) { ?>
                <li class="<?php echo (($active == 'cashiering') ? 'active' : ''); ?>">
                    <a href="#"><i class="fa fa-money"></i> <span class="nav-label">Cashiering</span><span class="fa arrow"></span></a>
                    <ul class="nav nav-second-level">
                        <li class="<?php echo ($activefunction == 'dashboard' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/cashiering/dashboard'); ?>">Dashboard</a></li>
                        <li class="<?php echo ($activefunction == 'cash_count_sheet' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/cashiering/cash_count_sheet'); ?>">Cash Count Sheet</a></li>
                        <li class="<?php echo ($activefunction == 'cash_receipt_list' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/cash_receipt/cash_receipt_list'); ?>">Cash Receipts</a></li>
                        <li class="<?php echo ($activefunction == 'cash_disbursement_list' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/cash_disbursement/cash_disbursement_list'); ?>">Cash Disbursements</a></li>
                    </ul>
                </li>
            <?php } ?>

            <?php if (access_module(6)) { ?>

                <li class="<?php echo (($active == 'finance' || $active == 'customer' || $active == 'supplier' || $active == 'cash_receipt' || $active == 'cash_disbursement' || $active == 'ar') ? 'active' : ''); ?>">
                    <a href="#"><i class="fa fa-dollar"></i> <span class="nav-label"><?php echo lang('page_finance'); ?></span><span class="fa arrow"></span></a>
                    <ul class="nav nav-second-level">
                        <?php if (has_role(6, 'Manage_account_chart')) { ?>
                            <li class="<?php echo ($activefunction == 'finance_account_list' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/finance/finance_account_list'); ?>"><?php echo lang('finance_account_list'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(6, 'Manage_chart_type')) { ?>
                            <li class="<?php echo ($activefunction == 'chart_type_list' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/finance/chart_type_list'); ?>"><?php echo lang('chart_type_list'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(6, 'Manage_chart_sub_type')) { ?>
                            <li class="<?php echo ($activefunction == 'chart_sub_type_list' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/finance/chart_sub_type_list'); ?>"><?php echo lang('chart_sub_type_list'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(6, 'Manage_beginning_balance')) { ?>
                            <li class="<?php echo ($activefunction == 'beginning_balance_list' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/finance/beginning_balance_list'); ?>"><?php echo lang('beginning_balance_list'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(6, 'View_cash_receipt')) { ?>
                            <li class="<?php echo ($activefunction == 'cash_receipt_list' || $active == 'cash_receipt' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/cash_receipt/cash_receipt_list'); ?>"><?php echo lang('cash_receipt_list'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(6, 'View_cash_disbursement')) { ?>
                            <li class="<?php echo ($activefunction == 'cash_disbursement_list' || $active == 'cash_disbursement' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/cash_disbursement/cash_disbursement_list'); ?>"><?php echo lang('cash_disbursement_list'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(6, 'View_journal_entry')) { ?>
                            <li class="<?php echo ($activefunction == 'journal_entry_list' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/finance/journal_entry_list'); ?>"><?php echo lang('journal_entry_list'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(6, 'Manage_customer')) { ?>
                            <li class="<?php echo ($activefunction == 'customerlist' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/customer/customerlist'); ?>"><?php echo lang('customer'); ?></a></li>
                        <?php } ?>
                        <?php /* Accounts Receivable - carried over from the old menu.php so nothing is
                                 lost. NOTE: the 'View_AR' permission does not exist in the role or
                                 access_level tables, so this renders for nobody today. */ ?>
                        <?php if (has_role(6, 'View_AR')) { ?>
                            <li class="<?php echo ($activefunction == 'ar_balances' || $activefunction == 'ar_ledger' || $activefunction == 'ar_aging' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/ar/ar_balances'); ?>"><?php echo lang('ar_module_title'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(6, 'Create_sales_quote')) { ?>
                            <li class="<?php echo ($activefunction == 'customersales_quote_list' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/customer/customersales_quote_list'); ?>"><?php echo lang('customersales_quote'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(6, 'Create_sales_invoice')) { ?>
                            <li class="<?php echo ($activefunction == 'customersales_invoice_list' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/customer/customersales_invoice_list'); ?>"><?php echo lang('customersales_invoice'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(6, 'Manage_supplier')) { ?>
                            <li class="<?php echo ($activefunction == 'supplier_list' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/supplier/supplier_list'); ?>"><?php echo lang('supplier_list'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(6, 'Create_purchase_orders')) { ?>
                            <li class="<?php echo ($activefunction == 'supplier_purchase_order' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/supplier/supplier_purchase_order'); ?>"><?php echo lang('supplier_purchase_order'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(6, 'Create_purchase_invoice')) { ?>
                            <li class="<?php echo ($activefunction == 'supplier_purchase_invoice' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/supplier/supplier_purchase_invoice'); ?>"><?php echo lang('supplier_purchase_invoice'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(6, 'Journal_entry')) { ?>
                            <li class="<?php echo ($activefunction == 'journalentry' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/finance/journalentry'); ?>"><?php echo lang('journalentry'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(6, 'Review_journal_entry')) { ?>
                            <li class="<?php echo ($activefunction == 'journal_entry_review' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/finance/journal_entry_review'); ?>"><i class="fa fa-check-circle"></i> <?php echo lang('journal_entry_review'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(6, 'Void_transactions')) { ?>
                            <li class="<?php echo ($activefunction == 'void_transactions' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/finance/void_transactions'); ?>"><i class="fa fa-undo"></i> <?php echo lang('void_transactions'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(6, 'Close_books') || $this->ion_auth->is_admin()) { ?>
                            <li class="<?php echo ($activefunction == 'close_books' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/finance/close_books'); ?>"><i class="fa fa-lock"></i> <?php echo lang('gl_close_books'); ?></a></li>
                        <?php } ?>
                    </ul>
                </li>

            <?php } ?>

            <?php if (access_module(7)) { ?>
                <li class="<?php echo ((($active == 'report') || ($active == 'report_loan') || ($active == 'report_share') || ($active == 'report_member') || ($active == 'report_saving') || ($active == 'report_contribution')) ? 'active' : ''); ?>">
                    <a href="<?php echo site_url(current_lang() . '/report/index'); ?>"><i class="fa fa-print"></i> <span class="nav-label"><?php echo lang('page_report'); ?></span></a>

                </li>
            <?php } ?>

            <?php if (access_module(8)) { ?>
                <li class="<?php echo ($active == 'sms' ? 'active' : ''); ?>">
                    <a href="#"><i class="fa fa-envelope"></i> <span class="nav-label"><?php echo 'Messaging'; ?></span><span class="fa arrow"></span></a>
                    <ul class="nav nav-second-level">

                        <li class="<?php echo ($activefunction == 'senderid' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/sms/senderid'); ?>"><?php echo 'Sender ID'; ?></a></li>
                        <li class="<?php echo ($activefunction == 'group_list' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/sms/group_list'); ?>"><?php echo 'Contact Groups'; ?></a></li>
                        <li class="<?php echo ($activefunction == 'contact_list' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/sms/contact_list'); ?>"><?php echo 'Contact List'; ?></a></li>
                        <li class="<?php echo ($activefunction == 'sendSMS' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/sms/sendSMS'); ?>">Send SMS to Group</a></li>
                        <li class="<?php echo ($activefunction == 'loanremainder' ? 'active' : ''); ?>"><a href="#">Loan Reminders</a></li>
                    </ul>
                </li>

            <?php } ?>

            <?php if (access_module(9)) { ?>
                <li class="<?php echo (($active == 'setting' || $active == 'backup' || $active == 'activity_log' || $active == 'map_location') ? 'active' : ''); ?>">
                    <a href="#"><i class="fa fa-cogs"></i> <span class="nav-label"><?php echo lang('setting_account'); ?></span><span class="fa arrow"></span></a>
                    <ul class="nav nav-second-level">
                      <!--<li class="<?php echo ($activefunction == 'client_account' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/setting/client_account');         ?>"><?php echo lang('setting_addaccount');         ?></a></li>
                        <li class="<?php echo ($activefunction == 'clientaccount_list' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/setting/clientaccount_list');         ?>"><?php echo lang('seting_clientaccountlist');         ?></a></li>-->
                        <?php if (has_role(9, 'Manage_company_information')) { ?>
                            <li class="<?php echo ($activefunction == 'companyinfo_view' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/setting/companyinfo_view'); ?>"><?php echo lang('seting_accountinfo'); ?></a></li>
                        <?php } ?>
                        <?php if (can_manage_map_locations()) { ?>
                            <li class="<?php echo ($active == 'map_location' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/map_location/index'); ?>">Map Locations</a></li>
                        <?php } ?>
                        <?php if (has_role(9, 'Share_settings')) { ?>
                            <li class="<?php echo ($activefunction == 'share_setup' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/setting/share_setup'); ?>"><?php echo lang('setting_share_setup'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(9, 'Mortuary_settings')) { ?>
                            <li class="<?php echo ($activefunction == 'mortuary_setup' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/setting/mortuary_setup'); ?>"><?php echo lang('setting_mortuary_setup'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(9, 'Manage_saving_account_type')) { ?>
                            <li class="<?php echo ($activefunction == 'saving_account_typelist' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/setting/saving_account_typelist'); ?>"><?php echo lang('saving_account_typelist'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(9, 'Contributions_setting')) { ?>
                            <li class="<?php echo ($activefunction == 'contribution_minimum' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/setting/contribution_minimum'); ?>"><?php echo lang('contribution_minimum_setting'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(9, 'Manage_sales_purchase_items')) { ?>
                            <li class="<?php echo ($activefunction == 'items_invoice' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/setting/items_invoice'); ?>"><?php echo lang('items_invoice'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(9, 'Manage_tax_code')) { ?>
                            <li class="<?php echo ($activefunction == 'tax_code_list' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/setting/tax_code_list'); ?>"><?php echo lang('tax_code_list'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(9, 'Global_settings')) { ?>
                            <li class="<?php echo ($activefunction == 'global_setting' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/setting/global_setting'); ?>"><?php echo lang('global_setting'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(9, 'Manage_loan_product')) { ?>
                            <li class="<?php echo ($activefunction == 'loan_product_list' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/setting/loan_product_list'); ?>"><?php echo lang('loan_product_list'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(9, 'Manage_payment_method') || $this->ion_auth->is_admin()) { ?>
                            <li class="<?php echo ($activefunction == 'payment_method_list' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/setting/payment_method_list'); ?>"><?php echo lang('payment_method_list'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(9, 'Paymongo_settings') || $this->ion_auth->is_admin()) { ?>
                            <li class="<?php echo ($active == 'member_app' && $activefunction == 'settings' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/member_app/settings'); ?>">Member App &amp; PayMongo</a></li>
                        <?php } ?>
                        <?php /* Carried over from the old menu.php (it was dashboard-only before). */ ?>
                        <?php if ($this->ion_auth->is_admin()) { ?>
                            <li class="<?php echo ($activefunction == 'fiscal_year_list' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/setting/fiscal_year_list'); ?>"><?php echo lang('fiscal_year_list'); ?></a></li>
                        <?php } ?>
                        <?php if ($this->ion_auth->is_admin()) { ?>
                            <li class="<?php echo ($activefunction == 'smtp_settings' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/setting/smtp_settings'); ?>"><i class="fa fa-envelope"></i> <?php echo lang('smtp_settings_menu'); ?></a></li>
                        <?php } ?>
                        
                            <li class="<?php echo ($activefunction == 'mobile_notification' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/setting/mobile_notification'); ?>"><?php echo 'Mobile Notification'; ?></a></li>
                        
                        <?php if ($this->ion_auth->is_admin()) { ?>
                            <li class="<?php echo (($active == 'activity_log' || $activefunction == 'index' || $activefunction == 'view') ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/activity_log/index'); ?>"><i class="fa fa-history"></i> Activity Logs</a></li>
                        <?php } ?>

                        <?php if ($this->ion_auth->is_admin()) { ?>
                            <li class="<?php echo ($active == 'backup' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/backup/index'); ?>"><i class="fa fa-database"></i> Database Backup</a></li>
                        <?php } ?>
                      
                    </ul>
                </li>

            <?php } ?>

            <?php if (access_module(10)) { ?>
                <li class="<?php echo ($active == 'auth' ? 'active' : ''); ?>">
                    <a href="#"><i class="fa fa-users"></i> <span class="nav-label"><?php echo lang('user_manager'); ?></span><span class="fa arrow"></span></a>
                    <ul class="nav nav-second-level">
                        <?php if (has_role(10, 'Create_user_group')) { ?>
                            <li class="<?php echo ($activefunction == 'create_group' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/auth/create_group') ?>"><?php echo lang('create_group_title'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(10, 'View_users_group')) { ?>
                            <li class="<?php echo ($activefunction == 'grouplist' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/auth/grouplist') ?>"><?php echo lang('view_group_list'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(10, 'Create_users')) { ?>
                            <li class="<?php echo ($activefunction == 'create_user' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/auth/create_user') ?>"><?php echo lang('account_creation_new'); ?></a></li>
                        <?php } ?>
                        <?php if (has_role(10, 'View_users')) { ?>
                            <li class="<?php echo ($activefunction == 'index' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/auth/index') ?>"><?php echo lang('user_manager_list'); ?></a></li>
                        <?php } ?>
                    </ul>
                </li>
            <?php } ?>
                
                
                <li class="<?php echo ($active == 'import' ? 'active' : ''); ?>">
                    <a href="#"><i class="fa fa-book"></i> <span class="nav-label"><?php echo 'Data Migration'; ?></span><span class="fa arrow"></span></a>
                    <ul class="nav nav-second-level">
                            <li class="<?php echo ($activefunction == 'import_member' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/import/import_member') ?>"><?php echo 'Import Member'; ?></a></li>
                            <li class="<?php echo ($activefunction == 'import_mortuary' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/import/import_mortuary') ?>"><?php echo 'Import Member Mortuary'; ?></a></li>
                            <li class="<?php echo ($activefunction == 'import_contribution' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/import/import_contribution') ?>"><?php echo 'Import Member Contributions'; ?></a></li>
                            <li class="<?php echo ($activefunction == 'import_share' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/import/import_share') ?>"><?php echo 'Import Member Share'; ?></a></li>
                            <li class="<?php echo ($activefunction == 'import_loan' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/import/import_loan') ?>"><?php echo 'Import Loan Information'; ?></a></li>
                            <li class="<?php echo ($activefunction == 'import_repayment' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/import/import_repayment') ?>"><?php echo 'Import Loan Repayment Schedule'; ?></a></li>
                            <li class="<?php echo ($activefunction == 'import_repay_trans' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/import/import_repay_trans') ?>"><?php echo 'Import Loan Repayment Transactions'; ?></a></li>
                        
                        
                    </ul>
                </li>
               
                
                
                

        <?php } else { ?>
            <li class="<?php echo ($active == 'loan' ? 'active' : ''); ?>">
                <a href="#"><i class="fa fa-book"></i> <span class="nav-label"><?php echo lang('page_loan'); ?></span><span class="fa arrow"></span></a>
                <ul class="nav nav-second-level">

                    <li class="<?php echo ($activefunction == 'loan_viewlist' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/loan/member_loan_list'); ?>"><?php echo lang('loan_viewlist'); ?></a></li>


                    <li class="<?php echo ($activefunction == 'loan_application' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/loan/loan_application'); ?>"><?php echo lang('loan_application'); ?></a></li>
                    <li class="<?php echo ($activefunction == 'loan_guarantor_request' ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/loan/loan_guarantor_request'); ?>"><?php echo 'Loan guarantor request'; ?></a></li>


                </ul>
            </li>
            <li class="<?php echo ($active == 'report_member' ? 'active' : ''); ?>">
                <a href="<?php echo site_url($this->lang->lang() . '/report_member/member_profile/?member=' . $current_member_id); ?>"><i class="fa fa-user-md"></i> <span class="nav-label">Profile</span></a>

            </li>
            <li class="<?php echo ($active == 'report_contribution' ? 'active' : ''); ?>">
                <a href="<?php echo site_url($this->lang->lang() . '/report_contribution/contribution_report/2'); ?>"><i class="fa fa-suitcase"></i> <span class="nav-label">Member Contribution</span></a>

            </li>
            <li class="<?php echo ($active == 'report_share' ? 'active' : ''); ?>">
                <a href="<?php echo site_url($this->lang->lang() . '/report_share/share_report/2'); ?>"><i class="fa fa-share"></i> <span class="nav-label">Member Shares</span></a>

            </li>
            <li class="<?php echo ($activefunction == 'repayment_schedule' ? 'active' : ''); ?>">
                <a href="<?php echo site_url($this->lang->lang() . '/report_loan/repayment_schedule'); ?>"><i class="fa fa-book"></i> <span class="nav-label">Loan Repayment schedule</span></a>

            </li>
            <li class="<?php echo ($activefunction == 'loan_statement' ? 'active' : ''); ?>">
                <a href="<?php echo site_url($this->lang->lang() . '/report_loan/loan_statement'); ?>"><i class="fa fa-delicious"></i> <span class="nav-label">Loan Statement</span></a>

            </li>


        <?php } 
        
        
        
        
        //end of not reseller
        }
        ?>


        <?php if (is_resseller()) { ?>
            <li class="<?php echo ($active == 'account' ? 'active' : ''); ?>">
                <a href="#"><i class="fa fa-cogs"></i> <span class="nav-label"><?php echo lang('client_account'); ?></span><span class="fa arrow"></span></a>
                <ul class="nav nav-second-level">
                    <?php if (is_super_user()) { ?>
                        <li class="<?php echo (($activefunction == 'reseller_account' || $activefunction == 'create_resseller_account' ) ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/account/reseller_account'); ?>"><?php echo lang('reseller_account_list'); ?></a></li>
                    <?php } ?>
                        
                        <li class="<?php echo ($activefunction == 'client_account_create'   ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/account/client_account_create'); ?>"><?php echo lang('myclient_religion_structure'); ?></a></li>
<li class="<?php echo (($activefunction == 'myclients_list')  ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/account/myclients_list'); ?>"><?php echo lang('myclients_list'); ?></a></li>
                        
                        <!--<li class="<?php //echo (($activefunction == 'client_account_create' || $activefunction == 'myclients_list' )  ? 'active' : ''); ?>"><a href="<?php echo site_url(current_lang() . '/setting/companyinfo_view'); ?>"><?php echo lang('myclients_list'); ?></a></li>-->
                 
                        
                </ul>
            </li>

        <?php } ?>
        <li class="<?php echo ($active == 'auth' ? 'active' : ''); ?>">
            <a href="<?php echo site_url($this->lang->lang() . '/auth/change_password'); ?>"><i class="fa fa-paw"></i> <span class="nav-label">Change Password</span></a>

        </li>
    </ul>

</div>