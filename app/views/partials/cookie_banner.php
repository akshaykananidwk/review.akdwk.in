<?php
/**
 * Cookie consent banner.
 *
 * Include just before </body> on public pages.
 *
 * What makes this a real consent notice rather than decoration:
 *
 *  - "Reject" is a button of equal weight, not a hidden link. A banner
 *    whose only realistic action is "Accept" is not consent under GDPR.
 *  - Google Analytics, Meta Pixel and the AK Earn partner script are not
 *    loaded at all until "Accept all".
 *  - The choice can be changed: any element with id akCookieReopen (there
 *    is one on the Privacy Policy) brings the banner back.
 *
 * Nothing is shown until a choice is needed, and nothing is shown again
 * once made (stored for a year in a first-party cookie). The accepted
 * value ends in -v2 because "all" was given for Google Analytics only,
 * before Meta Pixel existed here: those visitors are asked once more.
 *
 * Strictly necessary cookies — the PHP session, the CSRF token, the
 * login cookie — are not covered by the banner and are never blocked:
 * the site cannot function without them, and the law does not require
 * consent for them.
 */
require_once __DIR__ . '/../../services/AttributionService.php';
?>
<div id="akCookieBanner" role="dialog" aria-live="polite" aria-label="Cookie choices" hidden
     style="position:fixed;left:0;right:0;bottom:0;z-index:9999;background:#0b1f4d;color:#fff;
            padding:16px 18px;box-shadow:0 -8px 24px rgba(0,0,0,.25);font-family:Segoe UI,Arial,sans-serif">
  <div style="max-width:1080px;margin:0 auto;display:flex;gap:16px;align-items:center;flex-wrap:wrap;justify-content:space-between">
    <p style="margin:0;font-size:.95rem;line-height:1.5;flex:1 1 420px">
      We use cookies that are needed to run the site. Only if you agree, we also use Google Analytics,
      Meta Pixel and our partner programme's tag, to see which pages, advertisements and partners bring businesses to us.
      <a href="<?= APP_URL ?>/privacy.php" style="color:#ffd34d;text-decoration:underline">Privacy Policy</a>
    </p>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
      <button type="button" id="akCookieReject"
              style="border:1px solid rgba(255,255,255,.55);background:transparent;color:#fff;
                     border-radius:10px;padding:10px 18px;font-weight:700;cursor:pointer;font-size:.92rem">
        Reject optional
      </button>
      <button type="button" id="akCookieAccept"
              style="border:0;background:linear-gradient(90deg,#f4b400,#d4af37);color:#1e293b;
                     border-radius:10px;padding:10px 22px;font-weight:800;cursor:pointer;font-size:.92rem">
        Accept all
      </button>
    </div>
  </div>
</div>
<script>
(function () {
  var NAME = '<?= AttributionService::CONSENT_COOKIE ?>';
  var ACCEPTED = '<?= AttributionService::CONSENT_GIVEN ?>';
  var banner = document.getElementById('akCookieBanner');
  if (!banner) { return; }

  function read() {
    try {
      var m = document.cookie.match('(?:^|; )' + NAME + '=([^;]*)');
      return m ? decodeURIComponent(m[1]) : '';
    } catch (e) { return ''; }
  }
  function write(value) {
    try {
      var exp = new Date(Date.now() + 365 * 864e5).toUTCString();
      document.cookie = NAME + '=' + value + '; expires=' + exp + '; path=/; SameSite=Lax'
        + (location.protocol === 'https:' ? '; Secure' : '');
    } catch (e) {}
  }
  // The advertisement that brought this visitor, kept only with consent.
  var adSource = <?= json_encode(http_build_query(AttributionService::current(), '', '&', PHP_QUERY_RFC3986), JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  function keepAdSource() {
    if (adSource === '') { return; }
    try {
      document.cookie = '<?= AttributionService::COOKIE ?>=' + encodeURIComponent(adSource) + '; max-age=' + 90 * 86400
        + '; path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
    } catch (e) {}
  }
  function forgetOptionalCookies() {
    document.cookie.split('; ').forEach(function (pair) {
      var name = pair.split('=')[0];
      if (!/^(_ga|_gcl|_fbp|_fbc|ak_ref$|ak_vid$|<?= AttributionService::COOKIE ?>$)/.test(name)) { return; }
      var gone = name + '=; max-age=0; path=/';
      document.cookie = gone;
      // Analytics sets its cookies on the parent domain where it can.
      var parts = location.hostname.split('.');
      for (; parts.length > 1; parts.shift()) { document.cookie = gone + '; domain=.' + parts.join('.'); }
    });
    try { ['ak_ref', 'ak_ref_at', 'ak_vid'].forEach(function (key) { localStorage.removeItem(key); }); } catch (e) {}
  }
  function choose(value) {
    var before = read();
    write(value);
    banner.hidden = true;
    if (value === ACCEPTED) {
      // Applies at once, without a reload.
      keepAdSource();
      if (typeof window.akStartTags === 'function') { window.akStartTags(); }
      document.dispatchEvent(new Event('akCookiesAccepted'));
    } else if (before === ACCEPTED) {
      // Tags already running on this page only stop with a reload.
      forgetOptionalCookies();
      location.reload();
    }
  }

  var choice = read();
  if (choice === ACCEPTED) { keepAdSource(); }
  else if (choice !== 'necessary') { banner.hidden = false; }
  document.getElementById('akCookieAccept').addEventListener('click', function () { choose(ACCEPTED); });
  document.getElementById('akCookieReject').addEventListener('click', function () { choose('necessary'); });
  var reopen = document.getElementById('akCookieReopen');
  if (reopen) { reopen.addEventListener('click', function () { banner.hidden = false; }); }
})();
</script>
