<?php
$pageTitle = 'Dashboard';
$activeMenu = 'dashboard';
$clientForLayout = $client;
$clientForLayout['wallet_balance'] = $walletBalance;
require __DIR__ . '/partials/layout_head.php';
?>
<style>
  .dashboard-grid{display:grid;gap:14px;grid-template-columns:1fr}
  @media(min-width:900px){.dashboard-grid{grid-template-columns:1.2fr .8fr}}
  .qr-box{text-align:center;border:1px dashed #cbd5e1;background:#fffdf8;border-radius:12px;padding:14px}
  .alert{margin:0 0 12px;background:#fff7ed;border:1px solid #fdba74;color:#9a3412;padding:10px;border-radius:10px}
  .small-note{font-size:.9rem;color:#475569}
  .pill{display:inline-block;padding:7px 12px;border-radius:999px;font-weight:700;background:#dcfce7;color:#166534}
</style>

<?php if ($newFeedbackCount > 0): ?>
  <div class="alert">
    <?= (int)$newFeedbackCount ?> new private feedback message<?= $newFeedbackCount === 1 ? '' : 's' ?> from customers.
    <a href="<?= APP_URL ?>/client_feedback.php" style="font-weight:700;color:#9a3412">Read now</a>
  </div>
<?php endif; ?>

<div class="kpi-grid">
  <section class="card">
    <div>Wallet Balance</div>
    <div class="v" id="walletBalance"><?= (int)$walletBalance ?></div>
    <div class="small-note">
      <a href="<?= APP_URL ?>/client_recharge.php" style="font-weight:700;color:#16a34a">+ Recharge</a> &middot;
      <a href="<?= APP_URL ?>/client_wallet.php">History &rsaquo;</a>
    </div>
  </section>
  <section class="card">
    <div>Plan Valid Until</div>
    <div class="v" style="font-size:1.25rem">
      <?= $validity['valid_until_human'] !== null ? htmlspecialchars($validity['valid_until_human']) : '&mdash;' ?>
    </div>
    <div class="small-note">
      <?php if ($validity['days_left'] !== null && $validity['days_left'] >= 0): ?>
        <span class="plan-chip plan-<?= htmlspecialchars($validity['state']) ?>" style="padding:2px 9px">
          <?= (int)$validity['days_left'] === 0
              ? 'Last day'
              : (int)$validity['days_left'] . ' day' . ((int)$validity['days_left'] === 1 ? '' : 's') . ' left' ?>
        </span>
      <?php elseif ($validity['days_left'] !== null): ?>
        <span class="plan-chip plan-expired" style="padding:2px 9px">Expired</span>
      <?php else: ?>
        <span class="plan-chip plan-none" style="padding:2px 9px">Not set</span>
      <?php endif; ?>
      &middot; <a href="<?= APP_URL ?>/client_recharge.php" style="font-weight:700;color:#16a34a">Extend</a>
    </div>
  </section>
  <section class="card"><div>Price Per Customer Sent to Google</div><div class="v">&#8377;<?= (int)$pricePerReview ?></div></section>
  <section class="card"><div>Sent to Google Today</div><div class="v" id="todayUsedCount"><?= (int)$todayUsed ?></div></section>
  <section class="card"><div>This Week</div><div class="v" id="weekUsedCount"><?= (int)$weekUsed ?></div></section>
  <section class="card"><div>This Month</div><div class="v" id="monthUsedCount"><?= (int)$monthUsed ?></div></section>
</div>

<div class="card">
  <h3 style="margin:0;color:var(--peacock)">Funnel analytics</h3>
  <p style="color:#475569;font-size:.9rem">What happened after customers scanned your QR code.</p>
  <div class="kpi-grid" style="grid-template-columns:repeat(2,1fr);margin-top:10px">
    <section class="card" style="margin:0"><div>Scans today</div><div class="v"><?= (int)($funnel['scans_today'] ?? 0) ?></div></section>
    <section class="card" style="margin:0"><div>Scans this month</div><div class="v"><?= (int)($funnel['scans_month'] ?? 0) ?></div></section>
    <section class="card" style="margin:0"><div>Chose a star rating today</div><div class="v"><?= (int)($funnel['completed_today'] ?? 0) ?></div></section>
    <section class="card" style="margin:0"><div>Chose a star rating (month)</div><div class="v"><?= (int)($funnel['completed_month'] ?? 0) ?></div></section>
    <section class="card" style="margin:0"><div>Left without rating today</div><div class="v"><?= (int)($funnel['abandoned_today'] ?? 0) ?></div></section>
    <section class="card" style="margin:0"><div>Left without rating (month)</div><div class="v"><?= (int)($funnel['abandoned_month'] ?? 0) ?></div></section>
    <section class="card" style="margin:0"><div>Bounce rate today</div><div class="v"><?= htmlspecialchars((string)($funnel['bounce_rate_today'] ?? 0)) ?>%</div></section>
    <section class="card" style="margin:0"><div>Bounce rate (month)</div><div class="v"><?= htmlspecialchars((string)($funnel['bounce_rate_month'] ?? 0)) ?>%</div></section>
  </div>
</div>

<div class="dashboard-grid">
  <section class="card">
    <h2 style="margin:0;color:var(--peacock)">Welcome, <?= htmlspecialchars($client['business_name']) ?></h2>
    <p style="color:#475569">Your review collection control center.</p>
    <div class="qr-box">
      <h3 style="margin:0 0 8px;color:var(--peacock)">Active QR Code</h3>
      <?php if (!empty($client['qr_image_path'])): ?>
        <img id="qrImage" src="<?= APP_URL . '/' . htmlspecialchars($client['qr_image_path']) ?>" alt="Google review QR code for <?= htmlspecialchars($client['business_name']) ?>" style="max-width:220px;display:block;margin:0 auto 8px">
        <a class="btn" id="downloadQrBtn" href="<?= APP_URL ?>/dashboard_download.php?type=qr">Download QR</a>
        <a class="btn" id="downloadStandeeBtn" href="<?= APP_URL ?>/standee_gallery.php">Choose Standee Design</a>
        <p class="small-note" style="margin-top:10px">Your review link is <strong>permanent</strong> for printed materials. New standee designs reuse this same link.</p>
        <p id="publicReviewLink" style="word-break:break-all"><strong>Public Link:</strong><br><?= htmlspecialchars((string)$client['public_review_url']) ?></p>
      <?php else: ?>
        <p>No active QR found.</p>
      <?php endif; ?>
    </div>
  </section>
  <aside class="card">
    <h2 style="margin:0;color:var(--peacock)">How it works</h2>
    <p style="color:#475569">Every customer gets the same &ldquo;Post on Google&rdquo; button and writes the review in their own words. They can also send you a private message.</p>
    <p style="color:#475569;margin-bottom:0">Please ask every customer for a review, not only the happy ones. Google does not allow choosing.</p>
  </aside>
</div>

<div class="card">
  <h3>Recent Review Activity</h3>
  <div style="overflow:auto">
    <table>
      <thead><tr><th>Sr. No.</th><th>Rating</th><th>Flow</th><th>Review Text</th><th>Created At</th><th>Completed At</th></tr></thead>
      <tbody>
        <?php
        $flowLabels = [
            'pending' => 'Not finished',
            'google_redirect' => 'Google',
            'internal_feedback' => 'Private message',
        ];
        ?>
        <?php if (empty($recentActivities)): ?>
          <tr><td colspan="6">No review activity yet.</td></tr>
        <?php else: ?>
          <?php $srNo = (int)$srStart; foreach ($recentActivities as $row): ?>
            <tr>
              <td><?= $srNo++ ?></td>
              <td><?= htmlspecialchars((string)$row['customer_rating']) ?></td>
              <td><?= htmlspecialchars($flowLabels[(string)$row['flow_type']] ?? (string)$row['flow_type']) ?></td>
              <td style="max-width:380px;white-space:normal"><?= htmlspecialchars((string)($row['review_text'] ?? '-')) ?></td>
              <td><?= htmlspecialchars((string)$row['created_at']) ?></td>
              <td><?= htmlspecialchars((string)$row['completed_at']) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <div style="display:flex;gap:8px;justify-content:center;align-items:center;margin-top:12px;flex-wrap:wrap">
    <?php if ($page > 1): ?>
      <a class="btn" href="<?= APP_URL ?>/dashboard.php?page=<?= (int)($page - 1) ?>">Previous</a>
    <?php endif; ?>
    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
      <?php if ($p === $page): ?>
        <span class="btn" style="opacity:.7;cursor:default">Page <?= (int)$p ?></span>
      <?php else: ?>
        <a class="btn" href="<?= APP_URL ?>/dashboard.php?page=<?= (int)$p ?>">Page <?= (int)$p ?></a>
      <?php endif; ?>
    <?php endfor; ?>
    <?php if ($page < $totalPages): ?>
      <a class="btn" href="<?= APP_URL ?>/dashboard.php?page=<?= (int)($page + 1) ?>">Next</a>
    <?php endif; ?>
  </div>
</div>

<script>
async function refreshDashboardStats(){
  try{
    const res = await fetch('dashboard_stats.php', { headers: { 'Accept': 'application/json' } });
    if(!res.ok) return;
    const data = await res.json();
    if(!data.ok) return;
    document.getElementById('walletBalance').textContent = data.walletBalance;
    document.getElementById('todayUsedCount').textContent = data.todayUsed;
    document.getElementById('weekUsedCount').textContent = data.weekUsed;
    document.getElementById('monthUsedCount').textContent = data.monthUsed;
    showCreditNotice(data.creditStatus);
  }catch(e){ /* silent */ }
}
// The notice itself is drawn by the panel layout, on every page.
function showCreditNotice(credits){
  const notice = document.getElementById('creditNotice');
  if (!notice || !credits) return;
  notice.hidden = credits.state !== 'low' && credits.state !== 'empty';
  notice.classList.toggle('notice-expired', credits.state === 'empty');
  notice.classList.toggle('notice-warning', credits.state === 'low');
  notice.querySelector('strong').textContent = credits.headline;
  notice.querySelector('span').textContent = credits.detail;
}
setInterval(refreshDashboardStats, 5000);
</script>

<?php require __DIR__ . '/partials/layout_foot.php'; ?>
