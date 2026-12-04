<?php
/**
 * ورودیِ عمومیِ «برنامه‌ی مستقل» یک ماژول: /SLUG (مثلا /hamrahsara) ← app.php?app=SLUG (با .htaccess)
 * ماژولی که پنل/ورود جدا می‌خواهد در module.php می‌نویسد:
 *   'standalone' => ['slug' => 'hamrahsara', 'file' => 'standalone.php']   (ورود = همان login.php ؛ صفحه‌ی ورود جدا ندارد)
 * هیچ کد مخصوص ماژولی در ریشه‌ی پروژه نیست؛ این فایل فقط ماژول را پیدا می‌کند و فایلش را اجرا می‌کند.
 */
require_once __DIR__ . '/inc/core/functions.php';

$slug = (string)($_GET['app'] ?? '');
$standalone = null;
if (preg_match('/^[a-z0-9_\-]+$/', $slug)) {
    foreach (modules_all() as $m) {
        if (!empty($m['standalone']['slug']) && $m['standalone']['slug'] === $slug && preg_match('/^[\w.\-]+$/', (string)($m['standalone']['file'] ?? ''))) {
            $standalone = $m['standalone'] + ['module' => $m['name']];
            break;
        }
    }
}
if (!$standalone || !is_file(MODULE_DIR . '/' . $standalone['module'] . '/' . $standalone['file'])) {
    http_response_code(404);
    die('صفحه پیدا نشد. <a href="dashboard.php">بازگشت</a>');
}
require MODULE_DIR . '/' . $standalone['module'] . '/' . $standalone['file'];
