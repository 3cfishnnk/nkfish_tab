<?php

namespace XoopsModules\Nkfish_tab;

/**
 * 項目管理（後台）。validate、acceptUpload 不碰資料庫（acceptUpload 只碰檔案系統，且移動檔案的函式由呼叫端傳入），可在 CLI 測試。
 * 輸入陣列鍵：type（link／file）、title、description、url、sort、enabled、new_window。
 * 檔案一律存 Storage::dir()，存放名由 Rules::newStoredName() 產生，刪除前一律檢查 Rules::isStoredName()。
 */
final class Item
{
    const TITLE_MAX = 200;
    const TYPES = ['link', 'file'];
    const RECOMMENDER_MAX = 50;

    /**
     * 驗證文字欄位，回傳錯誤碼陣列（空陣列表示通過）：
     * type_invalid、title_required、title_too_long、url_invalid（只在 type=link 檢查）、
     * style_invalid（display_style 空字串視為 text）、color_invalid（空字串合法）、recommender_too_long（>50 字）。
     * 是否有上傳檔案不在這裡檢查（見 store／update）。
     */
    public static function validate(array $in): array
    {
        $errors = [];
        $type = (string) ($in['type'] ?? '');
        if (!in_array($type, self::TYPES, true)) {
            $errors[] = 'type_invalid';
        }
        $len = mb_strlen(trim((string) ($in['title'] ?? '')), 'UTF-8');
        if ($len < 1) {
            $errors[] = 'title_required';
        } elseif ($len > self::TITLE_MAX) {
            $errors[] = 'title_too_long';
        }
        if ($type === 'link' && !Rules::validUrl((string) ($in['url'] ?? ''))) {
            $errors[] = 'url_invalid';
        }
        $style = (string) ($in['display_style'] ?? '');
        if ($style !== '' && !Rules::validStyle($style)) {
            $errors[] = 'style_invalid';
        }
        if (!Rules::validColor((string) ($in['color'] ?? ''))) {
            $errors[] = 'color_invalid';
        }
        if (mb_strlen(trim((string) ($in['recommender'] ?? '')), 'UTF-8') > self::RECOMMENDER_MAX) {
            $errors[] = 'recommender_too_long';
        }

        return $errors;
    }

    const THUMB_MAX = 2097152; // 手動上傳縮圖上限 2 MB
    const THUMB_EXT = ['jpg', 'png', 'gif', 'webp', 'ico'];
    const RETRY_MIN_REMAIN = 0.5; // 補抓預算剩不到這些秒就不開始下一筆
    const SHOT_MAX_TRIES = 6;   // 截圖請求次數上限
    const SHOT_MAX_AGE = 86400; // 等待超過幾秒就放棄
    const RETRY_SPACING = 10;   // 已請求 n 次，須等到 thumb_wait + n * 這些秒才可再請求

    /** display_style 空字串視為 text */
    private static function styleOf(array $in): string
    {
        $s = (string) ($in['display_style'] ?? '');

        return $s === '' ? 'text' : $s;
    }

    /** 需要縮圖的樣式 */
    const THUMB_STYLES = ['image_card', 'tile'];

    private static function isThumbStyle(string $style): bool
    {
        return in_array($style, self::THUMB_STYLES, true);
    }

    /**
     * 決定這次存檔後縮圖該怎麼處理（純函式）：
     * 'capture'（擷取）、'keep'（有縮圖且不動）、'clear'（刪除縮圖）、'none'（沒有縮圖也不處理）。
     * $cur：存檔前的項目列（新增時 null）；$in：本次輸入（type、url）。
     * 優先序：同次手動上傳 → none；連結且重新擷取 → capture；移除縮圖 → clear；非連結 → 刪 auto 縮圖（manual 保留）；
     * 新增連結 → capture；網址沒變 → 有縮圖 keep，沒縮圖且樣式由非縮圖樣式切入 image_card／tile → capture，其餘 none；網址變更：目前是 manual → keep，否則 capture。
     */
    public static function thumbPlan(?array $cur, array $in, bool $manualUploaded, bool $recapture, bool $remove): string
    {
        $isLink = (string) ($in['type'] ?? '') === 'link';
        $hasThumb = $cur !== null && (string) ($cur['thumb_name'] ?? '') !== '';
        $source = $cur !== null ? (string) ($cur['thumb_source'] ?? '') : '';
        if ($manualUploaded) {
            return 'none';
        }
        if ($isLink && $recapture) {
            return 'capture';
        }
        if ($remove) {
            return $hasThumb ? 'clear' : 'none';
        }
        if (!$isLink) {
            return ($hasThumb && $source === 'auto') ? 'clear' : ($hasThumb ? 'keep' : 'none');
        }
        if ($cur === null) {
            return 'capture';
        }
        $changed = (string) ($cur['type'] ?? '') !== 'link' || trim((string) ($cur['url'] ?? '')) !== trim((string) ($in['url'] ?? ''));
        if (!$changed) {
            if ($hasThumb) {
                return 'keep';
            }

            // 沒縮圖的連結從非縮圖樣式切入 image_card／tile：補擷取一次
            return self::isThumbStyle(self::styleOf($in)) && !self::isThumbStyle(self::styleOf($cur)) ? 'capture' : 'none';
        }
        if ($hasThumb && $source === 'manual') {
            return 'keep';
        }

        return 'capture';
    }

    /**
     * 檢查手動上傳的縮圖（不寫檔）。回傳 ['ok','none','error','bytes','ext']；
     * error：thumb_type（內容不是 JPEG/PNG/GIF/WebP，ICO 也算不合法）、thumb_size（>2 MB）、thumb_upload。none=true 表示沒選檔。
     */
    public static function prepareThumb(?array $file, ?callable $isUploaded = null): array
    {
        $r = static fn(bool $ok, bool $none, string $e, string $b = '', string $x = ''): array => ['ok' => $ok, 'none' => $none, 'error' => $e, 'bytes' => $b, 'ext' => $x];
        if (!self::hasUpload($file)) {
            return $r(true, true, '');
        }
        $err = (int) $file['error'];
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
            return $r(false, false, 'thumb_size');
        }
        if ($err !== UPLOAD_ERR_OK) {
            return $r(false, false, 'thumb_upload');
        }
        if ((int) ($file['size'] ?? 0) > self::THUMB_MAX) {
            return $r(false, false, 'thumb_size');
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        $check = $isUploaded ?? 'is_uploaded_file';
        if ($tmp === '' || !$check($tmp)) {
            return $r(false, false, 'thumb_upload');
        }
        $bytes = @file_get_contents($tmp, false, null, 0, self::THUMB_MAX + 1);
        if (!is_string($bytes)) {
            return $r(false, false, 'thumb_upload');
        }
        if (strlen($bytes) > self::THUMB_MAX) {
            return $r(false, false, 'thumb_size');
        }
        $info = Thumb::detectImage($bytes);
        // 手動上傳只收 JPEG／PNG／GIF／WebP；ICO 只給自動擷取的 favicon 用
        if ($info === null || (string) ($info['ext'] ?? '') === 'ico') {
            return $r(false, false, 'thumb_type');
        }
        $n = Thumb::normalize($bytes, $info);
        $ext = (string) ($n['ext'] ?? '');
        if (($n['bytes'] ?? '') === '' || !in_array($ext, self::THUMB_EXT, true) || $ext === 'ico') {
            return $r(false, false, 'thumb_type');
        }

        return $r(true, false, '', (string) $n['bytes'], $ext);
    }

    /** 把縮圖位元組寫進縮圖目錄，回傳儲存檔名；失敗回空字串 */
    private static function writeThumb(string $bytes, string $ext): string
    {
        if (!Storage::ensureThumbDir()) {
            return '';
        }
        $name = Rules::newStoredName($ext);

        return @file_put_contents(Storage::thumbDir() . '/' . $name, $bytes) === false ? '' : $name;
    }

    /** 設定縮圖欄位；縮圖有任何變動就同時把截圖等待標記（thumb_wait、thumb_tries）清成 0 */
    private static function setThumbColumns(int $id, string $name, string $source): bool
    {
        $db = $GLOBALS['xoopsDB'];

        return (bool) $db->queryF('UPDATE `' . self::table('item') . "` SET `thumb_name` = '" . $db->escape($name) . "', `thumb_source` = '" . $db->escape($source)
            . "', `thumb_wait` = 0, `thumb_tries` = 0 WHERE `item_id` = " . (int) $id);
    }

    /** 清除截圖等待標記 */
    private static function clearThumbWait(int $id): bool
    {
        return (bool) $GLOBALS['xoopsDB']->queryF('UPDATE `' . self::table('item') . '` SET `thumb_wait` = 0, `thumb_tries` = 0 WHERE `item_id` = ' . (int) $id);
    }

    /** 記下截圖產生中：thumb_wait＝現在時間，thumb_tries＝已請求次數（上限 255） */
    public static function markThumbWaiting(int $id, int $tries): bool
    {
        return (bool) $GLOBALS['xoopsDB']->queryF('UPDATE `' . self::table('item') . '` SET `thumb_wait` = ' . time() . ', `thumb_tries` = ' . max(0, min(255, $tries))
            . ' WHERE `item_id` = ' . (int) $id);
    }

    /** 只加一次請求次數，不動 thumb_wait（24 小時從第一次等待起算） */
    private static function addThumbTry(int $id): bool
    {
        return (bool) $GLOBALS['xoopsDB']->queryF('UPDATE `' . self::table('item') . '` SET `thumb_tries` = LEAST(255, `thumb_tries` + 1) WHERE `item_id` = ' . (int) $id);
    }

    /**
     * 對一個等待中的項目補抓一次截圖（供後台頁面載入與 thumb_retry 共用）。
     * 回傳 'captured'（換上截圖並清等待）、'waiting'（仍在等，次數 +1）、'gave_up'（只清等待、不發請求）。
     * 查無項目或沒在等待回 ''。呼叫端須自行確認管理者身分與範圍（專區／頁籤）。
     * 放棄條件：已 6 次請求、超過 24 小時、偏好關閉、連結主機沒過位址檢查、非連結項目、手動縮圖（絕不覆蓋）。
     * 其他失敗原因（not_image、timeout、403 等）視同還沒好：次數 +1 維持 waiting，累計到 6 次自然放棄。
     * $budgetSeconds 有給時，這次截圖請求的時限被截到該秒數內（見 Thumb::screenshot）；thumb_retry 不給。
     */
    public static function retryOne(int $id, ?float $budgetSeconds = null): string
    {
        $db = $GLOBALS['xoopsDB'];
        $res = $db->queryF('SELECT `type`, `url`, `thumb_name`, `thumb_source`, `thumb_wait`, `thumb_tries` FROM `' . self::table('item') . '` WHERE `item_id` = ' . (int) $id);
        $r = $res ? $db->fetchArray($res) : false;
        if (!$r || (int) $r['thumb_wait'] <= 0) {
            return '';
        }
        $url = trim((string) $r['url']);
        if ((string) $r['type'] !== 'link' || (string) $r['thumb_source'] === 'manual'
            || (int) $r['thumb_tries'] >= self::SHOT_MAX_TRIES || time() - (int) $r['thumb_wait'] > self::SHOT_MAX_AGE
            || !Thumb::shotOn() || !Thumb::hostPublic($url)) {
            self::clearThumbWait($id);

            return 'gave_up';
        }
        // 最短間隔：已請求 n 次要等到 thumb_wait + n * RETRY_SPACING 才再請求；未到不發請求、不加次數
        if (time() < (int) $r['thumb_wait'] + (int) $r['thumb_tries'] * self::RETRY_SPACING) {
            return 'waiting';
        }
        $s = Thumb::screenshot($url, false, $budgetSeconds);
        if ($s['ok'] && self::setThumbColumns($id, (string) $s['name'], 'auto')) {
            self::deleteThumb((string) $r['thumb_name']);

            return 'captured';
        }
        if ($s['ok']) {
            self::deleteThumb((string) $s['name']);
        }
        self::addThumbTry($id);

        return 'waiting';
    }

    /**
     * 後台頁面載入時補抓某專區（經頁籤）等待中的連結截圖：依 thumb_wait 由舊到新、最多 $limit 筆，累計耗時達 $budgetSeconds 就停。
     * 回傳 [item_id => 'captured'|'waiting'|'gave_up']；只有被處理到的項目會出現在結果裡。僅供後台呼叫，前臺禁用。
     */
    public static function retryWaiting(int $zoneId, int $limit, float $budgetSeconds): array
    {
        $out = [];
        if ($zoneId <= 0 || $limit <= 0) {
            return $out;
        }
        $db = $GLOBALS['xoopsDB'];
        $res = $db->queryF('SELECT i.`item_id` FROM `' . self::table('item') . '` i INNER JOIN `' . self::table('tab') . '` t ON t.`tab_id` = i.`tab_id`'
            . ' WHERE t.`zone_id` = ' . (int) $zoneId . " AND i.`type` = 'link' AND i.`thumb_wait` > 0 ORDER BY i.`thumb_wait`, i.`item_id` LIMIT " . (int) $limit);
        $ids = [];
        while ($res && ($r = $db->fetchArray($res))) {
            $ids[] = (int) $r['item_id'];
        }
        $start = microtime(true);
        foreach ($ids as $id) {
            $remain = $budgetSeconds - (microtime(true) - $start);
            if ($remain < self::RETRY_MIN_REMAIN) {
                break; // 預算用完或不足以開始下一筆
            }
            $st = self::retryOne($id, $remain);
            if ($st !== '') {
                $out[$id] = $st;
            }
        }

        return $out;
    }

    /**
     * 把已擷取並存進縮圖目錄的檔案掛到新項目上（thumb_source=auto）。
     * 供批次建立連結用：呼叫端已先呼叫過一次 Thumb::capture，不重複擷取。成功回 true；失敗不動檔案，由呼叫端決定是否刪檔。
     */
    public static function attachCapturedThumb(int $itemId, string $name): bool
    {
        if ($itemId <= 0 || !Rules::isThumbName($name)) {
            return false;
        }

        return self::setThumbColumns($itemId, $name, 'auto');
    }

    /**
     * 項目存檔成功後處理縮圖，回傳結果碼：
     * 'manual'（套用手動上傳）、'manual_failed'（寫檔失敗，原縮圖不動）、'captured'、'waiting'（截圖產生中，已寫等待標記；有存到小圖示也回此碼）、'capture_failed'、'cleared'、'kept'、'none'。
     * 擷取失敗只回碼，不影響項目；失敗時：網址變更且舊縮圖是 auto、或本次勾了移除，才刪舊縮圖。
     */
    public static function applyThumb(int $id, ?array $cur, array $in, ?array $prepared, bool $recapture, bool $remove): string
    {
        $oldName = $cur !== null ? (string) ($cur['thumb_name'] ?? '') : '';
        $oldSource = $cur !== null ? (string) ($cur['thumb_source'] ?? '') : '';
        if ($prepared !== null && !$prepared['none']) {
            $name = self::writeThumb($prepared['bytes'], $prepared['ext']);
            if ($name === '' || !self::setThumbColumns($id, $name, 'manual')) {
                self::deleteThumb($name);

                return 'manual_failed';
            }
            self::deleteThumb($oldName);

            return 'manual';
        }
        // 存檔後不是連結（例如連結改成檔案）：等待標記一律清掉
        if ((string) ($in['type'] ?? '') !== 'link') {
            self::clearThumbWait($id);
        }
        $plan = self::thumbPlan($cur, $in, false, $recapture, $remove);
        if ($plan === 'clear') {
            self::setThumbColumns($id, '', '');
            self::deleteThumb($oldName);

            return 'cleared';
        }
        if ($plan === 'capture') {
            $cap = Thumb::capture(trim((string) ($in['url'] ?? '')));
            $waiting = !empty($cap['waiting']);
            if ($cap['ok'] && self::setThumbColumns($id, (string) $cap['name'], 'auto')) {
                self::deleteThumb($oldName);
                if ($waiting) {
                    self::markThumbWaiting($id, (int) ($cap['tries'] ?? 0));

                    return 'waiting';
                }

                return 'captured';
            }
            if ($cap['ok']) {
                self::deleteThumb((string) $cap['name']);
            }
            $urlChanged = $cur === null || (string) ($cur['type'] ?? '') !== 'link' || trim((string) ($cur['url'] ?? '')) !== trim((string) ($in['url'] ?? ''));
            if ($oldName !== '' && (($oldSource === 'auto' && $urlChanged) || $remove)) {
                self::setThumbColumns($id, '', '');
                self::deleteThumb($oldName);
            }
            // 以新結果為準：等待就記下，否則清掉舊的等待標記
            if ($waiting) {
                self::markThumbWaiting($id, (int) ($cap['tries'] ?? 0));

                return 'waiting';
            }
            self::clearThumbWait($id);

            return 'capture_failed';
        }

        return $plan === 'keep' ? 'kept' : 'none';
    }

    /**
     * 後台存檔的完整流程（新增 $id=0，修改 $id>0）：先驗證手動縮圖（失敗不改項目）→ 寫項目 → 套用縮圖。
     * 回傳 store／update 的結果加上 'thumb'（applyThumb 的結果碼；項目沒存成功時為空字串）。
     * 擷取失敗（thumb=capture_failed）不影響 ok。
     */
    public static function save(int $tabId, int $id, array $in, ?array $file, ?array $thumbFile, bool $recapture, bool $remove, ?callable $isUploaded = null, ?callable $mover = null, ?int $limit = null, int $uid = 0): array
    {
        $cur = $id > 0 ? self::find($id) : null;
        $prep = self::prepareThumb($thumbFile, $isUploaded);
        if (!$prep['ok']) {
            $errors = array_merge(self::validate($in), [$prep['error']]);

            return ['ok' => false, 'errors' => $errors, 'id' => $id, 'thumb' => ''];
        }
        $r = $id > 0 ? self::update($id, $in, $file, $isUploaded, $mover, $limit) : self::store($tabId, $in, $file, $isUploaded, $mover, $limit, $uid);
        $r['thumb'] = '';
        if ($r['ok']) {
            $r['thumb'] = self::applyThumb((int) $r['id'], $cur, $in, $prep, $recapture, $remove);
        }

        return $r;
    }

    /** 這個 $_FILES 欄位是否真的有選檔（沒選檔或格式不對都算沒有） */
    public static function hasUpload(?array $file): bool
    {
        if (!is_array($file) || !isset($file['error']) || is_array($file['error'])) {
            return false;
        }

        return (int) $file['error'] !== UPLOAD_ERR_NO_FILE;
    }

    /**
     * 檢查並存放一個上傳檔。
     * 正式呼叫：acceptUpload($_FILES['file'], 'is_uploaded_file', 'move_uploaded_file', $limit)。
     * 測試時傳入替身（例如 fn($t) => is_file($t)、'copy' 或 'rename'），就能不經 HTTP 測試。
     * 失敗一律不留下任何檔案。
     *
     * @param array    $file       $_FILES 單一欄位（name、tmp_name、size、error）
     * @param callable $isUploaded fn(string $tmp): bool
     * @param callable $mover      fn(string $tmp, string $dest): bool
     * @param int      $limit      大小上限（位元組），<=0 表示不限
     * @return array{ok:bool,error:string,stored:string,orig:string,size:int}
     *   error：'none'（沒選檔）、'upload'（上傳錯誤或不是上傳來的檔）、'size'、'type'、'dir'、'move'；成功為 ''
     */
    public static function acceptUpload(array $file, callable $isUploaded, callable $mover, int $limit): array
    {
        $fail = static fn(string $e): array => ['ok' => false, 'error' => $e, 'stored' => '', 'orig' => '', 'size' => 0];

        if (!self::hasUpload($file)) {
            return $fail('none');
        }
        $err = (int) $file['error'];
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
            return $fail('size');
        }
        if ($err !== UPLOAD_ERR_OK) {
            return $fail('upload');
        }
        $orig = basename(str_replace('\\', '/', (string) ($file['name'] ?? '')));
        $ext = Rules::extOf($orig);
        if (!Rules::allowedExt($ext)) {
            return $fail('type');
        }
        $size = (int) ($file['size'] ?? 0);
        if ($limit > 0 && $size > $limit) {
            return $fail('size');
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !$isUploaded($tmp)) {
            return $fail('upload');
        }
        $dir = Storage::dir();
        if (!Storage::ensureDir() || !is_writable($dir)) {
            return $fail('dir');
        }
        $stored = Rules::newStoredName($ext);
        if (!@$mover($tmp, $dir . '/' . $stored)) {
            @unlink($dir . '/' . $stored);

            return $fail('move');
        }

        return ['ok' => true, 'error' => '', 'stored' => $stored, 'orig' => mb_substr($orig, 0, 255, 'UTF-8'), 'size' => $size];
    }

    /** 刪除實體檔：名稱必須符合 Rules::isStoredName() 才 unlink */
    public static function deleteStored(string $name): void
    {
        if ($name !== '' && Rules::isStoredName($name)) {
            $path = Storage::dir() . '/' . $name;
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    /** 刪除縮圖檔：名稱必須符合縮圖檔名格式才 unlink（只動 Storage::thumbDir()） */
    public static function deleteThumb(string $name): void
    {
        if ($name !== '' && Rules::isThumbName($name)) {
            $path = Storage::thumbDir() . '/' . $name;
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    /** acceptUpload 的錯誤碼 → 本類別的錯誤碼 */
    private static function uploadErrorCode(string $e): string
    {
        return [
            'none' => 'file_required',
            'type' => 'file_type',
            'size' => 'file_size',
            'upload' => 'file_upload',
            'dir' => 'file_dir',
            'move' => 'file_move',
        ][$e] ?? 'file_upload';
    }

    private static function table(string $short): string
    {
        return $GLOBALS['xoopsDB']->prefix('nkfish_tab_' . $short);
    }

    private static function sortValue($v): int
    {
        return Rules::clampSort($v);
    }

    private static function defaultLimit(): int
    {
        return Rules::uploadLimit((string) ini_get('upload_max_filesize'), (string) ini_get('post_max_size'));
    }

    /** 某頁籤的全部項目（含停用），依 sort, item_id */
    public static function all(int $tabId): array
    {
        $db = $GLOBALS['xoopsDB'];
        $res = $db->queryF('SELECT * FROM `' . self::table('item') . '` WHERE `tab_id` = ' . (int) $tabId . ' ORDER BY `sort`, `item_id`');
        $rows = [];
        while ($res && ($r = $db->fetchArray($res))) {
            $rows[] = [
                'item_id' => (int) $r['item_id'],
                'tab_id' => (int) $r['tab_id'],
                'type' => (string) $r['type'],
                'title' => (string) $r['title'],
                'description' => (string) $r['description'],
                'url' => (string) $r['url'],
                'file_name' => (string) $r['file_name'],
                'orig_name' => (string) $r['orig_name'],
                'file_size' => (int) $r['file_size'],
                'sort' => (int) $r['sort'],
                'enabled' => (int) $r['enabled'],
                'new_window' => (int) $r['new_window'],
                'display_style' => (string) ($r['display_style'] ?? 'text'),
                'color' => (string) ($r['color'] ?? ''),
                'recommender' => (string) ($r['recommender'] ?? ''),
                'thumb_name' => (string) ($r['thumb_name'] ?? ''),
                'thumb_source' => (string) ($r['thumb_source'] ?? ''),
                'thumb_wait' => (int) ($r['thumb_wait'] ?? 0),
                'like_count' => max(0, (int) ($r['like_count'] ?? 0)),
            ];
        }

        return $rows;
    }

    /** 單一項目；查無回 null */
    public static function find(int $id): ?array
    {
        $db = $GLOBALS['xoopsDB'];
        $res = $db->queryF('SELECT * FROM `' . self::table('item') . '` WHERE `item_id` = ' . (int) $id);
        $r = $res ? $db->fetchArray($res) : false;

        return is_array($r) ? $r : null;
    }

    /**
     * 新增項目。type=file 時必須有上傳。頁籤不存在回 errors=['tab_not_found']，不存檔。
     * $isUploaded／$mover／$limit 省略時用正式的 is_uploaded_file／move_uploaded_file／php.ini 上限。
     *
     * @return array{ok:bool,errors:array,id:int}
     */
    public static function store(int $tabId, array $in, ?array $file = null, ?callable $isUploaded = null, ?callable $mover = null, ?int $limit = null, int $uid = 0): array
    {
        if (!Tab::find($tabId)) {
            return ['ok' => false, 'errors' => ['tab_not_found'], 'id' => 0];
        }
        $errors = self::validate($in);
        if ($errors) {
            return ['ok' => false, 'errors' => $errors, 'id' => 0];
        }
        $isLink = $in['type'] === 'link';
        $stored = '';
        $orig = '';
        $size = 0;
        if (!$isLink) {
            $up = self::acceptUpload($file ?? [], $isUploaded ?? 'is_uploaded_file', $mover ?? 'move_uploaded_file', $limit ?? self::defaultLimit());
            if (!$up['ok']) {
                return ['ok' => false, 'errors' => [self::uploadErrorCode($up['error'])], 'id' => 0];
            }
            $stored = $up['stored'];
            $orig = $up['orig'];
            $size = $up['size'];
        }
        $db = $GLOBALS['xoopsDB'];
        $now = time();
        $sql = 'INSERT INTO `' . self::table('item') . '` (`tab_id`, `type`, `title`, `description`, `url`, `file_name`, `orig_name`, `file_size`, `sort`, `enabled`, `new_window`, `uid`, `create_time`, `update_time`, `display_style`, `color`, `recommender`) VALUES ('
            . (int) $tabId . ", '" . $in['type'] . "', '" . $db->escape(trim((string) $in['title'])) . "', '" . $db->escape((string) ($in['description'] ?? '')) . "', "
            . "'" . $db->escape($isLink ? trim((string) $in['url']) : '') . "', '" . $db->escape($stored) . "', '" . $db->escape($orig) . "', " . $size . ', '
            . self::sortValue($in['sort'] ?? 0) . ', ' . (empty($in['enabled']) ? 0 : 1) . ', ' . (empty($in['new_window']) ? 0 : 1) . ', '
            . (int) $uid . ', ' . $now . ', ' . $now . ", '" . $db->escape(self::styleOf($in)) . "', '" . $db->escape((string) ($in['color'] ?? '')) . "', '"
            . $db->escape(trim((string) ($in['recommender'] ?? ''))) . "')";
        if (!$db->queryF($sql)) {
            self::deleteStored($stored);

            return ['ok' => false, 'errors' => ['db_error'], 'id' => 0];
        }

        return ['ok' => true, 'errors' => [], 'id' => (int) $db->getInsertId()];
    }

    /**
     * 修改項目。file：有上傳就換檔（新檔存好、資料庫更新成功後才刪舊檔），沒上傳保留原檔；
     * 原本是連結改成 file 時必須有上傳。改成 link 時刪實體檔並清空 file_name／orig_name／file_size。
     * 失敗一律不動原檔。
     *
     * @return array{ok:bool,errors:array,id:int} 項目不存在回 errors=['not_found']
     */
    public static function update(int $id, array $in, ?array $file = null, ?callable $isUploaded = null, ?callable $mover = null, ?int $limit = null): array
    {
        $cur = self::find($id);
        if (!$cur) {
            return ['ok' => false, 'errors' => ['not_found'], 'id' => (int) $id];
        }
        $errors = self::validate($in);
        if ($errors) {
            return ['ok' => false, 'errors' => $errors, 'id' => (int) $id];
        }
        $isLink = $in['type'] === 'link';
        $oldName = (string) $cur['file_name'];
        $stored = $oldName;
        $orig = (string) $cur['orig_name'];
        $size = (int) $cur['file_size'];
        $newStored = '';
        if ($isLink) {
            $stored = '';
            $orig = '';
            $size = 0;
        } elseif (self::hasUpload($file)) {
            $up = self::acceptUpload($file, $isUploaded ?? 'is_uploaded_file', $mover ?? 'move_uploaded_file', $limit ?? self::defaultLimit());
            if (!$up['ok']) {
                return ['ok' => false, 'errors' => [self::uploadErrorCode($up['error'])], 'id' => (int) $id];
            }
            $newStored = $stored = $up['stored'];
            $orig = $up['orig'];
            $size = $up['size'];
        } elseif ($cur['type'] !== 'file' || $oldName === '') {
            return ['ok' => false, 'errors' => ['file_required'], 'id' => (int) $id];
        }
        $db = $GLOBALS['xoopsDB'];
        $sql = 'UPDATE `' . self::table('item') . "` SET `type` = '" . $in['type'] . "', `title` = '" . $db->escape(trim((string) $in['title'])) . "', "
            . "`description` = '" . $db->escape((string) ($in['description'] ?? '')) . "', "
            . "`url` = '" . $db->escape($isLink ? trim((string) $in['url']) : '') . "', "
            . "`file_name` = '" . $db->escape($stored) . "', `orig_name` = '" . $db->escape($orig) . "', `file_size` = " . $size . ', '
            . '`sort` = ' . self::sortValue($in['sort'] ?? 0) . ', `enabled` = ' . (empty($in['enabled']) ? 0 : 1)
            . ', `new_window` = ' . (empty($in['new_window']) ? 0 : 1) . ', `update_time` = ' . time()
            . ", `display_style` = '" . $db->escape(self::styleOf($in)) . "', `color` = '" . $db->escape((string) ($in['color'] ?? '')) . "', "
            . "`recommender` = '" . $db->escape(trim((string) ($in['recommender'] ?? ''))) . "'"
            . ' WHERE `item_id` = ' . (int) $id;
        if (!$db->queryF($sql)) {
            self::deleteStored($newStored);

            return ['ok' => false, 'errors' => ['db_error'], 'id' => (int) $id];
        }
        if ($oldName !== '' && $oldName !== $stored) {
            self::deleteStored($oldName);
        }

        return ['ok' => true, 'errors' => [], 'id' => (int) $id];
    }

    /** 某頁籤的項目列表批次儲存排序與啟用；只更新有變動的列（含 update_time），回傳更新筆數 */
    public static function bulkSave(int $tabId, array $sort, array $enabled): int
    {
        $db = $GLOBALS['xoopsDB'];
        $res = $db->queryF('SELECT `item_id`, `sort`, `enabled` FROM `' . self::table('item') . '` WHERE `tab_id` = ' . (int) $tabId);
        $current = [];
        while ($res && ($r = $db->fetchArray($res))) {
            $current[(int) $r['item_id']] = ['sort' => (int) $r['sort'], 'enabled' => (int) $r['enabled']];
        }
        $n = 0;
        foreach (Bulk::plan($current, $sort, $enabled) as $id => $v) {
            $sql = 'UPDATE `' . self::table('item') . '` SET `sort` = ' . (int) $v['sort'] . ', `enabled` = ' . (int) $v['enabled']
                . ', `update_time` = ' . time() . ' WHERE `item_id` = ' . (int) $id . ' AND `tab_id` = ' . (int) $tabId;
            if ($db->queryF($sql)) {
                $n++;
            }
        }

        return $n;
    }

    /** 刪除項目與其實體檔；項目不存在回 false */
    public static function destroy(int $id): bool
    {
        return Cascade::deleteItems('`item_id` = ' . (int) $id) > 0;
    }
}
