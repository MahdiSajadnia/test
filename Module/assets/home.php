<?php
/**
 * کارت «اموال» در داشبورد: تعداد هر نوع + جمع قیمت + آخرین موارد
 * قالب کارت: .mcard > .mhead / .metrics / .recent / .mfoot (استایل در assets/css/style.css)
 */
$kinds = ast_kinds();
$unit  = ast_unit();
$agg   = [];
foreach (db()->query("SELECT kind, COUNT(*) AS n, COALESCE(SUM(price),0) AS sp, COALESCE(SUM(penalty),0) AS sf FROM assets GROUP BY kind")->fetchAll() as $r) {
    $agg[$r['kind']] = $r;
}
$perm = $agg['permanent'] ?? ['n' => 0, 'sp' => 0, 'sf' => 0];
$loan = $agg['loan'] ?? ['n' => 0, 'sp' => 0, 'sf' => 0];
$last = db()->query("SELECT kind, asset_no, title FROM assets ORDER BY id DESC LIMIT 3")->fetchAll();
?>
<div class="mcard">
    <div class="mhead"><h4>اموال</h4><a href="module_page.php?m=assets&p=list_permanent">مشاهده لیست ←</a></div>
    <div class="metrics">
        <div class="m"><b><?= number_format((int)$perm['n']) ?></b><span>دائمی</span></div>
        <div class="m"><b><?= number_format((int)$loan['n']) ?></b><span>امانی</span></div>
        <div class="m"><b><?= number_format((int)$perm['sp'] + (int)$loan['sp']) ?></b><span>جمع قیمت (<?= e($unit) ?>)</span></div>
    </div>
    <?php if ((int)$loan['sf'] > 0): ?><div class="recent"><h5>جمع جریمه امانی: <?= number_format((int)$loan['sf']) ?> <?= e($unit) ?></h5></div><?php endif; ?>
    <?php if ($last): ?>
    <div class="recent">
        <h5>آخرین ثبت‌ها</h5>
        <ul>
            <?php foreach ($last as $l): ?>
                <li><a href="module_page.php?m=assets&p=list_<?= e($l['kind']) ?>&q=<?= e($l['asset_no']) ?>"><?= e($l['asset_no']) ?></a> — <?= e($l['title']) ?> <span class="muted">(<?= $l['kind'] === 'loan' ? 'امانی' : 'دائمی' ?>)</span></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>
    <div class="mfoot">
        <a href="module_page.php?m=assets&p=add_permanent">+ اموال دائمی</a>
        <a href="module_page.php?m=assets&p=add_loan">+ اموال امانی</a>
    </div>
</div>
