<?php
list_tools_handle();   // ⚙: تعداد رکورد هر صفحه
/**
 * «لیست مناسبت‌ها» (module_page.php?m=events&p=list)
 * مرتب بر اساس وقوع بعدی (نزدیک‌ترین اول)؛ جستجو در عنوان، فیلتر زمان (۷ / ۳۰ روز آینده)، صفحه‌بندی، ویرایش و حذف (POST: evt_delete)
 */
$base = 'module_page.php?m=events&p=list';

// ---------- حذف ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'evt_delete') {
    $st = db()->prepare("SELECT title FROM `events` WHERE id = ?");
    $st->execute([(int)($_POST['event_id'] ?? 0)]);
    if ($t = $st->fetchColumn()) {
        db()->prepare("DELETE FROM `events` WHERE id = ?")->execute([(int)$_POST['event_id']]);
        log_action('حذف مناسبت', $t);
    }
    header('Location: ' . $base . '&deleted=1');
    exit;
}

// ---------- داده و فیلتر ----------
$q     = trim((string)($_GET['q'] ?? ''));
$q_err = ($q !== '' && mb_strlen(normalize_fa($q), 'UTF-8') < 3) ? 'برای جستجو حداقل ۳ کاراکتر وارد کنید.' : '';
$q_eff = $q_err === '' ? $q : '';
$when = in_array($_GET['when'] ?? '', ['today', '7', '30'], true) ? $_GET['when'] : '';
$rows = array_values(array_filter(evt_all($q_eff), function ($r) use ($when) {
    if ($when === '') return true;
    if ($r['days'] === null) return false;
    return $when === 'today' ? $r['days'] === 0 : $r['days'] <= (int)$when;
}));

// ---------- خروجی اکسل (xlsx): همه نتایج فعلی ----------
if (($_GET['export'] ?? '') === 'xlsx') {
    $types_x = evt_types(); $xrows = [];
    foreach ($rows as $r) {
        $xrows[] = [$r['title'], $types_x[$r['calendar_type']] ?? $r['calendar_type'], (int)$r['event_day'],
                    evt_months($r['calendar_type'])[(int)$r['event_month'] - 1] ?? '',
                    $r['next_ts'] ? evt_fmt_jalali($r['next_ts'], true) : '', $r['days']];
    }
    log_action('خروجی اکسل', 'مناسبت‌ها - ' . count($xrows) . ' ردیف');
    xlsx_send(dl_name(['لیست یادآوری مناسبت‌ها', dl_today()]), 'مناسبت‌ها',
              ['عنوان', 'نوع تقویم', 'روز', 'ماه', 'وقوع بعدی', 'روز مانده'], $xrows);
}

$per   = per_page();
$total = count($rows);
$pages = max(1, (int)ceil($total / $per));
$page  = min($pages, max(1, (int)($_GET['page'] ?? 1)));
$slice = array_slice($rows, ($page - 1) * $per, $per);

$url = function (array $over = []) use ($q_eff, $when, $page, $base) {
    $a = array_merge(['q' => $q_eff, 'when' => $when, 'page' => $page], $over);
    $a = array_filter($a, function ($v) { return $v !== '' && $v !== 1; });
    return $base . ($a ? '&' . http_build_query($a) : '');
};
$types = evt_types();
?>
<div class="head">
    <h2>یادآوری مناسبت‌ها (<?= $total ?>)</h2>
    <span><?= list_tools(['export' => $url(['export' => 'xlsx', 'page' => 1]), 'add' => 'module_page.php?m=events&p=add']) ?></span>
</div>
<?php list_tools_panel('events_list'); ?>
<?php if (isset($_GET['saved'])): ?><p class="ok">مناسبت ذخیره شد.</p><?php endif; ?>
<?php if (isset($_GET['deleted'])): ?><p class="ok">مناسبت حذف شد.</p><?php endif; ?>
<?php if (evt_opt('enabled', '0') !== '1'): ?>
    <p class="muted">⛔ یادآوری خودکار فعال نیست<?= is_admin() ? ' (از تنظیمات فعال کنید)' : '' ?>؛ این لیست فقط برای مشاهده است.</p>
<?php endif; ?>

<div class="card">
<form method="get" action="module_page.php" class="searchbar" style="margin-top:0">
    <input type="hidden" name="m" value="events"><input type="hidden" name="p" value="list">
    <?php if ($when !== ''): ?><input type="hidden" name="when" value="<?= e($when) ?>"><?php endif; ?>
    <input type="text" name="q" autocomplete="chrome-off" value="<?= e($q) ?>" placeholder="جستجو در عنوان مناسبت (حداقل ۳ کاراکتر)...">
    <button class="btn">جستجو</button>
    <?php if ($q !== '' || $when !== ''): ?><a class="light btn-clear" href="<?= e($base) ?>">پاک کردن</a><?php endif; ?>
</form>
<?php if ($q_err): ?><div class="search-err"><?= e($q_err) ?></div><?php endif; ?>

<div class="filters">
    <span class="muted">زمان:</span>
    <a class="chip <?= $when === '' ? 'on' : '' ?>"      href="<?= e($url(['when' => '', 'page' => 1])) ?>">همه</a>
    <a class="chip <?= $when === 'today' ? 'on' : '' ?>" href="<?= e($url(['when' => 'today', 'page' => 1])) ?>">امروز</a>
    <a class="chip <?= $when === '7' ? 'on' : '' ?>"     href="<?= e($url(['when' => '7', 'page' => 1])) ?>">۷ روز آینده</a>
    <a class="chip <?= $when === '30' ? 'on' : '' ?>"    href="<?= e($url(['when' => '30', 'page' => 1])) ?>">۳۰ روز آینده</a>
</div>
</div>

<div class="wrap">
    <table>
        <tr><th>#</th><th>عنوان</th><th>تقویم</th><th>روز و ماه</th><th>وقوع بعدی</th><th>زمان مانده</th><th>عملیات</th></tr>
        <?php foreach ($slice as $i => $r): ?>
        <tr>
            <td><?= ($page - 1) * $per + $i + 1 ?></td>
            <td><b><?= e($r['title']) ?></b></td>
            <td><?= e($types[$r['calendar_type']] ?? $r['calendar_type']) ?></td>
            <td><?= (int)$r['event_day'] ?> <?= e(evt_months($r['calendar_type'])[(int)$r['event_month'] - 1] ?? '') ?></td>
            <td style="white-space:nowrap"><?= $r['next_ts'] ? e(evt_fmt_jalali($r['next_ts'], true)) : '—' ?></td>
            <td><?= $r['days'] === null ? '—' : e(evt_days_text($r['days'])) ?></td>
            <td>
                <div class="act-btns">
                    <a class="act-btn act-edit" href="module_page.php?m=events&p=add&edit=<?= (int)$r['id'] ?>">ویرایش</a>
                    <form method="post" onsubmit="return confirm('حذف این مناسبت قطعی است. مطمئن هستید؟')">
                        <input type="hidden" name="action" value="evt_delete">
                        <input type="hidden" name="event_id" value="<?= (int)$r['id'] ?>">
                        <button class="act-btn act-del del">حذف</button>
                    </form>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$slice): ?>
        <tr><td colspan="7"><?= ($q_eff !== '' || $when !== '') ? 'مناسبتی پیدا نشد.' : 'هنوز مناسبتی ثبت نشده است.' ?></td></tr>
        <?php endif; ?>
    </table>
</div>

<?php if ($pages > 1): ?>
<div class="pager">
    <?php if ($page > 1): ?><a href="<?= e($url(['page' => $page - 1])) ?>">« قبلی</a><?php endif; ?>
    <?php for ($i = max(1, $page - 2); $i <= min($pages, $page + 2); $i++): ?>
        <?php if ($i == $page): ?><span class="cur"><?= $i ?></span><?php else: ?><a href="<?= e($url(['page' => $i])) ?>"><?= $i ?></a><?php endif; ?>
    <?php endfor; ?>
    <?php if ($page < $pages): ?><a href="<?= e($url(['page' => $page + 1])) ?>">بعدی »</a><?php endif; ?>
</div>
<?php endif; ?>
