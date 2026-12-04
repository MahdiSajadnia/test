<?php
/**
 * آپلود لحظه‌ای یک فایل (XHR، خروجی JSON): فایل به‌محض انتخاب در فرم‌ها یا کتابخانه‌ی رسانه آپلود می‌شود.
 * ورودی: file ، title (اختیاری). محافظت: ورود + X-Requested-With.
 */
require_once __DIR__ . '/../inc/core/functions.php';
header('Content-Type: application/json; charset=utf-8');
function mu_out($a, $code = 200) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }
if (empty($_SESSION['user_id'])) mu_out(['ok' => false, 'error' => 'نشست شما تمام شده؛ دوباره وارد شوید.'], 401);
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest') mu_out(['ok' => false, 'error' => 'درخواست نامعتبر است.'], 403);
if (!$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) mu_out(['ok' => false, 'error' => 'حجم فایل بیشتر از حد مجاز سرور است (حداکثر ' . file_size_text(file_max_bytes()) . ').'], 413);
$f = $_FILES['file'] ?? null;
if (!$f || !is_array($f) || is_array($f['name'])) mu_out(['ok' => false, 'error' => 'فایلی انتخاب نشده است.'], 400);
[$row, $err] = media_store_upload($f, $_POST['title'] ?? '');
if (!$row) mu_out(['ok' => false, 'error' => $err], 400);
log_action('آپلود فایل', $row['title']);
mu_out(['ok' => true] + $row);
