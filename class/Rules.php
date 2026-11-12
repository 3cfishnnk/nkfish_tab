<?php

namespace XoopsModules\Nkfish_tab;

/**
 * 純函式規則集中處：不碰資料庫、不用 XOOPS 常數，方便 CLI 測試。
 */
final class Rules
{
    const ALLOWED_EXT = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'txt', 'csv', 'zip', 'jpg', 'jpeg', 'png', 'gif'];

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
