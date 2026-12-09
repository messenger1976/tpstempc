<div class="row">
    <div class="col-lg-12">
        <div class="ibox">
            <div class="ibox-title">
                <h5>Entry Restructuring of Loans</h5>
            </div>
            <div class="ibox-content">
                <?php if (!empty($warning)) { ?>
                    <div class="alert alert-danger"><?php echo $warning; ?></div>
                <?php } ?>
                <p>
                    <?php echo lang('loan_restructure_issue_help'); ?>
                    <strong><?php echo htmlspecialchars($received_from, ENT_QUOTES, 'UTF-8'); ?></strong>,
                    <?php echo lang('loan_release_loan'); ?>
                    <strong><?php echo htmlspecialchars($loan->LID, ENT_QUOTES, 'UTF-8'); ?></strong>.
                    <?php echo lang('loan_restructure_cash_collected'); ?>
                    <strong><?php echo number_format((float) $cash_in, 2); ?></strong>.
                </p>
                <?php echo form_open(current_lang() . '/cash_receipt/loan_restructure/' . $loanid); ?>
                <input type="hidden" name="issue_restructure" value="1"/>
                <div class="row">
                    <div class="col-md-4">
                        <div class="form-group">
                            <label><?php echo lang('cash_receipt_no'); ?></label>
                            <input type="text" name="receipt_no" class="form-control" required
                                   value="<?php echo htmlspecialchars(set_value('receipt_no', $next_receipt_no), ENT_QUOTES, 'UTF-8'); ?>"/>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label><?php echo lang('cash_receipt_date'); ?></label>
                            <input type="text" name="receipt_date" class="form-control" required
                                   value="<?php echo htmlspecialchars(set_value('receipt_date', $default_date), ENT_QUOTES, 'UTF-8'); ?>"/>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label><?php echo lang('cash_receipt_payment_method'); ?></label>
                            <input type="text" class="form-control" readonly
                                   value="<?php echo htmlspecialchars(isset($release->payment_method) ? $release->payment_method : '', ENT_QUOTES, 'UTF-8'); ?>"/>
                        </div>
                    </div>
                </div>
                <div class="form-group">
                    <label><?php echo lang('cash_receipt_description'); ?></label>
                    <textarea name="description" class="form-control" rows="2" required><?php echo htmlspecialchars(set_value('description', 'Entry Restructuring of Loans'), ENT_QUOTES, 'UTF-8'); ?></textarea>
                </div>
                <table class="table table-bordered">
                    <thead>
                        <tr>
                            <th><?php echo lang('account_code'); ?></th>
                            <th><?php echo lang('description'); ?></th>
                            <th class="text-right"><?php echo lang('journalentry_debit'); ?></th>
                            <th class="text-right"><?php echo lang('journalentry_credit'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $total_debit = 0.0;
                        $total_credit = 0.0;
                        foreach ($lines as $line) {
                            $debit = isset($line['debit']) ? (float) $line['debit'] : 0.0;
                            $credit = isset($line['credit']) ? (float) $line['credit'] : 0.0;
                            $total_debit += $debit;
                            $total_credit += $credit;
                            $acct_code = isset($line['account']) ? (string) $line['account'] : '';
                            $acct_label = $acct_code;
                            if ($acct_code !== '' && function_exists('account_row_info')) {
                                $acct_info = account_row_info($acct_code);
                                if ($acct_info && !empty($acct_info->name)) {
                                    $acct_label = $acct_code . ' - ' . $acct_info->name;
                                }
                            }
                            ?>
                            <tr>
                                <td><?php echo htmlspecialchars($acct_label, ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?php echo htmlspecialchars(isset($line['description']) ? $line['description'] : '', ENT_QUOTES, 'UTF-8'); ?></td>
                                <td class="text-right"><?php echo $debit > 0 ? number_format($debit, 2) : ''; ?></td>
                                <td class="text-right"><?php echo $credit > 0 ? number_format($credit, 2) : ''; ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="2" class="text-right"><?php echo lang('total'); ?></th>
                            <th class="text-right"><?php echo number_format($total_debit, 2); ?></th>
                            <th class="text-right"><?php echo number_format($total_credit, 2); ?></th>
                        </tr>
                    </tfoot>
                </table>
                <button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> <?php echo lang('loan_restructure_issue_button'); ?></button>
                <a class="btn btn-default" href="<?php echo site_url(current_lang() . '/loan/loan_disburse_entry/' . $loanid); ?>"><?php echo lang('loan_restructure_back_worksheet'); ?></a>
                <?php echo form_close(); ?>
            </div>
        </div>
    </div>
</div>
