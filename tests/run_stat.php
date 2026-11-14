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

// ---- 常數 ----
check('window 30', 30, Stat::WINDOW);
check('max keys 200', 200, Stat::MAX_KEYS);
check('kinds', ['zone', 'tab', 'item'], Stat::KINDS);
check('today format Y-m-d', 1, preg_match('/^\d{4}-\d{2}-\d{2}$/', Stat::today()));
check('today uses given timestamp', '2026-11-20', Stat::today(mktime(12, 0, 0, 11, 20, 2026)));

echo "pass=$pass fail=$fail\n";
exit($fail ? 1 : 0);
