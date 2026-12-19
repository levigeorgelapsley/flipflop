<?php
/** Requests waiting to be confirmed, at the top of the Dashboard and Appointments. @var array $requests */
if (!$requests) {
    return;
}
$n = count($requests);
$shown = array_slice($requests, 0, 5);
$allUrl = url('appointments', ['view' => 'list', 'status' => 'pending', 'from' => date('Y-m-d'), 'to' => date('Y-m-d', strtotime('+1 year'))]);
?>
<section class="requests mb-4" aria-labelledby="requests-title" data-requests>
  <div class="requests-head">
    <h2 id="requests-title"><?= icon('clock') ?><span><?= $n === 1 ? '1 appointment is' : e($n) . ' appointments are' ?> waiting to be confirmed</span></h2>
    <?php if ($n > count($shown)): ?><a href="<?= e($allUrl) ?>">See all <?= e($n) ?></a><?php endif; ?>
  </div>
  <ul class="list-unstyled mb-0">
    <?php foreach ($shown as $r): ?>
      <li class="request">
        <a class="row-link" href="<?= e(url('appointments/' . $r['appointment_id'])) ?>">
          <span class="request-when"><?= e(date('D, M j', strtotime($r['appointment_date']))) ?> · <?= e(fmt_time($r['appointment_time'])) ?></span>
          <span class="request-who"><strong><?= e($r['pet_name']) ?></strong> <span class="text-body-secondary"><?= e($r['type_name']) ?> · <?= e(full_name($r)) ?></span></span>
        </a>
        <span class="request-meta small text-body-secondary"><?= e($r['services'] ?: 'No service chosen') ?><?= $r['online'] ? ' · Requested online' : '' ?><?= $r['pref_last_name'] ? ' · Prefers Dr. ' . e($r['pref_last_name']) : '' ?></span>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
