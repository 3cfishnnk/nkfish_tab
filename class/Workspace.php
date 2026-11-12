<?php

namespace XoopsModules\Nkfish_tab;

/**
 * 後台專區工作台的網址與頁籤選擇（純函式，不碰資料庫，可在 CLI 測試）。
 * 網址都是相對於 admin/ 資料夾的相對網址。
 */
final class Workspace
{
    /** 專區總覽（專區不存在時的導向目標） */
    const OVERVIEW = 'main.php';

    /** 工作台網址；$tabId 為 null 或不是正整數時不帶 tab_id */
    public static function url(int $zoneId, ?int $tabId = null): string
    {
        $url = 'zone.php?zone_id=' . $zoneId;
        if ($tabId !== null && $tabId > 0) {
            $url .= '&tab_id=' . $tabId;
        }

        return $url;
    }

    /**
     * 目前頁籤：$tabId 屬於 $tabs（該專區的頁籤，已依排序）就用它，否則用第一個；沒有頁籤回 null。
     *
     * @param array $tabs 每列至少含 tab_id
     */
    public static function pickTab(array $tabs, ?int $tabId): ?array
    {
        if ($tabId !== null && $tabId > 0) {
            foreach ($tabs as $t) {
                if ((int) $t['tab_id'] === $tabId) {
                    return $t;
                }
            }
        }

        return $tabs ? $tabs[0] : null;
    }

    /** 寫入後的導向目標：專區列（Zone::find 的結果）不存在回專區總覽，否則回該專區工作台 */
    public static function target(?array $zone, ?int $tabId = null): string
    {
        if (!$zone) {
            return self::OVERVIEW;
        }

        return self::url((int) $zone['zone_id'], $tabId);
    }

    /** 刪除頁籤後的導向：回該專區第一個剩餘頁籤，沒有就只帶 zone_id */
    public static function afterTabDelete(int $zoneId, array $remainingTabs): string
    {
        $first = $remainingTabs ? (int) $remainingTabs[0]['tab_id'] : null;

        return self::url($zoneId, $first);
    }
}
