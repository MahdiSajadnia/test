<?php
/**
 * ثبت‌کننده و لاگ فعالیت‌ها
 * (بخشی از هسته؛ همه‌ی فایل‌های inc/core از inc/core/functions.php بارگذاری می‌شوند.)
 */

/* ======================================================================
 *  ثبت‌کننده و لاگ فعالیت‌ها
 * ====================================================================== */

// شناسه کاربر واردشده (برای ستون created_by)؛ اگر کسی وارد نشده باشد null
function me_id()
{
    return !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
}

// نام نمایشی کاربر با شناسه (نام کامل، وگرنه نام کاربری). برای null یا کاربر حذف‌شده: «نامشخص»
function who($user_id)
{
    static $names = null;
    if ($names === null) {
        $names = [];
        foreach (db()->query("SELECT id, username, full_name FROM users")->fetchAll() as $u) {
            $names[$u['id']] = $u['full_name'] ?: $u['username'];
        }
    }
    return $names[$user_id] ?? 'نامشخص';
}

// ثبت یک رویداد در لاگ؛ کاربر از سشن گرفته می‌شود. خطای لاگ هرگز نباید کار اصلی را خراب کند.
function log_action($action, $detail = '')
{
    try {
        $uname = me_id() ? who(me_id()) : 'سیستم';
        db()->prepare("INSERT INTO logs (user_id, user_name, action, detail, created_at) VALUES (?, ?, ?, ?, ?)")
            ->execute([me_id(), $uname, $action, mb_substr((string)$detail, 0, 2000), date('Y-m-d H:i:s')]);
        // هوک «log» ماژول‌ها: بعد از ثبت هر لاگ (مثلا ماژول notify آن را به پیام‌رسان‌ها می‌فرستد)
        module_hook('log', (string)$action, mb_substr((string)$detail, 0, 2000), $uname);
    } catch (Throwable $ex) {
        // نادیده گرفته می‌شود
    }
}

// لاگ با جزئیات: «برچسب: مقدار | برچسب: مقدار» (فقط مقدارهای غیرخالی). $pairs = [برچسب => مقدار]
function log_pairs(array $pairs)
{
    $out = [];
    foreach ($pairs as $k => $v) {
        $v = trim(preg_replace('/\s+/u', ' ', (string)$v));
        if ($v !== '') $out[] = $k . ': ' . mb_substr($v, 0, 200);
    }
    return implode(' | ', $out);
}
