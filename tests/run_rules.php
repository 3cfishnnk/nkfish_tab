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

echo "pass=$pass fail=$fail\n";
exit($fail > 0 ? 1 : 0);
