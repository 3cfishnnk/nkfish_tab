<?php

namespace XoopsModules\Nkfish_tab;

/**
 * 純函式規則集中處：不碰資料庫、不用 XOOPS 常數，方便 CLI 測試。
 */
final class Rules
{
    const ALLOWED_EXT = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'txt', 'csv', 'zip', 'jpg', 'jpeg', 'png', 'gif'];

    // 前臺顯示樣式（text 為預設）與預設色票八色 key
    const STYLES = ['text', 'button', 'card', 'image_card', 'tile'];
    const COLORS = ['blue', 'purple', 'pink', 'red', 'orange', 'green', 'teal', 'gray'];

    // 專區頁籤列樣式（四種）與頁籤色票（十色，獨立於項目色票 COLORS）
    const TAB_STYLES = ['folder', 'underline', 'topline', 'topline_fade'];
    const TAB_COLORS = ['blue', 'indigo', 'purple', 'magenta', 'red', 'orange', 'green', 'teal', 'slate', 'brown'];

    // 頁籤項目版面：mixed 依各項目樣式（預設）、columns 分欄清單（整個頁籤只顯示標題）
    const TAB_LAYOUTS = ['mixed', 'columns'];

    // 頁籤內容類型（項目清單／HTML 頁面）與 HTML 內容長度上限（字元）
    const TAB_CONTENT_TYPES = ['items', 'html'];
    const HTML_MAX = 200000;

    const SORT_MIN = 0;
    const SORT_MAX = 32767;

    /** 排序數字夾在 0–32767；非數字回 0 */
    public static function clampSort($v): int
    {
        return is_numeric($v) ? max(self::SORT_MIN, min(self::SORT_MAX, (int) $v)) : 0;
    }

    /** 位元組轉人類可讀大小：B / KB / MB / GB（KB 以上取一位小數） */
    public static function formatSize(int $bytes): string
    {
        if ($bytes < 1024) {
            return max(0, $bytes) . ' B';
        }
        $units = ['KB', 'MB', 'GB'];
        $n = $bytes / 1024;
        $i = 0;
        while ($n >= 1024 && $i < count($units) - 1) {
            $n /= 1024;
            $i++;
        }

        return number_format($n, 1, '.', '') . ' ' . $units[$i];
    }

    /** 外部連結只接受 http／https 且有 host */
    public static function validUrl(string $url): bool
    {
        $url = trim($url);
        if ($url === '') {
            return false;
        }
        $p = parse_url($url);
        if (!is_array($p) || empty($p['scheme']) || !isset($p['host']) || $p['host'] === '') {
            return false;
        }
        return in_array(strtolower($p['scheme']), ['http', 'https'], true);
    }

    /** 顯示樣式必須是五種之一（嚴格比對，空字串不算；空值轉 text 由呼叫端處理） */
    public static function validStyle(string $style): bool
    {
        return in_array($style, self::STYLES, true);
    }

    /** 頁籤列樣式必須是四種之一（嚴格比對，空字串不算；空值轉 folder 由呼叫端處理） */
    public static function validTabStyle(string $style): bool
    {
        return in_array($style, self::TAB_STYLES, true);
    }

    /** 頁籤項目版面必須是 mixed 或 columns（嚴格比對，空字串不算） */
    public static function validTabLayout(string $layout): bool
    {
        return in_array($layout, self::TAB_LAYOUTS, true);
    }

    /** 頁籤列色票：十色 key 或空字串（空字串表示用樣式預設色） */
    public static function validTabColor(string $color): bool
    {
        return $color === '' || in_array($color, self::TAB_COLORS, true);
    }

    /** 頁籤每列欄數：只接受整數 1–6（整數型別或純數字字串；'3.5'、'abc'、空字串、0、7 都不行） */
    public static function validColumns($v): bool
    {
        if (is_int($v)) {
            return $v >= 1 && $v <= 6;
        }

        return is_string($v) && preg_match('/\A[1-6]\z/', $v) === 1;
    }

    /** 色票：八色 key 或空字串（空字串表示用樣式預設色） */
    public static function validColor(string $color): bool
    {
        return $color === '' || in_array($color, self::COLORS, true);
    }

    /** 小寫副檔名（無副檔名回空字串） */
    public static function extOf(string $origName): string
    {
        return strtolower((string) pathinfo($origName, PATHINFO_EXTENSION));
    }

    public static function allowedExt(string $ext): bool
    {
        return in_array(strtolower($ext), self::ALLOWED_EXT, true);
    }

    /** 32 個小寫十六進位 + 點 + 小寫副檔名 */
    public static function newStoredName(string $ext): string
    {
        return bin2hex(random_bytes(16)) . '.' . strtolower($ext);
    }

    public static function isStoredName(string $name): bool
    {
        return (bool) preg_match('/^[0-9a-f]{32}\.(' . implode('|', self::ALLOWED_EXT) . ')$/D', $name);
    }

    /** 縮圖檔名：32 個小寫十六進位 + 點 + jpg|png|gif|webp|ico */
    public static function isThumbName(string $name): bool
    {
        return (bool) preg_match('/^[0-9a-f]{32}\.(jpg|png|gif|webp|ico)$/D', $name);
    }

    const BLOCKED_V4 = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12',
        '192.0.0.0/24', '192.0.2.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24',
        '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
    ];
    const BLOCKED_V6 = ['::/128', '::1/128', 'fc00::/7', 'fe80::/10', 'ff00::/8', '2001:db8::/32'];

    /** 位址是否為可對外連線的公開位址（黑名單 CIDR；無效字串回 false） */
    public static function isPublicIp(string $ip): bool
    {
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return false;
        }
        if (strlen($bin) === 16) {
            // IPv4-mapped ::ffff:0:0/96 先轉回 IPv4
            if (substr($bin, 0, 12) === str_repeat("\x00", 10) . "\xff\xff") {
                $bin = substr($bin, 12);
            } elseif (substr($bin, 0, 12) === "\x00\x64\xff\x9b" . str_repeat("\x00", 8)) {
                $bin = substr($bin, 12); // NAT64 64:ff9b::/96，取最後 32 位元
            } elseif (substr($bin, 0, 2) === "\x20\x02") {
                $bin = substr($bin, 2, 4); // 6to4 2002::/16，取第 3–6 位元組
            } elseif (substr($bin, 0, 12) === str_repeat("\x00", 12) && $bin !== str_repeat("\x00", 16)
                && $bin !== str_repeat("\x00", 15) . "\x01") {
                $bin = substr($bin, 12); // IPv4 相容 ::/96（:: 與 ::1 照原規則拒絕）
            }
        }
        $list = strlen($bin) === 4 ? self::BLOCKED_V4 : self::BLOCKED_V6;
        foreach ($list as $cidr) {
            [$net, $bits] = explode('/', $cidr);
            if (self::cidrMatch($bin, inet_pton($net), (int) $bits)) {
                return false;
            }
        }

        return true;
    }

    private static function cidrMatch(string $bin, string $net, int $bits): bool
    {
        $full = intdiv($bits, 8);
        if ($full > 0 && substr($bin, 0, $full) !== substr($net, 0, $full)) {
            return false;
        }
        $rem = $bits % 8;
        if ($rem === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $rem)) & 0xFF;

        return (ord($bin[$full]) & $mask) === (ord($net[$full]) & $mask);
    }

    /** php.ini 大小字串轉位元組；無法解析視為 0 */
    public static function iniBytes(string $s): int
    {
        $s = trim($s);
        if ($s === '' || !preg_match('/^(-?\d+)\s*([kmg]?)b?$/i', $s, $m)) {
            return 0;
        }
        $n = (int) $m[1];
        switch (strtolower($m[2])) {
            case 'g':
                $n *= 1024;
                // no break
            case 'm':
                $n *= 1024;
                // no break
            case 'k':
                $n *= 1024;
        }
        return $n;
    }

    /**
     * 是否為超過 post_max_size 的請求：PHP 會把 $_POST 與 $_FILES 一起清空，只剩 CONTENT_LENGTH 看得出來。
     * $postMax <= 0 視為不限，永遠回 false。
     */
    public static function isOversizedPost(string $method, array $post, array $files, int $contentLength, int $postMax): bool
    {
        if (strtoupper($method) !== 'POST' || $post || $files || $postMax <= 0) {
            return false;
        }

        return $contentLength > $postMax;
    }

    /** 兩者中較小的正值；<=0 視為不限；兩者都不限回 0 */
    public static function uploadLimit(string $uploadMax, string $postMax): int
    {
        $a = self::iniBytes($uploadMax);
        $b = self::iniBytes($postMax);
        if ($a <= 0 && $b <= 0) {
            return 0;
        }
        if ($a <= 0) {
            return $b;
        }
        if ($b <= 0) {
            return $a;
        }
        return min($a, $b);
    }

    public static function passFingerprint(string $passHash): string
    {
        return hash('sha256', $passHash);
    }

    /** passHash 為空 → 不需密碼；否則紀錄必須等於目前指紋 */
    public static function hasPassed(string $passHash, ?string $recorded): bool
    {
        if ($passHash === '') {
            return true;
        }
        return $recorded !== null && hash_equals(self::passFingerprint($passHash), $recorded);
    }

    /** 通關密碼雜湊決定（專區與頁籤共用）：clear → ''；newPass 非空 → password_hash；否則維持現狀 */
    public static function passHashFor(string $currentHash, string $newPass, bool $clear): string
    {
        if ($clear) {
            return '';
        }
        if ($newPass !== '') {
            return password_hash($newPass, PASSWORD_DEFAULT);
        }

        return $currentHash;
    }

    /** 非數字視為下限 */
    private static function clamp($v, int $min, int $max): int
    {
        if (!is_numeric($v)) {
            return $min;
        }
        return max($min, min($max, (int) $v));
    }

    public static function clampAttempts($v): int
    {
        return self::clamp($v, 1, 99);
    }

    public static function clampMinutes($v): int
    {
        return self::clamp($v, 1, 1440);
    }

    /**
     * 是否鎖定中。session 只存失敗次數與最後失敗時間，設定以當下值判斷。
     */
    public static function isLocked(bool $enabled, int $attempts, int $minutes, int $failCount, int $lastFailTime, int $now): bool
    {
        if (!$enabled) {
            return false;
        }
        return $failCount >= self::clampAttempts($attempts)
            && ($now - $lastFailTime) < self::clampMinutes($minutes) * 60;
    }

    /**
     * 錯誤密碼後的新失敗次數（呼叫端在「未鎖定」時才會走到這裡）。
     * 規則：若先前失敗次數已達上限、但鎖定已過期（不再 isLocked），
     * 這次失敗從 1 重新計數；否則為 failCount + 1。
     * 關閉鎖定時沿用 failCount + 1（isLocked 恆為 false，不影響放行）。
     */
    public static function nextFailCount(bool $enabled, int $attempts, int $minutes, int $failCount, int $lastFailTime, int $now): int
    {
        if ($enabled
            && $failCount >= self::clampAttempts($attempts)
            && !self::isLocked($enabled, $attempts, $minutes, $failCount, $lastFailTime, $now)) {
            return 1;
        }
        return $failCount + 1;
    }
}
