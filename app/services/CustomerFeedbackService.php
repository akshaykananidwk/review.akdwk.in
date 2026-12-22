<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/settings_helper.php';
require_once __DIR__ . '/../helpers/notification_queue_helper.php';
require_once __DIR__ . '/../helpers/rate_limit_helper.php';
require_once __DIR__ . '/../helpers/whatsapp_notify_helper.php';
require_once __DIR__ . '/Logger.php';

/**
 * Private messages from customers to the business: storing them, telling
 * the owner, and reading them back in the client panel. Open to every
 * rating, and never a replacement for a public review.
 *
 * Until this class existed the text was written to internal_feedback and
 * never read again — no panel showed it and nobody was told.
 */
final class CustomerFeedbackService
{
    /** Alerts per business per hour; anything beyond stays in the inbox. */
    public const MAX_ALERTS_PER_HOUR = 20;

    private const ALERT_TEXT_LIMIT = 600;

    public function __construct(private PDO $pdo)
    {
    }

    /**
     * Store one feedback message.
     *
     * @return int the new row id, or 0 when this visit already left one
     *             (internal_feedback is unique per review session)
     */
    public function store(
        int $sessionId,
        int $clientId,
        int $rating,
        string $name,
        string $mobile,
        string $text
    ): int {
        // Trimmed to the column widths: under strict SQL mode an over-long
        // name would otherwise lose the whole complaint.
        $name = mb_substr($name, 0, 120);
        $mobile = mb_substr($mobile, 0, 20);

        try {
            $this->pdo->prepare("
                INSERT INTO internal_feedback
                    (review_session_id, client_id, rating, customer_name, customer_mobile, feedback_text, status, created_at)
                VALUES (:s, :c, :r, :n, :m, :f, 'new', NOW())
            ")->execute([
                ':s' => $sessionId,
                ':c' => $clientId,
                ':r' => $rating,
                ':n' => $name !== '' ? $name : null,
                ':m' => $mobile !== '' ? $mobile : null,
                ':f' => mb_substr($text, 0, 2000),
            ]);
        } catch (PDOException $e) {
            // 1062 = duplicate key: a double tap or a retry after a
            // dropped connection.
            if ((int)($e->errorInfo[1] ?? 0) === 1062) {
                return 0;
            }
            throw $e;
        }
        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Queue the WhatsApp alert for one stored message. The queue worker
     * runs every minute and retries, so a slow gateway never keeps the
     * customer waiting. Never throws: the complaint is already saved.
     *
     * @return int number of messages queued
     */
    public function queueOwnerAlert(int $feedbackId): int
    {
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM internal_feedback WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $feedbackId]);
            $feedback = $stmt->fetch();
            if (!$feedback) {
                return 0;
            }

            $clientId = (int)$feedback['client_id'];
            $client = whatsapp_fetch_client_row_for_notify($this->pdo, $clientId);
            if ($client === null) {
                return 0;
            }

            // The form is public, so someone could submit it in a loop to
            // flood the owner's phone.
            $gate = rateLimitHit('feedback_alert:client', (string)$clientId, self::MAX_ALERTS_PER_HOUR, 3600);
            if (!$gate['allowed']) {
                Logger::warning(Logger::CH_APP, 'Feedback alert skipped: hourly limit reached', [
                    'client_id' => $clientId,
                    'feedback_id' => $feedbackId,
                ]);
                return 0;
            }

            $numbers = whatsapp_collect_notify_numbers(
                $this->pdo,
                (string)($client['mobile'] ?? ''),
                (string)($client['extra_whatsapp_numbers'] ?? '')
            );
            $message = $this->alertMessage($feedback, (string)$client['business_name']);
            $queued = 0;
            foreach ($numbers as $number) {
                $id = queueWhatsAppMessage(
                    $this->pdo,
                    $clientId,
                    $number,
                    $message,
                    'customer_feedback',
                    'feedback_' . $feedbackId . '_' . $number
                );
                $queued += $id > 0 ? 1 : 0;
            }
            return $queued;
        } catch (Throwable $e) {
            Logger::error(Logger::CH_APP, 'Could not queue the feedback alert', [
                'feedback_id' => $feedbackId,
            ], $e);
            return 0;
        }
    }

    /** @param array<string,mixed> $feedback */
    private function alertMessage(array $feedback, string $businessName): string
    {
        $systemName = getSystemSetting($this->pdo, 'system_name', 'Krishna Review System');
        $text = trim((string)$feedback['feedback_text']);
        if (mb_strlen($text) > self::ALERT_TEXT_LIMIT) {
            $text = mb_substr($text, 0, self::ALERT_TEXT_LIMIT) . '…';
        }
        $name = trim((string)($feedback['customer_name'] ?? ''));
        $mobile = trim((string)($feedback['customer_mobile'] ?? ''));

        return 'Namaste ' . trim($businessName) . "! 🔔\n"
            . 'A customer sent you a private message (rated ' . (int)$feedback['rating'] . "★):\n\n"
            . '"' . $text . "\"\n\n"
            . 'Name: ' . ($name !== '' ? $name : 'not given') . "\n"
            . 'Mobile: ' . ($mobile !== '' ? $mobile : 'not given') . "\n\n"
            . "See all feedback:\n" . APP_URL . "/client_feedback.php\n\n"
            . '— ' . $systemName;
    }

    /** @return list<array<string,mixed>> newest first */
    public function listForClient(int $clientId, int $limit, int $offset): array
    {
        $stmt = $this->pdo->prepare('
            SELECT id, rating, customer_name, customer_mobile, feedback_text, status, created_at
            FROM internal_feedback
            WHERE client_id = :c
            ORDER BY id DESC
            LIMIT :l OFFSET :o
        ');
        $stmt->bindValue(':c', $clientId, PDO::PARAM_INT);
        $stmt->bindValue(':l', max(1, $limit), PDO::PARAM_INT);
        $stmt->bindValue(':o', max(0, $offset), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function countForClient(int $clientId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM internal_feedback WHERE client_id = :c');
        $stmt->execute([':c' => $clientId]);
        return (int)$stmt->fetchColumn();
    }

    /** Messages the owner has not opened yet. Never throws: it feeds the menu. */
    public function countNew(int $clientId): int
    {
        try {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM internal_feedback WHERE client_id = :c AND status = 'new'");
            $stmt->execute([':c' => $clientId]);
            return (int)$stmt->fetchColumn();
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * Mark messages as seen. Scoped to the client, so an id belonging to
     * another business is ignored.
     *
     * @param list<int> $ids
     */
    public function markSeen(int $clientId, array $ids): void
    {
        $ids = array_values(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0));
        if ($ids === []) {
            return;
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $this->pdo->prepare("
            UPDATE internal_feedback SET status = 'seen'
            WHERE client_id = ? AND status = 'new' AND id IN ({$marks})
        ")->execute([$clientId, ...$ids]);
    }
}
