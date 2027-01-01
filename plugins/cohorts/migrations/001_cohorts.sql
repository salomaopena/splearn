-- Class groups plugin. Recorded in `migrations` as "cohorts/001_cohorts.sql".
-- A student is in at most one group per course (uq_cohorts_member). The group's dates replace the course dates for its members.
CREATE TABLE IF NOT EXISTS cohorts_groups (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    course_slug  VARCHAR(100) NOT NULL,
    name         VARCHAR(80)  NOT NULL,
    starts       DATE         NOT NULL,
    ends         DATE         NOT NULL,
    mentor_id    INT UNSIGNED NULL,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_cohorts_course (course_slug),
    CONSTRAINT fk_cohorts_mentor FOREIGN KEY (mentor_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cohorts_members (
    group_id     INT UNSIGNED NOT NULL,
    course_slug  VARCHAR(100) NOT NULL,
    user_id      INT UNSIGNED NOT NULL,
    added_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (group_id, user_id),
    UNIQUE KEY uq_cohorts_member (course_slug, user_id),
    CONSTRAINT fk_cohorts_member_group FOREIGN KEY (group_id) REFERENCES cohorts_groups (id) ON DELETE CASCADE,
    CONSTRAINT fk_cohorts_member_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
