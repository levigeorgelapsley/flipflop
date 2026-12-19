<?php /** @var string $slug @var array $meta @var array $f @var ?array $r @var array $user */
$query = array_filter(['view' => $f['view'], 'from' => $f['from'], 'to' => $f['to']], fn($v) => $v !== '');
$errors = $f['errors'];
?>
<?= back_link('reports', 'Reports') ?>

<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div>
    <h1><?= e($r['heading'] ?? $meta['title']) ?></h1>
    <p><?= $r ? 'Period: ' . e($r['period']) : 'Choose the dates for the report.' ?></p>
  </div>
  <?php if ($r): ?>
  <div class="d-flex flex-wrap gap-2 no-print report-actions">
    <button type="button" class="btn btn-secondary" data-print><?= icon('print') ?><span>Print</span></button>
    <a class="btn btn-secondary" href="<?= e(url('reports/' . $slug . '/excel', $query)) ?>"><?= icon('download') ?><span>Export CSV</span></a>
    <a class="btn btn-primary" href="<?= e(url('reports/' . $slug . '/pdf', $query)) ?>"><?= icon('download') ?><span>Download PDF</span></a>
  </div>
  <?php endif; ?>
</div>

<form class="filters card card-body mb-4" method="get" action="<?= e(url('reports/' . $slug)) ?>" data-validate data-report-filters>
  <div class="row g-3 align-items-start">
    <?php if ($meta['views']): ?>
      <div class="col-12 col-md-3">
        <?= field('view', 'Report type', ['type' => 'select', 'value' => $f['view'], 'options' => $meta['views'], 'required' => true, 'errors' => $errors]) ?>
      </div>
    <?php endif; ?>
    <div class="col-12 col-md-3">
      <?= field('from', 'First day', ['type' => 'date', 'value' => $f['from'], 'required' => true, 'errors' => $errors]) ?>
    </div>
    <div class="col-12 col-md-3">
      <?= field('to', 'Last day', ['type' => 'date', 'value' => $f['to'], 'required' => true, 'errors' => $errors,
          'attrs' => ['min' => valid_date($f['from']) ? $f['from'] : null, 'data-msg-min' => 'The last day is before the first day. Pick the same day or a later one.']]) ?>
    </div>
    <div class="col-12 col-md-3 report-apply">
      <button type="submit" class="btn btn-secondary w-100"><?= icon('search') ?><span>Show report</span></button>
    </div>
  </div>
  <p class="small text-body-secondary mb-0">Quick picks:
    <a href="<?= e(url('reports/' . $slug, ['view' => $f['view'] ?: null, 'from' => date('Y-m-d'), 'to' => date('Y-m-d')])) ?>">Today</a> ·
    <a href="<?= e(url('reports/' . $slug, ['view' => $f['view'] ?: null, 'from' => date('Y-m-01'), 'to' => date('Y-m-d')])) ?>">This month</a> ·
    <a href="<?= e(url('reports/' . $slug, ['view' => $f['view'] ?: null, 'from' => date('Y-m-01', strtotime('first day of last month')), 'to' => date('Y-m-t', strtotime('last day of last month'))])) ?>">Last month</a> ·
    <a href="<?= e(url('reports/' . $slug, ['view' => $f['view'] ?: null, 'from' => date('Y-01-01'), 'to' => date('Y-m-d')])) ?>">This year</a>
  </p>
</form>

<?php if (!$r): ?>
  <div class="card card-body empty text-center py-5">
    <h2 class="h5">No report yet</h2>
    <p class="mb-0">Fix the dates above, then choose <strong>Show report</strong>.</p>
  </div>
<?php else: ?>

<div class="d-none d-print-block mb-3 report-print-head">
  <p class="fw-bold mb-0"><?= e(setting('clinic_name', 'Paws, Beaks & Hooves Veterinary Clinic')) ?></p>
  <p class="mb-0"><?= e($r['heading']) ?> · <?= e($r['period']) ?> · Printed <?= e(fmt_datetime($r['generated_at'])) ?> by <?= e(full_name($user)) ?></p>
</div>

<div class="metrics metrics-ledger row row-cols-2 row-cols-lg-4 g-3 mb-4">
  <?php foreach ($r['cards'] as $c): ?>
    <div class="col"><div class="card card-body h-100 metric<?= $c['tone'] ? ' is-' . e($c['tone']) : '' ?>">
      <p class="metric-label"><?= e($c['label']) ?></p>
      <p class="metric-value"><?= e($c['value']) ?></p>
      <?php if ($c['note'] !== ''): ?><p class="metric-note"><?= e($c['note']) ?></p><?php endif; ?>
    </div></div>
  <?php endforeach; ?>
</div>

<?php foreach ($r['sections'] as $s):
  $shown = array_slice($s['rows'], 0, REPORT_HTML_ROW_LIMIT);
  $num = fn($c) => report_col_right($c) ? ' num text-end text-nowrap' : '';
?>
<section class="mb-4 report-section">
  <h2 class="h5 mb-3"><?= e($s['title']) ?></h2>
  <?php if (!$s['rows'] && $s['empty'] !== ''): ?>
    <div class="card card-body empty"><p class="mb-0"><?= e($s['empty']) ?></p></div>
  <?php else: ?>
    <div class="table-wrap table-responsive">
      <table class="table table-hover align-middle mb-0 stack">
        <thead><tr><?php foreach ($s['cols'] as $c): ?><th class="<?= trim($num($c)) ?>"><?= e($c['label']) ?></th><?php endforeach; ?></tr></thead>
        <tbody>
        <?php foreach ($shown as $row): ?>
          <tr>
            <?php foreach ($s['cols'] as $i => $c):
              $v = $row[$c['key']] ?? null;
              $text = report_cell_text($c, $v);
              $cell = $c['kind'] === 'status' && $v !== null ? badge((string) $v) : e($text);
              if ($c['href'] && $text !== '' && $text !== '—') {
                  $cell = '<a href="' . e(($c['href'])($row)) . '">' . $cell . '</a>';
              }
            ?>
              <td<?= $i > 0 ? ' data-label="' . e($c['label']) . '"' : '' ?> class="<?= trim($num($c)) ?>"><?= $cell ?></td>
            <?php endforeach; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
        <?php if ($s['totals']): ?>
        <tfoot><tr class="fw-bold">
          <?php foreach ($s['cols'] as $i => $c):
            $v = $s['totals'][$c['key']] ?? null;
            $text = $v === null ? '' : (in_array($c['kind'], ['date', 'month', 'text'], true) ? (string) $v : report_cell_text($c, $v));
          ?>
            <td<?= $i > 0 && $text !== '' ? ' data-label="' . e($c['label']) . '"' : '' ?> class="<?= trim($num($c)) ?>"><?= e($text) ?></td>
          <?php endforeach; ?>
        </tr></tfoot>
        <?php endif; ?>
      </table>
    </div>
    <?php if (count($s['rows']) > REPORT_HTML_ROW_LIMIT): ?>
      <p class="small text-body-secondary mt-2">Showing the first <?= REPORT_HTML_ROW_LIMIT ?> of <?= number_format(count($s['rows'])) ?> rows. The PDF and CSV files have every row.</p>
    <?php endif; ?>
  <?php endif; ?>
  <?php if ($s['note'] !== ''): ?><p class="small text-body-secondary mt-2 mb-0"><?= e($s['note']) ?></p><?php endif; ?>
</section>
<?php endforeach; ?>

<div class="row g-3 mb-4">
  <section class="col-lg-8" aria-labelledby="insights">
    <div class="card card-body h-100 insights">
      <h2 class="h5" id="insights">Insights</h2>
      <ul class="mb-0">
        <?php foreach ($r['insights'] as $i): ?><li><?= e($i) ?></li><?php endforeach; ?>
      </ul>
    </div>
  </section>
  <section class="col-lg-4" aria-labelledby="about-report">
    <div class="card card-body h-100">
      <h2 class="h5" id="about-report">About this report</h2>
      <dl class="mb-2 small">
        <dt>Period</dt><dd><?= e($r['period']) ?></dd>
        <dt>Generated</dt><dd><?= e(fmt_datetime($r['generated_at'])) ?></dd>
      </dl>
      <?php foreach ($r['definitions'] ?? [] as $d): ?><p class="small text-body-secondary mb-0"><?= e($d) ?></p><?php endforeach; ?>
    </div>
  </section>
</div>
<?php endif; ?>
