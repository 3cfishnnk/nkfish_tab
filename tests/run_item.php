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
require __DIR__ . '/../class/Thumb.php';
require __DIR__ . '/../class/Like.php';
require __DIR__ . '/../class/Cascade.php';

use XoopsModules\Nkfish_tab\Item;
use XoopsModules\Nkfish_tab\Rules;
use XoopsModules\Nkfish_tab\Storage;
use XoopsModules\Nkfish_tab\Thumb;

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

// ---- applyThumb：截圖等待標記 thumb_wait／thumb_tries（假資料庫，不連 MySQL、不連外網）----
$fakeDb = new class {
    public $rows = [];

    public function prefix($n) { return 'x_' . $n; }
    public function escape($v) { return addslashes((string) $v); }
    public function getAffectedRows() { return 1; }
    private function idOf($sql) { return preg_match('/`item_id` = (\d+)/', $sql, $m) ? (int) $m[1] : 0; }
    public function queryF($sql)
    {
        $id = $this->idOf($sql);
        if (strpos($sql, 'UPDATE') === 0) {
            if (!isset($this->rows[$id])) {
                return false;
            }
            $a = strpos($sql, ' SET ') + 5;
            $set = substr($sql, $a, strrpos($sql, ' WHERE ') - $a);
            preg_match_all("/`(\\w+)` = ('(?:[^'\\\\]|\\\\.)*'|\\d+)/", $set, $m, PREG_SET_ORDER);
            foreach ($m as $kv) {
                $v = $kv[2];
                $this->rows[$id][$kv[1]] = $v[0] === "'" ? stripslashes(substr($v, 1, -1)) : (int) $v;
            }
            return true;
        }
        if (strpos($sql, 'DELETE') === 0) {
            unset($this->rows[$id]);
            return true;
        }
        return isset($this->rows[$id]) ? [$this->rows[$id]] : [];
    }
    public function fetchArray(&$res) { return is_array($res) && $res ? array_shift($res) : false; }
};
$GLOBALS['xoopsDB'] = $fakeDb;
$tbase = rtrim(str_replace('\\', '/', sys_get_temp_dir()), '/') . '/nkt_item_wait_' . bin2hex(random_bytes(4));
mkdir($tbase, 0775, true);
Storage::useRoot($tbase . '/nkfish_tab');
$png1 = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
$pendingHdr = ['status' => 307, 'headers' => ['location' => 'https://s0.wp.com/mshots/v1/default']];
$shotKey = static fn(string $u): string => 's.wordpress.com/mshots/v1/' . rawurlencode($u) . '?w=600&h=450';
$web = [];
$sleeps = [];
Thumb::$resolver = static fn($h) => ['93.184.216.34'];
Thumb::$fetcher = static function ($url, $ip, $hostHeader, $maxBytes, $timeout = 5, $peer = '') use (&$web) {
    $path = parse_url($url, PHP_URL_PATH) . (($q = parse_url($url, PHP_URL_QUERY)) ? '?' . $q : '');
    $r = $web[$hostHeader . $path] ?? ['status' => 404];

    return $r + ['status' => 200, 'headers' => [], 'body' => '', 'timed_out' => false, 'too_large' => false];
};
Thumb::$sleeper = static function ($s) use (&$sleeps) { $sleeps[] = $s; };
Thumb::$shotEnabled = true;
$pageHtml = ['body' => '<html><head></head><body>x</body></html>'];
$mkRow = static fn(string $url, string $name = '', string $src = '', int $wait = 0, int $tries = 0): array => [
    'type' => 'link', 'url' => $url, 'display_style' => 'image_card', 'thumb_name' => $name, 'thumb_source' => $src, 'thumb_wait' => $wait, 'thumb_tries' => $tries,
];
$newRow = static function (array $row) use ($fakeDb): int {
    static $n = 100;
    $id = ++$n;
    $row['item_id'] = $id;
    $row['file_name'] = '';
    $fakeDb->rows[$id] = $row;

    return $id;
};
$inFor = static fn(string $url): array => ['type' => 'link', 'url' => $url, 'display_style' => 'image_card'];

// 等待：截圖一律佔位、小圖示成功 -> waiting、有小圖示照存
$web = ['a.example/' => $pageHtml, 'a.example/favicon.ico' => ['body' => $png1], $shotKey('https://a.example/') => $pendingHdr];
$id = $newRow($mkRow(''));
$code = Item::applyThumb($id, null, $inFor('https://a.example/'), null, false, false);
$row = $fakeDb->rows[$id];
check('applyThumb 等待：回傳 waiting', 'waiting', $code);
check('applyThumb 等待：thumb_wait 約等於現在', true, $row['thumb_wait'] > 0 && abs($row['thumb_wait'] - time()) <= 5);
check('applyThumb 等待：thumb_tries 等於 capture 回報的請求次數（單筆存檔 1 次加最多 3 次重試）', true, $row['thumb_tries'] >= 1 && $row['thumb_tries'] <= 4);
check('applyThumb 等待：單筆存檔的睡眠只走替身', true, count($sleeps) === $row['thumb_tries'] - 1);
check('applyThumb 等待：小圖示照常存成 auto 縮圖', true, $row['thumb_source'] === 'auto' && Rules::isThumbName($row['thumb_name']) && is_file(Storage::thumbDir() . '/' . $row['thumb_name']));
$waitName = $row['thumb_name'];

// 批次用的 capture($url, false)：只請求一次、不睡
$sleeps = [];
$cap = Thumb::capture('https://a.example/', false);
check('capture 批次：waiting、tries=1、沒睡', [true, 1, []], [$cap['waiting'], $cap['tries'], $sleeps]);
Item::deleteThumb($cap['name']);

// 清除 1：手動上傳
$tmpPng = $tbase . '/up.png';
file_put_contents($tmpPng, $png1);
$prep = Item::prepareThumb(['name' => 'u.png', 'tmp_name' => $tmpPng, 'size' => strlen($png1), 'error' => UPLOAD_ERR_OK], static fn($t) => is_file($t));
check('手動上傳前置檢查通過', true, $prep['ok'] && !$prep['none']);
$code = Item::applyThumb($id, $fakeDb->rows[$id], $inFor('https://a.example/'), $prep, false, false);
check('清除（手動上傳）：manual、兩欄 0、來源 manual', ['manual', 0, 0, 'manual'], [$code, $fakeDb->rows[$id]['thumb_wait'], $fakeDb->rows[$id]['thumb_tries'], $fakeDb->rows[$id]['thumb_source']]);
Item::deleteThumb($fakeDb->rows[$id]['thumb_name']);

// 清除 2：移除縮圖
$id2 = $newRow($mkRow('https://a.example/', $waitName, 'auto', 1700000000, 2));
$code = Item::applyThumb($id2, $fakeDb->rows[$id2], $inFor('https://a.example/'), null, false, true);
check('清除（移除縮圖）：cleared、兩欄 0、縮圖欄空', ['cleared', 0, 0, ''], [$code, $fakeDb->rows[$id2]['thumb_wait'], $fakeDb->rows[$id2]['thumb_tries'], $fakeDb->rows[$id2]['thumb_name']]);

// 清除 3：網址變更，新結果不在等待（截圖 403、小圖示成功）
$web['b.example/'] = $pageHtml;
$web['b.example/favicon.ico'] = ['body' => $png1];
$web[$shotKey('https://b.example/')] = ['status' => 403];
$id3 = $newRow($mkRow('https://a.example/', '', '', 1700000000, 2));
$code = Item::applyThumb($id3, $fakeDb->rows[$id3], $inFor('https://b.example/'), null, false, false);
check('清除（網址變更，新結果不在等待）：captured、兩欄 0', ['captured', 0, 0], [$code, $fakeDb->rows[$id3]['thumb_wait'], $fakeDb->rows[$id3]['thumb_tries']]);
Item::deleteThumb($fakeDb->rows[$id3]['thumb_name']);
// 網址變更且新結果失敗
$web['c.example/'] = $pageHtml;
$web[$shotKey('https://c.example/')] = ['status' => 403];
$id4 = $newRow($mkRow('https://a.example/', '', '', 1700000000, 2));
$code = Item::applyThumb($id4, $fakeDb->rows[$id4], $inFor('https://c.example/'), null, false, false);
check('清除（網址變更，新結果失敗）：capture_failed、兩欄 0', ['capture_failed', 0, 0], [$code, $fakeDb->rows[$id4]['thumb_wait'], $fakeDb->rows[$id4]['thumb_tries']]);
// 網址變更後仍在等待：以新結果為準
$id5 = $newRow($mkRow('https://c.example/', '', '', 1600000000, 9));
$code = Item::applyThumb($id5, $fakeDb->rows[$id5], $inFor('https://a.example/'), null, false, false);
check('網址變更後仍等待：waiting、thumb_wait 為新時間、tries 以新結果為準', ['waiting', true, true], [$code, $fakeDb->rows[$id5]['thumb_wait'] > 1600000000, $fakeDb->rows[$id5]['thumb_tries'] !== 9]);
Item::deleteThumb($fakeDb->rows[$id5]['thumb_name']);
// 截圖產生中且沒有小圖示：仍記等待
unset($web['a.example/favicon.ico']);
$id6 = $newRow($mkRow(''));
$code = Item::applyThumb($id6, null, $inFor('https://a.example/'), null, false, false);
check('截圖產生中且無小圖示：waiting、有等待標記、無縮圖', ['waiting', true, ''], [$code, $fakeDb->rows[$id6]['thumb_wait'] > 0, $fakeDb->rows[$id6]['thumb_name']]);

// 清除 5：等待中的連結改成檔案（沒有縮圖）：兩欄為 0
$id8 = $newRow($mkRow('https://a.example/', '', '', 1700000000, 3));
$code = Item::applyThumb($id8, $fakeDb->rows[$id8], ['type' => 'file', 'url' => '', 'display_style' => 'text'], null, false, false);
check('清除（連結改檔案、無縮圖）：none、兩欄 0', ['none', 0, 0], [$code, $fakeDb->rows[$id8]['thumb_wait'], $fakeDb->rows[$id8]['thumb_tries']]);

// 清除 4：刪除項目（整列刪除，標記隨列消失）
$id7 = $newRow($mkRow('https://a.example/', '', '', 1700000000, 2));
check('刪除前有等待標記', 1700000000, $fakeDb->rows[$id7]['thumb_wait']);
check('刪除項目：destroy 成功且整列消失', [true, false], [Item::destroy($id7), isset($fakeDb->rows[$id7])]);

Storage::removeAt($tbase . '/nkfish_tab');
@rmdir($tbase);
Storage::useRoot(null);
Thumb::$resolver = null;
Thumb::$fetcher = null;
Thumb::$sleeper = null;
Thumb::$shotEnabled = null;
unset($GLOBALS['xoopsDB']);

echo "pass=$pass fail=$fail\n";
exit($fail ? 1 : 0);
