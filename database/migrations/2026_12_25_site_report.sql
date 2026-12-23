-- The complete report needs to know who opens the website and from where.
-- One row per page opened. No IP address and no cookie: visitor_key is a
-- code that changes every day and cannot be turned back into a person.
--
-- Guarded so the migration can be re-run.

CREATE TABLE IF NOT EXISTS site_visits (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    visitor_key CHAR(16) NOT NULL,
    path VARCHAR(80) NOT NULL,
    source VARCHAR(40) NOT NULL,
    detail VARCHAR(100) NULL,
    is_entry TINYINT(1) NOT NULL DEFAULT 0,
    device ENUM('mobile','desktop','tablet','unknown') NOT NULL DEFAULT 'unknown',
    KEY idx_sv_created (created_at),
    KEY idx_sv_visitor (visitor_key, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Scans of finished days, added up once per business. The report then only
-- has to count the last two days, however many years there are.
CREATE TABLE IF NOT EXISTS scan_days (
    day DATE NOT NULL,
    client_id BIGINT UNSIGNED NOT NULL,
    scans INT UNSIGNED NOT NULL,
    people INT UNSIGNED NOT NULL,
    presses INT UNSIGNED NOT NULL,
    pressed INT UNSIGNED NOT NULL,
    star5 INT UNSIGNED NOT NULL,
    star4 INT UNSIGNED NOT NULL,
    star3 INT UNSIGNED NOT NULL,
    star2 INT UNSIGNED NOT NULL,
    star1 INT UNSIGNED NOT NULL,
    PRIMARY KEY (day, client_id),
    CONSTRAINT fk_scan_days_client FOREIGN KEY (client_id) REFERENCES clients (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Where a business came from when it registered.
SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'clients'
               AND COLUMN_NAME = 'signup_source');
SET @sql := IF(@col = 0,
    'ALTER TABLE clients ADD COLUMN signup_source VARCHAR(40) NULL',
    'SET @noop := 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- The report reads scans by date for all businesses at once.
SET @idx := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'review_sessions'
               AND INDEX_NAME = 'idx_rs_created');
SET @sql := IF(@idx = 0,
    'ALTER TABLE review_sessions ADD INDEX idx_rs_created (created_at)',
    'SET @noop := 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
