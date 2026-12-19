<?php /** @var array $errors @var array $state */ ?>
<h1>Log in</h1>
<?= form_alert($state) ?>
<form method="post" action="<?= e(url('login')) ?>" data-validate>
  <?= csrf_field() ?>
  <?= field('email', 'Email address', ['type' => 'email', 'required' => true, 'errors' => $errors, 'attrs' => ['autocomplete' => 'email', 'maxlength' => '100', 'autofocus' => true]]) ?>
  <?= field('password', 'Password', ['type' => 'password', 'required' => true, 'errors' => $errors, 'attrs' => ['autocomplete' => 'current-password', 'maxlength' => '72']]) ?>
  <div class="form-actions d-flex flex-wrap gap-2 align-items-center">
    <button type="submit" class="btn btn-primary">Log in</button>
  </div>
</form>
<?php if (function_exists('registration_enabled') && registration_enabled()): ?>
<p class="public-foot">New pet owner? <a href="<?= e(url('register')) ?>">Create an account</a> to book visits online.</p>
<?php endif; ?>
