<?php
//判斷目前使用者是否為本模組的管理員（每次請求都重新計算，不存在 $_SESSION，避免權限被快取）
//注意：Tad 後台佈景（tad_simple）與 TadTools 工具列會在「其他模組或後台頁面」直接載入本檔，
//此時 $xoopsModule 不是本模組甚至是 null，所以一律用資料夾名稱查本模組，不可使用 $xoopsModule
$is_module_admin = false;
if ($GLOBALS['xoopsUser'] instanceof \XoopsUser) {
    $this_module = xoops_getHandler('module')->getByDirname(basename(__DIR__));
    $is_module_admin = ($this_module instanceof \XoopsModule) && $GLOBALS['xoopsUser']->isAdmin($this_module->getVar('mid'));
}

//回模組首頁
$interface_menu = [];
$interface_icon = [];
$interface_menu[_TAD_TO_MOD] = 'index.php';
$interface_icon[_TAD_TO_MOD] = 'fa-chevron-right';

//模組後台
if ($is_module_admin) {
    $interface_menu[_TAD_TO_ADMIN] = 'admin/main.php';
    $interface_icon[_TAD_TO_ADMIN] = 'fa-chevron-right';
}
