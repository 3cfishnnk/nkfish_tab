<?php
//其他自訂的共同的函數

/**
 * 專區頁（一般頁 index.php?op=zone 與獨立頁 page.php 共用）的資料組裝。
 * 專區不存在或停用回 null；否則回傳要 assign 給樣板的變數陣列。
 * 兩個入口共用這一份，確保通關密碼關卡（專區與頁籤）行為完全一致。
 * $returnTo 只有字串完全等於 'page' 才算獨立頁（standalone=1），其他一律當一般頁。
 */
/**
 * 檔案下載的點擊紀錄：只有 Download::decide 判定要送出檔案（action=send）才記一次 item。
 * 管理者與同一 session 30 秒內重複由 Stat::record 擋掉；須在 session_write_close 之前呼叫。
 */
function nkfish_tab_record_download(array $decision, int $itemId): bool
{
    if ('send' !== ($decision['action'] ?? '') || $itemId <= 0) {
        return false;
    }

    return \XoopsModules\Nkfish_tab\Stat::record('item', $itemId);
}

function nkfish_tab_zone_page_data(int $zoneId, int $tabId, string $flash, string $returnTo): ?array
{
    $zone = \XoopsModules\Nkfish_tab\Front::zone($zoneId);
    if (null === $zone) {
        return null;
    }
    // 通關密碼關卡：Gate::viewerCanView 統一判斷（無密碼、管理者、session 已通過）。
    // 資料讀取（Front::zone）與可見性（$canView）刻意分開；未通過時不呼叫 tabsWithItems。
    $canView = \XoopsModules\Nkfish_tab\Gate::viewerCanView($zone['zone_id']);
    $gateError = '';
    if (!$canView) {
        if ('wrong' === $flash) {
            $gateError = _MD_NKFISH_TAB_PASS_WRONG;
        } elseif ('locked' === $flash) {
            $gateError = sprintf(_MD_NKFISH_TAB_PASS_LOCKED, \XoopsModules\Nkfish_tab\Gate::config()['minutes']);
        } elseif ('token' === $flash) {
            $gateError = _MD_NKFISH_TAB_PASS_TOKEN_ERROR;
        }
    }
    $xoopsModule = $GLOBALS['xoopsModule'] ?? null;
    $moduleName = (is_object($xoopsModule)) ? (string) $xoopsModule->getVar('name') : '';
    // 點擊統計：通過專區關卡、輸出頁籤時記一次專區開啟（密碼表單不記；管理者與 30 秒內重複由 Stat::record 擋掉）
    if ($canView) {
        \XoopsModules\Nkfish_tab\Stat::record('zone', (int) $zone['zone_id']);
    }
    $tabs = $canView ? \XoopsModules\Nkfish_tab\Front::tabsWithItems($zone['zone_id'], [\XoopsModules\Nkfish_tab\Gate::class, 'tabPassed']) : [];
    // 頁籤層：網址 tab_id 有效才採用；未通過頁籤的密碼表單各帶 token，錯誤訊息只掛在被送出的那個頁籤
    $activeTab = 0;
    foreach ($tabs as $t) {
        if ($tabId === $t['tab_id']) {
            $activeTab = $t['tab_id'];
        }
    }
    foreach ($tabs as $k => $t) {
        $tabs[$k]['error'] = '';
        $tabs[$k]['token_html'] = '';
        if (!$t['locked']) {
            continue;
        }
        $tabs[$k]['token_html'] = $GLOBALS['xoopsSecurity']->getTokenHTML();
        if ($activeTab === $t['tab_id']) {
            if ('tab_wrong' === $flash) {
                $tabs[$k]['error'] = sprintf(_MD_NKFISH_TAB_TAB_PASS_WRONG, $t['title']);
            } elseif ('tab_locked' === $flash) {
                $tabs[$k]['error'] = sprintf(_MD_NKFISH_TAB_TAB_PASS_LOCKED, $t['title'], \XoopsModules\Nkfish_tab\Gate::config()['minutes']);
            } elseif ('tab_token' === $flash) {
                $tabs[$k]['error'] = sprintf(_MD_NKFISH_TAB_TAB_PASS_TOKEN_ERROR, $t['title']);
            }
        }
    }

    // 愛心：只對「通過關卡、會輸出」的 card／image_card 項目一次查出目前身分已按讚者（未通過頁籤的項目在 tabsWithItems 就已丟掉）
    $likeIds = [];
    foreach ($tabs as $t) {
        foreach ($t['groups'] as $g) {
            if (in_array($g['style'], ['card', 'image_card'], true)) {
                foreach ($g['items'] as $i) {
                    $likeIds[] = (int) $i['item_id'];
                }
            }
        }
    }
    $likeToken = '';
    if ($likeIds) {
        $likeToken = \XoopsModules\Nkfish_tab\Like::token();
        $likedSet = array_flip(\XoopsModules\Nkfish_tab\Like::likedIds($likeIds, \XoopsModules\Nkfish_tab\Like::voter(false)));
        foreach ($tabs as $k => $t) {
            foreach ($t['groups'] as $gk => $g) {
                if (!in_array($g['style'], ['card', 'image_card'], true)) {
                    continue;
                }
                foreach ($g['items'] as $ik => $i) {
                    $tabs[$k]['groups'][$gk]['items'][$ik]['liked'] = isset($likedSet[(int) $i['item_id']]) ? 1 : 0;
                }
            }
        }
    }

    return [
        'zone' => $zone,
        'xoops_pagetitle' => htmlspecialchars($zone['title'], ENT_QUOTES) . ('' !== $moduleName ? ' - ' . htmlspecialchars($moduleName, ENT_QUOTES) : ''),
        'can_view' => $canView,
        'gate_error' => $gateError,
        'token_html' => $canView ? '' : $GLOBALS['xoopsSecurity']->getTokenHTML(),
        'tabs' => $tabs,
        'active_tab' => $activeTab,
        'standalone' => 'page' === $returnTo ? 1 : 0,
        'like_token' => $likeToken,
        'like_api' => XOOPS_URL . '/modules/nkfish_tab/api.php',
    ];
}
