<?php
/**
 * نام و هدر فایل‌های دانلودی (dl_name ، dl_header)
 * (بخشی از هسته؛ همه‌ی فایل‌های inc/core از inc/core/functions.php بارگذاری می‌شوند.)
 */

/* ---------------------------------------------------------------------
 *  نام فایل‌های دانلودی: نام باید به محتوای فایل مربوط باشد (نه کد انگلیسی بی‌معنی)
 *  dl_name(['نامه خارجه', '1405/001', 'موضوع'], 'docx')  ←  «نامه خارجه - 1405-001 - موضوع.docx»
 *  dl_header($نام, $inline)  ←  هدر Content-Disposition با نام فارسی (UTF-8) و نسخه‌ی ASCII برای مرورگرهای قدیمی
 * ------------------------------------------------------------------- */
function dl_name(array $parts, $ext = '')
{
    $out = [];
    foreach ($parts as $p) {
        $p = str_replace('/', '-', trim((string)$p));
        $p = trim(preg_replace('/\s+/u', ' ', preg_replace('/[\x00-\x1F\x7F\\\\:*?"<>|]+/u', '', $p)));
        if ($p !== '') $out[] = $p;
    }
    $n = trim(mb_substr(implode(' - ', $out), 0, 110));
    if ($n === '') $n = 'file';
    $ext = ltrim((string)$ext, '.');
    return $ext !== '' ? $n . '.' . $ext : $n;
}
// تاریخ امروز شمسی برای نام فایل: 1405-08-16
function dl_today()
{
    return str_replace('/', '-', to_jalali(date('Y-m-d')));
}
function dl_header($name, $inline = false)
{
    $ext   = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $ascii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name);
    if (!preg_match('/[A-Za-z0-9]/', pathinfo($ascii, PATHINFO_FILENAME)) || strtolower(pathinfo($ascii, PATHINFO_EXTENSION)) !== $ext) $ascii = 'download' . ($ext !== '' ? '.' . $ext : '');
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name));
}
