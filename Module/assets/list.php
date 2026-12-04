<?php
/**
 * لیست اموال: module_page.php?m=assets&p=list_permanent  یا  p=list_loan
 * (هر دو زیرمنو همین فایل‌اند؛ نوع از کلید صفحه خوانده می‌شود)
 * جستجو، فیلتر دسته‌بندی، جمع قیمت، صفحه‌بندی، ویرایش و حذف (POST: asset_delete)
 */
$kinds = ast_kinds();
$kind  = ast_page_kind();
$base  = 'module_page.php?m=assets&p=list_' . $kind;
$unit  = ast_unit();
$loan  = ($kind === 'loan');

list_tools_handle();                                                // ⚙: تعداد رکورد هر صفحه
$has_don = (bool)db()->query("SHOW TABLES LIKE 'donations'")->fetch();        // ماژول خیرین (اهداکننده)

// ---------- حذف ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'asset_delete') {
    $st = db()->prepare("SELECT * FROM assets WHERE id = ?");
    $st->execute([(int)($_POST['asset_id'] ?? 0)]);
    if ($a = $st->fetch()) {
        // مالی که در «اهدای امانی تجهیزات» سابقه‌ی تحویل دارد حذف نمی‌شود (سابقه نشکند)
        if (function_exists('eql_asset_used') && eql_asset_used($a['id'])) {
            header('Location: ' . $base . '&inuse=1');
            exit;
        }
        db()->prepare("DELETE FROM assets WHERE id = ?")->execute([$a['id']]);
        log_action('حذف اموال', log_pairs(['شماره اموال' => $a['asset_no'], 'عنوان' => $a['title'], 'دسته' => $a['category'] ?? '']));
    }
    header('Location: ' . $base . '&deleted=1');
    exit;
}

// ---------- جستجو و فیلتر ----------
$q     = trim($_GET['q'] ?? '');
$q_err = ($q !== '' && mb_strlen(normalize_fa($q), 'UTF-8') < 3) ? 'برای جستجو حداقل ۳ کاراکتر وارد کنید.' : '';
$q_eff = $q_err === '' ? $q : '';
$cat   = trim($_GET['cat'] ?? '');
$avail = ($loan && in_array($_GET['avail'] ?? '', ['free', 'out'], true)) ? (string)$_GET['avail'] : '';
$from_fa = trim(fa_to_en((string)($_GET['from'] ?? '')));
$to_fa   = trim(fa_to_en((string)($_GET['to'] ?? '')));
$from_g  = $from_fa !== '' ? parse_jalali($from_fa) : false;
$to_g    = $to_fa !== '' ? parse_jalali($to_fa) : false;
$where = 'kind = :kind';
$par   = ['kind' => $kind];
foreach (array_slice(preg_split('/\s+/u', fa_to_en($q_eff), -1, PREG_SPLIT_NO_EMPTY), 0, 6) as $i => $t) {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $t) . '%';
    // جستجو در اهداکننده هم (نام شخصی که این مال از اهدای او ثبت شده)
    $dsub = $has_don ? " OR donation_id IN (SELECT dn.id FROM donations dn JOIN persons dp ON dp.id = dn.person_id WHERE CONCAT_WS(' ', dp.first_name, dp.last_name, dp.company_name) LIKE :d$i)" : '';
    $where .= " AND (CONCAT_WS(' ', asset_no, title, category, description) LIKE :q$i$dsub)";
    $par["q$i"] = $like;
    if ($has_don) $par["d$i"] = $like;
}
if ($cat !== '') { $where .= ' AND category = :cat'; $par['cat'] = $cat; }
if ($from_g !== false) { $where .= ' AND acquired_at >= :dfrom'; $par['dfrom'] = $from_g; } else $from_fa = '';
if ($to_g !== false)   { $where .= ' AND acquired_at <= :dto';   $par['dto']   = $to_g;   } else $to_fa = '';
if ($avail === 'free') {
    $where .= " AND id NOT IN (SELECT asset_id FROM equipment_loan_items WHERE returned_at IS NULL)";
} elseif ($avail === 'out') {
    $where .= " AND id IN (SELECT asset_id FROM equipment_loan_items WHERE returned_at IS NULL)";
}

$st = db()->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(price),0) AS sp, COALESCE(SUM(penalty),0) AS sf FROM assets WHERE $where");
$st->execute($par);
$agg   = $st->fetch();
$total = (int)$agg['n'];
$per   = per_page();
$pages = max(1, (int)ceil($total / $per));
$page  = min($pages, max(1, (int)($_GET['page'] ?? 1)));

// مرتب‌سازی با کلیک روی عنوان ستون (sort=KEY&dir=asc|desc)؛ فقط کلیدهای این فهرست سفید (عبارت SQL ثابت است). پیش‌فرض: شماره
$sorts = ['no' => 'asset_no', 'title' => 'title', 'cat' => 'category', 'penalty' => 'penalty',
          'date' => 'acquired_at', 'price' => 'price', 'by' => 'created_by'];
$sort = (string)($_GET['sort'] ?? '');
if (!isset($sorts[$sort])) $sort = '';
$dir  = ($_GET['dir'] ?? '') === 'desc' ? 'desc' : 'asc';
$order = $sort !== '' ? $sorts[$sort] . " $dir, asset_no ASC, id ASC" : 'asset_no ASC, id ASC';

// ---------- خروجی اکسل (xlsx): همه نتایج فعلی (با جستجو، فیلتر و مرتب‌سازی)، نه فقط یک صفحه ----------
if (($_GET['export'] ?? '') === 'xlsx') {
    $ex = db()->prepare("SELECT * FROM assets WHERE $where ORDER BY $order LIMIT 50000");
    $ex->execute($par);
    $heads = ['شماره', 'عنوان', 'دسته‌بندی'];
    if ($loan) $heads[] = 'جریمه امانی (' . $unit . ')';
    array_push($heads, 'تاریخ خرید / اهدا', 'قیمت خرید / اهدا (' . $unit . ')', 'توضیحات', 'اهداکننده', 'ثبت‌کننده');
    $xrows = [];
    $exr = $ex->fetchAll();
    $exd = ($has_don) ? (function ($rs) {
        $ids = array_filter(array_map('intval', array_column($rs, 'donation_id'))); $o = [];
        if ($ids) foreach (db()->query("SELECT dn.id AS did, p.type, p.first_name, p.last_name, p.company_name FROM donations dn JOIN persons p ON p.id = dn.person_id WHERE dn.id IN (" . implode(',', $ids) . ")")->fetchAll() as $d) $o[(int)$d['did']] = person_name($d);
        return $o;
    })($exr) : [];
    foreach ($exr as $r) {
        $row = [(string)$r['asset_no'], $r['title'], $r['category']];
        if ($loan) $row[] = $r['penalty'] === null ? null : (int)$r['penalty'];
        array_push($row, to_jalali($r['acquired_at']), $r['price'] === null ? null : (int)$r['price'], $r['description'], $exd[(int)($r['donation_id'] ?? 0)] ?? '', who($r['created_by']));
        $xrows[] = $row;
    }
    $tot = ['قیمت خرید / اهدا (' . $unit . ')' => (int)$agg['sp']];
    if ($loan) $tot['جریمه امانی (' . $unit . ')'] = (int)$agg['sf'];
    log_action('خروجی اکسل', $kinds[$kind] . ' - ' . count($xrows) . ' ردیف');
    xlsx_send(dl_name(['لیست ' . $kinds[$kind], dl_today()]), $kinds[$kind], $heads, $xrows, ['total' => $tot]);
}

$st = db()->prepare("SELECT * FROM assets WHERE $where ORDER BY $order LIMIT $per OFFSET " . (($page - 1) * $per));
$st->execute($par);
$rows = $st->fetchAll();
// اهداکننده‌ی هر مال (از «خیرین»: مالی که از یک اهدا ساخته شده)؛ یک کوئری برای همه‌ی ردیف‌ها
$donors = [];
$donor_of = function (array $rs) use ($has_don) {
    $ids = array_filter(array_map('intval', array_column($rs, 'donation_id')));
    $out = [];
    if ($has_don && $ids) {
        foreach (db()->query("SELECT dn.id AS did, p.id AS pid, p.type, p.first_name, p.last_name, p.company_name FROM donations dn JOIN persons p ON p.id = dn.person_id WHERE dn.id IN (" . implode(',', $ids) . ")")->fetchAll() as $d) $out[(int)$d['did']] = $d;
    }
    return $out;
};
$donors = $donor_of($rows);
// تعداد فایل‌های پیوست هر مال این صفحه (یک کوئری برای همه)
$fcount = [];
if ($rows) {
    foreach (db()->query("SELECT asset_id, COUNT(*) c FROM asset_files WHERE asset_id IN (" . implode(',', array_map('intval', array_column($rows, 'id'))) . ") GROUP BY asset_id")->fetchAll() as $fc) $fcount[(int)$fc['asset_id']] = (int)$fc['c'];
}
// اموال امانی: الان دست چه کسی است (ماژول «اهدای امانی تجهیزات»؛ اگر نصب نباشد ستون نمایش داده نمی‌شود)
$holders = ($loan && function_exists('eql_holders')) ? eql_holders(array_column($rows, 'id')) : null;

// فهرست دسته‌بندی‌های فیلتر: تنظیمات + آنچه واقعا در این نوع ثبت شده
$cats = ast_categories($kind);
$cs = db()->prepare("SELECT DISTINCT category FROM assets WHERE kind = ? AND category IS NOT NULL AND category <> ''");
$cs->execute([$kind]);
foreach ($cs->fetchAll(PDO::FETCH_COLUMN) as $c) $cats[$c] = $c;

$url = function ($pg, $by = null, $to = null, $ov = []) use ($base, $q_eff, $cat, $avail, $from_fa, $to_fa, $sort, $dir) {
    $by = $by ?? $sort; $to = $to ?? $dir;
    $a = array_merge(['q' => $q_eff, 'cat' => $cat, 'avail' => $avail, 'from' => $from_fa, 'to' => $to_fa, 'sort' => $by, 'dir' => $by !== '' ? $to : '', 'page' => $pg > 1 ? $pg : ''], $ov);
    $a = array_filter($a, function ($v) { return $v !== '' && $v !== null; });
    return $base . ($a ? '&' . http_build_query($a) : '');
};
// عنوان ستون قابل مرتب‌سازی: کلیک اول صعودی، بعدی نزولی
$th = function ($key, $label) use ($url, $sort, $dir) {
    $next  = ($sort === $key && $dir === 'asc') ? 'desc' : 'asc';
    $arrow = $sort === $key ? ($dir === 'asc' ? ' ▲' : ' ▼') : '';
    return '<th data-col="' . e($key) . '"><a href="' . e($url(1, $key, $next)) . '">' . e($label) . $arrow . '</a></th>';
};
$has_filter = ($q_eff !== '' || $cat !== '' || $avail !== '' || $from_fa !== '' || $to_fa !== '');
?>
<?php
$tool_cols = ['no' => ['شماره', 1], 'title' => ['عنوان', 1], 'cat' => ['دسته‌بندی', 1]];
if ($loan) $tool_cols['penalty'] = ['جریمه امانی', 1];
$tool_cols += ['date' => ['تاریخ خرید / اهدا', 1], 'price' => ['قیمت', 1], 'desc' => ['توضیحات', 1]];
if ($has_don) $tool_cols['donor'] = ['اهداکننده', 1];
$tool_cols['by'] = ['ثبت‌کننده', 1];
if ($holders !== null) $tool_cols['holder'] = ['وضعیت امانت', 1];
?>
<div class="head">
    <h2><?= e($kinds[$kind]) ?> (<?= $total ?>)</h2>
    <span><?= list_tools(['export' => $url(1) . '&export=xlsx', 'add' => 'module_page.php?m=assets&p=add_' . $kind]) ?></span>
</div>
<?php list_tools_panel('assets_' . $kind, $tool_cols, ['no', 'title']); ?>

<?php if (isset($_GET['saved'])): ?><p class="ok">ثبت شد.</p><?php endif; ?>
<?php if (isset($_GET['deleted'])): ?><p class="ok">حذف شد.</p><?php endif; ?>
<?php if (isset($_GET['inuse'])): ?><p class="error">این مال در «اهدای امانی تجهیزات» سابقه‌ی تحویل دارد و حذف نمی‌شود. اگر ثبت اشتباه است، اول ردیف تحویل آن را (از «لیست تحویل‌ها») حذف کنید.</p><?php endif; ?>

<div class="card">
<form method="get" action="module_page.php" class="searchbar" style="margin:0">
    <input type="hidden" name="m" value="assets"><input type="hidden" name="p" value="list_<?= e($kind) ?>">
    <?php if ($sort !== ''): ?><input type="hidden" name="sort" value="<?= e($sort) ?>"><input type="hidden" name="dir" value="<?= e($dir) ?>"><?php endif; ?>
    <input type="text" name="q" autocomplete="chrome-off" value="<?= e($q) ?>" placeholder="جستجو (حداقل ۳ کاراکتر): شماره، عنوان، دسته‌بندی، توضیحات...">
    <select name="cat" onchange="this.form.submit()">
        <option value="">همه دسته‌بندی‌ها</option>
        <?php foreach ($cats as $c): ?><option value="<?= e($c) ?>" <?= $cat === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?>
    </select>
    <?php if ($avail !== ''): ?><input type="hidden" name="avail" value="<?= e($avail) ?>"><?php endif; ?>
    <?php if ($from_fa !== ''): ?><input type="hidden" name="from" value="<?= e($from_fa) ?>"><?php endif; ?>
    <?php if ($to_fa !== ''): ?><input type="hidden" name="to" value="<?= e($to_fa) ?>"><?php endif; ?>
    <button class="btn">جستجو</button>
    <?php if ($has_filter || $q !== ''): ?><a class="light btn-clear" href="<?= e($base) ?>">پاک کردن</a><?php endif; ?>
</form>
<?php if ($loan): ?>
<div class="filters" style="margin:8px 0 0">
    <span class="muted">وضعیت امانت:</span>
    <a class="chip <?= $avail === '' ? 'on' : '' ?>" href="<?= e($url(1, null, null, ['avail' => ''])) ?>">همه</a>
    <a class="chip <?= $avail === 'free' ? 'on' : '' ?>" href="<?= e($url(1, null, null, ['avail' => 'free'])) ?>">آزاد (قابل تحویل)</a>
    <a class="chip <?= $avail === 'out' ? 'on' : '' ?>" href="<?= e($url(1, null, null, ['avail' => 'out'])) ?>">در دست متقاضی</a>
    <?php if ($from_fa !== '' || $to_fa !== ''): ?><span class="chip on">تاریخ<?= $from_fa !== '' ? ' از ' . e($from_fa) : '' ?><?= $to_fa !== '' ? ' تا ' . e($to_fa) : '' ?></span><?php endif; ?>
</div>
<?php elseif ($from_fa !== '' || $to_fa !== ''): ?>
<div class="filters" style="margin:8px 0 0">
    <span class="chip on">تاریخ<?= $from_fa !== '' ? ' از ' . e($from_fa) : '' ?><?= $to_fa !== '' ? ' تا ' . e($to_fa) : '' ?></span>
</div>
<?php endif; ?>
<?php if ($q_err): ?><div class="search-err"><?= e($q_err) ?></div><?php endif; ?>
</div>

<div class="wrap">
    <table>
        <tr>
            <?= $th('no', 'شماره') ?><?= $th('title', 'عنوان') ?><?= $th('cat', 'دسته‌بندی') ?>
            <?php if ($loan): ?><?= $th('penalty', 'جریمه امانی (' . $unit . ')') ?><?php endif; ?>
            <?= $th('date', 'تاریخ خرید / اهدا') ?><?= $th('price', 'قیمت خرید / اهدا (' . $unit . ')') ?><th data-col="desc">توضیحات</th><?php if ($has_don): ?><th data-col="donor">اهداکننده</th><?php endif; ?><?= $th('by', 'ثبت‌کننده') ?><?php if ($holders !== null): ?><th data-col="holder">وضعیت امانت</th><?php endif; ?><th>عملیات</th>
        </tr>
        <?php foreach ($rows as $r): ?>
        <tr>
            <td data-col="no" style="white-space:nowrap"><?= e($r['asset_no']) ?></td>
            <td data-col="title"><?= e($r['title']) ?><?php if (!empty($fcount[(int)$r['id']])): ?> <a href="module_page.php?m=assets&p=add_<?= e($r['kind']) ?>&edit=<?= (int)$r['id'] ?>" title="فایل‌های پیوست" style="text-decoration:none">📎<?= (int)$fcount[(int)$r['id']] ?></a><?php endif; ?></td>
            <td data-col="cat"><?= e($r['category']) ?></td>
            <?php if ($loan): ?><td data-col="penalty"><?= number_format((int)$r['penalty']) ?></td><?php endif; ?>
            <td data-col="date" style="white-space:nowrap"><?= e(to_jalali($r['acquired_at'])) ?></td>
            <td data-col="price"><?= $r['price'] === null ? '' : number_format((int)$r['price']) ?></td>
            <td data-col="desc"><?= nl2br(e($r['description'])) ?></td>
            <?php if ($has_don): $dn = $donors[(int)($r['donation_id'] ?? 0)] ?? null; ?>
                <td data-col="donor"><?php if ($dn): ?><a href="person.php?id=<?= (int)$dn['pid'] ?>#mod-donations"><?= e(person_name($dn)) ?></a><?php else: ?><span class="muted">—</span><?php endif; ?></td>
            <?php endif; ?>
            <td data-col="by"><?= e(who($r['created_by'])) ?></td>
            <?php if ($holders !== null): $h = $holders[(int)$r['id']] ?? null; ?>
                <td data-col="holder"><?php if ($h): ?><span style="color:<?= $h['due_at'] < date('Y-m-d') ? '#b91c1c' : '#c2410c' ?>">در دست <a href="person.php?id=<?= (int)$h['person_id'] ?>#mod-equipment_loans" style="color:inherit"><?= e($h['name']) ?></a><br>تا <?= e(to_jalali($h['due_at'])) ?></span><?php else: ?><span class="muted">آزاد</span><?php endif; ?></td>
            <?php endif; ?>
            <td>
                <div class="act-btns">
                    <a class="act-btn act-edit" href="module_page.php?m=assets&p=add_<?= e($kind) ?>&edit=<?= (int)$r['id'] ?>">ویرایش</a>
                    <form method="post" onsubmit="return confirm('این مورد حذف شود؟')">
                        <input type="hidden" name="action" value="asset_delete"><input type="hidden" name="asset_id" value="<?= (int)$r['id'] ?>">
                        <button class="act-btn act-del del">حذف</button>
                    </form>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="<?= ($loan ? 9 : 8) + ($holders !== null ? 1 : 0) + ($has_don ? 1 : 0) ?>"><?= $has_filter ? 'موردی پیدا نشد.' : 'هنوز موردی ثبت نشده است.' ?></td></tr><?php endif; ?>
    </table>
</div>
<p><b>جمع قیمت<?= $has_filter ? ' (نتایج فیلتر)' : '' ?>: <?= number_format((int)$agg['sp']) ?> <?= e($unit) ?></b>
<?php if ($loan): ?> &nbsp;|&nbsp; <b>جمع جریمه امانی: <?= number_format((int)$agg['sf']) ?> <?= e($unit) ?></b><?php endif; ?></p>

<?php if ($pages > 1): ?>
<div class="pager">
    <?php if ($page > 1): ?><a href="<?= e($url($page - 1)) ?>">« قبلی</a><?php endif; ?>
    <?php for ($i = max(1, $page - 2); $i <= min($pages, $page + 2); $i++): ?>
        <?php if ($i == $page): ?><span class="cur"><?= $i ?></span><?php else: ?><a href="<?= e($url($i)) ?>"><?= $i ?></a><?php endif; ?>
    <?php endfor; ?>
    <?php if ($page < $pages): ?><a href="<?= e($url($page + 1)) ?>">بعدی »</a><?php endif; ?>
</div>
<?php endif; ?>
