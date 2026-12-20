CREATE TABLE `nkfish_tab_zone` (
  `zone_id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT '專區編號',
  `title` varchar(100) NOT NULL DEFAULT '' COMMENT '專區名稱',
  `description` text COMMENT '專區說明',
  `pass_hash` varchar(255) NOT NULL DEFAULT '' COMMENT '通關密碼雜湊，空字串表示不需密碼',
  `sort` smallint(6) NOT NULL DEFAULT 0 COMMENT '排序',
  `enabled` tinyint(1) NOT NULL DEFAULT 1 COMMENT '是否啟用',
  `create_time` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '建立時間',
  `update_time` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '更新時間',
  `standalone` tinyint(1) NOT NULL DEFAULT 0 COMMENT '以獨立頁面顯示',
  `tab_style` varchar(16) NOT NULL DEFAULT 'folder' COMMENT '頁籤列樣式：folder／underline／topline／topline_fade',
  `tab_color` varchar(16) NOT NULL DEFAULT '' COMMENT '頁籤色票 key，空字串表示預設藍',
  `hidden` tinyint(1) NOT NULL DEFAULT 0 COMMENT '首頁列表與搜尋隱藏（網址仍可進入）',
  PRIMARY KEY (`zone_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `nkfish_tab_tab` (
  `tab_id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT '頁籤編號',
  `zone_id` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '所屬專區',
  `title` varchar(100) NOT NULL DEFAULT '' COMMENT '頁籤名稱',
  `pass_hash` varchar(255) NOT NULL DEFAULT '' COMMENT '頁籤通關密碼雜湊，空字串表示不需密碼',
  `sort` smallint(6) NOT NULL DEFAULT 0 COMMENT '排序',
  `enabled` tinyint(1) NOT NULL DEFAULT 1 COMMENT '是否啟用',
  `columns` tinyint(3) unsigned NOT NULL DEFAULT 3 COMMENT '每列欄數 1-6',
  `content_type` varchar(10) NOT NULL DEFAULT 'items' COMMENT '頁籤內容類型 items/html',
  `html_content` mediumtext NOT NULL COMMENT 'HTML 頁面內容（已過濾）',
  `layout` varchar(10) NOT NULL DEFAULT 'mixed' COMMENT '項目版面 mixed（依各項目樣式）/columns（分欄清單）',
  PRIMARY KEY (`tab_id`),
  KEY `zone_id` (`zone_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `nkfish_tab_item` (
  `item_id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT '項目編號',
  `tab_id` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '所屬頁籤',
  `type` varchar(10) NOT NULL DEFAULT 'link' COMMENT '類型：link 或 file',
  `title` varchar(200) NOT NULL DEFAULT '' COMMENT '項目名稱',
  `description` text COMMENT '項目說明',
  `url` varchar(1000) NOT NULL DEFAULT '' COMMENT '連結網址',
  `file_name` varchar(64) NOT NULL DEFAULT '' COMMENT '儲存檔名',
  `orig_name` varchar(255) NOT NULL DEFAULT '' COMMENT '原始檔名',
  `file_size` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '檔案大小（位元組）',
  `sort` smallint(6) NOT NULL DEFAULT 0 COMMENT '排序',
  `enabled` tinyint(1) NOT NULL DEFAULT 1 COMMENT '是否啟用',
  `new_window` tinyint(1) NOT NULL DEFAULT 0 COMMENT '是否另開視窗',
  `uid` mediumint(8) unsigned NOT NULL DEFAULT 0 COMMENT '建立者',
  `create_time` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '建立時間',
  `update_time` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '更新時間',
  `display_style` varchar(10) NOT NULL DEFAULT 'text' COMMENT '前臺顯示樣式：text／button／card／image_card／tile',
  `color` varchar(10) NOT NULL DEFAULT '' COMMENT '色票 key，空字串表示用樣式預設色',
  `recommender` varchar(50) NOT NULL DEFAULT '' COMMENT '推薦人',
  `thumb_name` varchar(64) NOT NULL DEFAULT '' COMMENT '縮圖儲存檔名',
  `thumb_source` varchar(10) NOT NULL DEFAULT '' COMMENT '縮圖來源：auto／manual／空字串',
  `thumb_wait` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '截圖等待開始時間（Unix 秒），0 表示沒在等',
  `thumb_tries` tinyint(3) unsigned NOT NULL DEFAULT 0 COMMENT '截圖已請求次數',
  `like_count` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '讚數',
  PRIMARY KEY (`item_id`),
  KEY `tab_id` (`tab_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `nkfish_tab_like` (
  `item_id` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '項目編號',
  `voter` varchar(40) NOT NULL DEFAULT '' COMMENT '按讚者身分（登入者帳號或訪客 cookie）',
  `create_time` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '按讚時間',
  PRIMARY KEY (`item_id`, `voter`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `nkfish_tab_stat` (
  `stat_date` date NOT NULL COMMENT '統計日期',
  `kind` varchar(5) NOT NULL DEFAULT '' COMMENT '對象種類：zone／tab／item',
  `target_id` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '對象編號',
  `hits` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '當日點擊合計',
  PRIMARY KEY (`stat_date`, `kind`, `target_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
