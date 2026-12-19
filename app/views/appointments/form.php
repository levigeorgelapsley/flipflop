<?php
/** @var ?array $appt @var array $errors @var array $state @var array $sel @var array $slots @var array $petsByOwner @var array $services
 *  @var array $owners @var array $vets @var array $hours @var bool $isOwner @var string $action @var string $cancel */
$petOptions = [];
if ($sel['owner_id'] !== '') {
    foreach ($petsByOwner[$sel['owner_id']] ?? [] as $p) {
        $petOptions[$p['id']] = $p['name'];
    }
}
$timeOptions = [];
foreach ($slots as $s) {
    $timeOptions[$s] = fmt_time($s);
}
if ($sel['time'] !== '' && !isset($timeOptions[$sel['time']])) {
    $timeOptions = [$sel['time'] => fmt_time($sel['time']) . ' (not free)'] + $timeOptions;
}
$chosen = array_flip($sel['services']);
$total = 0.0;
$minutes = 0;
foreach ($services as $list) {
    foreach ($list as $s) {
        if (isset($chosen[(string) $s['service_id']])) {
            $total += (float) $s['price'];
            $minutes += (int) $s['duration'];
        }
    }
}
$minutes = max($hours['slot'], $minutes);
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div>
    <a class="back" href="<?= e($cancel) ?>"><?= icon('arrow-left') ?><span>Back</span></a>
    <h1><?= $appt ? 'Reschedule appointment' : ($isOwner ? 'Request an appointment' : 'Add appointment') ?></h1>
  </div>
</div>
<?= form_alert($state) ?>
<form class="card card-body form" method="post" action="<?= e($action) ?>" data-validate data-booking
      data-slots-url="<?= e(url('appointments/slots')) ?>" data-exclude="<?= e((string) ($appt['appointment_id'] ?? '')) ?>" data-slot="<?= (int) $hours['slot'] ?>">
  <?= csrf_field() ?>
  <script type="application/json" id="pets-data"><?= json_encode($petsByOwner, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>

  <div class="form-section">
    <h2>Pet</h2>
    <?php if (!$isOwner): ?>
      <?= field('owner_id', 'Owner', ['type' => 'select', 'required' => true, 'options' => $owners, 'placeholder_option' => 'Choose the owner', 'value' => $sel['owner_id'], 'errors' => $errors, 'attrs' => ['data-owner' => '']]) ?>
      <p class="field-links"><a href="<?= e(url('owners/new')) ?>">New owner? Add them first</a></p>
    <?php endif; ?>
    <?= field('pet_id', 'Pet', ['type' => 'select', 'required' => true, 'options' => $petOptions, 'placeholder_option' => $isOwner || $sel['owner_id'] !== '' ? 'Choose the pet' : 'Choose the owner first', 'value' => $sel['pet_id'], 'errors' => $errors, 'attrs' => ['data-pet' => '']]) ?>
  </div>

  <fieldset class="form-section<?= isset($errors['services']) ? ' has-error' : '' ?>" aria-describedby="f-services-error">
    <legend><h2>Services</h2></legend>
    <?php if (!$services): ?>
      <p class="alert alert-warning">No services are set up yet.<?php if (!$isOwner): ?> <a href="<?= e(url('services/new')) ?>">Add services</a> first.<?php endif; ?></p>
    <?php endif; ?>
    <?php foreach ($services as $category => $list): ?>
      <p class="check-group-label"><?= e($category) ?></p>
      <?php foreach ($list as $s): ?>
        <div class="check form-check check-card">
          <input class="form-check-input" type="checkbox" id="svc-<?= (int) $s['service_id'] ?>" name="services[]" value="<?= (int) $s['service_id'] ?>"
                 data-price="<?= e($s['price']) ?>" data-duration="<?= (int) $s['duration'] ?>"<?= isset($chosen[(string) $s['service_id']]) ? ' checked' : '' ?>>
          <label class="form-label" for="svc-<?= (int) $s['service_id'] ?>"><span><?= e($s['service_name']) ?></span><span class="small text-body-secondary"><?= e(peso($s['price'])) ?> · <?= (int) $s['duration'] ?> min</span></label>
        </div>
      <?php endforeach; ?>
    <?php endforeach; ?>
    <p class="field-error" id="f-services-error" aria-live="polite"><?= isset($errors['services']) ? e($errors['services']) : '' ?></p>
  </fieldset>

  <div class="form-section">
    <h2>Date and time</h2>
    <?= field('appointment_date', 'Date', ['type' => 'date', 'required' => true, 'value' => $sel['date'], 'errors' => $errors, 'attrs' => ['min' => date('Y-m-d'), 'data-msg-min' => 'Choose today or a later date.', 'data-date' => '']]) ?>
    <?php if ($isOwner): ?>
      <?= field('preferred_vet_id', 'Preferred veterinarian', ['type' => 'select', 'options' => $vets, 'placeholder_option' => 'No preference', 'value' => $sel['preferred'], 'errors' => $errors, 'hint' => 'Optional. The clinic tries to match your choice, but may assign another veterinarian. It does not change the times you can pick.']) ?>
    <?php else: ?>
      <?= field('veterinarian_id', 'Veterinarian', ['type' => 'select', 'options' => $vets, 'placeholder_option' => 'Any available veterinarian', 'value' => $sel['vet'], 'errors' => $errors, 'hint' => 'Needed for a confirmed appointment. A pending request can be assigned later.', 'attrs' => ['data-vet' => '']]) ?>
    <?php endif; ?>
    <?= field('appointment_time', 'Time', ['type' => 'select', 'required' => true, 'options' => $timeOptions, 'placeholder_option' => $timeOptions ? 'Choose a time' : 'No free times on this day', 'value' => $sel['time'], 'errors' => $errors,
        'hint' => 'Only free times are listed, for a visit of ' . $minutes . ' minutes.', 'attrs' => ['data-time' => '']]) ?>
  </div>

  <div class="form-section">
    <?php if (!$isOwner && !$appt): ?>
      <?= field('status', 'Status', ['type' => 'select', 'required' => true, 'options' => ['confirmed' => 'Confirmed: email the owner the details now', 'pending' => 'Pending: confirm it later'], 'value' => $sel['status'], 'errors' => $errors]) ?>
    <?php endif; ?>
    <?= field('notes', $isOwner ? 'Reason for the visit' : 'Notes', ['type' => 'textarea', 'value' => $sel['notes'], 'errors' => $errors, 'hint' => $isOwner ? 'Symptoms or anything the veterinarian should know.' : 'Reason for the visit, or instructions for the veterinarian.', 'attrs' => ['maxlength' => 2000]]) ?>
  </div>

  <div class="action-bar sticky-mobile">
    <p class="total" aria-live="polite">Estimated <span data-total><?= e(peso($total)) ?></span> <span class="small text-body-secondary">· <span data-minutes><?= $minutes ?></span> min</span></p>
    <div class="form-actions d-flex flex-wrap gap-2 align-items-center">
      <button type="submit" class="btn btn-primary"><?= $appt ? 'Save new time' : ($isOwner ? 'Request appointment' : 'Add appointment') ?></button>
      <a href="<?= e($cancel) ?>">Cancel</a>
    </div>
  </div>
</form>
