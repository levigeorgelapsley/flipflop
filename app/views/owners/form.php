<?php /** @var ?array $owner @var array $errors @var array $state */
$o = $owner ?? [];
$v = fn($k) => $o[$k] ?? '';
$action = $owner ? url('owners/' . $owner['user_id'] . '/edit') : url('owners/new');
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div>
    <?= $owner ? back_link('owners/' . $owner['user_id'], full_name($owner)) : back_link('owners', 'Owners') ?>
    <h1><?= $owner ? 'Edit owner' : 'Add owner' ?></h1>
  </div>
</div>
<?= form_alert($state) ?>
<form class="card card-body form" method="post" action="<?= e($action) ?>" data-validate>
  <?= csrf_field() ?>
  <div class="form-section">
    <h2>Name and contact</h2>
    <?= field('first_name', 'First name', ['required' => true, 'value' => $v('first_name'), 'errors' => $errors, 'attrs' => ['maxlength' => 50, 'autocomplete' => 'off']]) ?>
    <?= field('last_name', 'Last name', ['required' => true, 'value' => $v('last_name'), 'errors' => $errors, 'attrs' => ['maxlength' => 50, 'autocomplete' => 'off']]) ?>
    <?= field('email', 'Email address', ['type' => 'email', 'required' => true, 'value' => $v('email'), 'errors' => $errors, 'hint' => 'Appointment confirmations and receipts are sent here.', 'attrs' => ['maxlength' => 100, 'autocomplete' => 'off']]) ?>
    <?= field('contact_number', 'Phone number', ['type' => 'tel', 'required' => true, 'value' => $v('contact_number'), 'errors' => $errors, 'attrs' => ['maxlength' => 20, 'inputmode' => 'tel']]) ?>
  </div>
  <div class="form-section">
    <h2>Address</h2>
    <?= field('address', 'Street address', ['value' => $v('address'), 'errors' => $errors, 'hint' => 'House number, street, purok or barangay', 'attrs' => ['maxlength' => 255]]) ?>
    <?= field('city', 'City', ['value' => $o ? $v('city') : 'General Santos City', 'errors' => $errors, 'attrs' => ['maxlength' => 50]]) ?>
    <?= field('province', 'Province', ['value' => $o ? $v('province') : 'South Cotabato', 'errors' => $errors, 'attrs' => ['maxlength' => 50]]) ?>
  </div>
  <div class="form-section">
    <?= field('notes', 'Additional notes', ['type' => 'textarea', 'value' => $v('notes'), 'errors' => $errors, 'hint' => 'Anything that helps the clinic serve this owner, such as the best time to call.', 'attrs' => ['maxlength' => 2000]]) ?>
  </div>
  <div class="form-actions d-flex flex-wrap gap-2 align-items-center">
    <button type="submit" class="btn btn-primary"><?= $owner ? 'Save changes' : 'Add owner' ?></button>
    <a href="<?= e($owner ? url('owners/' . $owner['user_id']) : url('owners')) ?>">Cancel</a>
  </div>
</form>
