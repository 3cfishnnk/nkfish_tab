<?php

namespace XoopsModules\Nkfish_tab;

/**
 * 視覺編排頁的純函式層：不碰資料庫、不用 XOOPS 常數，方便 CLI 測試。
 */
final class Editor
{
    /** 批次網址：單次建立上限（估計值，可調） */
    const LINK_MAX = 20;
    /** 批次網址：貼上內容行數上限（估計值，可調） */
    const LINE_MAX = 200;
    /** 標題最長字數 */
    const TITLE_MAX = 200;

    /**
     * 背景請求守門：依序檢查 POST、管理員、token。
     * 回錯誤碼 post_only／no_permission／token，放行回空字串。
     */
    public static function gate(string $method, bool $isAdmin, bool $tokenOk): string
    {
        if (strtoupper($method) !== 'POST') {
            return 'post_only';
        }
        if (!$isAdmin) {
            return 'no_permission';
        }
        if (!$tokenOk) {
            return 'token';
        }

        return '';
    }

    /**
     * 排序計畫：兩個 id 陣列的集合必須完全相同（數量相同、無重複、無外來 id）。
     * 不同回 null；相同回 id => sort（依送出順序 10、20、30…，受 Rules::clampSort 約束）。
     *
     * @param array $currentIds 目前資料庫中的 id
     * @param array $postedIds  前端送出的由上而下 id
     * @return array<int,int>|null
     */
    public static function orderPlan(array $currentIds, array $postedIds): ?array
    {
        $cur = self::normalizeIds($currentIds);
        $post = self::normalizeIds($postedIds);
        if ($cur === null || $post === null || count($cur) !== count($post)) {
            return null;
        }
        $curSet = array_flip($cur);
        foreach ($post as $id) {
            if (!isset($curSet[$id])) {
                return null;
            }
        }
        $plan = [];
        $n = 0;
        foreach ($post as $id) {
            $n++;
            $plan[$id] = Rules::clampSort($n * 10);
        }

        return $plan;
    }

    /** id 陣列轉成整數陣列；含非整數值或重複回 null */
    private static function normalizeIds(array $ids): ?array
    {
        $out = [];
        $seen = [];
        foreach ($ids as $v) {
            if (is_int($v)) {
                $i = $v;
            } elseif (is_string($v) && preg_match('/\A[0-9]+\z/', $v) === 1) {
                $i = (int) $v;
            } else {
                return null;
            }
            if (isset($seen[$i])) {
                return null;
            }
            $seen[$i] = true;
            $out[] = $i;
        }

        return $out;
    }

    /**
     * 批次網址分類（每行可同時帶項目名稱與網址）。
     * 回傳固定形狀 ['error' => string, 'rows' => list<['line'=>int,'url'=>string,'title'=>string,'status'=>string]>]：
     * - 超過 LINE_MAX 行：error = 'too_many_lines'，rows 為空陣列。
     * - 否則 error 為空字串；空行略過（不列出）；line 為 1 起算的原始行號。
     * - 網址 = 行內第一個 http:// 或 https://（不分大小寫）開頭的子字串，到第一個空白或全形 ，、｜（） 為止（不含）；半形括號屬於網址。
     *   名稱 = 去掉網址後，前後兩段各自去頭尾空白與 , ， 、 | ｜ （ ），兩段非空者以一個半形空白相接。
     * - 找不到網址子字串或 Rules::validUrl 不通過 → invalid，url 為整行去頭尾空白、title 為空字串。
     * 判斷順序：invalid → title_too_long → duplicate_input → duplicate_existing → ok（前 $max 筆）→ over_limit。
     * 每個非空行（含 invalid、title_too_long、over_limit）都會記入「前面已出現」集合（invalid 列記整行內容），
     * 供之後的 duplicate_input 判斷（只比網址）。
     *
     * @param string[] $existingUrls 該頁籤既有連結項目的網址
     */
    public static function parseLinks(string $text, array $existingUrls, int $max = self::LINK_MAX): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $text);
        if (count($lines) > self::LINE_MAX) {
            return ['error' => 'too_many_lines', 'rows' => []];
        }
        $existing = [];
        foreach ($existingUrls as $u) {
            $existing[trim((string) $u)] = true;
        }
        $strip = '/^[\s\x{3000},，、|｜（）]+|[\s\x{3000},，、|｜（）]+$/u';
        $rows = [];
        $seen = [];
        $okCount = 0;
        foreach ($lines as $idx => $raw) {
            $whole = preg_replace('/^[\s\x{3000}]+|[\s\x{3000}]+$/u', '', $raw);
            if ($whole === null) {
                $whole = trim($raw);
            }
            if ($whole === '') {
                continue;
            }
            $url = $whole;
            $title = '';
            $found = false;
            if (preg_match('/https?:\/\/[^\s\x{3000}，、｜（）]*/iu', $whole, $m, PREG_OFFSET_CAPTURE)) {
                $found = true;
                $url = $m[0][0];
                $before = substr($whole, 0, $m[0][1]);
                $after = substr($whole, $m[0][1] + strlen($url));
                $parts = [];
                foreach ([$before, $after] as $seg) {
                    $seg = preg_replace($strip, '', $seg);
                    if ($seg !== null && $seg !== '') {
                        $parts[] = $seg;
                    }
                }
                $title = implode(' ', $parts);
            }
            if (!$found || !Rules::validUrl($url)) {
                $url = $whole;
                $title = '';
                $status = 'invalid';
            } elseif (mb_strlen($title, 'UTF-8') > self::TITLE_MAX) {
                $status = 'title_too_long';
            } elseif (isset($seen[$url])) {
                $status = 'duplicate_input';
            } elseif (isset($existing[$url])) {
                $status = 'duplicate_existing';
            } elseif ($okCount < $max) {
                $status = 'ok';
                $okCount++;
            } else {
                $status = 'over_limit';
            }
            $seen[$url] = true;
            $rows[] = ['line' => $idx + 1, 'url' => $url, 'title' => $title, 'status' => $status];
        }

        return ['error' => '', 'rows' => $rows];
    }

    /** 檔名去最後一個副檔名、截 200 字；去掉副檔名後為空（如 .htaccess）則保留原檔名 */
    public static function titleFromFile(string $origName): string
    {
        $name = trim($origName);
        $dot = mb_strrpos($name, '.');
        $base = $dot === false ? $name : mb_substr($name, 0, $dot);
        if (trim($base) === '') {
            $base = $name;
        }

        return mb_substr(trim($base), 0, self::TITLE_MAX);
    }

    /**
     * 背景端點的 JSON 陣列（未編碼；token 由呼叫端另外加入）。
     * 成功：['ok'=>true,'data'=>...]；失敗：['ok'=>false,'message'=>...,'errors'=>[...]]。
     *
     * @param string[] $errors
     */
    public static function response(bool $ok, array $data = [], string $message = '', array $errors = []): array
    {
        if ($ok) {
            return ['ok' => true, 'data' => $data];
        }

        return ['ok' => false, 'message' => $message, 'errors' => array_values($errors)];
    }
}
