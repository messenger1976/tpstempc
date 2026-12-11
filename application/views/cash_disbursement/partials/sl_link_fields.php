<?php
$sl_savings = isset($sl_savings) ? (string) $sl_savings : '';
$sl_link_type = isset($sl_link_type) ? (string) $sl_link_type : '';
$sl_label = lang('cash_disbursement_sl_link');
if ($sl_label === false || $sl_label === '' || $sl_label === 'cash_disbursement_sl_link') {
    $sl_label = 'Member subsidiary ledger';
}
?>
<div class="sl-link-wrap" style="display:none;" data-savings="<?php echo htmlspecialchars($sl_savings, ENT_QUOTES, 'UTF-8'); ?>" data-link-type="<?php echo htmlspecialchars($sl_link_type, ENT_QUOTES, 'UTF-8'); ?>">
    <label class="control-label"><?php echo htmlspecialchars($sl_label, ENT_QUOTES, 'UTF-8'); ?></label>
    <select class="form-control savings-account-select" name="savings_account[]">
        <option value=""></option>
    </select>
    <input type="hidden" name="link_type[]" class="sl-link-type" value="<?php echo htmlspecialchars($sl_link_type, ENT_QUOTES, 'UTF-8'); ?>"/>
    <input type="hidden" name="line_member_pid[]" class="sl-line-pid" value=""/>
    <input type="hidden" name="line_member_id[]" class="sl-line-mid" value=""/>
    <p class="help-block sl-link-note" data-block="0" style="display:none;"></p>
</div>
