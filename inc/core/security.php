<?php
/**
 * امنیت پایه: نمایش خطا، هدرهای امنیتی، سشن، محافظ CSRF (قبل از هر خروجی اجرا می‌شود)
 * (بخشی از هسته؛ همه‌ی فایل‌های inc/core از inc/core/functions.php بارگذاری می‌شوند.)
 */

/* ======================================================================
 *  امنیت پایه (قبل از هر خروجی): نمایش خطا ، هدرهای امنیتی ، سشن ، محافظ CSRF
 * ====================================================================== */

// خطاها فقط در لاگ سرور ثبت می‌شوند و به کاربر نشان داده نمی‌شوند (مسیر فایل‌ها و ساختار دیتابیس لو نرود).
// برای عیب‌یابی در config.php بنویسید: define('APP_DEBUG', true);
ini_set('display_errors', (defined('APP_DEBUG') && APP_DEBUG) ? '1' : '0');
ini_set('log_errors', '1');

$GLOBALS['_https'] = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['SERVER_PORT'] ?? '') == 443;

if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');                                  // جلوگیری از قرار گرفتن سایت داخل iframe سایت‌های دیگر
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(self), geolocation=()');
    header("Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'");
    header('Cache-Control: private, no-store');                              // صفحه‌های حاوی اطلاعات اشخاص در کش مرورگر نمی‌مانند
    if ($GLOBALS['_https']) header('Strict-Transport-Security: max-age=15552000');
}

// سشن: فقط کوکی (نه آدرس)، شناسه‌ی ناشناس پذیرفته نمی‌شود، روی HTTPS فقط با اتصال امن، و بین‌سایتی ارسال نمی‌شود
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => $GLOBALS['_https']]);
session_start();

// محافظ CSRF: هر درخواست POST باید از همین سایت آمده باشد (هدر Origin یا Sec-Fetch-Site یا Referer).
// مرورگرهای امروزی در POST همیشه Origin می‌فرستند؛ فرم سایت دیگر نمی‌تواند چیزی را به‌نام کاربر ثبت یا حذف کند.
// اگر سایت پشت پروکسی با نام میزبان متفاوت است: define('TRUSTED_HOSTS', 'crm.example.com,other.example.com'); در config.php
function csrf_same_origin()
{
    $norm = function ($h) { return preg_replace('/:(80|443)$/', '', strtolower((string)$h)); };
    $hostof = function ($url) use ($norm) {
        $p = parse_url((string)$url);
        return $norm(($p['host'] ?? '') . (isset($p['port']) ? ':' . $p['port'] : ''));
    };
    $allowed = [$norm($_SERVER['HTTP_HOST'] ?? '')];
    if (defined('TRUSTED_HOSTS')) foreach (explode(',', TRUSTED_HOSTS) as $h) if (trim($h) !== '') $allowed[] = $norm(trim($h));

    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '') return $origin !== 'null' && in_array($hostof($origin), $allowed, true);
    $sf = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
    if ($sf !== '') return in_array($sf, ['same-origin', 'none'], true);
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    return $ref !== '' && in_array($hostof($ref), $allowed, true);
}
if (PHP_SAPI !== 'cli' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && !csrf_same_origin()) {
    http_response_code(403);
    die('درخواست نامعتبر (منشأ نامعتبر). صفحه را دوباره باز کنید و از خود سامانه ارسال کنید.');
}
