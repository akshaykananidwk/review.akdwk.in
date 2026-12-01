<?php
/**
 * Cookie consent banner.
 *
 * Include just before </body> on public pages.
 *
 * Two things make this a real consent notice rather than decoration:
 *
 *  - "Reject" is a button of equal weight, not a hidden link. A banner
 *    whose only realistic action is "Accept" is not consent under GDPR.
 *  - The choice is wired to Google Consent Mode in analytics_head.php,
 *    so rejecting genuinely stops analytics identifiers being written.
 *
 * Nothing is shown until a choice is needed, and nothing is shown again
 * once made (stored for a year in a first-party cookie).
 *
 * Strictly necessary cookies — the PHP session, the CSRF token, the
 * login cookie — are not covered by the banner and are never blocked:
 * the site cannot function without them, and the law does not require
 * consent for them.
 */
?>
<div id="akCookieBanner" role="dialog" aria-live="polite" aria-label="Cookie choices" hidden
     style="position:fixed;left:0;right:0;bottom:0;z-index:9999;background:#0b1f4d;color:#fff;
            padding:16px 18px;box-shadow:0 -8px 24px rgba(0,0,0,.25);font-family:Segoe UI,Arial,sans-serif">
  <div style="max-width:1080px;margin:0 auto;display:flex;gap:16px;align-items:center;flex-wrap:wrap;justify-content:space-between">
    <p style="margin:0;font-size:.95rem;line-height:1.5;flex:1 1 420px">
      We use cookies that are needed to run the site, and — only if you agree — Google Analytics
      to understand which pages help businesses most.
      <a href="<?= APP_URL ?>/privacy.php" style="color:#ffd34d;text-decoration:underline">Privacy Policy</a>
    </p>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
      <button type="button" id="akCookieReject"
              style="border:1px solid rgba(255,255,255,.55);background:transparent;color:#fff;
                     border-radius:10px;padding:10px 18px;font-weight:700;cursor:pointer;font-size:.92rem">
        Reject analytics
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
  var NAME = 'ak_cookie_consent';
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
  function choose(value) {
    write(value);
    banner.hidden = true;
    // Apply the choice immediately — no reload. Without this, "Accept"
    // would do nothing until the next page view.
    if (value === 'all' && typeof window.gtag === 'function') {
      window.gtag('consent', 'update', { analytics_storage: 'granted' });
    }
  }

  if (read() === '') { banner.hidden = false; }
  document.getElementById('akCookieAccept').addEventListener('click', function () { choose('all'); });
  document.getElementById('akCookieReject').addEventListener('click', function () { choose('necessary'); });
})();
</script>
