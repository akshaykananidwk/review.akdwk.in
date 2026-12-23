<?php
declare(strict_types=1);

/** Admin > Reports: naming the source of a visit, periods and Google. No database needed. */

require_once TestRunner::path('app/config/config.php');
require_once TestRunner::path('app/services/ReportService.php');
require_once TestRunner::path('app/services/SearchConsoleService.php');
require_once TestRunner::path('app/views/admin/partials/report_helpers.php');

$from = static function (string $referrer, string $query = ''): string {
    parse_str($query, $q);
    $c = VisitService::classify($referrer, $q, 'review.akdwk.in');
    return $c === null ? 'same site' : $c['source'] . ($c['detail'] !== null ? ' / ' . $c['detail'] : '');
};
foreach ([
    ['', '', 'Direct / unknown'],
    ['https://review.akdwk.in/register.php', '', 'same site'],
    ['https://www.google.com/', '', 'Google search'],
    ['https://www.google.co.in/', '', 'Google search'],
    ['android-app://com.google.android.googlequicksearchbox/', '', 'Google search'],
    ['https://notgoogle.com/', '', 'Other website / notgoogle.com'],
    ['https://www.bing.com/', '', 'Other search'],
    ['https://l.facebook.com/l.php?u=x', '', 'Facebook'],
    ['https://l.instagram.com/', '', 'Instagram'],
    ['android-app://com.whatsapp/', '', 'WhatsApp'],
    ['https://chatgpt.com/', '', 'AI assistants'],
    ['https://gemini.google.com/', '', 'AI assistants'],
    ['https://mail.google.com/', '', 'Email'],
    ['https://earn.akdwk.in/', '', 'Our other websites / earn.akdwk.in'],
    ['https://www.justdial.com/x', '', 'Other website / justdial.com'],
    ['', 'utm_source=whatsapp', 'WhatsApp'],
    ['', 'utm_source=GBP', 'Google Business Profile'],
    ['', 'utm_source=pamphlet&utm_campaign=Diwali+2026', 'Other link / diwali 2026'],
    ['https://www.google.com/', 'gclid=abc', 'Google Ads'],
    ['', 'utm_source=fb&utm_medium=paid_social', 'Facebook / Instagram ads / fb'],
    ['https://www.google.com/', 'ref=AK12', 'AK Earn partner'],
    ['', 'fbclid=1', 'Facebook'],
    ['', 'utm_source=whatsapp&utm_campaign=raju@x.com', 'WhatsApp'],
    ['', 'utm_source=whatsapp&utm_campaign=9876543210', 'WhatsApp'],
] as [$referrer, $query, $expected]) {
    TestRunner::same("source: {$referrer} {$query}", $expected, $from($referrer, $query));
}

// Periods. Without a database only "all" needs one.
$report = new ReportService((new ReflectionClass(PDO::class))->newInstanceWithoutConstructor(), new DateTimeImmutable('2026-12-24 15:30:00'));
$dates = static function (string $key, string $a = '', string $b = '') use ($report): string {
    $p = $report->period($key, $a, $b);
    return $p['from']->format('Y-m-d') . ' ' . $p['to']->format('Y-m-d') . ' / ' . $p['before_from']->format('Y-m-d') . ' ' . $p['before_to']->format('Y-m-d H:i');
};
TestRunner::same('today, compared with yesterday until the same time', '2026-12-24 2026-12-25 / 2026-12-23 2026-12-23 15:30', $dates('today'));
TestRunner::same('yesterday is a full day', '2026-12-23 2026-12-24 / 2026-12-22 2026-12-23 00:00', $dates('yesterday'));
TestRunner::same('the week is seven days with today', '2026-12-18 2026-12-25 / 2026-12-11 2026-12-17 15:30', $dates('week'));
TestRunner::same('30 days', '2026-11-25 2026-12-25 / 2026-10-26 2026-11-24 15:30', $dates('30days'));
TestRunner::same('this month', '2026-12-01 2026-12-25 / 2026-11-07 2026-11-30 15:30', $dates('month'));
TestRunner::same('last month', '2026-11-01 2026-12-01 / 2026-10-02 2026-11-01 00:00', $dates('last_month'));
TestRunner::same('this year', '2026-01-01', $report->period('year')['from']->format('Y-m-d'));
TestRunner::same('own dates include the last day', '2026-12-01 2026-12-11 / 2026-11-21 2026-12-01 00:00', $dates('custom', '2026-12-01', '2026-12-10'));
TestRunner::same('own dates the wrong way round', '2026-12-01 2026-12-11 / 2026-11-21 2026-12-01 00:00', $dates('custom', '2026-12-10', '2026-12-01'));
TestRunner::same('no date in the future', '2026-12-24', $report->period('custom', '2026-12-20', '2030-01-01')['to']->modify('-1 day')->format('Y-m-d'));
TestRunner::same('nonsense falls back to 30 days', '30days', $report->period("x' OR 1")['key']);

// What the owner is told
$source = static fn(int $visitors, int $form, int $joined, int $paid = 0): array => ['visitors' => $visitors, 'views' => $visitors, 'form' => $form, 'joined' => $joined, 'paid' => $paid, 'income' => 0];
$noScans = ['steps' => ['people' => 0, 'rated' => 0, 'happy' => 0, 'google' => 0]];
$titles = static fn(array $sources, array $qr, array $call): string => implode(' | ', array_column(ReportService::advice(['sources' => $sources], $qr, $call), 'title'));
TestRunner::ok('the best source comes first', str_starts_with($titles(['WhatsApp' => $source(100, 30, 8), 'Instagram' => $source(500, 40, 10)], $noScans, []), 'સૌથી સારું પરિણામ: WhatsApp'));
TestRunner::ok('a source that pays beats one that only registers', str_starts_with($titles(['WhatsApp' => $source(100, 30, 8), 'Google search' => $source(500, 40, 3, 3)], $noScans, []), 'સૌથી સારું પરિણામ: Google search'));
TestRunner::ok('visitors but no sign-ups is said', str_contains($titles(['Facebook' => $source(80, 5, 0)], $noScans, []), 'કોઈ જોડાતું નથી'));
TestRunner::ok('three visitors are no basis for advice', !str_contains($titles(['WhatsApp' => $source(3, 1, 1)], $noScans, []), 'સૌથી સારું'));
TestRunner::ok('an empty site gives no error', $titles([], $noScans, []) !== '');

// Small pieces
TestRunner::same('Indian figures', ['0', '999', '1,000', '12,34,567', '-1,200'], array_map('rnum', [0, 999, 1000, 1234567, -1200]));
TestRunner::same('nothing before, nothing to compare', '', rchange(5, null));
TestRunner::ok('a chart without any figures', str_contains(rcolumns('x', []), 'figure'));
TestRunner::ok('names are escaped in charts', !str_contains(rcolumns('x', [['label' => '<b>', 'value' => 1, 'tip' => '"><b>']]), '<b>'));

// Google
$q = static fn(string $n, int $c, int $i, float $p): array => ['name' => $n, 'clicks' => $c, 'impressions' => $i, 'position' => $p];
TestRunner::same('searches worth working on', ['low place', 'few clicks'], array_column(SearchConsoleService::chances([
    $q('already first', 50, 100, 1.1), $q('few clicks', 1, 100, 2.0), $q('low place', 5, 300, 12.0), $q('too rare', 0, 3, 12.0), $q('far away', 0, 500, 70.0),
]), 'name'));

$controller = TestRunner::source('app/controllers/AdminReportsController.php');
TestRunner::same('every way into the report needs the admin', 3, substr_count($controller, 'requireAdminLogin();'));
TestRunner::ok('saving the key checks the form token', str_contains(TestRunner::between($controller, 'public function saveGoogle', 'private function chosenPeriod'), 'csrfValidateToken('));
TestRunner::ok('the key is never sent to a page', !str_contains(TestRunner::source('app/views/admin/reports.php') . TestRunner::source('app/views/admin/reports_google.php'), 'private_key'));
$seen = TestRunner::source('public/seen.php');
TestRunner::ok('counting is limited and only for our own pages', str_contains($seen, "rateLimitHit('seen'") && str_contains($seen, 'HTTP_ORIGIN'));
TestRunner::ok('the privacy page says that visits are counted', str_contains(TestRunner::source('public/privacy.php'), 'Our own page count'));
TestRunner::ok('old visits are removed', str_contains(TestRunner::source('app/cron_jobs/CleanupJob.php'), 'DELETE FROM site_visits'));
