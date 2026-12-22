<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/admin_session_helper.php';
require_once __DIR__ . '/../helpers/audit_helper.php';
require_once __DIR__ . '/../helpers/csrf_helper.php';
require_once __DIR__ . '/../services/PaymentAuditService.php';
require_once __DIR__ . '/../services/AttributionService.php';
require_once __DIR__ . '/../services/PurchaseEventService.php';

/** Every online payment, and the ones whose credits never arrived. */
final class AdminPaymentsController
{
    private const PER_PAGE = 100;

    public function index(): void
    {
        requireAdminLogin();
        $pdo = getPDO();
        $audit = new PaymentAuditService($pdo);

        $flash = '';
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            csrfRequireValidToken();
            if (($_POST['action'] ?? '') === 'check_razorpay') {
                $result = $audit->checkWithRazorpay();
                $error = (string)$result['error'];
                if ($result['checked'] > 0) {
                    $flash = "Asked Razorpay about {$result['checked']} order(s). Paid but not credited: {$result['found']}.";
                    logAdminActivity($pdo, (int)$_SESSION['admin_id'], 'CHECK_PAYMENTS', 'payment_transactions', null, $flash);
                } elseif ($error === '') {
                    $flash = 'There are no unpaid orders to check.';
                }
            }
        }

        $uncredited = $audit->uncredited();
        $uncreditedIds = array_flip(array_map('intval', array_column($uncredited, 'id')));
        $uncheckedCount = $audit->uncheckedCount();

        $page = max(1, (int)($_GET['page'] ?? 1));
        $total = (int)$pdo->query('SELECT COUNT(*) FROM payment_transactions')->fetchColumn();
        $pages = max(1, (int)ceil($total / self::PER_PAGE));
        $page = min($page, $pages);
        $payments = $pdo->query('
            SELECT pt.*, c.business_name, pp.name AS plan_name
            FROM payment_transactions pt
            LEFT JOIN clients c ON c.id = pt.client_id
            LEFT JOIN payment_plans pp ON pp.id = pt.plan_id
            ORDER BY pt.id DESC
            LIMIT ' . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE)
        )->fetchAll(PDO::FETCH_ASSOC);

        $purchaseEvents = (new PurchaseEventService($pdo))->forOrders(
            array_values(array_filter(array_map('strval', array_column($payments, 'gateway_order_id'))))
        );

        require __DIR__ . '/../views/admin/payments.php';
    }
}
