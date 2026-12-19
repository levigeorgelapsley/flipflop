<?php /** @var ?array $u @var array $admin @var array $errors @var array $state */
$v = fn($k, $d = '') => $u[$k] ?? $d;
$self = $u && (int) $u['user_id'] === (int) $admin['user_id'];
?>
<?= render_partial('settings/_tabs', ['tab' => 'users']) ?>
<div class="mb-3">
  <?= back_link('settings/users', 'Users') ?>
  <h2 class="h4 mt-1"><?= $u ? 'Edit ' . e(full_name($u)) : 'Add user' ?></h2>
</div>
<?= form_alert($state) ?>
<div class="row g-4 align-items-start">
  <div class="col-lg-8"><form class="card card-body form" method="post" action="<?= e(url($u ? 'settings/users/' . $u['user_id'] . '/edit' : 'settings/users/new')) ?>" data-validate>
    <?= csrf_field() ?>
    <div class="form-section">
      <h3 class="h5">Person</h3>
      <?= field('first_name', 'First name', ['required' => true, 'value' => $v('first_name'), 'errors' => $errors, 'attrs' => ['maxlength' => 50, 'autocomplete' => 'off']]) ?>
      <?= field('last_name', 'Last name', ['required' => true, 'value' => $v('last_name'), 'errors' => $errors, 'attrs' => ['maxlength' => 50, 'autocomplete' => 'off']]) ?>
      <?= field('email', 'Email address', ['type' => 'email', 'required' => true, 'value' => $v('email'), 'errors' => $errors, 'hint' => 'They log in with this address.', 'attrs' => ['maxlength' => 100, 'autocomplete' => 'off']]) ?>
      <?= field('username', 'Username', ['required' => true, 'value' => $v('username'), 'errors' => $errors, 'hint' => 'Letters, numbers, dots, dashes or underscores.', 'attrs' => ['maxlength' => 50, 'autocomplete' => 'off', 'data-pattern' => '[A-Za-z0-9._\-]{3,50}', 'data-msg' => 'Use 3 to 50 letters, numbers, dots, dashes or underscores, with no spaces.']]) ?>
      <?= field('contact_number', 'Phone number', ['type' => 'tel', 'value' => $v('contact_number'), 'errors' => $errors, 'attrs' => ['maxlength' => 20]]) ?>
    </div>
    <div class="form-section">
      <h3 class="h5">Access</h3>
      <?= field('role', 'Role', ['type' => 'select', 'required' => true, 'options' => [ROLE_STAFF => 'Clinic staff', ROLE_VET => 'Veterinarian (administrator)'], 'value' => $v('role', ROLE_STAFF), 'errors' => $errors,
          'hint' => $self ? 'You cannot change your own role.' : 'Veterinarians can also manage these settings and write medical records.', 'attrs' => $self ? ['disabled' => true] : []]) ?>
      <?php if ($self): ?><input type="hidden" name="role" value="<?= e($u['role']) ?>"><?php endif; ?>
      <?= field('status', 'Status', ['type' => 'select', 'required' => true, 'options' => ['active' => 'Active: can log in', 'inactive' => 'Turned off: cannot log in'], 'value' => $v('status', 'active'), 'errors' => $errors,
          'hint' => $self ? 'You cannot turn off your own account.' : 'Turning an account off logs the person out at once; their name stays on their records.', 'attrs' => $self ? ['disabled' => true] : []]) ?>
      <?php if ($self): ?><input type="hidden" name="status" value="active"><?php endif; ?>
    </div>
    <div class="form-section">
      <h3 class="h5"><?= $u ? 'Set a new password' : 'Password' ?></h3>
      <?php if ($u): ?><p class="small text-body-secondary">Leave empty to keep their current password. Use this if they have forgotten it, and tell them the new one in person.</p><?php endif; ?>
      <?= field('password', $u ? 'New password' : 'Password', ['type' => 'password', 'required' => !$u, 'errors' => $errors, 'hint' => 'At least 8 characters, with a letter and a number. Tell them in person; it is never emailed.', 'attrs' => ['autocomplete' => 'new-password', 'maxlength' => 72, 'minlength' => 8, 'data-pattern' => '(?=.*[A-Za-z])(?=.*\d).*', 'data-msg' => 'Use at least 8 characters, with at least one letter and one number.']]) ?>
      <?= field('password_confirm', 'Password again', ['type' => 'password', 'required' => !$u, 'errors' => $errors, 'attrs' => ['autocomplete' => 'new-password', 'maxlength' => 72, 'data-match' => 'f-password']]) ?>
    </div>
    <div class="form-actions d-flex flex-wrap gap-2 align-items-center">
      <button type="submit" class="btn btn-primary"><?= $u ? 'Save changes' : 'Add user' ?></button>
      <a href="<?= e(url('settings/users')) ?>">Cancel</a>
    </div>
  </form></div>
  <?php if ($u && !$self): ?>
    <div class="col-lg-4"><aside class="card card-body">
      <h3 class="h5">Remove account</h3>
      <p class="small">Only for accounts made by mistake. Someone who has worked in the system (appointments, bills, records) cannot be removed; turn their account off instead.</p>
      <form method="post" action="<?= e(url('settings/users/' . $u['user_id'] . '/delete')) ?>" data-confirm="Remove the account for <?= e(full_name($u)) ?>? This cannot be undone." data-confirm-label="Remove account">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-danger btn-sm">Remove account</button>
      </form>
    </aside></div>
  <?php endif; ?>
</div>
