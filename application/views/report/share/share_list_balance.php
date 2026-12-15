<?php
$s = $report['summary'];
$gl = $report['gl'];
$cc = $report['crosscheck'];
$qs = function ($extra = array()) use ($opts) {
    $p = array(
        'as_of' => $opts['as_of'],
        'members' => $opts['members'],
        'hide_zero' => $opts['hide_zero'] ? '1' : '0',
        'sort' => $opts['sort'],
    );
    foreach ($extra as $k => $v) {
        $p[$k] = $v;
    }
    return '?' . http_build_query($p);
};
$base = current_lang() . '/report_share/';
$money = function ($n) { return number_format((float) $n, 2); };
?>
<style>
.sbr-wrap { padding: 20px 10px; }
.sbr-filters { background:#f8f9fb; border:1px solid #e7eaec; border-radius:4px; padding:10px 12px; margin-bottom:16px; }
.sbr-filters label { font-weight:600; margin:0 4px 0 10px; }
.sbr-cards { display:flex; flex-wrap:wrap; gap:10px; margin-bottom:16px; }
.sbr-card { flex:1 1 150px; background:#fff; border:1px solid #e7eaec; border-radius:4px; padding:10px 12px; }
.sbr-card .lbl { font-size:12px; color:#676a6c; }
.sbr-card .val { font-size:19px; font-weight:600; }
.sbr-card.total { background:#f3f8ff; }
.sbr table.table thead tr th { border-bottom:2px solid #000; }
.sbr td.num, .sbr th.num { text-align:right; }
.sbr tr.total td { border-top:1px solid #000; border-bottom:3px double #000; font-weight:700; }
.sbr-recon { margin-top:18px; }
.sbr-ok { color:#1ab394; font-weight:600; } .sbr-bad { color:#ed5565; font-weight:600; }
.sbr-note { font-size:12px; color:#676a6c; }
@media print { .sbr-filters, .sbr-actions { display:none; } }
</style>
<div class="row"><div class="col-lg-12 sbr"><div class="sbr-wrap">
  <div style="text-align:center;">
    <h3><strong><?php echo htmlspecialchars(company_info()->name, ENT_QUOTES, 'UTF-8'); ?></strong></h3>
    <h1><strong>Member Share Balance</strong></h1>
    <h4><strong>As of <?php echo date('F d, Y', strtotime($report['as_of'])); ?></strong></h4>
    <div class="sbr-note">
      <?php echo htmlspecialchars($reportinfo->description, ENT_QUOTES, 'UTF-8'); ?>
      &middot; Report period <?php echo format_date($reportinfo->fromdate, false); ?> to <?php echo format_date($reportinfo->todate, false); ?>
      (the "Until" date is the default as-of date)
      &middot; Cost per share <?php echo $money($report['cost']); ?>
    </div>
  </div>

  <form method="get" class="sbr-filters form-inline sbr-actions" action="<?php echo site_url($base . 'share_balance_view/' . $link_cat . '/' . $id); ?>">
    <label>As of</label>
    <input type="date" name="as_of" class="form-control input-sm" value="<?php echo htmlspecialchars($opts['as_of'], ENT_QUOTES, 'UTF-8'); ?>">
    <label>Members</label>
    <select name="members" class="form-control input-sm">
      <option value="active" <?php echo $opts['members'] === 'active' ? 'selected' : ''; ?>>Active only</option>
      <option value="all" <?php echo $opts['members'] === 'all' ? 'selected' : ''; ?>>Include inactive</option>
    </select>
    <label>Zero balances</label>
    <select name="hide_zero" class="form-control input-sm">
      <option value="1" <?php echo $opts['hide_zero'] ? 'selected' : ''; ?>>Hide</option>
      <option value="0" <?php echo !$opts['hide_zero'] ? 'selected' : ''; ?>>Show</option>
    </select>
    <label>Sort by</label>
    <select name="sort" class="form-control input-sm">
      <option value="name" <?php echo $opts['sort'] === 'name' ? 'selected' : ''; ?>>Name</option>
      <option value="id" <?php echo $opts['sort'] === 'id' ? 'selected' : ''; ?>>Member ID</option>
    </select>
    <button type="submit" class="btn btn-primary btn-sm">Apply</button>
    <a class="btn btn-default btn-sm" href="<?php echo site_url($base . 'share_balance_view/' . $link_cat . '/' . $id); ?>">Reset</a>
  </form>

  <div class="sbr-cards">
    <div class="sbr-card"><div class="lbl">Members</div><div class="val"><?php echo (int) $s['members']; ?></div><div class="sbr-note"><?php echo (int) $s['members_with_shares']; ?> with shares &middot; <?php echo (int) $s['members_deposit_only']; ?> deposit only</div></div>
    <div class="sbr-card"><div class="lbl">Total shares</div><div class="val"><?php echo number_format($s['shares']); ?></div></div>
    <div class="sbr-card"><div class="lbl">Paid-up share amount</div><div class="val"><?php echo $money($s['paid_up']); ?></div></div>
    <div class="sbr-card"><div class="lbl">Deposit on shares</div><div class="val"><?php echo $money($s['deposit']); ?></div></div>
    <div class="sbr-card total"><div class="lbl">Grand total share capital</div><div class="val"><?php echo $money($s['total']); ?></div></div>
  </div>

  <div class="table-responsive">
    <table class="table table-condensed">
      <thead><tr>
        <th style="width:50px;">No.</th>
        <th>Member ID</th>
        <th>Member Name</th>
        <th class="num">No. of Shares</th>
        <th class="num">Paid-up Share Amount</th>
        <th class="num">Deposit on Shares</th>
        <th class="num">Total Share Capital</th>
        <th>Last Transaction Date</th>
      </tr></thead>
      <tbody>
      <?php if (empty($report['rows'])) { ?>
        <tr><td colspan="8" class="text-center text-muted">No member share balances as of <?php echo htmlspecialchars($report['as_of'], ENT_QUOTES, 'UTF-8'); ?>.</td></tr>
      <?php } ?>
      <?php $i = 1; foreach ($report['rows'] as $r) { ?>
        <tr>
          <td><?php echo $i++; ?></td>
          <td><?php echo htmlspecialchars($r['member_id'], ENT_QUOTES, 'UTF-8'); ?></td>
          <td><?php echo htmlspecialchars($r['name'], ENT_QUOTES, 'UTF-8'); ?><?php if ($r['inactive']) { ?> <span class="label label-default">inactive</span><?php } ?></td>
          <td class="num"><?php echo number_format($r['shares']); ?></td>
          <td class="num"><?php echo $money($r['paid_up']); ?></td>
          <td class="num"><?php echo $money($r['deposit']); ?></td>
          <td class="num"><?php echo $money($r['total']); ?></td>
          <td><?php echo $r['last_trans'] ? htmlspecialchars(substr($r['last_trans'], 0, 10), ENT_QUOTES, 'UTF-8') : ''; ?></td>
        </tr>
      <?php } ?>
        <tr class="total">
          <td colspan="3">TOTAL (<?php echo (int) $s['members']; ?> members)</td>
          <td class="num"><?php echo number_format($s['shares']); ?></td>
          <td class="num"><?php echo $money($s['paid_up']); ?></td>
          <td class="num"><?php echo $money($s['deposit']); ?></td>
          <td class="num"><?php echo $money($s['total']); ?></td>
          <td></td>
        </tr>
      </tbody>
    </table>
  </div>
  <?php if ($s['zero_hidden'] || $s['inactive_hidden'] || $s['negative_members']) { ?>
    <div class="sbr-note">
      <?php if ($s['zero_hidden']) { echo (int) $s['zero_hidden'] . ' member(s) with zero balance hidden. '; } ?>
      <?php if ($s['inactive_hidden']) { echo (int) $s['inactive_hidden'] . ' inactive member(s) hidden. '; } ?>
      <?php if ($s['negative_members']) { echo (int) $s['negative_members'] . ' member(s) have a negative ledger balance (' . $money($s['negative_total']) . '). '; } ?>
    </div>
  <?php } ?>

  <div class="sbr-recon">
    <h4><strong>Reconciliation with the General Ledger as of <?php echo htmlspecialchars($report['as_of'], ENT_QUOTES, 'UTF-8'); ?></strong></h4>
    <table class="table table-bordered table-condensed" style="max-width:900px;">
      <thead><tr><th>GL account</th><th class="num">GL balance</th><th class="num">Member share sub-ledger</th><th class="num">Difference (GL &minus; SL)</th></tr></thead>
      <tbody>
        <tr>
          <td>30130 Paid-up Share Capital</td>
          <td class="num"><?php echo $money($gl['paid_up_gl']['balance']); ?></td>
          <td class="num"><?php echo $money($s['paid_up']); ?> <span class="sbr-note">(paid-up)</span></td>
          <td class="num <?php echo abs($gl['paid_up_diff']) < 0.005 ? 'sbr-ok' : 'sbr-bad'; ?>"><?php echo $money($gl['paid_up_diff']); ?></td>
        </tr>
        <tr>
          <td>30300 Deposit for Share Capital Subscription</td>
          <td class="num"><?php echo $money($gl['deposit_gl']['balance']); ?></td>
          <td class="num"><?php echo $money($s['deposit']); ?> <span class="sbr-note">(deposit)</span></td>
          <td class="num <?php echo abs($gl['deposit_diff']) < 0.005 ? 'sbr-ok' : 'sbr-bad'; ?>"><?php echo $money($gl['deposit_diff']); ?></td>
        </tr>
        <tr>
          <td><strong>30130 + 30300 combined</strong></td>
          <td class="num"><strong><?php echo $money($gl['combined_gl']); ?></strong></td>
          <td class="num"><strong><?php echo $money($s['total']); ?></strong> <span class="sbr-note">(total)</span></td>
          <td class="num <?php echo abs($gl['combined_diff']) < 0.005 ? 'sbr-ok' : 'sbr-bad'; ?>"><?php echo $money($gl['combined_diff']); ?></td>
        </tr>
      </tbody>
    </table>
    <ul class="sbr-note">
      <?php if (!empty($gl['cbu_uses_30130'])) { ?>
        <li>Account 30130 is also the configured Capital Build-Up (CBU) account, so its GL balance includes CBU. CBU beginning balances posted to 30130 up to this date: <?php echo $money($gl['cbu_part_30130']); ?>. That is why 30130 does not equal the paid-up share total.</li>
      <?php } ?>
      <li>Paid-up shares and deposits on shares are both member share capital; compare the combined line for an overall check.</li>
      <?php if (!empty($gl['breakdown_30130'])) { ?>
        <li>30130 by source:
          <?php $parts = array(); foreach ($gl['breakdown_30130'] as $b) { $parts[] = 'journal ' . (int) $b->journalID . ' / ' . $b->fromtable . ': ' . $money($b->bal) . ' (' . (int) $b->n . ')'; } echo htmlspecialchars(implode('; ', $parts), ENT_QUOTES, 'UTF-8'); ?>
        </li>
      <?php } ?>
      <?php if (!empty($cc['applicable'])) { ?>
        <li>Cross-check against <code>members_share</code> (current balances): <?php echo $money($cc['total']); ?> in <?php echo (int) $cc['rows']; ?> rows vs ledger <?php echo $money($cc['ledger_total']); ?> &mdash;
          <span class="<?php echo $cc['matches'] ? 'sbr-ok' : 'sbr-bad'; ?>"><?php echo $cc['matches'] ? 'matches' : 'differs by ' . $money($cc['diff']); ?></span>.</li>
      <?php } else { ?>
        <li><code>members_share</code> holds current balances only, so it is not compared for this past as-of date.</li>
      <?php } ?>
    </ul>
  </div>

  <div style="text-align:center" class="sbr-actions">
    <a href="<?php echo site_url($base . 'share_balance_print/' . $link_cat . '/' . $id) . $qs(); ?>" class="btn btn-primary" target="_blank">Print / PDF</a>
    &nbsp;
    <a href="<?php echo site_url($base . 'share_balance_excel/' . $link_cat . '/' . $id) . $qs(); ?>" class="btn btn-success">Export Excel</a>
    &nbsp;
    <a href="<?php echo site_url($base . 'create_share_report_title/' . $link_cat . '/' . $id); ?>" class="btn btn-primary">Edit</a>
    &nbsp;
    <a href="<?php echo site_url($base . 'share_report/' . $link_cat); ?>" class="btn btn-default">Back</a>
  </div>
</div></div></div>
