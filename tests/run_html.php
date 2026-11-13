<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
// CLI 測試：php nkfish_tab/tests/run_html.php
if (!defined('XOOPS_PATH')) {
    define('XOOPS_PATH', 'C:/my_xoops2511/xoops_lib');
}
require __DIR__ . '/../class/Html.php';

use XoopsModules\Nkfish_tab\Html;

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
function out($in)
{
    $r = Html::clean($in);
    return $r['ok'] ? $r['html'] : 'ERR:' . $r['error'];
}

check('empty', ['ok' => true, 'html' => '', 'error' => ''], Html::clean(''));
check('p', '<p>說明</p>', out('<p>說明</p>'));
check('onclick', '<p>說明</p>', out('<p onclick="x()">說明</p>'));
check('script', '<p>a</p>', out('<script>alert(1)</script><p>a</p>'));
check('js href', '<a>x</a>', out('<a href="javascript:alert(1)">x</a>'));

$o = out('<a href="https://www.edu.tw" target="_blank">教育部</a>');
check('a href', true, strpos($o, 'href="https://www.edu.tw"') !== false);
check('a target', true, strpos($o, 'target="_blank"') !== false);
check('a text', true, strpos($o, '教育部') !== false);

$o = out('<img src="https://a.example/p.png" alt="圖">');
check('img kept', true, strpos($o, '<img') !== false);
check('img src', true, strpos($o, 'src="https://a.example/p.png"') !== false);

check('img data removed', false, strpos(out('<img src="data:image/png;base64,AAAA">'), '<img') !== false);

$o = out('<table><tr><td>甲</td></tr></table>');
check('table', true, strpos($o, '<table') !== false);
check('td', true, strpos($o, '<td>') !== false);
check('td text', true, strpos($o, '甲') !== false);

check('iframe', false, stripos(out('<iframe src="https://a.example/"></iframe>'), 'iframe') !== false);

// 規格列出要移除的其他元素（verify S1）
check('style removed', false, stripos(out('<style>p{color:red}</style><p>a</p>'), 'style') !== false);
check('style keeps p', '<p>a</p>', out('<style>p{color:red}</style><p>a</p>'));
check('object removed', false, stripos(out('<object data="https://a.example/x.swf"></object><p>a</p>'), 'object') !== false);
check('embed removed', false, stripos(out('<embed src="https://a.example/x.swf"><p>a</p>'), 'embed') !== false);
check('form removed', false, stripos(out('<form action="https://a.example/"><input name="q"></form><p>a</p>'), '<form') !== false);

check('full', '<p>說明</p><a>連結</a>', out('<p onclick="x()">說明</p><script>alert(1)</script><a href="javascript:alert(1)">連結</a>'));

// 沒有可載入的 autoload：子行程（全新 PHP 行程，HTMLPurifier 尚未載入）
$tmp = tempnam(sys_get_temp_dir(), 'nkh') . '.php';
file_put_contents($tmp, '<?php define("XOOPS_PATH", "C:/nonexistent"); require ' . var_export(__DIR__ . '/../class/Html.php', true)
    . '; echo json_encode([XoopsModules\Nkfish_tab\Html::clean("<p>a</p>"), XoopsModules\Nkfish_tab\Html::clean(""), XoopsModules\Nkfish_tab\Html::clean("  ")]);');
$sub = json_decode((string) shell_exec('"' . PHP_BINARY . '" -n "' . $tmp . '"'), true);
@unlink($tmp);
check('unavailable', ['ok' => false, 'html' => '', 'error' => 'html_filter_unavailable'], $sub[0] ?? null);
// verify W1：空內容不需要過濾元件
check('unavailable but empty -> ok', ['ok' => true, 'html' => '', 'error' => ''], $sub[1] ?? null);
check('unavailable but blank -> ok', ['ok' => true, 'html' => '', 'error' => ''], $sub[2] ?? null);
// 測試掛鉤 forceUnavailable
Html::$forceUnavailable = true;
check('forceUnavailable', 'html_filter_unavailable', Html::clean('<p>a</p>')['error']);
check('forceUnavailable empty ok', true, Html::clean('')['ok']);
Html::$forceUnavailable = false;

echo "pass=$pass fail=$fail\n";
exit($fail ? 1 : 0);
