<?php
// 安裝時執行的函式。函式名稱格式：xoops_module_install_<模組資料夾>

use XoopsModules\Nkfish_tab\Storage;

// 載入模組的 autoloader（安裝流程中類別可能尚未載入）
if (!class_exists('XoopsModules\Nkfish_tab\Storage')) {
    require dirname(__DIR__) . '/preloads/autoloader.php';
}

// 安裝後：建立檔案目錄與保護檔（存在網站外的 XOOPS_VAR_PATH，不使用 uploads/）。失敗回傳 false
function xoops_module_install_nkfish_tab(\XoopsModule $module)
{
    return Storage::ensureDir();
}
