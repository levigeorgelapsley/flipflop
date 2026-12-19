<?php /** @var array $rows @var int $page @var int $pages @var int $total @var string $from @var string $to @var string $status @var ?int $ownerId @var string $term @var bool $money @var ?array $summary @var array $aging @var ?string $ownerName */
$statusOptions = ['outstanding' => 'Not fully paid', 'overdue' => 'Overdue'] + PAYMENT_STATUS_LABELS;
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div>
    <h1>Billing</h1>
  </div>
  <a class="btn btn-primary" href="<?= e(url('billing/new', $ownerId ? ['owner_id' => $ownerId] : [])) ?>"><?= icon('plus') ?><span>New bill</span></a>
</div>

<?php if ($money): // the clinic's totals are for the veterinarian only ?>
<section class="owed mb-4" aria-labelledby="owed-title">
  <div class="owed-line">
    <h2 id="owed-title" class="owed-label">Still owed</h2>
    <p class="owed-value"><?= e(peso($summary['outstanding'])) ?></p>
    <p class="owed-note"><?php if ($summary['owed_bills']): ?><a href="<?= e(url('billing', ['status' => 'outstanding'])) ?>"><?= e($summary['owed_bills']) ?> bill<?= $summary['owed_bills'] === 1 ? '' : 's' ?> not fully paid</a><?php else: ?>Every bill is paid.<?php endif; ?></p>
  </div>

<details class="card card-body aging"<?= $status === 'overdue' ? ' open' : '' ?>>
  <summary><h2>Accounts receivable by age</h2></summary>
  <table class="table table-hover align-middle mb-0">
    <thead><tr><th>Days past due</th><th class="num text-end text-nowrap">Bills</th><th class="num text-end text-nowrap">Amount owed</th></tr></thead>
    <tbody>
      <?php foreach ($aging as $a): ?>
        <tr><td><?= e($a['label']) ?></td><td class="num text-end text-nowrap"><?= (int) $a['count'] ?></td><td class="num text-end text-nowrap"><?= e(peso($a['amount'])) ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <p class="sub d-block small text-body-secondary">Bills without a due date are counted from the invoice date.</p>
</details>
</section>
<?php endif; ?>

<?php
// The "Filters" toggle at phone width names what is narrowing the list (the default range is the last three months).
$defaultRange = $from === date('Y-m-01', strtotime('-2 months')) && $to === date('Y-m-d');
$activeFilters = [
    $term !== '' ? '“' . $term . '”' : null,
    $defaultRange ? null : fmt_period($from, $to),
    $status !== '' ? ($statusOptions[$status] ?? $status) : null,
];
?>
<?= filter_toggle('billing-filters', $activeFilters) ?>
<form class="filters d-flex flex-wrap gap-3 align-items-end mb-4" id="billing-filters" method="get" action="<?= e(url('billing')) ?>" role="search" data-autosubmit data-collapsible-filters>
  <?php if ($ownerId): ?><input type="hidden" name="owner_id" value="<?= (int) $ownerId ?>"><?php endif; ?>
  <div class="field field-grow"><label class="form-label" for="q">Search bills</label><input class="form-control" type="search" id="q" name="q" value="<?= e($term) ?>" placeholder="Invoice number, owner, pet or phone" autocomplete="off"></div>
  <div class="field"><label class="form-label" for="from">From</label><input class="form-control" type="date" id="from" name="from" value="<?= e($from) ?>"></div>
  <div class="field"><label class="form-label" for="to">To</label><input class="form-control" type="date" id="to" name="to" value="<?= e($to) ?>"></div>
  <div class="field"><label class="form-label" for="status">Payment status</label><select class="form-select" id="status" name="status"><?= select_options($statusOptions, $status, 'All bills') ?></select></div>
  <button type="submit" class="btn btn-secondary"><?= icon('search') ?><span>Show</span></button>
</form>
<?php if ($money): ?>
<p class="period-totals"><span class="period-totals-dates"><?= e(fmt_period($from, $to)) ?></span>
  <span>Billed <strong><?= e(peso($summary['billed'])) ?></strong> on <?= (int) $summary['invoices'] ?> invoice<?= $summary['invoices'] === 1 ? '' : 's' ?></span>
  <span>Cash collected <strong><?= e(peso($summary['collected'])) ?></strong></span></p>
<?php endif; ?>
<?php if ($ownerName): ?><p class="filter-note">Showing bills for <strong><?= e($ownerName) ?></strong>. <a href="<?= e(url('billing')) ?>">Show all bills</a></p><?php endif; ?>

<?php if (!$rows): ?>
  <div class="card card-body empty text-center py-5">
    <h2>No bills match</h2>
    <p>Change the dates or filters, or <a href="<?= e(url('billing/new')) ?>">create a bill</a> after a visit.</p>
  </div>
<?php else: ?>
  <div class="table-wrap table-responsive">
    <table class="table table-hover align-middle mb-0 stack">
      <thead><tr><th>Invoice</th><th>Owner</th><th class="num text-end text-nowrap">Total</th><th class="num text-end text-nowrap">Balance</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><a class="row-link" href="<?= e(url('billing/' . $r['bill_id'])) ?>"><?= e($r['code']) ?></a><span class="sub d-block small text-body-secondary"><?= e(fmt_date($r['billing_date'])) ?></span></td>
          <td data-label="Owner"><?= e($r['first_name'] . ' ' . $r['last_name']) ?><span class="sub d-block small text-body-secondary"><?= $r['pet_name'] ? e($r['pet_name']) : 'Walk-in' ?></span></td>
          <td data-label="Total" class="num text-end text-nowrap"><?= e(peso($r['total_amount'])) ?></td>
          <td data-label="Balance" class="num text-end text-nowrap"><?= (float) $r['balance'] > 0 ? '<strong>' . e(peso($r['balance'])) . '</strong>' : e(peso(0)) ?></td>
          <td data-label="Status"><?= badge($r['payment_status']) ?><?php if ($r['overdue']): ?> <span class="badge badge-danger">Overdue since <?= e(fmt_date($r['due_date'])) ?></span><?php elseif ($r['due_date'] && $r['payment_status'] !== 'paid'): ?><span class="sub d-block small text-body-secondary">Due <?= e(fmt_date($r['due_date'])) ?></span><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= pager_html($page, $pages, $total, 'billing', $total === 1 ? 'bill' : 'bills') ?>
<?php endif; ?>
