<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
// CLI 測試：php -n -d extension=mbstring nkfish_tab/tests/run_bulk.php
require __DIR__ . '/../class/Rules.php';
require __DIR__ . '/../class/Bulk.php';

use XoopsModules\Nkfish_tab\Bulk;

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

$cur = [
    1 => ['sort' => 1, 'enabled' => 1],
    2 => ['sort' => 2, 'enabled' => 1],
    3 => ['sort' => 3, 'enabled' => 0],
];

check('全部未變動回空陣列', [], Bulk::plan($cur, [1 => '1', 2 => '2', 3 => '3'], [1, 2]));
check('只改排序', [2 => ['sort' => 0, 'enabled' => 1]], Bulk::plan($cur, [1 => '1', 2 => '0', 3 => '3'], [1, 2]));
check('未勾選即停用', [2 => ['sort' => 2, 'enabled' => 0]], Bulk::plan($cur, [1 => '1', 2 => '2', 3 => '3'], [1]));
check('勾選即啟用', [3 => ['sort' => 3, 'enabled' => 1]], Bulk::plan($cur, [1 => '1', 2 => '2', 3 => '3'], [1, 2, 3]));
check('排序與啟用同時改', [1 => ['sort' => 9, 'enabled' => 0]], Bulk::plan($cur, [1 => '9', 2 => '2', 3 => '3'], [2]));
check('勾選 id 為字串也可', [], Bulk::plan($cur, [1 => '1', 2 => '2', 3 => '3'], ['1', '2']));
check('外來 id 的排序與勾選一律忽略', [], Bulk::plan($cur, [1 => '1', 2 => '2', 3 => '3', 99 => '5'], [1, 2, 99]));
check('外來 id 不出現在結果', [1 => ['sort' => 1, 'enabled' => 0], 2 => ['sort' => 2, 'enabled' => 0]], Bulk::plan($cur, [99 => '1'], [99]));
check('空送出：只有原本啟用的被停用', [1 => ['sort' => 1, 'enabled' => 0], 2 => ['sort' => 2, 'enabled' => 0]], Bulk::plan($cur, [], []));
check('排序負數變 0', [1 => ['sort' => 0, 'enabled' => 1]], Bulk::plan([1 => ['sort' => 5, 'enabled' => 1]], [1 => '-7'], [1]));
check('排序超過上限變 32767', [1 => ['sort' => 32767, 'enabled' => 1]], Bulk::plan([1 => ['sort' => 5, 'enabled' => 1]], [1 => '99999'], [1]));
check('排序剛好 32767 且未變不回傳', [], Bulk::plan([1 => ['sort' => 32767, 'enabled' => 1]], [1 => '32767'], [1]));
check('非數字排序維持原值', [], Bulk::plan([1 => ['sort' => 5, 'enabled' => 1]], [1 => 'abc'], [1]));
check('空字串排序維持原值', [], Bulk::plan([1 => ['sort' => 5, 'enabled' => 1]], [1 => ''], [1]));
check('缺少排序欄維持原值', [], Bulk::plan([1 => ['sort' => 5, 'enabled' => 1]], [], [1]));
check('小數排序取整數', [1 => ['sort' => 3, 'enabled' => 1]], Bulk::plan([1 => ['sort' => 5, 'enabled' => 1]], [1 => '3.9'], [1]));
check('空的目前清單回空陣列', [], Bulk::plan([], [1 => '1'], [1]));
check('負數排序存成 0', [2 => ['sort' => 0, 'enabled' => 1]], Bulk::plan($cur, [1 => '1', 2 => '-1', 3 => '3'], [1, 2]));
check('超大排序夾在 32767', [2 => ['sort' => 32767, 'enabled' => 1]], Bulk::plan($cur, [1 => '1', 2 => '99999', 3 => '3'], [1, 2]));

// Bulk::planFlag：專區總覽「隱藏」勾選框的比對
$hid = [
    1 => ['hidden' => 0],
    2 => ['hidden' => 0],
    3 => ['hidden' => 1],
    4 => ['hidden' => 1],
];
// spectra-scenario: tab-admin / Hide a zone from the overview / bulk save outcomes
check('planFlag 勾選與取消只回傳有變的列', [2 => 1, 3 => 0], Bulk::planFlag($hid, [2, 4], 'hidden'));
check('planFlag 全部維持不變回空陣列', [], Bulk::planFlag($hid, ['3', '4'], 'hidden'));
check('planFlag 空送出：原本隱藏的都取消', [3 => 0, 4 => 0], Bulk::planFlag($hid, [], 'hidden'));
check('planFlag 非數字 id 忽略', [3 => 0, 4 => 0], Bulk::planFlag($hid, ['abc', '', null], 'hidden'));
check('planFlag 外來 id 忽略', [1 => 1, 3 => 0, 4 => 0], Bulk::planFlag($hid, [1, 99], 'hidden'));
check('planFlag 目前值缺欄位視為 0', [5 => 1], Bulk::planFlag([5 => []], [5], 'hidden'));
check('planFlag 空的目前清單回空陣列', [], Bulk::planFlag([], [1], 'hidden'));

echo "pass=$pass fail=$fail\n";
exit($fail ? 1 : 0);
