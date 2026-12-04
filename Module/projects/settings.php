<?php
/**
 * تنظیمات ماژول «پروژه‌ها و پویش‌ها»
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    save_setting('projects.categories', trim(str_replace("\r", '', (string)($_POST['categories'] ?? ''))));
    save_setting('projects.unit', mb_substr(trim((string)($_POST['unit'] ?? 'تومان')), 0, 30) ?: 'تومان');
    save_setting('projects.auto_progress', isset($_POST['auto_progress']) ? '1' : '0');
    log_action('ذخیره تنظیمات پروژه‌ها و پویش‌ها');
    header('Location: settings.php?tab=projects&saved=1');
    exit;
}
$cats_val = setting('projects.categories', "تجهیز مراکز درمانی\nعمران و ساخت‌وساز سلامت\nتأمین دارو و درمان بیماران\nپویش حمایت مالی و نذر سلامت\nغربالگری و پیشگیری\nهمراه‌سرا و رفاه همراه بیمار\nآموزش و پژوهش سلامت");
$auto_p   = setting('projects.auto_progress', '1') === '1';
?>
<div class="box stack wide">
    <?php if (isset($_GET['saved'])): ?><p class="ok">تنظیمات ذخیره شد.</p><?php endif; ?>
    <form method="post">
        <label>دسته‌بندی‌های پروژه‌ها و پویش‌ها (هر خط یک مورد)</label>
        <textarea name="categories" rows="7"><?= e($cats_val) ?></textarea>

        <label>واحد پول بودجه</label>
        <input type="text" name="unit" value="<?= e(prj_unit()) ?>">

        <label style="display:flex;gap:8px;align-items:center;font-weight:normal;margin-top:8px">
            <input type="checkbox" name="auto_progress" value="1" <?= $auto_p ? 'checked' : '' ?> style="width:auto">
            محاسبه خودکار درصد پیشرفت پروژه بر اساس تکمیل گام‌های اجرایی (وزن‌دار)
        </label>

        <button class="btn">ذخیره تنظیمات</button>
    </form>
</div>
