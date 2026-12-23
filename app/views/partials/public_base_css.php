<?php
/**
 * The look of the public pages: home, login, sign-up, new password.
 *
 * Printed inside <style> of the page itself, so the first screen appears
 * without waiting for a second file. The letters come from this server,
 * never from a font service.
 */
require_once __DIR__ . '/../../helpers/asset_helper.php';
$fontDisplay = assetUrl('fonts/baloo-bhai-2-700.woff2');
$fontText = assetUrl('fonts/hind-vadodara-400.woff2');
$fontTextBold = assetUrl('fonts/hind-vadodara-600.woff2');
?>
  <link rel="preload" href="<?= $fontDisplay ?>" as="font" type="font/woff2" crossorigin>
  <link rel="preload" href="<?= $fontText ?>" as="font" type="font/woff2" crossorigin>
  <style>
    @font-face{font-family:"Baloo Bhai 2";font-weight:700;font-display:swap;src:url(<?= $fontDisplay ?>) format("woff2")}
    @font-face{font-family:"Hind Vadodara";font-weight:400;font-display:swap;src:url(<?= $fontText ?>) format("woff2")}
    @font-face{font-family:"Hind Vadodara";font-weight:600;font-display:swap;src:url(<?= $fontTextBold ?>) format("woff2")}
    :root{--sea:#005f8f;--deep:#003d5c;--ink:#0c2b3a;--soft:#48626f;--mist:#eef6fa;--line:#c9dde7;--gold:#ffb21a;--leaf:#1d7f47;--bad:#b3261e;
      --display:"Baloo Bhai 2","Noto Sans Gujarati","Shruti",sans-serif;--text:"Hind Vadodara","Noto Sans Gujarati","Shruti",system-ui,sans-serif}
    *{box-sizing:border-box}
    html{-webkit-text-size-adjust:100%;scroll-behavior:smooth;scroll-padding-top:76px}
    body{margin:0;background:#fff;color:var(--ink);font:400 1.0625rem/1.55 var(--text)}
    h1,h2,h3{font-family:var(--display);font-weight:700;line-height:1.12;margin:0;text-wrap:balance}
    p,ul,ol{margin:0}
    img{display:block;max-width:100%;height:auto}
    a{color:var(--sea)}
    strong{font-weight:600}
    :focus-visible{outline:3px solid var(--gold);outline-offset:2px}
    .wide{width:min(1160px,100% - 40px);margin-inline:auto}
    .btn{display:inline-flex;align-items:center;justify-content:center;min-height:50px;padding:10px 24px;border:0;border-radius:12px;background:var(--gold);color:#2b1c00;font:700 1.125rem/1.2 var(--display);text-align:center;text-decoration:none;cursor:pointer;box-shadow:0 4px 0 #c97f00;transition:transform .12s,box-shadow .12s}
    .btn:hover{transform:translateY(-1px);box-shadow:0 5px 0 #c97f00}
    .btn:active{transform:translateY(3px);box-shadow:0 1px 0 #c97f00}
    .btn[disabled]{opacity:.7;cursor:progress}
    .btn.plain{background:transparent;color:inherit;box-shadow:inset 0 0 0 2px currentColor}
    .btn.plain:active{transform:none}
    .brand{display:flex;align-items:center;gap:10px;color:inherit;font:700 1.2rem/1.1 var(--display);text-decoration:none}
    .brand img{width:auto;max-height:36px;max-width:150px}
    .brand i{display:grid;place-items:center;flex:none;width:36px;height:36px;border-radius:9px;background:var(--gold);color:#2b1c00;font-style:normal}
    .scene{position:relative;aspect-ratio:14/15;touch-action:pan-y;cursor:grab;user-select:none;-webkit-user-select:none}
    .scene:active{cursor:grabbing}
    .scene>img,.scene>canvas{position:absolute;inset:0;width:100%;height:100%}
    .scene>canvas{opacity:0;transition:opacity .35s}
    .scene.is-live>canvas{opacity:1}
    .scene.is-live>img{opacity:0;transition:opacity .2s .3s}
    @media (prefers-reduced-motion:reduce){*{transition:none!important;animation:none!important;scroll-behavior:auto!important}}
  </style>
