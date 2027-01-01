-- Glossary plugin. Recorded in `migrations` as "glossary/001_glossary.sql".
CREATE TABLE IF NOT EXISTS glossary_terms (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    course_slug VARCHAR(100) NOT NULL,
    term        VARCHAR(120) NOT NULL,
    definition  TEXT NOT NULL,
    created_by  INT UNSIGNED NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_glossary_term (course_slug, term),
    CONSTRAINT fk_glossary_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
