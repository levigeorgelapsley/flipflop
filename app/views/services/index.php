<?php /** @var array $rows @var int $page @var int $pages @var int $total @var string $term @var string $status */ ?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div>
    <h1>Services</h1>
  </div>
  <a class="btn btn-primary" href="<?= e(url('services/new')) ?>"><?= icon('plus') ?><span>Add service</span></a>
</div>

<form class="filters d-flex flex-wrap gap-3 align-items-end mb-4" method="get" action="<?= e(url('services')) ?>" role="search" data-autosubmit>
  <div class="field field-grow">
    <label class="form-label" for="q">Search services</label>
    <input class="form-control" type="search" id="q" name="q" value="<?= e($term) ?>" placeholder="Service or category" autocomplete="off">
  </div>
  <div class="field">
    <label class="form-label" for="status">Status</label>
    <select class="form-select" id="status" name="status"><?= select_options(['active' => 'Offered now', 'inactive' => 'Not offered'], $status, 'All services') ?></select>
  </div>
  <button type="submit" class="btn btn-secondary"><?= icon('search') ?><span>Search</span></button>
</form>

<?php if (!$rows): ?>
  <div class="card card-body empty text-center py-5">
    <?php if ($term !== '' || $status !== ''): ?>
      <h2>No services match</h2><p>Try another word or clear the filters.</p>
    <?php else: ?>
      <h2>No services yet</h2><p><a href="<?= e(url('services/new')) ?>">Add the first service</a> the clinic offers, so it can be booked and billed.</p>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="table-wrap table-responsive">
    <table class="table table-hover align-middle mb-0 stack">
      <thead><tr><th>Code</th><th>Service</th><th class="num text-end text-nowrap">Price</th><th class="num text-end text-nowrap">Duration</th><th>Supplies used</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td data-label="Code" class="tabular"><?= e(code('SRV', $r['service_id'], 4)) ?></td>
          <td><a class="row-link" href="<?= e(url('services/' . $r['service_id'] . '/edit')) ?>"><?= e($r['service_name']) ?></a><span class="sub d-block small text-body-secondary"><?= e($r['category_name']) ?></span></td>
          <td data-label="Price" class="num text-end text-nowrap"><?= e(peso($r['price'])) ?></td>
          <td data-label="Duration" class="num text-end text-nowrap"><?= e($r['duration']) ?> min</td>
          <td data-label="Supplies used"><?= $r['supplies'] ? e($r['supplies']) : '<span class="sub d-block small text-body-secondary">None</span>' ?></td>
          <td data-label="Status"><?= badge($r['status']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= pager_html($page, $pages, $total, 'services', $total === 1 ? 'service' : 'services') ?>
<?php endif; ?>
