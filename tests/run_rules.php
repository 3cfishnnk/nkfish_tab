<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
// CLI 測試：php nkfish_tab/tests/run_rules.php
require __DIR__ . '/../class/Rules.php';

use XoopsModules\Nkfish_tab\Rules;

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

// Example: URL validation
foreach ([
    ['https://www.edu.tw/', true], ['http://example.org/a?b=1', true], ['javascript:alert(1)', false],
    ['ftp://example.org/x', false], ['www.edu.tw', false], ['https:///nohost', false],
    ['  HTTPS://www.edu.tw/ ', true],
] as [$u, $e]) {
    check('url ' . $u, $e, Rules::validUrl($u));
}

// Example: stored names
foreach ([
    ['0123456789abcdef0123456789abcdef.pdf', true], ['0123456789ABCDEF0123456789abcdef.pdf', false],
    ['../secure.php', false], ['0123456789abcdef0123456789abcdef.exe', false],
] as [$n, $e]) {
    check('stored ' . $n, $e, Rules::isStoredName($n));
}
$nn = Rules::newStoredName('PDF');
check('newStoredName matches', true, Rules::isStoredName($nn));
check('newStoredName differs', true, $nn !== Rules::newStoredName('pdf'));

// Example: clamping
foreach ([[5, 5, 10, 10], [0, 1, 0, 1], [150, 99, 2000, 1440], [-3, 1, -5, 1]] as [$a, $ea, $m, $em]) {
    check("attempts $a", $ea, Rules::clampAttempts($a));
    check("minutes $m", $em, Rules::clampMinutes($m));
}
check('clamp non-numeric attempts', 1, Rules::clampAttempts('abc'));
check('clamp non-numeric minutes', 1, Rules::clampMinutes(''));
check('clamp numeric string', 7, Rules::clampAttempts('7'));

// Example: lockout timing (now fixed)
$now = 1800000000;
$L = function ($en, $att, $min, $cnt, $last) use ($now) {
    return Rules::isLocked($en, $att, $min, $cnt, $last, $now);
};
// 1: 4 wrong then 5th wrong -> locked
check('lock 1 before 5th', false, $L(true, 5, 10, 4, $now - 5));
check('lock 1 after 5th', true, $L(true, 5, 10, Rules::nextFailCount(true, 5, 10, 4, $now - 5, $now), $now));
// 2: locked 9 min ago -> refused
check('lock 2', true, $L(true, 5, 10, 5, $now - 9 * 60));
// 3: locked 10 min ago -> passes
check('lock 3', false, $L(true, 5, 10, 5, $now - 10 * 60));
// 4: 3 wrong then correct -> not locked
check('lock 4', false, $L(true, 5, 10, 3, $now - 30));
// 5: attempts 5 -> 3, 4 recorded, wrong attempt -> locked 10 min
check('lock 5 already locked', true, $L(true, 3, 10, 4, $now - 30));
check('lock 5 after wrong', true, $L(true, 3, 10, Rules::nextFailCount(true, 3, 10, 4, $now - 30, $now), $now));
// 6: minutes 10 -> 30, locked 15 min ago -> refused
check('lock 6', true, $L(true, 5, 30, 5, $now - 15 * 60));
// 7: off, 8 wrong, correct -> not refused
check('lock 7', false, $L(false, 5, 10, 8, $now - 5));
// 8: on -> off while locked
check('lock 8', false, $L(false, 5, 10, 5, $now - 5));
// 重新計數：鎖定過期後下一次失敗從 1 起算；未達上限正常 +1
check('afterFail expired restarts', 1, Rules::nextFailCount(true, 5, 10, 5, $now - 11 * 60, $now));
check('afterFail not yet limit', 4, Rules::nextFailCount(true, 5, 10, 3, $now - 5, $now));
check('afterFail first', 1, Rules::nextFailCount(true, 5, 10, 0, 0, $now));
check('restarted count not locked', false, $L(true, 5, 10, 1, $now));

// passHash 指紋
$h1 = password_hash('nk2026', PASSWORD_DEFAULT);
$h2 = password_hash('nk2027', PASSWORD_DEFAULT);
check('passed with fingerprint', true, Rules::hasPassed($h1, Rules::passFingerprint($h1)));
check('old fingerprint after change', false, Rules::hasPassed($h2, Rules::passFingerprint($h1)));
check('no record', false, Rules::hasPassed($h1, null));
check('empty hash null', true, Rules::hasPassed('', null));
check('empty hash any', true, Rules::hasPassed('', 'whatever'));
check('fingerprint is sha256', hash('sha256', $h1), Rules::passFingerprint($h1));

// uploadLimit
check('limit 8M/2M', 2097152, Rules::uploadLimit('8M', '2M'));
check('limit 0/8M', 8388608, Rules::uploadLimit('0', '8M'));
check('limit 0/0', 0, Rules::uploadLimit('0', '0'));
check('limit 1G/512K', 524288, Rules::uploadLimit('1G', '512K'));
check('limit 2G', 2147483648, Rules::uploadLimit('2G', '0'));
check('limit -1/-1', 0, Rules::uploadLimit('-1', '-1'));

// 副檔名
check('extOf upper', 'pdf', Rules::extOf('Report.PDF'));
check('extOf none', '', Rules::extOf('README'));
check('allowed pdf', true, Rules::allowedExt('pdf'));
check('allowed PDF', true, Rules::allowedExt('PDF'));
check('setup.exe not allowed', false, Rules::allowedExt(Rules::extOf('setup.exe')));

// 排序範圍 0–32767
check('clampSort -1', 0, Rules::clampSort(-1));
check('clampSort -32768', 0, Rules::clampSort('-32768'));
check('clampSort 99999', 32767, Rules::clampSort(99999));
check('clampSort 5', 5, Rules::clampSort('5'));
check('clampSort abc', 0, Rules::clampSort('abc'));
check('formatSize 0', '0 B', Rules::formatSize(0));
check('formatSize 1536', '1.5 KB', Rules::formatSize(1536));

// isOversizedPost
check('oversized over', true, Rules::isOversizedPost('POST', [], [], 2097153, 2097152));
check('oversized equal', false, Rules::isOversizedPost('POST', [], [], 2097152, 2097152));
check('oversized post filled', false, Rules::isOversizedPost('POST', ['op' => 'x'], [], 9999999, 2097152));
check('oversized files filled', false, Rules::isOversizedPost('POST', [], ['file' => []], 9999999, 2097152));
check('oversized GET', false, Rules::isOversizedPost('GET', [], [], 9999999, 2097152));
check('oversized lower post', true, Rules::isOversizedPost('post', [], [], 5, 4));
check('oversized unlimited', false, Rules::isOversizedPost('POST', [], [], 9999999, 0));

// Example: value validation（顯示樣式與色票）
foreach ([['text', true], ['button', true], ['card', true], ['image_card', true], ['tile', true],
    ['banner', false], ['', false], ['Card', false], ['card ', false]] as [$v, $e]) {
    check('validStyle ' . $v, $e, Rules::validStyle($v));
}
foreach (Rules::COLORS as $c) {
    check('validColor ' . $c, true, Rules::validColor($c));
}
check('validColor teal', true, Rules::validColor('teal'));
check('validColor 空字串', true, Rules::validColor(''));
check('validColor #ff0000', false, Rules::validColor('#ff0000'));
check('validColor Blue 大小寫敏感', false, Rules::validColor('Blue'));
check('COLORS 八色', 8, count(Rules::COLORS));

// Example: submitted values（規格 Zone management：頁籤列樣式與顏色）＋邊界
foreach ([
    ['topline_fade', 'slate', true, true], ['', '', false, true], ['pill', '', false, true],
    ['underline', 'pink', true, false], ['Folder', '', false, true],
] as [$s, $c, $es, $ec]) {
    check('submitted style ' . $s, $es, Rules::validTabStyle($s));
    check('submitted color ' . $c . ' with ' . $s, $ec, Rules::validTabColor($c));
}
foreach (['folder', 'underline', 'topline', 'topline_fade'] as $s) {
    check('validTabStyle ' . $s, true, Rules::validTabStyle($s));
}
check('validTabStyle 空字串不算', false, Rules::validTabStyle(''));
check('validTabStyle 尾端空白', false, Rules::validTabStyle('folder '));
check('TAB_STYLES 四種', 4, count(Rules::TAB_STYLES));
foreach (['blue', 'indigo', 'purple', 'magenta', 'red', 'orange', 'green', 'teal', 'slate', 'brown'] as $c) {
    check('validTabColor ' . $c, true, Rules::validTabColor($c));
}
check('TAB_COLORS 十色', 10, count(Rules::TAB_COLORS));
// 頁籤項目版面
foreach (['mixed' => true, 'columns' => true, 'Columns' => false, 'grid' => false, '' => false, 'columns ' => false] as $l => $e) {
    check('validTabLayout ' . var_export($l, true), $e, Rules::validTabLayout((string) $l));
}
check('validTabColor 空字串', true, Rules::validTabColor(''));
check('validTabColor pink 是項目色', false, Rules::validTabColor('pink'));
check('validTabColor gray 是項目色', false, Rules::validTabColor('gray'));
check('validTabColor gold', false, Rules::validTabColor('gold'));
check('validTabColor Blue 大小寫敏感', false, Rules::validTabColor('Blue'));
check('Rules::COLORS 仍是八色', ['blue', 'purple', 'pink', 'red', 'orange', 'green', 'teal', 'gray'], Rules::COLORS);

// Example: column count validation（規格 Tab column count）＋邊界
// spectra-scenario: tab-item-style / Column count validated on save / column count validation
foreach ([[1, true], [6, true], [0, false], [7, false], ['abc', false]] as [$v, $e]) {
    check('column count validation ' . var_export($v, true), $e, Rules::validColumns($v));
}
foreach ([[3, true], ['3', true], ['1', true], ['6', true], ['', false], ['3.5', false], [3.0, false], [-1, false],
    ['-1', false], ['0', false], ['7', false], ['03', false], [' 3', false], ["3
", false], [null, false], [true, false], [[], false]] as [$v, $e]) {
    check('validColumns ' . var_export($v, true), $e, Rules::validColumns($v));
}

// isThumbName
$h32 = str_repeat('a1', 16);
foreach (['jpg', 'png', 'gif', 'webp', 'ico'] as $x) {
    check('isThumbName ' . $x, true, Rules::isThumbName($h32 . '.' . $x));
}
check('isThumbName 副檔名不符', false, Rules::isThumbName($h32 . '.exe'));
check('isThumbName 大寫十六進位', false, Rules::isThumbName(strtoupper($h32) . '.png'));
check('isThumbName 長度不足', false, Rules::isThumbName(substr($h32, 1) . '.png'));
check('isThumbName 路徑穿越', false, Rules::isThumbName('../' . $h32 . '.png'));
check('isThumbName 結尾換行', false, Rules::isThumbName($h32 . ".png\n"));
check('isThumbName 空字串', false, Rules::isThumbName(''));

// isPublicIp：規格 address check 表 + 邊界
foreach ([
    ['203.0.113.5', false], ['8.8.8.8', true], ['10.0.0.1', false], ['172.20.0.1', false],
    ['100.64.1.1', false], ['169.254.169.254', false], ['::1', false], ['fd00::1', false],
    ['::ffff:127.0.0.1', false], ['2001:4860:4860::8888', true],
    ['172.15.255.255', true], ['172.32.0.1', true], ['100.128.0.1', true], ['100.127.255.255', false],
    ['0.0.0.0', false], ['255.255.255.255', false], ['224.0.0.1', false], ['198.19.255.255', false],
    ['198.20.0.1', true], ['192.168.1.1', false], ['127.0.0.1', false], ['::', false],
    ['fe80::1', false], ['ff02::1', false], ['2001:db8::1', false], ['::ffff:8.8.8.8', true],
    ['::ffff:10.0.0.1', false], ['not-an-ip', false], ['', false], ['1.2.3', false], ['999.1.1.1', false],
] as [$ip, $e]) {
    check('isPublicIp ' . $ip, $e, Rules::isPublicIp($ip));
}

// IPv6 轉換位址：NAT64 / 6to4 / IPv4 相容先轉回 IPv4 再判斷
foreach ([
    ['64:ff9b::a00:1', false], ['64:ff9b::808:808', true], ['2002:0a00:0001::1', false],
    ['2002:0808:0808::1', true], ['::a00:1', false], ['::808:808', true], ['::1', false], ['::', false],
] as [$ip, $e]) {
    check('isPublicIp v6 transition ' . $ip, $e, Rules::isPublicIp($ip));
}

echo "pass=$pass fail=$fail\n";
exit($fail > 0 ? 1 : 0);
