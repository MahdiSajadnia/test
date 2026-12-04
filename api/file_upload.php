<?php
/**
 * دریافت فایل پیوست یک شخص (با XHR از person.php؛ خروجی JSON)
 * ورودی (POST چندبخشی): person_id ، title ، file
 * محافظت: نیاز به ورود + هدر X-Requested-With (فرم سایت دیگر نمی‌تواند آن را بفرستد)
 */
require_once __DIR__ . '/../inc/core/functions.php';

header('Content-Type: application/json; charset=utf-8');
function up_fail($msg, $code = 400)
{
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

if (empty($_SESSION['user_id'])) up_fail('نشست شما تمام شده؛ دوباره وارد شوید.', 401);
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest') up_fail('درخواست نامعتبر است.', 403);

// اگر کل درخواست از post_max_size بزرگ‌تر باشد، PHP همه چیز را خالی می‌کند
if (!$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    up_fail('حجم فایل بیشتر از حد مجاز سرور است (حداکثر ' . file_size_text(file_max_bytes()) . ').', 413);
}

$pid = (int)($_POST['person_id'] ?? 0);
$st = db()->prepare("SELECT id, type, first_name, last_name, company_name FROM persons WHERE id = ?");
$st->execute([$pid]);
$person = $st->fetch();
if (!$person) up_fail('پرونده پیدا نشد.', 404);

$f = $_FILES['file'] ?? null;
if (!$f || !is_array($f) || is_array($f['name'])) up_fail('فایلی انتخاب نشده است.');
if ($f['error'] !== UPLOAD_ERR_OK) {
    $msgs = [UPLOAD_ERR_INI_SIZE => 'حجم فایل بیشتر از حد مجاز سرور است.', UPLOAD_ERR_FORM_SIZE => 'حجم فایل زیاد است.',
             UPLOAD_ERR_PARTIAL => 'فایل ناقص دریافت شد؛ دوباره تلاش کنید.', UPLOAD_ERR_NO_FILE => 'فایلی انتخاب نشده است.',
             UPLOAD_ERR_NO_TMP_DIR => 'پوشه موقت سرور موجود نیست.', UPLOAD_ERR_CANT_WRITE => 'ذخیره روی دیسک ممکن نشد.'];
    up_fail($msgs[$f['error']] ?? 'آپلود ناموفق بود.');
}
if (!is_uploaded_file($f['tmp_name'])) up_fail('درخواست نامعتبر است.', 400);

// نام اصلی: فقط بخش نام، بدون مسیر و کاراکتر کنترلی
$orig = preg_replace('/[\x00-\x1F\x7F\\\\\/]+/u', '', basename(str_replace('\\', '/', (string)$f['name'])));
$orig = mb_substr(trim($orig), 0, 200);

$err = file_validate($f['tmp_name'], $orig, (int)$f['size']);
if ($err !== '') up_fail($err);

$ext = file_ext($orig);
$title = trim(preg_replace('/\s+/u', ' ', (string)($_POST['title'] ?? '')));
if ($title === '') $title = mb_substr(pathinfo($orig, PATHINFO_FILENAME), 0, 150);   // بدون عنوان: نام فایل
$title = mb_substr($title, 0, 150);

// پوشه ذخیره
$dir = rtrim(UPLOAD_DIR, '/\\');
if (!is_dir($dir) && !@mkdir($dir, 0750, true)) up_fail('پوشه ذخیره‌سازی ساخته نشد.', 500);

$stored = bin2hex(random_bytes(16));
$dest = file_path_of($stored, true);
if (!move_uploaded_file($f['tmp_name'], $dest)) up_fail('ذخیره فایل ممکن نشد. دسترسی نوشتن پوشه uploads را بررسی کنید.', 500);
@chmod($dest, 0640);

db()->prepare("INSERT INTO person_files (person_id, title, original_name, stored_name, ext, size, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)")
    ->execute([$pid, $title, $orig, $stored, $ext, (int)$f['size'], me_id()]);
log_action('افزودن فایل', person_name($person) . ' - ' . $title);

echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
