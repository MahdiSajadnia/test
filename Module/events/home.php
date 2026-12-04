<?php
/**
 * کارت «یادآوری مناسبت‌ها» در داشبورد: تعداد کل، مناسبت‌های ۷ روز آینده، وضعیت یادآوری، نزدیک‌ترین‌ها
 * قالب کارت: .mcard > .mhead / .metrics / .recent / .mfoot
 */
$all  = evt_all();
$near = array_values(array_filter($all, function ($r) { return $r['days'] !== null && $r['days'] <= 7; }));
?>
<div class="mcard">
    <div class="mhead"><h4>یادآوری مناسبت‌ها</h4><a href="module_page.php?m=events&p=list">لیست مناسبت‌ها ←</a></div>
    <div class="metrics">
        <div class="m"><b><?= count($all) ?></b><span>مناسبت ثبت‌شده</span></div>
        <div class="m"><b><?= count($near) ?></b><span>۷ روز آینده</span></div>
        <div class="m"><b><?= evt_opt('enabled', '0') === '1' ? 'فعال' : 'خاموش' ?></b><span>یادآوری خودکار</span></div>
    </div>
    <?php $show = $near ?: array_slice(array_filter($all, function ($r) { return $r['next_ts'] !== null; }), 0, 3); ?>
    <?php if ($show): ?>
    <div class="recent">
        <h5><?= $near ? 'نزدیک‌ترین مناسبت‌ها' : 'مناسبت‌های بعدی' ?></h5>
        <ul>
            <?php foreach (array_slice($show, 0, 4) as $r): ?>
                <li><?= e($r['title']) ?> <span class="muted">— <?= e(evt_fmt_jalali($r['next_ts'])) ?> (<?= e(evt_days_text($r['days'])) ?>)</span></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>
    <div class="mfoot">
        <a href="module_page.php?m=events&p=add">+ مناسبت جدید</a>
        <a href="module_page.php?m=events&p=logs">گزارش ارسال‌ها</a>
        <?php if (is_admin()): ?><a href="settings.php?tab=events">تنظیمات</a><?php endif; ?>
    </div>
</div>
