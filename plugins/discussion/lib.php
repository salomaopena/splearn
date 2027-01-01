<?php
/**
 * Class questions: data and HTML shared by plugin.php (lesson tab) and the pages.
 */
declare(strict_types=1);

const DISCUSSION_MAX_BODY = 2000;
const DISCUSSION_RATE     = 10;          // posts per user in 10 minutes

/** Questions of a lesson (or a whole course) with their answers, oldest minute first. */
function discussion_threads(string $course, ?string $lesson = null, bool $unansweredOnly = false): array
{
    $sql = 'SELECT p.*, u.name, u.role FROM discussion_posts p LEFT JOIN users u ON u.id = p.user_id
             WHERE p.course_slug = ?' . ($lesson !== null ? ' AND p.lesson_id = ?' : '') . '
             ORDER BY p.parent_id IS NOT NULL, p.lesson_id, p.time_seconds, p.id';
    $stmt = db()->prepare($sql);
    $stmt->execute($lesson !== null ? [$course, $lesson] : [$course]);
    $threads = [];
    $answers = [];
    foreach ($stmt->fetchAll() as $row) {
        if ($row['parent_id'] === null) {
            $threads[(int) $row['id']] = $row + ['answers' => []];
        } else {
            $answers[] = $row;
        }
    }
    foreach ($answers as $a) {
        if (isset($threads[(int) $a['parent_id']])) {
            $threads[(int) $a['parent_id']]['answers'][] = $a;
        }
    }
    foreach ($threads as &$t) {
        usort($t['answers'], fn($a, $b) => [$b['accepted'], $a['id']] <=> [$a['accepted'], $b['id']]);   // best answer first
        $t['answered'] = (bool) array_filter($t['answers'], fn($a) => !$a['deleted_at']);
        $t['solved']   = (bool) array_filter($t['answers'], fn($a) => $a['accepted'] && !$a['deleted_at']);
    }
    unset($t);
    if ($unansweredOnly) {
        $threads = array_filter($threads, fn($t) => !$t['answered'] && !$t['deleted_at']);
    }
    return array_values($threads);
}

function discussion_count(string $course, ?string $lesson = null, bool $unansweredOnly = false): int
{
    try {
        return count(discussion_threads($course, $lesson, $unansweredOnly));
    } catch (PDOException) {
        return 0;
    }
}

function discussion_clock(int $s): string
{
    return $s >= 3600 ? sprintf('%d:%02d:%02d', intdiv($s, 3600), intdiv($s % 3600, 60), $s % 60) : sprintf('%d:%02d', intdiv($s, 60), $s % 60);
}

function discussion_lesson_url(string $course, string $lesson, ?int $postId = null): string
{
    return url('pages/lessons.php?course=' . rawurlencode($course) . '&l=' . rawurlencode($lesson)) . ($postId ? '#q-' . $postId : '#paneQuestions');
}

/** One post (question or answer). */
function discussion_post_html(array $p, bool $isQuestion, bool $moderator, int $me, string $back): string
{
    ob_start();
    $deleted = (bool) $p['deleted_at'];
    $staff   = in_array($p['role'] ?? '', ['teacher', 'admin'], true); ?>
    <div class="dq-post<?= $p['accepted'] && !$deleted ? ' dq-post--best' : '' ?>">
      <?= user_avatar((int) ($p['user_id'] ?? 0), (string) ($p['name'] ?? '?')) ?>
      <div class="dq-post__main">
        <div class="dq-post__meta">
          <strong><?= e($p['name'] ?? t('discussion.gone')) ?></strong>
          <?php if ($staff): ?><span class="role-badge role-badge--<?= e($p['role']) ?>"><?= e(t('role.' . $p['role'])) ?></span><?php endif; ?>
          <?php if ($isQuestion): ?>
            <a class="dq-time" href="<?= e(discussion_lesson_url($p['course_slug'], $p['lesson_id'], (int) $p['id'])) ?>" data-t="<?= (int) $p['time_seconds'] ?>"><i class="bi bi-play-circle" aria-hidden="true"></i> <?= e(discussion_clock((int) $p['time_seconds'])) ?></a>
          <?php endif; ?>
          <?php if ($p['accepted'] && !$deleted): ?><span class="dq-best"><i class="bi bi-patch-check-fill" aria-hidden="true"></i> <?= e(t('discussion.best')) ?></span><?php endif; ?>
          <time datetime="<?= e((new DateTimeImmutable($p['created_at']))->format('c')) ?>"><?= e(fmt_date(new DateTimeImmutable($p['created_at']))) ?></time>
        </div>
        <?php if ($deleted): ?>
          <p class="dq-post__body text-body-secondary fst-italic"><?= e(t('discussion.deleted_post')) ?></p>
        <?php else: ?>
          <p class="dq-post__body"><?= nl2br(e($p['body'])) ?></p>
          <?php if ($moderator || (int) $p['user_id'] === $me): ?>
          <form method="post" action="<?= e(plugin_url('discussion', 'post')) ?>" class="dq-post__actions">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
            <input type="hidden" name="back" value="<?= e($back) ?>">
            <?php if ($moderator && !$isQuestion): ?>
              <button class="btn btn-link btn-sm" name="action" value="accept"><i class="bi bi-patch-check me-1" aria-hidden="true"></i><?= e(t($p['accepted'] ? 'discussion.unaccept' : 'discussion.accept')) ?></button>
            <?php endif; ?>
            <button class="btn btn-link btn-sm text-danger" name="action" value="delete" data-confirm="<?= e(t('discussion.confirm_delete')) ?>"><i class="bi bi-trash3 me-1" aria-hidden="true"></i><?= e(t('discussion.delete')) ?></button>
          </form>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>
    <?php return (string) ob_get_clean();
}

/** A question with its answers and the reply form. */
function discussion_thread_html(array $t, bool $moderator, int $me, string $back, bool $showLesson = false): string
{
    ob_start(); ?>
    <li class="dq-thread<?= $t['solved'] ? ' is-solved' : '' ?>" id="q-<?= (int) $t['id'] ?>" data-t="<?= (int) $t['time_seconds'] ?>"
        data-summary="<?= e(mb_strimwidth((string) $t['body'], 0, 90, '…')) ?>">
      <?php if ($showLesson): ?>
        <?php $l = course_lesson($t['lesson_id'], course_find($t['course_slug'])); ?>
        <a class="dq-lesson" href="<?= e(discussion_lesson_url($t['course_slug'], $t['lesson_id'], (int) $t['id'])) ?>"><i class="bi bi-play-btn" aria-hidden="true"></i> <?= e($l ? tr($l['title']) : $t['lesson_id']) ?></a>
      <?php endif; ?>
      <?= discussion_post_html($t, true, $moderator, $me, $back) ?>
      <?php if ($t['answers']): ?>
        <ul class="dq-answers">
          <?php foreach ($t['answers'] as $a): ?><li><?= discussion_post_html($a + ['course_slug' => $t['course_slug'], 'lesson_id' => $t['lesson_id']], false, $moderator, $me, $back) ?></li><?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <?php if (!$t['deleted_at']): ?>
      <details class="dq-reply">
        <summary><i class="bi bi-reply me-1" aria-hidden="true"></i><?= e(t('discussion.reply')) ?><?= $t['answers'] ? ' · ' . e(t('discussion.n_answers', ['n' => count(array_filter($t['answers'], fn($a) => !$a['deleted_at']))])) : '' ?></summary>
        <form method="post" action="<?= e(plugin_url('discussion', 'post')) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="answer">
          <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
          <input type="hidden" name="back" value="<?= e($back) ?>">
          <label class="visually-hidden" for="dq-a-<?= (int) $t['id'] ?>"><?= e(t('discussion.reply')) ?></label>
          <textarea class="form-control" id="dq-a-<?= (int) $t['id'] ?>" name="body" rows="2" maxlength="<?= DISCUSSION_MAX_BODY ?>" required></textarea>
          <button class="btn btn-sm btn-grad"><?= e(t('discussion.send_answer')) ?></button>
        </form>
      </details>
      <?php endif; ?>
    </li>
    <?php return (string) ob_get_clean();
}
