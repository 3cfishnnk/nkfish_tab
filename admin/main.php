<?php
// 後台入口（專區管理）。流程與前台 index.php 相同，但能進到這裡的一定是管理員，所以不需要再檢查權限
// 本檔只負責取參數、呼叫 Zone 類別、導向；寫入邏輯都在 class/Zone.php 與 class/Cascade.php
use Xmf\Request;
use XoopsModules\Nkfish_tab\Rules;
use XoopsModules\Nkfish_tab\Zone;

/*-----------引入檔案區--------------*/
$GLOBALS['xoopsOption']['template_main'] = 'nkfish_tab_admin.tpl';
require_once __DIR__ . '/header.php';
require_once dirname(__DIR__) . '/preloads/autoloader.php';
require_once dirname(__DIR__) . '/function.php';
require_once __DIR__ . '/functions.php';
xoops_loadLanguage('admin', $xoopsModule->getVar('dirname'));

/*-----------函式區--------------*/
// 從 POST 取專區表單欄位
function nkfish_tab_zone_input(): array
{
    return [
        'title' => Request::getString('title', '', 'POST'),
        'description' => Request::getText('description', '', 'POST'),
        'sort' => Request::getInt('sort', 0, 'POST'),
        'enabled' => Request::getInt('enabled', 0, 'POST'),
        'hidden' => Request::getInt('hidden', 0, 'POST'),
        'standalone' => Request::getInt('standalone', 0, 'POST'),
        'tab_style' => Request::getString('tab_style', '', 'POST'),
        'tab_color' => Request::getString('tab_color', '', 'POST'),
        'pass' => (string) Request::getVar('pass', '', 'POST', 'none'),
        'clear' => Request::getInt('clear', 0, 'POST'),
    ];
}

// 錯誤碼 → 語系文字
function nkfish_tab_zone_error_texts(array $codes): array
{
    $map = [
        'title_required' => _AM_NKFISH_TAB_ERR_TITLE_REQUIRED,
        'title_too_long' => _AM_NKFISH_TAB_ERR_TITLE_TOO_LONG,
        'not_found' => _AM_NKFISH_TAB_ERR_ZONE_NOT_FOUND,
        'tab_style_invalid' => _AM_NKFISH_TAB_ERR_TAB_STYLE_INVALID,
        'tab_color_invalid' => _AM_NKFISH_TAB_ERR_TAB_COLOR_INVALID,
        'db_error' => _AM_NKFISH_TAB_ERR_DB,
    ];

    return array_map(static fn($c) => $map[$c] ?? $c, $codes);
}

// 顯示表單（新增或編輯）；$zone 為要帶入的值（不含密碼）
function nkfish_tab_zone_form(array $zone, int $id, array $errorCodes, bool $hasPass)
{
    global $xoopsTpl;
    // 下拉只能預選合法值：不合法（含資料庫舊值）帶預設
    $style = (string) ($zone['tab_style'] ?? '');
    $zone['tab_style'] = Rules::validTabStyle($style) ? $style : 'folder';
    $color = (string) ($zone['tab_color'] ?? '');
    $zone['tab_color'] = Rules::validTabColor($color) ? $color : '';
    $xoopsTpl->assign('zone', $zone);
    $xoopsTpl->assign('zone_id', $id);
    $xoopsTpl->assign('has_pass', $hasPass);
    $xoopsTpl->assign('errors', nkfish_tab_zone_error_texts($errorCodes));
    $xoopsTpl->assign('next_op', $id > 0 ? 'zone_update' : 'zone_store');
    include_once XOOPS_ROOT_PATH . '/class/xoopsformloader.php';
    $token = new \XoopsFormHiddenToken();
    $xoopsTpl->assign('token_form', $token->render());
}

/*-----------變數過濾----------*/
$op = Request::getString('op');
$zone_id = Request::getInt('zone_id');

/*-----------執行動作判斷區----------*/
switch ($op) {
    case 'zone_create':
        $now_op = 'zone_admin_form';
        nkfish_tab_zone_form(['title' => '', 'description' => '', 'sort' => 0, 'enabled' => 1, 'hidden' => 0, 'standalone' => 0, 'tab_style' => 'folder', 'tab_color' => ''], 0, [], false);
        break;

    case 'zone_edit':
        $row = Zone::find($zone_id);
        if (!$row) {
            redirect_header('main.php', 3, _AM_NKFISH_TAB_ERR_ZONE_NOT_FOUND);
            exit;
        }
        $now_op = 'zone_admin_form';
        nkfish_tab_zone_form([
            'title' => (string) $row['title'],
            'description' => (string) $row['description'],
            'sort' => (int) $row['sort'],
            'enabled' => (int) $row['enabled'],
            'hidden' => (int) ($row['hidden'] ?? 0),
            'standalone' => (int) $row['standalone'],
            'tab_style' => (string) ($row['tab_style'] ?? ''),
            'tab_color' => (string) ($row['tab_color'] ?? ''),
        ], $zone_id, [], ((string) $row['pass_hash']) !== '');
        break;

    case 'zone_store':
        nkfish_tab_require_write();
        $in = nkfish_tab_zone_input();
        $r = Zone::store($in);
        if ($r['ok']) {
            redirect_header('main.php', 2, _AM_NKFISH_TAB_SAVED);
            exit;
        }
        $now_op = 'zone_admin_form';
        unset($in['pass']);
        nkfish_tab_zone_form($in, 0, $r['errors'], false);
        break;

    case 'zone_update':
        nkfish_tab_require_write();
        $in = nkfish_tab_zone_input();
        $r = Zone::update($zone_id, $in);
        if ($r['ok']) {
            redirect_header('main.php', 2, _AM_NKFISH_TAB_SAVED);
            exit;
        }
        if ($r['errors'] === ['not_found']) {
            redirect_header('main.php', 3, _AM_NKFISH_TAB_ERR_ZONE_NOT_FOUND);
            exit;
        }
        $cur = Zone::find($zone_id);
        $now_op = 'zone_admin_form';
        unset($in['pass']);
        nkfish_tab_zone_form($in, $zone_id, $r['errors'], $cur && ((string) $cur['pass_hash']) !== '');
        break;

    case 'zone_destroy':
        nkfish_tab_require_write();
        $ok = Zone::destroy($zone_id);
        redirect_header('main.php', 2, $ok ? _AM_NKFISH_TAB_DELETED : _AM_NKFISH_TAB_ERR_ZONE_NOT_FOUND);
        exit;

    case 'zone_sort':
        nkfish_tab_require_write();
        $n = Zone::bulkSave(Request::getArray('sort', [], 'POST'), Request::getArray('enabled', [], 'POST'), Request::getArray('hidden', [], 'POST'));
        redirect_header('main.php', 2, sprintf(_AM_NKFISH_TAB_BULK_SAVED, $n));
        exit;

    case 'zone_index':
    default:
        $op = 'zone_index';
        $now_op = 'zone_admin_index';
        $xoopsTpl->assign('zones', Zone::all());
        include_once XOOPS_ROOT_PATH . '/class/xoopsformloader.php';
        $token = new \XoopsFormHiddenToken();
        $xoopsTpl->assign('token_form', $token->render());
        break;
}

/*-----------秀出結果區--------------*/
$xoopsTpl->assign('now_op', $now_op);
$xoopsTpl->assign('action_file', 'main.php');
$xoopsTpl->assign('is_module_admin', true);
$xoTheme->addStylesheet(XOOPS_URL . '/modules/tadtools/css/font-awesome/css/font-awesome.css');
$xoTheme->addStylesheet(XOOPS_URL . '/modules/tadtools/css/xoops_adm4.css');
$xoTheme->addStylesheet(XOOPS_URL . '/modules/nkfish_tab/css/module.css?v=' . (int) @filemtime(dirname(__DIR__) . '/css/module.css'));
require_once __DIR__ . '/footer.php';
