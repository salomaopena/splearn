-- Plugins switched on by an administrator. Plugin code lives in plugins/<id>/; their tables come from
-- plugins/<id>/migrations and are recorded in `migrations` as "<id>/<file>".
-- Disabling a plugin only sets enabled = 0: its data stays.
CREATE TABLE IF NOT EXISTS plugins (
    id         VARCHAR(40)  NOT NULL PRIMARY KEY,
    enabled    TINYINT(1)   NOT NULL DEFAULT 0,
    version    VARCHAR(20)  NOT NULL,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
