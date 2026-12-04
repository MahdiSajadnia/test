<?php
/** کارت داشبورد «همراه‌سرا»: نمای واقعی ساختمان‌ها */
$stats = hs_stats();
if (!$stats) { if (is_admin()) echo '<div class="mcard"><div class="mhead"><h4>همراه‌سرا</h4></div><p class="muted">هنوز ساختمانی تعریف نشده است.</p><div class="mfoot"><a href="settings.php?tab=hamrahsara">+ تعریف ساختمان</a></div></div>'; return; }
$rooms = hs_rooms_by_floor($stats);
$tb = array_sum(array_column($stats, 'busy')); $tt = array_sum(array_column($stats, 'total')); $tp = array_sum(array_column($stats, 'persons'));
?>
<div class="mcard hs-wide">
    <div class="mhead"><h4>همراه‌سرا</h4><a href="module_page.php?m=hamrahsara&p=rooms">اتاق‌ها و ثبت اقامت ←</a></div>
    <div class="metrics">
        <div class="m"><b><?= number_format($tt) ?></b><span>کل سوئیت‌ها</span></div>
        <div class="m"><b><?= number_format($tb) ?></b><span>اتاق پر</span></div>
        <div class="m"><b><?= number_format(max(0, $tt - $tb)) ?></b><span>اتاق خالی</span></div>
        <div class="m"><b><?= number_format($tp) ?></b><span>همراه مقیم</span></div>
    </div>
    <div class="hs-sites">
    <?php foreach ($stats as $sid => $s): $pc = $s['total'] ? round($s['busy'] * 100 / $s['total']) : 0; ?>
        <div class="hs-site">
            <h3><a href="module_page.php?m=hamrahsara&p=rooms#s<?= (int)$sid ?>" style="color:inherit"><?= e($s['name']) ?></a><span><?= hs_fa($s['busy']) ?> از <?= hs_fa($s['total']) ?> پر · <?= hs_fa($pc) ?>٪</span></h3>
            <div class="hs-meter"><i style="width:<?= $pc ?>%"></i></div>
            <?= hs_facade($sid, $s['name'], $rooms[$sid] ?? [], $s['busy'], $s['total']) ?>
        </div>
    <?php endforeach; ?>
    </div>
    <div class="mfoot"><a href="module_page.php?m=hamrahsara&p=rooms">+ ثبت اقامت</a><a href="module_page.php?m=hamrahsara&p=list">تاریخچه اقامت‌ها</a></div>
</div>
