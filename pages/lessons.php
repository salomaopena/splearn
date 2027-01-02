<?php
/**
 * Lesson page: video player, lesson info, notes and the course playlist.
 * pages/lessons.php?l=3-2   (without ?l= it opens the first lesson not done yet)
 */
require __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/course.php';

$user   = require_login();
$course = require_course();

$lesson  = course_lesson($_GET['l'] ?? null) ?? course_next_pending();
$all     = course_lessons();
$prev    = $all[$lesson['index'] - 1] ?? null;
$next    = $all[$lesson['index'] + 1] ?? null;
$video   = course_video($lesson, $course);
$total   = count($all);
// The course is in the URL so a page saved for offline never mixes two courses with the same lesson ids.
$lessonUrl = fn(array $l) => url('pages/lessons.php?course=' . rawurlencode($course['slug']) . '&l=' . rawurlencode($l['id']));
$asset   = fn(?string $src) => course_asset($course, $src);
$captions = $video['captions'][current_lang()] ?? null;

// Video, audio only or text only (cookie sp_media, chosen with ?mode=; includes/transcript.php).
if (isset($_GET['mode']) && in_array($_GET['mode'], MEDIA_MODES, true)) {
    setcookie('sp_media', $_GET['mode'], ['expires' => time() + 31536000, 'path' => base_url(), 'samesite' => 'Lax']);
    redirect($lessonUrl($lesson));
}
$mode = media_mode();
if ($mode === 'audio' && empty($video['audio'])) {
    $mode = 'video';                                   // this lesson has no audio-only file
}
$mediaSrc  = $mode === 'audio' ? $video['audio'] : $video['src'];
$youtube   = $mode === 'video' ? youtube_id($video['src']) : null;          // plays through assets/js/youtube.js
$mediaType = $mode === 'audio' ? (str_ends_with(strtolower($video['audio']), '.mp3') ? 'audio/mpeg' : 'audio/mp4') : ($video['type'] ?? null);
// Transcript from the captions: the student's language first, then any other.
$cues = vtt_cues($course, $captions);
foreach ((array) ($video['captions'] ?? []) as $file) {
    $cues = $cues ?: vtt_cues($course, $file);
}
$clock = fn(float $s) => ($s >= 3600 ? intdiv((int) $s, 3600) . ':' . sprintf('%02d', intdiv((int) $s % 3600, 60)) : intdiv((int) $s, 60)) . ':' . sprintf('%02d', (int) $s % 60);

// Offline copy (assets/js/player.js + sw.js): the files of the chosen mode and, for local files, their size.
$mediaOf = fn(array $v) => match (true) {
    $mode === 'text'                         => null,
    $mode === 'audio' && !empty($v['audio']) => $v['audio'],
    default                                  => $v['src'],
};
$canSave = fn(array $v) => !youtube_id($mediaOf($v));                       // YouTube videos cannot be kept on the device
$offlineFiles = fn(array $v) => array_values(array_unique(array_filter([$asset($mediaOf($v)), $mode === 'text' ? null : $asset($v['poster'] ?? null),
    ...array_map($asset, array_values((array) ($v['captions'] ?? [])))])));
$fileBytes = fn(?string $src) => $src === null || preg_match('#^https?://#', $src) ? null : (@filesize($course['_dir'] . '/' . ltrim($src, '/')) ?: null);
$offlineBytes = fn(array $v) => $fileBytes($mediaOf($v));
$offlineUrls  = $offlineFiles($video);
$videoBytes   = $offlineBytes($video);

// The whole module of this lesson, for "Save the module".
$moduleOffline = array_map(fn($l) => [
    'id'    => $l['id'],
    'url'   => $lessonUrl($l),
    'title' => tr($l['title']),
    'urls'  => $offlineFiles(course_video($l, $course)),
    'bytes' => $offlineBytes(course_video($l, $course)),
], array_values(array_filter($all, fn($l) => $l['module'] === $lesson['module'] && $canSave(course_video($l, $course)))));
// A file shared by several lessons is downloaded once: count it once.
$moduleFiles = array_unique(array_filter(array_map(fn($l) => $mediaOf(course_video($l, $course)), array_filter($all, fn($l) => $l['module'] === $lesson['module']))));
$moduleBytes = array_sum(array_map(fn($src) => (int) $fileBytes($src), $moduleFiles));

// Saved state from MySQL
$slug   = $course['slug'];
$saved  = $user ? [
    'done'     => progress_done_ids($user['id'], $slug),
    'position' => progress_lesson($user['id'], $slug, $lesson['id'])['position'],
    'notes'    => notes_list($user['id'], $slug, $lesson['id']),
    'prefs'    => prefs_get($user['id']),
] : null;

// Data for assets/js/player.js
$jsData = [
    'id'         => $lesson['id'],
    'course'     => $slug,
    'api'        => $user ? url('api/progress.php') : null,
    'csrf'       => $user ? csrf_token() : null,
    'saved'      => $saved,
    'total'      => $total,
    'next'       => $next ? ['url' => $lessonUrl($next), 'title' => tr($next['title'])] : null,
    'i18n'       => [
        'play' => t('player.play'), 'pause' => t('player.pause'),
        'mute' => t('player.mute'), 'unmute' => t('player.unmute'),
        'fullscreen' => t('player.fullscreen'), 'exitFullscreen' => t('player.exit_fullscreen'),
        'normal' => t('player.normal'),
        'resumed' => t('lesson.resumed'), 'nextIn' => t('lesson.next_in'),
        'completed' => t('lesson.completed_toast'), 'done' => t('lesson.done'), 'markDone' => t('lesson.mark_done'),
        'progress' => t('lesson.progress'),
        'notesDelete' => t('lesson.notes_delete'), 'notesGoto' => t('lesson.notes_goto'),
        'saveFailed' => t('lesson.save_failed'), 'queued' => t('offline.queued'),
        'offlineSave' => t('offline.save'), 'offlineRemove' => t('offline.remove'), 'offlineSaved' => t('offline.saved'),
        'offlineSaving' => t('offline.saving'), 'offlineDone' => t('offline.done'), 'offlineFailed' => t('offline.failed'),
        'offlineSize' => t('offline.size'), 'offlineConfirm' => t('offline.confirm'),
        'moduleSave' => t('offline.module_save'), 'moduleRemove' => t('offline.module_remove'),
        'moduleSaving' => t('offline.module_saving'), 'moduleSome' => t('offline.module_some'),
        'moduleDone' => t('offline.module_done'), 'moduleFailed' => t('offline.module_failed'),
    ],
];

render_page([
    'title'      => tr($lesson['title']),
    'active_tab' => 'lessons',
    'header'     => false,
    'styles'     => ['assets/css/lessons.css'],
    'scripts'    => $youtube ? ['assets/js/youtube.js', 'assets/js/player.js'] : ['assets/js/player.js'],
], function () use ($youtube, $course, $lesson, $prev, $next, $video, $captions, $total, $lessonUrl, $asset, $jsData, $user, $offlineUrls, $videoBytes, $moduleOffline, $moduleBytes, $mode, $cues, $clock, $mediaSrc, $mediaType, $fileBytes) { ?>

<div class="lesson">
  <div class="lesson__main">

    <!-- ===== Player ===== -->
    <?php if ($mode === 'text'): ?>
    <section class="lesson__text panel" aria-labelledby="textModeTitle">
      <div class="panel__head">
        <h2 class="panel__title" id="textModeTitle"><i class="bi bi-file-text" aria-hidden="true"></i> <?= e(t('media.transcript')) ?></h2>
        <a class="btn btn-sm btn-ghost" href="<?= e($lessonUrl($lesson) . '&mode=video') ?>"><i class="bi bi-play-btn me-1" aria-hidden="true"></i><?= e(t('media.watch_video')) ?></a>
      </div>
      <?php if ($cues): ?>
        <div class="transcript transcript--read">
          <?php foreach ($cues as $cue): ?><p><time><?= e($clock($cue['start'])) ?></time> <?= e($cue['text']) ?></p><?php endforeach; ?>
        </div>
      <?php else: ?>
        <p class="panel__body text-body-secondary mb-0"><?= e(t('media.no_transcript')) ?></p>
      <?php endif; ?>
    </section>
    <?php endif; ?>
    <div class="player is-paused<?= $mode === 'audio' ? ' player--audio' : '' ?><?= $youtube ? ' player--yt' : '' ?>" id="player" role="region" aria-label="<?= e(t('player.label')) ?>"<?= $mode === 'text' ? ' hidden' : '' ?>>
      <?php if ($youtube): ?>
      <div id="video" class="player__yt" data-youtube="<?= e($youtube) ?>" data-start="<?= (int) ($jsData['saved']['position'] ?? 0) ?>"<?= !empty($video['poster']) ? ' style="background-image:url(\'' . e($asset($video['poster'])) . '\')"' : '' ?>></div>
      <?php else: ?>
      <video id="video" preload="<?= save_data() || $mode === 'text' ? 'none' : 'metadata' ?>" playsinline<?= !empty($video['poster']) && $mode !== 'text' ? ' poster="' . e($asset($video['poster'])) . '"' : '' ?>>
        <?php if ($mode !== 'text'): ?>
        <source src="<?= e($asset($mediaSrc)) ?>"<?= $mediaType ? ' type="' . e($mediaType) . '"' : '' ?>>
        <?php endif; ?>
        <?php if ($captions): ?>
        <track kind="captions" src="<?= e($asset($captions)) ?>"
               srclang="<?= e(current_lang()) ?>" label="<?= e(t('player.captions_lang')) ?>">
        <?php endif; ?>
      </video>
      <?php endif; ?>

      <button class="player__big" type="button" data-act="toggle" aria-label="<?= e(t('player.play')) ?>">
        <i class="bi bi-play-fill" aria-hidden="true"></i>
      </button>
      <div class="player__spinner" aria-hidden="true"></div>
      <div class="player__toast" id="playerToast" role="status" hidden></div>

      <div class="player__error" id="playerError" hidden>
        <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
        <p><?= e(t('player.error')) ?></p>
      </div>

      <?php if ($next): ?>
      <div class="player__end" id="playerEnd" hidden>
        <div class="player__end-card">
          <small><?= e(t('lesson.up_next')) ?></small>
          <strong><?= e(tr($next['title'])) ?></strong>
          <span id="nextCountdown"></span>
          <div class="d-flex gap-2 mt-2">
            <a class="btn btn-sm btn-grad" href="<?= e($lessonUrl($next)) ?>"><i class="bi bi-play-fill me-1"></i><?= e(t('lesson.play_now')) ?></a>
            <button class="btn btn-sm btn-ghost text-white" type="button" data-act="cancel-next"><?= e(t('lesson.cancel')) ?></button>
          </div>
        </div>
      </div>
      <?php endif; ?>

      <div class="player__controls">
        <div class="player__timeline">
          <div class="player__buffer" id="playerBuffer"></div>
          <input class="player__seek" id="playerSeek" type="range" min="0" max="1000" step="1" value="0" aria-label="<?= e(t('player.seek')) ?>">
          <span class="player__hover-time" id="playerHoverTime" hidden></span>
        </div>
        <div class="player__bar">
          <button class="pbtn" type="button" data-act="toggle" id="btnPlay" aria-label="<?= e(t('player.play')) ?>" title="<?= e(t('player.play')) ?>">
            <i class="bi bi-play-fill" aria-hidden="true"></i>
          </button>
          <button class="pbtn" type="button" data-act="back" aria-label="<?= e(t('player.back')) ?>" title="<?= e(t('player.back')) ?>">
            <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
          </button>
          <button class="pbtn" type="button" data-act="fwd" aria-label="<?= e(t('player.fwd')) ?>" title="<?= e(t('player.fwd')) ?>">
            <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
          </button>
          <div class="player__volume">
            <button class="pbtn" type="button" data-act="mute" id="btnMute" aria-label="<?= e(t('player.mute')) ?>" title="<?= e(t('player.mute')) ?>">
              <i class="bi bi-volume-up-fill" aria-hidden="true"></i>
            </button>
            <input type="range" id="playerVolume" min="0" max="1" step="0.05" value="1" aria-label="<?= e(t('player.volume')) ?>">
          </div>
          <span class="player__time"><span id="timeCur">0:00</span> / <span id="timeDur"><?= e($video['duration'] ?? '0:00') ?></span></span>

          <span class="flex-grow-1"></span>

          <div class="dropup">
            <button class="pbtn pbtn--text" type="button" data-bs-toggle="dropdown" aria-expanded="false" id="btnSpeed"
                    aria-label="<?= e(t('player.speed')) ?>" title="<?= e(t('player.speed')) ?>">1×</button>
            <ul class="dropdown-menu dropdown-menu-end player__menu">
              <li class="dropdown-header"><?= e(t('player.speed')) ?></li>
              <?php foreach ([0.75, 1, 1.25, 1.5, 1.75, 2] as $rate): ?>
                <li><button class="dropdown-item<?= $rate == 1 ? ' active' : '' ?>" type="button" data-rate="<?= $rate ?>">
                  <?= $rate == 1 ? e(t('player.normal')) : e(fmt_number($rate)) . '×' ?>
                </button></li>
              <?php endforeach; ?>
            </ul>
          </div>
          <button class="pbtn" type="button" data-act="captions" id="btnCaptions" aria-pressed="false"
                  aria-label="<?= e(t('player.captions')) ?>" title="<?= e(t('player.captions')) ?>">
            <i class="bi bi-badge-cc" aria-hidden="true"></i>
          </button>
          <button class="pbtn d-none" type="button" data-act="pip" id="btnPip" aria-label="<?= e(t('player.pip')) ?>" title="<?= e(t('player.pip')) ?>">
            <i class="bi bi-pip" aria-hidden="true"></i>
          </button>
          <button class="pbtn" type="button" data-act="fullscreen" id="btnFull" aria-label="<?= e(t('player.fullscreen')) ?>" title="<?= e(t('player.fullscreen')) ?>">
            <i class="bi bi-fullscreen" aria-hidden="true"></i>
          </button>
        </div>
      </div>
    </div>

    <?php if ($youtube): ?>
    <p class="lesson__yt"><i class="bi bi-youtube" aria-hidden="true"></i> <span><?= e(t('lesson.youtube_note')) ?>
      <a href="https://www.youtube.com/watch?v=<?= e($youtube) ?>" target="_blank" rel="noopener"><?= e(t('lesson.youtube_open')) ?></a></span></p>
    <?php endif; ?>

    <!-- ===== Lesson title and navigation ===== -->
    <div class="lesson__head">
      <div class="lesson__kicker">
        <?= e(t('lesson.module_n', ['n' => $lesson['module']])) ?> · <?= e(tr($course['modules'][$lesson['module'] - 1]['title'])) ?>
        <span class="lesson__dot">·</span>
        <?= e(t('lesson.lesson_of', ['n' => $lesson['index'] + 1, 'total' => $total])) ?>
      </div>
      <h1 class="lesson__title"><?= e(tr($lesson['title'])) ?></h1>
      <div class="lesson__actions">
        <a class="btn btn-ghost<?= $prev ? '' : ' disabled' ?>" <?= $prev ? 'href="' . e($lessonUrl($prev)) . '"' : 'aria-disabled="true"' ?>>
          <i class="bi bi-chevron-left" aria-hidden="true"></i><span class="d-none d-sm-inline ms-1"><?= e(t('lesson.prev')) ?></span>
        </a>
        <button class="btn btn-ghost lesson__done" type="button" id="btnDone" aria-pressed="false">
          <i class="bi bi-check2-circle me-1" aria-hidden="true"></i><span><?= e(t('lesson.mark_done')) ?></span>
        </button>
        <a class="btn btn-grad<?= $next ? '' : ' disabled' ?>" <?= $next ? 'href="' . e($lessonUrl($next)) . '"' : 'aria-disabled="true"' ?>>
          <span class="d-none d-sm-inline me-1"><?= e(t('lesson.next')) ?></span><i class="bi bi-chevron-right" aria-hidden="true"></i>
        </a>
      </div>
    </div>

    <nav class="lesson__modes" aria-label="<?= e(t('media.label')) ?>">
      <span class="lesson__modes-label"><?= e(t('media.label')) ?></span>
      <div class="seg">
        <?php foreach (['video' => 'bi-play-btn', 'audio' => 'bi-headphones', 'text' => 'bi-file-text'] as $m => $icon):
          if ($m === 'audio' && empty($video['audio'])) continue;
          $bytes = $m === 'text' ? null : $fileBytes($m === 'audio' ? $video['audio'] : $video['src']); ?>
          <a class="seg__item<?= $mode === $m ? ' is-active' : '' ?>" href="<?= e($lessonUrl($lesson) . '&mode=' . $m) ?>"<?= $mode === $m ? ' aria-current="true"' : '' ?>>
            <i class="bi <?= $icon ?>" aria-hidden="true"></i><span><?= e(t('media.' . $m)) ?></span><?php if ($bytes): ?><small><?= e(fmt_number(round($bytes / 1048576, 1))) ?> MB</small><?php endif; ?>
          </a>
        <?php endforeach; ?>
      </div>
    </nav>

    <div class="lesson__offline">
      <button class="btn btn-sm btn-ghost" type="button" id="btnOffline" aria-pressed="false"<?= $youtube ? ' hidden' : '' ?>
              data-urls="<?= e(json_encode($offlineUrls, JSON_UNESCAPED_SLASHES)) ?>" data-course="<?= e(tr($course['title'])) ?>" data-url="<?= e($lessonUrl($lesson)) ?>"<?= $videoBytes ? ' data-size="' . (int) $videoBytes . '"' : '' ?>>
        <i class="bi bi-cloud-download me-1" aria-hidden="true"></i><span><?= e(t('offline.save')) ?></span>
      </button>
      <small class="text-body-secondary" id="offlineState" aria-live="polite"<?= $youtube ? ' hidden' : '' ?>><?= $videoBytes ? e(t('offline.size', ['size' => fmt_number(round($videoBytes / 1048576, 1)) . ' MB'])) : '' ?></small>
      <?php if (count($moduleOffline) > 1): ?>
      <button class="btn btn-sm btn-ghost" type="button" id="btnOfflineModule" aria-pressed="false"
              data-lessons="<?= e(json_encode($moduleOffline, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?>">
        <i class="bi bi-collection-play me-1" aria-hidden="true"></i><span><?= e(t('offline.module_save')) ?></span>
      </button>
      <?php $modInfo = t('offline.module_info', ['n' => count($moduleOffline)]) . ($moduleBytes ? ' · ' . fmt_number(round($moduleBytes / 1048576, 1)) . ' MB' : ''); ?>
      <small class="text-body-secondary" id="offlineModuleState" aria-live="polite" data-info="<?= e($modInfo) ?>"><?= e($modInfo) ?></small>
      <?php endif; ?>
      <?php if (save_data()): ?><small class="lesson__saver"><i class="bi bi-speedometer me-1" aria-hidden="true"></i><?= e(t('offline.saver_on')) ?></small><?php endif; ?>
    </div>

    <!-- ===== Description / materials / notes ===== -->
    <ul class="nav lesson-tabs" role="tablist">
      <li class="nav-item" role="presentation">
        <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#paneAbout" type="button" role="tab" aria-controls="paneAbout" aria-selected="true"><?= e(t('lesson.tab_about')) ?></button>
      </li>
      <li class="nav-item" role="presentation">
        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#paneMaterials" type="button" role="tab" aria-controls="paneMaterials" aria-selected="false"><?= e(t('lesson.tab_materials')) ?> <span class="counter">3</span></button>
      </li>
      <?php if ($cues && $mode !== 'text'): ?>
      <li class="nav-item" role="presentation">
        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#paneTranscript" type="button" role="tab" aria-controls="paneTranscript" aria-selected="false"><?= e(t('media.transcript')) ?></button>
      </li>
      <?php endif; ?>
      <?php hook_emit('lesson.tabs', ['course' => $course['slug'], 'lesson' => $lesson['id'], 'user_id' => (int) $user['id'], 'mode' => $mode]); ?>
      <li class="nav-item" role="presentation">
        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#paneNotes" type="button" role="tab" aria-controls="paneNotes" aria-selected="false"><?= e(t('lesson.tab_notes')) ?> <span class="counter" id="notesCount">0</span></button>
      </li>
    </ul>

    <div class="tab-content lesson-panes">
      <div class="tab-pane fade show active" id="paneAbout" role="tabpanel" tabindex="0">
        <p><?= e(t('lesson.about_text')) ?></p>
        <h2 class="h5"><?= e(t('lesson.goals')) ?></h2>
        <ul class="goal-list">
          <li><i class="bi bi-check2" aria-hidden="true"></i><?= e(t('lesson.goal_1')) ?></li>
          <li><i class="bi bi-check2" aria-hidden="true"></i><?= e(t('lesson.goal_2')) ?></li>
          <li><i class="bi bi-check2" aria-hidden="true"></i><?= e(t('lesson.goal_3')) ?></li>
        </ul>
        <p class="lesson__meta d-none d-md-block"><i class="bi bi-keyboard me-1" aria-hidden="true"></i><?= e(t('player.shortcuts')) ?></p>
        <?php if (!empty($video['credit'])): ?>
        <p class="lesson__meta"><?= e(t('lesson.video_credit')) ?>: <?php if (!empty($video['credit_url'])): ?><a href="<?= e($video['credit_url']) ?>" target="_blank" rel="noopener"><?= e($video['credit']) ?></a><?php else: ?><?= e($video['credit']) ?><?php endif; ?></p>
        <?php endif; ?>
      </div>

      <div class="tab-pane fade" id="paneMaterials" role="tabpanel" tabindex="0">
        <ul class="material-list">
          <li><a href="#"><span class="material-icon"><i class="bi bi-file-earmark-pdf"></i></span><span><strong><?= e(t('lesson.mat_slides')) ?></strong><small>PDF · 2,4 MB</small></span><i class="bi bi-download ms-auto" aria-hidden="true"></i></a></li>
          <li><a href="#"><span class="material-icon"><i class="bi bi-file-earmark-zip"></i></span><span><strong><?= e(t('lesson.mat_code')) ?></strong><small>ZIP · 180 KB</small></span><i class="bi bi-download ms-auto" aria-hidden="true"></i></a></li>
          <li><a href="https://developer.mozilla.org/" target="_blank" rel="noopener"><span class="material-icon"><i class="bi bi-link-45deg"></i></span><span><strong><?= e(t('lesson.mat_reading')) ?></strong><small>developer.mozilla.org</small></span><i class="bi bi-box-arrow-up-right ms-auto" aria-hidden="true"></i></a></li>
        </ul>
      </div>

      <?php if ($cues && $mode !== 'text'): ?>
      <div class="tab-pane fade" id="paneTranscript" role="tabpanel" tabindex="0">
        <p class="lesson__meta"><?= e(t('media.transcript_hint')) ?></p>
        <ol class="transcript" id="transcript">
          <?php foreach ($cues as $cue): ?>
            <li><button type="button" class="transcript__cue" data-t="<?= e((string) $cue['start']) ?>"><time><?= e($clock($cue['start'])) ?></time><span><?= e($cue['text']) ?></span></button></li>
          <?php endforeach; ?>
        </ol>
      </div>
      <?php endif; ?>

      <?php hook_emit('lesson.panes', ['course' => $course['slug'], 'lesson' => $lesson['id'], 'user_id' => (int) $user['id'], 'mode' => $mode]); ?>

      <div class="tab-pane fade" id="paneNotes" role="tabpanel" tabindex="0">
        <form class="note-form" id="noteForm">
          <textarea class="form-control" id="noteText" rows="2" placeholder="<?= e(t('lesson.notes_ph')) ?>" aria-label="<?= e(t('lesson.tab_notes')) ?>"></textarea>
          <button class="btn btn-sm btn-grad" type="submit"><i class="bi bi-bookmark-plus me-1" aria-hidden="true"></i><?= e(t('lesson.notes_add')) ?> <span id="noteTime">0:00</span></button>
        </form>
        <p class="lesson__meta" id="notesEmpty"><?= e(t('lesson.notes_empty')) ?></p>
        <ul class="note-list" id="noteList"></ul>
      </div>
    </div>
  </div>

  <!-- ===== Course playlist ===== -->
  <aside class="lesson__side">
    <section class="panel playlist">
      <div class="playlist__head">
        <h2 class="panel__title"><?= e(t('lesson.playlist')) ?></h2>
        <div class="bar-row mt-2">
          <div class="bar"><span id="courseBar" style="width:0%"></span></div>
        </div>
        <small class="text-body-secondary" id="courseCount"></small>
      </div>
      <div class="playlist__body">
        <?php foreach ($course['modules'] as $m => $module):
          $open = $m + 1 === $lesson['module']; ?>
          <div class="pl-module">
            <button class="pl-module__btn<?= $open ? '' : ' collapsed' ?>" type="button" data-bs-toggle="collapse"
                    data-bs-target="#plm<?= $m ?>" aria-expanded="<?= $open ? 'true' : 'false' ?>" aria-controls="plm<?= $m ?>">
              <span>
                <small><?= e(t('lesson.module_n', ['n' => $m + 1])) ?></small>
                <strong><?= e(tr($module['title'])) ?></strong>
              </span>
              <span class="pl-module__count" data-module-count="<?= $m ?>"></span>
              <i class="bi bi-chevron-down" aria-hidden="true"></i>
            </button>
            <div class="collapse<?= $open ? ' show' : '' ?>" id="plm<?= $m ?>">
              <ol class="pl-list">
                <?php foreach ($module['lessons'] as $item):
                  $current = $item['id'] === $lesson['id']; ?>
                  <li>
                    <a class="pl-item<?= $current ? ' is-current' : '' ?>" href="<?= e($lessonUrl($item)) ?>"
                       data-lesson-id="<?= e($item['id']) ?>" data-module="<?= $m ?>"<?= $current ? ' aria-current="page"' : '' ?>>
                      <span class="pl-icon" aria-hidden="true">
                        <i class="bi bi-check-circle-fill pl-icon--done"></i>
                        <i class="bi bi-play-circle-fill pl-icon--now"></i>
                        <i class="bi bi-circle pl-icon--todo"></i>
                      </span>
                      <span class="pl-title"><?= e(tr($item['title'])) ?></span>
                      <span class="pl-time"><?= e($course['videos'][$item['video']]['duration'] ?? '') ?></span>
                    </a>
                  </li>
                <?php endforeach; ?>
              </ol>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
  </aside>
</div>

<script type="application/json" id="lessonData"><?= json_encode($jsData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<?php });
