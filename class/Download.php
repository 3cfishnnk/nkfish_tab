<?php

namespace XoopsModules\Nkfish_tab;

/**
 * 檔案下載關卡。decide / dispositionHeader 是純函式（可 CLI 測試）；fetchRow / emit 碰資料庫或輸出。
 */
final class Download
{
    /**
     * 決定怎麼回應。$row = item JOIN tab JOIN zone 的一列
     * （type、item_enabled、tab_enabled、zone_enabled、zone_id、tab_id、file_name、has_pass 專區有密碼、tab_has_pass 頁籤有密碼）。
     * $canView = 專區關卡是否通過；$tabPassed = 頁籤關卡是否通過（頁籤沒密碼時不影響結果）。
     * 回傳 ['action' => 'send'|'redirect'|'404', 'zone_id' => int, 'tab_id' => int]；
     * tab_id 只在「專區已通過、頁籤未通過」的 redirect 帶頁籤編號，其餘為 0。
     */
    public static function decide(?array $row, bool $canView, bool $fileExists, bool $tabPassed = true): array
    {
        if (null === $row) {
            return ['action' => '404', 'zone_id' => 0, 'tab_id' => 0];
        }
        $zoneId = (int) ($row['zone_id'] ?? 0);
        if ('file' !== ($row['type'] ?? '')) {
            return ['action' => '404', 'zone_id' => $zoneId, 'tab_id' => 0];
        }
        if (empty((int) ($row['item_enabled'] ?? 0)) || empty((int) ($row['tab_enabled'] ?? 0)) || empty((int) ($row['zone_enabled'] ?? 0))) {
            return ['action' => '404', 'zone_id' => $zoneId, 'tab_id' => 0];
        }
        if (!Rules::isStoredName((string) ($row['file_name'] ?? ''))) {
            return ['action' => '404', 'zone_id' => $zoneId, 'tab_id' => 0];
        }
        // 有密碼未通過一律轉址（即使檔案不存在），避免用回應差異探測檔案；先判專區、再判頁籤
        if (!empty((int) ($row['has_pass'] ?? 0)) && !$canView) {
            return ['action' => 'redirect', 'zone_id' => $zoneId, 'tab_id' => 0];
        }
        if (!empty((int) ($row['tab_has_pass'] ?? 0)) && !$tabPassed) {
            return ['action' => 'redirect', 'zone_id' => $zoneId, 'tab_id' => (int) ($row['tab_id'] ?? 0)];
        }
        if (!$fileExists) {
            return ['action' => '404', 'zone_id' => $zoneId, 'tab_id' => 0];
        }

        return ['action' => 'send', 'zone_id' => $zoneId, 'tab_id' => 0];
    }

    /** Content-Disposition 值：ASCII 後備名 + RFC 5987 的 UTF-8 檔名 */
    public static function dispositionHeader(string $origName): string
    {
        $name = str_replace(["\r", "\n"], '', $origName);
        // 非 ASCII 字元以字元為單位換成 _（/u）；不是合法 UTF-8 時退回逐位元組
        $fallback = preg_replace('/[^\x20-\x7E]|["\x5C]/u', '_', $name);
        if (null === $fallback) {
            $fallback = preg_replace('/[^\x20-\x7E]|["\x5C]/', '_', $name);
        }

        return 'attachment; filename="' . $fallback . '"; filename*=UTF-8\'\'' . rawurlencode($name);
    }

    /** 一條 JOIN 查詢取出項目、頁籤、專區資料；找不到回傳 null */
    public static function fetchRow(int $itemId): ?array
    {
        $db = $GLOBALS['xoopsDB'];
        $sql = 'SELECT i.`item_id`, i.`type`, i.`file_name`, i.`orig_name`, i.`enabled` AS item_enabled,'
            . ' t.`tab_id`, t.`enabled` AS tab_enabled, t.`pass_hash` AS tab_pass_hash, z.`zone_id`, z.`enabled` AS zone_enabled, z.`pass_hash`'
            . ' FROM `' . $db->prefix('nkfish_tab_item') . '` i'
            . ' JOIN `' . $db->prefix('nkfish_tab_tab') . '` t ON t.`tab_id` = i.`tab_id`'
            . ' JOIN `' . $db->prefix('nkfish_tab_zone') . '` z ON z.`zone_id` = t.`zone_id`'
            . ' WHERE i.`item_id` = ' . (int) $itemId;
        $res = $db->query($sql);
        if (!$res || false === ($r = $db->fetchArray($res))) {
            return null;
        }

        return [
            'item_id' => (int) $r['item_id'],
            'type' => (string) $r['type'],
            'file_name' => (string) $r['file_name'],
            'orig_name' => (string) $r['orig_name'],
            'item_enabled' => (int) $r['item_enabled'],
            'tab_enabled' => (int) $r['tab_enabled'],
            'tab_id' => (int) $r['tab_id'],
            'tab_has_pass' => '' !== (string) $r['tab_pass_hash'] ? 1 : 0,
            'tab_pass_hash' => (string) $r['tab_pass_hash'],
            'zone_id' => (int) $r['zone_id'],
            'zone_enabled' => (int) $r['zone_enabled'],
            'has_pass' => '' !== (string) $r['pass_hash'] ? 1 : 0,
        ];
    }

    /** 送出檔案：檔頭加原樣輸出內容。呼叫前由呼叫端關 session、清輸出緩衝。 */
    public static function emit(string $path, string $origName): void
    {
        $size = (int) @filesize($path);
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: ' . self::dispositionHeader($origName));
        header('Content-Length: ' . $size);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($path);
    }
}
