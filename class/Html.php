<?php

namespace XoopsModules\Nkfish_tab;

/**
 * HTML 過濾：用 XOOPS 附帶的 HTMLPurifier 過濾管理者輸入的 HTML，不自製黑名單。
 */
final class Html
{
    /** 僅供測試：非 null 時取代預設的 autoload 搜尋清單（檔案路徑陣列） */
    public static $autoloadPaths = null;

    /** 僅供測試：true 時視為載入不了 HTMLPurifier（同一行程中類別一旦載入就無法卸載） */
    public static $forceUnavailable = false;

    /** @return string[] */
    private static function candidates(): array
    {
        if (is_array(self::$autoloadPaths)) {
            return self::$autoloadPaths;
        }
        $list = [];
        if (defined('XOOPS_PATH')) {
            $list[] = XOOPS_PATH . '/vendor/autoload.php';
        }
        if (defined('XOOPS_ROOT_PATH')) {
            $list[] = XOOPS_ROOT_PATH . '/../xoops_lib/vendor/autoload.php';
        }
        // 2.5.11.x 沒有 ezyang 的 vendor，HTMLPurifier 附在 Protector 模組內
        if (defined('XOOPS_PATH')) {
            $list[] = XOOPS_PATH . '/modules/protector/library/HTMLPurifier.auto.php';
        }
        if (defined('XOOPS_ROOT_PATH')) {
            $list[] = XOOPS_ROOT_PATH . '/../xoops_lib/modules/protector/library/HTMLPurifier.auto.php';
        }
        return $list;
    }

    /** @return array{ok:bool,html:string,error:string} */
    public static function clean(string $html): array
    {
        // 空內容不需要過濾元件：找不到 HTMLPurifier 的網站仍可存沒有 HTML 內容的頁籤
        if (trim($html) === '') {
            return ['ok' => true, 'html' => '', 'error' => ''];
        }
        if (self::$forceUnavailable) {
            return ['ok' => false, 'html' => '', 'error' => 'html_filter_unavailable'];
        }
        if (!class_exists('HTMLPurifier')) {
            foreach (self::candidates() as $file) {
                if (is_file($file)) {
                    require_once $file;
                    if (class_exists('HTMLPurifier')) {
                        break;
                    }
                }
            }
        }
        if (!class_exists('HTMLPurifier')) {
            return ['ok' => false, 'html' => '', 'error' => 'html_filter_unavailable'];
        }
        $config = \HTMLPurifier_Config::createDefault();
        $config->set('HTML.Doctype', 'XHTML 1.0 Transitional');
        $config->set('Attr.AllowedFrameTargets', ['_blank']);
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true]);
        $config->set('Cache.DefinitionImpl', null);
        $config->set('Core.Encoding', 'UTF-8');
        $purifier = new \HTMLPurifier($config);
        return ['ok' => true, 'html' => $purifier->purify($html), 'error' => ''];
    }
}
