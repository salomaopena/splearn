<?php
require __DIR__ . '/../includes/layout.php';

if (!config('app')['allow_registration']) {
    http_response_code(404);
    exit;
}
if (current_user()) {
    redirect(url('pages/overview.php'));
}

$name   = '';
$email  = '';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name     = trim((string) ($_POST['name'] ?? ''));
    $email    = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $confirm  = (string) ($_POST['password_confirm'] ?? '');

    if (!csrf_valid($_POST['csrf'] ?? null)) {
        $errors['form'] = 'auth.err_csrf';
    } else {
        $errors = registration_errors($name, $email, $password, $confirm);
    }
    if (!$errors && register_throttled()) {
        $errors['form'] = 'auth.err_register_limit';
    }
    if (!$errors) {
        login_user(create_user($name, $email, $password));   // new accounts are students
        flash('success', t('auth.registered'));
        redirect(url('pages/overview.php'));
    }
    http_response_code(422);
}

render_auth_page(['title' => 'auth.register_title'], function () use ($name, $email, $errors) { ?>
  <p class="auth__lead"><?= e(t('auth.register_lead')) ?></p>

  <?php if (isset($errors['form'])): ?>
    <div class="flash flash--danger" role="alert"><i class="bi bi-x-octagon" aria-hidden="true"></i><span><?= e(t($errors['form'])) ?></span></div>
  <?php endif; ?>

  <form method="post" class="auth__form" novalidate>
    <?= csrf_field() ?>
    <?= form_field('name', t('auth.name'), 'text', $name, $errors['name'] ?? null, ['autocomplete' => 'name', 'required' => true, 'maxlength' => 120, 'autofocus' => true]) ?>
    <?= form_field('email', t('auth.email'), 'email', $email, $errors['email'] ?? null, ['autocomplete' => 'email', 'required' => true, 'inputmode' => 'email', 'maxlength' => 190]) ?>
    <?= form_field('password', t('auth.password'), 'password', '', $errors['password'] ?? null, ['autocomplete' => 'new-password', 'required' => true, 'minlength' => PASSWORD_MIN, 'data-hint' => t('auth.password_hint')]) ?>
    <?= form_field('password_confirm', t('auth.password_confirm'), 'password', '', $errors['password_confirm'] ?? null, ['autocomplete' => 'new-password', 'required' => true]) ?>
    <button class="btn btn-grad auth__submit" type="submit"><?= e(t('auth.register_btn')) ?></button>
  </form>

  <p class="auth__switch"><?= e(t('auth.have_account')) ?> <a href="<?= e(url('auth/login.php')) ?>"><?= e(t('auth.login_link')) ?></a></p>
<?php });
