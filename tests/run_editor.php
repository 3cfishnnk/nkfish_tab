<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
// CLI 測試：php nkfish_tab/tests/run_editor.php
require __DIR__ . '/../class/Rules.php';
require __DIR__ . '/../class/Editor.php';

use XoopsModules\Nkfish_tab\Editor;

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

// gate：8 種組合（method × isAdmin × tokenOk）
foreach ([
    ['GET', false, false, 'post_only'],
    ['GET', false, true, 'post_only'],
    ['GET', true, false, 'post_only'],
    ['GET', true, true, 'post_only'],
    ['POST', false, false, 'no_permission'],
    ['POST', false, true, 'no_permission'],
    ['POST', true, false, 'token'],
    ['POST', true, true, ''],
] as [$m, $a, $t, $exp]) {
    check("gate $m admin=" . var_export($a, true) . ' token=' . var_export($t, true), $exp, Editor::gate($m, $a, $t));
}
check('gate 小寫 post', '', Editor::gate('post', true, true));

// orderPlan：規格 order validation 表
check('order 3,1,2', [3 => 10, 1 => 20, 2 => 30], Editor::orderPlan([1, 2, 3], [3, 1, 2]));
check('order 少一筆', null, Editor::orderPlan([1, 2, 3], [3, 1]));
check('order 多外來 id', null, Editor::orderPlan([1, 2, 3], [3, 1, 2, 9]));
check('order 重複', null, Editor::orderPlan([1, 2, 3], [3, 3, 1]));
check('order 同數量但外來 id', null, Editor::orderPlan([1, 2, 3], [1, 2, 9]));
check('order 字串 id', [3 => 10, 1 => 20, 2 => 30], Editor::orderPlan([1, 2, 3], ['3', '1', '2']));
check('order 非數字', null, Editor::orderPlan([1, 2, 3], ['3', '1', 'x']));
check('order 空對空', [], Editor::orderPlan([], []));
check('order 現有重複', null, Editor::orderPlan([1, 1], [1, 1]));
check('order 順序保持', [5, 4, 3, 2, 1], array_keys(Editor::orderPlan([1, 2, 3, 4, 5], [5, 4, 3, 2, 1])));

// parseLinks：規格 line classification 表
$statuses = function ($r) {
    return array_map(function ($x) {
        return $x['status'];
    }, $r['rows']);
};
$r = Editor::parseLinks("https://a.example/x\n   \nftp://a.example/\na.example\nhttps://a.example/x", [], 20);
check('classify error', '', $r['error']);
check('classify statuses', ['ok', 'invalid', 'invalid', 'duplicate_input'], $statuses($r));
check('classify 空行不列出', [1, 3, 4, 5], array_map(function ($x) {
    return $x['line'];
}, $r['rows']));

$lines = [];
for ($i = 1; $i <= 21; $i++) {
    $lines[] = "https://v$i.example/";
}
$r = Editor::parseLinks(implode("\n", $lines), [], 20);
$st = $statuses($r);
check('21 行共 21 列', 21, count($st));
check('第 20 筆 ok', 'ok', $st[19]);
check('第 21 筆 over_limit', 'over_limit', $st[20]);
check('ok 共 20', 20, count(array_filter($st, function ($s) {
    return $s === 'ok';
})));

// 規格 Mixed paste 情境
$r = Editor::parseLinks("https://a.example/\n\nnot a url\nhttps://a.example/\nhttps://www.tn.edu.tw/", ['https://www.tn.edu.tw/']);
check('mixed', ['ok', 'invalid', 'duplicate_input', 'duplicate_existing'], $statuses($r));
check('mixed url', 'not a url', $r['rows'][1]['url']);

// 其他邊界
$r = Editor::parseLinks("  https://a.example/  \r\nhttps://a.example/\r\n", []);
check('CRLF 與頭尾空白', ['ok', 'duplicate_input'], $statuses($r));
check('url 已去空白', 'https://a.example/', $r['rows'][0]['url']);
check('空輸入', [], Editor::parseLinks('', [])['rows']);
check('自訂 max', ['ok', 'over_limit'], $statuses(Editor::parseLinks("https://a.example/\nhttps://b.example/", [], 1)));
check('javascript 協定', ['invalid'], $statuses(Editor::parseLinks('javascript:alert(1)', [])));

$r = Editor::parseLinks(implode("\n", array_fill(0, 200, 'https://a.example/')), []);
check('200 行不超限', '', $r['error']);
$r = Editor::parseLinks(implode("\n", array_fill(0, 201, 'https://a.example/')), []);
check('201 行 too_many_lines', 'too_many_lines', $r['error']);
check('201 行 rows 空', [], $r['rows']);

// titleFromFile
check('title pdf', '112學年度行事曆', Editor::titleFromFile('112學年度行事曆.pdf'));
check('title 多個點', 'a.b', Editor::titleFromFile('a.b.docx'));
check('title 無副檔名', 'readme', Editor::titleFromFile('readme'));
check('title 隱藏檔', '.htaccess', Editor::titleFromFile('.htaccess'));
check('title 截 200 字', str_repeat('字', 200), Editor::titleFromFile(str_repeat('字', 250) . '.pdf'));

// response
check('response ok', ['ok' => true, 'data' => ['a' => 1]], Editor::response(true, ['a' => 1]));
check('response ok 預設 data', ['ok' => true, 'data' => []], Editor::response(true));
check('response fail', ['ok' => false, 'message' => '錯', 'errors' => ['token']], Editor::response(false, [], '錯', ['token']));
check('response json', '{"ok":false,"message":"x","errors":["order_mismatch"]}', json_encode(Editor::response(false, [], 'x', ['order_mismatch'])));

echo "\n通過 {$pass}，失敗 {$fail}\n";
exit($fail === 0 ? 0 : 1);
