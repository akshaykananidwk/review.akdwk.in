<?php
declare(strict_types=1);

/**
 * Two visits at the same time must not both ask the AI for texts.
 */

require_once TestRunner::path('app/services/AiReviewService.php');

$pdo = TestRunner::db();
if ($pdo === null) {
    TestRunner::skip('ready texts: one writer per business', 'set TEST_DB_* to run integration tests');
    return;
}

$pdo->exec('DROP TABLE IF EXISTS pre_generated_reviews');
$pdo->exec("
    CREATE TABLE pre_generated_reviews (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        client_id BIGINT UNSIGNED NOT NULL,
        review_text TEXT NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'unused',
        held_until DATETIME NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");
$pdo->exec("INSERT INTO pre_generated_reviews (client_id, review_text) VALUES (7, 'one'), (7, 'two')");

$other = new PDO(
    'mysql:host=' . getenv('TEST_DB_HOST') . ';dbname=' . getenv('TEST_DB_NAME'),
    (string)getenv('TEST_DB_USER'),
    (string)getenv('TEST_DB_PASSWORD'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$ai = new AiReviewService($pdo);

$other->query("SELECT GET_LOCK('krs_texts_7', 0)")->fetchColumn();
TestRunner::same('a second writer for the same business steps back', null, $ai->fillIfFree(7, 10, 1.0, 1));
TestRunner::same('another business is not held up', 0, $ai->fillIfFree(8, 0, 1.0, 1));
$other->query("SELECT RELEASE_LOCK('krs_texts_7')")->fetchColumn();
TestRunner::same('enough texts in store: nothing to do', 0, $ai->fillIfFree(7, 2, 1.0, 1));
TestRunner::same('the lock is free again afterwards', '1', (string)$other->query("SELECT GET_LOCK('krs_texts_7', 0)")->fetchColumn());
$other = null;
$pdo->exec('DROP TABLE pre_generated_reviews');
