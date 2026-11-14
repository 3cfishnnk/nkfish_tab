<?php
// 前台檔案下載：download.php?item_id=。所有檔案只經這支程式送出（檔案存在網站目錄外）。
use XoopsModules\Nkfish_tab\Download;
use XoopsModules\Nkfish_tab\Gate;
use XoopsModules\Nkfish_tab\Rules;
use XoopsModules\Nkfish_tab\Stat;
use XoopsModules\Nkfish_tab\Storage;

/*-----------引入檔案區（不載入佈景 header/footer）--------------*/
require_once __DIR__ . '/header.php';
xoops_loadLanguage('main', basename(__DIR__));

/*-----------變數過濾----------*/
$itemId = (int) ($_GET['item_id'] ?? 0);

/*-----------執行動作判斷區----------*/
$row = $itemId > 0 ? Download::fetchRow($itemId) : null;
$canView = $row ? Gate::viewerCanView((int) $row['zone_id']) : false;
// 頁籤關卡：模組管理者免密碼；其餘依頁籤通關紀錄（頁籤沒密碼時 tabPassed 也視為通過）
$tabPassed = $row ? (Gate::isModuleAdmin() || Gate::tabPassed((int) $row['tab_id'], (string) $row['tab_pass_hash'])) : false;
$path = $row ? Storage::dir() . '/' . $row['file_name'] : '';
// 只有存放檔名合法才碰檔案系統（壞檔名如 ../x 一律當不存在，decide 會回 404）
$exists = $row && Rules::isStoredName($row['file_name']) && is_file($path);
$d = Download::decide($row, $canView, (bool) $exists, $tabPassed);

if ('send' === $d['action']) {
    // 點擊統計：關卡已通過、檔案確定要送出才記（管理者與 30 秒內重複由 Stat::record 擋掉）；須在 session_write_close 之前
    Stat::record('item', $itemId);
    session_write_close();
    while (ob_get_level()) {
        ob_end_clean();
    }
    Download::emit($path, (string) $row['orig_name']);
    exit;
}
if ('redirect' === $d['action']) {
    header('Location: ' . XOOPS_URL . '/modules/nkfish_tab/index.php?op=zone&zone_id=' . (int) $d['zone_id']
        . ($d['tab_id'] > 0 ? '&tab_id=' . (int) $d['tab_id'] : ''));
    exit;
}
while (ob_get_level()) {
    ob_end_clean();
}
http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo _MD_NKFISH_TAB_DL_NOT_FOUND;
exit;
