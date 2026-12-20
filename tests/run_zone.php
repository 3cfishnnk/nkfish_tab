<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
// CLI 測試：php -n -d extension=mbstring nkfish_tab/tests/run_zone.php
require __DIR__ . '/../class/Rules.php';
require __DIR__ . '/../class/Zone.php';

use XoopsModules\Nkfish_tab\Rules;
use XoopsModules\Nkfish_tab\Zone;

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

check('空標題', ['title_required'], Zone::validate(['title' => '']));
check('只有空白', ['title_required'], Zone::validate(['title' => "  \t "]));
check('缺 title', ['title_required'], Zone::validate([]));
check('一般標題', [], Zone::validate(['title' => '教師專區']));
check('中文 100 字合法', [], Zone::validate(['title' => str_repeat('專', 100)]));
check('101 字過長', ['title_too_long'], Zone::validate(['title' => str_repeat('專', 101)]));
check('前後空白不算長度', [], Zone::validate(['title' => ' ' . str_repeat('a', 100) . ' ']));

check('樣式顏色合法', [], Zone::validate(['title' => 'a', 'tab_style' => 'underline', 'tab_color' => 'red']));
check('樣式顏色皆空', [], Zone::validate(['title' => 'a', 'tab_style' => '', 'tab_color' => '']));
check('樣式 pill 不合法', ['tab_style_invalid'], Zone::validate(['title' => 'a', 'tab_style' => 'pill']));
// spectra-scenario: tab-admin / Invalid tab bar settings rejected / submitted values
check('顏色 brown 合法', [], Zone::validate(['title' => 'a', 'tab_style' => 'underline', 'tab_color' => 'brown']));
check('顏色 gold 不合法', ['tab_color_invalid'], Zone::validate(['title' => 'a', 'tab_color' => 'gold']));
check('顏色 pink 不合法（pink 是項目色）', ['tab_color_invalid'], Zone::validate(['title' => 'a', 'tab_style' => 'underline', 'tab_color' => 'pink']));
check('樣式 Folder 大小寫敏感不合法', ['tab_style_invalid'], Zone::validate(['title' => 'a', 'tab_style' => 'Folder']));
check('未帶樣式顏色鍵不報錯', [], Zone::validate(['title' => 'a']));
check('兩者皆不合法', ['tab_style_invalid', 'tab_color_invalid'], Zone::validate(['title' => 'a', 'tab_style' => 'pill', 'tab_color' => 'gold']));

$old = password_hash('old', PASSWORD_DEFAULT);
$new = Rules::passHashFor($old, 'nk2026', false);
check('新密碼可驗證', true, password_verify('nk2026', $new));
check('新密碼不等於明碼', true, $new !== 'nk2026');
check('留空維持原雜湊', $old, Rules::passHashFor($old, '', false));
check('原本無密碼留空仍為空', '', Rules::passHashFor('', '', false));
check('清除', '', Rules::passHashFor($old, '', true));
check('清除優先於新密碼', '', Rules::passHashFor($old, 'x', true));

check('POST 且 token 有效放行', true, Zone::writeAllowed('POST', true));
// spectra-scenario: tab-admin / Bulk save rejected without a valid token
check('POST 但 token 無效拒絕', false, Zone::writeAllowed('POST', false));
check('GET 即使 token 有效也拒絕', false, Zone::writeAllowed('GET', true));
check('空方法拒絕', false, Zone::writeAllowed('', true));

echo "pass=$pass fail=$fail\n";
exit($fail ? 1 : 0);
