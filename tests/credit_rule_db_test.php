<?php
declare(strict_types=1);

/**
 * A credit is used when the customer presses the Google button, and only
 * then. Against a real database, because the rule is all about rows.
 */

require_once TestRunner::path('app/services/AiReviewService.php');
require_once TestRunner::path('app/services/ReviewDeliveryService.php');

$pdo = TestRunner::db();
if ($pdo === null) {
    TestRunner::skip('credit rule: refresh is free, the button costs one', 'set TEST_DB_* to run integration tests');
    return;
}

foreach (['pre_generated_reviews', 'review_sessions', 'wallet_transactions', 'clients', 'system_settings'] as $table) {
    $pdo->exec("DROP TABLE IF EXISTS {$table}");
}
$pdo->exec('CREATE TABLE clients (id BIGINT UNSIGNED PRIMARY KEY, wallet_balance INT NOT NULL, updated_at DATETIME NULL) ENGINE=InnoDB');
$pdo->exec('CREATE TABLE system_settings (id INT AUTO_INCREMENT PRIMARY KEY, setting_key VARCHAR(100) UNIQUE, setting_value TEXT) ENGINE=InnoDB');
$pdo->exec("CREATE TABLE wallet_transactions (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, client_id BIGINT UNSIGNED NOT NULL, txn_type ENUM('credit','debit') NOT NULL, amount INT NOT NULL, balance_after INT NOT NULL, source VARCHAR(40) NOT NULL, description VARCHAR(255) NULL, related_admin_id BIGINT UNSIGNED NULL, related_review_session_id BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
$pdo->exec('CREATE TABLE review_sessions (id BIGINT UNSIGNED PRIMARY KEY, client_id BIGINT UNSIGNED NOT NULL, used_pre_generated_review_id BIGINT UNSIGNED NULL) ENGINE=InnoDB');
$pdo->exec("CREATE TABLE pre_generated_reviews (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, client_id BIGINT UNSIGNED NOT NULL, review_text TEXT NOT NULL, status ENUM('unused','used') NOT NULL DEFAULT 'unused', used_in_session_id BIGINT UNSIGNED NULL, used_at DATETIME NULL) ENGINE=InnoDB");
// The real migration, twice: it has to survive being run again.
$migration = preg_replace('/^--.*$/m', '', TestRunner::source('database/migrations/2026_12_24_credit_on_google_button.sql'));
foreach ([1, 2] as $round) {
    foreach (array_filter(array_map('trim', explode(';', $migration))) as $statement) {
        $pdo->query($statement)->closeCursor();
    }
}
TestRunner::same('the migration adds both columns and can be repeated', 2, (int)$pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pre_generated_reviews' AND COLUMN_NAME IN ('held_until', 'held_by_session_id')")->fetchColumn());

$pdo->exec('INSERT INTO clients VALUES (1, 5, NULL), (2, 5, NULL)');
for ($i = 1; $i <= 40; $i++) {
    $pdo->exec("INSERT INTO review_sessions (id, client_id) VALUES ({$i}, " . ($i === 40 ? 2 : 1) . ')');
}
$pdo->exec("INSERT INTO pre_generated_reviews (client_id, review_text) VALUES (1, 'text A'), (1, 'text B'), (1, 'text C')");
$balance = static fn(): int => (int)$pdo->query('SELECT wallet_balance FROM clients WHERE id = 1')->fetchColumn();
$delivery = new ReviewDeliveryService($pdo);

// Ten refreshes by one browser
$seen = [];
for ($visit = 1; $visit <= 10; $visit++) {
    $seen[] = $delivery->hold($visit, 1, range(1, $visit))['review_text'] ?? '';
}
TestRunner::same('ten refreshes show the same text', ['text A'], array_values(array_unique($seen)));
TestRunner::same('and cost nothing', 5, $balance());
TestRunner::same('only the last visit counts as the one with this text', 1, (int)$pdo->query('SELECT COUNT(*) FROM review_sessions WHERE used_pre_generated_review_id IS NOT NULL')->fetchColumn());

// Somebody else at the same time
TestRunner::same('another customer gets another text', 'text B', $delivery->hold(11, 1, [11])['review_text'] ?? '');
TestRunner::same('the same visit asking again gets its own text', 'text B', $delivery->hold(11, 1, [11])['review_text'] ?? '');

// The button
TestRunner::same('pressing the button is charged', true, $delivery->charge(10, 1));
TestRunner::same('one credit', 4, $balance());
TestRunner::same('pressing it again stays free', [true, 4], [$delivery->charge(10, 1), $balance()]);
TestRunner::same('that text is used up', 'used', $pdo->query("SELECT status FROM pre_generated_reviews WHERE review_text = 'text A'")->fetchColumn());
TestRunner::same('after posting, a refresh brings a new text', 'text C', $delivery->hold(12, 1, [...range(1, 10), 12])['review_text'] ?? '');

// Nothing left, and a customer who writes their own words
TestRunner::same('no text left', null, $delivery->hold(13, 1, [13]));
TestRunner::same('own words cost one credit as well', [true, 3], [$delivery->charge(13, 1), $balance()]);

// Changing to a low rating
$delivery->release(11);
TestRunner::same('after a change to 1-3 stars the text is free again', 'text B', $delivery->hold(14, 1, [14])['review_text'] ?? '');
TestRunner::same('and nothing was charged', 3, $balance());
$delivery->release(10);
TestRunner::same('a posted text cannot be given back', 'used', $pdo->query("SELECT status FROM pre_generated_reviews WHERE review_text = 'text A'")->fetchColumn());

// Shown, never posted
$pdo->exec("UPDATE pre_generated_reviews SET held_until = NOW() - INTERVAL 1 MINUTE WHERE review_text = 'text B'");
TestRunner::same('after half an hour the next customer gets it', 'text B', $delivery->hold(15, 1, [15])['review_text'] ?? '');

// Another business
TestRunner::same('a visit of another business is not charged here', [false, 3], [$delivery->charge(40, 1), $balance()]);

// The last credit
$pdo->exec('UPDATE clients SET wallet_balance = 1 WHERE id = 1');
TestRunner::same('the last credit is used', [true, 0], [$delivery->charge(15, 1), $balance()]);
TestRunner::same('an empty wallet does not stop a customer who is already there', [false, 0], [$delivery->charge(14, 1), $balance()]);
TestRunner::ok('but the next one gets no text', !$delivery->canPay(1));

// A crowd that only looks
$pdo->exec('DELETE FROM pre_generated_reviews');
for ($i = 1; $i <= AiReviewService::MAX_UNUSED; $i++) {
    $pdo->exec("INSERT INTO pre_generated_reviews (client_id, review_text, held_until, held_by_session_id) VALUES (1, 'kept {$i}', NOW() + INTERVAL {$i} MINUTE, 39)");
}
$ai = new AiReviewService($pdo);
TestRunner::same('no more AI calls once enough texts are waiting', 0, $ai->fillIfFree(1, 10, 1.0, 1));
TestRunner::same('the one that waited longest is shown', 'kept 1', $delivery->hold(20, 1, [20])['review_text'] ?? '');

foreach (['pre_generated_reviews', 'review_sessions', 'wallet_transactions', 'clients', 'system_settings'] as $table) {
    $pdo->exec("DROP TABLE IF EXISTS {$table}");
}
