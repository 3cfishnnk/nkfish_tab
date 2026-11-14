<?php
xoops_loadLanguage('modinfo_common', 'tadtools');

define('_MI_NKFISH_TAB_NAME', 'Categorized Links');
define('_MI_NKFISH_TAB_DESC', 'Categorized management of the school website external links and files (zones, tabs, passcodes)');
define('_MI_NKFISH_TAB_ADMENU1', 'Zone overview');
define('_MI_NKFISH_TAB_ADMENU1_DESC', 'Zone overview and zone workspace');
define('_MI_NKFISH_TAB_LOCK_ENABLED', 'Lock out after wrong passcodes');
define('_MI_NKFISH_TAB_LOCK_ENABLED_DESC', 'Shared by the whole module (all zones). When set to No there is no lockout, but every wrong passcode is still delayed by a fixed 1 second.');
define('_MI_NKFISH_TAB_LOCK_ATTEMPTS', 'Wrong attempts before lockout (1-99)');
define('_MI_NKFISH_TAB_LOCK_ATTEMPTS_DESC', 'Shared by the whole module. Values outside 1-99 are treated as the nearest bound. Every wrong passcode is delayed by a fixed 1 second.');
define('_MI_NKFISH_TAB_LOCK_MINUTES', 'Lockout duration in minutes (1-1440)');
define('_MI_NKFISH_TAB_LOCK_MINUTES_DESC', 'Shared by the whole module. Values outside 1-1440 are treated as the nearest bound.');
define('_MI_NKFISH_TAB_ADMENU2', 'Visual editor');
define('_MI_NKFISH_TAB_ADMENU2_DESC', 'Switch tabs, preview and arrange items on one page');
define('_MI_NKFISH_TAB_ADMENU3', 'Usage statistics');
define('_MI_NKFISH_TAB_ADMENU3_DESC', 'Hits and likes of zones, tabs and items');
define('_MI_NKFISH_TAB_HTML_EDITOR', 'Editor for HTML tabs');
define('_MI_NKFISH_TAB_HTML_EDITOR_DESC', 'WYSIWYG editor used in the admin when editing a tab of type HTML page (the list comes from the editors installed on this site).');
define('_MI_NKFISH_TAB_SHOT_ENABLED', 'Use the external screenshot service');
define('_MI_NKFISH_TAB_SHOT_ENABLED_DESC', 'Link URLs are sent to the WordPress screenshot service (s.wordpress.com) to produce page screenshots. Choose No to stop all requests; existing thumbnails stay unchanged. Private addresses (such as school intranet sites) are never sent.');
