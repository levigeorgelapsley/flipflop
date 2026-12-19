<?php
/** @var string $content @var string $title */
$user = current_user();
$flashes = take_flashes();
$clinic = setting('clinic_name', 'Paws, Beaks & Hooves Veterinary Clinic');
$home = url($user ? home_path_for($user) : '/');
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(($title ?? 'Clinic') . ' · Paws, Beaks & Hooves') ?></title>
<link rel="stylesheet" href="<?= e(asset('vendor/bootstrap/bootstrap.min.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<link rel="icon" href="<?= e(asset('favicon.svg')) ?>" type="image/svg+xml">
<script src="<?= e(asset('vendor/bootstrap/bootstrap.bundle.min.js')) ?>" defer></script>
<script src="<?= e(asset('js/early.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
<?php foreach (($scripts ?? []) as $s): ?>
<script src="<?= e(asset('js/' . $s . '.js')) ?>" defer></script>
<?php endforeach; ?>
</head>
<body>
<a class="skip-link visually-hidden-focusable" href="#main">Skip to content</a>

<header class="topbar shell navbar sticky-top d-lg-none px-3 py-2">
  <a class="brand navbar-brand d-flex align-items-center gap-2 m-0" href="<?= e($home) ?>">
    <span class="brand-mark"><?= icon('paw') ?></span>
    <span class="brand-name">Paws, Beaks &amp; Hooves</span>
  </a>
  <button type="button" class="btn btn-secondary btn-sm" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-controls="sidebar" aria-expanded="false">
    <?= icon('menu') ?><span>Menu</span>
  </button>
</header>

<aside class="sidebar shell offcanvas-lg offcanvas-start" id="sidebar" tabindex="-1" aria-label="Main menu">
  <div class="offcanvas-header d-lg-none">
    <span class="fw-bold">Menu</span>
    <button type="button" class="btn btn-secondary btn-sm ms-auto" data-bs-dismiss="offcanvas" data-bs-target="#sidebar"><?= icon('close') ?><span>Close</span></button>
  </div>
  <div class="offcanvas-body d-flex flex-column p-0 h-100">
    <a class="brand d-flex align-items-center gap-3 text-decoration-none px-3 pt-4 pb-3" href="<?= e($home) ?>">
      <span class="brand-mark"><?= icon('paw') ?></span>
      <span class="brand-name">Paws, Beaks &amp; Hooves<small>Veterinary Clinic</small></span>
    </a>
    <?php if ($user): ?>
    <nav class="nav nav-pills flex-column flex-nowrap flex-grow-1 overflow-auto px-2">
      <?php foreach (nav_items($user) as $group => $links): ?>
        <?php if ($group !== ''): ?><p class="nav-group"><?= e($group) ?></p><?php endif; ?>
        <?php foreach ($links as [$path, $ic, $label]): $cur = is_current_nav($path); ?>
          <a class="nav-link<?= $cur ? ' active' : '' ?>" href="<?= e(url($path)) ?>"<?= $cur ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><span><?= e($label) ?></span></a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-foot px-3 pt-3 pb-3">
      <div class="d-flex align-items-center gap-2 mb-1">
        <?php if (!empty($user['photo']) && $user['role'] !== ROLE_OWNER): ?><img class="avatar" src="<?= e(url('users/' . $user['user_id'] . '/photo')) ?>" alt=""><?php endif; ?>
        <p class="who mb-0"><?= e(full_name($user)) ?><small><?= e(role_label($user['role'])) ?></small></p>
      </div>
      <form method="post" action="<?= e(url('logout')) ?>">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-link link-button p-0"><?= icon('logout') ?><span>Log out</span></button>
      </form>
    </div>
    <?php endif; ?>
  </div>
</aside>

<main class="main" id="main" tabindex="-1">
  <div class="container-fluid main-inner">
    <?php foreach ($flashes as $f): $err = $f['type'] === 'error'; ?>
      <div class="alert <?= $err ? 'alert-danger' : 'alert-' . e($f['type']) ?> d-flex align-items-start gap-2" role="<?= $err ? 'alert' : 'status' ?>">
        <?= icon($err ? 'alert' : 'check') ?><span><?= e($f['message']) ?></span>
      </div>
    <?php endforeach; ?>
    <?= $content ?>
  </div>
</main>
</body>
</html>
