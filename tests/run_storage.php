<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
// CLI 測試：php nkfish_tab/tests/run_storage.php
// 測 Storage::ensureDirAt / removeAt（對系統暫存目錄操作，測完刪除）
require __DIR__ . '/../class/Storage.php';

use XoopsModules\Nkfish_tab\Storage;

$pass = 0;
$fail = 0;
function check($name, $expected, $actual)
{
    global $pass, $fail;
    if ($expected === $actual) {
        $pass++;
    } else {
        $fail++;
        echo 'FAIL: ' . $name . ' expected=' . var_export($expected, true) . ' actual=' . var_export($actual, true) . "\n";
    }
}

$base = sys_get_temp_dir() . '/t_' . bin2hex(random_bytes(4));
$root = $base . '/nkfish_tab';

check('first run ok', true, Storage::ensureDirAt($root));
check('files dir exists', true, is_dir($root . '/files'));
check('htaccess denies', true, strpos((string) @file_get_contents($root . '/files/.htaccess'), 'Require all denied') !== false);
check('files index exists', true, is_file($root . '/files/index.html'));
check('root index exists', true, is_file($root . '/index.html'));
file_put_contents($root . '/files/.htaccess', 'custom');
check('second run ok', true, Storage::ensureDirAt($root));
check('existing htaccess kept', 'custom', file_get_contents($root . '/files/.htaccess'));

file_put_contents($root . '/files/a.bin', 'x');
check('third run ok', true, Storage::ensureDirAt($root . '/'));
check('existing file kept', 'x', file_get_contents($root . '/files/a.bin'));

// removeAt 防誤刪：路徑不以 nkfish_tab 結尾就不動
check('removeAt wrong name false', false, Storage::removeAt($base));
check('wrong name dir kept', true, is_dir($root . '/files'));
check('removeAt wrong suffix false', false, Storage::removeAt($root . '_x'));

check('removeAt ok', true, Storage::removeAt($root));
check('root gone', false, file_exists($root));
check('removeAt again ok', true, Storage::removeAt($root));

@rmdir($base);

echo 'pass=' . $pass . ' fail=' . $fail . "\n";
exit($fail > 0 ? 1 : 0);
