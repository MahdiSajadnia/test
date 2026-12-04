<?php
/**
 * صفحه یک زیرمنوی اختصاصی ماژول: module_page.php?m=NAME&p=KEY
 * ماژول در module.php کلید pages را دارد:
 *   'pages' => ['test' => ['title' => 'عنوان زیرمنو', 'file' => 'sub_test.php']]
 * فایل داخل پوشه خود ماژول است و فقط محتوای صفحه را چاپ می‌کند (متغیر $module در دسترس است).
 * مسیر فایل از کاربر نمی‌آید؛ فقط کلیدهای ثبت‌شده در module.php پذیرفته می‌شوند.
 */
require_once __DIR__ . '/inc/core/functions.php';
require_login();

$m    = modules()[$_GET['m'] ?? ''] ?? null;
$page = $m['pages'][$_GET['p'] ?? ''] ?? null;
if (!$m || !$page || empty($page['file']) || basename($page['file']) !== $page['file']
    || !is_file($m['dir'] . '/' . $page['file'])) {
    http_response_code(404);
    die('صفحه پیدا نشد. <a href="dashboard.php">بازگشت</a>');
}

// فایل ماژول ممکن است ریدایرکت کند، پس قبل از خروجی HTML اجرا می‌شود
$content = render_file($m['dir'] . '/' . $page['file'], ['module' => $m]);

$page_title = $page['title'] ?? $m['title'] ?? $m['name'];

// حالت پاپ‌آپ (popup=1): فقط محتوا، بدون منو و نوار کناری؛ برای نمایش داخل iframe یک پنجره شناور
if (!empty($_GET['popup'])) {
    echo '<!DOCTYPE html><html lang="fa" dir="rtl" class="side-closed popup"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<title>' . e($page_title) . '</title><link rel="stylesheet" href="assets/css/style.css?v=' . (int)@filemtime(__DIR__ . '/assets/css/style.css') . '">' . (function () { ob_start(); style_theme_tag(); return ob_get_clean(); })() . '</head><body style="padding:14px">'
       . $content . '<script src="assets/js/money.js"></script>' . (cn_assist_profile() !== '' ? '<script src="assets/js/ai-assist.js"></script>' : '') . '</body></html>';
    exit;
}
require __DIR__ . '/inc/ui/header.php';
echo $content;
require __DIR__ . '/inc/ui/footer.php';
