<?php /** @var array $bill @var array $errors @var array $state */ ?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div>
    <?= back_link('billing/' . $bill['bill_id'], 'Bill ' . invoice_code((int) $bill['bill_id'])) ?>
    <h1>Edit bill <?= e(invoice_code((int) $bill['bill_id'])) ?></h1>
  </div>
</div>
<?= form_alert($state) ?>
<form class="card card-body form" method="post" action="<?= e(url('billing/' . $bill['bill_id'] . '/edit')) ?>" data-validate>
  <?= csrf_field() ?>
  <?= field('due_date', 'Due date', ['type' => 'date', 'value' => (string) $bill['due_date'], 'errors' => $errors, 'attrs' => ['min' => $bill['billing_date']]]) ?>
  <?= field('notes', 'Notes', ['type' => 'textarea', 'value' => (string) $bill['notes'], 'errors' => $errors, 'attrs' => ['maxlength' => 2000]]) ?>
  <div class="form-actions d-flex flex-wrap gap-2 align-items-center">
    <button type="submit" class="btn btn-primary">Save changes</button>
    <a href="<?= e(url('billing/' . $bill['bill_id'])) ?>">Cancel</a>
  </div>
</form>
