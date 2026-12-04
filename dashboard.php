<?php
/**
 * داشبورد (صفحه اصلی): آمار کلی، میانبرها، کارت اطلاعات هر ماژول و ۲۰ لاگ اخیر.
 * لیست اشخاص جداست: persons.php (منوی «اشخاص»: همه / حقیقی / حقوقی)
 *
 * هر ماژول می‌تواند با کلید 'home' => 'home.php' در module.php یک کارت به بخش «ماژول‌ها» اضافه کند.
 * قالب کارت (نمونه: Module/assets/home.php):
 *   <div class="mcard"> .mhead (عنوان + لینک) ، .metrics > .m (عدد درشت + برچسب) ، .recent (آخرین‌ها) ، .mfoot (لینک‌های سریع) </div>
 */
require_once __DIR__ . '/inc/core/functions.php';

// خروج: فقط با POST (دکمه‌ی «خروج» منوی کناری)؛ لینک GET نیست تا سایت دیگر نتواند کاربر را بی‌خبر خارج کند
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['exit'])) {
    if (!empty($_SESSION['user_id'])) log_action('خروج از سیستم');
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {                       // کوکی سشن هم پاک شود
        $cp = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $cp['path'], $cp['domain'], $cp['secure'], $cp['httponly']);
    }
    session_destroy();
    header('Location: login.php');
    exit;
}

require_login();

// ---------- آمار ----------
$one = function ($sql) { return (int)db()->query($sql)->fetchColumn(); };
// کاشی‌های بالا فقط درباره اشخاص‌اند: [عنوان، عدد، لینک]
$tiles = [
    ['کل اشخاص',                  $one("SELECT COUNT(*) FROM persons"),                                            'persons.php'],
    ['حقیقی',                     $one("SELECT COUNT(*) FROM persons WHERE type = 'real'"),                        'persons.php?type=real'],
    ['حقوقی',                     $one("SELECT COUNT(*) FROM persons WHERE type = 'legal'"),                       'persons.php?type=legal'],
    ['پرونده جدید (۳۰ روز اخیر)', $one("SELECT COUNT(*) FROM persons WHERE created_at >= (NOW() - INTERVAL 30 DAY)"), 'persons.php'],
];
// آمار فنی سیستم: فقط یک خط کوچک، تا با آمار اصلی قاطی نشود
$sys = [
    number_format($one("SELECT COUNT(*) FROM person_phones")) . ' شماره',
    number_format($one("SELECT COUNT(*) FROM person_files")) . ' فایل پیوست',
];
if (is_admin()) $sys[] = number_format($one("SELECT COUNT(*) FROM users")) . ' کاربر';

// ---------- کارت ماژول‌ها ----------
// خطای یک ماژول نباید کل داشبورد را خراب کند
$widgets = [];
$mpos = menu_module_order();                         // کارت‌ها به ترتیب منو
$mods = array_values(modules()); $mi = [];
foreach ($mods as $i => $m) $mi[$m['name']] = $i;
usort($mods, function ($a, $b) use ($mpos, $mi) { return [$mpos[$a['name']] ?? 999, $mi[$a['name']]] <=> [$mpos[$b['name']] ?? 999, $mi[$b['name']]]; });   // ترتیب برابرها = ترتیب اصلی (پایدار)
foreach ($mods as $m) {
    if (!empty($m['home'])) {
        try {
            $html = render_file($m['dir'] . '/' . $m['home'], ['module' => $m]);
        } catch (Throwable $ex) {
            $html = '<div class="mcard"><div class="mhead"><h4>' . e($m['title'] ?? $m['name']) . '</h4></div><p class="error">خطا در نمایش کارت این ماژول.</p></div>';
        }
        if (trim($html) !== '') $widgets[] = $html;
    }
}

// ---------- ۲۰ لاگ اخیر: مدیر همه را می‌بیند، کاربر عادی فقط فعالیت‌های خودش را ----------
if (is_admin()) {
    $logs = db()->query("SELECT * FROM logs ORDER BY id DESC LIMIT 20")->fetchAll();
} else {
    $st = db()->prepare("SELECT * FROM logs WHERE user_id = ? ORDER BY id DESC LIMIT 20");
    $st->execute([me_id()]);
    $logs = $st->fetchAll();
}

$page_title = 'داشبورد';
require __DIR__ . '/inc/ui/header.php';
?>

<div class="head">
    <h2>داشبورد <small style="font-weight:normal;color:#6b7280;font-size:13px"><?= e(today_text()) ?></small></h2>
    <button type="button" class="btn" id="pq_dash-open" style="width:auto;margin-top:0">+ ایجاد پرونده</button>
</div>

<!-- جستجوی سریع در اشخاص -->
<form method="get" action="persons.php" class="searchbar">
    <input type="text" name="q" autocomplete="chrome-off" placeholder="جستجوی سریع اشخاص (حداقل ۳ کاراکتر): نام، شرکت، کد ملی یا شماره...">
    <button class="btn">جستجو</button>
</form>

<?php module_hook('dashboard');   // هوک قدیمی: ماژول‌ها می‌توانند بالای داشبورد چیزی نشان دهند ?>

<!-- ۱) اشخاص -->
<div class="dsec"><h3>اشخاص</h3><a href="persons.php">مشاهده لیست ←</a></div>
<div class="tiles">
    <?php foreach ($tiles as $t): ?>
        <a class="tile" href="<?= e($t[2]) ?>"><b><?= number_format($t[1]) ?></b><span><?= e($t[0]) ?></span></a>
    <?php endforeach; ?>
</div>
<p class="sysline">در سامانه: <?= e(implode(' ، ', $sys)) ?></p>

<!-- ۲) ماژول‌ها: هر ماژول یک کارت مستقل -->
<?php if ($widgets): ?>
<div class="dsec"><h3>ماژول‌ها</h3></div>
<div class="mgrid">
    <?php foreach ($widgets as $w): ?><?= $w ?><?php endforeach; ?>
</div>
<?php endif; ?>

<!-- ۳) فعالیت‌های اخیر (۲۰ مورد؛ داخل کادر اسکرولی تا صفحه را طولانی نکند) -->
<div class="dsec">
    <h3>۲۰ فعالیت اخیر<?= is_admin() ? '' : ' شما' ?></h3>
    <?php if (is_admin()): ?><a href="settings.php?tab=logs">همه لاگ‌ها ←</a><?php endif; ?>
</div>
<div class="logbox">
    <table>
        <tr><th>زمان</th><?php if (is_admin()): ?><th>کاربر</th><?php endif; ?><th>عملیات</th><th>توضیح</th></tr>
        <?php foreach ($logs as $l): ?>
        <tr>
            <td style="white-space:nowrap"><?= e(to_jalali(substr($l['created_at'], 0, 10)) . ' ' . substr($l['created_at'], 11, 5)) ?></td>
            <?php if (is_admin()): ?><td><?= e($l['user_name']) ?></td><?php endif; ?>
            <td><?= e($l['action']) ?></td>
            <td><?= e($l['detail']) ?></td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$logs): ?><tr><td colspan="4">هنوز فعالیتی ثبت نشده است.</td></tr><?php endif; ?>
    </table>
</div>

<?php
require_once INC_DIR . '/ui/person_picker.php';
person_quick_add_dialog('', '', '', 'pq_dash', ['btn' => 'ذخیره پرونده', 'sub' => 'همه‌ی مشخصات پرونده را می‌توانید همین‌جا وارد کنید.']);
?>
<script>
document.addEventListener('crm:person-saved', function (ev) {
    if (ev.detail && ev.detail.id) {
        location.href = 'person.php?id=' + encodeURIComponent(ev.detail.id) + '&saved=1';
    }
});
</script>

<?php require __DIR__ . '/inc/ui/footer.php'; ?>
