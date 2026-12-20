<?php

namespace XoopsModules\Nkfish_tab;

/**
 * 頁籤管理（後台）。validate 是純函式，可在 CLI 測試；其餘碰資料庫。
 * 輸入陣列鍵：title、sort、enabled、pass、clear、columns（每列欄數 1–6；沒給時新增用 3、修改維持原值）、
 * layout（項目版面 mixed／columns；沒給時新增用 mixed、修改維持原值）、
 * content_type（items／html；沒給時新增用 items、修改維持原值）、html_content（存入前經 Html::clean 過濾；沒給時新增為空字串、修改維持原值）。
 */
final class Tab
{
    const TITLE_MAX = 100;

    /** 驗證輸入，回傳錯誤碼陣列（空陣列表示通過）：title_required、title_too_long、columns_invalid、layout_invalid、content_type_invalid、html_too_long */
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
        if (array_key_exists('layout', $in) && !Rules::validTabLayout((string) $in['layout'])) {
            $errors[] = 'layout_invalid';
        }
        if (array_key_exists('content_type', $in) && !in_array($in['content_type'], Rules::TAB_CONTENT_TYPES, true)) {
            $errors[] = 'content_type_invalid';
        }
        if (array_key_exists('html_content', $in) && mb_strlen((string) $in['html_content'], 'UTF-8') > Rules::HTML_MAX) {
            $errors[] = 'html_too_long';
        }

        return $errors;
    }

    private static function table(string $short): string
    {
        return $GLOBALS['xoopsDB']->prefix('nkfish_tab_' . $short);
    }

    /**
     * 有帶 html_content 時過濾；回傳 [ok, 過濾後內容或 null（沒帶鍵或不更新）, 錯誤碼陣列]
     * 過濾元件載入不了時：存成 html 類型才失敗；存成 items 類型時照常存檔、不更新 html_content（保留原內容）。
     *
     * @param string $type 存檔後的內容類型
     * @return array{0:bool,1:?string,2:array}
     */
    private static function cleanHtml(array $in, string $type): array
    {
        if (!array_key_exists('html_content', $in)) {
            return [true, null, []];
        }
        $c = Html::clean((string) $in['html_content']);
        if (!$c['ok']) {
            if ('html_filter_unavailable' === $c['error'] && 'html' !== $type) {
                return [true, null, []];
            }

            return [false, null, [$c['error']]];
        }

        return [true, $c['html'], []];
    }

    private static function sortValue($v): int
    {
        return Rules::clampSort($v);
    }

    /** 某專區的全部頁籤（含停用），依 sort, tab_id；含 item_count */
    public static function all(int $zoneId): array
    {
        $db = $GLOBALS['xoopsDB'];
        $sql = 'SELECT t.`tab_id`, t.`zone_id`, t.`title`, t.`pass_hash`, t.`sort`, t.`enabled`, t.`columns`, t.`content_type`, COUNT(i.`item_id`) AS item_count'
            . ' FROM `' . self::table('tab') . '` t LEFT JOIN `' . self::table('item') . '` i ON i.`tab_id` = t.`tab_id`'
            . ' WHERE t.`zone_id` = ' . (int) $zoneId
            . ' GROUP BY t.`tab_id`, t.`zone_id`, t.`title`, t.`pass_hash`, t.`sort`, t.`enabled`, t.`columns`, t.`content_type`'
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
                'content_type' => (string) $r['content_type'] === 'html' ? 'html' : 'items',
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
        [$okHtml, $html, $htmlErr] = self::cleanHtml($in, (string) ($in['content_type'] ?? 'items'));
        if (!$okHtml) {
            return ['ok' => false, 'errors' => $htmlErr, 'id' => 0];
        }
        $db = $GLOBALS['xoopsDB'];
        $hash = Rules::passHashFor('', (string) ($in['pass'] ?? ''), false);
        $type = (string) ($in['content_type'] ?? 'items');
        // html_content 為 mediumtext 無預設值，嚴格模式下必須明確寫入
        $sql = 'INSERT INTO `' . self::table('tab') . '` (`zone_id`, `title`, `pass_hash`, `sort`, `enabled`, `columns`, `layout`, `content_type`, `html_content`) VALUES ('
            . (int) $zoneId . ", '" . $db->escape(trim((string) $in['title'])) . "', '" . $db->escape($hash) . "', "
            . self::sortValue($in['sort'] ?? 0) . ', ' . (empty($in['enabled']) ? 0 : 1) . ', ' . (int) ($in['columns'] ?? 3)
            . ", '" . $db->escape((string) ($in['layout'] ?? 'mixed')) . "', '" . $db->escape($type) . "', '" . $db->escape($html ?? '') . "')";
        if (!$db->queryF($sql)) {
            return ['ok' => false, 'errors' => ['db_error'], 'id' => 0];
        }

        return ['ok' => true, 'errors' => [], 'id' => (int) $db->getInsertId()];
    }

    /** 快速新增：只給名稱，排序排在該專區最後（最大 sort＋1，上限 32767），啟用，每列 3 欄、依各項目樣式，不設密碼；回傳同 store */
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
        [$okHtml, $html, $htmlErr] = self::cleanHtml($in, (string) ($in['content_type'] ?? ($cur['content_type'] ?? 'items')));
        if (!$okHtml) {
            return ['ok' => false, 'errors' => $htmlErr, 'id' => (int) $id];
        }
        $db = $GLOBALS['xoopsDB'];
        $hash = Rules::passHashFor((string) ($cur['pass_hash'] ?? ''), (string) ($in['pass'] ?? ''), !empty($in['clear']));
        $extra = '';
        if (array_key_exists('layout', $in)) {
            $extra .= ", `layout` = '" . $db->escape((string) $in['layout']) . "'";
        }
        if (array_key_exists('content_type', $in)) {
            $extra .= ", `content_type` = '" . $db->escape((string) $in['content_type']) . "'";
        }
        if ($html !== null) {
            $extra .= ", `html_content` = '" . $db->escape($html) . "'";
        }
        $sql = 'UPDATE `' . self::table('tab') . "` SET `title` = '" . $db->escape(trim((string) $in['title'])) . "', "
            . "`pass_hash` = '" . $db->escape($hash) . "', "
            . '`sort` = ' . self::sortValue($in['sort'] ?? 0) . ', `enabled` = ' . (empty($in['enabled']) ? 0 : 1)
            . ', `columns` = ' . (array_key_exists('columns', $in) ? (int) $in['columns'] : (Rules::validColumns($cur['columns'] ?? 3) ? (int) $cur['columns'] : 3))
            . $extra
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
