<?php
/**
 * کارت «صورتجلسات» در داشبورد
 */
$pdo = db();
$total_m   = (int)$pdo->query("SELECT COUNT(*) FROM meetings")->fetchColumn();
$pend_cnt  = (int)$pdo->query("SELECT COUNT(*) FROM meeting_resolutions WHERE status = 'pending'")->fetchColumn();
$late_cnt  = (int)$pdo->query("SELECT COUNT(*) FROM meeting_resolutions WHERE status = 'pending' AND due_date IS NOT NULL AND due_date <= CURDATE()")->fetchColumn();

$urgent = mtg_resolutions_attach($pdo->query("SELECT r.*, m.title AS meeting_title, m.meeting_date
    FROM meeting_resolutions r
    JOIN meetings m ON m.id = r.meeting_id
    WHERE r.status = 'pending'
    ORDER BY (r.due_date IS NULL), r.due_date ASC, r.id DESC
    LIMIT 3")->fetchAll());
?>
<div class="mcard">
    <div class="mhead">
        <h4>صورتجلسات و مصوبات</h4>
        <a href="module_page.php?m=meetings&p=resolutions">لیست مصوبات ←</a>
    </div>
    <div class="metrics">
        <div class="m"><b><?= number_format($total_m) ?></b><span>صورتجلسه</span></div>
        <div class="m"><b><?= number_format($pend_cnt) ?></b><span>مصوبه در پیگیری</span></div>
        <div class="m"><b style="color:var(--c-err, #b91c1c)"><?= number_format($late_cnt) ?></b><span>موعد یا تاخیر</span></div>
    </div>
    <?php if ($urgent): ?>
    <div class="recent">
        <h5>مصوبات در دست پیگیری</h5>
        <ul>
            <?php foreach ($urgent as $r):
                $due = mtg_due_meta($r['due_date'], $r['status']);
                $names = implode('، ', array_column($r['assignees'], 'name'));
            ?>
                <li>
                    <a href="module_page.php?m=meetings&p=list&id=<?= (int)$r['meeting_id'] ?>"><?= e(mb_strimwidth(preg_replace('/\s+/u', ' ', $r['content']), 0, 56, '…', 'UTF-8')) ?></a>
                    <?php if ($names !== ''): ?><span class="muted"> (<?= e($names) ?>)</span><?php endif; ?>
                    <?php if ($r['due_date']): ?>
                        <span class="mtg-badge mtg-due-<?= e($due['state']) ?>" style="margin-right:4px"><?= e($due['text']) ?></span>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>
    <div class="mfoot">
        <a href="module_page.php?m=meetings&p=new">+ صورتجلسه جدید</a>
        <a href="module_page.php?m=meetings&p=list">لیست صورتجلسات</a>
        <a href="module_page.php?m=meetings&p=resolutions">لیست مصوبات</a>
    </div>
</div>
