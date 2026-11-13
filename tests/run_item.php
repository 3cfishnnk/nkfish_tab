<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
// CLI 測試：php -n -d extension=mbstring nkfish_tab/tests/run_item.php
// validate 與 acceptUpload 都不需要資料庫；acceptUpload 用暫存目錄與替身函式（不經 HTTP）測試
require __DIR__ . '/../class/Rules.php';
require __DIR__ . '/../class/Storage.php';
require __DIR__ . '/../class/Item.php';

use XoopsModules\Nkfish_tab\Item;
use XoopsModules\Nkfish_tab\Rules;
use XoopsModules\Nkfish_tab\Storage;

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

// ---- validate ----
$link = ['type' => 'link', 'title' => '教育部', 'url' => 'https://www.edu.tw/'];
check('合法連結', [], Item::validate($link));
check('合法檔案項目（不檢查網址）', [], Item::validate(['type' => 'file', 'title' => '公文', 'url' => 'javascript:alert(1)']));
check('type 缺少', ['type_invalid'], Item::validate(['title' => 'x']));
check('type 不合法', ['type_invalid'], Item::validate(['type' => 'video', 'title' => 'x']));
check('空標題', ['title_required'], Item::validate(['type' => 'file', 'title' => ' ']));
check('標題 200 字合法', [], Item::validate(['type' => 'file', 'title' => str_repeat('項', 200)]));
check('標題 201 字過長', ['title_too_long'], Item::validate(['type' => 'file', 'title' => str_repeat('項', 201)]));
check('javascript 網址被拒', ['url_invalid'], Item::validate(['type' => 'link', 'title' => 'x', 'url' => 'javascript:alert(1)']));
check('ftp 被拒', ['url_invalid'], Item::validate(['type' => 'link', 'title' => 'x', 'url' => 'ftp://example.org/x']));
check('沒有 scheme 被拒', ['url_invalid'], Item::validate(['type' => 'link', 'title' => 'x', 'url' => 'www.edu.tw']));
check('空網址被拒', ['url_invalid'], Item::validate(['type' => 'link', 'title' => 'x']));
check('http 合法', [], Item::validate(['type' => 'link', 'title' => 'x', 'url' => 'http://example.org/a?b=1']));
check('多個錯誤一起回報', ['title_required', 'url_invalid'], Item::validate(['type' => 'link', 'title' => '', 'url' => 'nope']));

// ---- hasUpload ----
check('hasUpload null', false, Item::hasUpload(null));
check('hasUpload 沒選檔', false, Item::hasUpload(['error' => UPLOAD_ERR_NO_FILE]));
check('hasUpload 有選檔', true, Item::hasUpload(['error' => UPLOAD_ERR_OK]));
check('hasUpload 錯誤也算有選', true, Item::hasUpload(['error' => UPLOAD_ERR_PARTIAL]));
check('hasUpload 多檔格式不算', false, Item::hasUpload(['error' => [0, 0]]));

// ---- acceptUpload（暫存目錄、替身）----
$base = rtrim(str_replace('\\', '/', sys_get_temp_dir()), '/') . '/nkt_item_test_' . bin2hex(random_bytes(4));
$root = $base . '/nkfish_tab';
mkdir($base, 0775, true);
Storage::useRoot($root);
$dir = Storage::dir();

$makeTmp = static function (string $content) use ($base): string {
    $p = $base . '/tmp_' . bin2hex(random_bytes(4));
    file_put_contents($p, $content);

    return $p;
};
$yes = static fn(string $t): bool => is_file($t);
$no = static fn(string $t): bool => false;
$mover = static fn(string $t, string $d): bool => copy($t, $d);
$countStored = static function () use ($dir): int {
    $n = 0;
    foreach (glob($dir . '/*') ?: [] as $f) {
        if (Rules::isStoredName(basename($f))) {
            $n++;
        }
    }

    return $n;
};

$tmp = $makeTmp('PDFDATA');
$r = Item::acceptUpload(['name' => '公文.PDF', 'tmp_name' => $tmp, 'size' => 7, 'error' => UPLOAD_ERR_OK], $yes, $mover, 1000);
check('成功 ok', true, $r['ok']);
check('成功 error 為空', '', $r['error']);
check('成功 存放名格式', true, Rules::isStoredName($r['stored']));
check('成功 副檔名小寫', '.pdf', substr($r['stored'], -4));
check('成功 原檔名', '公文.PDF', $r['orig']);
check('成功 大小', 7, $r['size']);
check('成功 檔案確實在目的地', 'PDFDATA', (string) @file_get_contents($dir . '/' . $r['stored']));
check('成功 保護檔 .htaccess 已建立', true, is_file($dir . '/.htaccess'));
check('成功 目前只有 1 個存放檔', 1, $countStored());

$r = Item::acceptUpload(['name' => 'setup.exe', 'tmp_name' => $tmp, 'size' => 7, 'error' => UPLOAD_ERR_OK], $yes, $mover, 1000);
check('exe 被拒', 'type', $r['error']);
check('exe ok 為 false', false, $r['ok']);
$r = Item::acceptUpload(['name' => 'noext', 'tmp_name' => $tmp, 'size' => 7, 'error' => UPLOAD_ERR_OK], $yes, $mover, 1000);
check('無副檔名被拒', 'type', $r['error']);
$r = Item::acceptUpload(['name' => '..\\..\\evil.php', 'tmp_name' => $tmp, 'size' => 7, 'error' => UPLOAD_ERR_OK], $yes, $mover, 1000);
check('php 被拒', 'type', $r['error']);
$r = Item::acceptUpload(['name' => 'a.pdf', 'tmp_name' => $tmp, 'size' => 1001, 'error' => UPLOAD_ERR_OK], $yes, $mover, 1000);
check('超過上限', 'size', $r['error']);
$r = Item::acceptUpload(['name' => 'a.pdf', 'tmp_name' => $tmp, 'size' => 1000, 'error' => UPLOAD_ERR_OK], $yes, $mover, 1000);
check('剛好等於上限通過', true, $r['ok']);
$r = Item::acceptUpload(['name' => 'a.pdf', 'tmp_name' => $tmp, 'size' => 99999999, 'error' => UPLOAD_ERR_OK], $yes, $mover, 0);
check('上限 0 表示不限', true, $r['ok']);
$r = Item::acceptUpload(['name' => 'a.pdf', 'tmp_name' => $tmp, 'size' => 7, 'error' => UPLOAD_ERR_INI_SIZE], $yes, $mover, 1000);
check('INI_SIZE 視為太大', 'size', $r['error']);
$r = Item::acceptUpload(['name' => 'a.pdf', 'tmp_name' => $tmp, 'size' => 7, 'error' => UPLOAD_ERR_FORM_SIZE], $yes, $mover, 1000);
check('FORM_SIZE 視為太大', 'size', $r['error']);
$r = Item::acceptUpload(['name' => 'a.pdf', 'tmp_name' => $tmp, 'size' => 7, 'error' => UPLOAD_ERR_PARTIAL], $yes, $mover, 1000);
check('PARTIAL 視為上傳失敗', 'upload', $r['error']);
$r = Item::acceptUpload(['name' => 'a.pdf', 'tmp_name' => '', 'size' => 0, 'error' => UPLOAD_ERR_NO_TMP_DIR], $yes, $mover, 1000);
check('NO_TMP_DIR 視為上傳失敗', 'upload', $r['error']);
$r = Item::acceptUpload(['name' => '', 'tmp_name' => '', 'size' => 0, 'error' => UPLOAD_ERR_NO_FILE], $yes, $mover, 1000);
check('沒選檔回 none', 'none', $r['error']);
$r = Item::acceptUpload(['name' => 'a.pdf', 'tmp_name' => $tmp, 'size' => 7, 'error' => UPLOAD_ERR_OK], $no, $mover, 1000);
check('is_uploaded 為假被拒', 'upload', $r['error']);
$r = Item::acceptUpload(['name' => 'a.pdf', 'tmp_name' => '', 'size' => 7, 'error' => UPLOAD_ERR_OK], $yes, $mover, 1000);
check('tmp_name 空被拒', 'upload', $r['error']);
$r = Item::acceptUpload(['name' => 'a.pdf', 'tmp_name' => $tmp, 'size' => 7, 'error' => UPLOAD_ERR_OK], $yes, static fn($t, $d) => false, 1000);
check('搬移失敗回 move', 'move', $r['error']);
check('失敗的都沒留下檔，只剩 3 次成功的存放檔', 3, $countStored());

// 目錄無法建立：把 root 指到「一般檔案」底下
$blocker = $makeTmp('x');
Storage::useRoot($blocker . '/nkfish_tab');
$r = Item::acceptUpload(['name' => 'a.pdf', 'tmp_name' => $tmp, 'size' => 7, 'error' => UPLOAD_ERR_OK], $yes, $mover, 1000);
check('目錄不可建立回 dir', 'dir', $r['error']);
Storage::useRoot($root);

// ---- validate：顯示樣式、色票、推薦人（規格 value validation 表） ----
$vb = ['type' => 'file', 'title' => 'x'];
check('style image_card 合法', [], Item::validate($vb + ['display_style' => 'image_card']));
check('style banner 不合法', ['style_invalid'], Item::validate($vb + ['display_style' => 'banner']));
check('style 空字串視為 text', [], Item::validate($vb + ['display_style' => '']));
check('style 缺少視為 text', [], Item::validate($vb));
check('color teal 合法', [], Item::validate($vb + ['color' => 'teal']));
check('color 空字串合法', [], Item::validate($vb + ['color' => '']));
check('color #ff0000 不合法', ['color_invalid'], Item::validate($vb + ['color' => '#ff0000']));
check('recommender 50 字合法', [], Item::validate($vb + ['recommender' => str_repeat('推', 50)]));
check('recommender 51 字不合法', ['recommender_too_long'], Item::validate($vb + ['recommender' => str_repeat('推', 51)]));
check('多個錯誤一起回', ['style_invalid', 'color_invalid', 'recommender_too_long'],
    Item::validate($vb + ['display_style' => 'x', 'color' => 'x', 'recommender' => str_repeat('a', 51)]));

// deleteStored 只刪格式正確的檔名
$good = Rules::newStoredName('pdf');
file_put_contents($dir . '/' . $good, 'g');
file_put_contents($dir . '/keep.txt', 'k');
Item::deleteStored('../keep.txt');
Item::deleteStored('keep.txt');
check('格式不符不刪', true, is_file($dir . '/keep.txt'));
Item::deleteStored($good);
check('格式正確才刪', false, is_file($dir . '/' . $good));

// deleteThumb 只刪格式正確的縮圖檔名
Storage::ensureThumbDir();
$tdir = Storage::thumbDir();
$goodThumb = bin2hex(random_bytes(16)) . '.png';
$badThumb = bin2hex(random_bytes(16)) . '.exe';
file_put_contents($tdir . '/' . $goodThumb, 'g');
file_put_contents($tdir . '/' . $badThumb, 'b');
file_put_contents($tdir . '/keep.txt', 'k');
Item::deleteThumb('../thumbs/keep.txt');
Item::deleteThumb('keep.txt');
Item::deleteThumb($badThumb);
Item::deleteThumb(strtoupper(bin2hex(random_bytes(16))) . '.png'); // 大寫不合格式，不應動任何檔
Item::deleteThumb('');
check('縮圖檔名不符不刪 keep', true, is_file($tdir . '/keep.txt'));
check('縮圖副檔名不符不刪', true, is_file($tdir . '/' . $badThumb));
Item::deleteThumb($goodThumb);
check('縮圖格式正確才刪', false, is_file($tdir . '/' . $goodThumb));
check('deleteThumb 不影響 files 目錄', true, is_dir($dir));

Storage::removeAt($root);
foreach (glob($base . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($base);
Storage::useRoot(null);

// ---- thumbPlan：切換進縮圖樣式時補擷取 ----
$tl = static function (string $style, string $thumb = '', string $source = '', string $url = 'https://a.example/'): array {
    return ['type' => 'link', 'url' => $url, 'display_style' => $style, 'thumb_name' => $thumb, 'thumb_source' => $source];
};
$ti = static function (string $style, string $url = 'https://a.example/', string $type = 'link'): array {
    return ['type' => $type, 'url' => $url, 'display_style' => $style];
};
check('thumbPlan 新建連結 capture', 'capture', Item::thumbPlan(null, $ti('text'), false, false, false));
check('thumbPlan card→image_card 無縮圖 capture', 'capture', Item::thumbPlan($tl('card'), $ti('image_card'), false, false, false));
check('thumbPlan card→tile 無縮圖 capture', 'capture', Item::thumbPlan($tl('card'), $ti('tile'), false, false, false));
check('thumbPlan text→image_card 無縮圖 capture', 'capture', Item::thumbPlan($tl('text'), $ti('image_card'), false, false, false));
check('thumbPlan 舊樣式空字串視為 text capture', 'capture', Item::thumbPlan($tl(''), $ti('tile'), false, false, false));
check('thumbPlan 已是 image_card 無縮圖 none', 'none', Item::thumbPlan($tl('image_card'), $ti('image_card'), false, false, false));
check('thumbPlan image_card→tile 無縮圖 none', 'none', Item::thumbPlan($tl('image_card'), $ti('tile'), false, false, false));
check('thumbPlan card→button 無縮圖 none', 'none', Item::thumbPlan($tl('card'), $ti('button'), false, false, false));
check('thumbPlan 有縮圖切換 keep', 'keep', Item::thumbPlan($tl('card', 'a.jpg', 'auto'), $ti('image_card'), false, false, false));
check('thumbPlan 手動上傳 none', 'none', Item::thumbPlan($tl('card'), $ti('image_card'), true, false, false));
check('thumbPlan 勾移除且無縮圖 none', 'none', Item::thumbPlan($tl('card'), $ti('image_card'), false, false, true));
check('thumbPlan 勾移除且有縮圖 clear', 'clear', Item::thumbPlan($tl('card', 'a.jpg', 'auto'), $ti('image_card'), false, false, true));
check('thumbPlan 檔案項目切到 image_card none', 'none', Item::thumbPlan(['type' => 'file', 'url' => '', 'display_style' => 'card', 'thumb_name' => '', 'thumb_source' => ''], $ti('image_card', '', 'file'), false, false, false));
check('thumbPlan 勾重新擷取仍 capture', 'capture', Item::thumbPlan($tl('image_card'), $ti('image_card'), false, true, false));
check('thumbPlan 網址變更仍 capture', 'capture', Item::thumbPlan($tl('card'), $ti('card', 'https://b.example/'), false, false, false));
check('thumbPlan text→tile 無縮圖 capture', 'capture', Item::thumbPlan($tl('text'), $ti('tile'), false, false, false));
check('thumbPlan tile→image_card 無縮圖 none', 'none', Item::thumbPlan($tl('tile'), $ti('image_card'), false, false, false));
check('thumbPlan image_card→card 無縮圖 none', 'none', Item::thumbPlan($tl('image_card'), $ti('card'), false, false, false));

echo "pass=$pass fail=$fail\n";
exit($fail ? 1 : 0);
