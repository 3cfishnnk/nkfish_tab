<?php
// 後台視覺編排頁：同一頁切換專區與頁籤、看到與前臺相同的預覽、快速新增頁籤。
// 本檔只負責組資料並輸出頁面；所有寫入都由 js/editor.js 以背景請求送到 admin/ajax.php
use Xmf\Request;
use XoopsModules\Nkfish_tab\EditorApi;
use XoopsModules\Nkfish_tab\Front;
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

/*-----------執行動作判斷區----------*/
$zones = Zone::all();
$zoneRow = null;
if ($zone_id > 0) {
    $zoneRow = Zone::find($zone_id);
    if (!$zoneRow) {
        redirect_header(Workspace::OVERVIEW, 3, _AM_NKFISH_TAB_ERR_ZONE_NOT_FOUND);
        exit;
    }
} elseif ($zones) {
    $zoneRow = Zone::find((int) $zones[0]['zone_id']);
}

$base = XOOPS_URL . '/modules/nkfish_tab/';
$tabs = [];
$current = null;
$previewHtml = '';
if ($zoneRow) {
    // 管理者開頁時順手補抓等待中的網站截圖（最多 3 筆、6 秒），在讀預覽資料之前做
    Item::retryWaiting((int) $zoneRow['zone_id'], 3, 6.0);
    $tabs = Tab::all((int) $zoneRow['zone_id']);
    $current = Workspace::pickTab($tabs, $tab_id);
    if ($current) {
        $view = EditorApi::tabView((int) $current['tab_id'], $base);
        if ($view !== null) {
            $previewHtml = $view['content_type'] === 'html'
                ? EditorApi::render($view, true, [])
                : nkfish_tab_editor_render_preview($view, true);
        }
    }
}

/*-----------秀出結果區--------------*/
$xoopsTpl->assign('now_op', 'editor');
$xoopsTpl->assign('no_zones', $zoneRow ? 0 : 1);
$xoopsTpl->assign('overview_url', Workspace::OVERVIEW);
if ($zoneRow) {
    $zid = (int) $zoneRow['zone_id'];
    $xoopsTpl->assign('zone', [
        'zone_id' => $zid,
        'title' => (string) $zoneRow['title'],
        'has_pass' => ((string) $zoneRow['pass_hash']) !== '',
    ]);
    $xoopsTpl->assign('zones', $zones);
    $xoopsTpl->assign('tabs', $tabs);
    $xoopsTpl->assign('current_tab', $current);
    $xoopsTpl->assign('preview_html', $previewHtml);
    $xoopsTpl->assign('front_url', $base . Front::zoneUrl($zid, !empty($zoneRow['standalone'])));
    $xoopsTpl->assign('workspace_url', Workspace::url($zid, $current ? (int) $current['tab_id'] : null));
    $xoopsTpl->assign('ajax_url', 'ajax.php');
    $xoopsTpl->assign('upload_limit', Rules::uploadLimit((string) ini_get('upload_max_filesize'), (string) ini_get('post_max_size')));
    $xoopsTpl->assign('editor_token', (string) $GLOBALS['xoopsSecurity']->createToken());
    // 批次貼上框的樣式與色票下拉選單（值取自 Rules，文字取自語系常數）
    $batchStyles = [];
    foreach (Rules::STYLES as $v) {
        $batchStyles[] = ['value' => $v, 'label' => constant('_AM_NKFISH_TAB_ITEM_STYLE_' . strtoupper($v))];
    }
    $batchColors = [];
    foreach (Rules::COLORS as $v) {
        $batchColors[] = ['value' => $v, 'label' => constant('_AM_NKFISH_TAB_COLOR_' . strtoupper($v))];
    }
    $xoopsTpl->assign('batch_styles', $batchStyles);
    $xoopsTpl->assign('batch_colors', $batchColors);
}
$xoTheme->addStylesheet(XOOPS_URL . '/modules/tadtools/css/font-awesome/css/font-awesome.css');
$xoTheme->addStylesheet(XOOPS_URL . '/modules/tadtools/css/xoops_adm4.css');
$xoTheme->addStylesheet(XOOPS_URL . '/modules/nkfish_tab/css/module.css?v=' . (int) @filemtime(dirname(__DIR__) . '/css/module.css'));
$xoTheme->addStylesheet(XOOPS_URL . '/modules/nkfish_tab/css/editor.css?v=' . (int) @filemtime(dirname(__DIR__) . '/css/editor.css'));
$xoTheme->addScript(XOOPS_URL . '/modules/nkfish_tab/js/vendor/Sortable.min.js?v=' . (int) @filemtime(dirname(__DIR__) . '/js/vendor/Sortable.min.js'));
$xoTheme->addScript(XOOPS_URL . '/modules/nkfish_tab/js/editor.js?v=' . (int) @filemtime(dirname(__DIR__) . '/js/editor.js'));
require_once __DIR__ . '/footer.php';
