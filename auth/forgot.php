<?php
require __DIR__ . '/../includes/layout.php';

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string) ($_POST['email'] ?? ''));
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        $error = 'auth.err_csrf';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'auth.err_email';
    } else {
        // Same answer whether or not the account exists, so the form cannot be used to find out who is registered.
        // The login throttle also limits how many links one address or IP can ask for.
        if (!login_throttle(strtolower($email))) {
            send_password_reset($email);
            db()->prepare('INSERT INTO login_attempts (email, ip, success) VALUES (?, ?, 0)')->execute([strtolower($email), client_ip()]);
        }
        flash('success', t('auth.forgot_sent', ['n' => config('app')['reset_minutes']]));
        redirect(url('auth/forgot.php'));
    }
}

render_auth_page(['title' => 'auth.forgot_title'], function () use ($error) { ?>
  <p class="auth__lead"><?= e(t('auth.forgot_lead')) ?></p>
  <form method="post" class="auth__form" novalidate>
    <?= csrf_field() ?>
    <?= form_field('email', t('auth.email'), 'email', (string) ($_POST['email'] ?? ''), $error, ['autocomplete' => 'email', 'required' => true, 'inputmode' => 'email', 'autofocus' => true]) ?>
    <button class="btn btn-grad auth__submit" type="submit"><?= e(t('auth.forgot_btn')) ?></button>
  </form>
  <p class="auth__switch"><a href="<?= e(url('auth/login.php')) ?>"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i><?= e(t('auth.back_login')) ?></a></p>
<?php });
