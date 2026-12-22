<?php
/**
 * Floating WhatsApp button for the public marketing pages.
 *
 * Include after cookie_banner.php. The number comes from Global Settings:
 * the WhatsApp button number, else the helpline, else the support mobile.
 * Without a number nothing is shown.
 *
 * A tap is reported as whatsapp_click by the link listener in
 * analytics_head.php, for visitors who accepted cookies.
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../services/WhatsAppService.php';

$waNumber = $waName = '';
try {
    $waPdo = getPDO();
    foreach (['public_whatsapp_number', 'helpline_number', 'support_mobile'] as $waSetting) {
        $waNumber = (new WhatsAppService($waPdo))->normalizeMobile(getSystemSetting($waPdo, $waSetting, ''));
        if ($waNumber !== '') {
            break;
        }
    }
    $waName = getSystemSetting($waPdo, 'system_name', APP_NAME);
} catch (Throwable) {
    // No button is better than no page.
}
if ($waNumber !== ''):
?>
<a id="waButton" href="https://wa.me/<?= $waNumber ?>?text=<?= rawurlencode('Hello, I would like to know more about ' . $waName . '.') ?>"
   target="_blank" rel="noopener" aria-label="Chat with us on WhatsApp"
   style="position:fixed;right:16px;bottom:16px;z-index:9000;width:56px;height:56px;border-radius:50%;background:#128c7e;
          display:flex;align-items:center;justify-content:center;box-shadow:0 6px 18px rgba(0,0,0,.28)">
  <svg width="32" height="32" viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><path d="M12.04 2a9.9 9.9 0 0 0-8.5 14.98L2 22l5.17-1.5A9.93 9.93 0 1 0 12.04 2Zm0 18.1a8.2 8.2 0 0 1-4.18-1.15l-.3-.18-3.07.9.92-2.98-.2-.31A8.2 8.2 0 1 1 12.04 20.1Zm4.5-6.14c-.25-.12-1.46-.72-1.68-.8-.23-.08-.4-.12-.56.13-.17.24-.64.8-.79.96-.14.17-.29.19-.54.06a6.7 6.7 0 0 1-3.35-2.93c-.25-.43.25-.4.72-1.34.08-.16.04-.3-.02-.42-.06-.13-.56-1.35-.77-1.85-.2-.48-.4-.42-.56-.42h-.47c-.17 0-.43.06-.66.3-.22.25-.86.85-.86 2.07 0 1.22.89 2.4 1.01 2.56.13.17 1.75 2.67 4.23 3.74 1.57.68 2.19.74 2.98.62.48-.07 1.46-.6 1.67-1.17.2-.58.2-1.07.14-1.18-.06-.1-.22-.16-.47-.28Z"/></svg>
</a>
<script>
// Stay above the cookie banner while it is open.
(function () {
  var button = document.getElementById('waButton'), banner = document.getElementById('akCookieBanner');
  if (!banner) { return; }
  function place() { button.style.bottom = (banner.hidden ? 0 : banner.offsetHeight) + 16 + 'px'; }
  new MutationObserver(place).observe(banner, { attributes: true, attributeFilter: ['hidden'] });
  window.addEventListener('resize', place);
  place();
})();
</script>
<?php endif; ?>
