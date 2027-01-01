-- SP.learn · MySQL 8 / MariaDB 10.6+
-- Applied by: php database/install.php (database/migrations, in order)

CREATE TABLE IF NOT EXISTS users (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name          VARCHAR(120) NOT NULL,
    email         VARCHAR(190) NOT NULL,
    role          ENUM('student', 'teacher', 'admin') NOT NULL DEFAULT 'student',
    password_hash VARCHAR(255) NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per student and lesson.
-- position_seconds: where to resume; watched_seconds: video time actually played (seeking does not count).
CREATE TABLE IF NOT EXISTS lesson_progress (
    user_id          INT UNSIGNED NOT NULL,
    course_slug      VARCHAR(100) NOT NULL,
    lesson_id        VARCHAR(50)  NOT NULL,
    position_seconds DECIMAL(9,2) NOT NULL DEFAULT 0,
    duration_seconds DECIMAL(9,2) NULL,
    watched_seconds  INT UNSIGNED NOT NULL DEFAULT 0,
    completed_at     DATETIME NULL,
    first_seen_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, course_slug, lesson_id),
    KEY idx_progress_course (course_slug, lesson_id),
    CONSTRAINT fk_progress_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Personal notes linked to a moment of the video.
CREATE TABLE IF NOT EXISTS lesson_notes (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id      INT UNSIGNED NOT NULL,
    course_slug  VARCHAR(100) NOT NULL,
    lesson_id    VARCHAR(50)  NOT NULL,
    time_seconds INT UNSIGNED NOT NULL DEFAULT 0,
    body         TEXT NOT NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_notes_lesson (user_id, course_slug, lesson_id),
    CONSTRAINT fk_notes_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Player preferences, the same on every device.
CREATE TABLE IF NOT EXISTS user_preferences (
    user_id       INT UNSIGNED NOT NULL,
    volume        DECIMAL(3,2) NOT NULL DEFAULT 1.00,
    muted         TINYINT(1)   NOT NULL DEFAULT 0,
    playback_rate DECIMAL(3,2) NOT NULL DEFAULT 1.00,
    captions      TINYINT(1)   NOT NULL DEFAULT 0,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    CONSTRAINT fk_prefs_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
