<?php

namespace XoopsModules\Nkfish_tab;

/**
 * 愛心按讚。decide / rateCheck / makeToken / tokenOk / resolveVoter / cookieOptions 是純函式（可 CLI 測試）；
 * 其餘碰 XOOPS（資料庫、cookie、session）。
 * 身分：登入者 u<uid>；訪客 c<nkt_voter cookie 的 32 碼十六進位>。資料表主鍵 (item_id, voter) 防重複。
 */
final class Like
{
    const COOKIE = 'nkt_voter';
    const COOKIE_DAYS = 365;
    const RATE_LIMIT = 30;
    const RATE_WINDOW = 60;
    /** 可按讚的顯示樣式 */
    const STYLES = ['card', 'image_card'];

    // ---------- 純函式 ----------

    /**
     * 按讚請求的判斷，回傳 ok|not_found|locked|bad_token|too_many。
     * $itemRow = Like::fetchRow 的一列（找不到傳 null），用到 item_enabled、tab_enabled、zone_enabled、tab_content_type、display_style。
     * $canView = 專區關卡是否通過、$tabPassed = 頁籤關卡是否通過（沒密碼時呼叫端傳 true，Gate 本來就這樣回）。
     * 判斷順序：bad_token → too_many → not_found（不存在、停用、非 items 頁籤、非卡片樣式）→ locked。
     */
    public static function decide(?array $itemRow, bool $canView, bool $tabPassed, bool $tokenOk, bool $rateOk): string
    {
        if (!$tokenOk) {
            return 'bad_token';
        }
        if (!$rateOk) {
            return 'too_many';
        }
        if (null === $itemRow
            || empty((int) ($itemRow['item_enabled'] ?? 0))
            || empty((int) ($itemRow['tab_enabled'] ?? 0))
            || empty((int) ($itemRow['zone_enabled'] ?? 0))
            || 'items' !== (string) ($itemRow['tab_content_type'] ?? '')
            || !in_array((string) ($itemRow['display_style'] ?? ''), self::STYLES, true)
        ) {
            return 'not_found';
        }
        if (!$canView || !$tabPassed) {
            return 'locked';
        }

        return 'ok';
    }

    /**
     * 每個 session 的請求頻率限制：$times 為先前被接受的請求時間，視窗內已有 $limit 次就拒絕（被拒的請求不記錄）。
     * 回傳 ['ok' => bool, 'times' => 修剪並更新後的時間陣列]。
     */
    public static function rateCheck(array $times, int $now, int $limit = self::RATE_LIMIT, int $window = self::RATE_WINDOW): array
    {
        $kept = [];
        foreach ($times as $t) {
            if (is_int($t) || (is_string($t) && ctype_digit($t))) {
                $t = (int) $t;
                if ($t > $now - $window && $t <= $now) {
                    $kept[] = $t;
                }
            }
        }
        if (count($kept) >= $limit) {
            return ['ok' => false, 'times' => $kept];
        }
        $kept[] = $now;

        return ['ok' => true, 'times' => $kept];
    }

    /** token = hmac-sha256(session id, 密鑰)；沒有 session id 回空字串 */
    public static function makeToken(string $sessionId, string $secret): string
    {
        return '' === $sessionId ? '' : hash_hmac('sha256', $sessionId, $secret);
    }

    public static function tokenOk(string $given, string $sessionId, string $secret): bool
    {
        $expected = self::makeToken($sessionId, $secret);

        return '' !== $expected && '' !== $given && hash_equals($expected, $given);
    }

    /** 由登入者 uid 與 cookie 值決定身分；uid>0 → u<uid>；cookie 為 32 碼小寫十六進位 → c<值>；否則空字串 */
    public static function resolveVoter(int $uid, string $cookie): string
    {
        if ($uid > 0) {
            return 'u' . $uid;
        }

        return preg_match('/^[0-9a-f]{32}$/', $cookie) ? 'c' . $cookie : '';
    }

    /** 新的 voter cookie 值：32 碼小寫十六進位 */
    public static function newCookieValue(): string
    {
        return bin2hex(random_bytes(16));
    }

    /** setcookie 的屬性：365 天、路徑限模組目錄、HttpOnly、SameSite=Lax、HTTPS 時 Secure */
    public static function cookieOptions(string $xoopsUrl, bool $https, int $now): array
    {
        $base = rtrim((string) parse_url($xoopsUrl, PHP_URL_PATH), '/');

        return [
            'expires' => $now + self::COOKIE_DAYS * 86400,
            'path' => $base . '/modules/nkfish_tab/',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ];
    }

    // ---------- 碰 XOOPS ----------

    private static function table(string $short): string
    {
        return $GLOBALS['xoopsDB']->prefix('nkfish_tab_' . $short);
    }

    private static function uid(): int
    {
        $u = $GLOBALS['xoopsUser'] ?? null;

        return is_object($u) ? (int) $u->uid() : 0;
    }

    private static function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && 'off' !== strtolower((string) $_SERVER['HTTPS'])) {
            return true;
        }

        return 0 === stripos(defined('XOOPS_URL') ? (string) XOOPS_URL : '', 'https://');
    }

    /** token 密鑰：XOOPS_DB_PASS 與 XOOPS_URL 組合後雜湊，不直接輸出 */
    private static function secret(): string
    {
        return hash('sha256', (defined('XOOPS_DB_PASS') ? XOOPS_DB_PASS : '') . '|' . (defined('XOOPS_URL') ? XOOPS_URL : ''));
    }

    /** 目前 session 的按讚 token（頁面內嵌、請求帶回）；沒有 session 時為空字串 */
    public static function token(): string
    {
        return self::makeToken((string) session_id(), self::secret());
    }

    public static function checkToken(string $given): bool
    {
        return self::tokenOk($given, (string) session_id(), self::secret());
    }

    /**
     * 目前身分。登入者 u<uid>；訪客讀 nkt_voter cookie。
     * $create 為真且訪客沒有有效 cookie 時產生並送出 cookie（須在輸出前呼叫）；為假時沒有身分回空字串（頁面顯示用，不發 cookie）。
     */
    public static function voter(bool $create = true): string
    {
        $v = self::resolveVoter(self::uid(), (string) ($_COOKIE[self::COOKIE] ?? ''));
        if ('' !== $v || !$create) {
            return $v;
        }
        $value = self::newCookieValue();
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            setcookie(self::COOKIE, $value, self::cookieOptions(defined('XOOPS_URL') ? (string) XOOPS_URL : '', self::isHttps(), time()));
        }
        $_COOKIE[self::COOKIE] = $value;

        return 'c' . $value;
    }

    /** 一條 JOIN 取出判斷用的項目、頁籤、專區資料；找不到回 null */
    public static function fetchRow(int $itemId): ?array
    {
        $db = $GLOBALS['xoopsDB'];
        $sql = 'SELECT i.`item_id`, i.`enabled` AS item_enabled, i.`display_style`, i.`like_count`,'
            . ' t.`tab_id`, t.`enabled` AS tab_enabled, t.`content_type` AS tab_content_type, t.`pass_hash` AS tab_pass_hash,'
            . ' z.`zone_id`, z.`enabled` AS zone_enabled'
            . ' FROM `' . self::table('item') . '` i'
            . ' JOIN `' . self::table('tab') . '` t ON t.`tab_id` = i.`tab_id`'
            . ' JOIN `' . self::table('zone') . '` z ON z.`zone_id` = t.`zone_id`'
            . ' WHERE i.`item_id` = ' . (int) $itemId;
        $res = $db->query($sql);
        if (!$res || false === ($r = $db->fetchArray($res))) {
            return null;
        }

        return [
            'item_id' => (int) $r['item_id'],
            'item_enabled' => (int) $r['item_enabled'],
            'display_style' => (string) $r['display_style'],
            'like_count' => (int) $r['like_count'],
            'tab_id' => (int) $r['tab_id'],
            'tab_enabled' => (int) $r['tab_enabled'],
            'tab_content_type' => (string) $r['tab_content_type'],
            'tab_pass_hash' => (string) $r['tab_pass_hash'],
            'zone_id' => (int) $r['zone_id'],
            'zone_enabled' => (int) $r['zone_enabled'],
        ];
    }

    /**
     * 切換按讚：已按則收回、未按則新增。回傳 ['liked' => bool, 'count' => int]（count 為處理後的 like_count）。
     * 先 DELETE 看影響列數（1 = 收回，計數減 1 且不低於 0），沒刪到再 INSERT IGNORE（1 = 新增，計數加 1）；
     * 兩者都沒影響列（同時有另一個請求搶先新增）視為已按、不動計數。整段包在交易內。
     */
    public static function toggle(int $itemId, string $voter): array
    {
        $db = $GLOBALS['xoopsDB'];
        $like = self::table('like');
        $item = self::table('item');
        $v = $db->quoteString($voter);
        $db->queryF('START TRANSACTION');
        try {
            $liked = true;
            $db->queryF('DELETE FROM `' . $like . '` WHERE `item_id` = ' . (int) $itemId . ' AND `voter` = ' . $v);
            if ($db->getAffectedRows() > 0) {
                $liked = false;
                $db->queryF('UPDATE `' . $item . '` SET `like_count` = IF(`like_count` > 0, `like_count` - 1, 0) WHERE `item_id` = ' . (int) $itemId);
            } else {
                $db->queryF('INSERT IGNORE INTO `' . $like . '` (`item_id`, `voter`, `create_time`) VALUES (' . (int) $itemId . ', ' . $v . ', ' . time() . ')');
                if ($db->getAffectedRows() > 0) {
                    $db->queryF('UPDATE `' . $item . '` SET `like_count` = `like_count` + 1 WHERE `item_id` = ' . (int) $itemId);
                }
            }
            $res = $db->queryF('SELECT `like_count` FROM `' . $item . '` WHERE `item_id` = ' . (int) $itemId);
            $row = $res ? $db->fetchArray($res) : false;
            $db->queryF('COMMIT');
        } catch (\Throwable $e) {
            $db->queryF('ROLLBACK');
            throw $e;
        }

        return ['liked' => $liked, 'count' => $row ? (int) $row['like_count'] : 0];
    }

    /** 該身分在給定項目中已按讚的項目編號（整數陣列，由小到大）；身分為空或沒有項目回空陣列 */
    public static function likedIds(array $itemIds, string $voter): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $itemIds), static fn($i) => $i > 0)));
        if ('' === $voter || !$ids) {
            return [];
        }
        $db = $GLOBALS['xoopsDB'];
        $res = $db->query('SELECT `item_id` FROM `' . self::table('like') . '` WHERE `voter` = ' . $db->quoteString($voter)
            . ' AND `item_id` IN (' . implode(',', $ids) . ') ORDER BY `item_id`');
        $out = [];
        while ($res && false !== ($r = $db->fetchArray($res))) {
            $out[] = (int) $r['item_id'];
        }

        return $out;
    }

    /**
     * 刪除符合條件之項目的按讚列。$whereSql 是套在項目表（nkfish_tab_item，不加別名）上的條件片段，
     * 與 Cascade::deleteItems 收的條件相同，由呼叫端保證已跳脫；須在項目被刪除「之前」呼叫。
     */
    public static function deleteForItems(string $whereSql): void
    {
        $db = $GLOBALS['xoopsDB'];
        $db->queryF('DELETE FROM `' . self::table('like') . '` WHERE `item_id` IN (SELECT `item_id` FROM `' . self::table('item') . '` WHERE ' . $whereSql . ')');
    }
}
