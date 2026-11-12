<?php
// 前台入口。以 op 參數決定要做什麼：無 op = 專區列表；op=zone&zone_id= = 頁籤式專區頁
use Xmf\Request;
use XoopsModules\Nkfish_tab\Front;
use XoopsModules\Nkfish_tab\Gate;
use XoopsModules\Tadtools\Utility;

/*-----------引入檔案區--------------*/
require_once __DIR__ . '/header.php';
$GLOBALS['xoopsOption']['template_main'] = 'nkfish_tab_index.tpl';
require_once XOOPS_ROOT_PATH . '/header.php';

/*-----------變數過濾----------*/
$op = Request::getString('op');
$zone_id = Request::getInt('zone_id');
$tab_id = Request::getInt('tab_id');

/*-----------執行動作判斷區----------*/
// 日後新增寫入類 op 時，須檢查 $is_module_admin 與 $GLOBALS['xoopsSecurity']->check()
// （不要用 TadTools 的 Utility::xoops_security_check()）
switch ($op) {
    case 'zone':
        $zone = Front::zone($zone_id);
        if (null === $zone) {
            redirect_header('index.php', 3, _MD_NKFISH_TAB_ZONE_NOT_FOUND);
        }
        // 通關密碼關卡：Gate::viewerCanView 統一判斷（無密碼、管理者、session 已通過）。
        // 資料讀取（Front::zone）與可見性（$canView）刻意分開；未通過時不呼叫 tabsWithItems。
        $canView = Gate::viewerCanView($zone['zone_id']);
        $gateError = '';
        if (!$canView) {
            $flash = Request::getString('flash');
            if ('wrong' === $flash) {
                $gateError = _MD_NKFISH_TAB_PASS_WRONG;
            } elseif ('locked' === $flash) {
                $gateError = sprintf(_MD_NKFISH_TAB_PASS_LOCKED, Gate::config()['minutes']);
            } elseif ('token' === $flash) {
                $gateError = _MD_NKFISH_TAB_PASS_TOKEN_ERROR;
            }
        }
        $xoopsTpl->assign('zone', $zone);
        $moduleName = (isset($xoopsModule) && is_object($xoopsModule)) ? (string) $xoopsModule->getVar('name') : '';
        $xoopsTpl->assign('xoops_pagetitle', htmlspecialchars($zone['title'], ENT_QUOTES) . ('' !== $moduleName ? ' - ' . htmlspecialchars($moduleName, ENT_QUOTES) : ''));
        $xoopsTpl->assign('can_view', $canView);
        $xoopsTpl->assign('gate_error', $gateError);
        $xoopsTpl->assign('token_html', $canView ? '' : $GLOBALS['xoopsSecurity']->getTokenHTML());
        $tabs = $canView ? Front::tabsWithItems($zone['zone_id'], [Gate::class, 'tabPassed']) : [];
        // 頁籤層：網址 tab_id 有效才採用；未通過頁籤的密碼表單各帶 token，錯誤訊息只掛在被送出的那個頁籤
        $activeTab = 0;
        foreach ($tabs as $t) {
            if ($tab_id === $t['tab_id']) {
                $activeTab = $t['tab_id'];
            }
        }
        $tabFlash = Request::getString('flash');
        foreach ($tabs as $k => $t) {
            $tabs[$k]['error'] = '';
            $tabs[$k]['token_html'] = '';
            if (!$t['locked']) {
                continue;
            }
            $tabs[$k]['token_html'] = $GLOBALS['xoopsSecurity']->getTokenHTML();
            if ($activeTab === $t['tab_id']) {
                if ('tab_wrong' === $tabFlash) {
                    $tabs[$k]['error'] = sprintf(_MD_NKFISH_TAB_TAB_PASS_WRONG, $t['title']);
                } elseif ('tab_locked' === $tabFlash) {
                    $tabs[$k]['error'] = sprintf(_MD_NKFISH_TAB_TAB_PASS_LOCKED, $t['title'], Gate::config()['minutes']);
                } elseif ('tab_token' === $tabFlash) {
                    $tabs[$k]['error'] = sprintf(_MD_NKFISH_TAB_TAB_PASS_TOKEN_ERROR, $t['title']);
                }
            }
        }
        $xoopsTpl->assign('tabs', $tabs);
        $xoopsTpl->assign('active_tab', $activeTab);
        $op = 'zone_show';
        break;

    case 'zone_pass':
        $zone = Front::zone($zone_id);
        if (null === $zone) {
            header('Location: ' . XOOPS_URL . '/modules/nkfish_tab/index.php');
            exit;
        }
        $back = XOOPS_URL . '/modules/nkfish_tab/index.php?op=zone&zone_id=' . $zone['zone_id'];
        if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? '') || !$GLOBALS['xoopsSecurity']->check()) {
            header('Location: ' . $back . '&flash=token');
            exit;
        }
        $result = Gate::submit($zone['zone_id'], (string) ($_POST['passcode'] ?? ''));
        if ('wrong' === $result) {
            sleep(1); // 固定 1 秒，不受偏好設定影響
            header('Location: ' . $back . '&flash=wrong');
        } elseif ('locked' === $result) {
            header('Location: ' . $back . '&flash=locked');
        } else {
            header('Location: ' . $back);
        }
        exit;

    case 'tab_pass':
        $tab = $tab_id > 0 ? Front::tab($tab_id) : null;
        $zone = $tab ? Front::zone($tab['zone_id']) : null;
        if (null === $tab || null === $zone) {
            header('Location: ' . XOOPS_URL . '/modules/nkfish_tab/index.php');
            exit;
        }
        $zoneBack = XOOPS_URL . '/modules/nkfish_tab/index.php?op=zone&zone_id=' . $zone['zone_id'];
        $isPost = 'POST' === ($_SERVER['REQUEST_METHOD'] ?? '');
        // 專區還沒通過：當作專區密碼請求，不檢查頁籤密碼，導回專區頁
        if (!Gate::viewerCanView($zone['zone_id'])) {
            if (!$isPost || !$GLOBALS['xoopsSecurity']->check()) {
                header('Location: ' . $zoneBack . '&flash=token');
                exit;
            }
            $result = Gate::submit($zone['zone_id'], (string) ($_POST['passcode'] ?? ''));
            if ('wrong' === $result) {
                sleep(1);
                header('Location: ' . $zoneBack . '&flash=wrong');
            } elseif ('locked' === $result) {
                header('Location: ' . $zoneBack . '&flash=locked');
            } else {
                header('Location: ' . $zoneBack);
            }
            exit;
        }
        $back = $zoneBack . '&tab_id=' . $tab['tab_id'];
        if (!$isPost || !$GLOBALS['xoopsSecurity']->check()) {
            header('Location: ' . $back . '&flash=tab_token');
            exit;
        }
        $result = Gate::submitTab($tab['tab_id'], (string) ($_POST['passcode'] ?? ''));
        if ('wrong' === $result) {
            sleep(1); // 固定 1 秒，不受偏好設定影響
            header('Location: ' . $back . '&flash=tab_wrong');
        } elseif ('locked' === $result) {
            header('Location: ' . $back . '&flash=tab_locked');
        } else {
            header('Location: ' . $back);
        }
        exit;

    default:
        $xoopsTpl->assign('zones', Front::zones());
        $op = 'zone_index';
        break;
}

/*-----------秀出結果區--------------*/
unset($_SESSION['api_mode']);
$xoopsTpl->assign('toolbar', Utility::toolbar_bootstrap($interface_menu, false, $interface_icon));
$xoopsTpl->assign('now_op', $op);
$xoopsTpl->assign('action_file', 'index.php');
$xoopsTpl->assign('is_module_admin', $is_module_admin);
$xoTheme->addStylesheet(XOOPS_URL . '/modules/nkfish_tab/css/module.css?v=' . (int) @filemtime(__DIR__ . '/css/module.css'));
require_once XOOPS_ROOT_PATH . '/footer.php';
