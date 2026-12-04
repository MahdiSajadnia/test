<?php
/**
 * تنظیمات (فقط مدیر)
 * زیرمنوها (در منوی کناری): کاربران و نقش‌ها | تنظیمات عمومی | ماژول‌ها (تب‌بندی‌شده، یک تب برای هر ماژول) | بررسی سیستم | لاگ
 */
require_once __DIR__ . '/inc/core/functions.php';
require_admin();                                   // کاربر غیرمدیر اجازه ورود ندارد

// زیرمنوهای تنظیمات (کاربران، عمومی، یکی برای هر ماژول، لاگ) در منوی کناری هستند؛ لیستشان: settings_tabs()
$tabs = settings_tabs();

$cur = settings_current();                 // آدرس‌های قدیمی tab=نام_ماژول به تب «ماژول‌ها» تبدیل می‌شوند
$tab = $cur['tab'];

// محتوای تب فعال (قبل از نمایش صفحه ساخته می‌شود تا ریدایرکت‌ها کار کنند)
$content = render_file($tabs[$tab][1], ['tab' => $tab]);

$page_title = 'تنظیمات';
require __DIR__ . '/inc/ui/header.php';
?>

<h2>تنظیمات — <?= e($tabs[$tab][0]) ?></h2>

<?= $content ?>

<?php require __DIR__ . '/inc/ui/footer.php'; ?>
