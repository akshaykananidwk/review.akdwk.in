<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/settings_helper.php';
require_once __DIR__ . '/DatabaseRestorer.php';

/**
 * GitHubUpdateService
 * -------------------------------------------------------------------
 * Production-safe one-click updater that deploys the application
 * directly from a GitHub repository (no more ZIP uploads).
 *
 * Flow (each step is an idempotent AJAX call driven by the admin UI):
 *   check    -> compare local commit vs latest commit on the branch
 *   start    -> create a system_updates row + acquire the update lock
 *   backup   -> zip current code + dump the database
 *   download -> fetch the GitHub zipball for the target commit
 *   verify   -> extract to staging, zip-slip guard, required files,
 *               php -l syntax check of staged files (when exec allowed)
 *   deploy   -> copy staged files over the app, protected paths skipped
 *   migrate  -> run new database/migrations/*.sql (tracked in
 *               system_migrations; existing files are baselined first)
 *   finalize -> restore permissions, clear caches, record new version
 *
 * On any failure after deploy started, the file backup and the database
 * dump are restored. A rollback runs in short steps as well, so that no
 * web server time limit can cut it in half:
 *   rollback_load   -> copy the dump into new tables, a few seconds per
 *                      call; the live site is not touched
 *   rollback_finish -> exchange the tables in one go, restore the code
 * A step that was cut off is simply repeated. Protected paths (.env, config.php,
 * public/uploads, storage) are never written by deploy or rollback.
 */
final class GitHubUpdateService
{
    private const API_BASE = 'https://api.github.com';
    private const USER_AGENT = 'KrishnaReviewSystem-Updater';
    private const HTTP_TIMEOUT = 60;
    private const DOWNLOAD_TIMEOUT = 300;
    private const KEEP_BACKUPS_DEFAULT = 10;
    private const LOCK_STALE_SECONDS = 1800;

    /** Relative paths (prefix match, "/" suffix = directory) never overwritten or deleted. */
    private const PROTECTED_PATHS = [
        '.env',
        'app/config/config.php',
        'public/uploads/',
        'storage/',
        '.git/',
        'public/.well-known/',
    ];

    /** Files that must exist in a release for it to be considered valid. */
    private const REQUIRED_FILES = [
        'public/index.php',
        'public/login.php',
        'app/config/database.php',
        'app/config/bootstrap_env.php',
    ];

    public const STEPS = ['backup', 'download', 'verify', 'deploy', 'migrate', 'finalize'];

    public const STEP_PROGRESS = [
        'backup' => 20,
        'download' => 40,
        'verify' => 55,
        'deploy' => 75,
        'migrate' => 90,
        'finalize' => 100,
    ];

    public const ROLLBACK_STEPS = ['rollback_load', 'rollback_finish'];

    /** Working time of one rollback request; web servers allow 30+. */
    private const ROLLBACK_SLICE_SECONDS = 8.0;

    /** The updater's own files are restored last: until then an interrupted rollback can be continued. */
    private const RESTORE_LAST = [
        'app/services/DatabaseRestorer.php',
        'app/views/admin/system_update.php',
        'app/controllers/SystemUpdateController.php',
        'app/services/GitHubUpdateService.php',
    ];

    private PDO $pdo;
    private DatabaseRestorer $restorer;
    private string $rootDir;
    private string $backupsDir;
    private string $updatesDir;
    private string $logFile;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? getPDO();
        $this->restorer = new DatabaseRestorer($this->pdo);
        $this->rootDir = rtrim(str_replace('\\', '/', dirname(__DIR__, 2)), '/');
        $this->backupsDir = $this->rootDir . '/storage/backups';
        $this->updatesDir = $this->rootDir . '/storage/updates';
        $this->logFile = $this->rootDir . '/storage/logs/updater.log';
        foreach ([$this->backupsDir, $this->updatesDir, dirname($this->logFile)] as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
        }
    }

    // ------------------------------------------------------------------
    // Configuration
    // ------------------------------------------------------------------

    public function getConfig(): array
    {
        return [
            'repo' => trim(getSystemSetting($this->pdo, 'github_repo', '')),
            'branch' => trim(getSystemSetting($this->pdo, 'github_branch', 'main')) ?: 'main',
            'token' => trim(getSystemSetting($this->pdo, 'github_token', '')),
        ];
    }

    public function isConfigured(): bool
    {
        $cfg = $this->getConfig();
        return $cfg['repo'] !== '' && preg_match('#^[\w.-]+/[\w.-]+$#', $cfg['repo']) === 1;
    }

    public function saveConfig(string $repo, string $branch, string $token, int $adminId): void
    {
        $repo = trim(str_replace(['https://github.com/', 'http://github.com/'], '', $repo), " /\t");
        if ($repo !== '' && preg_match('#^[\w.-]+/[\w.-]+$#', $repo) !== 1) {
            throw new InvalidArgumentException('Repository must be in "owner/name" format.');
        }
        $branch = trim($branch) !== '' ? trim($branch) : 'main';
        if (preg_match('#^[\w./-]{1,120}$#', $branch) !== 1) {
            throw new InvalidArgumentException('Invalid branch name.');
        }
        upsertSystemSetting($this->pdo, 'github_repo', $repo, 'string', $adminId);
        upsertSystemSetting($this->pdo, 'github_branch', $branch, 'string', $adminId);
        if ($token !== '') {
            upsertSystemSetting($this->pdo, 'github_token', trim($token), 'string', $adminId);
        }
    }

    public function getCurrentVersion(): string
    {
        $file = $this->rootDir . '/VERSION';
        if (is_readable($file)) {
            $v = trim((string)file_get_contents($file));
            if ($v !== '') {
                return $v;
            }
        }
        return '0.0.0';
    }

    public function getCurrentCommit(): string
    {
        return trim(getSystemSetting($this->pdo, 'app_current_commit', ''));
    }

    // ------------------------------------------------------------------
    // Check for update
    // ------------------------------------------------------------------

    /**
     * @return array{
     *   update_available:bool, current_version:string, current_commit:string,
     *   latest_version:string, latest_commit:string, commit_message:string,
     *   commit_author:string, commit_date:string, changed_files:array,
     *   commits_behind:int, release_notes:string, checked_at:string
     * }
     */
    public function checkForUpdate(): array
    {
        if (!$this->isConfigured()) {
            throw new RuntimeException('GitHub repository is not configured yet. Save the repository settings first.');
        }
        $cfg = $this->getConfig();
        $repo = $cfg['repo'];
        $branch = $cfg['branch'];

        $latest = $this->apiGet("/repos/{$repo}/commits/" . rawurlencode($branch));
        if (!is_array($latest) || empty($latest['sha'])) {
            throw new RuntimeException('Could not read the latest commit from GitHub. Check repository, branch and token.');
        }

        $latestSha = (string)$latest['sha'];
        $commit = $latest['commit'] ?? [];
        $currentCommit = $this->getCurrentCommit();
        $currentVersion = $this->getCurrentVersion();

        $updateAvailable = ($currentCommit === '' || !hash_equals($latestSha, $currentCommit));

        $changedFiles = [];
        $commitsBehind = 0;
        if ($updateAvailable && $currentCommit !== '') {
            $cmp = $this->apiGet("/repos/{$repo}/compare/{$currentCommit}...{$latestSha}", true);
            if (is_array($cmp)) {
                $commitsBehind = (int)($cmp['ahead_by'] ?? 0);
                foreach (($cmp['files'] ?? []) as $f) {
                    $changedFiles[] = [
                        'filename' => (string)($f['filename'] ?? ''),
                        'status' => (string)($f['status'] ?? ''),
                        'additions' => (int)($f['additions'] ?? 0),
                        'deletions' => (int)($f['deletions'] ?? 0),
                    ];
                }
            }
        }

        $latestVersion = $this->fetchRemoteVersion($repo, $latestSha) ?? $currentVersion;
        $releaseNotes = '';
        $release = $this->apiGet("/repos/{$repo}/releases/latest", true);
        if (is_array($release) && !empty($release['body'])) {
            $releaseNotes = (string)$release['body'];
        }

        $result = [
            'update_available' => $updateAvailable,
            'current_version' => $currentVersion,
            'current_commit' => $currentCommit,
            'latest_version' => $latestVersion,
            'latest_commit' => $latestSha,
            'commit_message' => (string)($commit['message'] ?? ''),
            'commit_author' => (string)($commit['author']['name'] ?? ($latest['author']['login'] ?? '')),
            'commit_date' => (string)($commit['author']['date'] ?? ''),
            'changed_files' => $changedFiles,
            'commits_behind' => $commitsBehind,
            'release_notes' => $releaseNotes,
            'checked_at' => date('Y-m-d H:i:s'),
        ];

        upsertSystemSetting(
            $this->pdo,
            'updater_last_check',
            (string)json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'json'
        );
        return $result;
    }

    public function getLastCheck(): ?array
    {
        $raw = getSystemSetting($this->pdo, 'updater_last_check', '');
        if ($raw === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }

    // ------------------------------------------------------------------
    // Update lifecycle
    // ------------------------------------------------------------------

    public function startUpdate(int $adminId): array
    {
        $this->acquireLock();
        try {
            $check = $this->checkForUpdate();
            if (!$check['update_available']) {
                $this->releaseLock();
                throw new RuntimeException('Already up to date — nothing to install.');
            }

            $this->baselineMigrations();

            $stmt = $this->pdo->prepare("
                INSERT INTO system_updates
                    (update_type, from_version, to_version, from_commit, to_commit,
                     commit_message, commit_author, commit_date, changed_files,
                     status, next_step, progress, initiated_by_admin_id, started_at, created_at)
                VALUES
                    ('update', :fv, :tv, :fc, :tc, :cm, :ca, :cd, :cf,
                     'running', 'backup', 5, :admin_id, NOW(), NOW())
            ");
            $stmt->execute([
                ':fv' => substr($check['current_version'], 0, 32),
                ':tv' => substr($check['latest_version'], 0, 32),
                ':fc' => substr($check['current_commit'], 0, 64),
                ':tc' => substr($check['latest_commit'], 0, 64),
                ':cm' => $check['commit_message'],
                ':ca' => substr($check['commit_author'], 0, 190),
                ':cd' => $check['commit_date'] !== '' ? date('Y-m-d H:i:s', strtotime($check['commit_date'])) : null,
                ':cf' => json_encode($check['changed_files'], JSON_UNESCAPED_SLASHES),
                ':admin_id' => $adminId,
            ]);
            $updateId = (int)$this->pdo->lastInsertId();
            $this->logUpdate($updateId, sprintf(
                'Update started by admin #%d: %s (%s) -> %s (%s)',
                $adminId,
                $check['current_version'],
                $check['current_commit'] !== '' ? substr($check['current_commit'], 0, 7) : 'unknown',
                $check['latest_version'],
                substr($check['latest_commit'], 0, 7)
            ));
            return $this->getUpdate($updateId);
        } catch (Throwable $e) {
            $this->releaseLock();
            throw $e;
        }
    }

    /**
     * Execute one named step of a running update. The UI calls this
     * repeatedly; the server enforces the step order via `next_step`.
     */
    public function runStep(int $updateId, string $step, int $adminId): array
    {
        $update = $this->getUpdate($updateId);
        if ($update['status'] !== 'running') {
            throw new RuntimeException('This update is not running (status: ' . $update['status'] . ').');
        }
        if ($update['next_step'] !== $step) {
            throw new RuntimeException('Out-of-order step "' . $step . '" (expected "' . $update['next_step'] . '").');
        }

        @set_time_limit(600);
        ignore_user_abort(true);

        try {
            switch ($step) {
                case 'backup':
                    $this->stepBackup($update, $adminId);
                    break;
                case 'download':
                    $this->stepDownload($update);
                    break;
                case 'verify':
                    $this->stepVerify($update);
                    break;
                case 'deploy':
                    $this->stepDeploy($update);
                    break;
                case 'migrate':
                    $this->stepMigrate($update);
                    break;
                case 'finalize':
                    $this->stepFinalize($update, $adminId);
                    break;
                default:
                    throw new RuntimeException('Unknown step: ' . $step);
            }
        } catch (Throwable $e) {
            $this->handleStepFailure($updateId, $step, $e);
            throw $e;
        }

        return $this->getUpdate($updateId);
    }

    private function advance(int $updateId, string $completedStep): void
    {
        $idx = array_search($completedStep, self::STEPS, true);
        $next = ($idx !== false && $idx < count(self::STEPS) - 1) ? self::STEPS[$idx + 1] : null;
        $progress = self::STEP_PROGRESS[$completedStep] ?? 0;
        $stmt = $this->pdo->prepare("UPDATE system_updates SET next_step = :n, progress = :p WHERE id = :id");
        $stmt->execute([':n' => $next, ':p' => $progress, ':id' => $updateId]);
    }

    /**
     * Record a failed step and clean up.
     *
     * Every part of this is independently guarded and nothing here is
     * allowed to throw. The reason is that the most interesting failures
     * are the ones that leave the database connection unusable: if this
     * method dies partway, the update stays "running" forever, its log
     * never says why, and the lock file is never released — which is
     * exactly what happened on 2026-11-07. The file log is written first
     * precisely because it is the one channel that does not need the
     * database to be healthy.
     */
    private function handleStepFailure(int $updateId, string $step, Throwable $e): void
    {
        $this->safeLog($updateId, 'ERROR in step "' . $step . '": ' . $e->getMessage());
        $rolledBack = false;

        // Files were touched from `deploy` onwards — restore the backup.
        // Should that stop after the database exchange, the entry stays
        // open (next_step rollback_finish) so the page can continue it.
        if (in_array($step, ['deploy', 'migrate', 'finalize'], true)) {
            try {
                $update = $this->getUpdate($updateId);
                if (!empty($update['backup_id'])) {
                    $this->rollBackFailedUpdate($update, $e);
                    $rolledBack = true;
                    $this->safeLog($updateId, 'Automatic rollback completed — previous code and database restored.');
                }
            } catch (Throwable $re) {
                $this->safeLog($updateId, 'CRITICAL: automatic rollback failed: ' . $re->getMessage());
            }
        }

        try {
            $stmt = $this->pdo->prepare("
                UPDATE system_updates
                SET status = :st, error_message = :err, finished_at = NOW(), next_step = NULL
                WHERE id = :id AND COALESCE(next_step, '') <> 'rollback_finish'
            ");
            $stmt->execute([
                ':st' => $rolledBack ? 'rolled_back' : 'failed',
                ':err' => substr($e->getMessage(), 0, 5000),
                ':id' => $updateId,
            ]);
        } catch (Throwable $se) {
            // The row keeps saying "running". Say so where it can still
            // be read, so the state is explainable afterwards.
            $this->writeLogFile($updateId, 'CRITICAL: could not mark this update as '
                . ($rolledBack ? 'rolled_back' : 'failed') . ' in the database: ' . $se->getMessage());
        }

        try {
            $this->cleanupStaging();
        } catch (Throwable $ce) {
            $this->writeLogFile($updateId, 'Staging cleanup failed: ' . $ce->getMessage());
        }

        // Last, and unconditionally: holding the lock blocks every future
        // update until the 30-minute stale timeout expires.
        $this->releaseLock();
    }

    /** logUpdate() that cannot throw, for use on the failure path. */
    private function safeLog(int $updateId, string $message): void
    {
        try {
            $this->logUpdate($updateId, $message);
        } catch (Throwable $le) {
            $this->writeLogFile($updateId, $message
                . ' (not recorded in the database: ' . $le->getMessage() . ')');
        }
    }

    // ------------------------------------------------------------------
    // Steps
    // ------------------------------------------------------------------

    private function stepBackup(array $update, int $adminId): void
    {
        $updateId = (int)$update['id'];
        $this->createBackup(
            $adminId,
            (string)$update['from_commit'],
            (string)$update['from_version'],
            'backup',
            function (string $msg) use ($updateId): void {
                $this->logUpdate($updateId, $msg);
            },
            $updateId
        );
        $this->advance($updateId, 'backup');
    }

    /**
     * Create a full code + database backup and record it in
     * system_update_backups. Used by the update flow (with $linkUpdateId)
     * and by the AutoBackupJob cron (standalone). Returns the backup id.
     */
    public function createBackup(
        ?int $adminId,
        ?string $commitHash = null,
        ?string $version = null,
        string $namePrefix = 'backup',
        ?callable $log = null,
        ?int $linkUpdateId = null
    ): int {
        $log = $log ?? static function (string $msg): void {};
        $commitHash = $commitHash !== null && $commitHash !== '' ? $commitHash : $this->getCurrentCommit();
        $version = $version !== null && $version !== '' ? $version : $this->getCurrentVersion();

        $name = $namePrefix . '_' . date('Ymd_His');
        $zipPath = $this->backupsDir . '/' . $name . '_files.zip';
        $dumpPath = $this->backupsDir . '/' . $name . '_db.sql';

        $log('Creating file backup: ' . basename($zipPath));
        $fileCount = $this->zipDirectory($this->rootDir, $zipPath);
        $log('File backup done (' . $fileCount . ' files, ' . $this->humanBytes((int)filesize($zipPath)) . ').');

        // Insert the backup record BEFORE dumping the database so that a
        // later DB rollback (which restores this dump) still contains the
        // backup row and the update -> backup linkage.
        $stmt = $this->pdo->prepare("
            INSERT INTO system_update_backups
                (backup_name, files_path, db_dump_path, commit_hash, app_version, size_bytes, status, created_by_admin_id, created_at)
            VALUES (:n, :f, :d, :c, :v, :s, 'created', :a, NOW())
        ");
        $stmt->execute([
            ':n' => $name,
            ':f' => 'storage/backups/' . basename($zipPath),
            ':d' => 'storage/backups/' . basename($dumpPath),
            ':c' => substr($commitHash, 0, 64),
            ':v' => substr($version, 0, 32),
            ':s' => (int)filesize($zipPath),
            ':a' => $adminId,
        ]);
        $backupId = (int)$this->pdo->lastInsertId();
        if ($linkUpdateId !== null) {
            $this->pdo->prepare("UPDATE system_updates SET backup_id = :b WHERE id = :id")
                ->execute([':b' => $backupId, ':id' => $linkUpdateId]);
        }

        $log('Creating database backup: ' . basename($dumpPath));
        if (!$this->restorer->tryLock()) {
            throw new RuntimeException('A rollback is running; no backup can be taken right now.');
        }
        try {
            $tables = $this->dumpDatabase($dumpPath);
        } finally {
            $this->restorer->unlock();
        }
        $log('Database backup done (' . $tables . ' tables, ' . $this->humanBytes((int)filesize($dumpPath)) . ').');
        $this->pdo->prepare("UPDATE system_update_backups SET size_bytes = :s WHERE id = :id")
            ->execute([':s' => (int)filesize($zipPath) + (int)filesize($dumpPath), ':id' => $backupId]);

        $this->pruneOldBackups();
        return $backupId;
    }

    private function stepDownload(array $update): void
    {
        $updateId = (int)$update['id'];
        $cfg = $this->getConfig();
        $sha = (string)$update['to_commit'];
        $zipPath = $this->updatesDir . '/release_' . substr($sha, 0, 12) . '.zip';

        $this->logUpdate($updateId, 'Downloading release zipball for commit ' . substr($sha, 0, 7) . ' ...');
        $this->downloadZipball($cfg['repo'], $sha, $zipPath);
        if (!is_file($zipPath) || (int)filesize($zipPath) < 100) {
            throw new RuntimeException('Downloaded release archive is missing or empty.');
        }
        $this->logUpdate($updateId, sprintf(
            'Download complete: %s (sha256 %s).',
            $this->humanBytes((int)filesize($zipPath)),
            hash_file('sha256', $zipPath)
        ));
        $this->advance($updateId, 'download');
    }

    private function stepVerify(array $update): void
    {
        $updateId = (int)$update['id'];
        $sha = (string)$update['to_commit'];
        $zipPath = $this->updatesDir . '/release_' . substr($sha, 0, 12) . '.zip';
        $stagingDir = $this->updatesDir . '/staging_' . substr($sha, 0, 12);

        if (!is_file($zipPath)) {
            throw new RuntimeException('Release archive not found — run the download step again.');
        }
        $this->removeDirectory($stagingDir);
        @mkdir($stagingDir, 0755, true);

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Release archive is corrupted (cannot open zip).');
        }
        // Zip-slip guard: refuse entries that escape the staging dir.
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = (string)$zip->getNameIndex($i);
            if (str_contains($entry, '..') || str_starts_with($entry, '/')) {
                $zip->close();
                throw new RuntimeException('Release archive contains an unsafe path: ' . $entry);
            }
        }
        if (!$zip->extractTo($stagingDir)) {
            $zip->close();
            throw new RuntimeException('Could not extract the release archive.');
        }
        $entryCount = $zip->numFiles;
        $zip->close();

        $releaseRoot = $this->findReleaseRoot($stagingDir);
        foreach (self::REQUIRED_FILES as $required) {
            if (!is_file($releaseRoot . '/' . $required)) {
                throw new RuntimeException('Integrity check failed: required file missing in release: ' . $required);
            }
        }
        $this->logUpdate($updateId, 'Archive extracted (' . $entryCount . ' entries), required files present.');

        $lintResult = $this->lintStagedPhpFiles($releaseRoot);
        if ($lintResult['checked'] > 0) {
            $this->logUpdate($updateId, 'PHP syntax check passed for ' . $lintResult['checked'] . ' staged files.');
        } else {
            $this->logUpdate($updateId, 'PHP syntax check skipped (' . $lintResult['reason'] . ').');
        }

        // Writability preflight: fail HERE, before a single live file is
        // touched, instead of mid-deploy (which would force a rollback).
        $plan = $this->buildDeployPlan($releaseRoot);
        if ($plan['problems'] !== []) {
            $shown = array_slice($plan['problems'], 0, 10);
            throw new RuntimeException(
                'Deploy preflight failed — the PHP user cannot write ' . count($plan['problems'])
                . ' target path(s): ' . implode('; ', $shown)
                . (count($plan['problems']) > 10 ? '; …' : '')
                . '. Fix ownership/permissions on the server, e.g. chown the project to the web user'
                . ' or `chmod -R u+w` those directories, then run the update again. Nothing was changed.'
            );
        }
        $this->logUpdate($updateId, 'Write preflight passed: ' . count($plan['changed'])
            . ' file(s) to update, ' . $plan['identical'] . ' unchanged file(s) will be skipped.');
        $this->advance($updateId, 'verify');
    }

    /**
     * Compare every staged file against the live tree.
     *
     * @return array{changed:string[], identical:int, problems:string[]}
     *   changed  — relative paths whose content differs or that are new
     *   problems — human-readable descriptions of unwritable targets
     *              (only for paths that actually need writing)
     */
    private function buildDeployPlan(string $releaseRoot): array
    {
        $changed = [];
        $identical = 0;
        $problems = [];

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($releaseRoot, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($iterator as $item) {
            /** @var SplFileInfo $item */
            if (!$item->isFile()) {
                continue;
            }
            $relative = ltrim(str_replace('\\', '/', substr($item->getPathname(), strlen($releaseRoot))), '/');
            if ($relative === '' || $this->isProtectedPath($relative)) {
                continue;
            }
            $target = $this->rootDir . '/' . $relative;

            if (is_file($target) && hash_file('sha256', $target) === hash_file('sha256', $item->getPathname())) {
                $identical++;
                continue;
            }
            $changed[] = $relative;

            // The deploy writes a temp file next to the target and renames
            // it, so what must be writable is the containing directory
            // (nearest existing ancestor for brand-new paths).
            $dir = dirname($target);
            while (!is_dir($dir) && strlen($dir) > strlen($this->rootDir)) {
                $dir = dirname($dir);
            }
            if (!is_writable($dir)) {
                @chmod($dir, 0755); // cheap self-heal when the web user owns it
            }
            if (!is_writable($dir)) {
                $problems[] = $relative . ' (directory not writable: ' . $dir . ')';
            }
        }
        return ['changed' => $changed, 'identical' => $identical, 'problems' => array_values(array_unique($problems))];
    }

    private function stepDeploy(array $update): void
    {
        $updateId = (int)$update['id'];
        $sha = (string)$update['to_commit'];
        $stagingDir = $this->updatesDir . '/staging_' . substr($sha, 0, 12);
        $releaseRoot = $this->findReleaseRoot($stagingDir);

        $deployed = 0;
        $skipped = 0;
        $identical = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($releaseRoot, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $item) {
            /** @var SplFileInfo $item */
            $relative = ltrim(str_replace('\\', '/', substr($item->getPathname(), strlen($releaseRoot))), '/');
            if ($relative === '' || $this->isProtectedPath($relative)) {
                $skipped++;
                continue;
            }
            $target = $this->rootDir . '/' . $relative;
            if ($item->isDir()) {
                if (!is_dir($target)) {
                    @mkdir($target, 0755, true);
                }
                continue;
            }
            // Unchanged files are left completely untouched — this keeps
            // the write surface (and permission requirements) down to the
            // files that actually differ in this release.
            if (is_file($target) && hash_file('sha256', $target) === hash_file('sha256', $item->getPathname())) {
                $identical++;
                continue;
            }
            $dir = dirname($target);
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            // Copy to a temp file in the same directory, then rename for
            // an atomic per-file swap (no half-written PHP is ever served).
            $tmp = $target . '.updater_tmp';
            error_clear_last();
            if (!@copy($item->getPathname(), $tmp)) {
                $reason = error_get_last()['message'] ?? 'unknown filesystem error';
                @unlink($tmp);
                throw new RuntimeException('Failed to write file during deploy: ' . $relative . ' — ' . $reason);
            }
            if (!@rename($tmp, $target)) {
                $reason = error_get_last()['message'] ?? 'unknown filesystem error';
                @unlink($tmp);
                throw new RuntimeException('Failed to activate file during deploy: ' . $relative . ' — ' . $reason);
            }
            @chmod($target, 0644);
            $deployed++;
        }

        $removed = $this->applyRemovalManifest($releaseRoot, $updateId);

        $this->logUpdate($updateId, 'Deploy complete: ' . $deployed . ' file(s) updated, '
            . $identical . ' unchanged file(s) skipped, ' . $skipped . ' protected path(s) preserved'
            . ($removed > 0 ? ', ' . $removed . ' obsolete file(s) removed' : '') . '.');

        // Reset OPcache HERE, not only in finalize. The remaining steps
        // run as separate requests, so with opcache.validate_timestamps=0
        // they would otherwise execute the previous release's bytecode —
        // meaning a fix to the migration runner itself could not take
        // effect in the very update that deploys it.
        if (function_exists('opcache_reset')) {
            @opcache_reset();
            $this->logUpdate($updateId, 'OPcache cleared so the remaining steps run the new code.');
        }

        $this->advance($updateId, 'deploy');
    }

    /**
     * Delete files that a release explicitly retires.
     *
     * The deploy step only adds and overwrites, so a file removed from
     * the repository would otherwise stay live on the server forever —
     * which matters when the removed file is a vulnerable or broken
     * endpoint. Rather than inferring deletions by diffing the tree
     * (which risks destroying anything the release does not carry, such
     * as user uploads), a release states its removals explicitly in
     * `deploy/removals.txt`.
     *
     * Every entry is validated: files only, no traversal, must resolve
     * inside the project, must sit in a code directory, and must not be
     * a protected path. Anything else is refused and logged.
     *
     * @return int number of files actually removed
     */
    private function applyRemovalManifest(string $releaseRoot, int $updateId): int
    {
        $manifest = $releaseRoot . '/deploy/removals.txt';
        if (!is_file($manifest)) {
            return 0;
        }

        $allowedRoots = ['app/', 'public/', 'cron/', 'tools/', 'database/'];
        $removed = 0;

        foreach (preg_split('/\r?\n/', (string)file_get_contents($manifest)) ?: [] as $rawLine) {
            $relative = trim($rawLine);
            if ($relative === '' || str_starts_with($relative, '#')) {
                continue;
            }
            $relative = ltrim(str_replace('\\', '/', $relative), '/');

            if (str_contains($relative, '..') || str_contains($relative, "\0")) {
                $this->logUpdate($updateId, 'Removal refused (unsafe path): ' . $relative);
                continue;
            }
            $inAllowedRoot = false;
            foreach ($allowedRoots as $root) {
                if (str_starts_with($relative, $root)) {
                    $inAllowedRoot = true;
                    break;
                }
            }
            if (!$inAllowedRoot) {
                $this->logUpdate($updateId, 'Removal refused (outside code directories): ' . $relative);
                continue;
            }
            if ($this->isProtectedPath($relative)) {
                $this->logUpdate($updateId, 'Removal refused (protected path): ' . $relative);
                continue;
            }

            $target = $this->rootDir . '/' . $relative;
            if (!is_file($target)) {
                continue; // already gone — manifests are idempotent
            }
            $real = realpath($target);
            if ($real === false || !str_starts_with(str_replace('\\', '/', $real), $this->rootDir . '/')) {
                $this->logUpdate($updateId, 'Removal refused (escapes project root): ' . $relative);
                continue;
            }
            if (@unlink($target)) {
                $removed++;
                $this->logUpdate($updateId, 'Removed obsolete file: ' . $relative);
            } else {
                $this->logUpdate($updateId, 'Could not remove obsolete file: ' . $relative);
            }
        }

        return $removed;
    }

    private function stepMigrate(array $update): void
    {
        $updateId = (int)$update['id'];
        $applied = $this->runPendingMigrations($updateId);
        if ($applied === []) {
            $this->logUpdate($updateId, 'No new database migrations to run.');
        } else {
            $this->logUpdate($updateId, 'Applied ' . count($applied) . ' migration(s): ' . implode(', ', $applied));
        }
        $this->advance($updateId, 'migrate');
    }

    private function stepFinalize(array $update, int $adminId): void
    {
        $updateId = (int)$update['id'];

        // Restore permissions on writable runtime directories.
        foreach (['public/uploads', 'storage', 'storage/logs', 'storage/backups', 'storage/updates', 'storage/cache'] as $dir) {
            $abs = $this->rootDir . '/' . $dir;
            if (!is_dir($abs)) {
                @mkdir($abs, 0755, true);
            }
            @chmod($abs, 0755);
        }

        // Clear caches so the new code is served immediately.
        if (function_exists('opcache_reset')) {
            @opcache_reset();
            $this->logUpdate($updateId, 'OPcache cleared.');
        }
        $this->clearDirectory($this->rootDir . '/storage/cache');
        $this->cleanupStaging();

        upsertSystemSetting($this->pdo, 'app_current_commit', (string)$update['to_commit'], 'string', $adminId);
        upsertSystemSetting($this->pdo, 'app_last_update_at', date('Y-m-d H:i:s'), 'string', $adminId);

        $stmt = $this->pdo->prepare("
            UPDATE system_updates
            SET status = 'success', progress = 100, next_step = NULL, finished_at = NOW()
            WHERE id = :id
        ");
        $stmt->execute([':id' => $updateId]);
        $this->logUpdate($updateId, 'Update finished successfully. Now running version ' . $this->getCurrentVersion()
            . ' (commit ' . substr((string)$update['to_commit'], 0, 7) . ').');
        $this->releaseLock();
    }

    // ------------------------------------------------------------------
    // Rollback / restore
    // ------------------------------------------------------------------

    /**
     * Start a manual rollback to a stored backup (creates its own history
     * row). Everything that can be checked is checked first; the work is
     * done by continueRollback(), which the page calls until it is done.
     */
    public function rollbackToBackup(int $backupId, int $adminId): int
    {
        $backup = $this->getBackup($backupId);
        $this->assertBackupUsable($backup);
        $this->acquireLock();

        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO system_updates
                    (update_type, from_version, to_version, from_commit, to_commit,
                     status, next_step, progress, backup_id, initiated_by_admin_id, started_at, created_at)
                VALUES ('rollback', :fv, :tv, :fc, :tc, 'running', 'rollback_load', 2, :b, :a, NOW(), NOW())
            ");
            $stmt->execute([
                ':fv' => $this->getCurrentVersion(),
                ':tv' => (string)$backup['app_version'],
                ':fc' => $this->getCurrentCommit(),
                ':tc' => (string)$backup['commit_hash'],
                ':b' => $backupId,
                ':a' => $adminId,
            ]);
            $rollbackId = (int)$this->pdo->lastInsertId();
            $this->logUpdate($rollbackId, 'Rollback to backup "' . $backup['backup_name'] . '" started.');
        } catch (Throwable $e) {
            $this->releaseLock();
            throw $e;
        }
        return $rollbackId;
    }

    /** A rollback that was started and has not reached its end, or null. */
    public function getUnfinishedRollback(): ?array
    {
        $row = $this->pdo->query("
            SELECT * FROM system_updates
            WHERE status = 'running' AND next_step IN ('" . implode("','", self::ROLLBACK_STEPS) . "')
            ORDER BY id DESC LIMIT 1
        ")->fetch();
        return $row ?: null;
    }

    /**
     * Do the next part of a rollback. Called again and again by the page,
     * and safe to call after a request was cut off or its answer lost.
     *
     * @return array the history row, plus 'busy' => true when another
     *               request is working on the same rollback right now
     */
    public function continueRollback(int $updateId, float $seconds = self::ROLLBACK_SLICE_SECONDS): array
    {
        if (!$this->restorer->tryLock()) {
            return $this->getUpdate($updateId) + ['busy' => true];
        }
        try {
            $update = $this->getUpdate($updateId);
            if ($update['status'] !== 'running') {
                return $update; // finished by a request whose answer got lost
            }
            if (!in_array($update['next_step'], self::ROLLBACK_STEPS, true)) {
                throw new RuntimeException('This entry is not a rollback in progress.');
            }

            @set_time_limit(600);
            ignore_user_abort(true);
            @touch($this->lockPath());

            try {
                $this->rollbackStep($update, $seconds);
            } catch (Throwable $e) {
                $this->rollbackStepFailed($update, $e);
                throw $e;
            }
            return $this->getUpdate($updateId);
        } finally {
            $this->restorer->unlock();
        }
    }

    private function rollbackStep(array $update, float $seconds): void
    {
        $updateId = (int)$update['id'];
        $backup = $this->getBackup((int)$update['backup_id']);
        $dumpAbs = $this->rootDir . '/' . ltrim((string)$backup['db_dump_path'], '/');

        if ($update['next_step'] === 'rollback_load') {
            $state = $this->restorer->state();
            if ($state === null || (int)$state['update_id'] !== $updateId) {
                $hasDump = (string)$backup['db_dump_path'] !== '' && is_file($dumpAbs);
                $this->restorer->begin($updateId, $hasDump ? $dumpAbs : null);
                $this->logUpdate($updateId, $hasDump
                    ? 'Reading the database backup ' . basename($dumpAbs) . '. The live data is not touched yet.'
                    : 'This backup has no database file: only the code will be restored.');
            }
            if ($this->restorer->load($dumpAbs, microtime(true) + $seconds)) {
                $totals = $this->restorer->totals();
                if ($totals['tables'] > 0) {
                    $this->logUpdate($updateId, 'Database backup read and counted: '
                        . $totals['rows'] . ' rows in ' . $totals['tables'] . ' tables.');
                }
                $this->setRollbackProgress($updateId, 'rollback_finish', 85);
            } else {
                $this->setRollbackProgress($updateId, 'rollback_load', 5 + (int)($this->restorer->percentLoaded() * 0.8));
            }
            return;
        }

        $state = $this->restorer->state();
        if ($state === null || (int)$state['update_id'] !== $updateId) {
            throw new RuntimeException('The prepared database copy is missing. Start the rollback again.');
        }
        if (!$this->restorer->isSwapped()) {
            // The dump predates rows written since the backup was taken —
            // carry the updater's own history over, so the restore does
            // not erase update/backup records (or this very run's log).
            $this->logUpdate($updateId, 'Exchanging the database tables ...');
            foreach (['system_update_backups', 'system_updates'] as $table) {
                $loaded = $this->restorer->loadedTable($table);
                if ($loaded !== null) {
                    $this->reinstateHistoryRows($loaded, $this->pdo->query("SELECT * FROM `{$table}`")->fetchAll());
                }
            }
        }
        $this->restorer->swap();
        if ($this->restorer->totals()['tables'] > 0) {
            $this->logUpdate($updateId, 'Database restored; update/backup history preserved.');
        }

        $this->pdo->prepare("
            UPDATE system_update_backups SET status = 'restored', restored_at = NOW() WHERE id = :id
        ")->execute([':id' => (int)$backup['id']]);
        $manual = $update['update_type'] === 'rollback';
        if ($manual) {
            // No admin id: that account may not exist in the restored data.
            upsertSystemSetting($this->pdo, 'app_current_commit', (string)$backup['commit_hash']);
        }

        // Last, because afterwards the older code answers the requests.
        $this->restoreFiles($backup, $updateId);
        $this->pdo->prepare("
            UPDATE system_updates
            SET status = :st, progress = 100, next_step = NULL, finished_at = NOW()
            WHERE id = :id
        ")->execute([':st' => $manual ? 'success' : 'rolled_back', ':id' => $updateId]);
        $this->logUpdate($updateId, ($manual ? 'Rollback' : 'Automatic rollback') . ' to backup "'
            . $backup['backup_name'] . '" completed.');

        $this->restorer->clear();
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        $this->releaseLock();
    }

    private function setRollbackProgress(int $updateId, string $nextStep, int $progress): void
    {
        $this->pdo->prepare("UPDATE system_updates SET next_step = :n, progress = :p WHERE id = :id")
            ->execute([':n' => $nextStep, ':p' => $progress, ':id' => $updateId]);
    }

    /**
     * Before the exchange an error costs nothing: remove the copy and say
     * so. After it, the rollback stays open so that it can be continued.
     */
    private function rollbackStepFailed(array $update, Throwable $e): void
    {
        $updateId = (int)$update['id'];
        $this->safeLog($updateId, 'ERROR during rollback: ' . $e->getMessage());
        try {
            if ($this->restorer->isSwapped()) {
                $this->safeLog($updateId, 'The rollback is not finished yet: press "Continue Rollback".');
                return;
            }
            $this->restorer->abort();
            $this->safeLog($updateId, 'The live database was not changed.');
        } catch (Throwable $ae) {
            $this->safeLog($updateId, 'Clean-up after the failed rollback: ' . $ae->getMessage());
        }
        try {
            $this->pdo->prepare("
                UPDATE system_updates
                SET status = 'failed', next_step = NULL, finished_at = NOW(),
                    error_message = CONCAT(COALESCE(CONCAT(error_message, ' | '), ''), :e)
                WHERE id = :id
            ")->execute([
                ':e' => 'Rollback failed, the live database was not changed: ' . substr($e->getMessage(), 0, 4000),
                ':id' => $updateId,
            ]);
        } catch (Throwable $se) {
            $this->writeLogFile($updateId, 'CRITICAL: could not mark this rollback as failed: ' . $se->getMessage());
        }
        $this->releaseLock();
    }

    /**
     * Automatic rollback of a failed update, in the request that failed.
     * If the web server cuts it off, it is an unfinished rollback like
     * any other and the page offers to continue it.
     */
    private function rollBackFailedUpdate(array $update, Throwable $cause): void
    {
        $updateId = (int)$update['id'];
        $this->pdo->prepare("UPDATE system_updates SET next_step = 'rollback_load', error_message = :e WHERE id = :id")
            ->execute([':e' => substr($cause->getMessage(), 0, 5000), ':id' => $updateId]);
        try {
            do {
                $state = $this->continueRollback($updateId);
                if (!empty($state['busy'])) {
                    throw new RuntimeException('Another rollback is running.');
                }
            } while ($state['status'] === 'running');
        } catch (Throwable $e) {
            // The database could not be put back. Its live tables are as
            // the update left them; the previous code still has to return.
            if (!$this->restorer->isSwapped()) {
                $this->restoreFiles($this->getBackup((int)$update['backup_id']), $updateId);
            }
            throw $e;
        }
    }

    // ------------------------------------------------------------------
    // Restoring the code
    // ------------------------------------------------------------------

    /** Refuse an unusable backup before anything has been changed. */
    private function assertBackupUsable(array $backup): void
    {
        $zip = $this->openBackupArchive($backup);
        $problems = $this->filesToRestore($zip)['problems'];
        $zip->close();
        if ($problems !== []) {
            throw new RuntimeException('Rollback not started — the PHP user cannot write ' . count($problems)
                . ' file(s): ' . implode('; ', array_slice($problems, 0, 10)) . '. Nothing was changed.');
        }
        $dumpAbs = $this->rootDir . '/' . ltrim((string)$backup['db_dump_path'], '/');
        if ((string)$backup['db_dump_path'] !== '' && is_file($dumpAbs)) {
            DatabaseRestorer::assertUsableDump($dumpAbs);
        }
    }

    private function openBackupArchive(array $backup): ZipArchive
    {
        $zipAbs = $this->rootDir . '/' . ltrim((string)$backup['files_path'], '/');
        if (!is_file($zipAbs)) {
            throw new RuntimeException('Backup archive is missing on disk: ' . (string)$backup['files_path']);
        }
        $zip = new ZipArchive();
        if ($zip->open($zipAbs) !== true) {
            throw new RuntimeException('Backup archive is corrupted (cannot open zip).');
        }
        return $zip;
    }

    /**
     * Compare the archive with the live tree.
     *
     * @return array{changed:array<string,int>, identical:int, problems:string[]}
     *   changed — relative path => index in the archive
     */
    private function filesToRestore(ZipArchive $zip): array
    {
        $changed = [];
        $identical = 0;
        $problems = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $entry = (string)($stat['name'] ?? '');
            if ($entry === '' || str_ends_with($entry, '/') || !$this->isSafeRelativePath($entry)
                || $this->isProtectedPath($entry)) {
                continue;
            }
            $target = $this->rootDir . '/' . $entry;
            if (is_file($target) && filesize($target) === (int)$stat['size']
                && hexdec((string)hash_file('crc32b', $target)) === ((int)$stat['crc'] & 0xFFFFFFFF)) {
                $identical++;
                continue;
            }
            $changed[$entry] = $i;
            $dir = dirname($target);
            while (!is_dir($dir) && strlen($dir) > strlen($this->rootDir)) {
                $dir = dirname($dir);
            }
            if (!is_writable($dir)) {
                $problems[] = $entry . ' (directory not writable: ' . $dir . ')';
            }
        }
        return ['changed' => $changed, 'identical' => $identical, 'problems' => $problems];
    }

    private function isSafeRelativePath(string $path): bool
    {
        return $path !== '' && !str_contains($path, '..') && !str_contains($path, "\0") && !str_starts_with($path, '/');
    }

    /**
     * Put the backed-up code back and set newer files aside. The
     * updater's own files come last: the moment the older updater is in
     * place, an interrupted rollback can no longer be continued.
     */
    private function restoreFiles(array $backup, int $updateId): void
    {
        $zip = $this->openBackupArchive($backup);
        try {
            $plan = $this->filesToRestore($zip);
            $newer = $this->filesAddedSince($zip, (int)$backup['id']);
            $aside = 'storage/rolled_back/' . $updateId;
            $failed = [];
            $kept = [];
            foreach ([false, true] as $own) {
                $isTurn = static fn(string $path): bool => in_array($path, self::RESTORE_LAST, true) === $own;
                foreach (array_filter($plan['changed'], $isTurn, ARRAY_FILTER_USE_KEY) as $path => $index) {
                    if (!$this->writeRestoredFile($path, $zip->getFromIndex($index))) {
                        $failed[] = $path;
                    }
                }
                if ($failed !== []) {
                    throw new RuntimeException(count($failed) . ' file(s) could not be restored: '
                        . implode(', ', array_slice($failed, 0, 10)));
                }
                foreach (array_filter($newer, $isTurn) as $path) {
                    $target = $this->rootDir . '/' . $aside . '/' . $path;
                    if (!(is_dir(dirname($target)) || @mkdir(dirname($target), 0755, true))
                        || !@rename($this->rootDir . '/' . $path, $target)) {
                        $kept[] = $path;
                    }
                }
            }
        } finally {
            $zip->close();
        }
        $this->logUpdate($updateId, 'Files restored: ' . count($plan['changed'])
            . ', already the same: ' . $plan['identical']
            . ', newer files moved to ' . $aside . ': ' . (count($newer) - count($kept)) . '.');
        if ($kept !== []) {
            $this->logUpdate($updateId, 'Newer files that could not be moved: ' . implode(', ', $kept));
        }
    }

    private function writeRestoredFile(string $path, string|false $content): bool
    {
        $target = $this->rootDir . '/' . $path;
        if (!is_dir(dirname($target))) {
            @mkdir(dirname($target), 0755, true);
        }
        $tmp = $target . '.updater_tmp';
        if ($content === false || @file_put_contents($tmp, $content) !== strlen($content) || !@rename($tmp, $target)) {
            @unlink($tmp);
            return false;
        }
        @chmod($target, 0644);
        return true;
    }

    /**
     * Files that an update added after this backup do not belong to the
     * restored version: its pages would still open, and its migrations
     * would run again with the next update. Only files recorded as added
     * by an update count, and they are moved, never deleted.
     *
     * @return string[] relative paths
     */
    private function filesAddedSince(ZipArchive $zip, int $backupId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT changed_files FROM system_updates WHERE update_type = 'update' AND backup_id >= :b
        ");
        $stmt->execute([':b' => $backupId]);
        $newer = [];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $json) {
            foreach (json_decode((string)$json, true) ?: [] as $file) {
                $path = (string)($file['filename'] ?? '');
                if (in_array($file['status'] ?? '', ['added', 'renamed', 'copied'], true)
                    && $this->isSafeRelativePath($path) && !$this->isProtectedPath($path)
                    && $zip->locateName($path) === false && is_file($this->rootDir . '/' . $path)) {
                    $newer[$path] = $path;
                }
            }
        }
        return array_values($newer);
    }

    /**
     * Upsert pre-restore history rows into the loaded copy of their table
     * (by explicit id). Columns are intersected with the restored schema
     * so restoring an older schema can never make this throw.
     *
     * @param array<int,array<string,mixed>> $rows
     */
    private function reinstateHistoryRows(string $table, array $rows): void
    {
        if ($rows === [] || preg_match('/^[a-z_]+$/', $table) !== 1) {
            return;
        }
        try {
            $columns = $this->pdo->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_COLUMN);
        } catch (Throwable) {
            return;
        }
        $columnSet = array_flip(array_map('strval', $columns));

        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach ($rows as $row) {
                $data = array_intersect_key($row, $columnSet);
                if ($data === [] || !isset($data['id'])) {
                    continue;
                }
                $cols = array_keys($data);
                $colSql = implode(',', array_map(static fn(string $c): string => "`{$c}`", $cols));
                $placeholders = implode(',', array_map(static fn(string $c): string => ':' . $c, $cols));
                $updates = implode(',', array_map(
                    static fn(string $c): string => "`{$c}` = VALUES(`{$c}`)",
                    array_diff($cols, ['id'])
                ));
                $sql = "INSERT INTO `{$table}` ({$colSql}) VALUES ({$placeholders})"
                    . ($updates !== '' ? " ON DUPLICATE KEY UPDATE {$updates}" : '');
                try {
                    $stmt = $this->pdo->prepare($sql);
                    foreach ($data as $col => $value) {
                        $stmt->bindValue(':' . $col, $value);
                    }
                    $stmt->execute();
                } catch (Throwable) {
                    // A single unrestorable row must never break the rollback.
                }
            }
        } finally {
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    // ------------------------------------------------------------------
    // Database dump (pure PHP — no shell dependency); see DatabaseRestorer
    // ------------------------------------------------------------------

    private function dumpDatabase(string $dumpPath): int
    {
        $fh = fopen($dumpPath, 'wb');
        if ($fh === false) {
            throw new RuntimeException('Cannot create the database dump file.');
        }
        fwrite($fh, "-- Krishna Review System database backup\n");
        fwrite($fh, "-- Generated: " . date('Y-m-d H:i:s') . "\n");
        fwrite($fh, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");

        $tables = $this->pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM);
        $count = 0;
        foreach ($tables as $row) {
            $table = (string)$row[0];
            $type = (string)($row[1] ?? 'BASE TABLE');
            if ($type !== 'BASE TABLE' || DatabaseRestorer::isWorkTable($table)) {
                continue; // skip views and the tables of an unfinished rollback
            }
            $quoted = '`' . str_replace('`', '``', $table) . '`';
            $create = $this->pdo->query("SHOW CREATE TABLE {$quoted}")->fetch(PDO::FETCH_NUM);
            fwrite($fh, "DROP TABLE IF EXISTS {$quoted};\n");
            fwrite($fh, (string)$create[1] . ";\n\n");

            $this->pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
            $stmt = $this->pdo->query("SELECT * FROM {$quoted}");
            while ($dataRow = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $values = [];
                foreach ($dataRow as $value) {
                    if ($value === null) {
                        $values[] = 'NULL';
                    } else {
                        // Escape newlines so every statement ends with ";\n"
                        // and the restore parser can split on it safely.
                        $q = $this->pdo->quote((string)$value);
                        $values[] = str_replace(["\r", "\n"], ['\\r', '\\n'], $q);
                    }
                }
                fwrite($fh, "INSERT INTO {$quoted} VALUES (" . implode(',', $values) . ");\n");
            }
            $stmt->closeCursor();
            $this->pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
            fwrite($fh, "\n");
            $count++;
        }
        fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
        fclose($fh);
        return $count;
    }

    // ------------------------------------------------------------------
    // Migrations
    // ------------------------------------------------------------------

    /**
     * One-time baseline: mark every migration file already on disk as
     * applied — the production database is already current, so only
     * files added by future updates should ever execute. Guarded by a
     * settings flag so a later failed-then-retried update never
     * baselines its own (deployed but not yet applied) migrations away.
     */
    private function baselineMigrations(): void
    {
        if (getSystemSetting($this->pdo, 'updater_migrations_baselined', '') === '1') {
            return;
        }
        $stmt = $this->pdo->prepare("
            INSERT IGNORE INTO system_migrations (migration_file, applied_at) VALUES (:f, NOW())
        ");
        foreach ($this->listMigrationFiles() as $file) {
            $stmt->execute([':f' => $file]);
        }
        upsertSystemSetting($this->pdo, 'updater_migrations_baselined', '1', 'bool');
    }

    /** @return string[] applied file names */
    private function runPendingMigrations(int $updateId): array
    {
        $appliedRows = $this->pdo->query('SELECT migration_file FROM system_migrations')->fetchAll(PDO::FETCH_COLUMN);
        $appliedSet = array_flip(array_map('strval', $appliedRows));

        $applied = [];
        foreach ($this->listMigrationFiles() as $file) {
            if (isset($appliedSet[$file])) {
                continue;
            }
            $path = $this->rootDir . '/database/migrations/' . $file;
            $sql = (string)file_get_contents($path);
            $this->logUpdate($updateId, 'Running migration: ' . $file);
            foreach ($this->splitSqlStatements($sql) as $statement) {
                $this->runSqlStatement($statement);
            }
            $this->pdo->prepare("
                INSERT INTO system_migrations (migration_file, applied_at, update_id) VALUES (:f, NOW(), :u)
            ")->execute([':f' => $file, ':u' => $updateId]);
            $applied[] = $file;
        }
        return $applied;
    }

    /**
     * Run one migration statement and leave the connection clean.
     *
     * PDO::exec() sends the query but never reads a result set back, so a
     * statement that returns rows — a SELECT guard, or EXECUTE of a
     * prepared SELECT — leaves that result sitting on the wire. Every
     * later query on the same connection then fails with "Commands out of
     * sync", *including* the logging and the status update that would have
     * reported the failure. The update is then stuck as "running" with an
     * empty log and a lock nobody released. query() + closeCursor() is the
     * documented way to free the connection again.
     */
    private function runSqlStatement(string $statement): void
    {
        $stmt = $this->pdo->query($statement);
        if (!$stmt instanceof PDOStatement) {
            return;
        }
        try {
            // Stored procedures and multi-result statements can return
            // more than one set; all of them have to go.
            while ($stmt->nextRowset()) {
                // drain
            }
        } catch (Throwable) {
            // nextRowset() throws for statements that have no rowset at
            // all. Nothing to drain in that case.
        }
        $stmt->closeCursor();
    }

    /** @return string[] sorted migration file names */
    private function listMigrationFiles(): array
    {
        $dir = $this->rootDir . '/database/migrations';
        if (!is_dir($dir)) {
            return [];
        }
        $files = array_values(array_filter(
            scandir($dir) ?: [],
            static fn(string $f): bool => (bool)preg_match('/^[\w.-]+\.sql$/i', $f)
        ));
        sort($files, SORT_STRING);
        return $files;
    }

    /** @return string[] */
    private function splitSqlStatements(string $sql): array
    {
        // Strip line comments, then split on ";" outside quoted strings.
        $lines = preg_split('/\r?\n/', $sql) ?: [];
        $clean = [];
        foreach ($lines as $line) {
            if (str_starts_with(ltrim($line), '--') || str_starts_with(ltrim($line), '#')) {
                continue;
            }
            $clean[] = $line;
        }
        $sql = implode("\n", $clean);

        $statements = [];
        $buffer = '';
        $inString = false;
        $stringChar = '';
        $len = strlen($sql);
        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            if ($inString) {
                $buffer .= $ch;
                if ($ch === '\\') {
                    if ($i + 1 < $len) {
                        $buffer .= $sql[++$i];
                    }
                } elseif ($ch === $stringChar) {
                    $inString = false;
                }
                continue;
            }
            if ($ch === "'" || $ch === '"' || $ch === '`') {
                $inString = true;
                $stringChar = $ch;
                $buffer .= $ch;
                continue;
            }
            if ($ch === ';') {
                $trimmed = trim($buffer);
                if ($trimmed !== '') {
                    $statements[] = $trimmed;
                }
                $buffer = '';
                continue;
            }
            $buffer .= $ch;
        }
        $trimmed = trim($buffer);
        if ($trimmed !== '') {
            $statements[] = $trimmed;
        }
        return $statements;
    }

    // ------------------------------------------------------------------
    // History / accessors
    // ------------------------------------------------------------------

    public function getUpdate(int $updateId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM system_updates WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $updateId]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new RuntimeException('Update record not found.');
        }
        return $row;
    }

    public function getBackup(int $backupId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT * FROM system_update_backups WHERE id = :id AND status <> 'deleted' LIMIT 1
        ");
        $stmt->execute([':id' => $backupId]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new RuntimeException('Backup record not found.');
        }
        return $row;
    }

    public function getUpdateHistory(int $limit = 20): array
    {
        $limit = max(1, min(100, $limit));
        return $this->pdo->query("
            SELECT u.*, b.backup_name
            FROM system_updates u
            LEFT JOIN system_update_backups b ON b.id = u.backup_id
            ORDER BY u.id DESC
            LIMIT {$limit}
        ")->fetchAll();
    }

    public function getBackupHistory(int $limit = 20): array
    {
        $limit = max(1, min(100, $limit));
        return $this->pdo->query("
            SELECT * FROM system_update_backups
            WHERE status <> 'deleted'
            ORDER BY id DESC
            LIMIT {$limit}
        ")->fetchAll();
    }

    public function updaterTablesExist(): bool
    {
        try {
            $this->pdo->query('SELECT 1 FROM system_updates LIMIT 1');
            $this->pdo->query('SELECT 1 FROM system_update_backups LIMIT 1');
            $this->pdo->query('SELECT 1 FROM system_migrations LIMIT 1');
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * One-time installer for the updater's own tables so the module can
     * be enabled from the UI without shell access to run the migration.
     */
    public function installUpdaterTables(): void
    {
        $file = $this->rootDir . '/database/migrations/2026_08_04_github_auto_update_system.sql';
        if (!is_file($file)) {
            throw new RuntimeException('Updater migration file is missing: database/migrations/2026_08_04_github_auto_update_system.sql');
        }
        foreach ($this->splitSqlStatements((string)file_get_contents($file)) as $statement) {
            $this->runSqlStatement($statement);
        }
        // The freshly installed schema matches the migrations on disk, so
        // baseline them all — only future migration files should run.
        $this->baselineMigrations();
    }

    // ------------------------------------------------------------------
    // Lock handling
    // ------------------------------------------------------------------

    private function lockPath(): string
    {
        return $this->rootDir . '/storage/.update_lock';
    }

    private function acquireLock(): void
    {
        $path = $this->lockPath();
        if (is_file($path)) {
            $age = time() - (int)filemtime($path);
            if ($age < self::LOCK_STALE_SECONDS) {
                throw new RuntimeException('Another update is already in progress. Try again in a few minutes.');
            }
            @unlink($path); // stale lock from a crashed run
        }
        $this->settleAbandonedRollback();
        if (@file_put_contents($path, (string)getmypid(), LOCK_EX) === false) {
            throw new RuntimeException('Cannot create the update lock file (storage/ not writable?).');
        }
        // We hold the lock now, so anything else still marked "running"
        // from before the stale window is dead and can be closed out.
        $this->closeOrphanedUpdates();
    }

    /**
     * Before starting something new: a rollback that nobody continued.
     * While it was only copying, the live site was never touched and the
     * copy can go. Past that point it has to be finished first.
     */
    private function settleAbandonedRollback(): void
    {
        $open = $this->getUnfinishedRollback();
        if ($open !== null && ($open['update_type'] === 'update' || $this->restorer->isSwapped())) {
            throw new RuntimeException('Rollback #' . $open['id'] . ' is not finished yet. Press "Continue Rollback" first.');
        }
        if (!$this->restorer->tryLock()) {
            throw new RuntimeException('A rollback is still running. Try again in a few minutes.');
        }
        try {
            if ($this->restorer->isSwapped()) {
                $this->restorer->swap(); // only tidying up is left
                $this->restorer->clear();
            } else {
                $this->restorer->abort();
            }
            if ($open !== null) {
                $this->pdo->prepare("
                    UPDATE system_updates
                    SET status = 'failed', next_step = NULL, finished_at = NOW(),
                        error_message = 'Interrupted and not continued. The live site was not changed.'
                    WHERE id = :id
                ")->execute([':id' => (int)$open['id']]);
            }
        } finally {
            $this->restorer->unlock();
        }
    }

    public function releaseLock(): void
    {
        @unlink($this->lockPath());
    }

    /**
     * A lock older than the stale window means its PHP process is gone.
     * Any update still marked "running" from that era is never going to
     * finish, so close it out instead of leaving the history claiming an
     * update is in progress forever. Best effort: this runs while
     * starting another update and must not block it.
     */
    private function closeOrphanedUpdates(): void
    {
        try {
            $this->pdo->prepare("
                UPDATE system_updates
                SET status = 'failed',
                    next_step = NULL,
                    finished_at = NOW(),
                    error_message = COALESCE(NULLIF(error_message, ''),
                        'Interrupted: the update process stopped without reporting a result. See storage/logs/update.log.')
                WHERE status = 'running'
                  AND started_at < DATE_SUB(NOW(), INTERVAL " . (int)(self::LOCK_STALE_SECONDS / 60) . " MINUTE)
            ")->execute();
        } catch (Throwable) {
            // History tidying is never worth failing a new update over.
        }
    }

    // ------------------------------------------------------------------
    // GitHub HTTP client
    // ------------------------------------------------------------------

    private function apiGet(string $path, bool $allowNotFound = false): ?array
    {
        $cfg = $this->getConfig();
        $ch = curl_init(self::API_BASE . $path);
        $headers = [
            'Accept: application/vnd.github+json',
            'X-GitHub-Api-Version: 2022-11-28',
            'User-Agent: ' . self::USER_AGENT,
        ];
        if ($cfg['token'] !== '') {
            $headers[] = 'Authorization: Bearer ' . $cfg['token'];
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => self::HTTP_TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            throw new RuntimeException('GitHub API request failed: ' . ($err ?: 'network error'));
        }
        if ($status === 404 && $allowNotFound) {
            return null;
        }
        if ($status === 401 || $status === 403) {
            throw new RuntimeException('GitHub rejected the request (HTTP ' . $status . '). Check the access token and its repository permissions.');
        }
        if ($status === 404) {
            throw new RuntimeException('GitHub returned 404 — repository or branch not found (private repos need a valid token).');
        }
        if ($status >= 400) {
            throw new RuntimeException('GitHub API error (HTTP ' . $status . ').');
        }
        $decoded = json_decode((string)$body, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('GitHub API returned an unreadable response.');
        }
        return $decoded;
    }

    private function fetchRemoteVersion(string $repo, string $ref): ?string
    {
        $data = $this->apiGet("/repos/{$repo}/contents/VERSION?ref=" . rawurlencode($ref), true);
        if (is_array($data) && ($data['encoding'] ?? '') === 'base64' && !empty($data['content'])) {
            $decoded = base64_decode((string)$data['content'], true);
            if ($decoded !== false && trim($decoded) !== '') {
                return trim($decoded);
            }
        }
        return null;
    }

    private function downloadZipball(string $repo, string $ref, string $destination): void
    {
        $cfg = $this->getConfig();
        $fh = fopen($destination, 'wb');
        if ($fh === false) {
            throw new RuntimeException('Cannot create the download file (storage/updates not writable?).');
        }
        $ch = curl_init(self::API_BASE . "/repos/{$repo}/zipball/" . rawurlencode($ref));
        $headers = [
            'Accept: application/vnd.github+json',
            'X-GitHub-Api-Version: 2022-11-28',
            'User-Agent: ' . self::USER_AGENT,
        ];
        if ($cfg['token'] !== '') {
            $headers[] = 'Authorization: Bearer ' . $cfg['token'];
        }
        curl_setopt_array($ch, [
            CURLOPT_FILE => $fh,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_TIMEOUT => self::DOWNLOAD_TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $ok = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        fclose($fh);

        if ($ok === false || $status >= 400) {
            @unlink($destination);
            throw new RuntimeException('Release download failed (HTTP ' . $status . ($err !== '' ? ', ' . $err : '') . ').');
        }
    }

    // ------------------------------------------------------------------
    // Filesystem helpers
    // ------------------------------------------------------------------

    private function isProtectedPath(string $relative): bool
    {
        $relative = ltrim(str_replace('\\', '/', $relative), '/');
        foreach (self::PROTECTED_PATHS as $protected) {
            if (str_ends_with($protected, '/')) {
                if (str_starts_with($relative . '/', $protected)) {
                    return true;
                }
            } elseif ($relative === $protected) {
                return true;
            }
        }
        return false;
    }

    /** Backups skip protected runtime data too (uploads/storage stay in place). */
    private function isBackupExcluded(string $relative): bool
    {
        return $this->isProtectedPath($relative);
    }

    private function zipDirectory(string $sourceDir, string $zipPath): int
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Cannot create the backup archive.');
        }
        $count = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sourceDir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($iterator as $file) {
            /** @var SplFileInfo $file */
            if (!$file->isFile()) {
                continue;
            }
            $relative = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($sourceDir))), '/');
            if ($relative === '' || $this->isBackupExcluded($relative)) {
                continue;
            }
            $zip->addFile($file->getPathname(), $relative);
            $count++;
        }
        if (!$zip->close()) {
            throw new RuntimeException('Failed to finish writing the backup archive.');
        }
        return $count;
    }

    private function findReleaseRoot(string $stagingDir): string
    {
        // GitHub zipballs wrap everything in a single "owner-repo-sha" folder.
        $entries = array_values(array_filter(
            scandir($stagingDir) ?: [],
            static fn(string $e): bool => $e !== '.' && $e !== '..'
        ));
        if (count($entries) === 1 && is_dir($stagingDir . '/' . $entries[0])) {
            return $stagingDir . '/' . $entries[0];
        }
        return $stagingDir;
    }

    /** @return array{checked:int,reason:string} */
    private function lintStagedPhpFiles(string $releaseRoot): array
    {
        if (!function_exists('exec')) {
            return ['checked' => 0, 'reason' => 'exec() disabled on this server'];
        }
        $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
        if (in_array('exec', $disabled, true)) {
            return ['checked' => 0, 'reason' => 'exec() disabled on this server'];
        }
        $phpBinary = defined('PHP_BINARY') && PHP_BINARY !== '' ? PHP_BINARY : 'php';
        @exec(escapeshellarg($phpBinary) . ' -v 2>&1', $probe, $probeCode);
        if ($probeCode !== 0) {
            return ['checked' => 0, 'reason' => 'php CLI not available'];
        }

        $checked = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($releaseRoot, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            /** @var SplFileInfo $file */
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
                continue;
            }
            $output = [];
            $code = 0;
            @exec(escapeshellarg($phpBinary) . ' -l ' . escapeshellarg($file->getPathname()) . ' 2>&1', $output, $code);
            if ($code !== 0) {
                $relative = ltrim(substr($file->getPathname(), strlen($releaseRoot)), '/');
                throw new RuntimeException('Syntax error in release file ' . $relative . ': ' . implode(' ', $output));
            }
            $checked++;
        }
        return ['checked' => $checked, 'reason' => ''];
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            /** @var SplFileInfo $item */
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }

    private function clearDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === '.gitkeep') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) ? $this->removeDirectory($path) : @unlink($path);
        }
    }

    public function cleanupStaging(): void
    {
        foreach (scandir($this->updatesDir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === '.gitkeep') {
                continue;
            }
            $path = $this->updatesDir . '/' . $entry;
            is_dir($path) ? $this->removeDirectory($path) : @unlink($path);
        }
    }

    private function pruneOldBackups(): void
    {
        $keep = max(3, (int)getSystemSetting($this->pdo, 'updater_keep_backups', (string)self::KEEP_BACKUPS_DEFAULT));
        $rows = $this->pdo->query("
            SELECT id, files_path, db_dump_path FROM system_update_backups
            WHERE status <> 'deleted'
            ORDER BY id DESC
        ")->fetchAll();
        $inUse = (int)($this->getUnfinishedRollback()['backup_id'] ?? 0);
        foreach (array_slice($rows, $keep) as $row) {
            if ((int)$row['id'] === $inUse) {
                continue;
            }
            foreach (['files_path', 'db_dump_path'] as $key) {
                if (!empty($row[$key])) {
                    $abs = $this->rootDir . '/' . ltrim((string)$row[$key], '/');
                    if (is_file($abs)) {
                        @unlink($abs);
                    }
                }
            }
            $this->pdo->prepare("UPDATE system_update_backups SET status = 'deleted' WHERE id = :id")
                ->execute([':id' => (int)$row['id']]);
        }
    }

    // ------------------------------------------------------------------
    // Logging
    // ------------------------------------------------------------------

    /**
     * The file line is written first and the database row second, so a
     * broken connection costs the admin-panel log but never the on-disk
     * one — the only copy that survives a failure bad enough to take the
     * database with it.
     */
    private function logUpdate(int $updateId, string $message): void
    {
        $line = '[' . date('Y-m-d H:i:s') . '] ' . $message;
        $this->writeLogFile($updateId, $message);
        $stmt = $this->pdo->prepare("
            UPDATE system_updates
            SET log_text = CONCAT(COALESCE(log_text, ''), :line)
            WHERE id = :id
        ");
        $stmt->execute([':line' => $line . "\n", ':id' => $updateId]);
    }

    private function writeLogFile(int $updateId, string $message): void
    {
        @file_put_contents(
            $this->logFile,
            '[update #' . $updateId . '] [' . date('Y-m-d H:i:s') . '] ' . $message . "\n",
            FILE_APPEND | LOCK_EX
        );
    }

    private function humanBytes(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 1) . ' MB';
        }
        if ($bytes >= 1024) {
            return round($bytes / 1024, 1) . ' KB';
        }
        return $bytes . ' B';
    }
}
