<?php
/**
 * کارت «اتاق جلسات هوشمند» در داشبورد اصلی
 */
$pdo = db();
mr_ensure_seed($pdo);
$tot_s  = (int)$pdo->query("SELECT COUNT(*) FROM mr_sessions")->fetchColumn();
$conc_s = (int)$pdo->query("SELECT COUNT(*) FROM mr_sessions WHERE phase='concluded'")->fetchColumn();
$ag_cnt = (int)$pdo->query("SELECT COUNT(*) FROM mr_agents WHERE is_active=1")->fetchColumn();
$recent = $pdo->query("SELECT id, topic, phase, current_round FROM mr_sessions ORDER BY id DESC LIMIT 3")->fetchAll();
$pmap = mr_phase_labels();
?>
<div class="mcard">
    <div class="mhead">
        <h4>اتاق جلسات</h4>
        <a href="module_page.php?m=meeting_room&p=list">لیست جلسات ←</a>
    </div>
    <div class="metrics">
        <div class="m"><b><?= number_format($tot_s) ?></b><span>کل جلسات</span></div>
        <div class="m"><b><?= number_format($conc_s) ?></b><span>جمع‌بندی‌شده</span></div>
        <div class="m"><b><?= number_format($ag_cnt) ?></b><span>ایجنت فعال</span></div>
    </div>
    <?php if ($recent): ?>
    <div class="recent">
        <h5>آخرین جلسات</h5>
        <ul>
            <?php foreach ($recent as $r): ?>
            <li>
                <a href="module_page.php?m=meeting_room&p=room&id=<?= (int)$r['id'] ?>"><?= e($r['topic']) ?></a>
                <span class="muted"> (<?= e($pmap[$r['phase']] ?? $r['phase']) ?>)</span>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>
    <div class="mfoot">
        <a href="module_page.php?m=meeting_room&p=room">+ افزودن جدید</a>
        <a href="module_page.php?m=meeting_room&p=settings">حافظه و ایجنت‌ها</a>
    </div>
</div>
