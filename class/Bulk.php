<?php

namespace XoopsModules\Nkfish_tab;

/**
 * 列表批次修改排序與啟用的純函式（不碰資料庫，可在 CLI 測試）。
 */
final class Bulk
{
    /**
     * 比對「目前值」與「送出值」，只回傳有變動的列。
     *
     * @param array $current       id => ['sort'=>int,'enabled'=>int]，只含這個列表的列
     * @param array $postedSort    id => 字串；缺少或非數字的列維持原排序
     * @param array $postedEnabled 被勾選的 id 清單；$current 內沒被勾選的列視為停用
     * @return array id => ['sort'=>int,'enabled'=>int]，只含有變動的列；不在 $current 的 id 一律忽略
     */
    public static function plan(array $current, array $postedSort, array $postedEnabled): array
    {
        $checked = [];
        foreach ($postedEnabled as $id) {
            if (is_numeric($id)) {
                $checked[(int) $id] = true;
            }
        }

        $changes = [];
        foreach ($current as $id => $cur) {
            $id = (int) $id;
            $curSort = (int) ($cur['sort'] ?? 0);
            $curEnabled = empty($cur['enabled']) ? 0 : 1;

            $sort = $curSort;
            if (array_key_exists($id, $postedSort) && is_numeric($postedSort[$id])) {
                $sort = Rules::clampSort($postedSort[$id]);
            }
            $enabled = isset($checked[$id]) ? 1 : 0;

            if ($sort !== $curSort || $enabled !== $curEnabled) {
                $changes[$id] = ['sort' => $sort, 'enabled' => $enabled];
            }
        }

        return $changes;
    }

    /**
     * 比對單一勾選旗標（例如專區的 hidden）的「目前值」與「送出的勾選清單」，只回傳有變動的列。
     * 與 plan() 分開，頁籤、項目的批次儲存不受影響。
     *
     * @param array  $current       id => [$key => 0|1]，只含這個列表的列；缺 $key 視為 0
     * @param array  $postedChecked 被勾選的 id 清單；非數字的值忽略
     * @param string $key           旗標欄名
     * @return array id => 0|1，只含有變動的列；不在 $current 的 id 一律忽略
     */
    public static function planFlag(array $current, array $postedChecked, string $key): array
    {
        $checked = [];
        foreach ($postedChecked as $id) {
            if (is_numeric($id)) {
                $checked[(int) $id] = true;
            }
        }

        $changes = [];
        foreach ($current as $id => $cur) {
            $id = (int) $id;
            $old = empty($cur[$key]) ? 0 : 1;
            $new = isset($checked[$id]) ? 1 : 0;
            if ($new !== $old) {
                $changes[$id] = $new;
            }
        }

        return $changes;
    }
}
