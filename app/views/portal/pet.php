<?php /** @var array $pet @var array $history @var array $vaccinations @var array $upcoming */ ?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div>
    <?= back_link('portal/pets', 'My pets') ?>
    <h1><?= e($pet['pet_name']) ?></h1>
    <p><?= e($pet['type_name']) ?><?= $pet['breed_name'] ? ' · ' . e($pet['breed_name']) : '' ?> · <?= e(pet_age($pet['birth_date'])) ?> · <?= $pet['verification_status'] === 'verified' ? 'Checked by the clinic' : 'Not yet checked by the clinic' ?></p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-secondary" href="<?= e(url('portal/pets/' . $pet['pet_id'] . '/edit')) ?>"><?= icon('edit') ?><span>Edit details</span></a>
    <a class="btn btn-primary" href="<?= e(url('portal/appointments/new', ['pet_id' => $pet['pet_id']])) ?>"><?= icon('calendar') ?><span>Request an appointment</span></a>
  </div>
</div>

<div class="row g-4 align-items-start">
  <div class="col-lg-8 d-grid gap-4 align-content-start">
    <section class="card card-body" aria-labelledby="vax-title">
      <h2 class="h5" id="vax-title">Vaccinations</h2>
      <?php if (!$vaccinations): ?>
        <p class="empty mb-0">No vaccinations recorded at the clinic yet.</p>
      <?php else: ?>
        <div class="table-wrap table-responsive">
          <table class="table align-middle mb-0 stack">
            <thead><tr><th>Date</th><th>Vaccine or details</th><th>Veterinarian</th></tr></thead>
            <tbody>
              <?php foreach ($vaccinations as $v): ?>
                <tr><td><?= e(fmt_date($v['visit_date'])) ?></td>
                  <td data-label="Details"><?= e(trim(($v['treatment'] ?? '') ?: ($v['diagnosis'] ?? '')) ?: '—') ?><?= $v['prescriptions'] ? '<span class="sub d-block small text-body-secondary">' . e(implode('; ', $v['prescriptions'])) . '</span>' : '' ?></td>
                  <td data-label="Veterinarian">Dr. <?= e(full_name($v, 'vet_')) ?></td></tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
      <p class="small text-body-secondary mt-2 mb-0">Ask the veterinarian when the next dose is due; booked vaccination visits show under Upcoming visits.</p>
    </section>

    <section class="card card-body" aria-labelledby="hist-title">
      <h2 class="h5" id="hist-title">Medical history</h2>
      <?php if ($pet['medical_history']): ?>
        <p class="small"><strong>What you told us when adding <?= e($pet['pet_name']) ?>:</strong> <?= nl2br(e($pet['medical_history'])) ?></p>
      <?php endif; ?>
      <?php if (!$history): ?>
        <p class="empty mb-0">No visits recorded yet. The veterinarian's notes appear here after each visit.</p>
      <?php else: ?>
        <ul class="list list-group list-group-flush">
          <?php foreach ($history as $r): ?>
            <li class="list-group-item d-block">
              <p class="fw-semibold mb-1"><?= e(fmt_date($r['visit_date'])) ?> · <?= e(ucfirst($r['record_type'])) ?> <?= badge($r['status']) ?></p>
              <dl class="details small mb-0">
                <?php if ($r['weight_kg'] !== null): ?><dt>Weight</dt><dd class="tabular"><?= e(fmt_weight($r['weight_kg'])) ?></dd><?php endif; ?>
                <?php if ($r['temperature_c'] !== null): ?><dt>Temperature</dt><dd class="tabular"><?= e(fmt_temp($r['temperature_c'])) ?></dd><?php endif; ?>
                <?php if ($r['symptoms']): ?><dt>Reason for the visit</dt><dd><?= nl2br(e($r['symptoms'])) ?></dd><?php endif; ?>
                <?php if ($r['diagnosis']): ?><dt>Diagnosis</dt><dd><?= nl2br(e($r['diagnosis'])) ?></dd><?php endif; ?>
                <?php if ($r['treatment']): ?><dt>Treatment</dt><dd><?= nl2br(e($r['treatment'])) ?></dd><?php endif; ?>
                <?php if ($r['prescriptions']): ?><dt>Prescribed</dt><dd><?= e(implode('; ', $r['prescriptions'])) ?></dd><?php endif; ?>
                <dt>Veterinarian</dt><dd>Dr. <?= e(full_name($r, 'vet_')) ?></dd>
              </dl>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <p class="small text-body-secondary mt-2 mb-0">These records are written by the clinic's veterinarians and can only be changed by them.</p>
    </section>
  </div>
  <aside class="col-lg-4 d-grid gap-4 align-content-start">
    <section class="card card-body" aria-labelledby="up-title">
      <h2 class="h5" id="up-title">Upcoming visits</h2>
      <?php if (!$upcoming): ?><p class="empty mb-0">No upcoming visits.</p><?php else: ?><?= render_partial('portal/_appt_list', ['list' => $upcoming, 'actions' => false]) ?><?php endif; ?>
    </section>
    <section class="card card-body" aria-labelledby="about-title">
      <?php if ($pet['photo']): ?><img class="pet-photo" src="<?= e(url('pets/' . $pet['pet_id'] . '/photo')) ?>" alt="Photo of <?= e($pet['pet_name']) ?>" loading="lazy"><?php endif; ?>
      <h2 class="h5" id="about-title">Details</h2>
      <dl class="details small mb-0">
        <dt>Sex</dt><dd><?= e(['male' => 'Male', 'female' => 'Female'][$pet['gender']] ?? 'Not known') ?></dd>
        <dt>Birth date</dt><dd><?= e(fmt_date($pet['birth_date'])) ?></dd>
        <dt>Weight</dt><dd><?= $pet['weight'] ? e($pet['weight']) . ' kg' : '—' ?></dd>
        <dt>Color</dt><dd><?= e($pet['color'] ?: '—') ?></dd>
      </dl>
    </section>
  </aside>
</div>
