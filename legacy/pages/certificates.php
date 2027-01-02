<?php
/**
 * My certificates: the certificates of the signed-in user, and a form to check any code.
 * POST action=issue, course=<slug>: issues the certificate of a completed course (button on the course page).
 */
require __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/course.php';

$user = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $course = course_find($_POST['course'] ?? null);
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        flash('danger', t('auth.err_csrf'));
    } elseif (!$course || ($_POST['action'] ?? '') !== 'issue' || !db()) {
        flash('danger', t('admin.invalid'));
    } else {
        [$cert, $error] = certificate_issue($course);
        if ($cert) {
            flash('success', t('cert.issued'));
            redirect(certificate_url($cert));
        }
        flash('danger', t($error));
        redirect(url('pages/overview.php?course=' . urlencode($course['slug'])));
    }
    redirect(url('pages/certificates.php'));
}

$certs = my_certificates();

render_page([
    'title' => 'cert.mine',
], function () use ($certs) { ?>
  <p class="text-body-secondary"><?= e(t('cert.mine_intro')) ?></p>

  <?php if (!$certs): ?>
    <div class="panel empty mb-3">
      <span class="empty__icon"><i class="bi bi-award" aria-hidden="true"></i></span>
      <h2><?= e(t('cert.none_title')) ?></h2>
      <p><?= e(t('cert.none_text')) ?></p>
    </div>
  <?php else: ?>
    <ul class="cert-list">
      <?php foreach ($certs as $c): $revoked = (bool) $c['revoked_at']; ?>
        <li class="panel cert-card<?= $revoked ? ' is-revoked' : '' ?>">
          <span class="cert-card__icon" aria-hidden="true"><i class="bi <?= $revoked ? 'bi-x-octagon' : 'bi-award' ?>"></i></span>
          <div class="cert-card__body">
            <h2 class="cert-card__title"><?= e(certificate_title($c)) ?></h2>
            <p class="cert-card__meta">
              <span><?= e(t('cert.issued_on', ['date' => fmt_date(new DateTimeImmutable($c['issued_at']))])) ?></span>
              <span><?= e(t('course.hours', ['n' => fmt_number((float) $c['hours'])])) ?></span>
              <code><?= e(certificate_code_format($c['code'])) ?></code>
              <?php if ($revoked): ?><span class="tag tag--warn"><?= e(t('cert.revoked_tag')) ?></span><?php endif; ?>
            </p>
          </div>
          <a class="btn btn-sm <?= $revoked ? 'btn-ghost' : 'btn-grad' ?>" href="<?= e(certificate_url($c)) ?>">
            <i class="bi bi-eye me-1" aria-hidden="true"></i><?= e(t('cert.open')) ?><span class="visually-hidden">: <?= e(certificate_title($c)) ?></span>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>

  <section class="panel panel__body cert-check">
    <h2 class="panel__title"><i class="bi bi-patch-question" aria-hidden="true"></i> <?= e(t('cert.verify_title')) ?></h2>
    <p class="text-body-secondary"><?= e(t('cert.verify_intro')) ?></p>
    <form method="get" action="<?= e(url('certificate.php')) ?>" class="cert-check__form">
      <label class="visually-hidden" for="cert-code"><?= e(t('cert.code')) ?></label>
      <input class="form-control" id="cert-code" name="c" placeholder="XXXX-XXXX-XXXX" autocomplete="off" spellcheck="false" maxlength="20" required>
      <button class="btn btn-ghost" type="submit"><?= e(t('cert.verify')) ?></button>
    </form>
  </section>
<?php });
