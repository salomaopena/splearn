-- Enrollment of students in courses.
-- status: active = may follow the course; pending = asked to join a course with "enrollment": "approval".
-- Removing an enrollment keeps the student's progress (lesson_progress): enrolling again brings it back.
CREATE TABLE IF NOT EXISTS enrollments (
    user_id     INT UNSIGNED NOT NULL,
    course_slug VARCHAR(100) NOT NULL,
    status      ENUM('active', 'pending') NOT NULL DEFAULT 'active',
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    approved_at DATETIME NULL,
    approved_by INT UNSIGNED NULL,
    PRIMARY KEY (user_id, course_slug),
    KEY idx_enrollments_course (course_slug, status),
    CONSTRAINT fk_enrollments_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Before this migration every student could follow every course: whoever already started one keeps it.
INSERT IGNORE INTO enrollments (user_id, course_slug, status, created_at, approved_at)
SELECT user_id, course_slug, 'active', MIN(first_seen_at), MIN(first_seen_at)
  FROM lesson_progress
 GROUP BY user_id, course_slug;
