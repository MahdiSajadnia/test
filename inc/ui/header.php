<?php
/**
 * هدر مشترک همه صفحه‌های داخلی: به‌جای نوار بالا، «نوار کناری سمت راست» (منو، تاریخ و ساعت، کاربر) با دکمه باز/بسته
 * قبل از include کردن، متغیر $page_title را تعریف کنید.
 * با footer.php جفت است (footer.php تگ‌های باز این فایل را می‌بندد).
 */
$page_title = $page_title ?? 'سامانه';
require_once INC_DIR . '/ui/module_list.php';          // module_has_list() برای ساخت زیرمنوی لیست
$cur_script = basename($_SERVER['SCRIPT_NAME']);
$cur_m = (string)($_GET['m'] ?? '');
$is_tg_room = ($cur_script === 'module_page.php' && $cur_m === 'meeting_room' && ($_GET['p'] ?? '') === 'room' && !empty($_GET['id']));
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#1a2552">
    <title><?= e($page_title) ?> | <?= e(org_name()) ?></title>
    <meta name="color-scheme" content="light dark">
    <script>try{var t=localStorage.getItem("theme");if(t)document.documentElement.dataset.theme=t}catch(e){}</script>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= (int)@filemtime(APP_ROOT . '/assets/css/style.css') ?>">
    <?php style_theme_tag(); ?>
    <?php module_hook('head'); ?>
</head>
<body<?= $is_tg_room ? ' class="mr-room-page"' : '' ?>>
<script>
    // وضعیت نوار کناری (باز/بسته) قبل از رسم صفحه اعمال می‌شود تا پرش نداشته باشد.
    // پیش‌فرض: باز (در موبایل بسته). حالت انتخابی کاربر در مرورگر او ذخیره می‌شود؛ اگر ذخیره‌سازی در دسترس نبود مشکلی نیست.
    (function () {
        var s = null;
        try { s = localStorage.getItem('crm_side'); } catch (e) {}
        // موبایل: همیشه بسته شروع می‌شود (منو روی محتوا می‌آید؛ ذخیره‌ی دسکتاپ اثری ندارد)
        if (window.innerWidth < 900 || s === '0') document.documentElement.className = 'side-closed';
    })();
</script>
<button type="button" id="side-toggle" title="باز/بسته کردن نوار کناری" aria-label="منو">☰</button>
<div id="side-backdrop" title="بستن منو"></div>
<?php
// آیکن‌های خطی (سبک hamrahsara) — بر اساس کلید گروه منو؛ ناشناخته = آیکن عمومی
// آیکن منو: به‌ازای «کلید گروه» (نام ماژول). ماژول می‌تواند با 'icon' => 'نام آیکن داخلی' یا مسیرهای SVG خودش (رشته‌ای که با < شروع شود) آیکن بدهد.
if (!function_exists("nav_icon")) { function nav_icon($k, $custom = null) {
    $p = [
     'dashboard' => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/>',
     'persons'   => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.6-3.6 3.2-5.5 6.5-5.5s5.9 1.9 6.5 5.5"/><path d="M16 4.7a3.5 3.5 0 010 6.6M18 14.8c2 .7 3.2 2.3 3.5 5.2"/>',
     'media'     => '<rect x="3" y="4" width="18" height="16" rx="3"/><circle cx="9" cy="10" r="1.6"/><path d="M21 16l-5-5-8 8"/>',
     'settings'  => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 00.3 1.9l.1.1a2 2 0 11-2.8 2.8l-.1-.1a1.7 1.7 0 00-1.9-.3 1.7 1.7 0 00-1 1.5V21a2 2 0 11-4 0v-.1a1.7 1.7 0 00-1.1-1.5 1.7 1.7 0 00-1.9.3l-.1.1a2 2 0 11-2.8-2.8l.1-.1a1.7 1.7 0 00.3-1.9 1.7 1.7 0 00-1.5-1H3a2 2 0 110-4h.1a1.7 1.7 0 001.5-1.1 1.7 1.7 0 00-.3-1.9l-.1-.1a2 2 0 112.8-2.8l.1.1a1.7 1.7 0 001.9.3h0a1.7 1.7 0 001-1.5V3a2 2 0 114 0v.1a1.7 1.7 0 001 1.5 1.7 1.7 0 001.9-.3l.1-.1a2 2 0 112.8 2.8l-.1.1a1.7 1.7 0 00-.3 1.9v0a1.7 1.7 0 001.5 1H21a2 2 0 110 4h-.1a1.7 1.7 0 00-1.5 1z"/>',
     'hamrahsara' => '<path d="M4 21V6l8-3 8 3v15"/><path d="M2 21h20"/><path d="M9 9h2M13 9h2M9 13h2M13 13h2"/><path d="M10 21v-4h4v4"/>',
     'letters'   => '<rect x="3" y="5" width="18" height="14" rx="3"/><path d="M3.5 7l8.5 6 8.5-6"/>',
     'assets'    => '<path d="M21 8l-9-5-9 5v8l9 5 9-5V8z"/><path d="M3 8l9 5 9-5"/><path d="M12 13v8"/>',
     'bulk_sms'  => '<path d="M21 12a8 8 0 01-11.6 7.1L4 20l1-4.3A8 8 0 1121 12z"/><path d="M8.5 11h.01M12 11h.01M15.5 11h.01"/>',
     'chatbot'   => '<rect x="4" y="8" width="16" height="11" rx="3"/><path d="M12 4v4"/><circle cx="12" cy="3.5" r="1"/><path d="M9 13h.01M15 13h.01"/><path d="M9.5 16.5h5"/>',
     'correspondence' => '<path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8l-5-5z"/><path d="M14 3v5h5"/><path d="M9 13h6M9 17h6"/>',
     'donations' => '<path d="M12 21s-7.5-4.6-9.3-9.2C1.7 8.8 3.4 5.5 6.6 5.5c2 0 3.5 1.2 4.4 2.6.9-1.4 2.4-2.6 4.4-2.6 3.2 0 4.9 3.3 3.9 6.3C19.5 16.4 12 21 12 21z"/>',
     'drug_support' => '<path d="M10.5 20.5a4.95 4.95 0 01-7-7l10-10a4.95 4.95 0 017 7l-10 10z"/><path d="M8.5 8.5l7 7"/>',
     'equipment_loans' => '<path d="M17 2l4 4-4 4"/><path d="M3 11V9a3 3 0 013-3h15"/><path d="M7 22l-4-4 4-4"/><path d="M21 13v2a3 3 0 01-3 3H3"/>',
     'equipment_requests' => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4h6v3H9z"/><path d="M9 12h6M9 16h4"/>',
     'events'    => '<rect x="3" y="5" width="18" height="16" rx="3"/><path d="M3 10h18M8 3v4M16 3v4"/>',
     'greetings' => '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13"/><path d="M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7"/><path d="M7.5 8a2.5 2.5 0 010-5C11 3 12 8 12 8s1-5 4.5-5a2.5 2.5 0 010 5"/>',
     'living_support' => '<path d="M3 10l9-7 9 7v10a1 1 0 01-1 1H4a1 1 0 01-1-1V10z"/><path d="M12 17s-3-1.8-3-4a1.7 1.7 0 013-1 1.7 1.7 0 013 1c0 2.2-3 4-3 4z"/>',
     'meetings'  => '<path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="M9 12l2 2 4-4"/><path d="M9 17h6"/>',
     'worklog'   => '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8l2 2 4-4"/><path d="M8 14h8"/><path d="M8 18h5"/>',
     'notify'    => '<path d="M6 8a6 6 0 0112 0c0 7 3 8 3 8H3s3-1 3-8"/><path d="M10 20a2 2 0 004 0"/>',
     '_'         => '<path d="M12 3l9 5-9 5-9-5 9-5z"/><path d="M3 13l9 5 9-5"/>',
    ];
    if (is_string($custom) && $custom !== '') $d = ($custom[0] === '<') ? $custom : ($p[$custom] ?? ($p[$k] ?? $p['_']));
    else $d = $p[$k] ?? $p['_'];
    return '<svg class="i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
} }
?>
<div class="layout">
    <!-- نوار کناری (سمت راست): نام موسسه، منو، تاریخ و ساعت، کاربر -->
    <aside id="side">
        <!-- ردیف بالا: عنوان موسسه (دکمه ☰ با position:fixed دقیقا کنار آن، در همین ردیف، می‌نشیند) -->
        <div class="brand"><strong class="side-title"><?= e(org_name()) ?></strong></div>
        <nav>
<?php
// ---------- ساخت منو: هر گروه = عنوان + زیرمنوها؛ رفتار مثل وردپرس ----------
// گروه فعلی همیشه باز است و زیرمنوهایش زیر آن دیده می‌شود؛ روی بقیه با ماوس بروید، زیرمنو کنار منو باز می‌شود.
// کلیک روی عنوان گروه، مستقیم اولین زیرمنو را باز می‌کند. (نام متغیر حلقه عمداً $hm است تا $m صفحه را خراب نکند.)
$nav = [['key' => 'dashboard', 'title' => 'داشبورد', 'url' => 'dashboard.php', 'cur' => $cur_script === 'dashboard.php', 'subs' => []]];

$on_persons = ($cur_script === 'persons.php'); $cur_type = (string)($_GET['type'] ?? '');
$nav[] = ['key' => 'persons', 'title' => 'اشخاص', 'subs' => [
    ['title' => 'همه',   'url' => 'persons.php',            'cur' => $on_persons && $cur_type === ''],
    ['title' => 'حقیقی', 'url' => 'persons.php?type=real',  'cur' => $on_persons && $cur_type === 'real'],
    ['title' => 'حقوقی', 'url' => 'persons.php?type=legal', 'cur' => $on_persons && $cur_type === 'legal'],
]];

$nav[] = ['key' => 'media', 'title' => 'کتابخانه رسانه', 'url' => 'media.php', 'cur' => $cur_script === 'media.php', 'subs' => []];

// هر ماژول: «لیست و فیلتر» (خودکار، اگر table و fields دارد) + زیرمنوهای اختصاصی (pages) + آیتم‌های menu
foreach (modules() as $hm) {
    $subs = [];
    $list_sub = null;
    if (module_has_list($hm)) {
        $list_sub = ['title' => 'لیست و فیلتر', 'url' => url('module_list', ['m' => $hm['name']]), 'cur' => $cur_script === 'module_list.php' && $cur_m === $hm['name']];
    }
    // به‌طور پیش‌فرض «لیست و فیلتر» اول است؛ ماژول با 'pages_first' => true زیرمنوهای اختصاصی را بالاتر می‌برد (مثل «نامه جدید»)
    if ($list_sub && empty($hm['pages_first'])) $subs[] = $list_sub;
    foreach (($hm['pages'] ?? []) as $key => $pg) {
        $subs[] = ['title' => $pg['title'] ?? $key, 'url' => module_url($hm['name'], $key),
                   'cur' => $cur_script === 'module_page.php' && $cur_m === $hm['name'] && ($_GET['p'] ?? '') === (string)$key];
    }
    if ($list_sub && !empty($hm['pages_first'])) $subs[] = $list_sub;
    foreach (($hm['menu'] ?? []) as $item) {
        $subs[] = ['title' => $item['title'], 'url' => $item['url'], 'cur' => false];
    }
    if ($subs) $nav[] = ['key' => $hm['name'], 'title' => $hm['menu_title'] ?? $hm['title'] ?? $hm['name'], 'subs' => $subs, 'icon' => $hm['icon'] ?? null, 'after' => $hm['menu_after'] ?? null];
}

if (is_admin()) {
    $on_settings = ($cur_script === 'settings.php'); $cur_tab = settings_current()['tab'];
    $subs = [];
    foreach (settings_tabs() as $key => $t) {
        $subs[] = ['title' => $t[0], 'url' => 'settings.php?tab=' . $key, 'cur' => $on_settings && $cur_tab === (string)$key];
    }
    $nav[] = ['key' => 'settings', 'title' => 'تنظیمات', 'subs' => $subs];
}
$nav = menu_apply($nav);                      // ترتیب/عنوان/نمایش سفارشی (تنظیمات عمومی ← مدیریت منو)

foreach ($nav as $g):
    $cur = !empty($g['cur']) || (bool)array_filter($g['subs'], function ($x) { return $x['cur']; });
    $href = $g['subs'] ? $g['subs'][0]['url'] : $g['url'];
?>
            <div class="wp-group<?= $cur ? ' current' : '' ?>">
                <a class="wp-top" href="<?= e($href) ?>"><?= nav_icon($g['key'], $g['icon'] ?? null) ?><span><?= e($g['title']) ?></span></a>
                <?php if ($g['subs']): ?>
                <div class="wp-sub">
                    <span class="wp-sub-title"><?= e($g['title']) ?></span>
                    <?php foreach ($g['subs'] as $x): ?>
                        <a class="<?= $x['cur'] ? 'cur' : '' ?>" href="<?= e($x['url']) ?>"><?= e($x['title']) ?></a>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
<?php endforeach; ?>
        </nav>
                <!-- بخش پایین (فشرده): تاریخ و ساعت یک ردیف، کاربر و خروج یک ردیف (شماره‌ی نسخه: تنظیمات ← بررسی سیستم) -->
        <div class="side-info">
            <div class="si-row"><span><?= e(today_text()) ?></span><span id="clock-time"><?= date('H:i:s') ?></span><button type="button" class="themebtn" id="themeBtn" aria-label="تغییر حالت روشن/تیره"></button><script src="assets/js/theme.js?v=<?= (int)@filemtime(APP_ROOT . '/assets/js/theme.js') ?>"></script></div>
            <div class="me"><span class="av"><?= e(mb_substr((string)$_SESSION['user'], 0, 1)) ?></span><span class="nm"><?= e($_SESSION['user']) ?></span><form method="post" action="dashboard.php"><input type="hidden" name="exit" value="1"><button type="submit" class="outbtn" title="خروج" aria-label="خروج"><svg class="i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 21h4a2 2 0 002-2V5a2 2 0 00-2-2h-4"/><path d="M8 17l-5-5 5-5"/><path d="M3 12h12"/></svg></button></form></div>
        </div>
    </aside>
    <div class="main">
<?php if (!empty($_SESSION['weak_pw']) && is_admin()): ?>
        <p class="error" style="margin-top:0">⚠ رمز عبور فعلی شما همان رمز پیش‌فرض نصب است. <a href="settings.php?tab=users&edit=<?= (int)me_id() ?>">همین حالا آن را عوض کنید</a>.</p>
<?php endif; ?>
