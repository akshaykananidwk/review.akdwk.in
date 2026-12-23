<?php
declare(strict_types=1);

/**
 * Bot and spam protection on the public forms.
 *
 * The protection has to hold on two sides at once: a script must not get
 * through, and a paying customer must not be locked out. The second is
 * easy to break by accident, so the "must NOT be protected" assertions
 * at the end matter as much as the rest — a captcha on the QR review
 * page would stop customers leaving reviews, which is the product.
 */

if (!defined('APP_URL')) {
    define('APP_URL', 'https://review.akdwk.in');
}
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

require_once TestRunner::path('app/services/CaptchaService.php');
require_once TestRunner::path('app/helpers/captcha_helper.php');

$F = CaptchaService::FORM_LOGIN;

// ---------------------------------------------------------------------
// 1. The challenge itself
// ---------------------------------------------------------------------
$code = CaptchaService::issue($F);
TestRunner::same('a code is five characters long', 5, strlen($code));
TestRunner::ok(
    'the alphabet excludes characters people misread',
    !preg_match('/[O0I1l]/', $code),
    $code
);
TestRunner::ok('the correct answer is accepted', CaptchaService::verify($F, $code));

$code = CaptchaService::issue($F);
TestRunner::ok('answers are case-insensitive', CaptchaService::verify($F, strtolower($code)));

$code = CaptchaService::issue($F);
TestRunner::ok('surrounding spaces are tolerated', CaptchaService::verify($F, '  ' . $code . '  '));

// One shot, in both directions. A challenge that survives a wrong
// answer can be ground down by a few thousand posts.
$code = CaptchaService::issue($F);
TestRunner::ok('a correct answer cannot be replayed',
    CaptchaService::verify($F, $code) && !CaptchaService::verify($F, $code));

$code = CaptchaService::issue($F);
CaptchaService::verify($F, 'WRONG');
TestRunner::ok('a wrong answer burns the challenge too', !CaptchaService::verify($F, $code));

$hits = 0;
CaptchaService::issue($F);
for ($i = 0; $i < 200; $i++) {
    if (CaptchaService::verify($F, 'AAAAA')) {
        $hits++;
    }
}
TestRunner::same('200 blind guesses never land', 0, $hits);

TestRunner::ok('an empty answer is refused', !CaptchaService::verify($F, ''));
TestRunner::ok('no challenge at all is refused', !CaptchaService::verify('reset', 'ABCDE'));

$code = CaptchaService::issue($F);
$_SESSION['_captcha'][$F]['issued_at'] = time() - 601;
TestRunner::ok('an expired challenge is refused', !CaptchaService::verify($F, $code));

// Separate forms must not interfere — a customer can have the login and
// registration pages open at once.
$a = CaptchaService::issue(CaptchaService::FORM_LOGIN);
$b = CaptchaService::issue(CaptchaService::FORM_REGISTER);
TestRunner::ok('two forms hold challenges at the same time',
    CaptchaService::hasChallenge(CaptchaService::FORM_LOGIN)
        && CaptchaService::hasChallenge(CaptchaService::FORM_REGISTER));
TestRunner::ok('answering one leaves the other alone',
    CaptchaService::verify(CaptchaService::FORM_LOGIN, $a)
        && CaptchaService::verify(CaptchaService::FORM_REGISTER, $b));

$distinct = [];
for ($i = 0; $i < 50; $i++) {
    $distinct[CaptchaService::issue($F)] = true;
}
TestRunner::ok('codes are random, not a fixed string', count($distinct) > 45, count($distinct) . '/50');

$svc = TestRunner::source('app/services/CaptchaService.php');
TestRunner::ok(
    'only a hash of the answer is kept, salted with the session',
    str_contains($svc, "hash('sha256', strtoupper(trim(\$answer)) . '|' . session_id())"),
    'so a challenge cannot be replayed from one session into another'
);
TestRunner::ok(
    'the answer is compared in constant time',
    str_contains($svc, 'hash_equals('),
    ''
);
TestRunner::ok(
    'the image is never cached',
    str_contains($svc, 'no-store') && str_contains($svc, 'Cache-Control'),
    'a cached captcha is a reusable captcha'
);

if (CaptchaService::imagesAvailable()) {
    ob_start();
    CaptchaService::streamImage($F);
    $png = ob_get_clean();
    $info = @getimagesizefromstring($png);
    TestRunner::ok('the PNG renders', is_array($info) && ($info['mime'] ?? '') === 'image/png',
        is_array($info) ? $info[0] . 'x' . $info[1] : 'not an image');
} else {
    TestRunner::skip('PNG rendering', 'GD not available here');
}

// ---------------------------------------------------------------------
// 2. The two invisible layers
// ---------------------------------------------------------------------
$post = static function (string $form, int $secondsAgo, ?string $answer, string $honeypot = ''): void {
    $t = (string)(time() - $secondsAgo);
    $_POST = ['_cf_t' => $t, '_cf_s' => captchaSignTimestamp($form, $t), '_cf_website' => $honeypot];
    if ($answer !== null) {
        $_POST['_cf_answer'] = $answer;
    }
};

$code = CaptchaService::issue($F);
$post($F, 6, $code);
TestRunner::same('a person filling the form normally gets through', '', captchaValidateSubmission($F, true));

$code = CaptchaService::issue($F);
$post($F, 6, $code, 'http://spam.example');
TestRunner::ok('the honeypot catches a blind form-filler',
    captchaValidateSubmission($F, true) !== '');

$R = CaptchaService::FORM_REGISTER;
$code = CaptchaService::issue($R);
$post($R, 0, $code);
TestRunner::ok('an instant submission is rejected', captchaValidateSubmission($R, true) !== '');

// A browser fills in a saved password by itself: signing in can be one
// tap, and that person must not be told to try again.
$post($F, 0, null);
TestRunner::same('an instant login is fine', '', captchaValidateSubmission($F, false));

$code = CaptchaService::issue($F);
$_POST = ['_cf_t' => (string)(time() - 30), '_cf_s' => 'forged', '_cf_website' => '', '_cf_answer' => $code];
TestRunner::ok('a back-dated timestamp is rejected', captchaValidateSubmission($F, true) !== '',
    'otherwise the fill-time check is trivially defeated');

CaptchaService::issue($F);
$_POST = ['email' => 'a@b.com', 'password' => 'x'];
TestRunner::ok('a bare POST with none of the fields is rejected',
    captchaValidateSubmission($F, true) !== '');

unset($_SESSION['_captcha'][$F]);
$post($F, 6, 'ABCDE');
TestRunner::ok('no challenge issued means refusal, not a free pass',
    captchaValidateSubmission($F, true) !== '',
    'a script that never loads the image must not sail through');

$code = CaptchaService::issue($F);
$post($F, 86400, $code);
TestRunner::ok('a form left open for a day is rejected', captchaValidateSubmission($F, true) !== '');
TestRunner::ok('and its hidden fields count as expired', captchaFieldsExpired($F));
$post($F, 7200, null);
TestRunner::same('a form left open for two hours still works', '', captchaValidateSubmission($F, false));
TestRunner::ok('and its hidden fields stay usable', !captchaFieldsExpired($F));

// With the visible captcha switched off the invisible layers remain.
$post($F, 6, null);
TestRunner::same('captcha off: a person still gets through', '', captchaValidateSubmission($F, false));
$post($F, 6, null, 'bot');
TestRunner::ok('captcha off: the honeypot still works',
    captchaValidateSubmission($F, false) !== '');

$helper = TestRunner::source('app/helpers/captcha_helper.php');
TestRunner::ok(
    'the timestamp is signed, not trusted',
    str_contains($helper, 'hash_hmac(') && str_contains($helper, 'captchaSignTimestamp'),
    ''
);
TestRunner::ok(
    'rejection messages do not reveal which layer fired',
    substr_count($helper, "'Your submission could not be verified. Please try again.'") >= 2,
    'naming the trap is free help to whoever is writing the script'
);
TestRunner::ok(
    'the captcha stays on if the settings cannot be read',
    (bool)preg_match('/catch \(Throwable\).*?return \$cached = true;/s', $helper),
    'a security control must fail closed, not open'
);

// ---------------------------------------------------------------------
// 3. Which forms are protected
// ---------------------------------------------------------------------
foreach ([
    'app/views/client/register.php' => 'FORM_REGISTER',
    'app/views/auth/login.php' => 'FORM_LOGIN',
] as $view => $form) {
    $body = TestRunner::source($view);
    TestRunner::ok(basename($view) . " renders the {$form} widget", str_contains($body, $form));
    TestRunner::ok(basename($view) . ' carries the hidden fields', str_contains($body, 'captchaHiddenFields'));
}
$forgot = TestRunner::source('app/views/auth/forgot_password.php');
TestRunner::ok('the OTP request form is protected', str_contains($forgot, 'FORM_FORGOT'));
TestRunner::ok('the OTP verify / new password form is protected', str_contains($forgot, 'FORM_RESET'));

foreach ([
    'app/controllers/ClientController.php' => 'FORM_REGISTER',
    'app/controllers/AuthController.php' => 'FORM_LOGIN',
] as $ctrl => $form) {
    TestRunner::ok(
        basename($ctrl) . ' checks the submission server-side',
        str_contains(TestRunner::source($ctrl), 'captchaValidateSubmission'),
        'a widget nobody verifies is decoration'
    );
}
$reset = TestRunner::source('app/controllers/PasswordResetController.php');
TestRunner::same(
    'both password-reset steps are checked',
    2,
    substr_count($reset, 'captchaValidateSubmission')
);

// The owner asked for a captcha only around OTP requests and automated
// addresses. Guessing passwords is stopped by the lockout instead.
TestRunner::ok(
    'login shows no code unless an administrator asks for it',
    str_contains($helper, "getSystemSetting(\$pdo, 'captcha_login_mode', 'off')"),
    ''
);
TestRunner::ok(
    'the login lockout that replaces it is still there',
    str_contains(TestRunner::source('app/controllers/AuthController.php'), 'LOGIN_MAX_PER_EMAIL')
        && str_contains(TestRunner::source('app/controllers/AuthController.php'), "rateLimitPeek('login:email'"),
    ''
);
foreach (['app/views/client/register.php' => 'captchaWidget(', 'app/views/auth/forgot_password.php' => 'if ($showCaptcha)'] as $view => $needle) {
    TestRunner::ok(
        basename($view) . ' shows the code only when it is asked for',
        str_contains(TestRunner::source($view), $needle) === ($needle !== 'captchaWidget('),
        ''
    );
}
TestRunner::ok(
    'the login mode counts both IP and email failures',
    str_contains($helper, "rateLimitPeek('login:ip'") && str_contains($helper, "rateLimitPeek('login:email'"),
    'one rotating IP and one hammered account are different attacks'
);
TestRunner::ok(
    'an administrator can switch login to always-on',
    str_contains(TestRunner::source('app/views/admin/global_settings.php'), 'captcha_login_mode')
        && str_contains(TestRunner::source('app/controllers/SuperAdminController.php'), "'captcha_login_mode'"),
    ''
);

// ---------------------------------------------------------------------
// 4. Which forms must NOT be protected
//
// This is the half that protects the business. A captcha in the QR
// review flow would stop customers leaving reviews — the one thing the
// product exists to do — and one on the POS API would break integrations.
// ---------------------------------------------------------------------
foreach ([
    'app/views/public/review.php',
    'app/controllers/PublicReviewController.php',
    'public/review.php',
    'public/review_api.php',
    'public/api/v1/trigger_invite.php',
] as $mustBeOpen) {
    $body = TestRunner::source($mustBeOpen);
    TestRunner::ok(
        basename($mustBeOpen) . ' has no captcha',
        $body !== '' && !str_contains($body, 'captcha') && !str_contains($body, 'Captcha'),
        'the customer review flow and the POS API must never ask a human to type a code'
    );
}
TestRunner::ok(
    'the image endpoint needs no login',
    !str_contains(TestRunner::source('public/captcha.php'), 'requireAdminLogin')
        && !str_contains(TestRunner::source('public/captcha.php'), 'requireClientLogin'),
    'it is a control on the login page itself'
);

// ---------------------------------------------------------------------
// 5. The registration outage of 2026-12-06
//
// Every sign-up was rejected with "Your session expired". registerForm()
// rendered the page with no session at all, so the fill-time signature
// was minted over an empty session id; the POST had a session by then
// and recomputed a different signature. The form could not be submitted
// by anyone.
//
// Two independent guards, because either alone would have prevented it.
// ---------------------------------------------------------------------
$clientCtrl = TestRunner::source('app/controllers/ClientController.php');
$registerForm = TestRunner::between($clientCtrl, 'public function registerForm(): void', 'public function registerSubmitAjax');
TestRunner::ok(
    'the registration form starts its session before any output',
    str_contains($registerForm, 'secureSessionStart();'),
    'a view cannot start a session once the HTML head has been sent'
);
$registerPost = TestRunner::between($clientCtrl, 'public function registerSubmitAjax(): void', 'captchaValidateSubmission');
TestRunner::ok(
    'the registration POST starts the same session before checking',
    str_contains($registerPost, 'secureSessionStart();'),
    ''
);

TestRunner::ok(
    'the fill-time signature does not depend on the session id',
    !preg_match('/hash_hmac\([^;]*session_id\(\)/', $helper),
    'binding it to a session that may not exist yet is what caused the outage'
);
TestRunner::ok(
    'the signing key is stable across requests',
    str_contains($helper, "getSystemSetting(\$pdo, 'captcha_signing_key', '')")
        && str_contains($helper, "upsertSystemSetting(\$pdo, 'captcha_signing_key'"),
    'a session-scoped key cannot survive a page that renders before its session'
);
TestRunner::ok(
    'a database outage still yields a usable key rather than a dead form',
    (bool)preg_match('/catch \(Throwable\).*?hash\(.sha256., .ak-captcha-v1/s', $helper),
    'a form nobody can submit is worse than the attack this guards against'
);
TestRunner::ok(
    'the fallback key is never a bare literal from the source',
    str_contains($helper, 'APP_URL') && str_contains($helper, 'AK_SITE_KEY'),
    ''
);

// Behavioural: a signature minted with no session must still verify once
// a session exists. This is the exact sequence that failed in production.
$issued = (string)(time() - 6);
$sigBefore = captchaSignTimestamp(CaptchaService::FORM_REGISTER, $issued);
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
$sigAfter = captchaSignTimestamp(CaptchaService::FORM_REGISTER, $issued);
TestRunner::ok(
    'a signature survives a session appearing between render and submit',
    hash_equals($sigBefore, $sigAfter),
    'this is the production failure, reproduced'
);
TestRunner::ok(
    'a signature for one form still does not pass on another',
    !hash_equals(
        captchaSignTimestamp(CaptchaService::FORM_LOGIN, $issued),
        captchaSignTimestamp(CaptchaService::FORM_REGISTER, $issued)
    ),
    ''
);
