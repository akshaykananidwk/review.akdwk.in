<?php
declare(strict_types=1);

/**
 * What a visitor or a search engine sees on the public pages: no setup
 * hints, real counters, only the packs meant for the website, a sitemap
 * where it is looked for, and the two key events.
 */

require_once TestRunner::path('app/helpers/landing_cache_helper.php');
require_once TestRunner::path('app/helpers/subscription_helper.php');

$home = TestRunner::source('public/index.php');
$settings = TestRunner::source('app/views/admin/global_settings.php');

// ---------------------------------------------------------------------
// 1. Setup hints belong in the admin panel
// ---------------------------------------------------------------------
foreach (['index', 'demo', 'privacy', 'terms', '404'] as $page) {
    // Comments may mention the admin panel; what is printed may not.
    $printed = '';
    foreach (token_get_all(TestRunner::source("public/{$page}.php")) as $token) {
        if (!is_array($token) || !in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            $printed .= is_array($token) ? $token[1] : $token;
        }
    }
    TestRunner::ok(
        "{$page}.php prints no setup hint",
        !preg_match('/Admin\s*(→|->|&rarr;)|Global Settings|not configured\]|before launch/i', $printed)
    );
}
TestRunner::ok('the video box needs a video', str_contains($home, '<?php if ($hasHeroVideo): ?>'));
TestRunner::ok(
    'the owner is still told about blank legal details',
    str_contains($settings, 'Action needed:') && str_contains($settings, "\$legalContactEmail ?? '')) === ''"),
    'a policy with no legal entity or contact address is not valid'
);

// ---------------------------------------------------------------------
// 3. Counters
// ---------------------------------------------------------------------
TestRunner::ok('counters are printed by the server', str_contains($home, "indianNumber(\$counter['value'])") && !str_contains($home, 'data-target'));
TestRunner::ok(
    'nothing is added to the real count',
    !str_contains($home . $settings, 'landing_live_counter_offset'),
    'the page must not claim reviews that never happened'
);
foreach ([0 => '0', 7 => '7', 927 => '927', 1000 => '1,000', 12345 => '12,345', 123456 => '1,23,456', 12345678 => '1,23,45,678'] as $number => $text) {
    TestRunner::same("{$number} is written {$text}", $text, indianNumber($number));
}

// ---------------------------------------------------------------------
// 4. Sitemap
// ---------------------------------------------------------------------
$sitemap = TestRunner::source('public/sitemap.php');
TestRunner::ok('robots.txt names /sitemap.xml', str_contains(TestRunner::source('public/robots.txt'), "Sitemap: https://review.akdwk.in/sitemap.xml\n"));
TestRunner::ok('/sitemap.xml is served by sitemap.php', str_contains(TestRunner::source('public/.htaccess'), 'RewriteRule ^sitemap\.xml$ sitemap.php [L]'));
foreach (glob(TestRunner::path('public/*.php')) ?: [] as $file) {
    $name = basename($file);
    $source = (string)file_get_contents($file);
    // A page that sets a canonical address, or whose view does, is meant
    // to be found; one that asks not to be indexed is not.
    if ($name === 'register.php') {
        $source .= TestRunner::source('app/views/client/register.php');
    }
    $listed = str_contains($sitemap, $name === 'index.php' ? "APP_URL . '/'," : "/{$name}'");
    $indexable = preg_match('/\$(metaCanonical|canonicalUrl)\s*=/', $source) && !preg_match('/\$metaNoindex\s*=\s*true/', $source);
    TestRunner::same("{$name} is " . ($indexable ? 'in' : 'not in') . ' the sitemap', (bool)$indexable, $listed);
}

// ---------------------------------------------------------------------
// 5. Key events
// ---------------------------------------------------------------------
$register = TestRunner::source('app/views/client/register.php');
$recharge = TestRunner::source('app/views/client/recharge.php');
TestRunner::ok('a registration is reported before the redirect', str_contains($register, "trackEvent('sign_up',{method:'website'},()=>{ if(r.redirect){ window.location.href=r.redirect; } });"));
TestRunner::ok(
    'the browser reports no payment',
    !str_contains($recharge . TestRunner::source('app/views/client/subscription_renew.php'), 'trackEvent')
        && stripos(TestRunner::source('app/views/partials/track_event.php'), "'Purchase'") === false,
    'the server does: see purchase_event_test.php'
);
foreach (['public/index.php', 'public/demo.php', 'app/views/client/register.php'] as $page) {
    TestRunner::ok("{$page} has the WhatsApp button, after the cookie banner", preg_match('/cookie_banner\.php.*whatsapp_button\.php/s', TestRunner::source($page)) === 1);
}
TestRunner::ok('a redirect never waits on Analytics', str_contains(TestRunner::source('app/views/partials/track_event.php'), 'setTimeout(finish, 800)'));

// ---------------------------------------------------------------------
// Integration
// ---------------------------------------------------------------------
$pdo = TestRunner::db();
if ($pdo === null) {
    TestRunner::skip('counter limits and the pack switch', 'set TEST_DB_* to run integration tests');
    return;
}

require_once TestRunner::path('app/helpers/settings_helper.php');
$pdo->exec('DROP TABLE IF EXISTS system_settings');
$pdo->exec('CREATE TABLE system_settings (id INT AUTO_INCREMENT PRIMARY KEY, setting_key VARCHAR(100) UNIQUE, setting_value TEXT) CHARSET=utf8mb4');
$counters = ['today' => 0, 'total' => 927, 'businesses' => 10];
TestRunner::same('a counter at zero is hidden by default', ['total', 'businesses'], array_keys(landingVisibleCounters($pdo, $counters)));
$pdo->exec("INSERT INTO system_settings (setting_key, setting_value) VALUES ('landing_counter_min_total', '927'), ('landing_counter_min_businesses', '11'), ('landing_live_counter_offset', '5000')");
$visible = landingVisibleCounters($pdo, $counters);
TestRunner::same('at the limit is shown, below it is not', ['total'], array_keys($visible));
TestRunner::same('an old offset setting changes nothing', 927, $visible['total']['value']);

$pdo->exec('DROP TABLE IF EXISTS payment_plans');
$pdo->exec('CREATE TABLE payment_plans (id INT PRIMARY KEY, name VARCHAR(120), is_active TINYINT(1) NOT NULL DEFAULT 1)');
$pdo->exec("INSERT INTO payment_plans (id, name) VALUES (1, 'Starter')");
TestRunner::same('the switch is absent before its migration', false, paymentPlansHaveWebsiteSwitch($pdo));
$sql = preg_replace('/^--.*$/m', '', TestRunner::source('database/migrations/2026_12_23_plan_show_on_website.sql')) ?? '';
foreach ([1, 2] as $run) {
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
        $pdo->exec($statement);
    }
}
TestRunner::same('the switch exists after it, run twice', true, paymentPlansHaveWebsiteSwitch($pdo));
TestRunner::same('existing packs stay on the website', 1, (int)$pdo->query('SELECT show_on_website FROM payment_plans WHERE id = 1')->fetchColumn());
