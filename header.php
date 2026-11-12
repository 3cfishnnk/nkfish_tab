<?php
//載入XOOPS主設定檔（必要）。dirname(__DIR__, 2) = 往上兩層（XOOPS 根目錄），不依賴目前工作目錄
require_once dirname(__DIR__, 2) . '/mainfile.php';
require_once __DIR__ . '/preloads/autoloader.php';
//載入自訂的共同函數檔
require_once __DIR__ . '/function.php';
//載入工具選單設定檔（亦可將 interface_menu.php 的內容複製到此檔下方，並刪除 interface_menu.php）
require_once __DIR__ . '/interface_menu.php';
//明確載入本模組的 modinfo 語系（前台不會自動載入，漏掉會使常數未定義而整頁掛掉）
xoops_loadLanguage('modinfo', basename(__DIR__));
