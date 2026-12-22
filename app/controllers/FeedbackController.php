<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/session_helper.php';
require_once __DIR__ . '/../services/CustomerFeedbackService.php';

final class FeedbackController
{
    private const PER_PAGE = 20;

    /** Client panel: the private feedback customers left for this business. */
    public function clientInbox(): void
    {
        requireClientPanelAccess();
        $pdo = getPDO();
        $clientId = (int)$_SESSION['client_id'];

        $stmt = $pdo->prepare('SELECT id, business_name, email, wallet_balance FROM clients WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $clientId]);
        $client = $stmt->fetch();
        if (!$client) {
            header('Location: ' . APP_URL . '/logout.php');
            exit;
        }

        $feedback = new CustomerFeedbackService($pdo);
        $total = $feedback->countForClient($clientId);
        $totalPages = max(1, (int)ceil($total / self::PER_PAGE));
        $page = min(max(1, (int)($_GET['page'] ?? 1)), $totalPages);
        $rows = $feedback->listForClient($clientId, self::PER_PAGE, ($page - 1) * self::PER_PAGE);

        // Opening the page is what clears the "new" count. An admin who is
        // logged in as the client must not clear it for them; admin_id is
        // only present in that case, a normal client login removes it.
        if (empty($_SESSION['admin_id'])) {
            $feedback->markSeen($clientId, array_map(
                static fn(array $row): int => (int)$row['id'],
                array_filter($rows, static fn(array $row): bool => $row['status'] === 'new')
            ));
        }

        require __DIR__ . '/../views/client/feedback.php';
    }
}
