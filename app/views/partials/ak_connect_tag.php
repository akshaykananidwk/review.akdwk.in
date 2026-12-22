<?php
/**
 * AK Earn browser tag — include once, just before </body>, on public
 * pages where a referred visitor can land.
 *
 * The script sets cookies, so it is loaded only after the visitor presses
 * "Accept all" on the cookie banner. Until then, and after a rejection, the
 * partner code from the link lives in the login session: see
 * AkEarnService::rememberRef().
 *
 * The script is loaded from the master so it stays up to date without a
 * deploy here. Only the site key is exposed, which is public by design:
 * the SDK comment is explicit that no secret is ever used in the
 * browser, and every money event is sent server-side instead.
 *
 * Renders nothing when the connector is not configured, so a site
 * without the key behaves exactly as it did before.
 */
require_once __DIR__ . '/../../services/AttributionService.php';
require_once __DIR__ . '/../../services/AkEarnService.php';

if (defined('AK_SITE_KEY') && AK_SITE_KEY !== '' && defined('AK_MASTER_URL') && AK_MASTER_URL !== ''):
?>
<script>
(function () {
  var started = false;
  function start() {
    if (started) { return; }
    started = true;
    // The visitor may accept on a later page, whose address no longer has
    // the code. The script looks here when it finds no cookie.
    var ref = <?= json_encode(AkEarnService::rememberedRef(), JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    if (ref) {
      try { localStorage.setItem('ak_ref', ref); localStorage.setItem('ak_ref_at', String(Date.now())); } catch (e) {}
    }
    var s = document.createElement('script');
    s.src = <?= json_encode(AK_MASTER_URL . '/connector/ak-connect.js', JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) ?>;
    s.setAttribute('data-site-key', <?= json_encode(AK_SITE_KEY, JSON_HEX_TAG | JSON_HEX_AMP) ?>);
    document.body.appendChild(s);
  }
  if (/(?:^|; )<?= AttributionService::CONSENT_COOKIE ?>=<?= AttributionService::CONSENT_GIVEN ?>(?:;|$)/.test(document.cookie)) { start(); }
  // Sent by cookie_banner.php.
  document.addEventListener('akCookiesAccepted', start);
})();
</script>
<?php endif; ?>
