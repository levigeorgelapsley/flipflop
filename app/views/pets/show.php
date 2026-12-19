<?php /** @var array $pet @var array $history @var array $appointments @var array $user */
$isVet = $user['role'] === ROLE_VET;
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div>
    <?= back_link('pets', 'Pets') ?>
    <h1><?= e($pet['pet_name']) ?></h1>
    <p><?= e($pet['type_name']) ?><?= $pet['breed_name'] ? ' · ' . e($pet['breed_name']) : '' ?> · <?= e(ucfirst($pet['gender'])) ?> · <?= e(pet_age($pet['birth_date'])) ?></p>
  </div>
  <div class="actions d-flex flex-wrap gap-2 align-items-center">
    <?php if ($isVet): ?>
      <a class="btn btn-primary" href="<?= e(url('medical-records/new', ['pet_id' => $pet['pet_id']])) ?>"><?= icon('plus') ?><span>Add medical record</span></a>
    <?php else: ?>
      <a class="btn btn-primary" href="<?= e(url('appointments/new', ['pet_id' => $pet['pet_id']])) ?>"><?= icon('calendar') ?><span>Add appointment</span></a>
    <?php endif; ?>
  </div>
</div>

<?php if ($pet['verification_status'] === 'unverified'): ?>
  <div class="alert alert-warning" role="status">
    <?= icon('alert') ?>
    <div>
      <p><strong>Added online by the owner.</strong> Check these details with the owner at the visit, then mark them as verified.</p>
      <form class="form-actions d-flex flex-wrap gap-2 align-items-center" method="post" action="<?= e(url('pets/' . $pet['pet_id'] . '/verify')) ?>">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-secondary btn-sm"><?= icon('check') ?><span>Mark details as verified</span></button>
        <a href="<?= e(url('pets/' . $pet['pet_id'] . '/edit')) ?>">Correct the details first</a>
      </form>
    </div>
  </div>
<?php endif; ?>

<div class="row g-4 align-items-start">
  <div class="col-lg-8 d-grid gap-4 align-content-start"><div>
    <section class="card card-body" aria-labelledby="hist-title">
      <div class="panel-head d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3"><h2 id="hist-title">Medical history</h2></div>
      <?php if ($pet['medical_history']): ?>
        <div class="alert alert-info"><div><strong>Health background</strong><p><?= nl2br(e($pet['medical_history'])) ?></p></div></div>
      <?php endif; ?>
      <?php if (!$history): ?>
        <p class="empty text-center py-5">No visits recorded yet.</p>
      <?php else: ?>
        <?php
        // One running table, newest visit first, with the columns of the clinic's paper Patient's Record.
        $cut = fn(?string $t) => $t ? e(mb_strimwidth($t, 0, 160, '…')) : '—';
        ?>
        <div class="table-wrap table-responsive visits">
          <table class="table align-top mb-0 stack">
            <thead><tr><th>Date</th><th class="num text-end text-nowrap">Weight</th><th class="num text-end text-nowrap">Temp</th><th>Concerns / symptoms</th><th>Working diagnosis</th><th>Prescribed action</th><th>Remarks</th></tr></thead>
            <tbody>
            <?php foreach ($history as $r): ?>
              <tr>
                <td class="text-nowrap"><a class="row-link" href="<?= e(url('medical-records/' . $r['record_id'])) ?>"><?= e(fmt_date($r['visit_date'])) ?></a>
                  <span class="sub d-block small text-body-secondary"><?= e(RECORD_TYPES[$r['record_type']] ?? ucfirst($r['record_type'])) ?> · Dr. <?= e($r['vet_last_name']) ?></span>
                  <?= $r['status'] !== 'completed' ? badge($r['status']) : '' ?></td>
                <td data-label="Weight" class="num text-end text-nowrap"><?= e(fmt_weight($r['weight_kg'])) ?></td>
                <td data-label="Temp" class="num text-end text-nowrap"><?= e(fmt_temp($r['temperature_c'])) ?></td>
                <td data-label="Concerns / symptoms"><?= $cut($r['symptoms']) ?></td>
                <td data-label="Working diagnosis"><?= $cut($r['diagnosis']) ?></td>
                <td data-label="Prescribed action"><?= $cut($r['treatment']) ?><?php if ($r['prescriptions']): ?><span class="sub d-block small text-body-secondary"><?= e(implode('; ', $r['prescriptions'])) ?></span><?php endif; ?></td>
                <td data-label="Remarks"><?= $cut($r['notes']) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>

    <section class="card card-body" aria-labelledby="appt-title">
      <div class="panel-head d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3"><h2 id="appt-title">Appointments</h2></div>
      <?php if (!$appointments): ?>
        <p class="empty text-center py-5">No appointments yet.</p>
      <?php else: ?>
        <ul class="list list-group list-group-flush">
          <?php foreach ($appointments as $a): ?>
            <li class="list-group-item"><a href="<?= e(url('appointments/' . $a['appointment_id'])) ?>"><?= e(fmt_date($a['appointment_date'])) ?>, <?= e(fmt_time($a['appointment_time'])) ?></a><?= badge($a['status_name']) ?></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
  </div></div>

  <div class="col-lg-4 d-grid gap-4 align-content-start"><aside class="card card-body" aria-labelledby="profile-title">
    <div class="panel-head d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
      <h2 id="profile-title">Profile</h2>
      <a class="btn btn-secondary btn-sm" href="<?= e(url('pets/' . $pet['pet_id'] . '/edit')) ?>"><?= icon('edit') ?><span>Edit</span></a>
    </div>
    <?php if ($pet['photo']): ?>
      <img class="pet-photo" src="<?= e(url('pets/' . $pet['pet_id'] . '/photo')) ?>" alt="Photo of <?= e($pet['pet_name']) ?>" loading="lazy">
    <?php endif; ?>
    <dl class="details">
      <dt>Owner</dt><dd><a href="<?= e(url('owners/' . $pet['owner_id'])) ?>"><?= e($pet['owner_first_name'] . ' ' . $pet['owner_last_name']) ?></a><span class="sub d-block small text-body-secondary"><?= e($pet['owner_contact']) ?></span></dd>
      <dt>Birth date</dt><dd><?= e(fmt_date($pet['birth_date'])) ?></dd>
      <dt>Weight</dt><dd><?= $pet['weight'] !== null ? e(rtrim(rtrim((string) $pet['weight'], '0'), '.')) . ' kg' : '—' ?></dd>
      <dt>Color</dt><dd><?= e($pet['color'] ?: '—') ?></dd>
      <dt>Details</dt><dd><?= badge($pet['verification_status']) ?><?= $pet['verifier_last_name'] ? '<span class="sub d-block small text-body-secondary">by ' . e($pet['verifier_first_name'] . ' ' . $pet['verifier_last_name']) . '</span>' : '' ?></dd>
      <?php if ($pet['notes']): ?><dt>Notes</dt><dd><?= nl2br(e($pet['notes'])) ?></dd><?php endif; ?>
    </dl>
    <?php if (!$history && !$appointments): ?>
      <form class="form-actions d-flex flex-wrap gap-2 align-items-center" method="post" action="<?= e(url('pets/' . $pet['pet_id'] . '/delete')) ?>" data-confirm="Delete <?= e($pet['pet_name']) ?>'s record? This cannot be undone." data-confirm-label="Delete pet">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-danger btn-sm">Delete pet</button>
      </form>
    <?php endif; ?>
  </aside></div>
</div>
