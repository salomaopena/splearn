<?php
require __DIR__ . '/../includes/layout.php';

if (current_user()) {
    redirect(safe_next($_GET['next'] ?? null));
}

$email = '';
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string) ($_POST['email'] ?? ''));
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        $error = t('auth.err_csrf');
    } else {
        $result = attempt_login($email, (string) ($_POST['password'] ?? ''));
        if (is_array($result)) {
            redirect(safe_next($_POST['next'] ?? null));
        }
        $error = match ($result) {
            'throttled' => t('auth.err_throttled', ['n' => LOGIN_WINDOW_MIN]),
            'disabled'  => t('auth.err_disabled'),
            default     => t('auth.err_credentials'),
        };
    }
    if ($result ?? null) {
        http_response_code($result === 'throttled' ? 429 : 401);
    }
}

render_auth_page(['title' => 'auth.login_title'], function () use ($email, $error) { ?>
  <p class="auth__lead"><?= e(t('auth.login_lead')) ?></p>

  <?php if ($error): ?>
    <div class="flash flash--danger" role="alert"><i class="bi bi-x-octagon" aria-hidden="true"></i><span><?= e($error) ?></span></div>
  <?php endif; ?>

  <form method="post" class="auth__form" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="next" value="<?= e($_POST['next'] ?? $_GET['next'] ?? '') ?>">
    <?= form_field('email', t('auth.email'), 'email', $email, null, ['autocomplete' => 'username', 'required' => true, 'autofocus' => true, 'inputmode' => 'email']) ?>
    <?= form_field('password', t('auth.password'), 'password', '', null, ['autocomplete' => 'current-password', 'required' => true]) ?>
    <div class="auth__row">
      <a href="<?= e(url('auth/forgot.php')) ?>"><?= e(t('auth.forgot_link')) ?></a>
    </div>
    <button class="btn btn-grad auth__submit" type="submit"><?= e(t('auth.login_btn')) ?></button>
  </form>

  <?php // Other ways to sign in (e.g. the SSO plugin: "Sign in with Google"). ?>
  <?php hook_emit('auth.login.providers', ['next' => safe_next($_POST['next'] ?? $_GET['next'] ?? null)]); ?>

  <?php if (config('app')['allow_registration']): ?>
    <p class="auth__switch"><?= e(t('auth.no_account')) ?> <a href="<?= e(url('auth/register.php')) ?>"><?= e(t('auth.register_link')) ?></a></p>
  <?php endif; ?>
<?php });
