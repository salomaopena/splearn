-- Daily activity per student and course, for the reports (weekly charts, last access, students at risk).
-- One small row per student, course and day: seconds of video actually watched and lessons completed.
-- lesson_progress keeps only the current state of each lesson; this table keeps the history.
CREATE TABLE IF NOT EXISTS activity_daily (
    user_id      INT UNSIGNED NOT NULL,
    course_slug  VARCHAR(100) NOT NULL,
    day          DATE NOT NULL,
    seconds      INT UNSIGNED NOT NULL DEFAULT 0,
    completed    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (user_id, course_slug, day),
    KEY idx_activity_course_day (course_slug, day),
    CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- History before this table existed, rebuilt from what lesson_progress kept:
-- completed lessons on the day they were completed; seconds watched on the day the lesson was opened.
INSERT INTO activity_daily (user_id, course_slug, day, seconds, completed)
SELECT user_id, course_slug, DATE(completed_at), 0, COUNT(*)
  FROM lesson_progress WHERE completed_at IS NOT NULL
 GROUP BY user_id, course_slug, DATE(completed_at)
ON DUPLICATE KEY UPDATE completed = completed + VALUES(completed);

INSERT INTO activity_daily (user_id, course_slug, day, seconds, completed)
SELECT user_id, course_slug, DATE(first_seen_at), LEAST(SUM(watched_seconds), 4294967295), 0
  FROM lesson_progress WHERE watched_seconds > 0
 GROUP BY user_id, course_slug, DATE(first_seen_at)
ON DUPLICATE KEY UPDATE seconds = seconds + VALUES(seconds);
