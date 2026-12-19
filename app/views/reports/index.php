<?php /** @var array $summary @var array $recent */
$m = $summary;
$monthLabel = date('F Y', strtotime($m['from']));
$range = ['from' => $m['from'], 'to' => $m['to']];
?>
<?php /* .reports-top: at phone width the month picker moves directly under the page title (CSS order). */ ?>
<div class="reports-top">
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div>
    <h1>Reports</h1>
  </div>
  <a class="btn btn-primary" href="<?= e(url('reports/month/pdf', ['month' => $m['month']])) ?>"><?= icon('download') ?><span>Download all for <?= e($monthLabel) ?> (PDF)</span></a>
</div>

<section class="ledger-section month-summary" aria-labelledby="month-summary">
  <div class="ledger-head d-flex flex-wrap justify-content-between align-items-end gap-3">
    <h2 id="month-summary">Monthly summary: <?= e($monthLabel) ?></h2>
    <form class="d-flex flex-wrap gap-2 align-items-end" method="get" action="<?= e(url('reports')) ?>">
      <div class="field">
        <label class="form-label" for="month">Month</label>
        <input class="form-control" type="month" id="month" name="month" value="<?= e($m['month']) ?>" max="<?= e(date('Y-m')) ?>">
      </div>
      <button type="submit" class="btn btn-secondary"><?= icon('search') ?><span>Show</span></button>
    </form>
  </div>
  <div class="metrics metrics-ledger row row-cols-2 row-cols-lg-4 g-3">
    <div class="col"><a class="card card-body h-100 metric" href="<?= e(url('reports/billing', $range)) ?>">
      <p class="metric-label">Total billed</p><p class="metric-value"><?= e(peso($m['billed'])) ?></p>
      <p class="metric-note"><?= e(peso($m['collected'])) ?> collected in cash</p></a></div>
    <div class="col"><a class="card card-body h-100 metric" href="<?= e(url('reports/appointments', $range)) ?>">
      <p class="metric-label">Appointments</p><p class="metric-value"><?= number_format($m['appointments']) ?></p>
      <p class="metric-note">Booked for the month</p></a></div>
    <div class="col"><a class="card card-body h-100 metric" href="<?= e(url('reports/medical-records', $range)) ?>">
      <p class="metric-label">Medical records</p><p class="metric-value"><?= number_format($m['records']) ?></p>
      <p class="metric-note">Recorded in the month</p></a></div>
    <div class="col"><a class="card card-body h-100 metric<?= $m['low_stock'] ? ' is-attention' : '' ?>" href="<?= e(url('reports/inventory', $range)) ?>">
      <p class="metric-label">Low stock items</p><p class="metric-value"><?= number_format($m['low_stock']) ?></p>
      <p class="metric-note">As of now</p></a></div>
  </div>
</section>
</div>

<section class="ledger-section" aria-labelledby="choose-report">
  <h2 class="ledger-title" id="choose-report">Choose a report</h2>
  <ul class="report-index">
    <?php foreach (REPORT_TYPES as $slug => $t): ?>
      <li class="report-type">
        <span class="report-type-icon"><?= icon($t['icon']) ?></span>
        <div class="report-type-text">
          <h3><a href="<?= e(url('reports/' . $slug)) ?>"><?= e($t['title']) ?></a></h3>
          <p><?= e($t['blurb']) ?></p>
        </div>
        <div class="report-type-actions">
          <a class="btn btn-secondary btn-sm" href="<?= e(url('reports/' . $slug)) ?>"><?= icon('chart') ?><span>Open report</span></a>
          <a class="btn btn-secondary btn-sm" href="<?= e(url('reports/' . $slug . '/pdf')) ?>"><?= icon('download') ?><span>This month's PDF</span></a>
        </div>
      </li>
    <?php endforeach; ?>
  </ul>
</section>

<section class="ledger-section" aria-labelledby="recent-reports">
  <h2 class="ledger-title" id="recent-reports">Recently generated reports</h2>
  <?php if (!$recent): ?>
    <p class="ledger-empty">No report files yet. <a href="<?= e(url('reports/billing')) ?>">Open a report</a> and choose <strong>Download PDF</strong> or <strong>Export CSV</strong> (opens in Excel). Every file is kept here, so you can open it again later.</p>
  <?php else: ?>
    <div class="table-wrap table-open table-responsive">
      <table class="table table-hover align-middle mb-0 stack">
        <thead><tr><th>Report</th><th>Period</th><th>Generated</th><th>Format</th><th class="num text-end text-nowrap">Size</th><th><span class="visually-hidden">Actions</span></th></tr></thead>
        <tbody>
        <?php foreach ($recent as $g): ?>
          <tr>
            <td><span class="fw-semibold"><?= e($g['title']) ?></span></td>
            <td data-label="Period"><?= e(fmt_period($g['period_from'], $g['period_to'])) ?></td>
            <td data-label="Generated"><?= e(fmt_datetime($g['created_at'])) ?><span class="sub d-block small text-body-secondary">by <?= e(full_name($g)) ?></span></td>
            <td data-label="Format"><?= $g['file_format'] === 'pdf' ? 'PDF' : 'CSV' ?></td>
            <td data-label="Size" class="num text-end text-nowrap"><?= e(fmt_bytes((int) $g['file_size'])) ?></td>
            <td class="row-actions">
              <?php if ($g['file_format'] === 'pdf'): ?>
                <a class="btn btn-secondary btn-sm" href="<?= e(url('reports/files/' . $g['report_id'], ['view' => 1])) ?>" target="_blank" rel="noopener"><?= icon('chart') ?><span>Open</span></a>
              <?php endif; ?>
              <a class="btn btn-secondary btn-sm" href="<?= e(url('reports/files/' . $g['report_id'])) ?>"><?= icon('download') ?><span>Download</span></a>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
