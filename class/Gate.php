<?php

namespace XoopsModules\Nkfish_tab;

/**
 * 專區通關密碼關卡。
 * 上半是純函式（session 以陣列傳入傳出，可 CLI 測試）；下半是碰 XOOPS 的包裝函式。
 * session 結構：$_SESSION['nkfish_tab'] = [
 *   'pass' => [zone_id => 指紋], 'fail' => [zone_id => ['n' => 次數, 't' => 最後失敗時間]],        // 專區（既有鍵，保持相容）
 *   'tab_pass' => [tab_id => 指紋], 'tab_fail' => [tab_id => ['n' => 次數, 't' => 最後失敗時間]],  // 頁籤（與專區分開記）
 * ]
 * 純函式以最後一個參數 $kind（'zone'|'tab'，預設 'zone'）決定用哪一組鍵。
 */
final class Gate
{
    const SESSION_KEY = 'nkfish_tab';
    const KIND_ZONE = 'zone';
    const KIND_TAB = 'tab';

    /** 對象種類對應的 session 鍵：[通過紀錄鍵, 失敗計數鍵]；未知種類一律當專區 */
    public static function keys(string $kind): array
    {
        return self::KIND_TAB === $kind ? ['tab_pass', 'tab_fail'] : ['pass', 'fail'];
    }

    // ---------- 純函式（不碰 XOOPS、不碰 $_SESSION） ----------

    /** 沒有密碼、管理者、或通過紀錄等於目前密碼指紋 → 可看 */
    public static function canView(string $passHash, bool $isAdmin, array $sess, int $zoneId, string $kind = self::KIND_ZONE): bool
    {
        if ($passHash === '' || $isAdmin) {
            return true;
        }
        [$passKey] = self::keys($kind);
        $recorded = $sess[$passKey][$zoneId] ?? null;

        return Rules::hasPassed($passHash, is_string($recorded) ? $recorded : null);
    }

    /**
     * 嘗試密碼（$zoneId 實為對象 id，$kind 為 zone 或 tab）。回傳 ['result' => 'ok'|'wrong'|'locked', 'sess' => 新的 session 陣列]。
     * $cfg = ['enabled' => bool, 'attempts' => int, 'minutes' => int]。鎖定時不呼叫 password_verify。
     */
    public static function attempt(string $passHash, string $input, array $sess, int $zoneId, array $cfg, int $now, string $kind = self::KIND_ZONE): array
    {
        $enabled = !empty($cfg['enabled']);
        $attempts = (int) ($cfg['attempts'] ?? 5);
        $minutes = (int) ($cfg['minutes'] ?? 10);
        [$passKey, $failKey] = self::keys($kind);
        $fail = $sess[$failKey][$zoneId] ?? [];
        $n = (int) ($fail['n'] ?? 0);
        $t = (int) ($fail['t'] ?? 0);

        if (Rules::isLocked($enabled, $attempts, $minutes, $n, $t, $now)) {
            return ['result' => 'locked', 'sess' => $sess];
        }
        if ($passHash === '') {
            return ['result' => 'ok', 'sess' => $sess];
        }
        if (password_verify($input, $passHash)) {
            $sess[$passKey][$zoneId] = Rules::passFingerprint($passHash);
            $sess[$failKey][$zoneId] = ['n' => 0, 't' => 0];

            return ['result' => 'ok', 'sess' => $sess];
        }
        $sess[$failKey][$zoneId] = ['n' => Rules::nextFailCount($enabled, $attempts, $minutes, $n, $t, $now), 't' => $now];

        return ['result' => 'wrong', 'sess' => $sess];
    }

    // ---------- 包裝函式（碰 XOOPS） ----------

    /** 專區目前的 pass_hash；專區不存在回空字串 */
    public static function passHash(int $zoneId): string
    {
        $db = $GLOBALS['xoopsDB'];
        $res = $db->query('SELECT `pass_hash` FROM `' . $db->prefix('nkfish_tab_zone') . '` WHERE `zone_id` = ' . (int) $zoneId);
        if ($res && false !== ($row = $db->fetchArray($res))) {
            return (string) ($row['pass_hash'] ?? '');
        }

        return '';
    }

    /** 頁籤目前的 pass_hash；頁籤不存在回空字串 */
    public static function tabPassHash(int $tabId): string
    {
        $db = $GLOBALS['xoopsDB'];
        $res = $db->query('SELECT `pass_hash` FROM `' . $db->prefix('nkfish_tab_tab') . '` WHERE `tab_id` = ' . (int) $tabId);
        if ($res && false !== ($row = $db->fetchArray($res))) {
            return (string) ($row['pass_hash'] ?? '');
        }

        return '';
    }

    /** 目前訪客是否已通過該頁籤（傳入該頁籤現在的 pass_hash；無密碼、管理者視為通過） */
    public static function tabPassed(int $tabId, string $passHash): bool
    {
        return self::canView($passHash, self::isModuleAdmin(), self::session(), $tabId, self::KIND_TAB);
    }

    /** 模組偏好設定（每次請求讀當下值，經 clamp） */
    public static function config(): array
    {
        $c = $GLOBALS['xoopsModuleConfig'] ?? [];

        return [
            'enabled' => !array_key_exists('lock_enabled', $c) || (bool) (int) $c['lock_enabled'],
            'attempts' => Rules::clampAttempts($c['lock_attempts'] ?? 5),
            'minutes' => Rules::clampMinutes($c['lock_minutes'] ?? 10),
        ];
    }

    public static function isModuleAdmin(): bool
    {
        $user = $GLOBALS['xoopsUser'] ?? null;
        $mod = $GLOBALS['xoopsModule'] ?? null;

        return is_object($user) && is_object($mod) && $user->isAdmin($mod->getVar('mid'));
    }

    /** 目前訪客能否看該專區內容（index.php 與 download.php 共用） */
    public static function viewerCanView(int $zoneId): bool
    {
        return self::canView(self::passHash($zoneId), self::isModuleAdmin(), self::session(), $zoneId);
    }

    /** 處理密碼表單送出：更新 $_SESSION 並回傳 'ok'|'wrong'|'locked'（wrong 時不在這裡延遲） */
    public static function submit(int $zoneId, string $input): string
    {
        return self::submitFor(self::KIND_ZONE, $zoneId, $input);
    }

    /** 頁籤密碼表單送出（記錄與失敗計數與專區分開） */
    public static function submitTab(int $tabId, string $input): string
    {
        return self::submitFor(self::KIND_TAB, $tabId, $input);
    }

    private static function submitFor(string $kind, int $id, string $input): string
    {
        $hash = self::KIND_TAB === $kind ? self::tabPassHash($id) : self::passHash($id);
        $r = self::attempt($hash, $input, self::session(), $id, self::config(), time(), $kind);
        $_SESSION[self::SESSION_KEY] = $r['sess'];

        return $r['result'];
    }

    private static function session(): array
    {
        return (isset($_SESSION[self::SESSION_KEY]) && is_array($_SESSION[self::SESSION_KEY])) ? $_SESSION[self::SESSION_KEY] : [];
    }
}
