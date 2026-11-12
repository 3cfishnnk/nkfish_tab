<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
// CLI 測試：php nkfish_tab/tests/run_gate.php
require __DIR__ . '/../class/Rules.php';
require __DIR__ . '/../class/Gate.php';

use XoopsModules\Nkfish_tab\Gate;
use XoopsModules\Nkfish_tab\Rules;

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

$hash = password_hash('nk2026', PASSWORD_DEFAULT);
$hash2 = password_hash('nk2027', PASSWORD_DEFAULT);
$Z = 7;
$T0 = 1000000;

// ---- canView ----
check('canView: no passcode', true, Gate::canView('', false, [], $Z));
check('canView: admin', true, Gate::canView($hash, true, [], $Z));
check('canView: nothing recorded', false, Gate::canView($hash, false, [], $Z));
check('canView: matching fingerprint', true, Gate::canView($hash, false, ['pass' => [$Z => Rules::passFingerprint($hash)]], $Z));
check('canView: old fingerprint after passcode change', false, Gate::canView($hash2, false, ['pass' => [$Z => Rules::passFingerprint($hash)]], $Z));
check('canView: passcode cleared', true, Gate::canView('', false, ['pass' => [$Z => Rules::passFingerprint($hash)]], $Z));
check('canView: other zone pass does not count', false, Gate::canView($hash, false, ['pass' => [8 => Rules::passFingerprint($hash)]], $Z));

// ---- attempt 基本 ----
$r = Gate::attempt($hash, 'nk2026', ['fail' => [$Z => ['n' => 3, 't' => $T0]]], $Z, ['enabled' => true, 'attempts' => 5, 'minutes' => 10], $T0 + 5);
check('attempt ok', 'ok', $r['result']);
check('attempt ok: fingerprint recorded', Rules::passFingerprint($hash), $r['sess']['pass'][$Z] ?? null);
check('attempt ok: fail reset', 0, $r['sess']['fail'][$Z]['n'] ?? null);
check('attempt ok: then canView', true, Gate::canView($hash, false, $r['sess'], $Z));

$r = Gate::attempt($hash, 'bad', [], $Z, ['enabled' => true, 'attempts' => 5, 'minutes' => 10], $T0);
check('attempt wrong', 'wrong', $r['result']);
check('attempt wrong: count 1, time', ['n' => 1, 't' => $T0], $r['sess']['fail'][$Z] ?? null);
check('attempt wrong: no pass recorded', false, isset($r['sess']['pass'][$Z]));
$r = Gate::attempt($hash, 'bad', $r['sess'], $Z, ['enabled' => true, 'attempts' => 5, 'minutes' => 10], $T0 + 1);
check('attempt wrong again: count 2', 2, $r['sess']['fail'][$Z]['n'] ?? null);

// ---- lockout timing 範例表（8 列） ----
function run($enabled, $attempts, $minutes, $sess, $input, $now)
{
    return Gate::attempt($GLOBALS['hash'], $input, $sess, $GLOBALS['Z'], ['enabled' => $enabled, 'attempts' => $attempts, 'minutes' => $minutes], $now);
}
function wrongs($n, $enabled, $attempts, $minutes, $start)
{
    $sess = [];
    $results = [];
    for ($i = 0; $i < $n; $i++) {
        $r = run($enabled, $attempts, $minutes, $sess, 'bad', $start + $i);
        $sess = $r['sess'];
        $results[] = $r['result'];
    }

    return [$sess, $results, $start + $n - 1];
}

// 列 1：on,5,10；4 次錯後第 5 次錯 → 第 5 次顯示錯誤，之後鎖定
[$s, $res, $last] = wrongs(5, true, 5, 10, $T0);
check('row1: five wrongs all report wrong', ['wrong', 'wrong', 'wrong', 'wrong', 'wrong'], $res);
check('row1: now locked', 'locked', run(true, 5, 10, $s, 'nk2026', $last + 1)['result']);

// 列 2：鎖定後 9 分鐘，正確密碼 → 拒絕
check('row2: locked, 9 min later, correct -> locked', 'locked', run(true, 5, 10, $s, 'nk2026', $last + 540)['result']);
$r2 = run(true, 5, 10, $s, 'nk2026', $last + 540);
check('row2: locked leaves session untouched, no pass', [$s, false], [$r2['sess'], Gate::canView($hash, false, $r2['sess'], $Z)]);

// 列 3：鎖定後 10 分鐘，正確密碼 → 通過並歸零
$r = run(true, 5, 10, $s, 'nk2026', $last + 600);
check('row3: locked, 10 min later, correct -> ok, count reset', ['ok', 0], [$r['result'], $r['sess']['fail'][$Z]['n']]);

// 列 4：3 次錯後正確 → 通過並歸零
[$s4, , $last4] = wrongs(3, true, 5, 10, $T0);
$r = run(true, 5, 10, $s4, 'nk2026', $last4 + 1);
check('row4: 3 wrong then correct -> ok, reset to 0', ['ok', 0], [$r['result'], $r['sess']['fail'][$Z]['n']]);

// 列 5：次數 5 改 3，4 次錯後再一次錯 → 鎖定（不驗證）
[$s5, , $last5] = wrongs(4, true, 5, 10, $T0);
check('row5: attempts 5->3, 4 recorded, next attempt -> locked', 'locked', run(true, 3, 10, $s5, 'bad', $last5 + 1)['result']);
check('row5: even correct passcode refused', 'locked', run(true, 3, 10, $s5, 'nk2026', $last5 + 1)['result']);

// 列 6：分鐘 10 改 30，鎖定 15 分鐘前，正確 → 拒絕
check('row6: minutes 10->30, locked 15 min ago -> locked', 'locked', run(true, 5, 30, $s, 'nk2026', $last + 900)['result']);
check('row6 control: with minutes 10 the same moment is open', 'ok', run(true, 5, 10, $s, 'nk2026', $last + 900)['result']);

// 列 7：關閉，8 次錯後正確 → 通過，沒有任何一次被拒絕
[$s7, $res7, $last7] = wrongs(8, false, 5, 10, $T0);
check('row7: off, 8 wrongs none refused', array_fill(0, 8, 'wrong'), $res7);
check('row7: off, then correct -> ok', 'ok', run(false, 5, 10, $s7, 'nk2026', $last7 + 1)['result']);

// 列 8：on 改 off，鎖定中，正確 → 通過
check('row8: on->off while locked, correct -> ok', 'ok', run(false, 5, 10, $s, 'nk2026', $last + 1)['result']);

// ---- 鎖定到期後再錯：從 1 重算 ----
$r = run(true, 5, 10, $s, 'bad', $last + 600);
check('expired lock then wrong: count restarts at 1', ['wrong', 1], [$r['result'], $r['sess']['fail'][$Z]['n']]);

// ---- 鎖定時不呼叫 password_verify：用 PHP 的行為證明——鎖定中即使給壞掉格式的 hash 也回 locked，
// 而未鎖定時同一個壞 hash 會走驗證而回 wrong（兩者結果不同，代表鎖定分支在驗證之前返回）
$lockedSess = ['fail' => [$Z => ['n' => 5, 't' => $T0]]];
$cfg = ['enabled' => true, 'attempts' => 5, 'minutes' => 10];
check('locked with malformed hash -> locked', 'locked', Gate::attempt('not-a-hash', 'x', $lockedSess, $Z, $cfg, $T0 + 1)['result']);
check('unlocked with malformed hash -> wrong (verify path)', 'wrong', Gate::attempt('not-a-hash', 'x', [], $Z, $cfg, $T0)['result']);

// ---- 各專區互不影響 ----
$r = Gate::attempt($hash, 'bad', $lockedSess, 8, $cfg, $T0 + 1);
check('other zone not locked by zone 7 failures', ['wrong', 5], [$r['result'], $r['sess']['fail'][$Z]['n']]);

// ================= 頁籤通關密碼（kind = tab）=================
$K = Gate::KIND_TAB;
$TAB_PTA = 31; // 家長會
$TAB_VOL = 32; // 志工隊
$cfg3 = ['enabled' => true, 'attempts' => 3, 'minutes' => 10];
function tabTry($tabId, $input, $sess, $now, $cfg = null, $h = null)
{
    return Gate::attempt($h ?? $GLOBALS['hash'], $input, $sess, $tabId, $cfg ?? $GLOBALS['cfg3'], $now, Gate::KIND_TAB);
}
function zoneTry($input, $sess, $now, $cfg = null)
{
    return Gate::attempt($GLOBALS['hash'], $input, $sess, $GLOBALS['Z'], $cfg ?? $GLOBALS['cfg3'], $now);
}
$sessLock = [];
for ($i = 0; $i < 3; $i++) {
    $r = tabTry($TAB_PTA, 'bad', $sessLock, $T0 + $i);
    $sessLock = $r['sess'];
}
// separate counts 列 1：on,3,10；家長會錯 3 次 → 鎖 10 分鐘
check('tab row1: third wrong still reports wrong', 'wrong', $r['result']);
check('tab row1: tab locked after 3 wrongs', 'locked', tabTry($TAB_PTA, 'nk2026', $sessLock, $T0 + 3)['result']);
check('tab row1: still locked 9 min later', 'locked', tabTry($TAB_PTA, 'nk2026', $sessLock, $T0 + 2 + 540)['result']);
check('tab row1: open again at 10 min', 'ok', tabTry($TAB_PTA, 'nk2026', $sessLock, $T0 + 2 + 600)['result']);
check('tab: failures stored under tab_fail only', [true, false], [isset($sessLock['tab_fail'][$TAB_PTA]), isset($sessLock['fail'])]);
// 列 2：家長會鎖住時志工隊正確密碼通過
$r = tabTry($TAB_VOL, 'nk2026', $sessLock, $T0 + 4);
check('tab row2: other tab passes while one is locked', 'ok', $r['result']);
check('tab row2: other tab then viewable', true, Gate::canView($hash, false, $r['sess'], $TAB_VOL, $K));
check('tab row2: locked tab still not viewable', false, Gate::canView($hash, false, $r['sess'], $TAB_PTA, $K));
// 列 3：家長會鎖住時專區正確密碼通過，家長會仍鎖
$r = zoneTry('nk2026', $sessLock, $T0 + 4);
check('tab row3: zone passcode passes', 'ok', $r['result']);
check('tab row3: zone viewable', true, Gate::canView($hash, false, $r['sess'], $Z));
check('tab row3: tab still locked after zone pass', 'locked', tabTry($TAB_PTA, 'nk2026', $r['sess'], $T0 + 5)['result']);
check('tab row3: zone pass does not count as tab pass', false, Gate::canView($hash, false, $r['sess'], $TAB_PTA, $K));
// 列 4：家長會錯 2、志工隊錯 2 → 都未鎖
$s4 = [];
foreach ([$TAB_PTA, $TAB_VOL, $TAB_PTA, $TAB_VOL] as $k => $tid) {
    $s4 = tabTry($tid, 'bad', $s4, $T0 + $k)['sess'];
}
check('tab row4: 2+2 wrongs, 家長會 not locked', 'ok', tabTry($TAB_PTA, 'nk2026', $s4, $T0 + 5)['result']);
check('tab row4: 2+2 wrongs, 志工隊 not locked', 'ok', tabTry($TAB_VOL, 'nk2026', $s4, $T0 + 5)['result']);
check('tab row4: counts kept per tab', [2, 2], [$s4['tab_fail'][$TAB_PTA]['n'], $s4['tab_fail'][$TAB_VOL]['n']]);
// 專區與頁籤 id 相同時也互不影響
$r = tabTry($Z, 'nk2026', [], $T0);
check('tab id equal to zone id: zone not passed', [true, false], [Gate::canView($hash, false, $r['sess'], $Z, $K), Gate::canView($hash, false, $r['sess'], $Z)]);
// 通過 → 改密碼後需重新輸入；清除密碼則免輸入
$r = tabTry($TAB_PTA, 'nk2026', [], $T0);
check('tab: passed with current hash', true, Gate::canView($hash, false, $r['sess'], $TAB_PTA, $K));
check('tab: passcode changed -> must re-enter', false, Gate::canView($hash2, false, $r['sess'], $TAB_PTA, $K));
check('tab: passcode cleared -> no gate', true, Gate::canView('', false, $r['sess'], $TAB_PTA, $K));
check('tab: no pass recorded in zone key', false, isset($r['sess']['pass']));
// 模組管理者免頁籤密碼
check('tab: module admin skips tab passcode', true, Gate::canView($hash, true, [], $TAB_PTA, $K));
// 未知 kind 當專區
check('keys: default zone', [['pass', 'fail'], ['tab_pass', 'tab_fail']], [Gate::keys('zone'), Gate::keys('tab')]);
check('keys: unknown kind = zone', ['pass', 'fail'], Gate::keys('xyz'));

echo "pass=$pass fail=$fail\n";
exit($fail ? 1 : 0);
