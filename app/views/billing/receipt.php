<?php /** @var array $payment @var array $bill @var array $user */
$p = $payment;
$b = $bill;
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4 no-print">
  <div>
    <?= $user['role'] === ROLE_OWNER ? back_link('portal/bills', 'My bills') : back_link('billing/' . $b['bill_id'], 'Bill ' . invoice_code((int) $b['bill_id'])) ?>
    <h1>Receipt <?= e($p['receipt_number']) ?></h1>
  </div>
  <div class="actions d-flex flex-wrap gap-2 align-items-center">
    <button type="button" class="btn btn-secondary" data-print><?= icon('print') ?><span>Print receipt</span></button>
    <a class="btn btn-primary" href="<?= e(url('billing/receipts/' . $p['transaction_id'] . '/pdf')) ?>"><?= icon('download') ?><span>Download PDF</span></a>
  </div>
</div>
<article class="card card-body invoice receipt" aria-label="Official receipt">
  <header class="invoice-head">
    <div>
      <p class="invoice-clinic"><?= e(setting('clinic_name')) ?></p>
      <p class="sub d-block small text-body-secondary"><?= e(implode(' · ', array_filter([setting('clinic_address'), setting('clinic_contact_number'), setting('clinic_email')]))) ?></p>
    </div>
    <div class="invoice-meta">
      <p class="invoice-title">Official receipt</p>
      <p>No. <?= e($p['receipt_number']) ?></p>
      <p>Date: <?= e(fmt_date($p['payment_date'])) ?></p>
    </div>
  </header>
  <dl class="details">
    <dt>Received from</dt><dd><?= e($b['first_name'] . ' ' . $b['last_name']) ?></dd>
    <dt>Amount</dt><dd class="receipt-amount"><?= e(peso($p['amount_paid'])) ?> in cash</dd>
    <dt>For</dt><dd>Invoice <?= e(invoice_code((int) $b['bill_id'])) ?> of <?= e(fmt_date($b['billing_date'])) ?><?= $b['pet_name'] ? ' · ' . e($b['pet_name']) : '' ?></dd>
    <dt>Invoice total</dt><dd><?= e(peso($b['total_amount'])) ?></dd>
    <dt>Balance after all payments</dt><dd><?= e(peso($b['balance'])) ?></dd>
    <?php if ($p['notes']): ?><dt>Notes</dt><dd><?= e($p['notes']) ?></dd><?php endif; ?>
    <dt>Received by</dt><dd><?= e($p['staff_first_name'] . ' ' . $p['staff_last_name']) ?></dd>
  </dl>
</article>
