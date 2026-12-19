<?php
/** @var array $user @var array $m @var array $today @var array $attention @var array $upcoming @var array $requests @var string $stamp @var bool $money */
$name = $user['role'] === ROLE_VET ? 'Dr. ' . $user['last_name'] : $user['first_name'];
$lowCount = count($attention['low_stock']);
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div>
    <h1>Welcome, <?= e($name) ?>!</h1>
  </div>
  <a class="btn btn-primary" href="<?= e(url('appointments/new')) ?>"><?= icon('plus') ?><span>Add appointment</span></a>
</div>

<?= render_partial('appointments/_requests', ['requests' => $requests]) ?>

<div class="alert alert-info" role="status" data-schedule-stamp="<?= e($stamp) ?>" data-stamp-url="<?= e(url('appointments/stamp')) ?>" hidden>
  <?= icon('clock') ?><div><p>Appointments have changed since you opened this page.</p>
  <button type="button" class="btn btn-secondary btn-sm" data-reload>Show the latest</button></div>
</div>

<div class="dash">
<section class="dash-figures" aria-labelledby="metrics-title">
  <h2 id="metrics-title" class="visually-hidden dash-figures-title">Clinic figures</h2>
  <div class="metrics metrics-ledger row row-cols-2 row-cols-lg-3 g-3 mb-4" data-live-metrics data-src="<?= e(url('dashboard/metrics')) ?>">
    <div class="col"><a class="card card-body h-100 metric" href="<?= e(url('appointments', ['view' => 'list', 'from' => $m['from'], 'to' => $m['to']])) ?>">
      <p class="metric-label">Appointments this month</p>
      <p class="metric-value" data-metric="total_appointments"><?= e($m['total_appointments']) ?></p>
      <p class="metric-note"><span data-metric="today_appointments"><?= e($m['today_appointments']) ?></span> today</p>
    </a></div>
    <div class="col"><a class="card card-body h-100 metric<?= $m['pending_appointments'] ? ' is-attention' : '' ?>" href="<?= e(url('appointments', ['view' => 'list', 'status' => 'pending', 'from' => date('Y-m-d'), 'to' => date('Y-m-d', strtotime('+1 year'))])) ?>">
      <p class="metric-label">Pending appointments</p>
      <p class="metric-value" data-metric="pending_appointments"><?= e($m['pending_appointments']) ?></p>
      <p class="metric-note">Waiting to be confirmed</p>
    </a></div>
    <div class="col"><a class="card card-body h-100 metric is-success" href="<?= e(url('appointments', ['view' => 'list', 'status' => 'completed', 'from' => $m['from'], 'to' => $m['to']])) ?>">
      <p class="metric-label">Completed appointments</p>
      <p class="metric-value" data-metric="completed_appointments"><?= e($m['completed_appointments']) ?></p>
      <p class="metric-note">This month</p>
    </a></div>
    <?php if ($money): // earnings and amounts owed: veterinarian only ?>
    <div class="col"><a class="card card-body h-100 metric" href="<?= e(url('reports/billing', ['from' => $m['from'], 'to' => $m['to']])) ?>">
      <p class="metric-label">Total revenue</p>
      <p class="metric-value" data-metric="total_revenue"><?= e(peso($m['total_revenue'])) ?></p>
      <p class="metric-note">Cash received this month</p>
    </a></div>
    <div class="col"><a class="card card-body h-100 metric<?= (float) $m['pending_payments'] > 0 ? ' is-attention' : '' ?>" href="<?= e(url('billing', ['status' => 'outstanding'])) ?>">
      <p class="metric-label">Pending payments</p>
      <p class="metric-value" data-metric="pending_payments"><?= e(peso($m['pending_payments'])) ?></p>
      <p class="metric-note"><?= e($m['unpaid_bills']) ?> bill<?= $m['unpaid_bills'] === 1 ? '' : 's' ?> not fully paid</p>
    </a></div>
    <?php endif; ?>
    <div class="col"><a class="card card-body h-100 metric<?= $m['low_stock'] ? ' is-danger' : '' ?>" href="<?= e(url('inventory', ['stock' => 'low'])) ?>">
      <p class="metric-label">Low stock alerts</p>
      <p class="metric-value" data-metric="low_stock"><?= e($m['low_stock']) ?></p>
      <p class="metric-note">At or below the reorder level</p>
    </a></div>
  </div>
  <p class="form-text hint" aria-live="polite">Last updated <span data-metric="updated"><?= e(date('g:i A')) ?></span>.</p>
</section>

<div class="row g-4 align-items-start">
  <div class="col-lg-8 d-grid gap-4 align-content-start"><section class="card card-body dash-today" aria-labelledby="today-title">
    <div class="panel-head d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
      <h2 id="today-title">Today's schedule</h2>
      <a href="<?= e(url('appointments')) ?>">Open the schedule</a>
    </div>
    <?php if (!$today): ?>
      <div class="empty text-center py-5">
        <p>No appointments today.</p>
      </div>
    <?php else: ?>
      <ul class="list list-group list-group-flush">
        <?php foreach ($today as $a): ?>
          <li class="list-group-item queue-item">
            <div>
              <a class="row-link" href="<?= e(url('appointments/' . $a['appointment_id'])) ?>"><span class="queue-time"><?= e(fmt_time($a['appointment_time'])) ?></span><span class="visually-hidden"> · </span><?= e($a['pet_name']) ?></a>
              <span class="sub d-block small text-body-secondary"><?= e($a['type_name']) ?> · <?= e(full_name($a)) ?><?= $a['vet_last_name'] ? ' · Dr. ' . e($a['vet_last_name']) : '' ?></span>
            </div>
            <?= badge($a['status_name']) ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section></div>

  <div class="col-lg-4 d-grid gap-4 align-content-start"><section class="card card-body dash-attention" aria-labelledby="attention-title">
    <div class="panel-head d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3"><h2 id="attention-title">Needs attention</h2></div>
    <?php if (!$lowCount && !$attention['expiring'] && !$attention['unverified_pets']): ?>
      <p class="empty text-center py-5">Nothing needs attention right now.</p>
    <?php endif; ?>
    <?php if ($attention['unverified_pets']): ?>
      <div class="alert alert-warning">
        <?= icon('paw') ?>
        <span><a href="<?= e(url('pets', ['verification' => 'unverified'])) ?>"><?= e($attention['unverified_pets']) ?> pet<?= $attention['unverified_pets'] === 1 ? '' : 's' ?> added online</a> to check at the next visit.</span>
      </div>
    <?php endif; ?>
    <?php if ($lowCount): ?>
      <h3>Low or out of stock</h3>
      <ul class="list list-group list-group-flush">
        <?php foreach (array_slice($attention['low_stock'], 0, 6) as $s): ?>
          <li class="list-group-item">
            <span><a href="<?= e(url('inventory/' . $s['medication_id'])) ?>"><?= e($s['medication_name']) ?></a>
              <span class="sub d-block small text-body-secondary tabular"><?= e(stock_qty($s['usable'], $s['unit_of_measure'])) ?> left · reorder at <?= e($s['reorder_level']) ?></span></span>
            <?= badge($s['stock_status']) ?>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php if ($lowCount > 6): ?><p><a href="<?= e(url('inventory', ['stock' => 'low'])) ?>">See all <?= e($lowCount) ?> items</a></p><?php endif; ?>
    <?php endif; ?>
    <?php if ($attention['expiring']): ?>
      <h3>Expiring within <?= EXPIRY_WARNING_DAYS ?> days</h3>
      <ul class="list list-group list-group-flush">
        <?php foreach (array_slice($attention['expiring'], 0, 6) as $x): ?>
          <li class="list-group-item">
            <span><a href="<?= e(url('inventory/' . $x['medication_id'])) ?>"><?= e($x['medication_name']) ?></a>
              <span class="sub d-block small text-body-secondary">Batch <?= e($x['batch_number']) ?> · <?= e(stock_qty($x['stock_quantity'], $x['unit_of_measure'])) ?></span></span>
            <?= $x['expiry_date'] < date('Y-m-d') ? badge('expired') : '<span class="badge badge-attention">' . e(fmt_date($x['expiry_date'])) . '</span>' ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <section class="card card-body dash-upcoming" aria-labelledby="upcoming-title">
    <div class="panel-head d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3"><h2 id="upcoming-title">Coming up</h2></div>
    <?php if (!$upcoming): ?>
      <p class="empty text-center py-4">No appointments booked after today.</p>
    <?php else: ?>
      <ul class="list list-group list-group-flush">
        <?php foreach ($upcoming as $a): ?>
          <li class="list-group-item queue-item">
            <div>
              <a class="row-link" href="<?= e(url('appointments/' . $a['appointment_id'])) ?>"><span class="queue-time"><span class="queue-date"><?= e(date('D, M j', strtotime($a['appointment_date']))) ?></span><?= e(fmt_time($a['appointment_time'])) ?></span><span class="visually-hidden"> · </span><?= e($a['pet_name']) ?></a>
              <span class="sub d-block small text-body-secondary"><?= e($a['type_name']) ?> · <?= e(full_name($a)) ?><?= $a['vet_last_name'] ? ' · Dr. ' . e($a['vet_last_name']) : '' ?></span>
            </div>
            <?= badge($a['status_name']) ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section></div>
</div>
</div>
