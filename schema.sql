-- schema.sql — PUP Maragondon CMS content store
-- Apply with:  php migrate.php
--
-- Page content stays a JSON document rather than being split across many tables.
-- The page shapes are heterogeneous (nested cards, faculty lists, per-year
-- document buckets) and are always read whole, never queried field by field, so
-- normalising them would mean rewriting every page template and the admin form
-- builder for no gain.

CREATE TABLE IF NOT EXISTS pages (
    page_key   VARCHAR(64)  NOT NULL,
    content    LONGTEXT     NOT NULL,
    -- Bumped on every save. cms-save.php requires the client's version to match,
    -- which is what stops two editors silently overwriting each other.
    version    INT UNSIGNED NOT NULL DEFAULT 1,
    updated_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    updated_by VARCHAR(128) NULL,
    PRIMARY KEY (page_key),
    CONSTRAINT chk_pages_json CHECK (JSON_VALID(content))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per save. Gives a full edit history and an audit trail of who changed
-- what and when, which the JSON files never had.
CREATE TABLE IF NOT EXISTS content_revisions (
    id       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    page_key VARCHAR(64)  NOT NULL,
    content  LONGTEXT     NOT NULL,
    version  INT UNSIGNED NOT NULL,
    saved_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    saved_by VARCHAR(128) NULL,
    note     VARCHAR(255) NULL,
    PRIMARY KEY (id),
    KEY idx_page_saved   (page_key, saved_at),
    KEY idx_page_version (page_key, version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Editor accounts. Replaces the single shared password in config.php, so that
-- pages.updated_by and content_revisions.saved_by name an actual person rather
-- than always reading "admin".
CREATE TABLE IF NOT EXISTS users (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username      VARCHAR(64)  NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    display_name  VARCHAR(128) NOT NULL,
    -- Disabling rather than deleting keeps a departed editor's name attached to
    -- the revisions they made.
    is_active     TINYINT(1)   NOT NULL DEFAULT 1,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_login_at DATETIME     NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Login rate limiting. Replaces data/login-attempts.json, which was rewritten in
-- full on every failed login and stored visitor IP addresses in the web root.
CREATE TABLE IF NOT EXISTS login_attempts (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ip           VARCHAR(45)  NOT NULL,   -- wide enough for IPv6
    username     VARCHAR(64)  NULL,
    success      TINYINT(1)   NOT NULL DEFAULT 0,
    attempted_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_attempts_ip   (ip, attempted_at),
    KEY idx_attempts_user (username, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Uploaded media. The files themselves stay on disk; only their metadata lives
-- here. Replaces globbing assets/uploads/ on every request and the recycle-bin
-- state that was kept in data/archive-meta.json.
CREATE TABLE IF NOT EXISTS media (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    -- Where the file is right now: under assets/uploads/<type>/ when live, or
    -- under assets/uploads/recycle/ once archived.
    path          VARCHAR(255) NOT NULL,
    filename      VARCHAR(255) NOT NULL,
    original_name VARCHAR(255) NULL,          -- the name the uploader's file had
    type          VARCHAR(16)  NOT NULL,      -- images | pdfs | videos
    mime          VARCHAR(128) NULL,
    size_bytes    BIGINT UNSIGNED NOT NULL DEFAULT 0,
    uploaded_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    uploaded_by   VARCHAR(64)  NULL,
    -- Non-null means the file is in the recycle bin. original_path records where
    -- a restore should put it back.
    archived_at   DATETIME     NULL,
    archived_by   VARCHAR(64)  NULL,
    original_path VARCHAR(255) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_media_path (path),
    KEY idx_media_live     (archived_at, type),
    KEY idx_media_filename (filename)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
