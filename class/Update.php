<?php
// 模組升級時要做的資料表調整。每一項調整寫成一組 chk_N()（檢查是否需要）與 go_N()（執行調整），
// 並在 include/onUpdate.php 依序呼叫。檢查要能重複執行：已經調整過的網站，chk_N() 必須回傳 false。
// chk_1／go_1：頁籤表新增 pass_hash（頁籤通關密碼雜湊）。
// chk_2／go_2：項目表新增 display_style、color、recommender、thumb_name、thumb_source 五欄（顯示樣式與縮圖）。
// chk_3／go_3：頁籤表新增 columns（每列欄數，預設 3）、專區表新增 standalone（獨立頁面，預設 0）。
// chk_4／go_4：專區表新增 tab_style（頁籤列樣式，預設 folder）、tab_color（頁籤色票，預設空字串）。
// chk_5／go_5：頁籤表新增 content_type（內容類型，預設 items）、html_content（HTML 頁面內容，既有列為空字串）。
// chk_6／go_6：項目表新增 thumb_wait（截圖等待開始時間，0 表示沒在等）、thumb_tries（截圖已請求次數），既有項目皆為 0。
// chk_7／go_7：新增 nkfish_tab_like（誰對哪個項目按讚）、nkfish_tab_stat（每日點擊合計）兩表，項目表新增 like_count（讚數，預設 0）。
// chk_8／go_8：專區表新增 hidden（首頁列表與搜尋隱藏，預設 0 不隱藏）。
// chk_9／go_9：頁籤表新增 layout（項目版面，預設 mixed 依各項目樣式）。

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

    /** 需要補項目樣式欄位時回傳 true（以 display_style 是否存在判斷；已存在回 false） */
    public static function chk_2(): bool
    {
        global $xoopsDB;
        $table = $xoopsDB->prefix('nkfish_tab_item');
        $res = $xoopsDB->queryF('SHOW COLUMNS FROM `' . $table . "` LIKE 'display_style'");
        if (!$res) {
            return false;
        }

        return $xoopsDB->getRowsNum($res) < 1;
    }

    /** 一次補五個欄位；既有項目 display_style 為 text、其餘為空字串。成功回 true */
    public static function go_2($module = null): bool
    {
        global $xoopsDB;
        $table = $xoopsDB->prefix('nkfish_tab_item');
        $sql = 'ALTER TABLE `' . $table . '`'
            . " ADD `display_style` varchar(10) NOT NULL DEFAULT 'text' COMMENT '前臺顯示樣式：text／button／card／image_card／tile',"
            . " ADD `color` varchar(10) NOT NULL DEFAULT '' COMMENT '色票 key，空字串表示用樣式預設色',"
            . " ADD `recommender` varchar(50) NOT NULL DEFAULT '' COMMENT '推薦人',"
            . " ADD `thumb_name` varchar(64) NOT NULL DEFAULT '' COMMENT '縮圖儲存檔名',"
            . " ADD `thumb_source` varchar(10) NOT NULL DEFAULT '' COMMENT '縮圖來源：auto／manual／空字串'";

        return (bool) $xoopsDB->queryF($sql);
    }

    /** 欄位是否存在（內部用） */
    private static function hasColumn(string $shortTable, string $column): bool
    {
        global $xoopsDB;
        $table = $xoopsDB->prefix($shortTable);
        $res = $xoopsDB->queryF('SHOW COLUMNS FROM `' . $table . "` LIKE '" . $column . "'");

        return $res && $xoopsDB->getRowsNum($res) > 0;
    }

    /** 資料表是否存在（參數為不含前綴的表名） */
    private static function hasTable(string $shortTable): bool
    {
        global $xoopsDB;
        $table = $xoopsDB->prefix($shortTable);
        $res = $xoopsDB->queryF("SHOW TABLES LIKE '" . str_replace(['_', '%'], ['\_', '\%'], $table) . "'");

        return $res && $xoopsDB->getRowsNum($res) > 0;
    }

    /** 頁籤表缺 columns 或專區表缺 standalone 任一時回傳 true */
    public static function chk_3(): bool
    {
        return !self::hasColumn('nkfish_tab_tab', 'columns') || !self::hasColumn('nkfish_tab_zone', 'standalone');
    }

    /** 補頁籤 columns（既有頁籤為 3）與專區 standalone（既有專區為 0）；各欄先查是否存在，可重複執行。成功回 true */
    public static function go_3($module = null): bool
    {
        global $xoopsDB;
        if (!self::hasColumn('nkfish_tab_tab', 'columns')) {
            $sql = 'ALTER TABLE `' . $xoopsDB->prefix('nkfish_tab_tab') . "` ADD `columns` tinyint(3) unsigned NOT NULL DEFAULT 3 COMMENT '每列欄數 1-6'";
            if (!$xoopsDB->queryF($sql)) {
                return false;
            }
        }
        if (!self::hasColumn('nkfish_tab_zone', 'standalone')) {
            $sql = 'ALTER TABLE `' . $xoopsDB->prefix('nkfish_tab_zone') . "` ADD `standalone` tinyint(1) NOT NULL DEFAULT 0 COMMENT '以獨立頁面顯示'";
            if (!$xoopsDB->queryF($sql)) {
                return false;
            }
        }

        return true;
    }

    /** 專區表缺 tab_style 或 tab_color 任一時回傳 true */
    public static function chk_4(): bool
    {
        return !self::hasColumn('nkfish_tab_zone', 'tab_style') || !self::hasColumn('nkfish_tab_zone', 'tab_color');
    }

    /** 補專區 tab_style（既有專區為 folder）與 tab_color（既有專區為空字串）；各欄先查是否存在，可重複執行。成功回 true */
    public static function go_4($module = null): bool
    {
        global $xoopsDB;
        if (!self::hasColumn('nkfish_tab_zone', 'tab_style')) {
            $sql = 'ALTER TABLE `' . $xoopsDB->prefix('nkfish_tab_zone') . "` ADD `tab_style` varchar(16) NOT NULL DEFAULT 'folder' COMMENT '頁籤列樣式：folder／underline／topline／topline_fade'";
            if (!$xoopsDB->queryF($sql)) {
                return false;
            }
        }
        if (!self::hasColumn('nkfish_tab_zone', 'tab_color')) {
            $sql = 'ALTER TABLE `' . $xoopsDB->prefix('nkfish_tab_zone') . "` ADD `tab_color` varchar(16) NOT NULL DEFAULT '' COMMENT '頁籤色票 key，空字串表示預設藍'";
            if (!$xoopsDB->queryF($sql)) {
                return false;
            }
        }

        return true;
    }

    /** 頁籤表缺 content_type 或 html_content 任一時回傳 true */
    public static function chk_5(): bool
    {
        return !self::hasColumn('nkfish_tab_tab', 'content_type') || !self::hasColumn('nkfish_tab_tab', 'html_content');
    }

    /** 補頁籤 content_type（既有頁籤為 items）與 html_content（既有頁籤為空字串）；各欄先查是否存在，可重複執行。成功回 true */
    public static function go_5($module = null): bool
    {
        global $xoopsDB;
        $table = $xoopsDB->prefix('nkfish_tab_tab');
        if (!self::hasColumn('nkfish_tab_tab', 'content_type')) {
            $sql = 'ALTER TABLE `' . $table . "` ADD `content_type` varchar(10) NOT NULL DEFAULT 'items' COMMENT '頁籤內容類型 items/html'";
            if (!$xoopsDB->queryF($sql)) {
                return false;
            }
        }
        if (!self::hasColumn('nkfish_tab_tab', 'html_content')) {
            $sql = 'ALTER TABLE `' . $table . "` ADD `html_content` mediumtext NOT NULL COMMENT 'HTML 頁面內容（已過濾）'";
            if (!$xoopsDB->queryF($sql)) {
                return false;
            }
            // 保險：不論 SQL 模式，既有列一律設為空字串（不會覆蓋已補欄位後才寫入的內容以外的資料，此時欄位剛建立）
            if (!$xoopsDB->queryF('UPDATE `' . $table . "` SET `html_content` = '' WHERE `html_content` IS NULL")) {
                return false;
            }
        }

        return true;
    }

    /** 項目表缺 thumb_wait 或 thumb_tries 任一時回傳 true */
    public static function chk_6(): bool
    {
        return !self::hasColumn('nkfish_tab_item', 'thumb_wait') || !self::hasColumn('nkfish_tab_item', 'thumb_tries');
    }

    /** 補項目 thumb_wait（既有項目為 0）與 thumb_tries（既有項目為 0）；各欄先查是否存在，可重複執行。成功回 true */
    public static function go_6($module = null): bool
    {
        global $xoopsDB;
        $table = $xoopsDB->prefix('nkfish_tab_item');
        if (!self::hasColumn('nkfish_tab_item', 'thumb_wait')) {
            $sql = 'ALTER TABLE `' . $table . "` ADD `thumb_wait` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '截圖等待開始時間（Unix 秒），0 表示沒在等'";
            if (!$xoopsDB->queryF($sql)) {
                return false;
            }
        }
        if (!self::hasColumn('nkfish_tab_item', 'thumb_tries')) {
            $sql = 'ALTER TABLE `' . $table . "` ADD `thumb_tries` tinyint(3) unsigned NOT NULL DEFAULT 0 COMMENT '截圖已請求次數'";
            if (!$xoopsDB->queryF($sql)) {
                return false;
            }
        }

        return true;
    }

    /** 缺 like 表、stat 表或項目 like_count 欄任一時回傳 true */
    public static function chk_7(): bool
    {
        return !self::hasTable('nkfish_tab_like') || !self::hasTable('nkfish_tab_stat') || !self::hasColumn('nkfish_tab_item', 'like_count');
    }

    /** 補 like 表、stat 表與項目 like_count 欄（既有項目為 0）；逐項先查再建，可重複執行。成功回 true */
    public static function go_7($module = null): bool
    {
        global $xoopsDB;
        if (!self::hasTable('nkfish_tab_like')) {
            $sql = 'CREATE TABLE `' . $xoopsDB->prefix('nkfish_tab_like') . "` (
  `item_id` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '項目編號',
  `voter` varchar(40) NOT NULL DEFAULT '' COMMENT '按讚者身分（登入者帳號或訪客 cookie）',
  `create_time` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '按讚時間',
  PRIMARY KEY (`item_id`, `voter`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
            if (!$xoopsDB->queryF($sql)) {
                return false;
            }
        }
        if (!self::hasTable('nkfish_tab_stat')) {
            $sql = 'CREATE TABLE `' . $xoopsDB->prefix('nkfish_tab_stat') . "` (
  `stat_date` date NOT NULL COMMENT '統計日期',
  `kind` varchar(5) NOT NULL DEFAULT '' COMMENT '對象種類：zone／tab／item',
  `target_id` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '對象編號',
  `hits` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '當日點擊合計',
  PRIMARY KEY (`stat_date`, `kind`, `target_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
            if (!$xoopsDB->queryF($sql)) {
                return false;
            }
        }
        if (!self::hasColumn('nkfish_tab_item', 'like_count')) {
            $sql = 'ALTER TABLE `' . $xoopsDB->prefix('nkfish_tab_item') . "` ADD `like_count` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '讚數'";
            if (!$xoopsDB->queryF($sql)) {
                return false;
            }
        }

        return true;
    }

    /** 需要補專區 hidden 欄位時回傳 true（已存在回 false） */
    public static function chk_8(): bool
    {
        return !self::hasColumn('nkfish_tab_zone', 'hidden');
    }

    /** 補專區 hidden 欄位；既有專區為 0（不隱藏）。欄位已存在直接回 true，可重複執行 */
    public static function go_8($module = null): bool
    {
        global $xoopsDB;
        if (self::hasColumn('nkfish_tab_zone', 'hidden')) {
            return true;
        }
        $sql = 'ALTER TABLE `' . $xoopsDB->prefix('nkfish_tab_zone') . "` ADD `hidden` tinyint(1) NOT NULL DEFAULT 0 COMMENT '首頁列表與搜尋隱藏（網址仍可進入）'";

        return (bool) $xoopsDB->queryF($sql);
    }

    /** 需要補頁籤 layout 欄位時回傳 true（已存在回 false） */
    public static function chk_9(): bool
    {
        return !self::hasColumn('nkfish_tab_tab', 'layout');
    }

    /** 補頁籤 layout 欄位；既有頁籤為 mixed（外觀不變）。欄位已存在直接回 true，可重複執行 */
    public static function go_9($module = null): bool
    {
        global $xoopsDB;
        if (self::hasColumn('nkfish_tab_tab', 'layout')) {
            return true;
        }
        $sql = 'ALTER TABLE `' . $xoopsDB->prefix('nkfish_tab_tab') . "` ADD `layout` varchar(10) NOT NULL DEFAULT 'mixed' COMMENT '項目版面 mixed（依各項目樣式）/columns（分欄清單）'";

        return (bool) $xoopsDB->queryF($sql);
    }
}
