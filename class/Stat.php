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
    const TOP_ZERO = 50;
    const TOP_NOTABLE = 10;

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

    /** 日期快捷（純函式）：今天、近 7 天、近 30 天、本學期；end 皆為 $today */
    public static function presets(string $today): array
    {
        $t = self::dayTs($today) ?? self::dayTs(date('Y-m-d'));
        $y = (int) gmdate('Y', $t);
        $mo = (int) gmdate('n', $t);
        if ($mo >= 8) {
            $sem = sprintf('%04d-08-01', $y);
        } elseif ($mo >= 2) {
            $sem = sprintf('%04d-02-01', $y);
        } else {
            $sem = sprintf('%04d-08-01', $y - 1);
        }
        $end = gmdate('Y-m-d', $t);

        return [
            ['key' => 'today', 'start' => $end, 'end' => $end],
            ['key' => 'd7', 'start' => gmdate('Y-m-d', $t - 6 * 86400), 'end' => $end],
            ['key' => 'd30', 'start' => gmdate('Y-m-d', $t - 29 * 86400), 'end' => $end],
            ['key' => 'semester', 'start' => $sem, 'end' => $end],
        ];
    }

    /** 前期區間（純函式）：天數相同、結束日為輸入起日的前一天 */
    public static function priorRange(array $range): array
    {
        $a = self::dayTs($range['start'] ?? null);
        $b = self::dayTs($range['end'] ?? null);
        if (null === $a || null === $b) {
            return ['start' => (string) ($range['start'] ?? ''), 'end' => (string) ($range['end'] ?? '')];
        }
        $days = (int) (($b - $a) / 86400) + 1;

        return ['start' => gmdate('Y-m-d', $a - $days * 86400), 'end' => gmdate('Y-m-d', $a - 86400)];
    }

    /** 與前期比較的變化（純函式）：dir = up／down／flat／new／none，pct 為整數百分比（絕對值） */
    public static function pctChange(int $cur, int $prev): array
    {
        if ($prev > 0) {
            $p = (int) round(($cur - $prev) / $prev * 100);
            if (0 === $p) {
                return ['dir' => 'flat', 'pct' => 0];
            }

            return ['dir' => $p > 0 ? 'up' : 'down', 'pct' => abs($p)];
        }

        return ['dir' => $cur > 0 ? 'new' : 'none', 'pct' => 0];
    }

    /**
     * 趨勢圖座標（純函式）：把 [['label','hits','prior_hits'],...] 轉成內嵌 SVG 用的座標與 path。
     * 點數 < 2 不輸出 area／line／prior_line；本期全為 0 時 area 為空字串，line 貼底線。
     * 每個 dot 有 label、hits；tip 為「標籤：點擊數」，$unit 不為空時尾端加空格與單位（單位由呼叫端依語系給）。
     */
    public static function chartPoints(array $points, int $width = 720, int $height = 220, int $pad = 24, string $unit = ''): array
    {
        $axisY = (float) ($height - $pad);
        $out = [
            'width' => $width,
            'height' => $height,
            'max' => 1,
            'dots' => [],
            'area' => '',
            'line' => '',
            'prior_line' => '',
            'axis_y' => $axisY,
        ];
        $n = count($points);
        if (0 === $n) {
            return $out;
        }
        $points = array_values($points);
        $max = 1;
        $anyHit = false;
        foreach ($points as $p) {
            $h = (int) ($p['hits'] ?? 0);
            $max = max($max, $h, (int) ($p['prior_hits'] ?? 0));
            $anyHit = $anyHit || $h > 0;
        }
        $out['max'] = $max;
        $plotW = $width - 2 * $pad;
        $plotH = $height - 2 * $pad;
        $xs = [];
        $ys = [];
        $pys = [];
        foreach ($points as $i => $p) {
            $x = $n >= 2 ? $pad + $i * $plotW / ($n - 1) : $width / 2;
            $hits = (int) ($p['hits'] ?? 0);
            $xs[$i] = round((float) $x, 1);
            $ys[$i] = round($axisY - $hits / $max * $plotH, 1);
            $pys[$i] = round($axisY - (int) ($p['prior_hits'] ?? 0) / $max * $plotH, 1);
            $label = (string) ($p['label'] ?? '');
            $out['dots'][] = ['x' => $xs[$i], 'y' => $ys[$i], 'label' => $label, 'hits' => $hits,
                'tip' => $label . '：' . $hits . ('' !== $unit ? ' ' . $unit : '')];
        }
        if ($n < 2) {
            return $out;
        }
        $path = static function (array $x, array $y): string {
            $parts = [];
            foreach ($x as $i => $xv) {
                $parts[] = ($i ? 'L ' : 'M ') . $xv . ' ' . $y[$i];
            }

            return implode(' ', $parts);
        };
        $out['line'] = $path($xs, $ys);
        $out['prior_line'] = $path($xs, $pys);
        if ($anyHit) {
            $out['area'] = $out['line'] . ' L ' . $xs[$n - 1] . ' ' . $axisY . ' L ' . $xs[0] . ' ' . $axisY . ' Z';
        }

        return $out;
    }

    /**
     * 日／週／月彙總（純函式）。$daily 為 ['Y-m-d' => 點擊數]，缺的日期視為 0。
     * @return array<int,array{label:string,hits:int,days:int}>
     */
    public static function buckets(array $daily, string $start, string $end, string $group): array
    {
        $a = self::dayTs($start);
        $b = self::dayTs($end);
        if (null === $a || null === $b || $a > $b) {
            return [];
        }
        $out = [];
        $idx = [];
        for ($t = $a; $t <= $b; $t += 86400) {
            $d = gmdate('Y-m-d', $t);
            if ('week' === $group) {
                $key = gmdate('Y-m-d', $t - ((int) gmdate('N', $t) - 1) * 86400);
                $label = ($idx[$key] ?? null) === null ? $d : null;
            } elseif ('month' === $group) {
                $key = gmdate('Y-m', $t);
                $label = $key;
            } else {
                $key = $d;
                $label = $d;
            }
            if (!isset($idx[$key])) {
                $idx[$key] = count($out);
                $out[] = ['label' => (string) $label, 'hits' => 0, 'days' => 0];
            }
            $i = $idx[$key];
            $out[$i]['hits'] += (int) ($daily[$d] ?? 0);
            ++$out[$i]['days'];
        }

        return $out;
    }

    /**
     * 前期比較點位（純函式）：依本期每個點位的天數，從 $priorStart 起逐日往後切片加總前期每日點擊。
     * 回傳與 $buckets 同長度的整數陣列；前期缺的日期當 0。
     * @param array<int,array{days:int}> $buckets buckets() 的本期結果
     * @param array<string,int> $priorDaily ['Y-m-d' => 點擊數]
     * @return int[]
     */
    public static function priorBuckets(array $buckets, array $priorDaily, string $priorStart): array
    {
        $t = self::dayTs($priorStart);
        $out = [];
        foreach ($buckets as $b) {
            $sum = 0;
            $n = max(0, (int) ($b['days'] ?? 0));
            for ($i = 0; $i < $n; $i++) {
                if (null !== $t) {
                    $sum += (int) ($priorDaily[gmdate('Y-m-d', $t)] ?? 0);
                    $t += 86400;
                }
            }
            $out[] = $sum;
        }

        return $out;
    }

    /**
     * 星期分布（純函式）：週一到週日七筆，pct 為相對最大值的百分比。
     * @return array<int,array{label:string,hits:int,pct:int}>
     */
    public static function weekdays(array $daily): array
    {
        $labels = ['一', '二', '三', '四', '五', '六', '日'];
        $sum = array_fill(0, 7, 0);
        foreach ($daily as $d => $hits) {
            $t = self::dayTs((string) $d);
            if (null === $t) {
                continue;
            }
            $sum[(int) gmdate('N', $t) - 1] += (int) $hits;
        }
        $max = max($sum);
        $out = [];
        foreach ($labels as $i => $label) {
            $out[] = ['label' => $label, 'hits' => $sum[$i], 'pct' => $max > 0 ? (int) round($sum[$i] / $max * 100) : 0];
        }

        return $out;
    }

    /**
     * 篩選參數正規化（純函式）。
     * @param array $zones [['zone_id'=>int,'title'=>string], ...]
     * @param array $tabs  [['tab_id'=>int,'zone_id'=>int,'title'=>string], ...]
     */
    public static function filters(array $get, array $zones, array $tabs): array
    {
        $zoneId = (int) ($get['zone_id'] ?? 0);
        $tabId = (int) ($get['tab_id'] ?? 0);
        $zoneTitle = '';
        $tabTitle = '';
        $zoneMap = [];
        foreach ($zones as $z) {
            $zoneMap[(int) $z['zone_id']] = (string) $z['title'];
        }
        $tabMap = [];
        foreach ($tabs as $tb) {
            $tabMap[(int) $tb['tab_id']] = ['zone_id' => (int) $tb['zone_id'], 'title' => (string) $tb['title']];
        }
        if (!isset($zoneMap[$zoneId])) {
            $zoneId = 0;
        }
        if (!isset($tabMap[$tabId])) {
            $tabId = 0;
        }
        if ($tabId > 0) {
            if (0 === $zoneId) {
                $zoneId = $tabMap[$tabId]['zone_id'];
                if (!isset($zoneMap[$zoneId])) {
                    $zoneId = 0;
                }
            } elseif ($tabMap[$tabId]['zone_id'] !== $zoneId) {
                $tabId = 0;
            }
        }
        if ($zoneId > 0) {
            $zoneTitle = $zoneMap[$zoneId];
        }
        if ($tabId > 0) {
            $tabTitle = $tabMap[$tabId]['title'];
        }
        $type = (string) ($get['type'] ?? '');
        $group = (string) ($get['group'] ?? '');
        $sort = (string) ($get['sort'] ?? '');

        return [
            'zone_id' => $zoneId,
            'tab_id' => $tabId,
            'type' => in_array($type, ['link', 'file'], true) ? $type : 'all',
            'group' => in_array($group, ['week', 'month'], true) ? $group : 'day',
            'sort' => 'likes' === $sort ? 'likes' : 'clicks',
            'zone_title' => $zoneTitle,
            'tab_title' => $tabTitle,
        ];
    }

    /**
     * 統計列的來源與範圍篩選：回 [以 s 為別名的 FROM／JOIN 片段, 篩選的 AND 片段]。
     * $f 是 filters() 的回傳（只用 zone_id、tab_id、type）。
     * - 專區：zone_id 限該專區；頁籤與項目限其目前所屬專區／頁籤；type 只作用在項目（i.type）。
     * - 已刪除的對象（LEFT JOIN 找不到）只在沒有任何專區／頁籤／類型條件時留下，因為這些條件都比對 JOIN 欄位。
     */
    private static function scope(string $kind, array $f): array
    {
        $db = $GLOBALS['xoopsDB'];
        $zoneId = max(0, (int) ($f['zone_id'] ?? 0));
        $tabId = max(0, (int) ($f['tab_id'] ?? 0));
        $type = (string) ($f['type'] ?? 'all');
        $st = '`' . self::table('stat') . '` s';
        $zone = self::table('zone');
        $tab = self::table('tab');
        $item = self::table('item');
        if ('zone' === $kind) {
            return [$st . ' LEFT JOIN `' . $zone . '` z ON z.`zone_id` = s.`target_id`', $zoneId > 0 ? ' AND z.`zone_id` = ' . $zoneId : ''];
        }
        $where = $zoneId > 0 ? ' AND t.`zone_id` = ' . $zoneId : '';
        if ($tabId > 0) {
            $where .= ' AND t.`tab_id` = ' . $tabId;
        }
        if ('tab' === $kind) {
            return [$st . ' LEFT JOIN `' . $tab . '` t ON t.`tab_id` = s.`target_id` LEFT JOIN `' . $zone . '` z ON z.`zone_id` = t.`zone_id`', $where];
        }
        if (in_array($type, ['link', 'file'], true)) {
            $where .= ' AND i.`type` = ' . $db->quoteString($type);
        }

        return [$st . ' LEFT JOIN `' . $item . '` i ON i.`item_id` = s.`target_id` LEFT JOIN `' . $tab . '` t ON t.`tab_id` = i.`tab_id`'
            . ' LEFT JOIN `' . $zone . '` z ON z.`zone_id` = t.`zone_id`', $where];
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
     * 全部頁籤（篩選下拉用），一條查詢：依專區 sort、zone_id、頁籤 sort、tab_id 排序。
     * @return array<int,array{tab_id:int,zone_id:int,title:string}>
     */
    public static function allTabs(): array
    {
        $out = [];
        foreach (self::rows('SELECT t.`tab_id`, t.`zone_id`, t.`title` FROM `' . self::table('tab') . '` t INNER JOIN `' . self::table('zone')
            . '` z ON z.`zone_id` = t.`zone_id` ORDER BY z.`sort` ASC, z.`zone_id` ASC, t.`sort` ASC, t.`tab_id` ASC') as $r) {
            $out[] = ['tab_id' => (int) $r['tab_id'], 'zone_id' => (int) $r['zone_id'], 'title' => (string) $r['title']];
        }

        return $out;
    }

    /**
     * 統計報表。$range 是 range() 的回傳；$filters 是 filters() 的回傳（zone_id／tab_id／type／group 有作用）。
     * 範圍規則見 scope()：選專區只算該專區自己的專區開啟與「目前」屬於它的頁籤、項目；選頁籤再限該頁籤；
     * type 只限制項目數字；已刪除的對象只在全部專區、無頁籤、（項目另需 type=all）時計入。
     * 排行同分依對象 id 由小到大；項目同點擊依目前讚數多者在前，再依 id。
     * 本期與前期各類別合計用同一條 SUM(CASE) 查詢；項目每日點擊（本期＋前期）一條查詢，趨勢、星期、最忙的一天都由它在 PHP 算。
     * trend 維持舊形狀（每天一列，供舊樣板），新結構放 trend2。
     * @return array<string,mixed>
     */
    public static function report(array $range, array $filters): array
    {
        $db = $GLOBALS['xoopsDB'];
        $start = (string) $range['start'];
        $end = (string) $range['end'];
        $f = [
            'zone_id' => max(0, (int) ($filters['zone_id'] ?? 0)),
            'tab_id' => max(0, (int) ($filters['tab_id'] ?? 0)),
            'type' => in_array($filters['type'] ?? '', ['link', 'file'], true) ? $filters['type'] : 'all',
            'group' => in_array($filters['group'] ?? '', ['week', 'month'], true) ? $filters['group'] : 'day',
        ];
        $prior = self::priorRange($range);
        $pStart = $prior['start'];
        $pEnd = $prior['end'];
        $q = static fn(string $d): string => $db->quoteString($d);
        $between = ' WHERE s.`stat_date` BETWEEN ' . $q($start) . ' AND ' . $q($end);

        // 各類別本期／前期合計：同一條查詢
        $cur = ['zone' => 0, 'tab' => 0, 'item' => 0];
        $pri = ['zone' => 0, 'tab' => 0, 'item' => 0];
        foreach (self::KINDS as $kind) {
            [$from, $zoneWhere] = self::scope($kind, $f);
            $sql = 'SELECT SUM(CASE WHEN s.`stat_date` BETWEEN ' . $q($start) . ' AND ' . $q($end) . ' THEN s.`hits` ELSE 0 END) AS cur,'
                . ' SUM(CASE WHEN s.`stat_date` BETWEEN ' . $q($pStart) . ' AND ' . $q($pEnd) . ' THEN s.`hits` ELSE 0 END) AS pri FROM ' . $from
                . ' WHERE s.`stat_date` BETWEEN ' . $q($pStart) . ' AND ' . $q($end) . ' AND s.`kind` = ' . $q($kind) . $zoneWhere;
            foreach (self::rows($sql) as $r) {
                $cur[$kind] = (int) $r['cur'];
                $pri[$kind] = (int) $r['pri'];
            }
        }

        // 項目每日點擊（本期＋前期）
        [$from, $zoneWhere] = self::scope('item', $f);
        $dailyAll = [];
        foreach (self::rows('SELECT DATE_FORMAT(s.`stat_date`, \'%Y-%m-%d\') AS d, SUM(s.`hits`) AS n FROM ' . $from
            . ' WHERE s.`stat_date` BETWEEN ' . $q($pStart) . ' AND ' . $q($end) . ' AND s.`kind` = \'item\'' . $zoneWhere . ' GROUP BY s.`stat_date`') as $r) {
            $dailyAll[(string) $r['d']] = (int) $r['n'];
        }
        $daily = [];
        $priorDaily = [];
        foreach ($dailyAll as $d => $n) {
            if ($d >= $start && $d <= $end) {
                $daily[$d] = $n;
            } elseif ($d >= $pStart && $d <= $pEnd) {
                $priorDaily[$d] = $n;
            }
        }

        // 舊形狀趨勢：每天一列（沒資料補 0）；項目欄取自上面的每日查詢
        $trendOld = [];
        $a = self::dayTs($start);
        $b = self::dayTs($end);
        for ($ts = $a; null !== $a && $ts <= $b; $ts += 86400) {
            $d = gmdate('Y-m-d', $ts);
            $trendOld[$d] = ['date' => $d, 'zone' => 0, 'tab' => 0, 'item' => (int) ($daily[$d] ?? 0), 'total' => (int) ($daily[$d] ?? 0)];
        }
        foreach (['zone', 'tab'] as $kind) {
            [$from, $zoneWhere] = self::scope($kind, $f);
            $sql = 'SELECT DATE_FORMAT(s.`stat_date`, \'%Y-%m-%d\') AS d, SUM(s.`hits`) AS n FROM ' . $from . $between
                . ' AND s.`kind` = ' . $q($kind) . $zoneWhere . ' GROUP BY s.`stat_date`';
            foreach (self::rows($sql) as $r) {
                $d = (string) $r['d'];
                if (isset($trendOld[$d])) {
                    $trendOld[$d][$kind] = (int) $r['n'];
                    $trendOld[$d]['total'] += (int) $r['n'];
                }
            }
        }
        $trendOld = array_values($trendOld);
        $max = 0;
        foreach ($trendOld as $row) {
            $max = max($max, $row['total']);
        }
        foreach ($trendOld as $i => $row) {
            $trendOld[$i]['pct'] = $max > 0 ? round($row['total'] * 100 / $max, 1) : 0;
        }

        // 新結構趨勢：本期點位補前期同位置點擊
        $points = self::buckets($daily, $start, $end, $f['group']);
        foreach (self::priorBuckets($points, $priorDaily, $pStart) as $i => $n) {
            $points[$i]['prior_hits'] = $n;
        }
        $unit = defined('_AM_NKFISH_TAB_STATS_TIP_UNIT') ? (string) constant('_AM_NKFISH_TAB_STATS_TIP_UNIT') : '';

        // 最忙的一天：項目點擊最多，同點擊取較早日期
        $busiest = null;
        $labels = ['一', '二', '三', '四', '五', '六', '日'];
        ksort($daily);
        foreach ($daily as $d => $n) {
            if ($n > 0 && (null === $busiest || $n > $busiest['hits'])) {
                $ts = self::dayTs($d);
                $busiest = ['date' => $d, 'weekday' => $labels[(int) gmdate('N', (int) $ts) - 1], 'hits' => $n];
            }
        }

        $days = max(1, (int) ($range['days'] ?? 1));
        $avgCur = round($cur['item'] / $days, 1);
        $avgPrior = round($pri['item'] / $days, 1);
        $kpi = [
            'item' => ['value' => $cur['item'], 'change' => self::pctChange($cur['item'], $pri['item'])],
            'zone' => ['value' => $cur['zone'], 'change' => self::pctChange($cur['zone'], $pri['zone'])],
            'tab' => ['value' => $cur['tab'], 'change' => self::pctChange($cur['tab'], $pri['tab'])],
            // 前後期天數相同，平均的增減等於合計的增減
            'avg' => ['value' => $avgCur, 'prior' => $avgPrior, 'change' => self::pctChange($cur['item'], $pri['item'])],
            'busiest' => $busiest,
        ];

        // 專區排行
        [$from, $zoneWhere] = self::scope('zone', $f);
        $zones = [];
        foreach (self::rows('SELECT s.`target_id` AS id, z.`title` AS title, SUM(s.`hits`) AS n FROM ' . $from . $between
            . ' AND s.`kind` = \'zone\'' . $zoneWhere . ' GROUP BY s.`target_id`, z.`title` ORDER BY n DESC, s.`target_id` ASC') as $r) {
            $zones[] = ['id' => (int) $r['id'], 'title' => (string) $r['title'], 'deleted' => null === $r['title'], 'hits' => (int) $r['n']];
        }

        // 頁籤前 20
        [$from, $zoneWhere] = self::scope('tab', $f);
        $tabs = [];
        foreach (self::rows('SELECT s.`target_id` AS id, t.`title` AS title, z.`title` AS zone_title, SUM(s.`hits`) AS n FROM ' . $from . $between
            . ' AND s.`kind` = \'tab\'' . $zoneWhere . ' GROUP BY s.`target_id`, t.`title`, z.`title` ORDER BY n DESC, s.`target_id` ASC LIMIT ' . self::TOP_TABS) as $r) {
            $tabs[] = ['id' => (int) $r['id'], 'title' => (string) $r['title'], 'zone_title' => (string) $r['zone_title'], 'deleted' => null === $r['title'], 'hits' => (int) $r['n']];
        }

        // 項目前 50
        [$from, $zoneWhere] = self::scope('item', $f);
        $items = [];
        foreach (self::rows('SELECT s.`target_id` AS id, i.`title` AS title, t.`title` AS tab_title, z.`title` AS zone_title, COALESCE(i.`like_count`, 0) AS likes, SUM(s.`hits`) AS n FROM '
            . $from . $between . ' AND s.`kind` = \'item\'' . $zoneWhere
            . ' GROUP BY s.`target_id`, i.`title`, t.`title`, z.`title`, i.`like_count` ORDER BY ' . ('likes' === ($filters['sort'] ?? '') ? 'likes DESC, n DESC' : 'n DESC, likes DESC') . ', s.`target_id` ASC LIMIT ' . self::TOP_ITEMS) as $r) {
            $items[] = ['id' => (int) $r['id'], 'title' => (string) $r['title'], 'tab_title' => (string) $r['tab_title'], 'zone_title' => (string) $r['zone_title'],
                'deleted' => null === $r['title'], 'hits' => (int) $r['n'], 'likes' => (int) $r['likes']];
        }

        // ---- 現存項目範圍（零點擊、成長、下滑、讚數）：a＝每項目本期 c／前期 p 的點擊合計 ----
        $iw = $f['zone_id'] > 0 ? ' AND t.`zone_id` = ' . $f['zone_id'] : '';
        if ($f['tab_id'] > 0) {
            $iw .= ' AND t.`tab_id` = ' . $f['tab_id'];
        }
        if ('all' !== $f['type']) {
            $iw .= ' AND i.`type` = ' . $db->quoteString($f['type']);
        }
        $iFrom = ' FROM `' . self::table('item') . '` i INNER JOIN `' . self::table('tab') . '` t ON t.`tab_id` = i.`tab_id`'
            . ' INNER JOIN `' . self::table('zone') . '` z ON z.`zone_id` = t.`zone_id`'
            . ' LEFT JOIN (SELECT s.`target_id` AS id,'
            . ' SUM(CASE WHEN s.`stat_date` BETWEEN ' . $q($start) . ' AND ' . $q($end) . ' THEN s.`hits` ELSE 0 END) AS c,'
            . ' SUM(CASE WHEN s.`stat_date` BETWEEN ' . $q($pStart) . ' AND ' . $q($pEnd) . ' THEN s.`hits` ELSE 0 END) AS p'
            . ' FROM `' . self::table('stat') . '` s WHERE s.`kind` = \'item\' AND s.`stat_date` BETWEEN ' . $q($pStart) . ' AND ' . $q($end)
            . ' GROUP BY s.`target_id`) a ON a.`id` = i.`item_id`'
            . ' WHERE 1 = 1' . $iw;
        $iSel = 'SELECT i.`item_id` AS id, i.`title` AS title, t.`title` AS tab_title, z.`title` AS zone_title';
        $enabled = 0;
        $clickedN = 0;
        foreach (self::rows('SELECT COUNT(*) AS en, SUM(CASE WHEN COALESCE(a.`c`, 0) > 0 THEN 1 ELSE 0 END) AS cl' . $iFrom . ' AND i.`enabled` = 1') as $r) {
            $enabled = (int) $r['en'];
            $clickedN = (int) $r['cl'];
        }
        $kpi['clicked_items'] = $clickedN;
        $kpi['enabled_items'] = $enabled;
        $kpi['zero_items'] = $enabled - $clickedN;
        $zero = [];
        foreach (self::rows($iSel . ', i.`type` AS type' . $iFrom . ' AND i.`enabled` = 1 AND COALESCE(a.`c`, 0) = 0'
            . ' ORDER BY z.`sort` ASC, z.`zone_id` ASC, t.`sort` ASC, t.`tab_id` ASC, i.`sort` ASC, i.`item_id` ASC LIMIT ' . self::TOP_ZERO) as $r) {
            $zero[] = ['id' => (int) $r['id'], 'title' => (string) $r['title'], 'tab_title' => (string) $r['tab_title'],
                'zone_title' => (string) $r['zone_title'], 'type' => (string) $r['type']];
        }
        $diffList = static function (string $cond, string $order) use ($iSel, $iFrom): array {
            $out = [];
            foreach (self::rows($iSel . ', COALESCE(a.`c`, 0) AS cur, COALESCE(a.`p`, 0) AS pri' . $iFrom . ' AND ' . $cond . ' ORDER BY ' . $order . ' LIMIT ' . self::TOP_NOTABLE) as $r) {
                $out[] = ['id' => (int) $r['id'], 'title' => (string) $r['title'], 'tab_title' => (string) $r['tab_title'], 'zone_title' => (string) $r['zone_title'],
                    'current' => (int) $r['cur'], 'prior' => (int) $r['pri'], 'diff' => abs((int) $r['cur'] - (int) $r['pri'])];
            }

            return $out;
        };
        $growth = $diffList('COALESCE(a.`c`, 0) > COALESCE(a.`p`, 0)', '(COALESCE(a.`c`, 0) - COALESCE(a.`p`, 0)) DESC, COALESCE(a.`c`, 0) DESC, i.`item_id` ASC');
        $decline = $diffList('COALESCE(a.`p`, 0) > COALESCE(a.`c`, 0)', '(COALESCE(a.`p`, 0) - COALESCE(a.`c`, 0)) DESC, i.`item_id` ASC');
        $likes = [];
        foreach (self::rows($iSel . ', i.`like_count` AS likes, COALESCE(a.`c`, 0) AS cur' . $iFrom . ' AND i.`like_count` > 0'
            . ' ORDER BY i.`like_count` DESC, i.`item_id` ASC LIMIT ' . self::TOP_NOTABLE) as $r) {
            $likes[] = ['id' => (int) $r['id'], 'title' => (string) $r['title'], 'tab_title' => (string) $r['tab_title'], 'zone_title' => (string) $r['zone_title'],
                'likes' => (int) $r['likes'], 'clicks' => (int) $r['cur']];
        }
        $notable = ['growth' => $growth, 'decline' => $decline, 'zero' => $zero, 'zero_total' => $kpi['zero_items'], 'likes' => $likes];

        // ---- 逐層鑽取卡片：每個專區／頁籤的項目點擊（本期 c、前期 p）依 scope('item') 的範圍與類型篩選 ----
        [$from, $zoneWhere] = self::scope('item', $f);
        $clickSum = 'SUM(CASE WHEN s.`stat_date` BETWEEN ' . $q($start) . ' AND ' . $q($end) . ' THEN s.`hits` ELSE 0 END) AS c,'
            . ' SUM(CASE WHEN s.`stat_date` BETWEEN ' . $q($pStart) . ' AND ' . $q($pEnd) . ' THEN s.`hits` ELSE 0 END) AS p';
        $clickWhere = ' WHERE s.`stat_date` BETWEEN ' . $q($pStart) . ' AND ' . $q($end) . ' AND s.`kind` = \'item\'' . $zoneWhere;
        $zoneCards = [];
        $tabRank = [];
        $tabCards = [];
        if (0 === $f['zone_id'] && 0 === $f['tab_id']) {
            $zc = [];
            foreach (self::rows('SELECT s.`target_id` AS id, z.`title` AS title, SUM(s.`hits`) AS n FROM `' . self::table('stat') . '` s LEFT JOIN `' . self::table('zone')
                . '` z ON z.`zone_id` = s.`target_id`' . $between . ' AND s.`kind` = \'zone\' GROUP BY s.`target_id`, z.`title`') as $r) {
                $zc[(int) $r['id']] = ['title' => $r['title'], 'opens' => (int) $r['n'], 'c' => 0, 'p' => 0];
            }
            foreach (self::rows('SELECT z.`zone_id` AS id, z.`title` AS title, ' . $clickSum . ' FROM ' . $from . $clickWhere
                . ' AND z.`zone_id` IS NOT NULL GROUP BY z.`zone_id`, z.`title`') as $r) {
                $id = (int) $r['id'];
                $zc[$id] = ['title' => $r['title'], 'opens' => $zc[$id]['opens'] ?? 0, 'c' => (int) $r['c'], 'p' => (int) $r['p']];
            }
            foreach ($zc as $id => $z) {
                if ($z['opens'] > 0 || $z['c'] > 0) {
                    $zoneCards[] = ['id' => $id, 'title' => (string) $z['title'], 'deleted' => null === $z['title'], 'opens' => $z['opens'], 'clicks' => $z['c'],
                        'share' => $cur['item'] > 0 ? (int) round($z['c'] * 100 / $cur['item']) : 0, 'change' => self::pctChange($z['c'], $z['p'])];
                }
            }
            usort($zoneCards, static fn(array $x, array $y): int => [$y['opens'], $x['id']] <=> [$x['opens'], $y['id']]);
            foreach ($tabs as $t) {
                $tabRank[] = $t + ['selects' => $t['hits']];
            }
        } elseif ($f['zone_id'] > 0 && 0 === $f['tab_id']) {
            $selects = [];
            foreach (self::rows('SELECT s.`target_id` AS id, SUM(s.`hits`) AS n FROM `' . self::table('stat') . '` s' . $between . ' AND s.`kind` = \'tab\' GROUP BY s.`target_id`') as $r) {
                $selects[(int) $r['id']] = (int) $r['n'];
            }
            $tc = [];
            foreach (self::rows('SELECT t.`tab_id` AS id, ' . $clickSum . ' FROM ' . $from . $clickWhere . ' AND t.`tab_id` IS NOT NULL GROUP BY t.`tab_id`') as $r) {
                $tc[(int) $r['id']] = [(int) $r['c'], (int) $r['p']];
            }
            foreach (self::rows('SELECT t.`tab_id` AS id, t.`title` AS title FROM `' . self::table('tab') . '` t WHERE t.`zone_id` = ' . $f['zone_id']
                . ' ORDER BY t.`sort` ASC, t.`tab_id` ASC') as $r) {
                $id = (int) $r['id'];
                $sel = $selects[$id] ?? 0;
                [$c, $p] = $tc[$id] ?? [0, 0];
                $tabCards[] = ['id' => $id, 'title' => (string) $r['title'], 'selects' => $sel, 'clicks' => $c, 'change' => self::pctChange($c, $p),
                    'rate' => $sel > 0 ? (int) round($c * 100 / $sel) : null];
            }
        }

        return [
            'filters' => $filters,
            'prior' => $prior,
            'kpi' => $kpi,
            'trend2' => ['points' => $points, 'svg' => self::chartPoints($points, 720, 220, 24, $unit), 'group' => $f['group']],
            'weekdays' => self::weekdays($daily),
            'totals' => $cur,
            'trend' => $trendOld,
            'trend_max' => $max,
            'zones' => $zones,
            'tabs' => $tabs,
            'items' => $items,
            'zone_cards' => $zoneCards,
            'tab_rank' => $tabRank,
            'tab_cards' => $tabCards,
            'notable' => $notable,
            'has_data' => array_sum($cur) > 0,
        ];
    }
}