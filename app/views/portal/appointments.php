<?php /** @var array $upcoming @var array $past @var bool $hasPets */ ?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div><h1>Appointments</h1><p>Requests stay pending until the clinic confirms them by email.</p></div>
  <a class="btn btn-primary" href="<?= e(url($hasPets ? 'portal/appointments/new' : 'portal/pets/new')) ?>"><?= icon($hasPets ? 'calendar' : 'plus') ?><span><?= $hasPets ? 'Request an appointment' : 'Add your first pet' ?></span></a>
</div>
<section class="card card-body mb-4" aria-labelledby="up-title">
  <h2 class="h5" id="up-title">Upcoming</h2>
  <?php if (!$upcoming): ?><p class="empty mb-0">No upcoming visits.</p><?php else: ?><?= render_partial('portal/_appt_list', ['list' => $upcoming, 'actions' => true]) ?><?php endif; ?>
</section>
<section class="card card-body" aria-labelledby="past-title">
  <h2 class="h5" id="past-title">History</h2>
  <?php if (!$past): ?><p class="empty mb-0">No past visits yet.</p><?php else: ?><?= render_partial('portal/_appt_list', ['list' => $past, 'actions' => false]) ?><?php endif; ?>
</section>
