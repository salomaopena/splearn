-- Phone alerts plugin. Recorded in `migrations` as "messaging/001_messaging.sql".
-- messaging_links: where a user gets their alerts (Telegram chat id or WhatsApp number), one row per channel.
-- messaging_codes: short-lived codes that prove the chat or number belongs to the user. Only their SHA-256 is kept.
CREATE TABLE IF NOT EXISTS messaging_links (
    user_id     INT UNSIGNED NOT NULL,
    channel     VARCHAR(16)  NOT NULL,
    address     VARCHAR(64)  NOT NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, channel),
    KEY idx_messaging_address (channel, address),
    CONSTRAINT fk_messaging_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS messaging_codes (
    code_hash   CHAR(64)     NOT NULL,
    user_id     INT UNSIGNED NOT NULL,
    channel     VARCHAR(16)  NOT NULL,
    address     VARCHAR(64)  NULL,
    attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
    expires_at  DATETIME     NOT NULL,
    PRIMARY KEY (code_hash),
    KEY idx_messaging_code_user (user_id, channel),
    CONSTRAINT fk_messaging_code_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
