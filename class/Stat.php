<?php

namespace XoopsModules\Nkfish_tab;

/**
 * 點擊紀錄（每日合計，不存任何訪客識別）。shouldRecord / remember 是純函式（可 CLI 測試）；其餘碰 XOOPS。
 * session：$_SESSION['nkfish_tab']['hits'][<kind>:<id>] = 最後一次記錄的時間（unix 秒）。
 */
final class Stat
{
    const KINDS = ['zone', 'tab', 'item'];
    /** 同一 session 對同一對象的去重秒數：距上次記錄 < 30 秒不記，滿 30 秒才再記 */
    const WINDOW = 30;
    /** session 內最多保留的紀錄筆數，超過就清掉最舊的一半 */
    const MAX_KEYS = 200;

    // ---------- 純函式 ----------

    /** session 內的鍵：<kind>:<id> */
    public static function key(string $kind, int $id): string
    {
        return $kind . ':' . $id;
    }

    /**
     * 是否該記錄：沒有該對象的紀錄、或距上次記錄已滿 WINDOW 秒（0／29 秒不記，30／31 秒記）。
     * 紀錄時間在未來（時鐘倒退）或不是整數視為無效紀錄，當作沒記過。
     */
    public static function shouldRecord(array $sessHits, string $key, int $now): bool
    {
        if (!array_key_exists($key, $sessHits)) {
            return true;
        }
        $t = $sessHits[$key];
        if (!is_int($t) && !(is_string($t) && ctype_digit($t))) {
            return true;
        }
        $t = (int) $t;
        if ($t > $now) {
            return true;
        }

        return $now - $t >= self::WINDOW;
    }

    /**
     * 記下 $key 在 $now 被記錄，回傳新的紀錄陣列；筆數超過 MAX_KEYS 時清掉最舊的一半（時間由舊到新，保留較新的一半）。
     */
    public static function remember(array $sessHits, string $key, int $now): array
    {
        unset($sessHits[$key]);
        $sessHits[$key] = $now;
        if (count($sessHits) > self::MAX_KEYS) {
            $clean = [];
            foreach ($sessHits as $k => $t) {
                if (is_int($t) || (is_string($t) && ctype_digit($t))) {
                    $clean[(string) $k] = (int) $t;
                }
            }
            asort($clean, SORT_NUMERIC); // 穩定：同時間維持插入順序
            $keep = (int) floor(self::MAX_KEYS / 2);
            $sessHits = array_slice($clean, -$keep, null, true);
            if (!isset($sessHits[$key])) {
                $sessHits[$key] = $now;
            }
        }

        return $sessHits;
    }

    // ---------- 碰 XOOPS ----------

    private static function table(string $short): string
    {
        return $GLOBALS['xoopsDB']->prefix('nkfish_tab_' . $short);
    }

    /** 今天的日期 Y-m-d（網站伺服器時區，即 PHP 目前的預設時區） */
    public static function today(?int $now = null): string
    {
        return date('Y-m-d', $now ?? time());
    }

    /**
     * 目前訪客能不能對該對象記點擊：對象存在、啟用、所屬頁籤與專區啟用、通過專區與頁籤關卡、且不是模組管理者。
     * $beacon 為真時（背景請求）檔案項目不收，因為檔案由 download.php 伺服器端記錄。
     */
    public static function canHit(string $kind, int $id, bool $beacon = false): bool
    {
        if (!in_array($kind, self::KINDS, true) || $id <= 0 || Gate::isModuleAdmin()) {
            return false;
        }
        $row = self::fetchRow($kind, $id);
        if (null === $row) {
            return false;
        }
        if (empty($row['zone_enabled']) || ('zone' !== $kind && empty($row['tab_enabled']))) {
            return false;
        }
        if ('item' === $kind && (empty($row['item_enabled']) || ($beacon && 'link' !== $row['item_type']))) {
            return false;
        }
        if (!Gate::viewerCanView((int) $row['zone_id'])) {
            return false;
        }
        if ('zone' !== $kind && !Gate::tabPassed((int) $row['tab_id'], (string) $row['tab_pass_hash'])) {
            return false;
        }

        return true;
    }

    /**
     * 記一次點擊。管理者不記、30 秒內同一對象不記；記了回 true。
     * 只管統計，不判斷關卡：zone／item 由呼叫端在已通過關卡處呼叫，背景請求先過 canHit。
     */
    public static function record(string $kind, int $id): bool
    {
        if (!in_array($kind, self::KINDS, true) || $id <= 0 || Gate::isModuleAdmin()) {
            return false;
        }
        $sess = (isset($_SESSION[Gate::SESSION_KEY]) && is_array($_SESSION[Gate::SESSION_KEY])) ? $_SESSION[Gate::SESSION_KEY] : [];
        $hits = (isset($sess['hits']) && is_array($sess['hits'])) ? $sess['hits'] : [];
        $now = time();
        $key = self::key($kind, $id);
        if (!self::shouldRecord($hits, $key, $now)) {
            return false;
        }
        $db = $GLOBALS['xoopsDB'];
        $ok = $db->queryF('INSERT INTO `' . self::table('stat') . '` (`stat_date`, `kind`, `target_id`, `hits`) VALUES ('
            . $db->quoteString(self::today($now)) . ', ' . $db->quoteString($kind) . ', ' . (int) $id . ', 1)'
            . ' ON DUPLICATE KEY UPDATE `hits` = `hits` + 1');
        if (!$ok) {
            return false;
        }
        $sess['hits'] = self::remember($hits, $key, $now);
        $_SESSION[Gate::SESSION_KEY] = $sess;

        return true;
    }

    /** 一條查詢取出判斷用資料；不存在回 null。zone 沒有頁籤欄，item_type 只有 item 有 */
    private static function fetchRow(string $kind, int $id): ?array
    {
        $db = $GLOBALS['xoopsDB'];
        if ('zone' === $kind) {
            $sql = 'SELECT z.`zone_id`, z.`enabled` AS zone_enabled FROM `' . self::table('zone') . '` z WHERE z.`zone_id` = ' . (int) $id;
        } elseif ('tab' === $kind) {
            $sql = 'SELECT t.`tab_id`, t.`enabled` AS tab_enabled, t.`pass_hash` AS tab_pass_hash, z.`zone_id`, z.`enabled` AS zone_enabled'
                . ' FROM `' . self::table('tab') . '` t JOIN `' . self::table('zone') . '` z ON z.`zone_id` = t.`zone_id`'
                . ' WHERE t.`tab_id` = ' . (int) $id;
        } else {
            $sql = 'SELECT i.`enabled` AS item_enabled, i.`type` AS item_type, t.`tab_id`, t.`enabled` AS tab_enabled, t.`pass_hash` AS tab_pass_hash,'
                . ' z.`zone_id`, z.`enabled` AS zone_enabled'
                . ' FROM `' . self::table('item') . '` i JOIN `' . self::table('tab') . '` t ON t.`tab_id` = i.`tab_id`'
                . ' JOIN `' . self::table('zone') . '` z ON z.`zone_id` = t.`zone_id`'
                . ' WHERE i.`item_id` = ' . (int) $id;
        }
        $res = $db->query($sql);
        if (!$res || false === ($r = $db->fetchArray($res))) {
            return null;
        }

        return $r + ['tab_id' => 0, 'tab_enabled' => 1, 'tab_pass_hash' => '', 'item_enabled' => 1, 'item_type' => ''];
    }

    // ---------- 統計頁 ----------

    /** 預設區間天數（含今天） */
    const DEFAULT_DAYS = 30;
    /** 區間上限天數（起訖都算） */
    const MAX_DAYS = 366;
    /** 排行筆數上限 */
    const TOP_TABS = 20;
    const TOP_ITEMS = 50;

    /** Y-m-d 字串 → 當天 00:00 的 UTC 時間戳（無時區與夏令時間問題）；格式或日期無效回 null */
    private static function dayTs(?string $d): ?int
    {
        if (!is_string($d) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return gmmktime(0, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /**
     * 解析日期區間（純函式）。$start／$end 是網址參數（可為 null）、$today 是 Y-m-d。
     * 兩個參數都沒給（null 或空字串）→ 預設近 30 天（今天往前 29 天到今天），notice 為空。
     * 其餘情況：格式或日期無效、起大於迄、區間超過 366 天（起訖都算）→ 回退預設且 notice = 'invalid_range'。
     * @return array{start:string,end:string,notice:string,days:int}
     */
    public static function range(?string $start, ?string $end, string $today): array
    {
        $t = self::dayTs($today) ?? self::dayTs(date('Y-m-d'));
        $default = [
            'start' => gmdate('Y-m-d', $t - (self::DEFAULT_DAYS - 1) * 86400),
            'end' => gmdate('Y-m-d', $t),
            'notice' => '',
            'days' => self::DEFAULT_DAYS,
        ];
        $start = trim((string) $start);
        $end = trim((string) $end);
        if ('' === $start && '' === $end) {
            return $default;
        }
        $a = self::dayTs($start);
        $b = self::dayTs($end);
        if (null === $a || null === $b || $a > $b || (int) (($b - $a) / 86400) + 1 > self::MAX_DAYS) {
            return ['notice' => 'invalid_range'] + $default;
        }

        return ['start' => $start, 'end' => $end, 'notice' => '', 'days' => (int) (($b - $a) / 86400) + 1];
    }

    /** 統計列的來源與專區篩選：回 [以 s 為別名的 FROM／JOIN 片段, 專區篩選的 AND 片段]（$zoneId = 0 不篩選） */
    private static function scope(string $kind, int $zoneId): array
    {
        $st = '`' . self::table('stat') . '` s';
        $zone = self::table('zone');
        $tab = self::table('tab');
        $item = self::table('item');
        if ('zone' === $kind) {
            return [$st . ' LEFT JOIN `' . $zone . '` z ON z.`zone_id` = s.`target_id`', $zoneId > 0 ? ' AND z.`zone_id` = ' . $zoneId : ''];
        }
        if ('tab' === $kind) {
            return [$st . ' LEFT JOIN `' . $tab . '` t ON t.`tab_id` = s.`target_id` LEFT JOIN `' . $zone . '` z ON z.`zone_id` = t.`zone_id`',
                $zoneId > 0 ? ' AND t.`zone_id` = ' . $zoneId : ''];
        }

        return [$st . ' LEFT JOIN `' . $item . '` i ON i.`item_id` = s.`target_id` LEFT JOIN `' . $tab . '` t ON t.`tab_id` = i.`tab_id`'
            . ' LEFT JOIN `' . $zone . '` z ON z.`zone_id` = t.`zone_id`', $zoneId > 0 ? ' AND t.`zone_id` = ' . $zoneId : ''];
    }

    private static function rows(string $sql): array
    {
        $db = $GLOBALS['xoopsDB'];
        $out = [];
        $res = $db->query($sql);
        while ($res && false !== ($r = $db->fetchArray($res))) {
            $out[] = $r;
        }

        return $out;
    }

    /**
     * 統計報表。$range 是 range() 的回傳；$zoneId = 0 為全部專區。
     * 選了某專區：只算該專區自己的專區開啟，以及「目前」屬於該專區的頁籤與項目；已刪除的對象只在全部專區時計入。
     * 排行同分依對象 id 由小到大；項目同點擊依目前讚數多者在前，再依 id。
     * @return array{
     *   totals:array{zone:int,tab:int,item:int},
     *   trend:list<array{date:string,zone:int,tab:int,item:int,total:int,pct:float|int}>,
     *   trend_max:int,
     *   zones:list<array{id:int,title:string,deleted:bool,hits:int}>,
     *   tabs:list<array{id:int,title:string,zone_title:string,deleted:bool,hits:int}>,
     *   items:list<array{id:int,title:string,tab_title:string,zone_title:string,deleted:bool,hits:int,likes:int}>,
     *   has_data:bool
     * }
     */
    public static function report(array $range, int $zoneId): array
    {
        $db = $GLOBALS['xoopsDB'];
        $start = (string) $range['start'];
        $end = (string) $range['end'];
        $zoneId = max(0, $zoneId);
        $between = ' WHERE s.`stat_date` BETWEEN ' . $db->quoteString($start) . ' AND ' . $db->quoteString($end);

        // 每天一列（沒資料補 0）
        $trend = [];
        $a = self::dayTs($start);
        $b = self::dayTs($end);
        for ($ts = $a; null !== $a && $ts <= $b; $ts += 86400) {
            $d = gmdate('Y-m-d', $ts);
            $trend[$d] = ['date' => $d, 'zone' => 0, 'tab' => 0, 'item' => 0, 'total' => 0];
        }
        $totals = ['zone' => 0, 'tab' => 0, 'item' => 0];
        foreach (self::KINDS as $kind) {
            [$from, $zoneWhere] = self::scope($kind, $zoneId);
            $sql = 'SELECT DATE_FORMAT(s.`stat_date`, \'%Y-%m-%d\') AS d, SUM(s.`hits`) AS n FROM ' . $from . $between
                . ' AND s.`kind` = ' . $db->quoteString($kind) . $zoneWhere . ' GROUP BY s.`stat_date`';
            foreach (self::rows($sql) as $r) {
                $d = (string) $r['d'];
                if (isset($trend[$d])) {
                    $trend[$d][$kind] = (int) $r['n'];
                    $trend[$d]['total'] += (int) $r['n'];
                    $totals[$kind] += (int) $r['n'];
                }
            }
        }
        $trend = array_values($trend);
        $max = 0;
        foreach ($trend as $row) {
            $max = max($max, $row['total']);
        }
        // 長條寬度百分比：以範圍內單日最大合計為 100
        foreach ($trend as $i => $row) {
            $trend[$i]['pct'] = $max > 0 ? round($row['total'] * 100 / $max, 1) : 0;
        }

        // 專區排行
        [$from, $zoneWhere] = self::scope('zone', $zoneId);
        $zones = [];
        foreach (self::rows('SELECT s.`target_id` AS id, z.`title` AS title, SUM(s.`hits`) AS n FROM ' . $from . $between
            . ' AND s.`kind` = \'zone\'' . $zoneWhere . ' GROUP BY s.`target_id`, z.`title` ORDER BY n DESC, s.`target_id` ASC') as $r) {
            $zones[] = ['id' => (int) $r['id'], 'title' => (string) $r['title'], 'deleted' => null === $r['title'], 'hits' => (int) $r['n']];
        }

        // 頁籤前 20
        [$from, $zoneWhere] = self::scope('tab', $zoneId);
        $tabs = [];
        foreach (self::rows('SELECT s.`target_id` AS id, t.`title` AS title, z.`title` AS zone_title, SUM(s.`hits`) AS n FROM ' . $from . $between
            . ' AND s.`kind` = \'tab\'' . $zoneWhere . ' GROUP BY s.`target_id`, t.`title`, z.`title` ORDER BY n DESC, s.`target_id` ASC LIMIT ' . self::TOP_TABS) as $r) {
            $tabs[] = ['id' => (int) $r['id'], 'title' => (string) $r['title'], 'zone_title' => (string) $r['zone_title'], 'deleted' => null === $r['title'], 'hits' => (int) $r['n']];
        }

        // 項目前 50
        [$from, $zoneWhere] = self::scope('item', $zoneId);
        $items = [];
        foreach (self::rows('SELECT s.`target_id` AS id, i.`title` AS title, t.`title` AS tab_title, z.`title` AS zone_title, COALESCE(i.`like_count`, 0) AS likes, SUM(s.`hits`) AS n FROM '
            . $from . $between . ' AND s.`kind` = \'item\'' . $zoneWhere
            . ' GROUP BY s.`target_id`, i.`title`, t.`title`, z.`title`, i.`like_count` ORDER BY n DESC, likes DESC, s.`target_id` ASC LIMIT ' . self::TOP_ITEMS) as $r) {
            $items[] = ['id' => (int) $r['id'], 'title' => (string) $r['title'], 'tab_title' => (string) $r['tab_title'], 'zone_title' => (string) $r['zone_title'],
                'deleted' => null === $r['title'], 'hits' => (int) $r['n'], 'likes' => (int) $r['likes']];
        }

        return [
            'totals' => $totals,
            'trend' => $trend,
            'trend_max' => $max,
            'zones' => $zones,
            'tabs' => $tabs,
            'items' => $items,
            'has_data' => array_sum($totals) > 0,
        ];
    }
}
