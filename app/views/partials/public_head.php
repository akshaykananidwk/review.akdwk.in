<?php
/**
 * Shared <head> extras for every public page.
 *
 * Include inside <head>. Expects (all optional):
 *   $metaTitle        page title, for og:title / twitter:title
 *   $metaDescription  one-sentence description
 *   $metaCanonical    absolute canonical URL
 *   $metaNoindex      true for pages search engines must not list
 *   $metaImage        absolute OG image URL
 *
 * The homepage builds its own richer set from Global Settings; this is
 * for every other page, which previously shipped a bare <title> and
 * nothing else.
 */

$metaTitle = (string)($metaTitle ?? (defined('APP_NAME') ? APP_NAME : 'Krishna Review System'));
$metaDescription = (string)($metaDescription ?? '');
$metaCanonical = (string)($metaCanonical ?? '');
$metaNoindex = (bool)($metaNoindex ?? false);
$metaImage = (string)($metaImage ?? (defined('APP_URL') ? APP_URL . '/assets/og-default.png' : ''));
?>
<?php if ($metaDescription !== ''): ?>
  <meta name="description" content="<?= htmlspecialchars($metaDescription, ENT_QUOTES) ?>">
<?php endif; ?>
<?php if ($metaCanonical !== ''): ?>
  <link rel="canonical" href="<?= htmlspecialchars($metaCanonical, ENT_QUOTES) ?>">
<?php endif; ?>
<?php if ($metaNoindex): ?>
  <meta name="robots" content="noindex,nofollow">
<?php else: ?>
  <meta name="robots" content="index,follow,max-image-preview:large">
<?php endif; ?>
  <meta name="theme-color" content="#005f8f">
  <meta name="format-detection" content="telephone=no">

<?php require __DIR__ . '/icons_head.php'; ?>

  <meta property="og:type" content="website">
  <meta property="og:title" content="<?= htmlspecialchars($metaTitle, ENT_QUOTES) ?>">
<?php if ($metaDescription !== ''): ?>
  <meta property="og:description" content="<?= htmlspecialchars($metaDescription, ENT_QUOTES) ?>">
<?php endif; ?>
<?php if ($metaCanonical !== ''): ?>
  <meta property="og:url" content="<?= htmlspecialchars($metaCanonical, ENT_QUOTES) ?>">
<?php endif; ?>
<?php if ($metaImage !== ''): ?>
  <meta property="og:image" content="<?= htmlspecialchars($metaImage, ENT_QUOTES) ?>">
  <meta property="og:image:width" content="1200">
  <meta property="og:image:height" content="630">
  <meta name="twitter:image" content="<?= htmlspecialchars($metaImage, ENT_QUOTES) ?>">
<?php endif; ?>
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:title" content="<?= htmlspecialchars($metaTitle, ENT_QUOTES) ?>">
<?php if ($metaDescription !== ''): ?>
  <meta name="twitter:description" content="<?= htmlspecialchars($metaDescription, ENT_QUOTES) ?>">
<?php endif; ?>
<?php require __DIR__ . '/analytics_head.php'; ?>
