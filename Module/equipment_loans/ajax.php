<?php
/**
 * ورودی AJAX فرم «تحویل جدید» (خروجی JSON)
 *   ajax.php?do=reqs&person=ID               درخواست‌های «در انتظار» آن شخص (ماژول متقاضی تجهیزات امانی)
 *   ajax.php?do=info&person=ID               نام پدر / معرف / مدارک تحویل داده شده‌ی ثبت‌شده برای آن شخص
 *   ajax.php?do=due&date=1405/08/12&days=15  موعد بازگشت (شمسی) برای نمایش زنده
 */
require_once __DIR__ . '/../../inc/core/functions.php';
require_login();
if (!isset(modules()['equipment_loans'])) { http_response_code(403); exit('[]'); }       // کاربر به این ماژول دسترسی ندارد
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$do = $_GET['do'] ?? '';
if ($do === 'reqs') {
    $out = [];
    foreach (eql_pending_requests((int)($_GET['person'] ?? 0)) as $r) {
        $out[] = ['id' => (int)$r['id'], 'device' => (string)$r['device'], 'date' => to_jalali($r['requested_at'])];
    }
    echo json_encode($out, JSON_UNESCAPED_UNICODE);
} elseif ($do === 'info') {
    echo json_encode(eql_person_info((int)($_GET['person'] ?? 0)), JSON_UNESCAPED_UNICODE);
} elseif ($do === 'due') {
    $d = trim((string)($_GET['date'] ?? '')) === '' ? date('Y-m-d') : parse_jalali((string)$_GET['date']);
    $n = trim(fa_to_en((string)($_GET['days'] ?? '')));
    echo json_encode(['due' => ($d !== false && ctype_digit($n) && (int)$n >= 1 && (int)$n <= 3650) ? to_jalali(eql_due($d, (int)$n)) : ''], JSON_UNESCAPED_UNICODE);
} else {
    echo '[]';
}
