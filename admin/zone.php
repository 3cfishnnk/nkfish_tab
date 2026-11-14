<?php
// 後台專區工作台（只讀畫面，不寫入）：切換專區、左側頁籤清單、右側目前頁籤的項目管理。
// 所有寫入都 POST 到 tab.php／item.php，完成後由 class/Workspace.php 決定導回這裡的網址
use Xmf\Request;
use XoopsModules\Nkfish_tab\Item;
use XoopsModules\Nkfish_tab\Rules;
use XoopsModules\Nkfish_tab\Tab;
use XoopsModules\Nkfish_tab\Workspace;
use XoopsModules\Nkfish_tab\Zone;

/*-----------引入檔案區--------------*/
$GLOBALS['xoopsOption']['template_main'] = 'nkfish_tab_admin.tpl';
require_once __DIR__ . '/header.php';
require_once dirname(__DIR__) . '/preloads/autoloader.php';
require_once dirname(__DIR__) . '/function.php';
require_once __DIR__ . '/functions.php';
xoops_loadLanguage('admin', $xoopsModule->getVar('dirname'));

/*-----------函式區--------------*/

/*-----------變數過濾----------*/
$zone_id = Request::getInt('zone_id');
$tab_id = Request::getInt('tab_id');

$zoneRow = $zone_id > 0 ? Zone::find($zone_id) : null;
if (!$zoneRow) {
    redirect_header(Workspace::target(null), 3, _AM_NKFISH_TAB_ERR_ZONE_NOT_FOUND);
    exit;
}

/*-----------執行動作判斷區----------*/
// 管理者開頁時順手補抓等待中的網站截圖（最多 3 筆、6 秒），在讀項目清單之前做
Item::retryWaiting((int) $zoneRow['zone_id'], 3, 6.0);
$tabs = Tab::all($zone_id);
$current = Workspace::pickTab($tabs, $tab_id);
$items = [];
if ($current) {
    $items = Item::all((int) $current['tab_id']);
    foreach ($items as &$it) {
        $it['file_size_text'] = Rules::formatSize($it['file_size']);
    }
    unset($it);
}

include_once XOOPS_ROOT_PATH . '/class/xoopsformloader.php';
$token = new \XoopsFormHiddenToken();

/*-----------秀出結果區--------------*/
$xoopsTpl->assign('now_op', 'zone_admin_workspace');
$xoopsTpl->assign('zone', [
    'zone_id' => (int) $zoneRow['zone_id'],
    'title' => (string) $zoneRow['title'],
    'has_pass' => ((string) $zoneRow['pass_hash']) !== '',
    'enabled' => (int) $zoneRow['enabled'],
    'standalone' => (int) ($zoneRow['standalone'] ?? 0),
    'page_url' => XOOPS_URL . '/modules/nkfish_tab/page.php?zone_id=' . (int) $zoneRow['zone_id'],
]);
$xoopsTpl->assign('zones', Zone::all());
$xoopsTpl->assign('tabs', $tabs);
$xoopsTpl->assign('current_tab', $current);
$xoopsTpl->assign('items', $items);
$xoopsTpl->assign('token_form', $token->render());
$xoopsTpl->assign('action_file', 'zone.php');
$xoopsTpl->assign('overview_url', Workspace::OVERVIEW);
$xoopsTpl->assign('is_module_admin', true);
$xoTheme->addStylesheet(XOOPS_URL . '/modules/tadtools/css/font-awesome/css/font-awesome.css');
$xoTheme->addStylesheet(XOOPS_URL . '/modules/tadtools/css/xoops_adm4.css');
$xoTheme->addStylesheet(XOOPS_URL . '/modules/nkfish_tab/css/module.css?v=' . (int) @filemtime(dirname(__DIR__) . '/css/module.css'));
require_once __DIR__ . '/footer.php';
