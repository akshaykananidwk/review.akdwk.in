# Smart Auto-Review Generation & Gating System

Core PHP + MySQL + AJAX implementation scaffold generated into this folder.

## Project Root

- `app/` application code (config, controllers, services, helpers, views)
- `public/` web root (set this as your AAPanel site directory)
- `database/` schema + seed SQL
- `cron/` buffer refill script

## Quick Start

1. Import `database/schema.sql`
2. Import `database/seed.sql`
3. Run every file in `database/migrations/` in date order
4. Update DB credentials in `app/config/database.php`
5. Update `APP_URL` in `app/config/config.php`
6. Set document root to `public/`
7. Create writable folders: `public/uploads/qr`, `public/uploads/standee`, `public/uploads/standee/generated`, `public/uploads/standee_templates`, `public/uploads/settings`, `public/uploads/sliders`
8. Open `public/register.php`

## Routes

- `register.php`
- `login.php`
- `forgot_password.php` — request OTP via WhatsApp
- `reset_password.php?token=...` — set new password
- `dashboard.php`
- `client_settings.php`
- `client_wallet.php` — Wallet history (sign-up bonus, top-ups, deductions)
- `standee_gallery.php` — Pick an admin-uploaded template and generate a branded standee PNG
- `standee_download.php` — One-time download after generation (internal redirect target)
- `review.php?t=<token>`
- `super_admin.php`

## Admin Panel

- `super_admin.php` — Dashboard
- `admin_businesses.php` — Manage Businesses
- `admin_wallet.php?client_id=ID` — Per-client wallet ledger + top-up
- `admin_category_facilities.php` — Categories & Facilities (full CRUD incl. delete)
- `admin_standee_templates.php` — Upload/manage blank standee background templates (PNG/JPG/WebP)
- `admin_reports.php` — Reports module (Today / This Week / This Month / Last 3 Months / Custom)
  - `?format=print&preset=...` opens the print-optimized version (browser → Save As PDF)
- `admin_global_settings.php` — Global Settings (incl. Sign-up Bonus, Price per Review) + WhatsApp gateway + Helpline
- `admin_audit.php` — Audit & Login Logs

The admin panel uses a unified persistent sidebar layout
(`app/views/admin/partials/layout_head.php` /
`layout_foot.php`) so menus stay visible across all pages. The client
panel mirrors the same structure via
`app/views/client/partials/layout_head.php` for a cohesive UI.

## Wallet & Sign-up Bonus

The system now runs on a pure wallet/credit model — there is no quota.

- Set **Price per Review** and **Sign-up Bonus Amount** in Global Settings.
- New registrations are auto-credited the sign-up bonus, which is logged
  in `wallet_transactions` (source `signup_bonus`).
- `price_per_review` credits are deducted when the customer presses the
  Google button, once per visit, with a `review_deduction` ledger entry.
  Opening, rating and refreshing are free (`ReviewDeliveryService`).
- Admin top-ups & deductions write `admin_topup` / `admin_deduct` entries
  with the responsible admin id captured.
- All movements are visible to the client at `/client_wallet.php` and to
  the admin at `/admin_wallet.php?client_id=ID`.

## Centralized Cron Scheduler

The application needs exactly **one** server cron, running every minute:

```
* * * * *  /usr/bin/php /path/to/project/cron/master.php >> /dev/null 2>&1
```

No CLI cron on the host? Hit the HTTP fallback every minute instead:
`/run_cron.php?key=<REFILL_CRON_SECRET>`.

The master tick executes every registered background task when due —
AI buffer refill, daily review summary report, subscription/payment-due
reminders, wallet low-balance reminders, the WhatsApp/email notification
queue, automatic backups and housekeeping. Everything is managed from
**Admin → Cron Settings**: status, last/next run, execution history with
per-run logs, enable/disable, Run Now, retry failed runs and master-cron
health monitoring. One-time install button creates `cron_jobs`,
`cron_job_runs` and `notification_queue` (or run
`database/migrations/2026_08_05_centralized_cron_scheduler.sql`).

**Adding a new scheduled task** (no new server cron, ever):

1. Create `app/cron_jobs/<Name>Job.php` with
   `run(PDO $pdo, CronLogger $log): string`.
2. Register it in `app/cron_jobs/registry.php` (key, class, schedule).

MySQL `GET_LOCK` guards the master tick and each job, so overlapping
ticks and duplicate executions are impossible. Runs are logged to
`cron_job_runs` and `storage/logs/cron_master.log`.

Queue messages (reminders, follow-ups, scheduled notifications) go
through `queueWhatsAppMessage()` in
`app/helpers/notification_queue_helper.php` — delivery, retries with
backoff and dedupe keys are handled by the queue job.

Legacy entries `cron/daily_review_summary.php` and
`cron/refill_buffer.php` still work but simply delegate to the
scheduler (the forced buffer-reset tool
`run_cron.php?key=…&force_reset=true[&client_id=N]` keeps its original
behaviour). Old per-task crontab lines can be removed.

## WhatsApp Gateway (bulk.akdwk.in)

Configured via Global Settings. Used by:

- Forgot Password OTP / reset link
- Admin "Send Test WhatsApp" tool
- Future notifications (`WhatsAppService::sendText` / `sendMedia`)

## Observability

Every entry point installs centralized error handling via
`app/config/config.php` → `app/config/bootstrap_app.php`:

- Uncaught exceptions, PHP warnings and fatal errors are logged and
  never rendered to end users in production. Users see only
  `Something went wrong. Reference: ERR-YYYYMMDD-XXXXXX`.
- `Logger` (`app/services/Logger.php`) writes JSON lines to
  `storage/logs/app-YYYY-MM-DD.log` and persists warning-and-above to
  `system_event_logs`, tagged by channel (`auth`, `security`, `payment`,
  `wallet`, `ai`, `whatsapp`, `api`, `cron`, `update`).
- Secrets are redacted before anything is written; the logger never
  throws, so a logging failure cannot break a request.

Look up an incident a user reported:

```
grep 'ERR-20260813-A1B2C3' storage/logs/app-*.log
-- or --
SELECT * FROM system_event_logs WHERE reference_id = 'ERR-20260813-A1B2C3';
```

## Rate limiting

`rateLimitHit($action, $identifier, $limit, $windowSeconds)` in
`app/helpers/rate_limit_helper.php` is a sliding-window limiter backed by
`rate_limit_buckets`. Applied to login (per email + per IP),
registration, the public review flow (per session + per IP + per QR) and
the POS invite API (per key hour/day + per IP). It fails open and logs
CRITICAL if the table is unavailable, so a limiter outage cannot take the
site down.

## Testing

```
php tests/run.php              # all suites
php tests/run.php p0           # one suite
```

`*_test.php` are pure-logic and source-structure regression guards that
run anywhere. `*_db_test.php` are integration tests that **skip** unless
`TEST_DB_*` environment variables point at a throwaway database:

```
TEST_DB_HOST=127.0.0.1 TEST_DB_NAME=krs_test TEST_DB_USER=root \
TEST_DB_PASSWORD=secret php tests/run.php
```

Never point `TEST_DB_*` at production — the integration suite creates and
drops its own tables.

## SEO & Public Landing

- `public/index.php` carries full on-page SEO: meta title/description/
  keywords (override via `seo_title`, `seo_description`, `seo_keywords`
  settings), canonical, Open Graph/Twitter cards, geo tags and JSON-LD
  (SoftwareApplication + Organization + FAQPage).
- Visible FAQ section is driven by the `landing_faqs` JSON setting
  (defaults included); the promo strip by `landing_offer_enabled` /
  `landing_offer_text`.
- The list of functions on the home page comes from
  `app/helpers/site_features.php`. The number shown is counted from that
  list, so add a function there when the software gets a new one.
- A testimonial appears only with `"confirmed": true` in the
  `landing_testimonials` JSON.
- The 3D shop counter is `public/assets/scene3d.js` (plain WebGL, no
  library). It loads after everything else; phones that cannot show it keep
  the still picture. After changing the scene, make the pictures again:
  `node tools/render_3d_images.js <site url> public/assets/3d`.
- Fonts are served from `public/assets/fonts/`, never from a font service.

## Reports (Admin > Reports)

One page with everything: visitors, QR scans, sources, Google searches, every
business, income, and whom to call. `ReportService` does the counting.

- **Visitors.** The browser reports each opened page to `public/seen.php`;
  `VisitService` names the source and stores one row in `site_visits`. No cookie
  and no IP address. Refreshes, robots and the logged-in admin are left out.
  Rows are kept for 25 months.
- **Own links.** `?utm_source=whatsapp`, `instagram`, `facebook`, `youtube`, `gbp`
  or `card` shows up under that name. `clients.signup_source` keeps the source of
  a new business (same phone, same day).
- **Scans.** A refresh is one more scan but not another person. Finished days are
  added up once in `scan_days`; it can be emptied at any time and fills itself
  again from `review_sessions`.
- **Google searches** come from Search Console (`SearchConsoleService`). The
  owner uploads a service account key on the page; it is stored in
  `system_settings` as `search_console_key` and never shown again. Answers are
  kept for six hours in `storage/cache`.

## Ready Review Texts

A text that is shown is kept for that visit for 30 minutes, and the same
browser gets it again after a refresh. It is used up when the customer presses
the Google button; otherwise it goes to a later customer.

Ten free texts are kept ready per business. They are topped up right after
every delivery, once the customer has the answer, and by the scheduled job.
When none is left, one is written while the customer waits (at most about
eight seconds); if the AI does not answer either, the box stays empty and the
customer writes in their own words.

## Sign-up, Login and the Security Code

- Sign-up is two short steps. The answer is sent as soon as the account is
  saved; the WhatsApp welcome and the AI reviews follow after it.
- The owner may paste a Google Maps link, a Place ID, or choose to add the
  link later. Until then the QR code opens the shop on Google Maps.
- The security code (captcha) appears only for the fourth OTP request in a
  day, for an address that looks automated
  (`app/helpers/bot_email_helper.php`), and for the sixth new account from
  one network in an hour. Review pages never show one.
- `public/robots.txt` + `public/sitemap.php` (submit the sitemap URL in
  Google Search Console).

## Pricing model (paid platform)

The platform is paid from day one. A new business registers, recharges
their wallet, and one credit is consumed per press of the Google button. There is
no free tier and no location-based free offer — the Devbhumi Dwarka
offer and its `special_district_*` settings were removed in
`2026_11_18_platform_is_paid_remove_free_offers.sql`.

Registration still captures City + District (migration
`2026_08_05_client_city_district.sql`) as business data; it no longer
grants anything.

Two settings control what, if anything, a new business is given, both in
Admin → Global Settings and both **0 by default**:

| Setting | Default | Effect |
|---|---|---|
| `signup_subscription_trial_days` | `0` | Free platform days on registration. 0 = must recharge before the QR works. |
| `signup_bonus_amount` | `0` | Wallet credits auto-granted on registration. |

The landing page reads both. With the defaults it advertises no free
period at all; set a trial and the offer banner, the hero strip and the
FAQ all describe it automatically via `humanValidityPeriod()`. The
public copy is generated from the settings precisely so it can never
promise more than the product gives — the earlier hard-coded wording
advertised a three-year offer and a three-month trial while the settings
said otherwise.

## GitHub Auto Update System

`admin_system_update.php` (Admin → System Update) deploys the app straight
from GitHub — no more ZIP uploads.

**One-time setup**

1. Open Admin → System Update and click **Install Update System** (creates
   `system_updates`, `system_update_backups`, `system_migrations` — or run
   `database/migrations/2026_08_04_github_auto_update_system.sql` manually).
2. Save the GitHub repository (`owner/name`), branch and a Personal Access
   Token with `repo` read access. The token is write-only (never displayed).

**How it works**

- **Check for Update** compares the recorded commit with the branch head and
  shows version, commit hash/message/author/date, changed files and release
  notes — or "Already Up To Date".
- **Update Now** runs automatically with a live progress bar:
  backup (code ZIP + DB dump) → download zipball → verify (zip-slip guard,
  required files, `php -l` syntax check) → deploy (atomic per-file swap) →
  run new `database/migrations/*.sql` → finalize (permissions, OPcache +
  cache clear, version record).
- **Safety**: any failure after deploy triggers an automatic rollback of both
  code and database from the pre-update backup. Manual rollback to any stored
  backup is available in Backup History.
- **Rollback in short steps** (`app/services/DatabaseRestorer.php`): the backup is
  first copied into new tables, a few seconds per request, while the live
  tables stay untouched. Then all tables are exchanged in one atomic `RENAME`
  and the code is restored. A request that the web server cuts off is simply
  repeated, and an interrupted rollback shows a **Continue Rollback** button.
  Everything saved after the backup is lost. Files that an update had added
  since are moved to `storage/rolled_back/<number>/`.
- **Never touched** by update, backup or rollback: `.env`,
  `app/config/config.php`, `public/uploads/`, `storage/` (logs/backups),
  `public/.well-known/`.
- Version comes from the repo root `VERSION` file; update/rollback/backup
  history and per-step logs are stored in the DB and `storage/logs/updater.log`.
- Migrations already on disk are baselined as applied on first use; only
  migration files added by future updates are executed (tracked in
  `system_migrations`).

## Notes

- QR codes are made on this server (`app/services/QrEncoder.php`). `phpqrcode`
  and api.qrserver.com are only used if that is impossible (no GD).
- Standee uses TrueType fonts for big readable headings; drop a TTF into
  `public/lib/fonts/` if your server has no system fonts.
- Public review page footer is dynamic — Powered by + Helpline are
  driven by Global Settings.
