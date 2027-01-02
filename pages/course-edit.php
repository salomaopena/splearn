<?php
/**
 * Course editor (permission "course.edit": teachers and admins).
 * Edits courses/<slug>/course.json through a form; works without JavaScript.
 *
 *   pages/course-edit.php?course=<slug>   edit a course (default: the current course)
 *   pages/course-edit.php?new=1           create a course (draft)
 *
 * Buttons such as "add lesson" or "move up" change the form only; nothing is written until "Save".
 * The file is validated before it is written, and the previous version is kept in storage/course-history/.
 */
require __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/course_editor.php';

require_login();
$langs    = config('app')['languages'];
$isNew    = isset($_GET['new']);
$errors   = [];
$dirty    = false;
$newSlug  = '';
$newTitle = [];

/* ---------- Which course ---------- */
$slug = (string) ($_GET['course'] ?? '');
if (!$isNew && $slug === '') {
    $slug = current_course_slug() ?? (string) array_key_first(courses_all());
}
$file  = courses_dir() . "/$slug/course.json";
$saved = null;
if (!$isNew && preg_match(COURSE_SLUG_RE, $slug) && is_file($file)) {
    $saved = json_decode((string) file_get_contents($file), true);
}
$state = is_array($saved) ? $saved : null;
$rev   = $state ? course_revision($slug) : '';

/* ---------- Form posts ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && can('course.edit')) {
    $action = (string) ($_POST['action'] ?? '');
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        flash('danger', t('auth.err_csrf'));
        redirect(current_url_with([]));
    }

    if ($isNew) {
        $newSlug  = trim((string) ($_POST['slug'] ?? ''));
        $newTitle = (array) ($_POST['title'] ?? []);
        $from     = (string) ($_POST['from'] ?? '');
        $problems = $from !== ''
            ? course_duplicate($from, $newSlug, array_map('strval', $newTitle))
            : course_create($newSlug, array_map('strval', $newTitle));
        if (!$problems) {
            flash('success', t('editor.created', ['slug' => $newSlug]));
            redirect(url('pages/course-edit.php?course=' . urlencode($newSlug)));
        }
        $errors = $problems;
    } elseif ($state) {
        $rev   = (string) ($_POST['rev'] ?? '');
        $state = editor_from_post($_POST, $saved);
        $dirty = true;

        if ($action === 'save') {
            $result = course_save($state, $rev);
            if ($result['ok']) {
                flash('success', t('editor.saved'));
                redirect(url('pages/course-edit.php?course=' . urlencode($slug)));
            }
            $errors = $result['errors'];
        } elseif ($action === 'upload') {
            [$name, $err] = editor_upload($slug, $_FILES['media_file'] ?? []);
            $err ? $errors[] = $err : flash('success', t('editor.uploaded', ['name' => "media/$name"]));
        } elseif ($action === 'upload_cover') {
            [$name, $err] = editor_cover_upload($slug, $_FILES['cover_file'] ?? []);
            if ($err) {
                $errors[] = $err;
            } else {
                $state['cover'] = "media/$name";
                flash('success', t('editor.cover_uploaded'));
            }
        } elseif ($action === 'del_cover') {
            unset($state['cover']);                                    // the file stays in media/ and can be deleted there
        } elseif (str_starts_with($action, 'del_media:')) {
            $name = substr($action, 10);
            if (editor_media_in_use($saved, $name) || editor_media_in_use($state, $name)) {
                $errors[] = 'editor.err_media_used';
            } elseif (editor_media_delete($slug, $name)) {
                flash('success', t('editor.media_deleted', ['name' => "media/$name"]));
            } else {
                $errors[] = 'admin.invalid';
            }
        } else {
            $state = editor_apply_action($state, $action) ?? $state;
        }
    }
}

$media    = $state ? editor_media_list($slug) : [];
$activity = $state ? editor_lesson_activity($slug) : [];
$attempts = $state ? editor_quiz_attempts($slug) : [];
$uses     = $state ? editor_video_uses($state) : [];
$mainLang = is_array($state) && isset($langs[$state['language'] ?? '']) ? $state['language'] : config('app')['default_lang'];
$viewUrl  = $state && !(courses_all()[$slug]['_errors'] ?? ['missing']) ? url('pages/overview.php?course=' . urlencode($slug)) : null;

/* ---------- Small form helpers ---------- */

/** One input per language for a translatable text. */
$textInputs = function (string $name, mixed $value, string $label, bool $area = false, int $rows = 2) use ($langs, $mainLang): void { ?>
    <fieldset class="ed-field ed-i18n">
      <legend class="ed-label"><?= e($label) ?></legend>
      <?php foreach ($langs as $code => $short):
          $id = 'f_' . preg_replace('/\W+/', '_', $name) . "_$code";
          $v  = editor_text_value($value ?? '', $code, $mainLang); ?>
        <div class="ed-i18n__row">
          <label class="ed-i18n__lang" for="<?= e($id) ?>" lang="<?= e($code) ?>"><?= e($short) ?></label>
          <?php if ($area): ?>
            <textarea class="form-control" id="<?= e($id) ?>" name="<?= e($name) ?>[<?= e($code) ?>]" rows="<?= $rows ?>" lang="<?= e($code) ?>"><?= e($v) ?></textarea>
          <?php else: ?>
            <input class="form-control" id="<?= e($id) ?>" name="<?= e($name) ?>[<?= e($code) ?>]" value="<?= e($v) ?>" lang="<?= e($code) ?>">
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </fieldset>
<?php };

/** A plain input. */
$input = function (string $name, ?string $value, string $label, string $type = 'text', array $attrs = []): void {
    $id    = 'f_' . preg_replace('/\W+/', '_', $name);
    $extra = '';
    foreach ($attrs as $k => $v) {
        $extra .= ' ' . e($k) . '="' . e((string) $v) . '"';
    } ?>
    <div class="ed-field">
      <label class="ed-label" for="<?= e($id) ?>"><?= e($label) ?></label>
      <input class="form-control" id="<?= e($id) ?>" name="<?= e($name) ?>" type="<?= e($type) ?>" value="<?= e($value ?? '') ?>"<?= $extra ?>>
    </div>
<?php };

/** Icon button that posts a structural action. */
$actionBtn = function (string $action, string $icon, string $label, string $confirm = '', bool $disabled = false): void { ?>
    <button type="submit" class="btn btn-sm btn-ghost ed-icon-btn" name="action" value="<?= e($action) ?>"
            title="<?= e($label) ?>" aria-label="<?= e($label) ?>"<?= $confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '' ?><?= $disabled ? ' disabled' : '' ?>>
      <i class="bi <?= e($icon) ?>" aria-hidden="true"></i>
    </button>
<?php };

/* ---------- Page ---------- */
render_page([
    'title'      => $isNew ? 'editor.new_title' : 'editor.title',
    'active_tab' => 'settings',
    'permission' => 'course.edit',
    'styles'     => ['assets/css/editor.css'],
    'scripts'    => ['assets/js/video-upload.js', 'assets/js/editor.js'],
    'actions'    => function () use ($isNew, $slug) { ?>
        <?php if (!$isNew): ?>
          <form method="get" class="ed-switch">
            <label class="visually-hidden" for="ed-course"><?= e(t('editor.choose')) ?></label>
            <select class="form-select form-select-sm" id="ed-course" name="course" data-autosubmit>
              <?php foreach (courses_all() as $s => $c): ?>
                <option value="<?= e($s) ?>"<?= $s === $slug ? ' selected' : '' ?>><?= e($c['_errors'] || !isset($c['title']) ? $s : tr($c['title'])) ?><?= ($c['status'] ?? '') === 'draft' ? ' · ' . e(t('catalog.draft')) : '' ?></option>
              <?php endforeach; ?>
            </select>
            <noscript><button class="btn btn-sm btn-ghost" type="submit"><?= e(t('editor.open')) ?></button></noscript>
          </form>
          <a class="btn btn-sm btn-ghost" href="<?= e(url('pages/course-edit.php?new=1')) ?>"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i><?= e(t('editor.new')) ?></a>
          <?php if ($slug !== '' && isset(courses_all()[$slug]) && !courses_all()[$slug]['_errors']): ?>
            <a class="btn btn-sm btn-ghost" href="<?= e(url('pages/course-edit.php?new=1&from=' . urlencode($slug))) ?>"><i class="bi bi-copy me-1" aria-hidden="true"></i><?= e(t('editor.duplicate')) ?></a>
          <?php endif; ?>
        <?php endif; ?>
    <?php },
], function () use ($isNew, $slug, $saved, $state, $rev, $errors, $dirty, $langs, $media, $activity, $uses, $mainLang,
                    $newSlug, $newTitle, $viewUrl, $textInputs, $input, $actionBtn, $attempts) {

    $errorList = function () use ($errors) {
        if (!$errors) return; ?>
        <div class="flash flash--danger ed-errors" role="alert" tabindex="-1" id="ed-errors">
          <i class="bi bi-exclamation-octagon" aria-hidden="true"></i>
          <div>
            <strong><?= e(t('editor.not_saved')) ?></strong>
            <ul><?php foreach ($errors as $err): ?><li><?= e(str_starts_with($err, 'editor.') || str_starts_with($err, 'admin.') ? t($err) : $err) ?></li><?php endforeach; ?></ul>
          </div>
        </div>
    <?php };

    /* ===== New course ===== */
    if ($isNew): ?>
      <?php $errorList(); ?>
      <form method="post" class="panel ed-new" novalidate>
        <?= csrf_field() ?>
        <p class="text-body-secondary"><?= e(t('editor.new_intro')) ?></p>
        <?php $textInputs('title', $newTitle, t('editor.f_title')); ?>
        <?php $input('slug', $newSlug, t('editor.f_slug'), 'text', ['required' => 'required', 'pattern' => '[a-z0-9][a-z0-9\-]{1,59}', 'autocomplete' => 'off', 'spellcheck' => 'false', 'data-slug-from' => 'f_title_' . config('app')['default_lang'], 'aria-describedby' => 'slug-hint']); ?>
        <p class="ed-hint" id="slug-hint"><?= e(t('editor.slug_hint')) ?></p>
        <div class="ed-field">
          <label class="ed-label" for="f_from"><?= e(t('editor.f_from')) ?></label>
          <select class="form-select" id="f_from" name="from" aria-describedby="from-hint">
            <option value=""><?= e(t('editor.from_blank')) ?></option>
            <?php foreach (courses_all() as $s => $c): if ($c['_errors']) continue; ?>
              <option value="<?= e($s) ?>"<?= ($_POST['from'] ?? $_GET['from'] ?? '') === $s ? ' selected' : '' ?>><?= e(tr($c['title'])) ?></option>
            <?php endforeach; ?>
          </select>
          <p class="ed-hint" id="from-hint"><?= e(t('editor.from_hint')) ?></p>
        </div>
        <button class="btn btn-grad" type="submit" name="action" value="create"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i><?= e(t('editor.create')) ?></button>
      </form>
    <?php return; endif;

    /* ===== No course / unreadable file ===== */
    if (!$state): ?>
      <div class="panel empty">
        <span class="empty__icon"><i class="bi bi-file-earmark-x" aria-hidden="true"></i></span>
        <h2><?= e(t($saved === null && $slug !== '' && is_file(courses_dir() . "/$slug/course.json") ? 'editor.unreadable' : 'editor.none')) ?></h2>
        <p><a class="btn btn-grad" href="<?= e(url('pages/course-edit.php?new=1')) ?>"><?= e(t('editor.new')) ?></a></p>
      </div>
    <?php return; endif;

    $videoKeys = array_keys($state['videos'] ?? []);
    $level     = $state['level'] ?? '';
    $videoMax  = (int) (config('app')['video_max_mb'] ?? 0);
    if ($videoMax > 0): ?>
      <script type="application/json" id="videoUploadData"><?= json_encode([
          'url' => url('api/video-upload.php'), 'course' => $slug, 'piece' => video_piece_max(), 'max' => $videoMax * 1048576,
          'i18n' => array_map(fn($k) => t("editor.$k"), ['sending' => 'video_sending', 'waiting' => 'video_waiting', 'done' => 'video_done', 'cancelled' => 'video_cancelled',
              'busy' => 'video_busy', 'type' => 'err_video_type', 'size' => 'err_video_size', 'codec' => 'err_video_codec', 'failed' => 'err_upload']),
      ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
    <?php endif; ?>
    <?php $errorList(); ?>

    <form method="post" enctype="multipart/form-data" class="ed" id="ed-form" data-dirty="<?= $dirty ? '1' : '0' ?>" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="rev" value="<?= e($rev) ?>">
      <!-- Enter in a text field saves (the first submit button of a form is the one Enter presses). -->
      <button type="submit" name="action" value="save" class="visually-hidden" tabindex="-1" aria-hidden="true"><?= e(t('editor.save')) ?></button>

      <?php if ($dirty && !$errors): ?>
        <div class="flash flash--warning" role="status"><i class="bi bi-pencil-square" aria-hidden="true"></i><span><?= e(t('editor.unsaved')) ?></span></div>
      <?php endif; ?>

      <nav class="ed-toc" aria-label="<?= e(t('editor.sections')) ?>">
        <a href="#ed-details"><?= e(t('editor.s_details')) ?></a>
        <a href="#ed-videos"><?= e(t('editor.s_videos')) ?> <span class="counter"><?= count($videoKeys) ?></span></a>
        <a href="#ed-modules"><?= e(t('editor.s_modules')) ?> <span class="counter"><?= count($state['modules'] ?? []) ?></span></a>
        <a href="#ed-media"><?= e(t('editor.s_media')) ?> <span class="counter"><?= count($media) ?></span></a>
      </nav>

      <datalist id="ed-media-files">
        <?php foreach (array_keys($media) as $name): ?><option value="media/<?= e($name) ?>"></option><?php endforeach; ?>
      </datalist>

      <!-- ===== Details ===== -->
      <section class="panel ed-section" id="ed-details" aria-labelledby="ed-details-h">
        <h2 class="panel__title" id="ed-details-h"><i class="bi bi-card-text" aria-hidden="true"></i> <?= e(t('editor.s_details')) ?></h2>
        <p class="ed-hint"><code>courses/<?= e($slug) ?>/course.json</code> · <?= e(t('editor.slug_fixed')) ?></p>
        <div class="ed-grid">
          <div class="ed-col-2"><?php $textInputs('title', $state['title'] ?? '', t('editor.f_title')); ?></div>
          <div class="ed-col-2"><?php $textInputs('lead', $state['lead'] ?? '', t('editor.f_lead'), true); ?></div>
          <?php $input('instructor', $state['instructor'] ?? '', t('editor.f_instructor')); ?>
          <div class="ed-field">
            <label class="ed-label" for="f_status"><?= e(t('editor.f_status')) ?></label>
            <select class="form-select" id="f_status" name="status">
              <option value="draft"<?= ($state['status'] ?? '') !== 'published' ? ' selected' : '' ?>><?= e(t('editor.status_draft')) ?></option>
              <option value="published"<?= ($state['status'] ?? '') === 'published' ? ' selected' : '' ?>><?= e(t('editor.status_published')) ?></option>
            </select>
          </div>
          <div class="ed-field">
            <label class="ed-label" for="f_enrollment"><?= e(t('editor.f_enrollment')) ?></label>
            <select class="form-select" id="f_enrollment" name="enrollment">
              <?php foreach (ENROLLMENT_MODES as $mode): ?>
                <option value="<?= e($mode) ?>"<?= course_enrollment_mode($state) === $mode ? ' selected' : '' ?>><?= e(t('editor.enrollment_' . $mode)) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="ed-field">
            <label class="ed-label" for="f_certificate"><?= e(t('editor.f_certificate')) ?></label>
            <select class="form-select" id="f_certificate" name="certificate">
              <option value="1"<?= course_has_certificate($state) ? ' selected' : '' ?>><?= e(t('editor.certificate_yes')) ?></option>
              <option value="0"<?= course_has_certificate($state) ? '' : ' selected' ?>><?= e(t('editor.certificate_no')) ?></option>
            </select>
          </div>
          <div class="ed-field">
            <label class="ed-label" for="f_certificate_grade"><?= e(t('editor.f_certificate_grade')) ?></label>
            <input class="form-control" id="f_certificate_grade" name="certificate_grade" type="number" min="0" max="100" step="1"
                   value="<?= e(isset($state['certificate_grade']) ? (string) $state['certificate_grade'] : '') ?>" placeholder="0" aria-describedby="cert-grade-hint">
            <small class="ed-hint" id="cert-grade-hint"><?= e(t('editor.certificate_grade_hint')) ?></small>
          </div>
          <div class="ed-field">
            <label class="ed-label" for="f_level"><?= e(t('editor.f_level')) ?></label>
            <select class="form-select" id="f_level" name="level">
              <option value=""><?= e(t('editor.none_option')) ?></option>
              <?php foreach (COURSE_LEVELS as $lv): ?>
                <option value="<?= e($lv) ?>"<?= $lv === $level ? ' selected' : '' ?>><?= e(t('catalog.level_' . $lv)) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <?php $input('language', $state['language'] ?? '', t('editor.f_language'), 'text', ['list' => 'ed-langs', 'placeholder' => 'pt', 'maxlength' => 20]); ?>
          <datalist id="ed-langs"><?php foreach ($langs as $code => $_): ?><option value="<?= e($code) ?>"></option><?php endforeach; ?></datalist>
          <?php $input('license', $state['license'] ?? '', t('editor.f_license'), 'text', ['list' => 'ed-licenses', 'placeholder' => 'CC-BY-SA-4.0']); ?>
          <datalist id="ed-licenses"><option value="CC-BY-SA-4.0"></option><option value="CC-BY-4.0"></option><option value="CC-BY-NC-SA-4.0"></option><option value="CC0-1.0"></option></datalist>
          <?php $input('starts', $state['starts'] ?? '', t('editor.f_starts'), 'date'); ?>
          <?php $input('ends', $state['ends'] ?? '', t('editor.f_ends'), 'date'); ?>
          <?php $input('tags', implode(', ', (array) ($state['tags'] ?? [])), t('editor.f_tags'), 'text', ['placeholder' => 'PHP, MySQL']); ?>
        </div>
        <?php $cover = (string) ($state['cover'] ?? ''); $coverMb = fmt_number(floor(cover_max_bytes() / 104857.6) / 10); ?>
        <div class="ed-cover" id="ed-cover" role="group" aria-labelledby="ed-cover-h">
          <div class="ed-cover__preview">
            <?php if ($cover !== ''): ?><img src="<?= e(course_asset(['slug' => $slug], $cover)) ?>" alt="<?= e(t('editor.cover_preview')) ?>">
            <?php else: ?><span><i class="bi bi-image" aria-hidden="true"></i><?= e(t('editor.cover_none')) ?></span><?php endif; ?>
          </div>
          <div class="ed-cover__form">
            <span class="ed-label" id="ed-cover-h"><?= e(t('editor.f_cover')) ?></span>
            <div class="ed-upload__row">
              <input class="form-control" type="file" id="f_cover_file" name="cover_file" accept="image/jpeg,image/png,image/webp" aria-labelledby="ed-cover-h" aria-describedby="cover-hint"
                     data-autosend="f_cover_send" data-max="<?= cover_max_bytes() ?>" data-max-text="<?= e(t('editor.err_cover_size')) ?>">
              <button type="submit" class="btn btn-ghost" id="f_cover_send" name="action" value="upload_cover" data-needs-file="f_cover_file"><i class="bi bi-upload me-1" aria-hidden="true"></i><?= e(t('editor.cover_send')) ?></button>
              <?php if ($cover !== ''): ?><button type="submit" class="btn btn-ghost" name="action" value="del_cover"><i class="bi bi-trash3 me-1" aria-hidden="true"></i><?= e(t('editor.cover_remove')) ?></button><?php endif; ?>
            </div>
            <small class="ed-hint" id="cover-hint"><?= e(t('editor.cover_hint', ['max' => $coverMb])) ?></small>
            <?php $input('cover', $cover, t('editor.cover_address'), 'text', ['list' => 'ed-media-files', 'placeholder' => 'media/capa.webp · https://…']); ?>
          </div>
        </div>
      </section>

      <!-- ===== Videos ===== -->
      <section class="panel ed-section" id="ed-videos" aria-labelledby="ed-videos-h">
        <div class="panel__head">
          <h2 class="panel__title" id="ed-videos-h"><i class="bi bi-camera-video" aria-hidden="true"></i> <?= e(t('editor.s_videos')) ?></h2>
          <button type="submit" class="btn btn-sm btn-ghost" name="action" value="add_video"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i><?= e(t('editor.add_video')) ?></button>
        </div>
        <p class="ed-hint"><?= e(t('editor.videos_hint')) ?></p>
        <?php $i = 0; foreach ($state['videos'] ?? [] as $key => $v): $p = "videos[$i]"; $used = $uses[$key] ?? 0; ?>
          <fieldset class="ed-card">
            <legend class="ed-card__head">
              <code><?= e($key) ?></code>
              <span class="ed-card__meta"><?= e(t('editor.used_by', ['n' => $used])) ?></span>
            </legend>
            <div class="ed-card__tools">
              <?php $actionBtn("del_video:$key", 'bi-trash3', t('editor.del_video'), t('editor.confirm_delete'), $used > 0); ?>
            </div>
            <input type="hidden" name="<?= e($p) ?>[key]" value="<?= e($key) ?>">
            <div class="ed-grid">
              <div class="ed-col-2">
                <?php $input("{$p}[src]", $v['src'] ?? '', t('editor.f_src'), 'text', ['placeholder' => 'media/aula-1.mp4 · https://youtu.be/…', 'required' => 'required']); ?>
                <?php if ($videoMax > 0): ?>
                <!-- Needs JavaScript (assets/js/video-upload.js shows it) -->
                <div class="ed-video-up" data-video-upload="<?= $i ?>" hidden>
                  <label class="btn btn-sm btn-ghost"><i class="bi bi-upload me-1" aria-hidden="true"></i><?= e(t('editor.video_choose')) ?>
                    <input class="visually-hidden" type="file" accept=".mp4,.m4v,.webm,video/mp4,video/webm"></label>
                  <button type="button" class="btn btn-sm btn-ghost" data-cancel hidden><?= e(t('editor.video_cancel')) ?></button>
                  <div class="bar" data-bar role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-label="<?= e(t('editor.video_choose')) ?>" hidden><span style="width:0"></span></div>
                  <small class="ed-hint" data-status aria-live="polite"><?= e(t('editor.video_limit', ['max' => $videoMax])) ?></small>
                </div>
                <?php endif; ?>
              </div>
              <div class="ed-field">
                <label class="ed-label" for="f_<?= e("videos_{$i}_type") ?>"><?= e(t('editor.f_type')) ?></label>
                <select class="form-select" id="f_<?= e("videos_{$i}_type") ?>" name="<?= e($p) ?>[type]">
                  <?php foreach (['' => '—', 'video/mp4' => 'MP4', 'video/webm' => 'WebM'] as $mime => $lbl): ?>
                    <option value="<?= e($mime) ?>"<?= ($v['type'] ?? '') === $mime ? ' selected' : '' ?>><?= e($lbl) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <?php $input("{$p}[duration]", $v['duration'] ?? '', t('editor.f_duration'), 'text', ['placeholder' => '12:30', 'pattern' => '(\d+:)?\d{1,2}:\d{2}', 'inputmode' => 'numeric']); ?>
              <?php $input("{$p}[poster]", $v['poster'] ?? '', t('editor.f_poster'), 'text', ['list' => 'ed-media-files']); ?>
              <?php $input("{$p}[audio]", $v['audio'] ?? '', t('editor.f_audio'), 'text', ['list' => 'ed-media-files', 'placeholder' => 'media/aula-1.m4a']); ?>
              <?php foreach ($langs as $code => $short): ?>
                <?php $input("{$p}[captions][$code]", $v['captions'][$code] ?? '', t('editor.f_captions', ['lang' => $short]), 'text', ['list' => 'ed-media-files', 'placeholder' => "media/legendas-$code.vtt"]); ?>
              <?php endforeach; ?>
              <?php $input("{$p}[credit]", $v['credit'] ?? '', t('editor.f_credit')); ?>
              <?php $input("{$p}[credit_url]", $v['credit_url'] ?? '', t('editor.f_credit_url'), 'url'); ?>
            </div>
          </fieldset>
        <?php $i++; endforeach; ?>
      </section>

      <!-- ===== Modules and lessons ===== -->
      <section class="panel ed-section" id="ed-modules" aria-labelledby="ed-modules-h">
        <div class="panel__head">
          <h2 class="panel__title" id="ed-modules-h"><i class="bi bi-list-ol" aria-hidden="true"></i> <?= e(t('editor.s_modules')) ?></h2>
          <button type="submit" class="btn btn-sm btn-ghost" name="action" value="add_module"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i><?= e(t('editor.add_module')) ?></button>
        </div>
        <p class="ed-hint"><?= e(t('editor.modules_hint')) ?></p>
        <?php $mods = $state['modules'] ?? []; $mCount = count($mods);
        foreach ($mods as $m => $module): $mp = "modules[$m]"; $lessons = $module['lessons'] ?? []; ?>
          <fieldset class="ed-card ed-module" id="ed-m<?= $m ?>">
            <legend class="ed-card__head"><?= e(t('editor.module_n', ['n' => $m + 1])) ?></legend>
            <div class="ed-card__tools">
              <?php $actionBtn("up_module:$m", 'bi-arrow-up', t('editor.move_up'), '', $m === 0); ?>
              <?php $actionBtn("down_module:$m", 'bi-arrow-down', t('editor.move_down'), '', $m === $mCount - 1); ?>
              <?php $actionBtn("del_module:$m", 'bi-trash3', t('editor.del_module'), t('editor.confirm_delete_module', ['n' => count($lessons)]), $mCount === 1); ?>
            </div>
            <div class="ed-grid">
              <div class="ed-col-3"><?php $textInputs("{$mp}[title]", $module['title'] ?? '', t('editor.f_module_title')); ?></div>
              <?php $input("{$mp}[hours]", isset($module['hours']) ? (string) $module['hours'] : '', t('editor.f_hours'), 'number', ['min' => 0, 'step' => '0.5']); ?>
            </div>

            <ol class="ed-lessons">
              <?php foreach ($lessons as $l => $lesson): $lp = "{$mp}[lessons][$l]"; $id = $lesson['id'] ?? ''; $started = $activity[$id] ?? 0; ?>
                <li class="ed-lesson">
                  <input type="hidden" name="<?= e($lp) ?>[id]" value="<?= e($id) ?>">
                  <div class="ed-lesson__id">
                    <code title="<?= e(t('editor.lesson_id')) ?>"><?= e($id) ?></code>
                    <?php if ($started): ?><span class="tag tag--primary" title="<?= e(t('editor.started_by', ['n' => $started])) ?>"><i class="bi bi-people" aria-hidden="true"></i> <?= (int) $started ?></span><?php endif; ?>
                  </div>
                  <div class="ed-lesson__title"><?php $textInputs("{$lp}[title]", $lesson['title'] ?? '', t('editor.f_lesson_title')); ?></div>
                  <div class="ed-field ed-lesson__video">
                    <label class="ed-label" for="f_<?= e("m{$m}_l{$l}_video") ?>"><?= e(t('editor.f_video')) ?></label>
                    <select class="form-select" id="f_<?= e("m{$m}_l{$l}_video") ?>" name="<?= e($lp) ?>[video]">
                      <?php foreach ($videoKeys as $vk): ?>
                        <option value="<?= e($vk) ?>"<?= ($lesson['video'] ?? '') === $vk ? ' selected' : '' ?>><?= e($vk) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="ed-lesson__tools">
                    <?php $actionBtn("up_lesson:$m:$l", 'bi-arrow-up', t('editor.move_up'), '', $m === 0 && $l === 0); ?>
                    <?php $actionBtn("down_lesson:$m:$l", 'bi-arrow-down', t('editor.move_down'), '', $m === $mCount - 1 && $l === count($lessons) - 1); ?>
                    <?php $actionBtn("del_lesson:$m:$l", 'bi-trash3', t('editor.del_lesson'),
                        $started ? t('editor.confirm_delete_lesson', ['n' => $started]) : t('editor.confirm_delete')); ?>
                  </div>
                </li>
              <?php endforeach; ?>
            </ol>
            <div class="ed-module__add">
              <button type="submit" class="btn btn-sm btn-ghost" name="action" value="add_lesson:<?= $m ?>"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i><?= e(t('editor.add_lesson')) ?></button>
              <?php if (!isset($module['quiz'])): ?>
                <button type="submit" class="btn btn-sm btn-ghost" name="action" value="add_quiz:<?= $m ?>"><i class="bi bi-patch-question me-1" aria-hidden="true"></i><?= e(t('editor.add_quiz')) ?></button>
              <?php endif; ?>
            </div>

            <?php if (isset($module['quiz'])):
                $quiz = $module['quiz']; $qp = "{$mp}[quiz]"; $quizId = (string) ($quiz['id'] ?? '');
                $qs = (array) ($quiz['questions'] ?? []); $qCount = count($qs); $tries = $attempts[$quizId] ?? 0; ?>
              <fieldset class="ed-quiz" id="ed-m<?= $m ?>-quiz">
                <legend class="ed-quiz__head">
                  <i class="bi bi-patch-question" aria-hidden="true"></i> <?= e(t('editor.quiz')) ?> <code><?= e($quizId) ?></code>
                  <?php if ($tries): ?><span class="tag tag--primary" title="<?= e(t('editor.quiz_attempts', ['n' => $tries])) ?>"><i class="bi bi-people" aria-hidden="true"></i> <?= (int) $tries ?></span><?php endif; ?>
                </legend>
                <div class="ed-card__tools">
                  <?php $actionBtn("del_quiz:$m", 'bi-trash3', t('editor.del_quiz'), $tries ? t('editor.confirm_delete_quiz', ['n' => $tries]) : t('editor.confirm_delete')); ?>
                </div>
                <input type="hidden" name="<?= e($qp) ?>[id]" value="<?= e($quizId) ?>">
                <div class="ed-grid">
                  <div class="ed-col-2"><?php $textInputs("{$qp}[title]", $quiz['title'] ?? '', t('editor.f_quiz_title')); ?></div>
                  <?php $input("{$qp}[pass]", isset($quiz['pass']) ? (string) $quiz['pass'] : '', t('editor.f_quiz_pass'), 'number', ['min' => 0, 'max' => 100, 'placeholder' => '50']); ?>
                  <?php $input("{$qp}[attempts]", isset($quiz['attempts']) ? (string) $quiz['attempts'] : '', t('editor.f_quiz_attempts'), 'number', ['min' => 0, 'placeholder' => '0']); ?>
                </div>
                <p class="ed-hint"><?= e(t('editor.quiz_hint', ['lang' => $langs[$mainLang] ?? $mainLang])) ?></p>
                <ol class="ed-questions">
                  <?php foreach ($qs as $k => $q): $qx = "{$qp}[questions][$k]"; $type = in_array($q['type'] ?? '', QUIZ_TYPES, true) ? $q['type'] : 'single';
                      $optVals = []; foreach ($langs as $code => $_) { $optVals[$code] = editor_quiz_options_text($q, $code, $mainLang); } ?>
                    <li class="ed-q" data-type="<?= e($type) ?>">
                      <input type="hidden" name="<?= e($qx) ?>[id]" value="<?= e($q['id'] ?? '') ?>">
                      <div class="ed-q__head">
                        <span class="ed-q__num"><?= e(t('quiz.question_n', ['n' => $k + 1, 'total' => $qCount])) ?></span>
                        <label class="visually-hidden" for="f_<?= e("m{$m}_q{$k}_type") ?>"><?= e(t('editor.f_q_type')) ?></label>
                        <select class="form-select form-select-sm ed-q__type" id="f_<?= e("m{$m}_q{$k}_type") ?>" name="<?= e($qx) ?>[type]" data-qtype>
                          <?php foreach (QUIZ_TYPES as $qt): ?>
                            <option value="<?= e($qt) ?>"<?= $qt === $type ? ' selected' : '' ?>><?= e(t('editor.q_' . $qt)) ?></option>
                          <?php endforeach; ?>
                        </select>
                        <div class="ed-lesson__tools">
                          <?php $actionBtn("up_question:$m:$k", 'bi-arrow-up', t('editor.move_up'), '', $k === 0); ?>
                          <?php $actionBtn("down_question:$m:$k", 'bi-arrow-down', t('editor.move_down'), '', $k === $qCount - 1); ?>
                          <?php $actionBtn("del_question:$m:$k", 'bi-trash3', t('editor.del_question'), t('editor.confirm_delete'), $qCount === 1); ?>
                        </div>
                      </div>
                      <?php $textInputs("{$qx}[text]", $q['text'] ?? '', t('editor.f_q_text'), true); ?>
                      <div class="ed-q__part ed-q__opts"><?php $textInputs("{$qx}[options]", $optVals, t('editor.f_q_options'), true, 4); ?></div>
                      <div class="ed-q__part ed-q__tf ed-field">
                        <label class="ed-label" for="f_<?= e("m{$m}_q{$k}_tf") ?>"><?= e(t('quiz.right_answer')) ?></label>
                        <select class="form-select" id="f_<?= e("m{$m}_q{$k}_tf") ?>" name="<?= e($qx) ?>[answer_tf]">
                          <option value="1"<?= ($q['answer'] ?? true) === true ? ' selected' : '' ?>><?= e(t('quiz.true')) ?></option>
                          <option value="0"<?= ($q['answer'] ?? true) === false ? ' selected' : '' ?>><?= e(t('quiz.false')) ?></option>
                        </select>
                      </div>
                      <div class="ed-q__part ed-q__short ed-field">
                        <label class="ed-label" for="f_<?= e("m{$m}_q{$k}_short") ?>"><?= e(t('editor.f_q_short')) ?></label>
                        <textarea class="form-control" id="f_<?= e("m{$m}_q{$k}_short") ?>" name="<?= e($qx) ?>[answer_short]" rows="2"><?= e($type === 'short' ? implode("\n", (array) ($q['answer'] ?? [])) : '') ?></textarea>
                      </div>
                      <?php $textInputs("{$qx}[explain]", $q['explain'] ?? '', t('editor.f_q_explain'), true); ?>
                    </li>
                  <?php endforeach; ?>
                </ol>
                <button type="submit" class="btn btn-sm btn-ghost" name="action" value="add_question:<?= $m ?>"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i><?= e(t('editor.add_question')) ?></button>
              </fieldset>
            <?php endif; ?>
          </fieldset>
        <?php endforeach; ?>
      </section>

      <!-- ===== Media ===== -->
      <section class="panel ed-section" id="ed-media" aria-labelledby="ed-media-h">
        <h2 class="panel__title" id="ed-media-h"><i class="bi bi-images" aria-hidden="true"></i> <?= e(t('editor.s_media')) ?></h2>
        <p class="ed-hint"><?= e(t('editor.media_hint')) ?></p>
        <?php if ($media): ?>
          <ul class="ed-media">
            <?php foreach ($media as $name => $size):
                $ext = pathinfo($name, PATHINFO_EXTENSION);
                $deletable = preg_match(COURSE_MEDIA_RE, $name) && !editor_media_in_use($state, $name); ?>
              <li>
                <i class="bi <?= $ext === 'vtt' ? 'bi-badge-cc' : (in_array($ext, ['mp4', 'webm'], true) ? 'bi-film' : 'bi-image') ?>" aria-hidden="true"></i>
                <a href="<?= e(url("courses/$slug/media/" . rawurlencode($name))) ?>" target="_blank" rel="noopener"><code>media/<?= e($name) ?></code></a>
                <span class="ed-media__size"><?= e($size >= 1048576 ? fmt_number(round($size / 1048576, 1)) . ' MB' : fmt_number(round($size / 1024, 1)) . ' KB') ?></span>
                <?php if ($deletable): $actionBtn("del_media:$name", 'bi-trash3', t('editor.del_media'), t('editor.confirm_delete')); endif; ?>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php else: ?>
          <p class="text-body-secondary"><?= e(t('editor.media_none')) ?></p>
        <?php endif; ?>
        <div class="ed-upload">
          <label class="ed-label" for="f_media_file"><?= e(t('editor.upload_label')) ?></label>
          <div class="ed-upload__row">
            <input class="form-control" type="file" id="f_media_file" name="media_file" accept=".vtt,.jpg,.jpeg,.png,.webp,.m4a,.mp3,text/vtt,image/jpeg,image/png,image/webp,audio/mp4,audio/mpeg">
            <button type="submit" class="btn btn-ghost" name="action" value="upload" data-needs-file="f_media_file"><i class="bi bi-upload me-1" aria-hidden="true"></i><?= e(t('editor.upload')) ?></button>
          </div>
        </div>
      </section>

      <!-- ===== Save bar ===== -->
      <div class="ed-bar" role="region" aria-label="<?= e(t('editor.save')) ?>">
        <span class="ed-bar__state" id="ed-state" aria-live="polite" data-unsaved="<?= e(t('editor.unsaved_short')) ?>">
          <?= $dirty ? e(t('editor.unsaved_short')) : e(t('editor.no_changes')) ?>
        </span>
        <?php if ($viewUrl && !($state['_errors'] ?? false)): ?>
          <a class="btn btn-ghost" href="<?= e($viewUrl) ?>"><i class="bi bi-eye me-1" aria-hidden="true"></i><?= e(t('editor.view')) ?></a>
        <?php endif; ?>
        <button type="submit" class="btn btn-grad" name="action" value="save"><i class="bi bi-check2 me-1" aria-hidden="true"></i><?= e(t('editor.save')) ?></button>
      </div>
    </form>
<?php });
