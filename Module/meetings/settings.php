<?php
/**
 * تنظیمات ماژول «صورتجلسات» — settings.php?tab=modules&mod=meetings (فقط مدیر)
 *  - روشن/خاموش کردن پیامک ابلاغ مصوبه هنگام ثبت/ویرایش صورتجلسه برای مسئول یا مسئولان
 *  - روشن/خاموش کردن یادآوری خودکار مهلت مصوبات (چند روز مانده و روز موعد، قابل تنظیم) + ساعت ارسال
 *  - انتخاب روش پیامک: مستقیم (Edge با متن دلخواه) یا پترنی (ippanel)
 *  - ارسال تست، اجرای دستی یادآوری امروز، کرون
 */
$do = (string)($_POST['do'] ?? '');

$flash = function ($type, $text) {
    $_SESSION['mtg_set_flash'] = [$type, $text];
    header('Location: settings.php?tab=meetings');
    exit;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if ($do === 'save') {
        $mode = ($_POST['sms_mode'] ?? '') === 'pattern' ? 'pattern' : 'edge';
        save_setting('meetings.sms_mode', $mode);
        save_setting('meetings.notify_on_assign', !empty($_POST['notify_on_assign']) ? '1' : '0');
        save_setting('meetings.remind_enabled', !empty($_POST['remind_enabled']) ? '1' : '0');

        // روزهای یادآوری: اعداد صحیح ۰ تا ۳۶۵ (۰ = روز موعد)
        $days = [];
        foreach (preg_split('/[,\s،]+/u', fa_to_en((string)($_POST['remind_days'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) as $d) {
            if (ctype_digit($d) && (int)$d <= 365) $days[(int)$d] = (int)$d;
        }
        rsort($days);
        save_setting('meetings.remind_days', $days ? implode(',', $days) : '3,1,0');

        save_setting('meetings.remind_hour', (string)max(0, min(23, (int)($_POST['remind_hour'] ?? 9))));
        save_setting('meetings.remind_minute', (string)max(0, min(59, (int)($_POST['remind_minute'] ?? 0))));

        // قالب‌های مستقیم و کدهای پترن
        $tpl_assign = trim(str_replace("\r", '', (string)($_POST['tpl_assign'] ?? '')));
        $tpl_remind = trim(str_replace("\r", '', (string)($_POST['tpl_remind'] ?? '')));
        save_setting('meetings.tpl_assign', mb_substr($tpl_assign, 0, 1000));
        save_setting('meetings.tpl_remind', mb_substr($tpl_remind, 0, 1000));

        save_setting('meetings.pattern_assign', mb_substr(trim((string)($_POST['pattern_assign'] ?? '')), 0, 60));
        save_setting('meetings.vars_assign',    mb_substr(trim((string)($_POST['vars_assign'] ?? '')), 0, 120));
        save_setting('meetings.pattern_remind', mb_substr(trim((string)($_POST['pattern_remind'] ?? '')), 0, 60));
        save_setting('meetings.vars_remind',    mb_substr(trim((string)($_POST['vars_remind'] ?? '')), 0, 120));

        log_action('ذخیره تنظیمات صورتجلسات');
        $flash('ok', 'تنظیمات ماژول صورتجلسات ذخیره شد.');
    }

    if ($do === 'test') {
        $mobile = cn_mobile($_POST['test_mobile'] ?? '');
        $kind   = ($_POST['test_kind'] ?? '') === 'remind' ? 'remind' : 'assign';
        if (!$mobile) $flash('error', 'شماره موبایل تست معتبر نیست. نمونه: 09121234567');
        if (!mtg_sms_ready($kind)) $flash('error', 'تنظیمات پنل پیامک (اتصال‌دهنده یا کد پترن) کامل نیست.');

        $vars = [
            'name'         => 'کاربر تست',
            'meeting'      => 'جلسه هماهنگی آزمایشی',
            'meeting_no'   => mtg_next_no(),
            'meeting_date' => to_jalali(date('Y-m-d')),
            'resolution'   => 'پیگیری تهیه تجهیزات مورد نیاز مرکز',
            'due_date'     => to_jalali(date('Y-m-d', strtotime('+2 days'))),
            'days_left'    => 2,
        ];
        list($ok, $resp) = mtg_send_sms_one($mobile, $kind, $vars);
        mtg_log_sms(null, null, null, 'تست مدیر', $mobile, 'test', null, $ok, $resp);
        log_action('پیامک تست صورتجلسات', $mobile . ($ok ? ' - موفق' : ' - ناموفق'));
        $flash($ok ? 'ok' : 'error', ($ok ? 'پیامک تست ارسال شد. ' : 'ارسال تست ناموفق بود. ') . $resp);
    }

    if ($do === 'run') {
        $r = mtg_run_reminders('manual');
        if (isset($r['skip'])) {
            $flash('error', 'اجرا نشد: ' . $r['skip']);
        }
        $txt = 'مصوبات مهلت‌دار فعال بررسی‌شده: ' . $r['checked']
             . ' | مشمول امروز: ' . $r['matched']
             . ' | ارسال موفق: ' . $r['sent']
             . ' | ناموفق: ' . $r['failed']
             . ' | قبلا ارسال‌شده: ' . $r['already']
             . ' | بدون موبایل: ' . $r['no_mobile'];
        $flash($r['failed'] > 0 ? 'error' : 'ok', $txt);
    }

    if ($do === 'newkey') {
        save_setting('meetings.cron_key', bin2hex(random_bytes(16)));
        log_action('ساخت کلید جدید کرون صورتجلسات');
        $flash('ok', 'کلید جدید کرون ساخته شد.');
    }
}

// نمایش صفحه
$msg = $_SESSION['mtg_set_flash'] ?? null;
unset($_SESSION['mtg_set_flash']);

if (mtg_opt('cron_key') === '') {
    save_setting('meetings.cron_key', bin2hex(random_bytes(16)));
}

$mode        = mtg_sms_mode();
$hour        = max(0, min(23, (int)mtg_opt('remind_hour', 9)));
$minute      = max(0, min(59, (int)mtg_opt('remind_minute', 0)));
$last_check  = (int)mtg_opt('last_check', 0);
$scheme      = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$cron_url    = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/')
             . '/Module/meetings/cron.php?key=' . mtg_opt('cron_key');
$edge_ok     = cn_edge_ready();
$pat_ok      = cn_sms_pattern_ready();
?>
<div class="box stack wide">
    <?php if ($msg): ?><p class="<?= $msg[0] === 'ok' ? 'ok' : 'error' ?>" style="white-space:pre-line"><?= e($msg[1]) ?></p><?php endif; ?>

    <div class="muted" style="background:var(--surface-2);border:1px solid var(--c-line);padding:12px 14px;border-radius:12px;line-height:1.95">
        امروز: <b><?= e(today_text()) ?></b> — ساعت سرور: <b><?= e(date('H:i')) ?></b><br>
        وضعیت اتصال پیامک مستقیم (Edge): <b><?= $edge_ok ? '✅ آماده' : '⛔ تنظیم‌نشده' ?></b>
        — پیامک پترنی (ippanel): <b><?= $pat_ok ? '✅ آماده' : '⛔ تنظیم‌نشده' ?></b><br>
        ساعت بررسی روزانه یادآوری‌ها: <b><?= sprintf('%02d:%02d', $hour, $minute) ?></b>
        — آخرین بررسی خودکار: <b><?= $last_check ? e(to_jalali(date('Y-m-d', $last_check)) . ' ' . date('H:i', $last_check)) : 'هنوز نشده' ?></b><br>
        آخرین اجرای یادآوری: <b><?= e(mtg_opt('last_run', 'هنوز ارسالی انجام نشده')) ?></b>
        <?php if (!$edge_ok && !$pat_ok): ?>
            <br><span style="color:var(--c-err, #b91c1c)">⚠️ هنوز اطلاعات پنل پیامک در <a href="settings.php?tab=connectors&ct=sms">تنظیمات ← اتصال‌دهنده ← پیامک</a> وارد نشده است.</span>
        <?php endif; ?>
    </div>

    <form method="post">
        <input type="hidden" name="do" value="save">

        <h4>۱) روش ارسال پیامک</h4>
        <div class="chkgrp">
            <label><input type="radio" name="sms_mode" value="edge" <?= $mode === 'edge' ? 'checked' : '' ?>> پیامک مستقیم با متن کامل (اتصال‌دهنده پیامک مستقیم / Edge)</label>
            <label><input type="radio" name="sms_mode" value="pattern" <?= $mode === 'pattern' ? 'checked' : '' ?>> پیامک پترنی (اتصال‌دهنده پیامک پترنی ippanel)</label>
        </div>

        <h4>۲) اطلاع‌رسانی هنگام ثبت مسئول مصوبه</h4>
        <label><input type="checkbox" name="notify_on_assign" value="1" style="width:auto" <?= mtg_opt('notify_on_assign', '1') === '1' ? 'checked' : '' ?>> وقتی مصوبه‌ای دارای مسئول است (و تیک اطلاع‌رسانی پیامکی کنار مصوبه روشن باشد)، بلافاصله پیامک ابلاغ برای فرد یا افراد مسئول ارسال شود</label>

        <div data-mtg-mode="edge">
            <label>قالب پیامک ابلاغ مصوبه</label>
            <textarea name="tpl_assign" rows="4"><?= e(mtg_opt('tpl_assign') !== '' ? mtg_opt('tpl_assign') : mtg_default_assign_tpl()) ?></textarea>
            <span class="hint">متغیرهای قابل استفاده: <code>{name}</code> نام مسئول · <code>{meeting}</code> عنوان جلسه · <code>{meeting_no}</code> شماره جلسه · <code>{meeting_date}</code> تاریخ جلسه · <code>{resolution}</code> متن مصوبه · <code>{due_date}</code> مهلت · <code>{due_line}</code> سطر مهلت (در صورت وجود) · <code>{org}</code> نام موسسه.</span>
        </div>

        <div data-mtg-mode="pattern" style="display:none">
            <div class="grid">
                <div>
                    <label>کد پترن ابلاغ مصوبه</label>
                    <input type="text" name="pattern_assign" value="<?= e(mtg_opt('pattern_assign')) ?>" dir="ltr">
                </div>
                <div>
                    <label>نام متغیرهای پترن ابلاغ (با کاما)</label>
                    <input type="text" name="vars_assign" value="<?= e(mtg_opt('vars_assign', 'name,meeting,resolution,due_date')) ?>" dir="ltr">
                </div>
            </div>
            <span class="hint">متغیرهای پشتیبانی‌شده: <code>name, meeting, meeting_no, meeting_date, resolution, due_date</code></span>
        </div>

        <h4>۳) یادآوری خودکار مهلت مصوبات (چند روز مانده و روز موعد)</h4>
        <label><input type="checkbox" name="remind_enabled" value="1" style="width:auto" <?= mtg_opt('remind_enabled', '1') === '1' ? 'checked' : '' ?>> یادآوری خودکار پیامکی برای مصوبات مهلت‌دار دارای مسئول فعال باشد</label>

        <div class="grid">
            <div>
                <label>روزهای یادآوری مهلت (با کاما جدا کنید)</label>
                <input type="text" name="remind_days" value="<?= e(implode(',', mtg_remind_days())) ?>" placeholder="3,1,0" dir="ltr">
                <span class="hint">مثال: <code>3,1,0</code> یعنی ۳ روز مانده، ۱ روز مانده و در روز خودِ موعد (<code>0</code> = روز موعد).</span>
            </div>
            <div>
                <label>ساعت و دقیقه ارسال روزانه</label>
                <div style="display:flex;gap:8px;align-items:center">
                    <select name="remind_hour">
                        <?php for ($h = 0; $h < 24; $h++): ?><option value="<?= $h ?>" <?= $h === $hour ? 'selected' : '' ?>>ساعت <?= sprintf('%02d', $h) ?></option><?php endfor; ?>
                    </select>
                    <select name="remind_minute">
                        <?php for ($mn = 0; $mn < 60; $mn += 5): ?><option value="<?= $mn ?>" <?= $mn === $minute ? 'selected' : '' ?>>دقیقه <?= sprintf('%02d', $mn) ?></option><?php endfor; ?>
                    </select>
                </div>
            </div>
        </div>

        <div data-mtg-mode="edge">
            <label>قالب پیامک یادآوری مهلت</label>
            <textarea name="tpl_remind" rows="4"><?= e(mtg_opt('tpl_remind') !== '' ? mtg_opt('tpl_remind') : mtg_default_remind_tpl()) ?></textarea>
            <span class="hint">علاوه بر متغیرهای بالا: <code>{days_left}</code> تعداد روز مانده (عدد) · <code>{days_text}</code> متن خوانا (مثل «۳ روز مانده به مهلت» یا «امروز روز موعد است»).</span>
        </div>

        <div data-mtg-mode="pattern" style="display:none">
            <div class="grid">
                <div>
                    <label>کد پترن یادآوری مهلت</label>
                    <input type="text" name="pattern_remind" value="<?= e(mtg_opt('pattern_remind')) ?>" dir="ltr">
                </div>
                <div>
                    <label>نام متغیرهای پترن یادآوری (با کاما)</label>
                    <input type="text" name="vars_remind" value="<?= e(mtg_opt('vars_remind', 'name,meeting,resolution,due_date,days_left')) ?>" dir="ltr">
                </div>
            </div>
            <span class="hint">متغیرهای پشتیبانی‌شده: <code>name, meeting, resolution, due_date, days_left</code></span>
        </div>

        <button class="btn">ذخیره تنظیمات</button>
    </form>

    <hr>
    <h4>ابزار تست و اجرای دستی</h4>
    <form method="post" class="grid" style="align-items:end;gap:10px">
        <input type="hidden" name="do" value="test">
        <div>
            <label>شماره موبایل تست</label>
            <input type="text" name="test_mobile" placeholder="09121234567" dir="ltr" inputmode="tel">
        </div>
        <div>
            <label>نوع پیامک تست</label>
            <select name="test_kind">
                <option value="assign">ابلاغ مصوبه</option>
                <option value="remind">یادآوری مهلت</option>
            </select>
        </div>
        <div class="full"><button class="light" style="margin-top:4px">ارسال پیامک تستی</button></div>
    </form>

    <form method="post" onsubmit="return confirm('یادآوری‌های مهلت امروز برای مصوبات مشمول (که قبلا ارسال نشده‌اند) همین الان بررسی و ارسال شوند؟')">
        <input type="hidden" name="do" value="run">
        <button class="light">اجرای دستی بررسی یادآوری امروز</button>
    </form>

    <hr>
    <h4>زمان‌بندی (کرون)</h4>
    <p class="muted">علاوه بر اجرای خودکار هنگام مراجعه کاربران به سامانه، می‌توانید یک کرون ساعتی/روزانه نیز تنظیم کنید:</p>
    <label>دستور CLI</label>
    <input type="text" readonly value="php <?= e(str_replace('\\', '/', __DIR__)) ?>/cron.php" onclick="this.select()" dir="ltr">
    <label>آدرس وب</label>
    <input type="text" readonly value="<?= e($cron_url) ?>" onclick="this.select()" dir="ltr">
    <form method="post" onsubmit="return confirm('کلید عوض شود؟ آدرس کرون قبلی دیگر کار نمی‌کند.')">
        <input type="hidden" name="do" value="newkey">
        <button class="light">ساخت کلید جدید کرون</button>
    </form>
</div>

<script>
(function () {
    var radios = document.querySelectorAll('input[name="sms_mode"]');
    function syncMode() {
        var cur = document.querySelector('input[name="sms_mode"]:checked');
        var v = cur ? cur.value : 'edge';
        Array.prototype.forEach.call(document.querySelectorAll('[data-mtg-mode]'), function (box) {
            box.style.display = (box.getAttribute('data-mtg-mode') === v) ? '' : 'none';
        });
    }
    Array.prototype.forEach.call(radios, function (r) { r.addEventListener('change', syncMode); });
    syncMode();
})();
</script>
