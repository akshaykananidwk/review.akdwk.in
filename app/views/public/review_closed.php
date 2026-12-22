<?php
/**
 * Shown instead of the review page while a business has never recharged.
 * Expects $businessName. Nothing is stored about the visit and no cookie
 * is needed.
 */
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1.0">
  <meta name="robots" content="noindex">
  <title>Review page not open yet</title>
  <style>
    *{box-sizing:border-box}
    body{margin:0;min-height:100vh;background:linear-gradient(180deg,#f7f8fc,#eef2ff);font-family:Segoe UI,Arial,sans-serif;color:#334155;line-height:1.6}
    .wrap{max-width:560px;margin:0 auto;padding:36px 14px}
    .card{background:#fff;border-radius:16px;padding:22px 20px;border-top:5px solid #ff8c1a;box-shadow:0 10px 26px rgba(11,31,77,.1)}
    h1{margin:0 0 10px;color:#0b1f4d;font-size:1.5rem}
    h2{margin:0 0 6px;color:#005f8f;font-size:1.05rem}
    p{margin:0 0 10px}
    .owner{margin-top:18px;padding:16px 20px;background:#fff;border:1px solid #dbe3f0;border-radius:16px;font-size:.95rem}
    ol{margin:0 0 14px;padding-left:20px}
    .btn{display:block;text-align:center;text-decoration:none;border-radius:12px;padding:12px;font-weight:700;color:#005f8f;border:1.5px solid #005f8f}
  </style>
</head>
<body>
<div class="wrap">
  <main class="card">
    <h1><?= htmlspecialchars((string)$businessName) ?></h1>
    <p><strong>Thank you for visiting us!</strong></p>
    <p>Our review page is not open yet. Your phone and the QR code are fine. Until then, please tell us in person how we did. We would love to hear it.</p>
  </main>
  <section class="owner">
    <h2>Is this your business?</h2>
    <p>Recharge once to open this page:</p>
    <ol>
      <li>Log in with your email and password.</li>
      <li>Choose a plan and pay.</li>
      <li>The page opens at once. Your QR code stays the same.</li>
    </ol>
    <a class="btn" href="<?= APP_URL ?>/client_recharge.php" rel="nofollow">Log in and recharge</a>
  </section>
</div>
</body>
</html>
