<?php /** @var array $user @var array $errors @var array $state @var string $token */ ?>
<h1>Set your password</h1>
<p class="lead">Hello <?= e($user['first_name']) ?>. Choose a password for <strong><?= e($user['email']) ?></strong>. Your pets and visits already on file at the clinic will be in your account.</p>
<?= form_alert($state) ?>
<form method="post" action="<?= e(url('account/setup/' . $token)) ?>" data-validate>
  <?= csrf_field() ?>
  <?= field('password', 'Password', ['type' => 'password', 'required' => true, 'errors' => $errors, 'hint' => 'At least 8 characters, with a letter and a number.', 'attrs' => ['autocomplete' => 'new-password', 'minlength' => 8, 'maxlength' => 72, 'autofocus' => true, 'data-pattern' => '(?=.*[A-Za-z])(?=.*\d).*', 'data-msg' => 'Use at least 8 characters, with at least one letter and one number.']]) ?>
  <?= field('password_confirm', 'Password again', ['type' => 'password', 'required' => true, 'errors' => $errors, 'attrs' => ['autocomplete' => 'new-password', 'maxlength' => 72, 'data-match' => 'f-password']]) ?>
  <div class="form-actions d-flex flex-wrap gap-2 align-items-center">
    <button type="submit" class="btn btn-primary">Save password</button>
  </div>
</form>
