<?php /** @var array $appt @var array $user @var array $emails @var array $vets */
$a = $appt;
$s = $a['status_name'];
$next = APPT_TRANSITIONS[$s] ?? [];
$start = strtotime($a['appointment_date'] . ' ' . $a['appointment_time']);
$canComplete = in_array('completed', $next, true) && $a['appointment_date'] <= date('Y-m-d');
$canNoShow = in_array('no-show', $next, true) && $start <= time();
$statusUrl = url('appointments/' . $a['appointment_id'] . '/status');
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div>
    <?= back_link('appointments?date=' . $a['appointment_date'], 'Schedule for ' . fmt_date($a['appointment_date'])) ?>
    <h1><?= e($a['pet_name']) ?> · <?= e(fmt_date($a['appointment_date'])) ?>, <?= e(fmt_time($a['appointment_time'])) ?></h1>
    <p><?= badge($s) ?> <span class="small text-body-secondary"><?= (int) $a['length'] ?> minutes · booked by <?= $a['creator_role'] === ROLE_OWNER ? 'the owner online' : e($a['creator_first_name'] . ' ' . $a['creator_last_name']) ?> on <?= e(fmt_date($a['created_at'])) ?></span></p>
  </div>
  <div class="actions d-flex flex-wrap gap-2 align-items-center">
    <?php if ($s === 'pending'): ?>
      <a class="btn btn-primary" href="#confirm"><?= icon('check') ?><span>Confirm</span></a>
    <?php elseif ($canComplete): ?>
      <form method="post" action="<?= e($statusUrl) ?>"><?= csrf_field() ?><input type="hidden" name="to" value="completed">
        <button type="submit" class="btn btn-primary"><?= icon('check') ?><span>Mark as completed</span></button></form>
    <?php elseif ($s === 'completed' && $user['role'] === ROLE_VET): ?>
      <a class="btn btn-primary" href="<?= e(url('medical-records/new', ['pet_id' => $a['pet_id']])) ?>"><?= icon('plus') ?><span>Add medical record</span></a>
    <?php elseif ($s === 'completed' && ($billId = bill_for_appointment((int) $a['appointment_id']))): ?>
      <a class="btn btn-primary" href="<?= e(url('billing/' . $billId)) ?>"><?= icon('receipt') ?><span>View bill <?= e(invoice_code($billId)) ?></span></a>
    <?php elseif ($s === 'completed'): ?>
      <a class="btn btn-primary" href="<?= e(url('billing/new', ['appointment_id' => $a['appointment_id']])) ?>"><?= icon('receipt') ?><span>Create bill</span></a>
    <?php elseif (!in_array($s, APPT_ACTIVE, true)): ?>
      <a class="btn btn-primary" href="<?= e(url('appointments/new', ['pet_id' => $a['pet_id']])) ?>"><?= icon('calendar') ?><span><?= $s === 'completed' ? 'Add next visit' : 'Add another visit' ?></span></a>
    <?php endif; ?>
    <?php if (in_array($s, APPT_ACTIVE, true)): ?>
      <a class="btn <?= $s === 'confirmed' && !$canComplete ? 'btn-primary' : 'btn-secondary' ?>" href="<?= e(url('appointments/' . $a['appointment_id'] . '/edit')) ?>"><?= icon('edit') ?><span>Reschedule</span></a>
    <?php endif; ?>
  </div>
</div>

<?php if ($a['proposed_date'] !== null && in_array($s, APPT_ACTIVE, true)): // the owner approves a new time first ?>
  <div class="alert alert-warning proposal" role="status">
    <?= icon('clock') ?>
    <div>
      <p><strong>New time proposed: <?= e(date('D, M j', strtotime($a['proposed_date']))) ?> at <?= e(fmt_time($a['proposed_time'])) ?>.</strong>
        Waiting for the owner to approve it. Until then the appointment stays at <?= e(fmt_time($a['appointment_time'])) ?> on <?= e(fmt_date($a['appointment_date'])) ?>.</p>
      <form method="post" action="<?= e(url('appointments/' . $a['appointment_id'] . '/proposal/withdraw')) ?>"><?= csrf_field() ?>
        <button type="submit" class="btn btn-secondary btn-sm">Withdraw the new time</button></form>
    </div>
  </div>
<?php endif; ?>

<?php if ($s === 'pending' && $a['verification_status'] === 'unverified'): ?>
  <div class="alert alert-warning" role="status"><?= icon('alert') ?><p>This pet was added online by the owner. <a href="<?= e(url('pets/' . $a['pet_id'])) ?>">Check its details</a> at the visit.</p></div>
<?php endif; ?>

<div class="row g-4 align-items-start">
  <div class="col-lg-8 d-grid gap-4 align-content-start"><div>
    <section class="card card-body" aria-labelledby="visit-title">
      <div class="panel-head d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3"><h2 id="visit-title">Visit</h2></div>
      <dl class="details">
        <dt>Pet</dt><dd><a href="<?= e(url('pets/' . $a['pet_id'])) ?>"><?= e($a['pet_name']) ?></a> <span class="small text-body-secondary"><?= e($a['type_name']) ?></span></dd>
        <dt>Owner</dt><dd><a href="<?= e(url('owners/' . $a['owner_id'])) ?>"><?= e($a['owner_first_name'] . ' ' . $a['owner_last_name']) ?></a><span class="sub d-block small text-body-secondary"><?= e($a['owner_contact']) ?> · <?= e($a['owner_email']) ?></span></dd>
        <dt>Veterinarian</dt><dd><?= $a['vet_last_name'] ? 'Dr. ' . e($a['vet_first_name'] . ' ' . $a['vet_last_name']) : '<span class="small text-body-secondary">Not yet assigned</span>' ?></dd>
        <?php if ($a['preferred_vet_id']): ?><dt>Owner's preference</dt><dd>Dr. <?= e($a['pref_first_name'] . ' ' . $a['pref_last_name']) ?></dd><?php endif; ?>
        <dt>Notes</dt><dd><?= $a['notes'] ? nl2br(e($a['notes'])) : '—' ?></dd>
      </dl>
    </section>
    <section class="card card-body" aria-labelledby="svc-title">
      <div class="panel-head d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3"><h2 id="svc-title">Services</h2></div>
      <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Service</th><th class="num text-end text-nowrap">Time</th><th class="num text-end text-nowrap">Price</th></tr></thead>
        <tbody>
          <?php foreach ($a['services'] as $sv): ?>
            <tr><td><?= e($sv['service_name']) ?></td><td class="num text-end text-nowrap"><?= (int) $sv['duration'] ?> min</td><td class="num text-end text-nowrap"><?= e(peso($sv['price'])) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot><tr><th scope="row">Estimated total</th><td></td><td class="num text-end text-nowrap"><strong><?= e(peso($a['estimate'])) ?></strong></td></tr></tfoot>
      </table>
      <p class="sub d-block small text-body-secondary">The bill may differ if medicines or extra services are added at the visit. Payment is in cash at the clinic.</p>
    </section>
  </div></div>

  <div class="col-lg-4 d-grid gap-4 align-content-start"><aside>
    <?php if ($s === 'pending'): ?>
      <section class="card card-body" id="confirm" aria-labelledby="confirm-title">
        <h2 id="confirm-title">Confirm this request</h2>
        <form method="post" action="<?= e($statusUrl) ?>" class="form" data-validate>
          <?= csrf_field() ?><input type="hidden" name="to" value="confirmed">
          <?= field('veterinarian_id', 'Veterinarian', ['type' => 'select', 'required' => true, 'options' => $vets, 'placeholder_option' => 'Choose the veterinarian', 'value' => (string) ($a['veterinarian_id'] ?? $a['preferred_vet_id'] ?? ($user['role'] === ROLE_VET ? $user['user_id'] : '')), 'id' => 'confirm-vet',
              'hint' => $a['preferred_vet_id'] ? 'The owner would like Dr. ' . $a['pref_first_name'] . ' ' . $a['pref_last_name'] . '. You can choose another veterinarian.' : null]) ?>
          <p class="form-text hint">The owner is emailed the confirmed time.</p>
          <button type="submit" class="btn btn-secondary"><?= icon('check') ?><span>Confirm appointment</span></button>
        </form>
      </section>
    <?php endif; ?>

    <?php if ($next): ?>
      <section class="card card-body" aria-labelledby="status-title">
        <h2 id="status-title">Other updates</h2>
        <?php if ($canNoShow): ?>
          <form method="post" action="<?= e($statusUrl) ?>" class="form-actions d-flex flex-wrap gap-2 align-items-center" data-confirm="Mark <?= e($a['pet_name']) ?>'s appointment as a no-show? The owner will be emailed and asked to book again." data-confirm-label="Mark as no-show">
            <?= csrf_field() ?><input type="hidden" name="to" value="no-show">
            <button type="submit" class="btn btn-secondary btn-sm">Owner did not come (no-show)</button>
          </form>
        <?php elseif (in_array('completed', $next, true) && !$canComplete): ?>
          <p class="sub d-block small text-body-secondary">It can be marked completed on <?= e(fmt_date($a['appointment_date'])) ?>.</p>
        <?php endif; ?>
        <form method="post" action="<?= e($statusUrl) ?>" class="form" data-validate data-confirm="Cancel <?= e($a['pet_name']) ?>'s appointment on <?= e(fmt_date($a['appointment_date'])) ?>? The owner will be emailed." data-confirm-label="Cancel appointment">
          <?= csrf_field() ?><input type="hidden" name="to" value="cancelled">
          <?= field('reason', 'Reason for cancelling', ['type' => 'textarea', 'rows' => 2, 'hint' => 'Included in the email to the owner.', 'attrs' => ['maxlength' => 500], 'id' => 'cancel-reason']) ?>
          <button type="submit" class="btn btn-danger btn-sm">Cancel appointment</button>
        </form>
      </section>
    <?php endif; ?>

    <section class="card card-body" aria-labelledby="mail-title">
      <h2 id="mail-title">Emails to the owner</h2>
      <?php if (!$emails): ?>
        <p class="sub d-block small text-body-secondary">None yet.</p>
      <?php else: ?>
        <ul class="list list-group list-group-flush">
          <?php foreach ($emails as $m): ?>
            <li class="list-group-item"><span><?= e(EMAIL_TYPES[$m['email_type']]) ?><span class="sub d-block small text-body-secondary"><?= e(fmt_datetime($m['created_at'])) ?><?= $m['status'] !== 'sent' && $m['error_message'] ? ' · ' . e($m['error_message']) : '' ?></span></span><?= badge($m['status']) ?></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
  </aside></div>
</div>
