<?php
/**
 * شخصی‌سازی منوی کناری (ترتیب، عنوان، نمایش)
 * (بخشی از هسته؛ همه‌ی فایل‌های inc/core از inc/core/functions.php بارگذاری می‌شوند.)
 */

/* ---------------------------------------------------------------------
 *  شخصی‌سازی منوی کناری: ترتیب، عنوان و نمایش هر گروه (تنظیمات ← تنظیمات عمومی ← «مدیریت منو»)
 *  ذخیره در تنظیم menu.layout به شکل JSON: [{"key":"persons","title":"مراجعین","show":1}, ...]
 *  کلید گروه‌ها: dashboard ، persons ، <نام هر ماژول> ، settings (تنظیمات هرگز پنهان نمی‌شود تا مدیر قفل نشود)
 * ------------------------------------------------------------------- */
function menu_default_groups()
{
    $g = ['dashboard' => 'داشبورد', 'persons' => 'اشخاص', 'media' => 'کتابخانه رسانه'];
    foreach (modules() as $m) $g[$m['name']] = $m['menu_title'] ?? $m['title'] ?? $m['name'];
    $g['settings'] = 'تنظیمات';
    return $g;
}
function menu_layout()
{
    $j = json_decode((string)setting('menu.layout', ''), true);
    return is_array($j) ? $j : [];
}
// $nav: آرایه‌ی گروه‌ها با کلید 'key'؛ خروجی: همان گروه‌ها با ترتیب/عنوان/نمایش سفارشی
function menu_apply(array $nav)
{
    $lay = menu_layout() ?: [];
    $by = []; foreach ($nav as $g) if (isset($g['key'])) $by[$g['key']] = $g;
    $out = []; $used = [];
    foreach ($lay as $r) {
        $k = (string)($r['key'] ?? '');
        if (!isset($by[$k]) || isset($used[$k])) continue;
        $used[$k] = true;
        if (empty($r['show']) && $k !== 'settings') continue;
        $g = $by[$k];
        if (trim((string)($r['title'] ?? '')) !== '') $g['title'] = mb_substr(trim((string)$r['title']), 0, 40);
        $out[] = $g;
    }
    if (!$lay) {                                                           // بدون چیدمان ذخیره‌شده: ترتیب پیش‌فرض
        $rest = [];
        foreach ($by as $k => $g) { if (!empty($g['after'])) $rest[$k] = $g; else $out[] = $g; }
    } else {
        $rest = array_diff_key($by, $used);                                // گروه‌های تازه (ماژول جدید)
    }
    // گروه تازه: بعد از گروهی که ماژول با 'menu_after' خواسته؛ وگرنه درست قبل از «تنظیمات» (نه آخر منو)
    foreach ($rest as $k => $g) {
        $pos = null;
        if (!empty($g['after'])) foreach ($out as $i => $o) if (($o['key'] ?? '') === $g['after']) { $pos = $i + 1; break; }
        if ($pos === null) { $pos = count($out); foreach ($out as $i => $o) if (($o['key'] ?? '') === 'settings') { $pos = $i; break; } }
        array_splice($out, $pos, 0, [$g]);
    }
    return $out;
}

// ترتیب مؤثر ماژول‌ها در منو (همان منطق menu_apply: چیدمان ذخیره‌شده، menu_after ، پیش‌فرض) ← [نام ماژول => جایگاه]
// کارت‌های داشبورد با همین ترتیب چیده می‌شوند؛ ماژولِ مخفی‌شده از منو جایگاه ندارد (آخر می‌آید).
function menu_module_order()
{
    $nav = [['key' => 'dashboard'], ['key' => 'persons'], ['key' => 'media']];
    foreach (modules() as $m) $nav[] = ['key' => $m['name'], 'after' => $m['menu_after'] ?? null];
    $nav[] = ['key' => 'settings'];
    $pos = [];
    foreach (menu_apply($nav) as $i => $g) $pos[$g['key']] = $i;
    return $pos;
}

// تعداد لاگ‌های نمایش‌داده‌شده در تب لاگ (از تنظیمات؛ پیش‌فرض ۲۰۰)
function log_limit()
{
    return max(10, min(5000, (int)setting('log_limit', 200)));
}

// «ثبت: نام کاربر» برای زیر هر اطلاعات
function by_text($user_id)
{
    return 'ثبت: ' . who($user_id);
}
