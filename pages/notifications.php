<?php
/**
 * Notifications of the signed-in user (bell in the top bar). includes/notifications.php creates them.
 *   ?open=<id>         marks one as read and opens its link
 *   POST action=read   marks all as read
 */
require __DIR__ . '/../includes/layout.php';

require_login();

if (isset($_GET['open'])) {
    $id   = (int) $_GET['open'];
    $stmt = db()->prepare('SELECT link FROM notifications WHERE id = ? AND user_id = ?');
    $stmt->execute([$id, current_user()['id']]);
    $link = $stmt->fetchColumn();
    if ($link !== false) {
        notifications_mark_read($id);
    }
    // Only paths inside the site.
    $safe = is_string($link) && $link !== '' && !preg_match('#^([a-z][a-z0-9+.-]*:|//|\\\\)#i', $link);
    redirect($safe ? url($link) : url('pages/notifications.php'));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (csrf_valid($_POST['csrf'] ?? null) && ($_POST['action'] ?? '') === 'read') {
        notifications_mark_read();
        flash('success', t('notif.all_read'));
    }
    redirect(url('pages/notifications.php'));
}

$items  = notifications_list(100);
$unread = count(array_filter($items, fn($n) => !$n['read_at']));
$icons  = ['enroll_request' => 'bi-person-plus', 'enroll_added' => 'bi-door-open', 'enroll_removed' => 'bi-door-closed',
           'cert_issued' => 'bi-award', 'cert_revoked' => 'bi-x-octagon', 'cert_restored' => 'bi-award', 'reminder' => 'bi-alarm'];

render_page([
    'title'   => 'notif.title',
    'actions' => function () use ($unread) {
        if (!$unread) return; ?>
        <form method="post">
          <?= csrf_field() ?>
          <button class="btn btn-sm btn-ghost" name="action" value="read"><i class="bi bi-check2-all me-1" aria-hidden="true"></i><?= e(t('notif.mark_all')) ?></button>
        </form>
    <?php },
], function () use ($items, $icons) {
    if (!$items): ?>
      <div class="panel empty">
        <span class="empty__icon"><i class="bi bi-bell" aria-hidden="true"></i></span>
        <h2><?= e(t('notif.none_title')) ?></h2>
        <p><?= e(t('notif.none_text')) ?></p>
      </div>
    <?php return; endif; ?>
    <ul class="panel notif-list">
      <?php foreach ($items as $n): ?>
        <li class="notif<?= $n['read_at'] ? '' : ' is-unread' ?>">
          <span class="notif__icon" aria-hidden="true"><i class="bi <?= e($icons[$n['type']] ?? 'bi-bell') ?>"></i></span>
          <a class="notif__text" href="<?= e(url('pages/notifications.php?open=' . (int) $n['id'])) ?>">
            <?php if (!$n['read_at']): ?><span class="visually-hidden"><?= e(t('notif.unread')) ?>: </span><?php endif; ?>
            <?= e($n['text']) ?>
          </a>
          <time class="notif__time" datetime="<?= e(date('c', strtotime($n['created_at']))) ?>"><?= e(fmt_date(new DateTimeImmutable($n['created_at']))) ?> · <?= e(substr($n['created_at'], 11, 5)) ?></time>
        </li>
      <?php endforeach; ?>
    </ul>
    <p class="text-body-secondary mt-3"><i class="bi bi-envelope me-1" aria-hidden="true"></i><?= e(t('notif.email_note')) ?> <a href="<?= e(url('pages/profile.php')) ?>"><?= e(t('user.profile')) ?></a></p>
<?php });
