<?php
// 前台縮圖送出：thumb.php?item_id=。縮圖存在網站目錄外，只經這支程式送出；未通過一律 404（不轉址）。
use XoopsModules\Nkfish_tab\Download;
use XoopsModules\Nkfish_tab\Gate;
use XoopsModules\Nkfish_tab\Rules;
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

// 只有檔名合法才碰檔案系統
$thumbPath = '';
$hasThumb = false;
$ownPath = '';
$ownImage = false;
if ($row) {
    if (Rules::isThumbName((string) $row['thumb_name'])) {
        $thumbPath = Storage::thumbDir() . '/' . $row['thumb_name'];
        $hasThumb = is_file($thumbPath);
    }
    if ('file' === $row['type'] && Rules::isStoredName((string) $row['file_name'])
        && in_array(Rules::extOf((string) $row['file_name']), ['jpg', 'jpeg', 'png', 'gif'], true)) {
        $ownPath = Storage::dir() . '/' . $row['file_name'];
        $ownImage = is_file($ownPath);
    }
}
$isAdmin = Gate::isModuleAdmin();
$d = Download::decideThumb($row, $canView, $tabPassed, $hasThumb, $ownImage, $isAdmin);

if ('send_thumb' === $d['action'] || 'send_own' === $d['action']) {
    // 檔案都在本機：用 getimagesize 判斷格式、readfile 串流輸出，不整檔讀進記憶體
    $path = 'send_thumb' === $d['action'] ? $thumbPath : $ownPath;
    $mime = Download::fileMime($path, 'send_thumb' === $d['action']);
    $size = null !== $mime ? @filesize($path) : false;
    if (null !== $mime && false !== $size) {
        session_write_close();
        while (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . $size);
        header('X-Content-Type-Options: nosniff');
        // 管理者預覽的可能是停用項目，不可被快取
        header($isAdmin ? 'Cache-Control: private, no-store' : 'Cache-Control: private, max-age=86400');
        readfile($path);
        exit;
    }
}
while (ob_get_level()) {
    ob_end_clean();
}
http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo _MD_NKFISH_TAB_DL_NOT_FOUND;
exit;
