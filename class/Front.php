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
        $rows = self::fetchAll('SELECT `zone_id`, `title`, `description`, `pass_hash`, `sort`, `standalone`, `tab_style`, `tab_color` FROM `' . self::table('nkfish_tab_zone') . '` WHERE `enabled` = 1 AND `hidden` = 0 ORDER BY `sort`, `zone_id`');

        return array_map([self::class, 'zoneView'], self::orderBySort($rows, 'zone_id'));
    }

    /** 單一專區；不存在或停用回 null */
    public static function zone(int $id): ?array
    {
        $rows = self::fetchAll('SELECT `zone_id`, `title`, `description`, `pass_hash`, `sort`, `standalone`, `tab_style`, `tab_color` FROM `' . self::table('nkfish_tab_zone') . '` WHERE `zone_id` = ' . (int) $id . ' AND `enabled` = 1');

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
        $tabs = self::fetchAll('SELECT `tab_id`, `title`, `pass_hash`, `sort`, `columns`, `layout`, `content_type`, `html_content` FROM `' . $tabT . '` WHERE `zone_id` = ' . $zoneId . ' AND `enabled` = 1 ORDER BY `sort`, `tab_id`');
        if (!$tabs) {
            return [];
        }
        $items = self::fetchAll('SELECT i.`item_id`, i.`tab_id`, i.`type`, i.`title`, i.`description`, i.`url`, i.`orig_name`, i.`file_size`, i.`sort`, i.`new_window`, i.`display_style`, i.`color`, i.`recommender`, i.`thumb_name`, i.`like_count` FROM `' . $itemT . '` i INNER JOIN `' . $tabT . '` t ON t.`tab_id` = i.`tab_id` WHERE t.`zone_id` = ' . $zoneId . ' AND t.`enabled` = 1 AND i.`enabled` = 1 ORDER BY i.`sort`, i.`item_id`');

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

    /** 專區的前台網址（相對於模組目錄）：獨立頁面為 page.php?zone_id=N，否則 index.php?op=zone&zone_id=N（& 未跳脫，樣板輸出時再 escape） */
    public static function zoneUrl(int $zoneId, bool $standalone): string
    {
        return $standalone ? 'page.php?zone_id=' . (int) $zoneId : 'index.php?op=zone&zone_id=' . (int) $zoneId;
    }

    /**
     * 密碼表單送出後的返回網址（不含 flash 等後續參數）。
     * $returnTo 只有字串完全等於 'page'（區分大小寫）才回獨立頁，其他任何值（含網址、空字串）一律回一般專區頁，防開放式轉址。
     * $base 為網址前綴（例如 XOOPS_URL . '/modules/nkfish_tab/'），測試時可傳空字串。
     */
    public static function backUrl(string $returnTo, int $zoneId, string $base = ''): string
    {
        return $base . self::zoneUrl($zoneId, 'page' === $returnTo);
    }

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

    /** 副檔名（不含點、不分大小寫）對應圖示種類：pdf／word／excel／ppt／image／archive／other（連結項目由 itemView 直接給 link） */
    public static function fileKind(string $ext): string
    {
        $ext = strtolower(ltrim($ext, '.'));
        $map = [
            'pdf' => 'pdf',
            'doc' => 'word', 'docx' => 'word', 'odt' => 'word',
            'xls' => 'excel', 'xlsx' => 'excel', 'ods' => 'excel', 'csv' => 'excel',
            'ppt' => 'ppt', 'pptx' => 'ppt', 'odp' => 'ppt',
            'jpg' => 'image', 'jpeg' => 'image', 'png' => 'image', 'gif' => 'image',
            'zip' => 'archive',
        ];

        return $map[$ext] ?? 'other';
    }

    /**
     * 把一筆項目資料整理成樣板用資料；連結網址不合法（非 http/https）時 url 清空。
     * href／is_link／blank 讓樣板在每種樣式用同一套連結規則：檔案連到 download.php，連結用合法網址，否則不是連結；
     * blank 只有合法連結且勾選另開視窗時為 1。
     */
    public static function itemView(array $row): array
    {
        $isFile = ($row['type'] ?? 'link') === 'file';
        $id = (int) ($row['item_id'] ?? 0);
        $url = (string) ($row['url'] ?? '');
        $validUrl = (!$isFile && Rules::validUrl($url)) ? trim($url) : '';
        $newWindow = !empty($row['new_window']) ? 1 : 0;
        $style = (string) ($row['display_style'] ?? 'text');
        $color = (string) ($row['color'] ?? '');
        $ext = $isFile ? Rules::extOf((string) ($row['orig_name'] ?? '')) : '';
        $kind = $isFile ? self::fileKind($ext) : 'link';
        $thumbName = (string) ($row['thumb_name'] ?? '');
        $hasThumb = ($thumbName !== '' && Rules::isThumbName($thumbName)) || ($isFile && $kind === 'image');
        $downloadUrl = $isFile ? 'download.php?item_id=' . $id : '';
        $href = $isFile ? $downloadUrl : $validUrl;

        return [
            'item_id' => $id,
            'tab_id' => (int) ($row['tab_id'] ?? 0),
            'type' => $isFile ? 'file' : 'link',
            'title' => (string) ($row['title'] ?? ''),
            'description' => (string) ($row['description'] ?? ''),
            'url' => $validUrl,
            'new_window' => $newWindow,
            'orig_name' => (string) ($row['orig_name'] ?? ''),
            'size_label' => $isFile ? self::formatSize((int) ($row['file_size'] ?? 0)) : '',
            'download_url' => $downloadUrl,
            'display_style' => Rules::validStyle($style) ? $style : 'text',
            'color' => Rules::validColor($color) ? $color : '',
            'recommender' => (string) ($row['recommender'] ?? ''),
            'thumb_url' => $hasThumb ? 'thumb.php?item_id=' . $id : '',
            'file_kind' => $kind,
            'href' => $href,
            'is_link' => $href !== '' ? 1 : 0,
            'blank' => ($validUrl !== '' && $newWindow) ? 1 : 0,
            'like_count' => max(0, (int) ($row['like_count'] ?? 0)),
            'liked' => 0,
        ];
    }

    /** 依已排序的項目，把連續同 display_style 的項目切成 [['style' => ..., 'items' => [...]], ...] */
    public static function groupByStyle(array $items): array
    {
        $groups = [];
        foreach ($items as $it) {
            $style = (string) ($it['display_style'] ?? 'text');
            $last = count($groups) - 1;
            if ($last >= 0 && $groups[$last]['style'] === $style) {
                $groups[$last]['items'][] = $it;
            } else {
                $groups[] = ['style' => $style, 'items' => [$it]];
            }
        }

        return $groups;
    }

    /**
     * 依頁籤的項目版面分組：columns 時整個頁籤為單一 columns 群組（沒有項目時為空陣列）；
     * 其他值（mixed 或不認得的值）依樣式分組，同 groupByStyle。
     */
    public static function layoutGroups(array $items, string $layout): array
    {
        if ($layout === 'columns') {
            return $items ? [['style' => 'columns', 'items' => array_values($items)]] : [];
        }

        return self::groupByStyle($items);
    }

    /** 資料庫的版面值；不認得的值當 mixed */
    public static function layoutOf($value): string
    {
        $layout = (string) $value;

        return Rules::validTabLayout($layout) ? $layout : 'mixed';
    }

    /** 頁籤與項目分組（content_type 不合法視為 items；html 頁籤只有未上鎖時才帶 html，且 items 為空）：頁籤、項目各自排序，項目掛到所屬頁籤的 items（另有 groups：依頁籤版面 layout 分段，見 layoutGroups）；$lockedTabIds 內的頁籤 locked=true 且 items 為空 */
    public static function group(array $tabs, array $items, array $lockedTabIds = []): array
    {
        $by = [];
        foreach (self::orderBySort($items, 'item_id') as $it) {
            if (in_array((int) $it['tab_id'], $lockedTabIds, true)) {
                continue;
            }
            $by[(int) $it['tab_id']][] = self::itemView($it);
        }
        $htmlTabIds = [];
        foreach ($tabs as $t) {
            if (($t['content_type'] ?? 'items') === 'html') {
                $htmlTabIds[(int) $t['tab_id']] = true;
            }
        }
        $out = [];
        foreach (self::orderBySort($tabs, 'tab_id') as $t) {
            $tid = (int) $t['tab_id'];
            $isLocked = in_array($tid, $lockedTabIds, true);
            $isHtml = isset($htmlTabIds[$tid]);
            $tabItems = $isHtml ? [] : ($by[$tid] ?? []);
            $layout = self::layoutOf($t['layout'] ?? 'mixed');
            $out[] = [
                'tab_id' => $tid,
                'title' => (string) $t['title'],
                'has_pass' => (string) ($t['pass_hash'] ?? '') !== '',
                'locked' => $isLocked,
                'columns' => Rules::validColumns($t['columns'] ?? 3) ? (int) ($t['columns'] ?? 3) : 3,
                'layout' => $layout,
                'content_type' => $isHtml ? 'html' : 'items',
                'html' => ($isHtml && !$isLocked) ? (string) ($t['html_content'] ?? '') : '',
                'items' => $tabItems,
                'groups' => self::layoutGroups($tabItems, $layout),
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
            'standalone' => !empty($r['standalone']) ? 1 : 0,
            'url' => self::zoneUrl((int) $r['zone_id'], !empty($r['standalone'])),
            'tab_style' => Rules::validTabStyle((string) ($r['tab_style'] ?? '')) ? (string) $r['tab_style'] : 'folder',
            'tab_color' => Rules::validTabColor((string) ($r['tab_color'] ?? '')) ? (string) $r['tab_color'] : '',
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
