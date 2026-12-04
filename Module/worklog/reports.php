<?php
/**
 * لیست گزارش‌های من (هر کاربر فقط گزارش‌های خودش را می‌بیند) — module_page.php?m=worklog&p=reports
 */
list_tools_handle();
$uid   = me_id();
$base  = 'module_page.php?m=worklog&p=reports';
$locs  = wl_locations();
$times = wl_work_times();

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_report') {
    $rid = (int)($_POST['report_id'] ?? 0);
    $st = db()->prepare("SELECT id, title FROM work_reports WHERE id = ? AND user_id = ?");
    $st->execute([$rid, $uid]);
    if ($r = $st->fetch()) {
        db()->prepare("DELETE FROM work_reports WHERE id = ? AND user_id = ?")->execute([$rid, $uid]);
        log_action('حذف گزارش فعالیت', $r['title']);
        header('Location: ' . wl_safe_back($_POST['back'] ?? '', $base) . (strpos(wl_safe_back($_POST['back'] ?? '', $base), '?') !== false ? '&' : '?') . 'deleted=1');
        exit;
    } else {
        $err = 'گزارش پیدا نشد یا مجوز حذف آن را ندارید.';
    }
}

$q      = trim((string)($_GET['q'] ?? ''));
$q_err  = ($q !== '' && mb_strlen(normalize_fa($q), 'UTF-8') < 3) ? 'برای جستجو حداقل ۳ کاراکتر وارد کنید.' : '';
$q_eff  = $q_err === '' ? $q : '';
$loc_f  = (string)($_GET['loc'] ?? 'all');
if (!in_array($loc_f, ['all', 'office', 'outside'], true)) $loc_f = 'all';
$wt_f   = (string)($_GET['wt'] ?? 'all');
if (!in_array($wt_f, ['all', 'in_hours', 'out_hours'], true)) $wt_f = 'all';
$from_fa = trim(fa_to_en((string)($_GET['from'] ?? '')));
$to_fa   = trim(fa_to_en((string)($_GET['to'] ?? '')));
$from_g  = $from_fa !== '' ? parse_jalali($from_fa) : false;
$to_g    = $to_fa !== '' ? parse_jalali($to_fa) : false;
if ($from_g === false) $from_fa = '';
if ($to_g === false) $to_fa = '';

$where = 'user_id = :uid';
$par   = ['uid' => $uid];
if ($loc_f !== 'all') { $where .= ' AND location_type = :loc'; $par['loc'] = $loc_f; }
if ($wt_f !== 'all')  { $where .= ' AND work_time = :wt';      $par['wt']  = $wt_f; }
if ($from_g !== false){ $where .= ' AND activity_date >= :df';  $par['df']  = $from_g; }
if ($to_g !== false)  { $where .= ' AND activity_date <= :dt';  $par['dt']  = $to_g; }

foreach (array_slice(preg_split('/\s+/u', fa_to_en($q_eff), -1, PREG_SPLIT_NO_EMPTY), 0, 6) as $i => $t) {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], strtr($t, ['ي' => 'ی', 'ك' => 'ک'])) . '%';
    $par["q$i"] = $like;
    $where .= " AND REPLACE(REPLACE(CONCAT_WS(' ', title, COALESCE(result,''), COALESCE(description,'')), 'ي', 'ی'), 'ك', 'ک') LIKE :q$i";
}

$order = 'activity_date DESC, id DESC';

if (($_GET['export'] ?? '') === 'xlsx') {
    $ex = db()->prepare("SELECT * FROM work_reports WHERE $where ORDER BY $order LIMIT 50000");
    $ex->execute($par);
    $xrows = [];
    foreach ($ex->fetchAll() as $r) {
        $xrows[] = [
            $r['title'],
            to_jalali($r['activity_date']),
            $locs[$r['location_type']] ?? $r['location_type'],
            $times[$r['work_time']] ?? $r['work_time'],
            (string)($r['result'] ?? ''),
            (string)($r['description'] ?? ''),
            to_jalali(substr((string)$r['created_at'], 0, 10)),
        ];
    }
    log_action('خروجی اکسل', 'گزارش‌های من - ' . count($xrows) . ' ردیف');
    xlsx_send(dl_name(['گزارش‌های من', dl_today()]), 'گزارش‌های فعالیت', ['عنوان', 'تاریخ فعالیت', 'محل انجام', 'تایم کاری', 'نتیجه', 'توضیحات', 'تاریخ ثبت'], $xrows);
}

$cn = db()->prepare("SELECT COUNT(*) FROM work_reports WHERE $where");
$cn->execute($par);
$total = (int)$cn->fetchColumn();
$per   = per_page();
$pages = max(1, (int)ceil($total / $per));
$page  = min($pages, max(1, (int)($_GET['page'] ?? 1)));

$st = db()->prepare("SELECT * FROM work_reports WHERE $where ORDER BY $order LIMIT $per OFFSET " . (($page - 1) * $per));
$st->execute($par);
$rows = $st->fetchAll();

// آمار اختصاصی کاربر
$pdo = db();
$kpi_stmt = $pdo->prepare("SELECT
    COUNT(*) AS all_c,
    SUM(activity_date >= :d30) AS m30_c,
    SUM(location_type = 'outside') AS out_c,
    SUM(work_time = 'out_hours') AS oth_c
    FROM work_reports WHERE user_id = :uid");
$kpi_stmt->execute(['uid' => $uid, 'd30' => date('Y-m-d', strtotime('-30 days'))]);
$kpi = $kpi_stmt->fetch() ?: ['all_c' => 0, 'm30_c' => 0, 'out_c' => 0, 'oth_c' => 0];

$url = function ($over = []) use ($base, $q_eff, $loc_f, $wt_f, $from_fa, $to_fa) {
    $a = array_merge([
        'q'    => $q_eff,
        'loc'  => $loc_f,
        'wt'   => $wt_f,
        'from' => $from_fa,
        'to'   => $to_fa,
        'page' => 1,
    ], $over);
    $a = array_filter($a, function ($v, $k) {
        if ($k === 'loc' || $k === 'wt') return $v !== 'all';
        return $v !== '' && $v !== 1;
    }, ARRAY_FILTER_USE_BOTH);
    return $base . ($a ? '&' . http_build_query($a) : '');
};
$has_filter = ($q_eff !== '' || $loc_f !== 'all' || $wt_f !== 'all' || $from_fa !== '' || $to_fa !== '');
$cur_url = $url(['page' => $page]);
?>
<div class="head">
    <h2>لیست گزارش‌های من (<?= number_format($total) ?>)</h2>
    <span><?= list_tools(['export' => $url(['export' => 'xlsx']), 'add' => 'module_page.php?m=worklog&p=new_report']) ?></span>
</div>
<?php list_tools_panel('wl_reports'); ?>

<?php if (!empty($_GET['saved'])): ?><p class="ok">گزارش فعالیت جدید با موفقیت ثبت شد.</p><?php endif; ?>
<?php if (!empty($_GET['updated'])): ?><p class="ok">تغییرات گزارش ذخیره شد.</p><?php endif; ?>
<?php if (!empty($_GET['deleted'])): ?><p class="ok">گزارش انتخاب‌شده حذف شد.</p><?php endif; ?>
<?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>

<div class="tiles" style="margin-bottom:14px">
    <a class="tile" href="<?= e($base) ?>"><b><?= number_format((int)$kpi['all_c']) ?></b><span>کل گزارش‌های من</span></a>
    <a class="tile" href="<?= e($url(['from' => to_jalali(date('Y-m-d', strtotime('-30 days'))), 'to' => ''])) ?>"><b><?= number_format((int)$kpi['m30_c']) ?></b><span>گزارش ۳۰ روز اخیر</span></a>
    <a class="tile" href="<?= e($url(['loc' => 'outside'])) ?>"><b><?= number_format((int)$kpi['out_c']) ?></b><span>انجام‌شده در خارج دفتر</span></a>
    <a class="tile" href="<?= e($url(['wt' => 'out_hours'])) ?>"><b><?= number_format((int)$kpi['oth_c']) ?></b><span>خارج از تایم کاری</span></a>
</div>

<div class="card">
    <form method="get" action="module_page.php" id="wl_rf">
        <input type="hidden" name="m" value="worklog"><input type="hidden" name="p" value="reports">
        <div class="searchbar">
            <input type="text" name="q" autocomplete="chrome-off" value="<?= e($q) ?>" placeholder="جستجو (حداقل ۳ کاراکتر): عنوان، نتیجه یا توضیحات گزارش...">
            <button class="btn">جستجو</button>
            <?php if ($has_filter): ?><a class="light btn-clear" href="<?= e($base) ?>">پاک کردن همه</a><?php endif; ?>
        </div>
        <?php if ($q_err): ?><div class="search-err"><?= e($q_err) ?></div><?php endif; ?>

        <div class="filter-grid">
            <div class="fg-col">
                <label>محل انجام</label>
                <select name="loc" onchange="this.form.submit()">
                    <option value="all" <?= $loc_f === 'all' ? 'selected' : '' ?>>همه</option>
                    <?php foreach ($locs as $k => $v): ?>
                        <option value="<?= e($k) ?>" <?= $loc_f === $k ? 'selected' : '' ?>><?= e($v) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="fg-col">
                <label>تایم کاری</label>
                <select name="wt" onchange="this.form.submit()">
                    <option value="all" <?= $wt_f === 'all' ? 'selected' : '' ?>>همه</option>
                    <?php foreach ($times as $k => $v): ?>
                        <option value="<?= e($k) ?>" <?= $wt_f === $k ? 'selected' : '' ?>><?= e($v) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="fg-col">
                <label>از تاریخ فعالیت</label>
                <input type="text" name="from" inputmode="numeric" maxlength="10" value="<?= e($from_fa) ?>" placeholder="مثلا 1405/01/01">
            </div>
            <div class="fg-col">
                <label>تا تاریخ فعالیت</label>
                <input type="text" name="to" inputmode="numeric" maxlength="10" value="<?= e($to_fa) ?>" placeholder="مثلا 1405/12/29">
            </div>
            <div class="fg-act">
                <button type="submit" class="light" form="wl_rf">اعمال فیلتر</button>
            </div>
        </div>
    </form>
</div>

<div class="wrap">
    <table>
        <tr>
            <th>تاریخ فعالیت</th>
            <th>عنوان</th>
            <th>محل انجام</th>
            <th>تایم کاری</th>
            <th>نتیجه</th>
            <th>توضیحات</th>
            <th>عملیات</th>
        </tr>
        <?php foreach ($rows as $r):
            $loc_lbl = $locs[$r['location_type']] ?? $r['location_type'];
            $wt_lbl  = $times[$r['work_time']] ?? $r['work_time'];
            $detail_payload = json_encode([
                'id'      => (int)$r['id'],
                'title'   => (string)$r['title'],
                'date'    => to_jalali($r['activity_date']),
                'loc'     => $loc_lbl,
                'wt'      => $wt_lbl,
                'result'  => (string)($r['result'] ?? ''),
                'desc'    => (string)($r['description'] ?? ''),
                'created' => to_jalali(substr((string)$r['created_at'], 0, 10)) . ' ' . substr((string)$r['created_at'], 11, 5),
            ], JSON_UNESCAPED_UNICODE);
        ?>
        <tr>
            <td style="white-space:nowrap"><?= e(to_jalali($r['activity_date'])) ?></td>
            <td><b><?= e($r['title']) ?></b></td>
            <td><span class="wl-pill <?= $r['location_type'] === 'outside' ? 'wl-pill-amber' : 'wl-pill-blue' ?>"><?= e($loc_lbl) ?></span></td>
            <td><span class="wl-pill <?= $r['work_time'] === 'out_hours' ? 'wl-pill-purple' : 'wl-pill-green' ?>"><?= e($wt_lbl) ?></span></td>
            <td><?= e(mb_strimwidth((string)($r['result'] ?? ''), 0, 65, '…', 'UTF-8')) ?: '<span class="muted">—</span>' ?></td>
            <td><?= e(mb_strimwidth(preg_replace('/\s+/u', ' ', (string)($r['description'] ?? '')), 0, 75, '…', 'UTF-8')) ?: '<span class="muted">—</span>' ?></td>
            <td style="white-space:nowrap">
                <div class="wl-row-acts">
                    <button type="button" class="light wl-sm-btn wl-view-rep" data-rep="<?= e($detail_payload) ?>">مشاهده</button>
                    <a class="light wl-sm-btn" href="module_page.php?m=worklog&p=new_report&edit=<?= (int)$r['id'] ?>">ویرایش</a>
                    <form method="post" action="<?= e($cur_url) ?>" class="wl-del-form">
                        <input type="hidden" name="action" value="delete_report">
                        <input type="hidden" name="report_id" value="<?= (int)$r['id'] ?>">
                        <input type="hidden" name="back" value="<?= e($cur_url) ?>">
                        <button type="button" class="light wl-sm-btn wl-del-btn">حذف</button>
                    </form>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?>
            <tr><td colspan="7"><?= $has_filter ? 'گزارشی با این فیلترها پیدا نشد.' : 'هنوز گزارشی ثبت نکرده‌اید.' ?></td></tr>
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

<dialog id="wl_rep_dlg" class="dlg-scroll" style="width:min(620px,95vw);padding:0">
    <div class="dlg-head">
        <b id="wl_rd_title">جزئیات گزارش</b>
        <button type="button" class="dlg-x" id="wl_rd_x" aria-label="بستن">×</button>
    </div>
    <div style="padding:18px" class="stack">
        <div class="wl-det-meta">
            <span>تاریخ فعالیت: <b id="wl_rd_date"></b></span>
            <span>محل انجام: <b id="wl_rd_loc"></b></span>
            <span>تایم کاری: <b id="wl_rd_wt"></b></span>
            <span>ثبت‌شده در: <b id="wl_rd_created"></b></span>
        </div>
        <div class="wl-det-box">
            <div class="wl-det-lbl">نتیجه</div>
            <div id="wl_rd_result" class="wl-det-txt"></div>
        </div>
        <div class="wl-det-box">
            <div class="wl-det-lbl">توضیحات</div>
            <div id="wl_rd_desc" class="wl-det-txt"></div>
        </div>
        <div class="dlg-foot">
            <a class="btn" id="wl_rd_edit" href="#">ویرایش این گزارش</a>
            <button type="button" class="light" id="wl_rd_close">بستن</button>
        </div>
    </div>
</dialog>

<script>
(function () {
    var dlg = document.getElementById('wl_rep_dlg');
    function closeDlg() { if (dlg.close) dlg.close(); else dlg.removeAttribute('open'); }
    document.getElementById('wl_rd_x').addEventListener('click', closeDlg);
    document.getElementById('wl_rd_close').addEventListener('click', closeDlg);

    Array.prototype.forEach.call(document.querySelectorAll('.wl-view-rep'), function (btn) {
        btn.addEventListener('click', function () {
            var d = {};
            try { d = JSON.parse(btn.getAttribute('data-rep') || '{}'); } catch (e) {}
            document.getElementById('wl_rd_title').textContent = d.title || 'جزئیات گزارش';
            document.getElementById('wl_rd_date').textContent = d.date || '—';
            document.getElementById('wl_rd_loc').textContent = d.loc || '—';
            document.getElementById('wl_rd_wt').textContent = d.wt || '—';
            document.getElementById('wl_rd_created').textContent = d.created || '—';
            document.getElementById('wl_rd_result').textContent = d.result || 'ثبت نشده';
            document.getElementById('wl_rd_desc').textContent = d.desc || 'ثبت نشده';
            document.getElementById('wl_rd_edit').href = 'module_page.php?m=worklog&p=new_report&edit=' + encodeURIComponent(d.id || 0);
            if (dlg.showModal) dlg.showModal(); else dlg.setAttribute('open', '');
        });
    });

    Array.prototype.forEach.call(document.querySelectorAll('.wl-del-btn'), function (btn) {
        var timer = null;
        btn.addEventListener('click', function () {
            if (btn.dataset.armed === '1') {
                clearTimeout(timer);
                btn.form.submit();
                return;
            }
            btn.dataset.armed = '1';
            btn.textContent = 'تایید حذف؟';
            btn.classList.add('wl-danger-btn');
            timer = setTimeout(function () {
                btn.dataset.armed = '';
                btn.textContent = 'حذف';
                btn.classList.remove('wl-danger-btn');
            }, 3500);
        });
    });
})();
</script>
