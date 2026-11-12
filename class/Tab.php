<?php

namespace XoopsModules\Nkfish_tab;

/**
 * 頁籤管理（後台）。validate 是純函式，可在 CLI 測試；其餘碰資料庫。
 * 輸入陣列鍵：title、sort、enabled、pass、clear、columns（每列欄數 1–6；沒給時新增用 3、修改維持原值）。
 */
final class Tab
{
    const TITLE_MAX = 100;

    /** 驗證輸入，回傳錯誤碼陣列（空陣列表示通過）：title_required、title_too_long、columns_invalid */
    public static function validate(array $in): array
    {
        $errors = [];
        $len = mb_strlen(trim((string) ($in['title'] ?? '')), 'UTF-8');
        if ($len < 1) {
            $errors[] = 'title_required';
        } elseif ($len > self::TITLE_MAX) {
            $errors[] = 'title_too_long';
        }
        if (array_key_exists('columns', $in) && !Rules::validColumns($in['columns'])) {
            $errors[] = 'columns_invalid';
        }

        return $errors;
    }

    private static function table(string $short): string
    {
        return $GLOBALS['xoopsDB']->prefix('nkfish_tab_' . $short);
    }

    private static function sortValue($v): int
    {
        return Rules::clampSort($v);
    }

    /** 某專區的全部頁籤（含停用），依 sort, tab_id；含 item_count */
    public static function all(int $zoneId): array
    {
        $db = $GLOBALS['xoopsDB'];
        $sql = 'SELECT t.`tab_id`, t.`zone_id`, t.`title`, t.`pass_hash`, t.`sort`, t.`enabled`, t.`columns`, COUNT(i.`item_id`) AS item_count'
            . ' FROM `' . self::table('tab') . '` t LEFT JOIN `' . self::table('item') . '` i ON i.`tab_id` = t.`tab_id`'
            . ' WHERE t.`zone_id` = ' . (int) $zoneId
            . ' GROUP BY t.`tab_id`, t.`zone_id`, t.`title`, t.`pass_hash`, t.`sort`, t.`enabled`, t.`columns`'
            . ' ORDER BY t.`sort`, t.`tab_id`';
        $res = $db->queryF($sql);
        $rows = [];
        while ($res && ($r = $db->fetchArray($res))) {
            $rows[] = [
                'tab_id' => (int) $r['tab_id'],
                'zone_id' => (int) $r['zone_id'],
                'title' => (string) $r['title'],
                'has_pass' => ((string) $r['pass_hash']) !== '',
                'sort' => (int) $r['sort'],
                'enabled' => (int) $r['enabled'],
                'columns' => (int) $r['columns'],
                'item_count' => (int) $r['item_count'],
            ];
        }

        return $rows;
    }

    /** 單一頁籤；查無回 null */
    public static function find(int $id): ?array
    {
        $db = $GLOBALS['xoopsDB'];
        $res = $db->queryF('SELECT * FROM `' . self::table('tab') . '` WHERE `tab_id` = ' . (int) $id);
        $r = $res ? $db->fetchArray($res) : false;

        return is_array($r) ? $r : null;
    }

    /** @return array{ok:bool,errors:array,id:int} 專區不存在回 errors=['zone_not_found'] 且不新增 */
    public static function store(int $zoneId, array $in): array
    {
        if (!Zone::find($zoneId)) {
            return ['ok' => false, 'errors' => ['zone_not_found'], 'id' => 0];
        }
        $errors = self::validate($in);
        if ($errors) {
            return ['ok' => false, 'errors' => $errors, 'id' => 0];
        }
        $db = $GLOBALS['xoopsDB'];
        $hash = Rules::passHashFor('', (string) ($in['pass'] ?? ''), false);
        $sql = 'INSERT INTO `' . self::table('tab') . '` (`zone_id`, `title`, `pass_hash`, `sort`, `enabled`, `columns`) VALUES ('
            . (int) $zoneId . ", '" . $db->escape(trim((string) $in['title'])) . "', '" . $db->escape($hash) . "', "
            . self::sortValue($in['sort'] ?? 0) . ', ' . (empty($in['enabled']) ? 0 : 1) . ', ' . (int) ($in['columns'] ?? 3) . ')';
        if (!$db->queryF($sql)) {
            return ['ok' => false, 'errors' => ['db_error'], 'id' => 0];
        }

        return ['ok' => true, 'errors' => [], 'id' => (int) $db->getInsertId()];
    }

    /** 快速新增：只給名稱，排序排在該專區最後（最大 sort＋1，上限 32767），啟用，每列 3 欄，不設密碼；回傳同 store */
    public static function quickStore(int $zoneId, string $title): array
    {
        $db = $GLOBALS['xoopsDB'];
        $res = $db->queryF('SELECT MAX(`sort`) AS m FROM `' . self::table('tab') . '` WHERE `zone_id` = ' . (int) $zoneId);
        $row = $res ? $db->fetchArray($res) : false;
        $max = (is_array($row) && $row['m'] !== null) ? (int) $row['m'] : 0;

        return self::store($zoneId, ['title' => $title, 'sort' => $max + 1, 'enabled' => 1, 'columns' => 3]);
    }

    /** @return array{ok:bool,errors:array,id:int} 頁籤不存在回 errors=['not_found']；不改變所屬專區 */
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
        $hash = Rules::passHashFor((string) ($cur['pass_hash'] ?? ''), (string) ($in['pass'] ?? ''), !empty($in['clear']));
        $sql = 'UPDATE `' . self::table('tab') . "` SET `title` = '" . $db->escape(trim((string) $in['title'])) . "', "
            . "`pass_hash` = '" . $db->escape($hash) . "', "
            . '`sort` = ' . self::sortValue($in['sort'] ?? 0) . ', `enabled` = ' . (empty($in['enabled']) ? 0 : 1)
            . ', `columns` = ' . (array_key_exists('columns', $in) ? (int) $in['columns'] : (Rules::validColumns($cur['columns'] ?? 3) ? (int) $cur['columns'] : 3))
            . ' WHERE `tab_id` = ' . (int) $id;
        if (!$db->queryF($sql)) {
            return ['ok' => false, 'errors' => ['db_error'], 'id' => (int) $id];
        }

        return ['ok' => true, 'errors' => [], 'id' => (int) $id];
    }

    /** 某專區的頁籤列表批次儲存排序與啟用（頁籤表沒有 update_time）；只更新有變動的列，回傳更新筆數 */
    public static function bulkSave(int $zoneId, array $sort, array $enabled): int
    {
        $db = $GLOBALS['xoopsDB'];
        $res = $db->queryF('SELECT `tab_id`, `sort`, `enabled` FROM `' . self::table('tab') . '` WHERE `zone_id` = ' . (int) $zoneId);
        $current = [];
        while ($res && ($r = $db->fetchArray($res))) {
            $current[(int) $r['tab_id']] = ['sort' => (int) $r['sort'], 'enabled' => (int) $r['enabled']];
        }
        $n = 0;
        foreach (Bulk::plan($current, $sort, $enabled) as $id => $v) {
            $sql = 'UPDATE `' . self::table('tab') . '` SET `sort` = ' . (int) $v['sort'] . ', `enabled` = ' . (int) $v['enabled']
                . ' WHERE `tab_id` = ' . (int) $id . ' AND `zone_id` = ' . (int) $zoneId;
            if ($db->queryF($sql)) {
                $n++;
            }
        }

        return $n;
    }

    /** 刪除頁籤並連帶刪除項目與實體檔；頁籤不存在回 false */
    public static function destroy(int $id): bool
    {
        return Cascade::deleteTab($id);
    }
}
