<?php
// 前台背景端點（只收 POST）：api.php  op=like → JSON；op=hit → 204 無內容。未知 op 回 400。
use XoopsModules\Nkfish_tab\Gate;
use XoopsModules\Nkfish_tab\Like;
use XoopsModules\Nkfish_tab\Stat;

/*-----------引入檔案區（不載入佈景 header/footer）--------------*/
require_once __DIR__ . '/header.php';
xoops_loadLanguage('main', basename(__DIR__));

/** 送出 JSON 並結束（先寫完並關閉 session） */
function nkfish_tab_api_json(array $data, int $status = 200): void
{
    if (function_exists('session_write_close')) {
        session_write_close();
    }
    while (ob_get_level()) {
        ob_end_clean();
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/** op=like：回 ['ok'=>true,'liked'=>bool,'count'=>int] 或 ['ok'=>false,'error'=>碼] */
function nkfish_tab_api_like(): array
{
    $itemId = (int) ($_POST['item_id'] ?? 0);
    $token = is_string($_POST['token'] ?? null) ? (string) $_POST['token'] : '';

    // 頻率限制：每個 session 60 秒內最多 30 次（所有 like 請求都算，被拒的不記）
    $sess = (isset($_SESSION[Gate::SESSION_KEY]) && is_array($_SESSION[Gate::SESSION_KEY])) ? $_SESSION[Gate::SESSION_KEY] : [];
    $rate = Like::rateCheck((array) ($sess['like_rate'] ?? []), time());
    $sess['like_rate'] = $rate['times'];
    $_SESSION[Gate::SESSION_KEY] = $sess;

    $row = $itemId > 0 ? Like::fetchRow($itemId) : null;
    $canView = $row ? Gate::viewerCanView((int) $row['zone_id']) : false;
    $tabPassed = $row ? Gate::tabPassed((int) $row['tab_id'], (string) $row['tab_pass_hash']) : false;
    $result = Like::decide($row, $canView, $tabPassed, Like::checkToken($token), $rate['ok']);
    if ('ok' !== $result) {
        return ['ok' => false, 'error' => $result];
    }
    // 通過判斷後才建立身分（訪客才會在此發 cookie），被拒的請求不發 cookie
    $r = Like::toggle($itemId, Like::voter(true));

    return ['ok' => true, 'liked' => $r['liked'], 'count' => $r['count']];
}

/** 送出 204 無內容並結束（先寫完並關閉 session）；op=hit 不論結果都走這裡，不洩漏任何狀態 */
function nkfish_tab_api_no_content(): void
{
    if (function_exists('session_write_close')) {
        session_write_close();
    }
    while (ob_get_level()) {
        ob_end_clean();
    }
    http_response_code(204);
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    exit;
}

/** op=hit（參數 kind=tab|item、target_id）：只在 Stat::canHit 通過且 Stat::record 判定要記時寫入；回應一律 204 */
function nkfish_tab_api_hit(): void
{
    $kind = is_string($_POST['kind'] ?? null) ? (string) $_POST['kind'] : '';
    $id = is_string($_POST['target_id'] ?? null) ? (int) $_POST['target_id'] : 0;
    // 專區開啟只由伺服器端在專區頁記錄，背景請求只收 tab、item
    if (in_array($kind, ['tab', 'item'], true) && $id > 0 && Stat::canHit($kind, $id, true)) {
        Stat::record($kind, $id);
    }
    nkfish_tab_api_no_content();
}

/*-----------執行動作判斷區----------*/
if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? '')) {
    header('Allow: POST');
    nkfish_tab_api_json(['ok' => false, 'error' => 'bad_request'], 405);
}
$handlers = [
    'like' => 'nkfish_tab_api_like',
    'hit' => 'nkfish_tab_api_hit',
];
$op = is_string($_POST['op'] ?? null) ? (string) $_POST['op'] : '';
if (!isset($handlers[$op])) {
    nkfish_tab_api_json(['ok' => false, 'error' => 'bad_request'], 400);
}
nkfish_tab_api_json(($handlers[$op])());
