<?php /** @var array $rows @var int $page @var int $pages @var int $total @var string $term @var ?int $typeId @var string $verification @var array $types */
$verificationOptions = ['verified' => 'Verified by the clinic', 'unverified' => 'Added online, not yet verified'];
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div>
    <h1>Pets</h1>
  </div>
  <a class="btn btn-primary" href="<?= e(url('pets/new')) ?>"><?= icon('plus') ?><span>Add pet</span></a>
</div>

<?php /* On a phone the search stays in view and the two lists wait behind "Filters"; on desktop nothing is hidden. */ ?>
<form class="filters filters-search-first d-flex flex-wrap gap-3 align-items-end mb-4" method="get" action="<?= e(url('pets')) ?>" role="search" data-autosubmit>
  <div class="field field-grow">
    <label class="form-label" for="q">Search pets</label>
    <input class="form-control" type="search" id="q" name="q" value="<?= e($term) ?>" placeholder="Pet, owner, breed or phone" autocomplete="off">
  </div>
  <?= filter_toggle('pets-more-filters', [$types[$typeId] ?? null, $verificationOptions[$verification] ?? null]) ?>
  <div class="filters-more" id="pets-more-filters">
    <div class="field">
      <label class="form-label" for="type">Animal type</label>
      <select class="form-select" id="type" name="type"><?= select_options($types, (string) $typeId, 'All types') ?></select>
    </div>
    <div class="field">
      <label class="form-label" for="verification">Verification</label>
      <select class="form-select" id="verification" name="verification"><?= select_options($verificationOptions, $verification, 'All pets') ?></select>
    </div>
  </div>
  <button type="submit" class="btn btn-secondary"><?= icon('search') ?><span>Search</span></button>
  <?php if ($term !== '' || $typeId || $verification !== ''): ?><a href="<?= e(url('pets')) ?>">Clear filters</a><?php endif; ?>
</form>

<?php if (!$rows): ?>
  <div class="card card-body empty text-center py-5">
    <?php if ($term !== '' || $typeId || $verification !== ''): ?>
      <h2>No pets match these filters</h2>
      <p>Check the spelling, try part of the name, or clear the filters.</p>
    <?php else: ?>
      <h2>No pets yet</h2>
      <p><a href="<?= e(url('pets/new')) ?>">Add the first pet</a>. Its owner needs to be added first.</p>
    <?php endif; ?>
  </div>
<?php else: ?>
  <?php /* the pets list is a photo grid, at desktop and phone width. */ ?>
  <ul class="pet-grid">
  <?php foreach ($rows as $r): ?>
    <li class="pet-card">
      <?php if ($r['photo']): ?>
        <img class="pet-card-photo" src="<?= e(url('pets/' . $r['pet_id'] . '/photo')) ?>" alt="Photo of <?= e($r['pet_name']) ?>" loading="lazy">
      <?php else: ?>
        <span class="pet-card-photo pet-card-photo-empty" aria-hidden="true"><?= icon('paw') ?></span>
      <?php endif; ?>
      <div class="pet-card-body">
        <a class="pet-card-name" href="<?= e(url('pets/' . $r['pet_id'])) ?>"><?= e($r['pet_name']) ?></a>
        <span class="pet-card-meta"><?= e($r['type_name']) ?><?= $r['breed_name'] ? ' · ' . e($r['breed_name']) : '' ?> · <?= e(ucfirst($r['gender'])) ?> · <?= e(pet_age($r['birth_date'])) ?></span>
        <span class="pet-card-owner">Owner <a href="<?= e(url('owners/' . $r['owner_id'])) ?>"><?= e($r['first_name'] . ' ' . $r['last_name']) ?></a></span>
        <?php if ($r['verification_status'] === 'unverified'): ?><span class="pet-card-badge"><?= badge('unverified') ?></span><?php endif; ?>
      </div>
    </li>
  <?php endforeach; ?>
  </ul>
  <?= pager_html($page, $pages, $total, 'pets', $total === 1 ? 'pet' : 'pets') ?>
<?php endif; ?>
