<?php
/**
 * کارت «اهدای امانی تجهیزات» در داشبورد: مال‌های در دست متقاضیان، مهلت‌گذشته (قرمز)، امروز موعد (نارنجی) و چند مورد اول
 * قالب کارت: .mcard > .mhead / .metrics / .recent / .mfoot
 */
$today = date('Y-m-d');
$st = db()->query(eql_select() . " WHERE i.returned_at IS NULL ORDER BY i.due_at ASC, i.id ASC");
$out = $st->fetchAll();
$devices = count($out); $late = 0; $due_today = 0;
foreach ($out as $l) { if ($l['due_at'] < $today) $late++; elseif ($l['due_at'] === $today) $due_today++; }
$attention = array_slice(array_filter($out, function ($l) use ($today) { return $l['due_at'] <= $today; }), 0, 3);
?>
<div class="mcard">
    <div class="mhead"><h4>اهدای امانی تجهیزات</h4><a href="module_page.php?m=equipment_loans&p=active">اموال در دست متقاضیان ←</a></div>
    <div class="metrics">
        <div class="m"><b><?= number_format($devices) ?></b><span>مال در دست متقاضی</span></div>
        <div class="m"><b style="color:#b91c1c"><?= number_format($late) ?></b><span>مهلت گذشته</span></div>
        <div class="m"><b style="color:#c2410c"><?= number_format($due_today) ?></b><span>امروز موعد است</span></div>
    </div>
    <?php if ($attention): ?>
    <div class="recent">
        <h5>نیازمند پیگیری</h5>
        <ul>
            <?php foreach ($attention as $l): $over = $l['due_at'] < $today; ?>
                <li style="color:<?= $over ? '#b91c1c' : '#c2410c' ?>"><a href="person.php?id=<?= (int)$l['person_id'] ?>#mod-equipment_loans" style="color:inherit"><?= e(person_name($l)) ?></a>
                    (<?= e(eql_title($l)) ?>) — <?= $over ? eql_gap($l['due_at'], $today) . ' روز تاخیر' : 'امروز موعد بازگشت' ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>
    <div class="mfoot"><a href="module_page.php?m=equipment_loans&p=new">+ تحویل جدید</a><a href="module_page.php?m=equipment_loans&p=list">لیست تحویل‌ها</a></div>
</div>
