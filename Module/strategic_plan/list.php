<?php
/**
 * لیست برنامه‌های راهبردی (نسخه سبک و کاربرپسند) — module_page.php?m=strategic_plan&p=list
 */
$pdo = db();
$ptypes = stp_period_types();
$smap   = stp_statuses();

$f_status = (string)($_GET['status'] ?? '');
$q        = trim((string)($_GET['q'] ?? ''));

$where = [];
$bind  = [];
if ($f_status !== '' && isset($smap[$f_status])) {
    $where[] = 'p.status = ?';
    $bind[]  = $f_status;
}
if ($q !== '') {
    $where[] = '(p.title LIKE ? OR p.period_label LIKE ? OR p.summary LIKE ?)';
    $lk = '%' . $q . '%';
    array_push($bind, $lk, $lk, $lk);
}
$sql = "SELECT p.*,
        (SELECT COUNT(*) FROM stp_goals g WHERE g.plan_id = p.id) AS goal_cnt,
        (SELECT COALESCE(ROUND(AVG(g2.progress_pct)), 0) FROM stp_goals g2 WHERE g2.plan_id = p.id) AS avg_prog,
        (SELECT COUNT(*) FROM stp_docs d WHERE d.plan_id = p.id) AS doc_cnt,
        (SELECT COUNT(*) FROM stp_files f WHERE f.plan_id = p.id) AS file_cnt
        FROM stp_plans p"
     . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
     . " ORDER BY FIELD(p.status,'active','draft','archived'), p.start_date DESC, p.id DESC";
$st = $pdo->prepare($sql);
$st->execute($bind);
$rows = $st->fetchAll();
?>
<div class="head">
    <h2>برنامه‌های راهبردی</h2>
    <a class="btn" href="module_page.php?m=strategic_plan&p=add">+ برنامه جدید</a>
</div>

<?php if (isset($_GET['saved'])): ?><p class="ok">برنامه راهبردی ذخیره شد.</p><?php endif; ?>
<?php if (isset($_GET['deleted'])): ?><p class="ok">برنامه راهبردی حذف شد.</p><?php endif; ?>

<div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:12px">
    <div class="stp-tabs" style="margin:0">
        <a href="module_page.php?m=strategic_plan&p=list" class="<?= $f_status === '' ? 'on' : '' ?>">همه</a>
        <a href="module_page.php?m=strategic_plan&p=list&status=active" class="<?= $f_status === 'active' ? 'on' : '' ?>">فعال</a>
        <a href="module_page.php?m=strategic_plan&p=list&status=draft" class="<?= $f_status === 'draft' ? 'on' : '' ?>">پیش‌نویس</a>
        <a href="module_page.php?m=strategic_plan&p=list&status=archived" class="<?= $f_status === 'archived' ? 'on' : '' ?>">بایگانی</a>
    </div>
    <form method="get" style="display:flex;gap:6px;align-items:center;margin:0">
        <input type="hidden" name="m" value="strategic_plan">
        <input type="hidden" name="p" value="list">
        <?php if ($f_status !== ''): ?><input type="hidden" name="status" value="<?= e($f_status) ?>"><?php endif; ?>
        <input type="text" name="q" value="<?= e($q) ?>" placeholder="جستجوی عنوان یا دوره..." style="width:210px;margin:0">
        <button class="light" style="width:auto;margin:0">جستجو</button>
    </form>
</div>

<?php if ($rows): ?>
<div class="stp-grid">
    <?php foreach ($rows as $r):
        $st_cls = $r['status'] === 'active' ? 'ok' : ($r['status'] === 'draft' ? 'warn' : '');
        $prog = max(0, min(100, (int)$r['avg_prog']));
        $docs_total = (int)$r['doc_cnt'] + (int)$r['file_cnt'];
    ?>
    <div class="card" style="display:flex;flex-direction:column;justify-content:space-between;gap:10px;margin:0">
        <div>
            <div style="display:flex;justify-content:space-between;gap:8px;align-items:center;margin-bottom:6px">
                <span class="stp-tag <?= e($st_cls) ?>"><?= e($smap[$r['status']] ?? $r['status']) ?></span>
                <span class="muted" style="font-size:12px"><?= e($r['period_label']) ?></span>
            </div>
            <h3 style="margin:0 0 4px">
                <a href="module_page.php?m=strategic_plan&p=view&id=<?= (int)$r['id'] ?>" style="color:inherit;text-decoration:none"><?= e($r['title']) ?></a>
            </h3>
            <?php if ($r['start_date'] || $r['end_date']): ?>
                <div class="muted" style="font-size:12px"><?= e(to_jalali($r['start_date']) ?: '—') ?> تا <?= e(to_jalali($r['end_date']) ?: '—') ?></div>
            <?php endif; ?>
            <?php if (trim((string)$r['summary']) !== ''): ?>
                <p class="muted" style="font-size:12.5px;line-height:1.7;margin:6px 0 0"><?= e(mb_strimwidth(preg_replace('/\s+/u', ' ', (string)$r['summary']), 0, 110, '…', 'UTF-8')) ?></p>
            <?php endif; ?>
        </div>

        <div>
            <div style="display:flex;justify-content:space-between;font-size:12px">
                <span class="muted"><?= (int)$r['goal_cnt'] ?> هدف • <?= $docs_total ?> سند</span>
                <b><?= $prog ?>٪</b>
            </div>
            <div class="stp-prog"><b style="width:<?= $prog ?>%"></b></div>
            <div style="display:flex;justify-content:flex-end;gap:6px;margin-top:10px">
                <a class="act-btn act-edit" href="module_page.php?m=strategic_plan&p=add&edit=<?= (int)$r['id'] ?>">ویرایش</a>
                <a class="btn" style="width:auto;padding:5px 12px;font-size:12.5px" href="module_page.php?m=strategic_plan&p=view&id=<?= (int)$r['id'] ?>">باز کردن</a>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php else: ?>
<div class="card">
    <p class="muted">برنامه‌ای در این بخش ثبت نشده است.</p>
    <a class="btn" style="width:auto" href="module_page.php?m=strategic_plan&p=add">+ تعریف اولین برنامه راهبردی</a>
</div>
<?php endif; ?>
