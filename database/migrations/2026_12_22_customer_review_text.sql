-- The wording the customer actually took to Google.
--
-- Customers now write or edit the review themselves, so the ready text
-- reserved for the session is no longer proof of what they used. Without
-- this column the client dashboard would show words the customer never
-- chose.
--
-- Guarded so the migration can be re-run.

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'review_sessions'
               AND COLUMN_NAME = 'customer_review_text');
SET @sql := IF(@col = 0,
    'ALTER TABLE review_sessions ADD COLUMN customer_review_text TEXT NULL AFTER used_pre_generated_review_id',
    'SET @noop := 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
