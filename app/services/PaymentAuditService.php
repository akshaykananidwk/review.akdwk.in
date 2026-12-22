<?php
declare(strict_types=1);

require_once __DIR__ . '/RazorpayService.php';

/**
 * Finds payments where the customer's money arrived but the credits did not.
 *
 * Two kinds:
 *  - our own records disagree: marked paid without a matching wallet entry,
 *    or adding the credits failed after payment (credit_error);
 *  - Razorpay holds the money for an order we still show as unpaid. Before
 *    credit_error existed a failure left no trace here, so older ones can
 *    only be found by asking Razorpay.
 *
 * Read-only for the wallet: nothing here adds credits or refunds money.
 */
final class PaymentAuditService
{
    /** An order this new may still be in the middle of being paid. */
    private const SETTLING_MINUTES = 15;

    private const UNPAID_ORDERS = "gateway = 'razorpay' AND gateway_order_id IS NOT NULL
        AND status IN ('created','failed','cancelled')";

    public function __construct(private PDO $pdo)
    {
    }

    /** @return array<int, array<string, mixed>> newest first */
    public function uncredited(): array
    {
        $rows = $this->pdo->query("
            SELECT pt.id, pt.client_id, pt.gateway_order_id, pt.gateway_payment_id, pt.amount_inr, pt.status,
                   pt.credits_credited + pt.bonus_credited AS credits_recorded,
                   pt.notes, pt.credit_error, pt.gateway_status, pt.created_at,
                   c.business_name, c.mobile, wt.id AS ledger_id, wt.amount AS ledger_amount,
                   (SELECT COALESCE(SUM(top.amount), 0) FROM wallet_transactions top
                    WHERE top.client_id = pt.client_id AND top.source = 'admin_topup'
                      AND top.created_at >= pt.created_at) AS added_by_admin
            FROM payment_transactions pt
            LEFT JOIN clients c ON c.id = pt.client_id
            LEFT JOIN wallet_transactions wt
                   ON wt.id = pt.wallet_txn_id AND wt.client_id = pt.client_id AND wt.txn_type = 'credit'
            WHERE (pt.status = 'paid'
                   AND (wt.id IS NULL OR wt.amount <> pt.credits_credited + pt.bonus_credited))
               OR (pt.status IN ('created','failed','cancelled')
                   AND (pt.gateway_status = 'captured'
                        OR (pt.credit_error IS NOT NULL AND COALESCE(pt.gateway_status, '') <> 'refunded')))
            ORDER BY pt.id DESC
        ")->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            // The pack as it was when the order was made.
            $plan = json_decode((string)$row['notes'], true)['plan'] ?? null;
            $row['plan_name'] = is_array($plan) ? (string)($plan['name'] ?? '') : '';
            $row['credits_due'] = is_array($plan)
                ? (int)($plan['credits'] ?? 0) + (int)($plan['bonus_credits'] ?? 0)
                : (int)$row['credits_recorded'];
            $row['reason'] = $this->reason($row);
            unset($row['notes']);
        }
        return $rows;
    }

    /** Unpaid orders Razorpay has never been asked about. */
    public function uncheckedCount(): int
    {
        return (int)$this->pdo->query(
            'SELECT COUNT(*) FROM payment_transactions WHERE ' . self::UNPAID_ORDERS . '
             AND gateway_checked_at IS NULL AND created_at < NOW() - INTERVAL ' . self::SETTLING_MINUTES . ' MINUTE'
        )->fetchColumn();
    }

    /**
     * Ask Razorpay about the next few unpaid orders, never-checked first.
     *
     * @return array{checked:int, found:int, error:?string}
     */
    public function checkWithRazorpay(int $limit = 25, int $maxSeconds = 20): array
    {
        $razorpay = new RazorpayService($this->pdo);
        if (!$razorpay->isConfigured()) {
            return ['checked' => 0, 'found' => 0, 'error' => 'Razorpay is not configured.'];
        }
        $orders = $this->pdo->query(
            'SELECT id, gateway_order_id FROM payment_transactions WHERE ' . self::UNPAID_ORDERS . '
             AND created_at < NOW() - INTERVAL ' . self::SETTLING_MINUTES . ' MINUTE
             ORDER BY gateway_checked_at IS NOT NULL, gateway_checked_at, id DESC
             LIMIT ' . max(1, $limit)
        )->fetchAll(PDO::FETCH_KEY_PAIR);

        $save = $this->pdo->prepare('
            UPDATE payment_transactions
            SET gateway_status = :status, gateway_checked_at = NOW(),
                gateway_payment_id = COALESCE(:payment, gateway_payment_id)
            WHERE id = :id AND ' . self::UNPAID_ORDERS);
        $stopAt = time() + $maxSeconds;
        $checked = $found = 0;
        foreach ($orders as $id => $orderId) {
            $answer = $razorpay->fetchOrderPayments((string)$orderId);
            if ($answer['ok']) {
                $payment = $this->settledPayment($answer['payments']);
                $status = $payment !== null ? (string)$payment['status'] : 'unpaid';
            } elseif ($answer['status'] === 400 || $answer['status'] === 404) {
                // Not an order of this account: test mode, or old keys.
                $payment = null;
                $status = 'not_found';
            } else {
                return ['checked' => $checked, 'found' => $found, 'error' => 'Razorpay did not answer: ' . $answer['error']];
            }
            $save->execute([':status' => $status, ':payment' => $payment['id'] ?? null, ':id' => $id]);
            $checked++;
            $found += $status === 'captured' ? 1 : 0;
            if (time() >= $stopAt) {
                break;
            }
        }
        return ['checked' => $checked, 'found' => $found, 'error' => null];
    }

    /**
     * The payment that took the money, if any. An order can hold several
     * attempts, and a refunded one no longer owes the customer credits.
     *
     * @param array<int, mixed> $payments
     * @return array<string, mixed>|null
     */
    private function settledPayment(array $payments): ?array
    {
        foreach (['captured', 'refunded', 'authorized'] as $status) {
            foreach ($payments as $payment) {
                if (is_array($payment) && ($payment['status'] ?? '') === $status) {
                    return $payment;
                }
            }
        }
        return null;
    }

    /** @param array<string, mixed> $row */
    private function reason(array $row): string
    {
        if ($row['status'] === 'paid') {
            return $row['ledger_id'] === null
                ? 'Marked paid, but there is no wallet entry for it'
                : 'The wallet entry (' . (int)$row['ledger_amount'] . ') does not match the credits recorded';
        }
        return $row['credit_error'] !== null
            ? (string)$row['credit_error']
            : 'Razorpay received the money, but the credits were never added';
    }
}
