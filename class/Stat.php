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
}
