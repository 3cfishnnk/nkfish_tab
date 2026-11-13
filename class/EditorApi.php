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
        }

        return Editor::response(false, [], '不支援的操作', ['unknown_op']);
    }

    /**
     * 編排頁用的頁籤資料：含停用項目，網址已加模組根目錄前綴。
     * 回傳 tab_id、title、columns、items（itemView 加 enabled）、groups（groupByStyle）；頁籤不存在回 null。
     *
     * @param array $override item_id => 欄位陣列：套用在該項目的記憶體副本上（預覽草稿用，不寫入）
     */
    public static function tabView(int $tabId, string $base = '', array $override = []): ?array
    {
        $tab = Tab::find($tabId);
        if (!$tab) {
            return null;
        }
        $items = [];
        foreach (Front::orderBySort(Item::all($tabId), 'item_id') as $row) {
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

        return [
            'tab_id' => $tabId,
            'title' => (string) $tab['title'],
            'columns' => $columns,
            'items' => $items,
            'groups' => Front::groupByStyle($items),
        ];
    }

    /**
     * 預覽 HTML。ctx['renderer'] 有給就用它（3.1 拆出 nkfish_tab_op_zone_groups.tpl 後，
     * 由 ajax.php 傳入以 Smarty 渲染該樣板的函式）；沒給時用本類別內建的暫代渲染（fallbackRender）。
     */
    public static function render(array $view, bool $editor, array $ctx): string
    {
        if (isset($ctx['renderer']) && is_callable($ctx['renderer'])) {
            return (string) call_user_func($ctx['renderer'], $view, $editor);
        }

        return self::fallbackRender($view, $editor);
    }

    /**
     * 暫代渲染：輸出與前臺相同 class 名稱的精簡 markup（3.1 之後由樣板取代，這裡只為讓 2.1 可測）。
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
                        $out .= '<div class="ntb-card ntb-card-' . $e($style) . ' ntb-item-' . $e($i['type']) . ($i['color'] !== '' ? ' ntb-c-' . $e($i['color']) : '') . '"' . $attr($i) . '><div class="ntb-card-body"><div class="ntb-card-title"><a class="ntb-item-link ntb-card-link" href="' . $e($i['href']) . '">' . $e($i['title']) . '</a></div></div></div>';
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
            if (!$cur) {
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
