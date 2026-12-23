<?php
/** The Google part of Admin > Reports. $google is null when it failed; $problem says why. */
require_once __DIR__ . '/partials/report_helpers.php';
if ($google === null): ?>
  <p class="note"><?= rh($problem) ?></p>
<?php return; endif;

$t = $google['totals'];
$b = $google['before'];
$dates = date('j M Y', strtotime($google['from'])) . ' – ' . date('j M Y', strtotime($google['to']));
$days = [];
foreach ($google['days'] as $d) {
    $label = date('j M', strtotime($d['name']));
    $days[] = ['label' => $label, 'value' => $d['impressions'], 'tip' => "{$label}: shown " . rnum($d['impressions']) . ', opened ' . rnum($d['clicks'])];
}
$chances = SearchConsoleService::chances($google['queries']);
$table = static function (array $rows, string $what, int $limit): void { ?>
  <div class="wide"><table>
    <thead><tr><th><?= rh($what) ?></th><th class="r">Shown</th><th class="r">Opened</th><th class="r">Place</th></tr></thead>
    <tbody><?php foreach (array_slice($rows, 0, $limit) as $r): ?>
      <tr><td class="name"><?= rh($r['name']) ?></td><td class="r"><?= rnum($r['impressions']) ?></td><td class="r"><?= rnum($r['clicks']) ?></td><td class="r"><?= number_format($r['position'], 1) ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
<?php };
?>
<?php if ($google['is_other_period']): ?>
  <p class="note">Google પોતાના આંકડા 2-3 દિવસ મોડા આપે છે. પસંદ કરેલા દિવસના આંકડા હજી આવ્યા નથી, એટલે આ <b><?= rh($dates) ?></b> ના છે.</p>
<?php endif; ?>
<div class="tiles">
  <div class="tile"><span class="name">Shown on Google</span><p class="gu">કેટલી વાર દેખાઈ</p><b><?= rnum($t['impressions']) ?></b><?= rchange($t['impressions'], $b['impressions']) ?></div>
  <div class="tile"><span class="name">Opened from Google</span><p class="gu">કેટલી વાર ક્લિક થઈ</p><b><?= rnum($t['clicks']) ?></b><?= rchange($t['clicks'], $b['clicks']) ?></div>
  <div class="tile"><span class="name">Average place</span><p class="gu">1 એટલે સૌથી ઉપર</p><b><?= $t['impressions'] > 0 ? number_format($t['position'], 1) : '–' ?></b></div>
</div>
<?php if ($t['impressions'] === 0): ?>
  <p class="note">આ સમયમાં સાઈટ Google પર દેખાઈ નથી.</p>
<?php return; endif; ?>
<?php if (count($days) > 1 && count($days) <= 92): ?><?= rcolumns('Times shown on Google', $days) ?><?php endif; ?>

<?php if ($chances !== []): ?>
  <h4>Searches worth working on</h4>
  <p class="gu">અહીં સાઈટ દેખાય છે, પણ નીચે છે અથવા લોકો ખોલતા નથી. આ શબ્દો પર લખાણ, પોસ્ટ અને જાહેરાત બનાવવાથી સૌથી જલદી ફાયદો થાય.</p>
  <?php $table($chances, 'Search', 10); ?>
<?php endif; ?>

<div class="two">
  <div>
    <h4>What people searched</h4>
    <?php $table($google['queries'], 'Search', 30); ?>
    <p class="gu">બહુ ઓછા લોકોએ લખેલા શબ્દો Google છુપાવે છે, એટલે સરવાળો ઉપરના આંકડાથી ઓછો હોઈ શકે.</p>
  </div>
  <div>
    <h4>Pages shown on Google</h4>
    <?php $table(array_map(static fn(array $r): array => ['name' => str_replace(APP_URL, '', $r['name']) ?: '/'] + $r, $google['pages']), 'Page', 15); ?>
  </div>
</div>
