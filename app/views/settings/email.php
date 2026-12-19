<?php /** @var array $rows @var string $status @var array $counts @var array $mail */
$waiting = ($counts['queued'] ?? 0) + ($counts['failed'] ?? 0);
?>
<?= render_partial('settings/_tabs', ['tab' => 'email']) ?>
<div class="metrics metrics-ledger row row-cols-1 row-cols-sm-3 g-3 mb-4">
  <?php foreach (['sent' => 'Sent', 'queued' => 'Waiting', 'failed' => 'Failed', 'skipped' => 'Skipped'] as $k => $label): ?>
    <div class="col"><a class="card card-body h-100 metric<?= $k !== 'sent' && ($counts[$k] ?? 0) ? ' is-attention' : '' ?>" href="<?= e(url('settings/email', ['status' => $k])) ?>"><p class="metric-label"><?= e($label) ?></p><p class="metric-value"><?= (int) ($counts[$k] ?? 0) ?></p></a></div>
  <?php endforeach; ?>
</div>
<div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3">
  <form class="filters d-flex flex-wrap gap-2 align-items-end" method="get" action="<?= e(url('settings/email')) ?>">
    <div><label class="form-label" for="status">Show</label>
      <select class="form-select" id="status" name="status" data-autosubmit><?= select_options(['' => 'All emails', 'queued' => 'Waiting', 'failed' => 'Failed', 'sent' => 'Sent', 'skipped' => 'Skipped (sample addresses)'], $status, null) ?></select></div>
    <noscript><button type="submit" class="btn btn-secondary">Show</button></noscript>
  </form>
  <form method="post" action="<?= e(url('settings/email/send')) ?>">
    <?= csrf_field() ?>
    <button type="submit" class="btn btn-primary"<?= !$mail['configured'] || !$waiting ? ' aria-describedby="send-note"' : '' ?>><?= icon('mail') ?><span>Send waiting emails now</span></button>
  </form>
</div>
<?php if (!$mail['configured']): ?>
  <p class="alert alert-warning" id="send-note" role="status">Outgoing email is not set up yet, so nothing can be sent. Every email is kept here and goes out once the details are added to <code>config/config.php</code>.</p>
<?php endif; ?>
<?php if (!$rows): ?>
  <div class="card card-body empty text-center py-5"><p class="mb-0">No emails<?= $status ? ' with this status' : ' yet' ?>.</p></div>
<?php else: ?>
  <div class="table-wrap table-responsive">
    <table class="table align-middle mb-0 stack">
      <thead><tr><th>Created</th><th>To</th><th>Email</th><th>Status</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td><?= e(fmt_datetime($r['created_at'])) ?></td>
            <td data-label="To" class="text-break"><?= e($r['recipient_email']) ?></td>
            <td data-label="Email"><span class="fw-semibold"><?= e(EMAIL_TYPES[$r['email_type']] ?? $r['email_type']) ?></span><span class="sub d-block small text-body-secondary"><?= e($r['subject']) ?></span></td>
            <td data-label="Status"><?= badge($r['status']) ?>
              <?php if ($r['status'] === 'sent' && $r['sent_at']): ?><span class="sub d-block small text-body-secondary"><?= e(fmt_datetime($r['sent_at'])) ?></span><?php endif; ?>
              <?php if ($r['status'] !== 'sent' && $r['error_message']): ?><span class="sub d-block small text-body-secondary"><?= e($r['error_message']) ?></span><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="small text-body-secondary mt-2"><?= count($rows) === 1 ? 'One email shown.' : 'The latest ' . count($rows) . ' emails.' ?> Failed emails are tried again for a day, by this button or by <code>bin/send-reminders.php</code>.</p>
<?php endif; ?>
