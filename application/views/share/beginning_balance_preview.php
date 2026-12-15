<?php
$flash_warn = $this->session->flashdata('warning');
$status_class = array(
    'MATCHED' => 'label-primary', 'NAME_REVIEW' => 'label-warning', 'UNMATCHED' => 'label-danger',
    'DUPLICATE' => 'label-danger', 'INVALID' => 'label-danger', 'EXISTS' => 'label-default', 'BLANK_ID' => 'label-danger',
);
$blocking = $summary['unmatched'] + $summary['duplicate'] + $summary['invalid'] + $summary['blank_id'];
$sheet_total = isset($pending['sheet_total']) ? $pending['sheet_total'] : null;
$gl_diff = round($summary['postable_total'] - $gl['balance'], 2);
?>
<style>
.sbb-card { background:#fff; border:1px solid #e7eaec; border-radius:4px; padding:16px 18px; margin-bottom:18px; }
.sbb-kpis { display:flex; flex-wrap:wrap; gap:10px; margin-bottom:10px; }
.sbb-kpi { flex:1 1 140px; background:#f8f9fb; border:1px solid #e7eaec; border-radius:4px; padding:8px 10px; }
.sbb-kpi .lbl { font-size:12px; color:#676a6c; }
.sbb-kpi .val { font-size:18px; font-weight:600; }
.sbb-ok { color:#1ab394; } .sbb-bad { color:#ed5565; }
tr.sbb-review td { background:#fcf8e3 !important; }
tr.sbb-bad td { background:#f2dede !important; }
</style>
<div class="row"><div class="col-lg-12">
  <?php if (!empty($flash_warn)) { ?><div class="alert alert-danger"><?php echo htmlspecialchars($flash_warn, ENT_QUOTES, 'UTF-8'); ?></div><?php } ?>
  <?php if (!empty($duplicate_batch)) { ?>
    <div class="alert alert-danger">This file was already imported as batch <a href="<?php echo site_url(current_lang() . '/share_bb/batch/' . (int) $duplicate_batch->id); ?>"><?php echo htmlspecialchars($duplicate_batch->batch_no, ENT_QUOTES, 'UTF-8'); ?></a>. It cannot be posted again.</div>
  <?php } ?>

  <div class="sbb-card">
    <h3 style="margin-top:0;">Preview: <?php echo htmlspecialchars($pending['file_name'], ENT_QUOTES, 'UTF-8'); ?>
      <small>as of <?php echo htmlspecialchars($pending['as_of'], ENT_QUOTES, 'UTF-8'); ?><?php echo !empty($pending['as_of_text']) ? ' &middot; sheet says "' . htmlspecialchars($pending['as_of_text'], ENT_QUOTES, 'UTF-8') . '"' : ''; ?></small></h3>
    <div class="sbb-kpis">
      <div class="sbb-kpi"><div class="lbl">Rows in file</div><div class="val"><?php echo (int) $summary['total_rows']; ?></div></div>
      <div class="sbb-kpi"><div class="lbl">Matched</div><div class="val"><?php echo (int) $summary['matched']; ?></div></div>
      <div class="sbb-kpi"><div class="lbl">Name review</div><div class="val"><?php echo (int) $summary['name_review']; ?></div></div>
      <div class="sbb-kpi"><div class="lbl">Unmatched / duplicate / invalid</div><div class="val <?php echo $blocking ? 'sbb-bad' : ''; ?>"><?php echo (int) $blocking; ?></div></div>
      <div class="sbb-kpi"><div class="lbl">Already imported</div><div class="val"><?php echo (int) $summary['exists']; ?></div></div>
      <div class="sbb-kpi"><div class="lbl">File total</div><div class="val"><?php echo number_format($summary['file_total'], 2); ?></div></div>
      <div class="sbb-kpi"><div class="lbl">Sheet control total</div><div class="val"><?php echo $sheet_total === null ? '&mdash;' : number_format($sheet_total, 2); ?></div></div>
      <div class="sbb-kpi"><div class="lbl">GL <?php echo Share_bb_model::GL_ACCOUNT; ?></div><div class="val"><?php echo number_format($gl['balance'], 2); ?></div></div>
      <div class="sbb-kpi"><div class="lbl">To post vs GL</div><div class="val <?php echo abs($gl_diff) < 0.005 ? 'sbb-ok' : 'sbb-bad'; ?>"><?php echo number_format($gl_diff, 2); ?></div></div>
    </div>
    <?php if ($sheet_total !== null && abs($sheet_total - $summary['file_total']) >= 0.005) { ?>
      <div class="alert alert-warning">The file total <?php echo number_format($summary['file_total'], 2); ?> does not equal the sheet control total <?php echo number_format($sheet_total, 2); ?>.</div>
    <?php } ?>
    <?php if ($blocking) { ?>
      <div class="alert alert-danger">Fix the unmatched, duplicate or invalid rows in the file and upload it again. Posting is disabled until then.</div>
    <?php } ?>

    <?php echo form_open(current_lang() . '/share_bb/confirm', 'id="sbb-confirm-form"'); ?>
    <div class="table-responsive">
    <table class="table table-bordered table-condensed" id="sbb-preview-table">
      <thead><tr>
        <th>Row</th><th>Member ID</th><th>PID</th><th>Name on sheet</th><th>Name in system</th>
        <th class="text-right">Amount</th><th>Status</th><th>Note</th><th>Confirm</th>
      </tr></thead>
      <tbody>
      <?php foreach ($rows as $r) {
          $cls = $r['status'] === 'NAME_REVIEW' ? 'sbb-review' : (in_array($r['status'], array('UNMATCHED', 'DUPLICATE', 'INVALID', 'BLANK_ID'), true) ? 'sbb-bad' : '');
      ?>
        <tr class="<?php echo $cls; ?>">
          <td><?php echo (int) $r['row_no']; ?></td>
          <td><?php echo htmlspecialchars($r['member_id'], ENT_QUOTES, 'UTF-8'); ?></td>
          <td><?php echo $r['PID'] === null ? '' : htmlspecialchars($r['PID'], ENT_QUOTES, 'UTF-8'); ?></td>
          <td><?php echo htmlspecialchars($r['sheet_name'], ENT_QUOTES, 'UTF-8'); ?></td>
          <td><?php echo htmlspecialchars($r['db_name'], ENT_QUOTES, 'UTF-8'); ?></td>
          <td class="text-right"><?php echo $r['amount'] === null ? '' : number_format($r['amount'], 2); ?></td>
          <td><span class="label <?php echo isset($status_class[$r['status']]) ? $status_class[$r['status']] : 'label-default'; ?>"><?php echo htmlspecialchars($r['status'], ENT_QUOTES, 'UTF-8'); ?></span></td>
          <td><?php echo htmlspecialchars($r['message'], ENT_QUOTES, 'UTF-8'); ?></td>
          <td><?php if ($r['status'] === 'NAME_REVIEW') { ?>
            <label style="font-weight:normal;"><input type="checkbox" class="sbb-confirm-row" name="confirm_row[]" value="<?php echo (int) $r['row_no']; ?>" checked> Accept</label>
          <?php } ?></td>
        </tr>
      <?php } ?>
      </tbody>
    </table>
    </div>
    <div style="margin-top:10px;">
      <button type="submit" class="btn btn-primary" id="sbb-post-btn" <?php echo ($blocking || !empty($duplicate_batch) || $summary['postable_rows'] == 0) ? 'disabled' : ''; ?>>
        <i class="fa fa-check"></i> Confirm &amp; post <?php echo (int) $summary['postable_rows']; ?> beginning balances (<?php echo number_format($summary['postable_total'], 2); ?>)
      </button>
      <a class="btn btn-default" href="<?php echo site_url(current_lang() . '/share_bb/cancel'); ?>">Cancel</a>
    </div>
    <?php echo form_close(); ?>
  </div>
</div></div>
<script>
(function () {
  var form = document.getElementById('sbb-confirm-form');
  if (!form) { return; }
  form.addEventListener('submit', function (e) {
    var boxes = form.querySelectorAll('.sbb-confirm-row');
    for (var i = 0; i < boxes.length; i++) {
      if (!boxes[i].checked) {
        alert('Tick "Accept" on every name-review row, or cancel and fix the file.');
        e.preventDefault();
        return;
      }
    }
    if (!confirm('Post these beginning balances to the member share ledger?')) {
      e.preventDefault();
    }
  });
})();
</script>
