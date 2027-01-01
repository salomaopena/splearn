-- CTF challenges plugin. Recorded in `migrations` as "ctf/001_ctf.sql".
-- Flags are never stored: only an HMAC (key in storage/ctf.key). Wrong answers are counted, not kept.
CREATE TABLE IF NOT EXISTS ctf_challenges (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    course_slug  VARCHAR(100) NOT NULL,
    title        VARCHAR(120) NOT NULL,
    category     VARCHAR(40)  NOT NULL DEFAULT '',
    body         TEXT         NOT NULL,
    lab_url      VARCHAR(255) NULL,
    points       SMALLINT UNSIGNED NOT NULL DEFAULT 100,
    flag_hash    CHAR(64)     NOT NULL,
    position     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    published    TINYINT(1)   NOT NULL DEFAULT 0,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_ctf_course (course_slug, published, position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ctf_hints (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    challenge_id  INT UNSIGNED NOT NULL,
    body          TEXT         NOT NULL,
    cost          SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    position      TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_ctf_hint (challenge_id, position),
    CONSTRAINT fk_ctf_hint_challenge FOREIGN KEY (challenge_id) REFERENCES ctf_challenges (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ctf_unlocks (
    user_id     INT UNSIGNED NOT NULL,
    hint_id     INT UNSIGNED NOT NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, hint_id),
    CONSTRAINT fk_ctf_unlock_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_ctf_unlock_hint FOREIGN KEY (hint_id) REFERENCES ctf_hints (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ctf_solves (
    user_id       INT UNSIGNED NOT NULL,
    challenge_id  INT UNSIGNED NOT NULL,
    points        SMALLINT UNSIGNED NOT NULL,
    solved_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, challenge_id),
    KEY idx_ctf_solve_challenge (challenge_id, solved_at),
    CONSTRAINT fk_ctf_solve_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_ctf_solve_challenge FOREIGN KEY (challenge_id) REFERENCES ctf_challenges (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per wrong answer (no text), for the try limit. Rows older than a day are removed.
CREATE TABLE IF NOT EXISTS ctf_misses (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id       INT UNSIGNED NOT NULL,
    challenge_id  INT UNSIGNED NOT NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_ctf_miss (user_id, created_at),
    CONSTRAINT fk_ctf_miss_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_ctf_miss_challenge FOREIGN KEY (challenge_id) REFERENCES ctf_challenges (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Students who prefer not to appear on the scoreboard.
CREATE TABLE IF NOT EXISTS ctf_hidden (
    user_id  INT UNSIGNED NOT NULL,
    PRIMARY KEY (user_id),
    CONSTRAINT fk_ctf_hidden_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
