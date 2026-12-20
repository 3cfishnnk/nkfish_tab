<?php

namespace XoopsModules\Nkfish_tab;

/**
 * 視覺編排頁背景端點的處理類別：把請求轉給既有的 Tab／Item 類別，自己不寫入。
 * 請求參數一律由呼叫端傳入（post、files），這裡不讀 $_POST、$_GET。
 *
 * ctx 可用鍵（皆選填）：
 *   base        模組根目錄網址前綴（例：XOOPS_URL . '/modules/nkfish_tab/'），預設空字串
 *   renderer    callable(array $view, bool $editor): string，預覽 HTML 的渲染函式（見 render）
 *   is_uploaded、mover、limit、uid  轉給 Item::save（測試時可傳替身）
 */
final class EditorApi
{
    /** 可寫入的項目欄位（item_save、preview 草稿共用） */
    const ITEM_FIELDS = ['type', 'title', 'description', 'url', 'new_window', 'enabled', 'display_style', 'color', 'recommender'];

    /** 各 op 的處理入口；回傳 Editor::response 形狀的陣列（未編碼、不含 token） */
    public static function handle(string $op, array $post, array $files, array $ctx = []): array
    {
        switch ($op) {
            case 'preview':
                return self::opPreview($post, $ctx);
            case 'item_get':
                return self::opItemGet($post, $ctx);
            case 'tab_add':
                return self::opTabAdd($post);
            case 'tab_order':
                return self::opTabOrder($post);
            case 'item_order':
                return self::opItemOrder($post, $ctx);
            case 'item_save':
                return self::opItemSave($post, $files, $ctx);
            case 'item_delete':
                return self::opItemDelete($post, $ctx);
            case 'links_parse':
                return self::opLinksParse($post);
            case 'link_add':
                return self::opLinkAdd($post, $ctx);
            case 'file_add':
                return self::opFileAdd($post, $files, $ctx);
            case 'thumb_retry':
                return self::opThumbRetry($post, $ctx);
        }

        return Editor::response(false, [], '不支援的操作', ['unknown_op']);
    }

    /**
     * 請求超過 post_max_size 時的回應（PHP 會清空 $_POST、$_FILES，連 op 與 token 都讀不到）。
     * 供 ajax.php 在守門之前呼叫；不超過回 null，超過回 file_size 失敗回應，不寫入任何資料。
     * 參數全由呼叫端傳入（method、post、files、CONTENT_LENGTH、post_max_size 位元組數）。
     */
    public static function oversizedResponse(string $method, array $post, array $files, int $contentLength, int $postMax): ?array
    {
        if (!Rules::isOversizedPost($method, $post, $files, $contentLength, $postMax)) {
            return null;
        }

        return Editor::response(false, [], '檔案超過上限 ' . Rules::formatSize($postMax), ['file_size']);
    }

    /**
     * 編排頁用的頁籤資料：含停用項目，網址已加模組根目錄前綴。
     * 回傳 tab_id、title、columns、layout、tab_color（專區頁籤色票，空字串表示沒選）、items（itemView 加 enabled）、groups（Front::layoutGroups）；頁籤不存在回 null。
     *
     * @param array $override item_id => 欄位陣列：套用在該項目的記憶體副本上（預覽草稿用，不寫入）
     */
    public static function tabView(int $tabId, string $base = '', array $override = []): ?array
    {
        $tab = Tab::find($tabId);
        if (!$tab) {
            return null;
        }
        $isHtml = ((string) ($tab['content_type'] ?? 'items')) === 'html';
        $items = [];
        foreach ($isHtml ? [] : Front::orderBySort(Item::all($tabId), 'item_id') as $row) {
            if (isset($override[$row['item_id']])) {
                $row = array_merge($row, $override[$row['item_id']]);
            }
            $v = Front::itemView($row);
            $v['enabled'] = empty($row['enabled']) ? 0 : 1;
            foreach (['thumb_url', 'download_url', 'href', 'url'] as $k) {
                $v[$k] = self::prefix((string) $v[$k], $base);
            }
            $items[] = $v;
        }
        $columns = Rules::validColumns($tab['columns'] ?? 3) ? (int) $tab['columns'] : 3;
        $layout = Front::layoutOf($tab['layout'] ?? 'mixed');
        $zone = Zone::find((int) $tab['zone_id']);
        $color = (string) ($zone['tab_color'] ?? '');

        return [
            'tab_id' => $tabId,
            'title' => (string) $tab['title'],
            'columns' => $columns,
            'layout' => $layout,
            'tab_color' => Rules::validTabColor($color) ? $color : '',
            'items' => $items,
            'groups' => Front::layoutGroups($items, $layout),
            'content_type' => $isHtml ? 'html' : 'items',
            'html_content' => $isHtml ? (string) ($tab['html_content'] ?? '') : '',
        ];
    }

    /**
     * 項目預覽的外框：ntb-tabs ntbe-preview（不含 ntb-js）與 is-active 面板；專區有頁籤顏色時加 ntb-tabcolor-<key>，
     * 分欄清單版面在最上方加一段提示（前臺不顯示）。純字串組裝，不碰資料庫。
     */
    public static function previewWrap(array $view, string $inner): string
    {
        $color = (string) ($view['tab_color'] ?? '');
        $class = 'ntb-tabs ntbe-preview' . ($color !== '' && Rules::validTabColor($color) ? ' ntb-tabcolor-' . $color : '');
        $note = '';
        if (($view['layout'] ?? 'mixed') === 'columns') {
            $text = defined('_AM_NKFISH_TAB_EDITOR_COLUMNS_NOTE') ? (string) constant('_AM_NKFISH_TAB_EDITOR_COLUMNS_NOTE') : '此頁籤使用「分欄清單」版面：只顯示標題，不套用各項目的樣式與顏色。';
            $note = '<p class="ntb-muted ntbe-layout-note">' . htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>';
        }

        return '<div class="' . $class . '"><div class="ntb-tabpanel is-active">' . $note . $inner . '</div></div>';
    }

    /** HTML 頁籤的編輯頁籤內容連結（相對於 admin/） */
    public static function tabEditUrl(int $tabId): string
    {
        return 'tab.php?op=tab_edit&tab_id=' . $tabId;
    }

    /**
     * HTML 頁籤的預覽：與前臺相同的 ntb-html 區塊（內容空時顯示提示）加「編輯頁籤內容」連結；不含項目群組。
     * 外框 data-content-type="html" 供 js/editor.js 判斷目前頁籤類型。純字串組裝，不碰資料庫。
     */
    public static function htmlPreview(array $view): string
    {
        $e = static function ($s): string {
            return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        };
        $c = static function (string $n, string $d): string {
            return defined($n) ? (string) constant($n) : $d;
        };
        $html = (string) ($view['html_content'] ?? '');
        $body = trim($html) !== ''
            ? '<div class="ntb-html">' . $html . '</div>'
            : '<p class="ntb-muted">' . $e($c('_AM_NKFISH_TAB_EDITOR_HTML_EMPTY', '此頁籤尚無內容')) . '</p>';

        return '<div class="ntb-tabs ntbe-preview" data-content-type="html"><div class="ntb-tabpanel is-active">'
            . '<p class="ntbe-html-edit"><a class="ntb-btn ntb-btn-secondary" id="ntbe-html-edit" href="' . $e(self::tabEditUrl((int) $view['tab_id'])) . '">'
            . $e($c('_AM_NKFISH_TAB_EDITOR_HTML_EDIT', '編輯頁籤內容')) . '</a></p>'
            . $body . '</div></div>';
    }

    /**
     * 預覽 HTML。ctx['renderer'] 有給就用它（由 ajax.php 傳入以 Smarty 渲染 nkfish_tab_op_zone_groups.tpl 的函式）；沒給時用 fallbackRender（CLI 測試專用）。
     */
    public static function render(array $view, bool $editor, array $ctx): string
    {
        if (($view['content_type'] ?? 'items') === 'html') {
            return self::htmlPreview($view);
        }
        if (isset($ctx['renderer']) && is_callable($ctx['renderer'])) {
            return (string) call_user_func($ctx['renderer'], $view, $editor);
        }

        return self::fallbackRender($view, $editor);
    }

    /**
     * CLI 測試專用：未注入 renderer 時的簡化輸出，正式環境由 ajax.php 注入樣板渲染。
     * 項目外框加 data-item-id，停用項目加 data-ntbe-off 屬性（3.1 樣板版改用 ntbe-off class）。
     */
    public static function fallbackRender(array $view, bool $editor): string
    {
        $e = static function ($s): string {
            return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        };
        $attr = static function (array $i) use ($editor, $e): string {
            if (!$editor) {
                return '';
            }

            return ' data-item-id="' . (int) $i['item_id'] . '"' . ($i['enabled'] ? '' : ' data-ntbe-off="1"');
        };
        $out = '';
        foreach ($view['groups'] as $g) {
            $style = (string) $g['style'];
            if ($style === 'text') {
                $out .= '<ul class="ntb-items">';
                foreach ($g['items'] as $i) {
                    $out .= '<li class="ntb-item ntb-item-' . $e($i['type']) . '"' . $attr($i) . '><a class="ntb-item-link" href="' . $e($i['href']) . '">' . $e($i['title']) . '</a></li>';
                }
                $out .= '</ul>';
            } elseif ($style === 'columns') {
                $out .= '<ul class="ntb-collist ntb-cols-' . (int) $view['columns'] . '">';
                foreach ($g['items'] as $i) {
                    $out .= '<li class="ntb-col-item ntb-item-' . $e($i['type']) . '"' . $attr($i) . '><a class="ntb-col-link" href="' . $e($i['href']) . '">' . $e($i['title']) . '</a></li>';
                }
                $out .= '</ul>';
            } elseif ($style === 'tile') {
                $out .= '<div class="ntb-tiles">';
                foreach ($g['items'] as $i) {
                    $out .= '<a class="ntb-tile ntb-item-' . $e($i['type']) . ' ntb-c-' . $e($i['color'] !== '' ? $i['color'] : 'gray') . '" href="' . $e($i['href']) . '"' . $attr($i) . '><span class="ntb-tile-title">' . $e($i['title']) . '</span></a>';
                }
                $out .= '</div>';
            } else {
                $out .= '<div class="ntb-grid ntb-grid-' . $e($style) . ' ntb-cols-' . (int) $view['columns'] . '">';
                foreach ($g['items'] as $i) {
                    if ($style === 'button') {
                        $out .= '<a class="ntb-bt ntb-item-' . $e($i['type']) . ' ntb-c-' . $e($i['color'] !== '' ? $i['color'] : 'blue') . '" href="' . $e($i['href']) . '"' . $attr($i) . '>' . $e($i['title']) . '</a>';
                    } else {
                        $out .= '<div class="ntb-card ntb-card-' . $e($style) . ' ntb-item-' . $e($i['type']) . ($i['color'] !== '' ? ' ntb-c-' . $e($i['color']) : '') . '"' . $attr($i) . '><div class="ntb-card-body"><div class="ntb-card-title"><a class="ntb-item-link ntb-card-link" href="' . $e($i['href']) . '">' . $e($i['title']) . '</a></div><div class="ntb-card-foot"><button type="button" class="ntb-like" aria-pressed="false" disabled><span class="ntb-like-count">' . (int) ($i['like_count'] ?? 0) . '</span></button></div></div></div>';
                    }
                }
                $out .= '</div>';
            }
        }

        return $out;
    }

    // ---------- 各 op ----------

    private static function opPreview(array $post, array $ctx): array
    {
        $tabId = self::int($post, 'tab_id');
        $base = (string) ($ctx['base'] ?? '');
        $override = [];
        $draft = isset($post['draft']) && is_array($post['draft']) ? $post['draft'] : [];
        $draftId = isset($draft['item_id']) ? (int) $draft['item_id'] : 0;
        if ($draftId > 0) {
            $row = Item::find($draftId);
            if (!$row || (int) $row['tab_id'] !== $tabId) {
                return Editor::response(false, [], '找不到項目', ['not_found']);
            }
            $in = self::mergeInput($row, $draft);
            $errors = Item::validate($in);
            if ($errors) {
                return Editor::response(false, [], '預覽內容不合法', $errors);
            }
            $override[$draftId] = $in;
        }
        $view = self::tabView($tabId, $base, $override);
        if ($view === null) {
            return Editor::response(false, [], '找不到頁籤', ['not_found']);
        }

        return Editor::response(true, ['html' => self::render($view, true, $ctx)]);
    }

    /** 唯讀：回傳單一項目的現值給編輯面板（原始欄位，不經 itemView 的網址過濾；縮圖網址加前綴） */
    private static function opItemGet(array $post, array $ctx): array
    {
        $row = Item::find(self::int($post, 'item_id'));
        if (!$row) {
            return Editor::response(false, [], '找不到項目', ['not_found']);
        }
        $v = Front::itemView($row);
        $item = [
            'item_id' => (int) $row['item_id'],
            'tab_id' => (int) $row['tab_id'],
            'type' => (string) $row['type'] === 'file' ? 'file' : 'link',
            'title' => (string) $row['title'],
            'description' => (string) $row['description'],
            'url' => (string) $row['url'],
            'new_window' => empty($row['new_window']) ? 0 : 1,
            'enabled' => empty($row['enabled']) ? 0 : 1,
            'display_style' => $v['display_style'],
            'color' => $v['color'],
            'recommender' => (string) $row['recommender'],
            'orig_name' => (string) $row['orig_name'],
            'size_label' => $v['size_label'],
            'thumb_url' => self::prefix((string) $v['thumb_url'], (string) ($ctx['base'] ?? '')),
            'has_thumb' => (string) $row['thumb_name'] !== '' ? 1 : 0,
            'thumb_source' => (string) $row['thumb_source'],
            'thumb_waiting' => (int) ($row['thumb_wait'] ?? 0) > 0,
        ];

        return Editor::response(true, ['item' => $item]);
    }

    private static function opTabAdd(array $post): array
    {
        $r = Tab::quickStore(self::int($post, 'zone_id'), self::str($post, 'title'));
        if (!$r['ok']) {
            return Editor::response(false, [], '新增頁籤失敗', $r['errors']);
        }
        $tab = Tab::find((int) $r['id']);

        return Editor::response(true, ['tab' => ['tab_id' => (int) $r['id'], 'title' => (string) ($tab['title'] ?? '')]]);
    }

    private static function opTabOrder(array $post): array
    {
        $zoneId = self::int($post, 'zone_id');
        if (!Zone::find($zoneId)) {
            return Editor::response(false, [], '找不到專區', ['not_found']);
        }
        $rows = Tab::all($zoneId);
        $plan = Editor::orderPlan(array_column($rows, 'tab_id'), self::ids($post));
        if ($plan === null) {
            return Editor::response(false, [], '排序已過期，請重新整理', ['order_mismatch']);
        }
        $enabled = [];
        foreach ($rows as $r) {
            if ($r['enabled']) {
                $enabled[] = $r['tab_id'];
            }
        }
        Tab::bulkSave($zoneId, $plan, $enabled);

        return Editor::response(true, ['ids' => array_keys($plan)]);
    }

    private static function opItemOrder(array $post, array $ctx): array
    {
        $tabId = self::int($post, 'tab_id');
        if (!Tab::find($tabId)) {
            return Editor::response(false, [], '找不到頁籤', ['not_found']);
        }
        $rows = Item::all($tabId);
        $plan = Editor::orderPlan(array_column($rows, 'item_id'), self::ids($post));
        if ($plan === null) {
            return Editor::response(false, [], '排序已過期，請重新整理', ['order_mismatch']);
        }
        $enabled = [];
        foreach ($rows as $r) {
            if ($r['enabled']) {
                $enabled[] = $r['item_id'];
            }
        }
        Item::bulkSave($tabId, $plan, $enabled);

        return self::withHtml($tabId, $ctx, ['ids' => array_keys($plan)]);
    }

    private static function opItemSave(array $post, array $files, array $ctx): array
    {
        $itemId = self::int($post, 'item_id');
        $tabId = self::int($post, 'tab_id');
        $cur = null;
        if ($itemId > 0) {
            $cur = Item::find($itemId);
            // 有送 tab_id 時必須是該項目所屬頁籤（不讓別的頁籤畫面改到不屬於它的項目）
            if (!$cur || ($tabId > 0 && (int) $cur['tab_id'] !== $tabId)) {
                return Editor::response(false, [], '找不到項目', ['not_found']);
            }
            $tabId = (int) $cur['tab_id'];
            $in = self::mergeInput($cur, $post);
            $in['sort'] = (int) $cur['sort'];
        } else {
            $defaults = ['type' => 'link', 'description' => '', 'url' => '', 'new_window' => 0, 'enabled' => 1, 'display_style' => 'text', 'color' => '', 'recommender' => ''];
            $in = self::mergeInput($defaults + ['title' => ''], $post);
            $in['sort'] = self::nextSort($tabId);
        }
        $file = isset($files['file']) && is_array($files['file']) ? $files['file'] : null;
        $thumb = isset($files['thumb_file']) && is_array($files['thumb_file']) && Item::hasUpload($files['thumb_file']) ? $files['thumb_file'] : null;
        $r = Item::save(
            $tabId,
            $itemId,
            $in,
            $file,
            $thumb,
            self::int($post, 'thumb_recapture') === 1,
            self::int($post, 'thumb_remove') === 1,
            $ctx['is_uploaded'] ?? null,
            $ctx['mover'] ?? null,
            $ctx['limit'] ?? null,
            (int) ($ctx['uid'] ?? 0)
        );
        if (!$r['ok']) {
            return Editor::response(false, [], '儲存失敗，請檢查欄位', $r['errors']);
        }

        return self::withHtml($tabId, $ctx, ['item_id' => (int) $r['id'], 'thumb' => (string) $r['thumb']]);
    }

    private static function opItemDelete(array $post, array $ctx): array
    {
        $itemId = self::int($post, 'item_id');
        $cur = $itemId > 0 ? Item::find($itemId) : null;
        if (!$cur) {
            return Editor::response(false, [], '找不到項目', ['not_found']);
        }
        if (!Item::destroy($itemId)) {
            return Editor::response(false, [], '刪除失敗', ['db_error']);
        }

        return self::withHtml((int) $cur['tab_id'], $ctx, ['item_id' => $itemId]);
    }

    private static function opLinksParse(array $post): array
    {
        $tabId = self::int($post, 'tab_id');
        $tab = Tab::find($tabId);
        if (!$tab) {
            return Editor::response(false, [], '找不到頁籤', ['not_found']);
        }
        if (((string) ($tab['content_type'] ?? 'items')) === 'html') {
            return Editor::response(false, [], '此頁籤為 HTML 頁面，不能加入項目', ['tab_is_html']);
        }
        $existing = [];
        foreach (Item::all($tabId) as $r) {
            if ((string) $r['type'] === 'link') {
                $existing[] = (string) $r['url'];
            }
        }
        $res = Editor::parseLinks(self::str($post, 'text'), $existing);
        if ($res['error'] !== '') {
            return Editor::response(false, [], '貼上的行數太多，請分批貼上', [$res['error']]);
        }

        return Editor::response(true, ['rows' => $res['rows']]);
    }

    /**
     * 網址建立連結。選填 title、display_style、color（未帶時行為同舊版：樣式 text、標題取網頁標題、沒有就用主機名稱）。
     * 有名稱且樣式為 text、button、card（不顯示縮圖）時完全不連網站，thumb='skipped'；
     * 其餘情況只呼叫一次 Thumb::capture（不等待截圖，產生中時 thumb='waiting' 並標記等待），縮圖失敗不影響建立。名稱有填時標題以所填為準。
     * 顏色只在 button、tile 保留，其他樣式伺服器端一律存空字串。不合法樣式或顏色先驗證，不連網站。
     */
    private static function opLinkAdd(array $post, array $ctx): array
    {
        $tabId = self::int($post, 'tab_id');
        $tab = Tab::find($tabId);
        if (!$tab) {
            return Editor::response(false, [], '找不到頁籤', ['not_found']);
        }
        if (((string) ($tab['content_type'] ?? 'items')) === 'html') {
            return Editor::response(false, [], '此頁籤為 HTML 頁面，不能加入項目', ['tab_is_html']);
        }
        $url = trim(self::str($post, 'url'));
        if (!Rules::validUrl($url)) {
            return Editor::response(false, [], '網址不合法', ['url_invalid']);
        }
        $style = trim(self::str($post, 'display_style'));
        if ($style === '') {
            $style = 'text';
        }
        if (!Rules::validStyle($style)) {
            return Editor::response(false, [], '新增連結失敗', ['style_invalid']);
        }
        $color = in_array($style, ['button', 'tile'], true) ? trim(self::str($post, 'color')) : '';
        if (!Rules::validColor($color)) {
            return Editor::response(false, [], '新增連結失敗', ['color_invalid']);
        }
        $given = trim(self::str($post, 'title'));
        $cap = ['ok' => false];
        if ($given === '' || in_array($style, Item::THUMB_STYLES, true)) {
            $cap = Thumb::capture($url, false); // 批次不等待截圖：產生中就標記等待，之後由補抓處理
        }
        $title = $given;
        if ($title === '') {
            $title = trim((string) ($cap['title'] ?? ''));
        }
        if ($title === '') {
            $host = parse_url($url, PHP_URL_HOST);
            $title = trim(is_string($host) ? $host : '', '[]');
        }
        $in = [
            'type' => 'link',
            'title' => $title,
            'description' => '',
            'url' => $url,
            'new_window' => 0,
            'enabled' => 1,
            'display_style' => $style,
            'color' => $color,
            'recommender' => '',
            'sort' => self::nextSort($tabId),
        ];
        $r = Item::store($tabId, $in, null, null, null, null, (int) ($ctx['uid'] ?? 0));
        if (!$r['ok']) {
            if (!empty($cap['ok'])) {
                Item::deleteThumb((string) $cap['name']);
            }

            return Editor::response(false, [], '新增連結失敗', $r['errors']);
        }
        $thumb = $given !== '' && !in_array($style, Item::THUMB_STYLES, true) ? 'skipped' : 'capture_failed';
        $waiting = !empty($cap['waiting']);
        if (!empty($cap['ok'])) {
            if (Item::attachCapturedThumb((int) $r['id'], (string) $cap['name'])) {
                $thumb = 'ok';
            } else {
                Item::deleteThumb((string) $cap['name']);
            }
        }
        if ($waiting) {
            Item::markThumbWaiting((int) $r['id'], (int) ($cap['tries'] ?? 0));
            $thumb = 'waiting';
        }

        return Editor::response(true, ['item_id' => (int) $r['id'], 'thumb' => $thumb]);
    }

    private static function opFileAdd(array $post, array $files, array $ctx): array
    {
        $tabId = self::int($post, 'tab_id');
        $tab = Tab::find($tabId);
        if (!$tab) {
            return Editor::response(false, [], '找不到頁籤', ['not_found']);
        }
        if (((string) ($tab['content_type'] ?? 'items')) === 'html') {
            return Editor::response(false, [], '此頁籤為 HTML 頁面，不能加入項目', ['tab_is_html']);
        }
        $file = isset($files['file']) && is_array($files['file']) ? $files['file'] : null;
        $orig = $file !== null && isset($file['name']) && is_string($file['name']) ? basename(str_replace('\\', '/', $file['name'])) : '';
        $in = [
            'type' => 'file',
            'title' => Editor::titleFromFile($orig),
            'description' => '',
            'url' => '',
            'new_window' => 0,
            'enabled' => 1,
            'display_style' => 'text',
            'color' => '',
            'recommender' => '',
            'sort' => self::nextSort($tabId),
        ];
        $r = Item::save(
            $tabId,
            0,
            $in,
            $file,
            null,
            false,
            false,
            $ctx['is_uploaded'] ?? null,
            $ctx['mover'] ?? null,
            $ctx['limit'] ?? null,
            (int) ($ctx['uid'] ?? 0)
        );
        if (!$r['ok']) {
            return Editor::response(false, [], '上傳失敗，請檢查檔案', $r['errors']);
        }

        return Editor::response(true, ['item_id' => (int) $r['id'], 'thumb' => (string) $r['thumb']]);
    }

    const THUMB_RETRY_BUDGET = 20.0; // thumb_retry 一次請求的總預算（秒）

    /** @var float|null 測試用：覆寫總預算（null＝用常數） */
    public static $thumbRetryBudget = null;

    /**
     * 補抓等待中的截圖（視覺編排頁定時呼叫）。參數 tab_id、item_ids[]（最多 10 個，超過整筆拒絕 too_many_ids）。
     * 只處理屬於該頁籤的項目；不在該頁籤、不存在或沒在等待的 id 直接忽略（不出現在 results）。
     * 總預算 THUMB_RETRY_BUDGET 秒；預算用完後未處理到的等待中項目回 waiting（不發請求）。
     * 回 results：item_id => captured|waiting|gave_up，並附更新後預覽 HTML。權限與 token 由端點守門統一檢查。
     */
    private static function opThumbRetry(array $post, array $ctx): array
    {
        $tabId = self::int($post, 'tab_id');
        if (!Tab::find($tabId)) {
            return Editor::response(false, [], '找不到頁籤', ['not_found']);
        }
        $ids = [];
        $raw = isset($post['item_ids']) && is_array($post['item_ids']) ? $post['item_ids'] : [];
        foreach ($raw as $v) {
            $id = is_scalar($v) ? (int) $v : 0;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        if (count($ids) > 10) {
            return Editor::response(false, [], '一次最多補抓 10 個項目', ['too_many_ids']);
        }
        $results = [];
        $budget = self::$thumbRetryBudget ?? self::THUMB_RETRY_BUDGET;
        $start = microtime(true);
        foreach ($ids as $id) {
            $row = Item::find($id);
            if (!$row || (int) $row['tab_id'] !== $tabId) {
                continue;
            }
            $remain = $budget - (microtime(true) - $start);
            if ($remain < Item::RETRY_MIN_REMAIN) {
                // 總時限用完：不再發請求，但仍回 waiting 讓前端繼續追蹤
                if ((int) ($row['thumb_wait'] ?? 0) > 0) {
                    $results[$id] = 'waiting';
                }
                continue;
            }
            $st = Item::retryOne($id, $remain);
            if ($st !== '') {
                $results[$id] = $st;
            }
        }

        return self::withHtml($tabId, $ctx, ['results' => $results]);
    }

    // ---------- 小工具 ----------

    private static function withHtml(int $tabId, array $ctx, array $data): array
    {
        $view = self::tabView($tabId, (string) ($ctx['base'] ?? ''));
        $data['html'] = $view === null ? '' : self::render($view, true, $ctx);

        return Editor::response(true, $data);
    }

    /** 以既有項目列為底，套上請求中有給的欄位，回傳 Item::validate／save 用的輸入陣列 */
    private static function mergeInput(array $row, array $req): array
    {
        $in = [];
        foreach (self::ITEM_FIELDS as $k) {
            $in[$k] = array_key_exists($k, $req) && !is_array($req[$k]) ? $req[$k] : ($row[$k] ?? '');
        }
        $in['sort'] = (int) ($row['sort'] ?? 0);

        return $in;
    }

    /** 頁籤內目前最大 sort＋10（受 clampSort 約束） */
    private static function nextSort(int $tabId): int
    {
        $max = 0;
        foreach (Item::all($tabId) as $r) {
            $max = max($max, (int) $r['sort']);
        }

        return Rules::clampSort($max + 10);
    }

    /** 相對網址加前綴；空字串與 http／https 絕對網址原樣返回 */
    private static function prefix(string $url, string $base): string
    {
        if ($url === '' || $base === '' || preg_match('#\Ahttps?://#i', $url) === 1) {
            return $url;
        }

        return $base . ltrim($url, '/');
    }

    private static function int(array $post, string $key): int
    {
        $v = $post[$key] ?? 0;

        return is_scalar($v) ? (int) $v : 0;
    }

    private static function str(array $post, string $key): string
    {
        $v = $post[$key] ?? '';

        return is_scalar($v) ? (string) $v : '';
    }

    /** 取 ids[]；不是陣列回空陣列（orderPlan 會因數量不符而拒絕，除非目前也是空的） */
    private static function ids(array $post): array
    {
        return isset($post['ids']) && is_array($post['ids']) ? array_values($post['ids']) : [];
    }
}
