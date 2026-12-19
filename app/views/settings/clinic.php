<?php /** @var array $errors @var array $state @var array $s @var int $outside */
$old = $GLOBALS['__old'] ?? [];
// After a failed save, show the days as the user left them (none ticked included), not the stored ones.
$days = array_map('intval', $old !== [] ? (array) ($old['open_days'] ?? []) : explode(',', $s['open_days'] ?? ''));
$val = fn($k, $d = '') => (string) ($old[$k] ?? ($s[$k] ?? $d));
?>
<?= render_partial('settings/_tabs', ['tab' => 'clinic']) ?>
<?= form_alert($state) ?>
<?php if ($outside): ?>
  <div class="alert alert-warning" role="status"><?= $outside ?> upcoming appointment<?= $outside === 1 ? ' falls' : 's fall' ?> outside the current opening hours or days. <a href="<?= e(url('appointments', ['view' => 'list'])) ?>">Check the schedule</a>.</div>
<?php endif; ?>
<form class="card card-body form" method="post" action="<?= e(url('settings/clinic')) ?>" data-validate>
  <?= csrf_field() ?>
  <div class="row g-4">
    <div class="col-lg-6 form-section">
      <h2 class="h5">Clinic information</h2>
      <p class="small text-body-secondary">Shown on bills, receipts, reports and at the end of every email.</p>
      <?= field('clinic_name', 'Clinic name', ['required' => true, 'value' => $val('clinic_name'), 'errors' => $errors, 'attrs' => ['maxlength' => 150]]) ?>
      <?= field('clinic_address', 'Address', ['value' => $val('clinic_address'), 'errors' => $errors, 'attrs' => ['maxlength' => 255]]) ?>
      <?= field('clinic_contact_number', 'Phone number', ['type' => 'tel', 'value' => $val('clinic_contact_number'), 'errors' => $errors, 'attrs' => ['maxlength' => 20]]) ?>
      <?= field('clinic_email', 'Email address', ['type' => 'email', 'value' => $val('clinic_email'), 'errors' => $errors, 'hint' => 'For owners to write to. Outgoing email is set under Notifications.', 'attrs' => ['maxlength' => 100]]) ?>
    </div>
    <div class="col-lg-6 form-section">
      <h2 class="h5">Business hours and appointments</h2>
      <p class="small text-body-secondary">Online booking and the schedule offer times only inside these hours. Existing appointments are never moved.</p>
      <div class="row g-3">
        <div class="col-6"><?= field('opening_time', 'Usually opens at', ['type' => 'time', 'required' => true, 'value' => substr($val('opening_time', '08:00'), 0, 5), 'errors' => $errors]) ?></div>
        <div class="col-6"><?= field('closing_time', 'Usually closes at', ['type' => 'time', 'required' => true, 'value' => substr($val('closing_time', '17:00'), 0, 5), 'errors' => $errors]) ?></div>
      </div>
      <fieldset class="mb-3<?= isset($errors['open_days']) ? ' has-error' : '' ?>" aria-describedby="f-open_days-error">
        <legend class="form-label">Open on <span class="text-danger" aria-hidden="true">*</span></legend>
        <div class="d-flex flex-wrap gap-2">
          <?php foreach (WEEKDAYS as $n => $d): ?>
            <div class="form-check check-chip">
              <input class="form-check-input" type="checkbox" name="open_days[]" value="<?= $n ?>" id="day-<?= $n ?>"<?= in_array($n, $days, true) ? ' checked' : '' ?>>
              <label class="form-check-label" for="day-<?= $n ?>"><?= e(substr($d, 0, 3)) ?><span class="visually-hidden"><?= e(substr($d, 3)) ?></span></label>
            </div>
          <?php endforeach; ?>
        </div>
        <p class="field-error" id="f-open_days-error" aria-live="polite"><?= isset($errors['open_days']) ? e($errors['open_days']) : '' ?></p>
      </fieldset>
      <?php
      // A day with its own hours. Empty: that day uses the usual hours above.
      $ownHours = [];
      foreach (WEEKDAYS as $n => $d) {
          $stored = preg_match('/^(\d{2}:\d{2})-(\d{2}:\d{2})$/', (string) ($s["hours_$n"] ?? ''), $m) ? [$m[1], $m[2]] : ['', ''];
          $ownHours[$n] = [(string) ($old["day_open_$n"] ?? $stored[0]), (string) ($old["day_close_$n"] ?? $stored[1])];
      }
      $anyOwn = array_filter($ownHours, fn($p) => $p[0] !== '' || $p[1] !== '') || array_filter(array_keys($errors), fn($k) => str_starts_with($k, 'day_'));
      ?>
      <details class="form-details day-hours mb-3"<?= $anyOwn ? ' open' : '' ?>>
        <summary><h3 class="h6 mb-0">Different hours on some days</h3><span class="sub d-block small text-body-secondary">Leave a day empty to use the usual hours.</span></summary>
        <div class="day-hours-grid" role="group" aria-label="Hours for each day">
          <span class="day-hours-head" aria-hidden="true"></span><span class="day-hours-head" aria-hidden="true">Opens</span><span class="day-hours-head" aria-hidden="true">Closes</span>
          <?php foreach (WEEKDAYS as $n => $d):
              $err = array_filter([$errors["day_open_$n"] ?? null, $errors["day_close_$n"] ?? null]); ?>
            <span class="day-hours-day" id="day-hours-<?= $n ?>"><?= e($d) ?></span>
            <?php foreach (['open' => [0, 'opens'], 'close' => [1, 'closes']] as $k => [$i, $word]): $f = "day_{$k}_$n"; ?>
              <input class="form-control<?= isset($errors[$f]) ? ' is-invalid' : '' ?>" type="time" id="f-<?= $f ?>" name="<?= $f ?>" value="<?= e(substr($ownHours[$n][$i], 0, 5)) ?>"
                     aria-label="<?= e("$d $word") ?>"<?= isset($errors[$f]) ? ' aria-invalid="true" aria-describedby="day-hours-' . $n . '-error"' : '' ?>>
            <?php endforeach; ?>
            <?php if ($err): ?><p class="field-error day-hours-error" id="day-hours-<?= $n ?>-error"><?= e(reset($err)) ?></p><?php endif; ?>
          <?php endforeach; ?>
        </div>
      </details>
      <?= field('appointment_duration', 'Appointment length', ['type' => 'select', 'required' => true, 'options' => array_combine(array_map('strval', SLOT_LENGTHS), array_map(fn($m) => "$m minutes", SLOT_LENGTHS)), 'value' => $val('appointment_duration', '30'), 'errors' => $errors,
          'hint' => 'The usual length of a visit, and how far apart the booking times are. Services can take longer.']) ?>
    </div>
  </div>
  <div class="form-actions d-flex flex-wrap gap-2 align-items-center"><button type="submit" class="btn btn-primary">Save clinic settings</button></div>
</form>
