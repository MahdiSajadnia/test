<?php
/**
 * ذخیره و ویرایش سریع یک شخص (خروجی JSON) — برای پاپ‌آپ یکپارچه‌ی ایجاد و ویرایش شخص
 * (داشبورد، لیست اشخاص، صفحه‌ی پرونده شخص و کادر انتخاب شخص در فرم ماژول‌ها).
 *
 * پاپ‌آپ «همه‌ی فیلدهای پرونده» را دارد (فایل‌های جدید هم بعد از ذخیره با file_upload.php آپلود می‌شوند)،
 * قواعد: شماره‌ها معتبر و بدون تکرار، تاریخ تولد شمسی، دسته‌بندی از لیست تنظیمات،
 * کد ملی تکراری رد می‌شود (در ویرایش فقط در صورت تغییر کد) و اجباری‌بودن فیلدها طبق «تنظیمات عمومی > فیلدها».
 *
 * ورودی (POST): id (اختیاری؛ >0 برای ویرایش)، type, first_name, last_name, birth_date, father_name,
 *               company_name, national_code, category, address, bio, notes, phone_number[]
 * GET ?load=ID ← {ok:true, d:{فیلدها}, phones:[...], files:[...]} برای پر کردن پاپ‌آپ در حالت ویرایش.
 * خروجی: {ok:true, id, name, info}  یا  {ok:false, error, link?}
 */
require_once __DIR__ . '/../inc/core/functions.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// فقط درخواست‌های XHR کاربر واردشده؛ POST (ذخیره) یا GET ?load=ID (خواندن مشخصات برای ویرایش)
$is_load = ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['load']));
$is_xhr  = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
if (empty($_SESSION['user_id']) || !$is_xhr || ($_SERVER['REQUEST_METHOD'] !== 'POST' && !$is_load)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'دسترسی مجاز نیست.'], JSON_UNESCAPED_UNICODE);
    exit;
}
require_login();   // نقش/فعال‌بودن کاربر را هم از دیتابیس تازه می‌کند
// کاربر محدود (مثل مسئول همراه‌سرا) فقط شخص جدید می‌سازد؛ مشخصات اشخاصِ موجود را نمی‌خواند و ویرایش نمی‌کند
if (is_confined() && ($is_load || (int)($_POST['id'] ?? 0) > 0)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'ویرایش پرونده‌ی اشخاص برای این حساب مجاز نیست.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$fail = function ($msg, $link = '', $dup = null) {
    $res = ['ok' => false, 'error' => $msg, 'link' => $link];
    if ($dup) $res['dup'] = $dup;
    echo json_encode($res, JSON_UNESCAPED_UNICODE);
    exit;
};

// ---- خواندن مشخصات یک شخص برای پر کردن پاپ‌آپ ----
if ($is_load) {
    $st = db()->prepare("SELECT * FROM persons WHERE id = ?");
    $st->execute([(int)$_GET['load']]);
    $row = $st->fetch();
    if (!$row) $fail('شخص پیدا نشد.');
    $row['birth_date'] = to_jalali($row['birth_date']);
    $ph = db()->prepare("SELECT number FROM person_phones WHERE person_id = ? ORDER BY id");
    $ph->execute([(int)$row['id']]);
    $fl = db()->prepare("SELECT id, title FROM person_files WHERE person_id = ? ORDER BY id DESC LIMIT 20");
    $fl->execute([(int)$row['id']]);
    $keep = ['type', 'first_name', 'last_name', 'birth_date', 'father_name', 'company_name', 'national_code', 'category', 'address', 'bio', 'notes'];
    $out = [];
    foreach ($keep as $k) $out[$k] = (string)($row[$k] ?? '');
    echo json_encode(['ok' => true, 'd' => $out, 'phones' => $ph->fetchAll(PDO::FETCH_COLUMN), 'files' => $fl->fetchAll()], JSON_UNESCAPED_UNICODE);
    exit;
}

$edit_id = (int)($_POST['id'] ?? 0);           // >0 = ویرایش همان شخص
$stored_cat = '';
$stored_code = '';
if ($edit_id) {
    $st = db()->prepare("SELECT category, national_code FROM persons WHERE id = ?");
    $st->execute([$edit_id]);
    if (($row = $st->fetch()) === false) $fail('شخص پیدا نشد.');
    $stored_cat = (string)($row['category'] ?? '');
    $stored_code = (string)($row['national_code'] ?? '');
}

$type = ($_POST['type'] ?? 'real') === 'legal' ? 'legal' : 'real';
$t = function ($k, $max) { return mb_substr(trim((string)($_POST[$k] ?? '')), 0, $max); };
$d = [
    'type'          => $type,
    'first_name'    => $type === 'real'  ? $t('first_name', 80) : '',
    'last_name'     => $type === 'real'  ? $t('last_name', 80) : '',
    'birth_date'    => $type === 'real'  ? $t('birth_date', 20) : '',
    'father_name'   => $type === 'real'  ? $t('father_name', 100) : '',
    'company_name'  => $type === 'legal' ? $t('company_name', 150) : '',
    'national_code' => fa_to_en($t('national_code', 20)),
    'category'      => (string)cats_store(cats_parse(mb_substr((string)($_POST['category'] ?? ''), 0, 2000))),   // پاپ‌آپ: «الف|ب» ← |الف|ب|
    'address'       => trim((string)($_POST['address'] ?? '')),
    'bio'           => trim((string)($_POST['bio'] ?? '')),
    'notes'         => trim((string)($_POST['notes'] ?? '')),
];

// ---- شماره‌ها: ردیف خالی نادیده گرفته می‌شود؛ نامعتبر یا تکراریِ همین شخص = خطا ----
$valid = [];
foreach ((array)($_POST['phone_number'] ?? []) as $num) {
    $num = trim((string)$num);
    if ($num === '') continue;
    $clean = clean_phone($num);
    if ($clean === false) $fail('شماره «' . $num . '» معتبر نیست.');
    if (in_array(phone_key($clean), array_map('phone_key', $valid), true)) {
        $fail('شماره «' . $num . '» را دو بار وارد کرده‌اید؛ شماره تکراری مجاز نیست.');
    }
    $valid[] = $clean;
}

// ---- تاریخ تولد (فقط حقیقی): شمسی -> میلادی ----
$birth = null;
if ($d['birth_date'] !== '') {
    $birth = parse_jalali($d['birth_date']);
    if ($birth === false) $fail('تاریخ تولد معتبر نیست. نمونه: 1379/03/21');
    if ($birth > date('Y-m-d')) $fail('تاریخ تولد نمی‌تواند در آینده باشد.');
}

// ---- اجباری‌ها (نام‌ها همیشه اجباری‌اند) ----
if ($msg = field_check('general', $d + ['phones' => implode(',', $valid)], $type)) $fail($msg);

// ---- کد ملی: طول و تکراری‌نبودن (در ویرایش فقط اگر کد تغییر کرده باشد) ----
if ($d['national_code'] !== '') {
    $len = $type === 'legal' ? 11 : 10;
    if (!preg_match('/^\d{' . $len . '}$/', $d['national_code'])) {
        $fail(($type === 'legal' ? 'شناسه ملی باید ۱۱' : 'کد ملی باید ۱۰') . ' رقم و فقط عدد باشد.');
    }
    if (!$edit_id || $d['national_code'] !== $stored_code) {
        $dup = db()->prepare("SELECT p.id, p.type, p.first_name, p.last_name, p.company_name,
                (SELECT number FROM person_phones WHERE person_id = p.id ORDER BY id LIMIT 1) AS phone
            FROM persons p WHERE p.national_code = ? AND p.id <> ? LIMIT 1");
        $dup->execute([$d['national_code'], $edit_id]);
        if ($o = $dup->fetch()) {
            $fail('این ' . ($type === 'legal' ? 'شناسه ملی' : 'کد ملی') . ' قبلا برای «' . person_name($o) . '» ثبت شده است.',
                  'person.php?id=' . (int)$o['id'],
                  ['id' => (int)$o['id'], 'name' => person_name($o), 'phone' => (string)($o['phone'] ?? '')]);
        }
    }
}

// ---- دسته‌بندی باید یکی از گزینه‌های «تنظیمات عمومی» باشد ----
if (($ce = cats_validate($d['category'], $stored_cat)) !== '') $fail($ce);
if ($d['category'] === '') $d['category'] = null;

// ---- ذخیره (یا همه یا هیچ) ----
$pdo = db();
try {
    $pdo->beginTransaction();
    if ($edit_id) {
        $id = $edit_id;
        $pdo->prepare("UPDATE persons SET type = ?, first_name = ?, last_name = ?, birth_date = ?, father_name = ?, company_name = ?,
                national_code = ?, category = ?, address = ?, bio = ?, notes = ? WHERE id = ?")
            ->execute([$d['type'], $d['first_name'], $d['last_name'], $birth, $d['father_name'], $d['company_name'],
                       $d['national_code'], $d['category'], $d['address'], $d['bio'], $d['notes'], $id]);
        $pdo->prepare("DELETE FROM person_phones WHERE person_id = ?")->execute([$id]);   // شماره‌ها جایگزین می‌شوند
    } else {
        $pdo->prepare("INSERT INTO persons (type, first_name, last_name, birth_date, father_name, company_name, national_code, category, address, bio, notes, created_by)
                       VALUES (:type, :first_name, :last_name, :birth_date, :father_name, :company_name, :national_code, :category, :address, :bio, :notes, :created_by)")
            ->execute(['type' => $d['type'], 'first_name' => $d['first_name'], 'last_name' => $d['last_name'], 'birth_date' => $birth, 'father_name' => $d['father_name'],
                       'company_name' => $d['company_name'], 'national_code' => $d['national_code'], 'category' => $d['category'],
                       'address' => $d['address'], 'bio' => $d['bio'], 'notes' => $d['notes'], 'created_by' => me_id()]);
        $id = (int)$pdo->lastInsertId();
    }
    $ph = $pdo->prepare("INSERT INTO person_phones (person_id, number) VALUES (?, ?)");
    foreach ($valid as $number) $ph->execute([$id, $number]);
    update_search_text($id, $pdo);                     // تا در جستجوی زنده پیدا شود
    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $fail('ذخیره شخص انجام نشد. دوباره تلاش کنید.');
}
log_action($edit_id ? 'ویرایش پرونده (پاپ‌آپ)' : 'ایجاد پرونده (ذخیره سریع)', log_pairs(['شخص' => person_name($d), 'نوع' => ($d['type'] ?? '') === 'legal' ? 'حقوقی' : 'حقیقی', 'دسته‌بندی' => cats_text($d['category'] ?? '')]));

echo json_encode(['ok' => true, 'id' => $id, 'name' => person_name($d), 'info' => $d['national_code']], JSON_UNESCAPED_UNICODE);
