<?php /** @var string $email @var bool $mailReady */ ?>
<h1>Check your email</h1>
<p class="lead">We sent a message to <strong><?= e($email) ?></strong> with the next step. Open it and follow the link to finish.</p>
<?php if (!$mailReady): ?>
  <p>The clinic's outgoing email is not switched on yet, so the message may not arrive for a while. If you cannot wait, call or visit the clinic and the staff can activate your account.</p>
<?php else: ?>
  <p>Nothing there? Look in your spam folder. The link works for 48 hours.</p>
<?php endif; ?>
<p class="public-foot"><a href="<?= e(url('login')) ?>">Go to log in</a></p>
