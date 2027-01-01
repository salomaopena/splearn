<?php
/**
 * Flash messages set with flash() on the previous request.
 * @var array $flashes  [['type' => 'success|info|warning|danger', 'message' => '...'], ...]
 */
$icons = ['success' => 'bi-check-circle', 'info' => 'bi-info-circle', 'warning' => 'bi-exclamation-triangle', 'danger' => 'bi-x-octagon'];
foreach ($flashes as $f): ?>
  <div class="flash flash--<?= e($f['type']) ?>" role="<?= $f['type'] === 'danger' ? 'alert' : 'status' ?>">
    <i class="bi <?= e($icons[$f['type']] ?? 'bi-info-circle') ?>" aria-hidden="true"></i>
    <span><?= e($f['message']) ?></span>
  </div>
<?php endforeach;
