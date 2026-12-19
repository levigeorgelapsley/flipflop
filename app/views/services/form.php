<?php
/** @var ?array $service @var array $errors @var array $state @var array $categories @var array $medications */
$s = $service ?? [];
$v = fn($k) => $s[$k] ?? '';
$action = $service ? url('services/' . $service['service_id'] . '/edit') : url('services/new');
// Supplies rows: from the form after an error, otherwise from the saved service.
if (isset($GLOBALS['__old']['item_med'])) {
    $rows = array_map(null, (array) $GLOBALS['__old']['item_med'], (array) ($GLOBALS['__old']['item_qty'] ?? []));
} else {
    $rows = array_map(fn($i) => [(string) $i['medication_id'], (string) $i['quantity']], $s['items'] ?? []);
}
if (!$rows) {
    $rows = [['', '']];
}
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div>
    <?= back_link('services', 'Services') ?>
    <h1><?= $service ? e($service['service_name']) : 'Add service' ?></h1>
    <?php if ($service): ?><p>Service code <?= e(code('SRV', $service['service_id'], 4)) ?></p><?php endif; ?>
  </div>
</div>
<?= form_alert($state) ?>
<form class="card card-body form form-wide" method="post" action="<?= e($action) ?>" data-validate>
  <?= csrf_field() ?>
  <div class="form-section">
    <h2>Service details</h2>
    <?= field('service_name', 'Service name', ['required' => true, 'value' => $v('service_name'), 'errors' => $errors, 'attrs' => ['maxlength' => 100]]) ?>
    <?= field('category', 'Category', ['required' => true, 'value' => $v('category_name'), 'errors' => $errors, 'hint' => 'Choose an existing category or type a new one, such as Consultation, Vaccination or Grooming.', 'attrs' => ['maxlength' => 100, 'list' => 'category-list', 'autocomplete' => 'off']]) ?>
    <datalist id="category-list"><?php foreach ($categories as $c): ?><option value="<?= e($c['category_name']) ?>"><?php endforeach; ?></datalist>
    <?= field('price', 'Price (₱)', ['type' => 'number', 'required' => true, 'value' => $v('price'), 'errors' => $errors, 'attrs' => ['step' => '0.01', 'min' => '0', 'max' => '999999.99', 'inputmode' => 'decimal']]) ?>
    <?= field('duration', 'Duration (minutes)', ['type' => 'number', 'required' => true, 'value' => $v('duration') ?: '30', 'errors' => $errors, 'hint' => 'Used to block the time when this service is booked.', 'attrs' => ['step' => '1', 'min' => '5', 'max' => '480', 'inputmode' => 'numeric']]) ?>
    <?= field('status', 'Status', ['type' => 'select', 'required' => true, 'options' => ['active' => 'Offered now', 'inactive' => 'Not offered'], 'value' => $v('status') ?: 'active', 'errors' => $errors]) ?>
    <?= field('description', 'Description', ['type' => 'textarea', 'value' => $v('description'), 'errors' => $errors, 'attrs' => ['maxlength' => 2000]]) ?>
    <?= field('special_instructions', 'Special instructions', ['type' => 'textarea', 'value' => $v('special_instructions'), 'errors' => $errors, 'hint' => 'For example: fasting needed for 8 hours before surgery.', 'attrs' => ['maxlength' => 2000]]) ?>
  </div>

  <div class="form-section">
    <h2>Supplies this service uses</h2>
    <p class="form-text hint">When this service is billed, these quantities are taken out of stock automatically.</p>
    <?php if (!$medications): ?>
      <p class="alert alert-info">No medications or supplies on file yet. <a href="<?= e(url('medications/new')) ?>">Add them on the Medications page</a> to link them here.</p>
    <?php else: ?>
      <div data-item-rows>
        <?php foreach ($rows as $i => [$med, $qty]): ?>
          <div class="item-row" data-item-row>
            <div class="field">
              <label class="form-label" for="item-med-<?= $i ?>">Supply</label>
              <select class="form-select" id="item-med-<?= $i ?>" name="item_med[]"><?= select_options($medications, (string) $med, 'Choose a supply') ?></select>
            </div>
            <div class="field field-qty">
              <label class="form-label" for="item-qty-<?= $i ?>">Quantity</label>
              <input class="form-control" type="number" id="item-qty-<?= $i ?>" name="item_qty[]" value="<?= e($qty) ?>" min="1" step="1" inputmode="numeric">
            </div>
            <button type="button" class="btn btn-secondary btn-sm item-remove" data-remove-row><?= icon('close') ?><span>Remove</span></button>
          </div>
        <?php endforeach; ?>
      </div>
      <?php foreach (['item_med', 'item_qty'] as $k): ?>
        <?php if (isset($errors[$k])): ?><p class="field-error"><?= e($errors[$k]) ?></p><?php endif; ?>
      <?php endforeach; ?>
      <button type="button" class="btn btn-secondary btn-sm" data-add-row><?= icon('plus') ?><span>Add another supply</span></button>
    <?php endif; ?>
  </div>

  <div class="form-actions d-flex flex-wrap gap-2 align-items-center">
    <button type="submit" class="btn btn-primary"><?= $service ? 'Save changes' : 'Add service' ?></button>
    <a href="<?= e(url('services')) ?>">Cancel</a>
  </div>
</form>
<?php if ($service): ?>
  <form class="form-actions d-flex flex-wrap gap-2 align-items-center" method="post" action="<?= e(url('services/' . $service['service_id'] . '/delete')) ?>" data-confirm="Delete the service “<?= e($service['service_name']) ?>”? Services already used on appointments or bills cannot be deleted." data-confirm-label="Delete service">
    <?= csrf_field() ?>
    <button type="submit" class="btn btn-danger btn-sm">Delete service</button>
  </form>
<?php endif; ?>
