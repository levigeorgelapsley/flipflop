<?php /** @var array $rows @var int $page @var int $pages @var int $total @var array $f @var array $user */ ?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div>
    <h1>Medical records</h1>
  </div>
  <?php if ($user['role'] === ROLE_VET): ?>
    <a class="btn btn-primary" href="<?= e(url('medical-records/new')) ?>"><?= icon('plus') ?><span>Add medical record</span></a>
  <?php endif; ?>
</div>

<form class="filters d-flex flex-wrap gap-3 align-items-end mb-4" method="get" action="<?= e(url('medical-records')) ?>" role="search" data-autosubmit>
  <div class="field field-grow">
    <label class="form-label" for="q">Search medical records</label>
    <input class="form-control" type="search" id="q" name="q" value="<?= e($f['q']) ?>" placeholder="Pet, owner or diagnosis" autocomplete="off">
  </div>
  <div class="field"><label class="form-label" for="from">From</label><input class="form-control" type="date" id="from" name="from" value="<?= e($f['from']) ?>"></div>
  <div class="field"><label class="form-label" for="to">To</label><input class="form-control" type="date" id="to" name="to" value="<?= e($f['to']) ?>"></div>
  <div class="field"><label class="form-label" for="type">Type</label><select class="form-select" id="type" name="type"><?= select_options(RECORD_TYPES, $f['type'], 'All types') ?></select></div>
  <div class="field"><label class="form-label" for="status">Status</label><select class="form-select" id="status" name="status"><?= select_options(RECORD_STATUSES, $f['status'], 'All') ?></select></div>
  <button type="submit" class="btn btn-secondary"><?= icon('search') ?><span>Show</span></button>
</form>

<?php if (!$rows): ?>
  <div class="card card-body empty text-center py-5">
    <h2>No records in this range</h2>
    <p>Change the dates or filters<?= $user['role'] === ROLE_VET ? ', or add a record from a pet\'s page' : '' ?>.</p>
  </div>
<?php else: ?>
  <div class="table-wrap table-responsive">
    <table class="table table-hover align-middle mb-0 stack">
      <thead><tr><th>Visit</th><th>Pet</th><th>Diagnosis</th><th>Veterinarian</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><a class="row-link" href="<?= e(url('medical-records/' . $r['record_id'])) ?>"><?= e(fmt_date($r['visit_date'])) ?></a><span class="sub d-block small text-body-secondary"><?= e(RECORD_TYPES[$r['record_type']]) ?></span></td>
          <td data-label="Pet"><a href="<?= e(url('pets/' . $r['pet_id'])) ?>"><?= e($r['pet_name']) ?></a><span class="sub d-block small text-body-secondary"><?= e($r['type_name']) ?> · <?= e($r['first_name'] . ' ' . $r['last_name']) ?></span></td>
          <td data-label="Diagnosis"><?= e($r['diagnosis'] ? mb_strimwidth($r['diagnosis'], 0, 80, '…') : '—') ?></td>
          <td data-label="Veterinarian">Dr. <?= e($r['vet_last_name']) ?></td>
          <td data-label="Status"><?= badge($r['status']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= pager_html($page, $pages, $total, 'medical-records', $total === 1 ? 'record' : 'records') ?>
<?php endif; ?>
