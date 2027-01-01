<?php
/**
 * Public certificate page: certificate.php?c=XXXX-XXXX-XXXX
 * Anyone with the code can see and check the certificate, without signing in (a school, an employer).
 * Without a code it shows a form to type one. Printing it (or "Save as PDF") gives an A4 landscape page.
 */
require __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/course.php';
require_once __DIR__ . '/includes/qr.php';

$app   = config('app');
$input = trim((string) ($_GET['c'] ?? ''));
$cert  = $input !== '' ? certificate_by_code($input) : null;
if ($input !== '' && !$cert) {
    http_response_code(404);
}
header('X-Robots-Tag: noindex');                      // certificates are personal: not for search engines

$theme   = theme_active();
$scheme  = $theme['default_scheme'] ?? 'dark';
$valid   = $cert && !$cert['revoked_at'];
$issued  = $cert ? fmt_date(new DateTimeImmutable($cert['issued_at'])) : '';
$title   = $cert ? t('cert.page_title', ['name' => $cert['student_name']]) : t('cert.verify_title');
$owner   = $cert && (current_user()['id'] ?? null) === (int) $cert['user_id'];
$hours   = $cert ? fmt_number((float) $cert['hours']) : '';
?>
<!DOCTYPE html>
<html lang="<?= e(current_lang()) ?>" data-bs-theme="<?= e($scheme) ?>"<?= $theme ? ' data-site-theme="' . e($theme['id']) . '"' : '' ?>>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="robots" content="noindex">
  <title><?= e($title) ?> · <?= e($app['name']) ?></title>
  <link rel="icon" href="<?= e(isset($theme['favicon']) ? theme_asset($theme, $theme['favicon']) : url('assets/img/favicon.svg')) ?>">
  <script>
    (function () {
      var t = localStorage.getItem('theme') || (matchMedia('(prefers-color-scheme: light)').matches ? 'light' : '<?= e($scheme) ?>');
      document.documentElement.setAttribute('data-bs-theme', t);
    })();
  </script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= e(asset_url('assets/css/app.css')) ?>" rel="stylesheet">
<?php if ($theme): ?>
<?php foreach ((array) ($theme['fonts'] ?? []) as $href): ?>
  <link href="<?= e($href) ?>" rel="stylesheet">
<?php endforeach; ?>
<?php foreach ((array) ($theme['styles'] ?? []) as $css): ?>
  <link href="<?= e(theme_asset($theme, $css)) ?>?v=<?= e($theme['version']) ?>" rel="stylesheet">
<?php endforeach; ?>
<?php endif; ?>
  <link href="<?= e(asset_url('assets/css/certificate.css')) ?>" rel="stylesheet">
</head>
<body class="cert-page">
  <header class="cert-bar">
    <a class="brand" href="<?= e(url('index.php')) ?>" aria-label="<?= e($app['name']) ?>"><?= brand_html() ?></a>
    <div class="cert-bar__actions">
      <?php if ($valid): ?>
        <button class="btn btn-grad" type="button" data-print><i class="bi bi-printer me-1" aria-hidden="true"></i><?= e(t('cert.print')) ?></button>
        <?php if ($owner && badge_private_key()): ?>
        <a class="btn btn-ghost" href="<?= e(url('badge.php?c=' . certificate_code_format($cert['code']) . '&format=jwt')) ?>" download title="<?= e(t('badge.download_hint')) ?>"><i class="bi bi-patch-check me-1" aria-hidden="true"></i><?= e(t('badge.download')) ?></a>
        <?php endif; ?>
      <?php endif; ?>
      <?php if (current_user()): ?>
        <a class="btn btn-ghost" href="<?= e(url('pages/certificates.php')) ?>"><i class="bi bi-award me-1" aria-hidden="true"></i><?= e(t('cert.mine')) ?></a>
      <?php endif; ?>
    </div>
  </header>

  <main class="cert-main" id="main">
    <?php if ($cert): ?>
      <div class="flash flash--<?= $valid ? 'success' : 'danger' ?> cert-status" role="status">
        <i class="bi <?= $valid ? 'bi-patch-check' : 'bi-x-octagon' ?>" aria-hidden="true"></i>
        <span>
          <?= e(t($valid ? 'cert.valid' : 'cert.revoked', ['date' => $valid ? $issued : fmt_date(new DateTimeImmutable($cert['revoked_at']))])) ?>
          <?php if ($owner && $valid): ?><br><small><?= e(t('cert.share_hint')) ?></small><?php endif; ?>
          <?php if ($valid): ?><br><small><a href="<?= e(url('badge.php?c=' . certificate_code_format($cert['code']))) ?>" rel="alternate" type="application/ld+json"><?= e(t('badge.json_link')) ?></a></small><?php endif; ?>
        </span>
      </div>

      <article class="cert<?= $valid ? '' : ' cert--revoked' ?>" aria-label="<?= e(t('cert.kicker')) ?>">
        <div class="cert__frame">
          <div class="cert__top">
            <span class="cert__brand"><?= brand_html() ?></span>
            <span class="cert__institution"><?= e($app['name']) ?></span>
          </div>
          <p class="cert__kicker"><?= e(t('cert.kicker')) ?></p>
          <p class="cert__line"><?= e(t('cert.certifies')) ?></p>
          <h1 class="cert__name"><?= e($cert['student_name']) ?></h1>
          <p class="cert__line"><?= e(t('cert.completed')) ?></p>
          <h2 class="cert__course"><?= e(certificate_title($cert)) ?></h2>
          <p class="cert__details">
            <?= e(t('cert.details', ['hours' => $hours, 'lessons' => (int) $cert['lessons'], 'date' => $issued])) ?>
          </p>
          <div class="cert__foot">
            <div class="cert__sign">
              <?php if ($cert['instructor']): ?>
                <span class="cert__sign-name"><?= e($cert['instructor']) ?></span>
                <span class="cert__sign-role"><?= e(t('course.teacher')) ?></span>
              <?php endif; ?>
            </div>
            <div class="cert__check">
              <div class="cert__verify">
                <span class="cert__code-label"><?= e(t('cert.code')) ?></span>
                <span class="cert__code"><?= e(certificate_code_format($cert['code'])) ?></span>
                <span class="cert__url"><?= e(t('cert.verify_at')) ?> <?= e(certificate_absolute_url($cert)) ?></span>
              </div>
              <?= qr_svg(certificate_absolute_url($cert), t('cert.qr_label'), 'cert__qr') ?>
            </div>
          </div>
          <?php if (!$valid): ?><div class="cert__stamp" aria-hidden="true"><?= e(t('cert.stamp_revoked')) ?></div><?php endif; ?>
        </div>
      </article>

      <dl class="cert-summary">
        <dt><?= e(t('cert.s_name')) ?></dt><dd><?= e($cert['student_name']) ?></dd>
        <dt><?= e(t('cert.s_course')) ?></dt><dd><?= e(certificate_title($cert)) ?></dd>
        <dt><?= e(t('course.workload')) ?></dt><dd><?= e(t('course.hours', ['n' => $hours])) ?> · <?= e(t('course.lessons_n', ['n' => (int) $cert['lessons']])) ?></dd>
        <dt><?= e(t('cert.s_date')) ?></dt><dd><?= e($issued) ?></dd>
        <dt><?= e(t('cert.code')) ?></dt><dd><code><?= e(certificate_code_format($cert['code'])) ?></code></dd>
      </dl>
    <?php else: ?>
      <section class="panel cert-verify">
        <span class="empty__icon"><i class="bi bi-patch-question" aria-hidden="true"></i></span>
        <h1><?= e(t('cert.verify_title')) ?></h1>
        <?php if ($input !== ''): ?>
          <div class="flash flash--danger" role="alert"><i class="bi bi-x-octagon" aria-hidden="true"></i><span><?= e(t('cert.not_found')) ?></span></div>
        <?php endif; ?>
        <p class="text-body-secondary"><?= e(t('cert.verify_intro')) ?></p>
        <form method="get" class="cert-verify__form">
          <label class="visually-hidden" for="c"><?= e(t('cert.code')) ?></label>
          <input class="form-control" id="c" name="c" value="<?= e($input) ?>" placeholder="XXXX-XXXX-XXXX" autocomplete="off" spellcheck="false" maxlength="20" required>
          <button class="btn btn-grad" type="submit"><i class="bi bi-search me-1" aria-hidden="true"></i><?= e(t('cert.verify')) ?></button>
        </form>
      </section>
    <?php endif; ?>
  </main>
  <script>
    document.querySelectorAll('[data-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });
  </script>
</body>
</html>
