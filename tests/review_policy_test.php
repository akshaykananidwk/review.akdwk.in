<?php
declare(strict_types=1);

/**
 * Google's review policy: no discouraging of bad reviews, no asking only
 * happy customers, no ready-written texts, and no page that promises them.
 */

require_once TestRunner::path('app/helpers/settings_helper.php');
require_once TestRunner::path('app/helpers/review_policy_helper.php');

$view = TestRunner::source('app/views/public/review.php');
$controller = TestRunner::source('app/controllers/PublicReviewController.php');

// ---------------------------------------------------------------------
// The review page and the code behind it do not look at which rating it is
// ---------------------------------------------------------------------
$byRating = '/(rating|\br\b)[^;\n]{0,12}(<=|>=|<|>|===?)\s*[2-5]\b/i';
TestRunner::ok('the server never branches on the rating', preg_match($byRating, str_replace('$rating > 5', '', $controller)) !== 1);
TestRunner::ok('the page never branches on the rating', preg_match($byRating, TestRunner::between($view, '<script>', '</script>')) !== 1);
TestRunner::same('there is one Google button', 1, substr_count($view, 'id="postBtn"'));
TestRunner::ok('the Google button says what it does', str_contains($view, 'id="postBtn">Post on Google</button>'));
TestRunner::ok('the text box starts empty', str_contains($view, 'placeholder="Write here in any language"></textarea>'));
TestRunner::ok(
    'the private message sits under the Google button and is optional',
    strpos($view, 'id="postBtn"') < strpos($view, 'id="privateBox"') && str_contains($view, 'business (optional)')
);
TestRunner::same('nothing hides the Google button', 0, preg_match('/postBtn\.(hidden|remove|style\.display)/', $view));

// ---------------------------------------------------------------------
// No code left that writes reviews for customers
// ---------------------------------------------------------------------
$writers = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(TestRunner::path('app'), FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->getExtension() === 'php' && preg_match('/INSERT\s+(IGNORE\s+)?INTO\s+(pre_generated_reviews|ai_generation_jobs)/i', (string)file_get_contents($file->getPathname()))) {
        $writers[] = $file->getFilename();
    }
}
TestRunner::same('nothing stores ready-made reviews any more', [], $writers);
TestRunner::ok(
    'the updater removes the old generator from the server',
    str_contains(TestRunner::source('deploy/removals.txt'), "app/cron_jobs/RefillBufferJob.php\ntools/fix_buffer_once.php")
);
TestRunner::ok('an old crontab line still ends cleanly', str_contains((string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(TestRunner::path('cron/refill_buffer.php'))), 'nothing to do'));

// ---------------------------------------------------------------------
// Claims
// ---------------------------------------------------------------------
foreach ([
    'Get More 5-Star Google Reviews — Automatically.',
    'collect more positive Google reviews effortlessly',
    'Smart star filtering helped us improve our online reputation',
    'Smart Star Gating',
    '5-stars go to Google, low ratings stay private',
    'your public rating only goes up',
    'We get positive Google reviews daily',
    'How does the AI review generator work?',
    'A ready-made review for every customer',
] as $claim) {
    TestRunner::ok('caught: ' . $claim, reviewClaimFound($claim));
}
foreach ([
    'Every customer gets the same Post on Google button, whatever the rating.',
    'Customers scan it while they pay. Very simple to use.',
    'Chooses star rating',
    'Our reviews went from 48 to 310 in just 3 months.',
    'The rating page is easy for our older customers.',
] as $fine) {
    TestRunner::ok('allowed: ' . $fine, !reviewClaimFound($fine));
}
TestRunner::same(
    'only the claiming testimonial is left out',
    [['name' => 'B', 'quote' => 'Easy to use.', 'rating' => 5]],
    withoutReviewClaims([
        ['name' => 'A', 'quote' => 'Smart star filtering helped us.', 'rating' => 5],
        ['name' => 'B', 'quote' => 'Easy to use.', 'rating' => 5],
    ])
);

// Every string the product shows or sends, minus the patterns' own file,
// the unpublished drafts, and pages that say what we do NOT do.
$found = [];
$sources = ['app/controllers', 'app/views', 'app/cron_jobs', 'app/services', 'public'];
foreach ($sources as $dir) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(TestRunner::path($dir), FilesystemIterator::SKIP_DOTS)) as $file) {
        if (!in_array($file->getExtension(), ['php', 'webmanifest', 'md'], true) || str_contains($file->getPathname(), '/uploads/')) {
            continue;
        }
        $text = $file->getExtension() === 'php' ? '' : (string)file_get_contents($file->getPathname());
        foreach ($file->getExtension() === 'php' ? token_get_all((string)file_get_contents($file->getPathname())) : [] as $token) {
            if (is_array($token) && in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], true)) {
                $text .= strip_tags($token[1]) . "\n";
            }
        }
        foreach (explode("\n", $text) as $line) {
            if (reviewClaimFound($line) && !str_contains($line, 'which Google does not allow')) {
                $found[] = $file->getFilename() . ': ' . trim($line);
            }
        }
    }
}
TestRunner::same('no page, message or standee makes such a claim', [], $found);
TestRunner::ok(
    'the standee asks for a review, not for five stars',
    str_contains(TestRunner::source('app/services/QrService.php'), "'GOOGLE REVIEW'") && !str_contains(TestRunner::source('app/services/QrService.php'), '5-STAR')
);

// ---------------------------------------------------------------------
// Integration: the same visit with each of the five ratings
// ---------------------------------------------------------------------
$pdo = TestRunner::db();
if ($pdo === null) {
    TestRunner::skip('every rating gets the same answers and the same price', 'set TEST_DB_* to run integration tests');
    return;
}

$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach (['review_sessions', 'wallet_transactions', 'internal_feedback', 'purchase_events', 'client_qr_codes', 'payment_transactions', 'subscription_orders', 'notification_queue', 'rate_limit_buckets', 'system_settings', 'clients', 'cron_jobs', 'payment_plans'] as $table) {
    $pdo->exec("DROP TABLE IF EXISTS {$table}");
}
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
$pdo->exec("CREATE TABLE clients (id BIGINT UNSIGNED PRIMARY KEY, business_name VARCHAR(180), mobile VARCHAR(20), extra_whatsapp_numbers VARCHAR(600), google_place_id VARCHAR(255), wallet_balance INT NOT NULL DEFAULT 0, subscription_valid_until DATE NULL, custom_ai_api_key VARCHAR(255) NULL, review_model_version VARCHAR(60) NULL, updated_at DATETIME NULL) CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE system_settings (id INT AUTO_INCREMENT PRIMARY KEY, setting_key VARCHAR(100) UNIQUE, setting_value TEXT) CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE rate_limit_buckets (bucket_key VARCHAR(190) PRIMARY KEY, action_key VARCHAR(60) NOT NULL, hit_count INT UNSIGNED NOT NULL DEFAULT 0, window_started_at DATETIME NOT NULL, blocked_until DATETIME NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE internal_feedback (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, review_session_id BIGINT UNSIGNED NOT NULL UNIQUE, client_id BIGINT UNSIGNED NOT NULL, rating TINYINT UNSIGNED NOT NULL, customer_name VARCHAR(120) NULL, customer_mobile VARCHAR(20) NULL, feedback_text TEXT NOT NULL, status ENUM('new','seen','resolved') NOT NULL DEFAULT 'new', created_at DATETIME NOT NULL) CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE notification_queue (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, channel VARCHAR(20), client_id BIGINT UNSIGNED NULL, recipient VARCHAR(190) NOT NULL, subject VARCHAR(255) NULL, message TEXT NOT NULL, media_url VARCHAR(500) NULL, source VARCHAR(60), dedupe_key VARCHAR(190) NULL UNIQUE, status VARCHAR(20), send_after DATETIME, created_at DATETIME) CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE wallet_transactions (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, client_id BIGINT UNSIGNED NOT NULL, txn_type ENUM('credit','debit') NOT NULL, amount INT NOT NULL, balance_after INT NOT NULL, source VARCHAR(60) NOT NULL, description VARCHAR(255) NULL, related_admin_id BIGINT UNSIGNED NULL, related_review_session_id BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE review_sessions (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, session_uuid CHAR(36) NOT NULL UNIQUE, client_id BIGINT UNSIGNED NOT NULL, customer_rating TINYINT UNSIGNED NULL, flow_type ENUM('pending','internal_feedback','google_redirect') NOT NULL DEFAULT 'pending', customer_review_text TEXT NULL, user_copied_review TINYINT(1) NOT NULL DEFAULT 0, redirected_to_google TINYINT(1) NOT NULL DEFAULT 0, rating_submitted_at DATETIME NULL, completed_at DATETIME NULL) CHARSET=utf8mb4");
$pdo->exec("INSERT INTO system_settings (setting_key, setting_value) VALUES ('price_per_review', '2')");
$pdo->exec("INSERT INTO clients (id, business_name, mobile, google_place_id, wallet_balance, subscription_valid_until) VALUES
    (1, 'Shree Cafe', '9876543210', 'PLACE_1', 10, CURDATE() + INTERVAL 5 DAY),
    (2, 'Empty Wallet', '9876500000', 'PLACE_2', 1, CURDATE() + INTERVAL 5 DAY)");

// The handlers print JSON with headers, so each runs in its own process.
$call = static function (string $method, array $post): array {
    $code = '$_POST = json_decode(' . var_export(json_encode($post), true) . ', true);'
        . 'require ' . var_export(TestRunner::path('app/controllers/PublicReviewController.php'), true) . ';'
        . "(new PublicReviewController())->{$method}();";
    $out = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1');
    return json_decode($out, true) ?? ['not json' => $out];
};
$visit = static function (int $client) use ($pdo): string {
    $uuid = sprintf('%08d-0000-4000-8000-%012d', $client, random_int(1, 999999999));
    $pdo->prepare('INSERT INTO review_sessions (session_uuid, client_id) VALUES (?, ?)')->execute([$uuid, $client]);
    return $uuid;
};
$balance = static fn(int $client): int => (int)$pdo->query("SELECT wallet_balance FROM clients WHERE id = {$client}")->fetchColumn();
$row = static fn(string $uuid): array => $pdo->query("SELECT * FROM review_sessions WHERE session_uuid = '{$uuid}'")->fetch(PDO::FETCH_ASSOC);

$seen = [];
for ($rating = 1; $rating <= 5; $rating++) {
    $before = $balance(1);
    $uuid = $visit(1);
    $rated = $call('handleRatingAjax', ['session_uuid' => $uuid, 'rating' => $rating]);
    $posted = $call('postOnGoogleAjax', ['session_uuid' => $uuid, 'review_text' => 'ચા સરસ હતી']);
    $seen[$rating] = json_encode([$rated, $posted, $before - $balance(1), $row($uuid)['flow_type'], $row($uuid)['customer_review_text']], JSON_UNESCAPED_UNICODE);
}
TestRunner::same('1, 2, 3, 4 and 5 stars get exactly the same', 1, count(array_unique($seen)));
TestRunner::ok('and that is the Google link, for one charge', str_contains($seen[1], 'writereview?placeid=PLACE_1') && str_contains($seen[1], '},2,"google_redirect"'), $seen[1]);

$pdo->exec('UPDATE clients SET wallet_balance = 10 WHERE id = 1');
$uuid = $visit(1);
$call('handleRatingAjax', ['session_uuid' => $uuid, 'rating' => 5]);
TestRunner::same('choosing stars costs nothing', 10, $balance(1));
$sent = $call('submitFeedbackAjax', ['session_uuid' => $uuid, 'feedback_text' => 'AC was off']);
TestRunner::ok('a 5-star customer can write privately too, free', ($sent['ok'] ?? false) === true && $balance(1) === 10);
$call('postOnGoogleAjax', ['session_uuid' => $uuid]);
$call('postOnGoogleAjax', ['session_uuid' => $uuid]);
TestRunner::same('writing privately does not close the way to Google', 'google_redirect', $row($uuid)['flow_type']);
TestRunner::same('two taps are charged once', 8, $balance(1));
$call('handleRatingAjax', ['session_uuid' => $uuid, 'rating' => 1]);
TestRunner::same('changing the stars afterwards changes no credits', 8, $balance(1));

$answers = [];
for ($rating = 1; $rating <= 5; $rating++) {
    $answers[] = json_encode($call('handleRatingAjax', ['session_uuid' => $visit(2), 'rating' => $rating]));
}
TestRunner::same('an empty wallet hides the Google button for every rating alike', ['{"ok":true,"google":false}'], array_unique($answers));
$uuid = $visit(2);
$call('handleRatingAjax', ['session_uuid' => $uuid, 'rating' => 5]);
$sent = $call('submitFeedbackAjax', ['session_uuid' => $uuid, 'feedback_text' => 'Good tea']);
TestRunner::ok('the private message still works, free', ($sent['ok'] ?? false) === true && $balance(2) === 1);

// The plan lapses between choosing the stars and tapping the button.
$uuid = $visit(1);
$call('handleRatingAjax', ['session_uuid' => $uuid, 'rating' => 2]);
$pdo->exec('UPDATE clients SET subscription_valid_until = CURDATE() - INTERVAL 1 DAY WHERE id = 1');
$late = $call('postOnGoogleAjax', ['session_uuid' => $uuid]);
TestRunner::ok('a lapsed plan is not charged, and the customer still gets to Google', $late['ok'] === true && $late['billed'] === false && $balance(1) === 8);

$answers = [];
for ($rating = 1; $rating <= 5; $rating++) {
    $answers[] = json_encode($call('handleRatingAjax', ['session_uuid' => $visit(1), 'rating' => $rating]));
}
TestRunner::same('an expired plan hides it for every rating alike', ['{"ok":true,"google":false}'], array_unique($answers));

// ---------------------------------------------------------------------
// The same visitor pressing again
// ---------------------------------------------------------------------
require_once TestRunner::path('app/services/GitHubUpdateService.php');
$split = new ReflectionMethod('GitHubUpdateService', 'splitSqlStatements');
$split->setAccessible(true);
$updater = (new ReflectionClass('GitHubUpdateService'))->newInstanceWithoutConstructor();
$migrate = static function (string $file) use ($pdo, $split, $updater): void {
    foreach ([1, 2] as $run) {
        foreach ($split->invoke($updater, TestRunner::source('database/migrations/' . $file)) as $statement) {
            $pdo->exec($statement);
        }
    }
};
$migrate('2026_12_25_visitor_key_and_purchase_events.sql');
$pdo->exec('UPDATE clients SET wallet_balance = 100, subscription_valid_until = CURDATE() + INTERVAL 5 DAY');
$press = static function (int $client, string $visitor) use ($pdo, $visit, $call, $balance): int {
    $before = $balance($client);
    $uuid = $visit($client);
    $pdo->prepare('UPDATE review_sessions SET visitor_key = ? WHERE session_uuid = ?')->execute([$visitor !== '' ? str_repeat($visitor, 32) : null, $uuid]);
    $call('handleRatingAjax', ['session_uuid' => $uuid, 'rating' => 4]);
    $call('postOnGoogleAjax', ['session_uuid' => $uuid]);
    return $before - $balance($client);
};
TestRunner::same('the first press is charged', 2, $press(1, 'a'));
TestRunner::same('the same visitor on a reloaded page is not', 0, $press(1, 'a'));
TestRunner::same('another visitor is', 2, $press(1, 'b'));
TestRunner::same('the same visitor at another business is', 2, $press(2, 'a'));
TestRunner::same('visitors without a number are never mistaken for each other', [2, 2], [$press(1, ''), $press(1, '')]);
$pdo->exec('UPDATE wallet_transactions SET created_at = NOW() - INTERVAL 31 DAY');
TestRunner::same('after 30 days it is a new review', 2, $press(1, 'a'));

// Six open tabs of one visitor, pressed at the same moment.
$commands = '';
for ($tab = 1; $tab <= 6; $tab++) {
    $uuid = $visit(1);
    $pdo->prepare('UPDATE review_sessions SET visitor_key = ?, customer_rating = 5 WHERE session_uuid = ?')->execute([str_repeat('c', 32), $uuid]);
    $code = '$_POST = ["session_uuid" => "' . $uuid . '"]; require ' . var_export(TestRunner::path('app/controllers/PublicReviewController.php'), true)
        . '; (new PublicReviewController())->postOnGoogleAjax();';
    $commands .= escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' >/dev/null 2>&1 & ';
}
$before = $balance(1);
shell_exec($commands . 'wait');
TestRunner::same('and every one of them went to Google', 6, (int)$pdo->query("SELECT COUNT(*) FROM review_sessions WHERE visitor_key = '" . str_repeat('c', 32) . "' AND redirected_to_google = 1")->fetchColumn());
TestRunner::same('for one charge', 2, $before - $balance(1));

// ---------------------------------------------------------------------
// A business that has never recharged keeps its page closed
// ---------------------------------------------------------------------
require_once TestRunner::path('app/helpers/subscription_helper.php');
$pdo->exec("CREATE TABLE client_qr_codes (id INT AUTO_INCREMENT PRIMARY KEY, client_id BIGINT UNSIGNED, qr_token VARCHAR(80), is_active TINYINT(1) DEFAULT 1) CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE payment_transactions (id INT AUTO_INCREMENT PRIMARY KEY, client_id BIGINT UNSIGNED, status VARCHAR(20), credit_error VARCHAR(255) NULL, gateway_status VARCHAR(20) NULL) CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE subscription_orders (id INT AUTO_INCREMENT PRIMARY KEY, client_id BIGINT UNSIGNED, status VARCHAR(20)) CHARSET=utf8mb4");
$pdo->exec('ALTER TABLE clients ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1');
$ledger = static fn(string $source, string $type = 'credit'): string => "INSERT INTO wallet_transactions (client_id, txn_type, amount, balance_after, source) VALUES (%d, '{$type}', 5, 5, '{$source}')";
$payment = static fn(string $columns, string $values): string => "INSERT INTO payment_transactions (client_id, {$columns}) VALUES (%d, {$values})";
$cases = [
    // what the business has, its plan end, is the page open?
    'nothing at all' => [null, 'NULL', false],
    'only the sign-up bonus' => [$ledger('signup_bonus'), 'NULL', false],
    'an order it never paid' => [$payment('status', "'created'"), 'NULL', false],
    'a payment that failed' => [$payment('status, gateway_status', "'failed', 'failed'"), 'NULL', false],
    'a trial that ended' => [null, 'CURDATE() - INTERVAL 1 DAY', false],
    'only a deduction by an admin' => [$ledger('admin_deduct', 'debit'), 'NULL', false],
    'a plan valid today' => [null, 'CURDATE() + INTERVAL 1 DAY', true],
    'credits given by an admin' => [$ledger('admin_topup'), 'NULL', true],
    'credits from a reseller' => [$ledger('reseller_credit'), 'NULL', true],
    'an online recharge, long ended' => [$ledger('payment_gateway'), 'CURDATE() - INTERVAL 400 DAY', true],
    'a paid order' => [$payment('status', "'paid'"), 'NULL', true],
    'a payment whose credits failed' => [$payment('status, credit_error', "'created', 'x'"), 'NULL', true],
    'a payment only Razorpay knows of' => [$payment('status, gateway_status', "'created', 'captured'"), 'NULL', true],
    'an older subscription' => ["INSERT INTO subscription_orders (client_id, status) VALUES (%d, 'paid')", 'NULL', true],
];
$id = 100;
$wrong = [];
foreach ($cases as $has => [$sql, $until, $open]) {
    $id++;
    $pdo->exec("INSERT INTO clients (id, business_name, wallet_balance, subscription_valid_until) VALUES ({$id}, 'B{$id}', 0, {$until})");
    if ($sql !== null) {
        $pdo->exec(sprintf($sql, $id));
    }
    if (clientReviewPageIsOpen($pdo, $id) !== $open) {
        $wrong[] = $has;
    }
}
TestRunner::same('open or closed is right in all ' . count($cases) . ' cases', [], $wrong);

$pdo->exec("INSERT INTO client_qr_codes (client_id, qr_token) VALUES (101, 'closed'), (110, 'ended')");
$pdo->exec("UPDATE clients SET business_name = 'Tea & <b>Co' WHERE id = 101");
$open = static fn(string $token): string => (string)shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg(
    '$_GET = ["t" => "' . $token . '"]; require ' . var_export(TestRunner::path('app/controllers/PublicReviewController.php'), true)
    . '; register_shutdown_function(static function () { echo "|", http_response_code(); }); (new PublicReviewController())->showReviewPage();'
) . ' 2>/dev/null');
$page = $open('closed');
TestRunner::ok('the closed page is polite and names the business', str_contains($page, 'Tea &amp; &lt;b&gt;Co') && str_contains($page, 'Thank you for visiting us') && str_contains($page, 'not open yet') && str_ends_with($page, '|403'), substr($page, 0, 300));
TestRunner::ok('it tells the owner how to recharge', str_contains($page, '/client_recharge.php') && str_contains($page, 'Recharge once'));
TestRunner::ok('it has no stars and stores no visit', !str_contains($page, 'class="star"') && (int)$pdo->query('SELECT COUNT(*) FROM review_sessions WHERE client_id = 101')->fetchColumn() === 0);

$pdo->exec('DROP TABLE subscription_orders');
TestRunner::same('if the check itself fails, nobody who paid is shut out', true, clientReviewPageIsOpen($pdo, 101));
$pdo->exec('DROP TABLE client_qr_codes, payment_transactions');

// ---------------------------------------------------------------------
// Testimonials: hidden until each is confirmed in writing
// ---------------------------------------------------------------------
$rohan = ['name' => 'Rohan', 'business' => 'Zone', 'quote' => 'Easy to use.', 'rating' => 5];
$save = static function (string $key, mixed $value) use ($pdo): void {
    $pdo->prepare('REPLACE INTO system_settings (setting_key, setting_value) VALUES (?, ?)')->execute([$key, json_encode($value)]);
};
$save('landing_testimonials', [$rohan, ['name' => 'Amit', 'quote' => 'Very fast.', 'rating' => 5]]);
TestRunner::same('saved testimonials are hidden', [], publicTestimonials($pdo));
$save(TESTIMONIAL_CONFIRMATIONS, [testimonialKey($rohan) => ['note' => 'Registered client', 'admin_id' => 1, 'at' => '2026-12-22 10:00']]);
TestRunner::same('only the confirmed one is shown', [$rohan], publicTestimonials($pdo));
$save('landing_testimonials', [['quote' => 'Very easy to use.'] + $rohan]);
TestRunner::same('changing its text hides it again', [], publicTestimonials($pdo));
$claim = ['quote' => 'We get more 5-star reviews daily.'] + $rohan;
$save('landing_testimonials', [$claim]);
$save(TESTIMONIAL_CONFIRMATIONS, [testimonialKey($claim) => ['note' => 'Registered client']]);
TestRunner::same('a confirmed one with a forbidden promise stays hidden', [], publicTestimonials($pdo));

// ---------------------------------------------------------------------
// The clean-up migration
// ---------------------------------------------------------------------
$pdo->exec("CREATE TABLE cron_jobs (id INT AUTO_INCREMENT PRIMARY KEY, job_key VARCHAR(100))");
$pdo->exec("INSERT INTO cron_jobs (job_key) VALUES ('refill_buffer'), ('daily_review_summary')");
$pdo->exec("CREATE TABLE payment_plans (id INT PRIMARY KEY, name VARCHAR(120), price_inr INT UNSIGNED, credits INT, bonus_credits INT, is_active TINYINT(1), show_on_website TINYINT(1)) CHARSET=utf8mb4");
$pdo->exec("INSERT INTO payment_plans VALUES (1, 'Starter', 499, 500, 0, 1, 1), (2, 'Unlimited', 99999, 999999999, 999999999, 1, 1), (3, 'Big', 99999, 5000, 0, 1, 1)");
$pdo->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES ('landing_hero_headline', ?), ('landing_hero_subheadline', 'My own words.')")
    ->execute(['Get More 5-Star Google Reviews — Automatically.']);
$migrate('2026_12_24_google_review_policy.sql');
TestRunner::same('only the Unlimited pack is switched off', [1 => 1, 2 => 0, 3 => 1], $pdo->query('SELECT id, is_active FROM payment_plans ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR));
TestRunner::same('the retired job leaves the schedule', ['daily_review_summary'], $pdo->query('SELECT job_key FROM cron_jobs')->fetchAll(PDO::FETCH_COLUMN));
$texts = $pdo->query("SELECT setting_key, setting_value FROM system_settings WHERE setting_key LIKE 'landing_hero%'")->fetchAll(PDO::FETCH_KEY_PAIR);
TestRunner::ok('the old headline is replaced', !reviewClaimFound($texts['landing_hero_headline']) && str_starts_with($texts['landing_hero_headline'], 'Make It Easy'));
TestRunner::same('text the owner wrote stays', 'My own words.', $texts['landing_hero_subheadline']);

// Its foreign key would stop other suites from dropping `clients`.
$pdo->exec('DROP TABLE IF EXISTS purchase_events');
