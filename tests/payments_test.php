<?php
declare(strict_types=1);

/**
 * Money that arrives must become credits: packs the wallet cannot hold are
 * refused before payment, and any payment that still fails to credit is
 * recorded and listed for the admin.
 */

$payments = TestRunner::source('app/controllers/PaymentController.php');
$create = TestRunner::between($payments, 'public function createOrderAjax', 'public function verifyAndCredit');
TestRunner::ok(
    'the wallet limit is checked before the Razorpay order exists',
    ($limit = strpos($create, '->canHold(')) !== false && $limit < (int)strpos($create, '->createOrder(')
);
$credit = TestRunner::between($payments, 'private function creditPaymentIfPaid', 'private function creditFailed');
TestRunner::same('every way of failing to credit is recorded', 3, substr_count($credit, 'return $this->creditFailed('));
TestRunner::ok('the customer never sees a raw system error', !str_contains($credit, '$e->getMessage()'));
TestRunner::ok(
    'an admin cannot save a pack no wallet can hold',
    str_contains(TestRunner::source('app/controllers/SuperAdminController.php'), '$credits + $bonusCredits > WalletService::MAX_BALANCE')
);
$page = TestRunner::source('app/controllers/AdminPaymentsController.php');
TestRunner::ok(
    'the payments page is for admins, and its check is protected',
    str_contains($page, 'requireAdminLogin()') && str_contains($page, 'csrfRequireValidToken()')
);
TestRunner::ok(
    'the audit only reads wallets and never moves money',
    !preg_match('/->(credit|debit|createOrder)\(|(UPDATE|INSERT INTO|DELETE FROM)\s+(clients|wallet_transactions)/', TestRunner::source('app/services/PaymentAuditService.php'))
);

$pdo = TestRunner::db();
if ($pdo === null) {
    TestRunner::skip('wallet limit, and the list of payments without credits', 'set TEST_DB_* to run integration tests');
    return;
}

$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach (['payment_transactions', 'wallet_transactions', 'clients', 'system_settings'] as $table) {
    $pdo->exec("DROP TABLE IF EXISTS {$table}");
}
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
$pdo->exec("CREATE TABLE system_settings (id INT AUTO_INCREMENT PRIMARY KEY, setting_key VARCHAR(100) UNIQUE, setting_value TEXT) CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE clients (id BIGINT UNSIGNED PRIMARY KEY, business_name VARCHAR(180), mobile VARCHAR(20), wallet_balance INT NOT NULL DEFAULT 0, updated_at DATETIME NULL) CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE wallet_transactions (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, client_id BIGINT UNSIGNED NOT NULL, txn_type ENUM('credit','debit') NOT NULL, amount INT NOT NULL, balance_after INT NOT NULL, source VARCHAR(60) NOT NULL, description VARCHAR(255) NULL, related_admin_id BIGINT UNSIGNED NULL, related_review_session_id BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE payment_transactions (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, client_id BIGINT UNSIGNED NOT NULL, plan_id BIGINT UNSIGNED NULL, gateway VARCHAR(40) NOT NULL DEFAULT 'razorpay', gateway_order_id VARCHAR(120) UNIQUE, gateway_payment_id VARCHAR(120) NULL, amount_inr INT UNSIGNED NOT NULL, credits_credited INT UNSIGNED NOT NULL DEFAULT 0, bonus_credited INT UNSIGNED NOT NULL DEFAULT 0, status ENUM('created','paid','failed','refunded','cancelled') NOT NULL DEFAULT 'created', notes LONGTEXT NULL, wallet_txn_id BIGINT UNSIGNED NULL, paid_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL) CHARSET=utf8mb4");
$pdo->exec("INSERT INTO clients (id, business_name, wallet_balance) VALUES (1, 'Shree Cafe', 100), (2, 'Nearly Full', 1500000000)");

require_once TestRunner::path('app/services/GitHubUpdateService.php');
$split = new ReflectionMethod('GitHubUpdateService', 'splitSqlStatements');
$split->setAccessible(true);
$updater = (new ReflectionClass('GitHubUpdateService'))->newInstanceWithoutConstructor();
foreach ([1, 2] as $run) {
    foreach ($split->invoke($updater, TestRunner::source('database/migrations/2026_12_24_ad_source_and_payment_checks.sql')) as $statement) {
        $pdo->exec($statement);
    }
}
$columns = $pdo->query('SHOW COLUMNS FROM payment_transactions')->fetchAll(PDO::FETCH_COLUMN);
TestRunner::same('the migration can run twice and adds every column', [], array_diff(['utm_source', 'utm_medium', 'utm_campaign', 'gclid', 'fbclid', 'gateway_status', 'gateway_checked_at', 'credit_error'], $columns));

// ---------------------------------------------------------------------
// The wallet limit
// ---------------------------------------------------------------------
require_once TestRunner::path('app/services/WalletService.php');
$wallet = new WalletService($pdo);
$max = WalletService::MAX_BALANCE;
TestRunner::ok('a normal pack fits', $wallet->canHold(1, 1998));
TestRunner::ok('exactly full fits', $wallet->canHold(1, $max - 100));
TestRunner::ok('one more does not', !$wallet->canHold(1, $max - 99));
TestRunner::ok('the Unlimited pack does not fit beside an earlier one', !$wallet->canHold(2, 1999999998));
TestRunner::same('credit() refuses it too and changes nothing', [null, 1500000000, 0], [
    $wallet->credit(2, 1999999998, WalletService::SOURCE_PAYMENT_GATEWAY),
    $wallet->getBalance(2),
    (int)$pdo->query('SELECT COUNT(*) FROM wallet_transactions')->fetchColumn(),
]);

// ---------------------------------------------------------------------
// The list
// ---------------------------------------------------------------------
$plan = json_encode(['plan' => ['name' => 'Unlimited', 'credits' => 999999999, 'bonus_credits' => 999999999]]);
$pdo->exec("INSERT INTO wallet_transactions (id, client_id, txn_type, amount, balance_after, source) VALUES
    (1, 1, 'credit', 500, 500, 'payment_gateway'), (2, 1, 'credit', 90, 590, 'payment_gateway'), (3, 2, 'credit', 70, 70, 'admin_topup')");
$add = $pdo->prepare("INSERT INTO payment_transactions
    (id, client_id, gateway_order_id, amount_inr, credits_credited, status, wallet_txn_id, credit_error, gateway_status, notes, created_at)
    VALUES (?, ?, CONCAT('order_', ?), ?, ?, ?, ?, ?, ?, ?, NOW() - INTERVAL 1 DAY)");
$add->execute([1, 1, 1, 499, 500, 'paid', 1, null, null, null]);                 // fine
$add->execute([2, 1, 2, 499, 500, 'paid', null, null, null, null]);              // no wallet entry
$add->execute([3, 1, 3, 499, 500, 'paid', 2, null, null, null]);                 // wrong amount
$add->execute([4, 1, 4, 499, 0, 'created', null, null, null, null]);             // customer never paid
$add->execute([5, 2, 5, 99999, 0, 'created', null, 'The wallet cannot hold 1999999998 more credits', null, $plan]);
$add->execute([6, 2, 6, 99999, 0, 'failed', null, null, 'captured', $plan]);     // Razorpay has the money
$add->execute([7, 1, 7, 499, 0, 'refunded', null, 'x', 'captured', null]);       // settled by refund
$add->execute([8, 1, 8, 499, 500, 'paid', 1, 'credited on the second try', null, null]); // fine in the end
$add->execute([9, 1, 9, 499, 0, 'created', null, 'x', 'refunded', null]);        // refunded in Razorpay

require_once TestRunner::path('app/services/PaymentAuditService.php');
$audit = new PaymentAuditService($pdo);
$list = $audit->uncredited();
TestRunner::same('exactly the payments without their credits are listed', [6, 5, 3, 2], array_map('intval', array_column($list, 'id')));
TestRunner::same('with the credits still due', 1999999998, $list[0]['credits_due']);
TestRunner::same('and what an admin has already added by hand', 70, (int)$list[0]['added_by_admin']);
TestRunner::same('orders Razorpay was never asked about are counted', 4, $audit->uncheckedCount());
$result = $audit->checkWithRazorpay();
TestRunner::ok('without Razorpay keys the check says so', $result['checked'] === 0 && $result['error'] !== null);
