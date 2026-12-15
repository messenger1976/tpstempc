<?php
$flash_msg = $this->session->flashdata('message');
$flash_warn = $this->session->flashdata('warning');
?>
<style>
.sbb-card { background:#fff; border:1px solid #e7eaec; border-radius:4px; padding:16px 18px; margin-bottom:18px; }
.sbb-card h3 { margin-top:0; font-size:16px; }
.sbb-kpis { display:flex; flex-wrap:wrap; gap:12px; }
.sbb-kpi { flex:1 1 180px; background:#f8f9fb; border:1px solid #e7eaec; border-radius:4px; padding:10px 12px; }
.sbb-kpi .lbl { font-size:12px; color:#676a6c; }
.sbb-kpi .val { font-size:20px; font-weight:600; }
.sbb-ok { color:#1ab394; } .sbb-bad { color:#ed5565; }
.sbb-badge { display:inline-block; padding:2px 7px; border-radius:3px; font-size:11px; color:#fff; background:#1c84c6; }
.sbb-badge.voided { background:#ed5565; }
</style>
<div class="row">
  <div class="col-lg-12">
    <?php if (!empty($flash_msg)) { ?><div class="alert alert-success"><?php echo htmlspecialchars($flash_msg, ENT_QUOTES, 'UTF-8'); ?></div><?php } ?>
    <?php if (!empty($flash_warn)) { ?><div class="alert alert-danger"><?php echo htmlspecialchars($flash_warn, ENT_QUOTES, 'UTF-8'); ?></div><?php } ?>

    <div class="sbb-card">
      <h3><i class="fa fa-balance-scale"></i> Reconciliation (member share beginning balances vs GL <?php echo Share_bb_model::GL_ACCOUNT; ?>)</h3>
      <?php $diff = round($bb['total'] - $gl['balance'], 2); ?>
      <div class="sbb-kpis">
        <div class="sbb-kpi"><div class="lbl">Beginning balances posted (sub-ledger)</div><div class="val"><?php echo number_format($bb['total'], 2); ?></div><div class="lbl"><?php echo (int) $bb['rows']; ?> rows</div></div>
        <div class="sbb-kpi"><div class="lbl">GL <?php echo Share_bb_model::GL_ACCOUNT; ?> Deposit for Share Capital Subscription</div><div class="val"><?php echo number_format($gl['balance'], 2); ?></div><div class="lbl"><?php echo (int) $gl['lines']; ?> GL line(s)</div></div>
        <div class="sbb-kpi"><div class="lbl">Difference</div><div class="val <?php echo abs($diff) < 0.005 ? 'sbb-ok' : 'sbb-bad'; ?>"><?php echo number_format($diff, 2); ?></div></div>
        <div class="sbb-kpi"><div class="lbl">members_share total (all share activity)</div><div class="val"><?php echo number_format($ms['total'], 2); ?></div><div class="lbl"><?php echo (int) $ms['rows']; ?> members &middot; <?php echo (int) $ms['shares']; ?> shares</div></div>
      </div>
      <p class="text-muted" style="margin:10px 0 0;">Beginning balances are loaded into the member share sub-ledger only. No GL entry is posted.</p>
    </div>

    <div class="sbb-card">
      <h3><i class="fa fa-upload"></i> Upload beginning balances</h3>
      <?php if (!$tables_ready) { ?>
        <div class="alert alert-warning">Tables <code>share_bb_batch</code> / <code>share_bb_batch_row</code> are missing.</div>
      <?php } else { ?>
      <?php echo form_open_multipart(current_lang() . '/share_bb/upload', 'class="form-inline" id="sbb-upload-form"'); ?>
        <div class="form-group" style="margin-right:10px;">
          <label>As-of date&nbsp;</label>
          <input type="date" name="as_of" class="form-control" value="<?php echo htmlspecialchars($as_of, ENT_QUOTES, 'UTF-8'); ?>" required>
        </div>
        <div class="form-group" style="margin-right:10px;">
          <input type="file" name="file" accept=".xlsx,.xls,.csv" required>
        </div>
        <button type="submit" class="btn btn-primary"><i class="fa fa-search"></i> Upload &amp; preview</button>
        <?php if (!empty($pending)) { ?>
          <a class="btn btn-default" href="<?php echo site_url(current_lang() . '/share_bb/preview'); ?>">Continue pending preview (<?php echo htmlspecialchars($pending['file_name'], ENT_QUOTES, 'UTF-8'); ?>)</a>
        <?php } ?>
      <?php echo form_close(); ?>
      <p class="text-muted" style="margin:10px 0 0;">Accepts .xlsx, .xls and .csv. The first worksheet is read; the header row must contain <b>ID NUMBER</b> and a balance/amount column. Nothing is posted until you confirm the preview.</p>
      <?php } ?>
    </div>

    <div class="sbb-card">
      <h3><i class="fa fa-list"></i> Import batches
        <a class="btn btn-default btn-sm pull-right" href="<?php echo site_url(current_lang() . '/share_bb/rebuild'); ?>"><i class="fa fa-refresh"></i> Rebuild member share balances</a>
      </h3>
      <div class="table-responsive">
      <table class="table table-striped table-bordered">
        <thead><tr><th>Batch</th><th>As of</th><th>File</th><th class="text-right">Rows</th><th class="text-right">Total</th><th>Status</th><th>Posted</th><th></th></tr></thead>
        <tbody>
        <?php if (empty($batches)) { ?>
          <tr><td colspan="8" class="text-center text-muted">No imports yet.</td></tr>
        <?php } ?>
        <?php foreach ($batches as $b) { ?>
          <tr>
            <td><?php echo htmlspecialchars($b->batch_no, ENT_QUOTES, 'UTF-8'); ?></td>
            <td><?php echo htmlspecialchars($b->as_of_date, ENT_QUOTES, 'UTF-8'); ?></td>
            <td><?php echo htmlspecialchars($b->file_name, ENT_QUOTES, 'UTF-8'); ?></td>
            <td class="text-right"><?php echo (int) $b->row_count; ?></td>
            <td class="text-right"><?php echo number_format($b->total_amount, 2); ?></td>
            <td><span class="sbb-badge <?php echo $b->status === 'voided' ? 'voided' : ''; ?>"><?php echo htmlspecialchars(strtoupper($b->status), ENT_QUOTES, 'UTF-8'); ?></span></td>
            <td><?php echo htmlspecialchars($b->posted_at, ENT_QUOTES, 'UTF-8'); ?><?php echo $b->posted_username ? ' by ' . htmlspecialchars($b->posted_username, ENT_QUOTES, 'UTF-8') : ''; ?></td>
            <td><a class="btn btn-xs btn-primary" href="<?php echo site_url(current_lang() . '/share_bb/batch/' . (int) $b->id); ?>">View</a></td>
          </tr>
        <?php } ?>
        </tbody>
      </table>
      </div>
    </div>
  </div>
</div>
