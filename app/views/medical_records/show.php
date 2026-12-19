<?php /** @var array $record @var array $user */ $r = $record; ?>
<header class="print-clinic d-none d-print-block"><strong><?= e(setting('clinic_name', 'Paws, Beaks & Hooves Veterinary Clinic')) ?></strong><?php foreach (['clinic_address', 'clinic_contact_number', 'clinic_email'] as $k): ?><?php if (trim((string) setting($k, '')) !== ''): ?> · <?= e(setting($k)) ?><?php endif; ?><?php endforeach; ?></header>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div>
    <?= back_link('pets/' . $r['pet_id'], $r['pet_name']) ?>
    <h1><?= e(RECORD_TYPES[$r['record_type']]) ?> · <?= e(fmt_date($r['visit_date'])) ?></h1>
    <p><?= e($r['pet_name']) ?> (<?= e($r['type_name']) ?>) · Owner <?= e($r['owner_first_name'] . ' ' . $r['owner_last_name']) ?> · Dr. <?= e($r['vet_first_name'] . ' ' . $r['vet_last_name']) ?></p>
  </div>
  <div class="actions d-flex flex-wrap gap-2 align-items-center">
    <button type="button" class="btn btn-secondary" data-print><?= icon('print') ?><span>Print</span></button>
    <?php if ($user['role'] === ROLE_VET): ?>
      <a class="btn btn-primary" href="<?= e(url('medical-records/' . $r['record_id'] . '/edit')) ?>"><?= icon('edit') ?><span>Edit record</span></a>
    <?php endif; ?>
  </div>
</div>
<section class="card card-body">
  <dl class="details">
    <dt>Status</dt><dd><?= badge($r['status']) ?></dd>
    <dt>Weight</dt><dd class="tabular"><?= e(fmt_weight($r['weight_kg'])) ?></dd>
    <dt>Temperature</dt><dd class="tabular"><?= e(fmt_temp($r['temperature_c'])) ?></dd>
    <dt>Chief complaint</dt><dd><?= nl2br(e($r['symptoms'])) ?></dd>
    <dt>Diagnosis</dt><dd><?= $r['diagnosis'] ? nl2br(e($r['diagnosis'])) : '—' ?></dd>
    <dt>Treatment or procedure</dt><dd><?= $r['treatment'] ? nl2br(e($r['treatment'])) : '—' ?></dd>
    <dt>Prescriptions</dt>
    <dd><?php if ($r['prescriptions']): ?><ul class="plain"><?php foreach ($r['prescriptions'] as $p): ?><li><?= e($p) ?></li><?php endforeach; ?></ul><?php else: ?>None<?php endif; ?></dd>
    <dt>Veterinarian notes</dt><dd><?= $r['notes'] ? nl2br(e($r['notes'])) : '—' ?></dd>
    <dt>Recorded</dt><dd><?= e(fmt_datetime($r['created_at'])) ?></dd>
  </dl>
</section>
