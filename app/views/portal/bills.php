<?php /** @var array $bills */
$owed = array_sum(array_map(fn($b) => to_cents($b['balance']), array_filter($bills, fn($b) => $b['payment_status'] !== 'paid')));
?>
<div class="page-head mb-4"><h1>Bills</h1><p>Payments are made in cash at the clinic.<?= $owed ? ' You have ' . e(peso(from_cents($owed))) . ' to pay.' : '' ?></p></div>
<?php if (!$bills): ?>
  <div class="card card-body empty text-center py-5"><h2>No bills yet</h2><p class="mb-0">Bills from your visits will appear here.</p></div>
<?php else: ?>
  <div class="table-wrap table-responsive">
    <table class="table table-hover align-middle mb-0 stack">
      <thead><tr><th>Invoice</th><th>Date</th><th>Pet</th><th class="num text-end">Amount</th><th class="num text-end">Balance</th><th>Status</th></tr></thead>
      <tbody>
        <?php foreach ($bills as $b): ?>
          <tr>
            <td><a class="row-link" href="<?= e(url('portal/bills/' . $b['bill_id'])) ?>"><?= e($b['code']) ?></a></td>
            <td data-label="Date"><?= e(fmt_date($b['billing_date'])) ?></td>
            <td data-label="Pet"><?= e($b['pet_name'] ?? '—') ?></td>
            <td data-label="Amount" class="num text-end"><?= e(peso($b['total_amount'])) ?></td>
            <td data-label="Balance" class="num text-end"><?= e(peso($b['balance'])) ?></td>
            <td data-label="Status"><?= badge($b['payment_status']) ?><?= $b['overdue'] ? ' <span class="badge badge-danger bg-danger-subtle text-body border border-danger">Past due ' . e(fmt_date($b['due_date'])) . '</span>' : '' ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
