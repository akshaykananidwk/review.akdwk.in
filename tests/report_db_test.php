<?php
declare(strict_types=1);

/** Admin > Reports against a real database: every figure checked by hand. */

require_once TestRunner::path('app/config/config.php');
require_once TestRunner::path('app/services/ReportService.php');
require_once TestRunner::path('app/services/SearchConsoleService.php');

$pdo = TestRunner::db();
if ($pdo === null) {
    TestRunner::skip('report: visitors, scans, sources and lists', 'set TEST_DB_* to run integration tests');
    return;
}
$tables = ['scan_days', 'site_visits', 'internal_feedback', 'review_sessions', 'wallet_transactions', 'payment_transactions', 'subscription_orders', 'payment_plans', 'subscription_plans', 'ak_daily_visits', 'clients', 'business_categories', 'system_settings'];
$clear = static function () use ($pdo, $tables): void {
    foreach ($tables as $t) {
        $pdo->exec("DROP TABLE IF EXISTS {$t}");
    }
};
$clear();
$pdo->exec("SET time_zone = '+05:30'");
foreach ([
    'business_categories (id BIGINT UNSIGNED PRIMARY KEY, category_name VARCHAR(80))',
    'system_settings (id INT AUTO_INCREMENT PRIMARY KEY, setting_key VARCHAR(100) UNIQUE, setting_value TEXT, value_type VARCHAR(20), updated_by_admin_id BIGINT NULL, created_at DATETIME, updated_at DATETIME)',
    'clients (id BIGINT UNSIGNED PRIMARY KEY, business_name VARCHAR(180), mobile VARCHAR(20), city VARCHAR(100), wallet_balance INT, subscription_valid_until DATE NULL, is_active TINYINT, category_id BIGINT UNSIGNED, reseller_id BIGINT UNSIGNED NULL, created_at DATETIME)',
    "review_sessions (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, client_id BIGINT UNSIGNED, customer_rating TINYINT NULL, flow_type ENUM('pending','internal_feedback','google_redirect') DEFAULT 'pending', ip_address VARCHAR(45), user_agent TEXT, created_at DATETIME, completed_at DATETIME NULL)",
    'internal_feedback (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, client_id BIGINT UNSIGNED, created_at DATETIME)',
    "wallet_transactions (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, client_id BIGINT UNSIGNED, txn_type ENUM('credit','debit'), amount INT, source VARCHAR(40), created_at DATETIME)",
    'payment_plans (id BIGINT UNSIGNED PRIMARY KEY, name VARCHAR(80))',
    'subscription_plans (id BIGINT UNSIGNED PRIMARY KEY, name VARCHAR(80))',
    "payment_transactions (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, client_id BIGINT UNSIGNED, plan_id BIGINT UNSIGNED NULL, amount_inr INT, status ENUM('created','paid','failed','refunded','cancelled'), paid_at DATETIME NULL, created_at DATETIME, updated_at DATETIME)",
    "subscription_orders (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, client_id BIGINT UNSIGNED, subscription_plan_id BIGINT UNSIGNED NULL, amount_inr INT, status ENUM('created','paid','failed'), paid_at DATETIME NULL, created_at DATETIME, updated_at DATETIME)",
    'ak_daily_visits (visit_date DATE PRIMARY KEY, visits INT)',
] as $table) {
    $pdo->exec("CREATE TABLE {$table} ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
$migration = preg_replace('/^--.*$/m', '', TestRunner::source('database/migrations/2026_12_25_site_report.sql'));
foreach ([1, 2] as $round) {
    foreach (array_filter(array_map('trim', explode(';', $migration))) as $statement) {
        $pdo->query($statement)->closeCursor();
    }
}
TestRunner::same('the migration can be repeated', 3, (int)$pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND ((TABLE_NAME = 'clients' AND COLUMN_NAME = 'signup_source') OR (TABLE_NAME = 'scan_days' AND COLUMN_NAME = 'people') OR (TABLE_NAME = 'site_visits' AND COLUMN_NAME = 'visitor_key'))")->fetchColumn());

// It is 24 December, 3 in the afternoon.
$now = new DateTimeImmutable('2026-12-24 15:00:00');
$pdo->exec("INSERT INTO business_categories VALUES (1, 'Hotel')");
$pdo->exec("INSERT INTO clients VALUES
    (1, 'Busy',   '111', 'Dwarka', 500, '2027-06-01', 1, 1, NULL, '2026-05-01 10:00:00', NULL),
    (2, 'Quiet',  '222', 'Rajkot', 3,   '2027-06-01', 1, 1, NULL, '2026-05-02 10:00:00', NULL),
    (3, 'NewOne', '333', 'Dwarka', 0,   NULL,         1, 1, NULL, '2026-12-24 09:00:00', 'WhatsApp'),
    (4, 'Agent',  '444', 'Dwarka', 90,  '2026-12-28', 1, 1, 7,    '2026-12-20 09:00:00', NULL)");
$scan = $pdo->prepare('INSERT INTO review_sessions (client_id, customer_rating, flow_type, ip_address, user_agent, created_at, completed_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
$phone = 'Mozilla/5.0 (Linux; Android 14) Mobile';
// One phone refreshes three times, rates once and presses Google.
$scan->execute([1, null, 'pending', '1.1.1.1', $phone, '2026-12-24 10:00:00', null]);
$scan->execute([1, null, 'pending', '1.1.1.1', $phone, '2026-12-24 10:01:00', null]);
$scan->execute([1, 5, 'google_redirect', '1.1.1.1', $phone, '2026-12-24 10:02:00', '2026-12-24 10:03:00']);
$scan->execute([1, 2, 'internal_feedback', '2.2.2.2', $phone, '2026-12-24 11:00:00', '2026-12-24 11:01:00']);
$scan->execute([1, null, 'pending', '3.3.3.3', 'WhatsApp/2.23.20.0 A', '2026-12-24 11:05:00', null]);
// Yesterday: one before three o'clock, one after.
$scan->execute([1, 4, 'google_redirect', '1.1.1.1', $phone, '2026-12-23 10:00:00', null]);
$scan->execute([1, 5, 'google_redirect', '4.4.4.4', $phone, '2026-12-23 20:00:00', '2026-12-23 20:01:00']);
$scan->execute([2, 5, 'google_redirect', '1.1.1.1', $phone, '2026-11-02 12:00:00', '2026-11-02 12:01:00']);
$pdo->exec("INSERT INTO internal_feedback (client_id, created_at) VALUES (1, '2026-12-24 11:01:00')");
$pdo->exec("INSERT INTO wallet_transactions (client_id, txn_type, amount, source, created_at) VALUES
    (1, 'debit', 1, 'review_deduction', '2026-12-24 10:03:00'), (1, 'debit', 1, 'review_deduction', '2026-12-23 20:01:00'),
    (1, 'debit', 50, 'admin_deduct', '2026-12-24 10:03:00'), (1, 'credit', 100, 'payment_gateway', '2026-12-24 09:00:00')");
$pdo->exec("INSERT INTO payment_plans VALUES (1, 'Starter')");
$pdo->exec("INSERT INTO payment_transactions (client_id, plan_id, amount_inr, status, paid_at, created_at, updated_at) VALUES
    (1, 1, 999, 'paid', '2026-12-24 09:00:00', '2026-12-24 08:59:00', '2026-12-24 09:00:00'),
    (1, 1, 999, 'created', NULL, '2026-12-24 08:00:00', '2026-12-24 08:00:00'),
    (3, 1, 499, 'created', NULL, '2026-12-24 09:30:00', '2026-12-24 09:30:00')");
$pdo->exec("INSERT INTO subscription_orders (client_id, amount_inr, status, paid_at, created_at, updated_at) VALUES (4, 300, 'paid', '2026-12-20 09:10:00', '2026-12-20 09:00:00', '2026-12-20 09:10:00')");
$pdo->exec("INSERT INTO site_visits (created_at, visitor_key, path, source, detail, is_entry, device) VALUES
    ('2026-12-24 08:00:00', 'a', '/', 'WhatsApp', 'diwali', 1, 'mobile'), ('2026-12-24 08:01:00', 'a', '/register.php', 'WhatsApp', NULL, 0, 'mobile'),
    ('2026-12-24 09:00:00', 'b', '/', 'Google search', NULL, 1, 'desktop'), ('2026-12-23 09:00:00', 'c', '/', 'WhatsApp', NULL, 1, 'mobile')");
$pdo->exec("INSERT INTO ak_daily_visits VALUES ('2026-12-01', 40), ('2026-12-23', 99), ('2026-10-01', 5)");

$report = new ReportService($pdo, $now);
$today = $report->period('today');
$figures = $report->headline($today['from'], $today['to']);
TestRunner::same('today: scans, people and the Google button', [4, 2, 1], [$figures['scans'], $figures['people'], $figures['google']]);
TestRunner::same('today: visitors, page views, feedback, new businesses, income', [2, 3, 1, 1, 999], [$figures['visitors'], $figures['views'], $figures['feedback'], $figures['businesses'], $figures['income']]);
$before = $report->headline($today['before_from'], $today['before_to']);
TestRunner::same('yesterday until three o\'clock has one scan, not two', 1, $before['scans']);

$glance = array_map(static fn(array $g): array => [$g['figures']['scans'], $g['figures']['income']], $report->atAGlance());
TestRunner::same('side by side', ['today' => [4, 999], 'yesterday' => [2, 0], 'week' => [6, 1299], '30days' => [6, 1299], 'month' => [6, 1299], 'year' => [7, 1299], 'all' => [7, 1299]], $glance);

$qr = $report->qr($today['from'], $today['to']);
TestRunner::same('the steps count people, not refreshes', ['people' => 2, 'rated' => 2, 'happy' => 1, 'google' => 1], $qr['steps']);
TestRunner::same('stars', [5 => 1, 4 => 0, 3 => 0, 2 => 1, 1 => 0], $qr['stars']);
TestRunner::same('time of day and weekday (Thursday)', [3, 1, 4], [$qr['hours'][10], $qr['hours'][11], $qr['weekdays'][3]]);

$hours = $report->timeline($today['from'], $today['to']);
TestRunner::same('hour by hour until now', ['hour', 15, 3, 0], [$hours['unit'], count($hours['rows']), $hours['rows']['2026-12-24 10']['scans'], $hours['rows']['2026-12-24 12']['scans']]);
$year = $report->period('year');
$months = $report->timeline($year['from'], $year['to']);
TestRunner::same('month by month', ['month', 12, 1, 6], [$months['unit'], count($months['rows']), $months['rows']['2026-11']['scans'], $months['rows']['2026-12']['scans']]);

$month = $report->period('month');
$web = $report->website($month['from'], $month['to']);
TestRunner::same('WhatsApp: visitors, register page, joined', [2, 1, 1], [$web['sources']['WhatsApp']['visitors'], $web['sources']['WhatsApp']['form'], $web['sources']['WhatsApp']['joined']]);
TestRunner::same('a reseller\'s business is named so, with its income', [1, 1, 300], [$web['sources']['Added by a reseller']['joined'], $web['sources']['Added by a reseller']['paid'], $web['sources']['Added by a reseller']['income']]);
TestRunner::same('older days: only the old home page count, not twice', [40, '2026-12-23'], [$web['old_home_opens'], $web['since']->format('Y-m-d')]);

$list = $report->businesses($month['from'], $month['to']);
TestRunner::same('the busiest business first', ['Busy', 6, 4, 2, 2, 1], [$list[0]['business_name'], $list[0]['scans'], $list[0]['people'], $list[0]['google'], (int)$list[0]['credits'], (int)$list[0]['feedback']]);
TestRunner::same('businesses without a scan are listed too', 4, count($list));

$money = $report->money($month['from'], $month['to']);
TestRunner::same('income by plan, credits', [['Starter', 999], ['Plan (subscription)', 300], 2, 100], [[$money['plans'][0]['name'], (int)$money['plans'][0]['income']], [$money['plans'][1]['name'], (int)$money['plans'][1]['income']], $money['credits_used'], $money['credits_added']]);

$call = array_map(static fn(array $l): array => array_column($l, 'business_name'), $report->toCall());
TestRunner::same('whom to call', ['unfinished_payment' => ['NewOne'], 'never_paid' => ['NewOne'], 'plan_ending' => ['Agent'], 'low_wallet' => ['Quiet'], 'quiet' => ['Quiet']], $call);

// Finished days are kept, and the result is the same without them
$kept = (int)$pdo->query('SELECT COUNT(*) FROM scan_days')->fetchColumn();
TestRunner::same('only finished days are kept', [1, '2026-11-02'], [$kept, (string)$pdo->query('SELECT MAX(day) FROM scan_days')->fetchColumn()]);
$later = new ReportService($pdo, $now->modify('+3 days'));
$all = $later->period('all');
TestRunner::same('three days later nothing is lost or doubled', [7, 5], [$later->headline($all['from'], $all['to'])['scans'], $later->headline($all['from'], $all['to'])['people']]);
TestRunner::same('and they are kept by then', 3, (int)$pdo->query('SELECT COUNT(*) FROM scan_days')->fetchColumn());

// Counting a visit
$pdo->exec('DELETE FROM site_visits');
$visits = new VisitService($pdo);
$open = static fn(string $url, string $ref = '', string $ip = '9.9.9.9', string $ua = 'Mozilla/5.0 (iPhone) Mobile'): bool => $visits->record($url, $ref, $ip, $ua);
TestRunner::ok('a page is counted', $open('/?utm_source=instagram'));
$open('/register.php', APP_URL . '/');
$open('/', '', '8.8.8.8');
TestRunner::same('two people, one source kept through the visit', [['Instagram', '1'], ['Instagram', '0'], ['Direct / unknown', '1']], array_map(static fn(array $r): array => array_map('strval', array_values($r)), $pdo->query('SELECT source, is_entry FROM site_visits ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)));
TestRunner::same('robots, admin files and unknown pages are not', [false, false, false], [$open('/', '', '7.7.7.7', 'Googlebot/2.1'), $open('/../.env'), $open('/nothing_here.php')]);
TestRunner::same('the source of somebody who registers', ['Instagram', null], [$visits->sourceOfThisPerson('9.9.9.9', 'Mozilla/5.0 (iPhone) Mobile'), $visits->sourceOfThisPerson('6.6.6.6', 'x')]);
$key = (string)$pdo->query('SELECT visitor_key FROM site_visits ORDER BY id LIMIT 1')->fetchColumn();
$pdo->exec("UPDATE system_settings SET setting_value = '2000-01-01:old' WHERE setting_key = 'visit_secret'");
$open('/');
TestRunner::ok('tomorrow the same phone is somebody new', $key !== (string)$pdo->query('SELECT visitor_key FROM site_visits ORDER BY id DESC LIMIT 1')->fetchColumn());

// The key for Google
$google = new SearchConsoleService($pdo, cacheDir: sys_get_temp_dir());
TestRunner::same('not connected at first', null, $google->email());
TestRunner::throws('a wrong file is refused', SearchConsoleException::class, static fn() => $google->saveKey('{"type":"authorized_user"}', 1));
TestRunner::throws('a file with a broken key is refused', SearchConsoleException::class, static fn() => $google->saveKey('{"type":"service_account","client_email":"a@b.iam.gserviceaccount.com","private_key":"x"}', 1));
openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $private);
$google->saveKey((string)json_encode(['type' => 'service_account', 'client_email' => 'a@b.iam.gserviceaccount.com', 'private_key' => $private, 'project_id' => 'p']), 1);
TestRunner::same('connected', 'a@b.iam.gserviceaccount.com', $google->email());
$google->removeKey();
TestRunner::same('and disconnected', null, $google->email());

$clear();
