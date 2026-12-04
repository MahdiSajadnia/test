<?php
/**
 * لیست و بایگانی سبک پروژه‌ها و پویش‌ها — module_page.php?m=projects&p=list|active|archived
 */
$pdo  = db();
$page = (string)($_GET['p'] ?? 'list');
$kmap = ['project' => 'پروژه', 'campaign' => 'پویش'];
$smap = prj_statuses();
$pmap = prj_priorities();
$unit = prj_unit();

$f_kind = (string)($_GET['kind'] ?? '');
$q      = trim((string)($_GET['q'] ?? ''));

$where = [];
$bind  = [];
if ($page === 'active') {
    $where[] = "p.status IN ('planning','active','paused')";
} elseif ($page === 'archived') {
    $where[] = "p.status IN ('completed','archived')";
}
if ($f_kind !== '' && isset($kmap[$f_kind])) {
    $where[] = 'p.kind = ?';
    $bind[]  = $f_kind;
}
if ($q !== '') {
    $where[] = '(p.code LIKE ? OR p.title LIKE ? OR p.summary LIKE ? OR p.outcomes LIKE ?)';
    $lk = '%' . $q . '%';
    array_push($bind, $lk, $lk, $lk, $lk);
}

$sql = "SELECT p.*,
        CONCAT_WS(' ', NULLIF(per.first_name,''), NULLIF(per.last_name,''), NULLIF(per.company_name,'')) AS lead_name
        FROM projects_items p
        LEFT JOIN persons per ON per.id = p.lead_person_id"
     . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
     . " ORDER BY FIELD(p.status,'active','planning','paused','completed','archived'), p.id DESC";

$st = $pdo->prepare($sql);
$st->execute($bind);
$rows = $st->fetchAll();

if (isset($_GET['export']) && $_GET['export'] === 'xlsx') {
    $hdr = ['کد', 'نوع', 'عنوان', 'دسته', 'وضعیت', 'اولویت', 'شروع', 'پایان هدف', 'پایان واقعی', 'پیشرفت (%)', 'بودجه هدف', 'جذب‌شده', 'هزینه‌شده', 'مسئول'];
    $data = [];
    foreach ($rows as $r) {
        $data[] = [
            $r['code'], $kmap[$r['kind']] ?? $r['kind'], $r['title'], $r['category'],
            $smap[$r['status']] ?? $r['status'], $pmap[$r['priority']] ?? $r['priority'],
            to_jalali($r['start_date']), to_jalali($r['end_date']), to_jalali($r['actual_end_date']),
            (int)$r['progress_pct'], (int)$r['budget_target'], (int)$r['budget_raised'], (int)$r['budget_spent'],
            trim((string)$r['lead_name']),
        ];
    }
    xlsx_send('projects_archive', 'بایگانی پروژه‌ها و پویش‌ها', $hdr, $data);
    exit;
}

$qstr = http_build_query(array_filter(['m' => 'projects', 'p' => $page, 'kind' => $f_kind, 'q' => $q]));
?>
<div class="head">
    <h2>پروژه‌ها و پویش‌ها</h2>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a class="light" style="width:auto" href="module_page.php?<?= e($qstr) ?>&export=xlsx">اکسل</a>
        <a class="btn" href="module_page.php?m=projects&p=add">+ پروژه / پویش جدید</a>
    </div>
</div>

<?php if (isset($_GET['saved'])): ?><p class="ok">پروژه / پویش ذخیره شد.</p><?php endif; ?>
<?php if (isset($_GET['deleted'])): ?><p class="ok">رکورد پروژه حذف شد.</p><?php endif; ?>

<div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:12px">
    <div class="prj-tabs" style="margin:0">
        <a href="module_page.php?m=projects&p=list" class="<?= $page === 'list' ? 'on' : '' ?>">همه</a>
        <a href="module_page.php?m=projects&p=active" class="<?= $page === 'active' ? 'on' : '' ?>">در حال اجرا</a>
        <a href="module_page.php?m=projects&p=archived" class="<?= $page === 'archived' ? 'on' : '' ?>">بایگانی اجراشده</a>
    </div>
    <form method="get" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;margin:0">
        <input type="hidden" name="m" value="projects">
        <input type="hidden" name="p" value="<?= e($page) ?>">
        <select name="kind" style="width:auto;margin:0" onchange="this.form.submit()">
            <option value="">همه انواع</option>
            <option value="project" <?= $f_kind === 'project' ? 'selected' : '' ?>>پروژه‌ها</option>
            <option value="campaign" <?= $f_kind === 'campaign' ? 'selected' : '' ?>>پویش‌ها</option>
        </select>
        <input type="text" name="q" value="<?= e($q) ?>" placeholder="جستجو..." style="width:190px;margin:0">
        <button class="light" style="width:auto;margin:0">اعمال</button>
    </form>
</div>

<?php if ($rows): ?>
<div class="prj-grid">
    <?php foreach ($rows as $r):
        $prog = max(0, min(100, (int)$r['progress_pct']));
    ?>
    <div class="card" style="display:flex;flex-direction:column;justify-content:space-between;gap:10px;margin:0">
        <div>
            <div style="display:flex;justify-content:space-between;gap:6px;align-items:center;margin-bottom:6px">
                <span class="prj-badge <?= e($r['status']) ?>"><?= e($smap[$r['status']] ?? $r['status']) ?></span>
                <span class="muted" style="font-size:12px"><?= e($kmap[$r['kind']] ?? '') ?> • <?= e($r['code']) ?></span>
            </div>
            <h3 style="margin:0 0 4px">
                <a href="module_page.php?m=projects&p=view&id=<?= (int)$r['id'] ?>" style="color:inherit;text-decoration:none"><?= e($r['title']) ?></a>
            </h3>
            <div class="muted" style="font-size:12px">
                <?= $r['category'] !== '' ? e($r['category']) : '' ?>
                <?= trim((string)$r['lead_name']) !== '' ? ' • مسئول: ' . e($r['lead_name']) : '' ?>
            </div>
            <?php if ((int)$r['budget_target'] > 0): ?>
                <div class="muted" style="font-size:12px;margin-top:4px">
                    بودجه: <b><?= number_format((float)$r['budget_raised']) ?></b> از <?= number_format((float)$r['budget_target']) ?> <?= e($unit) ?>
                </div>
            <?php endif; ?>
        </div>

        <div>
            <div style="display:flex;justify-content:space-between;font-size:12px">
                <span class="muted"><?= to_jalali($r['start_date']) ? 'شروع: ' . e(to_jalali($r['start_date'])) : 'پیشرفت' ?></span>
                <b><?= $prog ?>٪</b>
            </div>
            <div class="prj-prog"><b style="width:<?= $prog ?>%"></b></div>
            <div style="display:flex;justify-content:flex-end;gap:6px;margin-top:10px">
                <a class="act-btn act-edit" href="module_page.php?m=projects&p=add&edit=<?= (int)$r['id'] ?>">ویرایش</a>
                <a class="btn" style="width:auto;padding:5px 12px;font-size:12.5px" href="module_page.php?m=projects&p=view&id=<?= (int)$r['id'] ?>">مشاهده پرونده</a>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php else: ?>
<div class="card">
    <p class="muted">موردی در این بخش ثبت نشده است.</p>
    <a class="btn" style="width:auto" href="module_page.php?m=projects&p=add">+ ثبت اولین پروژه یا پویش</a>
</div>
<?php endif; ?>
