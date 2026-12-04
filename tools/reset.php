<?php
/**
 * پاک کردن کامل جدول‌های دیتابیس (فقط برای دوره توسعه!)
 * این فایل از functions.php استفاده نمی‌کند تا جدولی خودکار ساخته نشود.
 *
 * امنیت (قبلا هر کسی بدون ورود می‌توانست کل دیتابیس را پاک کند):
 *   1) به‌طور پیش‌فرض خاموش است؛ برای روشن کردن در config.php بنویسید: define('ALLOW_RESET', true);
 *   2) فقط «مدیر» واردشده به سیستم می‌تواند از آن استفاده کند
 *   3) باید کلمه‌ی DELETE تایپ شود
 * بعد از استفاده ALLOW_RESET را پاک کنید (یا کل پوشه‌ی tools را روی سرور واقعی حذف کنید).
 */
require_once __DIR__ . '/../config.php';

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();                                   // همان سشن برنامه (نام پیش‌فرض)
if (!defined('ALLOW_RESET') || ALLOW_RESET !== true) {
    http_response_code(403);
    exit('این ابزار خاموش است. (config.php: ALLOW_RESET)');
}
if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('فقط مدیر واردشده به سیستم می‌تواند از این ابزار استفاده کند.');
}

$pdo = new PDO(
    'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
    DB_USER,
    DB_PASS,
    [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]
);

$core_tables = [
    'schema_meta',
    'users',
    'persons',
    'person_phones',
    'person_relations',
    'person_files',
    'logs',
    'login_attempts',
    'settings',
];

$all_tables    = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
$module_tables = array_values(array_diff($all_tables, $core_tables));

$done_scope = '';
$done_msg   = '';
$error_msg  = '';

// حذف امن فایل‌های آپلودی مرتبط با جدول‌های فایل پیش از حذف رکورد/جدول
$purge_stored_files = function (array $tables) use ($pdo) {
    $upload_dir = defined('UPLOAD_DIR') ? UPLOAD_DIR : (dirname(__DIR__) . '/uploads');
    if (!is_dir($upload_dir)) return;
    foreach ($tables as $tbl) {
        try {
            $exists = $pdo->query('SHOW TABLES LIKE ' . $pdo->quote($tbl))->fetchColumn();
            if (!$exists) continue;
            $cols = $pdo->query("SHOW COLUMNS FROM `{$tbl}` LIKE 'stored_name'")->fetch();
            if (!$cols) continue;
            foreach ($pdo->query("SELECT stored_name FROM `{$tbl}`")->fetchAll(PDO::FETCH_COLUMN) as $fname) {
                $fname = basename((string)$fname);
                if ($fname !== '' && is_file($upload_dir . '/' . $fname)) {
                    @unlink($upload_dir . '/' . $fname);
                }
            }
        } catch (Throwable $e) {
        }
    }
};

// فقط وقتی دکمه تایید زده شد و کلمه‌ی DELETE درست تایپ شد پاک می‌کند، و آن هم از همین سایت (ضد CSRF)
$same = true;
if (!empty($_SERVER['HTTP_ORIGIN'])) {
    $same = (parse_url($_SERVER['HTTP_ORIGIN'], PHP_URL_HOST) === preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $scope   = (string)($_POST['scope'] ?? 'all');
    $confirm = trim((string)($_POST['confirm'] ?? ''));

    if (!$same) {
        $error_msg = 'منشأ درخواست نامعتبر است.';
    } elseif ($confirm !== 'DELETE') {
        $error_msg = 'برای تایید عملیات، کلمه‌ی DELETE را دقیقاً با حروف بزرگ انگلیسی وارد کنید.';
    } elseif (!in_array($scope, ['modules', 'persons', 'persons_modules', 'all'], true)) {
        $error_msg = 'نوع عملیات نامعتبر است.';
    } else {
        if ($scope === 'modules') {
            $purge_stored_files(['correspondence_files', 'asset_files', 'stp_files', 'project_files']);
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
            foreach ($module_tables as $table) {
                $pdo->exec('DROP TABLE IF EXISTS `' . $table . '`');
            }
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            if (in_array('schema_meta', $all_tables, true)) {
                $pdo->exec("DELETE FROM `schema_meta` WHERE k LIKE 'module:%'");
            }
            $done_scope = 'modules';
            $done_msg   = count($module_tables) . ' جدول ماژولی پاک شد. اشخاص، کاربران و تنظیمات حفظ شدند.';
        } elseif ($scope === 'persons') {
            $purge_stored_files(['person_files']);
            $deleted_persons = 0;
            if (in_array('persons', $all_tables, true)) {
                $deleted_persons = (int)$pdo->query('SELECT COUNT(*) FROM `persons`')->fetchColumn();
                $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
                foreach (['person_files', 'person_relations', 'person_phones'] as $pt) {
                    if (in_array($pt, $all_tables, true)) {
                        $pdo->exec('TRUNCATE TABLE `' . $pt . '`');
                    }
                }
                // پاک‌کردن یا صفر کردن ارجاعات بدون کلید خارجی در ماژول‌ها و جدول‌های وابسته به شخص
                foreach ($module_tables as $mt) {
                    $has_pid = $pdo->query("SHOW COLUMNS FROM `{$mt}` LIKE 'person_id'")->fetch();
                    if ($has_pid) {
                        if ($mt === 'hs_stays') {
                            $pdo->exec("UPDATE `hs_stays` SET person_id = NULL");
                        } else {
                            $pdo->exec("DELETE FROM `{$mt}`");
                        }
                    }
                    $has_lead = $pdo->query("SHOW COLUMNS FROM `{$mt}` LIKE 'lead_person_id'")->fetch();
                    if ($has_lead) {
                        $pdo->exec("UPDATE `{$mt}` SET lead_person_id = NULL");
                    }
                }
                $pdo->exec('TRUNCATE TABLE `persons`');
                $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            }
            $done_scope = 'persons';
            $done_msg   = $deleted_persons . ' شخص (همراه با شماره‌ها، روابط، فایل‌ها و رکوردهای وابسته به شخص) پاک شد.';
        } elseif ($scope === 'persons_modules') {
            $purge_stored_files(['person_files', 'correspondence_files', 'asset_files', 'stp_files', 'project_files']);
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
            foreach ($module_tables as $table) {
                $pdo->exec('DROP TABLE IF EXISTS `' . $table . '`');
            }
            foreach (['person_files', 'person_relations', 'person_phones', 'persons'] as $pt) {
                if (in_array($pt, $all_tables, true)) {
                    $pdo->exec('TRUNCATE TABLE `' . $pt . '`');
                }
            }
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            if (in_array('schema_meta', $all_tables, true)) {
                $pdo->exec("DELETE FROM `schema_meta` WHERE k LIKE 'module:%'");
            }
            $done_scope = 'persons_modules';
            $done_msg   = 'همه اشخاص و ' . count($module_tables) . ' جدول ماژولی پاک شدند. کاربران و تنظیمات سیستم حفظ شدند.';
        } else {
            $purge_stored_files(['person_files', 'correspondence_files', 'asset_files', 'stp_files', 'project_files']);
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
            foreach ($all_tables as $table) {
                $pdo->exec('DROP TABLE IF EXISTS `' . $table . '`');
            }
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            $done_scope = 'all';
            $done_msg   = 'همه‌ی ' . count($all_tables) . ' جدول دیتابیس پاک شد.';
        }

        // به‌روزرسانی آمار برای نمایش بعد از اجرا
        $all_tables    = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $module_tables = array_values(array_diff($all_tables, $core_tables));
    }
}

$persons_count  = in_array('persons', $all_tables, true) ? (int)$pdo->query('SELECT COUNT(*) FROM `persons`')->fetchColumn() : 0;
$users_count    = in_array('users', $all_tables, true) ? (int)$pdo->query('SELECT COUNT(*) FROM `users`')->fetchColumn() : 0;
$settings_count = in_array('settings', $all_tables, true) ? (int)$pdo->query('SELECT COUNT(*) FROM `settings`')->fetchColumn() : 0;
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>مدیریت پاک‌سازی دیتابیس</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: Tahoma, Vazirmatn, sans-serif; background: #eef3f2; margin: 0; padding: 24px 14px; color: #0f172a; line-height: 1.7; }
        .wrap { max-width: 780px; margin: 0 auto; background: #fff; padding: 24px; border-radius: 12px; border: 1px solid #cbd5e1; box-shadow: 0 8px 24px rgba(15, 23, 42, .06); }
        h1 { margin: 0 0 6px; font-size: 20px; }
        .sub { color: #475569; font-size: 13px; margin: 0 0 18px; }
        .stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin-bottom: 18px; }
        .stat { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px 12px; text-align: center; }
        .stat b { display: block; font-size: 18px; color: #0f766e; }
        .stat span { font-size: 12px; color: #64748b; }
        .ok-box { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; padding: 12px 14px; border-radius: 8px; margin-bottom: 16px; }
        .err-box { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; padding: 12px 14px; border-radius: 8px; margin-bottom: 16px; }
        .confirm-bar { background: #fffbeb; border: 1px solid #fde68a; border-radius: 8px; padding: 12px 14px; margin-bottom: 16px; display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
        .confirm-bar input { padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 14px; width: 170px; font-family: monospace; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(310px, 1fr)); gap: 12px; }
        .card { border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px; display: flex; flex-direction: column; justify-content: space-between; gap: 10px; background: #fff; }
        .card h3 { margin: 0 0 4px; font-size: 15px; }
        .card p { margin: 0; font-size: 12.5px; color: #475569; }
        .card.danger { border-color: #fecaca; background: #fffafa; }
        .btn { border: 0; padding: 10px 14px; border-radius: 7px; cursor: pointer; font-family: inherit; font-size: 13px; font-weight: bold; color: #fff; width: 100%; }
        .btn-mod { background: #0284c7; }
        .btn-mod:hover { background: #0369a1; }
        .btn-per { background: #d97706; }
        .btn-per:hover { background: #b45309; }
        .btn-both { background: #ea580c; }
        .btn-both:hover { background: #c2410c; }
        .btn-all { background: #b91c1c; }
        .btn-all:hover { background: #991b1b; }
        .links { margin-top: 18px; padding-top: 14px; border-top: 1px solid #e2e8f0; display: flex; gap: 12px; flex-wrap: wrap; font-size: 13px; }
        .links a { color: #0f766e; text-decoration: none; font-weight: bold; }
        .links a:hover { text-decoration: underline; }
    </style>
</head>
<body>
<div class="wrap">
    <h1>🧹 پاک‌سازی انتخابی دیتابیس (توسعه)</h1>
    <p class="sub">دیتابیس فعال: <b><?= htmlspecialchars(DB_NAME) ?></b> — می‌توانید به‌جای پاک کردن کل سامانه، فقط ماژول‌ها یا اشخاص را حذف کنید.</p>

    <div class="stats">
        <div class="stat"><b><?= count($module_tables) ?></b><span>جدول ماژولی</span></div>
        <div class="stat"><b><?= $persons_count ?></b><span>شخص ثبت‌شده</span></div>
        <div class="stat"><b><?= $users_count ?></b><span>کاربر سیستم</span></div>
        <div class="stat"><b><?= $settings_count ?></b><span>کلید تنظیمات</span></div>
    </div>

    <?php if ($done_msg !== ''): ?>
        <div class="ok-box">
            ✅ <b>انجام شد:</b> <?= htmlspecialchars($done_msg) ?>
            <?php if ($done_scope === 'all'): ?>
                <div style="margin-top:6px;font-size:12.5px">برای ساخت دوباره جدول‌های پایه، <a href="../login.php"><b>صفحه ورود</b></a> را باز کنید.</div>
            <?php else: ?>
                <div style="margin-top:6px;font-size:12.5px">با اولین ورود به هر بخش از <a href="../dashboard.php"><b>داشبورد</b></a>، جدول‌های خالی ماژول‌ها خودکار بازسازی می‌شوند.</div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($error_msg !== ''): ?>
        <div class="err-box">⚠️ <?= htmlspecialchars($error_msg) ?></div>
    <?php endif; ?>

    <form method="post">
        <div class="confirm-bar">
            <label for="confirm_input"><b>کلمه‌ی تایید:</b> برای فعال‌شدن هر کدام از دکمه‌ها، عبارت <code dir="ltr">DELETE</code> را بنویسید:</label>
            <input id="confirm_input" name="confirm" autocomplete="off" dir="ltr" placeholder="DELETE" required>
        </div>

        <div class="grid">
            <div class="card">
                <div>
                    <h3>۱. حذف دیتابیس ماژول‌ها</h3>
                    <p>تمام جدول‌های ماژول‌ها (خیرین، اموال، امانی، دارویی، معیشتی، همراه‌سرا، صورتجلسات، پروژه‌ها، برنامه راهبردی، اتاق جلسات و...) پاک می‌شوند. <b>اشخاص، کاربران و تنظیمات حفظ می‌شوند.</b></p>
                </div>
                <button type="submit" name="scope" value="modules" class="btn btn-mod" onclick="return confirm('فقط دیتابیس همه ماژول‌ها پاک شود؟ (اشخاص و کاربران باقی می‌مانند)')">حذف دیتابیس ماژول‌ها</button>
            </div>

            <div class="card">
                <div>
                    <h3>۲. حذف اشخاص</h3>
                    <p>همه‌ی پرونده‌های اشخاص (شماره‌ها، روابط، فایل‌ها) و رکوردهای ماژولی وابسته به شخص پاک می‌شوند. <b>کاربران، تنظیمات و جدول‌های غیرشخصی (مثل اموال/برنامه راهبردی) باقی می‌مانند.</b></p>
                </div>
                <button type="submit" name="scope" value="persons" class="btn btn-per" onclick="return confirm('همه اشخاص و اطلاعات وابسته به اشخاص پاک شوند؟')">حذف اشخاص</button>
            </div>

            <div class="card">
                <div>
                    <h3>۳. حذف اشخاص و ماژول‌ها</h3>
                    <p>تمام اشخاص و تمام جدول‌های ماژول‌ها پاک می‌شوند؛ اما <b>حساب‌های کاربری، تنظیمات سامانه و لاگ‌ها دست‌نخورده می‌مانند</b> (ایده‌آل برای تست دوباره با <a href="seed.php">بذرپاشی داده تستی</a>).</p>
                </div>
                <button type="submit" name="scope" value="persons_modules" class="btn btn-both" onclick="return confirm('همه اشخاص و جدول‌های همه ماژول‌ها پاک شوند؟ (کاربران و تنظیمات حفظ می‌شوند)')">حذف اشخاص + دیتابیس ماژول‌ها</button>
            </div>

            <div class="card danger">
                <div>
                    <h3>۴. حذف کل دیتابیس (نابودی کامل)</h3>
                    <p>تمام <?= count($all_tables) ?> جدول دیتابیس از جمله کاربران، تنظیمات، اشخاص و ماژول‌ها به‌طور کامل حذف می‌شوند.</p>
                </div>
                <button type="submit" name="scope" value="all" class="btn btn-all" onclick="return confirm('هشدار: کل دیتابیس بدون استثنا پاک می‌شود! مطمئنید؟')">پاک کردن کل دیتابیس</button>
            </div>
        </div>
    </form>

    <div class="links">
        <a href="seed.php">🌱 ساخت داده‌های تستی فارسی (۳۰ شخص + ماژول‌ها)</a>
        <a href="../dashboard.php">🏠 بازگشت به داشبورد</a>
        <span style="color:#b91c1c;margin-right:auto;font-size:12px">نکته: پس از پایان توسعه، <code>ALLOW_RESET</code> را از <code>config.php</code> بردارید.</span>
    </div>
</div>
</body>
</html>

