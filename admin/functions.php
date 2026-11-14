<?php
// 後台共用函式（main.php、tab.php、item.php、ajax.php 共用）
use Xmf\FilterInput;
use Xmf\Request;
use XoopsModules\Nkfish_tab\Editor;
use XoopsModules\Nkfish_tab\EditorApi;
use XoopsModules\Nkfish_tab\Zone;

// 寫入類 op 的共同關卡：必須 POST 且 XOOPS token 有效，否則不寫入、導回 $back 並顯示錯誤
// token 用核心 $xoopsSecurity->check()，不用 TadTools 的 xoops_security_check（本機 127.0.0.1 會略過檢查）
function nkfish_tab_require_write(string $back = 'main.php')
{
    $tokenOk = $GLOBALS['xoopsSecurity']->check();
    if (!Zone::writeAllowed((string) ($_SERVER['REQUEST_METHOD'] ?? ''), $tokenOk)) {
        $msg = ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' ? _AM_NKFISH_TAB_ERR_POST_ONLY : _AM_NKFISH_TAB_ERR_TOKEN;
        redirect_header($back, 3, $msg);
        exit;
    }
}

// ---------- 視覺編排背景端點（admin/ajax.php）用：一律回 JSON 陣列，不轉址、不輸出 HTML ----------

// 語系常數有定義就用，沒有就用預設文字（ajax.php 在載入 cp_header 前，模組 admin 語系尚未載入）
function nkfish_tab_lang(string $const, string $fallback): string
{
    return defined($const) ? (string) constant($const) : $fallback;
}

/**
 * JSON 版寫入守門：依 Editor::gate 的順序檢查 POST → 本模組管理員 → token。
 * 只有「POST 且是管理員」才呼叫 $xoopsSecurity->check()（預設 clearIfValid=true，驗證成功即作廢該 token）；
 * GET 或非管理員不碰 token，避免 GET 帶來的有效 token 被消耗。
 * 放行回 null；失敗回 Editor::response 形狀的失敗陣列（不含 token，由呼叫端決定是否附上），絕不轉址。
 */
function nkfish_tab_require_write_json(string $method, bool $isAdmin): ?array
{
    $tokenOk = false;
    if (strtoupper($method) === 'POST' && $isAdmin) {
        $tokenOk = (bool) $GLOBALS['xoopsSecurity']->check();
    }
    $code = Editor::gate($method, $isAdmin, $tokenOk);
    if ($code === '') {
        return null;
    }
    $messages = [
        'post_only' => nkfish_tab_lang('_AM_NKFISH_TAB_ERR_POST_ONLY', '此操作只接受表單送出，未變更任何資料。'),
        'no_permission' => nkfish_tab_lang('_NOPERM', '您沒有權限執行此操作'),
        'token' => nkfish_tab_lang('_AM_NKFISH_TAB_ERR_AJAX_TOKEN', '頁面已逾時，請重新整理後再操作'),
    ];

    return Editor::response(false, [], $messages[$code], [$code]);
}

/**
 * 端點第一關（載入 include/cp_header.php 之前呼叫）：
 * 1. 請求超過 post_max_size → file_size（守門之前；不附 token）。
 * 2. 未登入或非本模組管理員 → post_only／no_permission（不碰 token、不附 token）。
 * 回 null 表示「是管理員且大小正常」，呼叫端接著載入 cp_header 再呼叫 nkfish_tab_ajax_admin。
 *
 * @param array $rawPost 原始 $_POST（判斷是否被 PHP 清空用）
 */
function nkfish_tab_ajax_precheck(string $method, bool $isAdmin, array $rawPost, array $files, int $contentLength, int $postMax): ?array
{
    $over = EditorApi::oversizedResponse($method, $rawPost, $files, $contentLength, $postMax);
    if ($over !== null) {
        return $over;
    }
    if (!$isAdmin) {
        return nkfish_tab_require_write_json($method, false);
    }

    return null;
}

/**
 * 端點第二關（管理員，已載入 cp_header）：JSON 守門（驗證並作廢 token）→ EditorApi::handle →
 * 不論成功失敗都以 createToken() 附上新 token（比照核心 menus 的 menus_send_json，前端以它換掉舊 token）。
 *
 * @param array $input nkfish_tab_ajax_input() 的結果
 */
function nkfish_tab_ajax_admin(string $method, array $input, array $files, array $ctx): array
{
    $fail = nkfish_tab_require_write_json($method, true);
    if ($fail !== null) {
        $res = $fail;
    } else {
        $op = isset($input['op']) && is_string($input['op']) ? $input['op'] : '';
        $res = EditorApi::handle($op, $input, $files, $ctx);
    }
    $res['token'] = (string) $GLOBALS['xoopsSecurity']->createToken();

    return $res;
}

/**
 * 以 Xmf\Request 從 POST 本文取出 EditorApi::handle 需要的欄位（只收 POST；沒送的欄位不放入，
 * 讓 item_save／preview 草稿保留「未給的欄位沿用原值」）。取值方式比照 admin/item.php 的表單。
 * draft[...] 只用於預覽（不寫入），過濾方式見 nkfish_tab_ajax_clean_draft，交給 Item::validate 檢查。
 */
function nkfish_tab_ajax_input(): array
{
    $in = ['op' => Request::getCmd('op', '', 'POST')];
    $ints = ['zone_id', 'tab_id', 'item_id', 'new_window', 'enabled', 'thumb_recapture', 'thumb_remove'];
    $strings = ['type', 'title', 'url', 'display_style', 'color', 'recommender'];
    $texts = ['description', 'text'];
    foreach ($ints as $k) {
        if (Request::hasVar($k, 'POST')) {
            $in[$k] = Request::getInt($k, 0, 'POST');
        }
    }
    foreach ($strings as $k) {
        if (Request::hasVar($k, 'POST')) {
            $in[$k] = Request::getString($k, '', 'POST');
        }
    }
    foreach ($texts as $k) {
        if (Request::hasVar($k, 'POST')) {
            $in[$k] = Request::getText($k, '', 'POST');
        }
    }
    if (Request::hasVar('ids', 'POST')) {
        $in['ids'] = array_values(Request::getArray('ids', [], 'POST'));
    }
    if (Request::hasVar('draft', 'POST')) {
        $in['draft'] = nkfish_tab_ajax_clean_draft(Request::getVar('draft', [], 'POST', 'array', Request::MASK_ALLOW_RAW));
    }

    return $in;
}

/**
 * 預覽草稿（draft[...]）的欄位過濾，與儲存時 nkfish_tab_ajax_input 的取值完全一致，讓預覽與儲存後的畫面相同：
 * 文字欄位（type、title、url、display_style、color、recommender）trim 後以 FilterInput::clean(…, 'string') 濾掉 HTML 標籤
 * （即 Request::getString 的做法）；description 只 trim、保留原樣（即 Request::getText）；
 * item_id、new_window、enabled 取整數（即 Request::getInt，仍以字串放入）。只留允許的欄位，沒給的欄位不放入。
 *
 * @param mixed $raw 未過濾的 draft 陣列（非陣列視為空）
 */
function nkfish_tab_ajax_clean_draft($raw): array
{
    $draft = [];
    if (!is_array($raw)) {
        return $draft;
    }
    foreach (array_merge(['item_id'], EditorApi::ITEM_FIELDS) as $k) {
        if (!isset($raw[$k]) || !is_scalar($raw[$k])) {
            continue;
        }
        $v = trim((string) $raw[$k]);
        if (in_array($k, ['item_id', 'new_window', 'enabled'], true)) {
            $draft[$k] = (string) (int) FilterInput::clean($v, 'int');
        } elseif ($k === 'description') {
            $draft[$k] = $v;
        } else {
            $draft[$k] = (string) FilterInput::clean($v, 'string');
        }
    }

    return $draft;
}

/**
 * 預覽 HTML：以前臺共用片段樣板渲染 groups，外框 ntb-tabs ntbe-preview（不含 ntb-js）與 is-active 面板由這裡包上。
 * ajax.php（EditorApi 的 renderer）與 editor.php（第一次載入）共用，確保兩處輸出一致。
 * 用獨立的 XoopsTpl，不污染頁面本身的樣板變數。
 */
function nkfish_tab_editor_render_preview(array $view, bool $editor = true): string
{
    require_once XOOPS_ROOT_PATH . '/class/template.php';
    $tpl = new \XoopsTpl();
    $tpl->assign('groups', $view['groups']);
    $tpl->assign('columns', (int) $view['columns']);
    $tpl->assign('editor', $editor ? 1 : 0);

    return '<div class="ntb-tabs ntbe-preview"><div class="ntb-tabpanel is-active">'
        . $tpl->fetch('db:nkfish_tab_op_zone_groups.tpl')
        . '</div></div>';
}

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
