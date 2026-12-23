<?php
declare(strict_types=1);

/**
 * Who sees the visible captcha, and who does not.
 *
 * The rule, in the owner's words: only when somebody asks for an OTP more
 * than three times, or when the email address looks like it belongs to a
 * robot. Nobody else.
 */

require_once TestRunner::path('app/services/CaptchaService.php');
require_once TestRunner::path('app/helpers/captcha_helper.php');

$pdo = TestRunner::db();
if ($pdo === null) {
    TestRunner::skip('captcha rules for OTP and sign-up', 'set TEST_DB_* to run integration tests');
    return;
}

$pdo->exec("
    CREATE TABLE IF NOT EXISTS rate_limit_buckets (
        bucket_key VARCHAR(190) NOT NULL PRIMARY KEY,
        action_key VARCHAR(60) NOT NULL,
        hit_count INT UNSIGNED NOT NULL DEFAULT 0,
        window_started_at DATETIME NOT NULL,
        blocked_until DATETIME NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_rlb_window (window_started_at),
        KEY idx_rlb_action (action_key)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");
$pdo->exec("
    CREATE TABLE IF NOT EXISTS system_settings (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        setting_key VARCHAR(120) NOT NULL UNIQUE,
        setting_value LONGTEXT NULL,
        value_type VARCHAR(20) NOT NULL DEFAULT 'string',
        updated_by_admin_id BIGINT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");
$pdo->exec("DELETE FROM system_settings WHERE setting_key LIKE 'captcha%' AND setting_key <> 'captcha_signing_key'");
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
if (session_status() !== PHP_SESSION_ACTIVE) {
    TestRunner::skip('captcha rules for OTP and sign-up', 'no session available here');
    return;
}

$clear = static function () use ($pdo): void {
    $pdo->exec("DELETE FROM rate_limit_buckets WHERE action_key LIKE 'otp:%' OR action_key LIKE 'register:%'");
    unset($_SESSION['_otp_requests']);
};
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
$owner = 'rameshbhai.patel@gmail.com';

// ---------------------------------------------------------------------
// OTP: three without, the fourth with
// ---------------------------------------------------------------------
$clear();
for ($i = 1; $i <= 3; $i++) {
    TestRunner::ok("OTP request {$i} of a day has no captcha", !captchaRequiredForOtp($pdo, $owner));
    TestRunner::ok("OTP request {$i} is accepted", captchaCountOtpRequest($owner));
}
TestRunner::ok('the fourth OTP request asks for the captcha', captchaRequiredForOtp($pdo, $owner));
TestRunner::ok('already when the page opens, before the address is typed', captchaRequiredForOtp($pdo, ''));

unset($_SESSION['_otp_requests']);
TestRunner::ok('a new browser does not reset the count of that account', captchaRequiredForOtp($pdo, $owner));
TestRunner::ok('another person is not affected', !captchaRequiredForOtp($pdo, 'kiran.shah@yahoo.in'));

$pdo->exec("UPDATE rate_limit_buckets SET window_started_at = NOW() - INTERVAL 2 DAY WHERE action_key LIKE 'otp:%'");
TestRunner::ok('the next day starts from zero', !captchaRequiredForOtp($pdo, $owner));

$clear();
TestRunner::ok('an automated address gets it at the first request', captchaRequiredForOtp($pdo, 'x8k2@mailinator.com'));
$allowed = 0;
for ($i = 0; $i < 20; $i++) {
    $allowed += captchaCountOtpRequest($owner) ? 1 : 0;
}
TestRunner::same('even with a solved captcha no more than 12 OTPs a day', 12, $allowed);

// ---------------------------------------------------------------------
// Sign-up
// ---------------------------------------------------------------------
$clear();
TestRunner::ok('a normal sign-up has no captcha', !captchaRequiredForRegistration($pdo, $owner));
TestRunner::ok('an automated address does', captchaRequiredForRegistration($pdo, 'x8k2@mailinator.com'));
for ($i = 0; $i < 4; $i++) {
    rateLimitHit('register:ip', rateLimitClientIp(), 30, CAPTCHA_SIGNUP_WINDOW_SECONDS);
}
TestRunner::ok('the fifth new account from one place in an hour has none', !captchaRequiredForRegistration($pdo, $owner));
rateLimitHit('register:ip', rateLimitClientIp(), 30, CAPTCHA_SIGNUP_WINDOW_SECONDS);
TestRunner::ok('the sixth does', captchaRequiredForRegistration($pdo, $owner));

// ---------------------------------------------------------------------
// Login
// ---------------------------------------------------------------------
for ($i = 0; $i < 5; $i++) {
    rateLimitHit('login:email', $owner, 8, 900);
}
TestRunner::ok('wrong passwords never bring up a captcha', !captchaRequiredForLogin($pdo, $owner));
rateLimitReset('login:email', $owner);
$clear();
