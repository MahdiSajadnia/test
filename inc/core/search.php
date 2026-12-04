<?php
/**
 * جستجوی حرفه‌ای اشخاص
 * (بخشی از هسته؛ همه‌ی فایل‌های inc/core از inc/core/functions.php بارگذاری می‌شوند.)
 */

/* ======================================================================
 *  جستجوی حرفه‌ای اشخاص
 *  روش کار: برای هر شخص یک «متن جستجو» نرمال‌شده در ستون search_text ذخیره می‌شود
 *  (نام، نام خانوادگی، شرکت، کد ملی، همه شماره‌ها). جستجو روی همین ستون انجام می‌شود.
 * ====================================================================== */

// نرمال‌سازی متن فارسی: ی/ي ، ک/ك ، آ/ا/أ/إ ، اعراب ، کشیده ، نیم‌فاصله ، اعداد فارسی ، حروف بزرگ و کوچک
function normalize_fa($s)
{
    $s = fa_to_en((string)$s);
    $s = strtr($s, [
        'ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک', 'ة' => 'ه', 'ۀ' => 'ه',
        'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا',
        'ئ' => 'ی', 'ؤ' => 'و',                      // رضائی = رضایی
        'ـ' => '',                                  // کشیده
        "\u{200C}" => ' ',                          // نیم‌فاصله
        "\u{200E}" => '', "\u{200F}" => '',         // علامت‌های جهت
    ]);
    $s = preg_replace('/[\x{064B}-\x{065F}\x{0670}]/u', '', $s);   // اعراب
    $s = mb_strtolower($s, 'UTF-8');
    return trim(preg_replace('/\s+/u', ' ', $s));
}

// ساخت دوباره متن جستجوی یک شخص؛ بعد از هر تغییر در مشخصات یا شماره‌ها صدا زده شود
function update_search_text($id, $pdo = null)
{
    $pdo = $pdo ?: db();

    $stmt = $pdo->prepare("SELECT * FROM persons WHERE id = ?");
    $stmt->execute([$id]);
    $p = $stmt->fetch();
    if (!$p) return;

    $stmt = $pdo->prepare("SELECT number FROM person_phones WHERE person_id = ?");
    $stmt->execute([$id]);
    $phones = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $raw_name = ($p['type'] ?? 'real') === 'legal'
        ? (string)($p['company_name'] ?? '')
        : trim((string)($p['first_name'] ?? '') . ' ' . (string)($p['last_name'] ?? ''));
    $norm_name = mb_substr(normalize_fa($raw_name), 0, 250, 'UTF-8');

    $parts = [
        ($p['type'] ?? 'real') === 'legal' ? 'حقوقی' : 'حقیقی',
        (string)($p['first_name'] ?? ''),
        (string)($p['last_name'] ?? ''),
        (string)($p['company_name'] ?? ''),
        (string)($p['father_name'] ?? ''),
        (string)($p['national_code'] ?? ''),
        str_replace('|', ' ', (string)($p['category'] ?? '')),
        (string)($p['address'] ?? ''),
        (string)($p['bio'] ?? ''),
        (string)($p['notes'] ?? ''),
        (string)($p['loan_referrer'] ?? ''),
        (string)($p['loan_documents'] ?? ''),
        !empty($p['birth_date']) ? to_jalali($p['birth_date']) : '',
    ];
    $parts = array_merge($parts, $phones);
    $full = mb_substr(normalize_fa(implode(' ', $parts)), 0, 12000, 'UTF-8');
    $pdo->prepare("UPDATE persons SET search_text = ?, norm_name = ? WHERE id = ?")
        ->execute([$full, $norm_name, $id]);
}

// ساخت شرط جستجو (جدول persons باید با نام مستعار p در کوئری باشد)
//  - چند کلمه: همه کلمه‌ها باید پیدا شوند (به هر ترتیبی)
//  - مرتب‌سازی: اول نتایجی که با عبارت جستجو شروع می‌شوند، بعد نتایجی که یک کلمه‌شان با آن شروع می‌شود
// خروجی: where (شرط)، params (پارامتر شرط)، order (مرتب‌سازی)، order_params (پارامتر مرتب‌سازی)
// $module (اختیاری): آرایه مشخصات یک ماژول که کلیدهای table و search (لیست ستون‌های متنی) دارد؛
//   در این حالت هر کلمه علاوه بر مشخصات شخص، در فیلدهای رکوردهای همان ماژول هم جستجو می‌شود.
function person_search($q, $module = null)
{
    $q = normalize_fa($q);
    if ($q === '') {
        return ['where' => '1', 'params' => [], 'order' => 'p.id DESC', 'order_params' => []];
    }

    // خنثی‌کردن کاراکترهای خاص LIKE
    $esc = function ($s) {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $s);
    };

    // متن ترکیبی فیلدهای ماژول (نام جدول و ستون‌ها از کد ماژول می‌آیند؛ فقط برای اطمینان بررسی می‌شوند).
    // ی/ک عربی در همان SQL به فارسی تبدیل می‌شود تا با متن نرمال‌شده جستجو بخواند.
    $mtext = null;
    if ($module && !empty($module['table']) && !empty($module['search'])
        && preg_match('/^\w+$/', $module['table']) && !preg_grep('/\W/', $module['search'])) {
        $cols  = implode(', ', array_map(function ($c) { return "mm.`$c`"; }, $module['search']));
        $mtext = "REPLACE(REPLACE(CONCAT_WS(' ', $cols), 'ي', 'ی'), 'ك', 'ک')";
    }

    $tokens = array_slice(explode(' ', $q), 0, 6);     // حداکثر ۶ کلمه
    $where = [];
    $params = [];
    foreach ($tokens as $i => $t) {
        $like = '%' . $esc($t) . '%';
        $params["t$i"] = $like;
        if ($mtext) {
            // هر کلمه: یا در مشخصات شخص باشد یا در یکی از رکوردهای ماژول (نام پارامتر تکراری نمی‌شود)
            $where[] = "(p.search_text LIKE :t$i OR EXISTS (SELECT 1 FROM `{$module['table']}` mm
                         WHERE mm.person_id = p.id AND $mtext LIKE :m$i))";
            $params["m$i"] = $like;
        } else {
            $where[] = "p.search_text LIKE :t$i";
        }
        // کلمه‌ی عددی (شماره موبایل / کد ملی): شماره‌ها در دیتابیس با فرمت‌های مختلف ذخیره شده‌اند
        // (09121234567 ، +989121234567 ، 9121234567)؛ پس اگر کاربر «0912...» نوشت، با «912...» (بدون صفر و +98) هم پیدا شود.
        $digits = ltrim($t, '+');
        if (preg_match('/^\d{3,}$/', $digits) && ltrim($digits, '0') !== '') {
            $core = ltrim($digits, '0');
            if (strpos($core, '98') === 0 && strlen($core) >= 11) $core = substr($core, 2);     // 98912... یا 0098912...
            $params["ph$i"] = '%' . $esc($core) . '%';
            $last = count($where) - 1;
            $where[$last] = '(' . $where[$last] . " OR EXISTS (SELECT 1 FROM person_phones pp
                                WHERE pp.person_id = p.id AND REPLACE(pp.number, '+', '') LIKE :ph$i))";
        }
    }

    return [
        'where'        => '(' . implode(' AND ', $where) . ')',
        'params'       => $params,
        'order'        => "CASE WHEN p.search_text LIKE :r0 THEN 0 WHEN p.search_text LIKE :r1 THEN 1 ELSE 2 END, p.id DESC",
        'order_params' => ['r0' => $esc($q) . '%', 'r1' => '% ' . $esc($tokens[0]) . '%'],
    ];
}
