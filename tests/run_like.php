<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
// CLI 測試：php nkfish_tab/tests/run_like.php
define('XOOPS_DB_PASS', 'test-db-pass');
define('XOOPS_URL', 'http://example.test/xoops');
require __DIR__ . '/../class/Like.php';

use XoopsModules\Nkfish_tab\Like;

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

// ---- decide：規格「like request decisions」表，逐列 ----
$row = static fn(array $o = []) => $o + [
    'item_enabled' => 1, 'tab_enabled' => 1, 'zone_enabled' => 1, 'tab_content_type' => 'items', 'display_style' => 'card',
];
$d = static fn(?array $r, bool $view, bool $tab, bool $token, bool $rate = true) => Like::decide($r, $view, $tab, $token, $rate);
check('table 1: enabled card, passed, passed, valid -> ok', 'ok', $d($row(), true, true, true));
check('table 2: enabled image_card, no passcode, valid -> ok', 'ok', $d($row(['display_style' => 'image_card']), true, true, true));
check('table 3: enabled button -> not_found', 'not_found', $d($row(['display_style' => 'button']), true, true, true));
check('table 4: disabled card -> not_found', 'not_found', $d($row(['item_enabled' => 0]), true, true, true));
check('table 5: zone gate not passed -> locked', 'locked', $d($row(), false, true, true));
check('table 6: tab gate not passed -> locked', 'locked', $d($row(), true, false, true));
check('table 7: wrong token -> bad_token', 'bad_token', $d($row(), true, true, false));

// 其他 not_found
check('null row -> not_found', 'not_found', $d(null, true, true, true));
foreach (['text', 'tile'] as $style) {
    check("style $style -> not_found", 'not_found', $d($row(['display_style' => $style]), true, true, true));
}
check('tab disabled -> not_found', 'not_found', $d($row(['tab_enabled' => 0]), true, true, true));
check('zone disabled -> not_found', 'not_found', $d($row(['zone_enabled' => 0]), true, true, true));
check('tab content html -> not_found', 'not_found', $d($row(['tab_content_type' => 'html']), true, true, true));
check('missing display_style -> not_found', 'not_found', $d(['item_enabled' => 1, 'tab_enabled' => 1, 'zone_enabled' => 1, 'tab_content_type' => 'items'], true, true, true));
// 優先順序：停用優先於 locked（不洩漏有密碼）；token 與頻率優先於一切
check('disabled + locked -> not_found', 'not_found', $d($row(['item_enabled' => 0]), false, false, true));
check('both gates fail -> locked', 'locked', $d($row(), false, false, true));
check('too_many on valid item', 'too_many', $d($row(), true, true, true, false));
check('bad_token beats too_many', 'bad_token', $d($row(), true, true, false, false));
check('too_many beats locked', 'too_many', $d($row(), false, false, true, false));
check('bad_token on null row', 'bad_token', $d(null, true, true, false));
check('string flags from DB ("1","0")', 'not_found', $d($row(['item_enabled' => '0']), true, true, true));

// ---- rateCheck：30 次允許、第 31 次拒絕、視窗滑動 ----
$times = [];
$allowed = 0;
for ($i = 0; $i < 30; $i++) {
    $r = Like::rateCheck($times, 1000 + $i);
    $times = $r['times'];
    $allowed += $r['ok'] ? 1 : 0;
}
check('rate: first 30 requests allowed', 30, $allowed);
$r = Like::rateCheck($times, 1030);
check('rate: 31st rejected', false, $r['ok']);
check('rate: rejected request not recorded', 30, count($r['times']));
check('rate: still rejected at t+59 from first (1000+59=1059)', false, Like::rateCheck($times, 1059)['ok']);
check('rate: first slot frees at t+60 (1060)', true, Like::rateCheck($times, 1060)['ok']);
check('rate: after window all free', true, Like::rateCheck($times, 1200)['ok']);
check('rate: after window times pruned to 1', 1, count(Like::rateCheck($times, 1200)['times']));
check('rate: junk and stale entries dropped', [1000], Like::rateCheck(['x', null, -5, 900], 1000)['times']);
check('rate: empty -> ok', true, Like::rateCheck([], 5)['ok']);
check('rate: custom limit 2', [true, true, false], (static function () {
    $t = [];
    $o = [];
    foreach ([1, 2, 3] as $n) {
        $r = Like::rateCheck($t, $n, 2, 60);
        $t = $r['times'];
        $o[] = $r['ok'];
    }
    return $o;
})());

// ---- token ----
$secret = 'S3cret';
$tok = Like::makeToken('sess-abc', $secret);
check('token: 64 hex chars', 1, preg_match('/^[0-9a-f]{64}$/', $tok));
check('token: deterministic', $tok, Like::makeToken('sess-abc', $secret));
check('token: differs per session', false, $tok === Like::makeToken('sess-abd', $secret));
check('token: differs per secret', false, $tok === Like::makeToken('sess-abc', 'other'));
check('token: valid', true, Like::tokenOk($tok, 'sess-abc', $secret));
check('token: wrong value', false, Like::tokenOk(str_repeat('0', 64), 'sess-abc', $secret));
check('token: other session', false, Like::tokenOk($tok, 'sess-abd', $secret));
check('token: empty given', false, Like::tokenOk('', 'sess-abc', $secret));
check('token: empty session id never valid', false, Like::tokenOk('', '', $secret));
check('token: makeToken empty session -> empty', '', Like::makeToken('', $secret));
check('token: uppercase altered rejected', false, Like::tokenOk(strtoupper($tok), 'sess-abc', $secret));
// 包裝版（用常數組成密鑰，需要 session id）
session_id('abcdef0123456789abcdef0123456789');
$wt = Like::token();
check('Like::token non-empty and checkToken ok', [true, true], [1 === preg_match('/^[0-9a-f]{64}$/', $wt), Like::checkToken($wt)]);
check('Like::checkToken wrong', false, Like::checkToken('x' . $wt));

// ---- voter 規則 ----
check('voter: logged in uses uid', 'u12', Like::resolveVoter(12, ''));
check('voter: uid wins over cookie', 'u12', Like::resolveVoter(12, str_repeat('a', 32)));
check('voter: guest with valid cookie', 'c' . str_repeat('ab12', 8), Like::resolveVoter(0, str_repeat('ab12', 8)));
check('voter: guest no cookie -> empty', '', Like::resolveVoter(0, ''));
check('voter: cookie too short -> empty', '', Like::resolveVoter(0, str_repeat('a', 31)));
check('voter: cookie too long -> empty', '', Like::resolveVoter(0, str_repeat('a', 33)));
check('voter: cookie uppercase -> empty', '', Like::resolveVoter(0, str_repeat('A', 32)));
check('voter: cookie non-hex -> empty', '', Like::resolveVoter(0, str_repeat('g', 32)));
check('voter: cookie with injection -> empty', '', Like::resolveVoter(0, str_repeat('a', 31) . "'"));
$c1 = Like::newCookieValue();
$c2 = Like::newCookieValue();
check('voter: new cookie is 32 hex', 1, preg_match('/^[0-9a-f]{32}$/', $c1));
check('voter: new cookies differ', false, $c1 === $c2);
check('voter: identity fits varchar(40)', true, strlen('c' . $c1) <= 40 && strlen('u4294967295') <= 40);
check('voter: new cookie accepted by resolveVoter', 'c' . $c1, Like::resolveVoter(0, $c1));

// ---- cookie 屬性 ----
$o = Like::cookieOptions('http://example.test/xoops', false, 1000000);
check('cookie: 365 days', 1000000 + 365 * 86400, $o['expires']);
check('cookie: path limited to module dir', '/xoops/modules/nkfish_tab/', $o['path']);
check('cookie: httponly', true, $o['httponly']);
check('cookie: samesite Lax', 'Lax', $o['samesite']);
check('cookie: http -> not secure', false, $o['secure']);
check('cookie: https -> secure', true, Like::cookieOptions('https://example.test/xoops', true, 1)['secure']);
check('cookie: site at root path', '/modules/nkfish_tab/', Like::cookieOptions('http://example.test', false, 1)['path']);
check('cookie: trailing slash url', '/xoops/modules/nkfish_tab/', Like::cookieOptions('http://example.test/xoops/', false, 1)['path']);

echo "pass=$pass fail=$fail\n";
exit($fail ? 1 : 0);
