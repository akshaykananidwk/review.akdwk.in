<?php
/**
 * Shared layout for the policy pages (privacy, terms).
 *
 * Expects: $legalTitle, $legalSubtitle, $legalUpdated, $legalBody (HTML),
 *          $metaDescription, $metaCanonical.
 */
require_once __DIR__ . '/../../services/AkEarnService.php';
AkEarnService::rememberRef();
$systemName = $systemName ?? (defined('APP_NAME') ? APP_NAME : 'Krishna Review System');
$metaTitle = $legalTitle . ' — ' . $systemName;
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1.0">
  <title><?= htmlspecialchars($metaTitle) ?></title>
  <?php require __DIR__ . '/../partials/public_head.php'; ?>
  <style>
    :root{--navy:#0b1f4d;--peacock:#005f8f;--gold:#d4af37;--ink:#1f2937;--muted:#475569;--line:#e2e8f0}
    *{box-sizing:border-box}
    body{margin:0;background:#f7f8fc;color:var(--ink);
         font-family:Segoe UI,Arial,Helvetica,sans-serif;line-height:1.7;font-size:16px}
    a{color:var(--peacock)}
    .topbar{background:linear-gradient(90deg,var(--peacock),var(--navy));color:#fff;padding:14px 18px}
    .topbar .inner{max-width:900px;margin:0 auto;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
    .topbar a{color:#fff;text-decoration:none;font-weight:700}
    .topbar .brand{display:flex;align-items:center;gap:10px;font-weight:800;font-size:1.05rem}
    .topbar img{width:30px;height:30px;border-radius:8px;display:block}
    .wrap{max-width:900px;margin:0 auto;padding:26px 18px 60px}
    .card{background:#fff;border-radius:16px;padding:28px 26px;border-top:5px solid var(--gold);
          box-shadow:0 10px 26px rgba(11,31,77,.08)}
    h1{margin:0 0 6px;color:var(--navy);font-size:1.9rem;line-height:1.25}
    .sub{margin:0 0 4px;color:var(--muted)}
    .updated{margin:0 0 22px;color:var(--muted);font-size:.9rem}
    h2{margin:30px 0 10px;color:var(--peacock);font-size:1.18rem;line-height:1.35}
    h3{margin:20px 0 8px;color:var(--navy);font-size:1rem}
    p,li{color:#334155}
    ul{padding-left:22px}
    li{margin:6px 0}
    /* Tables carry three columns of prose and cannot shrink below the
       width of their longest word. On a phone that pushed the whole page
       sideways, so they scroll inside their own box instead of dragging
       the document with them. */
    .tw{overflow-x:auto;-webkit-overflow-scrolling:touch;margin:14px 0;
        border-radius:10px;border:1px solid var(--line)}
    table{width:100%;border-collapse:collapse;font-size:.94rem;min-width:460px}
    th,td{border:1px solid var(--line);padding:9px 11px;text-align:left;vertical-align:top}
    th{background:#f1f5f9;color:var(--navy)}
    .tw table{border:0}
    .note{background:#fffbeb;border:1px solid #fde68a;color:#78350f;padding:14px;border-radius:12px;margin:18px 0}
    .toc{background:#f8fafc;border:1px solid var(--line);border-radius:12px;padding:14px 18px;margin:18px 0}
    .toc ul{margin:6px 0 0;padding-left:20px}
    .foot{max-width:900px;margin:0 auto;padding:0 18px 40px;color:var(--muted);font-size:.9rem}
    .foot a{margin-right:14px}
    @media print{.topbar,.foot{display:none}.card{box-shadow:none;border:1px solid var(--line)}}
    @media (max-width:560px){.card{padding:20px 16px}h1{font-size:1.5rem}}
  </style>
</head>
<body>
<header class="topbar">
  <div class="inner">
    <a class="brand" href="<?= APP_URL ?>/">
      <img src="<?= APP_URL ?>/assets/favicon-48.png" alt="" width="30" height="30">
      <span><?= htmlspecialchars($systemName) ?></span>
    </a>
    <a href="<?= APP_URL ?>/">&larr; Back to home</a>
  </div>
</header>

<main class="wrap">
  <article class="card">
    <h1><?= htmlspecialchars($legalTitle) ?></h1>
    <?php if (!empty($legalSubtitle)): ?><p class="sub"><?= htmlspecialchars($legalSubtitle) ?></p><?php endif; ?>
    <p class="updated">Last updated: <?= htmlspecialchars($legalUpdated) ?></p>
    <?= $legalBody ?>
  </article>
</main>

<div class="foot">
  <a href="<?= APP_URL ?>/">Home</a>
  <a href="<?= APP_URL ?>/privacy.php">Privacy Policy</a>
  <a href="<?= APP_URL ?>/terms.php">Terms &amp; Conditions</a>
  <span>&copy; <?= date('Y') ?> <?= htmlspecialchars($systemName) ?></span>
</div>

<?php require __DIR__ . '/../partials/cookie_banner.php'; ?>
<?php require __DIR__ . '/../partials/ak_connect_tag.php'; ?>
</body>
</html>
