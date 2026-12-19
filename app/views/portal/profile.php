<?php /** @var array $me @var array $errors @var array $state @var string $form @var string $path */
$detailsErrors = $form === 'password' ? [] : $errors;
$pwErrors = $form === 'password' ? $errors : [];
$isOwner = $me['role'] === ROLE_OWNER;
?>
<?php if ($me['role'] === ROLE_VET): ?>
  <?= render_partial('settings/_tabs', ['tab' => 'profile']) ?>
<?php else: ?>
  <div class="page-head mb-4"><h1>My account</h1><p><?= e($me['email']) ?> · <?= e(role_label($me['role'])) ?></p></div>
<?php endif; ?>
<div class="row g-4 align-items-start">
  <section class="col-lg-7" aria-labelledby="details-title">
    <form class="card card-body form" method="post" action="<?= e(url($path)) ?>" data-validate<?= $isOwner ? '' : ' enctype="multipart/form-data"' ?>>
      <?= csrf_field() ?><input type="hidden" name="form" value="details">
      <h2 class="h5" id="details-title">Your details</h2>
      <?= $form !== 'password' ? form_alert($state) : '' ?>
      <?php if (!$isOwner): ?>
        <div class="d-flex align-items-center gap-3 mb-3">
          <?php if ($me['photo']): ?>
            <img class="avatar avatar-lg" src="<?= e(url('users/' . $me['user_id'] . '/photo')) ?>" alt="Your profile photo">
          <?php else: ?>
            <span class="avatar avatar-lg" aria-hidden="true"><?= e(mb_substr($me['first_name'], 0, 1) . mb_substr($me['last_name'], 0, 1)) ?></span>
          <?php endif; ?>
          <p class="small text-body-secondary mb-0"><?= e($me['email']) ?><br><?= e(role_label($me['role'])) ?></p>
        </div>
      <?php endif; ?>
      <?= field('first_name', 'First name', ['required' => true, 'value' => $me['first_name'], 'errors' => $detailsErrors, 'attrs' => ['maxlength' => 50, 'autocomplete' => 'given-name']]) ?>
      <?= field('last_name', 'Last name', ['required' => true, 'value' => $me['last_name'], 'errors' => $detailsErrors, 'attrs' => ['maxlength' => 50, 'autocomplete' => 'family-name']]) ?>
      <?php if (!$isOwner): ?>
        <?= field('username', 'Username', ['required' => true, 'value' => $me['username'], 'errors' => $detailsErrors, 'hint' => 'Shown to other staff. You still log in with your email address.', 'attrs' => ['maxlength' => 50, 'autocomplete' => 'username', 'data-pattern' => '[A-Za-z0-9._\-]{3,50}', 'data-msg' => 'Use 3 to 50 letters, numbers, dots, dashes or underscores, with no spaces.']]) ?>
      <?php endif; ?>
      <?= field('contact_number', 'Phone number', ['type' => 'tel', 'required' => $isOwner, 'value' => $me['contact_number'] ?? '', 'errors' => $detailsErrors, 'attrs' => ['maxlength' => 20, 'autocomplete' => 'tel']]) ?>
      <?php if ($isOwner): ?>
        <?= field('address', 'Address', ['value' => $me['address'] ?? '', 'errors' => $detailsErrors, 'attrs' => ['maxlength' => 255, 'autocomplete' => 'street-address']]) ?>
        <?= field('city', 'City', ['value' => $me['city'] ?? '', 'errors' => $detailsErrors, 'attrs' => ['maxlength' => 50]]) ?>
        <?= field('province', 'Province', ['value' => $me['province'] ?? '', 'errors' => $detailsErrors, 'attrs' => ['maxlength' => 50]]) ?>
      <?php else: ?>
        <?= field('photo', 'Profile photo', ['type' => 'file', 'errors' => $detailsErrors, 'hint' => 'JPG, PNG or WebP, up to 2 MB.' . ($me['photo'] ? ' Choosing a new photo replaces the current one.' : ''), 'attrs' => ['accept' => 'image/jpeg,image/png,image/webp']]) ?>
      <?php endif; ?>
      <p class="small text-body-secondary">To change your email address, ask <?= $isOwner ? 'the clinic' : 'a veterinarian in Settings › Users' ?>. It is the name you log in with.</p>
      <div class="form-actions d-flex flex-wrap gap-2 align-items-center"><button type="submit" class="btn btn-primary">Save details</button></div>
    </form>
  </section>
  <section class="col-lg-5" aria-labelledby="pw-title">
    <form class="card card-body form" method="post" action="<?= e(url($path)) ?>" data-validate id="password">
      <?= csrf_field() ?><input type="hidden" name="form" value="password">
      <h2 class="h5" id="pw-title">Change password</h2>
      <?= $form === 'password' ? form_alert($state) : '' ?>
      <?= field('current_password', 'Current password', ['type' => 'password', 'required' => true, 'errors' => $pwErrors, 'attrs' => ['autocomplete' => 'current-password', 'maxlength' => 72]]) ?>
      <?= field('new_password', 'New password', ['type' => 'password', 'required' => true, 'errors' => $pwErrors, 'hint' => 'At least 8 characters, with a letter and a number.', 'attrs' => ['autocomplete' => 'new-password', 'minlength' => 8, 'maxlength' => 72, 'data-pattern' => '(?=.*[A-Za-z])(?=.*\d).*', 'data-msg' => 'Use at least 8 characters, with at least one letter and one number.']]) ?>
      <?= field('new_password_confirm', 'New password again', ['type' => 'password', 'required' => true, 'errors' => $pwErrors, 'attrs' => ['autocomplete' => 'new-password', 'maxlength' => 72, 'data-match' => 'f-new_password']]) ?>
      <div class="form-actions d-flex flex-wrap gap-2 align-items-center"><button type="submit" class="btn btn-secondary">Change password</button></div>
    </form>
  </section>
</div>
