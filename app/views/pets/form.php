<?php
/** @var ?array $pet @var array $errors @var array $state @var array $types @var array $breeds @var string $action @var string $cancel @var bool $chooseOwner */
$p = $pet ?? [];
$v = fn($k) => $p[$k] ?? '';
$owners = $owners ?? [];
$presetOwner = $presetOwner ?? 0;
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div>
    <a class="back" href="<?= e($cancel) ?>"><?= icon('arrow-left') ?><span><?= $pet ? e($pet['pet_name']) : 'Back' ?></span></a>
    <h1><?= $pet ? 'Edit ' . e($pet['pet_name']) : 'Add pet' ?></h1>
  </div>
</div>
<?= form_alert($state) ?>
<form class="card card-body form" method="post" action="<?= e($action) ?>" enctype="multipart/form-data" data-validate>
  <?= csrf_field() ?>
  <div class="form-section">
    <h2>About the pet</h2>
    <?php if ($chooseOwner): ?>
      <?php if (!$owners): ?>
        <div class="alert alert-warning">No owners yet. <a href="<?= e(url('owners/new')) ?>">Add the owner first</a>.</div>
      <?php endif; ?>
      <?= field('owner_id', 'Owner', ['type' => 'select', 'required' => true, 'options' => $owners, 'placeholder_option' => 'Choose the owner', 'value' => (string) ($v('owner_id') ?: $presetOwner ?: ''), 'errors' => $errors, 'hint' => 'Not listed? Add the owner first from the Owners page.']) ?>
    <?php endif; ?>
    <?= field('pet_name', 'Pet name', ['required' => true, 'value' => $v('pet_name'), 'errors' => $errors, 'attrs' => ['maxlength' => 50, 'autocomplete' => 'off']]) ?>
    <?= field('pet_type_id', 'Animal type', ['type' => 'select', 'required' => true, 'options' => $types, 'placeholder_option' => 'Choose the animal type', 'value' => (string) $v('pet_type_id'), 'errors' => $errors, 'attrs' => ['data-breed-source' => '']]) ?>
    <?= field('breed', 'Breed', ['value' => $v('breed_name'), 'errors' => $errors, 'hint' => 'Start typing to see breeds already on file, or enter a new one.', 'attrs' => ['maxlength' => 50, 'list' => 'breed-list', 'autocomplete' => 'off']]) ?>
    <datalist id="breed-list"></datalist>
    <script type="application/json" id="breed-data"><?= json_encode($breeds, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    <?= field('gender', 'Sex', ['type' => 'select', 'required' => true, 'options' => ['male' => 'Male', 'female' => 'Female', 'unknown' => 'Not known'], 'placeholder_option' => 'Choose the sex', 'value' => (string) $v('gender'), 'errors' => $errors]) ?>
    <?= field('birth_date', 'Birth date', ['type' => 'date', 'value' => $v('birth_date'), 'errors' => $errors, 'hint' => 'An estimate is fine. The age is worked out from this date.', 'attrs' => ['max' => date('Y-m-d'), 'data-msg-max' => 'The birth date cannot be in the future.']]) ?>
    <?= field('weight', 'Weight (kg)', ['type' => 'number', 'value' => $v('weight'), 'errors' => $errors, 'attrs' => ['step' => '0.01', 'min' => '0', 'max' => '999.99', 'inputmode' => 'decimal']]) ?>
    <?= field('color', 'Color or markings', ['value' => $v('color'), 'errors' => $errors, 'attrs' => ['maxlength' => 30]]) ?>
    <?= field('photo', 'Photo', ['type' => 'file', 'errors' => $errors, 'hint' => 'JPG, PNG or WebP, up to 2 MB.' . ($v('photo') ? ' Choosing a new photo replaces the current one.' : ''), 'attrs' => ['accept' => 'image/jpeg,image/png,image/webp']]) ?>
  </div>
  <div class="form-section">
    <h2>Health background</h2>
    <?= field('medical_history', 'Medical history', ['type' => 'textarea', 'value' => $v('medical_history'), 'errors' => $errors, 'hint' => 'Existing conditions, allergies, past surgeries or vaccinations from other clinics.', 'attrs' => ['maxlength' => 5000]]) ?>
    <?= field('notes', 'Notes', ['type' => 'textarea', 'value' => $v('notes'), 'errors' => $errors, 'hint' => 'For example: nervous with strangers, needs a muzzle.', 'attrs' => ['maxlength' => 2000]]) ?>
  </div>
  <div class="form-actions d-flex flex-wrap gap-2 align-items-center">
    <button type="submit" class="btn btn-primary"><?= $pet ? 'Save changes' : 'Add pet' ?></button>
    <a href="<?= e($cancel) ?>">Cancel</a>
  </div>
</form>
