<?php
/** Sign out. POST with the CSRF token only, so another site cannot sign the user out with a link. */
require __DIR__ . '/../includes/layout.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valid($_POST['csrf'] ?? null)) {
    redirect(url('pages/overview.php'));
}
logout_user();
flash('success', t('auth.logged_out'));
redirect(url('auth/login.php'));
