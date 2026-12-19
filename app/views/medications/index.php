<?php /** @var array $rows @var int $page @var int $pages @var int $total @var string $term @var string $stock @var bool $showInactive */ ?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div>
    <h1>Medications and supplies</h1>
  </div>
  <a class="btn btn-primary" href="<?= e(url('medications/new')) ?>"><?= icon('plus') ?><span>Add item</span></a>
</div>

<form class="filters d-flex flex-wrap gap-3 align-items-end mb-4" method="get" action="<?= e(url('medications')) ?>" role="search" data-autosubmit>
  <div class="field field-grow">
    <label class="form-label" for="q">Search items</label>
    <input class="form-control" type="search" id="q" name="q" value="<?= e($term) ?>" placeholder="Item name or category" autocomplete="off">
  </div>
  <div class="field">
    <label class="form-label" for="stock">Stock level</label>
    <select class="form-select" id="stock" name="stock"><?= select_options(['low' => 'Low or out of stock', 'expiring' => 'Expired or expiring soon'], $stock, 'All items') ?></select>
  </div>
  <div class="check form-check">
    <input class="form-check-input" type="checkbox" id="inactive" name="inactive" value="1"<?= $showInactive ? ' checked' : '' ?>>
    <label class="form-check-label" for="inactive">Include items no longer used</label>
  </div>
  <button type="submit" class="btn btn-secondary"><?= icon('search') ?><span>Search</span></button>
</form>

<?php if (!$rows): ?>
  <div class="card card-body empty text-center py-5">
    <?php if ($term !== '' || $stock !== ''): ?>
      <h2>No items match</h2><p>Try another word or clear the filters.</p>
    <?php else: ?>
      <h2>No medications or supplies yet</h2><p><a href="<?= e(url('medications/new')) ?>">Add the first item</a> the clinic stocks, so it can be prescribed, billed and tracked.</p>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="table-wrap table-responsive">
    <table class="table table-hover align-middle mb-0 stack">
      <thead><tr><th>Item</th><th class="num text-end text-nowrap">Price</th><th class="num text-end text-nowrap">In stock</th><th>Stock</th><th>Expiry</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><a class="row-link" href="<?= e(url('medications/' . $r['medication_id'] . '/edit')) ?>"><?= e($r['medication_name']) ?></a>
            <span class="sub d-block small text-body-secondary"><?= e($r['category_name']) ?><?= $r['status'] === 'inactive' ? ' · no longer used' : '' ?></span></td>
          <td data-label="Price" class="num text-end text-nowrap"><?= e(peso($r['unit_price'])) ?> / <?= e($r['unit_of_measure']) ?></td>
          <td data-label="In stock" class="num text-end text-nowrap"><?= e(stock_qty($r['usable'], $r['unit_of_measure'])) ?><?= $r['expired'] ? '<span class="sub d-block small text-body-secondary">+' . e($r['expired']) . ' expired</span>' : '' ?></td>
          <td data-label="Stock"><?= badge($r['stock_status']) ?></td>
          <td data-label="Expiry"><?php if ($r['expiry_flag'] === 'expired'): ?><?= badge('expired') ?><?php elseif ($r['expiry_flag'] === 'expiring'): ?><span class="badge badge-attention">Expires <?= e(fmt_date($r['next_expiry'])) ?></span><?php else: ?><?= e($r['next_expiry'] ? fmt_date($r['next_expiry']) : '—') ?><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= pager_html($page, $pages, $total, 'medications', $total === 1 ? 'item' : 'items') ?>
<?php endif; ?>
