<?php
/**
 * trackEvent(name, params, next): report one key event.
 *
 * Goes to Google Analytics under `name`, and to Meta Pixel under the
 * standard event it matches. Does nothing unless the visitor accepted
 * cookies (see analytics_head.php). Never pass a name, email or phone
 * number.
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
      var standard = { sign_up: 'CompleteRegistration', purchase: 'Purchase', call_click: 'Contact', whatsapp_click: 'Contact' }[name];
      var details = {};
      if (name === 'purchase') {
        details = { value: params.value, currency: params.currency, content_type: 'product',
          content_ids: params.items.map(function(item){ return item.item_id; }) };
      } else if (standard === 'Contact') {
        details = { content_category: name };
      }
      if (standard) { window.fbq('track', standard, details, params.transaction_id ? { eventID: params.transaction_id } : {}); }
    }
    // The Pixel does not report back, so with it the full wait is used.
    if (window.gtag) { window.gtag('event', name, Object.assign(window.fbq ? {} : { event_callback: finish }, params)); }
  } catch (e) { finish(); return; }
  setTimeout(finish, 800);
}
</script>
