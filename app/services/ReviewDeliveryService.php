<?php
declare(strict_types=1);

require_once __DIR__ . '/Logger.php';
require_once __DIR__ . '/WalletService.php';
require_once __DIR__ . '/../helpers/settings_helper.php';

/**
 * Which ready text a customer sees, and when the business pays for it.
 * -------------------------------------------------------------------
 * The rule, in the owner's words: a credit is used when the customer
 * presses the Google button, and not before. Opening the page, tapping
 * the stars or refreshing ten times costs nothing.
 *
 *   hold()     keeps one text for this visit. Nobody else gets it for a
 *              while, and the same browser gets it again after a refresh.
 *   charge()   the Google button was pressed: takes the credit and marks
 *              the text as used, in one transaction, once per visit.
 *   release()  the customer changed to 1-3 stars: the text goes back.
 */
final class ReviewDeliveryService
{
    /** A text that was shown but not posted is free again after this. */
    public const HOLD_MINUTES = 30;

    public function __construct(private PDO $pdo)
    {
    }

    public function pricePerReview(): int
    {
        return max(1, (int)getSystemSetting($this->pdo, 'price_per_review', '1'));
    }

    /** Can this business pay for one more review? */
    public function canPay(int $clientId): bool
    {
        return (new WalletService($this->pdo))->getBalance($clientId) >= $this->pricePerReview();
    }

    /**
     * Keep one ready text for this visit. Null when none is left.
     *
     * @param int[] $ownVisits earlier visits of the same browser
     * @return array{id:int,review_text:string}|null
     */
    public function hold(int $visitId, int $clientId, array $ownVisits = []): ?array
    {
        $this->pdo->beginTransaction();
        try {
            // One request at a time per visit: a double tap gets one text.
            $lock = $this->pdo->prepare('SELECT used_pre_generated_review_id FROM review_sessions WHERE id = :id FOR UPDATE');
            $lock->execute([':id' => $visitId]);
            $already = (int)($lock->fetchColumn() ?: 0);
            if ($already > 0) {
                $same = $this->pdo->prepare('SELECT id, review_text, held_by_session_id FROM pre_generated_reviews WHERE id = :id');
                $same->execute([':id' => $already]);
                $text = $same->fetch();
                $this->pdo->commit();
                return $text ? ['id' => (int)$text['id'], 'review_text' => (string)$text['review_text']] : null;
            }

            $text = $this->pickOwn($clientId, $ownVisits) ?? $this->pickFree($clientId) ?? $this->pickOldestHeld($clientId);
            if ($text === null) {
                $this->pdo->commit();
                return null;
            }

            $this->pdo->prepare('
                UPDATE pre_generated_reviews
                SET held_by_session_id = :visit, held_until = NOW() + INTERVAL ' . self::HOLD_MINUTES . ' MINUTE
                WHERE id = :id
            ')->execute([':visit' => $visitId, ':id' => (int)$text['id']]);
            if ((int)$text['held_by_session_id'] > 0) {
                // The earlier visit was never posted, so it no longer counts
                // as the one that got this text.
                $this->pdo->prepare('
                    UPDATE review_sessions SET used_pre_generated_review_id = NULL
                    WHERE id = :old AND used_pre_generated_review_id = :id
                ')->execute([':old' => (int)$text['held_by_session_id'], ':id' => (int)$text['id']]);
            }
            $this->pdo->prepare('UPDATE review_sessions SET used_pre_generated_review_id = :id WHERE id = :visit')
                ->execute([':id' => (int)$text['id'], ':visit' => $visitId]);
            $this->pdo->commit();

            return ['id' => (int)$text['id'], 'review_text' => (string)$text['review_text']];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * The customer pressed the Google button. Returns true when this visit
     * is paid for, now or by an earlier press.
     *
     * The button always works for the customer: if the last credit went to
     * somebody else a moment ago, this one visit is free.
     */
    public function charge(int $visitId, int $clientId): bool
    {
        $price = $this->pricePerReview();
        $this->pdo->beginTransaction();
        try {
            $lock = $this->pdo->prepare('SELECT used_pre_generated_review_id FROM review_sessions WHERE id = :id AND client_id = :client FOR UPDATE');
            $lock->execute([':id' => $visitId, ':client' => $clientId]);
            $visit = $lock->fetch();
            if (!$visit) {
                $this->pdo->commit();
                return false;
            }

            $this->pdo->prepare("
                UPDATE pre_generated_reviews
                SET status = 'used', used_in_session_id = :visit, used_at = NOW(), held_until = NULL
                WHERE id = :id AND status = 'unused'
            ")->execute([':visit' => $visitId, ':id' => (int)$visit['used_pre_generated_review_id']]);

            if ($this->isCharged($visitId)) {
                $this->pdo->commit();
                return true;
            }

            $wallet = new WalletService($this->pdo);
            $balance = $wallet->debit(
                $clientId,
                $price,
                WalletService::SOURCE_REVIEW_DEDUCT,
                'Customer opened Google to post a review',
                $visitId
            );
            if ($balance === null && $wallet->getBalance($clientId) >= $price) {
                // The money was there, so this is a fault and not an empty
                // wallet. Undo everything; a second press can try again.
                throw new RuntimeException('Wallet debit failed despite sufficient balance.');
            }
            $this->pdo->commit();

            Logger::info(Logger::CH_WALLET, $balance === null ? 'Review posted with an empty wallet, not charged' : 'Review posted and charged', [
                'client_id' => $clientId,
                'session_id' => $visitId,
                'charged' => $balance === null ? 0 : $price,
                'balance_after' => $balance,
            ]);
            return $balance !== null;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Give the text back when the customer changes to 1-3 stars. */
    public function release(int $visitId): void
    {
        // A text that was posted stays used: "held" is gone by then.
        $freed = $this->pdo->prepare("
            UPDATE pre_generated_reviews p
            INNER JOIN review_sessions s ON s.id = :visit AND s.used_pre_generated_review_id = p.id
            SET p.held_until = NULL, p.held_by_session_id = NULL, s.used_pre_generated_review_id = NULL
            WHERE p.status = 'unused' AND p.held_by_session_id = s.id
        ");
        $freed->execute([':visit' => $visitId]);
    }

    /** Was a credit already taken for this visit? */
    public function isCharged(int $visitId): bool
    {
        $s = $this->pdo->prepare("
            SELECT 1 FROM wallet_transactions
            WHERE related_review_session_id = :visit AND txn_type = 'debit'
            LIMIT 1
        ");
        $s->execute([':visit' => $visitId]);
        return (bool)$s->fetchColumn();
    }

    /** @return array<string,mixed>|null the text this browser saw before a refresh */
    private function pickOwn(int $clientId, array $ownVisits): ?array
    {
        $ids = array_filter(array_map('intval', $ownVisits));
        return $ids === [] ? null : $this->lockOne($clientId, 'held_by_session_id IN (' . implode(',', $ids) . ')', 'id DESC');
    }

    /** @return array<string,mixed>|null */
    private function pickFree(int $clientId): ?array
    {
        return $this->lockOne($clientId, '(held_until IS NULL OR held_until < NOW())', 'id ASC');
    }

    /**
     * So many texts are kept for people who never posted that no more are
     * written (see AiReviewService::MAX_UNUSED). Take the oldest of them.
     *
     * @return array<string,mixed>|null
     */
    private function pickOldestHeld(int $clientId): ?array
    {
        $s = $this->pdo->prepare("SELECT COUNT(*) FROM pre_generated_reviews WHERE client_id = :client AND status = 'unused'");
        $s->execute([':client' => $clientId]);
        return (int)$s->fetchColumn() < AiReviewService::MAX_UNUSED ? null : $this->lockOne($clientId, '1 = 1', 'held_until ASC');
    }

    /**
     * One unused text with a row lock, so that two customers never get the
     * same one. SKIP LOCKED lets them pick different rows instead of
     * queueing; older servers without it wait for each other.
     *
     * @return array<string,mixed>|null
     */
    private function lockOne(int $clientId, string $condition, string $order): ?array
    {
        $sql = "
            SELECT id, review_text, held_by_session_id
            FROM pre_generated_reviews
            WHERE client_id = :client AND status = 'unused' AND {$condition}
            ORDER BY {$order}
            LIMIT 1
            FOR UPDATE SKIP LOCKED
        ";
        try {
            $s = $this->pdo->prepare($sql);
            $s->execute([':client' => $clientId]);
        } catch (PDOException $e) {
            // Only a syntax error means "no SKIP LOCKED here". A deadlock or
            // a timeout has already ended the transaction.
            if ((string)$e->getCode() !== '42000') {
                throw $e;
            }
            $s = $this->pdo->prepare(str_replace('FOR UPDATE SKIP LOCKED', 'FOR UPDATE', $sql));
            $s->execute([':client' => $clientId]);
        }
        return $s->fetch() ?: null;
    }
}
