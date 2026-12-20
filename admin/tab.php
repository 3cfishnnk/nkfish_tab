<?php
// 後台頁籤的表單與寫入（列表畫面在 zone.php 專區工作台）。寫入邏輯都在 class/Tab.php 與 class/Cascade.php；導向網址由 class/Workspace.php 決定
use Xmf\Request;
use XoopsModules\Nkfish_tab\Front;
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
// 從 POST 取頁籤表單欄位
function nkfish_tab_tab_input(): array
{
    $in = [
        'title' => Request::getString('title', '', 'POST'),
        'sort' => Request::getInt('sort', 0, 'POST'),
        'enabled' => Request::getInt('enabled', 0, 'POST'),
        'pass' => (string) Request::getVar('pass', '', 'POST', 'none'),
        'clear' => Request::getInt('clear', 0, 'POST'),
        'columns' => Request::getString('columns', '3', 'POST'),
        'content_type' => Request::getString('content_type', 'items', 'POST'),
        // HTML 內容不在這裡過濾（保留標籤），由 Tab 以 HTMLPurifier 過濾後才存
        'html_content' => (string) Request::getText('html_content', '', 'POST'),
    ];
    // 沒送出版面時不帶鍵：新增用 mixed、修改維持原值（見 Tab）
    if (Request::hasVar('layout', 'POST')) {
        $in['layout'] = Request::getString('layout', '', 'POST');
    }

    return $in;
}

// 錯誤碼 → 語系文字
function nkfish_tab_tab_error_texts(array $codes): array
{
    $map = [
        'title_required' => _AM_NKFISH_TAB_ERR_TAB_TITLE_REQUIRED,
        'title_too_long' => _AM_NKFISH_TAB_ERR_TAB_TITLE_TOO_LONG,
        'columns_invalid' => _AM_NKFISH_TAB_ERR_TAB_COLUMNS_INVALID,
        'layout_invalid' => _AM_NKFISH_TAB_ERR_TAB_LAYOUT_INVALID,
        'content_type_invalid' => _AM_NKFISH_TAB_ERR_TAB_CONTENT_TYPE_INVALID,
        'html_too_long' => _AM_NKFISH_TAB_ERR_TAB_HTML_TOO_LONG,
        'html_filter_unavailable' => _AM_NKFISH_TAB_ERR_TAB_HTML_FILTER_UNAVAILABLE,
        'not_found' => _AM_NKFISH_TAB_ERR_TAB_NOT_FOUND,
        'zone_not_found' => _AM_NKFISH_TAB_ERR_ZONE_NOT_FOUND,
        'db_error' => _AM_NKFISH_TAB_ERR_DB,
    ];

    return array_map(static fn($c) => $map[$c] ?? $c, $codes);
}

// 共用：指定所屬專區與 token
function nkfish_tab_tab_common(array $zone)
{
    global $xoopsTpl;
    $xoopsTpl->assign('zone', ['zone_id' => (int) $zone['zone_id'], 'title' => (string) $zone['title']]);
    $xoopsTpl->assign('back_url', $GLOBALS['back']);
    include_once XOOPS_ROOT_PATH . '/class/xoopsformloader.php';
    $token = new \XoopsFormHiddenToken();
    $xoopsTpl->assign('token_form', $token->render());
}

// 產生 HTML 編輯器的表單元件 HTML（偏好設定決定哪一種編輯器；單獨抽出方便測試時替換）
function nkfish_tab_tab_editor_html(string $value): string
{
    include_once XOOPS_ROOT_PATH . '/class/xoopsformloader.php';
    $editor = (string) ($GLOBALS['xoopsModuleConfig']['html_editor'] ?? 'tinymce');
    $el = new \XoopsFormEditor(_AM_NKFISH_TAB_TAB_HTML_CONTENT, 'html_content', [
        'editor' => $editor,
        'value' => $value,
        'rows' => 20,
        'cols' => 80,
        'width' => '100%',
        'height' => '400px',
    ]);

    return $el->render();
}

// 顯示表單（新增或編輯）
function nkfish_tab_tab_form(array $zone, array $tab, int $id, array $errorCodes, bool $hasPass = false)
{
    global $xoopsTpl;
    nkfish_tab_tab_common($zone);
    // 欄數不合法（送出被拒時）表單改回預設 3，避免下拉沒有對應選項
    $tab['columns'] = Rules::validColumns($tab['columns'] ?? 3) ? (int) $tab['columns'] : 3;
    $tab['layout'] = Front::layoutOf($tab['layout'] ?? 'mixed');
    $tab['content_type'] = ($tab['content_type'] ?? 'items') === 'html' ? 'html' : 'items';
    $tab['html_content'] = (string) ($tab['html_content'] ?? '');
    $xoopsTpl->assign('tab', $tab);
    $xoopsTpl->assign('html_editor_html', nkfish_tab_tab_editor_html($tab['html_content']));
    $xoopsTpl->assign('tab_id', $id);
    $xoopsTpl->assign('has_pass', $hasPass);
    $xoopsTpl->assign('errors', nkfish_tab_tab_error_texts($errorCodes));
    $xoopsTpl->assign('next_op', $id > 0 ? 'tab_update' : 'tab_store');
}

/*-----------變數過濾----------*/
$op = Request::getString('op');
$tab_id = Request::getInt('tab_id');
$zone_id = Request::getInt('zone_id');

// 有 tab_id 的操作以頁籤實際所屬專區為準
$tabRow = $tab_id > 0 ? Tab::find($tab_id) : null;
if ($tabRow) {
    $zone_id = (int) $tabRow['zone_id'];
}
$zoneRow = $zone_id > 0 ? Zone::find($zone_id) : null;
if (!$zoneRow) {
    redirect_header('main.php', 3, _AM_NKFISH_TAB_ERR_ZONE_NOT_FOUND);
    exit;
}
// 寫入後與取消都回工作台；有 tab_id 時停在該頁籤
$back = Workspace::url($zone_id, $tab_id > 0 ? $tab_id : null);

/*-----------執行動作判斷區----------*/
switch ($op) {
    case 'tab_create':
        $now_op = 'tab_admin_form';
        nkfish_tab_tab_form($zoneRow, ['title' => '', 'sort' => 0, 'enabled' => 1, 'columns' => 3, 'layout' => 'mixed', 'content_type' => 'items', 'html_content' => ''], 0, []);
        break;

    case 'tab_quick_store':
        $cur = Request::getInt('current_tab_id', 0, 'POST');
        nkfish_tab_require_write(Workspace::url($zone_id, $cur));
        $r = Tab::quickStore($zone_id, Request::getString('title', '', 'POST'));
        if ($r['ok']) {
            redirect_header(Workspace::url($zone_id, $r['id']), 2, _AM_NKFISH_TAB_SAVED);
            exit;
        }
        redirect_header(Workspace::url($zone_id, $cur), 3, implode(' ', nkfish_tab_tab_error_texts($r['errors'])));
        exit;

    case 'tab_edit':
        if (!$tabRow) {
            redirect_header($back, 3, _AM_NKFISH_TAB_ERR_TAB_NOT_FOUND);
            exit;
        }
        $now_op = 'tab_admin_form';
        nkfish_tab_tab_form($zoneRow, [
            'title' => (string) $tabRow['title'],
            'sort' => (int) $tabRow['sort'],
            'enabled' => (int) $tabRow['enabled'],
            'columns' => (int) $tabRow['columns'],
            'layout' => (string) ($tabRow['layout'] ?? 'mixed'),
            'content_type' => (string) ($tabRow['content_type'] ?? 'items'),
            'html_content' => (string) ($tabRow['html_content'] ?? ''),
        ], $tab_id, [], ((string) $tabRow['pass_hash']) !== '');
        break;

    case 'tab_store':
        nkfish_tab_require_write($back);
        $in = nkfish_tab_tab_input();
        $r = Tab::store($zone_id, $in);
        if ($r['ok']) {
            redirect_header(Workspace::url($zone_id, $r['id']), 2, _AM_NKFISH_TAB_SAVED);
            exit;
        }
        $now_op = 'tab_admin_form';
        unset($in['pass']);
        nkfish_tab_tab_form($zoneRow, $in, 0, $r['errors'], false);
        break;

    case 'tab_update':
        nkfish_tab_require_write($back);
        $in = nkfish_tab_tab_input();
        $r = Tab::update($tab_id, $in);
        if ($r['ok']) {
            redirect_header($back, 2, _AM_NKFISH_TAB_SAVED);
            exit;
        }
        if ($r['errors'] === ['not_found']) {
            redirect_header($back, 3, _AM_NKFISH_TAB_ERR_TAB_NOT_FOUND);
            exit;
        }
        $now_op = 'tab_admin_form';
        unset($in['pass']);
        nkfish_tab_tab_form($zoneRow, $in, $tab_id, $r['errors'], $tabRow && ((string) $tabRow['pass_hash']) !== '');
        break;

    case 'tab_destroy':
        nkfish_tab_require_write($back);
        $ok = Tab::destroy($tab_id);
        $back = Workspace::afterTabDelete($zone_id, Tab::all($zone_id));
        redirect_header($back, 2, $ok ? _AM_NKFISH_TAB_DELETED : _AM_NKFISH_TAB_ERR_TAB_NOT_FOUND);
        exit;

    case 'tab_sort':
        nkfish_tab_require_write($back);
        $n = Tab::bulkSave($zone_id, Request::getArray('sort', [], 'POST'), Request::getArray('enabled', [], 'POST'));
        redirect_header($back, 2, sprintf(_AM_NKFISH_TAB_BULK_SAVED, $n));
        exit;

    case 'tab_index':
    default:
        // 舊的頁籤列表網址：導向專區工作台（避免書籤失效）
        redirect_header(Workspace::url($zone_id), 0, '');
        exit;
}

/*-----------秀出結果區--------------*/
$xoopsTpl->assign('now_op', $now_op);
$xoopsTpl->assign('action_file', 'tab.php');
$xoopsTpl->assign('overview_url', Workspace::OVERVIEW);
$xoopsTpl->assign('is_module_admin', true);
$xoTheme->addStylesheet(XOOPS_URL . '/modules/tadtools/css/font-awesome/css/font-awesome.css');
$xoTheme->addStylesheet(XOOPS_URL . '/modules/tadtools/css/xoops_adm4.css');
$xoTheme->addStylesheet(XOOPS_URL . '/modules/nkfish_tab/css/module.css?v=' . (int) @filemtime(dirname(__DIR__) . '/css/module.css'));
require_once __DIR__ . '/footer.php';
