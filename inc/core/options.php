<?php
/**
 * تنظیمات (ذخیره در جدول settings)
 * (بخشی از هسته؛ همه‌ی فایل‌های inc/core از inc/core/functions.php بارگذاری می‌شوند.)
 */

/* ======================================================================
 *  تنظیمات (ذخیره در جدول settings)
 * ====================================================================== */

// خواندن یک تنظیم؛ اگر ثبت نشده یا خالی بود مقدار پیش‌فرض برمی‌گردد
// کلید تنظیمات ماژول‌ها با نام ماژول شروع شود، مثلا: donations.unit
function setting($key, $default = '')
{
    if (!isset($GLOBALS['_settings'])) {
        $GLOBALS['_settings'] = db()->query("SELECT k, v FROM settings")->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    $v = $GLOBALS['_settings'][$key] ?? '';
    return $v !== '' ? $v : $default;
}

// ذخیره یک تنظیم
function save_setting($key, $value)
{
    db()->prepare("INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)")
        ->execute([$key, $value]);
    unset($GLOBALS['_settings']);              // دفعه بعد دوباره از دیتابیس خوانده شود
}

// کلید مقایسه شماره‌ها: ۱۰ رقم آخر (09121234567 و +989121234567 یکی حساب می‌شوند)؛ شماره کوتاه‌تر عیناً
function phone_key($number)
{
    $d = preg_replace('/\D/', '', (string)$number);
    return strlen($d) >= 10 ? substr($d, -10) : $d;
}

// نام موسسه (اول از تنظیمات عمومی، بعد از config.php)
function org_name()
{
    return setting('org_name', ORG_NAME);
}

// لوگوی موسسه (از «تنظیمات عمومی» آپلود می‌شود؛ در چاپ فرم‌ها می‌آید).
// فایل در پوشه‌ی uploads با نام logo_XXXXXXXXXXXX.ext ذخیره می‌شود و فقط نامش در تنظیمات (کلید org_logo) می‌ماند.
function org_logo_name()
{
    $n = (string)setting('org_logo', '');
    return preg_match('/^logo_[a-f0-9]{12}\.(png|jpg|gif|webp)$/', $n) ? $n : '';
}

// مسیر فایل لوگو روی دیسک؛ null اگر لوگویی انتخاب نشده یا فایل نبود
function org_logo_path()
{
    $n = org_logo_name();
    if ($n === '') return null;
    $p = rtrim(UPLOAD_DIR, '/\\') . '/' . $n;
    return is_file($p) ? $p : null;
}

// لوگو به‌صورت data: URI برای گذاشتن مستقیم در <img> (پوشه‌ی uploads از بیرون قابل دسترسی نیست)؛ '' اگر لوگویی نیست
function org_logo_data_uri()
{
    $p = org_logo_path();
    if ($p === null) return '';
    $mime = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp'][pathinfo($p, PATHINFO_EXTENSION)] ?? 'image/png';
    return 'data:' . $mime . ';base64,' . base64_encode((string)file_get_contents($p));
}

// تعداد اشخاص در هر صفحه لیست
function per_page()
{
    // هر کاربر می‌تواند برای خودش تعداد رکورد هر صفحه را عوض کند (اشخاص ← گزینه‌های صفحه)؛ در همه‌ی لیست‌ها اعمال می‌شود.
    // اگر تنظیم نکرده بود، مقدار عمومی تنظیمات می‌آید.
    $mine = me_id() ? (int)setting('user.' . me_id() . '.per_page', 0) : 0;
    if ($mine >= 5 && $mine <= 200) return $mine;
    return max(5, min(200, (int)setting('per_page', PER_PAGE)));
}
