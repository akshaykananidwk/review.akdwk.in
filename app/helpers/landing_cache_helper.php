<?php
declare(strict_types=1);

require_once __DIR__ . '/settings_helper.php';

/**
 * Cached counters for the public homepage.
 *
 * The homepage used to run two COUNT(*) queries over review_sessions on
 * every single visit — a table that gains a row for every QR scan, with
 * no upper bound. One of them wrapped the indexed column in DATE(),
 * which stops MySQL using the index at all, so both were full scans.
 * That work sat directly in front of the visitor as time-to-first-byte,
 * and it got slower the more successful the product became.
 *
 * The numbers are marketing counters, not a billing figure, so they do
 * not need to be accurate to the second. They are recomputed at most
 * once every ten minutes and served from system_settings in between.
 *
 * Fails soft in every direction: an unreadable cache recomputes, an
 * unwritable cache still returns live numbers, and a failed query
 * returns zeroes rather than breaking the page.
 */

const LANDING_COUNTER_TTL_SECONDS = 600;

/**
 * @return array{today:int, total:int, businesses:int, cached_at:int}
 */
function landingCounters(PDO $pdo): array
{
    $fallback = ['today' => 0, 'total' => 0, 'businesses' => 0, 'cached_at' => 0];

    try {
        $raw = (string)getSystemSetting($pdo, 'landing_counter_cache', '');
        if ($raw !== '') {
            $cached = json_decode($raw, true);
            if (is_array($cached)
                && isset($cached['cached_at'])
                && (time() - (int)$cached['cached_at']) < LANDING_COUNTER_TTL_SECONDS) {
                return [
                    'today' => (int)($cached['today'] ?? 0),
                    'total' => (int)($cached['total'] ?? 0),
                    'businesses' => (int)($cached['businesses'] ?? 0),
                    'cached_at' => (int)$cached['cached_at'],
                ];
            }
        }
    } catch (Throwable) {
        // Unreadable cache is not an error; fall through and recompute.
    }

    $fresh = landingCountersLive($pdo);
    $fresh['cached_at'] = time();

    try {
        upsertSystemSetting(
            $pdo,
            'landing_counter_cache',
            (string)json_encode($fresh, JSON_UNESCAPED_SLASHES),
            'json',
            null
        );
    } catch (Throwable) {
        // Read-only database or missing table: still return live numbers.
    }

    return $fresh;
}

/**
 * @return array{today:int, total:int, businesses:int}
 */
function landingCountersLive(PDO $pdo): array
{
    $out = ['today' => 0, 'total' => 0, 'businesses' => 0];

    try {
        // A half-open range instead of DATE(created_at) = CURDATE(), so an
        // index on created_at can actually be used.
        $out['today'] = (int)$pdo->query("
            SELECT COUNT(*) c FROM review_sessions
            WHERE customer_rating IN (4,5)
              AND flow_type = 'google_redirect'
              AND created_at >= CURDATE()
              AND created_at < CURDATE() + INTERVAL 1 DAY
        ")->fetch()['c'];

        $out['total'] = (int)$pdo->query("
            SELECT COUNT(*) c FROM review_sessions
            WHERE customer_rating IN (4,5) AND flow_type = 'google_redirect'
        ")->fetch()['c'];
    } catch (Throwable) {
        // Schema not ready on a fresh install.
    }

    try {
        $out['businesses'] = (int)$pdo->query(
            "SELECT COUNT(*) c FROM clients WHERE is_active = 1"
        )->fetch()['c'];
    } catch (Throwable) {
        // Leave at zero.
    }

    return $out;
}

/**
 * The homepage counters, in display order. `setting` holds the smallest
 * value worth showing; below it the counter is left off the page.
 */
const LANDING_COUNTERS = [
    'today' => ['label' => '5-Star Reviews Generated Today', 'setting' => 'landing_counter_min_today'],
    'total' => ['label' => 'Total Google Reviews Driven', 'setting' => 'landing_counter_min_total'],
    'businesses' => ['label' => 'Active Local Businesses', 'setting' => 'landing_counter_min_businesses'],
];

/** Never below 1: a counter reading zero says nothing good. */
function landingCounterMinimum(PDO $pdo, string $key): int
{
    return max(1, (int)getSystemSetting($pdo, LANDING_COUNTERS[$key]['setting'], '1'));
}

/**
 * @param array<string, int> $counters from landingCounters()
 * @return array<string, array{value:int, label:string}>
 */
function landingVisibleCounters(PDO $pdo, array $counters): array
{
    $visible = [];
    foreach (LANDING_COUNTERS as $key => $counter) {
        $value = (int)($counters[$key] ?? 0);
        if ($value >= landingCounterMinimum($pdo, $key)) {
            $visible[$key] = ['value' => $value, 'label' => $counter['label']];
        }
    }
    return $visible;
}

/** 1234567 as 12,34,567, without needing the intl extension. */
function indianNumber(int $number): string
{
    $digits = (string)max(0, $number);
    $head = substr($digits, 0, -3);
    if ($head === '') {
        return $digits;
    }
    return preg_replace('/\B(?=(\d{2})+$)/', ',', $head) . ',' . substr($digits, -3);
}
