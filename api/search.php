<?php
/**
 * جستجوی زنده اشخاص (خروجی JSON)
 * از صفحه person.php با جاوااسکریپت صدا زده می‌شود.
 */
require_once __DIR__ . '/../inc/core/functions.php';

header('Content-Type: application/json; charset=utf-8');

// فقط کاربران واردشده
if (empty($_SESSION['user_id'])) {
    http_response_code(403);
    echo '[]';
    exit;
}
require_login();                                // کاربر غیرفعال‌شده/حذف‌شده هم دیگر نتیجه نمی‌گیرد

$q       = trim($_GET['q'] ?? '');
$exclude = (int)($_GET['exclude'] ?? 0);        // خود شخص در نتایج نیاید

// حداقل ۳ حرف
if (mb_strlen(normalize_fa($q), 'UTF-8') < 3) {
    echo '[]';
    exit;
}

$s = person_search($q);

// جستجو بر اساس نام و نام خانوادگی، شماره موبایل و کد ملی (person_search در inc/core/functions.php)
$stmt = db()->prepare("SELECT p.id, p.type, p.first_name, p.last_name, p.company_name, p.national_code, p.father_name,
        (SELECT GROUP_CONCAT(number SEPARATOR '، ') FROM person_phones WHERE person_id = p.id) AS phones
    FROM persons p WHERE p.id != :ex AND {$s['where']}
    ORDER BY {$s['order']} LIMIT 10");
$stmt->execute($s['params'] + $s['order_params'] + ['ex' => $exclude]);

// توضیح زیر نام در لیست: «فرزند ...» ، کد ملی و اولین شماره (تا دو نفر هم‌نام از هم تشخیص داده شوند)
$out = [];
foreach ($stmt->fetchAll() as $p) {
    $info = [];
    if ($p['type'] === 'real' && trim((string)$p['father_name']) !== '') $info[] = 'فرزند ' . $p['father_name'];
    if ($p['national_code'] !== null && $p['national_code'] !== '') $info[] = ($p['type'] === 'legal' ? 'شناسه ملی ' : 'کد ملی ') . $p['national_code'];
    if ($p['phones']) $info[] = explode('، ', $p['phones'])[0];
    $out[] = ['id' => (int)$p['id'], 'name' => person_name($p), 'info' => implode(' — ', $info), 'phone' => $p['phones'] ? explode('، ', $p['phones'])[0] : ''];
}
echo json_encode($out, JSON_UNESCAPED_UNICODE);
