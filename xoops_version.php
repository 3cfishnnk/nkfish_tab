<?php
$modversion = [];

//---模組基本資訊---//
$modversion['name'] = _MI_NKFISH_TAB_NAME;
$modversion['version'] = '1.7.0';
$modversion['description'] = _MI_NKFISH_TAB_DESC;
$modversion['author'] = 'Your Name';
$modversion['credits'] = 'XOOPS Community, TadTools';
$modversion['help'] = 'page=help';
$modversion['license'] = 'GNU GPL 2.0';
$modversion['license_url'] = 'www.gnu.org/licenses/gpl-2.0.html/';
$modversion['image'] = 'images/logo.png';
$modversion['dirname'] = basename(__DIR__);

//---模組狀態資訊---//
$modversion['release_date'] = '2026-11-13';
$modversion['module_website_url'] = 'https://xoops.org';
$modversion['module_website_name'] = 'XOOPS';
$modversion['module_status'] = 'release';
$modversion['author_website_url'] = 'https://xoops.org';
$modversion['author_website_name'] = 'XOOPS';
$modversion['min_php'] = '8.0';
$modversion['min_xoops'] = '2.5.11';

//---paypal資訊（不需要可整段刪除）---//
$modversion['paypal'][] = [
    'business' => 'your-email@example.com',
    'item_name' => 'Donation : Categorized Links',
    'amount' => 0,
    'currency_code' => 'USD',
];

//---後台使用系統選單---//
$modversion['system_menu'] = 1;

//---模組資料表架構---//
// 資料表的名稱不必加前綴，XOOPS 安裝時會自動加上
$modversion['sqlfile']['mysql'] = 'sql/mysql.sql';
$modversion['tables'] = ['nkfish_tab_zone', 'nkfish_tab_tab', 'nkfish_tab_item', 'nkfish_tab_like', 'nkfish_tab_stat'];

//---後台管理介面設定---//
$modversion['hasAdmin'] = 1;
$modversion['adminindex'] = 'admin/index.php';
$modversion['adminmenu'] = 'admin/menu.php';

//---前台主選單設定---//
$modversion['hasMain'] = 1;
// $modversion['sub'][] = ['name' => '子選項文字', 'url' => '子選項連結位址'];

//---模組自動功能（安裝、更新、移除時執行）---//
$modversion['onInstall'] = 'include/onInstall.php';
$modversion['onUpdate'] = 'include/onUpdate.php';
$modversion['onUninstall'] = 'include/onUninstall.php';

//---樣板設定---//
$modversion['templates'][] = ['file' => 'nkfish_tab_admin.tpl', 'description' => '後台共同樣板'];
$modversion['templates'][] = ['file' => 'nkfish_tab_index.tpl', 'description' => '前台共同樣板'];
$modversion['templates'][] = ['file' => 'nkfish_tab_page.tpl', 'description' => '前台獨立專區頁（完整 HTML，無佈景）'];
$modversion['templates'][] = ['file' => 'nkfish_tab_op_zone_index.tpl', 'description' => '前台專區列表子樣板'];
$modversion['templates'][] = ['file' => 'nkfish_tab_op_zone_show.tpl', 'description' => '前台專區頁籤子樣板'];
$modversion['templates'][] = ['file' => 'nkfish_tab_op_zone_groups.tpl', 'description' => '專區頁籤項目群組片段（前台與後台視覺編排預覽共用）'];
$modversion['templates'][] = ['file' => 'nkfish_tab_op_zone_admin_index.tpl', 'description' => '後台專區列表子樣板'];
$modversion['templates'][] = ['file' => 'nkfish_tab_op_zone_admin_workspace.tpl', 'description' => '後台專區工作台子樣板'];
$modversion['templates'][] = ['file' => 'nkfish_tab_op_editor.tpl', 'description' => '後台視覺編排頁子樣板'];
$modversion['templates'][] = ['file' => 'nkfish_tab_admin_stats.tpl', 'description' => '後台點擊統計頁樣板'];
$modversion['templates'][] = ['file' => 'nkfish_tab_op_zone_admin_form.tpl', 'description' => '後台專區表單子樣板'];
$modversion['templates'][] = ['file' => 'nkfish_tab_op_tab_admin_form.tpl', 'description' => '後台頁籤表單子樣板'];
$modversion['templates'][] = ['file' => 'nkfish_tab_op_item_admin_form.tpl', 'description' => '後台項目表單子樣板'];

//---搜尋---//
$modversion['hasSearch'] = 1;
$modversion['search'] = ['file' => 'include/search.php', 'func' => 'nkfish_tab_search'];

//---區塊設定（範例，需要時取消註解）---//
// $modversion['blocks'][] = [
//     'file' => '區塊檔.php',
//     'name' => '區塊名稱',
//     'description' => '區塊說明',
//     'show_func' => '執行區塊函數名稱',
//     'template' => '區塊樣板.tpl',
//     'edit_func' => '編輯區塊函數名稱',
//     'options' => '設定值1|設定值2',
// ];

//---偏好設定（通關密碼鎖定，全模組共用）---//
$modversion['config'][] = [
    'name' => 'lock_enabled',
    'title' => '_MI_NKFISH_TAB_LOCK_ENABLED',
    'description' => '_MI_NKFISH_TAB_LOCK_ENABLED_DESC',
    'formtype' => 'yesno',
    'valuetype' => 'int',
    'default' => 1,
];
$modversion['config'][] = [
    'name' => 'lock_attempts',
    'title' => '_MI_NKFISH_TAB_LOCK_ATTEMPTS',
    'description' => '_MI_NKFISH_TAB_LOCK_ATTEMPTS_DESC',
    'formtype' => 'textbox',
    'valuetype' => 'int',
    'default' => 5,
];
$modversion['config'][] = [
    'name' => 'lock_minutes',
    'title' => '_MI_NKFISH_TAB_LOCK_MINUTES',
    'description' => '_MI_NKFISH_TAB_LOCK_MINUTES_DESC',
    'formtype' => 'textbox',
    'valuetype' => 'int',
    'default' => 10,
];

//---偏好設定（HTML 頁籤使用的編輯器）---//
// 選項用網站已安裝的編輯器清單（getList 回傳 值 => 顯示文字，翻轉成 顯示文字 => 值）；取不到時退回內建兩種
$nkfishTabEditorOptions = ['TinyMCE' => 'tinymce', 'DHTML' => 'dhtmltextarea'];
try {
    if (function_exists('xoops_load')) {
        xoops_load('XoopsEditorHandler');
    }
    if (class_exists('XoopsEditorHandler')) {
        $nkfishTabList = \XoopsEditorHandler::getInstance()->getList();
        if (is_array($nkfishTabList) && $nkfishTabList) {
            $nkfishTabEditorOptions = array_flip($nkfishTabList);
        }
    }
} catch (\Throwable $e) {
    // 保留預設選項
}
$modversion['config'][] = [
    'name' => 'html_editor',
    'title' => '_MI_NKFISH_TAB_HTML_EDITOR',
    'description' => '_MI_NKFISH_TAB_HTML_EDITOR_DESC',
    'formtype' => 'select',
    'valuetype' => 'text',
    'default' => 'tinymce',
    'options' => $nkfishTabEditorOptions,
];

//---偏好設定（外部截圖服務）---//
$modversion['config'][] = [
    'name' => 'shot_enabled',
    'title' => '_MI_NKFISH_TAB_SHOT_ENABLED',
    'description' => '_MI_NKFISH_TAB_SHOT_ENABLED_DESC',
    'formtype' => 'yesno',
    'valuetype' => 'int',
    'default' => 1,
];

//---評論（範例，需要時取消註解）---//
// $modversion['hasComments'] = 1;
// $modversion['comments'][] = ['pageName' => '單一頁面.php', 'itemName' => '主編號'];

//---通知（範例，需要時取消註解）---//
// $modversion['hasNotification'] = 1;
