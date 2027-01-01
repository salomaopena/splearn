<?php
/**
 * Student progress, notes and player preferences (MySQL).
 * Every function takes the user id and the course slug explicitly; callers check that the lesson exists.
 */

const PLAYBACK_RATES = [0.75, 1.0, 1.25, 1.5, 1.75, 2.0];

/** Ids of the lessons the user has completed in a course. */
function progress_done_ids(int $userId, string $course): array
{
    $stmt = db()->prepare(
        'SELECT lesson_id FROM lesson_progress WHERE user_id = ? AND course_slug = ? AND completed_at IS NOT NULL'
    );
    $stmt->execute([$userId, $course]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

/** Saved position and completion of one lesson. */
function progress_lesson(int $userId, string $course, string $lessonId): array
{
    $stmt = db()->prepare(
        'SELECT position_seconds, duration_seconds, watched_seconds, completed_at
           FROM lesson_progress WHERE user_id = ? AND course_slug = ? AND lesson_id = ?'
    );
    $stmt->execute([$userId, $course, $lessonId]);
    $row = $stmt->fetch();
    return [
        'position'  => $row ? (float) $row['position_seconds'] : 0.0,
        'watched'   => $row ? (int) $row['watched_seconds'] : 0,
        'completed' => $row && $row['completed_at'] !== null,
    ];
}

/**
 * Saves the resume position and adds the seconds actually watched since the last save.
 * $watchedDelta is capped by the API so a client cannot inflate it.
 */
function progress_save_position(int $userId, string $course, string $lessonId, float $position, ?float $duration, int $watchedDelta): void
{
    db()->prepare(
        'INSERT INTO lesson_progress (user_id, course_slug, lesson_id, position_seconds, duration_seconds, watched_seconds)
         VALUES (?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
            position_seconds = VALUES(position_seconds),
            duration_seconds = COALESCE(VALUES(duration_seconds), duration_seconds),
            watched_seconds  = watched_seconds + VALUES(watched_seconds)'
    )->execute([$userId, $course, $lessonId, $position, $duration, $watchedDelta]);
    activity_add($userId, $course, $watchedDelta, 0);
}

function progress_set_completed(int $userId, string $course, string $lessonId, bool $done): void
{
    $stmt = db()->prepare(
        'INSERT INTO lesson_progress (user_id, course_slug, lesson_id, completed_at)
         VALUES (?, ?, ?, IF(?, NOW(), NULL))
         ON DUPLICATE KEY UPDATE completed_at = IF(?, COALESCE(completed_at, NOW()), NULL)'
    );
    $stmt->execute([$userId, $course, $lessonId, (int) $done, (int) $done]);
    // rowCount() is 0 when nothing changed (already completed / already not completed): no repeated events.
    if ($stmt->rowCount() > 0) {
        activity_add($userId, $course, 0, $done ? 1 : 0);
        hook_emit($done ? 'lesson.completed' : 'lesson.uncompleted',
            ['user_id' => $userId, 'course' => $course, 'lesson' => $lessonId]);
    }
}

/**
 * Adds to today's activity of a student in a course (table activity_daily, used by the reports).
 * Called on every position save, so opening a lesson counts as activity even with 0 seconds.
 */
function activity_add(int $userId, string $course, int $seconds, int $completed): void
{
    try {
        db()->prepare(
            'INSERT INTO activity_daily (user_id, course_slug, day, seconds, completed) VALUES (?, ?, CURDATE(), ?, ?)
             ON DUPLICATE KEY UPDATE seconds = seconds + VALUES(seconds), completed = completed + VALUES(completed)'
        )->execute([$userId, $course, max(0, $seconds), max(0, $completed)]);
    } catch (PDOException $e) {                     // table missing: run php database/install.php
        error_log('[activity] ' . $e->getMessage());
    }
}

/* ---------- Notes ---------- */

function notes_list(int $userId, string $course, string $lessonId): array
{
    $stmt = db()->prepare(
        'SELECT id, time_seconds AS t, body AS text FROM lesson_notes
          WHERE user_id = ? AND course_slug = ? AND lesson_id = ? ORDER BY time_seconds, id'
    );
    $stmt->execute([$userId, $course, $lessonId]);
    return array_map(fn($n) => ['id' => (int) $n['id'], 't' => (int) $n['t'], 'text' => $n['text']], $stmt->fetchAll());
}

function note_add(int $userId, string $course, string $lessonId, int $time, string $text): array
{
    $pdo = db();
    $pdo->prepare('INSERT INTO lesson_notes (user_id, course_slug, lesson_id, time_seconds, body) VALUES (?, ?, ?, ?, ?)')
        ->execute([$userId, $course, $lessonId, $time, $text]);
    return ['id' => (int) $pdo->lastInsertId(), 't' => $time, 'text' => $text];
}

/** Deletes a note only if it belongs to the user. Returns false when there was nothing to delete. */
function note_delete(int $userId, int $noteId): bool
{
    $stmt = db()->prepare('DELETE FROM lesson_notes WHERE id = ? AND user_id = ?');
    $stmt->execute([$noteId, $userId]);
    return $stmt->rowCount() > 0;
}

/* ---------- Player preferences ---------- */

function prefs_get(int $userId): array
{
    $stmt = db()->prepare('SELECT volume, muted, playback_rate, captions FROM user_preferences WHERE user_id = ?');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    return [
        'volume'   => $row ? (float) $row['volume'] : 1.0,
        'muted'    => $row ? (bool) $row['muted'] : false,
        'rate'     => $row ? (float) $row['playback_rate'] : 1.0,
        'captions' => $row ? (bool) $row['captions'] : false,
    ];
}

function prefs_save(int $userId, array $p): void
{
    db()->prepare(
        'INSERT INTO user_preferences (user_id, volume, muted, playback_rate, captions) VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE volume = VALUES(volume), muted = VALUES(muted),
                                 playback_rate = VALUES(playback_rate), captions = VALUES(captions)'
    )->execute([$userId, $p['volume'], (int) $p['muted'], $p['rate'], (int) $p['captions']]);
}
