<?php
declare(strict_types=1);

require_once __DIR__ . '/../services/PurchaseEventService.php';

/** Sends confirmed payments to Google Analytics and Meta. */
final class PurchaseEventsJob
{
    public function run(PDO $pdo, CronLogger $log): string
    {
        $result = (new PurchaseEventService($pdo))->sendDue();
        return $result['sent'] + $result['failed'] === 0
            ? 'nothing to send'
            : "sent {$result['sent']}, failed {$result['failed']}";
    }
}
