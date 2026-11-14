<?php

namespace XoopsModules\Nkfish_tab;

/**
 * 連帶刪除：刪表列並刪除項目對應的實體檔。專區、頁籤、項目的刪除都走這裡。
 */
final class Cascade
{
    private static function table(string $short): string
    {
        return $GLOBALS['xoopsDB']->prefix('nkfish_tab_' . $short);
    }

    /**
     * 刪除符合條件的項目列與其實體檔，回傳刪除的項目數。
     * $whereSql 是 item 資料表的 WHERE 條件（不含 WHERE），呼叫端必須只用 (int) 轉型過的值組成。
     * 先查出檔名、再刪資料列、最後才 unlink；檔名格式不符 Rules::isStoredName() 的一律不碰。
     */
    public static function deleteItems(string $whereSql): int
    {
        $db = $GLOBALS['xoopsDB'];
        $t = self::table('item');
        $names = [];
        $thumbs = [];
        $res = $db->queryF('SELECT `file_name`, `thumb_name` FROM `' . $t . '` WHERE ' . $whereSql);
        if (!$res) {
            return 0;
        }
        while ($row = $db->fetchArray($res)) {
            $names[] = (string) $row['file_name'];
            $thumbs[] = (string) ($row['thumb_name'] ?? '');
        }
        Like::deleteForItems($whereSql);
        if (!$db->queryF('DELETE FROM `' . $t . '` WHERE ' . $whereSql)) {
            return 0;
        }
        $dir = Storage::dir();
        foreach ($names as $name) {
            if ($name !== '' && Rules::isStoredName($name)) {
                @unlink($dir . '/' . $name);
            }
        }

        foreach ($thumbs as $thumb) {
            Item::deleteThumb($thumb);
        }

        return count($names);
    }

    /** 刪除頁籤及其項目、實體檔；頁籤不存在回 false */
    public static function deleteTab(int $tabId): bool
    {
        $db = $GLOBALS['xoopsDB'];
        $tabId = (int) $tabId;
        self::deleteItems('`tab_id` = ' . $tabId);
        $db->queryF('DELETE FROM `' . self::table('tab') . '` WHERE `tab_id` = ' . $tabId);

        return $db->getAffectedRows() > 0;
    }

    /** 刪除專區及其頁籤、項目、實體檔；專區不存在回 false */
    public static function deleteZone(int $zoneId): bool
    {
        $db = $GLOBALS['xoopsDB'];
        $zoneId = (int) $zoneId;
        $tabs = [];
        $res = $db->queryF('SELECT `tab_id` FROM `' . self::table('tab') . '` WHERE `zone_id` = ' . $zoneId);
        while ($res && ($row = $db->fetchArray($res))) {
            $tabs[] = (int) $row['tab_id'];
        }
        if ($tabs) {
            self::deleteItems('`tab_id` IN (' . implode(',', $tabs) . ')');
            $db->queryF('DELETE FROM `' . self::table('tab') . '` WHERE `zone_id` = ' . $zoneId);
        }
        $db->queryF('DELETE FROM `' . self::table('zone') . '` WHERE `zone_id` = ' . $zoneId);

        return $db->getAffectedRows() > 0;
    }
}
