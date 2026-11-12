<?php
// 模組升級時要做的資料表調整。每一項調整寫成一組 chk_N()（檢查是否需要）與 go_N()（執行調整），
// 並在 include/onUpdate.php 依序呼叫。檢查要能重複執行：已經調整過的網站，chk_N() 必須回傳 false。
// chk_1／go_1：頁籤表新增 pass_hash（頁籤通關密碼雜湊）。

namespace XoopsModules\Nkfish_tab;

class Update
{
    /** 需要補 pass_hash 欄位時回傳 true（欄位已存在回 false） */
    public static function chk_1(): bool
    {
        global $xoopsDB;
        $table = $xoopsDB->prefix('nkfish_tab_tab');
        $res = $xoopsDB->queryF('SHOW COLUMNS FROM `' . $table . "` LIKE 'pass_hash'");
        if (!$res) {
            return false;
        }

        return $xoopsDB->getRowsNum($res) < 1;
    }

    /** 補 pass_hash 欄位；既有頁籤的 pass_hash 為空字串（不需密碼）。成功回 true */
    public static function go_1($module = null): bool
    {
        global $xoopsDB;
        $table = $xoopsDB->prefix('nkfish_tab_tab');
        $sql = 'ALTER TABLE `' . $table . "` ADD `pass_hash` varchar(255) NOT NULL DEFAULT '' COMMENT '頁籤通關密碼雜湊，空字串表示不需密碼' AFTER `title`";

        return (bool) $xoopsDB->queryF($sql);
    }
}
