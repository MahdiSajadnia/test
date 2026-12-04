<?php
/**
 * کارت «تبریک خودکار» در داشبورد: متولدین امروز (و وضعیت ارسال)، تعداد ۷ روز آینده، نزدیک‌ترین‌ها
 * قالب کارت: .mcard > .mhead / .metrics / .recent / .mfoot
 */
$week = []; $today_list = [];
foreach (grt_people() as $p) {
    if (!$p['next']) continue;
    if ($p['next']['days'] === 0) $today_list[] = $p;
    elseif ($p['next']['days'] <= 7) $week[] = $p;
}
usort($week, function ($a, $b) { return $a['next']['days'] <=> $b['next']['days']; });

// امروز چه کسانی پیامک موفق گرفته‌اند
$done = [];
if ($today_list) {
    $st = db()->prepare("SELECT DISTINCT person_id FROM greetings_logs WHERE sent_date = ? AND ok = 1 AND kind IN ('auto','manual') AND person_id IS NOT NULL");
    $st->execute([date('Y-m-d')]);
    $done = array_flip($st->fetchAll(PDO::FETCH_COLUMN));
}
?>
<div class="mcard">
    <div class="mhead"><h4>تبریک خودکار</h4><a href="module_page.php?m=greetings&p=list">لیست تولدها ←</a></div>
    <div class="metrics">
        <div class="m"><b><?= count($today_list) ?></b><span>تولد امروز</span></div>
        <div class="m"><b><?= count($week) ?></b><span>۷ روز آینده</span></div>
        <div class="m"><b><?= grt_opt('enabled', '0') === '1' ? 'فعال' : 'خاموش' ?></b><span>ارسال خودکار</span></div>
    </div>
    <?php if ($today_list || $week): ?>
    <div class="recent">
        <ul>
            <?php foreach (array_slice($today_list, 0, 4) as $p): ?>
                <li><a href="person.php?id=<?= (int)$p['id'] ?>"><?= e(trim($p['first_name'] . ' ' . $p['last_name'])) ?></a>
                    <span class="muted">— امروز <?= isset($done[$p['id']]) ? '✅ ارسال شد' : '' ?></span></li>
            <?php endforeach; ?>
            <?php foreach (array_slice($week, 0, max(0, 4 - count($today_list))) as $p): ?>
                <li><a href="person.php?id=<?= (int)$p['id'] ?>"><?= e(trim($p['first_name'] . ' ' . $p['last_name'])) ?></a>
                    <span class="muted">— <?= (int)$p['next']['days'] ?> روز دیگر</span></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>
    <div class="mfoot">
        <a href="module_page.php?m=greetings&p=logs">گزارش ارسال‌ها</a>
        <?php if (is_admin()): ?><a href="settings.php?tab=greetings">تنظیمات</a><?php endif; ?>
    </div>
</div>
