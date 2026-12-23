-- A credit is now used when the customer presses the Google button. Until
-- then a text is only kept for the visit that shows it.
--
-- Guarded so the migration can be re-run.

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pre_generated_reviews'
               AND COLUMN_NAME = 'held_until');
SET @sql := IF(@col = 0,
    'ALTER TABLE pre_generated_reviews ADD COLUMN held_until DATETIME NULL, ADD COLUMN held_by_session_id BIGINT UNSIGNED NULL',
    'SET @noop := 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Every press of the button looks up whether the visit is already paid for.
SET @idx := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wallet_transactions'
               AND INDEX_NAME = 'idx_wt_session');
SET @sql := IF(@idx = 0,
    'ALTER TABLE wallet_transactions ADD INDEX idx_wt_session (related_review_session_id)',
    'SET @noop := 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
