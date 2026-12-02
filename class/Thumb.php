<?php

namespace XoopsModules\Nkfish_tab;

/**
 * 縮圖相關純函式：不碰網路、不用 XOOPS 常數，方便 CLI 測試。
 */
final class Thumb
{
    const MAX_HTML = 524288; // 只處理前 512 KB
    const MAX_WIDTH = 480;
    const MAX_TITLE = 200; // 網頁標題字數上限
    const MAX_PIXELS = 25000000; // 寬×高上限，超過不解碼

    /** 測試用：false 時 normalize 一律走退回路徑 */
    public static $useGd = true;

    /** 相對網址轉絕對；無法解析回空字串 */
    public static function resolveUrl(string $base, string $ref): string
    {
        $ref = trim($ref);
        if ($ref === '') {
            return '';
        }
        if (preg_match('#^[a-zA-Z][a-zA-Z0-9+.\-]*:#', $ref)) {
            return $ref;
        }
        $b = parse_url(trim($base));
        if (!$b || empty($b['scheme']) || empty($b['host'])) {
            return '';
        }
        $scheme = strtolower($b['scheme']);
        $origin = $scheme . '://' . $b['host'] . (isset($b['port']) ? ':' . $b['port'] : '');
        if (strncmp($ref, '//', 2) === 0) {
            return $ref === '//' ? '' : $scheme . ':' . $ref;
        }
        $basePath = $b['path'] ?? '/';
        if ($basePath === '') {
            $basePath = '/';
        }
        if ($ref[0] === '#') {
            return $origin . $basePath . (isset($b['query']) ? '?' . $b['query'] : '') . $ref;
        }
        if ($ref[0] === '?') {
            return $origin . $basePath . $ref;
        }
        $pos = strcspn($ref, '?#');
        $refPath = substr($ref, 0, $pos);
        $suffix = substr($ref, $pos);
        if ($refPath !== '' && $refPath[0] === '/') {
            $path = $refPath;
        } else {
            $dir = substr($basePath, 0, strrpos($basePath, '/') + 1);
            $path = $dir . $refPath;
        }
        return $origin . self::removeDots($path) . $suffix;
    }

    private static function removeDots(string $path): string
    {
        $out = [];
        $segs = explode('/', $path);
        $last = count($segs) - 1;
        foreach ($segs as $i => $s) {
            if ($i === 0) {
                continue; // 路徑以 / 開頭，第一段為空
            }
            if ($s === '..') {
                array_pop($out);
                if ($i === $last) {
                    $out[] = '';
                }
            } elseif ($s === '.') {
                if ($i === $last) {
                    $out[] = '';
                }
            } else {
                $out[] = $s;
            }
        }
        return '/' . implode('/', $out);
    }

    /** 由 HTML 取得候選圖案網址（已轉絕對、去重、只留 http/https） */
    public static function candidates(string $html, string $pageUrl): array
    {
        return self::splitCandidates($html, $pageUrl)[0];
    }

    /** 同 candidates，另回傳 og/twitter 分享圖在清單前端佔幾筆（截圖步驟插在其後）：[清單, 分享圖筆數] */
    private static function splitCandidates(string $html, string $pageUrl): array
    {
        $og = $tw = $touch = $icon = [];
        $html = substr($html, 0, self::MAX_HTML);
        if (trim($html) !== '' && class_exists('DOMDocument')) {
            $prev = libxml_use_internal_errors(true);
            $doc = new \DOMDocument();
            $doc->loadHTML('<?xml encoding="UTF-8">' . $html);
            libxml_clear_errors();
            libxml_use_internal_errors($prev);

            foreach ($doc->getElementsByTagName('meta') as $m) {
                $key = strtolower(trim($m->getAttribute('property') . ' ' . $m->getAttribute('name')));
                $content = trim($m->getAttribute('content'));
                if ($content === '') {
                    continue;
                }
                foreach (preg_split('/\s+/', $key) as $k) {
                    if (in_array($k, ['og:image', 'og:image:url', 'og:image:secure_url'], true)) {
                        $og[] = $content;
                    } elseif (in_array($k, ['twitter:image', 'twitter:image:src'], true)) {
                        $tw[] = $content;
                    }
                }
            }
            foreach ($doc->getElementsByTagName('link') as $l) {
                $href = trim($l->getAttribute('href'));
                if ($href === '') {
                    continue;
                }
                $rels = preg_split('/\s+/', strtolower(trim($l->getAttribute('rel'))));
                if (array_intersect($rels, ['apple-touch-icon', 'apple-touch-icon-precomposed'])) {
                    $touch[] = $href;
                } elseif (in_array('icon', $rels, true)) {
                    $icon[] = $href;
                }
            }
        }

        $out = [];
        foreach (array_merge($og, $tw) as $ref) {
            self::addCandidate($out, self::resolveUrl($pageUrl, $ref));
        }
        $preCount = count($out);
        foreach (array_merge($touch, $icon) as $ref) {
            self::addCandidate($out, self::resolveUrl($pageUrl, $ref));
        }
        $p = parse_url(trim($pageUrl));
        if ($p && !empty($p['scheme']) && !empty($p['host'])) {
            self::addCandidate($out, strtolower($p['scheme']) . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '') . '/favicon.ico');
        }
        return [$out, $preCount];
    }

    private static function addCandidate(array &$out, string $url): void
    {
        if ($url === '' || !preg_match('#^https?://[^/?\#\s]+#i', $url)) {
            return;
        }
        if (!in_array($url, $out, true)) {
            $out[] = $url;
        }
    }

    /**
     * 由 HTML 取網頁標題：og:title 優先，其次 <title>。
     * 解 HTML 實體、合併連續空白、去頭尾空白，超過 200 字截斷；都沒有回空字串。
     */
    public static function pageTitle(string $html): string
    {
        $html = substr($html, 0, self::MAX_HTML);
        if (trim($html) === '') {
            return '';
        }
        $raw = '';
        // og:title：屬性順序不拘（property/name 與 content 可能顛倒）
        if (preg_match_all('/<meta\b[^>]*>/i', $html, $tags)) {
            foreach ($tags[0] as $tag) {
                $attrs = [];
                if (preg_match_all('/([a-zA-Z_:][-a-zA-Z0-9_:.]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/', $tag, $am, PREG_SET_ORDER)) {
                    foreach ($am as $a) {
                        $name = strtolower($a[1]);
                        if (!isset($attrs[$name])) {
                            $attrs[$name] = $a[2] . ($a[3] ?? '') . ($a[4] ?? '');
                        }
                    }
                }
                $key = strtolower(trim(($attrs['property'] ?? '') . ' ' . ($attrs['name'] ?? '')));
                if (!in_array('og:title', preg_split('/\s+/', $key), true)) {
                    continue;
                }
                if (trim((string) ($attrs['content'] ?? '')) !== '') {
                    $raw = (string) $attrs['content'];
                    break;
                }
            }
        }
        if ($raw === '' && preg_match('/<title\b[^>]*>(.*?)<\/title\s*>/is', $html, $m)) {
            $raw = $m[1];
        }
        if ($raw === '') {
            return '';
        }
        if (function_exists('mb_check_encoding') && !mb_check_encoding($raw, 'UTF-8')) {
            // 非 UTF-8：只依網頁自己宣告的編碼轉換；沒宣告或不支援就回空字串（呼叫端改用主機名稱）
            $enc = self::mbEncodingName(self::declaredCharset($html));
            if ($enc === '' || !function_exists('mb_convert_encoding')) {
                return '';
            }
            try {
                $conv = @mb_convert_encoding($raw, 'UTF-8', $enc);
            } catch (\Throwable $e) {
                return '';
            }
            if (!is_string($conv) || $conv === '' || !mb_check_encoding($conv, 'UTF-8')) {
                return '';
            }
            $raw = $conv;
        }
        $t = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = trim((string) preg_replace('/\s+/u', ' ', $t));
        if ($t === '') {
            return '';
        }
        if (function_exists('mb_substr')) {
            return mb_substr($t, 0, self::MAX_TITLE, 'UTF-8');
        }
        return implode('', array_slice(preg_split('//u', $t, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, self::MAX_TITLE));
    }

    /** 讀網頁宣告的編碼（小寫）：<meta charset="..."> 或 <meta http-equiv="Content-Type" content="...; charset=...">；沒有回空字串 */
    private static function declaredCharset(string $html): string
    {
        if (!preg_match_all('/<meta\b[^>]*>/i', $html, $tags)) {
            return '';
        }
        foreach ($tags[0] as $tag) {
            if (preg_match('/\bcharset\s*=\s*["\']?\s*([-a-zA-Z0-9_:.]+)/i', $tag, $m)) {
                return strtolower($m[1]);
            }
        }
        return '';
    }

    /** 把宣告的編碼名稱對應成 mbstring 認得的名稱；UTF-8 宣告（內容卻不是合法 UTF-8）、不支援的名稱回空字串 */
    private static function mbEncodingName(string $charset): string
    {
        $charset = strtolower(trim($charset));
        if ($charset === '' || in_array($charset, ['utf-8', 'utf8'], true) || !function_exists('mb_list_encodings')) {
            return '';
        }
        $map = [
            'big5' => 'CP950', 'big5-hkscs' => 'BIG5-HKSCS', 'x-x-big5' => 'CP950', 'cn-big5' => 'CP950',
            'gbk' => 'CP936', 'gb2312' => 'CP936', 'x-gbk' => 'CP936', 'gb18030' => 'GB18030',
            'windows-1252' => 'Windows-1252', 'iso-8859-1' => 'Windows-1252', 'latin1' => 'Windows-1252', 'us-ascii' => 'Windows-1252',
            'shift_jis' => 'SJIS', 'shift-jis' => 'SJIS', 'x-sjis' => 'SJIS', 'sjis' => 'SJIS', 'windows-31j' => 'CP932',
            'euc-kr' => 'UHC', 'euc-jp' => 'EUC-JP',
        ];
        $name = $map[$charset] ?? $charset;
        foreach (mb_list_encodings() as $e) {
            $names = array_merge([$e], function_exists('mb_encoding_aliases') ? (array) @mb_encoding_aliases($e) : []);
            foreach ($names as $n) {
                if (strcasecmp((string) $n, $name) === 0) {
                    return $e;
                }
            }
        }
        return '';
    }

    /** 以實際內容判斷圖片格式；只收 JPEG/PNG/GIF/WebP/ICO */
    public static function detectImage(string $bytes): ?array
    {
        if ($bytes === '') {
            return null;
        }
        $head = ltrim(substr($bytes, 0, 512), "\xEF\xBB\xBF \t\r\n");
        if (stripos($head, '<svg') === 0 || stripos($head, '<?xml') === 0) {
            return null;
        }
        $info = @getimagesizefromstring($bytes);
        if (!$info || empty($info[2])) {
            return null;
        }
        $map = [
            IMAGETYPE_JPEG => ['jpg', 'image/jpeg'],
            IMAGETYPE_PNG => ['png', 'image/png'],
            IMAGETYPE_GIF => ['gif', 'image/gif'],
            IMAGETYPE_WEBP => ['webp', 'image/webp'],
            IMAGETYPE_ICO => ['ico', 'image/x-icon'],
        ];
        if (!isset($map[$info[2]])) {
            return null;
        }
        if ((int) ($info[0] ?? 0) * (int) ($info[1] ?? 0) > self::MAX_PIXELS) {
            return null;
        }
        return ['ext' => $map[$info[2]][0], 'mime' => $map[$info[2]][1]];
    }

    /** 縮到最寬 480 並重新編碼；無法處理時回原樣 */
    public static function normalize(string $bytes, array $info): array
    {
        $orig = ['bytes' => $bytes, 'ext' => $info['ext'] ?? '', 'mime' => $info['mime'] ?? ''];
        if (!self::$useGd || !function_exists('imagecreatefromstring')
            || !in_array($orig['ext'], ['jpg', 'png', 'gif', 'webp'], true)) {
            return $orig;
        }
        // 防禦性檢查：像素過大不解碼，直接回原位元組
        $dim = @getimagesizefromstring($bytes);
        if ($dim && (int) $dim[0] * (int) $dim[1] > self::MAX_PIXELS) {
            return $orig;
        }
        $src = @imagecreatefromstring($bytes);
        if (!$src) {
            return $orig;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        if ($w < 1 || $h < 1) {
            return $orig;
        }
        if (!imageistruecolor($src) && function_exists('imagepalettetotruecolor')) {
            imagepalettetotruecolor($src);
        }
        $nw = $w > self::MAX_WIDTH ? self::MAX_WIDTH : $w;
        $nh = $w > self::MAX_WIDTH ? max(1, (int) round($h * self::MAX_WIDTH / $w)) : $h;

        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 255, 255, 255, 127));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        // 不呼叫 imagedestroy()：PHP 8.0 起無作用，8.5 起會發出 Deprecated，
        // 若在 ob_start() 內輸出會混進圖片位元組使縮圖損毀
        unset($src);

        $alpha = false;
        if ($orig['ext'] !== 'jpg') {
            // 縮圖後最寬 480，最多取樣約 10000 個均勻分布的點
            $sx = max(1, (int) ceil($nw / 100));
            $sy = max(1, (int) ceil($nh / 100));
            for ($y = 0; $y < $nh && !$alpha; $y += $sy) {
                for ($x = 0; $x < $nw; $x += $sx) {
                    if ((imagecolorat($dst, $x, $y) >> 24) & 0x7F) {
                        $alpha = true;
                        break;
                    }
                }
            }
        }
        ob_start();
        if ($alpha) {
            $ok = imagepng($dst);
            $res = ['ext' => 'png', 'mime' => 'image/png'];
        } else {
            // JPEG 無透明：先鋪白底再輸出
            $flat = imagecreatetruecolor($nw, $nh);
            imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
            imagecopy($flat, $dst, 0, 0, 0, 0, $nw, $nh);
            $dst = $flat;
            $ok = imagejpeg($dst, null, 85);
            $res = ['ext' => 'jpg', 'mime' => 'image/jpeg'];
        }
        $out = ob_get_clean();
        unset($dst);
        if (!$ok || !is_string($out) || $out === '') {
            return $orig;
        }
        $res['bytes'] = $out;
        return $res;
    }

    const MAX_IMAGE = 2097152;   // 圖片最多 2 MB
    const MAX_REDIRECTS = 3;
    const REQUEST_TIMEOUT = 5;   // 單次請求秒數
    const TOTAL_TIMEOUT = 15;    // 一次擷取總秒數
    const USER_AGENT = 'Mozilla/5.0 (compatible; ThumbFetcher/1.0)';

    /** 測試注入：callable(string $host): array 位址清單；null 用真實 DNS */
    public static $resolver = null;
    /** 測試注入：callable(url, pinnedIp, hostHeader, maxBytes, timeout, peerName): array；null 用真實連線 */
    public static $fetcher = null;

    /** 測試注入：callable(int $seconds)；null 用 sleep */
    public static $sleeper = null;
    /** 外部截圖開關：null 讀模組偏好 shot_enabled（讀不到視為開）；測試可設 true/false */
    public static $shotEnabled = null;

    const SHOT_ENDPOINT = 'https://s.wordpress.com/mshots/v1/';
    const SHOT_WAIT = 4;         // 截圖產生中時重試間隔秒數
    const SHOT_MIN_REMAIN = 5;   // 總時限至少還剩幾秒才繼續等
    const SHOT_MAX_RETRIES = 3;  // 安全上限：單次最多重試次數
    /** 截圖服務連不到目標時以 200 回傳的固定「拍不到」圖（原始位元組 SHA-1）；2026-11-15 實測：600×450、11,049 位元組的灰底橘色「404」圖。服務換圖時在此補一筆 */
    const SHOT_FAILED_SHA1 = ['a552b3d53526023b2d11db5093aea4de7c0dcfb3'];

    private static $deadline = 0.0;
    /** true 時單次連線逾時直接取剩餘時間（可小於 1 秒），不做「至少 1 秒」的進位；僅 screenshot 帶預算時使用 */
    private static $strictTimeout = false;

    /** 外部截圖偏好是否開啟（補抓等呼叫端用） */
    public static function shotOn(): bool
    {
        if (self::$shotEnabled !== null) {
            return (bool) self::$shotEnabled;
        }
        $c = $GLOBALS['xoopsModuleConfig'] ?? [];
        return !isset($c['shot_enabled']) || (int) $c['shot_enabled'] !== 0;
    }

    /**
     * 擷取網頁代表圖並存進縮圖目錄。
     * 回傳 ['ok'=>bool,'name'=>string,'reason'=>string,'title'=>string,'waiting'=>bool,'tries'=>int]；title 為已抓到頁面的網頁標題，否則空字串（失敗時也會帶）。
     * waiting：截圖結果為「產生中」時為 true（即使後面小圖示成功存檔也是 true）；tries：實際對截圖服務發出的請求次數。
     * $waitForShot 為 false（批次）時截圖產生中不等待。reason 只會是
     * blocked_address／too_many_redirects／timeout／too_large／no_candidate／not_image／write_failed 或空字串。
     */
    public static function capture(string $url, bool $waitForShot = true): array
    {
        self::$strictTimeout = false;
        self::$deadline = microtime(true) + self::TOTAL_TIMEOUT;
        $url = trim($url);
        $title = '';
        $waiting = false;
        $tries = 0;
        $fail = static function (string $r) use (&$title, &$waiting, &$tries): array {
            return ['ok' => false, 'name' => '', 'reason' => $r, 'title' => $title, 'waiting' => $waiting, 'tries' => $tries];
        };
        if (!preg_match('#^https?://#i', $url)) {
            return $fail('blocked_address');
        }

        $html = '';
        $pageBase = $url;
        $page = self::get($url, self::MAX_HTML);
        if ($page['ok']) {
            $html = $page['body'];
            $pageBase = $page['final_url'] ?? $url;
            $title = self::pageTitle($html);
        } elseif ($page['reason'] === 'timeout' && microtime(true) >= self::$deadline) {
            return $fail('timeout');
        }

        // 連結主機通過位址檢查（頁面請求沒被位址檢查擋下）才可能送截圖服務
        $hostOk = $page['ok'] || $page['reason'] !== 'blocked_address';

        [$cands, $preCount] = self::splitCandidates($html, $pageBase);
        $steps = [];
        foreach ($cands as $i => $c) {
            if ($i === $preCount) {
                $steps[] = null; // 截圖步驟：og/twitter 之後、小圖示之前
            }
            $steps[] = $c;
        }
        if ($preCount >= count($cands)) {
            $steps[] = null;
        }

        $last = 'no_candidate';
        foreach ($steps as $cand) {
            if (microtime(true) >= self::$deadline) {
                return $fail('timeout');
            }
            if ($cand === null) {
                if (!$hostOk || !self::shotOn()) {
                    continue;
                }
                $s = self::shotRun($url, $waitForShot);
                $tries += $s['tries'];
                if ($s['ok']) {
                    return ['ok' => true, 'name' => $s['name'], 'reason' => '', 'title' => $title, 'waiting' => false, 'tries' => $tries];
                }
                if ($s['reason'] === 'shot_pending') {
                    $waiting = true;
                } elseif ($s['reason'] === 'write_failed') {
                    return $fail('write_failed');
                }
                continue; // 其他失敗：視為失敗的候選，不影響最後原因
            }
            $r = self::get($cand, self::MAX_IMAGE);
            if (!$r['ok']) {
                $last = $r['reason'];
                continue;
            }
            $st = self::storeImage($r['body']);
            if (!$st['ok']) {
                if ($st['reason'] === 'write_failed') {
                    return $fail('write_failed');
                }
                $last = $st['reason'];
                continue;
            }
            return ['ok' => true, 'name' => $st['name'], 'reason' => '', 'title' => $title, 'waiting' => $waiting, 'tries' => $tries];
        }
        return $fail($last);
    }

    /**
     * 只做外部截圖：回傳 ['ok'=>bool,'name'=>string,'reason'=>string,'tries'=>int]。
     * reason 可為 shot_pending（產生中）、shot_failed（服務回傳已知的失敗圖）或 get／存檔的原因（blocked_address、timeout、too_large、not_image、write_failed…）。
     * $wait 為 true 時產生中會等 4 秒重試（總時限 15 秒內）；不檢查偏好與連結主機（由呼叫端負責）。
     * $budgetSeconds 有給時，這次的總時限取 min(15, 預算)，且單次連線逾時不超過剩餘時間（預算 <= 0 直接回 timeout、不發請求）。
     */
    public static function screenshot(string $url, bool $wait, ?float $budgetSeconds = null): array
    {
        $total = (float) self::TOTAL_TIMEOUT;
        self::$strictTimeout = $budgetSeconds !== null;
        if ($budgetSeconds !== null) {
            $total = min($total, $budgetSeconds);
        }
        self::$deadline = microtime(true) + $total;
        return self::shotRun(trim($url), $wait);
    }

    private static function shotRun(string $url, bool $wait): array
    {
        $shot = self::SHOT_ENDPOINT . rawurlencode($url) . '?w=600&h=450';
        $tries = 0;
        $retries = 0;
        while (true) {
            $tries++;
            $r = self::get($shot, self::MAX_IMAGE);
            if ($r['ok']) {
                if (in_array(sha1($r['body']), self::SHOT_FAILED_SHA1, true)) {
                    // 服務的失敗圖：不存檔，當成失敗的候選（capture 會接著試網站圖示）
                    return ['ok' => false, 'name' => '', 'reason' => 'shot_failed', 'tries' => $tries];
                }
                return self::storeImage($r['body']) + ['tries' => $tries];
            }
            if ($r['reason'] === 'shot_pending' && $wait && $retries < self::SHOT_MAX_RETRIES
                && self::$deadline - microtime(true) >= self::SHOT_WAIT + self::SHOT_MIN_REMAIN) {
                // 睡完 4 秒後，下一次請求至少還要有 5 秒可用
                $retries++;
                if (self::$sleeper !== null) {
                    (self::$sleeper)(self::SHOT_WAIT);
                } else {
                    sleep(self::SHOT_WAIT);
                }
                continue;
            }
            return ['ok' => false, 'name' => '', 'reason' => $r['reason'], 'tries' => $tries];
        }
    }

    /** 連結主機是否通過位址檢查（http/https、解析得到位址、且全為公開位址）；補抓截圖前由呼叫端判斷 */
    public static function hostPublic(string $url): bool
    {
        $p = parse_url(trim($url));
        if (!$p || empty($p['host']) || empty($p['scheme']) || !in_array(strtolower($p['scheme']), ['http', 'https'], true)) {
            return false;
        }
        $ips = self::resolveHost(trim($p['host'], '[]'));
        if (!$ips) {
            return false;
        }
        foreach ($ips as $ip) {
            if (!Rules::isPublicIp((string) $ip)) {
                return false;
            }
        }
        return true;
    }

    /** 圖片位元組 → 內容檢查、縮圖、存檔；回傳 ['ok','name','reason'] */
    private static function storeImage(string $bytes): array
    {
        $info = self::detectImage($bytes);
        if ($info === null) {
            return ['ok' => false, 'name' => '', 'reason' => 'not_image'];
        }
        $n = self::normalize($bytes, $info);
        $ext = (string) ($n['ext'] ?? '');
        if ($n['bytes'] === '' || !in_array($ext, ['jpg', 'png', 'gif', 'webp', 'ico'], true)) {
            return ['ok' => false, 'name' => '', 'reason' => 'not_image'];
        }
        if (!Storage::ensureThumbDir()) {
            return ['ok' => false, 'name' => '', 'reason' => 'write_failed'];
        }
        $name = Rules::newStoredName($ext);
        if (@file_put_contents(Storage::thumbDir() . '/' . $name, $n['bytes']) === false) {
            return ['ok' => false, 'name' => '', 'reason' => 'write_failed'];
        }
        return ['ok' => true, 'name' => $name, 'reason' => ''];
    }

    /**
     * 取一個網址（含手動轉址，每一跳都檢查位址）。
     * 回傳 ['ok'=>bool,'reason'=>string,'body'=>string]，成功時另有 'final_url'（最後實際取得內容的網址）；ok 表示最終 2xx 且沒超量／逾時。
     * 頁面（maxBytes=MAX_HTML）超量只截斷不算失敗；其他超量算 too_large。
     */
    private static function get(string $url, int $maxBytes): array
    {
        $bad = static function (string $r): array {
            return ['ok' => false, 'reason' => $r, 'body' => ''];
        };
        $isPage = $maxBytes === self::MAX_HTML;
        $cur = $url;
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $remain = self::$deadline - microtime(true);
            if ($remain <= 0) {
                return $bad('timeout');
            }
            $p = parse_url($cur);
            if (!$p || empty($p['host']) || empty($p['scheme'])
                || !in_array(strtolower($p['scheme']), ['http', 'https'], true)) {
                return $bad('blocked_address');
            }
            $host = trim($p['host'], '[]');
            $ips = self::resolveHost($host);
            if (!$ips) {
                return $bad('blocked_address');
            }
            foreach ($ips as $ip) {
                if (!Rules::isPublicIp((string) $ip)) {
                    return $bad('blocked_address');
                }
            }
            $scheme = strtolower($p['scheme']);
            $port = isset($p['port']) ? (int) $p['port'] : 0;
            $hostHeader = (strpos($host, ':') !== false ? '[' . $host . ']' : $host)
                . ($port && $port !== ($scheme === 'https' ? 443 : 80) ? ':' . $port : '');
            $pinned = (string) reset($ips);
            $connect = $scheme . '://' . (strpos($pinned, ':') !== false ? '[' . $pinned . ']' : $pinned)
                . ($port ? ':' . $port : '')
                . (($p['path'] ?? '') !== '' ? $p['path'] : '/')
                . (isset($p['query']) ? '?' . $p['query'] : '');

            $fetch = self::$fetcher ?? [self::class, 'fetchReal'];
            $timeout = self::$strictTimeout ? min((float) self::REQUEST_TIMEOUT, $remain) : min(self::REQUEST_TIMEOUT, max(1, (int) ceil($remain)));
            $res = $fetch($connect, $pinned, $hostHeader, $maxBytes, $timeout, $host);
            if (!empty($res['timed_out']) || microtime(true) >= self::$deadline) {
                return $bad('timeout');
            }
            $status = (int) ($res['status'] ?? 0);
            if (in_array($status, [301, 302, 303, 307, 308], true)) {
                if ($hop >= self::MAX_REDIRECTS) {
                    return $bad('too_many_redirects');
                }
                $loc = (string) (($res['headers'] ?? [])['location'] ?? '');
                $next = self::resolveUrl($cur, $loc);
                if ($next === '') {
                    return $bad('not_image');
                }
                // mShots 佔位導向：不跟隨（目的網址絕不請求），回「產生中」
                $np = (string) parse_url($next, PHP_URL_PATH);
                if (substr($np, -strlen('/mshots/v1/default')) === '/mshots/v1/default') {
                    return $bad('shot_pending');
                }
                $cur = $next;
                continue;
            }
            if (!empty($res['too_large']) && !$isPage) {
                return $bad('too_large');
            }
            if ($status < 200 || $status > 299) {
                return $bad($isPage ? 'no_candidate' : 'not_image');
            }
            return ['ok' => true, 'reason' => '', 'body' => (string) ($res['body'] ?? ''), 'final_url' => $cur];
        }
        return $bad('too_many_redirects');
    }

    /** 主機名轉位址清單：IP 字面值直接用，否則 A + AAAA；取不到回空陣列 */
    private static function resolveHost(string $host): array
    {
        if ($host === '') {
            return [];
        }
        if (self::$resolver !== null) {
            return array_values(array_filter((array) (self::$resolver)($host), 'is_string'));
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }
        $ips = [];
        $v4 = @gethostbynamel($host);
        if (is_array($v4)) {
            $ips = $v4;
        }
        if (function_exists('dns_get_record')) {
            $v6 = @dns_get_record($host, DNS_AAAA);
            if (is_array($v6)) {
                foreach ($v6 as $r) {
                    if (!empty($r['ipv6'])) {
                        $ips[] = $r['ipv6'];
                    }
                }
            }
        }
        return array_values(array_unique($ips));
    }

    /** 預設實作：PHP 串流連到已檢查的 IP，送原主機的 Host 標頭，不跟轉址 */
    public static function fetchReal(string $connectUrl, string $pinnedIp, string $hostHeader, int $maxBytes, $timeout = 5, string $peerName = ''): array
    {
        $out = ['status' => 0, 'headers' => [], 'body' => '', 'timed_out' => false, 'too_large' => false];
        if ($peerName === '') {
            $peerName = trim(explode(':', $hostHeader)[0], '[]');
        }
        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => "Host: {$hostHeader}\r\nUser-Agent: " . self::USER_AGENT . "\r\nAccept: */*\r\nConnection: close\r\n",
                'follow_location' => 0,
                'max_redirects' => 0,
                'ignore_errors' => true,
                'timeout' => $timeout,
            ],
            'ssl' => [
                'peer_name' => $peerName,
                'verify_peer' => true,
                'verify_peer_name' => true,
                'SNI_enabled' => true,
                'SNI_server_name' => $peerName,
            ],
        ]);
        $start = microtime(true);
        $fp = @fopen($connectUrl, 'rb', false, $ctx);
        if (!$fp) {
            $out['timed_out'] = (microtime(true) - $start) >= $timeout;
            return $out;
        }
        stream_set_timeout($fp, (int) floor($timeout), (int) (fmod((float) $timeout, 1.0) * 1000000));
        $meta = stream_get_meta_data($fp);
        foreach ((array) ($meta['wrapper_data'] ?? []) as $line) {
            if (!is_string($line)) {
                continue;
            }
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $out['status'] = (int) $m[1];
                $out['headers'] = [];
            } elseif (($pos = strpos($line, ':')) !== false) {
                $out['headers'][strtolower(trim(substr($line, 0, $pos)))] = trim(substr($line, $pos + 1));
            }
        }
        $buf = '';
        while (!feof($fp)) {
            $chunk = fread($fp, 8192);
            $m2 = stream_get_meta_data($fp);
            if (!empty($m2['timed_out']) || (microtime(true) - $start) > $timeout) {
                $out['timed_out'] = true;
                break;
            }
            if ($chunk === false || $chunk === '') {
                continue;
            }
            $buf .= $chunk;
            if (strlen($buf) > $maxBytes) {
                $buf = substr($buf, 0, $maxBytes);
                $out['too_large'] = true;
                break;
            }
        }
        fclose($fp);
        $out['body'] = $buf;
        return $out;
    }
}
