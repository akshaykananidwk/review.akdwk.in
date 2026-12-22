<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/admin_session_helper.php';
require_once __DIR__ . '/../helpers/audit_helper.php';
require_once __DIR__ . '/../helpers/settings_helper.php';
require_once __DIR__ . '/../helpers/subscription_helper.php';
require_once __DIR__ . '/../services/WhatsAppService.php';

/** Business names and mobiles, for telling clients about a change. */
final class ActiveClientsController
{
    public function index(): void
    {
        requireAdminLogin();
        $pdo = getPDO();

        // Accounts an admin has switched off are never listed.
        $clients = $pdo->query('
            SELECT id, business_name, owner_name, mobile, wallet_balance, subscription_valid_until
            FROM clients WHERE is_active = 1 ORDER BY business_name, id
        ')->fetchAll(PDO::FETCH_ASSOC);
        $whatsApp = new WhatsAppService($pdo);
        foreach ($clients as &$client) {
            $client['plan'] = validityStatusBadge($client['subscription_valid_until']);
            $client['whatsapp'] = $whatsApp->normalizeMobile((string)$client['mobile']);
        }
        unset($client);

        $withPlan = array_values(array_filter($clients, static fn(array $c): bool => $c['plan']['class'] === 'active'));
        $total = count($clients);
        $onlyWithPlan = ($_GET['plan'] ?? '') === 'valid';
        if ($onlyWithPlan) {
            $clients = $withPlan;
        }

        if (($_GET['download'] ?? '') === 'csv') {
            logAdminActivity($pdo, (int)$_SESSION['admin_id'], 'EXPORT_ACTIVE_CLIENTS', 'clients', null, count($clients) . ' clients');
            $this->sendCsv($clients);
            return;
        }

        $pricePerReview = max(1, (int)getSystemSetting($pdo, 'price_per_review', '1'));
        $systemName = getSystemSetting($pdo, 'system_name', APP_NAME);
        require __DIR__ . '/../views/admin/active_clients.php';
    }

    /** @param list<array<string, mixed>> $clients */
    private function sendCsv(array $clients): void
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="active-clients-' . date('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'w');
        // Without this mark Excel shows Gujarati names as broken letters.
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Business name', 'Mobile', 'Plan', 'Valid until', 'Credits'], ',', '"', '');
        // A name starting like a formula must not run as one in Excel.
        $safe = static fn(mixed $v): string => preg_match('/^[=+\-@\t\r]/', (string)$v) === 1 ? "'" . $v : (string)$v;
        foreach ($clients as $client) {
            fputcsv($out, array_map($safe, [
                $client['business_name'],
                $client['mobile'],
                $client['plan']['label'],
                $client['subscription_valid_until'] ?? '',
                $client['wallet_balance'],
            ]), ',', '"', '');
        }
        fclose($out);
    }
}
