<?php
declare(strict_types=1);

/**
 * Sign-up helpers and the public home page.
 */

if (!defined('APP_URL')) {
    define('APP_URL', 'https://review.akdwk.in');
}
require_once TestRunner::path('app/helpers/bot_email_helper.php');
require_once TestRunner::path('app/services/GooglePlaceService.php');
require_once TestRunner::path('app/services/QrEncoder.php');
require_once TestRunner::path('app/helpers/asset_helper.php');
require_once TestRunner::path('app/helpers/site_features.php');

// ---------------------------------------------------------------------
// 1. Addresses of real shopkeepers never look automated
// ---------------------------------------------------------------------
foreach ([
    'rameshbhai.patel@gmail.com', 'krishnamobile2024@gmail.com', 'info@dwarkahotel.in', 'jay9978123146@gmail.com',
    'shreejisweets_jamnagar@yahoo.co.in', 'admin@akdwk.in', 'vbk@rediffmail.com', 'hnp.trading@outlook.com', 'contact@xyz.co.in',
    '9978123146@gmail.com', 'mkbhatt@gmail.com', 'kjrsdh@gmail.com',
] as $email) {
    TestRunner::ok('a person: ' . $email, !emailLooksAutomated($email));
}
foreach (['x8k2@mailinator.com', 'test@yopmail.com', 'noreply@shop.in', 'no-reply@gmail.com', 'bot@site.com', 'a@10minutemail.com'] as $email) {
    TestRunner::ok('automated: ' . $email, emailLooksAutomated($email));
}

// ---------------------------------------------------------------------
// 2. Google Maps link to Place ID
// ---------------------------------------------------------------------
$sydney = 'ChIJN1t_tDeuEmsRUsoyG83frY4'; // published by Google as its example
$full = 'https://www.google.com/maps/place/Google+Sydney/@-33.86,151.19,17z/data=!3m1!4b1!4m6!3m5!1s0x6b12ae37b47f5b37:0x8eaddfcd1b32ca52!8m2';
$noNetwork = static function (string $url): array {
    throw new RuntimeException('must not connect: ' . $url);
};
$places = new GooglePlaceService($noNetwork);
$r = $places->resolve($sydney);
TestRunner::same('a Place ID is taken as it is', [true, $sydney], [$r['ok'], $r['place_id']]);
$r = $places->resolve($full);
TestRunner::same('a Maps link gives the Place ID Google itself publishes', [true, $sydney, 'Google Sydney'], [$r['ok'], $r['place_id'], $r['name']]);
$r = $places->resolve('Google Sydney ' . $full);
TestRunner::same('name and link pasted together work', $sydney, $r['place_id']);

$asked = [];
$short = new GooglePlaceService(static function (string $url) use (&$asked, $full): array {
    $asked[] = $url;
    return ['location' => $full, 'body' => ''];
});
$r = $short->resolve('https://maps.app.goo.gl/AbCdEf123');
TestRunner::same('a short share link is followed', [true, $sydney, 1], [$r['ok'], $r['place_id'], count($asked)]);

foreach (['http://169.254.169.254/latest/meta-data', 'https://maps.app.goo.gl.evil.example/x', 'http://localhost/x', 'file:///etc/passwd', 'hello', ''] as $bad) {
    $asked = [];
    $r = $short->resolve($bad);
    TestRunner::ok('refused without connecting: ' . ($bad === '' ? '(empty)' : $bad), !$r['ok'] && $asked === [] && $r['message'] !== '');
}
$asked = [];
$jump = new GooglePlaceService(static function (string $url) use (&$asked): array {
    $asked[] = $url;
    return ['location' => 'http://127.0.0.1:3306/', 'body' => ''];
});
$r = $jump->resolve('https://maps.app.goo.gl/AbCdEf123');
TestRunner::ok('a redirect to our own network is not followed', !$r['ok'] && count($asked) === 1, implode(' ', $asked));

TestRunner::same('with a Place ID the review form opens', 'https://search.google.com/local/writereview?placeid=' . $sydney,
    GooglePlaceService::reviewUrl($sydney, 'Shop'));
TestRunner::same('without one, Google Maps opens on the business', 'https://www.google.com/maps/search/?api=1&query=Shop%20%26%20Co%2C%20Dwarka',
    GooglePlaceService::reviewUrl('', 'Shop & Co', 'Dwarka'));

// ---------------------------------------------------------------------
// 3. QR codes made on this server
// ---------------------------------------------------------------------
// The standard's own check: read the data back out of the modules.
$readBack = static function (string $text): string {
    $m = QrEncoder::matrix($text);
    $size = count($m);
    $version = intdiv($size - 17, 4);
    $format = 0;
    foreach ([[8, 0], [8, 1], [8, 2], [8, 3], [8, 4], [8, 5], [8, 7], [8, 8], [7, 8]] as $i => [$x, $y]) {
        $format |= ($m[$y][$x] ? 1 : 0) << $i;
    }
    for ($i = 9; $i < 15; $i++) {
        $format |= ($m[8][14 - $i] ? 1 : 0) << $i;
    }
    $format ^= 0x5412;
    $mask = ($format >> 10) & 7;
    if ((($format >> 13) & 3) !== 0) {
        return 'wrong error correction level';
    }
    // Only the first characters are read: enough to prove that masking,
    // placement and byte order are right (one block at these sizes).
    $bits = '';
    $isFixed = static fn(int $x, int $y): bool => $x === 6 || $y === 6
        || ($x < 9 && $y < 9) || ($x > $size - 9 && $y < 9) || ($x < 9 && $y > $size - 9)
        || ($version > 1 && $x >= $size - 9 && $x <= $size - 5 && $y >= $size - 9 && $y <= $size - 5);
    for ($right = $size - 1; $right >= 1; $right -= 2) {
        if ($right === 6) {
            $right = 5;
        }
        for ($s = 0; $s < $size; $s++) {
            for ($j = 0; $j < 2; $j++) {
                $x = $right - $j;
                $y = (($right + 1) & 2) === 0 ? $size - 1 - $s : $s;
                if ($isFixed($x, $y)) {
                    continue;
                }
                $flip = match ($mask) {
                    0 => ($x + $y) % 2, 1 => $y % 2, 2 => $x % 3, 3 => ($x + $y) % 3,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2, 5 => $x * $y % 2 + $x * $y % 3,
                    6 => ($x * $y % 2 + $x * $y % 3) % 2, 7 => (($x + $y) % 2 + $x * $y % 3) % 2,
                } === 0;
                $bits .= $m[$y][$x] !== $flip ? '1' : '0';
            }
        }
    }
    $length = bindec(substr($bits, 4, 8));
    return implode('', array_map(static fn(string $b): string => chr(bindec($b)), str_split(substr($bits, 12, $length * 8), 8)));
};
foreach (['A', 'krs.in/12345', 'https://akdwk.in/r?t=12345', 'https://review.akdwk.in/r?t=a1b2c3d4e5'] as $text) {
    TestRunner::same('QR code reads back: ' . $text, $text, $readBack($text));
}
$link = QrEncoder::matrix('https://review.akdwk.in/review.php?t=' . str_repeat('a', 32));
TestRunner::ok('a review link fits a small, easily scanned code', count($link) <= 41, count($link) . ' modules');
TestRunner::throws('text that does not fit is an error, not a broken code', InvalidArgumentException::class, static fn() => QrEncoder::matrix(str_repeat('x', 300)));
$qr = TestRunner::source('app/services/QrService.php');
TestRunner::ok('sign-up makes the QR code here before asking anyone else',
    strpos($qr, 'self::generateLocally(') !== false && strpos($qr, 'self::generateLocally(') < strpos($qr, 'self::generateWithQrServerApi('));

// ---------------------------------------------------------------------
// 4. Sign-up answers first and does the slow work afterwards
// ---------------------------------------------------------------------
$ctrl = TestRunner::source('app/controllers/ClientController.php');
$submit = TestRunner::between($ctrl, 'public function registerSubmitAjax', 'private function afterRegistration');
TestRunner::ok('the submit method was found', $submit !== '');
TestRunner::ok('the account is saved before the answer', strpos($submit, '$pdo->commit()') !== false && strpos($submit, '$pdo->commit()') < strpos($submit, 'finishResponse('));
TestRunner::ok('the answer goes out before WhatsApp and AI', strpos($submit, 'finishResponse(') < strrpos($submit, '$this->afterRegistration('));
TestRunner::ok('nothing slow is left in front of the answer', !str_contains($submit, 'fillBufferToTarget') && !str_contains($submit, 'sendRegistrationWelcomeBundle') && !str_contains($submit, 'generateStandee'));

// ---------------------------------------------------------------------
// 5. The home page
// ---------------------------------------------------------------------
$groups = siteFeatureGroups(['categories' => 12, 'services' => 132, 'designs' => 8]);
$names = array_merge(...array_map(static fn(array $g): array => array_column($g['items'], 0), $groups));
TestRunner::same('no function is listed twice', count($names), count(array_unique($names)));
TestRunner::ok('every function has a name and an explanation', array_filter($groups, static fn(array $g): bool =>
    array_filter($g['items'], static fn(array $i): bool => trim($i[0]) === '' || trim($i[1]) === '') !== []) === []);
foreach ($groups as $g) {
    TestRunner::ok("the picture for “{$g['title']}” exists", is_file(TestRunner::path("public/assets/3d/{$g['image']}.webp")));
}
$home = TestRunner::source('public/index.php');
TestRunner::ok('the number on the page is counted, not typed', str_contains($home, '$featureCount = array_sum(') && !preg_match('/\d+ functions/', $home));
TestRunner::ok('Google gets the functions as data too', str_contains($home, "'featureList'"));
TestRunner::ok('only confirmed testimonials are shown', str_contains($home, "(\$t['confirmed'] ?? false) === true"));
TestRunner::ok('the admin form keeps that mark', str_contains(TestRunner::source('app/controllers/SuperAdminController.php'), "'confirmed' => (\$t['confirmed'] ?? false) === true"));

$public = [
    'public/index.php', 'app/views/auth/login.php', 'app/views/auth/forgot_password.php', 'app/views/client/register.php',
    'app/views/partials/public_base_css.php', 'app/views/partials/auth_css.php', 'app/views/partials/scene3d.php',
];
foreach ($public as $file) {
    TestRunner::ok(basename($file) . ' waits for no font service', !preg_match('/fonts\.(googleapis|gstatic)\.com/', TestRunner::source($file)));
}
$scene = TestRunner::source('app/views/partials/scene3d.php');
TestRunner::ok('the 3D scene has a still picture first', str_contains($scene, 'counter-420.webp') && str_contains($scene, 'requestIdleCallback'));
TestRunner::ok('and stays still for people who want less motion', str_contains($scene, 'prefers-reduced-motion:reduce'));
TestRunner::ok('assets carry the version of the site', str_ends_with(assetUrl('scene3d.js'), '/assets/scene3d.js?v=' . trim(TestRunner::source('VERSION'))));
TestRunner::same('prices are written the Indian way', ['500', '1,000', '99,999', '1,25,000'], array_map('indianNumber', [500, 1000, 99999, 125000]));

// ---------------------------------------------------------------------
// 6. A customer does not get an empty box
//
// Five ready texts and a refill every ten minutes: the sixth customer in
// a busy ten minutes got no text (reported on 24 December 2026).
// ---------------------------------------------------------------------
$review = TestRunner::source('app/controllers/PublicReviewController.php');
$deliver = TestRunner::between($review, 'public function getPositiveReviewAjax', 'private function topUpTexts');
TestRunner::ok('the delivery method was found', $deliver !== '');
TestRunner::ok('an empty store is answered by writing a text now', (bool)preg_match('/allocateAndBillReview\(.*?\)\s*\?\? \$this->writeAndAllocateNow\(/s', $deliver));
TestRunner::same('the store is topped up after both kinds of answer', 2, preg_match_all('/finishResponse\(.*?\)\);\s*\$this->topUpTexts\(/s', $deliver));
$now = TestRunner::between($review, 'private function writeAndAllocateNow', 'private function allocateAndBillReview');
TestRunner::ok('no text is written for a business that cannot pay', strpos($now, 'InsufficientCreditsException(') !== false && strpos($now, 'InsufficientCreditsException(') < strpos($now, 'fillIfFree('));
TestRunner::ok('the wait has an end', str_contains($now, 'self::WRITE_NOW_SECONDS'));
TestRunner::ok('browsers keep the script file', str_contains(TestRunner::source('public/.htaccess'), 'ExpiresByType text/javascript'));
