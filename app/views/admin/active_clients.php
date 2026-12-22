<?php
$pageTitle = 'Active Clients';
$activeMenu = 'active_clients';
require __DIR__ . '/partials/layout_head.php';

$credits = $pricePerReview . ' ક્રેડિટ';
$message = "નમસ્તે {business},\n\n"
    . "{$systemName} માં ક્રેડિટનો નિયમ બદલાયો છે:\n\n"
    . "1. ગ્રાહક \"Post on Google\" બટન દબાવે ત્યારે જ {$credits} કપાશે. સ્ટાર ગમે તેટલા હોય, નિયમ એક જ.\n"
    . "2. એ જ ગ્રાહક 30 દિવસમાં ફરી દબાવે તો બીજી વાર નહીં કપાય.\n"
    . "3. ગ્રાહક તમને પ્રાઇવેટ મેસેજ મોકલે એ ફ્રી છે.\n"
    . "4. એક વાર રિચાર્જ કર્યા પછી ક્રેડિટ કે પ્લાન પૂરો થાય તો તમારી લિંક ખુલ્લી રહેશે, પણ \"Post on Google\" બટન બધા ગ્રાહકો માટે છુપાઈ જશે. રિચાર્જ કરશો એટલે પાછું આવી જશે.\n\n"
    . "આભાર.";
$filterUrl = static fn(array $query): string => '?' . http_build_query(array_filter($query));
$planFilter = $onlyWithPlan ? 'valid' : '';
?>
<style>
  .ac-actions{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 12px}
  .ac-actions .btn{text-decoration:none;display:inline-block;font:inherit;font-weight:700}
  .ac-on{outline:2px solid var(--peacock)}
</style>

<div class="card">
  <h3 style="margin:0 0 6px;color:var(--peacock)">Message for your clients</h3>
  <p style="color:#475569;margin:0 0 8px">Change the text if you like. <code>{business}</code> becomes the business name. The WhatsApp button beside each client opens a chat with this text; you press send.</p>
  <textarea id="acMessage" rows="13" aria-label="Message for your clients"><?= htmlspecialchars($message) ?></textarea>
</div>

<div class="card">
  <h3 style="margin:0 0 10px;color:var(--peacock)">Active clients (<?= count($clients) ?>)</h3>
  <div class="ac-actions">
    <a class="btn btn-ghost <?= $onlyWithPlan ? '' : 'ac-on' ?>" href="?">All active accounts (<?= $total ?>)</a>
    <a class="btn btn-ghost <?= $onlyWithPlan ? 'ac-on' : '' ?>" href="<?= $filterUrl(['plan' => 'valid']) ?>">Plan valid today (<?= count($withPlan) ?>)</a>
  </div>
  <?php if ($clients === []): ?>
    <p style="margin:0">No clients in this list.</p>
  <?php else: ?>
  <div class="ac-actions">
    <button class="btn" type="button" id="acCopy">Copy all mobile numbers</button>
    <a class="btn" href="<?= $filterUrl(['plan' => $planFilter, 'download' => 'csv']) ?>">Download list (CSV)</a>
  </div>
  <div style="overflow:auto">
    <table>
      <thead><tr><th>#</th><th>Business</th><th>Mobile</th><th>Plan</th><th>Credits</th><th>Send</th></tr></thead>
      <tbody>
        <?php foreach ($clients as $i => $client): ?>
          <tr>
            <td><?= $i + 1 ?></td>
            <td><strong><?= htmlspecialchars((string)$client['business_name']) ?></strong><?= trim((string)$client['owner_name']) !== '' ? '<br><small>' . htmlspecialchars((string)$client['owner_name']) . '</small>' : '' ?></td>
            <td class="ac-mobile" style="white-space:nowrap"><?= htmlspecialchars((string)$client['mobile']) ?></td>
            <td><?= htmlspecialchars($client['plan']['label']) ?><?= $client['subscription_valid_until'] ? '<br><small>' . htmlspecialchars((string)$client['subscription_valid_until']) . '</small>' : '' ?></td>
            <td><?= (int)$client['wallet_balance'] ?></td>
            <td>
              <?php if ($client['whatsapp'] !== ''): ?>
                <a class="btn ac-send" style="text-decoration:none;display:inline-block" target="_blank" rel="noopener"
                   data-business="<?= htmlspecialchars((string)$client['business_name']) ?>" href="https://wa.me/<?= $client['whatsapp'] ?>">WhatsApp</a>
              <?php else: ?>No valid mobile<?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<script>
document.querySelectorAll('.ac-send').forEach(function (link) {
  var chat = link.href;
  link.addEventListener('click', function () {
    var text = document.getElementById('acMessage').value.split('{business}').join(link.dataset.business);
    link.href = chat + '?text=' + encodeURIComponent(text);
    link.textContent = 'Opened';
  });
});
var copyButton = document.getElementById('acCopy');
if (copyButton) {
  copyButton.addEventListener('click', async function () {
    var numbers = Array.from(document.querySelectorAll('.ac-mobile'), function (cell) { return cell.textContent.trim(); }).filter(Boolean);
    try {
      await navigator.clipboard.writeText(numbers.join('\n'));
      copyButton.textContent = numbers.length + ' numbers copied';
    } catch (e) {
      copyButton.textContent = 'Could not copy. Please use the CSV download.';
    }
  });
}
</script>

<?php require __DIR__ . '/partials/layout_foot.php'; ?>
