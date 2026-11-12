<?php
// 後台共用函式（main.php、tab.php、item.php 共用）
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
