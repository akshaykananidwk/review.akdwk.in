<?php
/**
 * trackEvent(name, params, next): report one key event.
 *
 * Goes to Google Analytics under `name`, and to Meta Pixel under the
 * standard event it matches. Does nothing unless the visitor accepted
 * cookies (see analytics_head.php). Never pass a name, email or phone
 * number. A purchase is not reported here but from the server, once Razorpay
 * has confirmed it: see PurchaseEventService.
 *
 * `next` always runs, once: straight away when no tag is running, or after
 * at most 0.8 seconds. Use it for a redirect, which would otherwise cut
 * the event off.
 *
 * Include with require_once: analytics_head.php may already have done so.
 */
?>
<script>
function trackEvent(name, params, next){
  params = params || {};
  var finished = false;
  function finish(){ if (!finished) { finished = true; if (next) { next(); } } }
  if (!window.akTagsStarted) { finish(); return; }
  try {
    if (window.fbq) {
      var standard = { sign_up: 'CompleteRegistration', call_click: 'Contact', whatsapp_click: 'Contact' }[name];
      if (standard) { window.fbq('track', standard, standard === 'Contact' ? { content_category: name } : {}); }
    }
    // The Pixel does not report back, so with it the full wait is used.
    if (window.gtag) { window.gtag('event', name, Object.assign(window.fbq ? {} : { event_callback: finish }, params)); }
  } catch (e) { finish(); return; }
  setTimeout(finish, 800);
}
</script>
