<?php
declare(strict_types=1);

require_once __DIR__ . '/Logger.php';

/**
 * CaptchaService — self-hosted bot challenge.
 *
 * No third-party service, no API keys, nothing to sign up for: the
 * challenge is generated here, the answer lives in the PHP session, and
 * the image is drawn with GD. Nothing about the answer ever reaches the
 * browser, so reading the page source does not help an attacker.
 *
 * Rules that make it worth having:
 *
 *  - One shot. A challenge is destroyed the moment it is checked, pass
 *    or fail. Without that, a script can keep posting guesses against
 *    one image until it lands.
 *  - Short life. Ten minutes, so a harvested challenge goes stale.
 *  - Per form. Login, registration and password reset hold separate
 *    challenges, so one open tab does not invalidate another.
 *  - Fails closed. If a form demands a captcha and the session holds no
 *    challenge, the submission is refused — a bot that simply omits the
 *    field must not sail through.
 *
 * If GD is unavailable the challenge degrades to a written arithmetic
 * question rather than switching itself off.
 */
final class CaptchaService
{
    /** Characters that cannot be confused with each other on screen. */
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private const LENGTH = 5;
    private const TTL_SECONDS = 600;
    private const SESSION_KEY = '_captcha';

    /** Forms that can carry a challenge. */
    public const FORM_LOGIN = 'login';
    public const FORM_REGISTER = 'register';
    public const FORM_FORGOT = 'forgot';
    public const FORM_RESET = 'reset';

    private const FORMS = [self::FORM_LOGIN, self::FORM_REGISTER, self::FORM_FORGOT, self::FORM_RESET];

    // ------------------------------------------------------------------
    // Challenge lifecycle
    // ------------------------------------------------------------------

    /**
     * Create a challenge for a form and remember it in the session.
     * Returns the text that must be drawn (or asked, in text mode).
     */
    public static function issue(string $form): string
    {
        $form = self::normaliseForm($form);
        self::ensureSession();

        if (self::imagesAvailable()) {
            $answer = '';
            $max = strlen(self::ALPHABET) - 1;
            for ($i = 0; $i < self::LENGTH; $i++) {
                $answer .= self::ALPHABET[random_int(0, $max)];
            }
            $prompt = $answer;
        } else {
            // Text fallback: a small sum, well within what any customer
            // can answer, but not something a blind form-filler solves.
            $a = random_int(2, 9);
            $b = random_int(2, 9);
            $answer = (string)($a + $b);
            $prompt = $a . ' + ' . $b;
        }

        $_SESSION[self::SESSION_KEY][$form] = [
            'hash' => self::hash($answer),
            'issued_at' => time(),
            'prompt' => $prompt,
        ];

        return $prompt;
    }

    /**
     * Check an answer and destroy the challenge either way.
     *
     * Destroying on failure is deliberate: a challenge that survives a
     * wrong answer can be brute-forced with a few thousand posts, which
     * is exactly the automation this is meant to stop.
     */
    public static function verify(string $form, string $answer): bool
    {
        $form = self::normaliseForm($form);
        self::ensureSession();

        $challenge = $_SESSION[self::SESSION_KEY][$form] ?? null;
        unset($_SESSION[self::SESSION_KEY][$form]);

        if (!is_array($challenge) || !isset($challenge['hash'], $challenge['issued_at'])) {
            return false;   // nothing issued, or already used
        }
        if (time() - (int)$challenge['issued_at'] > self::TTL_SECONDS) {
            return false;   // expired
        }

        $answer = strtoupper(trim($answer));
        if ($answer === '') {
            return false;
        }
        return hash_equals((string)$challenge['hash'], self::hash($answer));
    }

    /** True when a challenge is waiting to be answered for this form. */
    public static function hasChallenge(string $form): bool
    {
        self::ensureSession();
        return isset($_SESSION[self::SESSION_KEY][self::normaliseForm($form)]);
    }

    /** The text to show when images are not available. */
    public static function textPrompt(string $form): string
    {
        self::ensureSession();
        $challenge = $_SESSION[self::SESSION_KEY][self::normaliseForm($form)] ?? null;
        return is_array($challenge) ? (string)($challenge['prompt'] ?? '') : '';
    }

    public static function imagesAvailable(): bool
    {
        return function_exists('imagecreatetruecolor') && function_exists('imagepng');
    }

    // ------------------------------------------------------------------
    // Rendering
    // ------------------------------------------------------------------

    /**
     * Issue a challenge and stream it as a PNG. Sends its own headers,
     * so the caller must not have produced any output.
     */
    public static function streamImage(string $form): void
    {
        $text = self::issue($form);

        header('Content-Type: image/png');
        // A cached captcha is a reusable captcha.
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
        header('X-Content-Type-Options: nosniff');

        $width = 190;
        $height = 60;
        $img = imagecreatetruecolor($width, $height);

        $bg = imagecolorallocate($img, 248, 250, 252);
        imagefilledrectangle($img, 0, 0, $width, $height, $bg);

        // Background speckle and strike-through lines. Enough to defeat a
        // naive threshold-and-OCR pass without hurting a human.
        for ($i = 0; $i < 420; $i++) {
            $dot = imagecolorallocate($img, random_int(170, 225), random_int(170, 225), random_int(180, 230));
            imagesetpixel($img, random_int(0, $width - 1), random_int(0, $height - 1), $dot);
        }
        for ($i = 0; $i < 4; $i++) {
            $line = imagecolorallocate($img, random_int(140, 200), random_int(140, 200), random_int(150, 210));
            imageline($img, random_int(0, 30), random_int(0, $height), random_int($width - 30, $width), random_int(0, $height), $line);
        }

        $font = self::findFont();
        $chars = str_split($text);
        $slot = (int)(($width - 20) / max(1, count($chars)));

        foreach ($chars as $i => $char) {
            // Deep, saturated ink so it stays legible over the speckle.
            $ink = imagecolorallocate($img, random_int(0, 80), random_int(20, 90), random_int(90, 160));
            $x = 14 + ($i * $slot);
            if ($font !== '' && function_exists('imagettftext')) {
                imagettftext($img, random_int(22, 28), random_int(-26, 26), $x, random_int(40, 50), $ink, $font, $char);
            } else {
                // No TTF on this server: the built-in bitmap font cannot
                // rotate, so lean on the noise instead.
                imagestring($img, 5, $x, random_int(14, 30), $char, $ink);
            }
        }

        imagepng($img);
        imagedestroy($img);
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    private static function hash(string $answer): string
    {
        // Salted with the session id so a challenge cannot be replayed
        // from one session into another.
        return hash('sha256', strtoupper(trim($answer)) . '|' . session_id());
    }

    private static function normaliseForm(string $form): string
    {
        $form = strtolower(trim($form));
        return in_array($form, self::FORMS, true) ? $form : self::FORM_LOGIN;
    }

    private static function ensureSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            require_once __DIR__ . '/../helpers/session_helper.php';
            if (function_exists('secureSessionStart')) {
                secureSessionStart();
            } elseif (!headers_sent()) {
                @session_start();
            }
        }
        if (!isset($_SESSION[self::SESSION_KEY]) || !is_array($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = [];
        }
    }

    private static function findFont(): string
    {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }
        $candidates = [
            __DIR__ . '/../../public/lib/fonts/DejaVuSans-Bold.ttf',
            __DIR__ . '/../../public/lib/fonts/Roboto-Bold.ttf',
            '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
            '/usr/share/fonts/liberation/LiberationSans-Bold.ttf',
            '/usr/share/fonts/TTF/DejaVuSans-Bold.ttf',
        ];
        foreach ($candidates as $path) {
            if (is_file($path) && is_readable($path)) {
                return $cached = $path;
            }
        }
        return $cached = '';
    }
}
