<?php
/**
 * trackEvent(name, params, next): report one key event to Google Analytics.
 *
 * Include on a page that also includes analytics_head.php. Consent is
 * decided there, so events follow the visitor's cookie choice exactly as
 * page views do. Never pass a name, email or phone number.
 *
 * `next` always runs, once: straight away when Analytics is not set up,
 * after it has been told, or after 0.8 seconds if a blocker keeps it from
 * answering. Use it for a redirect, which would otherwise cut the event off.
 */
?>
<script>
function trackEvent(name, params, next){
  var finished = false;
  function finish(){ if (!finished) { finished = true; if (next) { next(); } } }
  if (typeof window.gtag !== 'function') { finish(); return; }
  try { window.gtag('event', name, Object.assign({ event_callback: finish }, params)); }
  catch (e) { finish(); return; }
  setTimeout(finish, 800);
}
</script>
