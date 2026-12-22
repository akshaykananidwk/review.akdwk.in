<?php
$pageTitle = 'Customer Feedback';
$activeMenu = 'feedback';
$clientForLayout = $client;
require __DIR__ . '/partials/layout_head.php';
?>
<style>
  .fb-item{border-top:1px solid #e2e8f0;padding:14px 0}
  .fb-item:first-of-type{border-top:0}
  .fb-top{display:flex;flex-wrap:wrap;gap:6px 12px;align-items:center}
  .fb-stars{color:#b45309;font-size:1.15rem;letter-spacing:1px;white-space:nowrap}
  .fb-stars span{color:#cbd5e1}
  .fb-date{color:#475569;font-size:.88rem}
  .fb-new{background:#fee2e2;color:#991b1b}
  .fb-text{margin:8px 0;color:#0f172a;line-height:1.5;overflow-wrap:anywhere}
  .fb-who{color:#475569;font-size:.92rem;overflow-wrap:anywhere}
</style>

<div class="card">
  <h3>Private feedback from customers</h3>
  <p style="color:#475569;margin:0 0 10px">Messages customers chose to send you privately, whatever rating they gave. They are not shown publicly. The same customer may also have posted on Google.</p>
  <?php if ($rows === []): ?>
    <p style="color:#475569">No feedback yet. When a customer writes to you, it appears here and you get a WhatsApp message.</p>
  <?php else: ?>
    <?php foreach ($rows as $row): $stars = max(0, min(5, (int)$row['rating'])); ?>
      <article class="fb-item">
        <div class="fb-top">
          <span class="fb-stars" role="img" aria-label="<?= $stars ?> out of 5 stars"><?= str_repeat('&#9733;', $stars) ?><span><?= str_repeat('&#9733;', 5 - $stars) ?></span></span>
          <span class="fb-date"><?= htmlspecialchars(date('d M Y, h:i A', strtotime((string)$row['created_at']) ?: time())) ?></span>
          <?php if ($row['status'] === 'new'): ?><span class="pill fb-new">New</span><?php endif; ?>
        </div>
        <p class="fb-text"><?= nl2br(htmlspecialchars((string)$row['feedback_text'])) ?></p>
        <div class="fb-who">
          <?= htmlspecialchars(trim((string)$row['customer_name']) ?: 'Name not given') ?> &middot;
          <?= htmlspecialchars(trim((string)$row['customer_mobile']) ?: 'Mobile not given') ?>
        </div>
      </article>
    <?php endforeach; ?>
    <?php if ($totalPages > 1): ?>
      <div style="display:flex;gap:8px;justify-content:center;align-items:center;margin-top:12px;flex-wrap:wrap">
        <?php if ($page > 1): ?><a class="btn btn-ghost" href="?page=<?= $page - 1 ?>">Previous</a><?php endif; ?>
        <span style="color:#475569">Page <?= $page ?> of <?= $totalPages ?></span>
        <?php if ($page < $totalPages): ?><a class="btn btn-ghost" href="?page=<?= $page + 1 ?>">Next</a><?php endif; ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/partials/layout_foot.php'; ?>
