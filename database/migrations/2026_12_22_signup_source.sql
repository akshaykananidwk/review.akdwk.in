-- Which review page brought a new sign-up.
--
-- The review page footer links to registration with the id of that business.
-- NULL means the account did not come through such a link, which is also
-- true of every account created before this column existed.
--
-- No foreign key on purpose: deleting the introducing business should not
-- erase the fact that the sign-up came from a review page.
--
-- Guarded so the migration can be re-run.

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'clients'
               AND COLUMN_NAME = 'referred_by_client_id');
SET @sql := IF(@col = 0,
    'ALTER TABLE clients ADD COLUMN referred_by_client_id BIGINT UNSIGNED NULL',
    'SET @noop := 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
