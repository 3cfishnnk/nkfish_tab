<?php

namespace XoopsModules\Nkfish_tab;

/**
 * 專區管理（後台）。validate／writeAllowed 是純函式，可在 CLI 測試；其餘碰資料庫。
 * 輸入陣列鍵：title、description、sort、enabled、hidden、standalone、tab_style、tab_color、pass、clear。
 */
final class Zone
{
    const TITLE_MAX = 100;

    /** 驗證輸入，回傳錯誤碼陣列（空陣列表示通過）：title_required、title_too_long、tab_style_invalid、tab_color_invalid */
    public static function validate(array $in): array
    {
        $errors = [];
        $len = mb_strlen(trim((string) ($in['title'] ?? '')), 'UTF-8');
        if ($len < 1) {
            $errors[] = 'title_required';
        } elseif ($len > self::TITLE_MAX) {
            $errors[] = 'title_too_long';
        }
        $style = (string) ($in['tab_style'] ?? '');
        if ($style !== '' && !Rules::validTabStyle($style)) {
            $errors[] = 'tab_style_invalid';
        }
        if (!Rules::validTabColor((string) ($in['tab_color'] ?? ''))) {
            $errors[] = 'tab_color_invalid';
        }

        return $errors;
    }

    /** 寫入操作是否放行：必須 POST 且 token 有效 */
    public static function writeAllowed(string $method, bool $tokenOk): bool
    {
        return strtoupper($method) === 'POST' && $tokenOk;
    }

    private static function table(string $short): string
    {
        return $GLOBALS['xoopsDB']->prefix('nkfish_tab_' . $short);
    }

    /** 全部專區（含停用），依 sort, zone_id；含 tab_count、item_count 與 has_pass，不回傳 pass_hash */
    public static function all(): array
    {
        $db = $GLOBALS['xoopsDB'];
        $sql = 'SELECT z.`zone_id`, z.`title`, z.`description`, z.`pass_hash`, z.`sort`, z.`enabled`, z.`hidden`, z.`standalone`, COUNT(t.`tab_id`) AS tab_count,'
            . ' (SELECT COUNT(*) FROM `' . self::table('item') . '` i INNER JOIN `' . self::table('tab') . '` t2 ON t2.`tab_id` = i.`tab_id` WHERE t2.`zone_id` = z.`zone_id`) AS item_count'
            . ' FROM `' . self::table('zone') . '` z LEFT JOIN `' . self::table('tab') . '` t ON t.`zone_id` = z.`zone_id`'
            . ' GROUP BY z.`zone_id`, z.`title`, z.`description`, z.`pass_hash`, z.`sort`, z.`enabled`, z.`hidden`, z.`standalone`'
            . ' ORDER BY z.`sort`, z.`zone_id`';
        $res = $db->queryF($sql);
        $rows = [];
        while ($res && ($r = $db->fetchArray($res))) {
            $rows[] = [
                'zone_id' => (int) $r['zone_id'],
                'title' => (string) $r['title'],
                'description' => (string) $r['description'],
                'has_pass' => ((string) $r['pass_hash']) !== '',
                'sort' => (int) $r['sort'],
                'enabled' => (int) $r['enabled'],
                'hidden' => (int) $r['hidden'],
                'standalone' => (int) $r['standalone'],
                'tab_count' => (int) $r['tab_count'],
                'item_count' => (int) $r['item_count'],
            ];
        }

        return $rows;
    }

    /** 單一專區（含 pass_hash，僅供寫入邏輯用，不可輸出）；查無回 null */
    public static function find(int $id): ?array
    {
        $db = $GLOBALS['xoopsDB'];
        $res = $db->queryF('SELECT * FROM `' . self::table('zone') . '` WHERE `zone_id` = ' . (int) $id);
        $r = $res ? $db->fetchArray($res) : false;

        return is_array($r) ? $r : null;
    }

    /** 空樣式存預設 folder（validate 已確保非空值合法） */
    private static function styleValue($v): string
    {
        $v = (string) $v;

        return $v === '' ? 'folder' : $v;
    }

    private static function sortValue($v): int
    {
        return Rules::clampSort($v);
    }

    /** @return array{ok:bool,errors:array,id:int} */
    public static function store(array $in): array
    {
        $errors = self::validate($in);
        if ($errors) {
            return ['ok' => false, 'errors' => $errors, 'id' => 0];
        }
        $db = $GLOBALS['xoopsDB'];
        $now = time();
        $hash = Rules::passHashFor('', (string) ($in['pass'] ?? ''), false);
        $sql = 'INSERT INTO `' . self::table('zone') . '` (`title`, `description`, `pass_hash`, `sort`, `enabled`, `hidden`, `standalone`, `tab_style`, `tab_color`, `create_time`, `update_time`) VALUES ('
            . "'" . $db->escape(trim((string) $in['title'])) . "', '" . $db->escape((string) ($in['description'] ?? '')) . "', '" . $db->escape($hash) . "', "
            . self::sortValue($in['sort'] ?? 0) . ', ' . (empty($in['enabled']) ? 0 : 1) . ', ' . (empty($in['hidden']) ? 0 : 1) . ', ' . (empty($in['standalone']) ? 0 : 1) . ', '
            . "'" . $db->escape(self::styleValue($in['tab_style'] ?? '')) . "', '" . $db->escape((string) ($in['tab_color'] ?? '')) . "', "
            . $now . ', ' . $now . ')';
        if (!$db->queryF($sql)) {
            return ['ok' => false, 'errors' => ['db_error'], 'id' => 0];
        }

        return ['ok' => true, 'errors' => [], 'id' => (int) $db->getInsertId()];
    }

    /** @return array{ok:bool,errors:array,id:int} 專區不存在回 errors=['not_found'] */
    public static function update(int $id, array $in): array
    {
        $cur = self::find($id);
        if (!$cur) {
            return ['ok' => false, 'errors' => ['not_found'], 'id' => (int) $id];
        }
        $errors = self::validate($in);
        if ($errors) {
            return ['ok' => false, 'errors' => $errors, 'id' => (int) $id];
        }
        $db = $GLOBALS['xoopsDB'];
        $hash = Rules::passHashFor((string) $cur['pass_hash'], (string) ($in['pass'] ?? ''), !empty($in['clear']));
        $sql = 'UPDATE `' . self::table('zone') . "` SET `title` = '" . $db->escape(trim((string) $in['title'])) . "', "
            . "`description` = '" . $db->escape((string) ($in['description'] ?? '')) . "', "
            . "`pass_hash` = '" . $db->escape($hash) . "', "
            . '`sort` = ' . self::sortValue($in['sort'] ?? 0) . ', `enabled` = ' . (empty($in['enabled']) ? 0 : 1)
            . ', `standalone` = ' . (empty($in['standalone']) ? 0 : 1)
            . (array_key_exists('hidden', $in) ? ', `hidden` = ' . (empty($in['hidden']) ? 0 : 1) : '')
            . (array_key_exists('tab_style', $in) ? ", `tab_style` = '" . $db->escape(self::styleValue($in['tab_style'])) . "'" : '')
            . (array_key_exists('tab_color', $in) ? ", `tab_color` = '" . $db->escape((string) $in['tab_color']) . "'" : '')
            . ', `update_time` = ' . time() . ' WHERE `zone_id` = ' . (int) $id;
        if (!$db->queryF($sql)) {
            return ['ok' => false, 'errors' => ['db_error'], 'id' => (int) $id];
        }

        return ['ok' => true, 'errors' => [], 'id' => (int) $id];
    }

    /**
     * 專區列表批次儲存排序、啟用與隱藏；只更新有變動的列（含 update_time），每列最多一次 UPDATE，回傳更新筆數。
     * $hidden 為被勾選「隱藏」的 id 清單（沒勾的視為不隱藏）；隱藏與啟用各自比對、互不影響。
     */
    public static function bulkSave(array $sort, array $enabled, array $hidden = []): int
    {
        $db = $GLOBALS['xoopsDB'];
        $res = $db->queryF('SELECT `zone_id`, `sort`, `enabled`, `hidden` FROM `' . self::table('zone') . '`');
        $current = [];
        $currentHidden = [];
        while ($res && ($r = $db->fetchArray($res))) {
            $current[(int) $r['zone_id']] = ['sort' => (int) $r['sort'], 'enabled' => (int) $r['enabled']];
            $currentHidden[(int) $r['zone_id']] = ['hidden' => (int) $r['hidden']];
        }
        $sets = [];
        foreach (Bulk::plan($current, $sort, $enabled) as $id => $v) {
            $sets[$id][] = '`sort` = ' . (int) $v['sort'] . ', `enabled` = ' . (int) $v['enabled'];
        }
        foreach (Bulk::planFlag($currentHidden, $hidden, 'hidden') as $id => $v) {
            $sets[$id][] = '`hidden` = ' . (int) $v;
        }
        $n = 0;
        foreach ($sets as $id => $parts) {
            $sql = 'UPDATE `' . self::table('zone') . '` SET ' . implode(', ', $parts)
                . ', `update_time` = ' . time() . ' WHERE `zone_id` = ' . (int) $id;
            if ($db->queryF($sql)) {
                $n++;
            }
        }

        return $n;
    }

    /** 刪除專區並連帶刪除頁籤、項目與實體檔 */
    public static function destroy(int $id): bool
    {
        return Cascade::deleteZone($id);
    }
}
