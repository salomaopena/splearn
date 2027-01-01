-- Exam mode: per exercise. The server keeps when each student started and what the browser reported while they worked.
ALTER TABLE exercises_items ADD COLUMN exam TINYINT(1) NOT NULL DEFAULT 0 AFTER published;

ALTER TABLE exercises_submissions
    ADD COLUMN explanation TEXT NULL,          -- "explain your code", exam mode only
    ADD COLUMN signals     TEXT NULL;          -- JSON snapshot {seconds, pastes, leaves, typed, starter}

CREATE TABLE IF NOT EXISTS exercises_exam (
    exercise_id  INT UNSIGNED NOT NULL,
    user_id      INT UNSIGNED NOT NULL,
    started_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    pastes       INT UNSIGNED NOT NULL DEFAULT 0,  -- blocked paste / drop attempts
    leaves       INT UNSIGNED NOT NULL DEFAULT 0,  -- times the page lost focus
    typed        INT UNSIGNED NOT NULL DEFAULT 0,  -- characters typed in the editor
    PRIMARY KEY (exercise_id, user_id),
    CONSTRAINT fk_exercises_exam_item FOREIGN KEY (exercise_id) REFERENCES exercises_items (id) ON DELETE CASCADE,
    CONSTRAINT fk_exercises_exam_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
