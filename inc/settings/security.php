<?php
/**
 * تب «امنیت» (فقط مدیر):
 *   ۱) چک‌لیست امنیتی (رمز پیش‌فرض، HTTPS، ابزار reset، حالت عیب‌یابی، رمز دیتابیس، تاریخ آخرین پشتیبان)
 *   ۲) پشتیبان‌گیری از دیتابیس: دانلود SQL ، دانلود zip (با فایل‌های پیوست) ، ذخیره روی سرور
 *   ۳) بازیابی (Restore): از فایل آپلودی یا از نسخه‌های ذخیره‌شده روی سرور (قبلش خودکار نسخه‌ی ایمنی ساخته می‌شود)
 *   ۴) قفل‌های ورود: تلاش‌های ناموفق اخیر + رفع قفل
 *   ۵) زمان خروج خودکار بعد از بی‌کاری
 *   ۶) پاکسازی لاگ‌های قدیمی
 * منطق پشتیبان در inc/lib/backup.php است.
 */
$msg = ''; $err = '';
$self = 'settings.php?tab=security';

// ---------- دانلود (GET؛ قبل از هر خروجی، چون settings.php این فایل را قبل از header می‌خواند) ----------
if (isset($_GET['dl'])) {
    $dl = (string)$_GET['dl'];
    $tmp = null;
    if ($dl === 'sql' || $dl === 'zip') {                               // ساخت و دانلود فوری (فایلی روی سرور نمی‌ماند)
        $tmp = sys_get_temp_dir() . '/crm_bk_' . bin2hex(random_bytes(6)) . '.' . $dl;
        $r = $dl === 'zip' ? backup_make_zip($tmp) : backup_make_sql($tmp);
        if ($r !== true) { @unlink($tmp); $err = $r; $tmp = null; }
        else $fname = 'crm-backup-' . date('Y-m-d_H-i') . '.' . $dl;
    } elseif (backup_valid_name($dl) && is_file(backup_dir() . '/' . $dl)) {   // نسخه‌ی ذخیره‌شده روی سرور
        $tmp = backup_dir() . '/' . $dl; $fname = $dl; $keep = true;
    } else {
        $err = 'فایل پشتیبان پیدا نشد.';
    }
    if ($tmp) {
        log_action('دانلود پشتیبان', 'فایل: ' . $fname . ' | حجم: ' . file_size_text(filesize($tmp)));
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $fname . '"');
        header('Content-Length: ' . filesize($tmp));
        readfile($tmp);
        if (empty($keep)) @unlink($tmp);
        exit;
    }
}

// ---------- عملیات POST ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = (string)($_POST['act'] ?? '');

    if ($act === 'save_backup') {                                                // ذخیره روی سرور
        list($name, $e1) = backup_save(!empty($_POST['with_files']) && class_exists('ZipArchive'));
        if ($e1) $err = $e1;
        else { log_action('پشتیبان‌گیری روی سرور', 'فایل: ' . $name); header('Location: ' . $self . '&ok=saved'); exit; }

    } elseif ($act === 'del_backup') {
        $n = (string)($_POST['name'] ?? '');
        if (backup_valid_name($n) && is_file(backup_dir() . '/' . $n)) {
            @unlink(backup_dir() . '/' . $n);
            log_action('حذف پشتیبان', 'فایل: ' . $n);
            header('Location: ' . $self . '&ok=deleted'); exit;
        }
        $err = 'فایل پیدا نشد.';

    } elseif ($act === 'restore') {                                              // بازیابی (آپلودی یا از سرور)
        if (trim((string)($_POST['confirm_word'] ?? '')) !== 'RESTORE') {
            $err = 'برای تایید بازیابی باید کلمه‌ی RESTORE را تایپ کنید.';
        } else {
            $path = null; $cleanup = null; $label = '';
            $srv = (string)($_POST['name'] ?? '');
            if ($srv !== '') {
                if (backup_valid_name($srv) && is_file(backup_dir() . '/' . $srv)) { $path = backup_dir() . '/' . $srv; $label = $srv; }
                else $err = 'فایل پشتیبان پیدا نشد.';
            } else {
                $f = $_FILES['file'] ?? null;
                if (!$f || (int)$f['error'] !== UPLOAD_ERR_OK) $err = 'فایلی انتخاب نشد یا آپلود نشد (حجم از حد سرور بیشتر است؟).';
                elseif (!in_array(strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)), ['sql', 'zip'], true)) $err = 'فقط فایل .sql یا .zip پذیرفته می‌شود.';
                else {
                    $path = $cleanup = sys_get_temp_dir() . '/crm_rs_' . bin2hex(random_bytes(6)) . '.' . strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
                    if (!move_uploaded_file($f['tmp_name'], $path)) { $err = 'ذخیره‌ی فایل آپلودی انجام نشد.'; $path = null; }
                    $label = 'فایل آپلودی: ' . $f['name'];
                }
            }
            if ($path) {
                list($ok, $text) = backup_restore($path);
                if ($cleanup) @unlink($cleanup);
                if ($ok) { log_action('بازیابی دیتابیس', $label . ' | ' . $text); $msg = $text; }
                else $err = $text;
            }
        }

    } elseif ($act === 'migrate_files') {
        $n = file_migrate_flat(5000);
        log_action('مرتب‌سازی فایل‌های آپلودی', $n . ' فایل به زیرپوشه منتقل شد');
        header('Location: ' . $self . '&ok=migrated&n=' . $n); exit;

    } elseif ($act === 'idle') {
        $v = (int)fa_to_en($_POST['idle_min'] ?? '');
        if ($v < 5 || $v > 1440) $err = 'زمان خروج خودکار باید بین 5 تا 1440 دقیقه باشد.';
        else { save_setting('security.idle_min', (string)$v); log_action('تنظیم خروج خودکار', $v . ' دقیقه'); header('Location: ' . $self . '&ok=idle'); exit; }

    } elseif ($act === 'unlock') {
        $n = db()->exec("DELETE FROM login_attempts");
        log_action('رفع قفل ورود', $n . ' تلاش ناموفق پاک شد');
        header('Location: ' . $self . '&ok=unlock'); exit;

    } elseif ($act === 'purge_logs') {
        $days = (int)fa_to_en($_POST['days'] ?? '');
        if ($days < 30 || $days > 3650) $err = 'تعداد روز باید بین 30 تا 3650 باشد.';
        else {
            $st = db()->prepare("DELETE FROM logs WHERE created_at < ?");
            $st->execute([date('Y-m-d H:i:s', time() - $days * 86400)]);
            log_action('پاکسازی لاگ‌های قدیمی', 'قدیمی‌تر از ' . $days . ' روز | ' . $st->rowCount() . ' لاگ حذف شد');
            header('Location: ' . $self . '&ok=purged&n=' . $st->rowCount()); exit;
        }
    }
}

$okmap = ['saved' => 'پشتیبان روی سرور ذخیره شد.', 'deleted' => 'پشتیبان حذف شد.', 'idle' => 'زمان خروج خودکار ذخیره شد.', 'unlock' => 'قفل‌های ورود برداشته شد.',
          'migrated' => ((int)($_GET['n'] ?? 0)) . ' فایل قدیمی به زیرپوشه‌ها منتقل شد.',
          'purged' => ((int)($_GET['n'] ?? 0)) . ' لاگ قدیمی حذف شد.'];
if (isset($_GET['ok']) && isset($okmap[$_GET['ok']])) $msg = $okmap[$_GET['ok']];

// ---------- داده‌های نمایش ----------
$list = backup_list();
$last = $list ? $list[0]['time'] : 0;
$locked = db()->query("SELECT ip, COUNT(*) c, MAX(created_at) last FROM login_attempts WHERE created_at > '" . date('Y-m-d H:i:s', time() - 900) . "' GROUP BY ip ORDER BY c DESC LIMIT 20")->fetchAll();
$day_fail = (int)db()->query("SELECT COUNT(*) FROM login_attempts WHERE created_at > '" . date('Y-m-d H:i:s', time() - 86400) . "'")->fetchColumn();

// چک‌لیست: [شرح، وضعیت (true = سالم)، راهنما]
$checks = [
    ['HTTPS فعال است', !empty($GLOBALS['_https']), 'روی سرور واقعی حتما HTTPS بگیرید؛ بدون آن رمز و اطلاعات آشکار در شبکه می‌گردد.'],
    ['رمز مدیر، رمز پیش‌فرض نیست', empty($_SESSION['weak_pw']), 'از «کاربران و نقش‌ها» رمز admin را عوض کنید.'],
    ['ابزار پاک‌کردن دیتابیس (tools/reset.php) خاموش است', !(defined('ALLOW_RESET') && ALLOW_RESET === true), 'ALLOW_RESET را از config.php بردارید.'],
    ['پوشه‌ی tools روی سرور نیست', !is_dir(dirname(__DIR__, 2) . '/tools'), 'روی سرور واقعی کل پوشه‌ی tools را حذف کنید.'],
    ['حالت عیب‌یابی (APP_DEBUG) خاموش است', !(defined('APP_DEBUG') && APP_DEBUG), 'نمایش خطا برای کاربر ممکن است مسیر فایل‌ها را لو بدهد.'],
    ['دیتابیس با کاربر root بدون رمز نیست', !(DB_USER === 'root' && DB_PASS === ''), 'یک کاربر مخصوص MySQL با رمز قوی بسازید و در config.php بگذارید.'],
    ['حداقل یک پشتیبان در 7 روز اخیر روی سرور هست', $last > time() - 7 * 86400, 'از بخش پایین «ذخیره روی سرور» بزنید؛ بهتر است نسخه را روی یک سیستم دیگر هم نگه دارید.'],
    ['خروج خودکار کمتر از 8 ساعت است', idle_minutes() <= 480, 'زمان بی‌کاری را پایین‌تر بگذارید.'],
];
?>
<?php if ($msg): ?><p class="ok"><?= e($msg) ?></p><?php endif; ?>
<?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>

<div class="card">
    <h3 style="margin-top:0">چک‌لیست امنیتی</h3>
    <div class="wrap"><table>
        <?php foreach ($checks as $c): ?>
            <tr><td><?= e($c[0]) ?></td><td style="white-space:nowrap"><?= $c[1] ? '<span class="ok">✔ سالم</span>' : '<span class="error">✘ نیاز به اقدام</span>' ?></td><td class="muted"><?= $c[1] ? '' : e($c[2]) ?></td></tr>
        <?php endforeach; ?>
    </table></div>
</div>

<div class="card">
    <h3 style="margin-top:0">پشتیبان‌گیری از دیتابیس</h3>
    <p class="hint">فایل پشتیبان شامل همه‌ی اطلاعات (اشخاص، ماژول‌ها، کاربران و رمزهای هش‌شده، تنظیمات، لاگ‌ها) است؛ مثل رمز با آن رفتار کنید و جای امنی نگه دارید.</p>
    <div class="form-actions" style="margin-bottom:10px">
        <a class="btn" href="<?= e($self) ?>&dl=sql">⬇ دانلود پشتیبان (SQL)</a>
        <?php if (class_exists('ZipArchive')): ?>
            <a class="btn" href="<?= e($self) ?>&dl=zip">⬇ دانلود با فایل‌های پیوست (ZIP)</a>
        <?php endif; ?>
    </div>
    <form method="post" class="inline-setting-bar">
        <input type="hidden" name="act" value="save_backup">
        <?php if (class_exists('ZipArchive')): ?><label><input type="checkbox" name="with_files" value="1" style="width:auto"> همراه فایل‌های پیوست (ZIP)</label><?php endif; ?>
        <button class="light">ذخیره روی سرور</button>
    </form>

    <?php if ($list): ?>
    <h4>نسخه‌های ذخیره‌شده روی سرور</h4>
    <div class="wrap"><table>
        <tr><th>فایل</th><th>زمان</th><th>حجم</th><th>عملیات</th></tr>
        <?php foreach ($list as $b): ?>
        <tr>
            <td dir="ltr" style="text-align:right"><?= e($b['name']) ?></td>
            <td style="white-space:nowrap"><?= e(to_jalali(date('Y-m-d', $b['time'])) . ' ' . date('H:i', $b['time'])) ?></td>
            <td><?= e(file_size_text($b['size'])) ?></td>
            <td>
                <div class="act-btns">
                    <a class="act-btn act-dl" href="<?= e($self) ?>&dl=<?= e(urlencode($b['name'])) ?>">دانلود</a>
                    <form method="post" onsubmit="return confirm('این نسخه حذف شود؟')">
                        <input type="hidden" name="act" value="del_backup"><input type="hidden" name="name" value="<?= e($b['name']) ?>">
                        <button class="act-btn act-del del">حذف</button>
                    </form>
                    <form method="post" onsubmit="var t=prompt('بازیابی، اطلاعات فعلی را جایگزین می‌کند. برای تایید کلمه‌ی RESTORE را تایپ کنید:'); if(t!=='RESTORE') return false; this.confirm_word.value=t; return true;">
                        <input type="hidden" name="act" value="restore"><input type="hidden" name="name" value="<?= e($b['name']) ?>"><input type="hidden" name="confirm_word" value="">
                        <button class="act-btn act-warn">بازیابی</button>
                    </form>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>

<div class="card">
    <h3 style="margin-top:0">بازیابی (Restore) از فایل</h3>
    <p class="error" style="margin:0 0 8px">⚠ بازیابی، اطلاعات فعلی دیتابیس را کاملا با محتوای فایل جایگزین می‌کند. قبل از شروع، خودکار یک «نسخه‌ی ایمنی» از وضعیت فعلی روی سرور ساخته می‌شود.
        بعد از بازیابی ممکن است لازم شود دوباره وارد شوید.</p>
    <form method="post" enctype="multipart/form-data" class="stack" onsubmit="return confirm('مطمئنید؟ اطلاعات فعلی با فایل جایگزین می‌شود.')">
        <input type="hidden" name="act" value="restore">
        <div class="grid">
            <div><label>فایل پشتیبان (.sql یا .zip) — فقط فایلی که همین سامانه ساخته</label><input type="file" name="file" accept=".sql,.zip" required></div>
            <div><label>برای تایید بنویسید: RESTORE</label><input type="text" name="confirm_word" dir="ltr" autocomplete="off" required></div>
        </div>
        <div class="form-actions"><button class="btn">بازیابی</button></div>
        <span class="hint">حداکثر حجم آپلود سرور: <?= e(ini_get('upload_max_filesize')) ?> (اگر فایل بزرگ‌تر است، آن را در پوشه‌ی backups روی سرور بگذارید تا در لیست بالا بیاید).</span>
    </form>
</div>

<div class="card">
    <h3 style="margin-top:0">قفل‌های ورود</h3>
    <p>تلاش‌های ناموفق ورود در 24 ساعت اخیر: <b><?= $day_fail ?></b></p>
    <?php if ($locked): ?>
        <div class="wrap"><table>
            <tr><th>IP</th><th>تلاش ناموفق (15 دقیقه‌ی اخیر)</th><th>آخرین تلاش</th></tr>
            <?php foreach ($locked as $l): ?>
                <tr><td dir="ltr" style="text-align:right"><?= e($l['ip']) ?></td><td><?= (int)$l['c'] ?><?= $l['c'] >= 5 ? ' <span class="error">(قفل)</span>' : '' ?></td><td><?= e(to_jalali(substr($l['last'], 0, 10)) . ' ' . substr($l['last'], 11, 5)) ?></td></tr>
            <?php endforeach; ?>
        </table></div>
    <?php else: ?><p class="muted">در 15 دقیقه‌ی اخیر تلاش ناموفقی نبوده است.</p><?php endif; ?>
    <form method="post" onsubmit="return confirm('همه‌ی قفل‌ها و سابقه‌ی تلاش‌های ناموفق پاک شود؟')">
        <input type="hidden" name="act" value="unlock"><button class="light">رفع همه‌ی قفل‌ها</button>
    </form>
</div>

<div class="card">
    <h3 style="margin-top:0">پوشه‌بندی فایل‌های آپلودی</h3>
    <?php $flat = 0; foreach ((array)@scandir(rtrim(UPLOAD_DIR, '/\\')) as $ff) if (preg_match('/^[a-f0-9]{32}$/', $ff)) $flat++; ?>
    <p class="hint">فایل‌های جدید خودکار در زیرپوشه‌های 256تایی (دو حرف اول نام) ذخیره می‌شوند تا با زیاد شدن فایل‌ها سرعت کم نشود.
        <?= $flat ? '<b>' . $flat . '</b> فایل قدیمی هنوز مستقیم در پوشه‌ی uploads است.' : 'همه‌ی فایل‌ها مرتب هستند.' ?></p>
    <?php if ($flat): ?><form method="post"><input type="hidden" name="act" value="migrate_files"><button class="light">مرتب‌سازی فایل‌های قدیمی (هر بار تا 5000 فایل)</button></form><?php endif; ?>
</div>

<div class="card">
    <h3 style="margin-top:0">خروج خودکار و پاکسازی لاگ</h3>
    <form method="post" class="inline-setting-bar">
        <input type="hidden" name="act" value="idle">
        <label>خروج خودکار بعد از بی‌کاری (دقیقه):</label>
        <input type="text" name="idle_min" value="<?= idle_minutes() ?>" inputmode="numeric" style="max-width:100px">
        <button class="btn">ذخیره</button>
    </form>
    <form method="post" class="inline-setting-bar" style="margin-top:10px" onsubmit="return confirm('لاگ‌های قدیمی حذف شوند؟ برگشت‌پذیر نیست.')">
        <input type="hidden" name="act" value="purge_logs">
        <label>حذف لاگ‌های قدیمی‌تر از (روز):</label>
        <input type="text" name="days" value="365" inputmode="numeric" style="max-width:100px">
        <button class="light">پاکسازی</button>
    </form>
</div>
