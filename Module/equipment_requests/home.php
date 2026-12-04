<?php
/**
 * کارت «متقاضی تجهیزات امانی» در داشبورد: تعداد در انتظار / تامین‌شده / کل، و قدیمی‌ترین‌های در انتظار (نوبت تأمین)
 * قالب کارت: .mcard > .mhead / .metrics / .recent / .mfoot
 */
$cnt = [];
foreach (db()->query("SELECT status, COUNT(*) AS n FROM equipment_requests GROUP BY status")->fetchAll() as $r) $cnt[$r['status']] = (int)$r['n'];
$old = db()->query("SELECT d.*, p.type, p.first_name, p.last_name, p.company_name
    FROM equipment_requests d JOIN persons p ON p.id = d.person_id
    WHERE d.status = 'در انتظار' ORDER BY d.requested_at ASC, d.id ASC LIMIT 3")->fetchAll();
?>
<div class="mcard">
    <div class="mhead"><h4>متقاضی تجهیزات امانی</h4><a href="module_list.php?m=equipment_requests">لیست در انتظار ←</a></div>
    <div class="metrics">
        <div class="m"><b><?= number_format($cnt['در انتظار'] ?? 0) ?></b><span>در انتظار</span></div>
        <div class="m"><b><?= number_format($cnt['تامین شد'] ?? 0) ?></b><span>تامین شد</span></div>
        <div class="m"><b><?= number_format(array_sum($cnt)) ?></b><span>کل درخواست‌ها</span></div>
    </div>
    <?php if ($old): ?>
    <div class="recent">
        <h5>نوبت بعدی (قدیمی‌ترین‌های در انتظار)</h5>
        <ul>
            <?php foreach ($old as $l): ?>
                <li><a href="person.php?id=<?= (int)$l['person_id'] ?>#mod-equipment_requests"><?= e(person_name($l)) ?></a>
                    — <?= e(mb_substr((string)$l['device'], 0, 40)) ?> <span class="muted">(<?= e(to_jalali($l['requested_at'])) ?>)</span></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>
    <div class="mfoot"><a href="module_page.php?m=equipment_requests&p=new">+ متقاضی جدید</a><a href="module_list.php?m=equipment_requests&all=1">همه وضعیت‌ها</a></div>
</div>
