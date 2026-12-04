<?php
/**
 * تنظیمات ماژول «برنامه راهبردی» — تنظیمات ← ماژول‌ها ← برنامه راهبردی
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    save_setting('strategic_plan.doc_types', trim(str_replace("\r", '', (string)($_POST['doc_types'] ?? ''))));
    save_setting('strategic_plan.show_home', isset($_POST['show_home']) ? '1' : '0');
    log_action('ذخیره تنظیمات برنامه راهبردی');
    header('Location: settings.php?tab=strategic_plan&saved=1');
    exit;
}
$doc_types_val = setting('strategic_plan.doc_types', "سند بالادستی و چشم‌انداز\nبرنامه عملیاتی\nگزارش ارزیابی دوره\nآیین‌نامه و خط‌مشی\nتحلیل محیطی و SWOT\nمصوبه راهبردی هیئت‌مدیره");
$show_home = setting('strategic_plan.show_home', '1') === '1';
?>
<div class="box stack wide">
    <?php if (isset($_GET['saved'])): ?><p class="ok">تنظیمات ذخیره شد.</p><?php endif; ?>
    <form method="post">
        <label>انواع مستندات راهبردی (هر خط یک عنوان)</label>
        <textarea name="doc_types" rows="7"><?= e($doc_types_val) ?></textarea>
        <span class="hint">این فهرست در فرم ثبت مستند راهبردی داخل هر بازه زمانی نمایش داده می‌شود.</span>

        <label style="display:flex;gap:8px;align-items:center;font-weight:normal;margin-top:8px">
            <input type="checkbox" name="show_home" value="1" <?= $show_home ? 'checked' : '' ?> style="width:auto">
            نمایش کارت خلاصه برنامه راهبردی در داشبورد اصلی
        </label>

        <button class="btn">ذخیره تنظیمات</button>
    </form>
</div>
