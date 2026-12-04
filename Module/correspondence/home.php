<?php
/**
 * کارت «مکاتبات» در داشبورد: تعداد نامه‌ها و آخرین نامه‌ها (با پیوند به پرونده گیرنده)
 */
$total = (int)db()->query("SELECT COUNT(*) FROM correspondence")->fetchColumn();
$month = (int)db()->query("SELECT COUNT(*) FROM correspondence WHERE letter_date >= (CURDATE() - INTERVAL 30 DAY)")->fetchColumn();
$n_in  = (int)db()->query("SELECT COUNT(*) FROM correspondence WHERE direction = 'وارده'")->fetchColumn();
$last  = db()->query("SELECT c.id, c.person_id, c.direction, c.letter_no, c.subject, p.type, p.first_name, p.last_name, p.company_name
    FROM correspondence c JOIN persons p ON p.id = c.person_id ORDER BY c.id DESC LIMIT 3")->fetchAll();
?>
<div class="mcard">
    <div class="mhead"><h4>مکاتبات</h4><a href="module_list.php?m=correspondence">مشاهده لیست ←</a></div>
    <div class="metrics">
        <div class="m"><b><?= number_format($total) ?></b><span>کل نامه‌ها</span></div>
        <div class="m"><b><?= number_format($n_in) ?></b><span>وارده</span></div>
        <div class="m"><b><?= number_format($total - $n_in) ?></b><span>خارجه</span></div>
        <div class="m"><b><?= number_format($month) ?></b><span>۳۰ روز اخیر</span></div>
    </div>
    <?php if ($last): ?>
    <div class="recent">
        <h5>آخرین نامه‌ها</h5>
        <ul>
            <?php foreach ($last as $l): ?>
                <li><a href="person.php?id=<?= (int)$l['person_id'] ?>#mod-correspondence"><?= e($l['letter_no']) ?></a> — <?= e($l['direction']) ?>: <?= e($l['subject']) ?> <span class="muted">(<?= e(person_name($l)) ?>)</span></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>
    <div class="mfoot"><a href="module_page.php?m=correspondence&p=new">+ نامه خارجه</a><a href="module_page.php?m=correspondence&p=new&dir=in">+ نامه وارده</a></div>
</div>
