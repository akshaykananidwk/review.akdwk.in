<?php
declare(strict_types=1);

require_once __DIR__ . '/../services/GooglePlaceService.php';
require_once __DIR__ . '/../helpers/finish_response_helper.php';
require_once __DIR__ . '/../services/ReviewDeliveryService.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/csrf_helper.php';
require_once __DIR__ . '/../helpers/settings_helper.php';
require_once __DIR__ . '/../services/AiReviewService.php';
require_once __DIR__ . '/../helpers/subscription_helper.php';
require_once __DIR__ . '/../helpers/rate_limit_helper.php';
require_once __DIR__ . '/../services/WalletService.php';
require_once __DIR__ . '/../services/CustomerFeedbackService.php';
require_once __DIR__ . '/../services/Logger.php';

final class PublicReviewController
{
    /** How long a customer may wait for a text when no ready one is left. */
    private const WRITE_NOW_SECONDS = 7.0;

    public function showReviewPage(): void
    {
        $token = trim($_GET['t'] ?? '');
        if ($token === '') {
            http_response_code(400);
            exit('Invalid review link.');
        }

        $ip = $this->getIpAddress() ?? '0.0.0.0';

        // Session creation is an unauthenticated write. Cap it per IP and
        // per QR token so a script cannot flood review_sessions or force
        // buffer/AI consumption downstream.
        // Tuning note: customers at a busy venue often share one WiFi/NAT
        // address, so per-IP caps are deliberately generous; the tight
        // control is per-session (a session can only ever bill once).
        $ipGate = rateLimitHit('review_page:ip', $ip, 150, 600);
        $qrGate = rateLimitHit('review_page:qr', $token, 300, 600);
        if (!$ipGate['allowed'] || !$qrGate['allowed']) {
            Logger::security('Review page rate limit hit', [
                'ip_hits' => $ipGate['hits'],
                'qr_hits' => $qrGate['hits'],
            ]);
            http_response_code(429);
            header('Retry-After: ' . max(1, (int)max($ipGate['retry_after'], $qrGate['retry_after'])));
            exit('Too many requests. Please wait a moment and scan again.');
        }

        $pdo = getPDO();
        $s = $pdo->prepare("
            SELECT q.id qr_id, q.client_id, q.is_active qr_active, c.business_name, c.address, c.google_place_id, c.is_active client_active
            FROM client_qr_codes q
            INNER JOIN clients c ON c.id = q.client_id
            WHERE q.qr_token = :t
            LIMIT 1
        ");
        $s->execute([':t' => $token]);
        $row = $s->fetch();
        if (!$row || (int)$row['qr_active'] !== 1 || (int)$row['client_active'] !== 1) {
            http_response_code(404);
            exit('This review link is invalid or inactive.');
        }

        // The paywall. Two very different causes, and they used to share
        // one message: a business that has registered but never recharged
        // was told its validity "has expired", which is simply untrue and
        // sends the owner hunting for a renewal that was never there.
        // The customer standing at the counter is also told plainly that
        // nothing is wrong with their phone.
        $validity = clientValidityStatus($pdo, (int)$row['client_id']);
        if (!$validity['is_active']) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            exit(pausedReviewLinkMessage($validity, (string)($row['business_name'] ?? '')));
        }

        $businessName = $row['business_name'];
        $googleReviewUrl = $this->googleReviewUrl($row);
        $sessionUuid = $this->createUuidV4();

        // Branding & lead-generation values for the public footer.
        $systemName = getSystemSetting($pdo, 'system_name', defined('APP_NAME') ? APP_NAME : 'Krishna Review System');
        $helplineNumber = getSystemSetting($pdo, 'helpline_number', getSystemSetting($pdo, 'support_mobile', ''));
        $helplineTel = preg_replace('/[^0-9+]/', '', $helplineNumber) ?? '';

        $ins = $pdo->prepare("
            INSERT INTO review_sessions (session_uuid, client_id, qr_code_id, flow_type, ip_address, user_agent, device_type, created_at)
            VALUES (:u,:c,:q,'pending',:ip,:ua,:d,NOW())
        ");
        $ins->execute([
            ':u' => $sessionUuid,
            ':c' => (int)$row['client_id'],
            ':q' => (int)$row['qr_id'],
            ':ip' => $ip,
            ':ua' => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 1000),
            ':d' => $this->detectDeviceType($_SERVER['HTTP_USER_AGENT'] ?? ''),
        ]);
        $visitId = (int)$pdo->lastInsertId();

        $csrfToken = csrfGenerateToken();
        // After a refresh the same browser gets the text it already saw.
        $visits = (array)($_SESSION['_review_visits'][(int)$row['client_id']] ?? []);
        $_SESSION['_review_visits'][(int)$row['client_id']] = array_slice([...$visits, $visitId], -10);
        require __DIR__ . '/../views/public/review.php';
    }

    public function handleRatingAjax(): void
    {
        header('Content-Type: application/json');
        $pdo = getPDO();
        $sessionUuid = trim($_POST['session_uuid'] ?? '');
        $rating = (int)($_POST['rating'] ?? 0);
        if ($sessionUuid === '' || $rating < 1 || $rating > 5) {
            echo json_encode(['ok' => false, 'message' => 'Invalid rating payload.']);
            return;
        }

        if (!$this->enforcePublicRateLimit('review_rate', $sessionUuid, 12, 300)) {
            return;
        }

        $s = $pdo->prepare("SELECT id FROM review_sessions WHERE session_uuid = :u LIMIT 1");
        $s->execute([':u' => $sessionUuid]);
        $session = $s->fetch();
        if (!$session) {
            echo json_encode(['ok' => false, 'message' => 'Session not found.']);
            return;
        }

        // A customer may change their mind after a text was shown. Nothing
        // has been charged yet; the text goes back for the next customer.
        if ($rating <= 3) {
            try {
                (new ReviewDeliveryService($pdo))->release((int)$session['id']);
            } catch (Throwable $e) {
                Logger::warning(Logger::CH_APP, 'Could not give a ready text back', ['session_id' => (int)$session['id']], $e);
            }
        }

        $flowType = $rating <= 3 ? 'internal_feedback' : 'google_redirect';
        $u = $pdo->prepare("UPDATE review_sessions SET customer_rating = :r, flow_type = :f, rating_submitted_at = NOW() WHERE id = :id");
        $u->execute([':r' => $rating, ':f' => $flowType, ':id' => (int)$session['id']]);

        echo json_encode(['ok' => true, 'path' => $rating <= 3 ? 'feedback' : 'positive']);
    }

    /**
     * Correct the spelling and grammar of what the customer typed.
     *
     * Only for a visit that has already been served (and billed) as a
     * 4-5 star visit, so the AI quota cannot be spent anonymously. Never
     * billed again. On any failure the customer keeps their own wording.
     */
    public function polishReviewAjax(): void
    {
        header('Content-Type: application/json');
        $pdo = getPDO();
        $sessionUuid = trim($_POST['session_uuid'] ?? '');
        $text = trim(mb_scrub((string)($_POST['review_text'] ?? '')));
        if ($sessionUuid === '' || $text === '') {
            echo json_encode(['ok' => false, 'message' => 'Please write a few words first.']);
            return;
        }
        if (mb_strlen($text) > AiReviewService::POLISH_MAX_CHARS) {
            echo json_encode(['ok' => false, 'message' => 'This text is too long to check. You can still post it as it is.']);
            return;
        }
        if (!$this->enforcePublicRateLimit('review_polish', $sessionUuid, 5, 60)) {
            return;
        }

        $s = $pdo->prepare('SELECT id, client_id, customer_rating FROM review_sessions WHERE session_uuid = :u LIMIT 1');
        $s->execute([':u' => $sessionUuid]);
        $session = $s->fetch();
        if (!$session || (int)$session['customer_rating'] < 4 || !(new ReviewDeliveryService($pdo))->canPay((int)$session['client_id'])) {
            echo json_encode(['ok' => false, 'message' => 'Invalid request.']);
            return;
        }

        $polished = (new AiReviewService($pdo))->polishCustomerText((int)$session['client_id'], $text);
        if ($polished === null) {
            echo json_encode(['ok' => false, 'message' => 'Could not check the spelling right now. You can post your text as it is.']);
            return;
        }
        echo json_encode(['ok' => true, 'review_text' => $polished], JSON_UNESCAPED_UNICODE);
    }

    public function submitFeedbackAjax(): void
    {
        header('Content-Type: application/json');
        $pdo = getPDO();
        $sessionUuid = trim($_POST['session_uuid'] ?? '');
        $name = trim(mb_scrub((string)($_POST['name'] ?? '')));
        $mobile = trim(mb_scrub((string)($_POST['mobile'] ?? '')));
        $feedbackText = trim(mb_scrub((string)($_POST['feedback_text'] ?? '')));
        if ($sessionUuid === '' || $feedbackText === '') {
            echo json_encode(['ok' => false, 'message' => 'Feedback text is required.']);
            return;
        }

        // Each message now reaches the owner's phone, so the endpoint is
        // capped like the other public ones.
        if (!$this->enforcePublicRateLimit('review_feedback', $sessionUuid, 6, 120)) {
            return;
        }

        $s = $pdo->prepare("SELECT id, client_id, customer_rating FROM review_sessions WHERE session_uuid = :u LIMIT 1");
        $s->execute([':u' => $sessionUuid]);
        $session = $s->fetch();
        if (!$session || (int)$session['customer_rating'] > 3 || (int)$session['customer_rating'] < 1) {
            echo json_encode(['ok' => false, 'message' => 'Invalid feedback state.']);
            return;
        }

        $feedback = new CustomerFeedbackService($pdo);
        $feedbackId = $feedback->store(
            (int)$session['id'],
            (int)$session['client_id'],
            (int)$session['customer_rating'],
            $name,
            $mobile,
            $feedbackText
        );
        if ($feedbackId === 0) {
            echo json_encode(['ok' => true, 'message' => 'Your feedback was already sent. Thank you.']);
            return;
        }

        $pdo->prepare("UPDATE review_sessions SET completed_at = NOW() WHERE id = :id")->execute([':id' => (int)$session['id']]);
        $feedback->queueOwnerAlert($feedbackId);
        echo json_encode(['ok' => true, 'message' => 'Thank you for your feedback.']);
    }

    /**
     * Show a ready text to a customer who gave 4 or 5 stars.
     *
     * Nothing is charged here. The text is only kept for this visit; the
     * credit is used when the customer presses the Google button, see
     * markReviewUsedAjax() and ReviewDeliveryService.
     *
     * The store is topped up right after the answer is on its way. When it
     * is empty all the same, one text is written while the customer waits a
     * few seconds. Only if that fails too do they get an empty box and
     * write in their own words.
     */
    public function getPositiveReviewAjax(): void
    {
        header('Content-Type: application/json');
        $pdo = getPDO();
        $sessionUuid = trim($_POST['session_uuid'] ?? '');
        if ($sessionUuid === '') {
            echo json_encode(['ok' => false, 'message' => 'Invalid request.']);
            return;
        }

        if (!$this->enforcePublicRateLimit('review_fetch', $sessionUuid, 6, 250)) {
            return;
        }

        $ss = $pdo->prepare("
            SELECT rs.id, rs.client_id, rs.customer_rating, rs.used_pre_generated_review_id, c.google_place_id, c.business_name, c.address
            FROM review_sessions rs
            INNER JOIN clients c ON c.id = rs.client_id
            WHERE rs.session_uuid = :u
            LIMIT 1
        ");
        $ss->execute([':u' => $sessionUuid]);
        $session = $ss->fetch();
        if (!$session || (int)$session['customer_rating'] < 4) {
            echo json_encode(['ok' => false, 'message' => 'Invalid positive flow state.']);
            return;
        }

        $googleUrl = $this->googleReviewUrl($session);

        // Re-check validity here, not only on page load: a session opened
        // before expiry must not keep spending the wallet afterwards.
        if (!clientHasActiveSubscription($pdo, (int)$session['client_id'])) {
            echo json_encode([
                'ok' => false,
                'code' => 'inactive',
                'message' => 'Thank you for visiting! Review collection is paused for this business.',
            ]);
            return;
        }

        $visitId = (int)$session['id'];
        $clientId = (int)$session['client_id'];
        $delivery = new ReviewDeliveryService($pdo);
        $ownVisits = (array)($_SESSION['_review_visits'][$clientId] ?? []);

        try {
            if (!$delivery->canPay($clientId)) {
                echo json_encode([
                    'ok' => false,
                    'code' => 'insufficient_credits',
                    'message' => 'This business has paused review collection. Thank you for visiting!',
                ]);
                return;
            }
            $text = $delivery->hold($visitId, $clientId, $ownVisits)
                ?? $this->writeAndHoldNow($pdo, $delivery, $visitId, $clientId);
        } catch (Throwable $e) {
            // The customer can still write their own words and go on.
            Logger::error(Logger::CH_AI, 'Could not prepare a ready text', [
                'session_id' => $visitId,
                'client_id' => $clientId,
            ], $e);
            $text = null;
        }

        if ($text === null || trim($text['review_text']) === '') {
            Logger::critical(Logger::CH_AI, 'Review buffer empty at customer request', [
                'client_id' => $clientId,
                'session_id' => $visitId,
                'hint' => 'No text could be written on the spot either. Check the AI key and its quota in Admin > Global Settings.',
            ]);
            finishResponse((string)json_encode([
                'ok' => true,
                'fallback' => true,
                'review_text' => '',
                'google_review_url' => $googleUrl,
                'message' => 'Please share your experience in your own words on Google.',
            ]));
            $this->topUpTexts($pdo, $clientId);
            return;
        }

        finishResponse((string)json_encode([
            'ok' => true,
            'review_text' => $text['review_text'],
            'google_review_url' => $googleUrl,
        ]));
        $this->topUpTexts($pdo, $clientId);
    }

    /** Runs after the answer has been sent; nobody waits for it. */
    private function topUpTexts(PDO $pdo, int $clientId): void
    {
        try {
            (new AiReviewService($pdo))->fillIfFree($clientId, AiReviewService::BUFFER_TARGET, 12.0, 2);
        } catch (Throwable $e) {
            Logger::warning(Logger::CH_AI, 'Could not top up the ready texts', ['client_id' => $clientId], $e);
        }
    }

    /**
     * No ready text is left: write one now. If another visit is already
     * writing for this business, wait for its texts instead of asking the
     * AI twice. Gives up after a few seconds.
     *
     * @return array{id:int,review_text:string}|null
     */
    private function writeAndHoldNow(PDO $pdo, ReviewDeliveryService $delivery, int $visitId, int $clientId): ?array
    {
        // The same visitor's other requests must not wait for this one.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $ai = new AiReviewService($pdo);
        $until = microtime(true) + self::WRITE_NOW_SECONDS;
        do {
            $written = $ai->fillIfFree($clientId, 1, 1.0, 1);
            $text = $delivery->hold($visitId, $clientId);
            if ($text !== null || $written === 0) {
                return $text;
            }
            usleep(300000);
        } while (microtime(true) < $until);

        return null;
    }

    /**
     * The customer pressed the Google button. This is the moment a credit
     * is used, and the only one. Pressing again on the same page is free.
     *
     * Which text was used comes from the server's own record of the visit,
     * never from the browser.
     */
    public function markReviewUsedAjax(): void
    {
        header('Content-Type: application/json');
        $pdo = getPDO();
        $sessionUuid = trim($_POST['session_uuid'] ?? '');

        if ($sessionUuid === '') {
            echo json_encode(['ok' => false, 'message' => 'Invalid usage payload.']);
            return;
        }

        if (!$this->enforcePublicRateLimit('review_complete', $sessionUuid, 10, 300)) {
            return;
        }

        $ss = $pdo->prepare("
            SELECT rs.id, rs.client_id, rs.customer_rating, c.google_place_id, c.business_name, c.address
            FROM review_sessions rs
            INNER JOIN clients c ON c.id = rs.client_id
            WHERE rs.session_uuid = :u
            LIMIT 1
        ");
        $ss->execute([':u' => $sessionUuid]);
        $session = $ss->fetch();
        if (!$session || (int)$session['customer_rating'] < 4) {
            echo json_encode(['ok' => false, 'message' => 'Invalid usage state.']);
            return;
        }

        $charged = false;
        try {
            $charged = (new ReviewDeliveryService($pdo))->charge((int)$session['id'], (int)$session['client_id']);
        } catch (Throwable $e) {
            Logger::error(Logger::CH_WALLET, 'Could not charge a posted review', [
                'session_id' => (int)$session['id'],
                'client_id' => (int)$session['client_id'],
            ], $e);
        }

        try {
            $pdo->prepare("
                UPDATE review_sessions
                SET user_copied_review = 1,
                    redirected_to_google = 1,
                    completed_at = COALESCE(completed_at, NOW())
                WHERE id = :id
            ")->execute([':id' => (int)$session['id']]);
        } catch (Throwable $e) {
            Logger::warning(Logger::CH_APP, 'Could not record review completion', [
                'session_id' => (int)$session['id'],
            ], $e);
        }

        // The wording the customer settled on, for the business's own
        // dashboard. Kept apart from the update above so a failure here
        // cannot lose the completion.
        $finalText = trim(mb_scrub((string)($_POST['review_text'] ?? '')));
        if ($finalText !== '') {
            try {
                $pdo->prepare('UPDATE review_sessions SET customer_review_text = :t WHERE id = :id')
                    ->execute([':t' => mb_substr($finalText, 0, 4000), ':id' => (int)$session['id']]);
            } catch (Throwable $e) {
                Logger::warning(Logger::CH_APP, 'Could not record the customer review text', [
                    'session_id' => (int)$session['id'],
                ], $e);
            }
        }

        echo json_encode([
            'ok' => true,
            'used' => true,
            'billed' => $charged,
            'google_review_url' => $this->googleReviewUrl($session),
        ]);
    }

    /** @param array<string,mixed> $business a row with google_place_id, business_name and address */
    private function googleReviewUrl(array $business): string
    {
        return GooglePlaceService::reviewUrl(
            (string)$business['google_place_id'],
            (string)$business['business_name'],
            (string)$business['address']
        );
    }

    /**
     * Shared limiter for the anonymous review endpoints: caps both the
     * individual session and the source IP, so neither a scripted single
     * session nor a spread of sessions from one host can drain a wallet
     * or burn AI quota. Emits the JSON refusal itself.
     */
    private function enforcePublicRateLimit(string $action, string $sessionUuid, int $perSession, int $perIp): bool
    {
        $window = 600; // 10 minutes

        $bySession = rateLimitHit($action . ':session', $sessionUuid, $perSession, $window);
        if (!$bySession['allowed']) {
            Logger::security('Public review endpoint rate limit hit (session)', [
                'action' => $action,
                'hits' => $bySession['hits'],
            ]);
            echo json_encode([
                'ok' => false,
                'code' => 'rate_limited',
                'message' => 'Too many attempts. Please wait a moment and try again.',
            ]);
            return false;
        }

        $byIp = rateLimitHit($action . ':ip', rateLimitClientIp(), $perIp, $window);
        if (!$byIp['allowed']) {
            Logger::security('Public review endpoint rate limit hit (ip)', [
                'action' => $action,
                'hits' => $byIp['hits'],
            ]);
            echo json_encode([
                'ok' => false,
                'code' => 'rate_limited',
                'message' => 'Too many attempts from this network. Please try again shortly.',
            ]);
            return false;
        }

        return true;
    }

    private function getIpAddress(): ?string
    {
        return $_SERVER['REMOTE_ADDR'] ?? null;
    }

    private function detectDeviceType(string $ua): string
    {
        $ua = strtolower($ua);
        if (str_contains($ua, 'mobile')) return 'mobile';
        if (str_contains($ua, 'tablet') || str_contains($ua, 'ipad')) return 'tablet';
        if ($ua !== '') return 'desktop';
        return 'unknown';
    }

    private function createUuidV4(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}
