-- Launch readiness: indexes for the public pages, and the settings the
-- new legal and analytics pages read.
--
-- review_sessions had no index beyond its primary key and two foreign
-- keys. Every homepage visit ran two COUNT(*) over it, and the dashboard
-- funnel panel runs six more per load — all full scans on a table that
-- gains a row for every QR scan. The homepage now caches its counters,
-- but the recompute and the dashboard still need these.
--
-- Guarded so the migration can be re-run: MySQL has no
-- CREATE INDEX IF NOT EXISTS, so each one is created only when
-- information_schema says it is absent.

SET @idx := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'review_sessions'
               AND INDEX_NAME = 'idx_rs_flow_rating_created');
SET @sql := IF(@idx = 0,
    'CREATE INDEX idx_rs_flow_rating_created ON review_sessions (flow_type, customer_rating, created_at)',
    'SET @noop := 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'review_sessions'
               AND INDEX_NAME = 'idx_rs_client_created');
SET @sql := IF(@idx = 0,
    'CREATE INDEX idx_rs_client_created ON review_sessions (client_id, created_at)',
    'SET @noop := 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- clients.is_active is counted on every homepage visit and listed on
-- every admin page.
SET @idx := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'clients'
               AND INDEX_NAME = 'idx_clients_active');
SET @sql := IF(@idx = 0,
    'CREATE INDEX idx_clients_active ON clients (is_active)',
    'SET @noop := 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- --------------------------------------------------------------------
-- Settings used by the new pages. Inserted blank so they appear in
-- Global Settings; the Privacy and Terms pages show a warning banner
-- until the legal details are filled in.
-- --------------------------------------------------------------------
INSERT IGNORE INTO system_settings (setting_key, setting_value, value_type, is_encrypted) VALUES
  ('legal_company_name',       '',                'string', 0),
  ('legal_contact_email',      '',                'string', 0),
  ('legal_address',            '',                'string', 0),
  ('legal_jurisdiction',       'Gujarat, India',  'string', 0),
  ('ga4_measurement_id',       '',                'string', 0),
  ('google_site_verification', '',                'string', 0),
  ('seo_social_image',         '',                'string', 0),
  ('landing_counter_cache',    '',                'json',   0);
