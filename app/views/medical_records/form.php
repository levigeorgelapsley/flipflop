<?php
/** @var ?array $record @var array $errors @var array $state @var array $pets @var array $vets @var array $user @var int $presetPet */
$r = $record ?? [];
$v = fn($k) => $r[$k] ?? '';
$action = $record ? url('medical-records/' . $record['record_id'] . '/edit') : url('medical-records/new');
$rx = $GLOBALS['__old']['prescriptions'] ?? ($r['prescriptions'] ?? []);
$rx = $rx ?: [''];
$petId = (string) ($v('pet_id') ?: ($presetPet ?: ''));
$cancel = $record ? url('medical-records/' . $record['record_id']) : ($presetPet ? url('pets/' . $presetPet) : url('medical-records'));
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div>
    <a class="back" href="<?= e($cancel) ?>"><?= icon('arrow-left') ?><span>Back</span></a>
    <h1><?= $record ? 'Edit medical record' : 'Add medical record' ?></h1>
  </div>
</div>
<?= form_alert($state) ?>
<form class="card card-body form form-wide" method="post" action="<?= e($action) ?>" data-validate>
  <?= csrf_field() ?>
  <div class="form-section">
    <h2>Visit</h2>
    <?= field('pet_id', 'Pet', ['type' => 'select', 'required' => true, 'options' => $pets, 'placeholder_option' => 'Choose the pet', 'value' => $petId, 'errors' => $errors, 'hint' => 'Listed by owner.']) ?>
    <?= field('visit_date', 'Visit date', ['type' => 'date', 'required' => true, 'value' => $v('visit_date') ?: date('Y-m-d'), 'errors' => $errors, 'attrs' => ['max' => date('Y-m-d'), 'data-msg-max' => 'The visit date cannot be in the future.']]) ?>
    <?= field('record_type', 'Record type', ['type' => 'select', 'required' => true, 'options' => RECORD_TYPES, 'placeholder_option' => 'Choose the type', 'value' => (string) $v('record_type'), 'errors' => $errors]) ?>
    <div class="row g-3">
      <div class="col-6"><?= field('weight_kg', 'Weight (kg)', ['type' => 'number', 'value' => (string) $v('weight_kg'), 'errors' => $errors, 'attrs' => ['step' => '0.01', 'min' => '0.01', 'max' => '2000', 'inputmode' => 'decimal']]) ?></div>
      <div class="col-6"><?= field('temperature_c', 'Temperature (°C)', ['type' => 'number', 'value' => (string) $v('temperature_c'), 'errors' => $errors, 'attrs' => ['step' => '0.1', 'min' => '25', 'max' => '45', 'inputmode' => 'decimal']]) ?></div>
    </div>
    <?= field('veterinarian_id', 'Attending veterinarian', ['type' => 'select', 'required' => true, 'options' => $vets, 'value' => (string) ($v('veterinarian_id') ?: $user['user_id']), 'errors' => $errors]) ?>
  </div>
  <div class="form-section">
    <h2>Findings</h2>
    <?= field('symptoms', 'Chief complaint', ['type' => 'textarea', 'required' => true, 'value' => $v('symptoms'), 'errors' => $errors, 'hint' => 'Why the pet was brought in, and the symptoms seen.', 'attrs' => ['maxlength' => 5000]]) ?>
    <?= field('diagnosis', 'Diagnosis', ['type' => 'textarea', 'value' => $v('diagnosis'), 'errors' => $errors, 'attrs' => ['maxlength' => 5000]]) ?>
    <?= field('treatment', 'Treatment or procedure', ['type' => 'textarea', 'value' => $v('treatment'), 'errors' => $errors, 'attrs' => ['maxlength' => 5000]]) ?>
  </div>
  <div class="form-section">
    <h2>Prescriptions</h2>
    <p class="form-text hint">One line per medicine, with the dose and how often. Medicines given at the clinic are charged on the bill.</p>
    <div data-item-rows>
      <?php foreach ($rx as $i => $line): ?>
        <div class="item-row item-row-wide" data-item-row>
          <div class="field">
            <label class="form-label" for="rx-<?= $i ?>">Prescription</label>
            <input class="form-control" type="text" id="rx-<?= $i ?>" name="prescriptions[]" value="<?= e($line) ?>" maxlength="1000" placeholder="e.g. Amoxicillin 250 mg, 1 tablet twice a day for 7 days">
          </div>
          <button type="button" class="btn btn-secondary btn-sm item-remove" data-remove-row><?= icon('close') ?><span>Remove</span></button>
        </div>
      <?php endforeach; ?>
    </div>
    <?= isset($errors['prescriptions']) ? '<p class="field-error">' . e($errors['prescriptions']) . '</p>' : '' ?>
    <button type="button" class="btn btn-secondary btn-sm" data-add-row><?= icon('plus') ?><span>Add another prescription</span></button>
  </div>
  <div class="form-section">
    <?= field('notes', 'Veterinarian notes', ['type' => 'textarea', 'value' => $v('notes'), 'errors' => $errors, 'attrs' => ['maxlength' => 5000]]) ?>
    <?= field('status', 'Status', ['type' => 'select', 'required' => true, 'options' => RECORD_STATUSES, 'value' => $v('status') ?: 'completed', 'errors' => $errors]) ?>
  </div>
  <div class="form-actions d-flex flex-wrap gap-2 align-items-center">
    <button type="submit" class="btn btn-primary">Save medical record</button>
    <a href="<?= e($cancel) ?>">Cancel</a>
  </div>
</form>
