<?php /** @var array $pets */ ?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div><h1>My pets</h1><p>Pets you add online are checked by the clinic at their first visit.</p></div>
  <a class="btn btn-primary" href="<?= e(url('portal/pets/new')) ?>"><?= icon('plus') ?><span>Add a pet</span></a>
</div>
<?php if (!$pets): ?>
  <div class="card card-body empty text-center py-5"><h2>No pets yet</h2><p class="mb-0"><a href="<?= e(url('portal/pets/new')) ?>">Add your first pet</a> to request appointments and see their records.</p></div>
<?php else: ?>
  <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3">
    <?php foreach ($pets as $p): ?>
      <div class="col"><a class="card card-body h-100 metric" href="<?= e(url('portal/pets/' . $p['pet_id'])) ?>">
        <?php if ($p['photo']): ?><img class="pet-photo" src="<?= e(url('pets/' . $p['pet_id'] . '/photo')) ?>" alt="Photo of <?= e($p['pet_name']) ?>" loading="lazy"><?php endif; ?>
        <p class="h5 mb-1"><?= e($p['pet_name']) ?></p>
        <p class="metric-note mb-2"><?= e($p['type_name']) ?><?= $p['breed_name'] ? ' · ' . e($p['breed_name']) : '' ?> · <?= e(pet_age($p['birth_date'])) ?></p>
        <span><?= badge($p['verification_status']) ?></span>
      </a></div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
