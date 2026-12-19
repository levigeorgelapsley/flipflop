<?php /** @var array $item @var array $errors @var array $state @var string $open */
$i = $item;
$unit = $i['unit_of_measure'];
$restockErrors = $open === 'restock' ? $errors : [];
$adjustErrors = $open === 'adjust' ? $errors : [];
$withStock = array_filter($i['batches'], fn($b) => (int) $b['stock_quantity'] > 0 || $b['expiry_date'] === null || $b['expiry_date'] >= date('Y-m-d'));
$batchOptions = [];
foreach ($i['batches'] as $b) {
    $batchOptions[$b['inventory_id']] = $b['batch_number'] . ' · ' . stock_qty($b['stock_quantity'], $unit) . ($b['expiry_date'] ? ' · expires ' . fmt_date($b['expiry_date']) : '');
}
$today = date('Y-m-d');
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div>
    <?= back_link('inventory', 'Inventory') ?>
    <h1><?= e($i['medication_name']) ?></h1>
    <p><?= badge($i['stock_status']) ?> <span class="small text-body-secondary"><?= e($i['category_name']) ?> · sold at <?= e(peso($i['unit_price'])) ?> per <?= e($unit) ?></span></p>
  </div>
  <div class="actions d-flex flex-wrap gap-2 align-items-center">
    <a class="btn btn-secondary" href="<?= e(url('medications/' . $i['medication_id'] . '/edit')) ?>"><?= icon('edit') ?><span>Edit item details</span></a>
  </div>
</div>
<?= form_alert($state) ?>

<div class="metrics metrics-ledger row row-cols-2 row-cols-lg-3 g-3 mb-4">
  <div class="col"><div class="card card-body h-100 metric<?= $i['stock_status'] === 'out of stock' ? ' is-danger' : ($i['stock_status'] === 'low stock' ? ' is-attention' : '') ?>">
    <p class="metric-label">Usable stock</p><p class="metric-value"><?= e($i['usable']) ?> <span class="metric-unit"><?= e((int) $i['usable'] === 1 ? $unit : unit_plural($unit)) ?></span></p>
    <p class="metric-note">Reorder at <?= e($i['reorder_level']) ?></p></div></div>
  <div class="col"><div class="card card-body h-100 metric">
    <p class="metric-label">Next expiry</p><p class="metric-value metric-value-sm"><?= e($i['next_expiry'] ? fmt_date($i['next_expiry']) : '—') ?></p>
    <p class="metric-note"><?= $i['expired'] ? e(stock_qty($i['expired'], $unit)) . ' already expired' : 'No expired stock' ?></p></div></div>
  <div class="col"><div class="card card-body h-100 metric">
    <p class="metric-label">Stock value at cost</p><p class="metric-value metric-value-sm"><?= e(peso($i['stock_value'])) ?></p>
    <p class="metric-note">Usable batches only</p></div></div>
</div>

<div class="row g-4 align-items-start">
  <div class="col-lg-8 d-grid gap-4 align-content-start"><div class="d-grid gap-4 align-content-start">
    <section class="card card-body" aria-labelledby="batches-title">
      <h2 id="batches-title">Batches</h2>
      <p class="form-text hint">Billing takes stock from the batch that expires first. Expired batches are never used.</p>
      <?php if (!$i['batches']): ?>
        <p class="empty-inline">No stock has been received yet. <a href="#restock">Add the first delivery</a>.</p>
      <?php else: ?>
        <div class="table-wrap table-responsive">
          <table class="table table-hover align-middle mb-0 stack">
            <thead><tr><th>Batch</th><th class="num text-end text-nowrap">Quantity</th><th>Expires</th><th class="num text-end text-nowrap">Unit cost</th><th>Stored in</th></tr></thead>
            <tbody>
            <?php foreach ($i['batches'] as $b): $expired = $b['expiry_date'] !== null && $b['expiry_date'] < $today; ?>
              <tr<?= (int) $b['stock_quantity'] === 0 ? ' class="is-muted"' : '' ?>>
                <td><?= e($b['batch_number']) ?></td>
                <td data-label="Quantity" class="num text-end text-nowrap"><?= e(stock_qty($b['stock_quantity'], $unit)) ?></td>
                <td data-label="Expires"><?= $b['expiry_date'] ? e(fmt_date($b['expiry_date'])) : 'Does not expire' ?><?= $expired && (int) $b['stock_quantity'] > 0 ? ' ' . badge('expired') : '' ?></td>
                <td data-label="Unit cost" class="num text-end text-nowrap"><?= e(peso($b['unit_cost'])) ?></td>
                <td data-label="Stored in"><?= e($b['storage_location'] ?: '—') ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>

    <section class="card card-body" aria-labelledby="history-title">
      <h2 id="history-title">Stock history</h2>
      <?php if (!$i['history']): ?>
        <p class="empty-inline">No stock movements yet.</p>
      <?php else: ?>
        <div class="table-wrap table-responsive">
          <table class="table table-hover align-middle mb-0 stack">
            <thead><tr><th>When</th><th>What happened</th><th class="num text-end text-nowrap">Change</th><th class="num text-end text-nowrap">Batch quantity</th><th>By</th></tr></thead>
            <tbody>
            <?php foreach ($i['history'] as $t): $c = (int) $t['quantity_change']; ?>
              <tr>
                <td><?= e(fmt_datetime($t['created_at'])) ?></td>
                <td data-label="What happened"><?= e($t['reason']) ?><span class="sub d-block small text-body-secondary">Batch <?= e($t['batch_number']) ?></span></td>
                <td data-label="Change" class="num text-end text-nowrap <?= $c < 0 ? 'qty-out' : 'qty-in' ?>"><?= $c > 0 ? '+' . $c : '−' . abs($c) ?></td>
                <td data-label="Batch quantity" class="num text-end text-nowrap"><?= e($t['previous_quantity']) ?> → <?= e($t['new_quantity']) ?></td>
                <td data-label="By"><?= e($t['first_name'] . ' ' . $t['last_name']) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>
  </div></div>

  <div class="col-lg-4 d-grid gap-4 align-content-start"><div class="d-grid gap-4 align-content-start">
    <form class="card card-body form" id="restock" method="post" action="<?= e(url('inventory/' . $i['medication_id'] . '/restock')) ?>" data-validate>
      <?= csrf_field() ?>
      <h2>Restock</h2>
      <p class="form-text hint">Record a delivery. Stock with a new expiry date goes in as its own batch.</p>
      <?= field('quantity', "Quantity received ($unit)", ['type' => 'number', 'required' => true, 'errors' => $restockErrors, 'attrs' => ['min' => '1', 'step' => '1', 'inputmode' => 'numeric']]) ?>
      <?= field('batch_number', 'Batch or lot number', ['errors' => $restockErrors, 'hint' => 'From the box or invoice. Same number as a batch above adds to it.', 'attrs' => ['maxlength' => 50, 'list' => 'batch-list', 'autocomplete' => 'off']]) ?>
      <datalist id="batch-list"><?php foreach ($withStock as $b): ?><option value="<?= e($b['batch_number']) ?>"><?php endforeach; ?></datalist>
      <?= field('expiry_date', 'Expiration date', ['type' => 'date', 'errors' => $restockErrors, 'attrs' => ['min' => $today]]) ?>
      <?= field('unit_cost', 'Unit cost (₱)', ['type' => 'number', 'errors' => $restockErrors, 'value' => $i['batches'] ? (string) end($i['batches'])['unit_cost'] : '', 'attrs' => ['step' => '0.01', 'min' => '0', 'inputmode' => 'decimal']]) ?>
      <?= field('storage_location', 'Storage location', ['errors' => $restockErrors, 'value' => $i['batches'] ? (string) ($i['batches'][0]['storage_location'] ?? '') : '', 'attrs' => ['maxlength' => 100]]) ?>
      <?= field('reason', 'Note', ['errors' => $restockErrors, 'hint' => 'Supplier or delivery receipt number, if useful.', 'attrs' => ['maxlength' => 255]]) ?>
      <div class="form-actions d-flex flex-wrap gap-2 align-items-center"><button type="submit" class="btn btn-primary"><?= icon('plus') ?><span>Add to stock</span></button></div>
    </form>

    <?php if ($i['batches']): ?>
    <details class="card card-body form-details" id="adjust"<?= $open === 'adjust' ? ' open' : '' ?>>
      <summary><h2>Adjust stock</h2><span class="sub d-block small text-body-secondary">Expired, damaged, used without billing, or a count correction</span></summary>
      <form class="form" method="post" action="<?= e(url('inventory/' . $i['medication_id'] . '/adjust')) ?>" data-validate>
        <?= csrf_field() ?>
        <?= field('inventory_id', 'Batch', ['type' => 'select', 'required' => true, 'options' => $batchOptions, 'errors' => $adjustErrors, 'value' => (string) $i['batches'][0]['inventory_id']]) ?>
        <?= field('direction', 'Adjustment', ['type' => 'select', 'required' => true, 'options' => ['subtract' => 'Take away from stock', 'add' => 'Add to stock'], 'errors' => $adjustErrors, 'value' => 'subtract']) ?>
        <?= field('adjust_quantity', "Quantity ($unit)", ['type' => 'number', 'required' => true, 'errors' => $adjustErrors, 'attrs' => ['min' => '1', 'step' => '1', 'inputmode' => 'numeric']]) ?>
        <?= field('reason_code', 'Reason', ['type' => 'select', 'required' => true, 'options' => ADJUST_REASONS, 'errors' => $adjustErrors, 'placeholder_option' => 'Choose a reason']) ?>
        <?= field('reason_details', 'Details', ['errors' => $adjustErrors, 'hint' => 'Needed when the reason is Other.', 'attrs' => ['maxlength' => 255]]) ?>
        <div class="form-actions d-flex flex-wrap gap-2 align-items-center"><button type="submit" class="btn btn-secondary"><?= icon('check') ?><span>Save adjustment</span></button></div>
      </form>
    </details>
    <?php endif; ?>
  </div></div>
</div>
