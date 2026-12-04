<?php
/**
 * نمایش/دانلود امن فایل‌های پیوست ماژول‌ها (پروژه‌ها و برنامه راهبردی):
 *   api/module_file.php?t=project_files|stp_files&id=ID (&dl=1)
 * بررسی دسترسی ماژول مرتبط + ورود کاربر الزامی است.
 */
require_once __DIR__ . '/../inc/core/functions.php';
require_login();
$map = [
    'project_files' => 'projects',
    'stp_files'     => 'strategic_plan',
];
$t = (string)($_GET['t'] ?? '');
$mod = $map[$t] ?? '';
if ($mod === '' || !isset(modules()[$mod])) {
    http_response_code(403);
    die('دسترسی ندارید.');
}
fl_send($t, (int)($_GET['id'] ?? 0));
