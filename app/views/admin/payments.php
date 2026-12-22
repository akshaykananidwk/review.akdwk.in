<?php
$pageTitle = 'Payments';
$activeMenu = 'payments';
require __DIR__ . '/partials/layout_head.php';

$walletUrl = static fn(mixed $clientId): string => APP_URL . '/admin_wallet.php?client_id=' . (int)$clientId;
?>
<?php if ($flash !== ''): ?><div class="msg"><?= htmlspecialchars($flash) ?></div><?php endif; ?>
<?php if ($error !== ''): ?><div class="err"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="card">
  <h3 style="margin:0 0 6px;color:var(--peacock)">Paid, but credits not added (<?= count($uncredited) ?>)</h3>
  <p style="color:#475569;margin:0 0 12px">
    This list only shows the problem. Check each payment in Razorpay first, then add the credits from
    the business's wallet page or refund the money in Razorpay.
  </p>
  <?php if ($uncheckedCount > 0): ?>
    <div class="err"><strong><?= $uncheckedCount ?> unpaid order<?= $uncheckedCount === 1 ? ' has' : 's have' ?> not been checked with Razorpay yet.</strong>
      Until then this list may be incomplete. Each click checks up to 25.</div>
  <?php endif; ?>
  <form method="post" style="margin:0 0 14px">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="check_razorpay">
    <button class="btn" type="submit">Check with Razorpay</button>
  </form>
  <?php if ($uncredited === []): ?>
    <p style="color:#475569;margin:0"><?= $uncheckedCount > 0 ? 'Nothing found so far.' : 'No such payment found.' ?></p>
  <?php else: ?>
    <div style="overflow:auto">
      <table>
        <thead><tr><th>Date</th><th>Business</th><th>Pack</th><th>Amount</th><th>Credits due</th><th>Added by admin since</th><th>Razorpay payment / order</th><th>What went wrong</th></tr></thead>
        <tbody>
          <?php foreach ($uncredited as $row): ?>
            <tr>
              <td><?= htmlspecialchars((string)$row['created_at']) ?></td>
              <td><a href="<?= $walletUrl($row['client_id']) ?>"><strong><?= htmlspecialchars((string)$row['business_name']) ?></strong></a><br><small><?= htmlspecialchars((string)$row['mobile']) ?></small></td>
              <td><?= htmlspecialchars($row['plan_name'] !== '' ? $row['plan_name'] : '—') ?></td>
              <td>&#8377;<?= (int)$row['amount_inr'] ?></td>
              <td><strong><?= (int)$row['credits_due'] ?></strong></td>
              <td><?= (int)$row['added_by_admin'] ?></td>
              <td><small><?= htmlspecialchars((string)($row['gateway_payment_id'] ?? '—')) ?><br><?= htmlspecialchars((string)$row['gateway_order_id']) ?></small></td>
              <td><?= htmlspecialchars((string)$row['reason']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<div class="card">
  <h3 style="margin:0 0 6px;color:var(--peacock)">All payments (<?= $total ?>)</h3>
  <p style="color:#475569;margin:0 0 10px">&ldquo;Reported to&rdquo; is filled only for customers who accepted cookies.</p>
  <div style="overflow:auto">
    <table>
      <thead><tr><th>Date</th><th>Business</th><th>Pack</th><th>Amount</th><th>Credits added</th><th>Status</th><th>Razorpay payment / order</th><th>Ad source</th><th>Reported to</th></tr></thead>
      <tbody>
        <?php if ($payments === []): ?><tr><td colspan="9">No payments yet.</td></tr><?php endif; ?>
        <?php foreach ($payments as $row): ?>
          <tr>
            <td><?= htmlspecialchars((string)($row['paid_at'] ?? $row['created_at'])) ?></td>
            <td><a href="<?= $walletUrl($row['client_id']) ?>"><?= htmlspecialchars((string)$row['business_name']) ?></a></td>
            <td><?= htmlspecialchars((string)($row['plan_name'] ?? '—')) ?></td>
            <td>&#8377;<?= (int)$row['amount_inr'] ?></td>
            <td><?= (int)$row['credits_credited'] + (int)$row['bonus_credited'] ?></td>
            <td>
              <?php if (isset($uncreditedIds[(int)$row['id']])): ?><strong style="color:#b91c1c">Paid, not credited</strong>
              <?php else: ?><?= htmlspecialchars($row['status'] === 'created' ? 'Not paid' : ucfirst((string)$row['status'])) ?><?php endif; ?>
            </td>
            <td><small><?= htmlspecialchars((string)($row['gateway_payment_id'] ?? '—')) ?><br><?= htmlspecialchars((string)$row['gateway_order_id']) ?></small></td>
            <td><?php $adSource = AttributionService::clean($row); require __DIR__ . '/partials/ad_source.php'; ?></td>
            <td><small>
              <?php $event = $purchaseEvents[(string)$row['gateway_order_id']] ?? null; ?>
              <?php foreach ($event === null ? [] : ['Google Analytics' => $event['ga_status'], 'Meta' => $event['meta_status']] as $service => $state): ?>
                <?php if ($state !== 'off'): ?><?= $service ?>: <?= $state === 'pending' ? 'waiting' : htmlspecialchars((string)$state) ?><br><?php endif; ?>
              <?php endforeach; ?>
              <?php if ($event === null): ?>&mdash;<?php elseif (!empty($event['last_error'])): ?><?= htmlspecialchars((string)$event['last_error']) ?><?php endif; ?>
            </small></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1): ?>
    <p style="margin:12px 0 0">
      <?php if ($page > 1): ?><a href="?page=<?= $page - 1 ?>">&larr; Newer</a><?php endif; ?>
      Page <?= $page ?> of <?= $pages ?>
      <?php if ($page < $pages): ?><a href="?page=<?= $page + 1 ?>">Older &rarr;</a><?php endif; ?>
    </p>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/partials/layout_foot.php'; ?>
