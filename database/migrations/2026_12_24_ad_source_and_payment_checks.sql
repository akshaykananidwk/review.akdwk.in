-- Where a business came from, and whether each payment was credited.
--
-- clients and payment_transactions: the advertisement or campaign that
-- brought the sign-up or the payment. NULL means none was seen.
--
-- payment_transactions only:
--   gateway_status      what Razorpay said when an admin last asked about
--                       an order that was never credited here
--   gateway_checked_at  when that was
--   credit_error        set when money arrived but the credits could not
--                       be added, so the payment can be found and fixed
--
-- Guarded so the migration can be re-run.

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'clients'
               AND COLUMN_NAME = 'utm_source');
SET @sql := IF(@col = 0,
    'ALTER TABLE clients ADD COLUMN utm_source VARCHAR(100) NULL, ADD COLUMN utm_medium VARCHAR(100) NULL, ADD COLUMN utm_campaign VARCHAR(150) NULL, ADD COLUMN gclid VARCHAR(512) NULL, ADD COLUMN fbclid VARCHAR(512) NULL',
    'SET @noop := 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payment_transactions'
               AND COLUMN_NAME = 'utm_source');
SET @sql := IF(@col = 0,
    'ALTER TABLE payment_transactions ADD COLUMN utm_source VARCHAR(100) NULL, ADD COLUMN utm_medium VARCHAR(100) NULL, ADD COLUMN utm_campaign VARCHAR(150) NULL, ADD COLUMN gclid VARCHAR(512) NULL, ADD COLUMN fbclid VARCHAR(512) NULL',
    'SET @noop := 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payment_transactions'
               AND COLUMN_NAME = 'credit_error');
SET @sql := IF(@col = 0,
    'ALTER TABLE payment_transactions ADD COLUMN gateway_status VARCHAR(20) NULL, ADD COLUMN gateway_checked_at DATETIME NULL, ADD COLUMN credit_error VARCHAR(190) NULL',
    'SET @noop := 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
