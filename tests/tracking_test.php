<?php
declare(strict_types=1);

/**
 * Tags load only after consent, no event carries personal details, and the
 * advertisement behind a sign-up or payment is saved.
 */

$head = TestRunner::source('app/views/partials/analytics_head.php');
$banner = TestRunner::source('app/views/partials/cookie_banner.php');
$event = TestRunner::source('app/views/partials/track_event.php');

// ---------------------------------------------------------------------
// Consent. The browser check proves it; these keep it from slipping back.
// ---------------------------------------------------------------------
$start = TestRunner::between($head, 'function akStartTags(){', "if (/(?:^|; )ak_cookie_consent=all-v2");
TestRunner::ok('both tags load from inside akStartTags()', str_contains($start, 'googletagmanager.com/gtag/js') && str_contains($start, 'connect.facebook.net'));
TestRunner::ok(
    'and from nowhere else',
    !str_contains(str_replace($start, '', $head), 'googletagmanager.com') && !preg_match('/<script[^>]+src=/', $head)
);
TestRunner::ok('an event without consent goes nowhere', str_contains($event, 'if (!window.akTagsStarted) { finish(); return; }'));
TestRunner::ok('the accepted value is the same in PHP and in the page', str_contains($head, 'ak_cookie_consent=all-v2') && str_contains(TestRunner::source('app/services/AttributionService.php'), "CONSENT_GIVEN = 'all-v2'"));
TestRunner::ok('the choice can be changed later', str_contains($banner, 'akCookieReopen') && str_contains(TestRunner::source('public/privacy.php'), 'id="akCookieReopen"'));
TestRunner::ok('the Meta ID is validated before it reaches the script', str_contains($head, "preg_match('/^[0-9]{5,20}$/', \$metaPixelId)"));

// ---------------------------------------------------------------------
// Personal details
// ---------------------------------------------------------------------
TestRunner::ok('the Pixel cannot be told remotely to read form fields', str_contains($start, 'fbq.disableConfigLoading = true;') && str_contains($start, "fbq('set', 'autoConfig', false"));
TestRunner::ok('the Pixel is started without visitor details', (bool)preg_match("/fbq\('init', '<\?= \\\$metaPixelId \?>'\);/", $start));
$forgot = TestRunner::source('app/views/auth/forgot_password.php');
TestRunner::ok(
    'a password reset link never reaches Google or Meta',
    strpos($forgot, '$withoutTags = true;') < strpos($forgot, 'public_head.php') && str_contains($forgot, '<meta name="referrer" content="origin">')
);
$calls = '';
foreach (['app/views/client/register.php', 'app/views/partials/analytics_head.php'] as $file) {
    preg_match_all('/trackEvent\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\)/', TestRunner::source($file), $m);
    $calls .= implode("\n", $m[0]) . "\n";
}
TestRunner::same('the three browser events are sent', 3, preg_match_all("/trackEvent\('(sign_up|call_click|whatsapp_click)'/", $calls));
TestRunner::ok('none of them passes a name, phone or email', !preg_match('/email|mobile|phone|contact|owner|business|link\.href/i', $calls), $calls);

// ---------------------------------------------------------------------
// The partner tag sets cookies too
// ---------------------------------------------------------------------
$partner = TestRunner::source('app/views/partials/ak_connect_tag.php');
TestRunner::ok('the AK Earn tag is added by script, never printed', preg_match('/<script[^>]+src=/', $partner) === 0 && str_contains($partner, '/connector/ak-connect.js'));
TestRunner::ok('only for a visitor who has accepted', str_contains($partner, "addEventListener('akCookiesAccepted', start)") && preg_match('/^\s*start\(\);/m', $partner) === 0);
TestRunner::ok('the banner tells it so, and only on "Accept all"', str_contains(TestRunner::between($banner, 'if (value === ACCEPTED) {', '} else if (before === ACCEPTED)'), "new Event('akCookiesAccepted')") && substr_count($banner, 'akCookiesAccepted') === 1);

// ---------------------------------------------------------------------
// Ad source
// ---------------------------------------------------------------------
require_once TestRunner::path('app/services/AttributionService.php');
TestRunner::same(
    'only the five known fields are kept, tidied',
    ['utm_source' => 'google', 'utm_campaign' => 'દિવાળી 2026', 'gclid' => 'Cj0KCQ-_x.y'],
    AttributionService::clean(['utm_source' => " google\n", 'utm_medium' => '  ', 'utm_campaign' => 'દિવાળી 2026', 'gclid' => 'Cj0KCQ-_x.y', 'fbclid' => ['a'], 'email' => 'a@b.c'])
);
TestRunner::same('a broken click ID is dropped, not shortened', [], AttributionService::clean(['gclid' => '<script>', 'fbclid' => str_repeat('a', 513)]));
TestRunner::same('an over-long campaign name is cut to fit', 150, mb_strlen(AttributionService::clean(['utm_campaign' => str_repeat('ન', 400)])['utm_campaign']));
$_COOKIE = [AttributionService::COOKIE => 'utm_source=meta&fbclid=Iw1'];
TestRunner::same('the saved source is ignored without consent', [], AttributionService::current());
$_COOKIE[AttributionService::CONSENT_COOKIE] = 'all-v2';
TestRunner::same('and used with it', ['utm_source' => 'meta', 'fbclid' => 'Iw1'], AttributionService::current());

$pdo = TestRunner::db();
if ($pdo === null) {
    $_COOKIE = [];
    TestRunner::skip('ad source: saved on the account and on payments', 'set TEST_DB_* to run integration tests');
    return;
}
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
$pdo->exec('DROP TABLE IF EXISTS clients, payment_transactions');
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
$pdo->exec('CREATE TABLE clients (id BIGINT UNSIGNED PRIMARY KEY) CHARSET=utf8mb4');
$pdo->exec('CREATE TABLE payment_transactions (id BIGINT UNSIGNED PRIMARY KEY, client_id BIGINT UNSIGNED) CHARSET=utf8mb4');
$pdo->exec('INSERT INTO clients VALUES (1), (2)');
$pdo->exec('INSERT INTO payment_transactions VALUES (1, 1), (2, 1), (3, 2)');
$source = new AttributionService($pdo);
$source->saveForClient(1);
TestRunner::same('before the migration nothing breaks', [], $source->forAllClients());

require_once TestRunner::path('app/services/GitHubUpdateService.php');
$split = new ReflectionMethod('GitHubUpdateService', 'splitSqlStatements');
$split->setAccessible(true);
$updater = (new ReflectionClass('GitHubUpdateService'))->newInstanceWithoutConstructor();
foreach ($split->invoke($updater, TestRunner::source('database/migrations/2026_12_24_ad_source_and_payment_checks.sql')) as $statement) {
    $pdo->exec($statement);
}
$source->saveForClient(1);
TestRunner::same('the source is saved on the new account', [1 => ['utm_source' => 'meta', 'fbclid' => 'Iw1']], $source->forAllClients());
$payment = static fn(int $id): array => AttributionService::clean($pdo->query("SELECT * FROM payment_transactions WHERE id = {$id}")->fetch(PDO::FETCH_ASSOC));
$_COOKIE[AttributionService::COOKIE] = 'utm_source=google&gclid=G1';
$source->saveForPayment(1, 1);
TestRunner::same('a payment gets the latest click', ['utm_source' => 'google', 'gclid' => 'G1'], $payment(1));
$_COOKIE = [];
$source->saveForPayment(2, 1);
TestRunner::same('or else the source of the account', ['utm_source' => 'meta', 'fbclid' => 'Iw1'], $payment(2));
$source->saveForPayment(3, 2);
TestRunner::same('or stays empty when none is known', [], $payment(3));
