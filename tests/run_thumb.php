<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
// CLI 測試：php nkfish_tab/tests/run_thumb.php
require __DIR__ . '/../class/Rules.php';
require __DIR__ . '/../class/Storage.php';
require __DIR__ . '/../class/Thumb.php';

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

$hasGd = function_exists('imagecreatefromstring');

// resolveUrl 表
$base = 'https://example.org/dir/sub/page.html?x=1#top';
foreach ([
    ['/a', 'https://example.org/a'],
    ['a', 'https://example.org/dir/sub/a'],
    ['../a', 'https://example.org/dir/a'],
    ['./a', 'https://example.org/dir/sub/a'],
    ['../../../a', 'https://example.org/a'],
    ['//cdn.example.net/a.png', 'https://cdn.example.net/a.png'],
    ['http://other.org/x.png', 'http://other.org/x.png'],
    ['a.png?v=2#f', 'https://example.org/dir/sub/a.png?v=2#f'],
    ['/a/../b/./c.png', 'https://example.org/b/c.png'],
    ['?q=2', 'https://example.org/dir/sub/page.html?q=2'],
    ['', ''],
] as [$ref, $e]) {
    check('resolve ' . $ref, $e, Thumb::resolveUrl($base, $ref));
}
check('resolve bad base', '', Thumb::resolveUrl('not a url', 'a.png'));
check('resolve port', 'http://example.org:8080/a.png', Thumb::resolveUrl('http://example.org:8080/x/y', '/a.png'));
check('resolve root base', 'https://example.org/a.png', Thumb::resolveUrl('https://example.org', 'a.png'));

// candidates：順序
$html = '<html><head><meta charset="utf-8"><title>工具</title>'
    . '<link rel="icon" href="/fav.png"><link rel="apple-touch-icon" href="https://example.org/touch.png">'
    . '</head><body></body></html>';
check('order no og', ['https://example.org/touch.png', 'https://example.org/fav.png', 'https://example.org/favicon.ico'],
    Thumb::candidates($html, 'https://example.org/tool'));

$html = '<head><link rel="Shortcut ICON" href="s.ico"><link rel="apple-touch-icon-precomposed" href="p.png">'
    . '<meta name="twitter:image" content="/tw.png"><meta property="og:image" content="/img/cover.png"></head>';
check('order full', [
    'https://example.org/img/cover.png', 'https://example.org/tw.png', 'https://example.org/p.png',
    'https://example.org/s.ico', 'https://example.org/favicon.ico',
], Thumb::candidates($html, 'https://example.org/tool'));

check('og variants', ['https://example.org/a.png', 'https://example.org/b.png', 'https://example.org/favicon.ico'],
    Thumb::candidates('<meta property="og:image:secure_url" content="a.png"><meta property="twitter:image:src" content="b.png">', 'https://example.org/'));

// 危險協定丟棄、重複去除
$html = '<meta property="og:image" content="javascript:alert(1)"><meta property="og:image" content="data:image/png;base64,AAAA">'
    . '<link rel="icon" href="/favicon.ico"><link rel="icon" href="/favicon.ico"><meta name="twitter:image" content="ftp://x/y.png">';
check('drop bad schemes + dedupe', ['https://example.org/favicon.ico'], Thumb::candidates($html, 'https://example.org/p'));

check('empty html', ['http://example.org:81/favicon.ico'], Thumb::candidates('', 'http://example.org:81/a/b'));
check('bad page url', [], Thumb::candidates('<meta property="og:image" content="/a.png">', 'nonsense'));
check('chinese html parses', ['https://example.org/圖.png', 'https://example.org/favicon.ico'],
    Thumb::candidates('<html><head><title>中文標題</title><meta property="og:image" content="/圖.png"></head></html>', 'https://example.org/'));
$big = '<meta property="og:image" content="/early.png">' . str_repeat(' ', 600000) . '<meta name="twitter:image" content="/late.png">';
check('html truncated 512KB', ['https://example.org/early.png', 'https://example.org/favicon.ico'], Thumb::candidates($big, 'https://example.org/'));

// detectImage
$png1 = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
$gif1 = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
check('detect png', ['ext' => 'png', 'mime' => 'image/png'], Thumb::detectImage($png1));
check('detect gif', ['ext' => 'gif', 'mime' => 'image/gif'], Thumb::detectImage($gif1));
check('detect svg', null, Thumb::detectImage('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'));
check('detect svg xml', null, Thumb::detectImage("<?xml version=\"1.0\"?>\n<svg></svg>"));
check('detect svg bom', null, Thumb::detectImage("\xEF\xBB\xBF  <svg></svg>"));
check('detect garbage', null, Thumb::detectImage('hello world, not an image'));
check('detect empty', null, Thumb::detectImage(''));
check('detect html', null, Thumb::detectImage('<html><body>x</body></html>'));
$ico = "\x00\x00\x01\x00\x01\x00\x01\x01\x00\x00\x01\x00\x20\x00\x30\x00\x00\x00\x16\x00\x00\x00"
    . "\x28\x00\x00\x00\x01\x00\x00\x00\x02\x00\x00\x00\x01\x00\x20\x00\x00\x00\x00\x00\x08\x00\x00\x00"
    . str_repeat("\x00", 16) . "\xFF\x00\x00\xFF\x00\x00\x00\x00";
$d = Thumb::detectImage($ico);
check('detect ico', true, $d === null || $d['ext'] === 'ico');

if ($hasGd) {
    ob_start();
    $im = imagecreatetruecolor(2, 2);
    imagejpeg($im, null, 80);
    $jpg1 = ob_get_clean();
    check('detect jpeg', ['ext' => 'jpg', 'mime' => 'image/jpeg'], Thumb::detectImage($jpg1));

    // normalize：1000px 寬 PNG 縮到 480
    $im = imagecreatetruecolor(1000, 500);
    imagefill($im, 0, 0, imagecolorallocate($im, 200, 30, 30));
    ob_start();
    imagepng($im);
    $big = ob_get_clean();
    $r = Thumb::normalize($big, Thumb::detectImage($big));
    check('normalize opaque png -> jpg', 'jpg', $r['ext']);
    check('normalize mime', 'image/jpeg', $r['mime']);
    $s = getimagesizefromstring($r['bytes']);
    check('normalize width 480', 480, $s[0]);
    check('normalize height 240', 240, $s[1]);

    // 透明 PNG 保持 PNG
    $im = imagecreatetruecolor(600, 600);
    imagealphablending($im, false);
    imagesavealpha($im, true);
    imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
    ob_start();
    imagepng($im);
    $tp = ob_get_clean();
    $r = Thumb::normalize($tp, Thumb::detectImage($tp));
    check('normalize alpha png stays png', 'png', $r['ext']);
    check('normalize alpha width', 480, getimagesizefromstring($r['bytes'])[0]);

    // 小圖不放大
    $r = Thumb::normalize($jpg1, Thumb::detectImage($jpg1));
    check('normalize small keeps size', 2, getimagesizefromstring($r['bytes'])[0]);

    // 解碼失敗退回原樣
    $broken = "\x89PNG\r\n\x1a\n" . 'garbage';
    $r = Thumb::normalize($broken, ['ext' => 'png', 'mime' => 'image/png']);
    check('normalize decode fail returns original', $broken, $r['bytes']);
} else {
    echo "SKIP: GD 未載入，略過 GD 相關測試\n";
}

// ICO 原樣回傳
$r = Thumb::normalize($ico, ['ext' => 'ico', 'mime' => 'image/x-icon']);
check('normalize ico untouched', [$ico, 'ico', 'image/x-icon'], [$r['bytes'], $r['ext'], $r['mime']]);

// 關閉 GD 的退回路徑
Thumb::$useGd = false;
$r = Thumb::normalize($png1, ['ext' => 'png', 'mime' => 'image/png']);
check('gd off returns original bytes', $png1, $r['bytes']);
check('gd off ext', 'png', $r['ext']);
check('gd off mime', 'image/png', $r['mime']);
Thumb::$useGd = true;

// ---- capture：假 resolver / fetcher ----
use XoopsModules\Nkfish_tab\Storage;

$tmpRoot = sys_get_temp_dir() . '/nkfish_thumb_test_' . bin2hex(random_bytes(4));
Storage::useRoot($tmpRoot);
$calls = [];
$table = [];
$dnsMap = ['example.org' => ['93.184.216.34'], 'internal.example' => ['10.0.0.5'], 'cdn.example.org' => ['93.184.216.35']];
Thumb::$resolver = function ($host) use (&$dnsMap) {
    return $dnsMap[$host] ?? [];
};
Thumb::$fetcher = function ($url, $ip, $hostHeader, $maxBytes, $timeout = 5, $peer = '') use (&$calls, &$table) {
    $calls[] = ['url' => $url, 'ip' => $ip, 'host' => $hostHeader, 'max' => $maxBytes];
    // 表以「主機 + 路徑」為 key（連線網址的主機是已釘選的 IP，改用 Host 標頭還原）
    $path = parse_url($url, PHP_URL_PATH) . (($q = parse_url($url, PHP_URL_QUERY)) ? '?' . $q : '');
    $key = $hostHeader . $path;
    $r = $table[$key] ?? ['status' => 404, 'headers' => [], 'body' => ''];
    if (isset($r['seq'])) { // 依序回應：最後一筆重複使用
        $r = count($table[$key]['seq']) > 1 ? array_shift($table[$key]['seq']) : $table[$key]['seq'][0];
    }
    return $r +['status' => 200, 'headers' => [], 'body' => '', 'timed_out' => false, 'too_large' => false];
};
// 既有擷取情境不涉及外部截圖：關閉截圖步驟，讓既有斷言語意不變（截圖另有專屬情境）
Thumb::$shotEnabled = false;
$resetCalls = function () use (&$calls) {
    $calls = [];
};
$html = function ($metaTags) {
    return '<html><head>' . $metaTags . '</head><body>x</body></html>';
};

// 直接 IP 被拒，fetcher 未呼叫
$resetCalls();
$r = Thumb::capture('http://192.168.1.10/');
check('capture private ip reason', 'blocked_address', $r['reason']);
check('capture private ip not ok', false, $r['ok']);
check('capture private ip no fetch', 0, count($calls));

// 非 http/https
$resetCalls();
check('capture ftp refused', 'blocked_address', Thumb::capture('ftp://example.org/x')['reason']);
check('capture file refused', 'blocked_address', Thumb::capture('file:///etc/passwd')['reason']);
check('capture javascript refused', 'blocked_address', Thumb::capture('javascript:alert(1)')['reason']);
check('capture scheme-less refused', 'blocked_address', Thumb::capture('example.org/x')['reason']);
check('capture scheme refused no fetch', 0, count($calls));

// 域名解析到內網
$resetCalls();
$r = Thumb::capture('http://internal.example/');
check('capture dns->10.0.0.5 refused', 'blocked_address', $r['reason']);
check('capture dns->10.0.0.5 no fetch', 0, count($calls));

// 解析失敗（無位址）算失敗
$resetCalls();
check('capture unresolvable refused', 'blocked_address', Thumb::capture('http://nowhere.invalid/')['reason']);
check('capture unresolvable no fetch', 0, count($calls));

// 多筆位址中任一內網即拒
$dnsMap['mixed.example'] = ['93.184.216.34', '127.0.0.1'];
$resetCalls();
check('capture mixed addrs refused', 'blocked_address', Thumb::capture('http://mixed.example/')['reason']);
check('capture mixed addrs no fetch', 0, count($calls));

// 轉址到 127.0.0.1：第二跳不被 fetch（只有 example.org 的請求）
$table = [
    'example.org/go' => ['status' => 302, 'headers' => ['location' => 'http://127.0.0.1/admin']],
    'example.org/favicon.ico' => ['status' => 302, 'headers' => ['location' => 'http://127.0.0.1/admin']],
];
$resetCalls();
$r = Thumb::capture('https://example.org/go');
check('redirect to loopback refused', 'blocked_address', $r['reason']);
$bad = array_filter($calls, function ($c) {
    return strpos($c['url'], '127.0.0.1') !== false || $c['ip'] === '127.0.0.1';
});
check('redirect to loopback never fetched', 0, count($bad));

// 釘選 IP 與 Host 標頭
$table = ['example.org:8080/p' => ['status' => 200, 'body' => $html('')]];
$resetCalls();
Thumb::capture('http://example.org:8080/p');
check('pinned ip used', '93.184.216.34', $calls[0]['ip'] ?? '');
check('connect url uses ip', 'http://93.184.216.34:8080/p', $calls[0]['url'] ?? '');
check('host header has port', 'example.org:8080', $calls[0]['host'] ?? '');
check('page max 512KB', Thumb::MAX_HTML, $calls[0]['max'] ?? 0);
$dnsMap['v6.example'] = ['2001:4860:4860::8888'];
$table = [];
$resetCalls();
Thumb::capture('https://v6.example/');
check('ipv6 bracketed connect url', 'https://[2001:4860:4860::8888]/', $calls[0]['url'] ?? '');
check('ipv6 host header is hostname', 'v6.example', $calls[0]['host'] ?? '');

// 連續 4 次轉址 → too_many_redirects
$table = [
    'example.org/r0' => ['status' => 301, 'headers' => ['location' => '/r1']],
    'example.org/r1' => ['status' => 302, 'headers' => ['location' => '/r2']],
    'example.org/r2' => ['status' => 307, 'headers' => ['location' => '/r3']],
    'example.org/r3' => ['status' => 308, 'headers' => ['location' => '/r4']],
    'example.org/r4' => ['status' => 200, 'body' => $html('')],
    'example.org/favicon.ico' => ['status' => 302, 'headers' => ['location' => '/favicon.ico']],
];
$resetCalls();
$r = Thumb::capture('http://example.org/r0');
check('4 redirects too_many_redirects', 'too_many_redirects', $r['reason']);
check('4 redirects: r4 never fetched', false, (bool) array_filter($calls, function ($c) {
    return substr($c['url'], -3) === '/r4';
}));

// 3 次轉址仍可成功（用 og:image 指到 PNG）
$png = $png1;
$table = [
    'example.org/a' => ['status' => 301, 'headers' => ['location' => '/b']],
    'example.org/b' => ['status' => 302, 'headers' => ['location' => '/c']],
    'example.org/c' => ['status' => 303, 'headers' => ['location' => '/d']],
    'example.org/d' => ['status' => 200, 'body' => $html('<meta property="og:image" content="/img.png">')],
    'example.org/img.png' => ['status' => 200, 'body' => $png],
];
$r = Thumb::capture('http://example.org/a');
check('3 redirects ok', true, $r['ok']);
check('3 redirects name format', true, \XoopsModules\Nkfish_tab\Rules::isThumbName($r['name']));
check('3 redirects reason empty', '', $r['reason']);
check('3 redirects file written', true, is_file(Storage::thumbDir() . '/' . $r['name']));

// SVG（宣稱 image/png）被跳過，改用下一個候選 PNG；檔案真的寫出
$svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';
$table = [
    'example.org/page' => ['status' => 200, 'body' => $html(
        '<meta property="og:image" content="/cover.png"><link rel="icon" href="https://cdn.example.org/ok.png">'
    )],
    'example.org/cover.png' => ['status' => 200, 'headers' => ['content-type' => 'image/png'], 'body' => $svg],
    'cdn.example.org/ok.png' => ['status' => 200, 'body' => $png1],
];
$resetCalls();
$r = Thumb::capture('https://example.org/page');
check('svg skipped, next candidate ok', true, $r['ok']);
$file = Storage::thumbDir() . '/' . $r['name'];
check('svg skip: file exists', true, is_file($file));
check('svg skip: file is real image', true, is_file($file) && Thumb::detectImage((string) file_get_contents($file)) !== null);
check('svg skip: content has no <svg', false, is_file($file) && stripos((string) file_get_contents($file), '<svg') !== false);
check('svg skip: cdn host pinned', true, (bool) array_filter($calls, function ($c) {
    return $c['host'] === 'cdn.example.org' && $c['ip'] === '93.184.216.35';
}));

// 全部候選都不是圖片 → not_image
$table = [
    'example.org/page' => ['status' => 200, 'body' => $html('<meta property="og:image" content="/cover.png">')],
    'example.org/cover.png' => ['status' => 200, 'body' => $svg],
    'example.org/favicon.ico' => ['status' => 200, 'body' => '<html>not an image</html>'],
];
check('all candidates fail -> not_image', 'not_image', Thumb::capture('https://example.org/page')['reason']);

// 沒有任何可用圖（頁面 200、無 meta、favicon 404）→ 最後原因為 not_image（404 的圖片）
$table = ['example.org/page' => ['status' => 200, 'body' => $html('')]];
check('only favicon 404 -> not_image', 'not_image', Thumb::capture('https://example.org/page')['reason']);

// 圖片 too_large 換下一個候選；全部 too_large 回 too_large
$table = [
    'example.org/page' => ['status' => 200, 'body' => $html('<meta property="og:image" content="/huge.png">')],
    'example.org/huge.png' => ['status' => 200, 'body' => 'x', 'too_large' => true],
    'example.org/favicon.ico' => ['status' => 200, 'body' => 'x', 'too_large' => true],
];
$resetCalls();
check('image too_large', 'too_large', Thumb::capture('https://example.org/page')['reason']);
check('image max 2MB passed to fetcher', Thumb::MAX_IMAGE, $calls[1]['max'] ?? 0);
$table['example.org/favicon.ico'] = ['status' => 200, 'body' => $png1];
$r = Thumb::capture('https://example.org/page');
check('too_large candidate then next ok', true, $r['ok']);

// 頁面 too_large 只截斷不算失敗
$table = [
    'example.org/page' => ['status' => 200, 'too_large' => true, 'body' => $html('<meta property="og:image" content="/c.png">')],
    'example.org/c.png' => ['status' => 200, 'body' => $png1],
];
check('page truncated still ok', true, Thumb::capture('https://example.org/page')['ok']);

// 頁面抓失敗（404）仍嘗試 /favicon.ico
$table = [
    'example.org/gone' => ['status' => 404],
    'example.org/favicon.ico' => ['status' => 200, 'body' => $png1],
];
check('page 404 falls back to favicon', true, Thumb::capture('https://example.org/gone')['ok']);

// 逾時
$table = ['example.org/slow' => ['status' => 0, 'timed_out' => true], 'example.org/favicon.ico' => ['status' => 0, 'timed_out' => true]];
check('timed_out -> timeout', 'timeout', Thumb::capture('https://example.org/slow')['reason']);

// 寫入失敗：縮圖目錄位置被檔案佔住
Storage::useRoot($tmpRoot . '/blocker');
@mkdir($tmpRoot, 0775, true);
file_put_contents($tmpRoot . '/blocker', 'x');
$table = ['example.org/gone' => ['status' => 404], 'example.org/favicon.ico' => ['status' => 200, 'body' => $png1]];
check('write failure -> write_failed', 'write_failed', Thumb::capture('https://example.org/gone')['reason']);
Storage::useRoot($tmpRoot);

// ---- 轉址後以最終網址解析 ----
$dnsMap['school.example'] = ['93.184.216.40'];
$dnsMap['www.school.example'] = ['93.184.216.41'];
$png1 = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
$table = [
    'school.example/' => ['status' => 302, 'headers' => ['location' => 'https://www.school.example/portal/index.php']],
    'www.school.example/portal/index.php' => ['body' => '<html><head><link rel="icon" href="images/fav.png"></head></html>'],
];
$resetCalls();
Thumb::capture('http://school.example/');
$imgCalls = array_values(array_filter($calls, function ($c) {
    return strpos($c['url'], 'index.php') === false && parse_url($c['url'], PHP_URL_PATH) !== '/';
}));
check('redirect: first image url from final url', 'https://www.school.example/portal/images/fav.png', ($imgCalls[0]['host'] ?? '') !== '' ? 'https://' . $imgCalls[0]['host'] . parse_url($imgCalls[0]['url'], PHP_URL_PATH) : '');
$last = end($calls);
check('redirect: last candidate is favicon.ico of final host', 'www.school.example/favicon.ico', ($last['host'] ?? '') . parse_url($last['url'], PHP_URL_PATH));
$table['www.school.example/portal/images/fav.png'] = ['body' => $png1];
$resetCalls();
$r = Thumb::capture('http://school.example/');
check('redirect: capture ok with fav.png', true, $r['ok']);
if (!empty($r['name'])) {
    @unlink(Storage::thumbDir() . '/' . $r['name']);
}

// ---- 像素上限 ----
$hdr = function ($w, $h) {
    $ihdr = pack('N', $w) . pack('N', $h) . hex2bin('0802000000');
    return hex2bin('89504e470d0a1a0a') . pack('N', 13) . 'IHDR' . $ihdr . pack('N', crc32('IHDR' . $ihdr));
};
check('MAX_PIXELS const', 25000000, Thumb::MAX_PIXELS);
check('detectImage 20000x20000 -> null', null, Thumb::detectImage($hdr(20000, 20000)));
check('detectImage 4000x4000 ok', ['ext' => 'png', 'mime' => 'image/png'], Thumb::detectImage($hdr(4000, 4000)));
check('normalize oversized returns original bytes', $hdr(20000, 20000), Thumb::normalize($hdr(20000, 20000), ['ext' => 'png', 'mime' => 'image/png'])['bytes']);

// reason 只能是允許值
$allowed = ['', 'blocked_address', 'too_many_redirects', 'timeout', 'too_large', 'no_candidate', 'not_image', 'write_failed'];
check('reason in allowed set', true, in_array(Thumb::capture('http://10.1.1.1/')['reason'], $allowed, true));

// ---- pageTitle ----
check('title og first', 'OG 標題', Thumb::pageTitle('<head><title>普通標題</title><meta property="og:title" content="OG 標題"></head>'));
check('title og reversed attrs', 'OG 標題', Thumb::pageTitle('<meta content="OG 標題" property="og:title"><title>普通</title>'));
check('title og via name attr', 'N', Thumb::pageTitle("<meta name='og:title' content='N'>"));
check('title only title', '只有 title', Thumb::pageTitle('<html><head><TITLE>只有 title</TITLE></head></html>'));
check('title none', '', Thumb::pageTitle('<html><head></head><body>x</body></html>'));
check('title empty html', '', Thumb::pageTitle(''));
check('title empty og falls to title', 'T', Thumb::pageTitle('<meta property="og:title" content="  "><title>T</title>'));
check('title entity amp', 'A & B "C"', Thumb::pageTitle('<title>A &amp; B &quot;C&quot;</title>'));
check('title og entity', "Tom's <x>", Thumb::pageTitle('<meta property="og:title" content="Tom&#39;s &lt;x&gt;">'));
check('title collapse ws', 'a b c', Thumb::pageTitle("<title>\n  a \t b\r\n c  </title>"));
check('title truncate 200', str_repeat('字', 200), Thumb::pageTitle('<title>' . str_repeat('字', 250) . '</title>'));
check('title exactly 200 kept', str_repeat('a', 200), Thumb::pageTitle('<title>' . str_repeat('a', 200) . '</title>'));

// 非 UTF-8 網頁：只依宣告的編碼轉換；沒宣告或宣告不支援回空字串
if (function_exists('mb_convert_encoding')) {
    $enc = static function (string $s, string $to): string {
        return (string) mb_convert_encoding($s, $to, 'UTF-8');
    };
    check('title windows-1252 declared', 'Café', Thumb::pageTitle('<meta charset="windows-1252"><title>' . $enc('Café', 'Windows-1252') . '</title>'));
    check('title iso-8859-1 http-equiv', 'Café', Thumb::pageTitle('<meta http-equiv="Content-Type" content="text/html; charset=ISO-8859-1"><title>' . $enc('Café', 'Windows-1252') . '</title>'));
    check('title gbk declared', '简体中文标题', Thumb::pageTitle('<meta charset="gbk"><title>' . $enc('简体中文标题', 'CP936') . '</title>'));
    check('title gb2312 declared', '简体中文标题', Thumb::pageTitle('<meta charset=gb2312><title>' . $enc('简体中文标题', 'CP936') . '</title>'));
    check('title big5 declared', '繁體中文標題', Thumb::pageTitle('<meta charset="big5"><title>' . $enc('繁體中文標題', 'BIG5') . '</title>'));
    check('title big5 http-equiv og', '繁體標題', Thumb::pageTitle('<meta http-equiv="Content-Type" content="text/html; charset=big5"><meta property="og:title" content="' . $enc('繁體標題', 'BIG5') . '">'));
    check('title shift_jis declared', '日本語', Thumb::pageTitle('<meta charset="shift_jis"><title>' . $enc('日本語', 'SJIS') . '</title>'));
    check('title euc-kr declared', '한국어', Thumb::pageTitle('<meta charset="euc-kr"><title>' . $enc('한국어', 'UHC') . '</title>'));
    check('title non-utf8 no declaration', '', Thumb::pageTitle('<title>' . $enc('繁體中文標題', 'BIG5') . '</title>'));
    check('title non-utf8 unknown charset', '', Thumb::pageTitle('<meta charset="x-no-such-charset"><title>' . $enc('繁體中文標題', 'BIG5') . '</title>'));
    check('title non-utf8 utf-8 declared but invalid', '', Thumb::pageTitle('<meta charset="utf-8"><title>' . $enc('繁體中文標題', 'BIG5') . '</title>'));
    check('title utf8 content ignores wrong declaration', '繁體標題', Thumb::pageTitle('<meta charset="big5"><title>繁體標題</title>'));
}

// capture 回傳 title（注入抓取器）
$table = [
    'example.org/t' => ['status' => 200, 'body' => $html('<title>首頁 &amp; 公告</title><meta property="og:image" content="/i.png">')],
    'example.org/i.png' => ['status' => 200, 'body' => $png1],
];
$r = Thumb::capture('https://example.org/t');
check('capture returns title', '首頁 & 公告', $r['title'] ?? null);
check('capture title keeps other keys', true, $r['ok'] && array_key_exists('name', $r) && $r['reason'] === '');
if (!empty($r['name'])) {
    @unlink(Storage::thumbDir() . '/' . $r['name']);
}
$table = ['example.org/t2' => ['status' => 200, 'body' => $html('<title>失敗仍帶標題</title>')]];
$r = Thumb::capture('https://example.org/t2');
check('capture failure still carries title', ['not_image', '失敗仍帶標題'], [$r['reason'], $r['title']]);
$table = ['example.org/t3' => ['status' => 404]];
check('capture page 404 title empty', '', Thumb::capture('https://example.org/t3')['title']);
check('capture blocked title empty', '', Thumb::capture('http://10.1.1.1/')['title']);

// ---- 外部截圖（mShots）----
Thumb::$shotEnabled = true;
$dnsMap['s.wordpress.com'] = ['192.0.78.13'];
$dnsMap['s0.wp.com'] = ['192.0.78.14'];
$sleeps = [];
Thumb::$sleeper = function ($sec) use (&$sleeps) {
    $sleeps[] = $sec;
};
$shotKey = function ($u) {
    return 's.wordpress.com/mshots/v1/' . rawurlencode($u) . '?w=600&h=450';
};
$shotCalls = function () use (&$calls) {
    return array_values(array_filter($calls, function ($c) {
        return $c['host'] === 's.wordpress.com';
    }));
};
$wpCalls = function () use (&$calls) {
    return array_values(array_filter($calls, function ($c) {
        return $c['host'] === 's0.wp.com';
    }));
};
$jpgShot = $png1;
if ($hasGd) {
    $im = imagecreatetruecolor(600, 450);
    imagefill($im, 0, 0, imagecolorallocate($im, 30, 120, 200));
    ob_start();
    imagejpeg($im, null, 80);
    $jpgShot = ob_get_clean();
}
$pend = ['status' => 307, 'headers' => ['location' => 'https://s0.wp.com/mshots/v1/default']];
$rmName = function ($r) {
    if (!empty($r['name'])) {
        @unlink(Storage::thumbDir() . '/' . $r['name']);
    }
};
$pg = 'https://example.org/shot';
$pageOnly = ['example.org/shot' => ['status' => 200, 'body' => $html('')]];

// 表列 1：200 JPEG → 存截圖、不 waiting、停止（不再請求小圖示）
$table = $pageOnly + [$shotKey($pg) => ['status' => 200, 'body' => $jpgShot], 'example.org/favicon.ico' => ['status' => 200, 'body' => $png1]];
$resetCalls();
$sleeps = [];
$r = Thumb::capture($pg);
check('shot 200: ok', true, $r['ok']);
check('shot 200: not waiting', false, $r['waiting']);
check('shot 200: tries 1', 1, $r['tries']);
check('shot 200: file written', true, !empty($r['name']) && is_file(Storage::thumbDir() . '/' . $r['name']));
check('shot 200: stops before favicon', false, (bool) array_filter($calls, function ($c) {
    return substr($c['url'], -12) === '/favicon.ico';
}));
check('shot 200: no sleep', [], $sleeps);
check('shot 200: one mshots request', 1, count($shotCalls()));
check('shot 200: request url', '/mshots/v1/' . rawurlencode($pg), parse_url($shotCalls()[0]['url'] ?? '', PHP_URL_PATH));
check('shot 200: request query', 'w=600&h=450', parse_url($shotCalls()[0]['url'] ?? '', PHP_URL_QUERY));
check('shot 200: pinned ip', '192.0.78.13', $shotCalls()[0]['ip'] ?? '');
check('shot 200: max 2MB', Thumb::MAX_IMAGE, $shotCalls()[0]['max'] ?? 0);
if ($hasGd && !empty($r['name'])) {
    check('shot 200: stored image is jpeg', 'jpg', pathinfo($r['name'], PATHINFO_EXTENSION));
}
$rmName($r);

// 表列 2＋佔位導向：第一次 307、第二次 200 → 存截圖、sleeper 呼叫一次且為 4、佔位目的網址從未被請求
$table = $pageOnly + [$shotKey($pg) => ['seq' => [$pend, ['status' => 200, 'body' => $jpgShot]]], 'example.org/favicon.ico' => ['status' => 200, 'body' => $png1]];
$resetCalls();
$sleeps = [];
$r = Thumb::capture($pg);
check('shot retry: ok', true, $r['ok']);
check('shot retry: not waiting', false, $r['waiting']);
check('shot retry: tries 2', 2, $r['tries']);
check('shot retry: sleeper once with 4', [4], $sleeps);
check('shot retry: two mshots requests', 2, count($shotCalls()));
check('shot retry: placeholder target never requested', 0, count($wpCalls()));
check('shot retry: no favicon request', false, (bool) array_filter($calls, function ($c) {
    return substr($c['url'], -12) === '/favicon.ico';
}));
$rmName($r);

// 時間真的流逝：sleeper 讓總時限倒數；一直產生中時，睡完 4 秒後至少要剩 5 秒才再等
// 15 秒預算：t≈0 請求→剩 15 等；t≈4 請求→剩 11 等；t≈8 請求→剩 7（<9）停 → 3 次請求、2 次等待
$dlProp = new ReflectionProperty(Thumb::class, 'deadline');
$dlProp->setAccessible(true);
Thumb::$sleeper = function ($sec) use (&$sleeps, $dlProp) {
    $sleeps[] = $sec;
    $dlProp->setValue(null, $dlProp->getValue() - $sec);
};
$table = $pageOnly + [$shotKey($pg) => $pend, 'example.org/favicon.ico' => ['status' => 200, 'body' => $png1]];
$resetCalls();
$sleeps = [];
$r = Thumb::capture($pg);
check('shot budget: two waits', [4, 4], $sleeps);
check('shot budget: three requests', 3, $r['tries']);
check('shot budget: waiting', true, $r['waiting']);
$rmName($r);
Thumb::$sleeper = function ($sec) use (&$sleeps) {
    $sleeps[] = $sec;
};

// 表列 3：一直產生中、時限內重試仍未好 → 小圖示存檔、waiting=true
$table = $pageOnly + [$shotKey($pg) => $pend, 'example.org/favicon.ico' => ['status' => 200, 'body' => $png1]];
$resetCalls();
$sleeps = [];
$r = Thumb::capture($pg);
check('shot pending + icon: ok', true, $r['ok']);
check('shot pending + icon: waiting', true, $r['waiting']);
check('shot pending + icon: tries = 1 + retries', 1 + Thumb::SHOT_MAX_RETRIES, $r['tries']);
check('shot pending + icon: sleeps 4s each', array_fill(0, Thumb::SHOT_MAX_RETRIES, 4), $sleeps);
check('shot pending + icon: placeholder never requested', 0, count($wpCalls()));
check('shot pending + icon: favicon requested', true, (bool) array_filter($calls, function ($c) {
    return substr($c['url'], -12) === '/favicon.ico';
}));
$rmName($r);
// 表列 3（無小圖示）：什麼都沒存、waiting=true
$table = $pageOnly + [$shotKey($pg) => $pend];
$r = Thumb::capture($pg);
check('shot pending no icon: not ok', false, $r['ok']);
check('shot pending no icon: waiting', true, $r['waiting']);
check('shot pending no icon: nothing stored', '', $r['name']);

// 表列 4：403 / 500 / HTML → 退到小圖示、waiting=false
foreach ([['403', ['status' => 403]], ['500', ['status' => 500]], ['html', ['status' => 200, 'body' => '<html>not image</html>']]] as [$label, $resp]) {
    $table = $pageOnly + [$shotKey($pg) => $resp, 'example.org/favicon.ico' => ['status' => 200, 'body' => $png1]];
    $resetCalls();
    $sleeps = [];
    $r = Thumb::capture($pg);
    check("shot {$label}: falls back to icon", true, $r['ok']);
    check("shot {$label}: not waiting", false, $r['waiting']);
    check("shot {$label}: one request, no sleep", [1, []], [count($shotCalls()), $sleeps]);
    $rmName($r);
}
$table = $pageOnly + [$shotKey($pg) => ['status' => 403]];
$r = Thumb::capture($pg);
check('shot 403 no icon: fails with last reason not_image', [false, false, 'not_image'], [$r['ok'], $r['waiting'], $r['reason']]);

// 頁面本身 404（主機仍通過位址檢查）仍會送截圖
$table = ['example.org/shot' => ['status' => 404], $shotKey($pg) => ['status' => 200, 'body' => $jpgShot]];
$r = Thumb::capture($pg);
check('shot after page 404', true, $r['ok'] && !$r['waiting']);
$rmName($r);

// 規格值情境：std.tn.edu.tw/sis/ 沒有 og/twitter、只有 <link rel=icon href=/fav.ico>，截圖服務回 JPEG → 存截圖、/fav.ico 從未被請求
$dnsMap['std.tn.edu.tw'] = ['93.184.216.40'];
$sisUrl = 'https://std.tn.edu.tw/sis/';
$table = [
    'std.tn.edu.tw/sis/' => ['status' => 200, 'body' => $html('<link rel="icon" href="/fav.ico">')],
    $shotKey($sisUrl) => ['status' => 200, 'body' => $jpgShot],
    'std.tn.edu.tw/fav.ico' => ['status' => 200, 'body' => $png1],
];
$resetCalls();
$r = Thumb::capture($sisUrl);
check('spec sis: ok, auto screenshot, not waiting', [true, false, 1], [$r['ok'], $r['waiting'], $r['tries']]);
check('spec sis: stored file is the screenshot', true, !empty($r['name']) && is_file(Storage::thumbDir() . '/' . $r['name'])
    && (!$hasGd || pathinfo($r['name'], PATHINFO_EXTENSION) === 'jpg'));
check('spec sis: one mshots request', 1, count($shotCalls()));
check('spec sis: /fav.ico never requested', false, (bool) array_filter($calls, function ($c) {
    return substr(parse_url($c['url'], PHP_URL_PATH) ?: '', -8) === '/fav.ico';
}));
$rmName($r);
// fetcher 介面拿不到標頭，改驗證：常數含 ThumbFetcher，且真實抓取器（fetchReal，截圖與一般請求共用）送出的就是這個常數
check('spec sis: USER_AGENT contains ThumbFetcher', true, strpos(Thumb::USER_AGENT, 'ThumbFetcher') !== false);
$thumbSrc = (string) file_get_contents(dirname(__DIR__) . '/class/Thumb.php');
check('spec sis: fetchReal sends self::USER_AGENT header', true, (bool) preg_match('/User-Agent:\s*"\s*\.\s*self::USER_AGENT/', $thumbSrc));

// 私人位址（規格值 http://192.168.1.10/intranet/）：不送 s.wordpress.com
$table = [];
$resetCalls();
$r = Thumb::capture('http://192.168.1.10/intranet/');
check('shot private ip: fails', [false, 'blocked_address', false, 0], [$r['ok'], $r['reason'], $r['waiting'], $r['tries']]);
check('shot private ip: no mshots request', 0, count($shotCalls()));
check('shot private ip: nothing fetched at all', 0, count($calls));
$resetCalls();
Thumb::capture('http://internal.example/');
check('shot private dns: nothing fetched at all', 0, count($calls));

// 偏好關閉：不送，小圖示照舊
Thumb::$shotEnabled = false;
$table = $pageOnly + [$shotKey($pg) => ['status' => 200, 'body' => $jpgShot], 'example.org/favicon.ico' => ['status' => 200, 'body' => $png1]];
$resetCalls();
$r = Thumb::capture($pg);
check('shot disabled: icon used', [true, false, 0], [$r['ok'], $r['waiting'], $r['tries']]);
check('shot disabled: no mshots request', 0, count($shotCalls()));
$rmName($r);
Thumb::$shotEnabled = true;

// 批次 capture($url, false)：只請求一次、不 sleep、waiting=true
$table = $pageOnly + [$shotKey($pg) => $pend, 'example.org/favicon.ico' => ['status' => 200, 'body' => $png1]];
$resetCalls();
$sleeps = [];
$r = Thumb::capture($pg, false);
check('batch: one mshots request', 1, count($shotCalls()));
check('batch: no sleeper call', [], $sleeps);
check('batch: waiting true, icon stored', [true, true, 1], [$r['ok'], $r['waiting'], $r['tries']]);
check('batch: placeholder never requested', 0, count($wpCalls()));
$rmName($r);

// 有 og:image：不請求 mShots
$table = [
    'example.org/shot' => ['status' => 200, 'body' => $html('<meta property="og:image" content="/og.png">')],
    'example.org/og.png' => ['status' => 200, 'body' => $png1],
    $shotKey($pg) => ['status' => 200, 'body' => $jpgShot],
];
$resetCalls();
$r = Thumb::capture($pg);
check('og:image present: ok, no mshots', [true, false, 0, 0], [$r['ok'], $r['waiting'], $r['tries'], count($shotCalls())]);
$rmName($r);
// og 失敗（非圖片）才輪到截圖
$table = [
    'example.org/shot' => ['status' => 200, 'body' => $html('<meta property="og:image" content="/og.png">')],
    'example.org/og.png' => ['status' => 200, 'body' => '<html>x</html>'],
    $shotKey($pg) => ['status' => 200, 'body' => $jpgShot],
];
$resetCalls();
$r = Thumb::capture($pg);
check('og fails then mshots used', [true, 1], [$r['ok'], count($shotCalls())]);
$rmName($r);
// 順序：截圖在 twitter:image 之後、apple-touch-icon 之前
$table = [
    'example.org/shot' => ['status' => 200, 'body' => $html('<meta name="twitter:image" content="/tw.png"><link rel="apple-touch-icon" href="/touch.png">')],
    'example.org/tw.png' => ['status' => 404],
    $shotKey($pg) => ['status' => 403],
    'example.org/touch.png' => ['status' => 200, 'body' => $png1],
];
$resetCalls();
$r = Thumb::capture($pg);
$order = array_map(function ($c) {
    return $c['host'] === 's.wordpress.com' ? 'shot' : basename(parse_url($c['url'], PHP_URL_PATH));
}, $calls);
check('shot order: page, twitter, shot, touch', ['shot', 'tw.png', 'shot', 'touch.png'], $order);
$rmName($r);

// 直接呼叫 Thumb::screenshot
$table = [$shotKey($pg) => ['seq' => [$pend, ['status' => 200, 'body' => $jpgShot]]]];
$sleeps = [];
$r = Thumb::screenshot($pg, true);
check('screenshot(): wait success', [true, '', 2, [4]], [$r['ok'], $r['reason'], $r['tries'], $sleeps]);
$rmName($r);
$table = [$shotKey($pg) => $pend];
$sleeps = [];
$r = Thumb::screenshot($pg, false);
check('screenshot(): no wait pending', [false, 'shot_pending', 1, []], [$r['ok'], $r['reason'], $r['tries'], $sleeps]);
$table = [$shotKey($pg) => ['status' => 403]];
check('screenshot(): 403', [false, 'not_image'], [Thumb::screenshot($pg, true)['ok'], Thumb::screenshot($pg, true)['reason']]);
// 位址檢查沿用：s.wordpress.com 解析成私人位址 → 擋下
$dnsMap['s.wordpress.com'] = ['10.0.0.9'];
$r = Thumb::screenshot($pg, true);
check('screenshot(): service host address checked', [false, 'blocked_address'], [$r['ok'], $r['reason']]);
$dnsMap['s.wordpress.com'] = ['192.0.78.13'];

// 截圖服務的「拍不到」失敗圖（2026-11-15 實測下載，mShots 連不到目標時以 200 回傳）：不存檔、改試網站圖示
$failedShot = (string) file_get_contents(__DIR__ . '/fixtures/mshots_failed.jpg');
check('failed shot fixture: sha1 is in SHOT_FAILED_SHA1', true, in_array(sha1($failedShot), Thumb::SHOT_FAILED_SHA1, true));
check('failed shot fixture: 11049 bytes', 11049, strlen($failedShot));
$thumbFiles = function () {
    return count(glob(Storage::thumbDir() . '/*.{jpg,png,gif,webp,ico}', GLOB_BRACE) ?: []);
};
$table = [$shotKey($pg) => ['status' => 200, 'body' => $failedShot]];
$before = $thumbFiles();
$r = Thumb::screenshot($pg, true);
check('failed shot screenshot(): not ok, shot_failed, no name', [false, 'shot_failed', ''], [$r['ok'], $r['reason'], $r['name']]);
check('failed shot screenshot(): no new thumb file', $before, $thumbFiles());
$table = $pageOnly + [$shotKey($pg) => ['status' => 200, 'body' => $failedShot], 'example.org/favicon.ico' => ['status' => 200, 'body' => $png1]];
$resetCalls();
$sleeps = [];
$r = Thumb::capture($pg);
check('failed shot capture: ok via site icon, not waiting', [true, false], [$r['ok'], $r['waiting']]);
check('failed shot capture: favicon requested after the shot', true, (bool) array_filter($calls, function ($c) {
    return substr($c['url'], -12) === '/favicon.ico';
}));
check('failed shot capture: stored file is not the failure image', true, !empty($r['name']) && is_file(Storage::thumbDir() . '/' . $r['name'])
    && sha1((string) file_get_contents(Storage::thumbDir() . '/' . $r['name'])) !== sha1($failedShot) && pathinfo($r['name'], PATHINFO_EXTENSION) !== 'jpg');
$rmName($r);
if ($hasGd) {
    $table = [$shotKey($pg) => ['status' => 200, 'body' => $jpgShot]];
    $r = Thumb::screenshot($pg, true);
    check('normal shot not mistaken for failure image', [true, ''], [$r['ok'], $r['reason']]);
    $rmName($r);
}

Thumb::$sleeper = null;
Thumb::$shotEnabled = null;

// 清理並還原預設實作
foreach (glob($tmpRoot . '/thumbs/{,.}*', GLOB_BRACE) ?: [] as $f) {
    if (is_file($f)) {
        @unlink($f);
    }
}
@rmdir($tmpRoot . '/thumbs');
@unlink($tmpRoot . '/index.html');
@unlink($tmpRoot . '/blocker');
@rmdir($tmpRoot);
Storage::useRoot(null);
Thumb::$resolver = null;
Thumb::$fetcher = null;

// 真實預設實作：連 127.0.0.1 與內網必須被擋（這本身就是要驗的）
$r = Thumb::capture('http://127.0.0.1/');
check('default impl loopback blocked', ['ok' => false, 'name' => '', 'reason' => 'blocked_address', 'title' => '', 'waiting' => false, 'tries' => 0], $r);
check('default impl ipv6 loopback blocked', 'blocked_address', Thumb::capture('http://[::1]/')['reason']);
check('default impl metadata ip blocked', 'blocked_address', Thumb::capture('http://169.254.169.254/latest/meta-data/')['reason']);
check('default impl localhost blocked', 'blocked_address', Thumb::capture('http://localhost/')['reason']);
check('default impl decimal ip blocked', 'blocked_address', Thumb::capture('http://2130706433/')['reason']);

echo "\n通過 {$pass}，失敗 {$fail}\n";
exit($fail > 0 ? 1 : 0);
