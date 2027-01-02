<?php
/**
 * User management (admin only): search, change role, enable / disable.
 */
require __DIR__ . '/../../includes/layout.php';

$me    = require_login();
$roles = array_keys(config('roles'));

/* ---------- Save one row ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && can('users.manage')) {
    $id     = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $role   = $_POST['role'] ?? '';
    $status = $_POST['status'] ?? '';

    if (!csrf_valid($_POST['csrf'] ?? null)) {
        flash('danger', t('auth.err_csrf'));
    } elseif (!$id || !in_array($role, $roles, true) || !in_array($status, ['active', 'disabled'], true)) {
        flash('danger', t('admin.invalid'));
    } elseif ($id === $me['id'] && ($role !== $me['role'] || $status !== 'active')) {
        flash('warning', t('admin.self_protect'));      // an admin cannot lock themselves out
    } else {
        db()->prepare('UPDATE users SET role = ?, status = ? WHERE id = ?')->execute([$role, $status, $id]);
        flash('success', t('admin.saved'));
    }
    redirect(current_url_with([]));
}

/* ---------- List ---------- */
$q       = trim((string) ($_GET['q'] ?? ''));
$filter  = in_array($_GET['role'] ?? '', $roles, true) ? $_GET['role'] : '';
$where   = [];
$params  = [];
if ($q !== '') {
    $where[]  = '(name LIKE ? OR email LIKE ?)';
    $like     = '%' . addcslashes($q, '%_\\') . '%';
    $params[] = $like;
    $params[] = $like;
}
if ($filter) {
    $where[]  = 'role = ?';
    $params[] = $filter;
}
$users = [];
if (can('users.manage')) {
    $stmt = db()->prepare('SELECT id, name, email, role, status, last_login_at, created_at FROM users'
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY created_at DESC LIMIT 200');
    $stmt->execute($params);
    $users = $stmt->fetchAll();
}

render_page([
    'title'      => 'admin.users_title',
    'permission' => 'users.manage',
    'styles'     => ['assets/css/admin.css'],
], function () use ($users, $roles, $q, $filter, $me) { ?>

  <form class="admin-filter" method="get" role="search">
    <div class="search search--admin">
      <i class="bi bi-search" aria-hidden="true"></i>
      <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('admin.search')) ?>" aria-label="<?= e(t('admin.search')) ?>">
    </div>
    <select class="form-select admin-select" name="role" aria-label="<?= e(t('admin.col_role')) ?>" onchange="this.form.submit()">
      <option value=""><?= e(t('admin.all_roles')) ?></option>
      <?php foreach ($roles as $r): ?>
        <option value="<?= e($r) ?>"<?= $r === $filter ? ' selected' : '' ?>><?= e(t('role.' . $r)) ?></option>
      <?php endforeach; ?>
    </select>
    <span class="admin-count"><?= e(t('admin.count', ['n' => count($users)])) ?></span>
  </form>

  <?php if (!$users): ?>
    <div class="panel empty"><span class="empty__icon"><i class="bi bi-people" aria-hidden="true"></i></span><p><?= e(t('admin.empty')) ?></p></div>
  <?php else: ?>
  <!-- Table on wide screens, cards on phones (admin.css) -->
  <div class="panel user-table" role="table" aria-label="<?= e(t('admin.users_title')) ?>">
    <div class="user-row user-row--head" role="row">
      <span role="columnheader"><?= e(t('admin.col_user')) ?></span>
      <span role="columnheader"><?= e(t('admin.col_role')) ?></span>
      <span role="columnheader"><?= e(t('admin.col_status')) ?></span>
      <span role="columnheader"><?= e(t('admin.col_last')) ?></span>
      <span role="columnheader"><span class="visually-hidden"><?= e(t('admin.save')) ?></span></span>
    </div>
    <?php foreach ($users as $u):
      $self = (int) $u['id'] === $me['id']; ?>
      <form class="user-row" role="row" method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
        <span class="user-cell user-cell--who" role="cell">
          <?= user_avatar((int) $u['id'], $u['name']) ?>
          <span>
            <strong><?= e($u['name']) ?><?= $self ? ' · ' . e(t('admin.you')) : '' ?></strong>
            <small><?= e($u['email']) ?></small>
          </span>
        </span>
        <label class="user-cell" role="cell">
          <span class="user-cell__label"><?= e(t('admin.col_role')) ?></span>
          <select class="form-select admin-select" name="role"<?= $self ? ' disabled' : '' ?>>
            <?php foreach ($roles as $r): ?>
              <option value="<?= e($r) ?>"<?= $r === $u['role'] ? ' selected' : '' ?>><?= e(t('role.' . $r)) ?></option>
            <?php endforeach; ?>
          </select>
          <?php if ($self): ?><input type="hidden" name="role" value="<?= e($u['role']) ?>"><?php endif; ?>
        </label>
        <label class="user-cell" role="cell">
          <span class="user-cell__label"><?= e(t('admin.col_status')) ?></span>
          <select class="form-select admin-select" name="status"<?= $self ? ' disabled' : '' ?>>
            <option value="active"<?= $u['status'] === 'active' ? ' selected' : '' ?>><?= e(t('admin.status_active')) ?></option>
            <option value="disabled"<?= $u['status'] === 'disabled' ? ' selected' : '' ?>><?= e(t('admin.status_disabled')) ?></option>
          </select>
          <?php if ($self): ?><input type="hidden" name="status" value="active"><?php endif; ?>
        </label>
        <span class="user-cell" role="cell">
          <span class="user-cell__label"><?= e(t('admin.col_last')) ?></span>
          <?= $u['last_login_at'] ? e(fmt_date(new DateTimeImmutable($u['last_login_at']))) : '<span class="text-body-secondary">' . e(t('admin.never')) . '</span>' ?>
        </span>
        <span class="user-cell user-cell--save" role="cell">
          <button class="btn btn-sm btn-ghost" type="submit"<?= $self ? ' disabled' : '' ?>><?= e(t('admin.save')) ?></button>
        </span>
      </form>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
<?php });
