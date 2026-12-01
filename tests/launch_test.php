<?php
declare(strict_types=1);

/**
 * Launch-readiness guards.
 *
 * These exist because every item here is the kind that silently rots:
 * a policy page nobody links to, a redirect that gets dropped from
 * .htaccess during a server move, an analytics ID pasted into the wrong
 * field. Each one is cheap to assert and expensive to discover later.
 */

// ---------------------------------------------------------------------
// 1. Sitemap & robots
// ---------------------------------------------------------------------
$robots = TestRunner::source('public/robots.txt');
$sitemap = TestRunner::source('public/sitemap.php');

TestRunner::ok('robots.txt exists', $robots !== '');
TestRunner::ok('robots.txt points at the sitemap', str_contains($robots, 'Sitemap: '));
foreach (['/admin_', '/client_', '/dashboard', '/uploads/', '/api/', '/captcha.php'] as $private) {
    TestRunner::ok("robots.txt keeps {$private} out of the index", str_contains($robots, 'Disallow: ' . $private));
}
foreach (['/privacy.php', '/terms.php'] as $public) {
    TestRunner::ok("robots.txt allows {$public}", str_contains($robots, 'Allow: ' . $public));
}
TestRunner::ok(
    'the review flow is never crawled',
    str_contains($robots, 'Disallow: /review.php'),
    'a crawler walking QR links would create review sessions and burn credits'
);
foreach (['privacy.php', 'terms.php'] as $page) {
    TestRunner::ok("the sitemap lists {$page}", str_contains($sitemap, $page));
}
TestRunner::ok(
    'the sitemap does not list a noindex page',
    !str_contains($sitemap, "'/login.php'"),
    'listing a noindex URL is a Search Console coverage warning for no benefit'
);

// ---------------------------------------------------------------------
// 2-3. Policy pages
// ---------------------------------------------------------------------
foreach (['public/privacy.php' => 'Privacy Policy', 'public/terms.php' => 'Terms & Conditions'] as $file => $title) {
    $body = TestRunner::source($file);
    TestRunner::ok(basename($file) . ' exists', $body !== '');
    TestRunner::ok(basename($file) . " is titled \"{$title}\"", str_contains($body, $title));
    TestRunner::ok(
        basename($file) . ' renders even with no database',
        str_contains($body, 'try {') && str_contains($body, 'catch (Throwable)'),
        'a policy page is often the first thing a regulator opens'
    );
    TestRunner::ok(
        basename($file) . ' warns while the legal details are blank',
        str_contains($body, 'Action needed before launch'),
        'a policy with no legal entity or contact address is not valid'
    );
    // Every operator-supplied value must go through the escaping
    // closure. Echoing one raw would be stored XSS the moment an admin
    // pastes a tag into Global Settings. (This comment deliberately
    // contains no PHP close tag -- one here would end the script.)
    TestRunner::ok(
        basename($file) . ' never echoes an operator value unescaped',
        !preg_match('/<\?=\s*\$(company|email|address|operator|jurisdiction|systemName)\s*\?' . '>/', $body),
        ''
    );
    TestRunner::ok(
        basename($file) . ' defines an escaping helper and uses it',
        str_contains($body, "htmlspecialchars(\$s, ENT_QUOTES)") && substr_count($body, '$e(') > 4,
        ''
    );
}
TestRunner::ok(
    'the homepage links to both policies',
    str_contains(TestRunner::source('public/index.php'), 'privacy.php')
        && str_contains(TestRunner::source('public/index.php'), 'terms.php'),
    'a policy nobody can reach is not a policy'
);

// ---------------------------------------------------------------------
// 4. Cookie consent
// ---------------------------------------------------------------------
$banner = TestRunner::source('app/views/partials/cookie_banner.php');
TestRunner::ok('the cookie banner exists', $banner !== '');
TestRunner::ok(
    'rejecting is as easy as accepting',
    str_contains($banner, 'akCookieReject') && str_contains($banner, 'akCookieAccept'),
    'a banner whose only real action is Accept is not consent'
);
TestRunner::ok(
    'the choice is remembered',
    str_contains($banner, 'ak_cookie_consent') && str_contains($banner, '365'),
    ''
);
TestRunner::ok(
    'accepting takes effect without a reload',
    str_contains($banner, "gtag('consent', 'update'"),
    'otherwise Accept does nothing until the next page view'
);
TestRunner::ok(
    'the banner links to the privacy policy',
    str_contains($banner, 'privacy.php'),
    ''
);

// ---------------------------------------------------------------------
// 5. No secrets reachable from the browser
// ---------------------------------------------------------------------
$leaks = [];
foreach (glob(TestRunner::path('public') . '/*.php') ?: [] as $file) {
    $body = (string)file_get_contents($file);
    foreach (['AK_SITE_SECRET', 'DB_PASSWORD', 'razorpay_key_secret', 'whatsapp_api_key', 'master_api_key'] as $secret) {
        // Reading a secret server-side is fine; echoing one is not.
        if (preg_match('/(?:echo|print|<\?=)[^;]{0,80}' . preg_quote($secret, '/') . '/i', $body)) {
            $leaks[] = basename($file) . ' -> ' . $secret;
        }
    }
}
TestRunner::ok(
    'no public page prints a secret',
    $leaks === [],
    $leaks === [] ? '' : implode(', ', $leaks)
);
TestRunner::ok(
    'the browser tag carries only the public site key',
    !str_contains(TestRunner::source('app/views/partials/ak_connect_tag.php'), 'AK_SITE_SECRET'),
    ''
);

// ---------------------------------------------------------------------
// 6. Social preview
// ---------------------------------------------------------------------
TestRunner::ok('an Open Graph image ships with the site', is_file(TestRunner::path('public/assets/og-default.png')));
if (is_file(TestRunner::path('public/assets/og-default.png')) && function_exists('getimagesize')) {
    $size = @getimagesize(TestRunner::path('public/assets/og-default.png'));
    TestRunner::same('the OG image is 1200x630', [1200, 630], [$size[0] ?? 0, $size[1] ?? 0]);
}
$index = TestRunner::source('public/index.php');
foreach (['og:title', 'og:description', 'og:image', 'og:url', 'twitter:card'] as $tag) {
    TestRunner::ok("the homepage declares {$tag}", str_contains($index, $tag));
}
TestRunner::ok(
    'the OG image has a built-in default',
    str_contains($index, "assets/og-default.png"),
    'a square logo crops badly in a WhatsApp link preview'
);

// ---------------------------------------------------------------------
// 7. HTTPS and security headers
// ---------------------------------------------------------------------
$ht = TestRunner::source('public/.htaccess');
TestRunner::ok(
    'http is redirected to https',
    str_contains($ht, 'RewriteCond %{HTTPS} !=on') && str_contains($ht, 'R=301'),
    'http:// answered 200 before this, so passwords travelled in clear text'
);
TestRunner::ok(
    'the redirect cannot loop behind a TLS-terminating proxy',
    str_contains($ht, 'X-Forwarded-Proto'),
    ''
);
foreach ([
    'Strict-Transport-Security', 'X-Content-Type-Options',
    'X-Frame-Options', 'Referrer-Policy', 'Permissions-Policy',
] as $header) {
    TestRunner::ok("the {$header} header is set", str_contains($ht, $header));
}
TestRunner::ok(
    'HSTS is only sent over https, as the spec requires',
    str_contains($ht, "expr=%{HTTPS} == 'on'"),
    ''
);
TestRunner::ok(
    'certificate renewal is not blocked by a blanket dotfile rule',
    !preg_match('/<FilesMatch\s+"\^\\\\\.">/', $ht),
    'locking out /.well-known/ silently breaks Let\'s Encrypt months later'
);
TestRunner::ok('uploads can never execute as code', str_contains($ht, 'uploads/.*\\.(php'));

// ---------------------------------------------------------------------
// 9-10. Per-page SEO and the 404
// ---------------------------------------------------------------------
foreach ([
    'app/views/auth/login.php',
    'app/views/client/register.php',
    'app/views/auth/forgot_password.php',
    'public/demo.php',
] as $page) {
    $body = TestRunner::source($page);
    TestRunner::ok(basename($page) . ' sets its own meta title', str_contains($body, '$metaTitle'));
    TestRunner::ok(basename($page) . ' sets its own description', str_contains($body, '$metaDescription'));
    TestRunner::ok(basename($page) . ' declares a canonical URL', str_contains($body, '$metaCanonical'));
}
foreach (['app/views/auth/login.php', 'app/views/auth/forgot_password.php'] as $private) {
    TestRunner::ok(
        basename($private) . ' is noindex',
        str_contains(TestRunner::source($private), '$metaNoindex = true'),
        'a sign-in page in search results is noise at best'
    );
}
$notFound = TestRunner::source('public/404.php');
TestRunner::ok('a custom 404 page exists', $notFound !== '');
TestRunner::ok(
    'the 404 page sends a real 404 status',
    str_contains($notFound, 'http_response_code(404)'),
    'a soft 404 answering 200 gets indexed as if it were content'
);
TestRunner::ok('the 404 page is wired up in .htaccess', str_contains($ht, 'ErrorDocument 404'));
TestRunner::ok(
    'the 404 page survives a database outage',
    str_contains($notFound, 'catch (Throwable)'),
    ''
);

// ---------------------------------------------------------------------
// 11. Alt text on every image
// ---------------------------------------------------------------------
$missingAlt = [];
foreach (array_merge(
    glob(TestRunner::path('public') . '/*.php') ?: [],
    glob(TestRunner::path('app/views') . '/*/*.php') ?: [],
    glob(TestRunner::path('app/views') . '/*/*/*.php') ?: []
) as $file) {
    $body = (string)file_get_contents($file);
    $offset = 0;
    while (($start = strpos($body, '<img', $offset)) !== false) {
        // Walk to the real closing ">", stepping over embedded PHP.
        // (A literal PHP close tag must not appear in this comment:
        //  inside a .php file it would end the script right here.)
        $i = $start;
        while ($i < strlen($body)) {
            if (substr($body, $i, 2) === '<?') {
                $close = strpos($body, '?>', $i);
                $i = $close === false ? strlen($body) : $close + 2;
                continue;
            }
            if ($body[$i] === '>') {
                break;
            }
            $i++;
        }
        $tag = substr($body, $start, $i - $start + 1);
        if (!preg_match('/\balt\s*=/i', $tag)) {
            $missingAlt[] = basename($file);
        }
        $offset = $i + 1;
    }
}
TestRunner::ok(
    'every image has an alt attribute',
    $missingAlt === [],
    $missingAlt === [] ? '' : 'missing in: ' . implode(', ', array_unique($missingAlt))
);

// ---------------------------------------------------------------------
// 13. Page speed
// ---------------------------------------------------------------------
$landing = TestRunner::source('app/helpers/landing_cache_helper.php');
TestRunner::ok('the homepage counters are cached', $landing !== '');
TestRunner::ok(
    'the homepage no longer counts review_sessions on every visit',
    !preg_match('/\$pdo->query\(\s*"\s*SELECT COUNT\(\*\) c FROM review_sessions/', $index),
    'that is an unbounded full scan sitting in front of the visitor'
);
// Checked against the code with comments stripped: the explanation of
// the old query mentions DATE(created_at) on purpose, and matching that
// would make this assertion pass or fail on prose.
$landingCode = preg_replace('#^\s*(//|\*|/\*).*$#m', '', $landing) ?? $landing;
TestRunner::ok(
    'the counter query can use an index',
    !str_contains($landingCode, 'DATE(created_at)')
        && str_contains($landingCode, 'created_at >= CURDATE()'),
    'wrapping the column in DATE() stops MySQL using the index'
);
TestRunner::ok(
    'a cache write failure still returns live numbers',
    (bool)preg_match('/upsertSystemSetting.*?\}\s*catch \(Throwable\)/s', $landing),
    ''
);
TestRunner::ok('static assets are compressed', str_contains($ht, 'mod_deflate'));
TestRunner::ok('static assets are cached by the browser', str_contains($ht, 'mod_expires'));

// ---------------------------------------------------------------------
// 15. Favicon and device icons
// ---------------------------------------------------------------------
foreach ([
    'public/favicon.ico',
    'public/assets/favicon.svg',
    'public/assets/favicon-32.png',
    'public/assets/apple-touch-icon.png',
    'public/assets/icon-192.png',
    'public/assets/icon-512.png',
    'public/site.webmanifest',
] as $asset) {
    TestRunner::ok(basename($asset) . ' ships', is_file(TestRunner::path($asset)));
}
TestRunner::ok(
    'the manifest is valid JSON',
    is_array(json_decode((string)TestRunner::source('public/site.webmanifest'), true)),
    ''
);
TestRunner::ok(
    'the icons are linked from the shared head',
    str_contains(TestRunner::source('app/views/partials/icons_head.php'), 'apple-touch-icon'),
    ''
);

// ---------------------------------------------------------------------
// 17. Form validation, both sides
// ---------------------------------------------------------------------
$register = TestRunner::source('app/views/client/register.php');
TestRunner::ok('the mobile field uses a telephone input', str_contains($register, 'type="tel"'));
TestRunner::ok('the mobile field constrains what can be typed', str_contains($register, 'pattern="[0-9+'));
TestRunner::ok('the password field states its minimum length', str_contains($register, 'minlength="8"'));
$clientCtrl = TestRunner::source('app/controllers/ClientController.php');
TestRunner::ok(
    'the server validates the mobile number, not just its presence',
    str_contains($clientCtrl, 'strlen($mobileDigits) < 10'),
    '"abc" used to reach the database and then the WhatsApp gateway'
);
TestRunner::ok(
    'the server caps field lengths to the column widths',
    str_contains($clientCtrl, 'mb_strlen($businessName) > 180'),
    'otherwise an over-long value is a silent truncation or a database error'
);
TestRunner::ok(
    'the customer feedback form binds its labels to its inputs',
    str_contains(TestRunner::source('app/views/public/review.php'), 'for="fbText"'),
    ''
);

// ---------------------------------------------------------------------
// 19. Analytics
// ---------------------------------------------------------------------
$analytics = TestRunner::source('app/views/partials/analytics_head.php');
TestRunner::ok('the analytics partial exists', $analytics !== '');
TestRunner::ok(
    'nothing third-party loads until an ID is configured',
    str_contains($analytics, "if (\$gaId !== ''):"),
    ''
);
TestRunner::ok(
    'the GA4 ID is validated before it reaches a script tag',
    str_contains($analytics, "preg_match('/^G-[A-Z0-9]{4,20}$/i'"),
    'a stray paste must not be able to inject markup'
);
TestRunner::ok(
    'analytics starts denied and waits for consent',
    str_contains($analytics, "gtag('consent', 'default'") && str_contains($analytics, "analytics_storage"),
    'this is what makes the cookie banner honest rather than decorative'
);
TestRunner::ok(
    'the Search Console tag is validated too',
    str_contains($analytics, 'google-site-verification') && str_contains($analytics, 'preg_match'),
    ''
);
TestRunner::ok(
    'both IDs are editable from Global Settings',
    str_contains(TestRunner::source('app/views/admin/global_settings.php'), 'ga4_measurement_id')
        && str_contains(TestRunner::source('app/views/admin/global_settings.php'), 'google_site_verification'),
    ''
);
