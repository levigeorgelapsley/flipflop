<?php /** @var array $errors @var array $state @var array $s @var array $mail */
$old = $GLOBALS['__old'] ?? [];
$posted = $old !== [];
$val = fn($k, $d = '') => (string) ($old[$k] ?? ($s[$k] ?? $d));
?>
<?= render_partial('settings/_tabs', ['tab' => 'notifications']) ?>
<?= form_alert($state) ?>
<div class="row g-4 align-items-start">
  <div class="col-lg-8"><form class="card card-body form" method="post" action="<?= e(url('settings/notifications')) ?>" data-validate>
    <?= csrf_field() ?>
    <div class="form-section">
      <h2 class="h5">Sender</h2>
      <?= field('mail_from_name', 'Sender name', ['required' => true, 'value' => $val('mail_from_name'), 'errors' => $errors, 'hint' => 'The name owners see in their inbox.', 'attrs' => ['maxlength' => 100]]) ?>
      <?= field('mail_from_email', 'Sender address', ['type' => 'email', 'value' => $val('mail_from_email'), 'errors' => $errors, 'hint' => 'Leave empty to use the address from the email setup on the clinic\'s computer. It must be an address the email account is allowed to send from.', 'attrs' => ['maxlength' => 100]]) ?>
    </div>
    <fieldset class="form-section">
      <legend><h2 class="h5">Emails to send</h2></legend>
      <?php foreach (NOTIFY_SWITCHES as $key => [$label, $hint]):
          $on = $posted ? !empty($old[$key]) : ($s[$key] ?? '1') === '1'; ?>
        <div class="form-check form-switch mb-3">
          <input class="form-check-input" type="checkbox" role="switch" name="<?= e($key) ?>" value="1" id="sw-<?= e($key) ?>"<?= $on ? ' checked' : '' ?> aria-describedby="sw-<?= e($key) ?>-hint">
          <div><label class="form-check-label fw-semibold" for="sw-<?= e($key) ?>"><?= e($label) ?></label>
          <p class="small text-body-secondary mb-0" id="sw-<?= e($key) ?>-hint"><?= e($hint) ?></p></div>
        </div>
      <?php endforeach; ?>
      <?= field('reminder_hours_before', 'Send reminders', ['type' => 'select', 'required' => true, 'options' => ['2' => '2 hours before', '6' => '6 hours before', '12' => '12 hours before', '24' => '1 day before', '48' => '2 days before', '72' => '3 days before'], 'value' => $val('reminder_hours_before', '24'), 'errors' => $errors]) ?>
    </fieldset>
    <div class="form-actions d-flex flex-wrap gap-2 align-items-center"><button type="submit" class="btn btn-primary">Save notification settings</button></div>
  </form></div>
  <div class="col-lg-4"><aside class="card card-body" aria-labelledby="smtp-title">
    <h2 class="h5" id="smtp-title">Outgoing email</h2>
    <?php if ($mail['configured']): ?>
      <p><?= badge('active') ?> Set up: <?= e($mail['host']) ?>, port <?= (int) $mail['port'] ?> (<?= e($mail['encryption'] ?: 'none') ?>).</p>
    <?php else: ?>
      <p><?= badge('queued') ?> <strong>Not set up yet.</strong> Emails are kept in the <a href="<?= e(url('settings/email')) ?>">email log</a> and sent once it is.</p>
    <?php endif; ?>
    <p class="small text-body-secondary mb-0">The email server, account name and password are kept only in <code>config/config.php</code> on the clinic's computer, never in the database or on this page. Whoever looks after the computer adds them there.</p>
  </aside></div>
</div>
