<?php
/**
 * زیرمنوی «بررسی سیستم» (فقط مدیر): نسخه و آمادگی سرور برای آپلود فایل
 */
$ok = function ($v) { return $v ? '<span class="ok">✔ سالم</span>' : '<span class="error">✘ مشکل</span>'; };
$dir = rtrim(UPLOAD_DIR, '/\\');
$has_table = false;
try { db()->query("SELECT 1 FROM person_files LIMIT 1"); $has_table = true; } catch (Exception $ex) {}
$rows = [
    ['نسخه برنامه', e(APP_VERSION), true],
    ['نسخه PHP', e(PHP_VERSION), version_compare(PHP_VERSION, '7.2', '>=')],
    ['افزونه fileinfo (تشخیص نوع واقعی فایل)', class_exists('finfo') ? 'فعال' : 'غیرفعال — آپلود کار نمی‌کند', class_exists('finfo')],
    ['افزونه zip (بررسی docx/xlsx)', class_exists('ZipArchive') ? 'فعال' : 'غیرفعال (اختیاری)', true],
    ['جدول person_files', $has_table ? 'موجود' : 'ساخته نشده', $has_table],
    ['پوشه ذخیره فایل', e($dir) . (is_dir($dir) ? '' : ' (وجود ندارد؛ هنگام اولین آپلود ساخته می‌شود)'), is_dir($dir) ? is_writable($dir) : is_writable(dirname($dir))],
    ['file_uploads در php.ini', ini_get('file_uploads') ? 'روشن' : 'خاموش — آپلود کار نمی‌کند', (bool)ini_get('file_uploads')],
    ['حداکثر حجم مؤثر هر فایل', e(file_size_text(file_max_bytes())) . ' (upload_max_filesize=' . e(ini_get('upload_max_filesize')) . ' ، post_max_size=' . e(ini_get('post_max_size')) . ' ، تنظیم برنامه=' . upload_max_mb() . ' مگابایت)', true],
    ['فرمت‌های مجاز', e(implode('، ', file_allowed_exts())), true],
];
?>
<div class="box wide">
    <table>
        <?php foreach ($rows as $r): ?>
            <tr><td><?= $r[0] ?></td><td><?= $r[1] ?></td><td><?= $ok($r[2]) ?></td></tr>
        <?php endforeach; ?>
    </table>
    <p class="muted">اگر «نسخه برنامه» اینجا با نسخه‌ی آخرین بسته‌ای که نصب کرده‌اید یکی نیست، فایل‌های جدید روی سرور جایگزین نشده‌اند (یا پوشه دیگری باز است).</p>
</div>
