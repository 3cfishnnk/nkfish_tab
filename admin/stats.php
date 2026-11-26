<?php
// 後台點擊統計頁：日期區間（預設近 30 天）與專區篩選，GET 送出、結果可加書籤。
// 本檔只負責取參數、呼叫 Stat::range／Stat::report、指派給樣板；計算都在 class/Stat.php
use Xmf\Request;
use XoopsModules\Nkfish_tab\Stat;
use XoopsModules\Nkfish_tab\Zone;

/*-----------引入檔案區--------------*/
$GLOBALS['xoopsOption']['template_main'] = 'nkfish_tab_admin_stats.tpl';
require_once __DIR__ . '/header.php';
require_once dirname(__DIR__) . '/preloads/autoloader.php';
require_once dirname(__DIR__) . '/function.php';
require_once __DIR__ . '/functions.php';
xoops_loadLanguage('admin', $xoopsModule->getVar('dirname'));

/*-----------變數過濾----------*/
$start = Request::getString('start', '', 'GET');
$end = Request::getString('end', '', 'GET');
$zone_id = Request::getInt('zone_id', 0, 'GET');
$tab_id = Request::getInt('tab_id', 0, 'GET');
$type = Request::getString('type', '', 'GET');
$group = Request::getString('group', '', 'GET');
$sort = Request::getString('sort', '', 'GET');

/*-----------執行動作判斷區----------*/
$range = Stat::range($start, $end, Stat::today());
$zones = Zone::all();
// 參數正規化（不存在的專區／頁籤、未知的 type／group／sort 都回預設）集中在 Stat::filters
$zoneRows = array_map(static fn($z) => ['zone_id' => (int) $z['zone_id'], 'title' => (string) $z['title']], $zones);
$tabRows = Stat::allTabs();
$filters = Stat::filters(['zone_id' => $zone_id, 'tab_id' => $tab_id, 'type' => $type, 'group' => $group, 'sort' => $sort], $zoneRows, $tabRows);
$zone_id = $filters['zone_id'];
$report = Stat::report($range, $filters);

/*-----------秀出結果區--------------*/
$xoopsTpl->assign('range', $range);
$xoopsTpl->assign('notice', 'invalid_range' === $range['notice'] ? _AM_NKFISH_TAB_STATS_INVALID_RANGE : '');
$xoopsTpl->assign('zone_id', $zone_id);
$xoopsTpl->assign('zones', $zoneRows);
$xoopsTpl->assign('tabs', $tabRows);
$xoopsTpl->assign('filters', $filters);
$xoopsTpl->assign('presets', Stat::presets(Stat::today()));
$xoopsTpl->assign('prior', $report['prior']);
$xoopsTpl->assign('report', $report);
$xoTheme->addStylesheet(XOOPS_URL . '/modules/tadtools/css/font-awesome/css/font-awesome.css');
$xoTheme->addStylesheet(XOOPS_URL . '/modules/tadtools/css/xoops_adm4.css');
$xoTheme->addStylesheet(XOOPS_URL . '/modules/nkfish_tab/css/module.css?v=' . (int) @filemtime(dirname(__DIR__) . '/css/module.css'));
require_once __DIR__ . '/footer.php';
