-- Quiz attempts (quizzes live in courses/<slug>/course.json, see includes/quiz.php).
-- answers: what the student chose, as JSON; correct: {question id: true/false}; score: 0 to 100.
-- Every attempt is kept; the best one counts.
CREATE TABLE IF NOT EXISTS quiz_attempts (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id       INT UNSIGNED NOT NULL,
    course_slug   VARCHAR(100) NOT NULL,
    quiz_id       VARCHAR(40)  NOT NULL,
    answers       TEXT         NOT NULL,
    correct       TEXT         NOT NULL,
    score         DECIMAL(4,1) NOT NULL DEFAULT 0,
    passed        TINYINT(1)   NOT NULL DEFAULT 0,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_quiz_attempts_user (user_id, course_slug, quiz_id),
    KEY idx_quiz_attempts_course (course_slug, quiz_id),
    CONSTRAINT fk_quiz_attempts_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
