<?php
declare(strict_types=1);

require_once __DIR__ . '/AttributionService.php';
require_once __DIR__ . '/Logger.php';
require_once __DIR__ . '/../helpers/settings_helper.php';

/**
 * Reports a paid order to Google Analytics 4 (Measurement Protocol) and to
 * Meta (Conversions API), from this server and never from the browser.
 *
 *   remember()  when the order is created: keeps what is needed to join the
 *               event to the visit, only if the customer accepted cookies
 *   paid()      when Razorpay has confirmed the payment: runs once per order
 *   sendDue()   every minute from cron, so a payment never waits for this
 *
 * An order is reported once. Its order number travels as transaction_id
 * (Google) and event_id (Meta), which both use to drop a repeat, so trying
 * again after a lost answer is safe.
 *
 * No name, phone number or email is stored here or sent.
 */
final class PurchaseEventService
{
    private const GA_URL = 'https://www.google-analytics.com/mp/collect';
    /** Meta retires a version about two years after its release (this one: 2026). */
    private const META_URL = 'https://graph.facebook.com/v27.0/';

    /** Google accepts events up to 72 hours old, and joins them up to 48. */
    private const GIVE_UP_HOURS = 48;
    private const FORGET_UNPAID_DAYS = 7;
    private const RETRY_MINUTES = [1, 5, 15, 60, 180];
    private const MAX_SECONDS_PER_RUN = 40;

    /** @var callable(string, array<string, mixed>): array{status:int, body:string} */
    private $post;

    /** @param null|callable(string, array<string, mixed>): array{status:int, body:string} $post */
    public function __construct(private PDO $pdo, ?callable $post = null)
    {
        $this->post = $post ?? self::postJson(...);
    }

    // ------------------------------------------------------------------
    // From the web request. None of these may ever cost a payment.
    // ------------------------------------------------------------------

    public function remember(string $orderId, int $clientId, string $itemId, string $itemName, int $amountInr): void
    {
        try {
            if (!AttributionService::consentGiven()) {
                return;
            }
            $ga = $this->googleKeys();
            $meta = $this->metaKeys();
            if ($ga === null && $meta === null) {
                return;
            }
            $this->pdo->prepare('
                INSERT INTO purchase_events
                    (order_id, client_id, item_id, item_name, amount_inr, context_json, ga_status, meta_status, created_at)
                VALUES (:o, :c, :item, :name, :amount, :context, :ga, :meta, NOW())
            ')->execute([
                ':o' => $orderId,
                ':c' => $clientId,
                ':item' => $itemId,
                ':name' => mb_substr($itemName, 0, 100),
                ':amount' => $amountInr,
                ':context' => json_encode(array_merge(
                    $ga !== null ? self::googleContext($_COOKIE, $ga['id']) : [],
                    $meta !== null ? self::metaContext($_COOKIE, $_SERVER, AttributionService::current()['fbclid'] ?? '') : []
                ), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                ':ga' => $ga !== null ? 'pending' : 'off',
                ':meta' => $meta !== null ? 'pending' : 'off',
            ]);
        } catch (Throwable $e) {
            Logger::warning(Logger::CH_API, 'Purchase event not prepared', ['order_id' => $orderId], $e);
        }
    }

    /** The customer rejected cookies while paying: report nothing. */
    public function dropIfConsentWithdrawn(string $orderId): void
    {
        if (AttributionService::consentGiven()) {
            return;
        }
        try {
            $this->pdo->prepare('DELETE FROM purchase_events WHERE order_id = :o AND context_json IS NOT NULL')
                ->execute([':o' => $orderId]);
        } catch (Throwable) {
            // The table arrives with the 2026_12_25 migration.
        }
    }

    /**
     * Call after the payment is committed, never inside its transaction.
     * paid_at is set once, so a second confirmation changes nothing.
     */
    public function paid(string $orderId): void
    {
        try {
            $this->pdo->prepare('
                UPDATE purchase_events SET paid_at = NOW(), next_attempt_at = NOW()
                WHERE order_id = :o AND paid_at IS NULL
            ')->execute([':o' => $orderId]);
        } catch (Throwable $e) {
            Logger::warning(Logger::CH_API, 'Purchase event not released', ['order_id' => $orderId], $e);
        }
    }

    // ------------------------------------------------------------------
    // From cron
    // ------------------------------------------------------------------

    /** @return array{sent:int, failed:int} answers from Google and Meta counted separately */
    public function sendDue(): array
    {
        $this->pdo->exec('
            DELETE FROM purchase_events
            WHERE paid_at IS NULL AND created_at < NOW() - INTERVAL ' . self::FORGET_UNPAID_DAYS . ' DAY
        ');
        $this->pdo->exec("
            UPDATE purchase_events
            SET ga_status = IF(ga_status = 'pending', 'failed', ga_status),
                meta_status = IF(meta_status = 'pending', 'failed', meta_status),
                context_json = NULL
            WHERE paid_at < NOW() - INTERVAL " . self::GIVE_UP_HOURS . " HOUR
              AND 'pending' IN (ga_status, meta_status)
        ");

        $due = $this->pdo->query("
            SELECT *, UNIX_TIMESTAMP(paid_at) AS paid_ts FROM purchase_events
            WHERE paid_at IS NOT NULL AND next_attempt_at <= NOW()
              AND 'pending' IN (ga_status, meta_status)
            ORDER BY next_attempt_at
            LIMIT 50
        ")->fetchAll(PDO::FETCH_ASSOC);

        $stopAt = time() + self::MAX_SECONDS_PER_RUN;
        $sent = $failed = 0;
        foreach ($due as $event) {
            $errors = [];
            foreach (['ga_status' => $this->sendToGoogle(...), 'meta_status' => $this->sendToMeta(...)] as $column => $send) {
                if ($event[$column] !== 'pending') {
                    continue;
                }
                $error = $send($event);
                if ($error === '') {
                    // Saved at once, so a crash later in this run repeats nothing.
                    $this->pdo->exec("UPDATE purchase_events SET {$column} = 'sent' WHERE id = " . (int)$event['id']);
                    $sent++;
                } else {
                    $errors[] = $error;
                    $failed++;
                }
            }
            $this->finishAttempt($event, $errors);
            if (time() >= $stopAt) {
                break;
            }
        }
        return ['sent' => $sent, 'failed' => $failed];
    }

    /**
     * @param array<string, mixed> $event
     * @param list<string> $errors
     */
    private function finishAttempt(array $event, array $errors): void
    {
        $attempts = (int)$event['attempts'] + 1;
        $wait = self::RETRY_MINUTES[min($attempts, count(self::RETRY_MINUTES)) - 1];
        $this->pdo->prepare("
            UPDATE purchase_events
            SET attempts = :attempts,
                last_error = :error,
                next_attempt_at = NOW() + INTERVAL {$wait} MINUTE,
                context_json = IF('pending' IN (ga_status, meta_status), context_json, NULL)
            WHERE id = :id
        ")->execute([
            ':attempts' => $attempts,
            ':error' => $errors === [] ? null : mb_substr(implode(' | ', $errors), 0, 255),
            ':id' => (int)$event['id'],
        ]);
    }

    /**
     * @param array<string, mixed> $event
     * @return string the problem, or '' when Google accepted the event
     */
    private function sendToGoogle(array $event): string
    {
        $keys = $this->googleKeys();
        if ($keys === null) {
            return 'Google: the Measurement ID or API secret is missing in Global Settings';
        }
        $answer = ($this->post)(
            self::GA_URL . '?' . http_build_query(['measurement_id' => $keys['id'], 'api_secret' => $keys['secret']]),
            self::googlePayload($event)
        );
        // Google answers 2xx to every request it receives, right or wrong.
        return self::accepted($answer) ? '' : 'Google: ' . self::problem($answer, $keys['secret']);
    }

    /**
     * @param array<string, mixed> $event
     * @return string the problem, or '' when Meta accepted the event
     */
    private function sendToMeta(array $event): string
    {
        $keys = $this->metaKeys();
        if ($keys === null) {
            return 'Meta: the Pixel ID or access token is missing in Global Settings';
        }
        $answer = ($this->post)(
            self::META_URL . $keys['id'] . '/events',
            self::metaPayload($event) + ['access_token' => $keys['secret']]
        );
        return self::accepted($answer) ? '' : 'Meta: ' . self::problem($answer, $keys['secret']);
    }

    // ------------------------------------------------------------------
    // What is sent
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $event
     * @return array<string, mixed>
     */
    public static function googlePayload(array $event): array
    {
        $context = self::context($event);
        $params = [
            'transaction_id' => (string)$event['order_id'],
            'value' => (int)$event['amount_inr'],
            'currency' => 'INR',
            'items' => [[
                'item_id' => (string)$event['item_id'],
                'item_name' => (string)$event['item_name'],
                'price' => (int)$event['amount_inr'],
                'quantity' => 1,
            ]],
            'engagement_time_msec' => 100,
        ];
        // Never invented: Google would start a new visit without a source.
        if (!empty($context['ga_session'])) {
            $params['session_id'] = (string)$context['ga_session'];
        }
        return [
            'client_id' => (string)($context['ga_client'] ?? self::randomGoogleClient()),
            'timestamp_micros' => (int)$event['paid_ts'] * 1000000,
            // The same choices the browser tag makes after "Accept all".
            'consent' => ['ad_user_data' => 'GRANTED', 'ad_personalization' => 'DENIED'],
            'events' => [['name' => 'purchase', 'params' => $params]],
        ];
    }

    /**
     * @param array<string, mixed> $event
     * @return array<string, mixed>
     */
    public static function metaPayload(array $event): array
    {
        $context = self::context($event);
        return ['data' => [[
            'event_name' => 'Purchase',
            'event_time' => (int)$event['paid_ts'],
            'event_id' => (string)$event['order_id'],
            'action_source' => 'website',
            'event_source_url' => APP_URL . '/client_recharge.php',
            'user_data' => array_filter([
                'client_ip_address' => $context['ip'] ?? '',
                'client_user_agent' => $context['ua'] ?? '',
                'fbp' => $context['fbp'] ?? '',
                'fbc' => $context['fbc'] ?? '',
            ]),
            'custom_data' => [
                'value' => (int)$event['amount_inr'],
                'currency' => 'INR',
                'content_type' => 'product',
                'content_ids' => [(string)$event['item_id']],
            ],
        ]]];
    }

    /**
     * Who the browser is to Google Analytics, from the tag's own cookies:
     * _ga = GA1.1.<client id>, _ga_<ID> = GS1.1.<session>.… or GS2.1.s<session>$…
     *
     * @param array<mixed> $cookies
     * @return array<string, string>
     */
    public static function googleContext(array $cookies, string $measurementId): array
    {
        $client = $cookies['_ga'] ?? '';
        $session = $cookies['_ga_' . substr($measurementId, 2)] ?? '';
        $context = [
            'ga_client' => is_string($client) && preg_match('/^GA\d+\.\d+\.(\d+\.\d+)$/', $client, $m) === 1
                ? $m[1]
                : self::randomGoogleClient(),
        ];
        if (is_string($session) && preg_match('/^GS\d+\.\d+\.s?(\d+)/', $session, $m) === 1) {
            $context['ga_session'] = $m[1];
        }
        return $context;
    }

    /**
     * Who the browser is to Meta: its own cookies, plus the IP address and
     * browser type that the Pixel would have sent by itself.
     *
     * @param array<mixed> $cookies
     * @param array<mixed> $server
     * @return array<string, string>
     */
    public static function metaContext(array $cookies, array $server, string $fbclid): array
    {
        $own = static function (mixed $value): string {
            return is_string($value) && preg_match('/^fb\.\d\.\d{10,16}\.[A-Za-z0-9._~\-]{1,600}$/', $value) === 1 ? $value : '';
        };
        $clickId = $own($cookies['_fbc'] ?? '');
        if ($clickId === '' && $fbclid !== '') {
            $clickId = 'fb.1.' . (int)(microtime(true) * 1000) . '.' . $fbclid;
        }
        return array_filter([
            'ip' => (string)(filter_var($server['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ?: ''),
            'ua' => mb_substr(mb_scrub((string)($server['HTTP_USER_AGENT'] ?? '')), 0, 500),
            'fbp' => $own($cookies['_fbp'] ?? ''),
            'fbc' => $clickId,
        ]);
    }

    // ------------------------------------------------------------------
    // For the admin
    // ------------------------------------------------------------------

    /**
     * @param list<string> $orderIds
     * @return array<string, array<string, mixed>> order id => its row, paid orders only
     */
    public function forOrders(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }
        try {
            $stmt = $this->pdo->prepare('
                SELECT order_id, ga_status, meta_status, last_error FROM purchase_events
                WHERE paid_at IS NOT NULL AND order_id IN (' . implode(',', array_fill(0, count($orderIds), '?')) . ')
            ');
            $stmt->execute($orderIds);
            return array_column($stmt->fetchAll(PDO::FETCH_ASSOC), null, 'order_id');
        } catch (Throwable) {
            return [];
        }
    }

    // ------------------------------------------------------------------

    /** @return array{id:string, secret:string}|null */
    private function googleKeys(): ?array
    {
        return $this->keys('ga4_measurement_id', '/^G-[A-Z0-9]{4,20}$/', 'ga4_api_secret');
    }

    /** @return array{id:string, secret:string}|null */
    private function metaKeys(): ?array
    {
        return $this->keys('meta_pixel_id', '/^[0-9]{5,20}$/', 'meta_capi_token');
    }

    /** @return array{id:string, secret:string}|null null unless both are set */
    private function keys(string $idSetting, string $idPattern, string $secretSetting): ?array
    {
        $id = trim(getSystemSetting($this->pdo, $idSetting, ''));
        $secret = trim(getSystemSetting($this->pdo, $secretSetting, ''));
        return preg_match($idPattern, $id) === 1 && $secret !== '' ? ['id' => $id, 'secret' => $secret] : null;
    }

    /**
     * @param array<string, mixed> $event
     * @return array<string, string>
     */
    private static function context(array $event): array
    {
        $context = json_decode((string)($event['context_json'] ?? ''), true);
        return is_array($context) ? $context : [];
    }

    private static function randomGoogleClient(): string
    {
        return random_int(1000000000, 2147483647) . '.' . time();
    }

    /** @param array{status:int, body:string} $answer */
    private static function accepted(array $answer): bool
    {
        return $answer['status'] >= 200 && $answer['status'] < 300;
    }

    /** @param array{status:int, body:string} $answer */
    private static function problem(array $answer, string $secret): string
    {
        if ($answer['status'] === 0) {
            return 'no answer';
        }
        $message = json_decode($answer['body'], true)['error']['message'] ?? '';
        // Meta can repeat a wrong token back in its message.
        $message = str_replace($secret, '***', is_string($message) ? $message : '');
        return trim('HTTP ' . $answer['status'] . ' ' . $message);
    }

    /**
     * @param array<string, mixed> $body
     * @return array{status:int, body:string} status 0 when there was no answer
     */
    private static function postJson(string $url, array $body): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
        ]);
        $answer = curl_exec($ch);
        $status = is_string($answer) ? (int)curl_getinfo($ch, CURLINFO_HTTP_CODE) : 0;
        curl_close($ch);
        return ['status' => $status, 'body' => is_string($answer) ? $answer : ''];
    }
}
