<?php /** @var int $status @var string $title @var string $message */ ?>
<div class="empty text-center py-5">
  <h1><?= e($title) ?></h1>
  <p><?= e($message ?: 'Something went wrong.') ?></p>
  <div class="actions d-flex flex-wrap gap-2 align-items-center">
    <a class="btn btn-secondary" href="<?= e(url('/')) ?>"><?= icon('home') ?><span>Go to the start page</span></a>
  </div>
</div>
