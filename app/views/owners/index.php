<?php /** @var array $rows @var int $page @var int $pages @var int $total @var string $term */ ?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div>
    <h1>Owners</h1>
  </div>
  <a class="btn btn-primary" href="<?= e(url('owners/new')) ?>"><?= icon('plus') ?><span>Add owner</span></a>
</div>

<form class="filters d-flex flex-wrap gap-3 align-items-end mb-4" method="get" action="<?= e(url('owners')) ?>" role="search">
  <div class="field field-grow">
    <label class="form-label" for="q">Search owners</label>
    <input class="form-control" type="search" id="q" name="q" value="<?= e($term) ?>" placeholder="Name, phone, email or pet name" autocomplete="off">
  </div>
  <button type="submit" class="btn btn-secondary"><?= icon('search') ?><span>Search</span></button>
  <?php if ($term !== ''): ?><a href="<?= e(url('owners')) ?>">Clear search</a><?php endif; ?>
</form>

<?php if (!$rows): ?>
  <div class="card card-body empty text-center py-5">
    <?php if ($term !== ''): ?>
      <h2>No owners match “<?= e($term) ?>”</h2>
      <p>Check the spelling, try part of the name, or add the owner.</p>
    <?php else: ?>
      <h2>No owners yet</h2>
      <p><a href="<?= e(url('owners/new')) ?>">Add the first owner</a>, then register their pets.</p>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="table-wrap table-responsive">
    <table class="table table-hover align-middle mb-0 stack">
      <thead><tr><th>Name</th><th>Contact</th><th>Pets</th><th>Online account</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><a class="row-link" href="<?= e(url('owners/' . $r['user_id'])) ?>"><?= e($r['last_name'] . ', ' . $r['first_name']) ?></a><span class="sub d-block small text-body-secondary"><?= e($r['city']) ?></span></td>
          <td data-label="Contact"><?= e($r['contact_number']) ?><span class="sub d-block small text-body-secondary"><?= e($r['email']) ?></span></td>
          <td data-label="Pets"><?= $r['pet_count'] ? e($r['pet_names']) : '<span class="sub d-block small text-body-secondary">None yet</span>' ?></td>
          <td data-label="Online account"><?= $r['status'] === 'pending' ? badge('pending') : ($r['has_login'] ? badge('active') : '<span class="sub d-block small text-body-secondary">Not registered</span>') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= pager_html($page, $pages, $total, 'owners', $total === 1 ? 'owner' : 'owners') ?>
<?php endif; ?>
