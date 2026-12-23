<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/admin_session_helper.php';
require_once __DIR__ . '/../helpers/audit_helper.php';
require_once __DIR__ . '/../helpers/csrf_helper.php';
require_once __DIR__ . '/../helpers/settings_helper.php';
require_once __DIR__ . '/../services/Logger.php';
require_once __DIR__ . '/../services/ReportService.php';
require_once __DIR__ . '/../services/SearchConsoleService.php';

/**
 * Admin > Reports: everything that happens on the website, on one page.
 *
 * The figures from Google are asked for by the page after it is shown,
 * so that a slow Google never holds up the rest.
 */
final class AdminReportsController
{
    public function index(): void
    {
        requireAdminLogin();
        $pdo = getPDO();
        $report = new ReportService($pdo, new DateTimeImmutable('now'));
        $period = $this->chosenPeriod($report);
        [$from, $to] = [$period['from'], $period['to']];

        $now = $report->headline($from, $to);
        $before = $period['before_from'] === null ? null : $report->headline($period['before_from'], $period['before_to']);
        $glance = $report->atAGlance();
        $timeline = $report->timeline($from, $to);
        $website = $report->website($from, $to);
        if ($before !== null && ($website['since'] === null || $website['since'] > $period['before_from'])) {
            unset($before['visitors']); // Nobody counted visitors then.
        }
        $qr = $report->qr($from, $to);
        $businesses = $report->businesses($from, $to);
        $money = $report->money($from, $to);
        $toCall = $report->toCall();
        $advice = ReportService::advice($website, $qr, $toCall);

        $googleEmail = (new SearchConsoleService($pdo))->email();
        $flash = (string)($_SESSION['report_flash'] ?? '');
        $flashError = (string)($_SESSION['report_error'] ?? '');
        unset($_SESSION['report_flash'], $_SESSION['report_error']);

        $systemName = getSystemSetting($pdo, 'system_name', APP_NAME);
        $csrfToken = csrfGenerateToken();
        $printNow = ($_GET['format'] ?? '') === 'print';

        require __DIR__ . '/../views/admin/reports.php';
    }

    /** The part with the figures from Google, as a piece of HTML. */
    public function google(): void
    {
        requireAdminLogin();
        session_write_close(); // The owner can go on clicking meanwhile.
        $pdo = getPDO();
        $period = $this->chosenPeriod(new ReportService($pdo, new DateTimeImmutable('now')));
        $google = null;
        $problem = '';
        try {
            $google = (new SearchConsoleService($pdo))->report(
                $period['from']->format('Y-m-d'),
                $period['to']->modify('-1 day')->format('Y-m-d')
            );
        } catch (SearchConsoleException $e) {
            $problem = $e->getMessage();
        } catch (Throwable $e) {
            Logger::error(Logger::CH_APP, 'Could not read Google Search Console', [], $e);
            $problem = 'Google ની માહિતી અત્યારે આવી નહીં. થોડી વાર પછી ફરી ખોલો.';
        }
        require __DIR__ . '/../views/admin/reports_google.php';
    }

    /** Save or remove the key for Google Search Console. */
    public function saveGoogle(): void
    {
        requireAdminLogin();
        $pdo = getPDO();
        $adminId = (int)$_SESSION['admin_id'];
        $service = new SearchConsoleService($pdo);
        try {
            if (!csrfValidateToken($_POST['csrf_token'] ?? null)) {
                throw new SearchConsoleException('પેજ બહુ વાર ખુલ્લું રહ્યું. ફરી એક વાર કરો.');
            }
            if (($_POST['action'] ?? '') === 'google_disconnect') {
                $service->removeKey();
                logAdminActivity($pdo, $adminId, 'SEARCH_CONSOLE_DISCONNECT', 'system_settings', null, 'Removed the Google Search Console key');
                $_SESSION['report_flash'] = 'Google નું જોડાણ કાઢી નાખ્યું.';
            } else {
                $file = $_FILES['google_key'] ?? null;
                if (!is_array($file) || ($file['error'] ?? 1) !== UPLOAD_ERR_OK || (int)$file['size'] > 20000) {
                    throw new SearchConsoleException('પહેલાં JSON ફાઈલ પસંદ કરો.');
                }
                $service->saveKey((string)file_get_contents((string)$file['tmp_name']), $adminId);
                logAdminActivity($pdo, $adminId, 'SEARCH_CONSOLE_CONNECT', 'system_settings', null, 'Saved a Google Search Console key');
                $_SESSION['report_flash'] = 'Key સચવાઈ ગઈ. Google ની માહિતી નીચે "Google search" માં દેખાશે.';
            }
        } catch (SearchConsoleException $e) {
            $_SESSION['report_error'] = $e->getMessage();
        }
        header('Location: ' . APP_URL . '/admin_reports.php#google', true, 303);
    }

    /** @return array<string,mixed> */
    private function chosenPeriod(ReportService $report): array
    {
        $text = static fn(string $k): string => is_string($_GET[$k] ?? null) ? $_GET[$k] : '';
        return $report->period($text('preset'), $text('from'), $text('to'));
    }
}
