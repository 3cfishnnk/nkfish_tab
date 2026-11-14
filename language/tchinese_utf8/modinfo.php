<?php
xoops_loadLanguage('modinfo_common', 'tadtools');

define('_MI_NKFISH_TAB_NAME', 'nkfish_頁籤');
define('_MI_NKFISH_TAB_DESC', '學校網站對外連結與檔案的分類管理（專區、頁籤、通關密碼）');
define('_MI_NKFISH_TAB_ADMENU1', '專區總覽');
define('_MI_NKFISH_TAB_ADMENU1_DESC', '專區總覽與專區工作台');
define('_MI_NKFISH_TAB_LOCK_ENABLED', '密碼輸錯時是否鎖定');
define('_MI_NKFISH_TAB_LOCK_ENABLED_DESC', '全模組共用，所有專區都套用同一組設定。選「否」則不鎖定，但每次輸錯仍固定延遲 1 秒才回應。');
define('_MI_NKFISH_TAB_LOCK_ATTEMPTS', '連續輸錯幾次就鎖定（1–99）');
define('_MI_NKFISH_TAB_LOCK_ATTEMPTS_DESC', '全模組共用。超出 1–99 的值會以最接近的邊界計算。每次輸錯固定延遲 1 秒。');
define('_MI_NKFISH_TAB_LOCK_MINUTES', '鎖定幾分鐘（1–1440）');
define('_MI_NKFISH_TAB_LOCK_MINUTES_DESC', '全模組共用。超出 1–1440 的值會以最接近的邊界計算。');
define('_MI_NKFISH_TAB_ADMENU2', '視覺編排');
define('_MI_NKFISH_TAB_ADMENU2_DESC', '在同一頁切換頁籤、預覽並編排項目');
define('_MI_NKFISH_TAB_ADMENU3', '點擊統計');
define('_MI_NKFISH_TAB_ADMENU3_DESC', '各專區、頁籤、項目的點擊次數與讚數');
define('_MI_NKFISH_TAB_HTML_EDITOR', 'HTML 頁籤使用的編輯器');
define('_MI_NKFISH_TAB_HTML_EDITOR_DESC', '後台編輯「HTML 頁面」類型的頁籤時使用的所見即所得編輯器（清單來自網站已安裝的編輯器）。');
define('_MI_NKFISH_TAB_SHOT_ENABLED', '使用外部截圖服務');
define('_MI_NKFISH_TAB_SHOT_ENABLED_DESC', '連結網址會送到 WordPress 截圖服務（s.wordpress.com）產生網頁截圖。選「否」後不再送出任何請求，已有的縮圖不變；校內私人位址本來就不會送出。');
