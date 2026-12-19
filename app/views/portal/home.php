<?php /** @var array $user @var array $pets @var array $upcoming @var array $owing @var string $balance */
// No figure strip here: the page is built on the two real things, visits and pets.
// The balance shows only as a notice line, and only when something is owed.
?>
<div class="page-head mb-4">
  <h1>Hello, <?= e($user['first_name']) ?></h1>
</div>

<?php if ($owing): ?>
  <p class="notice-line is-attention">
    <span><strong>Balance to pay: <span class="tabular"><?= e(peso($balance)) ?></span></strong> on <?= count($owing) ?> bill<?= count($owing) === 1 ? '' : 's' ?> not fully paid. Pay in cash at the clinic.</span>
    <a href="<?= e(url('portal/bills')) ?>">See my bills</a>
  </p>
<?php endif; ?>

<div class="row g-5 align-items-start">
  <section class="col-lg-7 ledger-section" aria-labelledby="next-title">
    <div class="ledger-head d-flex flex-wrap justify-content-between align-items-center gap-3">
      <h2 id="next-title">Upcoming visits</h2>
      <?php if ($pets): ?>
        <a class="btn btn-primary" href="<?= e(url('portal/appointments/new')) ?>"><?= icon('calendar') ?><span>Request an appointment</span></a>
      <?php endif; ?>
    </div>
    <?php if (!$upcoming): ?>
      <p class="ledger-empty">No visits booked. <?= $pets ? '<a href="' . e(url('portal/appointments/new')) . '">Request an appointment</a> when your pet needs one.' : '' ?></p>
    <?php else: ?>
      <?= render_partial('portal/_appt_list', ['list' => array_slice($upcoming, 0, 5), 'actions' => false]) ?>
    <?php endif; ?>
  </section>

  <section class="col-lg-5 ledger-section" aria-labelledby="pets-title">
    <div class="ledger-head d-flex flex-wrap justify-content-between align-items-center gap-3">
      <h2 id="pets-title">My pets</h2>
      <?php if (!$pets): ?>
        <a class="btn btn-primary" href="<?= e(url('portal/pets/new')) ?>"><?= icon('plus') ?><span>Add your first pet</span></a>
      <?php endif; ?>
    </div>
    <?php if (!$pets): ?>
      <p class="ledger-empty"><a href="<?= e(url('portal/pets/new')) ?>">Add your first pet</a>. You need one to request an appointment.</p>
    <?php else: ?>
      <ul class="pet-list">
        <?php foreach ($pets as $p): ?>
          <li>
            <a class="pet-row" href="<?= e(url('portal/pets/' . $p['pet_id'])) ?>">
              <?php if ($p['photo']): ?>
                <img class="pet-thumb" src="<?= e(url('pets/' . $p['pet_id'] . '/photo')) ?>" alt="Photo of <?= e($p['pet_name']) ?>" width="56" height="56" loading="lazy">
              <?php else: ?>
                <span class="pet-thumb pet-thumb-empty" aria-hidden="true"><?= icon('paw') ?></span>
              <?php endif; ?>
              <span class="pet-row-text">
                <span class="pet-row-name"><?= e($p['pet_name']) ?></span>
                <span class="pet-row-meta"><?= e($p['type_name']) ?><?= $p['breed_name'] ? ' · ' . e($p['breed_name']) : '' ?> · <?= e(pet_age($p['birth_date'])) ?></span>
              </span>
              <?= $p['verification_status'] === 'unverified' ? badge('unverified') : '' ?>
              <?= icon('chevron-right') ?>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
</div>
