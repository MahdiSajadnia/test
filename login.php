<?php
/**
 * صفحه اول: ورود به سیستم
 */
require_once __DIR__ . '/inc/core/functions.php';
// تنها صفحه‌ی ورودِ کل سامانه (برای همه‌ی کاربران). مقصد بعد از ورود: کاربرِ محدود به یک برنامه‌ی مستقل (مثل مسئول همراه‌سرا) ← پنل خودش؛ بقیه ← داشبورد

// اگر کاربر قبلا وارد شده، برود صفحه اصلی
if (!empty($_SESSION['user_id'])) {
    header('Location: ' . (($_SESSION['home_app'] ?? '') ?: 'dashboard.php'));
    exit;
}

$error = '';
$ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);      // عمدا X-Forwarded-For خوانده نمی‌شود (قابل جعل است)
const LOGIN_MAX_FAILS = 5;                                          // بعد از این تعداد تلاش ناموفق ...
const LOGIN_LOCK_MIN  = 15;                                         // ... برای این‌همه دقیقه ورود مسدود می‌شود

// وقتی فرم ارسال شد
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = mb_substr(trim($_POST['username'] ?? ''), 0, 50);
    $password = (string)($_POST['password'] ?? '');
    $since = date('Y-m-d H:i:s', time() - LOGIN_LOCK_MIN * 60);

    db()->prepare("DELETE FROM login_attempts WHERE created_at < ?")->execute([date('Y-m-d H:i:s', time() - 86400)]);   // قدیمی‌ها پاک
    // تلاش‌های ناموفقِ اخیر از همین IP یا برای همین نام کاربری (مهاجم با عوض کردن IP هم نمی‌تواند یک حساب را بی‌نهایت حدس بزند)
    $cnt = db()->prepare("SELECT (SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND created_at >= ?),
                                 (SELECT COUNT(*) FROM login_attempts WHERE username = ? AND created_at >= ?)");
    $cnt->execute([$ip, $since, $username, $since]);
    list($by_ip, $by_user) = array_map('intval', $cnt->fetch(PDO::FETCH_NUM));

    if ($by_ip >= LOGIN_MAX_FAILS || $by_user >= LOGIN_MAX_FAILS * 2) {
        $error = 'تلاش‌های ناموفق زیاد بود. ' . LOGIN_LOCK_MIN . ' دقیقه دیگر دوباره امتحان کنید.';
    } else {
        // پیدا کردن کاربر فعال در دیتابیس
        $stmt = db()->prepare("SELECT * FROM users WHERE username = ? AND is_active = 1");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        // بررسی رمز عبور؛ اگر کاربر نبود هم یک بررسی ساختگی انجام می‌شود تا زمان پاسخ وجود/نبودن نام کاربری را لو ندهد
        $hash = $user ? $user['password'] : '$2y$10$usesomesillystringforsaltuQ3xq1Yp0e3WfJt9mXq8d1m8VqkWcS2';
        $ok = password_verify($password, $hash) && $user;

        if ($ok) {
            db()->prepare("DELETE FROM login_attempts WHERE ip = ? OR username = ?")->execute([$ip, $username]);
            session_regenerate_id(true);                   // امنیت سشن (جلوگیری از session fixation)
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user']    = $user['full_name'] ?: $user['username'];
            $_SESSION['role']    = $user['role'];
            $_SESSION['last_seen'] = time();
            $_SESSION['weak_pw'] = ($password === 'admin123') ? 1 : 0;   // رمز پیش‌فرض نصب: در همه صفحه‌ها هشدار نشان داده می‌شود
            if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                db()->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
            }
            log_action('ورود به سیستم');
            // کاربری که فقط به یک ماژولِ دارای برنامه‌ی مستقل دسترسی دارد از ورود عمومی هم مستقیم به پنل همان ماژول می‌رود
            $go = user_home_app($user['role'], $user['modules']) ?: 'dashboard.php';
            header('Location: ' . $go);
            exit;
        }

        if ($error === '') db()->prepare("INSERT INTO login_attempts (ip, username, created_at) VALUES (?, ?, ?)")->execute([$ip, $username, date('Y-m-d H:i:s')]);
        if ($error === '') $error = 'نام کاربری یا رمز عبور اشتباه است.';
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#1a2552">
    <meta name="color-scheme" content="light dark">
    <script>try{var t=localStorage.getItem("theme");if(t)document.documentElement.dataset.theme=t}catch(e){}</script>
    <title>ورود | <?= e(org_name()) ?></title>
    <?php /* همان فونت و رنگ‌های تنظیمات ← استایل در صفحه‌ی ورود هم اعمال می‌شود */ ?>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= (int)@filemtime(__DIR__ . '/assets/css/style.css') ?>">
    <?php style_theme_tag(); ?>
    <style>
        /* صفحه‌ی ورود (هم‌سبک org-app): نیمه‌ی راست تیره با درخشش آبی/کهربایی و شبکه‌ی نقطه‌ای، نیمه‌ی چپ کارت فرم.
           موبایل: کارت وسط صفحه روی زمینه‌ی تیره. تم روشن/تیره از دکمه‌ی بالا-چپ. */
        body { background: var(--c-ink); }
        .lg { min-height: 100vh; min-height: 100dvh; display: grid; grid-template-columns: 1.15fr 1fr; align-items: stretch; overflow: hidden; }
        .lg-brand { position: relative; color: #fff; display: flex; flex-direction: column; justify-content: center; padding: 64px 7vw;
                    background: radial-gradient(circle at 85% 85%, color-mix(in srgb, var(--c-primary) 65%, transparent), transparent 45%), radial-gradient(circle at 10% 10%, rgba(242,181,68,.22), transparent 40%), var(--c-ink); }
        .lg-brand::after { content: ""; position: absolute; inset: 0; pointer-events: none; background-image: radial-gradient(rgba(255,255,255,.09) 1px, transparent 1px); background-size: 26px 26px;
                    -webkit-mask-image: linear-gradient(to bottom, transparent, #000 40%, transparent); mask-image: linear-gradient(to bottom, transparent, #000 40%, transparent); }
        .lg-brand > * { position: relative; z-index: 1; }
        .lg-logo { width: 56px; height: 56px; border-radius: 17px; display: grid; place-items: center; margin-bottom: 34px; background: linear-gradient(145deg, var(--c-primary), var(--c-primary-dark)); box-shadow: 0 10px 22px -10px var(--c-primary); }
        .lg-logo svg { width: 30px; height: 30px; }
        .lg-brand h1 { margin: 0 0 14px; font-size: clamp(28px, 3.4vw, 46px); font-weight: 800; line-height: 1.6; max-width: 14em; color: #fff; }
        .lg-brand p { margin: 0; color: rgba(255,255,255,.7); font-size: 16px; max-width: 28em; line-height: 2.1; }
        .lg-rule { width: 56px; height: 3px; border-radius: 3px; background: var(--c-accent); margin: 0 0 22px; }
        .lg-form { display: grid; place-items: center; padding: 30px; background: var(--c-bg); border-radius: 0 36px 36px 0; }
        .lg-card { width: 100%; max-width: 400px; }
        .lg-card h2 { margin: 0 0 4px; font-size: 24px; font-weight: 800; }
        .lg-card .sub { margin: 0 0 24px; color: var(--c-muted); }
        .lg-card label { display: block; margin: 14px 0 0; font-weight: 600; font-size: 13px; color: var(--c-muted); }
        .lg-card input { width: 100%; margin-top: 6px; box-sizing: border-box; }
        .lg-card .btn { width: 100%; margin-top: 22px; padding: 12px; font-size: 15px; }
        .lg-card .error { margin: 0 0 6px; }
        .lg-foot { margin-top: 22px; text-align: center; font-size: 12px; color: var(--c-muted); }
        .lg-theme { position: fixed; top: 14px; left: 14px; z-index: 5; width: 38px; height: 38px; background: var(--surface); color: var(--c-text); border-color: var(--c-line); }
        .lg-theme:hover { background: var(--c-tint); }
        @media (max-width: 900px) {
            body { background: linear-gradient(160deg, var(--c-ink), var(--c-ink-2)); }
            .lg { display: flex; flex-direction: column; min-height: 100vh; min-height: 100dvh; overflow: auto; }
            .lg-brand { flex: none; padding: 30px 24px 6px; align-items: center; text-align: center; background: none; }
            .lg-brand::after, .lg-brand p, .lg-rule { display: none; }
            .lg-logo { width: 46px; height: 46px; margin: 0 0 10px; }
            .lg-brand h1 { font-size: 19px; line-height: 1.9; margin: 0; }
            .lg-form { flex: 1; background: none; border-radius: 0; padding: 14px 16px 36px; align-items: start; }
            .lg-card { background: var(--surface); border-radius: 22px; padding: 26px 22px; max-width: 420px; margin: 0 auto; box-shadow: 0 24px 50px -22px rgba(0,0,0,.6); }
            .lg-card h2 { font-size: 21px; }
            .lg-theme { background: rgba(255,255,255,.12); color: #fff; border-color: rgba(255,255,255,.25); }
        }
    </style>
</head>
<body>
    <button type="button" class="themebtn lg-theme" id="themeBtn" aria-label="تغییر حالت روشن/تیره"></button>
    <main class="lg">
        <section class="lg-brand" aria-label="<?= e(org_name()) ?>">
            <div>
                <div class="lg-rule"></div>
                <h1><?= e(org_name()) ?></h1>
                <p>پرونده‌ی خیرین، حمایت‌های دارویی و معیشتی و تجهیزات امانی، همه در یک بانک اطلاعات.</p>
            </div>
        </section>
        <section class="lg-form">
            <div class="lg-card">
                <h2>ورود به سامانه</h2>
                <p class="sub">نام کاربری و رمز عبور خود را وارد کنید.</p>

                <?php if ($error): ?>
                    <p class="error" role="alert"><?= e($error) ?></p>
                <?php endif; ?>

                <form method="post">
                    <label for="lg-u">نام کاربری</label>
                    <input id="lg-u" type="text" name="username" required maxlength="50" autocomplete="username" autofocus value="<?= e($_POST['username'] ?? '') ?>">
                    <label for="lg-p">رمز عبور</label>
                    <input id="lg-p" type="password" name="password" required autocomplete="current-password">
                    <button type="submit" class="btn">ورود</button>
                </form>
                <p class="lg-foot"><?= e(org_name()) ?></p>
            </div>
        </section>
    </main>
    <script src="assets/js/theme.js?v=<?= (int)@filemtime(__DIR__ . '/assets/js/theme.js') ?>"></script>
</body>
</html>
