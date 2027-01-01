-- Class questions plugin. Recorded in `migrations` as "discussion/001_discussion.sql".
-- A question has parent_id NULL; its answers point to it. A deleted post keeps its place (deleted_at) so the thread stays readable.
CREATE TABLE IF NOT EXISTS discussion_posts (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    course_slug   VARCHAR(100) NOT NULL,
    lesson_id     VARCHAR(40)  NOT NULL,
    user_id       INT UNSIGNED NULL,
    parent_id     INT UNSIGNED NULL,
    time_seconds  INT UNSIGNED NOT NULL DEFAULT 0,
    body          TEXT         NOT NULL,
    accepted      TINYINT(1)   NOT NULL DEFAULT 0,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at    DATETIME     NULL,
    PRIMARY KEY (id),
    KEY idx_discussion_lesson (course_slug, lesson_id, parent_id),
    KEY idx_discussion_user (user_id, created_at),
    CONSTRAINT fk_discussion_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_discussion_parent FOREIGN KEY (parent_id) REFERENCES discussion_posts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
