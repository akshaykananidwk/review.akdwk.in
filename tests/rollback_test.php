<?php
declare(strict_types=1);

/**
 * Rollback must survive being cut off at any moment.
 *
 * On 2026-12-23 a rollback was killed by the web server's time limit in
 * the middle of the largest table. The live tables had been dropped and
 * were being refilled row by row, so the site was left with half of it.
 */

require_once TestRunner::path('app/services/DatabaseRestorer.php');

$svc = TestRunner::source('app/services/GitHubUpdateService.php');
$view = TestRunner::source('app/views/admin/system_update.php');

TestRunner::ok(
    'the restore never drops a live table',
    !str_contains($svc, 'private function restoreDatabase')
        && preg_match('/DROP TABLE IF EXISTS `\{?\$/', $svc . TestRunner::source('app/services/DatabaseRestorer.php')) === 0,
    'only _rbnew_*, _rbold_* and the state table may be dropped'
);
TestRunner::ok(
    'a backup skips the tables of an unfinished rollback',
    str_contains($svc, 'DatabaseRestorer::isWorkTable($table)')
);
$step = TestRunner::between($svc, 'private function rollbackStep(', 'private function setRollbackProgress');
TestRunner::ok(
    'the code is restored after the database',
    $step !== '' && strpos($step, '$this->restorer->swap()') < strpos($step, '$this->restoreFiles('),
    'afterwards the older code answers, and it cannot continue the rollback'
);
TestRunner::ok(
    'the page repeats the step and offers to continue',
    str_contains($view, "action: 'rollback_step'") && str_contains($view, 'btnContinueRollback')
);

$db = TestRunner::db();
$names = [
    'rollback: cut off at any moment, every row comes back exactly once',
    'rollback: the live tables are untouched until the exchange',
    'rollback: foreign keys are the same afterwards',
    'rollback: a table newer than the backup keeps its rows and key',
    'rollback: abort leaves the live data alone',
    'rollback: an incomplete or changed dump is refused',
    'rollback: no work table is left behind',
];
if ($db === null) {
    foreach ($names as $name) {
        TestRunner::skip($name, 'set TEST_DB_* to run integration tests');
    }
    return;
}

$dropAll = static function () use ($db): void {
    $db->exec('SET FOREIGN_KEY_CHECKS=0');
    $db->exec('DROP TABLE IF EXISTS rbt_child, rbt_newer, rbt_parent');
    $db->exec('SET FOREIGN_KEY_CHECKS=1');
    (new DatabaseRestorer($db))->clear();
};
$sum = static fn(string $table): array => $db->query("SELECT COUNT(*) n, COALESCE(SUM(CRC32(CONCAT_WS('|', id, note))), 0) c FROM {$table}")->fetch();
// Without the counter: a rolled back insert moves it on, which is harmless.
$create = static fn(string $table): string => (string)preg_replace(
    '/ AUTO_INCREMENT=\d+/', '', (string)$db->query("SHOW CREATE TABLE {$table}")->fetch(PDO::FETCH_NUM)[1]);

$dropAll();
$db->exec("CREATE TABLE rbt_parent (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, note TEXT NULL) ENGINE=InnoDB");
$db->exec("CREATE TABLE rbt_child (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, parent_id INT UNSIGNED NULL,
    note TEXT NULL COMMENT 'it''s; (odd', CONSTRAINT rbt_fk_child FOREIGN KEY (parent_id) REFERENCES rbt_parent (id) ON DELETE SET NULL) ENGINE=InnoDB");
$insert = $db->prepare('INSERT INTO rbt_parent (note) VALUES (?)');
foreach (["line\r\nbreak", "quote ' and \\ back\\", 'ends with );', "INSERT INTO `x` VALUES (1);\n", 'ગુજરાતી ✔', null, ''] as $note) {
    $insert->execute([$note]);
}
$db->exec("INSERT INTO rbt_child (parent_id, note) SELECT 1 + (seq.n % 7), CONCAT('row ', seq.n) FROM (
    SELECT a.d + 10*b.d + 100*c.d + 1000*e.d n FROM
    (SELECT 0 d UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) a,
    (SELECT 0 d UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) b,
    (SELECT 0 d UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) c,
    (SELECT 0 d UNION ALL SELECT 1 UNION ALL SELECT 2) e) seq");

// A dump of these two tables, in the format dumpDatabase() writes.
$dump = tempnam(sys_get_temp_dir(), 'rbt');
$lines = "-- test\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n";
foreach (['rbt_child', 'rbt_parent'] as $table) {
    $lines .= "DROP TABLE IF EXISTS `{$table}`;\n" . $create($table) . ";\n\n";
    foreach ($db->query("SELECT * FROM {$table}")->fetchAll(PDO::FETCH_NUM) as $row) {
        $lines .= "INSERT INTO `{$table}` VALUES (" . implode(',', array_map(
            static fn($v): string => $v === null ? 'NULL' : str_replace(["\r", "\n"], ['\\r', '\\n'], $db->quote((string)$v)),
            $row
        )) . ");\n";
    }
    $lines .= "\n";
}
file_put_contents($dump, $lines . "SET FOREIGN_KEY_CHECKS=1;\n");

$before = [$sum('rbt_child'), $sum('rbt_parent')];
$keysBefore = $create('rbt_child');

// Life goes on after the backup: rows change, a newer version adds a table.
$db->exec("DELETE FROM rbt_child WHERE id % 3 = 0");
$db->exec("ALTER TABLE rbt_parent ADD COLUMN added_later INT NULL");
$db->exec("INSERT INTO rbt_parent (note) VALUES ('after the backup')");
$db->exec("CREATE TABLE rbt_newer (id INT PRIMARY KEY, parent_id INT UNSIGNED NULL, note TEXT NULL,
    CONSTRAINT rbt_fk_newer FOREIGN KEY (parent_id) REFERENCES rbt_parent (id) ON DELETE CASCADE) ENGINE=InnoDB");
$db->exec("INSERT INTO rbt_newer VALUES (1, 2, 'stays')");
$changed = [$sum('rbt_child'), $sum('rbt_parent')];
$newerBefore = $create('rbt_newer');

try {
    // abort() at the last moment before the exchange
    $r = new DatabaseRestorer($db);
    $r->begin(1, $dump);
    $r->load($dump, microtime(true) + 60);
    $r->abort();
    TestRunner::ok($names[4], [$sum('rbt_child'), $sum('rbt_parent')] == $changed && $create('rbt_newer') === $newerBefore && $r->state() === null);

    // A deadline in the past stops every call after one batch. A new
    // object each time stands for a new request.
    (new DatabaseRestorer($db))->begin(1, $dump);
    $calls = 0;
    $untouched = true;
    do {
        $done = (new DatabaseRestorer($db))->load($dump, 0.0);
        $calls++;
        // Work of a killed request that was never committed
        $db->beginTransaction();
        if (!$done) {
            $db->exec("INSERT INTO _rbnew_rbt_child (note) VALUES ('half a batch')");
        }
        $db->rollBack();
        $untouched = $untouched && [$sum('rbt_child'), $sum('rbt_parent')] == $changed;
    } while (!$done && $calls < 100);
    TestRunner::ok($names[1], $untouched && $calls >= 6, $calls . ' calls');

    // Killed right after the exchange, before the keys are attached
    $db->exec('SET FOREIGN_KEY_CHECKS=0');
    $keys = json_decode((string)(new DatabaseRestorer($db))->state()['foreign_keys'], true);
    $keys[] = ['table' => 'rbt_newer', 'name' => 'rbt_fk_newer', 'sql' => 'CONSTRAINT `rbt_fk_newer` FOREIGN KEY (`parent_id`) REFERENCES `rbt_parent` (`id`) ON DELETE CASCADE'];
    $db->prepare("UPDATE _rb_state SET phase = 'swap', foreign_keys = ?")->execute([json_encode($keys)]);
    $db->exec('ALTER TABLE rbt_newer DROP FOREIGN KEY rbt_fk_newer');
    $db->exec('RENAME TABLE rbt_child TO _rbold_rbt_child, _rbnew_rbt_child TO rbt_child, rbt_parent TO _rbold_rbt_parent, _rbnew_rbt_parent TO rbt_parent');
    $db->exec('SET FOREIGN_KEY_CHECKS=1');
    $abortRefused = false;
    try {
        (new DatabaseRestorer($db))->abort();
    } catch (RuntimeException) {
        $abortRefused = true;
    }
    (new DatabaseRestorer($db))->swap();
    (new DatabaseRestorer($db))->swap();
    TestRunner::ok($names[0], $abortRefused && [$sum('rbt_child'), $sum('rbt_parent')] == $before, json_encode($before));
    TestRunner::same($names[2], $keysBefore, $create('rbt_child'));
    $keyWorks = false;
    try {
        $db->exec("INSERT INTO rbt_newer VALUES (2, 999, 'no such parent')");
    } catch (PDOException) {
        $keyWorks = true;
    }
    TestRunner::ok($names[3], $keyWorks && (int)$sum('rbt_newer')['n'] === 1 && $create('rbt_newer') === $newerBefore);
    (new DatabaseRestorer($db))->clear();

    // The same without any interruption
    $db->exec("DELETE FROM rbt_child WHERE id < 50");
    $r->begin(2, $dump);
    $r->load($dump, microtime(true) + 60);
    $r->swap();
    TestRunner::ok(
        'rollback: an uninterrupted run gives the same result',
        [$sum('rbt_child'), $sum('rbt_parent')] == $before && $create('rbt_child') === $keysBefore && $create('rbt_newer') === $newerBefore
    );
    $r->clear();

    $refused = 0;
    $r->begin(3, $dump);
    file_put_contents($dump, "-- longer\n", FILE_APPEND);
    try {
        $r->load($dump, 0.0);
    } catch (RuntimeException) {
        $refused++;
    }
    $r->abort();
    file_put_contents($dump, substr($lines, 0, 5000));
    try {
        $r->begin(4, $dump);
    } catch (RuntimeException) {
        $refused++;
    }
    TestRunner::ok($names[5], $refused === 2 && [$sum('rbt_child'), $sum('rbt_parent')] == $before);

    $left = array_filter(
        $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN),
        static fn($t): bool => DatabaseRestorer::isWorkTable((string)$t)
    );
    TestRunner::same($names[6], [], array_values($left));
} finally {
    @unlink($dump);
    $dropAll();
}
