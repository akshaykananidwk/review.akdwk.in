-- The visible security code now appears only for repeated OTP requests or
-- for an email address that looks automated. It used to appear on login
-- after failed attempts as well; that mode stays available in Global
-- Settings, but is no longer the normal one.

UPDATE system_settings
SET setting_value = 'off', updated_at = NOW()
WHERE setting_key = 'captcha_login_mode' AND setting_value = 'after_failures';
