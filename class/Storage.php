<?php
// 檔案存放位置。所有需要檔案目錄的程式（安裝、移除、上傳、下載）都從這裡取路徑，避免各自拼接。

namespace XoopsModules\Nkfish_tab;

class Storage
{
    // 檔案目錄的 .htaccess：拒絕網頁直接存取（Apache 2.4 與 2.2 語法）
    const HTACCESS = "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n";

    // 測試用覆寫：非 null 時 root() 回傳它（僅供 dev/nkfish_tab-db-check 把檔案導到暫存目錄）
    private static ?string $override = null;

    public static function useRoot(?string $root): void
    {
        self::$override = $root;
    }

    // 模組在 XOOPS_VAR_PATH 下的根目錄（結尾不含斜線）
    public static function root(): string
    {
        if (null !== self::$override) {
            return rtrim(self::$override, '/\\');
        }

        return rtrim(XOOPS_VAR_PATH, '/\\') . '/nkfish_tab';
    }

    // 檔案目錄（結尾不含斜線）
    public static function dir(): string
    {
        return self::root() . '/files';
    }

    // 縮圖目錄（結尾不含斜線）：與一般檔案分開，由 thumb.php 把關送出
    public static function thumbDir(): string
    {
        return self::root() . '/thumbs';
    }

    // 確保縮圖目錄與保護檔存在（首次寫入縮圖前呼叫）
    public static function ensureThumbDir(): bool
    {
        return self::ensureThumbDirAt(self::root());
    }

    /** 在指定根目錄建立 thumbs/ 與保護檔，規則同 ensureDirAt。可用 CLI 對暫存目錄測試 */
    public static function ensureThumbDirAt(string $root): bool
    {
        $root = rtrim($root, '/\\');
        $dir = $root . '/thumbs';
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return false;
        }
        $files = [
            $dir . '/.htaccess' => self::HTACCESS,
            $dir . '/index.html' => '',
            $root . '/index.html' => '',
        ];
        foreach ($files as $path => $content) {
            if (!is_file($path) && false === @file_put_contents($path, $content)) {
                return false;
            }
        }

        return true;
    }

    // 確保檔案目錄與保護檔存在（安裝、上傳、升級共用）
    public static function ensureDir(): bool
    {
        return self::ensureDirAt(self::root());
    }

    /**
     * 在指定根目錄建立 files/ 與保護檔。純函式（只依參數），可用 CLI 對暫存目錄測試。
     * 保護檔「不存在才寫」，不覆寫管理者自行調整過的檔案。任一步失敗回傳 false，不輸出 Warning。
     */
    public static function ensureDirAt(string $root): bool
    {
        $root = rtrim($root, '/\\');
        $dir =$root . '/files';
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return false;
        }
        $files = [
            $dir . '/.htaccess' => self::HTACCESS,
            $dir . '/index.html' => '',
            $root . '/index.html' => '', // 根目錄也放一份，避免目錄列表
        ];
        foreach ($files as $path => $content) {
            if (!is_file($path) && false === @file_put_contents($path, $content)) {
                return false;
            }
        }

        return true;
    }

    // 刪除整個模組根目錄（移除模組用）。路徑最後一段必須是 nkfish_tab 才刪，防誤刪。
    public static function removeAt(string $root): bool
    {
        $root = rtrim($root, '/\\');
        if ('nkfish_tab' !== basename($root)) {
            return false;
        }
        if (!file_exists($root) && !is_link($root)) {
            return true;
        }
        if (!is_dir($root) || is_link($root)) {
            return false;
        }

        return self::rmTree($root);
    }

    private static function rmTree(string $dir): bool
    {
        $names = @scandir($dir);
        if (false === $names) {
            return false;
        }
        $ok = true;
        foreach ($names as $name) {
            if ('.' === $name || '..' === $name) {
                continue;
            }
            $path = $dir . '/' . $name;
            if (is_dir($path) && !is_link($path)) {
                $ok = self::rmTree($path) && $ok;
            } else {
                $ok = @unlink($path) && $ok;
            }
        }

        return @rmdir($dir) && $ok;
    }
}
