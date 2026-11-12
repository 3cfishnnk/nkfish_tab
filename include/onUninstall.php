<?php
// 移除時執行的函式。函式名稱格式：xoops_module_uninstall_<模組資料夾>
// 資料表會由 XOOPS 依 xoops_version.php 的 $modversion['tables'] 自動刪除

use XoopsModules\Nkfish_tab\Storage;

if (!class_exists('XoopsModules\Nkfish_tab\Storage')) {
    require dirname(__DIR__) . '/preloads/autoloader.php';
}

// 反安裝後：刪除整個 XOOPS_VAR_PATH/nkfish_tab/（含所有上傳檔案）。失敗不跳 PHP Warning，回傳 false 讓報告顯示
function xoops_module_uninstall_nkfish_tab(\XoopsModule $module)
{
    return Storage::removeAt(Storage::root());
}
