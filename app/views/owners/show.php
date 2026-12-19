<?php /** @var array $owner @var array $pets @var array $appointments @var string $balance */ ?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div>
    <?= back_link('owners', 'Owners') ?>
    <h1><?= e(full_name($owner)) ?></h1>
    <p>Owner since <?= e(fmt_date($owner['created_at'])) ?></p>
  </div>
  <a class="btn btn-primary" href="<?= e(url('pets/new', ['owner_id' => $owner['user_id']])) ?>"><?= icon('plus') ?><span>Add pet</span></a>
</div>

<div class="row g-4 align-items-start">
  <div class="col-lg-8 d-grid gap-4 align-content-start"><div>
    <section class="card card-body" aria-labelledby="pets-title">
      <div class="panel-head d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3"><h2 id="pets-title">Pets</h2></div>
      <?php if (!$pets): ?>
        <p class="empty text-center py-5">No pets registered yet.</p>
      <?php else: ?>
        <ul class="list list-group list-group-flush">
          <?php foreach ($pets as $p): ?>
            <li class="list-group-item">
              <span><a class="row-link" href="<?= e(url('pets/' . $p['pet_id'])) ?>"><?= e($p['pet_name']) ?></a>
                <span class="sub d-block small text-body-secondary"><?= e($p['type_name']) ?><?= $p['breed_name'] ? ' · ' . e($p['breed_name']) : '' ?> · <?= e(pet_age($p['birth_date'])) ?></span></span>
              <?= $p['verification_status'] === 'unverified' ? badge('unverified') : '' ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>

    <section class="card card-body" aria-labelledby="appt-title">
      <div class="panel-head d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3"><h2 id="appt-title">Recent appointments</h2></div>
      <?php if (!$appointments): ?>
        <p class="empty text-center py-5">No appointments yet.</p>
      <?php else: ?>
        <ul class="list list-group list-group-flush">
          <?php foreach ($appointments as $a): ?>
            <li class="list-group-item">
              <span><a href="<?= e(url('appointments/' . $a['appointment_id'])) ?>"><?= e(fmt_date($a['appointment_date'])) ?>, <?= e(fmt_time($a['appointment_time'])) ?></a>
                <span class="sub d-block small text-body-secondary"><?= e($a['pet_name']) ?></span></span>
              <?= badge($a['status_name']) ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
  </div></div>

  <div class="col-lg-4 d-grid gap-4 align-content-start"><aside class="card card-body" aria-labelledby="contact-title">
    <div class="panel-head d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
      <h2 id="contact-title">Contact details</h2>
      <a class="btn btn-secondary btn-sm" href="<?= e(url('owners/' . $owner['user_id'] . '/edit')) ?>"><?= icon('edit') ?><span>Edit</span></a>
    </div>
    <dl class="details">
      <dt>Phone</dt><dd><?= e($owner['contact_number'] ?: '—') ?></dd>
      <dt>Email</dt><dd><?= e($owner['email']) ?></dd>
      <dt>Address</dt><dd><?= e(implode(', ', array_filter([$owner['address'], $owner['city'], $owner['province']])) ?: '—') ?></dd>
      <dt>Online account</dt><dd><?= $owner['status'] === 'pending' ? 'Waiting for email confirmation' : ($owner['password'] ? ($owner['status'] === 'active' ? 'Registered' : 'Turned off') : 'Not registered') ?>
        <?php if ($owner['status'] === 'pending'): ?>
          <form class="mt-2" method="post" action="<?= e(url('owners/' . $owner['user_id'] . '/activate')) ?>" data-confirm="Activate the online account for <?= e(full_name($owner)) ?>? Do this only after checking at the counter that <?= e($owner['email']) ?> is theirs." data-confirm-label="Activate account">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-secondary btn-sm"><?= icon('check') ?><span>Activate account</span></button>
          </form>
        <?php endif; ?></dd>
      <dt>Balance due</dt><dd class="tabular"><?= (float) $balance > 0 ? '<a href="' . e(url('billing', ['owner_id' => $owner['user_id']])) . '">' . e(peso($balance)) . '</a>' : e(peso(0)) ?></dd>
      <?php if ($owner['notes']): ?><dt>Notes</dt><dd><?= nl2br(e($owner['notes'])) ?></dd><?php endif; ?>
    </dl>
    <?php if (!$pets && !$appointments): ?>
      <form class="form-actions d-flex flex-wrap gap-2 align-items-center" method="post" action="<?= e(url('owners/' . $owner['user_id'] . '/delete')) ?>" data-confirm="Delete <?= e(full_name($owner)) ?>? This cannot be undone." data-confirm-label="Delete owner">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-danger btn-sm">Delete owner</button>
      </form>
    <?php endif; ?>
  </aside></div>
</div>
