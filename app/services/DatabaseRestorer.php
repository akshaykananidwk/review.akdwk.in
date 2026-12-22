<?php
declare(strict_types=1);

/**
 * DatabaseRestorer
 * -------------------------------------------------------------------
 * Puts a database dump written by GitHubUpdateService back, without
 * ever leaving the live database half restored.
 *
 * Why it exists: on 2026-12-23 a rollback was cut off by the web
 * server's time limit. The old code dropped and refilled the live
 * tables one row at a time inside a single request, so the request died
 * in the middle of the largest table and the site was left with half of
 * it. A time limit set by the web server cannot be raised from PHP, so
 * the restore must not depend on finishing in one request.
 *
 * How it works now:
 *   load()  fills NEW tables (_rbnew_*) next to the live ones, a few
 *           seconds per call. The position in the dump is saved in the
 *           same transaction as the rows, so a call that is cut off is
 *           simply repeated: no row is lost and none is added twice.
 *           The live tables are not touched.
 *   swap()  exchanges all tables in one atomic RENAME. Either every
 *           table is the restored one, or none is.
 *   abort() removes the new tables again; possible until the exchange.
 *
 * The state is kept in the database (_rb_state) because it has to
 * survive a killed request and agree exactly with the loaded rows.
 */
final class DatabaseRestorer
{
    private const STATE_TABLE = '_rb_state';
    private const NEW_PREFIX = '_rbnew_';
    private const OLD_PREFIX = '_rbold_';

    /** One INSERT carries at most this many rows / bytes. */
    private const BATCH_ROWS = 500;
    private const BATCH_BYTES = 262144;

    /** Give up waiting for a busy table instead of hanging the request. */
    private const LOCK_WAIT_SECONDS = 20;

    public function __construct(private PDO $pdo)
    {
    }

    /** True for the restorer's own tables: they never belong in a backup. */
    public static function isWorkTable(string $table): bool
    {
        return $table === self::STATE_TABLE
            || str_starts_with($table, self::NEW_PREFIX)
            || str_starts_with($table, self::OLD_PREFIX);
    }

    // ------------------------------------------------------------------
    // One worker at a time
    // ------------------------------------------------------------------

    /**
     * The lock belongs to the database connection, so it disappears by
     * itself when a request is killed.
     */
    public function tryLock(): bool
    {
        return (int)$this->pdo->query('SELECT GET_LOCK(' . $this->lockName() . ', 0)')->fetchColumn() === 1;
    }

    public function unlock(): void
    {
        $this->pdo->query('SELECT RELEASE_LOCK(' . $this->lockName() . ')')->fetchColumn();
    }

    /** Lock names are shared by the whole server, so name the database. */
    private function lockName(): string
    {
        return "CONCAT('krs_rollback_', MD5(DATABASE()))";
    }

    // ------------------------------------------------------------------
    // State
    // ------------------------------------------------------------------

    /** @return array<string,mixed>|null */
    public function state(): ?array
    {
        if (!$this->tableExists(self::STATE_TABLE)) {
            return null;
        }
        $row = $this->pdo->query('SELECT * FROM `' . self::STATE_TABLE . '` WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** True once the restored tables are the live ones. */
    public function isSwapped(): bool
    {
        $state = $this->state();
        if ($state === null) {
            return false;
        }
        return $state['phase'] === 'done'
            || ($state['phase'] === 'swap' && $this->workTables(self::NEW_PREFIX) === []);
    }

    /** How much of the dump has been read, 0..100. */
    public function percentLoaded(): int
    {
        $state = $this->state();
        if ($state === null) {
            return 0;
        }
        if ($state['phase'] !== 'load') {
            return 100;
        }
        return (int)floor(100 * (int)$state['dump_offset'] / max(1, (int)$state['dump_size']));
    }

    /** @return array{tables:int,rows:int} */
    public function totals(): array
    {
        $counts = json_decode((string)($this->state()['row_counts'] ?? '[]'), true) ?: [];
        return ['tables' => count($counts), 'rows' => (int)array_sum($counts)];
    }

    // ------------------------------------------------------------------
    // Steps
    // ------------------------------------------------------------------

    /**
     * A dump that was cut short (full disk, killed backup) must be
     * refused before anything happens, not discovered at its end.
     */
    public static function assertUsableDump(string $dumpPath): void
    {
        $size = is_file($dumpPath) ? (int)filesize($dumpPath) : 0;
        $fh = $size > 0 ? @fopen($dumpPath, 'rb') : false;
        if ($fh === false) {
            throw new RuntimeException('The database file of this backup cannot be read: ' . basename($dumpPath));
        }
        fseek($fh, max(0, $size - 200));
        $tail = rtrim((string)stream_get_contents($fh));
        fclose($fh);
        if (!str_ends_with($tail, "\nSET FOREIGN_KEY_CHECKS=1;")) {
            throw new RuntimeException('The database file of this backup is incomplete: ' . basename($dumpPath));
        }
    }

    /** Start over. $dumpPath null = this backup has no database file. */
    public function begin(int $updateId, ?string $dumpPath): void
    {
        if ($this->isSwapped()) {
            throw new RuntimeException('An earlier rollback has not been finished yet.');
        }
        if ($dumpPath !== null) {
            self::assertUsableDump($dumpPath);
        }
        $this->clear();
        $this->pdo->exec('
            CREATE TABLE `' . self::STATE_TABLE . '` (
                id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
                update_id BIGINT UNSIGNED NOT NULL,
                phase VARCHAR(16) NOT NULL,
                dump_offset BIGINT UNSIGNED NOT NULL DEFAULT 0,
                dump_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
                current_table VARCHAR(64) NULL,
                row_counts MEDIUMTEXT NULL,
                foreign_keys MEDIUMTEXT NULL
            ) ENGINE=InnoDB
        ');
        $this->pdo->prepare('
            INSERT INTO `' . self::STATE_TABLE . "` (id, update_id, phase, dump_size, row_counts, foreign_keys)
            VALUES (1, :u, :p, :s, '{}', '[]')
        ")->execute([
            ':u' => $updateId,
            ':p' => $dumpPath === null ? 'done' : 'load',
            ':s' => $dumpPath === null ? 0 : (int)filesize($dumpPath),
        ]);
    }

    /**
     * Copy the next part of the dump into the new tables.
     *
     * @param float $deadline microtime(true) after which to stop
     * @return bool true when the whole dump has been loaded and counted
     */
    public function load(string $dumpPath, float $deadline): bool
    {
        $state = $this->requireState();
        if ($state['phase'] !== 'load') {
            return true;
        }
        clearstatcache(true, $dumpPath);
        if (!is_file($dumpPath) || (int)filesize($dumpPath) !== (int)$state['dump_size']) {
            throw new RuntimeException('The database file of this backup is missing or has changed: ' . basename($dumpPath));
        }
        $fh = fopen($dumpPath, 'rb');
        if ($fh === false || fseek($fh, (int)$state['dump_offset']) !== 0) {
            throw new RuntimeException('Cannot read the database file of this backup.');
        }

        $table = (string)$state['current_table'];
        $counts = json_decode((string)$state['row_counts'], true) ?: [];
        $foreignKeys = json_decode((string)$state['foreign_keys'], true) ?: [];
        $insertPrefix = "INSERT INTO `{$table}` VALUES ";
        $rows = [];
        $bytes = 0;
        $statement = '';

        $restoreSession = $this->prepareSession();
        try {
            while (($line = fgets($fh)) !== false) {
                if ($statement === '' && str_starts_with($line, 'INSERT INTO ')) {
                    // The dump escapes line breaks, so a row is one line.
                    if ($table === '' || !str_starts_with($line, $insertPrefix) || !str_ends_with($line, ");\n")) {
                        throw new RuntimeException('Unreadable row in the database file, table ' . $table . '.');
                    }
                    $rows[] = substr($line, strlen($insertPrefix), -2);
                    $bytes += strlen($line);
                    if (count($rows) < self::BATCH_ROWS && $bytes < self::BATCH_BYTES) {
                        continue;
                    }
                    $this->insertRows($table, $rows, $counts, (int)ftell($fh));
                    $rows = [];
                    $bytes = 0;
                    if (microtime(true) >= $deadline) {
                        return false;
                    }
                    continue;
                }
                if ($statement === '' && (str_starts_with($line, '--') || trim($line) === '')) {
                    continue;
                }
                if ($rows !== []) {
                    $this->insertRows($table, $rows, $counts, (int)ftell($fh) - strlen($line));
                    $rows = [];
                    $bytes = 0;
                }
                $statement .= $line;
                if (!str_ends_with(rtrim($line), ';') || !self::isComplete($statement)) {
                    continue;
                }
                $sql = rtrim(trim($statement), ';');
                $statement = '';
                if (str_starts_with($sql, 'SET ') || str_starts_with($sql, 'DROP TABLE IF EXISTS ')) {
                    continue; // the live tables stay; session settings are ours
                }
                if (preg_match('/^CREATE TABLE `([A-Za-z0-9_]{1,57})` \(/', $sql, $m) !== 1) {
                    throw new RuntimeException('Unexpected statement in the database file: ' . substr($sql, 0, 80));
                }
                $table = $m[1];
                $insertPrefix = "INSERT INTO `{$table}` VALUES ";
                [$create, $keys] = self::splitForeignKeys($sql);
                $this->pdo->exec('DROP TABLE IF EXISTS `' . self::NEW_PREFIX . $table . '`');
                $this->pdo->exec('CREATE TABLE `' . self::NEW_PREFIX . $table . '`'
                    . substr($create, strlen("CREATE TABLE `{$table}`")));
                $foreignKeys = array_values(array_filter(
                    $foreignKeys,
                    static fn(array $k): bool => $k['table'] !== $table
                ));
                foreach ($keys as $name => $definition) {
                    $foreignKeys[] = ['table' => $table, 'name' => $name, 'sql' => $definition];
                }
                $counts[$table] = 0;
                $this->saveState([
                    'dump_offset' => (int)ftell($fh),
                    'current_table' => $table,
                    'row_counts' => json_encode($counts),
                    'foreign_keys' => json_encode($foreignKeys),
                ]);
            }
            if ($statement !== '') {
                throw new RuntimeException('The database file ends in the middle of a statement.');
            }
            if ($rows !== []) {
                $this->insertRows($table, $rows, $counts, (int)ftell($fh));
            }

            if ($counts === []) {
                throw new RuntimeException('The database file contains no tables.');
            }
            foreach ($counts as $name => $expected) {
                $found = (int)$this->pdo->query('SELECT COUNT(*) FROM `' . self::NEW_PREFIX . $name . '`')->fetchColumn();
                if ($found !== (int)$expected) {
                    throw new RuntimeException("Table {$name}: {$found} rows loaded, {$expected} expected.");
                }
            }
            $this->saveState(['phase' => 'loaded']);
            return true;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        } finally {
            fclose($fh);
            $restoreSession();
        }
    }

    /**
     * Name of the loaded copy of a table, or null when there is none.
     * Lets the caller carry rows over before the exchange.
     */
    public function loadedTable(string $table): ?string
    {
        return $this->tableExists(self::NEW_PREFIX . $table) ? self::NEW_PREFIX . $table : null;
    }

    /** Make the restored tables live. Safe to call again after a cut-off. */
    public function swap(): void
    {
        $state = $this->requireState();
        if ($state['phase'] === 'done') {
            return;
        }
        if (!in_array($state['phase'], ['loaded', 'swap'], true)) {
            throw new RuntimeException('The backup has not been loaded completely yet.');
        }
        $tables = array_map('strval', array_keys(json_decode((string)$state['row_counts'], true) ?: []));
        $foreignKeys = json_decode((string)$state['foreign_keys'], true) ?: [];

        $restoreSession = $this->prepareSession();
        try {
            if ($state['phase'] === 'loaded') {
                // Tables that are newer than the backup stay. Their keys
                // would follow the old tables through the RENAME, so they
                // are written down here and attached again below.
                foreach ($this->baseTables() as $other) {
                    if (in_array($other, $tables, true) || self::isWorkTable($other)) {
                        continue;
                    }
                    foreach ($this->foreignKeysOf($other) as $name => $definition) {
                        if (preg_match('/ REFERENCES `([^`]+)`/', $definition, $m) === 1 && in_array($m[1], $tables, true)) {
                            $foreignKeys[] = ['table' => $other, 'name' => $name, 'sql' => $definition];
                        }
                    }
                }
                $this->saveState(['phase' => 'swap', 'foreign_keys' => json_encode($foreignKeys)]);
            }

            if ($this->workTables(self::NEW_PREFIX) !== []) {
                $live = array_flip($this->baseTables());
                foreach ($foreignKeys as $key) {
                    if (!in_array($key['table'], $tables, true) && isset($this->foreignKeysOf($key['table'])[$key['name']])) {
                        $this->pdo->exec("ALTER TABLE `{$key['table']}` DROP FOREIGN KEY `{$key['name']}`");
                    }
                }
                $moves = [];
                foreach ($tables as $table) {
                    if (isset($live[$table])) {
                        $moves[] = "`{$table}` TO `" . self::OLD_PREFIX . "{$table}`";
                    }
                    $moves[] = '`' . self::NEW_PREFIX . "{$table}` TO `{$table}`";
                }
                $this->pdo->exec('RENAME TABLE ' . implode(', ', $moves));
            }

            $old = $this->workTables(self::OLD_PREFIX);
            if ($old !== []) {
                $this->pdo->exec('DROP TABLE `' . implode('`, `', $old) . '`');
            }
            $this->attachForeignKeys($foreignKeys);
            $this->saveState(['phase' => 'done']);
        } finally {
            $restoreSession();
        }
    }

    /** Undo everything. The live tables are as they were before begin(). */
    public function abort(): void
    {
        $state = $this->state();
        if ($state !== null && $state['phase'] === 'swap') {
            if ($this->isSwapped()) {
                throw new RuntimeException('The database has already been exchanged; the rollback has to be finished.');
            }
            $restoreSession = $this->prepareSession();
            try {
                $this->attachForeignKeys(array_filter(
                    json_decode((string)$state['foreign_keys'], true) ?: [],
                    fn(array $key): bool => $this->tableExists((string)$key['table'])
                ));
            } finally {
                $restoreSession();
            }
        }
        $this->clear();
    }

    /** Remove the work tables. */
    public function clear(): void
    {
        $work = array_merge($this->workTables(self::NEW_PREFIX), $this->workTables(self::OLD_PREFIX));
        if ($work !== []) {
            $restoreSession = $this->prepareSession();
            try {
                $this->pdo->exec('DROP TABLE `' . implode('`, `', $work) . '`');
            } finally {
                $restoreSession();
            }
        }
        $this->pdo->exec('DROP TABLE IF EXISTS `' . self::STATE_TABLE . '`');
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * Rows and position are committed together: this is what makes a
     * repeated call exact.
     *
     * @param string[] $rows
     * @param array<string,int> $counts
     */
    private function insertRows(string $table, array $rows, array &$counts, int $offset): void
    {
        $this->pdo->beginTransaction();
        $this->pdo->exec('INSERT INTO `' . self::NEW_PREFIX . $table . '` VALUES ' . implode(',', $rows));
        $counts[$table] = ($counts[$table] ?? 0) + count($rows);
        $this->saveState(['dump_offset' => $offset, 'row_counts' => json_encode($counts)]);
        $this->pdo->commit();
    }

    /** @param array<string,mixed> $values */
    private function saveState(array $values): void
    {
        $set = implode(', ', array_map(static fn(string $c): string => "`{$c}` = :{$c}", array_keys($values)));
        $stmt = $this->pdo->prepare('UPDATE `' . self::STATE_TABLE . "` SET {$set} WHERE id = 1");
        foreach ($values as $column => $value) {
            $stmt->bindValue(':' . $column, $value);
        }
        $stmt->execute();
    }

    /** @return array<string,mixed> */
    private function requireState(): array
    {
        $state = $this->state();
        if ($state === null) {
            throw new RuntimeException('No rollback is in progress.');
        }
        return $state;
    }

    /** @return callable():void puts the session back as it was */
    private function prepareSession(): callable
    {
        $before = $this->pdo->query('SELECT @@SESSION.sql_mode m, @@SESSION.foreign_key_checks f, @@SESSION.lock_wait_timeout w')
            ->fetch(PDO::FETCH_ASSOC);
        $mode = trim($before['m'] . ',NO_AUTO_VALUE_ON_ZERO', ',');
        $this->pdo->exec('SET SESSION sql_mode = ' . $this->pdo->quote($mode)
            . ', foreign_key_checks = 0, lock_wait_timeout = ' . self::LOCK_WAIT_SECONDS);
        return function () use ($before): void {
            $this->pdo->exec('SET SESSION sql_mode = ' . $this->pdo->quote((string)$before['m'])
                . ', foreign_key_checks = ' . (int)$before['f'] . ', lock_wait_timeout = ' . (int)$before['w']);
        };
    }

    /** @param iterable<array{table:string,name:string,sql:string}> $keys */
    private function attachForeignKeys(iterable $keys): void
    {
        foreach ($keys as $key) {
            if (!isset($this->foreignKeysOf($key['table'])[$key['name']])) {
                $this->pdo->exec("ALTER TABLE `{$key['table']}` ADD {$key['sql']}");
            }
        }
    }

    /** @return array<string,string> constraint name => definition */
    private function foreignKeysOf(string $table): array
    {
        $create = $this->pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_NUM);
        return self::splitForeignKeys((string)$create[1])[1];
    }

    /**
     * Constraint names are unique per database, so the new table cannot
     * have them while the live one still does.
     *
     * @return array{0:string,1:array<string,string>}
     */
    private static function splitForeignKeys(string $create): array
    {
        $keep = [];
        $keys = [];
        foreach (explode("\n", $create) as $line) {
            if (preg_match('/^\s*(CONSTRAINT `([^`]+)` FOREIGN KEY .*?),?$/', $line, $m) === 1) {
                $keys[$m[2]] = $m[1];
                continue;
            }
            if (str_starts_with($line, ')') && $keep !== []) {
                $last = array_key_last($keep);
                $keep[$last] = rtrim($keep[$last], ',');
            }
            $keep[] = $line;
        }
        return [implode("\n", $keep), $keys];
    }

    /** Balanced parentheses outside quotes: the statement ends here. */
    private static function isComplete(string $sql): bool
    {
        $depth = 0;
        $quote = '';
        for ($i = 0, $len = strlen($sql); $i < $len; $i++) {
            $ch = $sql[$i];
            if ($quote !== '') {
                if ($ch === '\\' && $quote !== '`') {
                    $i++;
                } elseif ($ch === $quote) {
                    $quote = '';
                }
            } elseif ($ch === "'" || $ch === '`') {
                $quote = $ch;
            } elseif ($ch === '(') {
                $depth++;
            } elseif ($ch === ')') {
                $depth--;
            }
        }
        return $depth === 0 && $quote === '';
    }

    /** @return string[] */
    private function baseTables(): array
    {
        $names = [];
        foreach ($this->pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as $row) {
            if (($row[1] ?? 'BASE TABLE') === 'BASE TABLE') {
                $names[] = (string)$row[0];
            }
        }
        return $names;
    }

    /** @return string[] */
    private function workTables(string $prefix): array
    {
        return array_values(array_filter(
            $this->baseTables(),
            static fn(string $t): bool => str_starts_with($t, $prefix)
        ));
    }

    private function tableExists(string $table): bool
    {
        return in_array($table, $this->baseTables(), true);
    }
}
