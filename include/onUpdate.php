<?php
// 更新時執行的函式。函式名稱格式：xoops_module_update_<模組資料夾>

use XoopsModules\Nkfish_tab\Storage;
use XoopsModules\Nkfish_tab\Update;

if (!class_exists('XoopsModules\Nkfish_tab\Update') || !class_exists('XoopsModules\Nkfish_tab\Storage')) {
    require dirname(__DIR__) . '/preloads/autoloader.php';
}

// // 更新前（需要時取消註解）
// function xoops_module_pre_update_nkfish_tab(\XoopsModule $module, $old_version)
// {
//     return true;
// }

// 更新後
function xoops_module_update_nkfish_tab(\XoopsModule $module, $old_version)
{
    // 頁籤通關密碼欄位：欄位不存在才補，既有資料保留
    if (Update::chk_1() && !Update::go_1($module)) {
        return false;
    }

    // 項目顯示樣式與縮圖五個欄位：欄位不存在才補，既有項目全為 text
    if (Update::chk_2() && !Update::go_2($module)) {
        return false;
    }

    // 頁籤每列欄數（預設 3）與專區獨立頁面設定（預設 0）：欄位不存在才補
    if (Update::chk_3() && !Update::go_3($module)) {
        return false;
    }

    // 專區頁籤列樣式（預設 folder）與頁籤色票（預設空字串）：欄位不存在才補，既有專區不變
    if (Update::chk_4() && !Update::go_4($module)) {
        return false;
    }

    // 頁籤內容類型（預設 items）與 HTML 內容（既有頁籤為空字串）：欄位不存在才補
    if (Update::chk_5() && !Update::go_5($module)) {
        return false;
    }

    // 項目截圖等待狀態 thumb_wait／thumb_tries（既有項目皆為 0）：欄位不存在才補
    if (Update::chk_6() && !Update::go_6($module)) {
        return false;
    }

    // 按讚與點擊統計：like、stat 兩表與項目 like_count 欄（缺哪補哪，既有資料不動）
    if (Update::chk_7() && !Update::go_7($module)) {
        return false;
    }

    // 專區隱藏旗標 hidden（既有專區皆為 0 不隱藏）：欄位不存在才補
    if (Update::chk_8() && !Update::go_8($module)) {
        return false;
    }

    // 頁籤項目版面 layout（既有頁籤皆為 mixed，外觀不變）：欄位不存在才補
    if (Update::chk_9() && !Update::go_9($module)) {
        return false;
    }

    // 日後新增調整時，寫成 Update::chk_10() / go_10()，在此依序呼叫（寫法同上）。

    // 補建檔案目錄與保護檔（只補缺的，既有資料與檔案保留）。失敗不擋升級，上傳時還會再試
    Storage::ensureDir();

    return true;
}
