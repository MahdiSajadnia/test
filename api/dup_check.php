<?php
/**
 * بررسی تکراری‌بودن کد ملی / شماره (AJAX، JSON) — از پاپ‌آپ پرونده (person_picker.php) صدا زده می‌شود.
 *
 *   dup_check.php?kind=code&value=1234567890&id=5     کد ملی / شناسه ملی
 *   dup_check.php?kind=phone&value=09121234567&id=5   شماره
 *
 * id = پرونده‌ای که در حال ویرایش است (از نتیجه حذف می‌شود؛ برای پرونده جدید 0).
 * خروجی: {"dup":false}  یا  {"dup":true,"matches":[{"id":3,"name":"..."}, ...تا ۱۰ مورد],"more":0}
 *
 * مقایسه شماره: اگر ۱۰ رقم یا بیشتر باشد فقط ۱۰ رقم آخر مقایسه می‌شود
 * (09121234567 = +989121234567 = 9121234567)؛ شماره‌های کوتاه‌تر دقیقا برابر باشند.
 */
require_once __DIR__ . '/../inc/core/functions.php';
require_login();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$kind  = $_GET['kind'] ?? '';
$id    = (int)($_GET['id'] ?? 0);
$value = trim((string)($_GET['value'] ?? ''));
$rows  = [];

if ($kind === 'code') {
    $v = fa_to_en($value);
    if (preg_match('/^\d{10,11}$/', $v)) {
        $st = db()->prepare("SELECT p.id, p.type, p.first_name, p.last_name, p.company_name,
                (SELECT number FROM person_phones WHERE person_id = p.id ORDER BY id LIMIT 1) AS phone
            FROM persons p
            WHERE p.national_code = ? AND p.id <> ? ORDER BY p.id LIMIT 11");
        $st->execute([$v, $id]);
        $rows = $st->fetchAll();
    }
} elseif ($kind === 'phone') {
    $c = clean_phone($value);
    if ($c !== false) {
        $digits = ltrim($c, '+');
        if (strlen($digits) >= 10) {
            $st = db()->prepare("SELECT DISTINCT p.id, p.type, p.first_name, p.last_name, p.company_name,
                    (SELECT number FROM person_phones WHERE person_id = p.id ORDER BY id LIMIT 1) AS phone
                FROM person_phones ph JOIN persons p ON p.id = ph.person_id
                WHERE p.id <> ? AND CHAR_LENGTH(REPLACE(ph.number, '+', '')) >= 10
                  AND RIGHT(REPLACE(ph.number, '+', ''), 10) = ? ORDER BY p.id LIMIT 11");
            $st->execute([$id, substr($digits, -10)]);
        } else {
            $st = db()->prepare("SELECT DISTINCT p.id, p.type, p.first_name, p.last_name, p.company_name,
                    (SELECT number FROM person_phones WHERE person_id = p.id ORDER BY id LIMIT 1) AS phone
                FROM person_phones ph JOIN persons p ON p.id = ph.person_id
                WHERE p.id <> ? AND ph.number = ? ORDER BY p.id LIMIT 11");
            $st->execute([$id, $c]);
        }
        $rows = $st->fetchAll();
    }
}

$out = ['dup' => false];
if ($rows) {
    // همه پرونده‌های تکراری (تا ۱۰ مورد) برگردانده می‌شود تا برای هر کدام دکمه‌ی انتخاب نمایش داده شود
    $out = ['dup' => true, 'matches' => [], 'more' => max(0, count($rows) - 10)];
    foreach (array_slice($rows, 0, 10) as $r) {
        $name = person_name($r);
        $out['matches'][] = [
            'id'    => (int)$r['id'],
            'name'  => $name !== '' ? $name : 'بدون نام',
            'phone' => (string)($r['phone'] ?? ''),
        ];
    }
}
echo json_encode($out, JSON_UNESCAPED_UNICODE);
