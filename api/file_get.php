<?php
/**
 * نمایش/دانلود یک فایل پیوست: file_get.php?id=ID  (&dl=1 برای دانلود اجباری)
 * فقط کاربر واردشده؛ نوع فایل از فهرست خودمان تعیین می‌شود نه از کاربر.
 * تصویرها داخل مرورگر نشان داده می‌شوند؛ بقیه همیشه دانلود می‌شوند.
 */
require_once __DIR__ . '/../inc/core/functions.php';
require_login();
session_write_close();                    // تا دانلود فایل بزرگ، بقیه صفحه‌های کاربر را قفل نکند

$st = db()->prepare("SELECT * FROM person_files WHERE id = ?");
$st->execute([(int)($_GET['id'] ?? 0)]);
$f = $st->fetch();
$path = $f ? file_path_of($f['stored_name']) : null;
$type = $f ? (file_types()[$f['ext']] ?? null) : null;
if (!$f || !$path || !is_file($path) || !$type) {
    http_response_code(404);
    die('فایل پیدا نشد.');
}

$inline = ($type[0] === 'image') && empty($_GET['dl']);
// نام دانلود: «نام شخص - عنوان فایل.پسوند» (مرتبط با پرونده)؛ اگر عنوان نداشت نام اصلی فایل
$pp = db()->prepare("SELECT type, first_name, last_name, company_name FROM persons WHERE id = ?");
$pp->execute([(int)$f['person_id']]);
$prow = $pp->fetch();
$base = trim((string)$f['title']) !== '' ? $f['title'] : pathinfo((string)$f['original_name'], PATHINFO_FILENAME);
$name = dl_name([$prow ? person_name($prow) : '', $base], $f['ext']);

while (ob_get_level()) ob_end_clean();
header('Content-Type: ' . $type[2]);
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; sandbox");
header('Cache-Control: private, no-store');
header('Content-Length: ' . filesize($path));
dl_header($name, $inline);
readfile($path);
