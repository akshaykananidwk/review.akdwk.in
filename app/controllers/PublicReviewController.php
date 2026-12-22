<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/csrf_helper.php';
require_once __DIR__ . '/../helpers/settings_helper.php';
require_once __DIR__ . '/../services/AiReviewService.php';
require_once __DIR__ . '/../helpers/subscription_helper.php';
require_once __DIR__ . '/../helpers/rate_limit_helper.php';
require_once __DIR__ . '/../services/WalletService.php';
require_once __DIR__ . '/../services/CustomerFeedbackService.php';
require_once __DIR__ . '/../services/SignupSourceService.php';
require_once __DIR__ . '/../services/Logger.php';

/**
 * The page a customer sees after scanning a QR standee.
 *
 * Google's review policy forbids discouraging negative reviews and asking
 * only happy customers for one. So nothing in this class may depend on
 * WHICH rating was chosen: every rating gets the same questions, the same
 * "Post on Google" button and the same price. Writing privately to the
 * business is an extra for everyone and never replaces that button.
 */
final class PublicReviewController
{
    /** Names the visitor's browser, so a repeat press is not charged again. */
    private const VISITOR_COOKIE = 'krs_visitor';

    /**
     * Google keeps one review per person and business. A visitor who presses
     * "Post on Google" again within these days is editing that same review.
     */
    private const SAME_REVIEW_DAYS = 30;

    /** The spelling check is free, so one business cannot use it without end. */
    private const MAX_SPELLING_CHECKS_PER_HOUR = 60;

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
            SELECT q.id qr_id, q.client_id, q.is_active qr_active, c.business_name, c.google_place_id, c.is_active client_active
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

        $businessName = $row['business_name'];
        if (!clientReviewPageIsOpen($pdo, (int)$row['client_id'])) {
            http_response_code(403);
            require __DIR__ . '/../views/public/review_closed.php';
            return;
        }

        // For a business that has recharged before, an empty wallet or an expired
        // plan does not close the page. The rating answer says whether "Post on
        // Google" is on offer; see googleIsOpen().
        $googleReviewUrl = $this->googleReviewUrl((string)$row['google_place_id']);
        $sessionUuid = $this->createUuidV4();

        // Branding and the sign-up link for the public footer. The link
        // names this business, so a sign-up through it can be traced back.
        $systemName = getSystemSetting($pdo, 'system_name', defined('APP_NAME') ? APP_NAME : 'Krishna Review System');
        $signupLink = SignupSourceService::linkFor((int)$row['client_id']);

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
        $this->rememberVisitor($pdo, (int)$pdo->lastInsertId());

        $csrfToken = csrfGenerateToken();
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

        $session = $this->findSession($pdo, $sessionUuid);
        if ($session === null) {
            echo json_encode(['ok' => false, 'message' => 'Session not found.']);
            return;
        }

        $pdo->prepare('UPDATE review_sessions SET customer_rating = :r, rating_submitted_at = NOW() WHERE id = :id')
            ->execute([':r' => $rating, ':id' => (int)$session['id']]);

        echo json_encode(['ok' => true, 'google' => $this->googleIsOpen($pdo, (int)$session['client_id'])]);
    }

    /**
     * Correct the spelling and grammar of what the customer typed.
     *
     * It never writes for them: nothing is added and criticism is kept.
     * Free, so it is capped per visit, per network and per business. On any
     * failure the customer keeps their own wording.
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

        $session = $this->findSession($pdo, $sessionUuid);
        if ($session === null || (int)$session['customer_rating'] < 1) {
            echo json_encode(['ok' => false, 'message' => 'Please choose your stars first.']);
            return;
        }

        $perBusiness = rateLimitHit(
            'review_polish:client',
            (string)$session['client_id'],
            self::MAX_SPELLING_CHECKS_PER_HOUR,
            3600
        );
        $polished = !$perBusiness['allowed']
            ? null
            : (new AiReviewService($pdo))->polishCustomerText((int)$session['client_id'], $text);
        if ($polished === null) {
            echo json_encode(['ok' => false, 'message' => 'Could not check the spelling right now. You can post your text as it is.']);
            return;
        }
        echo json_encode(['ok' => true, 'review_text' => $polished], JSON_UNESCAPED_UNICODE);
    }

    /**
     * The optional private message to the business, open to every rating.
     * Sending one changes nothing else: the Google button stays.
     */
    public function submitFeedbackAjax(): void
    {
        header('Content-Type: application/json');
        $pdo = getPDO();
        $sessionUuid = trim($_POST['session_uuid'] ?? '');
        $name = trim(mb_scrub((string)($_POST['name'] ?? '')));
        $mobile = trim(mb_scrub((string)($_POST['mobile'] ?? '')));
        $feedbackText = trim(mb_scrub((string)($_POST['feedback_text'] ?? '')));
        if ($sessionUuid === '' || $feedbackText === '') {
            echo json_encode(['ok' => false, 'message' => 'Please write your message first.']);
            return;
        }

        // Each message now reaches the owner's phone, so the endpoint is
        // capped like the other public ones.
        if (!$this->enforcePublicRateLimit('review_feedback', $sessionUuid, 6, 120)) {
            return;
        }

        $session = $this->findSession($pdo, $sessionUuid);
        if ($session === null || (int)$session['customer_rating'] < 1) {
            echo json_encode(['ok' => false, 'message' => 'Please choose your stars first.']);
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
            echo json_encode(['ok' => true, 'message' => 'Your message was already sent. Thank you.']);
            return;
        }

        // A visit that also went to Google stays counted as that.
        $pdo->prepare("
            UPDATE review_sessions
            SET flow_type = IF(flow_type = 'pending', 'internal_feedback', flow_type),
                completed_at = COALESCE(completed_at, NOW())
            WHERE id = :id
        ")->execute([':id' => (int)$session['id']]);
        $feedback->queueOwnerAlert($feedbackId);
        echo json_encode(['ok' => true, 'message' => 'Your message was sent to the business. Thank you.']);
    }

    /**
     * The customer tapped "Post on Google".
     *
     * REVENUE-CRITICAL. This is where a visit is charged: once per visitor
     * and review, the same price whatever the rating, decided entirely on
     * the server.
     * The customer is never held up here. If the charge cannot be made they
     * still go to Google, and the reason is logged.
     */
    public function postOnGoogleAjax(): void
    {
        header('Content-Type: application/json');
        $pdo = getPDO();
        $sessionUuid = trim($_POST['session_uuid'] ?? '');
        if ($sessionUuid === '') {
            echo json_encode(['ok' => false, 'message' => 'Invalid request.']);
            return;
        }
        if (!$this->enforcePublicRateLimit('review_google', $sessionUuid, 10, 300)) {
            return;
        }

        $session = $this->findSession($pdo, $sessionUuid);
        if ($session === null || (int)$session['customer_rating'] < 1) {
            echo json_encode(['ok' => false, 'message' => 'Please choose your stars first.']);
            return;
        }

        $billed = $this->billVisitOnce($pdo, $session);
        $text = trim(mb_scrub((string)($_POST['review_text'] ?? '')));

        try {
            $pdo->prepare("
                UPDATE review_sessions
                SET flow_type = 'google_redirect',
                    redirected_to_google = 1,
                    user_copied_review = :copied,
                    completed_at = COALESCE(completed_at, NOW())
                WHERE id = :id
            ")->execute([':copied' => $text !== '' ? 1 : 0, ':id' => (int)$session['id']]);
        } catch (Throwable $e) {
            Logger::warning(Logger::CH_APP, 'Could not record the visit to Google', [
                'session_id' => (int)$session['id'],
            ], $e);
        }

        // The customer's own words, for the business's dashboard. Kept apart
        // from the update above so a failure here cannot lose the visit.
        if ($text !== '') {
            try {
                $pdo->prepare('UPDATE review_sessions SET customer_review_text = :t WHERE id = :id')
                    ->execute([':t' => mb_substr($text, 0, 4000), ':id' => (int)$session['id']]);
            } catch (Throwable $e) {
                Logger::warning(Logger::CH_APP, 'Could not record the customer review text', [
                    'session_id' => (int)$session['id'],
                ], $e);
            }
        }

        echo json_encode([
            'ok' => true,
            'billed' => $billed,
            'google_review_url' => $this->googleReviewUrl((string)$session['google_place_id']),
        ]);
    }

    /**
     * Charge one visit. Idempotent per session and per visitor: the ledger
     * records which session a debit belongs to and the lock serialises a
     * double tap, so neither a retry nor a reload charges twice. Never throws.
     *
     * @param array<string,mixed> $session
     * @return bool true when this visit is paid for
     */
    private function billVisitOnce(PDO $pdo, array $session): bool
    {
        $sessionId = (int)$session['id'];
        $clientId = (int)$session['client_id'];
        try {
            $pdo->beginTransaction();
            // The business, not the visit: a repeat press after a reload is a
            // different visit. Must stay the first query, so the checks below
            // see a debit that another tap has just committed.
            $pdo->prepare('SELECT id FROM clients WHERE id = :id FOR UPDATE')->execute([':id' => $clientId]);
            if ($this->sessionAlreadyBilled($pdo, $sessionId) || $this->visitorAlreadyBilled($pdo, $sessionId)) {
                $pdo->commit();
                return true;
            }

            // debit() answers null for an empty wallet as well as for a
            // fault, so read the balance first to log the right one.
            $price = $this->getPricePerReview($pdo);
            $reason = '';
            $balance = null;
            if (!clientHasActiveSubscription($pdo, $clientId)) {
                $reason = 'plan not active';
            } elseif (!$this->walletCoversOneVisit($pdo, $clientId)) {
                $reason = 'not enough credits';
            } else {
                $balance = (new WalletService($pdo))->debit(
                    $clientId,
                    $price,
                    WalletService::SOURCE_REVIEW_DEDUCT,
                    'Customer sent to Google to post a review',
                    $sessionId
                );
                if ($balance === null) {
                    throw new RuntimeException('Wallet debit failed despite sufficient balance.');
                }
            }
            $pdo->commit();

            if ($reason !== '') {
                Logger::warning(Logger::CH_WALLET, 'Visit to Google not charged: ' . $reason, [
                    'client_id' => $clientId,
                    'session_id' => $sessionId,
                ]);
                return false;
            }
            Logger::info(Logger::CH_WALLET, 'Visit to Google charged', [
                'client_id' => $clientId,
                'session_id' => $sessionId,
                'charged' => $price,
                'balance_after' => $balance,
            ]);
            return true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Logger::error(Logger::CH_WALLET, 'Could not charge a visit to Google', [
                'client_id' => $clientId,
                'session_id' => $sessionId,
            ], $e);
            return false;
        }
    }

    /** @return array<string,mixed>|null */
    private function findSession(PDO $pdo, string $sessionUuid): ?array
    {
        $stmt = $pdo->prepare('
            SELECT rs.id, rs.client_id, rs.customer_rating, c.google_place_id
            FROM review_sessions rs
            INNER JOIN clients c ON c.id = rs.client_id
            WHERE rs.session_uuid = :u
            LIMIT 1
        ');
        $stmt->execute([':u' => $sessionUuid]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Whether "Post on Google" is on offer for this business right now.
     *
     * The answer depends on the plan and the credits only, never on the
     * rating or the visitor: when it is closed, it is closed for everyone.
     * The private message stays open either way.
     */
    private function googleIsOpen(PDO $pdo, int $clientId): bool
    {
        return clientHasActiveSubscription($pdo, $clientId) && $this->walletCoversOneVisit($pdo, $clientId);
    }

    private function walletCoversOneVisit(PDO $pdo, int $clientId): bool
    {
        return (new WalletService($pdo))->getBalance($clientId) >= $this->getPricePerReview($pdo);
    }

    /** Has this review session already produced a wallet debit? */
    private function sessionAlreadyBilled(PDO $pdo, int $sessionId): bool
    {
        $stmt = $pdo->prepare("
            SELECT 1 FROM wallet_transactions
            WHERE related_review_session_id = :sid AND txn_type = 'debit'
            LIMIT 1
        ");
        $stmt->execute([':sid' => $sessionId]);
        return (bool)$stmt->fetchColumn();
    }

    /** Did this visitor's earlier press on the same business already pay? */
    private function visitorAlreadyBilled(PDO $pdo, int $sessionId): bool
    {
        try {
            $stmt = $pdo->prepare("
                SELECT 1
                FROM review_sessions this_visit
                INNER JOIN review_sessions visit
                    ON visit.client_id = this_visit.client_id AND visit.visitor_key = this_visit.visitor_key
                INNER JOIN wallet_transactions w
                    ON w.related_review_session_id = visit.id AND w.txn_type = 'debit'
                WHERE this_visit.id = :sid
                  AND w.created_at >= NOW() - INTERVAL " . self::SAME_REVIEW_DAYS . " DAY
                LIMIT 1
            ");
            $stmt->execute([':sid' => $sessionId]);
            return (bool)$stmt->fetchColumn();
        } catch (Throwable) {
            // visitor_key arrives with the 2026_12_25 migration.
            return false;
        }
    }

    /**
     * Give the browser a random name and note it on this visit. It holds
     * nothing about the person and is used only to avoid a second charge.
     */
    private function rememberVisitor(PDO $pdo, int $sessionId): void
    {
        $key = (string)($_COOKIE[self::VISITOR_COOKIE] ?? '');
        if (preg_match('/^[a-f0-9]{32}$/', $key) !== 1) {
            $key = bin2hex(random_bytes(16));
        }
        if (!headers_sent()) {
            setcookie(self::VISITOR_COOKIE, $key, [
                'expires' => time() + self::SAME_REVIEW_DAYS * 86400,
                'path' => '/',
                'secure' => str_starts_with(APP_URL, 'https://'),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        try {
            $pdo->prepare('UPDATE review_sessions SET visitor_key = :k WHERE id = :id')
                ->execute([':k' => $key, ':id' => $sessionId]);
        } catch (Throwable) {
            // Same migration as above. Until it has run, each visit is charged.
        }
    }

    private function googleReviewUrl(string $placeId): string
    {
        return 'https://search.google.com/local/writereview?placeid=' . urlencode($placeId);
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



    private function getPricePerReview(PDO $pdo): int
    {
        try {
            return max(1, (int)getSystemSetting($pdo, 'price_per_review', '1'));
        } catch (Throwable) {
            return 1;
        }
    }
}
