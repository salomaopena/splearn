<?php
/**
 * Profile of the signed-in user: name, e-mail, language, notification e-mails, password,
 * and "download my data" (JSON with everything the platform keeps about the user).
 *   POST action=details | notify | password | photo | photo_delete
 *   ?export=json
 */
require __DIR__ . '/../includes/layout.php';

$user   = require_login();
$langs  = config('app')['languages'];
$errors = [];
$stmt   = db()->prepare('SELECT name, email, lang, notify_email, password_hash, created_at, last_login_at FROM users WHERE id = ?');
$stmt->execute([$user['id']]);
$me = $stmt->fetch();

/* ---------- Download my data ---------- */
if (($_GET['export'] ?? '') === 'json') {
    $rows = function (string $sql) use ($user): array {
        try {
            $s = db()->prepare($sql);
            $s->execute([$user['id']]);
            return $s->fetchAll();
        } catch (PDOException) {
            return [];
        }
    };
    $data = [
        'exported_at'   => date('c'),
        'platform'      => config('app')['name'],
        'account'       => ['name' => $me['name'], 'email' => $me['email'], 'role' => $user['role'], 'language' => $me['lang'],
                            'notification_emails' => (bool) $me['notify_email'], 'created_at' => $me['created_at'], 'last_login_at' => $me['last_login_at'],
                            'profile_photo' => avatar_url((int) $user['id']) ? absolute_url(avatar_url((int) $user['id'])) : null],
        'enrollments'   => $rows('SELECT course_slug, status, created_at, approved_at FROM enrollments WHERE user_id = ?'),
        'progress'      => $rows('SELECT course_slug, lesson_id, position_seconds, duration_seconds, watched_seconds, completed_at, first_seen_at, updated_at FROM lesson_progress WHERE user_id = ?'),
        'notes'         => $rows('SELECT * FROM lesson_notes WHERE user_id = ?'),
        'quiz_attempts' => array_map(fn($r) => ['answers' => json_decode($r['answers'], true), 'correct' => json_decode($r['correct'], true)] + $r,
                            $rows('SELECT course_slug, quiz_id, answers, correct, score, passed, created_at FROM quiz_attempts WHERE user_id = ?')),
        'certificates'  => $rows('SELECT code, course_slug, student_name, hours, issued_at, revoked_at FROM certificates WHERE user_id = ?'),
        'activity'      => $rows('SELECT course_slug, day, seconds, completed FROM activity_daily WHERE user_id = ?'),
        'notifications' => $rows('SELECT type, params, link, read_at, created_at FROM notifications WHERE user_id = ?'),
    ];
    foreach ($data['notes'] as &$n) {
        unset($n['user_id']);
    }
    unset($n);
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="my-data-' . date('Y-m-d') . '.json"');
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* ---------- Forms ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        flash('danger', t('auth.err_csrf'));
        redirect(url('pages/profile.php'));
    }

    if ($action === 'details') {
        $name  = trim((string) ($_POST['name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $lang  = (string) ($_POST['lang'] ?? '');
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            $errors['name'] = 'auth.err_name';
        }
        if ($email !== $me['email']) {
            $taken = db()->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ?');
            $taken->execute([$email, $user['id']]);
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
                $errors['email'] = 'auth.err_email';
            } elseif ($taken->fetchColumn()) {
                $errors['email'] = 'profile.err_email_taken';
            } elseif (!$me['password_hash'] || !password_verify((string) ($_POST['current'] ?? ''), $me['password_hash'])) {
                $errors['current_d'] = 'profile.err_current';
            }
        }
        if (!isset($langs[$lang])) {
            $lang = current_lang();
        }
        if (!$errors) {
            db()->prepare('UPDATE users SET name = ?, email = ?, lang = ? WHERE id = ?')->execute([$name, $email, $lang, $user['id']]);
            setcookie('lang', $lang, ['expires' => time() + 60 * 60 * 24 * 365, 'path' => base_url(), 'samesite' => 'Lax']);
            flash('success', t_lang($lang, 'profile.saved'));
            redirect(url('pages/profile.php'));
        }
    } elseif ($action === 'photo') {
        $problem = avatar_save((int) $user['id'], $_FILES['photo'] ?? []);
        flash($problem ? 'danger' : 'success', t($problem ?? 'avatar.saved'));
        redirect(url('pages/profile.php'));
    } elseif ($action === 'photo_delete') {
        avatar_delete((int) $user['id']);
        flash('success', t('avatar.deleted'));
        redirect(url('pages/profile.php'));
    } elseif ($action === 'notify') {
        db()->prepare('UPDATE users SET notify_email = ? WHERE id = ?')->execute([isset($_POST['notify_email']) ? 1 : 0, $user['id']]);
        flash('success', t('profile.saved'));
        redirect(url('pages/profile.php#notify'));
    } elseif ($action === 'password') {
        $new = (string) ($_POST['password'] ?? '');
        if (!$me['password_hash'] || !password_verify((string) ($_POST['current'] ?? ''), $me['password_hash'])) {
            $errors['current'] = 'profile.err_current';
        } elseif ($problem = password_problem($new, $me['email'])) {
            $errors['password'] = 'auth.err_password_' . $problem;
        } elseif (!hash_equals($new, (string) ($_POST['password_confirm'] ?? ''))) {
            $errors['password_confirm'] = 'auth.err_password_match';
        }
        if (!$errors) {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$hash, $user['id']]);
            password_changed($hash);                  // signs out the other devices
            flash('success', t('profile.password_changed'));
            redirect(url('pages/profile.php'));
        }
    }
    // Keep what was typed (never passwords).
    $me['name']  = $_POST['name'] ?? $me['name'];
    $me['email'] = $_POST['email'] ?? $me['email'];
}

$fieldError = fn(string $f) => isset($errors[$f]) ? '<div class="invalid-feedback d-block" id="err-' . e($f) . '">' . e(t($errors[$f])) . '</div>' : '';
$invalid    = fn(string $f) => isset($errors[$f]) ? ' is-invalid" aria-invalid="true" aria-describedby="err-' . e($f) : '';

render_page([
    'title' => 'user.profile',
], function () use ($me, $user, $langs, $fieldError, $invalid) { ?>
  <div class="profile">
    <section class="panel panel__body profile__card" aria-labelledby="p-details">
      <div class="profile__who">
        <?= user_avatar((int) $user['id'], $me['name'], 'avatar--lg') ?>
        <div>
          <h2 class="panel__title" id="p-details"><?= e($me['name']) ?></h2>
          <span class="role-badge role-badge--<?= e($user['role']) ?>"><?= e(t('role.' . $user['role'])) ?></span>
          <small class="d-block text-body-secondary"><?= e(t('profile.since', ['date' => fmt_date(new DateTimeImmutable($me['created_at']))])) ?></small>
        </div>
      </div>
      <form method="post" enctype="multipart/form-data" class="profile__photo" id="photoForm">
        <?= csrf_field() ?>
        <label class="btn btn-sm btn-ghost" for="p-photo"><i class="bi bi-camera me-1" aria-hidden="true"></i><?= e(t(avatar_url((int) $user['id']) ? 'avatar.change' : 'avatar.add')) ?></label>
        <input class="visually-hidden" type="file" id="p-photo" name="photo" accept="image/jpeg,image/png,image/webp">
        <button class="btn btn-sm btn-grad" name="action" value="photo" id="p-photo-send"><?= e(t('avatar.upload')) ?></button>
        <?php if (avatar_url((int) $user['id'])): ?>
          <button class="btn btn-sm btn-ghost" name="action" value="photo_delete" data-confirm="<?= e(t('avatar.confirm_delete')) ?>"><i class="bi bi-trash3 me-1" aria-hidden="true"></i><?= e(t('avatar.delete')) ?></button>
        <?php endif; ?>
        <small class="text-body-secondary"><?= e(t('avatar.hint')) ?></small>
      </form>
      <form method="post" class="profile__form" novalidate>
        <?= csrf_field() ?>
        <div>
          <label class="form-label" for="p-name"><?= e(t('auth.name')) ?></label>
          <input class="form-control<?= $invalid('name') ?>" id="p-name" name="name" value="<?= e($me['name']) ?>" required maxlength="120" autocomplete="name">
          <?= $fieldError('name') ?>
        </div>
        <div>
          <label class="form-label" for="p-email"><?= e(t('auth.email')) ?></label>
          <input class="form-control<?= $invalid('email') ?>" id="p-email" name="email" type="email" value="<?= e($me['email']) ?>" required autocomplete="email" data-original="<?= e($me['email']) ?>">
          <?= $fieldError('email') ?>
        </div>
        <div class="profile__current" data-email-current>
          <label class="form-label" for="p-current-d"><?= e(t('profile.current_for_email')) ?></label>
          <input class="form-control<?= $invalid('current_d') ?>" id="p-current-d" name="current" type="password" autocomplete="current-password">
          <?= $fieldError('current_d') ?>
        </div>
        <div>
          <label class="form-label" for="p-lang"><?= e(t('profile.lang')) ?></label>
          <select class="form-select" id="p-lang" name="lang">
            <?php foreach ($langs as $code => $label): ?>
              <option value="<?= e($code) ?>"<?= ($me['lang'] ?? current_lang()) === $code ? ' selected' : '' ?>><?= e(t('profile.lang_' . $code)) ?></option>
            <?php endforeach; ?>
          </select>
          <small class="text-body-secondary"><?= e(t('profile.lang_hint')) ?></small>
        </div>
        <button class="btn btn-grad" name="action" value="details"><i class="bi bi-check2 me-1" aria-hidden="true"></i><?= e(t('profile.save')) ?></button>
      </form>
    </section>

    <section class="panel panel__body profile__card" id="notify" aria-labelledby="p-notify">
      <h2 class="panel__title" id="p-notify"><i class="bi bi-bell" aria-hidden="true"></i> <?= e(t('notif.title')) ?></h2>
      <form method="post" class="profile__form">
        <?= csrf_field() ?>
        <label class="profile__switch form-switch" for="p-notify-email">
          <input class="form-check-input" type="checkbox" role="switch" id="p-notify-email" name="notify_email" value="1"<?= (int) $me['notify_email'] ? ' checked' : '' ?>>
          <span><strong><?= e(t('profile.notify_email')) ?></strong><small><?= e(t('profile.notify_email_hint')) ?></small></span>
        </label>
        <button class="btn btn-ghost" name="action" value="notify"><?= e(t('profile.save')) ?></button>
      </form>
    </section>

    <section class="panel panel__body profile__card" aria-labelledby="p-device">
      <h2 class="panel__title" id="p-device"><i class="bi bi-phone" aria-hidden="true"></i> <?= e(t('offline.title')) ?></h2>
      <p class="text-body-secondary"><?= e(t('offline.profile_text')) ?></p>
      <a class="btn btn-ghost" href="<?= e(url('pages/offline.php')) ?>"><i class="bi bi-cloud-download me-1" aria-hidden="true"></i><?= e(t('offline.open')) ?></a>
    </section>

    <section class="panel panel__body profile__card" aria-labelledby="p-pass">
      <h2 class="panel__title" id="p-pass"><i class="bi bi-key" aria-hidden="true"></i> <?= e(t('profile.password_title')) ?></h2>
      <form method="post" class="profile__form" novalidate>
        <?= csrf_field() ?>
        <div>
          <label class="form-label" for="p-current"><?= e(t('profile.current')) ?></label>
          <input class="form-control<?= $invalid('current') ?>" id="p-current" name="current" type="password" required autocomplete="current-password">
          <?= $fieldError('current') ?>
        </div>
        <div>
          <label class="form-label" for="p-new"><?= e(t('profile.new_password')) ?></label>
          <input class="form-control<?= $invalid('password') ?>" id="p-new" name="password" type="password" required minlength="<?= PASSWORD_MIN ?>" autocomplete="new-password">
          <?= $fieldError('password') ?>
          <small class="text-body-secondary"><?= e(t('auth.password_hint')) ?></small>
        </div>
        <div>
          <label class="form-label" for="p-confirm"><?= e(t('auth.password_confirm')) ?></label>
          <input class="form-control<?= $invalid('password_confirm') ?>" id="p-confirm" name="password_confirm" type="password" required autocomplete="new-password">
          <?= $fieldError('password_confirm') ?>
        </div>
        <button class="btn btn-ghost" name="action" value="password"><i class="bi bi-key me-1" aria-hidden="true"></i><?= e(t('profile.change_password')) ?></button>
      </form>
    </section>

    <section class="panel panel__body profile__card" aria-labelledby="p-data">
      <h2 class="panel__title" id="p-data"><i class="bi bi-download" aria-hidden="true"></i> <?= e(t('profile.data_title')) ?></h2>
      <p class="text-body-secondary"><?= e(t('profile.data_text')) ?></p>
      <a class="btn btn-ghost" href="<?= e(url('pages/profile.php?export=json')) ?>"><i class="bi bi-filetype-json me-1" aria-hidden="true"></i><?= e(t('profile.data_download')) ?></a>
    </section>
  </div>
  <script>
    // Photo: sent as soon as it is chosen (the button stays for browsers without JavaScript).
    (() => {
      const input = document.getElementById('p-photo'), send = document.getElementById('p-photo-send');
      send.hidden = true;
      input.addEventListener('change', () => { if (input.files.length) send.click(); });
    })();
    // The current password is asked only when the e-mail changes.
    (() => {
      const email = document.getElementById('p-email'), box = document.querySelector('[data-email-current]');
      const sync = () => { box.hidden = email.value.trim().toLowerCase() === email.dataset.original && !box.querySelector('.is-invalid'); };
      email.addEventListener('input', sync); sync();
    })();
  </script>
<?php });
