<?php
/** @var string $content @var string $title */
$flashes = take_flashes();
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(($title ?? 'Welcome') . ' · Paws, Beaks & Hooves') ?></title>
<link rel="stylesheet" href="<?= e(asset('vendor/bootstrap/bootstrap.min.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<link rel="icon" href="<?= e(asset('favicon.svg')) ?>" type="image/svg+xml">
<script src="<?= e(asset('vendor/bootstrap/bootstrap.bundle.min.js')) ?>" defer></script>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</head>
<body>
<?php $clinic = clinic_identity(); $where = implode(' · ', array_filter([$clinic['kind'], $clinic['city']], 'strlen')); ?>
<div class="public">
  <header class="public-head">
    <a class="brand d-inline-flex align-items-center gap-3 text-decoration-none" href="<?= e(url('login')) ?>">
      <span class="brand-mark"><?= icon('paw') ?></span>
      <span class="brand-name"><?= clinic_name_html($clinic['name']) ?><?php if ($where !== ''): ?><small><?= e($where) ?></small><?php endif; ?></span>
    </a>
  </header>
  <main class="public-main" id="main">
    <div class="public-card">
      <div class="stripe" aria-hidden="true"><span class="t"></span><span class="c"></span><span class="y"></span></div>
      <?php foreach ($flashes as $f): $err = $f['type'] === 'error'; ?>
        <div class="alert <?= $err ? 'alert-danger' : 'alert-' . e($f['type']) ?>" role="<?= $err ? 'alert' : 'status' ?>"><span><?= e($f['message']) ?></span></div>
      <?php endforeach; ?>
      <?= $content ?>
    </div>
  </main>
  <?php /* After the card in the page order: the form is what people come for. On wide screens CSS places this
     in the clinic panel on the left; on phones it is the small print under the card. */ ?>
  <div class="public-intro">
    <?php /* The hero is the clinic itself, from Settings. No word ever splits across lines, and
       "&" never ends one. On phones the logo above already names the clinic,
       so the heading is kept for screen readers and the small print is just the details. The tagline and the
       sentence under it were removed. */ ?>
    <h2 class="public-name"><?= clinic_name_html($clinic['name']) ?></h2>
    <?php if ($where !== ''): ?><p class="public-name-sub"><?= e($where) ?></p><?php endif; ?>
    <?php $addr = trim(setting('clinic_address')); $phone = trim(setting('clinic_contact_number')); ?>
    <dl class="public-clinic">
      <?php if ($addr !== ''): ?><div><dt>Address</dt><dd><?= e($addr) ?></dd></div><?php endif; ?>
      <?php if ($phone !== ''): ?><div><dt>Phone</dt><dd><a href="tel:<?= e(preg_replace('/[^\d+]/', '', $phone)) ?>"><?= e($phone) ?></a></dd></div><?php endif; ?>
      <?php if (($hours = hours_summary()) !== ''): ?><div><dt>Clinic hours</dt><dd><?= e($hours) ?></dd></div><?php endif; ?>
    </dl>
  </div>
</div>
</body>
</html>
