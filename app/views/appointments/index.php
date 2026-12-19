<?php
/** @var array $rows @var array $requests @var string $view @var string $date @var string $from @var string $to @var ?int $vet @var string $status @var string $term @var array $vets @var string $stamp */
// Links keep the current filters and change only what is given.
$current = array_filter(['view' => $view, 'date' => $date, 'vet' => $vet === -1 ? 'none' : $vet, 'status' => $status, 'q' => $term], fn($v) => $v !== null && $v !== '');
$q = fn(array $over) => url('appointments', array_merge($current, $over));
$step = ['day' => '1 day', 'week' => '7 days', 'month' => '1 month'][$view] ?? null;
$byDate = [];
foreach ($rows as $r) {
    $byDate[$r['appointment_date']][] = $r;
}
$periodLabel = match ($view) {
    'day' => date('l, F j, Y', strtotime($date)),
    'week' => date('M j', strtotime($from)) . ' – ' . date(date('n', strtotime($from)) === date('n', strtotime($to)) ? 'j, Y' : 'M j, Y', strtotime($to)),
    'month' => date('F Y', strtotime($date)),
    default => fmt_date($from) . ' – ' . fmt_date($to),
};
$item = function (array $r, bool $compact = false): string {
    $h = '<a class="appt' . ($compact ? ' appt-compact' : '') . ' appt-' . e($r['status_name']) . '" href="' . e(url('appointments/' . $r['appointment_id'])) . '">';
    $h .= '<span class="appt-time">' . e(fmt_time($r['appointment_time'])) . '</span>';
    $h .= '<span class="appt-main"><strong>' . e($r['pet_name']) . '</strong>';
    if (!$compact) {
        $h .= ' <span class="small text-body-secondary">' . e($r['type_name']) . ' · ' . e($r['first_name'] . ' ' . $r['last_name']) . '</span>';
        $h .= '<span class="sub d-block small text-body-secondary">' . e($r['services'] ?: 'No service chosen') . ' · ' . ($r['vet_last_name'] ? 'Dr. ' . e($r['vet_last_name']) : 'No veterinarian yet') . '</span>';
    }
    $h .= '</span>' . badge($r['status_name']) . '</a>';
    return $h;
};
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div>
    <h1>Appointments</h1>
  </div>
  <a class="btn btn-primary" href="<?= e(url('appointments/new', $view === 'day' && $date >= date('Y-m-d') ? ['date' => $date] : [])) ?>"><?= icon('plus') ?><span>Add appointment</span></a>
</div>

<?= render_partial('appointments/_requests', ['requests' => $requests]) ?>

<div class="alert alert-info" role="status" data-schedule-stamp="<?= e($stamp) ?>" data-stamp-url="<?= e(url('appointments/stamp')) ?>" hidden>
  <?= icon('clock') ?><div><p>The schedule has changed since you opened this page.</p>
  <button type="button" class="btn btn-secondary btn-sm" data-reload>Show the latest</button></div>
</div>

<nav class="tabs nav nav-underline flex-nowrap overflow-auto border-bottom mb-3" aria-label="Schedule view">
  <?php foreach (['day' => 'Day', 'week' => 'Week', 'month' => 'Month', 'list' => 'List'] as $k => $label): ?>
    <a class="nav-link<?= $k === $view ? ' active' : '' ?>" href="<?= e($q(['view' => $k])) ?>"<?= $k === $view ? ' aria-current="page"' : '' ?>><?= $label ?></a>
  <?php endforeach; ?>
</nav>

<?php if ($step): ?>
<div class="period d-flex flex-wrap align-items-center gap-3 mb-3">
  <a class="btn btn-secondary btn-sm" href="<?= e($q(['date' => date('Y-m-d', strtotime("$date -$step"))])) ?>"><?= icon('arrow-left') ?><span>Previous</span></a>
  <h2 class="period-label"><?= e($periodLabel) ?></h2>
  <a class="btn btn-secondary btn-sm" href="<?= e($q(['date' => date('Y-m-d', strtotime("$date +$step"))])) ?>"><span>Next</span><?= icon('arrow-right') ?></a>
  <?php if ($date !== date('Y-m-d')): ?><a href="<?= e($q(['date' => date('Y-m-d')])) ?>">Today</a><?php endif; ?>
</div>
<?php endif; ?>

<?php
// The "Filters" toggle at phone width names what is narrowing the schedule.
$listDefault = $view === 'list' && $from === date('Y-m-d') && $to === date('Y-m-d', strtotime('+30 days'));
$activeFilters = [
    $view === 'list' && !$listDefault ? fmt_period($from, $to) : null,
    $term !== '' ? '“' . $term . '”' : null,
    $vet === -1 ? 'Not yet assigned' : ($vet ? ($vets[$vet] ?? null) : null),
    $status !== '' ? (APPT_STATUS_LABELS[$status] ?? $status) : null,
];
?>
<?= filter_toggle('schedule-filters', $activeFilters) ?>
<form class="filters d-flex flex-wrap gap-3 align-items-end mb-4" id="schedule-filters" method="get" action="<?= e(url('appointments')) ?>" data-autosubmit data-collapsible-filters>
  <input type="hidden" name="view" value="<?= e($view) ?>">
  <?php if ($view === 'list'): ?>
    <div class="field"><label class="form-label" for="from">From</label><input class="form-control" type="date" id="from" name="from" value="<?= e($from) ?>"></div>
    <div class="field"><label class="form-label" for="to">To</label><input class="form-control" type="date" id="to" name="to" value="<?= e($to) ?>"></div>
    <div class="field field-grow"><label class="form-label" for="q">Search appointments</label><input class="form-control" type="search" id="q" name="q" value="<?= e($term) ?>" placeholder="Pet, owner, phone or service" autocomplete="off"></div>
  <?php else: ?>
    <div class="field"><label class="form-label" for="date">Go to date</label><input class="form-control" type="date" id="date" name="date" value="<?= e($date) ?>"></div>
  <?php endif; ?>
  <div class="field"><label class="form-label" for="vet">Veterinarian</label><select class="form-select" id="vet" name="vet"><?= select_options(['none' => 'Not yet assigned'] + $vets, $vet === -1 ? 'none' : (string) $vet, 'All veterinarians') ?></select></div>
  <div class="field"><label class="form-label" for="status">Status</label><select class="form-select" id="status" name="status"><?= select_options(APPT_STATUS_LABELS, $status, 'All statuses') ?></select></div>
  <button type="submit" class="btn btn-secondary"><?= icon('search') ?><span>Show</span></button>
</form>

<?php if ($view === 'day'): ?>
  <section class="card card-body" aria-label="<?= e($periodLabel) ?>">
    <?php if (!$rows): ?>
      <div class="empty text-center py-5"><h2>No appointments on this day</h2>
        <?php if ($date >= date('Y-m-d')): ?><p><a href="<?= e(url('appointments/new', ['date' => $date])) ?>">Add one for <?= e(fmt_date($date)) ?></a>.</p><?php endif; ?></div>
    <?php else: ?>
      <div class="schedule"><?php foreach ($rows as $r) { echo $item($r); } ?></div>
      <p class="sub d-block small text-body-secondary"><?= count($rows) ?> appointment<?= count($rows) === 1 ? '' : 's' ?></p>
    <?php endif; ?>
  </section>

<?php elseif ($view === 'week'): ?>
  <div class="week">
    <?php for ($d = $from; $d <= $to; $d = date('Y-m-d', strtotime("$d +1 day"))): ?>
      <section class="week-day<?= $d === date('Y-m-d') ? ' is-today' : '' ?>">
        <h3><a href="<?= e($q(['view' => 'day', 'date' => $d])) ?>"><?= e(date('D', strtotime($d))) ?> <span><?= e(date('M j', strtotime($d))) ?></span></a></h3>
        <?php if (empty($byDate[$d])): ?><p class="sub d-block small text-body-secondary">Nothing booked</p>
        <?php else: foreach ($byDate[$d] as $r) { echo $item($r, true); } endif; ?>
      </section>
    <?php endfor; ?>
  </div>

<?php elseif ($view === 'month'): ?>
  <?php $first = date('Y-m-d', strtotime('monday this week', strtotime($from))); $last = date('Y-m-d', strtotime('sunday this week', strtotime($to))); ?>
  <div class="month" role="table" aria-label="<?= e($periodLabel) ?>">
    <div class="month-row month-head" role="row"><?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $dn): ?><span role="columnheader"><?= $dn ?></span><?php endforeach; ?></div>
    <?php for ($w = $first; $w <= $last; $w = date('Y-m-d', strtotime("$w +7 days"))): ?>
      <div class="month-row" role="row">
        <?php for ($i = 0; $i < 7; $i++): $d = date('Y-m-d', strtotime("$w +$i days")); $list = $byDate[$d] ?? []; $out = substr($d, 0, 7) !== substr($from, 0, 7); ?>
          <div role="cell" class="month-cell<?= $out ? ' is-other' : '' ?><?= $d === date('Y-m-d') ? ' is-today' : '' ?>">
            <a class="month-date" href="<?= e($q(['view' => 'day', 'date' => $d])) ?>" aria-label="<?= e(date('l, F j', strtotime($d))) ?>: <?= count($list) ?> appointment<?= count($list) === 1 ? '' : 's' ?>"><?= (int) date('j', strtotime($d)) ?></a>
            <?php if ($list && !$out): ?>
              <span class="month-count"><?= count($list) ?></span>
              <ul class="month-items">
                <?php foreach (array_slice($list, 0, 3) as $r): ?><li><a href="<?= e(url('appointments/' . $r['appointment_id'])) ?>"><?= e(date('g:i', strtotime($r['appointment_time']))) ?> <?= e($r['pet_name']) ?></a></li><?php endforeach; ?>
                <?php if (count($list) > 3): ?><li class="sub d-block small text-body-secondary">+<?= count($list) - 3 ?> more</li><?php endif; ?>
              </ul>
            <?php endif; ?>
          </div>
        <?php endfor; ?>
      </div>
    <?php endfor; ?>
  </div>

<?php else: ?>
  <?php if (!$rows): ?>
    <div class="card card-body empty text-center py-5"><h2>No appointments match</h2><p>Change the dates or filters.</p></div>
  <?php else: ?>
    <div class="table-wrap table-responsive">
      <table class="table table-hover align-middle mb-0 stack">
        <thead><tr><th>When</th><th>Pet</th><th>Owner</th><th>Services</th><th>Veterinarian</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td><a class="row-link" href="<?= e(url('appointments/' . $r['appointment_id'])) ?>"><?= e(fmt_date($r['appointment_date'])) ?>, <?= e(fmt_time($r['appointment_time'])) ?></a></td>
            <td data-label="Pet"><?= e($r['pet_name']) ?> <span class="small text-body-secondary"><?= e($r['type_name']) ?></span></td>
            <td data-label="Owner"><?= e($r['first_name'] . ' ' . $r['last_name']) ?><span class="sub d-block small text-body-secondary"><?= e($r['contact_number']) ?></span></td>
            <td data-label="Services"><?= e($r['services'] ?: '—') ?></td>
            <td data-label="Veterinarian"><?= $r['vet_last_name'] ? 'Dr. ' . e($r['vet_last_name']) : '<span class="small text-body-secondary">Not yet assigned</span>' ?></td>
            <td data-label="Status"><?= badge($r['status_name']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="sub d-block small text-body-secondary"><?= count($rows) ?> appointment<?= count($rows) === 1 ? '' : 's' ?></p>
  <?php endif; ?>
<?php endif; ?>
