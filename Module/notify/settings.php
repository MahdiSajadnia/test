<?php
/**
 * تب تنظیمات ماژول «اطلاع‌رسانی مجازی» (تنظیمات ← ماژول‌ها ← اطلاع‌رسانی مجازی، فقط مدیر)
 * سه فرم جدا در یک صفحه (هر کدام با فیلد do): save (ذخیره) ، test (پیام تست) ، finder (یابنده Chat ID)
 */
$do = (string)($_POST['do'] ?? '');
$test_results = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($do === 'save') {
        save_setting('notify.enabled', !empty($_POST['enabled']) ? '1' : '0');
        save_setting('notify.skip', trim(str_replace("\r", '', (string)($_POST['skip'] ?? ''))));
        log_action('ذخیره تنظیمات اطلاع‌رسانی مجازی');
        header('Location: settings.php?tab=notify&saved=1');
        exit;
    }
    if ($do === 'test') {
        $msg = trim(str_replace("\r", '', (string)($_POST['test_message'] ?? '')));
        if ($msg !== '') $test_results = ntf_send_all($msg);
        else $test_results = [];
    }
}

$last_error = (string)setting('notify.last_error', '');
?>
<div class="box stack wide">
    <?php if (isset($_GET['saved'])): ?><p class="ok">تنظیمات ذخیره شد.</p><?php endif; ?>
    <p class="muted">هر لاگی که سامانه ثبت می‌کند (ورود، ثبت و ویرایش پرونده، اهدایی، اموال و ...) به شبکه‌هایی که توکن و چت‌آیدی‌شان پر باشد فرستاده می‌شود. ارسال بعد از پایان درخواست انجام می‌شود، پس سرعت سامانه کم نمی‌شود.</p>
    <?php if ($last_error !== ''): ?><p class="error">آخرین خطای ارسال: <?= e($last_error) ?></p><?php endif; ?>

    <form method="post">
        <input type="hidden" name="do" value="save">
        <label><input type="checkbox" name="enabled" value="1" style="width:auto" <?= ntf_opt('enabled', '0') === '1' ? 'checked' : '' ?>> ارسال لاگ‌ها به پیام‌رسان‌ها فعال باشد</label>

        <p class="hint">توکن و چت‌آیدی تلگرام، روبیکا و بله در <a href="settings.php?tab=connectors">تنظیمات ← اتصال‌دهنده</a> است. لاگ به هر شبکه‌ای که آنجا کامل شده باشد ارسال می‌شود.</p>

        <h4>تنظیمات پیشرفته</h4>
        <label>عملیات‌هایی که فرستاده نشوند (هر خط یک کلمه)</label>
        <textarea name="skip" rows="3" placeholder="ورود&#10;خروج"><?= e(setting('notify.skip', '')) ?></textarea>
        <span class="hint">اگر کلمه‌ای در عنوان عملیات لاگ باشد (مثلا «ورود») آن لاگ ارسال نمی‌شود. خالی = همه لاگ‌ها ارسال شوند.</span>
        <button class="btn">ذخیره</button>
    </form>
</div>

<div class="box stack wide">
    <h3>ارسال پیام تست</h3>
    <form method="post">
        <input type="hidden" name="do" value="test">
        <textarea name="test_message" rows="4"><?= e($_POST['test_message'] ?? "🔔 این یک پیام آزمایشی از CRM است.") ?></textarea>
        <span class="hint">به همه شبکه‌هایی که ذخیره شده‌اند (حتی اگر «فعال» نباشد) فرستاده می‌شود.</span>
        <button class="btn">ارسال پیام تست</button>
    </form>
    <?php if ($test_results !== null): ?>
        <?php if (!$test_results): ?>
            <p class="error">متن خالی است یا هیچ شبکه‌ای (توکن + چت‌آیدی) ذخیره نشده است.</p>
        <?php else: ?>
            <p><b>نتیجه ارسال تست:</b></p>
            <?php foreach ($test_results as $title => $r): ?>
                <p class="<?= $r[0] ? 'ok' : 'error' ?>"><?= $r[0] ? '✅' : '❌' ?> <?= e($title) ?>: <?= $r[0] ? 'موفق' : 'ناموفق — ' . e($r[1]) ?></p>
            <?php endforeach; ?>
        <?php endif; ?>
    <?php endif; ?>
</div>

