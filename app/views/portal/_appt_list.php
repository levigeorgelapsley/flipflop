<?php /** @var array $list @var bool $actions */ ?>
<ul class="list list-group list-group-flush">
  <?php foreach ($list as $a): ?>
    <li class="list-group-item">
      <span>
        <span class="fw-semibold"><?= e(fmt_date($a['appointment_date'])) ?>, <?= e(fmt_time($a['appointment_time'])) ?></span> · <?= e($a['pet_name']) ?>
        <span class="sub d-block small text-body-secondary"><?= e($a['services'] ?: 'No services listed') ?><?= $a['vet_first_name'] ? ' · Dr. ' . e(full_name($a, 'vet_')) : '' ?></span>
        <?php if ($a['status_name'] === 'pending'): ?><span class="sub d-block small text-body-secondary">Waiting for the clinic to confirm.</span><?php endif; ?>
        <?php if (!empty($a['proposed_date']) && in_array($a['status_name'], APPT_ACTIVE, true)): ?>
          <span class="proposal-note d-block">
            <strong>The clinic would like to move this to <?= e(date('D, M j', strtotime($a['proposed_date']))) ?> at <?= e(fmt_time($a['proposed_time'])) ?>.</strong>
            It stays at the time above until you approve.
            <?php if (!empty($actions)): ?>
              <span class="d-flex flex-wrap gap-2 mt-2">
                <form method="post" action="<?= e(url('portal/appointments/' . $a['appointment_id'] . '/proposal')) ?>"><?= csrf_field() ?><input type="hidden" name="answer" value="approve">
                  <button type="submit" class="btn btn-primary btn-sm"><?= icon('check') ?><span>Approve new time</span></button></form>
                <form method="post" action="<?= e(url('portal/appointments/' . $a['appointment_id'] . '/proposal')) ?>"><?= csrf_field() ?><input type="hidden" name="answer" value="decline">
                  <button type="submit" class="btn btn-secondary btn-sm">Keep the original time</button></form>
              </span>
            <?php else: ?>
              <a href="<?= e(url('portal/appointments')) ?>">Approve or decline it</a>.
            <?php endif; ?>
          </span>
        <?php endif; ?>
      </span>
      <span class="d-flex flex-wrap gap-2 align-items-center justify-content-end">
        <?= badge($a['status_name']) ?>
        <?php if (!empty($actions) && $a['can_cancel']): ?>
          <form method="post" action="<?= e(url('portal/appointments/' . $a['appointment_id'] . '/cancel')) ?>" data-confirm="Cancel the appointment for <?= e($a['pet_name']) ?> on <?= e(fmt_date($a['appointment_date'])) ?>?" data-confirm-label="Yes, cancel it">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-secondary btn-sm"><?= icon('close') ?><span>Cancel</span></button>
          </form>
        <?php endif; ?>
      </span>
    </li>
  <?php endforeach; ?>
</ul>
