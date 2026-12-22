<?php
declare(strict_types=1);

/**
 * The sign-up link in the review page footer, and tracing a new account
 * back to the business whose page it came from.
 */

$view = TestRunner::source('app/views/public/review.php');
$register = TestRunner::source('app/controllers/ClientController.php');

TestRunner::ok('the footer links to sign-up', str_contains($view, 'href="<?= htmlspecialchars($signupLink) ?>"'));
TestRunner::ok('the footer no longer shows a phone number', !str_contains($view, 'tel:'));
TestRunner::ok(
    'the link opens in a new tab',
    (bool)preg_match('/\$signupLink\) \?>" target="_blank" rel="noopener"/', $view),
    'a customer in the middle of a review must not lose it'
);
TestRunner::ok(
    'the source is remembered before the page is printed',
    (static function () use ($register): bool {
        $form = TestRunner::between($register, 'public function registerForm', 'public function registerSubmitAjax');
        $remember = strpos($form, '->remember()');
        return $remember !== false && $remember < strpos($form, 'views/client/register.php');
    })(),
    'a cookie cannot be set after output'
);
TestRunner::ok(
    'the AK Earn partner code is left alone',
    !preg_match("/ak_ref'|\\['ref'\\]/", TestRunner::source('app/services/SignupSourceService.php'))
);
TestRunner::ok(
    'the business name is escaped in the admin list',
    str_contains(
        TestRunner::source('app/views/admin/manage_businesses.php'),
        "htmlspecialchars((string)(\$businessNames[\$sourceId] ?? 'Deleted business'))"
    )
);
TestRunner::ok('the cookie is in the privacy policy', str_contains(TestRunner::source('public/privacy.php'), 'krs_from'));

// ---------------------------------------------------------------------
// Integration
// ---------------------------------------------------------------------
$pdo = TestRunner::db();
if ($pdo === null) {
    TestRunner::skip('sign-up source: recorded and listed', 'set TEST_DB_* to run integration tests');
    return;
}

if (!defined('APP_URL')) {
    define('APP_URL', 'https://example.test');
}
require_once TestRunner::path('app/services/SignupSourceService.php');

$pdo->exec('DROP TABLE IF EXISTS clients');
$pdo->exec('CREATE TABLE clients (id BIGINT UNSIGNED PRIMARY KEY, business_name VARCHAR(180)) CHARSET=utf8mb4');
$pdo->exec("INSERT INTO clients VALUES (1, 'AK Computer'), (2, 'New Shop'), (3, 'Third Shop'), (4, 'Walk-in')");

$source = new SignupSourceService($pdo);
$savedGet = $_GET;
$savedCookie = $_COOKIE;

$_GET = ['from' => '1'];
$_COOKIE = [];
$source->record(2);
TestRunner::same('a missing column does not break registration', [], $source->all());

$migration = (string)file_get_contents(TestRunner::path('database/migrations/2026_12_22_signup_source.sql'));
$sql = preg_replace('/^--.*$/m', '', $migration) ?? '';
foreach ([1, 2] as $run) {
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
        $pdo->exec($statement);
    }
}
TestRunner::ok('the migration can run twice', (bool)$pdo->query("SHOW COLUMNS FROM clients LIKE 'referred_by_client_id'")->fetch());

$source->record(2);
TestRunner::same('the link names the source', [2 => 1], $source->all());

$_GET = [];
$_COOKIE = ['krs_from' => '1'];
$source->record(3);
TestRunner::same('a later visit is still traced', [2 => 1, 3 => 1], $source->all());

$_GET = ['from' => '2'];
TestRunner::same('the newest link wins over the remembered one', 2, $source->current());

$_COOKIE = [];
foreach (['999', '0', '-1', '1 OR 1=1', '1abc', '', str_repeat('9', 30), ['1']] as $bad) {
    $_GET = ['from' => $bad];
    TestRunner::same('ignored: ' . json_encode($bad), null, $source->current());
}

$_GET = ['from' => '4'];
$source->record(4);
TestRunner::ok('a business cannot be its own source', !isset($source->all()[4]));

$_GET = $savedGet;
$_COOKIE = $savedCookie;
