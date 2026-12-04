<?php
/**
 * کارت «خیرین» در داشبورد: تعداد، جمع مبلغ و آخرین موارد
 */
$unit = setting('donations.unit', 'تومان');
$agg  = db()->query("SELECT COUNT(*) AS n, COALESCE(SUM(amount),0) AS s FROM donations")->fetch();
$last = db()->query("SELECT d.person_id, d.title, d.amount, p.type, p.first_name, p.last_name, p.company_name
    FROM donations d JOIN persons p ON p.id = d.person_id ORDER BY d.id DESC LIMIT 3")->fetchAll();
?>
<div class="mcard">
    <div class="mhead"><h4>خیرین</h4><a href="module_list.php?m=donations">مشاهده لیست ←</a></div>
    <div class="metrics">
        <div class="m"><b><?= number_format((int)$agg['n']) ?></b><span>تعداد موارد</span></div>
        <div class="m"><b><?= number_format((int)$agg['s']) ?></b><span>جمع مبلغ (<?= e($unit) ?>)</span></div>
    </div>
    <?php if ($last): ?>
    <div class="recent">
        <h5>آخرین موارد</h5>
        <ul>
            <?php foreach ($last as $l): ?>
                <li><a href="person.php?id=<?= (int)$l['person_id'] ?>#mod-donations"><?= e($l['title']) ?></a> — <?= e(person_name($l)) ?> <span class="muted">(<?= number_format((int)$l['amount']) ?>)</span></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>
    <div class="mfoot"><a href="module_page.php?m=donations&p=new">+ اهدای جدید</a></div>
</div>
