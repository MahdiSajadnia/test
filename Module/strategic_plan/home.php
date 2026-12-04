<?php
/**
 * کارت «برنامه راهبردی» در داشبورد
 */
if (setting('strategic_plan.show_home', '1') !== '1') return;

$pdo = db();
$act_plans = (int)$pdo->query("SELECT COUNT(*) FROM stp_plans WHERE status='active'")->fetchColumn();
$tot_goals = (int)$pdo->query("SELECT COUNT(*) FROM stp_goals")->fetchColumn();
$avg_prog  = (int)$pdo->query("SELECT COALESCE(ROUND(AVG(g.progress_pct)), 0) FROM stp_goals g JOIN stp_plans p ON p.id = g.plan_id WHERE p.status='active'")->fetchColumn();
$recent    = $pdo->query("SELECT id, period_label, title, status FROM stp_plans ORDER BY (status='active') DESC, start_date DESC, id DESC LIMIT 3")->fetchAll();
?>
<div class="mcard">
    <div class="mhead">
        <h4>برنامه راهبردی</h4>
        <a href="module_page.php?m=strategic_plan&p=list">همه برنامه‌ها ←</a>
    </div>
    <div class="metrics">
        <div class="m"><b><?= number_format($act_plans) ?></b><span>برنامه فعال</span></div>
        <div class="m"><b><?= number_format($tot_goals) ?></b><span>هدف کلیدی</span></div>
        <div class="m"><b><?= $avg_prog ?>٪</b><span>پیشرفت فعال‌ها</span></div>
    </div>
    <?php if ($recent): ?>
    <div class="recent">
        <h5>برنامه‌های دوره‌ای</h5>
        <ul>
            <?php foreach ($recent as $r): ?>
            <li>
                <a href="module_page.php?m=strategic_plan&p=view&id=<?= (int)$r['id'] ?>"><?= e($r['title']) ?></a>
                <span class="muted"> (<?= e($r['period_label']) ?>)</span>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>
    <div class="mfoot">
        <a href="module_page.php?m=strategic_plan&p=add">+ برنامه راهبردی جدید</a>
        <a href="module_page.php?m=strategic_plan&p=list">مشاهده برنامه‌ها</a>
    </div>
</div>
