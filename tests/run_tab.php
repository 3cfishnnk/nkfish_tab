<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
// CLI 測試：php -n -d extension=mbstring nkfish_tab/tests/run_tab.php
require __DIR__ . '/../class/Tab.php';
require __DIR__ . '/../class/Rules.php';

use XoopsModules\Nkfish_tab\Tab;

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

check('空標題', ['title_required'], Tab::validate(['title' => '']));
check('只有空白', ['title_required'], Tab::validate(['title' => "  \t "]));
check('缺 title', ['title_required'], Tab::validate([]));
check('一般標題', [], Tab::validate(['title' => '校務行政']));
check('中文 100 字合法', [], Tab::validate(['title' => str_repeat('籤', 100)]));
check('101 字過長', ['title_too_long'], Tab::validate(['title' => str_repeat('籤', 101)]));
check('前後空白不算長度', [], Tab::validate(['title' => ' ' . str_repeat('a', 100) . ' ']));
check('欄數 6 合法', [], Tab::validate(['title' => 'a', 'columns' => '6']));
check('欄數 7 不合法', ['columns_invalid'], Tab::validate(['title' => 'a', 'columns' => '7']));
check('欄數空字串不合法', ['columns_invalid'], Tab::validate(['title' => 'a', 'columns' => '']));
check('欄數與標題都錯', ['title_required', 'columns_invalid'], Tab::validate(['title' => '', 'columns' => 'abc']));

echo "pass=$pass fail=$fail\n";
exit($fail ? 1 : 0);
