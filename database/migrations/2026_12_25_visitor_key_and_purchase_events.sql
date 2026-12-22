-- 1. review_sessions.visitor_key: a random name for the visitor browser,
--    so a second press on Post on Google for the same business is not
--    charged again.
-- 2. purchase_events: paid orders to report to Google Analytics and Meta
--    from the server. A row exists only for a customer who had accepted
--    cookies. context_json is emptied once the event is sent.
--
-- Guarded so the migration can be re-run.

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'review_sessions'
               AND COLUMN_NAME = 'visitor_key');
SET @sql := IF(@col = 0,
    'ALTER TABLE review_sessions ADD COLUMN visitor_key CHAR(32) NULL, ADD INDEX idx_rs_client_visitor (client_id, visitor_key)',
    'SET @noop := 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS purchase_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id VARCHAR(120) NOT NULL,
    client_id BIGINT UNSIGNED NOT NULL,
    item_id VARCHAR(60) NOT NULL,
    item_name VARCHAR(150) NOT NULL,
    amount_inr INT UNSIGNED NOT NULL,
    context_json TEXT NULL,
    ga_status ENUM('pending','sent','failed','off') NOT NULL DEFAULT 'off',
    meta_status ENUM('pending','sent','failed','off') NOT NULL DEFAULT 'off',
    paid_at DATETIME NULL,
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    next_attempt_at DATETIME NULL,
    last_error VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_pe_order (order_id),
    KEY idx_pe_due (paid_at, next_attempt_at),
    CONSTRAINT fk_pe_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;
