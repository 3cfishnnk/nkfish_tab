<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
// CLI 測試：php nkfish_tab/tests/run_passcode_toggle.php
// 靜態檢查通關密碼眼睛按鈕：語言字串（兩種語系）與樣板結構。不碰資料庫。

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

$root = dirname(__DIR__);

// spectra-scenario: tab-front / Reveal and mask on the zone passcode form
foreach (['tchinese_utf8', 'english'] as $lang) {
    $src = (string) file_get_contents($root . '/language/' . $lang . '/main.php');
    foreach (['_MD_NKFISH_TAB_PASS_SHOW', '_MD_NKFISH_TAB_PASS_HIDE'] as $const) {
        check($lang . ' defines ' . $const, 1, preg_match("/define\('" . $const . "',\s*'[^']+'\)/", $src));
    }
}

// spectra-scenario: tab-front / Toggle on a locked tab acts only on that tab
$tpl = (string) file_get_contents($root . '/templates/nkfish_tab_op_zone_show.tpl');
check('two eye buttons', 2, preg_match_all('/class="ntb-eye"/', $tpl));
check('zone eye controls ntb-passcode', 1, preg_match('/class="ntb-eye"[^>]*aria-controls="ntb-passcode"/', $tpl));
check('tab eye controls own tab input', 1, preg_match('/class="ntb-eye"[^>]*aria-controls="ntb-tab-passcode-<\{\$t\.tab_id\}>"/', $tpl));

// spectra-scenario: tab-front / Toggle does not submit the form
check('eye buttons are type=button', 2, preg_match_all('/<button type="button" class="ntb-eye"/', $tpl));

// spectra-scenario: tab-front / JavaScript unavailable
check('eye buttons hidden by default', 2, preg_match_all('/class="ntb-eye" hidden /', $tpl));
check('eye buttons start unpressed', 2, preg_match_all('/class="ntb-eye"[^>]*aria-pressed="false"/', $tpl));

// spectra-scenario: tab-front / Wrong passcode reloads the form masked
check('inputs never prefilled', 0, preg_match('/<input type="password"[^>]*value=/', $tpl));

// 密碼欄本身不變
check('inputs stay masked + named passcode', 2, preg_match_all('/<input type="password" id="ntb-(tab-)?passcode[^"]*" name="passcode"[^>]*required>/', $tpl));
check('no font-awesome in front template', 0, preg_match('/fa-|font-awesome/i', $tpl));

echo "passed=$pass failed=$fail\n";
exit($fail > 0 ? 1 : 0);
