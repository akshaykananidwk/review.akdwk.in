<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/captcha_helper.php';
require_once __DIR__ . '/../helpers/finish_response_helper.php';
require_once __DIR__ . '/../services/GooglePlaceService.php';
require_once __DIR__ . '/../services/AkEarnService.php';
require_once __DIR__ . '/../helpers/settings_helper.php';
require_once __DIR__ . '/../helpers/session_helper.php';
require_once __DIR__ . '/../helpers/audit_helper.php';
require_once __DIR__ . '/../services/QrService.php';
require_once __DIR__ . '/../services/AiReviewService.php';
require_once __DIR__ . '/../services/StandeeComposerService.php';
require_once __DIR__ . '/../services/WalletService.php';
require_once __DIR__ . '/../services/WhatsAppService.php';
require_once __DIR__ . '/../helpers/rate_limit_helper.php';
require_once __DIR__ . '/../services/Logger.php';
require_once __DIR__ . '/../services/VisitService.php';

final class ClientController
{
    public function registerForm(): void
    {
        // The session must exist BEFORE any output: the bot-protection
        // hidden fields are signed per session, and a view cannot start
        // one once the HTML head has already been sent.
        secureSessionStart();
        $pdo = getPDO();
        $categories = $pdo->query("SELECT id, category_name FROM business_categories WHERE is_active = 1 ORDER BY category_name")->fetchAll();
        $helplineNumber = getSystemSetting($pdo, 'helpline_number', getSystemSetting($pdo, 'support_mobile', ''));
        require __DIR__ . '/../views/client/register.php';
    }

    public function registerSubmitAjax(): void
    {
        // Same session the form was rendered under, so the signature and
        // the captcha challenge are both found.
        secureSessionStart();
        header('Content-Type: application/json');
        $pdo = getPDO();

        // A flood of any kind stops here. Generous on purpose: this counts
        // every press of the button, also the ones with a typing mistake.
        $ip = rateLimitClientIp();
        $flood = rateLimitHit('register:attempt', $ip, 60, 3600);
        if (!$flood['allowed']) {
            Logger::security('Registration blocked by rate limit', ['hits' => $flood['hits']]);
            http_response_code(429);
            $this->refuse(['form' => 'Too many registration attempts from this network. Please try again in an hour, or call us.']);
            return;
        }

        // Bot protection. Checked before any other validation so an
        // automated script learns nothing about which fields exist or
        // which email addresses are already taken. The visible captcha is
        // asked for only when the address looks automated, or when many
        // accounts were just created from the same place.
        $email = trim((string)($_POST['email'] ?? ''));
        $needsCaptcha = captchaRequiredForRegistration($pdo, $email);
        $captchaError = captchaValidateSubmission(CaptchaService::FORM_REGISTER, $needsCaptcha);
        if ($captchaError !== '') {
            http_response_code(422);
            $this->refuse(['form' => $captchaError], [
                'captcha' => $needsCaptcha ? captchaWidget(CaptchaService::FORM_REGISTER) : '',
                // A page that was open for too long gets new fields, so
                // nothing that was typed has to be typed again.
                'hidden' => captchaFieldsExpired(CaptchaService::FORM_REGISTER)
                    ? captchaHiddenFields(CaptchaService::FORM_REGISTER)
                    : '',
            ]);
            return;
        }

        $businessName = trim($_POST['business_name'] ?? '');
        $ownerName = trim($_POST['owner_name'] ?? '');
        $password = $_POST['password'] ?? '';
        $mobile = trim($_POST['mobile'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $district = trim($_POST['district'] ?? '');
        $categoryId = (int)($_POST['category_id'] ?? 0);
        $googlePlaceId = trim($_POST['google_place_id'] ?? '');
        $selectedFacilities = $_POST['facilities'] ?? [];

        // One message per field, so the page can show it where it belongs.
        $errors = [];
        if ($businessName === '') $errors['business_name'] = 'Business Name is required.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Please check the email address.';
        if (strlen($password) < 8) $errors['password'] = 'Password must be at least 8 characters.';
        // Only checked for emptiness before, so "abc" reached the database
        // and then the WhatsApp gateway. The gateway's own rule is 10-15
        // digits, so match it here rather than discovering it at send time.
        $mobileDigits = preg_replace('/\D+/', '', $mobile) ?? '';
        if ($mobile === '') {
            $errors['mobile'] = 'Mobile number is required.';
        } elseif (strlen($mobileDigits) < 10 || strlen($mobileDigits) > 15) {
            $errors['mobile'] = 'Enter a valid mobile number (10 digits, or with country code).';
        }

        if ($address === '') $errors['address'] = 'Address is required.';
        if ($city === '') $errors['city'] = 'City / Village is required.';
        if ($district === '') $errors['district'] = 'Please select your district.';
        if ($categoryId <= 0) $errors['category_id'] = 'Please select a category.';

        // Lengths match the column widths, so an over-long value is a clear
        // message instead of a silent truncation or a database error.
        if (mb_strlen($businessName) > 180) $errors['business_name'] = 'Business Name is too long (maximum 180 characters).';
        if (mb_strlen($ownerName) > 120)    $errors['owner_name'] = 'Owner Name is too long (maximum 120 characters).';
        if (mb_strlen($email) > 190)        $errors['email'] = 'Email is too long (maximum 190 characters).';
        if (mb_strlen($address) > 1000)     $errors['address'] = 'Address is too long (maximum 1000 characters).';
        if (mb_strlen($city) > 100)         $errors['city'] = 'City / Village is too long.';
        if (strlen($password) > 200)        $errors['password'] = 'Password is too long (maximum 200 characters).';

        // Everything that costs nothing to check comes first; a Maps share
        // link may have to be looked up at Google.
        // Somebody who does not have the link at hand registers without it;
        // the dashboard asks for it afterwards.
        $placeLater = $googlePlaceId === '' && ($_POST['place_later'] ?? '') === '1';
        if (!$errors && !$placeLater) {
            $place = (new GooglePlaceService())->resolve($googlePlaceId);
            if ($place['ok']) {
                $googlePlaceId = $place['place_id'];
            } else {
                $errors['google_place_id'] = $place['message'];
            }
        }

        if ($errors) {
            $this->refuse($errors);
            return;
        }

        $c = $pdo->prepare("SELECT id FROM clients WHERE email = :email LIMIT 1");
        $c->execute([':email' => $email]);
        if ($c->fetch()) {
            $this->refuse(
                ['email' => 'This email already has an account. Please log in instead.'],
                ['login' => APP_URL . '/login.php?email=' . rawurlencode($email)]
            );
            return;
        }

        // Counts new accounts only, never typing mistakes. Several from one
        // place bring up the captcha; this many are not a shopkeeper.
        if (!rateLimitHit('register:ip', $ip, 30, CAPTCHA_SIGNUP_WINDOW_SECONDS)['allowed']) {
            Logger::security('Registration blocked: too many new accounts from one address', []);
            http_response_code(429);
            $this->refuse(['form' => 'Too many new accounts from this network. Please try again in an hour, or call us.']);
            return;
        }

        try {
            $pdo->beginTransaction();
            $passwordHash = password_hash($password, PASSWORD_BCRYPT);
            $ins = $pdo->prepare("
                INSERT INTO clients (business_name, owner_name, email, password_hash, mobile, address, category_id, google_place_id, is_active, created_at, updated_at)
                VALUES (:b, :o, :e, :p, :m, :a, :c, :g, 1, NOW(), NOW())
            ");
            $ins->execute([
                ':b' => $businessName, ':o' => $ownerName ?: null, ':e' => $email, ':p' => $passwordHash,
                ':m' => $mobile, ':a' => $address, ':c' => $categoryId, ':g' => $googlePlaceId
            ]);
            $clientId = (int)$pdo->lastInsertId();

            if ($city !== '' || $district !== '') {
                try {
                    $pdo->prepare('UPDATE clients SET city = :city, district = :district WHERE id = :id')
                        ->execute([
                            ':city' => $city !== '' ? substr($city, 0, 100) : null,
                            ':district' => $district !== '' ? substr($district, 0, 100) : null,
                            ':id' => $clientId,
                        ]);
                } catch (Throwable) {
                    // city/district columns arrive with the 2026_08_05 migration
                }
            }

            if (is_array($selectedFacilities)) {
                if ($this->hasFacilitiesCategoryColumn($pdo)) {
                    $allowedFacilitiesStmt = $pdo->prepare("
                        SELECT id
                        FROM facilities
                        WHERE is_active = 1
                          AND category_id = :category_id
                    ");
                    $allowedFacilitiesStmt->execute([':category_id' => $categoryId]);
                } else {
                    $allowedFacilitiesStmt = $pdo->prepare("SELECT id FROM facilities WHERE is_active = 1");
                    $allowedFacilitiesStmt->execute();
                }
                $allowedMap = [];
                foreach ($allowedFacilitiesStmt->fetchAll() as $row) {
                    $allowedMap[(int)$row['id']] = true;
                }

                $if = $pdo->prepare("INSERT INTO client_facilities (client_id, facility_id, created_at) VALUES (:c,:f,NOW())");
                foreach ($selectedFacilities as $fId) {
                    $fId = (int)$fId;
                    if ($fId > 0 && isset($allowedMap[$fId])) {
                        $if->execute([':c' => $clientId, ':f' => $fId]);
                    }
                }
            }

            $token = QrService::createToken();
            $publicUrl = APP_URL . '/review.php?t=' . urlencode($token);
            $filename = 'client_' . $clientId . '_' . time() . '.png';
            $relative = 'uploads/qr/' . $filename;
            $absolute = __DIR__ . '/../../public/' . $relative;
            QrService::generate($publicUrl, $absolute);
            $standeeRelative = 'uploads/standee/' . preg_replace('/\.png$/', '_standee.png', $filename);

            $iq = $pdo->prepare("INSERT INTO client_qr_codes (client_id, qr_token, public_review_url, qr_image_path, is_active, generated_at) VALUES (:c,:t,:u,:p,1,NOW())");
            $iq->execute([':c' => $clientId, ':t' => $token, ':u' => $publicUrl, ':p' => $relative]);

            $pdo->prepare("
                INSERT INTO ai_generation_jobs (client_id, trigger_source, status, requested_count, generated_count, attempt_count, created_at)
                VALUES (:client_id, 'client_registered', 'queued', :buf, 0, 0, NOW())
            ")->execute([':client_id' => $clientId, ':buf' => AiReviewService::BUFFER_TARGET]);

            // ---------- Sign-up bonus (configurable in Global Settings) ----------
            $signupBonus = max(0, (int)getSystemSetting($pdo, 'signup_bonus_amount', '0'));
            $bonusGiven = 0;
            if ($signupBonus > 0) {
                $wallet = new WalletService($pdo);
                $wallet->credit(
                    $clientId,
                    $signupBonus,
                    WalletService::SOURCE_SIGNUP_BONUS,
                    'Welcome bonus credited on registration'
                );
                $bonusGiven = $signupBonus;
            }

            // The platform is paid: a new business starts with no validity
            // and recharges before their QR goes live. The setting stays so
            // a trial can be switched on deliberately from Global Settings,
            // but it is off by default and there is no location-based
            // exception to it.
            $trialDays = max(0, (int)getSystemSetting($pdo, 'signup_subscription_trial_days', '0'));

            if ($trialDays > 0) {
                try {
                    $pdo->prepare("UPDATE clients SET subscription_valid_until = DATE_ADD(CURDATE(), INTERVAL {$trialDays} DAY) WHERE id = :id")
                        ->execute([':id' => $clientId]);
                } catch (Throwable) {
                    // subscription columns may not exist until migration is applied
                }
            }
            try {
                $apiKey = bin2hex(random_bytes(24));
                $pdo->prepare('UPDATE clients SET api_key = :k WHERE id = :id')->execute([':k' => $apiKey, ':id' => $clientId]);
            } catch (Throwable) {
                // optional column
            }

            $pdo->commit();

            try {
                $source = (new VisitService($pdo))->sourceOfThisPerson($ip, substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500));
                $pdo->prepare('UPDATE clients SET signup_source = ? WHERE id = ?')->execute([$source, $clientId]);
            } catch (Throwable $e) {
                Logger::warning(Logger::CH_APP, 'Could not note where a new business came from', ['client_id' => $clientId], $e);
            }

            secureSessionStart();
            session_regenerate_id(true);
            $_SESSION['client_id'] = $clientId;
            $_SESSION['client_business_name'] = $businessName;
            $_SESSION['client_email'] = $email;
            unset($_SESSION['admin_id'], $_SESSION['admin_role']);
            try {
                logLoginHistory($pdo, 'client', null, $clientId, $email);
            } catch (Throwable) {
                // non-fatal
            }

            // AK Earn: a new business registered. Queued locally and sent
            // by cron, so earn.akdwk.in can never delay a registration.
            try {
                (new AkEarnService($pdo))->queueSignup(
                    $ownerName !== '' ? $ownerName : $businessName,
                    $mobile,
                    $email,
                    ['business_name' => $businessName, 'city' => $city, 'district' => $district]
                );
            } catch (Throwable) {
                // Reporting is never allowed to fail a registration.
            }

            // The account, its QR code and its wallet are saved. Answer now;
            // the person is already on the dashboard while the rest runs.
            finishResponse((string)json_encode([
                'ok' => true,
                'redirect' => APP_URL . '/dashboard.php',
                'message' => $bonusGiven > 0
                    ? "Registration successful! Sign-up bonus of {$bonusGiven} credits added to your wallet."
                    : 'Registration successful.',
                'data' => [
                    'client_id' => $clientId,
                    'business_name' => $businessName,
                    'signup_bonus' => $bonusGiven,
                    'public_review_url' => $publicUrl,
                    'qr_image_url' => APP_URL . '/' . $relative,
                    'standee_image_url' => APP_URL . '/' . $standeeRelative
                ]
            ]));
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $ref = Logger::error(Logger::CH_AUTH, 'Registration failed', ['email' => $email], $e);
            $this->refuse(['form' => 'Registration failed. Please press the button once more. Reference: ' . $ref]);
            return;
        }

        $this->afterRegistration($pdo, $clientId, $businessName, $mobile, $email, $bonusGiven, $absolute, $relative, $standeeRelative);
    }

    /**
     * The slow part of a sign-up, after the answer was sent: the print
     * file, the welcome message and the first review texts. Each step is
     * on its own, so one that fails does not take the others with it. The
     * review texts are also topped up by cron, should this be cut off.
     */
    private function afterRegistration(
        PDO $pdo,
        int $clientId,
        string $businessName,
        string $mobile,
        string $email,
        int $bonusGiven,
        string $qrAbsolute,
        string $qrRelative,
        string $standeeRelative
    ): void {
        $steps = [
            'standee' => function () use ($pdo, $clientId, $businessName, $qrAbsolute, $qrRelative, &$standeeRelative): void {
                try {
                    QrService::generateStandee(
                        $businessName,
                        $qrAbsolute,
                        __DIR__ . '/../../public/' . $standeeRelative,
                        getSystemSetting($pdo, 'system_name', APP_NAME)
                    );
                } catch (Throwable) {
                    $standeeRelative = $qrRelative;
                }
                $composed = StandeeComposerService::composeTemplateStandeeForClient($pdo, $clientId);
                if ($composed !== null) {
                    $standeeRelative = $composed['relative'];
                }
            },
            'welcome message' => function () use ($pdo, $mobile, $email, $businessName, $bonusGiven, &$standeeRelative): void {
                $this->sendRegistrationWelcomeBundle($pdo, $mobile, $email, $businessName, $bonusGiven, $standeeRelative);
            },
            'review texts' => function () use ($pdo, $clientId): void {
                (new AiReviewService($pdo))->fillBufferToTarget($clientId, AiReviewService::BUFFER_TARGET);
            },
        ];
        foreach ($steps as $name => $step) {
            try {
                $step();
            } catch (Throwable $e) {
                Logger::warning(Logger::CH_AUTH, 'A step after registration failed: ' . $name, ['client_id' => $clientId], $e);
            }
        }
    }

    /**
     * @param array<string,string> $fields field name => message ("form" for the whole form)
     * @param array<string,string> $extra
     */
    private function refuse(array $fields, array $extra = []): void
    {
        echo json_encode(
            ['ok' => false, 'errors' => array_values($fields), 'fields' => $fields] + $extra,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }

    /**
     * Check a Google Maps link while the form is being filled in, so a
     * wrong link is noticed next to its field and not at the very end.
     */
    public function lookupPlaceAjax(): void
    {
        header('Content-Type: application/json');
        if (!rateLimitHit('register:place', rateLimitClientIp(), 60, 600)['allowed']) {
            http_response_code(429);
            echo json_encode(['ok' => false, 'message' => '']);
            return;
        }
        $place = (new GooglePlaceService())->resolve(mb_substr((string)($_POST['link'] ?? ''), 0, 2000));
        echo json_encode($place, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function facilitiesByCategoryAjax(): void
    {
        header('Content-Type: application/json');
        $pdo = getPDO();
        $categoryId = (int)($_GET['category_id'] ?? $_POST['category_id'] ?? 0);

        if ($categoryId <= 0) {
            echo json_encode(['ok' => false, 'message' => 'Invalid category.', 'facilities' => []]);
            return;
        }

        if ($this->hasFacilitiesCategoryColumn($pdo)) {
            $stmt = $pdo->prepare("
                SELECT id, facility_name
                FROM facilities
                WHERE is_active = 1 AND category_id = :category_id
                ORDER BY facility_name ASC
            ");
            $stmt->execute([':category_id' => $categoryId]);
        } else {
            $stmt = $pdo->prepare("
                SELECT id, facility_name
                FROM facilities
                WHERE is_active = 1
                ORDER BY facility_name ASC
            ");
            $stmt->execute();
        }

        $facilities = $stmt->fetchAll();
        echo json_encode(['ok' => true, 'facilities' => $facilities]);
    }

    private function hasFacilitiesCategoryColumn(PDO $pdo): bool
    {
        try {
            $stmt = $pdo->query("SHOW COLUMNS FROM facilities LIKE 'category_id'");
            return (bool)$stmt->fetch();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Welcome text (credentials) + optional standee image via WhatsApp.
     * Silent on failure — registration must always succeed for the user.
     */
    private function sendRegistrationWelcomeBundle(
        PDO $pdo,
        string $mobile,
        string $email,
        string $businessName,
        int $bonusGiven,
        string $standeeRelativePath
    ): void {
        try {
            $mobile = trim($mobile);
            if ($mobile === '') {
                return;
            }
            $wa = new WhatsAppService($pdo);
            if (!$wa->isConfigured()) {
                return;
            }

            $systemName = getSystemSetting($pdo, 'system_name', 'Krishna Review System');
            $loginUrl = APP_URL . '/login.php';

            $bonusLine = $bonusGiven > 0
                ? "Sign-up bonus: \xE2\x82\xB9{$bonusGiven} credits added to your wallet."
                : 'Your wallet is ready for pay-per-review usage.';

            $text  = "Jay Dwarkadhish! Welcome to {$systemName}.\n\n";
            $text .= "Your business \"{$businessName}\" is now active.\n\n";
            $text .= "Login: {$loginUrl}\n";
            $text .= "Email: {$email}\n";
            $text .= "Registered mobile: {$mobile}\n\n";
            $text .= "{$bonusLine}\n\n";
            $text .= "— {$systemName}";

            $wa->sendText($mobile, $text);

            $mediaUrl = APP_URL . '/' . ltrim($standeeRelativePath, '/');
            if (is_file(__DIR__ . '/../../public/' . ltrim($standeeRelativePath, '/'))) {
                $caption = "Your print-ready standee (QR + business name) — {$systemName}";
                $wa->sendMedia($mobile, $caption, $mediaUrl);
            }
        } catch (Throwable) {
            // Intentionally silent.
        }
    }
}
