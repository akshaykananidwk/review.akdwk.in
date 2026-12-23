<?php
/** Admin > Reports. Variables come from AdminReportsController::index(). */
$pageTitle = 'Reports';
$activeMenu = 'reports';
require_once __DIR__ . '/partials/report_helpers.php';
require __DIR__ . '/partials/layout_head.php';

$lastDay = $to->modify('-1 day');
$dates = $from->format('j M Y') . ($from < $lastDay ? ' – ' . $lastDay->format('j M Y') : '');
$link = static fn(array $more): string => APP_URL . '/admin_reports.php?' . http_build_query($more);
$chosen = ['preset' => $period['key']] + ($period['key'] === 'custom' ? ['from' => $from->format('Y-m-d'), 'to' => $lastDay->format('Y-m-d')] : []);
$pageNames = [
    '/' => 'Home page', '/register.php' => 'Register', '/login.php' => 'Login', '/demo.php' => 'Demo',
    '/forgot_password.php' => 'Forgot password', '/privacy.php' => 'Privacy policy', '/terms.php' => 'Terms',
];
$tiles = [
    ['visitors', 'Website visitors', 'વેબસાઈટ પર આવેલા લોકો', rnum($now['views']) . ' page views'],
    ['scans', 'QR scans', 'QR કેટલી વાર ખૂલ્યો', rnum($now['people']) . ' different people'],
    ['google', 'Google button pressed', 'Google સુધી પહોંચ્યા', ''],
    ['feedback', 'Private feedback', '1-3 સ્ટાર, દુકાનદારને ખાનગી', ''],
    ['businesses', 'New businesses', 'નવા જોડાયેલા', ''],
    ['income', 'Recharge income', 'આવેલા રૂપિયા', ''],
];
$glanceRows = [
    'visitors' => 'Website visitors', 'views' => 'Website page views', 'scans' => 'QR scans', 'people' => 'People who scanned',
    'google' => 'Google button pressed', 'feedback' => 'Private feedback', 'businesses' => 'New businesses', 'income' => 'Recharge income (₹)',
];
$callLists = [
    'unfinished_payment' => ['Payment started, not finished', 'પેમેન્ટ શરૂ કર્યું, પૂરું ન કર્યું (30 દિવસ)', 'Tried on'],
    'never_paid' => ['Registered, never recharged', 'જોડાયા, પણ રિચાર્જ નથી કર્યું', 'Registered'],
    'plan_ending' => ['Plan ended or ending within 7 days', 'પ્લાન પૂરો થયો કે થવાનો છે', 'Valid until'],
    'low_wallet' => ['Wallet nearly empty', 'Wallet ખાલી થવા આવ્યું', 'Credits left'],
    'quiet' => ['Active, but no scan for 14 days', 'ચાલુ છે, પણ 14 દિવસથી સ્કેન નથી', 'Last scan'],
];
$shareLinks = [
    'WhatsApp message or status' => 'whatsapp', 'Instagram bio' => 'instagram', 'Facebook page or post' => 'facebook',
    'YouTube description' => 'youtube', 'Google Business Profile' => 'gbp', 'QR on visiting card or poster' => 'card',
];
$chart = static function (string $title, string $field, string $unit) use ($timeline): string {
    return rcolumns($title, array_map(static fn(array $r): array => [
        'label' => $r['label'], 'value' => $r[$field], 'tip' => $r['label'] . ': ' . rnum($r[$field]) . ' ' . $unit,
    ], $timeline['rows']));
};
$day = static fn(mixed $d): string => $d === null || $d === '' ? 'Never' : date('j M Y', strtotime((string)$d));
?>
<style>
  .rep{--ink:#1f2937;--soft:#5b6778;--line:#e5e7eb;--mark:#005f8f;--track:#e6f0f5;font-variant-numeric:tabular-nums}
  .rep .card{border-top-width:3px;box-shadow:0 4px 14px rgba(0,95,143,.07)}
  .rep h2{margin:0;color:var(--mark);font-size:1.35rem}
  .rep h3{margin:0;color:var(--mark);font-size:1.08rem}
  .rep h4{margin:18px 0 6px;font-size:.95rem}
  .rep .gu{margin:2px 0 12px;color:var(--soft);font-size:.86rem;line-height:1.5}
  .rep .head{display:flex;justify-content:space-between;align-items:flex-start;gap:10px;flex-wrap:wrap}
  .rep .chips{display:flex;flex-wrap:wrap;gap:6px;margin-top:12px}
  .rep .chips a{padding:8px 13px;border-radius:999px;background:#eef2f6;color:var(--ink);font-weight:600;font-size:.87rem;text-decoration:none}
  .rep .chips a.on{background:var(--mark);color:#fff}
  .rep .own{display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end;margin-top:12px}
  .rep .own label{font-size:.8rem;color:var(--soft)}
  .rep .own input{width:150px;padding:8px}
  .rep .tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(135px,1fr));gap:12px;margin-bottom:14px}
  .rep .tile{background:#fff;border-radius:14px;padding:14px;box-shadow:0 4px 14px rgba(0,95,143,.07)}
  .rep .tile b{display:block;font-size:1.75rem;line-height:1.25;color:var(--ink)}
  .rep .tile .name{font-weight:700;font-size:.88rem;color:var(--mark)}
  .rep .tile .gu{margin:0;font-size:.78rem}
  .rep .tile .more,.rep .chg{display:block;font-size:.78rem;color:var(--soft)}
  .rep .chg.good{color:#15703a}.rep .chg.bad{color:#b3261e}
  .rep .wide{overflow-x:auto}
  .rep .cap{max-height:560px;overflow-y:auto}
  .rep table{font-size:.88rem}
  .rep th,.rep td{padding:8px 10px;white-space:nowrap}
  .rep td.name{white-space:normal;min-width:150px;overflow-wrap:anywhere}
  .rep .r{text-align:right}
  .rep td.b{width:26%;min-width:80px;vertical-align:middle}
  .rep tr.now td,.rep td.now,.rep th.now{background:#f0f7fb}
  .rep .bar{display:block;height:10px;background:var(--track);border-radius:0 4px 4px 0}
  .rep .bar i{display:block;height:100%;background:var(--mark);border-radius:0 4px 4px 0}
  .rep .two{display:grid;gap:14px 26px;grid-template-columns:minmax(0,1fr)}
  @media(min-width:980px){.rep .two{grid-template-columns:repeat(2,minmax(0,1fr))}}
  .rep .chart{margin:0 0 8px}
  .rep .chart figcaption{font-weight:700;font-size:.9rem;margin-bottom:6px}
  .rep .plot{position:relative;border-top:1px solid var(--line);border-bottom:1px solid #b8c2cf;height:150px}
  .rep .plot .top{position:absolute;top:2px;left:0;font-size:.72rem;color:var(--soft)}
  .rep .cols{display:flex;height:100%;padding-left:34px}
  .rep .col{flex:1;display:flex;align-items:flex-end;justify-content:center;padding:0 1px;outline:0}
  .rep .col i{display:block;width:100%;max-width:24px;background:var(--mark);border-radius:4px 4px 0 0}
  .rep .col:hover,.rep .col:focus-visible{background:#f0f4f8}
  .rep .axis{position:relative;height:18px;margin-left:34px;font-size:.72rem;color:var(--soft)}
  .rep .axis span{position:absolute;transform:translateX(-50%);white-space:nowrap}
  .rep ol.advice{margin:0;padding:0;list-style:none;display:grid;gap:10px}
  .rep ol.advice li{padding:11px 13px;background:#fff9e6;border-radius:10px;line-height:1.5}
  .rep ol.advice b{display:block}
  .rep .steps{display:grid;gap:10px}
  .rep .steps div{display:grid;grid-template-columns:minmax(120px,1fr) minmax(0,2fr) auto;gap:10px;align-items:center;font-size:.9rem}
  .rep .note{padding:10px 12px;background:#f1f5f9;border-radius:10px;font-size:.86rem;line-height:1.55;margin:0 0 12px}
  .rep details{border-top:1px solid var(--line);padding:10px 0}
  .rep summary{cursor:pointer;font-weight:700}
  .rep summary span{font-weight:400;color:var(--soft)}
  .rep .links div{display:flex;flex-wrap:wrap;gap:6px 10px;align-items:center;padding:8px 0;border-top:1px solid var(--line);font-size:.88rem}
  .rep .links code{flex:1 1 230px;overflow-wrap:anywhere;color:var(--soft)}
  .rep .links b{flex:0 0 210px}
  .rep .guide{line-height:1.7;padding-left:20px;font-size:.92rem}
  .rep a{color:var(--mark)}
  .rep a.btn{color:#1e293b;text-decoration:none}
  #repTip{position:fixed;z-index:99;pointer-events:none;background:#1f2937;color:#fff;font-size:.8rem;padding:6px 9px;border-radius:7px;white-space:nowrap}
  .rep .fold th{white-space:normal;vertical-align:bottom}
  .rep .glance td:first-child,.rep .glance th:first-child{position:sticky;left:0;background:#fff}
  @media(max-width:600px){
    .rep th,.rep td{padding:8px 6px}
    .rep td.name{min-width:88px}
    .rep .b{display:none}
    .rep .glance td:first-child{white-space:normal;min-width:98px;max-width:98px}
  }
  @media print{
    @page{size:A4;margin:12mm}
    .admin-sidebar,.admin-topbar,.sidebar-backdrop,.rep .no-print,#repTip{display:none!important}
    body{background:#fff}
    .admin-content{padding:0}
    .rep .card,.rep .tile{box-shadow:none;border:1px solid var(--line)}
    .rep .tile,.rep tr,.rep .chart,.rep li,.rep .steps{break-inside:avoid}
    .rep h3,.rep h4,.rep .gu,.rep summary{break-after:avoid}
    .rep .two{grid-template-columns:repeat(2,minmax(0,1fr))}
    .rep table{font-size:.66rem}.rep th,.rep td{padding:4px}.rep td.name{min-width:90px}
    .rep .plot{height:100px}
    .rep li{padding:6px 10px!important;font-size:.8rem}
    .rep .tiles{grid-template-columns:repeat(3,1fr)}
    .rep .wide,.rep .cap{overflow:visible;max-height:none}
    .rep *{-webkit-print-color-adjust:exact;print-color-adjust:exact}
  }
</style>
<div class="rep">

<?php if ($flash !== ''): ?><div class="msg"><?= rh($flash) ?></div><?php endif; ?>
<?php if ($flashError !== ''): ?><div class="err"><?= rh($flashError) ?></div><?php endif; ?>

<section class="card">
  <div class="head">
    <div>
      <h2><?= rh($period['label']) ?></h2>
      <p class="gu" style="margin-bottom:0"><?= rh($dates) ?> · <?= rh($systemName) ?> · prepared <?= date('j M Y, g:i a') ?></p>
    </div>
    <button class="btn no-print" type="button" id="repPrint">Download PDF / Print</button>
  </div>
  <nav class="chips no-print" aria-label="Period">
    <?php foreach (ReportService::PRESETS as $key => $label): if ($key === 'custom') { continue; } ?>
      <a href="<?= rh($link(['preset' => $key])) ?>"<?= $period['key'] === $key ? ' class="on" aria-current="true"' : '' ?>><?= rh($label) ?></a>
    <?php endforeach; ?>
  </nav>
  <form method="get" class="own no-print">
    <input type="hidden" name="preset" value="custom">
    <div><label for="repFrom">From</label><input id="repFrom" type="date" name="from" max="<?= date('Y-m-d') ?>" value="<?= rh($from->format('Y-m-d')) ?>"></div>
    <div><label for="repTo">To</label><input id="repTo" type="date" name="to" max="<?= date('Y-m-d') ?>" value="<?= rh($lastDay->format('Y-m-d')) ?>"></div>
    <button class="btn" type="submit">Show</button>
  </form>
</section>

<div class="tiles">
  <?php foreach ($tiles as [$key, $name, $gu, $more]): ?>
    <div class="tile">
      <span class="name"><?= rh($name) ?></span>
      <p class="gu"><?= rh($gu) ?></p>
      <b><?= $key === 'income' ? '₹' : '' ?><?= rnum($now[$key]) ?></b>
      <?php if ($more !== ''): ?><span class="more"><?= rh($more) ?></span><?php endif; ?>
      <?= rchange($now[$key], $before[$key] ?? null, $key !== 'feedback') ?>
    </div>
  <?php endforeach; ?>
</div>

<section class="card">
  <h3>All periods side by side</h3>
  <p class="gu">આજે, કાલે, અઠવાડિયું, મહિનો અને વર્ષ, બધું એકસાથે</p>
  <div class="wide"><table class="glance fold">
    <thead><tr><th></th><?php foreach ($glance as $key => $g): ?><th class="r<?= $period['key'] === $key ? ' now' : '' ?>"><?= rh($g['label']) ?></th><?php endforeach; ?></tr></thead>
    <tbody>
      <?php foreach ($glanceRows as $field => $name): ?>
        <tr><td><?= rh($name) ?></td><?php foreach ($glance as $key => $g): ?><td class="r<?= $period['key'] === $key ? ' now' : '' ?>"><?= rnum($g['figures'][$field]) ?></td><?php endforeach; ?></tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
</section>

<section class="card">
  <h3>What to do next</h3>
  <p class="gu">આંકડા જોઈને: મહેનત ક્યાં કરવી</p>
  <?php if ($advice === []): ?><p class="note">અત્યારે કંઈ તાત્કાલિક કરવા જેવું દેખાતું નથી.</p><?php endif; ?>
  <ol class="advice">
    <?php foreach ($advice as $a): ?><li><b><?= rh($a['title']) ?></b><?= rh($a['text']) ?></li><?php endforeach; ?>
  </ol>
</section>

<section class="card">
  <h3><?= ['hour' => 'Hour by hour', 'day' => 'Day by day', 'month' => 'Month by month'][$timeline['unit']] ?></h3>
  <p class="gu">ક્યારે વધારે અને ક્યારે ઓછું</p>
  <div class="two">
    <?= $chart('Website visitors', 'visitors', 'visitors') ?>
    <?= $chart('QR scans', 'scans', 'scans') ?>
  </div>
  <details class="no-print"><summary>Show as a table</summary>
    <div class="wide"><table>
      <thead><tr><th></th><th class="r">Visitors</th><th class="r">Page views</th><th class="r">QR scans</th><th class="r">People</th><th class="r">Google</th><th class="r">New businesses</th></tr></thead>
      <tbody><?php foreach (array_reverse($timeline['rows']) as $r): ?>
        <tr><td><?= rh($r['label']) ?></td><td class="r"><?= rnum($r['visitors']) ?></td><td class="r"><?= rnum($r['views']) ?></td><td class="r"><?= rnum($r['scans']) ?></td><td class="r"><?= rnum($r['people']) ?></td><td class="r"><?= rnum($r['google']) ?></td><td class="r"><?= rnum($r['businesses']) ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
  </details>
</section>

<section class="card">
  <h3>Where website visitors come from</h3>
  <p class="gu">લોકો ક્યાંથી આવે છે, અને એમાંથી કેટલા બિઝનેસ જોડાય છે</p>
  <?php if ($website['since'] === null || $website['since'] > $from): ?>
    <p class="note">
      <?php if ($website['since'] === null): ?>મુલાકાતી ગણવાનું હમણાં જ ચાલુ થયું છે. પહેલો મુલાકાતી આવશે એટલે અહીં દેખાશે.
      <?php else: ?>મુલાકાતી ગણવાનું <?= rh($website['since']->format('j M Y')) ?> થી ચાલુ થયું છે, એટલે એ પહેલાંના દિવસની માહિતી અહીં નથી.<?php endif; ?>
      <?php if ($website['old_home_opens'] > 0): ?>એ પહેલાં હોમ પેજ <?= rnum($website['old_home_opens']) ?> વાર ખૂલ્યું હતું (જૂની ગણતરી, એમાં રોબોટ પણ આવી જાય).<?php endif; ?>
    </p>
  <?php endif; ?>
  <?php $largest = max(1, ...array_column($website['sources'], 'visitors') ?: [1]); ?>
  <div class="wide"><table class="fold">
    <thead><tr><th>Source</th><th class="r">Visitors</th><th class="b"></th><th class="r">Opened Register</th><th class="r">Joined</th><th class="r">Paid</th><th class="r">Income</th></tr></thead>
    <tbody>
      <?php foreach ($website['sources'] as $name => $s): ?>
        <tr><td class="name"><?= rh($name) ?></td><td class="r"><?= rnum($s['visitors']) ?></td><td class="b"><?= rbar($s['visitors'], $largest) ?></td><td class="r"><?= rnum($s['form']) ?></td><td class="r"><?= rnum($s['joined']) ?></td><td class="r"><?= rnum($s['paid']) ?></td><td class="r">₹<?= rnum($s['income']) ?></td></tr>
      <?php endforeach; ?>
      <?php if ($website['sources'] === []): ?><tr><td colspan="7">No visitors in this period.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
  <p class="gu" style="margin-top:8px">"<?= rh(VisitService::DIRECT) ?>" એટલે સરનામું જાતે લખ્યું, અથવા WhatsApp જેવી એપમાંથી લિંક ખોલી જે પોતાનું નામ આપતી નથી. નીચેની "Links to share" વાપરશો તો એ પણ ઓળખાશે. એક જ માણસ એક દિવસમાં એક વાર ગણાય છે.</p>

  <div class="two">
    <div>
      <h4>Pages they open</h4>
      <div class="wide"><table>
        <thead><tr><th>Page</th><th class="r">Visitors</th><th class="r">Views</th></tr></thead>
        <tbody>
          <?php foreach ($website['pages'] as $r): ?><tr><td class="name"><?= rh($pageNames[$r['path']] ?? $r['path']) ?></td><td class="r"><?= rnum($r['visitors']) ?></td><td class="r"><?= rnum($r['views']) ?></td></tr><?php endforeach; ?>
          <?php if ($website['pages'] === []): ?><tr><td colspan="3">No visitors in this period.</td></tr><?php endif; ?>
        </tbody>
      </table></div>
    </div>
    <div>
      <h4>Phone or computer</h4>
      <?php $all = array_sum(array_column($website['devices'], 'visitors')); ?>
      <div class="wide"><table><tbody>
        <?php foreach ($website['devices'] as $r): ?><tr><td><?= rh(['mobile' => 'Phone', 'desktop' => 'Computer', 'tablet' => 'Tablet'][$r['device']] ?? 'Unknown') ?></td><td class="r"><?= rnum($r['visitors']) ?></td><td class="r"><?= rpercent((int)$r['visitors'], $all) ?></td></tr><?php endforeach; ?>
        <?php if ($all === 0): ?><tr><td>No visitors in this period.</td></tr><?php endif; ?>
      </tbody></table></div>
      <?php if ($website['details'] !== []): ?>
        <h4>Websites and campaigns by name</h4>
        <div class="wide"><table><tbody>
          <?php foreach ($website['details'] as $r): ?><tr><td class="name"><?= rh($r['detail']) ?></td><td><?= rh($r['source']) ?></td><td class="r"><?= rnum($r['visitors']) ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
      <?php endif; ?>
    </div>
  </div>
</section>

<section class="card" id="google">
  <h3>Google search</h3>
  <p class="gu">લોકો Google પર શું લખે છે ત્યારે આપણી સાઈટ દેખાય છે</p>
  <?php if ($googleEmail !== null): ?>
    <div id="repGoogle" data-src="<?= rh($link(['part' => 'google'] + $chosen)) ?>"><p class="note">Google પાસેથી માહિતી આવે છે…</p></div>
    <form method="post" class="no-print" onsubmit="return confirm('Remove the connection with Google?')">
      <input type="hidden" name="csrf_token" value="<?= rh($csrfToken) ?>"><input type="hidden" name="action" value="google_disconnect">
      <p class="gu">Connected as <?= rh($googleEmail) ?> <button class="btn btn-ghost" type="submit">Disconnect</button></p>
    </form>
  <?php else: ?>
    <p class="note">આ માહિતી ફક્ત Google પાસે છે, એટલે એક વાર જોડાણ કરવું પડશે (કમ્પ્યુટર પર સહેલું પડશે). એ પછી રિપોર્ટમાં જાતે આવશે.</p>
    <ol class="guide no-print">
      <li><a href="https://console.cloud.google.com/projectcreate" target="_blank" rel="noopener">Google Cloud</a> ખોલો, ગમે તે નામ આપીને <b>Create</b> દબાવો. (મફત છે, કાર્ડ આપવાની જરૂર નથી.)</li>
      <li><a href="https://console.cloud.google.com/apis/library/searchconsole.googleapis.com" target="_blank" rel="noopener">આ પેજ</a> ખોલીને <b>Enable</b> દબાવો.</li>
      <li><a href="https://console.cloud.google.com/iam-admin/serviceaccounts" target="_blank" rel="noopener">Service accounts</a> માં <b>Create service account</b> દબાવો, ગમે તે નામ આપો, પછી <b>Done</b>.</li>
      <li>બનેલા એકાઉન્ટ પર ક્લિક કરો, <b>Keys → Add key → Create new key → JSON</b>. એક ફાઈલ ડાઉનલોડ થશે. આ ફાઈલ કોઈને મોકલશો નહીં.</li>
      <li>એ ફાઈલ અહીં અપલોડ કરો:
        <form method="post" enctype="multipart/form-data" class="own">
          <input type="hidden" name="csrf_token" value="<?= rh($csrfToken) ?>"><input type="hidden" name="action" value="google_connect">
          <input type="file" name="google_key" required aria-label="JSON file" style="width:260px"><button class="btn" type="submit">Connect Google</button>
        </form>
      </li>
      <li>પછી અહીં એક email દેખાશે. એને <a href="https://search.google.com/search-console/users" target="_blank" rel="noopener">Search Console → Users and permissions</a> માં <b>Add user</b> થી ઉમેરો (Restricted પૂરતું છે).</li>
    </ol>
  <?php endif; ?>
</section>

<section class="card">
  <h3>What happens after a QR scan</h3>
  <p class="gu">QR ખોલનારા <?= rnum($qr['steps']['people']) ?> લોકોમાંથી કેટલા ક્યાં સુધી પહોંચ્યા (રિફ્રેશ ગણ્યા વગર)</p>
  <div class="steps">
    <?php foreach (['people' => 'Opened the page', 'rated' => 'Gave stars', 'happy' => 'Gave 4 or 5 stars', 'google' => 'Pressed the Google button'] as $key => $name): ?>
      <div><span><?= rh($name) ?></span><?= rbar($qr['steps'][$key], $qr['steps']['people']) ?><b><?= rnum($qr['steps'][$key]) ?> · <?= rpercent($qr['steps'][$key], $qr['steps']['people']) ?></b></div>
    <?php endforeach; ?>
  </div>
  <div class="two" style="margin-top:8px">
    <div>
      <h4>Stars given</h4>
      <div class="steps">
        <?php $rated = array_sum($qr['stars']); foreach ($qr['stars'] as $star => $n): ?>
          <div><span><?= $star ?> ★</span><?= rbar($n, max($qr['stars'])) ?><b><?= rnum($n) ?> · <?= rpercent($n, $rated) ?></b></div>
        <?php endforeach; ?>
      </div>
    </div>
    <div>
      <?php $hours = []; foreach ($qr['hours'] as $h => $n) { $at = date('g a', mktime($h, 0, 0)); $hours[] = ['label' => $at, 'value' => $n, 'tip' => $at . ': ' . rnum($n) . ' scans']; } ?>
      <?= rcolumns('Time of day (scans)', $hours) ?>
      <?php $week = []; foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $d => $name) { $week[] = ['label' => $name, 'value' => $qr['weekdays'][$d], 'tip' => $name . ': ' . rnum($qr['weekdays'][$d]) . ' scans']; } ?>
      <?= rcolumns('Day of the week (scans)', $week) ?>
    </div>
  </div>
</section>

<section class="card">
  <h3>Every business (<?= rnum(count($businesses)) ?>)</h3>
  <p class="gu">કયા બિઝનેસના QR કેટલા સ્કેન થયા, સૌથી વધારે ઉપર</p>
  <div class="wide cap"><table>
    <thead><tr><th>#</th><th>Business</th><th class="r">Scans</th><th class="r">People</th><th class="r">Google</th><th class="r">Private feedback</th><th class="r">Credits used</th><th class="r">Wallet</th><th>Plan until</th><th>Last scan</th></tr></thead>
    <tbody>
      <?php foreach ($businesses as $i => $b): ?>
        <tr><td><?= $i + 1 ?></td>
          <td class="name"><a href="<?= rh(APP_URL . '/admin_wallet.php?client_id=' . (int)$b['id']) ?>"><b><?= rh($b['business_name']) ?></b></a><br><small><?= rh(implode(' · ', array_filter([$b['category_name'], $b['city'], $b['mobile'], (int)$b['is_active'] === 1 ? '' : 'switched off']))) ?></small></td>
          <td class="r"><?= rnum($b['scans']) ?></td><td class="r"><?= rnum($b['people']) ?></td><td class="r"><?= rnum($b['google']) ?></td><td class="r"><?= rnum($b['feedback']) ?></td><td class="r"><?= rnum($b['credits']) ?></td><td class="r"><?= rnum($b['wallet_balance']) ?></td>
          <td><?= $b['subscription_valid_until'] === null ? 'No plan' : rh($day($b['subscription_valid_until'])) ?></td><td><?= rh($day($b['last_scan'])) ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
</section>

<section class="card">
  <h3>Income and credits</h3>
  <p class="gu">આ સમયમાં <?= rnum($money['credits_added']) ?> ક્રેડિટ ઉમેરાઈ અને <?= rnum($money['credits_used']) ?> વપરાઈ</p>
  <div class="wide"><table>
    <thead><tr><th>Plan</th><th class="r">Sold</th><th class="r">Income</th></tr></thead>
    <tbody>
      <?php foreach ($money['plans'] as $r): ?><tr><td class="name"><?= rh($r['name']) ?></td><td class="r"><?= rnum($r['sold']) ?></td><td class="r">₹<?= rnum($r['income']) ?></td></tr><?php endforeach; ?>
      <?php if ($money['plans'] === []): ?><tr><td colspan="3">No recharge in this period.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>

<section class="card">
  <h3>Whom to call</h3>
  <p class="gu">આજની સ્થિતિ. ઉપરના ફિલ્ટરથી આ યાદી બદલાતી નથી.</p>
  <?php foreach ($callLists as $key => [$name, $gu, $column]): $list = $toCall[$key]; ?>
    <details<?= $list !== [] ? ' class="onpaper"' : '' ?>>
      <summary><?= rh($name) ?>: <?= rnum(count($list)) ?> <span><?= rh($gu) ?></span></summary>
      <?php if ($list !== []): ?>
        <div class="wide"><table>
          <thead><tr><th>Business</th><th>Mobile</th><th><?= rh($column) ?></th></tr></thead>
          <tbody><?php foreach (array_slice($list, 0, 50) as $r): ?>
            <tr><td class="name"><?= rh($r['business_name']) ?><?= (string)$r['city'] !== '' ? ' <small>· ' . rh($r['city']) . '</small>' : '' ?></td><td><a href="tel:<?= rh(preg_replace('~[^0-9+]~', '', (string)$r['mobile'])) ?>"><?= rh($r['mobile']) ?></a></td><td><?= rh($key === 'low_wallet' ? rnum($r['note']) : $day($r['note'])) ?></td></tr>
          <?php endforeach; ?></tbody>
        </table></div>
        <?php if (count($list) > 50): ?><p class="gu">First 50 of <?= rnum(count($list)) ?>.</p><?php endif; ?>
      <?php endif; ?>
    </details>
  <?php endforeach; ?>
</section>

<section class="card no-print">
  <h3>Links to share</h3>
  <p class="gu">દરેક જગ્યાએ એની પોતાની લિંક મૂકો, એટલે ખબર પડશે કે કઈ જગ્યાએથી લોકો આવે છે</p>
  <div class="links">
    <?php foreach ($shareLinks as $name => $code): $url = APP_URL . '/?utm_source=' . $code; ?>
      <div><b><?= rh($name) ?></b><code><?= rh($url) ?></code><button class="btn btn-ghost" type="button" data-copy="<?= rh($url) ?>">Copy</button></div>
    <?php endforeach; ?>
  </div>
</section>
</div>

<script>
(function () {
  // The exact figure of a column, for finger, mouse and keyboard.
  var tip = null;
  function hide() { if (tip) { tip.remove(); tip = null; } }
  function show(e) {
    hide();
    var c = e.target.closest ? e.target.closest('[data-tip]') : null;
    if (!c) { return; }
    tip = document.createElement('div');
    tip.id = 'repTip';
    tip.textContent = c.getAttribute('data-tip');
    document.body.appendChild(tip);
    var r = c.getBoundingClientRect(), w = tip.offsetWidth;
    tip.style.left = Math.max(6, Math.min(innerWidth - w - 6, r.left + r.width / 2 - w / 2)) + 'px';
    tip.style.top = Math.max(6, r.top - tip.offsetHeight - 6) + 'px';
  }
  ['pointerover', 'focusin', 'click'].forEach(function (n) { document.addEventListener(n, show); });
  addEventListener('scroll', hide, true);

  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-copy]');
    if (!b) { return; }
    navigator.clipboard.writeText(b.getAttribute('data-copy')).then(function () {
      b.textContent = 'Copied';
      setTimeout(function () { b.textContent = 'Copy'; }, 1500);
    });
  });

  var google = document.getElementById('repGoogle'), ready = Promise.resolve();
  if (google) {
    ready = fetch(google.getAttribute('data-src'), { credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.text(); })
      .then(function (html) { google.innerHTML = html; })
      .catch(function () { google.innerHTML = '<p class="note">Google ની માહિતી અત્યારે આવી નહીં. પેજ ફરી ખોલો.</p>'; });
  }
  // On paper nothing can be unfolded any more.
  var opened = [];
  addEventListener('beforeprint', function () {
    opened = [].slice.call(document.querySelectorAll('.onpaper:not([open])'));
    opened.forEach(function (d) { d.open = true; });
  });
  addEventListener('afterprint', function () { opened.forEach(function (d) { d.open = false; }); });
  document.getElementById('repPrint').addEventListener('click', function () { ready.then(function () { window.print(); }); });
  <?php if ($printNow): ?>addEventListener('load', function () { ready.then(function () { window.print(); }); });<?php endif; ?>
})();
</script>
<?php require __DIR__ . '/partials/layout_foot.php'; ?>
