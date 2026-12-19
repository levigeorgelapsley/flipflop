<?php
/** @var array $errors @var array $state @var ?array $appt @var array $owners @var array $catalogue @var array $catalogueData @var array $appointments @var string $presetOwner */
$old = $GLOBALS['__old'] ?? [];
if (isset($old['item_ref'])) {
    $rows = array_map(null, (array) $old['item_ref'], (array) ($old['item_qty'] ?? []));
} elseif ($appt) {
    $rows = array_map(fn($s) => ['service:' . $s['service_id'], '1'], $appt['services']);
} else {
    $rows = [];
}
if (!$rows) {
    $rows = [['', '1']];
}
$ownerSel = (string) ($old['owner_id'] ?? $presetOwner);
$apptSel = (string) ($old['appointment_id'] ?? ($appt['appointment_id'] ?? ''));
$apptOptions = [];
$visitPet = '';
foreach ($appointments[$ownerSel] ?? [] as $a) {
    $apptOptions[$a['id']] = $a['label'];
    if ((string) $a['id'] === $apptSel) {
        $visitPet = (string) $a['pet'];
    }
}
// The pet: from the visit when one is chosen, otherwise optional from the owner's pets.
$petsByOwner = $petsByOwner ?? [];
$petOptions = [];
foreach ($petsByOwner[$ownerSel] ?? [] as $p) {
    $petOptions[$p['id']] = $p['name'];
}
$petSel = $visitPet !== '' ? $visitPet : (string) ($old['pet_id'] ?? '');
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div>
    <a class="back" href="<?= e($appt ? url('appointments/' . $appt['appointment_id']) : url('billing')) ?>"><?= icon('arrow-left') ?><span><?= $appt ? 'Appointment' : 'Billing' ?></span></a>
    <h1>New bill</h1>
  </div>
</div>
<?= form_alert($state) ?>
<form class="card card-body form form-wide" method="post" action="<?= e(url('billing/new')) ?>" data-validate data-bill>
  <?= csrf_field() ?>
  <script type="application/json" id="catalogue-data"><?= json_encode($catalogueData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
  <script type="application/json" id="appointments-data"><?= json_encode($appointments, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>

  <div class="form-section">
    <h2>Owner and pet</h2>
    <?= field('owner_id', 'Owner', ['type' => 'select', 'required' => true, 'options' => $owners, 'placeholder_option' => 'Choose the owner', 'value' => $ownerSel, 'errors' => $errors, 'attrs' => ['data-owner' => '']]) ?>
    <?= field('appointment_id', 'Visit', ['type' => 'select', 'options' => $apptOptions, 'placeholder_option' => 'Walk-in, no appointment', 'value' => $apptSel, 'errors' => $errors, 'hint' => 'Completed appointments of this owner that have no bill yet. The pet comes from the visit.', 'attrs' => ['data-appointment' => '']]) ?>
    <?= field('pet_id', 'Pet', ['type' => 'select', 'options' => $petOptions, 'placeholder_option' => 'No pet named', 'value' => $petSel, 'errors' => $errors,
        'hint' => 'For a walk-in, choose which of the owner\'s pets this bill is for. It shows on the bill and the receipt.', 'attrs' => ['data-bill-pet' => ''] + ($visitPet !== '' ? ['disabled' => true] : [])]) ?>
    <script type="application/json" id="pets-data"><?= json_encode($petsByOwner, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    <?= field('billing_date', 'Invoice date', ['type' => 'date', 'required' => true, 'value' => (string) ($old['billing_date'] ?? date('Y-m-d')), 'errors' => $errors, 'attrs' => ['max' => date('Y-m-d'), 'data-msg-max' => 'The invoice date cannot be in the future.']]) ?>
    <?= field('due_date', 'Due date', ['type' => 'date', 'value' => (string) ($old['due_date'] ?? ''), 'errors' => $errors, 'hint' => 'Leave empty if the owner pays today.']) ?>
  </div>

  <fieldset class="form-section<?= isset($errors['items']) ? ' has-error' : '' ?>" aria-describedby="items-error">
    <legend><h2>Services and items</h2></legend>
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
    <h2>Discount and payment</h2>
    <?= field('discount_amount', 'Discount (₱)', ['type' => 'number', 'value' => (string) ($old['discount_amount'] ?? ''), 'errors' => $errors, 'hint' => 'One discount for the whole bill, if the clinic gives one. No tax is added.', 'attrs' => ['step' => '0.01', 'min' => '0', 'inputmode' => 'decimal', 'data-discount' => '']]) ?>
    <?= field('cash_received', 'Cash received now (₱)', ['type' => 'number', 'value' => (string) ($old['cash_received'] ?? ''), 'errors' => $errors, 'hint' => 'Leave empty if the owner will pay later. A receipt is made for this amount.', 'attrs' => ['step' => '0.01', 'min' => '0', 'inputmode' => 'decimal', 'data-cash' => '']]) ?>
    <?= field('notes', 'Notes', ['type' => 'textarea', 'value' => (string) ($old['notes'] ?? ''), 'errors' => $errors, 'attrs' => ['maxlength' => 2000]]) ?>
  </div>

  <div class="action-bar sticky-mobile bill-totals">
    <dl class="totals" aria-live="polite">
      <div><dt>Subtotal</dt><dd data-subtotal>₱0.00</dd></div>
      <div><dt>Discount</dt><dd data-discount-out>−₱0.00</dd></div>
      <div class="grand"><dt>Total</dt><dd data-total>₱0.00</dd></div>
      <div><dt>Balance after cash received</dt><dd data-balance>₱0.00</dd></div>
    </dl>
    <div class="form-actions d-flex flex-wrap gap-2 align-items-center">
      <button type="submit" class="btn btn-primary">Create bill</button>
      <a href="<?= e(url('billing')) ?>">Cancel</a>
    </div>
  </div>
</form>
