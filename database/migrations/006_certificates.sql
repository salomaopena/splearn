-- Certificates of completion. The student's name, course title and workload are copied at issue time,
-- so a certificate stays the same even if the course or the account changes later.
-- code: random, public (certificate.php?c=CODE lets anyone check it); revoked_at: no longer valid.
CREATE TABLE IF NOT EXISTS certificates (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code          CHAR(12)     NOT NULL,
    user_id       INT UNSIGNED NOT NULL,
    course_slug   VARCHAR(100) NOT NULL,
    student_name  VARCHAR(120) NOT NULL,
    course_title  TEXT         NOT NULL,
    instructor    VARCHAR(120) NULL,
    hours         DECIMAL(6,1) NOT NULL DEFAULT 0,
    lessons       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    issued_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    revoked_at    DATETIME     NULL,
    revoked_by    INT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_certificates_code (code),
    UNIQUE KEY uq_certificates_user_course (user_id, course_slug),
    KEY idx_certificates_course (course_slug),
    CONSTRAINT fk_certificates_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
