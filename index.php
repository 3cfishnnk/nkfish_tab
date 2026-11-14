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
// 密碼表單送出後要回哪一頁：只接受固定值 page／zone，其他一律當 zone（Front::backUrl 內白名單，不採用請求帶的網址）
$return_to = Request::getString('return_to', '', 'POST');
$moduleBase = XOOPS_URL . '/modules/nkfish_tab/';

/*-----------執行動作判斷區----------*/
// 日後新增寫入類 op 時，須檢查 $is_module_admin 與 $GLOBALS['xoopsSecurity']->check()
// （不要用 TadTools 的 Utility::xoops_security_check()）
switch ($op) {
    case 'zone':
        // 資料組裝與通關密碼關卡在 function.php，與獨立頁 page.php 共用
        $pageData = nkfish_tab_zone_page_data($zone_id, $tab_id, Request::getString('flash'), 'zone');
        if (null === $pageData) {
            redirect_header('index.php', 3, _MD_NKFISH_TAB_ZONE_NOT_FOUND);
        }
        $xoopsTpl->assign($pageData);
        $op = 'zone_show';
        break;

    case 'zone_pass':
        $zone = Front::zone($zone_id);
        if (null === $zone) {
            header('Location: ' . XOOPS_URL . '/modules/nkfish_tab/index.php');
            exit;
        }
        $back = Front::backUrl($return_to, $zone['zone_id'], $moduleBase);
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
        $zoneBack = Front::backUrl($return_to, $zone['zone_id'], $moduleBase);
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
$xoTheme->addScript(XOOPS_URL . '/modules/nkfish_tab/js/front.js?v=' . (int) @filemtime(__DIR__ . '/js/front.js'));
require_once XOOPS_ROOT_PATH . '/footer.php';
