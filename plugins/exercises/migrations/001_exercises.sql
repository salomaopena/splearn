-- Code exercises plugin. Recorded in `migrations` as "exercises/001_exercises.sql".
-- Exercises run in the student's browser (sandboxed); the server keeps the exercise, the tests and each submission.
CREATE TABLE IF NOT EXISTS exercises_items (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    course_slug  VARCHAR(100) NOT NULL,
    lesson_id    VARCHAR(50)  NULL,
    title        VARCHAR(120) NOT NULL,
    lang         ENUM('html', 'js', 'python') NOT NULL,
    body         TEXT         NOT NULL,
    starter      MEDIUMTEXT   NOT NULL,
    tests        TEXT         NOT NULL,          -- JSON: [{name, type: expr|output, code|expect}]
    solution     MEDIUMTEXT   NULL,              -- shown to a student only after they pass
    position     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    published    TINYINT(1)   NOT NULL DEFAULT 0,
    created_by   INT UNSIGNED NULL,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_exercises_course (course_slug, published, position),
    CONSTRAINT fk_exercises_author FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exercises_submissions (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    exercise_id  INT UNSIGNED NOT NULL,
    user_id      INT UNSIGNED NOT NULL,
    code         MEDIUMTEXT   NOT NULL,
    passed       TINYINT(1)   NOT NULL DEFAULT 0,
    score        TINYINT UNSIGNED NOT NULL DEFAULT 0,  -- % of tests passed
    results      TEXT         NOT NULL,                -- JSON list of booleans, in test order
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_exercises_sub (exercise_id, user_id, created_at),
    KEY idx_exercises_user (user_id, created_at),
    CONSTRAINT fk_exercises_sub_item FOREIGN KEY (exercise_id) REFERENCES exercises_items (id) ON DELETE CASCADE,
    CONSTRAINT fk_exercises_sub_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
