<?php
/**
 * پنل جدای مسئولان همراه‌سرا — آدرس: /hamrahsara  (کاربران همان جدول کاربران اصلی‌اند؛ از تنظیمات ← همراه‌سرا ساخته می‌شوند)
 * ورود جدا ندارد: بدون ورود ← صفحه‌ی ورودِ عمومی (login.php)، که مسئولان همراه‌سرا را بعد از ورود خودکار به همین پنل می‌فرستد.
 * با ورود: «اتاق‌ها و ثبت اقامت» و «تاریخچه».
 * این فایل را app.php (ورودی عمومیِ ماژول‌های مستقل) با کلید `standalone` در module.php فرا می‌خواند؛ در ریشه‌ی پروژه فایلی مخصوص همراه‌سرا نیست.
 * متغیرهای آماده: $standalone (تعریف module.php) و همه‌ی توابع هسته.
 */

// خروج (فقط POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['exit'])) {
    if (!empty($_SESSION['user_id'])) log_action('خروج از همراه‌سرا');
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $cp = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $cp['path'], $cp['domain'], $cp['secure'], $cp['httponly']);
    }
    session_destroy();
    header('Location: login.php');
    exit;
}

if (empty($_SESSION['user_id'])) { header('Location: login.php'); exit; }
require_login();
if (!isset(modules()['hamrahsara'])) { http_response_code(403); die('شما به همراه‌سرا دسترسی ندارید. <a href="dashboard.php">بازگشت</a>'); }

$hs_standalone = true;
$p = ($_GET['p'] ?? '') === 'list' ? 'list' : 'rooms';
$dir = __DIR__ . '/';
// POST/redirect باید قبل از هر خروجی انجام شود؛ صفحه‌ی داخلی را در بافر می‌گیریم
ob_start();
include $dir . $p . '.php';
$content = ob_get_clean();
$me = (string)($_SESSION['user'] ?? '');
$shelter = hs_scope() ? (db()->query('SELECT name FROM hs_shelters WHERE id = ' . (int)hs_scope())->fetchColumn() ?: '') : '';
$ico = function ($d) { return '<svg class="i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>'; };
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <script>try{var t=localStorage.getItem("theme");if(t)document.documentElement.dataset.theme=t}catch(e){}</script>
    <title>همراه‌سرا | <?= e(org_name()) ?></title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= (int)@filemtime(APP_ROOT . '/assets/css/style.css') ?>">
    <?php style_theme_tag(); ?>
</head>
<body class="hs-app">
<header class="hs-top">
    <div class="brand"><span class="logo"><?= $ico('<path d="M4 21V6l8-3 8 3v15"/><path d="M2 21h20"/><path d="M9 9h2M13 9h2M9 13h2M13 13h2"/><path d="M10 21v-4h4v4"/>') ?></span>
        <strong class="side-title">همراه‌سرا<?= $shelter !== '' ? ' · ' . e($shelter) : '' ?><small><?= e(org_name()) ?></small></strong></div>
    <nav class="hs-tabs">
        <a href="hamrahsara" class="<?= $p === 'rooms' ? 'on' : '' ?>">اتاق‌ها و ثبت اقامت</a>
        <a href="hamrahsara?p=list" class="<?= $p === 'list' ? 'on' : '' ?>">تاریخچه</a>
        <?php if (is_admin()): ?><a href="dashboard.php">پنل اصلی</a><?php endif; ?>
    </nav>
    <div class="hs-who">
        <button type="button" class="themebtn" id="themeBtn" aria-label="تغییر حالت روشن/تیره"></button>
        <div class="me"><span class="av"><?= e(mb_substr($me, 0, 1)) ?></span><span class="nm"><?= e($me) ?></span>
            <form method="post" action="hamrahsara"><input type="hidden" name="exit" value="1"><button type="submit" class="outbtn" title="خروج" aria-label="خروج"><?= $ico('<path d="M15 21h4a2 2 0 002-2V5a2 2 0 00-2-2h-4"/><path d="M8 17l-5-5 5-5"/><path d="M3 12h12"/>') ?></button></form></div>
    </div>
</header>
<main class="hs-main"><?= $content ?></main>
<script src="assets/js/theme.js?v=<?= (int)@filemtime(APP_ROOT . '/assets/js/theme.js') ?>"></script>
</body>
</html>
