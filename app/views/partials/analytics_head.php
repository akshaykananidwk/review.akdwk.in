<?php
/**
 * Google Search Console tag, Google Analytics 4 and Meta Pixel.
 *
 * Each is off until its ID is entered in Admin → Global Settings.
 *
 * Nothing is loaded from Google or Meta, and nothing is sent to them, until
 * the visitor presses "Accept all" on the cookie banner. The code printed
 * here only defines akStartTags(). It runs at once for a visitor who has
 * already accepted, or when cookie_banner.php calls it.
 *
 * No event may carry a name, phone number or email address:
 *  - trackEvent() callers pass only pack and amount;
 *  - Analytics gets the page address without unknown parameters;
 *  - the Pixel never downloads its remote settings, which is how automatic
 *    advanced matching (reading form fields) would be switched on.
 * A page whose own address is private sets $withoutTags instead.
 */

$gaId = '';
$gscTag = '';
$metaPixelId = '';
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
    $metaPixelId = trim((string)getSystemSetting($settingsSource, 'meta_pixel_id', ''));
} catch (Throwable) {
    // Analytics must never be the reason a page fails to render.
}

// Validated so a stray paste cannot inject anything into the script below.
if (!empty($withoutTags) || !preg_match('/^G-[A-Z0-9]{4,20}$/i', $gaId)) {
    $gaId = '';
}
if (!empty($withoutTags) || !preg_match('/^[0-9]{5,20}$/', $metaPixelId)) {
    $metaPixelId = '';
}
if ($gscTag !== '' && !preg_match('/^[A-Za-z0-9_\-]{10,100}$/', $gscTag)) {
    $gscTag = '';
}
?>
<?php if ($gscTag !== ''): ?>
  <meta name="google-site-verification" content="<?= htmlspecialchars($gscTag, ENT_QUOTES) ?>">
<?php endif; ?>
<?php if ($gaId !== '' || $metaPixelId !== ''): ?>
  <script>
    function akStartTags(){
      if (window.akTagsStarted) { return; }
      window.akTagsStarted = true;
      function load(src){
        var s = document.createElement('script');
        s.async = true; s.src = src;
        document.head.appendChild(s);
      }
<?php if ($gaId !== ''): ?>
      var known = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid'];
      var query = new URLSearchParams();
      new URLSearchParams(location.search).forEach(function(value, key){
        if (known.indexOf(key) > -1 && value.indexOf('@') < 0) { query.set(key, value); }
      });
      var referrer = document.referrer;
      if (referrer.indexOf(location.origin) === 0) { referrer = referrer.split(/[?#]/)[0]; }
      window.dataLayer = window.dataLayer || [];
      window.gtag = function(){ window.dataLayer.push(arguments); };
      gtag('consent', 'default', {
        analytics_storage: 'granted',
        ad_storage: 'granted',
        ad_user_data: 'granted',
        ad_personalization: 'denied'
      });
      gtag('js', new Date());
      gtag('config', '<?= htmlspecialchars($gaId, ENT_QUOTES) ?>', {
        page_location: location.origin + location.pathname + (query.toString() ? '?' + query : ''),
        page_referrer: referrer
      });
      load('https://www.googletagmanager.com/gtag/js?id=<?= rawurlencode($gaId) ?>');
<?php endif; ?>
<?php if ($metaPixelId !== ''): ?>
      var fbq = window.fbq = function(){
        fbq.callMethod ? fbq.callMethod.apply(fbq, arguments) : fbq.queue.push(arguments);
      };
      window._fbq = fbq;
      fbq.push = fbq; fbq.loaded = true; fbq.version = '2.0'; fbq.queue = [];
      fbq.disableConfigLoading = true;
      fbq('set', 'autoConfig', false, '<?= $metaPixelId ?>');
      fbq('init', '<?= $metaPixelId ?>');
      fbq('track', 'PageView');
      load('https://connect.facebook.net/en_US/fbevents.js');
<?php endif; ?>
    }
    if (/(?:^|; )ak_cookie_consent=all-v2(?:;|$)/.test(document.cookie)) { akStartTags(); }
  </script>
<?php require_once __DIR__ . '/track_event.php'; ?>
  <script>
    // Call and WhatsApp links anywhere on the page, including ones added later.
    document.addEventListener('click', function(e){
      var link = e.target.closest ? e.target.closest('a[href]') : null;
      if (!link) { return; }
      if (/^tel:/i.test(link.href)) { trackEvent('call_click'); }
      else if (/^(whatsapp:|https?:\/\/(wa\.me|(api|web|chat|www)\.whatsapp\.com)\/)/i.test(link.href)) { trackEvent('whatsapp_click'); }
    });
  </script>
<?php endif; ?>
