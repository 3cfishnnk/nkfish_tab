<?php
// 獨立專區頁：page.php?zone_id=N。輸出完整 HTML，不走 XOOPS 佈景（不載入 XOOPS 的 header.php／footer.php），
// 資料組裝與通關密碼關卡與一般專區頁共用 nkfish_tab_zone_page_data()（function.php）。
use Xmf\Request;

/*-----------引入檔案區--------------*/
require_once __DIR__ . '/header.php';
xoops_loadLanguage('main', basename(__DIR__));

/*-----------變數過濾----------*/
$zone_id = Request::getInt('zone_id');
$tab_id = Request::getInt('tab_id');
$flash = Request::getString('flash');

/*-----------秀出結果區--------------*/
$pageData = nkfish_tab_zone_page_data($zone_id, $tab_id, $flash, 'page');
if (null === $pageData) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo _MD_NKFISH_TAB_ZONE_NOT_FOUND;
    exit;
}

header('Content-Type: text/html; charset=UTF-8');
// 不載入 XOOPS 的 header.php，所以樣板類別要自己載入（XOOPS 是在 header.php 裡 require 的）
require_once XOOPS_ROOT_PATH . '/class/template.php';
$tpl = new \XoopsTpl();
$tpl->assign($pageData);
$tpl->assign('standalone', 1);
$tpl->assign('charset', 'UTF-8');
$tpl->assign('module_css_url', XOOPS_URL . '/modules/nkfish_tab/css/module.css?v=' . (int) @filemtime(__DIR__ . '/css/module.css'));
$tpl->assign('front_js_url', XOOPS_URL . '/modules/nkfish_tab/js/front.js?v=' . (int) @filemtime(__DIR__ . '/js/front.js'));
echo $tpl->fetch('db:nkfish_tab_page.tpl');
