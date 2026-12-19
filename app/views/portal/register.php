<?php /** @var array $errors @var array $state */ ?>
<h1>Create an account</h1>
<?= form_alert($state) ?>
<form method="post" action="<?= e(url('register')) ?>" data-validate>
  <?= csrf_field() ?>
  <?= field('first_name', 'First name', ['required' => true, 'errors' => $errors, 'attrs' => ['autocomplete' => 'given-name', 'maxlength' => 50, 'autofocus' => true]]) ?>
  <?= field('last_name', 'Last name', ['required' => true, 'errors' => $errors, 'attrs' => ['autocomplete' => 'family-name', 'maxlength' => 50]]) ?>
  <?= field('email', 'Email address', ['type' => 'email', 'required' => true, 'errors' => $errors, 'hint' => 'We send a link here to confirm it is yours.', 'attrs' => ['autocomplete' => 'email', 'maxlength' => 100]]) ?>
  <?= field('contact_number', 'Phone number', ['type' => 'tel', 'required' => true, 'errors' => $errors, 'hint' => 'So the clinic can call about your appointments.', 'attrs' => ['autocomplete' => 'tel', 'maxlength' => 20, 'inputmode' => 'tel']]) ?>
  <?= field('password', 'Password', ['type' => 'password', 'required' => true, 'errors' => $errors, 'hint' => 'At least 8 characters, with a letter and a number.', 'attrs' => ['autocomplete' => 'new-password', 'minlength' => 8, 'maxlength' => 72, 'data-pattern' => '(?=.*[A-Za-z])(?=.*\d).*', 'data-msg' => 'Use at least 8 characters, with at least one letter and one number.']]) ?>
  <?= field('password_confirm', 'Password again', ['type' => 'password', 'required' => true, 'errors' => $errors, 'attrs' => ['autocomplete' => 'new-password', 'maxlength' => 72, 'data-match' => 'f-password']]) ?>
  <div class="form-actions d-flex flex-wrap gap-2 align-items-center">
    <button type="submit" class="btn btn-primary">Create account</button>
  </div>
</form>
<p class="public-foot">Already have an account? <a href="<?= e(url('login')) ?>">Log in</a>. Clinic staff use the account the clinic gave them.</p>
