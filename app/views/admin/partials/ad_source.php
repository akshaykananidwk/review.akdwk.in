<?php
/**
 * One advertisement source, for an admin table cell.
 * Expects $adSource: the known fields, from AttributionService::clean().
 */
$adParts = array_intersect_key($adSource, ['utm_source' => 1, 'utm_medium' => 1, 'utm_campaign' => 1]);
?>
<?php if ($adSource === []): ?>&mdash;<?php else: ?>
  <?php if ($adParts !== []): ?><strong><?= htmlspecialchars(implode(' / ', $adParts)) ?></strong><br><?php endif; ?>
  <?php foreach (['gclid' => 'Google click', 'fbclid' => 'Meta click'] as $clickField => $clickLabel): ?>
    <?php if (isset($adSource[$clickField])): ?>
      <small style="display:block;max-width:220px;overflow-wrap:anywhere"><?= $clickLabel ?>: <?= htmlspecialchars($adSource[$clickField]) ?></small>
    <?php endif; ?>
  <?php endforeach; ?>
<?php endif; ?>
