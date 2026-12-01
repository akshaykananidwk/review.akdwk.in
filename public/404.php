<?php
declare(strict_types=1);

/**
 * Custom 404. Reached through the ErrorDocument rule in .htaccess.
 *
 * Sends a real 404 status — a "soft 404" that answers 200 gets the page
 * indexed by Google as if it were content.
 */

require_once __DIR__ . '/../app/config/config.php';
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/helpers/settings_helper.php';

http_response_code(404);

$systemName = defined('APP_NAME') ? APP_NAME : 'Krishna Review System';
try {
    $pdo = getPDO();
    $systemName = getSystemSetting($pdo, 'system_name', $systemName);
} catch (Throwable) {
    // A 404 page must render even when the database is down.
}

$metaTitle = 'Page not found — ' . $systemName;
$metaDescription = 'The page you were looking for does not exist.';
$metaNoindex = true;
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1.0">
  <title><?= htmlspecialchars($metaTitle) ?></title>
  <?php require __DIR__ . '/../app/views/partials/public_head.php'; ?>
  <style>
    :root{--navy:#0b1f4d;--peacock:#005f8f;--gold:#d4af37;--muted:#475569}
    *{box-sizing:border-box}
    body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;
         background:linear-gradient(180deg,#f7f8fc,#eef2ff);
         font-family:Segoe UI,Arial,Helvetica,sans-serif;color:#1f2937;padding:24px}
    .card{background:#fff;border-radius:18px;padding:40px 32px;max-width:560px;width:100%;
          text-align:center;border-top:5px solid var(--gold);box-shadow:0 14px 34px rgba(11,31,77,.12)}
    .code{font-size:4.6rem;font-weight:900;color:var(--peacock);line-height:1;margin:0;
          letter-spacing:-2px;font-variant-numeric:tabular-nums}
    h1{margin:6px 0 10px;font-size:1.4rem;color:var(--navy)}
    p{color:var(--muted);line-height:1.65;margin:0 0 22px}
    .actions{display:flex;gap:10px;justify-content:center;flex-wrap:wrap}
    .btn{display:inline-block;text-decoration:none;border-radius:12px;padding:12px 22px;font-weight:700}
    .primary{background:linear-gradient(90deg,#f4b400,var(--gold));color:#1e293b}
    .ghost{border:2px solid var(--peacock);color:var(--peacock)}
    .links{margin-top:24px;font-size:.88rem;color:var(--muted)}
    .links a{color:var(--peacock);margin:0 8px}
    @media (max-width:420px){.card{padding:30px 20px}.code{font-size:3.6rem}}
  </style>
</head>
<body>
  <main class="card">
    <p class="code">404</p>
    <h1>We couldn&rsquo;t find that page</h1>
    <p>
      The link may be old, or the address may have a typo in it.
      Nothing is wrong with your account.
    </p>
    <div class="actions">
      <a class="btn primary" href="<?= APP_URL ?>/">Go to homepage</a>
      <a class="btn ghost" href="<?= APP_URL ?>/login.php">Sign in</a>
    </div>
    <p class="links">
      <a href="<?= APP_URL ?>/register.php">Register a business</a>
      <a href="<?= APP_URL ?>/privacy.php">Privacy</a>
      <a href="<?= APP_URL ?>/terms.php">Terms</a>
    </p>
  </main>
<?php require __DIR__ . '/../app/views/partials/cookie_banner.php'; ?>
</body>
</html>
