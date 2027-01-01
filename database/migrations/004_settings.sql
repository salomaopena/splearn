-- Settings changed by administrators in the interface (e.g. the active theme).
-- Values are text; config/*.php keeps the defaults.
CREATE TABLE IF NOT EXISTS settings (
    name       VARCHAR(64)  NOT NULL PRIMARY KEY,
    value      TEXT         NOT NULL,
    updated_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
