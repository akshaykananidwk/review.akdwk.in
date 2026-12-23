<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/session_helper.php';
require_once __DIR__ . '/../helpers/csrf_helper.php';
require_once __DIR__ . '/../helpers/settings_helper.php';
require_once __DIR__ . '/../helpers/audit_helper.php';
require_once __DIR__ . '/../helpers/rate_limit_helper.php';
require_once __DIR__ . '/../helpers/captcha_helper.php';
require_once __DIR__ . '/../helpers/finish_response_helper.php';
require_once __DIR__ . '/../services/Logger.php';
require_once __DIR__ . '/../services/WhatsAppService.php';

/**
 * PasswordResetController
 * -------------------------------------------------------------------
 * Handles the WhatsApp-based "Forgot Password" flow for both
 * admins and clients (the unified login uses the same email pool).
 *
 * Flow:
 *   1. User submits email on /forgot_password.php
 *   2. We look up the user (admin first, then client), pull their
 *      registered mobile, generate a 6-digit OTP + 64-char reset
 *      token, store hashed in `password_resets`, then send both
 *      OTP & a reset link via the configured WhatsApp gateway.
 *   3. The same page now asks for the OTP and a new password. The link
 *      in the WhatsApp message opens that step as well, for someone who
 *      closed the page.
 *
 * An address without an account gets exactly the same pages, so nobody
 * can use this form to find out who is registered.
 */
final class PasswordResetController
{
    private const OTP_TTL_MINUTES = 15;
    private const MAX_OTP_ATTEMPTS = 5;

    public function showRequestForm(): void
    {
        csrfEnsureSession();
        $email = trim((string)($_GET['email'] ?? ''));
        $this->render('request', [
            'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '',
            'showCaptcha' => captchaRequiredForOtp(getPDO(), ''),
        ]);
    }

    public function submitRequest(): void
    {
        csrfEnsureSession();
        $pdo = getPDO();
        $email = trim((string)($_POST['email'] ?? ''));
        $again = function (string $error) use ($pdo, $email): void {
            $this->render('request', [
                'error' => $error,
                'email' => $email,
                'showCaptcha' => captchaRequiredForOtp($pdo, $email),
            ]);
        };

        if (!csrfValidateToken((string)($_POST['csrf_token'] ?? ''))) {
            $again('This page was open for a long time. Please press the button once more.');
            return;
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $again('Please check the email address.');
            return;
        }

        // Before anything is looked up, so a script cannot use this form
        // to make us send WhatsApp messages on its behalf. The visible
        // code is asked for only after several requests, or when the
        // address looks automated.
        $captchaError = captchaValidateSubmission(CaptchaService::FORM_FORGOT, captchaRequiredForOtp($pdo, $email));
        if ($captchaError !== '') {
            $again($captchaError);
            return;
        }
        if (!captchaCountOtpRequest($email)) {
            $again('Too many OTP requests today. Please try again tomorrow, or call us.');
            return;
        }

        $resetToken = bin2hex(random_bytes(32));
        $sendOtp = null;
        try {
            $sendOtp = $this->createReset($pdo, $email, $resetToken);
        } catch (Throwable $e) {
            Logger::error(Logger::CH_AUTH, 'Could not create a password reset', ['email' => $email], $e);
            $again('Could not send the OTP. Please try again in a minute.');
            return;
        }
        if ($sendOtp === null) {
            // No such account. Remember the token so the next step answers
            // the same way as it would for a real one.
            $_SESSION['_otp_no_account'] = [$resetToken => 0];
        }

        ob_start();
        $this->render('verify', ['resetToken' => $resetToken, 'email' => $email, 'justSent' => true]);
        $page = (string)ob_get_clean();
        if ($sendOtp === null) {
            echo $page;
            return;
        }
        // The WhatsApp gateway can take seconds. The person gets the next
        // page at once and types the OTP when it arrives.
        finishResponse($page);
        $sendOtp();
    }

    /**
     * Store a fresh OTP for the account behind this address.
     *
     * @return (callable(): void)|null sends the OTP; null without a usable account
     */
    private function createReset(PDO $pdo, string $email, string $resetToken): ?callable
    {
        $userType = 'admin';
        $aStmt = $pdo->prepare("SELECT id, mobile FROM admins WHERE email = :e AND is_active = 1 LIMIT 1");
        $aStmt->execute([':e' => $email]);
        $user = $aStmt->fetch();
        if (!$user) {
            $userType = 'client';
            $cStmt = $pdo->prepare("SELECT id, mobile FROM clients WHERE email = :e AND is_active = 1 LIMIT 1");
            $cStmt->execute([':e' => $email]);
            $user = $cStmt->fetch();
        }
        $wa = new WhatsAppService($pdo);
        $mobile = $user ? $wa->normalizeMobile((string)($user['mobile'] ?? '')) : '';
        if (!$user || $mobile === '') {
            return null;
        }
        $userId = (int)$user['id'];

        $otp = (string)random_int(100000, 999999);
        $expiresAt = (new DateTime())->modify('+' . self::OTP_TTL_MINUTES . ' minutes')->format('Y-m-d H:i:s');

        // Invalidate previous unused OTPs for this user.
        $pdo->prepare("UPDATE password_resets SET used = 1, used_at = NOW() WHERE user_type = :t AND user_id = :u AND used = 0")
            ->execute([':t' => $userType, ':u' => $userId]);

        $ins = $pdo->prepare("
            INSERT INTO password_resets (user_type, user_id, mobile, email, otp_hash, reset_token, expires_at, ip_address, created_at)
            VALUES (:t, :u, :m, :e, :h, :tok, :ex, :ip, NOW())
        ");
        $ins->execute([
            ':t' => $userType,
            ':u' => $userId,
            ':m' => $mobile,
            ':e' => $email,
            ':h' => hash('sha256', $otp),
            ':tok' => $resetToken,
            ':ex' => $expiresAt,
            ':ip' => rateLimitClientIp(),
        ]);

        return function () use ($pdo, $wa, $mobile, $otp, $resetToken, $userType, $userId): void {
            try {
                $message = sprintf(
                    "%s — Password Reset\n\nYour OTP is: %s\nValid for %d minutes.\n\nOr open this secure link to reset directly:\n%s\n\nIf you did not request this, ignore this message.",
                    getSystemSetting($pdo, 'system_name', APP_NAME),
                    $otp,
                    self::OTP_TTL_MINUTES,
                    APP_URL . '/reset_password.php?token=' . urlencode($resetToken)
                );
                $resp = $wa->sendText($mobile, $message);
                if (!$resp['ok']) {
                    logAdminActivity($pdo, $userType === 'admin' ? $userId : 0, 'PASSWORD_RESET_WA_FAIL', 'user', $userId,
                        'WhatsApp send failed: ' . ($resp['error'] ?? 'unknown'));
                }
            } catch (Throwable $e) {
                Logger::error(Logger::CH_AUTH, 'Could not send a password reset OTP', ['user_type' => $userType, 'user_id' => $userId], $e);
            }
        };
    }

    public function showResetForm(): void
    {
        csrfEnsureSession();
        $resetToken = trim((string)($_GET['token'] ?? ''));
        $row = $resetToken !== '' ? $this->fetchValidResetRow(getPDO(), $resetToken) : null;
        if (!$row) {
            $this->render('request', ['error' => 'This link is no longer valid. Please request a new OTP.']);
            return;
        }
        $this->render('verify', [
            'resetToken' => $resetToken,
            'email' => (string)$row['email'],
            'maskedMobile' => $this->maskMobile((string)$row['mobile']),
        ]);
    }

    public function submitReset(): void
    {
        csrfEnsureSession();
        $pdo = getPDO();
        $resetToken = trim((string)($_POST['reset_token'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $again = function (string $error, string $stage = 'verify') use ($resetToken, $email): void {
            $this->render($stage, ['error' => $error, 'resetToken' => $resetToken, 'email' => $email]);
        };

        if (!csrfValidateToken((string)($_POST['csrf_token'] ?? ''))) {
            $again('This page was open for a long time. Please press the button once more.');
            return;
        }

        // Only the invisible checks here. Guessing the OTP is stopped by
        // MAX_OTP_ATTEMPTS, and asking for a new OTP again and again is
        // what brings up the captcha on the request form.
        $captchaError = captchaValidateSubmission(CaptchaService::FORM_RESET, false);
        if ($captchaError !== '') {
            $again($captchaError);
            return;
        }

        $otp = preg_replace('/\D+/', '', (string)($_POST['otp'] ?? '')) ?? '';
        $newPassword = (string)($_POST['new_password'] ?? '');
        if ($resetToken === '' || strlen($otp) !== 6) {
            $again('The OTP has 6 digits. Please check it in WhatsApp.');
            return;
        }
        if (strlen($newPassword) < 8) {
            $again('Choose a password with at least 8 characters.');
            return;
        }
        if (isset($_POST['confirm_password']) && $newPassword !== (string)$_POST['confirm_password']) {
            $again('New password and confirmation do not match.');
            return;
        }

        $row = $this->fetchValidResetRow($pdo, $resetToken);
        if (!$row) {
            $tries = $_SESSION['_otp_no_account'][$resetToken] ?? null;
            if (is_int($tries) && $tries < self::MAX_OTP_ATTEMPTS) {
                $_SESSION['_otp_no_account'][$resetToken] = $tries + 1;
                $again('This OTP is not correct. Please check the latest WhatsApp message.');
                return;
            }
            $again(is_int($tries) ? 'Too many wrong tries. Please request a new OTP.' : 'This OTP has expired. Please request a new one.', 'request');
            return;
        }

        // The try is counted before the OTP is compared, in one statement,
        // so many guesses sent at the same moment cannot share one count.
        $count = $pdo->prepare('UPDATE password_resets SET attempts = attempts + 1 WHERE id = :id AND used = 0 AND attempts < ' . self::MAX_OTP_ATTEMPTS);
        $count->execute([':id' => (int)$row['id']]);
        if ($count->rowCount() === 0) {
            $pdo->prepare("UPDATE password_resets SET used = 1, used_at = NOW() WHERE id = :id")
                ->execute([':id' => (int)$row['id']]);
            $again('Too many wrong tries. Please request a new OTP.', 'request');
            return;
        }
        if (!hash_equals((string)$row['otp_hash'], hash('sha256', $otp))) {
            $again('This OTP is not correct. Please check the latest WhatsApp message.');
            return;
        }

        $newHash = password_hash($newPassword, PASSWORD_BCRYPT);
        try {
            $pdo->beginTransaction();

            if ((string)$row['user_type'] === 'admin') {
                $pdo->prepare("UPDATE admins SET password_hash = :h, updated_at = NOW() WHERE id = :id")
                    ->execute([':h' => $newHash, ':id' => (int)$row['user_id']]);
                logAdminActivity($pdo, (int)$row['user_id'], 'PASSWORD_RESET', 'admin', (int)$row['user_id'], 'Password reset via WhatsApp OTP');
            } else {
                $pdo->prepare("UPDATE clients SET password_hash = :h, updated_at = NOW() WHERE id = :id")
                    ->execute([':h' => $newHash, ':id' => (int)$row['user_id']]);
            }

            $pdo->prepare("UPDATE password_resets SET used = 1, used_at = NOW() WHERE id = :id")
                ->execute([':id' => (int)$row['id']]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Logger::error(Logger::CH_AUTH, 'Could not store a new password', ['reset_id' => (int)$row['id']], $e);
            $again('Could not save the new password. Please try once more.');
            return;
        }

        // Whoever forgot a password has usually typed wrong ones first.
        // The new one must work now, not after the lockout ends.
        rateLimitReset('login:email', strtolower((string)$row['email']));
        rateLimitReset('otp:email', strtolower((string)$row['email']));
        unset($_SESSION['_otp_requests']);

        $this->render('done', ['email' => (string)$row['email']]);
    }

    /** @param array<string,mixed> $with */
    private function render(string $stage, array $with = []): void
    {
        $csrfToken = csrfGenerateToken();
        $error = (string)($with['error'] ?? '');
        $email = (string)($with['email'] ?? '');
        $resetToken = (string)($with['resetToken'] ?? '');
        $maskedMobile = (string)($with['maskedMobile'] ?? '');
        $showCaptcha = (bool)($with['showCaptcha'] ?? ($stage === 'request' && captchaRequiredForOtp(getPDO(), $email)));
        $justSent = (bool)($with['justSent'] ?? false);
        require __DIR__ . '/../views/auth/forgot_password.php';
    }

    private function fetchValidResetRow(PDO $pdo, string $resetToken): ?array
    {
        $stmt = $pdo->prepare("
            SELECT id, user_type, user_id, mobile, email, otp_hash, expires_at, used, attempts
            FROM password_resets
            WHERE reset_token = :tok
            LIMIT 1
        ");
        $stmt->execute([':tok' => $resetToken]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        if ((int)$row['used'] === 1) {
            return null;
        }
        if (strtotime((string)$row['expires_at']) < time()) {
            return null;
        }
        return $row;
    }

    private function maskMobile(string $mobile): string
    {
        $digits = preg_replace('/\D+/', '', $mobile) ?? '';
        $len = strlen($digits);
        if ($len < 4) {
            return str_repeat('*', $len);
        }
        $visible = substr($digits, -4);
        return str_repeat('*', $len - 4) . $visible;
    }
}
