<?php
/**
 * تب تنظیمات ماژول «تبریک خودکار» (تنظیمات ← ماژول‌ها ← تبریک خودکار، فقط مدیر)
 * چند فرم جدا در یک صفحه (فیلد do): save (ذخیره) ، test (پیامک تست) ، check (بررسی متولدین امروز) ،
 * run (اجرای دستی امروز) ، newkey (کلید جدید کرون)
 * نتیجه عملیات با «پیام یک‌بارمصرف» در سشن نشان داده می‌شود (الگوی POST → redirect → GET).
 */
$do = (string)($_POST['do'] ?? '');

// پیام یک‌بارمصرف [نوع, متن]
$flash = function ($type, $text) {
    $_SESSION['grt_flash'] = [$type, $text];
    header('Location: settings.php?tab=greetings');
    exit;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if ($do === 'save') {
        $var = trim((string)($_POST['var'] ?? ''));
        save_setting('greetings.enabled', !empty($_POST['enabled']) ? '1' : '0');
        save_setting('greetings.pattern',  mb_substr(trim((string)($_POST['pattern'] ?? '')), 0, 50));
        save_setting('greetings.var',      preg_match('/^\w{1,50}$/', $var) ? $var : 'name');
        save_setting('greetings.hour',   (string)max(0, min(23, (int)($_POST['hour'] ?? 9))));
        save_setting('greetings.minute', (string)max(0, min(59, (int)($_POST['minute'] ?? 0))));
        save_setting('greetings.name_mode', ($_POST['name_mode'] ?? '') === 'first' ? 'first' : 'full');

        // دسته‌بندی‌های مجاز: فقط گزینه‌های معتبر (لیست تنظیمات عمومی + «بدون دسته‌بندی»)
        $valid = person_categories() + ['__none__' => ''];
        $cats = [];
        foreach ((array)($_POST['cats'] ?? []) as $c) {
            if (is_string($c) && isset($valid[$c])) $cats[] = $c;
        }
        save_setting('greetings.cats', implode("\n", $cats));

        log_action('ذخیره تنظیمات تبریک خودکار');
        $flash('ok', 'تنظیمات ذخیره شد.');
    }

    if ($do === 'test') {
        $mobile = grt_normalize_mobile($_POST['test_mobile'] ?? '');
        $name = trim((string)($_POST['test_name'] ?? ''));
        if (!$mobile)              $flash('error', 'شماره موبایل تست معتبر نیست. نمونه: 09121234567');
        if (!grt_panel_ready())    $flash('error', 'ابتدا اطلاعات پنل پیامک را در «تنظیمات ← اتصال‌دهنده» کامل کنید.');
        if ($name === '') $name = 'تست';
        list($ok, $msg) = grt_send_sms($mobile, $name);
        grt_log(null, $name, $mobile, 'test', $ok, $msg);
        log_action('پیامک تست تبریک', $mobile . ($ok ? ' - موفق' : ' - ناموفق'));
        $flash($ok ? 'ok' : 'error', ($ok ? 'ارسال تست موفق بود. ' : 'ارسال تست ناموفق بود. ') . $msg);
    }

    if ($do === 'check') {
        $names = [];
        $born = [];
        foreach (grt_people() as $p) {
            if ($p['next'] && $p['next']['days'] === 0) $born[] = $p;
        }
        foreach (grt_attach($born) as $p) {
            list($m, $why) = grt_eligibility($p);
            $names[] = grt_sms_name($p) . ($m ? '' : " ($why)");
        }
        $flash('ok', 'متولدین امروز (' . to_jalali(date('Y-m-d')) . '): ' . count($names) . ' نفر' . ($names ? ' — ' . implode('، ', $names) : ''));
    }

    if ($do === 'run') {
        $r = grt_run('manual');
        $flash(isset($r['skip']) || !empty($r['failed']) ? 'error' : 'ok', grt_result_text($r));
    }

    if ($do === 'newkey') {
        save_setting('greetings.cron_key', bin2hex(random_bytes(16)));
        log_action('ساخت کلید جدید کرون تبریک خودکار');
        $flash('ok', 'کلید جدید ساخته شد. آدرس کرون قبلی دیگر کار نمی‌کند.');
    }
}

// ---------- نمایش ----------
$msg = $_SESSION['grt_flash'] ?? null;
unset($_SESSION['grt_flash']);

if (grt_opt('cron_key') === '') {                      // اولین باز شدن تنظیمات: کلید کرون ساخته می‌شود
    save_setting('greetings.cron_key', bin2hex(random_bytes(16)));
}

$cats_all = person_categories();
$cats_sel = grt_selected_cats();
$hour   = max(0, min(23, (int)grt_opt('hour', 9)));
$minute = max(0, min(59, (int)grt_opt('minute', 0)));
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$cron_url = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/')
          . '/Module/greetings/cron.php?key=' . grt_opt('cron_key');
$last_check = (int)grt_opt('last_check', 0);
?>
<div class="box stack wide">
    <?php if ($msg): ?><p class="<?= $msg[0] === 'ok' ? 'ok' : 'error' ?>" style="white-space:pre-line"><?= e($msg[1]) ?></p><?php endif; ?>

    <p class="muted">در ساعت تعیین‌شده، به هر «شخص حقیقی» که امروز (به تاریخ شمسی) تولدش است و موبایل معتبر دارد، پیامک پترنی تبریک ارسال می‌شود.
        هر نفر در هر روز فقط یک پیامک موفق می‌گیرد. اشخاص حقوقی تاریخ تولد ندارند و شامل نمی‌شوند.</p>

    <div class="muted" style="background:#f3f4f6;padding:10px;border-radius:6px;line-height:1.9">
        امروز: <b><?= e(today_text()) ?></b> — ساعت سرور: <b><?= e(date('H:i')) ?></b><br>
        وضعیت: <b><?= grt_opt('enabled', '0') === '1' ? '✅ فعال' : '⛔ غیرفعال' ?></b>
        — ساعت ارسال: <b><?= sprintf('%02d:%02d', $hour, $minute) ?></b>
        — آخرین بررسی خودکار: <b><?= $last_check ? e(to_jalali(date('Y-m-d', $last_check)) . ' ' . date('H:i', $last_check)) : 'هنوز نشده' ?></b><br>
        آخرین ارسال: <b><?= e(grt_opt('last_run', 'هنوز ارسالی انجام نشده')) ?></b>
        <?php if (!grt_panel_ready()): ?><br><span style="color:#b91c1c">⚠️ اطلاعات پنل پیامک (اتصال‌دهنده) یا کد پترن کامل نیست؛ ارسالی انجام نمی‌شود.</span><?php endif; ?>
    </div>

    <form method="post">
        <input type="hidden" name="do" value="save">
        <label><input type="checkbox" name="enabled" value="1" style="width:auto" <?= grt_opt('enabled', '0') === '1' ? 'checked' : '' ?>> ارسال خودکار تبریک فعال باشد</label>

        <h4>پیامک (پترن)</h4>
        <p class="hint">نام‌کاربری، رمز و سرشماره‌ی پنل پیامک در <a href="settings.php?tab=connectors&ct=sms">تنظیمات ← اتصال‌دهنده ← پیامک</a> است؛ این‌جا فقط قالب همین ماژول (کد پترن و نام متغیر) می‌ماند.</p>
        <label>کد پترن</label>
        <input type="text" name="pattern" value="<?= e(grt_opt('pattern')) ?>" autocomplete="off" style="direction:ltr">
        <label>نام متغیر پترن برای «نام فرد»</label>
        <input type="text" name="var" value="<?= e(grt_opt('var', 'name')) ?>" autocomplete="off" style="direction:ltr">
        <span class="hint">مثلا اگر متن پترن شما «%name% عزیز، تولدت مبارک» است همان <b>name</b>.</span>

        <label>نام در پیامک</label>
        <select name="name_mode">
            <option value="full"  <?= grt_opt('name_mode', 'full') === 'full'  ? 'selected' : '' ?>>نام و نام خانوادگی</option>
            <option value="first" <?= grt_opt('name_mode', 'full') === 'first' ? 'selected' : '' ?>>فقط نام</option>
        </select>

        <label>ساعت ارسال</label>
        <div style="display:flex;gap:8px;direction:ltr">
            <select name="hour">
                <?php for ($h = 0; $h < 24; $h++): ?><option value="<?= $h ?>" <?= $h === $hour ? 'selected' : '' ?>><?= sprintf('%02d', $h) ?></option><?php endfor; ?>
            </select>
            <span style="align-self:center">:</span>
            <select name="minute">
                <?php for ($m = 0; $m < 60; $m += 5): ?><option value="<?= $m ?>" <?= $m === $minute ? 'selected' : '' ?>><?= sprintf('%02d', $m) ?></option><?php endfor; ?>
            </select>
        </div>

        <label>ارسال فقط برای این دسته‌بندی‌ها</label>
        <?php foreach ($cats_all + ['__none__' => 'بدون دسته‌بندی'] as $cv => $cl): ?>
            <label style="margin-top:4px"><input type="checkbox" name="cats[]" value="<?= e($cv) ?>" style="width:auto" <?= in_array((string)$cv, $cats_sel, true) ? 'checked' : '' ?>> <?= e($cl) ?></label>
        <?php endforeach; ?>
        <span class="hint">اگر هیچ‌کدام تیک نخورده باشد، برای همه دسته‌بندی‌ها (و بدون دسته‌بندی) ارسال می‌شود.
            گزینه‌ها از «تنظیمات عمومی ← لیست دسته‌بندی اشخاص» می‌آیند.</span>

        <button class="btn">ذخیره تنظیمات</button>
    </form>

    <hr>
    <h4>تست ارسال پیامک</h4>
    <form method="post">
        <input type="hidden" name="do" value="test">
        <label>شماره موبایل تست</label>
        <input type="text" name="test_mobile" placeholder="09xxxxxxxxx" style="direction:ltr">
        <label>نام تستی</label>
        <input type="text" name="test_name" placeholder="مثلا علی رضایی">
        <button class="btn">ارسال تست</button>
    </form>

    <hr>
    <h4>ابزار مدیریت</h4>
    <form method="post"><input type="hidden" name="do" value="check"><button class="light">بررسی متولدین امروز (بدون ارسال)</button></form>
    <form method="post" onsubmit="return confirm('پیامک تبریک برای متولدین امروز که هنوز دریافت نکرده‌اند ارسال شود؟')">
        <input type="hidden" name="do" value="run"><button class="light">اجرای دستی ارسال امروز</button>
    </form>
    <span class="hint">اجرای دستی به کسانی که امروز پیامک موفق گرفته‌اند دوباره ارسال نمی‌کند.</span>

    <hr>
    <h4>زمان‌بندی</h4>
    <p class="muted">بدون هیچ کاری هم ارسال انجام می‌شود: وقتی ماژول فعال است و ساعت ارسال گذشته، اولین کاربری که به سامانه وارد شود (حداکثر هر ۱۰ دقیقه)
        ارسال را فعال می‌کند. اگر مطمئن می‌خواهید حتی بدون ورود کسی ارسال شود، یک کرون (در ویندوز: Task Scheduler) هر ۱۰ دقیقه بسازید:</p>
    <label>دستور (CLI)</label>
    <input type="text" readonly value="php <?= e(str_replace('\\', '/', __DIR__)) ?>/cron.php" onclick="this.select()" style="direction:ltr">
    <label>یا آدرس وب</label>
    <input type="text" readonly value="<?= e($cron_url) ?>" onclick="this.select()" style="direction:ltr">
    <form method="post" onsubmit="return confirm('کلید عوض شود؟ آدرس کرون قبلی از کار می‌افتد.')">
        <input type="hidden" name="do" value="newkey"><button class="light">ساخت کلید جدید برای آدرس وب</button>
    </form>
</div>
