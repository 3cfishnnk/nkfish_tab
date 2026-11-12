<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
// CLI 測試：php nkfish_tab/tests/run_download.php
require __DIR__ . '/../class/Rules.php';
require __DIR__ . '/../class/Download.php';

use XoopsModules\Nkfish_tab\Download;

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

$good = str_repeat('a', 32) . '.pdf';
$row = static fn(array $o = []) => $o + [
    'type' => 'file', 'item_enabled' => 1, 'tab_enabled' => 1, 'zone_enabled' => 1,
    'zone_id' => 7, 'tab_id' => 9, 'file_name' => $good, 'orig_name' => 'x.pdf', 'has_pass' => 0, 'tab_has_pass' => 0,
];
$act = static fn(?array $r, bool $v, bool $e, bool $t = true) => Download::decide($r, $v, $e, $t)['action'];

// ---- decide ----
check('null row -> 404', '404', $act(null, true, true));
check('type link -> 404', '404', $act($row(['type' => 'link']), true, true));
check('item disabled -> 404', '404', $act($row(['item_enabled' => 0]), true, true));
check('tab disabled -> 404', '404', $act($row(['tab_enabled' => 0]), true, true));
check('zone disabled -> 404', '404', $act($row(['zone_enabled' => 0]), true, true));
check('disabled even with pass and !canView -> 404', '404', $act($row(['zone_enabled' => 0, 'has_pass' => 1]), false, true));
check('bad stored name traversal -> 404', '404', $act($row(['file_name' => '../secure.php']), true, true));
check('bad stored name empty -> 404', '404', $act($row(['file_name' => '']), true, true));
check('bad stored name ext -> 404', '404', $act($row(['file_name' => str_repeat('a', 32) . '.php']), true, true));
check('pass + !canView -> redirect', 'redirect', $act($row(['has_pass' => 1]), false, true));
check('pass + !canView + file missing -> redirect', 'redirect', $act($row(['has_pass' => 1]), false, false));
check('redirect carries zone_id', ['action' => 'redirect', 'zone_id' => 7, 'tab_id' => 0], Download::decide($row(['has_pass' => 1]), false, true));
check('pass + canView + exists -> send', 'send', $act($row(['has_pass' => 1]), true, true));
check('pass + canView + missing -> 404', '404', $act($row(['has_pass' => 1]), true, false));
check('no pass, canView false -> send', 'send', $act($row(), false, true));
check('no pass, canView true -> send', 'send', $act($row(), true, true));
check('no pass, missing file -> 404', '404', $act($row(), true, false));
check('send carries zone_id', ['action' => 'send', 'zone_id' => 7, 'tab_id' => 0], Download::decide($row(), false, true));

// 頁籤關卡
check('tab pass + !tabPassed -> redirect with tab_id', ['action' => 'redirect', 'zone_id' => 7, 'tab_id' => 9], Download::decide($row(['tab_has_pass' => 1]), true, true, false));
check('zone pass !canView + tab pass !tabPassed -> zone redirect without tab_id', ['action' => 'redirect', 'zone_id' => 7, 'tab_id' => 0], Download::decide($row(['has_pass' => 1, 'tab_has_pass' => 1]), false, true, false));
check('tab pass + tabPassed -> send', 'send', $act($row(['tab_has_pass' => 1]), true, true, true));
check('tab pass + !tabPassed + file missing -> redirect', 'redirect', $act($row(['tab_has_pass' => 1]), true, false, false));
check('tab pass passed + file missing -> 404', '404', $act($row(['tab_has_pass' => 1]), true, false, true));
check('tab no pass ignores tabPassed=false -> send', 'send', $act($row(), true, true, false));
check('tab pass disabled zone -> 404', '404', $act($row(['tab_has_pass' => 1, 'zone_enabled' => 0]), true, true, false));

// ---- dispositionHeader ----
check('disposition 教師手冊.pdf', 'attachment; filename="____.pdf"; filename*=UTF-8\'\'' . rawurlencode('教師手冊.pdf'), Download::dispositionHeader('教師手冊.pdf'));
check('disposition a"b.pdf', 'attachment; filename="a_b.pdf"; filename*=UTF-8\'\'a%22b.pdf', Download::dispositionHeader('a"b.pdf'));
check('disposition backslash', 'attachment; filename="a_b.pdf"; filename*=UTF-8\'\'a%5Cb.pdf', Download::dispositionHeader('a\\b.pdf'));
$crlf = Download::dispositionHeader("a\r\nSet-Cookie: x=1.pdf");
check('disposition CRLF stripped', false, strpbrk($crlf, "\r\n"));
check('disposition CRLF value', 'attachment; filename="aSet-Cookie: x=1.pdf"; filename*=UTF-8\'\'aSet-Cookie%3A%20x%3D1.pdf', $crlf);
check('disposition control char', 'attachment; filename="a_b.pdf"; filename*=UTF-8\'\'a%01b.pdf', Download::dispositionHeader("a\x01b.pdf"));

// ---- emit：CLI 的 header() 不輸出，只驗證內容原樣輸出 ----
$tmp = sys_get_temp_dir() . '/nkt_dl_' . bin2hex(random_bytes(4)) . '.bin';
$bytes = random_bytes(5000) . "\0\r\n";
file_put_contents($tmp, $bytes);
ob_start();
Download::emit($tmp, 'x.bin');
$out = ob_get_clean();
unlink($tmp);
check('emit output identical bytes', true, $out === $bytes);

// ---- decideThumb ----
$tact = static fn(?array $r, bool $v, bool $t, bool $h, bool $o) => Download::decideThumb($r, $v, $t, $h, $o)['action'];
check('thumb row null -> 404', '404', $tact(null, true, true, true, true));
check('thumb item disabled -> 404', '404', $tact($row(['item_enabled' => 0]), true, true, true, false));
check('thumb tab disabled -> 404', '404', $tact($row(['tab_enabled' => 0]), true, true, true, false));
check('thumb zone disabled -> 404', '404', $tact($row(['zone_enabled' => 0]), true, true, true, false));
check('thumb zone pass !canView -> 404', '404', $tact($row(['has_pass' => 1]), false, true, true, true));
check('thumb tab pass !tabPassed -> 404', '404', $tact($row(['tab_has_pass' => 1]), true, false, true, true));
check('thumb has thumb -> send_thumb', ['action' => 'send_thumb'], Download::decideThumb($row(), true, true, true, false));
check('thumb locked but passed + has thumb -> send_thumb', 'send_thumb', $tact($row(['has_pass' => 1, 'tab_has_pass' => 1]), true, true, true, false));
check('thumb own image no thumb -> send_own', 'send_own', $tact($row(), true, true, false, true));
check('thumb non-image file no thumb -> 404', '404', $tact($row(), true, true, false, false));
check('thumb link no thumb -> 404', '404', $tact($row(['type' => 'link']), true, true, false, true));
check('thumb link with thumb -> send_thumb', 'send_thumb', $tact($row(['type' => 'link']), true, true, true, false));

// ---- decideThumb：管理者預覽 ----
check('thumb admin disabled item -> send_thumb', 'send_thumb', Download::decideThumb($row(['item_enabled' => 0]), false, false, true, false, true)['action']);
check('thumb non-admin disabled item -> 404', '404', Download::decideThumb($row(['item_enabled' => 0]), true, true, true, false, false)['action']);
check('thumb admin locked tab -> send_thumb', 'send_thumb', Download::decideThumb($row(['tab_has_pass' => 1, 'has_pass' => 1]), false, false, true, false, true)['action']);
check('thumb admin null row -> 404', '404', Download::decideThumb(null, true, true, true, true, true)['action']);
check('thumb admin but no thumb/no own -> 404', '404', Download::decideThumb($row(['item_enabled' => 0]), true, true, false, false, true)['action']);
check('decide disabled item still 404 (download not relaxed)', '404', Download::decide($row(['item_enabled' => 0, 'type' => 'file', 'file_name' => $good]), true, true, true)['action']);

// ---- fileMime ----
$tdir = sys_get_temp_dir() . '/nkt_fm_' . bin2hex(random_bytes(4));
mkdir($tdir);
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
$jpg = hex2bin('ffd8ffe000104a46494600010100000100010000ffc0000b080001000101011100ffd9');
// 1x1 ICO：ICONDIR + ICONDIRENTRY + 內嵌 PNG
$ico = hex2bin('000001000100') . hex2bin('0101000001002000') . pack('V', strlen($png)) . pack('V', 22) . $png;
foreach (['a.png' => $png, 'a.jpg' => $jpg, 'a.ico' => $ico, 'a.txt' => 'hello world'] as $fn => $data) {
    file_put_contents($tdir . '/' . $fn, $data);
}
check('fileMime png', 'image/png', Download::fileMime($tdir . '/a.png', false));
check('fileMime jpeg', 'image/jpeg', Download::fileMime($tdir . '/a.jpg', false));
check('fileMime jpeg allowIco', 'image/jpeg', Download::fileMime($tdir . '/a.jpg', true));
check('fileMime ico allowed', 'image/x-icon', Download::fileMime($tdir . '/a.ico', true));
check('fileMime ico not allowed', null, Download::fileMime($tdir . '/a.ico', false));
check('fileMime text', null, Download::fileMime($tdir . '/a.txt', true));
check('fileMime missing', null, Download::fileMime($tdir . '/none.png', true));
foreach (glob($tdir . '/*') as $f) {
    unlink($f);
}
rmdir($tdir);

echo "pass=$pass fail=$fail\n";
exit($fail > 0 ? 1 : 0);
