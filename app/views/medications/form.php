<?php
/** @var ?array $med @var array $errors @var array $state @var array $categories @var array $batches */
$m = $med ?? [];
$v = fn($k) => $m[$k] ?? '';
$action = $med ? url('medications/' . $med['medication_id'] . '/edit') : url('medications/new');
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div>
    <?= back_link('medications', 'Medications and supplies') ?>
    <h1><?= $med ? e($med['medication_name']) : 'Add medication or supply' ?></h1>
  </div>
  <?php if ($med && function_exists('inventory_enabled')): ?>
    <a class="btn btn-secondary" href="<?= e(url('inventory/' . $med['medication_id'])) ?>"><?= icon('box') ?><span>Stock and batches</span></a>
  <?php endif; ?>
</div>
<?= form_alert($state) ?>
<form class="card card-body form" method="post" action="<?= e($action) ?>" data-validate>
  <?= csrf_field() ?>
  <div class="form-section">
    <h2>Item details</h2>
    <?= field('medication_name', 'Item name', ['required' => true, 'value' => $v('medication_name'), 'errors' => $errors, 'attrs' => ['maxlength' => 100]]) ?>
    <?= field('category', 'Category', ['required' => true, 'value' => $v('category_name'), 'errors' => $errors, 'hint' => 'Choose or type one, such as Vaccines, Antibiotics, Supplies or Pet food.', 'attrs' => ['maxlength' => 100, 'list' => 'med-category-list', 'autocomplete' => 'off']]) ?>
    <datalist id="med-category-list"><?php foreach ($categories as $c): ?><option value="<?= e($c['category_name']) ?>"><?php endforeach; ?></datalist>
    <?= field('unit_of_measure', 'Unit', ['required' => true, 'value' => $v('unit_of_measure'), 'errors' => $errors, 'hint' => 'How it is counted and sold: vial, tablet, bottle, piece, bag.', 'attrs' => ['maxlength' => 20, 'list' => 'unit-list']]) ?>
    <datalist id="unit-list"><?php foreach (['vial', 'tablet', 'capsule', 'bottle', 'ml', 'piece', 'box', 'bag', 'sachet', 'tube'] as $u): ?><option value="<?= $u ?>"><?php endforeach; ?></datalist>
    <?= field('unit_price', 'Selling price per unit (₱)', ['type' => 'number', 'required' => true, 'value' => $v('unit_price'), 'errors' => $errors, 'attrs' => ['step' => '0.01', 'min' => '0', 'max' => '999999.99', 'inputmode' => 'decimal']]) ?>
    <?= field('reorder_level', 'Reorder level', ['type' => 'number', 'required' => true, 'value' => (string) ($med ? (int) $v('reorder_level') : '5'), 'errors' => $errors, 'hint' => 'Warn the clinic when usable stock falls to this number.', 'attrs' => ['step' => '1', 'min' => '0', 'inputmode' => 'numeric']]) ?>
    <?= field('status', 'Status', ['type' => 'select', 'required' => true, 'options' => ['active' => 'In use', 'inactive' => 'No longer used'], 'value' => $v('status') ?: 'active', 'errors' => $errors]) ?>
    <?= field('description', 'Description', ['type' => 'textarea', 'value' => $v('description'), 'errors' => $errors, 'hint' => 'Dosage form, purpose, or how it should be used.', 'attrs' => ['maxlength' => 2000]]) ?>
  </div>

  <?php if (!$med): ?>
  <div class="form-section">
    <h2>Opening stock</h2>
    <p class="form-text hint">What is on the shelf today. Later deliveries are added from Inventory.</p>
    <?= field('initial_stock', 'Quantity on hand', ['type' => 'number', 'required' => true, 'value' => '0', 'errors' => $errors, 'attrs' => ['step' => '1', 'min' => '0', 'inputmode' => 'numeric']]) ?>
    <?= field('unit_cost', 'Unit cost (₱)', ['type' => 'number', 'errors' => $errors, 'hint' => 'What the clinic paid per unit. Used for the stock value in reports.', 'attrs' => ['step' => '0.01', 'min' => '0', 'inputmode' => 'decimal']]) ?>
    <?= field('batch_number', 'Batch or lot number', ['errors' => $errors, 'attrs' => ['maxlength' => 50]]) ?>
    <?= field('expiry_date', 'Expiration date', ['type' => 'date', 'errors' => $errors, 'attrs' => ['min' => date('Y-m-d'), 'data-msg-min' => 'This date has already passed. Expired stock cannot be added.']]) ?>
    <?= field('storage_location', 'Storage location', ['errors' => $errors, 'hint' => 'For example: Refrigerator 1, Cabinet B.', 'attrs' => ['maxlength' => 100]]) ?>
  </div>
  <?php elseif ($batches): ?>
  <div class="form-section">
    <h2>Stock on hand</h2>
    <ul class="list list-group list-group-flush">
      <?php foreach ($batches as $b): ?>
        <li class="list-group-item"><span>Batch <?= e($b['batch_number']) ?><span class="sub d-block small text-body-secondary"><?= e($b['storage_location'] ?: 'No location') ?></span></span>
          <span class="tabular"><?= e(stock_qty($b['stock_quantity'], (string) $v('unit_of_measure'))) ?><span class="sub d-block small text-body-secondary"><?= $b['expiry_date'] ? 'Expires ' . e(fmt_date($b['expiry_date'])) : 'No expiry' ?></span></span></li>
      <?php endforeach; ?>
    </ul>
  </div>
  <?php endif; ?>

  <div class="form-actions d-flex flex-wrap gap-2 align-items-center">
    <button type="submit" class="btn btn-primary"><?= $med ? 'Save changes' : 'Add item' ?></button>
    <a href="<?= e(url('medications')) ?>">Cancel</a>
  </div>
</form>
<?php if ($med): ?>
  <form class="form-actions d-flex flex-wrap gap-2 align-items-center" method="post" action="<?= e(url('medications/' . $med['medication_id'] . '/delete')) ?>" data-confirm="Delete “<?= e($med['medication_name']) ?>”? Items with stock history, bills or service links cannot be deleted." data-confirm-label="Delete item">
    <?= csrf_field() ?>
    <button type="submit" class="btn btn-danger btn-sm">Delete item</button>
  </form>
<?php endif; ?>
