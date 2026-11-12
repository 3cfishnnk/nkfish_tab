<?php

namespace XoopsModules\Nkfish_tab;

/**
 * 前台讀取：專區、頁籤、項目。
 * 查詢一律 (int) 轉型；整理邏輯（排序、大小格式化、分組）是 static 純函式，可 CLI 測試。
 * 注意：這裡只負責「讀資料」，是否允許看內容（通關密碼）由呼叫端判斷。
 */
final class Front
{
    /** 啟用的專區，依 sort, zone_id；每筆含 has_pass（不回傳 pass_hash 本身） */
    public static function zones(): array
    {
        $rows = self::fetchAll('SELECT `zone_id`, `title`, `description`, `pass_hash`, `sort` FROM `' . self::table('nkfish_tab_zone') . '` WHERE `enabled` = 1 ORDER BY `sort`, `zone_id`');

        return array_map([self::class, 'zoneView'], self::orderBySort($rows, 'zone_id'));
    }

    /** 單一專區；不存在或停用回 null */
    public static function zone(int $id): ?array
    {
        $rows = self::fetchAll('SELECT `zone_id`, `title`, `description`, `pass_hash`, `sort` FROM `' . self::table('nkfish_tab_zone') . '` WHERE `zone_id` = ' . (int) $id . ' AND `enabled` = 1');

        return $rows ? self::zoneView($rows[0]) : null;
    }

    /** 單一頁籤（含 zone_id）；不存在或停用回 null。呼叫端自行確認所屬專區啟用 */
    public static function tab(int $id): ?array
    {
        $rows = self::fetchAll('SELECT `tab_id`, `zone_id`, `title` FROM `' . self::table('nkfish_tab_tab') . '` WHERE `tab_id` = ' . (int) $id . ' AND `enabled` = 1');

        return $rows ? ['tab_id' => (int) $rows[0]['tab_id'], 'zone_id' => (int) $rows[0]['zone_id'], 'title' => (string) $rows[0]['title']] : null;
    }

    /**
     * 專區的啟用頁籤（含各自啟用的項目）。固定 2 條查詢，不隨頁籤數增加。
     * 有密碼的頁籤要 $isPassed(tab_id, pass_hash) 回 true 才給項目，否則 locked=true、items 為空
     * （項目在這裡就丟掉，不會進樣板）；沒給 $isPassed 時有密碼的頁籤一律視為未通過。
     */
    public static function tabsWithItems(int $zoneId, ?callable $isPassed = null): array
    {
        $zoneId = (int) $zoneId;
        $tabT = self::table('nkfish_tab_tab');
        $itemT = self::table('nkfish_tab_item');
        $tabs = self::fetchAll('SELECT `tab_id`, `title`, `pass_hash`, `sort` FROM `' . $tabT . '` WHERE `zone_id` = ' . $zoneId . ' AND `enabled` = 1 ORDER BY `sort`, `tab_id`');
        if (!$tabs) {
            return [];
        }
        $items = self::fetchAll('SELECT i.`item_id`, i.`tab_id`, i.`type`, i.`title`, i.`description`, i.`url`, i.`orig_name`, i.`file_size`, i.`sort`, i.`new_window` FROM `' . $itemT . '` i INNER JOIN `' . $tabT . '` t ON t.`tab_id` = i.`tab_id` WHERE t.`zone_id` = ' . $zoneId . ' AND t.`enabled` = 1 AND i.`enabled` = 1 ORDER BY i.`sort`, i.`item_id`');

        $locked = [];
        foreach ($tabs as $t) {
            $hash = (string) ($t['pass_hash'] ?? '');
            if ($hash !== '' && !($isPassed && $isPassed((int) $t['tab_id'], $hash))) {
                $locked[] = (int) $t['tab_id'];
            }
        }

        return self::group($tabs, $items, $locked);
    }

    // ---------- 純函式（不碰資料庫） ----------

    /** 依 sort 再依主鍵遞增排序（穩定、不改原陣列） */
    public static function orderBySort(array $rows, string $idKey): array
    {
        usort($rows, static function ($a, $b) use ($idKey) {
            return [(int) ($a['sort'] ?? 0), (int) ($a[$idKey] ?? 0)] <=> [(int) ($b['sort'] ?? 0), (int) ($b[$idKey] ?? 0)];
        });

        return $rows;
    }

    /** 位元組轉人類可讀大小：B / KB / MB / GB（KB 以上取一位小數） */
    public static function formatSize(int $bytes): string
    {
        return Rules::formatSize($bytes);
    }

    /** 把一筆項目資料整理成樣板用資料；連結網址不合法（非 http/https）時 url 清空 */
    public static function itemView(array $row): array
    {
        $isFile = ($row['type'] ?? 'link') === 'file';
        $id = (int) ($row['item_id'] ?? 0);
        $url = (string) ($row['url'] ?? '');

        return [
            'item_id' => $id,
            'tab_id' => (int) ($row['tab_id'] ?? 0),
            'type' => $isFile ? 'file' : 'link',
            'title' => (string) ($row['title'] ?? ''),
            'description' => (string) ($row['description'] ?? ''),
            'url' => (!$isFile && Rules::validUrl($url)) ? trim($url) : '',
            'new_window' => !empty($row['new_window']) ? 1 : 0,
            'orig_name' => (string) ($row['orig_name'] ?? ''),
            'size_label' => $isFile ? self::formatSize((int) ($row['file_size'] ?? 0)) : '',
            'download_url' => $isFile ? 'download.php?item_id=' . $id : '',
        ];
    }

    /** 頁籤與項目分組：頁籤、項目各自排序，項目掛到所屬頁籤的 items；$lockedTabIds 內的頁籤 locked=true 且 items 為空 */
    public static function group(array $tabs, array $items, array $lockedTabIds = []): array
    {
        $by = [];
        foreach (self::orderBySort($items, 'item_id') as $it) {
            if (in_array((int) $it['tab_id'], $lockedTabIds, true)) {
                continue;
            }
            $by[(int) $it['tab_id']][] = self::itemView($it);
        }
        $out = [];
        foreach (self::orderBySort($tabs, 'tab_id') as $t) {
            $tid = (int) $t['tab_id'];
            $out[] = [
                'tab_id' => $tid,
                'title' => (string) $t['title'],
                'has_pass' => (string) ($t['pass_hash'] ?? '') !== '',
                'locked' => in_array($tid, $lockedTabIds, true),
                'items' => $by[$tid] ?? [],
            ];
        }

        return $out;
    }

    private static function zoneView(array $r): array
    {
        return [
            'zone_id' => (int) $r['zone_id'],
            'title' => (string) $r['title'],
            'description' => (string) ($r['description'] ?? ''),
            'has_pass' => (string) ($r['pass_hash'] ?? '') !== '',
        ];
    }

    // ---------- 資料庫小工具 ----------

    private static function table(string $name): string
    {
        return $GLOBALS['xoopsDB']->prefix($name);
    }

    private static function fetchAll(string $sql): array
    {
        $db = $GLOBALS['xoopsDB'];
        $res = $db->query($sql);
        $rows = [];
        if ($res) {
            while (false !== ($r = $db->fetchArray($res))) {
                $rows[] = $r;
            }
        }

        return $rows;
    }
}
