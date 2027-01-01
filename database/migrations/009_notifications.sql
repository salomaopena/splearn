-- Notifications inside the platform (bell in the top bar) and by e-mail (includes/notifications.php).
-- users.lang: language of the e-mails sent to the user (set at sign-in and on the profile page).
-- users.notify_email: 0 = the user turned notification e-mails off (password e-mails are always sent).
ALTER TABLE users
    ADD COLUMN lang         VARCHAR(10) NULL AFTER role,
    ADD COLUMN notify_email TINYINT(1)  NOT NULL DEFAULT 1 AFTER lang;

-- type: a key such as enroll_approved; params: JSON for the text (course title, names...); link: path inside the site.
CREATE TABLE IF NOT EXISTS notifications (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     INT UNSIGNED NOT NULL,
    type        VARCHAR(60)  NOT NULL,
    params      TEXT         NOT NULL,
    link        VARCHAR(255) NULL,
    read_at     DATETIME     NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_notifications_user (user_id, read_at, id),
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
