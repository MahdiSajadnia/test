<?php
/**
 * تغییر سریع یک فیلد «لیست کشویی» از داخل لیست/کارت ماژول (بدون باز کردن فرم ویرایش)
 * ورودی (POST، XHR): m (نام ماژول) ، id ، k (کلید فیلد) ، v (مقدار تازه) ؛ خروجی JSON
 * فقط فیلدهایی که در module.php علامت 'inline' => true دارند و kind=select هستند، و فقط مقدارهای تعریف‌شده‌ی خودِ فیلد پذیرفته می‌شود.
 * دسترسی: ورود + دسترسی کاربر به همان ماژول (modules()).
 */
require_once __DIR__ . '/../inc/core/functions.php';
header('Content-Type: application/json; charset=utf-8');
function il_fail($msg, $code = 400) { http_response_code($code); echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE); exit; }

if (empty($_SESSION['user_id'])) il_fail('نشست شما تمام شده؛ دوباره وارد شوید.', 401);
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest') il_fail('درخواست نامعتبر است.', 403);

$m   = modules()[(string)($_POST['m'] ?? '')] ?? null;
$k   = (string)($_POST['k'] ?? '');
$def = $m['fields'][$k] ?? null;
if (!$m || empty($m['table']) || !$def || empty($def['inline']) || ($def['kind'] ?? '') !== 'select') il_fail('این فیلد قابل تغییر سریع نیست.', 403);

$opts = array_map('strval', array_keys($def['options'] ?? []));
$v = (string)($_POST['v'] ?? '');
if (!in_array($v, $opts, true)) il_fail('مقدار انتخاب‌شده معتبر نیست.');

$tbl = $m['table'];                                   // از کد ماژول می‌آید، نه از کاربر
$st = db()->prepare("SELECT t.*, p.type, p.first_name, p.last_name, p.company_name FROM `$tbl` t JOIN persons p ON p.id = t.person_id WHERE t.id = ?");
$st->execute([(int)($_POST['id'] ?? 0)]);
$row = $st->fetch();
if (!$row) il_fail('مورد پیدا نشد.', 404);

if ((string)$row[$k] !== $v) {
    db()->prepare("UPDATE `$tbl` SET `$k` = ? WHERE id = ?")->execute([$v, (int)$row['id']]);
    $first = array_key_first($m['fields']);
    log_action('تغییر ' . $def['label'] . ' (' . ($m['title'] ?? $m['name']) . ')', log_pairs([
        'شخص' => person_name($row), $m['fields'][$first]['label'] => $row[$first] ?? '', 'شناسه' => (int)$row['id'], $def['label'] => ($row[$k] === '' ? '-' : $row[$k]) . ' ← ' . $v]));
}
echo json_encode(['ok' => true, 'value' => $v], JSON_UNESCAPED_UNICODE);
