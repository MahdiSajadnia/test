<?php
/**
 * کارت «پروژه‌ها و پویش‌ها» در داشبورد اصلی
 */
$pdo = db();
$act = (int)$pdo->query("SELECT COUNT(*) FROM projects_items WHERE status IN ('planning','active','paused')")->fetchColumn();
$arc = (int)$pdo->query("SELECT COUNT(*) FROM projects_items WHERE status IN ('completed','archived')")->fetchColumn();
$cmp = (int)$pdo->query("SELECT COUNT(*) FROM projects_items WHERE kind='campaign'")->fetchColumn();
$recent = $pdo->query("SELECT id, code, kind, title, status, progress_pct FROM projects_items ORDER BY FIELD(status,'active','planning','paused','completed','archived'), id DESC LIMIT 3")->fetchAll();
$smap = prj_statuses();
?>
<div class="mcard">
    <div class="mhead">
        <h4>پروژه‌ها و پویش‌ها</h4>
        <a href="module_page.php?m=projects&p=list">بایگانی کامل ←</a>
    </div>
    <div class="metrics">
        <div class="m"><b><?= number_format($act) ?></b><span>در حال اجرا</span></div>
        <div class="m"><b><?= number_format($arc) ?></b><span>بایگانی اجراشده</span></div>
        <div class="m"><b><?= number_format($cmp) ?></b><span>پویش مردمی</span></div>
    </div>
    <?php if ($recent): ?>
    <div class="recent">
        <h5>آخرین پروژه‌ها و پویش‌ها</h5>
        <ul>
            <?php foreach ($recent as $r): ?>
            <li>
                <a href="module_page.php?m=projects&p=view&id=<?= (int)$r['id'] ?>"><?= e($r['code']) ?> — <?= e($r['title']) ?></a>
                <span class="muted"> (<?= e($smap[$r['status']] ?? '') ?> | <?= (int)$r['progress_pct'] ?>٪)</span>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>
    <div class="mfoot">
        <a href="module_page.php?m=projects&p=add">+ پروژه / پویش جدید</a>
        <a href="module_page.php?m=projects&p=active">در حال اجرا</a>
        <a href="module_page.php?m=projects&p=archived">بایگانی اجراشده‌ها</a>
    </div>
</div>
