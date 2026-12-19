<?php /** @var array $bill @var array $user @var array $emails @var array $errors @var array $state */
$b = $bill;
$owing = (float) $b['balance'] > 0;
$editable = bill_items_editable($b);
$old = $GLOBALS['__old'] ?? [];
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4 no-print">
  <div>
    <?= back_link('billing', 'Billing') ?>
    <h1>Bill <?= e(invoice_code((int) $b['bill_id'])) ?></h1>
    <p><?= badge($b['payment_status']) ?><?php if ($b['overdue']): ?> <span class="badge badge-danger">Overdue since <?= e(fmt_date($b['due_date'])) ?></span><?php endif; ?></p>
  </div>
  <div class="actions d-flex flex-wrap gap-2 align-items-center">
    <?php if ($editable): ?><a class="btn btn-secondary" href="<?= e(url('billing/' . $b['bill_id'] . '/edit')) ?>"><?= icon('edit') ?><span>Edit bill</span></a><?php endif; ?>
    <?php if ($owing): ?><a class="btn btn-primary" href="#pay"><?= icon('receipt') ?><span>Record payment</span></a><?php endif; ?>
    <button type="button" class="btn btn-secondary" data-print><?= icon('print') ?><span>Print invoice</span></button>
    <a class="btn <?= $owing ? 'btn-secondary' : 'btn-primary' ?>" href="<?= e(url('billing/' . $b['bill_id'] . '/pdf')) ?>"><?= icon('download') ?><span>Download PDF</span></a>
  </div>
</div>
<?= form_alert($state) ?>

<div class="row g-4 align-items-start">
  <div class="col-lg-8 d-grid gap-4 align-content-start"><article class="card card-body invoice" aria-label="Invoice">
    <header class="invoice-head">
      <div>
        <p class="invoice-clinic"><?= e(setting('clinic_name')) ?></p>
        <p class="sub d-block small text-body-secondary"><?= e(implode(' · ', array_filter([setting('clinic_address'), setting('clinic_contact_number'), setting('clinic_email')]))) ?></p>
      </div>
      <div class="invoice-meta">
        <p class="invoice-title">Invoice <?= e(invoice_code((int) $b['bill_id'])) ?></p>
        <p>Date: <?= e(fmt_date($b['billing_date'])) ?></p>
        <?php if ($b['due_date']): ?><p>Due: <?= e(fmt_date($b['due_date'])) ?></p><?php endif; ?>
      </div>
    </header>
    <dl class="details">
      <dt>Billed to</dt><dd><a class="no-print-link" href="<?= e(url('owners/' . $b['owner_id'])) ?>"><?= e($b['first_name'] . ' ' . $b['last_name']) ?></a>
        <span class="sub d-block small text-body-secondary"><?= e(implode(' · ', array_filter([implode(', ', array_filter([$b['address'], $b['city']])), $b['contact_number']]))) ?></span></dd>
      <dt>Pet</dt><dd><?= $b['pet_name'] ? e($b['pet_name']) . ' <span class="small text-body-secondary">' . e($b['type_name']) . ' · ' . ($b['appointment_id'] ? 'visit on ' . e(fmt_date($b['appointment_date'])) : 'walk-in') . '</span>' : 'Walk-in, no pet named' ?></dd>
    </dl>
    <div class="table-wrap table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Description</th><th class="num text-end text-nowrap">Qty</th><th class="num text-end text-nowrap">Unit price</th><th class="num text-end text-nowrap">Amount</th></tr></thead>
        <tbody>
          <?php foreach ($b['items'] as $it): ?>
            <tr><td><?= e($it['name']) ?></td><td class="num text-end text-nowrap"><?= e(stock_qty((int) $it['quantity'], (string) $it['unit_of_measure'])) ?></td><td class="num text-end text-nowrap"><?= e(peso($it['unit_price'])) ?></td><td class="num text-end text-nowrap"><?= e(peso($it['total_amount'])) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <dl class="totals invoice-totals">
      <div><dt>Subtotal</dt><dd><?= e(peso($b['subtotal'])) ?></dd></div>
      <?php if ((float) $b['discount_amount'] > 0): ?><div><dt>Discount</dt><dd>−<?= e(peso($b['discount_amount'])) ?></dd></div><?php endif; ?>
      <div class="grand"><dt>Total</dt><dd><?= e(peso($b['total_amount'])) ?></dd></div>
      <div><dt>Paid</dt><dd><?= e(peso($b['paid'])) ?></dd></div>
      <div class="grand"><dt>Balance</dt><dd><?= e(peso($b['balance'])) ?></dd></div>
    </dl>
    <?php if ($b['notes']): ?><p class="invoice-notes"><strong>Notes:</strong> <?= nl2br(e($b['notes'])) ?></p><?php endif; ?>
    <p class="sub d-block small text-body-secondary">Payment in cash at the clinic. Prepared by <?= e($b['creator_first_name'] . ' ' . $b['creator_last_name']) ?>.</p>
  </article></div>

  <div class="col-lg-4 d-grid gap-4 align-content-start"><aside class="no-print">
    <?php if ($owing): ?>
      <section class="card card-body" id="pay" aria-labelledby="pay-title">
        <h2 id="pay-title">Record cash payment</h2>
        <form method="post" action="<?= e(url('billing/' . $b['bill_id'] . '/payments')) ?>" class="form" data-validate>
          <?= csrf_field() ?>
          <?= field('amount_paid', 'Amount received (₱)', ['type' => 'number', 'required' => true, 'value' => (string) ($old['amount_paid'] ?? $b['balance']), 'errors' => $errors, 'hint' => 'Balance: ' . peso($b['balance']) . '. Enter less for a partial payment.', 'attrs' => ['step' => '0.01', 'min' => '0.01', 'max' => $b['balance'], 'inputmode' => 'decimal', 'data-msg-max' => 'The balance is only ' . peso($b['balance']) . '. Give back any change.']]) ?>
          <?= field('payment_date', 'Payment date', ['type' => 'date', 'required' => true, 'value' => (string) ($old['payment_date'] ?? date('Y-m-d')), 'errors' => $errors, 'attrs' => ['max' => date('Y-m-d'), 'min' => $b['billing_date']]]) ?>
          <?= field('payment_notes', 'Notes', ['value' => (string) ($old['payment_notes'] ?? ''), 'errors' => $errors, 'attrs' => ['maxlength' => 500]]) ?>
          <button type="submit" class="btn btn-secondary"><?= icon('check') ?><span>Save payment and make receipt</span></button>
        </form>
      </section>
    <?php endif; ?>

    <section class="card card-body" aria-labelledby="payments-title">
      <h2 id="payments-title">Payments</h2>
      <?php if (!$b['payments']): ?>
        <p class="sub d-block small text-body-secondary">No payments yet.</p>
      <?php else: ?>
        <ul class="list list-group list-group-flush">
          <?php foreach ($b['payments'] as $p): ?>
            <li class="list-group-item"><span><a href="<?= e(url('billing/receipts/' . $p['transaction_id'])) ?>"><?= e($p['receipt_number']) ?></a><span class="sub d-block small text-body-secondary"><?= e(fmt_date($p['payment_date'])) ?> · <?= e($p['first_name'] . ' ' . $p['last_name']) ?></span></span><strong class="tabular"><?= e(peso($p['amount_paid'])) ?></strong></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>

    <section class="card card-body" aria-labelledby="more-title">
      <h2 id="more-title">Other actions</h2>
      <p><a href="<?= e(url('billing/' . $b['bill_id'] . '/edit')) ?>"><?= $editable ? 'Change the items, discount, due date or notes' : 'Change the due date or notes' ?></a></p>
      <form method="post" action="<?= e(url('billing/' . $b['bill_id'] . '/email')) ?>" class="form-actions d-flex flex-wrap gap-2 align-items-center">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-secondary btn-sm"><?= icon('mail') ?><span>Email the statement to the owner</span></button>
      </form>
      <?php if ($emails): ?>
        <ul class="list list-group list-group-flush">
          <?php foreach ($emails as $m): ?>
            <li class="list-group-item"><span><?= e(EMAIL_TYPES[$m['email_type']]) ?><span class="sub d-block small text-body-secondary"><?= e(fmt_datetime($m['created_at'])) ?><?= $m['status'] !== 'sent' && $m['error_message'] ? ' · ' . e($m['error_message']) : '' ?></span></span><?= badge($m['status']) ?></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <p class="sub d-block small text-body-secondary"><?= $editable ? 'The items can be changed until the bill is fully paid. The stock follows the change.' : 'The items are locked because the bill is fully paid.' ?></p>
    </section>
  </aside></div>
</div>
