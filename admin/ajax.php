<?php
/**
 * 視覺編排頁的背景請求端點：只回 JSON（HTTP 200，以 ok 區分成敗），不轉址、不輸出後台外框。
 * 只收 POST 的 form 編碼或 multipart FormData；token 只從 POST 本文的 XOOPS_TOKEN_REQUEST 讀取。
 * 流程：mainfile → 大小檢查與登入／管理員判斷（失敗回 JSON）→ include/cp_header.php →
 *       JSON 守門（驗證並作廢 token）→ EditorApi::handle → 附新 token 輸出。
 * 不載入模組的後台頁首檔、不呼叫核心的後台外框輸出函式（兩者會輸出後台 HTML）。
 */
use XoopsModules\Nkfish_tab\EditorApi;
use XoopsModules\Nkfish_tab\Rules;

$xoopsOption['pagetype'] = 'admin';
require_once dirname(dirname(dirname(__DIR__))) . '/mainfile.php';
require_once __DIR__ . '/functions.php';

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? ''));

// 登入與本模組管理員：在載入 cp_header 之前自行判斷（cp_header 失敗時會以 HTML 轉址回應）
$nktModule = xoops_getHandler('module')->getByDirname('nkfish_tab');
$nktIsAdmin = is_object($xoopsUser) && is_object($nktModule) && $xoopsUser->isAdmin($nktModule->getVar('mid'));

$pre = nkfish_tab_ajax_precheck(
    $method,
    $nktIsAdmin,
    $_POST,
    $_FILES,
    (int) ($_SERVER['CONTENT_LENGTH'] ?? 0),
    Rules::iniBytes((string) ini_get('post_max_size'))
);
if ($pre !== null) {
    nkfish_tab_send_json($pre);
}

require_once dirname(dirname(dirname(__DIR__))) . '/include/cp_header.php';
xoops_loadLanguage('main', 'nkfish_tab');

$ctx = [
    'base' => XOOPS_URL . '/modules/nkfish_tab/',
    'uid' => (int) $xoopsUser->getVar('uid'),
    // 預覽：以前臺共用片段樣板渲染，外框由這裡包上
    'renderer' => static function (array $view, bool $editor): string {
        require_once XOOPS_ROOT_PATH . '/class/template.php';
        $tpl = new \XoopsTpl();
        $tpl->assign('groups', $view['groups']);
        $tpl->assign('columns', (int) $view['columns']);
        $tpl->assign('editor', $editor ? 1 : 0);

        return '<div class="ntb-tabs ntbe-preview"><div class="ntb-tabpanel is-active">'
            . $tpl->fetch('db:nkfish_tab_op_zone_groups.tpl')
            . '</div></div>';
    },
];

nkfish_tab_send_json(nkfish_tab_ajax_admin($method, nkfish_tab_ajax_input(), $_FILES, $ctx));
