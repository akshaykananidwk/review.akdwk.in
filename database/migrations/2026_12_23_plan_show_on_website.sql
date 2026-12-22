-- A recharge pack can be kept off the public homepage while clients can
-- still buy it from their own Recharge page.
--
-- Every existing pack stays visible, so this changes nothing by itself.
--
-- Guarded so the migration can be re-run.

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payment_plans'
               AND COLUMN_NAME = 'show_on_website');
SET @sql := IF(@col = 0,
    'ALTER TABLE payment_plans ADD COLUMN show_on_website TINYINT(1) NOT NULL DEFAULT 1 AFTER is_active',
    'SET @noop := 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
