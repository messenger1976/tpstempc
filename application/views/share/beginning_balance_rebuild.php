<?php
$flash_msg = $this->session->flashdata('message');
$flash_warn = $this->session->flashdata('warning');
$changes = array();
foreach ($result['rows'] as $r) { if ($r['action'] !== 'unchanged') { $changes[] = $r; } }
?>
<style>
.sbb-card { background:#fff; border:1px solid #e7eaec; border-radius:4px; padding:16px 18px; margin-bottom:18px; }
</style>
<div class="row"><div class="col-lg-12">
  <?php if (!empty($flash_msg)) { ?><div class="alert alert-success"><?php echo htmlspecialchars($flash_msg, ENT_QUOTES, 'UTF-8'); ?></div><?php } ?>
  <?php if (!empty($flash_warn)) { ?><div class="alert alert-danger"><?php echo htmlspecialchars($flash_warn, ENT_QUOTES, 'UTF-8'); ?></div><?php } ?>
  <div class="sbb-card">
    <h3 style="margin-top:0;"><i class="fa fa-refresh"></i> Rebuild member share balances (dry run)</h3>
    <?php if (empty($result['success'])) { ?><div class="alert alert-danger"><?php echo htmlspecialchars($result['message'], ENT_QUOTES, 'UTF-8'); ?></div><?php } ?>
    <p>Recomputes <code>members_share</code> from <code>share_transaction</code> (credits minus debits, ignoring voided entries and their reversals). Cost per share: <?php echo number_format($result['cost'], 2); ?>.</p>
    <p>
      Ledger transactions counted: <b><?php echo (int) $result['tx_count']; ?></b> &middot;
      Ledger total: <b><?php echo number_format($result['ledger_total'], 2); ?></b> &middot;
      Current members_share total: <b><?php echo number_format($result['current_total'], 2); ?></b> &middot;
      Members that would change: <b><?php echo count($changes); ?></b>
    </p>
    <div class="table-responsive">
    <table class="table table-bordered table-condensed">
      <thead><tr><th>Action</th><th>PID</th><th>Member ID</th><th>Name</th><th class="text-right">Tx</th>
        <th class="text-right">Current total</th><th class="text-right">Ledger balance</th>
        <th class="text-right">New shares</th><th class="text-right">New share amount</th><th class="text-right">New deposit (remain)</th></tr></thead>
      <tbody>
      <?php if (empty($changes)) { ?><tr><td colspan="10" class="text-center text-muted">members_share already matches the share ledger.</td></tr><?php } ?>
      <?php foreach ($changes as $r) { ?>
        <tr<?php echo $r['negative'] ? ' class="danger"' : ''; ?>>
          <td><?php echo htmlspecialchars($r['action'], ENT_QUOTES, 'UTF-8'); ?></td>
          <td><?php echo htmlspecialchars($r['PID'], ENT_QUOTES, 'UTF-8'); ?></td>
          <td><?php echo htmlspecialchars($r['member_id'], ENT_QUOTES, 'UTF-8'); ?></td>
          <td><?php echo htmlspecialchars($r['name'], ENT_QUOTES, 'UTF-8'); ?></td>
          <td class="text-right"><?php echo (int) $r['tx']; ?></td>
          <td class="text-right"><?php echo $r['current_total'] === null ? '&mdash;' : number_format($r['current_total'], 2); ?></td>
          <td class="text-right"><?php echo number_format($r['ledger_balance'], 2); ?></td>
          <td class="text-right"><?php echo (int) $r['new_share']; ?></td>
          <td class="text-right"><?php echo number_format($r['new_amount'], 2); ?></td>
          <td class="text-right"><?php echo number_format($r['new_remain'], 2); ?></td>
        </tr>
      <?php } ?>
      </tbody>
    </table>
    </div>
    <?php if (!empty($changes)) { ?>
      <?php echo form_open(current_lang() . '/share_bb/rebuild_apply', 'id="sbb-rebuild-form"'); ?>
        <button type="submit" class="btn btn-primary"><i class="fa fa-check"></i> Apply rebuild (<?php echo count($changes); ?> members)</button>
      <?php echo form_close(); ?>
    <?php } ?>
    <a class="btn btn-default" href="<?php echo site_url(current_lang() . '/share_bb'); ?>">&laquo; Back</a>
  </div>
</div></div>
<script>
(function () {
  var f = document.getElementById('sbb-rebuild-form');
  if (f) {
    f.addEventListener('submit', function (e) {
      if (!confirm('Update members_share from the share ledger?')) { e.preventDefault(); }
    });
  }
})();
</script>
