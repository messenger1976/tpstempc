<?php
$s = $report['summary'];
$gl = $report['gl'];
$cc = $report['crosscheck'];
$money = function ($n) { return number_format((float) $n, 2); };
?>
<div class="row"><div class="col-lg-12">
  <div style="text-align:center;">
    <h3 style="padding:0;margin:0;"><strong>Member Share Balance</strong></h3>
    <h4 style="padding:0;margin:0;"><strong>As of <?php echo date('F d, Y', strtotime($report['as_of'])); ?></strong></h4>
    <div style="font-size:11px;"><?php echo htmlspecialchars($reportinfo->description, ENT_QUOTES, 'UTF-8'); ?> &middot; Cost per share <?php echo $money($report['cost']); ?>
      &middot; <?php echo $opts['members'] === 'all' ? 'All members' : 'Active members only'; ?><?php echo $opts['hide_zero'] ? ' &middot; zero balances hidden' : ''; ?></div>
  </div>
  <br/>
  <table cellpadding="3" cellspacing="0" style="width:100%; border-collapse:collapse; font-size:11px; margin-bottom:8px;">
    <tr>
      <td style="border:1px solid #999;"><strong>Members:</strong> <?php echo (int) $s['members']; ?></td>
      <td style="border:1px solid #999;"><strong>Total shares:</strong> <?php echo number_format($s['shares']); ?></td>
      <td style="border:1px solid #999;"><strong>Paid-up:</strong> <?php echo $money($s['paid_up']); ?></td>
      <td style="border:1px solid #999;"><strong>Deposit:</strong> <?php echo $money($s['deposit']); ?></td>
      <td style="border:1px solid #999;"><strong>Grand total:</strong> <?php echo $money($s['total']); ?></td>
    </tr>
  </table>
  <table cellpadding="3" cellspacing="0" style="width:100%; border-collapse:collapse; font-size:11px;">
    <thead>
      <tr>
        <th style="border-bottom:1px solid #000; text-align:left;">No.</th>
        <th style="border-bottom:1px solid #000; text-align:left;">Member ID</th>
        <th style="border-bottom:1px solid #000; text-align:left;">Member Name</th>
        <th style="border-bottom:1px solid #000; text-align:right;">No. of Shares</th>
        <th style="border-bottom:1px solid #000; text-align:right;">Paid-up Share Amount</th>
        <th style="border-bottom:1px solid #000; text-align:right;">Deposit on Shares</th>
        <th style="border-bottom:1px solid #000; text-align:right;">Total Share Capital</th>
        <th style="border-bottom:1px solid #000; text-align:left;">Last Transaction Date</th>
      </tr>
    </thead>
    <tbody>
    <?php $i = 1; foreach ($report['rows'] as $r) { ?>
      <tr>
        <td><?php echo $i++; ?></td>
        <td><?php echo htmlspecialchars($r['member_id'], ENT_QUOTES, 'UTF-8'); ?></td>
        <td><?php echo htmlspecialchars($r['name'], ENT_QUOTES, 'UTF-8'); ?><?php echo $r['inactive'] ? ' (inactive)' : ''; ?></td>
        <td style="text-align:right;"><?php echo number_format($r['shares']); ?></td>
        <td style="text-align:right;"><?php echo $money($r['paid_up']); ?></td>
        <td style="text-align:right;"><?php echo $money($r['deposit']); ?></td>
        <td style="text-align:right;"><?php echo $money($r['total']); ?></td>
        <td><?php echo $r['last_trans'] ? htmlspecialchars(substr($r['last_trans'], 0, 10), ENT_QUOTES, 'UTF-8') : ''; ?></td>
      </tr>
    <?php } ?>
      <tr>
        <td colspan="3" style="border-top:1px solid #000; border-bottom:3px double #000;"><strong>TOTAL (<?php echo (int) $s['members']; ?> members)</strong></td>
        <td style="text-align:right; border-top:1px solid #000; border-bottom:3px double #000;"><strong><?php echo number_format($s['shares']); ?></strong></td>
        <td style="text-align:right; border-top:1px solid #000; border-bottom:3px double #000;"><strong><?php echo $money($s['paid_up']); ?></strong></td>
        <td style="text-align:right; border-top:1px solid #000; border-bottom:3px double #000;"><strong><?php echo $money($s['deposit']); ?></strong></td>
        <td style="text-align:right; border-top:1px solid #000; border-bottom:3px double #000;"><strong><?php echo $money($s['total']); ?></strong></td>
        <td style="border-top:1px solid #000; border-bottom:3px double #000;"></td>
      </tr>
    </tbody>
  </table>
  <br/>
  <table cellpadding="3" cellspacing="0" style="width:100%; border-collapse:collapse; font-size:11px;">
    <tr><th colspan="4" style="text-align:left;">Reconciliation with the General Ledger as of <?php echo htmlspecialchars($report['as_of'], ENT_QUOTES, 'UTF-8'); ?></th></tr>
    <tr>
      <th style="border-bottom:1px solid #000; text-align:left;">GL account</th>
      <th style="border-bottom:1px solid #000; text-align:right;">GL balance</th>
      <th style="border-bottom:1px solid #000; text-align:right;">Sub-ledger</th>
      <th style="border-bottom:1px solid #000; text-align:right;">Difference</th>
    </tr>
    <tr><td>30130 Paid-up Share Capital</td><td style="text-align:right;"><?php echo $money($gl['paid_up_gl']['balance']); ?></td><td style="text-align:right;"><?php echo $money($s['paid_up']); ?></td><td style="text-align:right;"><?php echo $money($gl['paid_up_diff']); ?></td></tr>
    <tr><td>30300 Deposit for Share Capital Subscription</td><td style="text-align:right;"><?php echo $money($gl['deposit_gl']['balance']); ?></td><td style="text-align:right;"><?php echo $money($s['deposit']); ?></td><td style="text-align:right;"><?php echo $money($gl['deposit_diff']); ?></td></tr>
    <tr><td><strong>30130 + 30300 combined</strong></td><td style="text-align:right;"><strong><?php echo $money($gl['combined_gl']); ?></strong></td><td style="text-align:right;"><strong><?php echo $money($s['total']); ?></strong></td><td style="text-align:right;"><strong><?php echo $money($gl['combined_diff']); ?></strong></td></tr>
  </table>
  <?php if (!empty($gl['cbu_uses_30130'])) { ?>
    <div style="font-size:10px; margin-top:4px;">Note: 30130 is also the configured Capital Build-Up (CBU) account, so its balance includes CBU (CBU beginning balances posted to 30130 up to this date: <?php echo $money($gl['cbu_part_30130']); ?>). Use the combined line for an overall check.</div>
  <?php } ?>
  <?php if (!empty($cc['applicable'])) { ?>
    <div style="font-size:10px;">members_share cross-check: <?php echo $money($cc['total']); ?> vs ledger <?php echo $money($cc['ledger_total']); ?> (<?php echo $cc['matches'] ? 'matches' : 'differs by ' . $money($cc['diff']); ?>).</div>
  <?php } ?>
</div></div>
