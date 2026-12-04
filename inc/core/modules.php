<?php
/**
 * ثبت و شناسایی ماژول‌ها (پوشه‌ی Module، فایل module.php هر ماژول) و هوک‌ها
 * (بخشی از هسته؛ همه‌ی فایل‌های inc/core از inc/core/functions.php بارگذاری می‌شوند.)
 */

/* ======================================================================
 *  ماژول‌ها
 *  هر پوشه داخل Module/ که فایل module.php داشته باشد، خودکار شناخته می‌شود.
 * ====================================================================== */

// دسترسی کاربران به ماژول‌ها: ستون users.modules = فهرست نام ماژول‌های مجاز (با کاما)؛ NULL = همه‌ی ماژول‌ها.
// مدیر همیشه به همه دسترسی دارد. modules() فقط ماژول‌های مجازِ کاربر واردشده را برمی‌گرداند (منو ، پرونده ، داشبورد ، لیست‌ها ، صفحه‌های ماژول)؛
// کارهای سیستمی (ساخت جدول‌ها ، هوک‌ها ، تنظیمات مدیر) از modules_all() استفاده می‌کنند.
function modules()
{
    $all = modules_all();
    if (empty($_SESSION['user_id']) || is_admin()) return $all;
    $allowed = $_SESSION['modules'] ?? null;                   // در require_login از دیتابیس تازه می‌شود
    if ($allowed === null) return $all;
    return array_intersect_key($all, array_flip(array_filter(explode(',', (string)$allowed), 'strlen')));
}

// لیست همه‌ی ماژول‌ها بدون توجه به دسترسی کاربر (فقط یک بار خوانده می‌شود)
function modules_all()
{
    static $list = null;

    if ($list === null) {
        $list = [];
        foreach (glob(MODULE_DIR . '/*/module.php') ?: [] as $file) {
            // پوشه‌ای که نامش با _ یا . شروع شود غیرفعال است (مثل غیرفعال‌کردن افزونه وردپرس): _example ، _old_module
            if (in_array(substr(basename(dirname($file)), 0, 1), ['_', '.'], true)) {
                continue;
            }
            $m = require $file;                       // هر module.php یک آرایه مشخصات برمی‌گرداند
            if (!is_array($m) || empty($m['name']) || (isset($m['enabled']) && !$m['enabled'])) {
                continue;                             // فقط name اجباری است؛ 'enabled' => false هم ماژول را خاموش می‌کند
            }
            $m['dir'] = dirname($file);               // مسیر پوشه ماژول
            $list[$m['name']] = $m;
        }
        // ترتیب منو: به‌طور پیش‌فرض الفبایی (نام پوشه)؛ ماژول با کلید 'menu_before' => 'نام ماژول دیگر' درست قبل از آن ماژول می‌نشیند
        foreach ($list as $name => $m) {
            $tgt = $m['menu_before'] ?? '';
            if ($tgt === '' || !isset($list[$tgt]) || $tgt === $name) continue;
            $moved = [$name => $list[$name]];
            unset($list[$name]);
            $new = [];
            foreach ($list as $k => $v) { if ($k === $tgt) $new += $moved; $new[$k] = $v; }
            $list = $new;
        }
    }
    return $list;
}

// اجرای «هوک» ماژول‌ها: هر ماژول می‌تواند در module.php تابعی با نام هوک بدهد (مثل افزونه‌های وردپرس).
// هوک‌ها: boot (اول هر درخواست) ، head (داخل <head>) ، footer (پایین صفحه) ، dashboard (بالای داشبورد) ،
// log (بعد از ثبت هر لاگ؛ آرگومان‌ها: عملیات، توضیح، نام کاربر)
// ماژولِ «صرفاً قابلیت» می‌تواند هیچ جدول و لیستی نداشته باشد و فقط از همین هوک‌ها استفاده کند.
function module_hook($hook, ...$args)
{
    foreach (modules_all() as $m) {
        if (!empty($m[$hook]) && is_callable($m[$hook])) {
            ($m[$hook])(...$args);
        }
    }
}

// زیرمنوهای تنظیمات (فقط مدیر):  کلید => [عنوان، مسیر فایل]
// تنظیمات همه ماژول‌ها داخل یک زیرمنوی «ماژول‌ها» (با تب‌بندی بین ماژول‌ها) جمع شده‌اند تا منو شلوغ نشود.
function settings_tabs()
{
    $tabs = [
        'general' => ['تنظیمات عمومی',    INC_DIR . '/settings/general.php'],   // اولین زیرمنوی «تنظیمات»
        'users'   => ['کاربران و نقش‌ها', INC_DIR . '/settings/users.php'],
        'style'   => ['استایل',           INC_DIR . '/settings/style.php'],
    ];
    if (settings_modules()) {
        $tabs['modules'] = ['ماژول‌ها', INC_DIR . '/settings/modules.php'];
    }
    $tabs['connectors'] = ['اتصال‌دهنده', INC_DIR . '/settings/connectors.php'];   // همه‌ی API ها: پیامک ، تلگرام ، روبیکا ، بله ، هوش مصنوعی
    $tabs['security'] = ['امنیت', INC_DIR . '/settings/security.php'];     // پشتیبان‌گیری/بازیابی و ابزارهای امنیتی
    $tabs['system'] = ['بررسی سیستم', INC_DIR . '/settings/system.php'];
    $tabs['logs'] = ['لاگ فعالیت‌ها', INC_DIR . '/settings/logs.php'];
    return $tabs;
}

// ماژول‌هایی که تنظیمات دارند (کلید settings در module.php):  نام ماژول => [عنوان، مسیر فایل]
function settings_modules()
{
    $out = [];
    foreach (modules_all() as $m) {
        if (!empty($m['settings'])) {
            $out[$m['name']] = [$m['title'] ?? $m['name'], $m['dir'] . '/' . $m['settings']];
        }
    }
    return $out;
}

// تب فعال تنظیمات از آدرس: ['tab' => ..., 'mod' => ...]
// آدرس‌های ماژول‌ها (settings.php?tab=نام_ماژول) که ماژول‌ها بعد از ذخیره به آن ریدایرکت می‌کنند،
// خودکار به تب «ماژول‌ها» با همان ماژول فعال تبدیل می‌شوند.
function settings_current()
{
    $tab = (string)($_GET['tab'] ?? 'users');
    $mod = (string)($_GET['mod'] ?? '');
    $mods = settings_modules();
    if (isset($mods[$tab])) {
        $mod = $tab;
        $tab = 'modules';
    }
    if ($tab === 'modules' && !isset($mods[$mod])) {
        $mod = (string)array_key_first($mods);
    }
    if (!isset(settings_tabs()[$tab])) {
        $tab = 'users';
    }
    return ['tab' => $tab, 'mod' => $mod];
}

// اجرای یک فایل و برگرداندن خروجی آن به‌صورت متن (برای تب‌ها و بخش‌های ماژول)
// چون خروجی ذخیره می‌شود، فایل می‌تواند قبل از نمایش صفحه ریدایرکت هم بکند.
function render_file($file, array $vars = [])
{
    extract($vars);
    ob_start();
    include $file;
    return ob_get_clean();
}
