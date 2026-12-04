<?php
/**
 * ورود، خروج و نقش‌ها
 * (بخشی از هسته؛ همه‌ی فایل‌های inc/core از inc/core/functions.php بارگذاری می‌شوند.)
 */

/* ======================================================================
 *  ورود، خروج و نقش‌ها
 * ====================================================================== */

// نقش‌های سیستم (برای افزودن نقش جدید فقط یک خط اضافه کنید)
function roles()
{
    return ['admin' => 'مدیر', 'user' => 'کاربر'];
}

// مدت بی‌کاری تا خروج خودکار (دقیقه): تنظیمات ← امنیت (کلید security.idle_min) ؛ اگر نبود SESSION_IDLE_MIN در config.php ؛ وگرنه 480
function idle_minutes()
{
    $v = (int)setting('security.idle_min', 0);
    if ($v >= 5 && $v <= 1440) return $v;
    return defined('SESSION_IDLE_MIN') ? max(5, (int)SESSION_IDLE_MIN) : 480;
}

// در ابتدای هر صفحه محافظت‌شده صدا بزنید.
// هر بار نقش و فعال‌بودن کاربر از دیتابیس خوانده می‌شود (تغییر نقش یا غیرفعال‌سازی فوری اعمال می‌شود).
function require_login()
{
    if (empty($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }

    // خروج خودکار بعد از مدت بی‌کاری (پیش‌فرض ۸ ساعت؛ در config.php: define('SESSION_IDLE_MIN', 120);)
    $idle = idle_minutes() * 60;
    if (isset($_SESSION['last_seen']) && time() - (int)$_SESSION['last_seen'] > $idle) {
        session_unset();
        session_destroy();
        header('Location: login.php');
        exit;
    }
    $_SESSION['last_seen'] = time();

    $stmt = db()->prepare("SELECT username, full_name, role, is_active, modules FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $u = $stmt->fetch();

    if (!$u || !$u['is_active']) {
        session_destroy();
        header('Location: login.php');
        exit;
    }

    $_SESSION['user'] = $u['full_name'] ?: $u['username'];
    $_SESSION['role'] = $u['role'];
    $_SESSION['modules'] = $u['modules'];                          // NULL = همه‌ی ماژول‌ها
    $_SESSION['home_app'] = user_home_app($u['role'], $u['modules']);
    confined_guard();
}

// «کاربر محدود به برنامه‌ی مستقل»: غیرمدیری که همه‌ی ماژول‌هایش `standalone` دارند (مثل مسئول همراه‌سرا) ← slug آن برنامه؛ وگرنه ''
// این‌ها از هر ورودی (حتی صفحه‌ی ورود عمومی) فقط به پنل ماژول خودشان می‌روند و پنل اصلی را نمی‌بینند.
function user_home_app($role, $modules)
{
    if ($role === 'admin' || $modules === null) return '';
    $names = array_filter(explode(',', (string)$modules), 'strlen');
    if (!$names) return '';
    $all = modules_all(); $slug = '';
    foreach ($names as $n) {
        if (empty($all[$n]['standalone']['slug'])) return '';
        if ($slug === '') $slug = $all[$n]['standalone']['slug'];
    }
    return $slug;
}
function is_confined()
{
    return !empty($_SESSION['home_app']);
}
// نگهبان مرکزی (در require_login ، پس برای همه‌ی صفحه‌ها و APIها): کاربر محدود جز app.php و چند API لازم برای انتخاب شخص، به‌جای دیگری نمی‌رود
function confined_guard()
{
    if (empty($_SESSION['home_app'])) return;
    $sn = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $base = basename($sn);
    if (strpos($sn, '/api/') !== false) {
        if (in_array($base, ['search.php', 'person_quick.php', 'dup_check.php'], true)) return;     // کادر «انتخاب شخص» (تحویل‌گیرنده)
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'دسترسی مجاز نیست.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($base === 'app.php') return;
    header('Location: ' . $_SESSION['home_app']);
    exit;
}

// آیا کاربر فعلی مدیر است؟
function is_admin()
{
    return ($_SESSION['role'] ?? '') === 'admin';
}

// صفحه‌هایی که فقط مدیر می‌بیند
function require_admin()
{
    require_login();
    if (!is_admin()) {
        http_response_code(403);
        die('این بخش فقط برای مدیر است. <a href="dashboard.php">بازگشت</a>');
    }
}
