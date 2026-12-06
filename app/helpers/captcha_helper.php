<?php
declare(strict_types=1);

require_once __DIR__ . '/../services/CaptchaService.php';
require_once __DIR__ . '/settings_helper.php';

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
 *  3. Captcha — the visible challenge, for what gets past the first two.
 *
 * Layers 1 and 2 run on every protected form regardless of the captcha
 * setting, because they are invisible. Turning the captcha off in
 * Global Settings therefore still leaves the site better defended than
 * it was.
 */

const CAPTCHA_MIN_FILL_SECONDS = 2;
const CAPTCHA_MAX_FORM_AGE_SECONDS = 3600;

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
 * Should the login form show a captcha right now?
 *
 * Login is the one form where an always-on captcha is a poor trade.
 * This site has a single Unified Login Gateway — staff and clients use
 * the same page — so "show it to everyone" also means showing it to
 * staff on every single sign-in, which is what we were asked to avoid.
 *
 * Modes (Global Settings → captcha_login_mode):
 *   after_failures  (default) show it once this IP or this email has
 *                   failed, so a person typing their password correctly
 *                   never sees one and a script sees one immediately
 *   always          show it on every login attempt
 *   off             never show it on login (other forms keep theirs)
 */
function captchaRequiredForLogin(PDO $pdo, string $email): bool
{
    if (!captchaEnabled($pdo)) {
        return false;
    }
    $mode = strtolower(trim((string)getSystemSetting($pdo, 'captcha_login_mode', 'after_failures')));
    if ($mode === 'off') {
        return false;
    }
    if ($mode === 'always') {
        return true;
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

    return '<label for="_cf_a">' . htmlspecialchars($label, ENT_QUOTES) . '</label>'
        . '<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">'
        . '<img id="' . $imgId . '" src="' . APP_URL . '/captcha.php?f=' . $formEsc . '&amp;n=' . $nonce . '"'
        . ' width="190" height="60" alt="Security code"'
        . ' style="border:1px solid #cbd5e1;border-radius:10px;background:#f8fafc">'
        . '<button type="button" onclick="document.getElementById(\'' . $imgId . '\').src='
        . '\'' . APP_URL . '/captcha.php?f=' . $formEsc . '&amp;n=\'+Date.now()"'
        . ' style="border:1px solid #cbd5e1;background:#f1f5f9;border-radius:10px;padding:8px 12px;cursor:pointer"'
        . ' title="Show a different code">&#x21bb;</button>'
        . '</div>'
        . '<input type="text" id="_cf_a" name="_cf_answer" autocomplete="off" spellcheck="false"'
        . ' maxlength="8" required placeholder="Enter the code above"'
        . ' style="text-transform:uppercase;letter-spacing:2px">';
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
    if ($age < CAPTCHA_MIN_FILL_SECONDS) {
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
