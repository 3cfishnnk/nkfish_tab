<?php
// 網站搜尋程式。函式名稱格式：<模組資料夾>_search，並登記在 xoops_version.php
// 搜尋範圍（tab-front: Search scope）：只搜尋「項目、所屬頁籤、所屬專區皆啟用，專區未隱藏，且專區與頁籤都沒有通關密碼」的項目標題與說明。
// 有密碼的專區或頁籤內容一律不出現在搜尋結果，避免繞過密碼看到清單；隱藏的專區也不出現，只有知道網址的人進得去。

function nkfish_tab_search($queryarray, $andor, $limit, $offset, $userid)
{
    global $xoopsDB;

    // 只允許 AND / OR，其他值（含 'exact'）一律當 AND
    $andor = ('OR' === strtoupper((string) $andor)) ? 'OR' : 'AND';
    $userid = (int) $userid;

    $sql = 'SELECT i.`item_id`, i.`title`, i.`update_time`, i.`create_time`, i.`uid`, t.`zone_id`'
        . ' FROM `' . $xoopsDB->prefix('nkfish_tab_item') . '` i'
        . ' INNER JOIN `' . $xoopsDB->prefix('nkfish_tab_tab') . '` t ON t.`tab_id` = i.`tab_id`'
        . ' INNER JOIN `' . $xoopsDB->prefix('nkfish_tab_zone') . '` z ON z.`zone_id` = t.`zone_id`'
        . " WHERE i.`enabled` = 1 AND t.`enabled` = 1 AND z.`enabled` = 1 AND z.`hidden` = 0 AND z.`pass_hash` = '' AND t.`pass_hash` = ''";
    if (0 !== $userid) {
        $sql .= ' AND i.`uid` = ' . $userid;
    }

    // $queryarray 可能是空字串或空陣列
    if (is_array($queryarray) && count($queryarray) > 0) {
        $conditions = [];
        foreach ($queryarray as $keyword) {
            $kw = $xoopsDB->escape((string) $keyword);
            $conditions[] = "(i.`title` LIKE '%{$kw}%' OR i.`description` LIKE '%{$kw}%')";
        }
        $sql .= ' AND (' . implode(" {$andor} ", $conditions) . ')';
    }
    $sql .= ' ORDER BY i.`update_time` DESC, i.`item_id` DESC';

    $result = $xoopsDB->query($sql, (int) $limit, (int) $offset);
    $ret = [];
    if (!$result) {
        return $ret;
    }
    while ($myrow = $xoopsDB->fetchArray($result)) {
        $ret[] = [
            'image' => 'images/icons/on.png',
            'link' => 'index.php?op=zone&zone_id=' . (int) $myrow['zone_id'],
            'title' => $myrow['title'],
            'time' => (int) ($myrow['update_time'] ?: $myrow['create_time']),
            'uid' => (int) $myrow['uid'],
        ];
    }

    return $ret;
}
