<?php
/**
 * Top bar (phone) and shop counter (desktop) of the account pages.
 * Expects $sideText, and optionally $barLink = [address, text].
 */
$sideLogo = '';
try {
    $sideLogo = getSystemSetting(getPDO(), 'global_logo_path', '');
    $sideName = getSystemSetting(getPDO(), 'system_name', APP_NAME);
} catch (Throwable) {
    $sideName = APP_NAME;
}
$sideBrand = '<a class="brand" href="' . APP_URL . '/">'
    . ($sideLogo !== ''
        ? '<img src="' . APP_URL . '/' . htmlspecialchars($sideLogo, ENT_QUOTES) . '" alt="">'
        : '<i aria-hidden="true">K</i>')
    . '<span>' . htmlspecialchars($sideName) . '</span></a>';
?>
<header class="bar"><div class="wide"><?= $sideBrand ?>
  <?php if (!empty($barLink)): ?><a href="<?= htmlspecialchars($barLink[0], ENT_QUOTES) ?>"><?= htmlspecialchars($barLink[1]) ?></a><?php endif; ?>
</div></header>
<div class="page">
<aside class="side">
  <?= $sideBrand ?>
  <?php require __DIR__ . '/scene3d.php'; ?>
  <p lang="gu"><?= htmlspecialchars($sideText) ?></p>
</aside>
