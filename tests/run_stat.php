<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
// CLI 測試：php nkfish_tab/tests/run_stat.php
require __DIR__ . '/../class/Stat.php';

use XoopsModules\Nkfish_tab\Stat;

$pass = 0;
$fail = 0;
function check($name, $expected, $actual)
{
    global $pass, $fail;
    if ($expected === $actual) {
        $pass++;
    } else {
        $fail++;
        echo 'FAIL: ' . $name . ' expected=' . var_export($expected, true) . ' actual=' . var_export($actual, true) . "\n";
    }
}

$T = 1000000;

// ---- shouldRecord：0／29／30／31 秒邊界（< 30 秒不記，滿 30 秒才記）----
check('no record at all -> record', true, Stat::shouldRecord([], 'tab:5', $T));
$h = ['tab:5' => $T];
check('0 s -> skip', false, Stat::shouldRecord($h, 'tab:5', $T));
check('10 s -> skip', false, Stat::shouldRecord($h, 'tab:5', $T + 10));
check('29 s -> skip', false, Stat::shouldRecord($h, 'tab:5', $T + 29));
check('30 s -> record', true, Stat::shouldRecord($h, 'tab:5', $T + 30));
check('31 s -> record', true, Stat::shouldRecord($h, 'tab:5', $T + 31));
check('40 s -> record', true, Stat::shouldRecord($h, 'tab:5', $T + 40));

// ---- 不同對象互不影響 ----
check('other id unaffected', true, Stat::shouldRecord($h, 'tab:6', $T + 1));
check('same id other kind unaffected', true, Stat::shouldRecord($h, 'item:5', $T + 1));
check('zone vs tab same id unaffected', true, Stat::shouldRecord($h, 'zone:5', $T + 1));
check('key format', 'item:12', Stat::key('item', 12));

// ---- 無效紀錄 ----
check('future timestamp (clock back) -> record', true, Stat::shouldRecord(['tab:5' => $T + 100], 'tab:5', $T));
check('string digits timestamp respected', false, Stat::shouldRecord(['tab:5' => (string) $T], 'tab:5', $T + 5));
check('junk value -> record', true, Stat::shouldRecord(['tab:5' => 'abc'], 'tab:5', $T));
check('null value -> record', true, Stat::shouldRecord(['tab:5' => null], 'tab:5', $T));
check('array value -> record', true, Stat::shouldRecord(['tab:5' => [1]], 'tab:5', $T));

// ---- remember：記下並可被 shouldRecord 讀到 ----
$h2 = Stat::remember([], 'zone:1', $T);
check('remember stores time', ['zone:1' => $T], $h2);
check('remembered -> skip within window', false, Stat::shouldRecord($h2, 'zone:1', $T + 29));
$h3 = Stat::remember($h2, 'zone:1', $T + 30);
check('remember refreshes time', ['zone:1' => $T + 30], $h3);
check('refreshed -> skip at 59 s after first', false, Stat::shouldRecord($h3, 'zone:1', $T + 59));
check('refreshed -> record at 60 s after first', true, Stat::shouldRecord($h3, 'zone:1', $T + 60));

// ---- 超過 200 筆：清掉最舊的一半 ----
$big = [];
for ($i = 1; $i <= 200; $i++) {
    $big = Stat::remember($big, 'item:' . $i, $T + $i);
}
check('200 entries kept as is', 200, count($big));
$big = Stat::remember($big, 'item:201', $T + 201);
check('201st entry trims to 100', 100, count($big));
check('newest kept', true, isset($big['item:201']) && isset($big['item:200']));
check('oldest dropped', false, isset($big['item:1']) || isset($big['item:101']));
check('boundary: item:102 is the oldest kept', true, isset($big['item:102']) && !isset($big['item:101']));
check('kept entries keep their times', $T + 150, $big['item:150']);
check('trimmed entry no longer deduped', true, Stat::shouldRecord($big, 'item:1', $T + 201));
check('kept entry still deduped', false, Stat::shouldRecord($big, 'item:201', $T + 202));

// 筆數再長回超過 200 會再清一次，不會無限成長
for ($i = 202; $i <= 400; $i++) {
    $big = Stat::remember($big, 'item:' . $i, $T + $i);
}
check('keeps growing then trimming: never above 200', true, count($big) <= 200);
check('latest always present', true, isset($big['item:400']));

// 清理時順手丟掉無效值
$junk = [];
for ($i = 1; $i <= 200; $i++) {
    $junk['k' . $i] = ($i % 2) ? 'bad' : $T + $i;
}
$junk = Stat::remember($junk, 'new:1', $T + 500);
check('junk dropped on trim, new key kept', true, isset($junk['new:1']) && !in_array('bad', $junk, true) && count($junk) <= 100);

// ---- range：預設區間與無效回退 ----
$def = ['start' => '2026-11-01', 'end' => '2026-11-30', 'notice' => '', 'days' => 30];
check('range default (no params)', $def, Stat::range(null, null, '2026-11-30'));
check('range default (empty strings)', $def, Stat::range('', '', '2026-11-30'));
check('range default crosses month/year', ['start' => '2025-12-04', 'end' => '2026-01-02', 'notice' => '', 'days' => 30], Stat::range(null, null, '2026-01-02'));
check('range default across leap day', '2024-02-01', Stat::range(null, null, '2024-03-01')['start']);
check('range valid custom', ['start' => '2026-11-10', 'end' => '2026-11-20', 'notice' => '', 'days' => 11], Stat::range('2026-11-10', '2026-11-20', '2026-11-30'));
check('range single day', 1, Stat::range('2026-11-10', '2026-11-10', '2026-11-30')['days']);
check('range may include future days', '2026-12-31', Stat::range('2026-12-01', '2026-12-31', '2026-11-30')['end']);
$bad = ['notice' => 'invalid_range'] + $def;
check('range start after end falls back', $bad, Stat::range('2026-12-01', '2026-11-01', '2026-11-30'));
check('range bad format falls back', $bad, Stat::range('2026/11/01', '2026-11-30', '2026-11-30'));
check('range impossible date falls back', $bad, Stat::range('2026-02-30', '2026-11-30', '2026-11-30'));
check('range text falls back', $bad, Stat::range('abc', 'xyz', '2026-11-30'));
check('range only start given falls back', $bad, Stat::range('2026-11-01', null, '2026-11-30'));
check('range only end given falls back', $bad, Stat::range('', '2026-11-30', '2026-11-30'));
check('range 366 days ok', ['2025-11-30', '2026-11-30', '', 366], array_values(Stat::range('2025-11-30', '2026-11-30', '2026-11-30')));
check('range 366 days ok (2024 leap year span)', 366, Stat::range('2024-01-01', '2024-12-31', '2026-11-30')['days']);
check('range 367 days falls back', $bad, Stat::range('2025-11-29', '2026-11-30', '2026-11-30'));
check('range 367 days (2024-01-01 to 2025-01-01) falls back', $bad, Stat::range('2024-01-01', '2025-01-01', '2026-11-30'));
check('range constants', [30, 366, 20, 50], [Stat::DEFAULT_DAYS, Stat::MAX_DAYS, Stat::TOP_TABS, Stat::TOP_ITEMS]);

// ---- presets ----
// spectra-scenario: tab-usage-stats / Semester shortcut
$p = Stat::presets('2026-11-26');
check('presets order', ['today', 'd7', 'd30', 'semester'], array_column($p, 'key'));
check('presets end all today', ['2026-11-26', '2026-11-26', '2026-11-26', '2026-11-26'], array_column($p, 'end'));
check('presets today start', '2026-11-26', $p[0]['start']);
check('presets d7 start', '2026-11-20', $p[1]['start']);
check('presets d30 start', '2026-10-28', $p[2]['start']);
check('presets semester Nov -> Aug 1', '2026-08-01', $p[3]['start']);
check('presets semester Jan -> prev Aug 1', '2026-08-01', Stat::presets('2027-01-10')[3]['start']);
check('presets semester Mar -> Feb 1', '2027-02-01', Stat::presets('2027-03-05')[3]['start']);

// ---- priorRange ----
// spectra-scenario: tab-usage-stats / Change figure against previous period
check('priorRange 30 days', ['start' => '2026-10-02', 'end' => '2026-10-31'], Stat::priorRange(['start' => '2026-11-01', 'end' => '2026-11-30']));

// ---- pctChange ----
// spectra-scenario: tab-usage-stats / Change figure against previous period
check('pct up 20', ['dir' => 'up', 'pct' => 20], Stat::pctChange(300, 250));
check('pct down 50', ['dir' => 'down', 'pct' => 50], Stat::pctChange(5, 10));
check('pct flat', ['dir' => 'flat', 'pct' => 0], Stat::pctChange(7, 7));
// spectra-scenario: tab-usage-stats / Change figure with empty previous period
check('pct new', ['dir' => 'new', 'pct' => 0], Stat::pctChange(40, 0));
check('pct none', ['dir' => 'none', 'pct' => 0], Stat::pctChange(0, 0));

// ---- buckets ----
// spectra-scenario: tab-usage-stats / Weekly grouping
$wk = Stat::buckets([], '2026-11-04', '2026-11-17', 'week');
check('buckets week count', 3, count($wk));
check('buckets week labels', ['2026-11-04', '2026-11-09', '2026-11-16'], array_column($wk, 'label'));
check('buckets week days', [5, 7, 2], array_column($wk, 'days'));
check('buckets week sums hits', [3, 10, 5], array_column(Stat::buckets(['2026-11-04' => 1, '2026-11-08' => 2, '2026-11-09' => 10, '2026-11-17' => 5], '2026-11-04', '2026-11-17', 'week'), 'hits'));
// spectra-scenario: tab-usage-stats / Monthly grouping
$mo = Stat::buckets(['2026-09-15' => 4, '2026-10-01' => 6], '2026-09-15', '2026-11-14', 'month');
check('buckets month labels', ['2026-09', '2026-10', '2026-11'], array_column($mo, 'label'));
check('buckets month days', [16, 31, 14], array_column($mo, 'days'));
check('buckets month hits', [4, 6, 0], array_column($mo, 'hits'));
$dy = Stat::buckets(['2026-11-03' => 7], '2026-11-01', '2026-11-30', 'day');
check('buckets day 30 points', 30, count($dy));
check('buckets day fills zero', ['label' => '2026-11-02', 'hits' => 0, 'days' => 1], $dy[1]);
check('buckets day hit', 7, $dy[2]['hits']);
check('buckets unknown group = day', 30, count(Stat::buckets([], '2026-11-01', '2026-11-30', 'xyz')));

// ---- priorBuckets：前期逐日位移對齊（每個前期點位天數 = 對應本期點位天數）----
// 前期每天遞增：2026-10-21 起第 n 天（n 從 1）的點擊 = n
$pd = [];
for ($n = 1; $n <= 61; $n++) {
    $pd[gmdate('Y-m-d', gmmktime(0, 0, 0, 10, 20 + $n, 2026))] = $n;
}
// spectra-scenario: tab-usage-stats / Weekly comparison aligned by day offset
$wkCur = Stat::buckets([], '2026-11-04', '2026-11-17', 'week');
check('priorBuckets week values', [15, 63, 27], Stat::priorBuckets($wkCur, $pd, '2026-10-21'));
check('priorBuckets week same length as buckets', count($wkCur), count(Stat::priorBuckets($wkCur, $pd, '2026-10-21')));
// spectra-scenario: tab-usage-stats / Weekly comparison aligned by day offset
check('priorBuckets week missing prior days count as 0', [1, 5, 0], Stat::priorBuckets($wkCur, ['2026-10-21' => 1, '2026-10-26' => 2, '2026-10-27' => 3], '2026-10-21'));
// spectra-scenario: tab-usage-stats / Monthly comparison aligned by day offset
$moCur = Stat::buckets([], '2026-09-15', '2026-11-14', 'month');
$pm = Stat::priorBuckets($moCur, $pd, '2026-07-16');
check('priorBuckets month with empty prior data is zeros', [0, 0, 0], $pm);
$pm = Stat::priorBuckets($moCur, $pd, '2026-10-21');
check('priorBuckets month 16/31/14 days', [array_sum(range(1, 16)), array_sum(range(17, 47)), array_sum(range(48, 61))], $pm);
check('priorBuckets month total equals sum of the 61 prior days', array_sum($pd), array_sum($pm));
// spectra-scenario: tab-usage-stats / Comparison line
$dyCur = Stat::buckets([], '2026-11-01', '2026-11-05', 'day');
check('priorBuckets day is one-to-one by day', [1, 2, 3, 4, 5], Stat::priorBuckets($dyCur, $pd, '2026-10-21'));
check('priorBuckets empty buckets', [], Stat::priorBuckets([], $pd, '2026-10-21'));

// ---- weekdays ----
// spectra-scenario: tab-usage-stats / Weekday distribution
$wd = Stat::weekdays(['2026-11-02' => 120, '2026-11-08' => 10]);
check('weekdays labels', ['一', '二', '三', '四', '五', '六', '日'], array_column($wd, 'label'));
check('weekdays Monday', ['label' => '一', 'hits' => 120, 'pct' => 100], $wd[0]);
check('weekdays Sunday', ['label' => '日', 'hits' => 10, 'pct' => 8], $wd[6]);
check('weekdays all zero', [0, 0, 0, 0, 0, 0, 0], array_column(Stat::weekdays([]), 'pct'));

// ---- filters ----
$zs = [['zone_id' => 1, 'title' => '甲區'], ['zone_id' => 2, 'title' => '乙區']];
$ts = [['tab_id' => 10, 'zone_id' => 1, 'title' => '頁籤A'], ['tab_id' => 20, 'zone_id' => 2, 'title' => '頁籤B']];
// spectra-scenario: tab-usage-stats / Tab alone selects its zone
$f = Stat::filters(['tab_id' => '20'], $zs, $ts);
check('filters tab alone -> zone', [2, 20, '乙區', '頁籤B'], [$f['zone_id'], $f['tab_id'], $f['zone_title'], $f['tab_title']]);
// spectra-scenario: tab-usage-stats / Tab outside selected zone is ignored
$f = Stat::filters(['zone_id' => '1', 'tab_id' => '20'], $zs, $ts);
check('filters tab outside zone', [1, 0, '甲區', ''], [$f['zone_id'], $f['tab_id'], $f['zone_title'], $f['tab_title']]);
$f = Stat::filters(['zone_id' => '99', 'tab_id' => '999'], $zs, $ts);
check('filters unknown zone/tab', [0, 0, '', ''], [$f['zone_id'], $f['tab_id'], $f['zone_title'], $f['tab_title']]);
$f = Stat::filters(['type' => 'x', 'group' => 'y', 'sort' => 'z'], $zs, $ts);
check('filters unknown type/group/sort', ['all', 'day', 'clicks'], [$f['type'], $f['group'], $f['sort']]);
$f = Stat::filters(['type' => 'file', 'group' => 'month', 'sort' => 'likes'], $zs, $ts);
check('filters valid type/group/sort', ['file', 'month', 'likes'], [$f['type'], $f['group'], $f['sort']]);
check('filters empty input', ['zone_id' => 0, 'tab_id' => 0, 'type' => 'all', 'group' => 'day', 'sort' => 'clicks', 'zone_title' => '', 'tab_title' => ''], Stat::filters([], [], []));

// ---- chartPoints ----
$pts = [];
for ($i = 1; $i <= 30; $i++) {
    $pts[] = ['label' => 'D' . $i, 'hits' => $i, 'prior_hits' => 31 - $i];
}
// spectra-scenario: tab-usage-stats / Comparison line
$c = Stat::chartPoints($pts);
check('chart 30 dots', 30, count($c['dots']));
check('chart max', 30, $c['max']);
$xs = array_column($c['dots'], 'x');
$ys = array_column($c['dots'], 'y');
check('chart x in range', true, min($xs) >= 24 && max($xs) <= 696);
check('chart y in range', true, min($ys) >= 24 && max($ys) <= 196);
check('chart max point y=24', 24.0, $c['dots'][29]['y']);
check('chart tip default has no unit', 'D3：3', $c['dots'][2]['tip']);
check('chart dot keeps label and hits', ['D3', 3], [$c['dots'][2]['label'], $c['dots'][2]['hits']]);
check('chart tip with unit', 'D3：3 次', Stat::chartPoints($pts, 720, 220, 24, '次')['dots'][2]['tip']);
check('chart tip with english unit', 'D3：3 clicks', Stat::chartPoints($pts, 720, 220, 24, 'clicks')['dots'][2]['tip']);
check('chart prior_line starts M', 0, strpos($c['prior_line'], 'M '));
check('chart prior_line 29 L', 29, substr_count($c['prior_line'], 'L'));
check('chart area ends Z', true, '' !== $c['area'] && 'Z' === substr($c['area'], -1));
check('chart axis_y', 196.0, $c['axis_y']);

$one = Stat::chartPoints([['label' => 'A', 'hits' => 5, 'prior_hits' => 2]]);
check('chart single dots', 1, count($one['dots']));
check('chart single x center', 360.0, $one['dots'][0]['x']);
check('chart single no paths', ['', '', ''], [$one['area'], $one['line'], $one['prior_line']]);

$zero = Stat::chartPoints([['label' => 'a', 'hits' => 0, 'prior_hits' => 0], ['label' => 'b', 'hits' => 0, 'prior_hits' => 0], ['label' => 'c', 'hits' => 0, 'prior_hits' => 0]]);
check('chart zero max', 1, $zero['max']);
check('chart zero y bottom', [196.0, 196.0, 196.0], array_column($zero['dots'], 'y'));
check('chart zero area empty, line present', ['', true], [$zero['area'], '' !== $zero['line']]);

$empty = Stat::chartPoints([]);
check('chart empty', [[], '', '', '', 1], [$empty['dots'], $empty['area'], $empty['line'], $empty['prior_line'], $empty['max']]);

// ---- 常數 ----
check('window 30', 30, Stat::WINDOW);
check('max keys 200', 200, Stat::MAX_KEYS);
check('kinds', ['zone', 'tab', 'item'], Stat::KINDS);
check('today format Y-m-d', 1, preg_match('/^\d{4}-\d{2}-\d{2}$/', Stat::today()));
check('today uses given timestamp', '2026-11-20', Stat::today(mktime(12, 0, 0, 11, 20, 2026)));

echo "pass=$pass fail=$fail\n";
exit($fail ? 1 : 0);
