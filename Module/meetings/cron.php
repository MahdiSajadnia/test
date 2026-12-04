<?php
/**
 * اجرای زمان‌بندی‌شده‌ی یادآوری مهلت مصوبات (CLI یا وب با کلید امنیتی)
 *   php Module/meetings/cron.php
 *   .../Module/meetings/cron.php?key=SECRET
 */
require_once dirname(__DIR__, 2) . '/inc/core/functions.php';

if (PHP_SAPI !== 'cli') {
    $key = (string)($_GET['key'] ?? '');
    $expected = mtg_opt('cron_key');
    if ($expected === '' || !hash_equals($expected, $key)) {
        http_response_code(403);
        die('دسترسی غیرمجاز');
    }
    header('Content-Type: text/plain; charset=utf-8');
}

$r = mtg_run_reminders('auto');
if (isset($r['skip'])) {
    echo 'رد شد: ' . $r['skip'] . "\n";
} else {
    echo 'بررسی: ' . $r['checked'] . ' | مشمول امروز: ' . $r['matched'] . ' | ارسال موفق: ' . $r['sent']
       . ' | ناموفق: ' . $r['failed'] . ' | قبلا ارسال‌شده: ' . $r['already'] . ' | بدون موبایل: ' . $r['no_mobile'] . "\n";
}
