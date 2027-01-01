<?php
/**
 * Participants of the current course: who is enrolled, their progress, and the requests waiting for approval.
 * Seeing the list needs "participants.view"; adding, approving and removing needs "enrollments.manage".
 * Removing a student keeps their progress: enrolling them again brings it back.
 */
require __DIR__ . '/../includes/layout.php';

$me     = require_login();
$course = require_course();
$slug   = $course['slug'];
$manage = can('enrollments.manage');

/* ---------- Actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $manage && db()) {
    $action = (string) ($_POST['action'] ?? '');
    [$verb, $id] = array_pad(explode(':', $action, 2), 2, '');
    $id = (int) $id;

    if (!csrf_valid($_POST['csrf'] ?? null)) {
        flash('danger', t('auth.err_csrf'));
    } elseif ($verb === 'approve' && $id) {
        enrollment_activate($id, $slug, $me['id']) && flash('success', t('participants.approved'));
    } elseif (($verb === 'reject' || $verb === 'remove') && $id) {
        enrollment_remove($id, $slug, $me['id']) && flash('info', t($verb === 'reject' ? 'participants.rejected' : 'participants.removed'));
    } elseif (($verb === 'revoke_cert' || $verb === 'restore_cert') && $id) {
        certificate_set_revoked($id, $slug, $verb === 'revoke_cert', $me['id'])
            && flash('info', t($verb === 'revoke_cert' ? 'cert.revoked_done' : 'cert.restored_done'));
    } elseif ($verb === 'approve_all') {
        $n = 0;
        foreach (course_participants($slug, [])['pending'] as $p) {
            $n += (int) enrollment_activate((int) $p['id'], $slug, $me['id']);
        }
        flash('success', t('participants.approved_n', ['n' => $n]));
    } elseif ($verb === 'add') {
        // One or more e-mails, separated by spaces, commas, semicolons or new lines (e.g. pasted from a spreadsheet).
        $emails  = array_unique(array_filter(preg_split('/[\s,;]+/', mb_strtolower((string) ($_POST['emails'] ?? ''))) ?: []));
        $added   = 0;
        $already = 0;
        $unknown = [];
        $find    = db()->prepare("SELECT id FROM users WHERE email = ? AND status = 'active'");
        foreach (array_slice($emails, 0, 500) as $email) {
            $find->execute([$email]);
            $uid = (int) $find->fetchColumn();
            if (!$uid) {
                $unknown[] = $email;
            } elseif (enrollment_activate($uid, $slug, $me['id'])) {
                $added++;
            } else {
                $already++;
            }
        }
        flash($added ? 'success' : 'info', t('participants.added', ['n' => $added, 'already' => $already]));
        if ($unknown) {
            flash('warning', t('participants.unknown', ['list' => implode(', ', array_slice($unknown, 0, 20)) . (count($unknown) > 20 ? ' …' : '')]));
        }
    } elseif ($verb === 'import') {
        // CSV or pasted list: one student per line, "name;e-mail" (or e-mail only). Any of ; , or tab separates.
        $text = (string) ($_POST['rows'] ?? '');
        $file = $_FILES['csv'] ?? null;
        if ($file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && $file['size'] <= 1_000_000) {
            $text .= "\n" . (string) file_get_contents($file['tmp_name']);
        }
        $text   = preg_replace('/^\xEF\xBB\xBF/', '', $text);
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');   // Excel "CSV" on Windows
        }
        $create  = can('users.manage') || !empty(config('app')['teachers_create_accounts']);
        $counts  = ['added' => 0, 'created' => 0, 'already' => 0];
        $skipped = [];
        $find    = db()->prepare('SELECT id, status FROM users WHERE email = ?');
        foreach (array_slice(preg_split('/\R/', $text) ?: [], 0, 1000) as $line) {
            $cells = array_values(array_filter(array_map(fn($c) => trim($c, " \t\"'"), preg_split('/[;,\t]/', $line) ?: []), 'strlen'));
            $email = '';
            $name  = '';
            foreach ($cells as $c) {
                if ($email === '' && filter_var($c, FILTER_VALIDATE_EMAIL)) {
                    $email = mb_strtolower($c);
                } elseif ($name === '') {
                    $name = $c;
                }
            }
            if ($email === '') {
                if ($cells && !preg_match('/^(nome|name|e-?mail)$/i', $cells[0])) $skipped[] = mb_strimwidth(trim($line), 0, 40, '…');
                continue;
            }
            $find->execute([$email]);
            $u = $find->fetch();
            if (!$u && $create && mb_strlen($name) >= 2) {
                $uid = create_user(mb_substr($name, 0, 120), $email, bin2hex(random_bytes(24)));
                send_welcome($uid, $me['name']);
                $counts['created']++;
                $u = ['id' => $uid, 'status' => 'active'];
            }
            if (!$u || $u['status'] !== 'active') {
                $skipped[] = $email . (!$u && $create ? ' (' . t('participants.import_no_name') . ')' : '');
                continue;
            }
            enrollment_activate((int) $u['id'], $slug, $me['id']) ? $counts['added']++ : $counts['already']++;
        }
        flash($counts['added'] ? 'success' : 'info', t('participants.imported', $counts));
        if ($skipped) {
            flash('warning', t($create ? 'participants.import_skipped' : 'participants.unknown', ['list' => implode(', ', array_slice($skipped, 0, 20)) . (count($skipped) > 20 ? ' …' : '')]));
        }
    } else {
        flash('danger', t('admin.invalid'));
    }
    redirect(current_url_with([]));
}

/* ---------- Data ---------- */
$lessonIds = array_column(course_lessons($course), 'id');
$total     = count($lessonIds);
$people    = course_participants($slug, $lessonIds);
$certs     = course_certificates($slug);
$mode      = course_enrollment_mode($course);
$q         = trim((string) ($_GET['q'] ?? ''));
$active    = $q === '' ? $people['active'] : array_values(array_filter($people['active'],
    fn($p) => mb_stripos($p['name'], $q) !== false || mb_stripos($p['email'], $q) !== false));
$fmtDay    = fn(?string $d) => $d ? fmt_date(new DateTimeImmutable($d)) : '—';

render_page([
    'title'      => 'tab.participants',
    'active_tab' => 'participants',
    'permission' => 'participants.view',
    'styles'     => ['assets/css/admin.css'],
], function () use ($course, $people, $active, $total, $mode, $manage, $q, $fmtDay, $certs) { ?>
  <div class="flash flash--info enroll-mode" role="note">
    <i class="bi <?= ['open' => 'bi-unlock', 'approval' => 'bi-person-check', 'closed' => 'bi-lock'][$mode] ?>" aria-hidden="true"></i>
    <span>
      <?= e(t('participants.mode_' . $mode)) ?>
      <?php if (can('course.edit')): ?>
        <a href="<?= e(url('pages/course-edit.php?course=' . urlencode($course['slug']))) ?>"><?= e(t('participants.change_mode')) ?></a>
      <?php endif; ?>
    </span>
  </div>

  <?php if ($people['pending']): ?>
    <section class="panel mb-3" aria-labelledby="pending-h">
      <div class="panel__head">
        <h2 class="panel__title" id="pending-h"><i class="bi bi-hourglass-split" aria-hidden="true"></i> <?= e(t('participants.pending_title')) ?> <span class="counter"><?= count($people['pending']) ?></span></h2>
        <?php if ($manage && count($people['pending']) > 1): ?>
          <form method="post"><?= csrf_field() ?><button class="btn btn-sm btn-ghost" name="action" value="approve_all"><i class="bi bi-check2-all me-1" aria-hidden="true"></i><?= e(t('participants.approve_all')) ?></button></form>
        <?php endif; ?>
      </div>
      <ul class="people-list">
        <?php foreach ($people['pending'] as $p): ?>
          <li class="people-item">
            <?= user_avatar((int) $p['id'], $p['name']) ?>
            <span class="people-item__who"><strong><?= e($p['name']) ?></strong><small><?= e($p['email']) ?> · <?= e(t('participants.asked_on', ['date' => $fmtDay($p['created_at'])])) ?></small></span>
            <?php if ($manage): ?>
              <form method="post" class="people-item__actions">
                <?= csrf_field() ?>
                <button class="btn btn-sm btn-grad" name="action" value="approve:<?= (int) $p['id'] ?>"><i class="bi bi-check2 me-1" aria-hidden="true"></i><?= e(t('participants.approve')) ?></button>
                <button class="btn btn-sm btn-ghost" name="action" value="reject:<?= (int) $p['id'] ?>"><?= e(t('participants.reject')) ?></button>
              </form>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </section>
  <?php endif; ?>

  <?php if ($manage): ?>
    <details class="panel mb-3 people-add"<?= !$people['active'] ? ' open' : '' ?>>
      <summary><i class="bi bi-person-plus" aria-hidden="true"></i> <?= e(t('participants.add_title')) ?></summary>
      <form method="post" class="people-add__form">
        <?= csrf_field() ?>
        <label class="people-add__label" for="emails"><?= e(t('participants.add_label')) ?></label>
        <textarea class="form-control admin-select" id="emails" name="emails" rows="3" required placeholder="ana@escola.ao, miguel@escola.ao" aria-describedby="emails-hint"></textarea>
        <small class="text-body-secondary" id="emails-hint"><?= e(t('participants.add_hint')) ?></small>
        <button class="btn btn-grad" name="action" value="add"><i class="bi bi-person-plus me-1" aria-hidden="true"></i><?= e(t('participants.add')) ?></button>
      </form>
    </details>
    <details class="panel mb-3 people-add">
      <summary><i class="bi bi-filetype-csv" aria-hidden="true"></i> <?= e(t('participants.import_title')) ?></summary>
      <form method="post" class="people-add__form" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <p class="text-body-secondary mb-0"><?= e(t(can('users.manage') || !empty(config('app')['teachers_create_accounts']) ? 'participants.import_intro_create' : 'participants.import_intro')) ?></p>
        <label class="people-add__label" for="csv"><?= e(t('participants.import_file')) ?></label>
        <input class="form-control admin-select" type="file" id="csv" name="csv" accept=".csv,.txt,text/csv,text/plain">
        <label class="people-add__label" for="rows"><?= e(t('participants.import_paste')) ?></label>
        <textarea class="form-control admin-select" id="rows" name="rows" rows="4" placeholder="Ana Ventura;ana@escola.ao&#10;Miguel Kiala;miguel@escola.ao"></textarea>
        <button class="btn btn-grad" name="action" value="import"><i class="bi bi-upload me-1" aria-hidden="true"></i><?= e(t('participants.import')) ?></button>
      </form>
    </details>
  <?php endif; ?>

  <form method="get" class="admin-filter" role="search">
    <label class="visually-hidden" for="q"><?= e(t('participants.search')) ?></label>
    <input class="form-control admin-select" type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('participants.search')) ?>">
    <button class="btn btn-ghost" type="submit"><i class="bi bi-search" aria-hidden="true"></i><span class="visually-hidden"><?= e(t('participants.search')) ?></span></button>
    <span class="admin-count"><?= e(t('participants.count', ['n' => count($people['active'])])) ?></span>
  </form>

  <?php if (!$active): ?>
    <div class="panel empty">
      <span class="empty__icon"><i class="bi bi-people" aria-hidden="true"></i></span>
      <p><?= e(t($q !== '' ? 'admin.empty' : 'participants.none')) ?></p>
    </div>
  <?php else: ?>
  <div class="panel user-table people-table" role="table" aria-label="<?= e(t('tab.participants')) ?>">
    <div class="user-row user-row--head" role="row">
      <span role="columnheader"><?= e(t('admin.col_user')) ?></span>
      <span role="columnheader"><?= e(t('participants.col_progress')) ?></span>
      <span role="columnheader"><?= e(t('participants.col_since')) ?></span>
      <span role="columnheader"><?= e(t('admin.col_last')) ?></span>
      <span role="columnheader"><span class="visually-hidden"><?= e(t('participants.remove')) ?></span></span>
    </div>
    <?php foreach ($active as $p):
      $pct = $total ? (int) round($p['done'] / $total * 100) : 0; ?>
      <div class="user-row" role="row">
        <span class="user-cell user-cell--who" role="cell">
          <?= user_avatar((int) $p['id'], $p['name']) ?>
          <span>
            <strong><?= e($p['name']) ?></strong><small><?= e($p['email']) ?><?= $p['account'] !== 'active' ? ' · ' . e(t('admin.status_disabled')) : '' ?></small>
            <?php if ($cert = $certs[$p['id']] ?? null): ?>
              <a class="tag <?= $cert['revoked_at'] ? 'tag--warn' : 'tag--primary' ?> people-cert" href="<?= e(certificate_url($cert)) ?>"><i class="bi bi-award" aria-hidden="true"></i> <?= e(t($cert['revoked_at'] ? 'cert.revoked_tag' : 'cert.tag')) ?></a>
            <?php endif; ?>
          </span>
        </span>
        <span class="user-cell" role="cell">
          <span class="user-cell__label"><?= e(t('participants.col_progress')) ?></span>
          <span class="people-progress">
            <span class="bar" aria-hidden="true"><span style="width: <?= $pct ?>%"></span></span>
            <small><?= (int) $p['done'] ?>/<?= $total ?> · <?= $pct ?>%</small>
          </span>
        </span>
        <span class="user-cell" role="cell"><span class="user-cell__label"><?= e(t('participants.col_since')) ?></span><?= e($fmtDay($p['created_at'])) ?></span>
        <span class="user-cell" role="cell"><span class="user-cell__label"><?= e(t('admin.col_last')) ?></span><?= e($fmtDay($p['last_at'])) ?></span>
        <span class="user-cell user-cell--save" role="cell">
          <?php if ($manage && ($cert = $certs[$p['id']] ?? null)): $rv = (bool) $cert['revoked_at']; ?>
            <form method="post"<?= $rv ? '' : ' data-confirm="' . e(t('cert.confirm_revoke', ['name' => $p['name']])) . '"' ?>>
              <?= csrf_field() ?>
              <button class="btn btn-sm btn-ghost people-remove" name="action" value="<?= $rv ? 'restore_cert' : 'revoke_cert' ?>:<?= (int) $p['id'] ?>"><?= e(t($rv ? 'cert.restore' : 'cert.revoke')) ?><span class="visually-hidden">: <?= e($p['name']) ?></span></button>
            </form>
          <?php endif; ?>
          <?php if ($manage): ?>
            <form method="post" data-confirm="<?= e(t('participants.confirm_remove', ['name' => $p['name']])) ?>">
              <?= csrf_field() ?>
              <button class="btn btn-sm btn-ghost people-remove" name="action" value="remove:<?= (int) $p['id'] ?>"><?= e(t('participants.remove')) ?><span class="visually-hidden">: <?= e($p['name']) ?></span></button>
            </form>
          <?php endif; ?>
        </span>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
<?php });
