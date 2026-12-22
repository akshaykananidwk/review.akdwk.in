<?php
declare(strict_types=1);

/**
 * The customer's choice of where to write, and what happens to what they
 * write: private feedback, the owner's alert, and the editable review.
 */

$controller = TestRunner::source('app/controllers/PublicReviewController.php');
$view = TestRunner::source('app/views/public/review.php');
$ai = TestRunner::source('app/services/AiReviewService.php');
$service = TestRunner::source('app/services/CustomerFeedbackService.php');

// ---------------------------------------------------------------------
// Google is offered to every customer
// ---------------------------------------------------------------------
$rating = TestRunner::between($controller, 'public function handleRatingAjax', 'public function recordGoogleChoiceAjax');
TestRunner::ok('a low rating is offered Google too', str_contains($rating, "'path' => 'feedback', 'google_review_url' => \$googleUrl"));
TestRunner::ok(
    'an empty wallet withholds Google from low ratings as well',
    str_contains($rating, "\$session['wallet_balance'] >= \$this->getPricePerReview(\$pdo)"),
    'otherwise a business without credits would collect only its complaints'
);
$choice = TestRunner::between($controller, 'public function recordGoogleChoiceAjax', 'public function polishReviewAjax');
TestRunner::ok('a low-rating Google visit is never billed', $choice !== '' && !preg_match('/debit|allocateAndBill|billFallback/', $choice));
TestRunner::ok(
    'both choices are styled the same',
    str_contains($view, '<button class="btn btn-alt" type="button" id="tellOwnerBtn">')
        && str_contains($view, '<a class="btn btn-alt btn-link" id="lowGoogleLink"'),
    'steering an unhappy customer away from Google is what the policy forbids'
);
foreach (['public/index.php', 'public/demo.php', 'public/terms.php'] as $page) {
    TestRunner::ok(
        basename($page) . ' no longer advertises hiding low ratings',
        !preg_match('/only goes up|never pushed to Google|never reaches Google|smart.gating/i', TestRunner::source($page))
    );
}

// ---------------------------------------------------------------------
// The customer's own words
// ---------------------------------------------------------------------
TestRunner::ok('the review text can be edited', str_contains($view, '<textarea id="reviewText"'));
TestRunner::ok('what is copied is the edited text', str_contains($view, 'const t=reviewText.value.trim();'));
TestRunner::ok(
    'the text is copied before anything is awaited',
    (static function () use ($view): bool {
        $post = TestRunner::between($view, "postBtn.addEventListener('click'", "window.addEventListener('pageshow'");
        $copy = strpos($post, 'copyReview(t)');
        $track = strpos($post, "track({action:'mark_review_used'");
        return $copy !== false && $track !== false && $copy < $track && !str_contains($post, 'await post(');
    })(),
    'iPhones refuse to copy once the tap has been left waiting'
);
$polish = TestRunner::between($ai, 'public function polishCustomerText', 'public function generateAndStoreOneUnusedReview');
TestRunner::ok('the correction may not add anything', str_contains($polish, 'Do not add facts, praise, names'));
TestRunner::ok('the correction keeps criticism', str_contains($polish, 'any criticism exactly as written'));
TestRunner::ok('a padded answer is refused', str_contains($polish, 'mb_strlen($polished) > $limit'));
TestRunner::ok(
    'the correction never passes through the length padder',
    $polish !== '' && !str_contains($polish, 'ensureWordRange'),
    'it appends praise about the staff to short texts'
);
$polishApi = TestRunner::between($controller, 'public function polishReviewAjax', 'public function submitFeedbackAjax');
TestRunner::ok('the correction needs an already billed visit', str_contains($polishApi, 'sessionAlreadyBilled'));
TestRunner::ok('the correction is rate limited', str_contains($polishApi, "enforcePublicRateLimit('review_polish'"));

// ---------------------------------------------------------------------
// Private feedback reaches the owner
// ---------------------------------------------------------------------
$submit = TestRunner::between($controller, 'public function submitFeedbackAjax', 'public function getPositiveReviewAjax');
TestRunner::ok('feedback alerts the owner', str_contains($submit, 'queueOwnerAlert'));
TestRunner::ok('feedback is rate limited', str_contains($submit, "enforcePublicRateLimit('review_feedback'"));
TestRunner::ok('the inbox is in the client menu', str_contains(TestRunner::source('app/views/client/partials/layout_head.php'), '/client_feedback.php'));
TestRunner::ok('the inbox needs a client login', str_contains(TestRunner::source('app/controllers/FeedbackController.php'), 'requireClientPanelAccess()'));
TestRunner::ok(
    'customer text is escaped in the inbox',
    substr_count(TestRunner::source('app/views/client/feedback.php'), 'htmlspecialchars(') >= 4
        && !preg_match('/<\?=\s*\$row\[/', TestRunner::source('app/views/client/feedback.php'))
);
TestRunner::ok(
    'an admin looking in does not clear the "new" count',
    str_contains(TestRunner::source('app/controllers/FeedbackController.php'), "if (empty(\$_SESSION['admin_id']))")
);
TestRunner::ok('alerts per business are capped', str_contains($service, 'MAX_ALERTS_PER_HOUR'));

// ---------------------------------------------------------------------
// Integration
// ---------------------------------------------------------------------
$pdo = TestRunner::db();
if ($pdo === null) {
    TestRunner::skip('feedback: stored, alerted, listed and marked seen', 'set TEST_DB_* to run integration tests');
    return;
}

if (!defined('APP_URL')) {
    define('APP_URL', 'https://example.test');
}
if (!function_exists('getPDO')) {
    eval('function getPDO(): PDO { return TestRunner::db(); }');
}
foreach (['internal_feedback', 'notification_queue', 'rate_limit_buckets', 'system_settings', 'clients'] as $table) {
    $pdo->exec("DROP TABLE IF EXISTS {$table}");
}
$pdo->exec("CREATE TABLE clients (id BIGINT UNSIGNED PRIMARY KEY, business_name VARCHAR(180), mobile VARCHAR(20), extra_whatsapp_numbers VARCHAR(600)) CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE system_settings (id INT AUTO_INCREMENT PRIMARY KEY, setting_key VARCHAR(100) UNIQUE, setting_value TEXT) CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE rate_limit_buckets (bucket_key VARCHAR(190) PRIMARY KEY, action_key VARCHAR(60) NOT NULL, hit_count INT UNSIGNED NOT NULL DEFAULT 0, window_started_at DATETIME NOT NULL) CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE internal_feedback (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, review_session_id BIGINT UNSIGNED NOT NULL UNIQUE, client_id BIGINT UNSIGNED NOT NULL, rating TINYINT UNSIGNED NOT NULL, customer_name VARCHAR(120) NULL, customer_mobile VARCHAR(20) NULL, feedback_text TEXT NOT NULL, status ENUM('new','seen','resolved') NOT NULL DEFAULT 'new', created_at DATETIME NOT NULL) CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE notification_queue (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, channel VARCHAR(20), client_id BIGINT UNSIGNED NULL, recipient VARCHAR(190) NOT NULL, subject VARCHAR(255) NULL, message TEXT NOT NULL, media_url VARCHAR(500) NULL, source VARCHAR(60), dedupe_key VARCHAR(190) NULL UNIQUE, status VARCHAR(20), send_after DATETIME, created_at DATETIME) CHARSET=utf8mb4");
$pdo->exec("INSERT INTO clients VALUES (1, 'Shree Cafe', '9876543210', '9123456780'), (2, 'Other Shop', '9876500000', NULL)");

require_once TestRunner::path('app/services/CustomerFeedbackService.php');
$feedback = new CustomerFeedbackService($pdo);

$numbers = whatsapp_collect_notify_numbers($pdo, '9876543210', '9123456780');
TestRunner::same(
    'notification numbers are strings',
    ['919876543210', '919123456780'],
    $numbers
);

$id = $feedback->store(11, 1, 2, str_repeat('ન', 200), str_repeat('9', 40), 'ચા ઠંડી હતી');
TestRunner::ok('an over-long name does not lose the complaint', $id > 0);
TestRunner::same('a second message from the same visit is refused', 0, $feedback->store(11, 1, 2, '', '', 'again'));
TestRunner::same('the alert goes to every number', 2, $feedback->queueOwnerAlert($id));
TestRunner::same('the same alert is not queued twice', 0, $feedback->queueOwnerAlert($id));
$message = (string)$pdo->query('SELECT message FROM notification_queue LIMIT 1')->fetchColumn();
TestRunner::ok('the alert carries the words and the inbox link', str_contains($message, 'ચા ઠંડી હતી') && str_contains($message, '/client_feedback.php'));

TestRunner::same('the new message is counted', 1, $feedback->countNew(1));
TestRunner::same('another business does not see it', [], $feedback->listForClient(2, 20, 0));
$feedback->markSeen(2, [$id]);
TestRunner::same('another business cannot mark it seen', 1, $feedback->countNew(1));
$feedback->markSeen(1, [$id]);
TestRunner::same('opening it clears the count', 0, $feedback->countNew(1));

$sent = 0;
for ($i = 0; $i < CustomerFeedbackService::MAX_ALERTS_PER_HOUR + 5; $i++) {
    $sent += $feedback->queueOwnerAlert($feedback->store(100 + $i, 2, 1, '', '', 'flood')) > 0 ? 1 : 0;
}
TestRunner::same('a flood stops alerting at the hourly cap', CustomerFeedbackService::MAX_ALERTS_PER_HOUR, $sent);
TestRunner::same('but every message is still in the inbox', CustomerFeedbackService::MAX_ALERTS_PER_HOUR + 5, $feedback->countForClient(2));
