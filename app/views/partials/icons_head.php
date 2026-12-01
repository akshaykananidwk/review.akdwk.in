<?php
/**
 * Favicon, device icons and web manifest. Split out from public_head.php
 * so the homepage — which builds its own richer meta and OG block — can
 * pull in just the icons without duplicating anything.
 */
?>
  <link rel="icon" href="<?= APP_URL ?>/favicon.ico" sizes="any">
  <link rel="icon" type="image/svg+xml" href="<?= APP_URL ?>/assets/favicon.svg">
  <link rel="icon" type="image/png" sizes="32x32" href="<?= APP_URL ?>/assets/favicon-32.png">
  <link rel="icon" type="image/png" sizes="16x16" href="<?= APP_URL ?>/assets/favicon-16.png">
  <link rel="apple-touch-icon" sizes="180x180" href="<?= APP_URL ?>/assets/apple-touch-icon.png">
  <link rel="manifest" href="<?= APP_URL ?>/site.webmanifest">
