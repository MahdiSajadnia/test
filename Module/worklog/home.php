<?php
/**
 * کارت «وظایف و گزارش» در داشبورد — نمایش وظایفی که کاربر فعلی باید انجام دهد
 */
$uid      = me_id();
$today    = date('Y-m-d');
$pdo      = db();
$statuses = wl_task_statuses();

$st_cnt = $pdo->prepare("SELECT
    SUM(status IN ('pending', 'doing')) AS open_c,
    SUM(status IN ('pending', 'doing') AND due_date IS NOT NULL AND due_date < :td) AS late_c
    FROM work_tasks WHERE user_id = :uid");
$st_cnt->execute(['uid' => $uid, 'td' => $today]);
$tk = $st_cnt->fetch() ?: ['open_c' => 0, 'late_c' => 0];

$rep_cnt = $pdo->prepare("SELECT COUNT(*) FROM work_reports WHERE user_id = :uid AND activity_date >= :d30");
$rep_cnt->execute(['uid' => $uid, 'd30' => date('Y-m-d', strtotime('-30 days'))]);
$rep_30 = (int)$rep_cnt->fetchColumn();

$todo_q = $pdo->prepare("SELECT * FROM work_tasks
    WHERE user_id = :uid AND status IN ('pending', 'doing')
    ORDER BY (due_date IS NULL), due_date ASC, FIELD(status, 'doing', 'pending'), id DESC
    LIMIT 6");
$todo_q->execute(['uid' => $uid]);
$todo = $todo_q->fetchAll();
?>
<div class="mcard">
    <div class="mhead">
        <h4>وظایف و گزارش</h4>
        <a href="module_page.php?m=worklog&p=tasks">لیست وظایف ←</a>
    </div>
    <div class="metrics">
        <div class="m"><b><?= number_format((int)$tk['open_c']) ?></b><span>وظیفه در پیش</span></div>
        <div class="m"><b style="color:var(--c-err, #b91c1c)"><?= number_format((int)$tk['late_c']) ?></b><span>مهلت گذشته</span></div>
        <div class="m"><b><?= number_format($rep_30) ?></b><span>گزارش ۳۰ روز</span></div>
    </div>
    <div class="recent wl-dash-box">
        <h5>وظایفی که باید انجام دهید</h5>
        <?php if ($todo): ?>
        <ul class="wl-dash-list">
            <?php foreach ($todo as $r):
                $due = wl_due_meta($r['due_date'], $r['status']);
            ?>
            <li class="wl-dash-item">
                <div class="wl-dash-info">
                    <a href="module_page.php?m=worklog&p=new_task&edit=<?= (int)$r['id'] ?>" title="مشاهده یا ویرایش وظیفه"><?= e(mb_strimwidth($r['title'], 0, 58, '…', 'UTF-8')) ?></a>
                    <div class="wl-dash-tags">
                        <?php if ($r['status'] === 'doing'): ?>
                            <span class="wl-pill wl-pill-blue">در حال انجام</span>
                        <?php endif; ?>
                        <?php if ($r['due_date']): ?>
                            <span class="mtg-badge mtg-due-<?= e($due['state']) ?>"><?= e($due['text']) ?></span>
                        <?php else: ?>
                            <span class="muted" style="font-size:11px">بدون مهلت</span>
                        <?php endif; ?>
                    </div>
                </div>
                <form method="post" action="module_page.php?m=worklog&p=tasks" style="margin:0;flex:none">
                    <input type="hidden" name="action" value="set_status">
                    <input type="hidden" name="task_id" value="<?= (int)$r['id'] ?>">
                    <input type="hidden" name="status" value="done">
                    <input type="hidden" name="back" value="dashboard.php">
                    <button type="submit" class="wl-done-mini" title="علامت‌زدن به‌عنوان انجام‌شده">✓</button>
                </form>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php else: ?>
        <p class="muted" style="margin:6px 0 4px;font-size:12.5px">همه‌ی وظایف شما انجام شده است.</p>
        <?php endif; ?>
    </div>
    <div class="mfoot">
        <a href="module_page.php?m=worklog&p=new_report">+ گزارش جدید</a>
        <a href="module_page.php?m=worklog&p=reports">گزارش‌های من</a>
        <a href="module_page.php?m=worklog&p=new_task">+ وظیفه جدید</a>
        <a href="module_page.php?m=worklog&p=tasks">لیست وظایف</a>
    </div>
</div>
