<?php
/**
 * Our own visitor count, Google Analytics 4 and Google Search Console.
 *
 * The two from Google are off until an ID is entered in Admin → Global Settings, so a
 * site with nothing configured ships no third-party script at all.
 *
 * GA4 waits for cookie consent. Until the visitor accepts, Consent Mode
 * runs in its denied state: GA still measures page views in a cookieless
 * way, but writes no identifiers. Accepting flips it, in the same page
 * view, with no reload. This is what makes the cookie banner honest
 * rather than decorative — refusing actually changes what happens.
 */

$gaId = '';
$gscTag = '';
try {
    if (isset($pdo) && $pdo instanceof PDO) {
        $settingsSource = $pdo;
    } else {
        require_once __DIR__ . '/../../config/database.php';
        $settingsSource = getPDO();
    }
    require_once __DIR__ . '/../../helpers/settings_helper.php';
    $gaId = trim((string)getSystemSetting($settingsSource, 'ga4_measurement_id', ''));
    $gscTag = trim((string)getSystemSetting($settingsSource, 'google_site_verification', ''));
} catch (Throwable) {
    // Analytics must never be the reason a page fails to render.
}

// A GA4 ID looks like G-XXXXXXX. Validated so a stray paste cannot
// inject anything into the script tag below.
if ($gaId !== '' && !preg_match('/^G-[A-Z0-9]{4,20}$/i', $gaId)) {
    $gaId = '';
}
if ($gscTag !== '' && !preg_match('/^[A-Za-z0-9_\-]{10,100}$/', $gscTag)) {
    $gscTag = '';
}
?>
  <script>
  // Our own count for Admin > Reports: no cookie, and nothing goes to
  // anybody else. A refresh is not a new visit. See VisitService.
  addEventListener('load', function () {
    function seen() {
      try {
        var nav = performance.getEntriesByType('navigation')[0];
        if (navigator.webdriver || (nav && nav.type === 'reload')) { return; }
        var d = new FormData();
        d.append('page', location.pathname + location.search);
        d.append('from', document.referrer);
        navigator.sendBeacon('<?= APP_URL ?>/seen.php', d);
      } catch (e) {}
    }
    if (document.prerendering) { document.addEventListener('prerenderingchange', seen, { once: true }); } else { seen(); }
  });
  </script>
<?php if ($gscTag !== ''): ?>
  <meta name="google-site-verification" content="<?= htmlspecialchars($gscTag, ENT_QUOTES) ?>">
<?php endif; ?>
<?php if ($gaId !== ''): ?>
  <script>
    window.dataLayer = window.dataLayer || [];
    function gtag(){dataLayer.push(arguments);}
    // Denied until the visitor says otherwise. Read back from the same
    // cookie the banner writes, so a returning visitor's choice holds.
    (function () {
      var granted = false;
      try { granted = document.cookie.indexOf('ak_cookie_consent=all') > -1; } catch (e) {}
      gtag('consent', 'default', {
        ad_storage: 'denied',
        ad_user_data: 'denied',
        ad_personalization: 'denied',
        analytics_storage: granted ? 'granted' : 'denied'
      });
    })();
    gtag('js', new Date());
    gtag('config', '<?= htmlspecialchars($gaId, ENT_QUOTES) ?>', { anonymize_ip: true });
  </script>
  <script async src="https://www.googletagmanager.com/gtag/js?id=<?= rawurlencode($gaId) ?>"></script>
<?php endif; ?>
