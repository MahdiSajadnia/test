<?php
/** ویرایش عنوان / حذف فایل کتابخانه (XHR، JSON). op=title|delete ، src ، id ، title */
require_once __DIR__ . '/../inc/core/functions.php';
header('Content-Type: application/json; charset=utf-8');
function ms_out($a, $code = 200) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }
if (empty($_SESSION['user_id'])) ms_out(['ok' => false, 'error' => 'نشست شما تمام شده؛ دوباره وارد شوید.'], 401);
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest') ms_out(['ok' => false, 'error' => 'درخواست نامعتبر است.'], 403);
media_ensure();
$src = (string)($_POST['src'] ?? 'media'); $id = (int)($_POST['id'] ?? 0); $op = (string)($_POST['op'] ?? '');
$f = media_find($src, $id);
if (!$f) ms_out(['ok' => false, 'error' => 'فایل پیدا نشد.'], 404);
if ($op === 'title') {
    $t = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($_POST['title'] ?? ''))), 0, 150);
    if ($t === '') ms_out(['ok' => false, 'error' => 'عنوان نمی‌تواند خالی باشد.'], 400);
    db()->prepare("UPDATE `$src` SET title = ? WHERE id = ?")->execute([$t, $id]);
    log_action('تغییر عنوان فایل', ($f['title'] ?? '') . ' ← ' . $t);
    ms_out(['ok' => true, 'title' => $t]);
}
if ($op === 'delete') {
    // هر فایلِ کتابخانه (آزاد یا پیوستِ پرونده/اموال/مکاتبات) قابل حذف است؛ مدیر همه را، کاربر عادی فقط فایلی که خودش آپلود کرده
    if (!is_admin() && (int)$f['created_by'] !== me_id()) ms_out(['ok' => false, 'error' => 'اجازه‌ی حذف این فایل را ندارید.'], 403);
    db()->prepare("DELETE FROM `$src` WHERE id = ?")->execute([$id]);      // $src را media_find لیست‌سفید کرده است
    file_unlink($f['stored_name']);
    log_action('حذف فایل', $f['original_name'] . ($src !== 'media' ? ' (پیوست ' . $src . ')' : ''));
    ms_out(['ok' => true]);
}
ms_out(['ok' => false, 'error' => 'درخواست نامعتبر است.'], 400);
