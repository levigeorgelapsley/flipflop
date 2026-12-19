<?php /** @var string $tab */ ?>
<div class="page-head mb-3"><h1>Settings</h1></div>
<nav class="settings-tabs mb-4" aria-label="Settings sections" data-scroll-tabs>
  <ul class="nav nav-underline flex-nowrap">
    <?php foreach (SETTINGS_TABS as $key => [$label, $ic]): ?>
      <li class="nav-item"><a class="nav-link d-flex align-items-center gap-2<?= $key === $tab ? ' active' : '' ?>"<?= $key === $tab ? ' aria-current="page"' : '' ?> href="<?= e(url('settings/' . $key)) ?>"><?= icon($ic) ?><span><?= e($label) ?></span></a></li>
    <?php endforeach; ?>
  </ul>
</nav>
