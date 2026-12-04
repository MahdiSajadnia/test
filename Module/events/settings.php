<?php
/**
 * تب تنظیمات ماژول «یادآوری مناسبت‌ها» (تنظیمات ← ماژول‌ها ← یادآوری مناسبت‌ها، فقط مدیر)
 * چند فرم جدا در یک صفحه (فیلد do): save (ذخیره) ، test (ارسال تستی) ، run (اجرای دستی بررسی امروز) ، newkey (کلید جدید کرون)
 * نتیجه عملیات با «پیام یک‌بارمصرف» در سشن نشان داده می‌شود (الگوی POST → redirect → GET).
 */
$do = (string)($_POST['do'] ?? '');

$flash = function ($type, $text) {
    $_SESSION['evt_flash'] = [$type, $text];
    header('Location: settings.php?tab=events');
    exit;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if ($do === 'save') {
        save_setting('events.enabled', !empty($_POST['enabled']) ? '1' : '0');
        save_setting('events.via_msg', !empty($_POST['via_msg']) ? '1' : '0');
        // روزهای یادآوری: اعداد صحیح ۰ تا ۳۶۵
        $days = [];
        foreach (preg_split('/[,\s،]+/u', fa_to_en((string)($_POST['days'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) as $d) {
            if (ctype_digit($d) && (int)$d <= 365) $days[(int)$d] = (int)$d;
        }
        save_setting('events.days', $days ? implode(',', $days) : '3,1,0');
        save_setting('events.hour', (string)max(0, min(23, (int)($_POST['hour'] ?? 8))));
        $tpl = trim(str_replace("\r", '', (string)($_POST['template'] ?? '')));
        save_setting('events.template', mb_substr($tpl, 0, 1000));      // خالی = قالب پیش‌فرض
        log_action('ذخیره تنظیمات مناسبت‌ها');
        $flash('ok', 'تنظیمات ذخیره شد.');
    }

    if ($do === 'test') {
        $text = "این یک پیام تستی از ماژول مناسبت‌های " . org_name() . " است.\nاگر این پیام را دریافت کرده‌اید، تنظیمات ارسال درست کار می‌کند. ✅\n\nتاریخ ارسال: " . evt_fmt_jalali(evt_today_ts(), true);
        list($ok, $msg) = evt_send('پیام تستی - مناسبت‌ها', $text);
        evt_log('ارسال تستی', $ok, $msg);
        $flash($ok ? 'ok' : 'error', ($ok ? 'ارسال تست انجام شد. ' : 'ارسال تست ناموفق بود. ') . $msg);
    }

    if ($do === 'run') {
        $r = evt_run();
        log_action('اجرای دستی یادآوری مناسبت‌ها', evt_result_text($r));
        $flash($r['failed'] ? 'error' : 'ok', evt_result_text($r) . ($r['sent'] + $r['failed'] === 0 ? ' (امروز نوبت یادآوری هیچ مناسبتی نیست یا قبلا ارسال شده)' : ''));
    }

    if ($do === 'newkey') {
        save_setting('events.cron_key', bin2hex(random_bytes(16)));
        log_action('ساخت کلید جدید کرون مناسبت‌ها');
        $flash('ok', 'کلید جدید ساخته شد. آدرس کرون قبلی دیگر کار نمی‌کند.');
    }
}

// ---------- نمایش ----------
$msg = $_SESSION['evt_flash'] ?? null;
unset($_SESSION['evt_flash']);

if (evt_opt('cron_key') === '') save_setting('events.cron_key', bin2hex(random_bytes(16)));   // اولین باز شدن: کلید ساخته می‌شود

$hour = max(0, min(23, (int)evt_opt('hour', 8)));
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$cron_url = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/')
          . '/Module/events/cron.php?key=' . evt_opt('cron_key');
$last_check = (int)evt_opt('last_check', 0);
$nets = function_exists('ntf_networks') ? array_keys(ntf_networks()) : null;      // null = ماژول notify نیست
?>
<div class="box stack wide">
    <?php if ($msg): ?><p class="<?= $msg[0] === 'ok' ? 'ok' : 'error' ?>" style="white-space:pre-line"><?= e($msg[1]) ?></p><?php endif; ?>

    <p class="muted">چند روز قبل از هر مناسبت (و در خودِ روز مناسبت) یک پیام یادآوری ارسال می‌شود. روزهای یادآوری، مقصد و قالب پیام برای همه مناسبت‌ها یکسان است.
        هر یادآوری برای هر مناسبت فقط یک بار می‌رود.</p>

    <div class="muted" style="background:#f3f4f6;padding:10px;border-radius:6px;line-height:1.9">
        امروز: <b><?= e(today_text()) ?></b> — ساعت سرور: <b><?= e(date('H:i')) ?></b><br>
        وضعیت: <b><?= evt_opt('enabled', '0') === '1' ? '✅ فعال' : '⛔ غیرفعال' ?></b>
        — ساعت بررسی روزانه: <b><?= sprintf('%02d:00', $hour) ?></b>
        — آخرین بررسی خودکار: <b><?= $last_check ? e(to_jalali(date('Y-m-d', $last_check)) . ' ' . date('H:i', $last_check)) : 'هنوز نشده' ?></b><br>
        آخرین اجرا: <b><?= e(evt_opt('last_run', 'هنوز اجرا نشده')) ?></b>
    </div>

    <form method="post">
        <input type="hidden" name="do" value="save">
        <label><input type="checkbox" name="enabled" value="1" style="width:auto" <?= evt_opt('enabled', '0') === '1' ? 'checked' : '' ?>> یادآوری خودکار فعال باشد</label>

        <h4>مقصد ارسال</h4>
        <label><input type="checkbox" name="via_msg" value="1" style="width:auto" <?= evt_opt('via_msg', '1') === '1' ? 'checked' : '' ?>> ارسال به پیام‌رسان‌ها (روبیکا / بله / تلگرام)</label>
        <span class="hint">
            <?php if ($nets === null): ?>⚠️ ماژول «اطلاع‌رسانی مجازی» (notify) نصب نیست.
            <?php elseif (!$nets): ?>⚠️ هنوز هیچ پیام‌رسانی تنظیم نشده؛ در «تنظیمات ← ماژول‌ها ← اطلاع‌رسانی مجازی» توکن و چت‌آیدی را وارد کنید.
            <?php else: ?>پیام‌رسان‌های تنظیم‌شده: <b><?= e(implode('، ', $nets)) ?></b> (همان تنظیمات ماژول اطلاع‌رسانی مجازی).<?php endif; ?>
        </span>

        <h4>یادآوری</h4>
        <label>روزهای یادآوری</label>
        <input type="text" name="days" value="<?= e(implode(',', evt_days())) ?>" placeholder="3,1,0" style="direction:ltr">
        <span class="hint">چند روز قبل از هر مناسبت پیام برود (با کاما جدا کنید). عدد ۰ یعنی روز خودِ مناسبت.</span>

        <label>ساعت بررسی روزانه</label>
        <select name="hour">
            <?php for ($h = 0; $h < 24; $h++): ?><option value="<?= $h ?>" <?= $h === $hour ? 'selected' : '' ?>><?= sprintf('%02d:00', $h) ?></option><?php endfor; ?>
        </select>

        <label>قالب پیام یادآوری</label>
        <textarea name="template" rows="5"><?= e(evt_opt('template', evt_default_template())) ?></textarea>
        <span class="hint">این متغیرها موقع ارسال با مقدار واقعی همان مناسبت جایگزین می‌شوند:
            <code>{title}</code> عنوان ·
            <code>{date_shamsi}</code> تاریخ شمسی با نام روز (مثل «شنبه، ۱۵ اسفند ۱۴۰۴») ·
            <code>{date_gregorian}</code> میلادی ·
            <code>{date_hijri}</code> قمری (تقریبی) ·
            <code>{days_left}</code> «۳ روز مانده» یا «امروز است 🎉». برای قالب پیش‌فرض، کادر را خالی بگذارید.</span>

        <button class="btn">ذخیره تنظیمات</button>
    </form>

    <hr>
    <h4>ابزار مدیریت</h4>
    <form method="post"><input type="hidden" name="do" value="test"><button class="light">ارسال پیام تستی</button></form>
    <form method="post" onsubmit="return confirm('بررسی همین الان انجام شود؟ یادآوری‌های امروز که قبلا نرفته‌اند ارسال می‌شوند.')">
        <input type="hidden" name="do" value="run"><button class="light">اجرای دستی بررسی امروز</button>
    </form>
    <span class="hint">اجرای دستی به مناسبتی که یادآوری همان روزش قبلا رفته دوباره ارسال نمی‌کند.</span>

    <hr>
    <h4>زمان‌بندی</h4>
    <p class="muted">بدون هیچ کاری هم ارسال انجام می‌شود: وقتی ماژول فعال است و ساعت بررسی گذشته، اولین کاربری که به سامانه وارد شود (روزی یک بار)
        بررسی را فعال می‌کند. اگر مطمئن می‌خواهید حتی بدون ورود کسی ارسال شود، یک کرون (در ویندوز: Task Scheduler) هر ساعت یا روزی یک بار بسازید:</p>
    <label>دستور (CLI)</label>
    <input type="text" readonly value="php <?= e(str_replace('\\', '/', __DIR__)) ?>/cron.php" onclick="this.select()" style="direction:ltr">
    <label>یا آدرس وب</label>
    <input type="text" readonly value="<?= e($cron_url) ?>" onclick="this.select()" style="direction:ltr">
    <form method="post" onsubmit="return confirm('کلید عوض شود؟ آدرس کرون قبلی از کار می‌افتد.')">
        <input type="hidden" name="do" value="newkey"><button class="light">ساخت کلید جدید برای آدرس وب</button>
    </form>
</div>
