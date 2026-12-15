<?php
$flash_msg = $this->session->flashdata('message');
$flash_warn = $this->session->flashdata('warning');
$total = 0.0;
foreach ($rows as $r) { if ($r->status !== 'skipped') { $total += (float) $r->amount; } }
?>
<style>
.sbb-card { background:#fff; border:1px solid #e7eaec; border-radius:4px; padding:16px 18px; margin-bottom:18px; }
.sbb-badge { display:inline-block; padding:2px 7px; border-radius:3px; font-size:11px; color:#fff; background:#1c84c6; }
.sbb-badge.voided { background:#ed5565; }
</style>
<div class="row"><div class="col-lg-12">
  <?php if (!empty($flash_msg)) { ?><div class="alert alert-success"><?php echo htmlspecialchars($flash_msg, ENT_QUOTES, 'UTF-8'); ?></div><?php } ?>
  <?php if (!empty($flash_warn)) { ?><div class="alert alert-danger"><?php echo htmlspecialchars($flash_warn, ENT_QUOTES, 'UTF-8'); ?></div><?php } ?>
  <div class="sbb-card">
    <h3 style="margin-top:0;">Batch <?php echo htmlspecialchars($batch->batch_no, ENT_QUOTES, 'UTF-8'); ?>
      <span class="sbb-badge <?php echo $batch->status === 'voided' ? 'voided' : ''; ?>"><?php echo htmlspecialchars(strtoupper($batch->status), ENT_QUOTES, 'UTF-8'); ?></span></h3>
    <table class="table table-condensed" style="max-width:700px;">
      <tr><th>As-of date</th><td><?php echo htmlspecialchars($batch->as_of_date, ENT_QUOTES, 'UTF-8'); ?></td></tr>
      <tr><th>File</th><td><?php echo htmlspecialchars($batch->file_name, ENT_QUOTES, 'UTF-8'); ?> <small class="text-muted">(sha256 <?php echo htmlspecialchars(substr($batch->file_hash, 0, 16), ENT_QUOTES, 'UTF-8'); ?>&hellip;)</small></td></tr>
      <tr><th>Rows / total</th><td><?php echo (int) $batch->row_count; ?> / <?php echo number_format($batch->total_amount, 2); ?></td></tr>
      <tr><th>Posted</th><td><?php echo htmlspecialchars($batch->posted_at, ENT_QUOTES, 'UTF-8'); ?></td></tr>
      <tr><th>GL <?php echo htmlspecialchars($batch->gl_account, ENT_QUOTES, 'UTF-8'); ?> balance</th><td><?php echo number_format($gl['balance'], 2); ?> (no GL entry is posted by this import)</td></tr>
      <?php if ($batch->status === 'voided') { ?>
      <tr><th>Voided</th><td><?php echo htmlspecialchars($batch->voided_at, ENT_QUOTES, 'UTF-8'); ?> &middot; <?php echo htmlspecialchars($batch->void_reason, ENT_QUOTES, 'UTF-8'); ?></td></tr>
      <?php } ?>
    </table>

    <?php if ($batch->status === 'posted') { ?>
      <?php echo form_open(current_lang() . '/share_bb/void_batch/' . (int) $batch->id, 'class="form-inline" id="sbb-void-form"'); ?>
        <input type="text" name="void_reason" class="form-control" placeholder="Reason for voiding" required maxlength="200" style="min-width:320px;">
        <button type="submit" class="btn btn-danger"><i class="fa fa-ban"></i> Void this batch</button>
      <?php echo form_close(); ?>
      <p class="text-muted">Voiding writes a reversing entry for each beginning balance and recalculates member share balances. It is blocked if a member has later share transactions.</p>
    <?php } ?>
    <a class="btn btn-default" href="<?php echo site_url(current_lang() . '/share_bb'); ?>">&laquo; Back</a>
  </div>

  <div class="sbb-card">
    <div class="table-responsive">
    <table class="table table-bordered table-condensed">
      <thead><tr><th>Row</th><th>Member ID</th><th>PID</th><th>Name on sheet</th><th class="text-right">Amount</th><th>Receipt</th><th>Status</th><th>Note</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r) { ?>
        <tr>
          <td><?php echo (int) $r->row_no; ?></td>
          <td><?php echo htmlspecialchars($r->member_id, ENT_QUOTES, 'UTF-8'); ?></td>
          <td><?php echo htmlspecialchars($r->PID, ENT_QUOTES, 'UTF-8'); ?></td>
          <td><?php echo htmlspecialchars($r->sheet_name, ENT_QUOTES, 'UTF-8'); ?></td>
          <td class="text-right"><?php echo number_format($r->amount, 2); ?></td>
          <td><?php echo htmlspecialchars((string) $r->receipt, ENT_QUOTES, 'UTF-8'); ?></td>
          <td><?php echo htmlspecialchars($r->status, ENT_QUOTES, 'UTF-8'); ?></td>
          <td><?php echo htmlspecialchars((string) $r->message, ENT_QUOTES, 'UTF-8'); ?></td>
        </tr>
      <?php } ?>
      </tbody>
    </table>
    </div>
  </div>
</div></div>
<script>
(function () {
  var f = document.getElementById('sbb-void-form');
  if (f) {
    f.addEventListener('submit', function (e) {
      if (!confirm('Void this beginning balance batch?')) { e.preventDefault(); }
    });
  }
})();
</script>
