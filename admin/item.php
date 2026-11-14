<?php
// 後台項目的表單與寫入（列表畫面在 zone.php 專區工作台）。寫入與上傳邏輯都在 class/Item.php；導向網址由 class/Workspace.php 決定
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

// 從 POST 取項目表單欄位
function nkfish_tab_item_input(): array
{
    return [
        'type' => Request::getString('type', '', 'POST'),
        'title' => Request::getString('title', '', 'POST'),
        'description' => Request::getText('description', '', 'POST'),
        'url' => Request::getString('url', '', 'POST'),
        'sort' => Request::getInt('sort', 0, 'POST'),
        'enabled' => Request::getInt('enabled', 0, 'POST'),
        'new_window' => Request::getInt('new_window', 0, 'POST'),
        'display_style' => Request::getString('display_style', 'text', 'POST'),
        'color' => Request::getString('color', '', 'POST'),
        'recommender' => Request::getString('recommender', '', 'POST'),
    ];
}

// 錯誤碼 → 語系文字
function nkfish_tab_item_error_texts(array $codes): array
{
    $map = [
        'type_invalid' => _AM_NKFISH_TAB_ERR_ITEM_TYPE,
        'title_required' => _AM_NKFISH_TAB_ERR_ITEM_TITLE_REQUIRED,
        'title_too_long' => _AM_NKFISH_TAB_ERR_ITEM_TITLE_TOO_LONG,
        'url_invalid' => _AM_NKFISH_TAB_ERR_URL_INVALID,
        'file_required' => _AM_NKFISH_TAB_ERR_FILE_REQUIRED,
        'file_type' => _AM_NKFISH_TAB_ERR_FILE_TYPE,
        'file_size' => sprintf(_AM_NKFISH_TAB_ERR_FILE_SIZE, Rules::formatSize(Rules::uploadLimit((string) ini_get('upload_max_filesize'), (string) ini_get('post_max_size')))),
        'file_upload' => _AM_NKFISH_TAB_ERR_FILE_UPLOAD,
        'file_dir' => _AM_NKFISH_TAB_ERR_FILE_DIR,
        'file_move' => _AM_NKFISH_TAB_ERR_FILE_MOVE,
        'not_found' => _AM_NKFISH_TAB_ERR_ITEM_NOT_FOUND,
        'tab_not_found' => _AM_NKFISH_TAB_ERR_TAB_NOT_FOUND,
        'db_error' => _AM_NKFISH_TAB_ERR_DB,
        'style_invalid' => _AM_NKFISH_TAB_ERR_STYLE_INVALID,
        'color_invalid' => _AM_NKFISH_TAB_ERR_COLOR_INVALID,
        'recommender_too_long' => _AM_NKFISH_TAB_ERR_RECOMMENDER_TOO_LONG,
        'thumb_type' => _AM_NKFISH_TAB_ERR_THUMB_TYPE,
        'thumb_size' => _AM_NKFISH_TAB_ERR_THUMB_SIZE,
        'thumb_upload' => _AM_NKFISH_TAB_ERR_THUMB_UPLOAD,
    ];

    return array_map(static fn($c) => $map[$c] ?? $c, $codes);
}

// 共用：所屬頁籤、專區與 token
function nkfish_tab_item_common(array $tab, array $zone)
{
    global $xoopsTpl;
    $xoopsTpl->assign('tab', ['tab_id' => (int) $tab['tab_id'], 'title' => (string) $tab['title']]);
    $xoopsTpl->assign('zone', ['zone_id' => (int) $zone['zone_id'], 'title' => (string) $zone['title']]);
    $xoopsTpl->assign('back_url', $GLOBALS['back']);
    include_once XOOPS_ROOT_PATH . '/class/xoopsformloader.php';
    $token = new \XoopsFormHiddenToken();
    $xoopsTpl->assign('token_form', $token->render());
}

// 顯示表單（新增或編輯）；$item 為要帶入的值，另可含 orig_name、file_size（目前已存的檔案）
function nkfish_tab_item_form(array $tab, array $zone, array $item, int $id, array $errorCodes)
{
    global $xoopsTpl;
    nkfish_tab_item_common($tab, $zone);
    $item['file_size_text'] = Rules::formatSize((int) ($item['file_size'] ?? 0));
    $xoopsTpl->assign('item', $item);
    $xoopsTpl->assign('item_id', $id);
    $xoopsTpl->assign('errors', nkfish_tab_item_error_texts($errorCodes));
    $xoopsTpl->assign('next_op', $id > 0 ? 'item_update' : 'item_store');
    $xoopsTpl->assign('upload_limit_text', Rules::formatSize(Rules::uploadLimit((string) ini_get('upload_max_filesize'), (string) ini_get('post_max_size'))));
    $xoopsTpl->assign('allowed_ext', implode(', ', Rules::ALLOWED_EXT));
}

/*-----------變數過濾----------*/
$op = Request::getString('op');
$item_id = Request::getInt('item_id');
$tab_id = Request::getInt('tab_id');

// 超過 post_max_size 時 PHP 清空 $_POST 與 $_FILES，op 與 token 都讀不到；改用網址上的 tab_id / item_id 判斷來源。
// 導回「原本的表單」而不是工作台：管理者馬上能改選較小的檔再送，且訊息顯示的上限在表單上也看得到。
if (Rules::isOversizedPost((string) ($_SERVER['REQUEST_METHOD'] ?? ''), $_POST, $_FILES, (int) ($_SERVER['CONTENT_LENGTH'] ?? 0), Rules::iniBytes((string) ini_get('post_max_size')))) {
    $sizeMsg = nkfish_tab_item_error_texts(['file_size'])[0];
    $oversizedItem = $item_id > 0 ? Item::find($item_id) : null;
    $oversizedTabId = $oversizedItem ? (int) $oversizedItem['tab_id'] : $tab_id;
    if ($oversizedItem) {
        redirect_header('item.php?op=item_edit&item_id=' . $item_id, 3, $sizeMsg);
        exit;
    }
    if ($oversizedTabId > 0 && Tab::find($oversizedTabId)) {
        redirect_header('item.php?op=item_create&tab_id=' . $oversizedTabId, 3, $sizeMsg);
        exit;
    }
    redirect_header('main.php', 3, _AM_NKFISH_TAB_ERR_TAB_NOT_FOUND);
    exit;
}

// 有 item_id 的操作以項目實際所屬頁籤為準
$itemRow = $item_id > 0 ? Item::find($item_id) : null;
if ($itemRow) {
    $tab_id = (int) $itemRow['tab_id'];
}
$tabRow = $tab_id > 0 ? Tab::find($tab_id) : null;
if (!$tabRow) {
    redirect_header('main.php', 3, _AM_NKFISH_TAB_ERR_TAB_NOT_FOUND);
    exit;
}
$zoneRow = Zone::find((int) $tabRow['zone_id']);
if (!$zoneRow) {
    redirect_header('main.php', 3, _AM_NKFISH_TAB_ERR_ZONE_NOT_FOUND);
    exit;
}
// 寫入後與取消都回工作台的該頁籤
$back = Workspace::url((int) $zoneRow['zone_id'], $tab_id);
$uid = (isset($xoopsUser) && is_object($xoopsUser)) ? (int) $xoopsUser->uid() : 0;
$upload = (isset($_FILES['file']) && is_array($_FILES['file'])) ? $_FILES['file'] : null;
$thumbUpload = (isset($_FILES['thumb_file']) && is_array($_FILES['thumb_file'])) ? $_FILES['thumb_file'] : null;

// 存檔成功後的導向訊息：縮圖處理異常時附在「已儲存」之後，讓管理者看得到
function nkfish_tab_item_saved_message(string $thumb): string
{
    if ($thumb === 'capture_failed') {
        return _AM_NKFISH_TAB_SAVED . _AM_NKFISH_TAB_THUMB_CAPTURE_FAILED;
    }
    if ($thumb === 'waiting') {
        return _AM_NKFISH_TAB_SAVED . _AM_NKFISH_TAB_THUMB_WAITING_SAVED;
    }
    if ($thumb === 'manual_failed') {
        return _AM_NKFISH_TAB_SAVED . _AM_NKFISH_TAB_THUMB_MANUAL_FAILED;
    }

    return _AM_NKFISH_TAB_SAVED;
}

/*-----------執行動作判斷區----------*/
switch ($op) {
    case 'item_create':
        $now_op = 'item_admin_form';
        // 工作台的「新增連結」「上傳檔案」按鈕以 type=link|file 預選類型
        $type = Request::getString('type', 'link', 'GET') === 'file' ? 'file' : 'link';
        nkfish_tab_item_form($tabRow, $zoneRow, ['type' => $type, 'title' => '', 'description' => '', 'url' => '', 'sort' => 0, 'enabled' => 1, 'new_window' => 0, 'display_style' => 'text', 'color' => '', 'recommender' => ''], 0, []);
        break;

    case 'item_edit':
        if (!$itemRow) {
            redirect_header($back, 3, _AM_NKFISH_TAB_ERR_ITEM_NOT_FOUND);
            exit;
        }
        $now_op = 'item_admin_form';
        nkfish_tab_item_form($tabRow, $zoneRow, [
            'type' => (string) $itemRow['type'],
            'title' => (string) $itemRow['title'],
            'description' => (string) $itemRow['description'],
            'url' => (string) $itemRow['url'],
            'sort' => (int) $itemRow['sort'],
            'enabled' => (int) $itemRow['enabled'],
            'new_window' => (int) $itemRow['new_window'],
            'orig_name' => (string) $itemRow['orig_name'],
            'file_size' => (int) $itemRow['file_size'],
            'display_style' => (string) ($itemRow['display_style'] ?? 'text'),
            'color' => (string) ($itemRow['color'] ?? ''),
            'recommender' => (string) ($itemRow['recommender'] ?? ''),
            'thumb_name' => (string) ($itemRow['thumb_name'] ?? ''),
            'thumb_source' => (string) ($itemRow['thumb_source'] ?? ''),
            'thumb_wait' => (int) ($itemRow['thumb_wait'] ?? 0),
        ], $item_id, []);
        break;

    case 'item_store':
        nkfish_tab_require_write($back);
        $in = nkfish_tab_item_input();
        $r = Item::save($tab_id, 0, $in, $upload, $thumbUpload, Request::getInt('thumb_recapture', 0, 'POST') === 1, false, null, null, null, $uid);
        if ($r['ok']) {
            redirect_header($back, $r['thumb'] === 'capture_failed' || $r['thumb'] === 'manual_failed' ? 4 : 2, nkfish_tab_item_saved_message($r['thumb']));
            exit;
        }
        $now_op = 'item_admin_form';
        nkfish_tab_item_form($tabRow, $zoneRow, $in, 0, $r['errors']);
        break;

    case 'item_update':
        nkfish_tab_require_write($back);
        $in = nkfish_tab_item_input();
        $r = Item::save($tab_id, $item_id, $in, $upload, $thumbUpload, Request::getInt('thumb_recapture', 0, 'POST') === 1, Request::getInt('thumb_remove', 0, 'POST') === 1);
        if ($r['ok']) {
            redirect_header($back, $r['thumb'] === 'capture_failed' || $r['thumb'] === 'manual_failed' ? 4 : 2, nkfish_tab_item_saved_message($r['thumb']));
            exit;
        }
        if ($r['errors'] === ['not_found']) {
            redirect_header($back, 3, _AM_NKFISH_TAB_ERR_ITEM_NOT_FOUND);
            exit;
        }
        $cur = Item::find($item_id);
        if ($cur && $cur['type'] === 'file') {
            $in['orig_name'] = (string) $cur['orig_name'];
            $in['file_size'] = (int) $cur['file_size'];
        }
        if ($cur) {
            $in['thumb_name'] = (string) ($cur['thumb_name'] ?? '');
            $in['thumb_source'] = (string) ($cur['thumb_source'] ?? '');
            $in['thumb_wait'] = (int) ($cur['thumb_wait'] ?? 0);
        }
        $now_op = 'item_admin_form';
        nkfish_tab_item_form($tabRow, $zoneRow, $in, $item_id, $r['errors']);
        break;

    case 'item_destroy':
        nkfish_tab_require_write($back);
        $ok = Item::destroy($item_id);
        redirect_header($back, 2, $ok ? _AM_NKFISH_TAB_DELETED : _AM_NKFISH_TAB_ERR_ITEM_NOT_FOUND);
        exit;

    case 'item_sort':
        nkfish_tab_require_write($back);
        $n = Item::bulkSave($tab_id, Request::getArray('sort', [], 'POST'), Request::getArray('enabled', [], 'POST'));
        redirect_header($back, 2, sprintf(_AM_NKFISH_TAB_BULK_SAVED, $n));
        exit;

    case 'item_index':
    default:
        // 舊的項目列表網址：導向專區工作台（避免書籤失效）
        redirect_header($back, 0, '');
        exit;
}

/*-----------秀出結果區--------------*/
$xoopsTpl->assign('now_op', $now_op);
$xoopsTpl->assign('action_file', 'item.php');
$xoopsTpl->assign('overview_url', Workspace::OVERVIEW);
$xoopsTpl->assign('is_module_admin', true);
$xoTheme->addStylesheet(XOOPS_URL . '/modules/tadtools/css/font-awesome/css/font-awesome.css');
$xoTheme->addStylesheet(XOOPS_URL . '/modules/tadtools/css/xoops_adm4.css');
$xoTheme->addStylesheet(XOOPS_URL . '/modules/nkfish_tab/css/module.css?v=' . (int) @filemtime(dirname(__DIR__) . '/css/module.css'));
require_once __DIR__ . '/footer.php';
