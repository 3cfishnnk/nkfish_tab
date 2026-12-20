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

// ---------- 顯示樣式、縮圖、檔案圖示、分組 ----------
foreach ([['pdf', 'pdf'], ['PDF', 'pdf'], ['doc', 'word'], ['docx', 'word'], ['odt', 'word'], ['xls', 'excel'], ['xlsx', 'excel'], ['ods', 'excel'], ['csv', 'excel'],
    ['ppt', 'ppt'], ['pptx', 'ppt'], ['odp', 'ppt'], ['jpg', 'image'], ['jpeg', 'image'], ['png', 'image'], ['gif', 'image'], ['zip', 'archive'], ['txt', 'other'], ['', 'other'], ['exe', 'other']] as [$x, $k]) {
    check('fileKind ' . $x, $k, Front::fileKind($x));
}
$sv = Front::itemView(['item_id' => 1, 'type' => 'link', 'title' => 'x']);
check('old row defaults', ['text', '', '', '', 'link'], [$sv['display_style'], $sv['color'], $sv['recommender'], $sv['thumb_url'], $sv['file_kind']]);
check('invalid style -> text', 'text', Front::itemView(['item_id' => 1, 'display_style' => 'fancy'])['display_style']);
check('empty style -> text', 'text', Front::itemView(['item_id' => 1, 'display_style' => ''])['display_style']);
check('invalid color -> empty', '', Front::itemView(['item_id' => 1, 'color' => 'hotpink'])['color']);
$v = Front::itemView(['item_id' => 1, 'display_style' => 'image_card', 'color' => 'teal', 'recommender' => '王老師']);
check('valid style/color kept', ['image_card', 'teal', '王老師'], [$v['display_style'], $v['color'], $v['recommender']]);
$tn = str_repeat('a', 32) . '.png';
check('link thumb_url from valid thumb_name', 'thumb.php?item_id=9', Front::itemView(['item_id' => 9, 'type' => 'link', 'thumb_name' => $tn])['thumb_url']);
check('link invalid thumb_name -> no thumb', '', Front::itemView(['item_id' => 9, 'type' => 'link', 'thumb_name' => '../x.png'])['thumb_url']);
check('image file -> thumb_url', 'thumb.php?item_id=9', Front::itemView(['item_id' => 9, 'type' => 'file', 'orig_name' => 'a.JPG'])['thumb_url']);
$pf = Front::itemView(['item_id' => 9, 'type' => 'file', 'orig_name' => 'a.pdf']);
check('pdf file no thumb', ['', 'pdf'], [$pf['thumb_url'], $pf['file_kind']]);
$a = Front::itemView(['item_id' => 2, 'url' => 'https://a.b/', 'new_window' => 1]);
$b = Front::itemView(['item_id' => 3, 'type' => 'file', 'new_window' => 1]);
$c = Front::itemView(['item_id' => 4, 'url' => 'javascript:x', 'new_window' => 1]);
check('href/is_link/blank', [['https://a.b/', 1, 1], ['download.php?item_id=3', 1, 0], ['', 0, 0]], [[$a['href'], $a['is_link'], $a['blank']], [$b['href'], $b['is_link'], $b['blank']], [$c['href'], $c['is_link'], $c['blank']]]);

// Mixed styles in one tab：A,B card / C image_card / D,E,F button -> 三組
$mixTabs = [['tab_id' => 1, 'title' => '研習增能', 'sort' => 1, 'pass_hash' => ''], ['tab_id' => 2, 'title' => '全文字', 'sort' => 2], ['tab_id' => 3, 'title' => '鎖住', 'sort' => 3, 'pass_hash' => 'h']];
$mk = static function ($id, $tab, $title, $style, $sort) {
    return ['item_id' => $id, 'tab_id' => $tab, 'type' => 'link', 'title' => $title, 'sort' => $sort, 'url' => 'https://x.y/', 'display_style' => $style];
};
$mixItems = [
    $mk(6, 1, 'F', 'button', 6), $mk(1, 1, 'A', 'card', 1), $mk(4, 1, 'D', 'button', 4), $mk(2, 1, 'B', 'card', 2), $mk(3, 1, 'C', 'image_card', 3), $mk(5, 1, 'E', 'button', 5),
    $mk(7, 2, 't1', 'text', 1), $mk(8, 2, 't2', 'text', 2), $mk(9, 2, 't3', 'weird', 3),
    $mk(10, 3, 'secret', 'card', 1),
];
$gm = Front::group($mixTabs, $mixItems, [3]);
$shape = static function ($groups) {
    return array_map(static function ($g) {
        return [$g['style'], array_column($g['items'], 'title')];
    }, $groups);
};
// spectra-scenario: tab-item-style / Mixed styles in one tab
check('mixed: three groups in order', [['card', ['A', 'B']], ['image_card', ['C']], ['button', ['D', 'E', 'F']]], $shape($gm[0]['groups']));
check('mixed: items still kept', ['A', 'B', 'C', 'D', 'E', 'F'], array_column($gm[0]['items'], 'title'));
check('all text (incl. invalid style) -> one group', [['text', ['t1', 't2', 't3']]], $shape($gm[1]['groups']));
check('locked tab groups empty', [[], []], [$gm[2]['groups'], $gm[2]['items']]);
$gc = Front::group([['tab_id' => 1, 'title' => 'a', 'sort' => 1, 'columns' => '6'], ['tab_id' => 2, 'title' => 'b', 'sort' => 2, 'columns' => '9'],
    ['tab_id' => 3, 'title' => 'c', 'sort' => 3, 'columns' => 'x'], ['tab_id' => 4, 'title' => 'd', 'sort' => 4]], []);
check('group columns: 合法值保留、不合法或缺值退回 3', [6, 3, 3, 3], array_column($gc, 'columns'));
check('non-adjacent same style splits', ['card', 'text', 'card'], array_column(Front::groupByStyle([['display_style' => 'card'], ['display_style' => 'text'], ['display_style' => 'card']]), 'style'));
// 項目版面：columns 為單一群組、保持排序；其餘同 groupByStyle
$li = [['display_style' => 'card', 'title' => 'A'], ['display_style' => 'button', 'title' => 'B'], ['display_style' => 'text', 'title' => 'C']];
// spectra-scenario: tab-item-style / Mixed item styles become one list
check('layoutGroups columns 單一群組', [['style' => 'columns', 'items' => $li]], Front::layoutGroups($li, 'columns'));
check('layoutGroups columns 無項目', [], Front::layoutGroups([], 'columns'));
check('layoutGroups mixed／不認得的值依樣式分組', [['card', 'button', 'text'], ['card', 'button', 'text']], [array_column(Front::layoutGroups($li, 'mixed'), 'style'), array_column(Front::layoutGroups($li, 'bogus'), 'style')]);
$gl = Front::group([
    ['tab_id' => 1, 'title' => 'a', 'sort' => 1, 'layout' => 'columns'],
    ['tab_id' => 2, 'title' => 'b', 'sort' => 2, 'layout' => 'bogus'],
    ['tab_id' => 3, 'title' => 'c', 'sort' => 3],
    ['tab_id' => 4, 'title' => 'd', 'sort' => 4, 'layout' => 'columns', 'content_type' => 'html', 'html_content' => '<p>x</p>'],
    ['tab_id' => 5, 'title' => 'e', 'sort' => 5, 'layout' => 'columns', 'pass_hash' => 'h'],
], [
    ['item_id' => 2, 'tab_id' => 1, 'title' => '乙', 'sort' => 2, 'display_style' => 'card'],
    ['item_id' => 1, 'tab_id' => 1, 'title' => '甲', 'sort' => 1, 'display_style' => 'button'],
    ['item_id' => 3, 'tab_id' => 4, 'title' => '丙', 'sort' => 1],
    ['item_id' => 4, 'tab_id' => 5, 'title' => '丁', 'sort' => 1],
], [5]);
check('group 帶 layout，不認得與缺少時為 mixed', ['columns', 'mixed', 'mixed', 'columns', 'columns'], array_column($gl, 'layout'));
check('group columns 單一群組依排序', [['columns'], ['甲', '乙']], [array_column($gl[0]['groups'], 'style'), array_column($gl[0]['groups'][0]['items'], 'title')]);
check('group html 與上鎖頁籤沒有群組', [[], []], [$gl[3]['groups'], $gl[4]['groups']]);
check('empty tab groups empty', [], Front::group([['tab_id' => 1, 'title' => 'e', 'sort' => 1]], [])[0]['groups']);

// return_to 白名單：只有完全等於 'page' 才回獨立頁，其他任何值（含網址、大小寫變形、空白）一律回一般專區頁
$base = 'https://x.test/modules/nkfish_tab/';
check('backUrl page -> page.php', 'page.php?zone_id=5', Front::backUrl('page', 5));
check('backUrl zone -> index.php?op=zone', 'index.php?op=zone&zone_id=5', Front::backUrl('zone', 5));
check('backUrl evil url -> normal page', 'index.php?op=zone&zone_id=5', Front::backUrl('https://evil.example/', 5));
check('backUrl empty -> normal page', 'index.php?op=zone&zone_id=5', Front::backUrl('', 5));
check('backUrl PAGE -> normal page', 'index.php?op=zone&zone_id=5', Front::backUrl('PAGE', 5));
check('backUrl " page" -> normal page', 'index.php?op=zone&zone_id=5', Front::backUrl(' page', 5));
check('backUrl page with base', $base . 'page.php?zone_id=7', Front::backUrl('page', 7, $base));
check('backUrl evil with base stays in module', $base . 'index.php?op=zone&zone_id=7', Front::backUrl('//evil.example/', 7, $base));
check('zoneUrl standalone / normal', ['page.php?zone_id=3', 'index.php?op=zone&zone_id=3'], [Front::zoneUrl(3, true), Front::zoneUrl(3, false)]);

echo "pass=$pass fail=$fail\n";
exit($fail ? 1 : 0);
