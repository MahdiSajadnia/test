<?php
/**
 * تب تنظیمات ماژول «خیرین» (داخل صفحه تنظیمات، فقط مدیر)
 * کلیدهای ذخیره‌شده: donations.contexts ، donations.cities ، donations.unit ، donations.fields (JSON فیلدها)
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    save_setting('donations.contexts', trim($_POST['contexts'] ?? ''));
    save_setting('donations.cities', trim($_POST['cities'] ?? ''));
    save_setting('donations.unit', trim($_POST['unit'] ?? ''));
    $err = fields_settings_save('donations');       // اجباری/اختیاری و پیش‌فرض فیلدها (شهرستان پیش‌فرض هم از اینجاست)
    if ($err === '') {
        log_action('ذخیره تنظیمات خیرین');
        header('Location: settings.php?tab=donations&saved=1');
        exit;
    }
}
?>
<div class="box stack wide">
    <?php if (isset($_GET['saved'])): ?><p class="ok">تنظیمات ذخیره شد.</p><?php endif; ?>
    <?php if (!empty($err)): ?><p class="error"><?= e($err) ?></p><?php endif; ?>

    <form method="post">
        <label>پیشنهادهای «زمینه مشارکت» (هر خط یک مورد)</label>
        <textarea name="contexts" rows="6" placeholder="درمان&#10;تجهیزات پزشکی&#10;ساخت و ساز"><?= e(setting('donations.contexts', '')) ?></textarea>
        <span class="hint">گزینه‌های لیست کشویی «زمینه مشارکت» در فرم.</span>

        <label>لیست «شهرستان» (هر خط یک مورد)</label>
        <textarea name="cities" rows="6" placeholder="سبزوار&#10;مشهد&#10;نیشابور"><?= e(setting('donations.cities', '')) ?></textarea>
        <span class="hint">گزینه‌های لیست کشویی «شهرستان» در فرم.</span>

        <label>واحد مبلغ</label>
        <input type="text" name="unit" value="<?= e(setting('donations.unit', 'تومان')) ?>">

        <?php fields_settings_html('donations'); ?>

        <button class="btn">ذخیره</button>
    </form>
</div>
