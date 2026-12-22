<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/config/config.php';
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/helpers/settings_helper.php';
require_once __DIR__ . '/../app/services/AttributionService.php';
require_once __DIR__ . '/../app/services/AkEarnService.php';

AttributionService::remember();
AkEarnService::rememberRef();

$pdo = getPDO();
$systemName     = getSystemSetting($pdo, 'system_name', defined('APP_NAME') ? APP_NAME : 'Krishna Review System');
$helplineNumber = getSystemSetting($pdo, 'helpline_number', getSystemSetting($pdo, 'support_mobile', ''));
$helplineTel    = preg_replace('/[^0-9+]/', '', $helplineNumber) ?? '';

$demoBusiness = 'Sunshine Coffee House';
?>
<?php
// Per-page SEO. Defined before the head partial reads them.
$metaTitle = "Live demo";
$metaDescription = "See exactly what your customer sees when they scan your Google review QR standee.";
$metaCanonical = APP_URL . "/demo.php";
$metaNoindex = false;
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1.0">
  <title>Try Demo - <?= htmlspecialchars($systemName) ?></title>
  <?php require __DIR__ . '/../app/views/partials/public_head.php'; ?>
  <style>
    :root{--peacock:#005f8f;--peacock-dark:#004367;--deepyellow:#f4b400;--gold:#d4af37;--ink:#0f172a;--muted:#475569}
    *{box-sizing:border-box}
    html,body{margin:0;padding:0}
    body{font-family:Segoe UI,Plus Jakarta Sans,Arial,sans-serif;background:#f7f8fc;color:var(--ink);min-height:100vh;display:flex;flex-direction:column}
    .demo-banner{background:linear-gradient(90deg,#fef3c7,#fef9c3);color:#92400e;padding:10px 20px;text-align:center;font-weight:700;font-size:.9rem;border-bottom:1px solid #fde047}
    .demo-banner a{color:#1e293b;font-weight:800;text-decoration:underline}
    .container{max-width:520px;margin:auto;padding:20px;width:100%}
    .biz-card{background:#fff;border-radius:18px;border-top:5px solid var(--deepyellow);box-shadow:0 12px 30px rgba(0,95,143,.12);padding:24px;text-align:center}
    .biz-card h1{margin:0 0 4px;color:var(--peacock);font-size:1.4rem}
    .biz-card .sub{color:var(--muted);font-size:.92rem;margin-bottom:20px}
    .stars{display:flex;justify-content:center;gap:10px;margin:20px 0}
    .star{font-size:2.4rem;cursor:pointer;color:#cbd5e1;transition:transform .15s,color .15s;user-select:none}
    .star:hover,.star.active{color:var(--deepyellow);transform:scale(1.15)}
    .stage{margin-top:18px}
    .actions{display:flex;gap:10px;margin-top:14px;flex-wrap:wrap}
    .btn{flex:1;min-width:160px;padding:12px 16px;border-radius:10px;border:0;font-weight:700;cursor:pointer;font-family:inherit;font-size:.95rem;text-decoration:none;text-align:center;display:inline-flex;align-items:center;justify-content:center;gap:6px}
    .btn-primary{background:linear-gradient(90deg,var(--deepyellow),var(--gold));color:#1e293b}
    .btn-ghost{background:#f1f5f9;color:#0f172a}
    .btn-dark{background:var(--peacock);color:#fff}
    .stage textarea{width:100%;min-height:110px;padding:12px;border:1px solid #cbd5e1;border-radius:10px;font-family:inherit;font-size:1rem}
    .ask{margin:8px 0 12px;padding-left:20px;text-align:left;color:#334155;line-height:1.6}
    .private{margin-top:18px;border-top:1px solid #e2e8f0;padding-top:12px;text-align:left}
    .private summary{cursor:pointer;color:var(--peacock);font-weight:700;margin-bottom:8px}
    .note{margin-top:14px;font-size:.88rem;color:#64748b;text-align:left;line-height:1.5}
    .ok-badge{background:#dcfce7;color:#166534;padding:10px 14px;border-radius:10px;display:inline-block;font-weight:700;margin-top:10px}
    footer{margin-top:auto;padding:16px;text-align:center;background:#fff;border-top:1px solid #e2e8f0;font-size:.88rem;color:var(--muted)}
    footer a{color:var(--peacock);font-weight:700;text-decoration:none}
    .info-tag{display:inline-block;background:#dbeafe;color:#1e40af;padding:3px 10px;border-radius:999px;font-size:.74rem;font-weight:700;margin-bottom:8px;letter-spacing:.4px}
  </style>
</head>
<body>

<div class="demo-banner">
  ★ DEMO MODE — This is a sample experience. <a href="<?= APP_URL ?>/register.php">Get yours →</a>
</div>

<div class="container">
  <div class="biz-card">
    <span class="info-tag">SAMPLE BUSINESS</span>
    <h1><?= htmlspecialchars($demoBusiness) ?></h1>
    <div class="sub">Hi! How was your experience with us today?</div>

    <div class="stars" id="stars">
      <span class="star" data-r="1">★</span>
      <span class="star" data-r="2">★</span>
      <span class="star" data-r="3">★</span>
      <span class="star" data-r="4">★</span>
      <span class="star" data-r="5">★</span>
    </div>

    <div class="stage" id="stage">
      <p style="color:var(--muted);margin:0">Tap any star. Every customer sees the same next step.</p>
    </div>
  </div>
</div>

<footer>
  <div>This was a simulated demo. <a href="<?= APP_URL ?>/register.php">Register your business</a> to get your own QR code.</div>
  <?php if ($helplineNumber !== ''): ?>
    <div style="margin-top:6px">Questions? Call <a href="tel:<?= htmlspecialchars($helplineTel) ?>"><?= htmlspecialchars($helplineNumber) ?></a></div>
  <?php endif; ?>
</footer>

<script>
const stars = document.querySelectorAll('.star');
const stage = document.getElementById('stage');
let started = false;

stars.forEach(function(s){
  s.addEventListener('click', function(){
    const rating = parseInt(s.getAttribute('data-r'), 10);
    stars.forEach(function(el){
      el.classList.toggle('active', parseInt(el.getAttribute('data-r'), 10) <= rating);
    });
    // The next step does not depend on the rating, so it is drawn once.
    if (!started) { started = true; showReviewStep(); }
  });
});

function showReviewStep() {
  stage.innerHTML = `
    <div style="font-weight:700;color:var(--peacock);font-size:1.05rem;text-align:left">Write your review in your own words</div>
    <ul class="ask">
      <li>What did you buy, or what did you come for?</li>
      <li>How was the service?</li>
      <li>What was good, and what could be better?</li>
    </ul>
    <textarea aria-label="Your review" placeholder="Write here in any language"></textarea>
    <div class="actions">
      <button type="button" class="btn btn-primary" id="postBtn">Post on Google</button>
    </div>
    <details class="private">
      <summary>Also send a private message to the business (optional)</summary>
      <textarea aria-label="Your message to the business"></textarea>
      <div class="actions">
        <button type="button" class="btn btn-ghost" id="sendFb">Send to the business</button>
      </div>
    </details>
    <p class="note">Whatever the rating, the customer sees this same page and the same Google button, as Google's review policy requires.</p>
  `;
  document.getElementById('postBtn').addEventListener('click', function(){
    finish('In the real system, the customer\'s own text is copied and Google\'s review page for your business opens.');
  });
  document.getElementById('sendFb').addEventListener('click', function(){
    document.querySelector('.private').innerHTML =
      '<div class="ok-badge">In the real system, this message reaches you in your panel and on WhatsApp.</div>';
  });
}

function finish(text) {
  stage.innerHTML = `
    <div class="ok-badge">${text}</div>
    <div style="margin-top:18px">
      <a href="<?= APP_URL ?>/register.php" class="btn btn-primary">Get this for my business →</a>
    </div>
  `;
}
</script>

<?php require __DIR__ . '/../app/views/partials/ak_connect_tag.php'; ?>
<?php require __DIR__ . '/../app/views/partials/cookie_banner.php'; ?>
<?php require __DIR__ . '/../app/views/partials/whatsapp_button.php'; ?>
</body>
</html>
