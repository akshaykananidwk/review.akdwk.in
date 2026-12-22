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
