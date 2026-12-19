<?php /** @var array $rows @var int $page @var int $pages @var int $total @var string $term @var string $stock @var string $category @var array $summary @var array $categories */ ?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div>
    <h1>Inventory</h1>
  </div>
  <a class="btn btn-primary" href="<?= e(url('medications/new')) ?>"><?= icon('plus') ?><span>Add new item</span></a>
</div>

<div class="metrics metrics-ledger inv-ledger row row-cols-2 row-cols-lg-4 g-3 mb-4">
  <div class="col"><a class="card card-body h-100 metric" href="<?= e(url('inventory')) ?>">
    <p class="metric-label">Total items</p><p class="metric-value"><?= (int) $summary['items'] ?></p>
    <p class="metric-note">Stock value <?= e(peso($summary['value'])) ?> at cost</p></a></div>
  <div class="col"><a class="card card-body h-100 metric is-success" href="<?= e(url('inventory', ['stock' => 'in'])) ?>">
    <p class="metric-label">In stock</p><p class="metric-value"><?= (int) $summary['in'] ?></p>
    <p class="metric-note">Above the reorder level</p></a></div>
  <div class="col"><a class="card card-body h-100 metric<?= $summary['low'] ? ' is-attention' : '' ?>" href="<?= e(url('inventory', ['stock' => 'low'])) ?>">
    <p class="metric-label">Low stock</p><p class="metric-value"><?= (int) $summary['low'] ?></p>
    <p class="metric-note">At or below the reorder level</p></a></div>
  <div class="col"><a class="card card-body h-100 metric<?= $summary['out'] ? ' is-danger' : '' ?>" href="<?= e(url('inventory', ['stock' => 'out'])) ?>">
    <p class="metric-label">Out of stock</p><p class="metric-value"><?= (int) $summary['out'] ?></p>
    <p class="metric-note">No usable stock left</p></a></div>
</div>

<?php
$stockLevels = ['in' => 'In stock', 'low' => 'Low or out of stock', 'out' => 'Out of stock', 'expiring' => 'Expired or expiring soon'];
// The "Filters" toggle at phone width names what is narrowing the list.
$activeFilters = [
    $term !== '' ? '“' . $term . '”' : null,
    $category !== '' ? ($categories[$category] ?? $category) : null,
    $stock !== '' ? ($stockLevels[$stock] ?? $stock) : null,
];
?>
<?= filter_toggle('inventory-filters', $activeFilters) ?>
<form class="filters d-flex flex-wrap gap-3 align-items-end mb-4" id="inventory-filters" method="get" action="<?= e(url('inventory')) ?>" role="search" data-autosubmit data-collapsible-filters>
  <div class="field field-grow">
    <label class="form-label" for="q">Search items</label>
    <input class="form-control" type="search" id="q" name="q" value="<?= e($term) ?>" placeholder="Item name or category" autocomplete="off">
  </div>
  <div class="field">
    <label class="form-label" for="category">Category</label>
    <select class="form-select" id="category" name="category"><?= select_options($categories, $category, 'All categories') ?></select>
  </div>
  <div class="field">
    <label class="form-label" for="stock">Stock level</label>
    <select class="form-select" id="stock" name="stock"><?= select_options($stockLevels, $stock, 'All items') ?></select>
  </div>
  <button type="submit" class="btn btn-secondary"><?= icon('search') ?><span>Search</span></button>
</form>

<?php if (!$rows): ?>
  <div class="card card-body empty text-center py-5">
    <?php if ($term !== '' || $stock !== '' || $category !== ''): ?>
      <h2>No items match</h2><p>Try another word, or <a href="<?= e(url('inventory')) ?>">show all items</a>.</p>
    <?php else: ?>
      <h2>Nothing in inventory yet</h2><p><a href="<?= e(url('medications/new')) ?>">Add the first item</a> with its opening stock, so it can be tracked, billed and reordered on time.</p>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="table-wrap table-responsive">
    <table class="table table-hover align-middle mb-0 stack">
      <thead><tr><th>Item</th><th class="num text-end text-nowrap">Current stock</th><th class="num text-end text-nowrap">Reorder level</th><th class="num text-end text-nowrap">Unit cost</th><th class="num text-end text-nowrap">Selling price</th><th>Status</th><th><span class="visually-hidden">Actions</span></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><a class="row-link" href="<?= e(url('inventory/' . $r['medication_id'])) ?>"><?= e($r['medication_name']) ?></a>
            <span class="sub d-block small text-body-secondary"><?= e($r['category_name']) ?></span></td>
          <td data-label="Current stock" class="num text-end text-nowrap"><?= e(stock_qty($r['usable'], $r['unit_of_measure'])) ?><?= $r['expired'] ? '<span class="sub d-block small text-body-secondary">+' . e($r['expired']) . ' expired</span>' : '' ?></td>
          <td data-label="Reorder level" class="num text-end text-nowrap"><?= e($r['reorder_level']) ?></td>
          <td data-label="Unit cost" class="num text-end text-nowrap"><?= e(peso($r['cost'])) ?></td>
          <td data-label="Selling price" class="num text-end text-nowrap"><?= e(peso($r['unit_price'])) ?></td>
          <td data-label="Status"><?= badge($r['stock_status']) ?><?php if ($r['expiring']): ?> <span class="badge badge-attention"><?= $r['expired'] ? 'Has expired stock' : 'Expires ' . e(fmt_date($r['next_expiry'])) ?></span><?php endif; ?></td>
          <td class="row-actions">
            <a class="btn btn-secondary btn-sm" href="<?= e(url('inventory/' . $r['medication_id'], ['action' => 'restock'])) ?>#restock"><?= icon('plus') ?><span>Restock</span></a>
            <a class="btn btn-secondary btn-sm" href="<?= e(url('medications/' . $r['medication_id'] . '/edit')) ?>"><?= icon('edit') ?><span>Edit</span></a>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= pager_html($page, $pages, $total, 'inventory', $total === 1 ? 'item' : 'items') ?>
<?php endif; ?>
