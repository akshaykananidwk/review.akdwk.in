-- Google review policy clean-up.
--
-- 1. The job that wrote ready-made reviews is gone, so its row goes too.
--    The record of its past runs stays in cron_job_runs.
-- 2. The Rs 99,999 Unlimited pack was never a real offer. It is switched
--    off, not deleted, because past payments point to it.
-- 3. Homepage texts that still hold the old standard wording get the new
--    one. Text the owner wrote is not touched.
--
-- Safe to run again.

DELETE FROM cron_jobs WHERE job_key = 'refill_buffer';

UPDATE payment_plans
SET is_active = 0, show_on_website = 0
WHERE price_inr = 99999 AND name LIKE '%Unlimited%';

UPDATE system_settings
SET setting_value = 'Make It Easy for Every Customer to Review You on Google.'
WHERE setting_key = 'landing_hero_headline'
  AND setting_value LIKE 'Get More 5-Star Google Reviews%';

UPDATE system_settings
SET setting_value = 'Put a QR standee on your counter. Customers scan it, write about their visit in their own words, and post it on Google.'
WHERE setting_key = 'landing_hero_subheadline'
  AND (setting_value LIKE 'AI-powered QR review system that helps%'
       OR setting_value LIKE 'AI-powered review collection for local businesses%');
