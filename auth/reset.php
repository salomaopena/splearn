<?php
require __DIR__ . '/../includes/layout.php';

$token  = (string) ($_POST['token'] ?? $_GET['token'] ?? '');
$userId = reset_token_user($token);
$errors = [];

// The link must not leak through the Referer header to other sites.
header('Referrer-Policy: no-referrer');

if ($userId && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = (string) ($_POST['password'] ?? '');
    $confirm  = (string) ($_POST['password_confirm'] ?? '');
    $stmt     = db()->prepare('SELECT email FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $email    = (string) $stmt->fetchColumn();

    if (!csrf_valid($_POST['csrf'] ?? null)) {
        $errors['form'] = 'auth.err_csrf';
    } elseif ($problem = password_problem($password, $email)) {
        $errors['password'] = 'auth.err_password_' . $problem;
    } elseif (!hash_equals($password, $confirm)) {
        $errors['password_confirm'] = 'auth.err_password_match';
    }
    if (!$errors && reset_password($token, $password)) {
        logout_user();
        flash('success', t('auth.reset_done'));
        redirect(url('auth/login.php'));
    }
}

render_auth_page(['title' => 'auth.reset_title'], function () use ($token, $userId, $errors) {
    if (!$userId): ?>
      <div class="flash flash--warning" role="alert"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><span><?= e(t('auth.reset_invalid')) ?></span></div>
      <a class="btn btn-grad auth__submit" href="<?= e(url('auth/forgot.php')) ?>"><?= e(t('auth.forgot_btn')) ?></a>
    <?php return; endif; ?>

  <?php if (isset($errors['form'])): ?>
    <div class="flash flash--danger" role="alert"><i class="bi bi-x-octagon" aria-hidden="true"></i><span><?= e(t($errors['form'])) ?></span></div>
  <?php endif; ?>
  <form method="post" class="auth__form" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <?= form_field('password', t('auth.password'), 'password', '', $errors['password'] ?? null, ['autocomplete' => 'new-password', 'required' => true, 'minlength' => PASSWORD_MIN, 'autofocus' => true, 'data-hint' => t('auth.password_hint')]) ?>
    <?= form_field('password_confirm', t('auth.password_confirm'), 'password', '', $errors['password_confirm'] ?? null, ['autocomplete' => 'new-password', 'required' => true]) ?>
    <button class="btn btn-grad auth__submit" type="submit"><?= e(t('auth.reset_btn')) ?></button>
  </form>
<?php });
