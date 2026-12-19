<?php /** @var array $b */ ?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4 no-print">
  <div>
    <?= back_link('portal/bills', 'Bills') ?>
    <h1>Bill <?= e(invoice_code((int) $b['bill_id'])) ?></h1>
    <p><?= e(fmt_date($b['billing_date'])) ?><?= $b['pet_name'] ? ' · ' . e($b['pet_name']) : '' ?> · <?= badge($b['payment_status']) ?></p>
  </div>
  <div class="actions d-flex flex-wrap gap-2 align-items-center">
    <button type="button" class="btn btn-secondary" data-print><?= icon('print') ?><span>Print</span></button>
    <a class="btn btn-primary" href="<?= e(url('billing/' . $b['bill_id'] . '/pdf')) ?>"><?= icon('download') ?><span>Download PDF</span></a>
  </div>
</div>
<div class="card card-body invoice">
  <div class="table-wrap table-responsive mb-3">
    <table class="table align-middle mb-0 stack">
      <thead><tr><th>Item</th><th class="num text-end">Quantity</th><th class="num text-end">Price</th><th class="num text-end">Amount</th></tr></thead>
      <tbody>
        <?php foreach ($b['items'] as $i): ?>
          <tr><td><?= e($i['name']) ?></td><td data-label="Quantity" class="num text-end"><?= e(stock_qty((int) $i['quantity'], (string) $i['unit_of_measure'])) ?></td>
            <td data-label="Price" class="num text-end"><?= e(peso($i['unit_price'])) ?></td><td data-label="Amount" class="num text-end"><?= e(peso($i['total_amount'])) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <dl class="details ms-auto mb-3">
    <dt>Subtotal</dt><dd class="num text-end"><?= e(peso($b['subtotal'])) ?></dd>
    <?php if ((float) $b['discount_amount'] > 0): ?><dt>Discount</dt><dd class="num text-end">−<?= e(peso($b['discount_amount'])) ?></dd><?php endif; ?>
    <dt>Total</dt><dd class="num text-end fw-bold"><?= e(peso($b['total_amount'])) ?></dd>
    <dt>Paid</dt><dd class="num text-end"><?= e(peso($b['paid'])) ?></dd>
    <dt>Balance</dt><dd class="num text-end fw-bold"><?= e(peso($b['balance'])) ?></dd>
  </dl>
  <?php if ((float) $b['balance'] > 0): ?>
    <p class="mb-3">Please pay the balance in cash at the clinic<?= $b['due_date'] ? ' by ' . e(fmt_date($b['due_date'])) : '' ?>.</p>
  <?php endif; ?>
  <?php if ($b['payments']): ?>
    <h2 class="h6">Payments</h2>
    <ul class="list list-group list-group-flush">
      <?php foreach ($b['payments'] as $p): ?>
        <li class="list-group-item"><span><?= e(fmt_date($p['payment_date'])) ?> · <?= e($p['receipt_number']) ?></span>
          <span class="d-flex gap-3 align-items-center"><span class="num"><?= e(peso($p['amount_paid'])) ?></span><a class="no-print" href="<?= e(url('billing/receipts/' . $p['transaction_id'])) ?>">Receipt</a></span></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</div>
