<?php
/**
 * «تاریخچه اقامت‌ها» — جستجو + فیلتر ساختمان/وضعیت ؛ مدیر و مسئولان همراه‌سرا می‌توانند تخلیه، ویرایش و حذف کنند
 * (کاربرانِ دیگری که به ماژول دسترسی دارند فقط می‌بینند). سمت سرور هم همین‌ها در hs_checkout / hs_stay_update / hs_stay_delete بررسی می‌شود.
 */
$hs_sa = !empty($hs_standalone);
$base = $hs_sa ? 'hamrahsara?p=list' : 'module_page.php?m=hamrahsara&p=list';
$can = hs_can_write();
$msg = ''; $err = '';
$edit_id = $can ? (int)($_GET['edit'] ?? 0) : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';
    if ($act === 'hs_out')      { list($ok, $m) = hs_checkout($_POST['stay_id'] ?? 0); header('Location: ' . $base . '&done=' . urlencode($m)); exit; }
    if ($act === 'hs_del')      { list($ok, $m) = hs_stay_delete($_POST['stay_id'] ?? 0); header('Location: ' . $base . '&done=' . urlencode($m)); exit; }
    if ($act === 'hs_edit') {
        $edit_id = $can ? (int)($_POST['stay_id'] ?? 0) : 0;
        list($ok, $m) = hs_stay_update($edit_id, $_POST);
        if ($ok) { header('Location: ' . $base . '&done=' . urlencode($m)); exit; }
        $err = $m;
    }
}
$msg = (string)($_GET['done'] ?? '');

// ---------- حالت ویرایش ----------
if ($edit_id && ($stay = hs_stay_get($edit_id))):
    $f = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $stay;
    $pid = (int)($f['person_id'] ?? 0);
    $pp = $pid ? hs_person($pid) : null;
    $pname = $pp ? $pp[1] : ((string)($stay['guest_name'] ?? ''));
?>
<div class="head"><h2>ویرایش اقامت — واحد <?= e(hs_room_label(['name' => $stay['room_name'], 'number' => $stay['number']])) ?></h2><span><a class="light" href="<?= e($base) ?>">بازگشت</a></span></div>
<?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>
<div class="card">
    <form method="post" class="stack">
        <input type="hidden" name="action" value="hs_edit"><input type="hidden" name="stay_id" value="<?= (int)$stay['id'] ?>">
        <?php person_picker($pid, $pname, 'تحویل‌گیرنده (از بانک اطلاعات)', 'hs'); ?>
        <?php if (!$stay['person_id']): ?><span class="hint">این اقامت قدیمی به شخصی در بانک اطلاعات وصل نیست (نام ثبت‌شده: «<?= e($stay['guest_name']) ?>»)؛ برای اتصال، شخص را انتخاب کنید.</span><?php endif; ?>
        <label>موبایل *</label><input type="text" name="phone" id="hs_phone" required inputmode="numeric" value="<?= e($f['phone'] ?? '') ?>">
        <label>نام بیمار</label><input type="text" name="patient_name" value="<?= e($f['patient_name'] ?? '') ?>">
        <label>تعداد نفرات</label><input type="text" name="persons" inputmode="numeric" value="<?= e($f['persons'] ?? '1') ?>">
        <label>توضیحات</label><textarea name="note" rows="2"><?= e($f['note'] ?? '') ?></textarea>
        <button class="btn">ذخیره‌ی تغییرات</button>
    </form>
</div>
<?php return; endif;

// ---------- لیست ----------
$q     = trim((string)($_GET['q'] ?? ''));
$q_err = ($q !== '' && mb_strlen(normalize_fa($q), 'UTF-8') < 3) ? 'برای جستجو حداقل ۳ کاراکتر وارد کنید.' : '';
$q_eff = $q_err === '' ? $q : '';
$st = in_array($_GET['st'] ?? 'all', ['in', 'out', 'all'], true) ? ($_GET['st'] ?? 'all') : 'all';
$sh = (int)($_GET['sh'] ?? 0);
$shelters = hs_shelters(true);
$where = '1'; $par = [];
if (hs_scope()) $where .= ' AND s.shelter_id = ' . (int)hs_scope(); elseif ($sh) $where .= ' AND s.shelter_id = ' . $sh;
if ($st === 'in') $where .= ' AND s.check_out IS NULL'; elseif ($st === 'out') $where .= ' AND s.check_out IS NOT NULL';
foreach (array_slice(preg_split('/\s+/u', fa_to_en($q_eff), -1, PREG_SPLIT_NO_EMPTY), 0, 5) as $i => $t) {
    $where .= " AND CONCAT_WS(' ', s.guest_name, s.patient_name, s.phone, s.note, r.number, r.name) LIKE :q$i";
    $par["q$i"] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $t) . '%';
}
$from = "FROM hs_stays s JOIN hs_rooms r ON r.id = s.room_id JOIN hs_shelters h ON h.id = s.shelter_id LEFT JOIN users u ON u.id = s.user_id WHERE $where";
$cn = db()->prepare("SELECT COUNT(*) $from"); $cn->execute($par); $total = (int)$cn->fetchColumn();
$per = per_page(); $pages = max(1, (int)ceil($total / $per)); $page = min($pages, max(1, (int)($_GET['page'] ?? 1)));
$rs = db()->prepare("SELECT s.*, r.number, r.name room_name, h.name shelter_name, u.full_name caretaker $from ORDER BY s.id DESC LIMIT $per OFFSET " . (($page - 1) * $per));
$rs->execute($par); $rows = $rs->fetchAll();
$url = function ($o = []) use ($base, $q_eff, $st, $sh) {
    $a = array_merge(['q' => $q_eff, 'st' => $st, 'sh' => $sh, 'page' => 1], $o);
    $a = array_filter($a, function ($v, $k) { return $k === 'st' ? $v !== 'all' : ($v !== '' && $v !== 0 && $v !== 1); }, ARRAY_FILTER_USE_BOTH);
    return $base . ($a ? '&' . http_build_query($a) : '');
};
?>
<div class="head"><h2>تاریخچه اقامت‌ها (<?= $total ?>)</h2><?php if (!$hs_sa): ?><span><a class="btn" href="module_page.php?m=hamrahsara&p=rooms">+ ثبت اقامت</a></span><?php endif; ?></div>
<?php if ($msg !== ''): ?><p class="ok"><?= e($msg) ?></p><?php endif; ?>
<?php if (!$can): ?><p class="muted">فقط مشاهده — تخلیه، ویرایش و حذف را مدیر و مسئولان همراه‌سرا انجام می‌دهند.</p><?php endif; ?>
<div class="card">
    <form method="get" action="<?= $hs_sa ? 'hamrahsara' : 'module_page.php' ?>" class="searchbar" style="margin-top:0">
        <?php if (!$hs_sa): ?><input type="hidden" name="m" value="hamrahsara"><?php endif; ?><input type="hidden" name="p" value="list">
        <input type="text" name="q" autocomplete="off" value="<?= e($q) ?>" placeholder="جستجو (حداقل ۳ کاراکتر): نام، بیمار، موبایل، واحد...">
        <?php if (!hs_scope() && count($shelters) > 1): ?>
        <select name="sh" onchange="this.form.submit()"><option value="0">همه‌ی ساختمان‌ها</option><?php foreach ($shelters as $s): ?><option value="<?= (int)$s['id'] ?>" <?= $sh === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select>
        <?php endif; ?>
        <select name="st" onchange="this.form.submit()"><option value="all" <?= $st === 'all' ? 'selected' : '' ?>>همه</option><option value="in" <?= $st === 'in' ? 'selected' : '' ?>>مقیم</option><option value="out" <?= $st === 'out' ? 'selected' : '' ?>>تخلیه‌شده</option></select>
        <button class="btn">جستجو</button>
        <?php if ($q !== '' || $st !== 'all' || $sh): ?><a class="light btn-clear" href="<?= e($base) ?>">پاک کردن</a><?php endif; ?>
    </form>
    <?php if ($q_err): ?><div class="search-err"><?= e($q_err) ?></div><?php endif; ?>
</div>
<div class="wrap"><table>
    <tr><th>ساختمان</th><th>واحد</th><th>تحویل‌گیرنده</th><th>بیمار</th><th>موبایل</th><th>نفرات</th><th>ورود</th><th>تخلیه</th><th>ثبت‌کننده</th><?php if ($can): ?><th>عملیات</th><?php endif; ?></tr>
    <?php foreach ($rows as $r): ?>
    <tr>
        <td><?= e($r['shelter_name']) ?></td><td><?= e(hs_room_label(['name' => $r['room_name'], 'number' => $r['number']])) ?></td>
        <td><?php if ($r['person_id'] && !$hs_sa): ?><a href="person.php?id=<?= (int)$r['person_id'] ?>"><?= e($r['guest_name']) ?></a><?php else: ?><?= e($r['guest_name']) ?><?php endif; ?></td>
        <td><?= e($r['patient_name']) ?></td>
        <td dir="ltr"><?= e($r['phone']) ?></td><td><?= (int)$r['persons'] ?></td><td style="white-space:nowrap"><?= e(hs_dt($r['check_in'])) ?></td>
        <td style="white-space:nowrap"><?= $r['check_out'] ? e(hs_dt($r['check_out'])) : '<span class="muted">مقیم</span>' ?></td><td><?= e($r['caretaker']) ?></td>
        <?php if ($can): ?>
        <td>
            <div class="act-btns">
                <?php if (!$r['check_out']): ?><form method="post" onsubmit="return confirm('تخلیه ثبت شود؟')"><input type="hidden" name="action" value="hs_out"><input type="hidden" name="stay_id" value="<?= (int)$r['id'] ?>"><button class="act-btn act-warn">تخلیه</button></form><?php endif; ?>
                <a class="act-btn act-edit" href="<?= e($base . '&edit=' . (int)$r['id']) ?>">ویرایش</a>
                <form method="post" onsubmit="return confirm('این اقامت برای همیشه حذف شود؟')"><input type="hidden" name="action" value="hs_del"><input type="hidden" name="stay_id" value="<?= (int)$r['id'] ?>"><button class="act-btn act-del del">حذف</button></form>
            </div>
        </td>
        <?php endif; ?>
    </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="10">موردی پیدا نشد.</td></tr><?php endif; ?>
</table></div>
<?php if ($pages > 1): ?><div class="pager">
    <?php if ($page > 1): ?><a href="<?= e($url(['page' => $page - 1])) ?>">« قبلی</a><?php endif; ?>
    <?php for ($i = max(1, $page - 2); $i <= min($pages, $page + 2); $i++): ?><?php if ($i == $page): ?><span class="cur"><?= $i ?></span><?php else: ?><a href="<?= e($url(['page' => $i])) ?>"><?= $i ?></a><?php endif; ?><?php endfor; ?>
    <?php if ($page < $pages): ?><a href="<?= e($url(['page' => $page + 1])) ?>">بعدی »</a><?php endif; ?>
</div><?php endif; ?>
