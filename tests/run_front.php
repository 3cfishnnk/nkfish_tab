<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
// CLI 測試：php nkfish_tab/tests/run_front.php（只測 Front 的純函式，不碰資料庫）
require __DIR__ . '/../class/Rules.php';
require __DIR__ . '/../class/Front.php';

use XoopsModules\Nkfish_tab\Front;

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

// 排序：sort 再主鍵；字串數字也能比；不改原陣列
$rows = [['zone_id' => '3', 'sort' => '1'], ['zone_id' => 2, 'sort' => 1], ['zone_id' => 9, 'sort' => 0], ['zone_id' => 1, 'sort' => 5]];
$orig = $rows;
check('orderBySort', [9, 2, 3, 1], array_map('intval', array_column(Front::orderBySort($rows, 'zone_id'), 'zone_id')));
check('orderBySort keeps input', $orig, $rows);
check('orderBySort empty', [], Front::orderBySort([], 'zone_id'));

// 大小格式化
foreach ([
    [0, '0 B'], [1, '1 B'], [1023, '1023 B'], [1024, '1.0 KB'], [1536, '1.5 KB'], [1048575, '1024.0 KB'],
    [1048576, '1.0 MB'], [3 * 1048576, '3.0 MB'], [1073741824, '1.0 GB'], [5 * 1073741824, '5.0 GB'], [-5, '0 B'],
] as [$b, $e]) {
    check('formatSize ' . $b, $e, Front::formatSize($b));
}

// itemView
$link = Front::itemView(['item_id' => '7', 'tab_id' => '2', 'type' => 'link', 'title' => 'T', 'url' => ' https://a.b/c ', 'new_window' => '1', 'file_size' => 99, 'orig_name' => 'x.pdf']);
check('link url trimmed', 'https://a.b/c', $link['url']);
check('link new_window', 1, $link['new_window']);
check('link has no download/size', ['', ''], [$link['download_url'], $link['size_label']]);
$bad = Front::itemView(['item_id' => 8, 'tab_id' => 2, 'type' => 'link', 'title' => 'T', 'url' => 'javascript:alert(1)']);
check('invalid scheme url cleared', '', $bad['url']);
$file = Front::itemView(['item_id' => '12', 'tab_id' => 2, 'type' => 'file', 'title' => 'F', 'url' => 'https://ignored.example/', 'orig_name' => '表單.pdf', 'file_size' => '2048']);
check('file download_url', 'download.php?item_id=12', $file['download_url']);
check('file size label', '2.0 KB', $file['size_label']);
check('file has no url', '', $file['url']);
check('file orig_name', '表單.pdf', $file['orig_name']);
check('unknown type treated as link', 'link', Front::itemView(['item_id' => 1, 'tab_id' => 1, 'type' => 'weird', 'title' => 'x'])['type']);

// group：頁籤與項目各自排序、停用資料已由 SQL 排除；空頁籤 items 為空陣列
$tabs = [['tab_id' => 2, 'title' => 'B', 'sort' => 2], ['tab_id' => 1, 'title' => 'A', 'sort' => 2], ['tab_id' => 3, 'title' => 'C', 'sort' => 1]];
$items = [
    ['item_id' => 5, 'tab_id' => 1, 'type' => 'link', 'title' => 'a2', 'sort' => 2, 'url' => 'https://x.y/'],
    ['item_id' => 4, 'tab_id' => 1, 'type' => 'link', 'title' => 'a1', 'sort' => 2, 'url' => 'https://x.y/'],
    ['item_id' => 6, 'tab_id' => 1, 'type' => 'file', 'title' => 'a0', 'sort' => 1, 'file_size' => 10],
    ['item_id' => 7, 'tab_id' => 2, 'type' => 'link', 'title' => 'b1', 'sort' => 1, 'url' => 'https://x.y/'],
];
$g = Front::group($tabs, $items);
check('group tab order', [3, 1, 2], array_column($g, 'tab_id'));
check('group item order', ['a0', 'a1', 'a2'], array_column($g[1]['items'], 'title'));
check('group empty tab', [], $g[0]['items']);
check('group file item', 'download.php?item_id=6', $g[1]['items'][0]['download_url']);
check('group empty input', [], Front::group([], []));

// group 的鎖定頁籤：項目在 PHP 端就丟掉；has_pass / locked 旗標
$tabsP = [['tab_id' => 1, 'title' => 'open', 'sort' => 1, 'pass_hash' => ''], ['tab_id' => 2, 'title' => 'secret', 'sort' => 2, 'pass_hash' => '$2y$x']];
$itemsP = [
    ['item_id' => 1, 'tab_id' => 1, 'type' => 'link', 'title' => 'pub', 'sort' => 1, 'url' => 'https://x.y/'],
    ['item_id' => 2, 'tab_id' => 2, 'type' => 'file', 'title' => 'hidden-doc', 'sort' => 1, 'file_size' => 10],
];
$gp = Front::group($tabsP, $itemsP, [2]);
check('group locked: flags', [[false, false], [true, true]], [[$gp[0]['has_pass'], $gp[0]['locked']], [$gp[1]['has_pass'], $gp[1]['locked']]]);
check('group locked: items dropped, other tab kept', [['pub'], []], [array_column($gp[0]['items'], 'title'), $gp[1]['items']]);
check('group locked: no trace of hidden item in output', false, strpos(json_encode($gp), 'hidden-doc') !== false || strpos(json_encode($gp), 'download.php') !== false);
$gq = Front::group($tabsP, $itemsP);
check('group without locked list: all shown, has_pass kept', [1, true], [count($gq[1]['items']), $gq[1]['has_pass']]);

echo "pass=$pass fail=$fail\n";
exit($fail ? 1 : 0);
