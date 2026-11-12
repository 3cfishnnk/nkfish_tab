<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
// CLI 測試：php -n -d extension=mbstring nkfish_tab/tests/run_workspace.php
require __DIR__ . '/../class/Workspace.php';

use XoopsModules\Nkfish_tab\Workspace;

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

check('url 帶 zone 與 tab', 'zone.php?zone_id=3&tab_id=11', Workspace::url(3, 11));
check('url tab 為 null 不帶 tab_id', 'zone.php?zone_id=3', Workspace::url(3, null));
check('url 省略 tab', 'zone.php?zone_id=3', Workspace::url(3));
check('url tab 為 0 或負數不帶', ['zone.php?zone_id=3', 'zone.php?zone_id=3'], [Workspace::url(3, 0), Workspace::url(3, -5)]);

$tabs = [['tab_id' => 12, 'title' => 'a'], ['tab_id' => 11, 'title' => 'b'], ['tab_id' => 15, 'title' => 'c']];
check('pickTab 指定且屬於專區', 11, Workspace::pickTab($tabs, 11)['tab_id']);
check('pickTab 指定別區頁籤改用第一個', 12, Workspace::pickTab($tabs, 99)['tab_id']);
check('pickTab null 用第一個', 12, Workspace::pickTab($tabs, null)['tab_id']);
check('pickTab 0 用第一個', 12, Workspace::pickTab($tabs, 0)['tab_id']);
check('pickTab 無頁籤回 null', null, Workspace::pickTab([], 11));
check('pickTab 無頁籤且 null 回 null', null, Workspace::pickTab([], null));

check('target 專區存在', 'zone.php?zone_id=2&tab_id=7', Workspace::target(['zone_id' => '2'], 7));
check('target 專區存在無 tab', 'zone.php?zone_id=2', Workspace::target(['zone_id' => 2]));
check('target 專區不存在回總覽', 'main.php', Workspace::target(null, 7));

check('afterTabDelete 有剩餘取第一個', 'zone.php?zone_id=2&tab_id=12', Workspace::afterTabDelete(2, $tabs));
check('afterTabDelete 沒有剩餘只帶 zone_id', 'zone.php?zone_id=2', Workspace::afterTabDelete(2, []));

echo "pass=$pass fail=$fail\n";
exit($fail ? 1 : 0);
