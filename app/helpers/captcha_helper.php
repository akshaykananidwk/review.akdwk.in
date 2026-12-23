<?php
declare(strict_types=1);

require_once __DIR__ . '/../services/CaptchaService.php';
require_once __DIR__ . '/settings_helper.php';
require_once __DIR__ . '/bot_email_helper.php';

/**
 * Bot protection for the public forms.
 *
 * Three layers, strongest first in effect but cheapest first for the
 * visitor:
 *
 *  1. Honeypot — a field a human never sees and never fills. Costs a
 *     real visitor nothing and catches every form-filler that posts
 *     every input it finds.
 *  2. Fill time — a signed timestamp. A person needs seconds to read a
 *     form; a script posts in milliseconds. Signed so it cannot simply
 *     be back-dated.
 *  3. Captcha — the visible challenge. Almost nobody sees it: only
 *     someone who keeps asking for one OTP after another, or whose email
 *     address looks like it belongs to a script. See
 *     captchaRequiredForOtp() and captchaRequiredForRegistration().
 *
 * Layers 1 and 2 run on every protected form regardless of the captcha
 * setting, because they are invisible. Turning the captcha off in
 * Global Settings therefore still leaves the site better defended than
 * it was.
 */

/**
 * Seconds a person needs at the very least. Zero for login: the browser
 * fills in a saved password by itself, so an honest sign-in can be one
 * tap, and that form has its own lockout after repeated failures. The
 * OTP forms are short, and the address may be filled in as well.
 */
const CAPTCHA_MIN_FILL_SECONDS = ['login' => 0, 'forgot' => 1, 'reset' => 1, 'register' => 2];

/** Half a day: a shopkeeper may be called away in the middle of a form. */
const CAPTCHA_MAX_FORM_AGE_SECONDS = 43200;

/** OTP requests are counted over one day, sign-ups over one hour. */
const CAPTCHA_OTP_WINDOW_SECONDS = 86400;
const CAPTCHA_SIGNUP_WINDOW_SECONDS = 3600;

/**
 * One mobile network puts thousands of phones behind a single address,
 * so a count per address only says something when it is much higher than
 * what one person does.
 */
const CAPTCHA_OTP_PER_IP = 20;
const CAPTCHA_SIGNUPS_PER_IP = 5;

/** Is the visible captcha switched on at all? */
function captchaEnabled(?PDO $pdo = null): bool
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    try {
        $pdo = $pdo ?? getPDO();
        return $cached = (int)getSystemSetting($pdo, 'captcha_enabled', '1') === 1;
    } catch (Throwable) {
        // Settings unreadable: keep the captcha on. This is a security
        // control, so the safe direction is "protected", not "open".
        return $cached = true;
    }
}

/**
 * Must this OTP request carry a captcha?
 *
 * The first three requests of a day never do. From the fourth on, or
 * when the address looks automated, the visitor types a code first.
 */
function captchaRequiredForOtp(PDO $pdo, string $email): bool
{
    if (!captchaEnabled($pdo)) {
        return false;
    }
    $limit = max(1, (int)getSystemSetting($pdo, 'captcha_otp_requests_before', '3'));
    if (count(captchaRecentOtpRequests()) >= $limit) {
        return true;
    }
    require_once __DIR__ . '/rate_limit_helper.php';
    if (rateLimitPeek('otp:ip', rateLimitClientIp(), CAPTCHA_OTP_WINDOW_SECONDS) >= CAPTCHA_OTP_PER_IP) {
        return true;
    }
    if ($email === '') {
        return false;
    }
    return emailLooksAutomated($email)
        || rateLimitPeek('otp:email', strtolower($email), CAPTCHA_OTP_WINDOW_SECONDS) >= $limit;
}

/**
 * Count one accepted OTP request. Called for unknown addresses too, so
 * the captcha never tells anyone whether an account exists.
 *
 * @return bool false when even a solved captcha is not enough any more
 */
function captchaCountOtpRequest(string $email): bool
{
    require_once __DIR__ . '/rate_limit_helper.php';
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['_otp_requests'] = [...captchaRecentOtpRequests(), time()];
    }
    $byEmail = rateLimitHit('otp:email', strtolower($email), 12, CAPTCHA_OTP_WINDOW_SECONDS);
    $byIp = rateLimitHit('otp:ip', rateLimitClientIp(), 100, CAPTCHA_OTP_WINDOW_SECONDS);

    return $byEmail['allowed'] && $byIp['allowed'];
}

/** @return list<int> when this browser asked for an OTP during the last day */
function captchaRecentOtpRequests(): array
{
    $times = $_SESSION['_otp_requests'] ?? [];
    $oldest = time() - CAPTCHA_OTP_WINDOW_SECONDS;

    return array_values(array_filter(
        is_array($times) ? $times : [],
        static fn(mixed $t): bool => is_int($t) && $t > $oldest
    ));
}

/**
 * Must this sign-up carry a captcha? Only for an address that looks
 * automated, or after several new accounts from one place in one hour.
 */
function captchaRequiredForRegistration(PDO $pdo, string $email): bool
{
    if (!captchaEnabled($pdo)) {
        return false;
    }
    require_once __DIR__ . '/rate_limit_helper.php';

    return emailLooksAutomated($email)
        || rateLimitPeek('register:ip', rateLimitClientIp(), CAPTCHA_SIGNUP_WINDOW_SECONDS) >= CAPTCHA_SIGNUPS_PER_IP;
}

/**
 * Should the login form show a captcha right now?
 *
 * Normally never. Guessing passwords is stopped by the lockout in
 * AuthController (8 failures per email, 25 per address, 15 minutes),
 * which works without asking honest people for anything.
 *
 * Modes (Global Settings → captcha_login_mode):
 *   off             (default) never show it on login
 *   after_failures  show it once this IP or this email has failed
 *   always          show it on every login attempt
 */
function captchaRequiredForLogin(PDO $pdo, string $email): bool
{
    if (!captchaEnabled($pdo)) {
        return false;
    }
    $mode = strtolower(trim((string)getSystemSetting($pdo, 'captcha_login_mode', 'off')));
    if ($mode === 'always') {
        return true;
    }
    if ($mode !== 'after_failures') {
        return false;
    }

    $threshold = max(1, (int)getSystemSetting($pdo, 'captcha_login_failures_before', '2'));
    require_once __DIR__ . '/rate_limit_helper.php';

    $ipFailures = rateLimitPeek('login:ip', rateLimitClientIp(), 900);
    $emailFailures = $email !== '' ? rateLimitPeek('login:email', strtolower($email), 900) : 0;

    return $ipFailures >= $threshold || $emailFailures >= $threshold;
}

/**
 * The hidden fields every protected form carries. Always emitted, even
 * when the visible captcha is off.
 */
function captchaHiddenFields(string $form): string
{
    $issued = (string)time();
    $signature = captchaSignTimestamp($form, $issued);

    return '<input type="hidden" name="_cf_t" value="' . htmlspecialchars($issued, ENT_QUOTES) . '">'
        . '<input type="hidden" name="_cf_s" value="' . htmlspecialchars($signature, ENT_QUOTES) . '">'
        // The honeypot. Hidden from people in three independent ways so
        // that one CSS file failing to load does not expose it, and
        // labelled to look worth filling to a machine reading the HTML.
        . '<div style="position:absolute;left:-9999px;top:-9999px;height:0;overflow:hidden" aria-hidden="true">'
        . '<label for="_cf_website">Website</label>'
        . '<input type="text" id="_cf_website" name="_cf_website" tabindex="-1" autocomplete="off" value="">'
        . '</div>';
}

/**
 * The visible captcha widget: image, input and a refresh button.
 * Returns '' when the captcha is switched off for this form.
 */
function captchaWidget(string $form, string $label = 'Type the code shown'): string
{
    $formEsc = htmlspecialchars($form, ENT_QUOTES);
    $nonce = (string)random_int(100000, 999999);
    $imgId = 'cfimg_' . $formEsc;

    if (!CaptchaService::imagesAvailable()) {
        // No GD: ask the arithmetic question instead. issue() has
        // already stored the answer for this form.
        $prompt = CaptchaService::textPrompt($form);
        if ($prompt === '') {
            CaptchaService::issue($form);
            $prompt = CaptchaService::textPrompt($form);
        }
        return '<label for="_cf_a">Security check: what is ' . htmlspecialchars($prompt, ENT_QUOTES) . '?</label>'
            . '<input type="text" id="_cf_a" name="_cf_answer" inputmode="numeric" autocomplete="off" required>';
    }

    $src = APP_URL . '/captcha.php?f=' . $formEsc . '&amp;n=';

    return '<div class="cf-box"><label for="_cf_a">' . htmlspecialchars($label, ENT_QUOTES) . '</label>'
        . '<div class="cf-row" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:8px">'
        . '<img id="' . $imgId . '" src="' . $src . $nonce . '" width="190" height="60" alt="Security code"'
        . ' style="border:1px solid #cbd5e1;border-radius:10px;background:#f8fafc">'
        . '<button type="button" onclick="document.getElementById(\'' . $imgId . '\').src=\'' . $src . '\'+Date.now()"'
        . ' style="border:1px solid #cbd5e1;background:#f1f5f9;color:#0f2a3a;border-radius:10px;padding:10px 14px;cursor:pointer;font:inherit"'
        . '>New code</button>'
        . '</div>'
        . '<input type="text" id="_cf_a" name="_cf_answer" autocomplete="off" autocapitalize="characters" spellcheck="false"'
        . ' maxlength="8" required placeholder="Letters and digits from the picture"></div>';
}

/**
 * Check a submission.
 *
 * @param bool $expectCaptcha whether the visible challenge was shown
 * @return string '' when the submission looks human, else the message
 *                to show. The message is deliberately vague about which
 *                trap fired: telling a bot author which layer caught
 *                them is free help.
 */
function captchaValidateSubmission(string $form, bool $expectCaptcha): string
{
    // 1. Honeypot.
    if (trim((string)($_POST['_cf_website'] ?? '')) !== '') {
        captchaLogRejection($form, 'honeypot');
        return 'Your submission could not be verified. Please try again.';
    }

    // 2. Fill time.
    $issued = (string)($_POST['_cf_t'] ?? '');
    $signature = (string)($_POST['_cf_s'] ?? '');
    if ($issued === '' || $signature === '' || !hash_equals(captchaSignTimestamp($form, $issued), $signature)) {
        captchaLogRejection($form, 'missing_or_forged_timestamp');
        return 'Your session expired. Please reload the page and try again.';
    }
    $age = time() - (int)$issued;
    if ($age < (CAPTCHA_MIN_FILL_SECONDS[$form] ?? 2)) {
        captchaLogRejection($form, 'submitted_too_fast');
        return 'Your submission could not be verified. Please try again.';
    }
    if ($age > CAPTCHA_MAX_FORM_AGE_SECONDS) {
        return 'This page was open too long. Please reload and try again.';
    }

    // 3. Captcha, when one is required.
    if ($expectCaptcha) {
        // No challenge in the session at all. Two very different causes:
        // a person whose form was rendered before the captcha was
        // required (login only asks for one once attempts start
        // failing), or a script that never loaded the image. Both are
        // refused, but the person gets a message that tells them what to
        // do next instead of accusing them of a wrong code.
        if (!CaptchaService::hasChallenge($form)) {
            captchaLogRejection($form, 'no_challenge_issued');
            return 'Please complete the security check below and submit again.';
        }
        $answer = (string)($_POST['_cf_answer'] ?? '');
        if (!CaptchaService::verify($form, $answer)) {
            captchaLogRejection($form, 'wrong_captcha');
            return 'The security code was wrong or has expired. Please try the new code.';
        }
    }

    return '';
}

/**
 * Are the hidden fields of this submission unusable, so that the page
 * needs new ones? A page that was left open for a day, for example.
 */
function captchaFieldsExpired(string $form): bool
{
    $issued = (string)($_POST['_cf_t'] ?? '');

    return $issued === ''
        || !hash_equals(captchaSignTimestamp($form, $issued), (string)($_POST['_cf_s'] ?? ''))
        || time() - (int)$issued > CAPTCHA_MAX_FORM_AGE_SECONDS;
}

/**
 * Signed so the browser cannot back-date the form and defeat the
 * minimum-fill-time check.
 *
 * Deliberately NOT bound to session_id(). It was, and that broke
 * registration completely: registerForm() rendered the page without a
 * session, so the signature was minted over an empty session id, while
 * the POST — which did have one by then — recomputed it over a real id
 * and rejected every legitimate sign-up with "Your session expired".
 *
 * Session binding is not lost by this: the captcha answer itself is
 * hashed with session_id() in CaptchaService, so a challenge still
 * cannot be carried from one session to another. This signature only
 * has to prove the server minted the timestamp, and the server-side key
 * below does that on its own.
 */
function captchaSignTimestamp(string $form, string $issued): string
{
    return hash_hmac('sha256', $form . '|' . $issued, captchaSigningKey());
}

/**
 * A stable per-install signing key.
 *
 * Kept in system_settings rather than in the session. A session-scoped
 * key cannot survive a page that renders before its session starts, and
 * a page that cannot be submitted is a worse failure than any this was
 * guarding against. It is generated once, on first use.
 *
 * The last-resort branch derives a key from values that are already
 * constant for this install, so the HMAC is never computed over a
 * literal that an attacker could guess from the source.
 */
function captchaSigningKey(): string
{
    static $key = null;
    if ($key !== null) {
        return $key;
    }

    try {
        require_once __DIR__ . '/../config/database.php';
        $pdo = getPDO();
        $stored = trim((string)getSystemSetting($pdo, 'captcha_signing_key', ''));
        if (strlen($stored) >= 32) {
            return $key = $stored;
        }
        $fresh = bin2hex(random_bytes(32));
        upsertSystemSetting($pdo, 'captcha_signing_key', $fresh, 'string', null);
        return $key = $fresh;
    } catch (Throwable) {
        // Database unreachable. Fall through rather than fail the form.
    }

    $material = (defined('APP_URL') ? APP_URL : '')
        . '|' . (defined('AK_SITE_KEY') ? AK_SITE_KEY : '')
        . '|' . __DIR__;
    return $key = hash('sha256', 'ak-captcha-v1|' . $material);
}

function captchaLogRejection(string $form, string $reason): void
{
    try {
        require_once __DIR__ . '/../services/Logger.php';
        Logger::security('Bot protection rejected a submission', [
            'form' => $form,
            'reason' => $reason,
        ], Logger::WARNING);
    } catch (Throwable) {
        // Logging a rejection must never break the rejection.
    }
}
