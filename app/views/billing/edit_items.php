<?php
/** @var array $bill @var array $errors @var array $state @var array $catalogue @var array $catalogueData */
// Editing an unpaid bill: items, discount, due date and notes. The stock follows the items.
$b = $bill;
$old = $GLOBALS['__old'] ?? [];
if (isset($old['item_ref'])) {
    $rows = array_map(null, (array) $old['item_ref'], (array) ($old['item_qty'] ?? []));
} else {
    $rows = array_map(fn($it) => [$it['item_type'] . ':' . ($it['service_id'] ?? $it['medication_id']), (string) $it['quantity']], $b['items']);
}
if (!$rows) {
    $rows = [['', '1']];
}
$code = invoice_code((int) $b['bill_id']);
$discount = (string) ($old['discount_amount'] ?? ((float) $b['discount_amount'] > 0 ? $b['discount_amount'] : ''));
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div>
    <?= back_link('billing/' . $b['bill_id'], 'Bill ' . $code) ?>
    <h1>Edit bill <?= e($code) ?></h1>
  </div>
</div>
<?= form_alert($state) ?>
<form class="card card-body form form-wide" method="post" action="<?= e(url('billing/' . $b['bill_id'] . '/edit')) ?>" data-validate data-bill data-paid="<?= to_cents($b['paid']) ?>">
  <?= csrf_field() ?>
  <script type="application/json" id="catalogue-data"><?= json_encode($catalogueData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>

  <div class="form-section">
    <h2>Owner and pet</h2>
    <dl class="details">
      <div><dt>Owner</dt><dd><?= e($b['first_name'] . ' ' . $b['last_name']) ?></dd></div>
      <?php if ($b['pet_name']): ?><div><dt>Pet</dt><dd><?= e($b['pet_name']) ?></dd></div><?php endif; ?>
      <?php if ($b['appointment_id']): ?><div><dt>Visit</dt><dd><?= e(fmt_date($b['appointment_date']) . ', ' . fmt_time($b['appointment_time'])) ?></dd></div><?php endif; ?>
      <div><dt>Invoice date</dt><dd><?= e(fmt_date($b['billing_date'])) ?></dd></div>
    </dl>
  </div>

  <fieldset class="form-section<?= isset($errors['items']) ? ' has-error' : '' ?>" aria-describedby="items-hint items-error">
    <legend><h2>Services and items</h2></legend>
    <p class="form-text" id="items-hint">Items already on the bill keep the price charged. Medicine you add is taken from stock, and anything you remove goes back to stock, when you save.<?= (float) $b['paid'] > 0 ? ' ' . e(peso($b['paid'])) . ' has already been paid, so the total cannot go below that.' : '' ?></p>
    <div data-item-rows>
      <?php foreach ($rows as $i => [$ref, $qty]): ?>
        <div class="item-row bill-row" data-item-row>
          <div class="field">
            <label class="form-label" for="item-ref-<?= $i ?>">Service or item</label>
            <select class="form-select" id="item-ref-<?= $i ?>" name="item_ref[]" data-ref><?= select_options($catalogue, (string) $ref, 'Choose a service or item') ?></select>
            <p class="row-note" data-note aria-live="polite"></p>
          </div>
          <div class="field field-qty">
            <label class="form-label" for="item-qty-<?= $i ?>">Qty</label>
            <input class="form-control" type="number" id="item-qty-<?= $i ?>" name="item_qty[]" value="<?= e((string) ($qty ?: '1')) ?>" data-default="1" min="1" max="9999" step="1" inputmode="numeric" data-qty>
          </div>
          <p class="line-total" data-line aria-label="Amount">₱0.00</p>
          <button type="button" class="btn btn-secondary btn-sm item-remove" data-remove-row><?= icon('close') ?><span>Remove</span></button>
        </div>
      <?php endforeach; ?>
    </div>
    <p class="field-error" id="items-error" aria-live="polite"><?= isset($errors['items']) ? e($errors['items']) : '' ?></p>
    <button type="button" class="btn btn-secondary btn-sm" data-add-row><?= icon('plus') ?><span>Add item</span></button>
  </fieldset>

  <div class="form-section">
    <h2>Discount, due date and notes</h2>
    <?= field('discount_amount', 'Discount (₱)', ['type' => 'number', 'value' => $discount, 'errors' => $errors, 'hint' => 'One discount for the whole bill, if the clinic gives one. No tax is added.', 'attrs' => ['step' => '0.01', 'min' => '0', 'inputmode' => 'decimal', 'data-discount' => '']]) ?>
    <?= field('due_date', 'Due date', ['type' => 'date', 'value' => (string) ($old['due_date'] ?? $b['due_date']), 'errors' => $errors, 'attrs' => ['min' => $b['billing_date']]]) ?>
    <?= field('notes', 'Notes', ['type' => 'textarea', 'value' => (string) ($old['notes'] ?? $b['notes']), 'errors' => $errors, 'attrs' => ['maxlength' => 2000]]) ?>
  </div>

  <div class="action-bar sticky-mobile bill-totals">
    <dl class="totals" aria-live="polite">
      <div><dt>Subtotal</dt><dd data-subtotal>₱0.00</dd></div>
      <div><dt>Discount</dt><dd data-discount-out>−₱0.00</dd></div>
      <div class="grand"><dt>Total</dt><dd data-total>₱0.00</dd></div>
      <?php if ((float) $b['paid'] > 0): ?>
        <div><dt>Paid so far</dt><dd><?= e(peso($b['paid'])) ?></dd></div>
        <div><dt>Balance</dt><dd data-balance>₱0.00</dd></div>
      <?php endif; ?>
    </dl>
    <div class="form-actions d-flex flex-wrap gap-2 align-items-center">
      <button type="submit" class="btn btn-primary">Save changes</button>
      <a href="<?= e(url('billing/' . $b['bill_id'])) ?>">Cancel</a>
    </div>
  </div>
</form>
