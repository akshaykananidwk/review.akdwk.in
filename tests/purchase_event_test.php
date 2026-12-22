<?php
declare(strict_types=1);

/**
 * A payment is reported to Google Analytics and Meta by the server: after
 * Razorpay has confirmed it, once, and only for a customer who accepted
 * cookies.
 */

require_once TestRunner::path('app/services/PurchaseEventService.php');

// ---------------------------------------------------------------------
// Where it is called
// ---------------------------------------------------------------------
$payments = TestRunner::source('app/controllers/PaymentController.php');
$subscriptions = TestRunner::source('app/controllers/SubscriptionController.php');
foreach (['recharge' => [$payments, 'private function creditPaymentIfPaid'], 'older subscription' => [$subscriptions, 'private function markSubscriptionPaid']] as $kind => [$source, $function]) {
    TestRunner::ok("{$kind}: prepared when the order is created", substr_count($source, '->remember(') === 1);
    $confirmed = strstr($source, $function) ?: '';
    TestRunner::ok(
        "{$kind}: released only after the payment is committed",
        strpos($confirmed, '->paid($orderId)') > strrpos(strstr($confirmed, '->paid($orderId)', true) ?: '', 'commit()'),
        'inside the transaction a fault here could undo the credits'
    );
    $callback = TestRunner::between($source, 'verifyPaymentSignature(', $function);
    TestRunner::ok("{$kind}: the choice about cookies is checked again when the customer returns", str_contains($callback, '->dropIfConsentWithdrawn($orderId)'));
}
TestRunner::ok('cron sends them every minute', preg_match("/'purchase_events' => \[\s+'class' => 'PurchaseEventsJob'.*?'every_minutes',\s+'schedule_value' => '1',\s+'enabled_by_default' => true/s", TestRunner::source('app/cron_jobs/registry.php')) === 1);

$settings = TestRunner::source('app/views/admin/global_settings.php');
TestRunner::ok('the two secrets are never printed', !preg_match('/value="[^"]*(ga4_api_secret|meta_capi_token|\$ga4Secret|\$metaToken)/', $settings) && str_contains($settings, 'type="password" name="ga4_api_secret"') && str_contains($settings, 'type="password" name="meta_capi_token"'));

$ads = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(TestRunner::path('app'), FilesystemIterator::SKIP_DOTS)) as $file) {
    if (preg_match('/\bAW-\d|googleadservices|send_to\b/', (string)file_get_contents($file->getPathname())) === 1) {
        $ads[] = $file->getFilename();
    }
}
TestRunner::same('nothing is sent to Google Ads directly', [], $ads, 'the owner imports the event from Analytics');

// ---------------------------------------------------------------------
// What is sent
// ---------------------------------------------------------------------
$cookies = [
    '_ga' => 'GA1.1.1234567890.1700000000',
    '_ga_TEST12345' => 'GS2.1.s1700001111$o3$g1$t1700002222$j60$l0$h0',
    '_fbp' => 'fb.1.1700000000000.987654321',
    '_fbc' => 'fb.1.1700000000000.IwAR2-x_y',
];
TestRunner::same('the visit is read from the Analytics cookies', ['ga_client' => '1234567890.1700000000', 'ga_session' => '1700001111'], PurchaseEventService::googleContext($cookies, 'G-TEST12345'));
TestRunner::same('also in the older cookie format', '1700003333', PurchaseEventService::googleContext(['_ga_TEST12345' => 'GS1.1.1700003333.2.1.1700004444.0.0.0'], 'G-TEST12345')['ga_session']);
$unknown = PurchaseEventService::googleContext(['_ga' => ['x'], '_ga_TEST12345' => 'junk'], 'G-TEST12345');
TestRunner::ok('without them a visit is not invented', array_keys($unknown) === ['ga_client'] && preg_match('/^\d+\.\d+$/', $unknown['ga_client']) === 1);

$server = ['REMOTE_ADDR' => '203.0.113.7', 'HTTP_USER_AGENT' => 'Test Browser'];
TestRunner::same('Meta gets its own cookies, the address and the browser', ['ip' => '203.0.113.7', 'ua' => 'Test Browser', 'fbp' => $cookies['_fbp'], 'fbc' => $cookies['_fbc']], PurchaseEventService::metaContext($cookies, $server, 'other'));
TestRunner::ok('a click ID from the link is put in the form Meta asks for', preg_match('/^fb\.1\.\d{13}\.IwAbc$/', PurchaseEventService::metaContext([], $server, 'IwAbc')['fbc']) === 1);

$event = [
    'order_id' => 'order_A1', 'item_id' => 'recharge-3', 'item_name' => 'Growth', 'amount_inr' => 999, 'paid_ts' => 1700005555,
    'context_json' => json_encode(PurchaseEventService::googleContext($cookies, 'G-TEST12345') + PurchaseEventService::metaContext($cookies, $server, '')),
];
TestRunner::same('Google Analytics', [
    'client_id' => '1234567890.1700000000',
    'timestamp_micros' => 1700005555000000,
    'consent' => ['ad_user_data' => 'GRANTED', 'ad_personalization' => 'DENIED'],
    'events' => [['name' => 'purchase', 'params' => [
        'transaction_id' => 'order_A1', 'value' => 999, 'currency' => 'INR',
        'items' => [['item_id' => 'recharge-3', 'item_name' => 'Growth', 'price' => 999, 'quantity' => 1]],
        'engagement_time_msec' => 100, 'session_id' => '1700001111',
    ]]],
], PurchaseEventService::googlePayload($event));
TestRunner::same('Meta', ['data' => [[
    'event_name' => 'Purchase', 'event_time' => 1700005555, 'event_id' => 'order_A1', 'action_source' => 'website',
    'event_source_url' => APP_URL . '/client_recharge.php',
    'user_data' => ['client_ip_address' => '203.0.113.7', 'client_user_agent' => 'Test Browser', 'fbp' => $cookies['_fbp'], 'fbc' => $cookies['_fbc']],
    'custom_data' => ['value' => 999, 'currency' => 'INR', 'content_type' => 'product', 'content_ids' => ['recharge-3']],
]]], PurchaseEventService::metaPayload($event));

// ---------------------------------------------------------------------
// Integration
// ---------------------------------------------------------------------
$pdo = TestRunner::db();
if ($pdo === null) {
    TestRunner::skip('purchase events: consent, once per order, retries', 'set TEST_DB_* to run integration tests');
    TestRunner::skip('partner code without cookies', 'set TEST_DB_* to run integration tests');
    return;
}
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
$pdo->exec('DROP TABLE IF EXISTS purchase_events, review_sessions, clients, system_settings, ak_outbox');
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
$pdo->exec('CREATE TABLE clients (id BIGINT UNSIGNED PRIMARY KEY) CHARSET=utf8mb4');
$pdo->exec('CREATE TABLE review_sessions (id BIGINT UNSIGNED PRIMARY KEY, client_id BIGINT UNSIGNED) CHARSET=utf8mb4');
$pdo->exec('CREATE TABLE system_settings (id INT AUTO_INCREMENT PRIMARY KEY, setting_key VARCHAR(100) UNIQUE, setting_value TEXT) CHARSET=utf8mb4');
$pdo->exec('INSERT INTO clients VALUES (1)');
$set = static function (string $key, string $value) use ($pdo): void {
    $pdo->prepare('REPLACE INTO system_settings (setting_key, setting_value) VALUES (?, ?)')->execute([$key, $value]);
};
$requests = [];
$answers = ['google' => 204, 'meta' => 200];
$service = new PurchaseEventService($pdo, static function (string $url, array $body) use (&$requests, &$answers): array {
    $who = str_contains($url, 'google') ? 'google' : 'meta';
    $requests[] = [$who, $url, $body];
    return ['status' => $answers[$who], 'body' => $answers[$who] === 400 ? '{"error":{"message":"Malformed access token TOKEN9"}}' : ''];
});
$order = static function (string $id) use ($service): void {
    $service->remember($id, 1, 'recharge-3', 'Growth', 999);
};
$stored = static fn(string $id): array|false => $pdo->query("SELECT * FROM purchase_events WHERE order_id = '{$id}'")->fetch(PDO::FETCH_ASSOC);
$sentTo = static function () use (&$requests): array {
    $who = array_column($requests, 0);
    $requests = [];
    return $who;
};
$cookiesBefore = $_COOKIE;
$_COOKIE = $cookies + [AttributionService::CONSENT_COOKIE => 'all-v2'];

$order('order_early');
$service->paid('order_early');
TestRunner::ok('before the migration a payment is not disturbed', true);
require_once TestRunner::path('app/services/GitHubUpdateService.php');
$split = new ReflectionMethod('GitHubUpdateService', 'splitSqlStatements');
$split->setAccessible(true);
$updater = (new ReflectionClass('GitHubUpdateService'))->newInstanceWithoutConstructor();
foreach ([1, 2] as $run) {
    foreach ($split->invoke($updater, TestRunner::source('database/migrations/2026_12_25_visitor_key_and_purchase_events.sql')) as $statement) {
        $pdo->exec($statement);
    }
}

$set('ga4_measurement_id', 'G-TEST12345');
$set('meta_pixel_id', '1234567890');
$order('order_nokeys');
TestRunner::same('without the two secrets nothing is stored', false, $stored('order_nokeys'));
$set('ga4_api_secret', 'SECRET8');
$set('meta_capi_token', 'TOKEN9');

unset($_COOKIE[AttributionService::CONSENT_COOKIE]);
$order('order_nochoice');
$_COOKIE[AttributionService::CONSENT_COOKIE] = 'necessary';
$order('order_rejected');
TestRunner::same('without consent nothing is stored', [false, false], [$stored('order_nochoice'), $stored('order_rejected')]);
$service->paid('order_rejected');
$service->sendDue();
TestRunner::same('and nothing is sent', [], $sentTo());

$_COOKIE[AttributionService::CONSENT_COOKIE] = 'all-v2';
$order('order_1');
$service->sendDue();
TestRunner::same('an order that is not paid is not reported', [], $sentTo());
$service->paid('order_1');
$service->paid('order_1');
$result = $service->sendDue();
TestRunner::same('a paid one goes to both', ['sent' => 2, 'failed' => 0], $result);
TestRunner::same('to the right addresses', [
    'https://www.google-analytics.com/mp/collect?measurement_id=G-TEST12345&api_secret=SECRET8',
    'https://graph.facebook.com/v27.0/1234567890/events',
], array_column($requests, 1));
TestRunner::same('Meta gets its token in the body, not in the address', 'TOKEN9', $requests[1][2]['access_token']);
$sentTo();
$service->paid('order_1');
$pdo->exec('UPDATE purchase_events SET next_attempt_at = NOW() - INTERVAL 1 MINUTE');
$service->sendDue();
TestRunner::same('and never again', [], $sentTo());
TestRunner::same('its visit details are wiped', null, $stored('order_1')['context_json']);

$order('order_2');
$_COOKIE[AttributionService::CONSENT_COOKIE] = 'necessary';
$service->dropIfConsentWithdrawn('order_2');
$service->paid('order_2');
$service->sendDue();
TestRunner::same('consent withdrawn while paying: not reported', [], $sentTo());
$_COOKIE[AttributionService::CONSENT_COOKIE] = 'all-v2';

$answers['meta'] = 400;
$order('order_3');
$service->paid('order_3');
$service->sendDue();
TestRunner::same('one refuses, the other is still told', ['google', 'meta'], $sentTo());
$row = $stored('order_3');
TestRunner::same('only the refused one waits, with its reason and without the token', ['sent', 'pending', 'Meta: HTTP 400 Malformed access token ***'], [$row['ga_status'], $row['meta_status'], $row['last_error']]);
$service->sendDue();
TestRunner::same('it is not tried again at once', [], $sentTo());
$answers['meta'] = 200;
$pdo->exec('UPDATE purchase_events SET next_attempt_at = NOW()');
$service->sendDue();
TestRunner::same('and later only to the one that refused', ['meta'], $sentTo());
TestRunner::same('then the admin sees both as sent', ['sent', 'sent', null], array_values(array_diff_key($service->forOrders(['order_3', 'x'])['order_3'], ['order_id' => 1])));

$answers = ['google' => 0, 'meta' => 0];
$order('order_4');
$service->paid('order_4');
$service->sendDue();
$pdo->exec("UPDATE purchase_events SET paid_at = NOW() - INTERVAL 49 HOUR, next_attempt_at = NOW() WHERE order_id = 'order_4'");
$sentTo();
$service->sendDue();
$row = $stored('order_4');
TestRunner::same('after two days it gives up and forgets the visit', [[], 'failed', 'failed', null], [$sentTo(), $row['ga_status'], $row['meta_status'], $row['context_json']]);

$order('order_5');
$pdo->exec("UPDATE purchase_events SET created_at = NOW() - INTERVAL 8 DAY WHERE order_id = 'order_5'");
$service->sendDue();
TestRunner::same('an order never paid is forgotten after a week', false, $stored('order_5'));
$columns = $pdo->query('SHOW COLUMNS FROM purchase_events')->fetchAll(PDO::FETCH_COLUMN);
TestRunner::same('the table has no place for a name, phone or email', ['item_name'], array_values(preg_grep('/name|mobile|phone|email/i', $columns)));
$_COOKIE = $cookiesBefore;

// ---------------------------------------------------------------------
// The partner code survives a visitor who rejects cookies
// ---------------------------------------------------------------------
foreach (preg_split('/;\s*$/m', preg_replace('/^\s*--.*$/m', '', TestRunner::between(TestRunner::source('database/migrations/2026_11_21_ak_earn_connector.sql'), 'CREATE TABLE IF NOT EXISTS ak_outbox', 'CREATE TABLE IF NOT EXISTS ak_daily_visits'))) as $statement) {
    if (trim($statement) !== '') {
        $pdo->exec($statement);
    }
}
// Each step is its own process, as each request is. $session is what PHP
// would have kept between them; no cookie is ever set.
$session = [];
$request = static function (string $code, array $get = [], array $cookie = []) use (&$session): void {
    $script = 'ini_set("session.use_cookies", "0"); ini_set("session.save_path", sys_get_temp_dir());'
        . 'require ' . var_export(TestRunner::path('app/services/AkEarnService.php'), true) . ';'
        . 'require_once ' . var_export(TestRunner::path('app/config/database.php'), true) . ';'
        . '$_GET = ' . var_export($get, true) . '; $_COOKIE = ' . var_export($cookie, true) . ';'
        . 'secureSessionStart(); $_SESSION = ' . var_export($session, true) . ';'
        . $code . ' echo json_encode($_SESSION); session_destroy();';
    $out = (string)shell_exec('AK_EARN_SECRET=test ' . escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($script) . ' 2>&1');
    $session = json_decode($out, true) ?? ['broken' => $out];
};
$refOf = static fn(string $event): ?string => $pdo->query("SELECT ref_code FROM ak_outbox WHERE event_id = '{$event}'")->fetchColumn() ?: null;

$request('AkEarnService::rememberRef();', ['ref' => 'part-ner7']);
TestRunner::same('the link is opened: the code is in the session', ['ak_ref' => 'PARTNER7'], $session);
$request('AkEarnService::rememberRef();');
$request('(new AkEarnService(getPDO()))->queueSignup("Asha", "9876543210", "a@b.c");');
TestRunner::same('the sign-up on a later page is credited to the partner', 'PARTNER7', $refOf('signup-9876543210'));
$request('AkEarnService::rememberRef();', ['ref' => 'NEW1'], ['ak_ref' => 'OLDCOOKIE']);
TestRunner::same('the last link wins, also over an older cookie', ['ak_ref' => 'NEW1'], $session);

$session = [];
$request('(new AkEarnService(getPDO()))->queueOrder("order_X", 999, "recharge-1", "Asha", "9876543210", "created");');
TestRunner::same('a payment on another day finds the code of the sign-up', 'PARTNER7', $refOf('order_created-order_X'));
$request('(new AkEarnService(getPDO()))->queueOrder("order_Y", 999, "recharge-1", "Dev", "9000000000", "paid");');
TestRunner::same('a customer without a partner gets none', null, $refOf('payment_success-order_Y'));
$pdo->exec('UPDATE ak_outbox SET created_at = NOW() - INTERVAL 31 DAY');
$request('(new AkEarnService(getPDO()))->queueOrder("order_Z", 999, "recharge-1", "Asha", "9876543210", "paid");');
TestRunner::same('after 30 days the partner period is over', null, $refOf('payment_success-order_Z'));
$request('AkEarnService::rememberRef();', [], ['ak_ref' => 'COOKIE5']);
TestRunner::same('a code from an accepted cookie is kept too', ['ak_ref' => 'COOKIE5'], $session);

// Its foreign key would stop other suites from dropping `clients`.
$pdo->exec('DROP TABLE purchase_events, ak_outbox');
