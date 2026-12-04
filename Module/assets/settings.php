<?php
/**
 * تنظیمات ماژول «اموال» (زیرمنوی تنظیمات، فقط مدیر)
 * کلیدها: assets.categories (دسته‌بندی‌های اموال دائمی) ، assets.categories_loan (دسته‌بندی‌های اموال امانی؛ مستقل از دائمی) ، assets.unit
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (ast_kinds() as $k => $label) {
        save_setting(ast_cat_key($k), trim(str_replace("\r", '', (string)($_POST['categories_' . $k] ?? ''))));
    }
    save_setting('assets.unit', mb_substr(trim((string)($_POST['unit'] ?? '')), 0, 30) ?: 'تومان');
    log_action('ذخیره تنظیمات اموال');
    header('Location: settings.php?tab=assets&saved=1');
    exit;
}
?>
<div class="box stack wide">
    <?php if (isset($_GET['saved'])): ?><p class="ok">تنظیمات ذخیره شد.</p><?php endif; ?>
    <form method="post">
        <?php foreach (ast_kinds() as $k => $label): ?>
            <label>دسته‌بندی‌های «<?= e($label) ?>» (هر خط یک مورد)</label>
            <textarea name="categories_<?= e($k) ?>" rows="6" placeholder="<?= $k === 'loan' ? 'مثلا:&#10;لوازم برقی&#10;تجهیزات توانبخشی&#10;ویلچر و واکر' : 'مثلا:&#10;تجهیزات پزشکی&#10;لوازم اداری&#10;وسایل نقلیه' ?>"><?= e(setting(ast_cat_key($k), '')) ?></textarea>
        <?php endforeach; ?>
        <span class="hint">هر نوع اموال فهرست دسته‌بندی مستقل خودش را دارد (در فرم و فیلتر لیست). حذف یک گزینه از این‌جا روی اموال ثبت‌شده اثر نمی‌گذارد.</span>

        <label>واحد پول</label>
        <input type="text" name="unit" value="<?= e(ast_unit()) ?>">

        <button class="btn">ذخیره</button>
    </form>
</div>
