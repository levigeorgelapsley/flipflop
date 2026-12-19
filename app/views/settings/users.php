<?php /** @var array $rows @var array $admin @var string $term @var string $role @var string $status */ ?>
<?= render_partial('settings/_tabs', ['tab' => 'users']) ?>
<div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3">
  <form class="filters d-flex flex-wrap gap-2 align-items-end" method="get" action="<?= e(url('settings/users')) ?>" role="search">
    <div><label class="form-label" for="q">Search users</label><input class="form-control" type="search" id="q" name="q" value="<?= e($term) ?>" placeholder="Name, username or email"></div>
    <div><label class="form-label" for="role">Role</label>
      <select class="form-select" id="role" name="role" data-autosubmit><?= select_options(['' => 'All roles', ROLE_VET => 'Veterinarians', ROLE_STAFF => 'Clinic staff'], $role, null) ?></select></div>
    <div><label class="form-label" for="status">Status</label>
      <select class="form-select" id="status" name="status" data-autosubmit><?= select_options(['' => 'All statuses', 'active' => 'Active', 'inactive' => 'Turned off'], $status, null) ?></select></div>
    <button type="submit" class="btn btn-secondary"><?= icon('search') ?><span>Search</span></button>
  </form>
  <a class="btn btn-primary" href="<?= e(url('settings/users/new')) ?>"><?= icon('plus') ?><span>Add user</span></a>
</div>
<div class="row g-4 align-items-start">
  <div class="col-xl-8">
    <?php if (!$rows): ?>
      <div class="card card-body empty text-center py-5"><p class="mb-0">No users match. <a href="<?= e(url('settings/users')) ?>">Show all users</a>.</p></div>
    <?php else: ?>
      <div class="table-wrap table-responsive">
        <table class="table table-hover align-middle mb-0 stack">
          <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th><span class="visually-hidden">Actions</span></th></tr></thead>
          <tbody>
            <?php foreach ($rows as $u): ?>
              <tr>
                <td><span class="fw-semibold"><?= e(full_name($u)) ?></span><?= (int) $u['user_id'] === (int) $admin['user_id'] ? ' <span class="small text-body-secondary">(you)</span>' : '' ?><span class="sub d-block small text-body-secondary">@<?= e($u['username']) ?></span></td>
                <td data-label="Email"><?= e($u['email']) ?></td>
                <td data-label="Role"><?= e(role_label($u['role'])) ?></td>
                <td data-label="Status"><?= $u['status'] === 'active' ? badge('active') : '<span class="badge rounded-pill bg-danger-subtle text-body border border-danger badge-danger">Turned off</span>' ?></td>
                <td class="text-end"><a class="btn btn-secondary btn-sm" href="<?= e(url('settings/users/' . $u['user_id'] . '/edit')) ?>" aria-label="Edit <?= e(full_name($u)) ?>"><?= icon('edit') ?><span>Edit</span></a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <p class="small text-body-secondary mt-2"><?= count($rows) ?> user<?= count($rows) === 1 ? '' : 's' ?>. Pet owners are managed under <a href="<?= e(url('owners')) ?>">Owners</a>.</p>
    <?php endif; ?>
  </div>
  <aside class="col-xl-4">
    <section class="card card-body" aria-labelledby="perm-title">
      <h2 class="h5" id="perm-title">What each role can do</h2>
      <?php foreach (ROLE_PERMISSIONS as $r => $list): ?>
        <h3 class="h6 mt-2"><?= e(role_label($r)) ?></h3>
        <ul class="small mb-2 ps-3"><?php foreach ($list as $p): ?><li><?= e($p) ?></li><?php endforeach; ?></ul>
      <?php endforeach; ?>
      <p class="small text-body-secondary mb-0">Pet owners use the online portal and see only their own pets, visits and bills.</p>
    </section>
  </aside>
</div>
