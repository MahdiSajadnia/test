<?php
/**
 * لیست وظایف من (هر کاربر فقط وظایف خودش را می‌بیند) — module_page.php?m=worklog&p=tasks
 */
list_tools_handle();
$uid      = me_id();
$base     = 'module_page.php?m=worklog&p=tasks';
$statuses = wl_task_statuses();
$today    = date('Y-m-d');

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = (string)($_POST['action'] ?? '');
    $tid = (int)($_POST['task_id'] ?? 0);
    if ($act === 'set_status') {
        $nst = (string)($_POST['status'] ?? '');
        if (!isset($statuses[$nst])) {
            $err = 'وضعیت انتخاب‌شده معتبر نیست.';
        } else {
            $st = db()->prepare("SELECT id, title FROM work_tasks WHERE id = ? AND user_id = ?");
            $st->execute([$tid, $uid]);
            if ($r = $st->fetch()) {
                $comp = $nst === 'done' ? $today : null;
                db()->prepare("UPDATE work_tasks SET status = ?, completed_at = ?, updated_at = NOW() WHERE id = ? AND user_id = ?")
                    ->execute([$nst, $comp, $tid, $uid]);
                log_action('تغییر وضعیت وظیفه', $r['title'] . ' ← ' . $statuses[$nst]);
                header('Location: ' . wl_safe_back($_POST['back'] ?? '', $base));
                exit;
            } else {
                $err = 'وظیفه پیدا نشد.';
            }
        }
    } elseif ($act === 'delete_task') {
        $st = db()->prepare("SELECT id, title FROM work_tasks WHERE id = ? AND user_id = ?");
        $st->execute([$tid, $uid]);
        if ($r = $st->fetch()) {
            db()->prepare("DELETE FROM work_tasks WHERE id = ? AND user_id = ?")->execute([$tid, $uid]);
            log_action('حذف وظیفه', $r['title']);
            $bk = wl_safe_back($_POST['back'] ?? '', $base);
            header('Location: ' . $bk . (strpos($bk, '?') !== false ? '&' : '?') . 'deleted=1');
            exit;
        } else {
            $err = 'وظیفه پیدا نشد یا مجوز حذف آن را ندارید.';
        }
    }
}

$q      = trim((string)($_GET['q'] ?? ''));
$q_err  = ($q !== '' && mb_strlen(normalize_fa($q), 'UTF-8') < 3) ? 'برای جستجو حداقل ۳ کاراکتر وارد کنید.' : '';
$q_eff  = $q_err === '' ? $q : '';
$st_f   = (string)($_GET['st'] ?? 'all');
if (!in_array($st_f, ['all', 'open', 'pending', 'doing', 'done', 'cancelled'], true)) $st_f = 'all';
$due_f  = (string)($_GET['due'] ?? 'all');
if (!in_array($due_f, ['all', 'overdue', 'today', 'soon', 'has_due', 'no_due'], true)) $due_f = 'all';

$where = 'user_id = :uid';
$par   = ['uid' => $uid];
if ($st_f === 'open') {
    $where .= " AND status IN ('pending', 'doing')";
} elseif ($st_f !== 'all') {
    $where .= ' AND status = :st';
    $par['st'] = $st_f;
}

if ($due_f === 'overdue') {
    $where .= " AND status IN ('pending','doing') AND due_date IS NOT NULL AND due_date < :td1";
    $par['td1'] = $today;
} elseif ($due_f === 'today') {
    $where .= " AND status IN ('pending','doing') AND due_date = :td2";
    $par['td2'] = $today;
} elseif ($due_f === 'soon') {
    $where .= " AND status IN ('pending','doing') AND due_date BETWEEN :td3 AND :td3b";
    $par['td3']  = $today;
    $par['td3b'] = date('Y-m-d', strtotime('+3 days'));
} elseif ($due_f === 'has_due') {
    $where .= ' AND due_date IS NOT NULL';
} elseif ($due_f === 'no_due') {
    $where .= ' AND due_date IS NULL';
}

foreach (array_slice(preg_split('/\s+/u', fa_to_en($q_eff), -1, PREG_SPLIT_NO_EMPTY), 0, 6) as $i => $t) {
    $par["q$i"] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], strtr($t, ['ي' => 'ی', 'ك' => 'ک'])) . '%';
    $where .= " AND REPLACE(REPLACE(title, 'ي', 'ی'), 'ك', 'ک') LIKE :q$i";
}

$order = "FIELD(status, 'doing', 'pending', 'done', 'cancelled'), (due_date IS NULL), due_date ASC, id DESC";

if (($_GET['export'] ?? '') === 'xlsx') {
    $ex = db()->prepare("SELECT * FROM work_tasks WHERE $where ORDER BY $order LIMIT 50000");
    $ex->execute($par);
    $xrows = [];
    foreach ($ex->fetchAll() as $r) {
        $due = wl_due_meta($r['due_date'], $r['status']);
        $xrows[] = [
            $r['title'],
            $r['due_date'] ? to_jalali($r['due_date']) : '',
            $due['text'],
            $statuses[$r['status']] ?? $r['status'],
            to_jalali(substr((string)$r['created_at'], 0, 10)),
        ];
    }
    log_action('خروجی اکسل', 'لیست وظایف من - ' . count($xrows) . ' ردیف');
    xlsx_send(dl_name(['وظایف من', dl_today()]), 'لیست وظایف', ['عنوان وظیفه', 'مهلت (حداکثر تاریخ انجام)', 'وضعیت مهلت', 'وضعیت', 'تاریخ ثبت'], $xrows);
}

$cn = db()->prepare("SELECT COUNT(*) FROM work_tasks WHERE $where");
$cn->execute($par);
$total = (int)$cn->fetchColumn();
$per   = per_page();
$pages = max(1, (int)ceil($total / $per));
$page  = min($pages, max(1, (int)($_GET['page'] ?? 1)));

$st = db()->prepare("SELECT * FROM work_tasks WHERE $where ORDER BY $order LIMIT $per OFFSET " . (($page - 1) * $per));
$st->execute($par);
$rows = $st->fetchAll();

$kpi_stmt = db()->prepare("SELECT
    COUNT(*) AS all_c,
    SUM(status IN ('pending','doing')) AS open_c,
    SUM(status IN ('pending','doing') AND due_date IS NOT NULL AND due_date < :td) AS late_c,
    SUM(status = 'done') AS done_c
    FROM work_tasks WHERE user_id = :uid");
$kpi_stmt->execute(['uid' => $uid, 'td' => $today]);
$kpi = $kpi_stmt->fetch() ?: ['all_c' => 0, 'open_c' => 0, 'late_c' => 0, 'done_c' => 0];

$url = function ($over = []) use ($base, $q_eff, $st_f, $due_f) {
    $a = array_merge([
        'q'    => $q_eff,
        'st'   => $st_f,
        'due'  => $due_f,
        'page' => 1,
    ], $over);
    $a = array_filter($a, function ($v, $k) {
        if ($k === 'st' || $k === 'due') return $v !== 'all';
        return $v !== '' && $v !== 1;
    }, ARRAY_FILTER_USE_BOTH);
    return $base . ($a ? '&' . http_build_query($a) : '');
};
$has_filter = ($q_eff !== '' || $st_f !== 'all' || $due_f !== 'all');
$cur_url = $url(['page' => $page]);
?>
<div class="head">
    <h2>لیست وظایف من (<?= number_format($total) ?>)</h2>
    <span><?= list_tools(['export' => $url(['export' => 'xlsx']), 'add' => 'module_page.php?m=worklog&p=new_task']) ?></span>
</div>
<?php list_tools_panel('wl_tasks'); ?>

<?php if (!empty($_GET['saved'])): ?><p class="ok">وظیفه جدید ثبت شد.</p><?php endif; ?>
<?php if (!empty($_GET['updated'])): ?><p class="ok">تغییرات وظیفه ذخیره شد.</p><?php endif; ?>
<?php if (!empty($_GET['deleted'])): ?><p class="ok">وظیفه حذف شد.</p><?php endif; ?>
<?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>

<div class="tiles" style="margin-bottom:14px">
    <a class="tile" href="<?= e($base) ?>"><b><?= number_format((int)$kpi['all_c']) ?></b><span>کل وظایف</span></a>
    <a class="tile" href="<?= e($url(['st' => 'open', 'due' => 'all'])) ?>"><b><?= number_format((int)$kpi['open_c']) ?></b><span>در دست انجام / انتظار</span></a>
    <a class="tile" href="<?= e($url(['st' => 'open', 'due' => 'overdue'])) ?>"><b style="color:var(--c-err, #b91c1c)"><?= number_format((int)$kpi['late_c']) ?></b><span>مهلت گذشته</span></a>
    <a class="tile" href="<?= e($url(['st' => 'done', 'due' => 'all'])) ?>"><b style="color:var(--c-ok, #15803d)"><?= number_format((int)$kpi['done_c']) ?></b><span>انجام شده</span></a>
</div>

<div class="card">
    <form method="get" action="module_page.php">
        <input type="hidden" name="m" value="worklog"><input type="hidden" name="p" value="tasks">
        <?php if ($st_f !== 'all'): ?><input type="hidden" name="st" value="<?= e($st_f) ?>"><?php endif; ?>
        <?php if ($due_f !== 'all'): ?><input type="hidden" name="due" value="<?= e($due_f) ?>"><?php endif; ?>
        <div class="searchbar">
            <input type="text" name="q" autocomplete="chrome-off" value="<?= e($q) ?>" placeholder="جستجو (حداقل ۳ کاراکتر): عنوان وظیفه...">
            <button class="btn">جستجو</button>
            <?php if ($has_filter): ?><a class="light btn-clear" href="<?= e($base) ?>">پاک کردن همه</a><?php endif; ?>
        </div>
    </form>
    <?php if ($q_err): ?><div class="search-err"><?= e($q_err) ?></div><?php endif; ?>

    <div class="filters" style="margin-top:10px;margin-bottom:6px">
        <span class="muted">وضعیت:</span>
        <?php foreach (['all' => 'همه', 'open' => 'وظایف باز'] + $statuses as $k => $lbl): ?>
            <a class="chip <?= $st_f === $k ? 'on' : '' ?>" href="<?= e($url(['st' => $k])) ?>"><?= e($lbl) ?></a>
        <?php endforeach; ?>
    </div>
    <div class="filters" style="margin-bottom:0">
        <span class="muted">مهلت:</span>
        <?php foreach (['all' => 'همه مهلت‌ها', 'overdue' => 'مهلت گذشته', 'today' => 'موعد امروز', 'soon' => 'تا ۳ روز آینده', 'has_due' => 'دارای مهلت', 'no_due' => 'بدون مهلت'] as $dk => $dl): ?>
            <a class="chip <?= $due_f === $dk ? 'on' : '' ?>" href="<?= e($url(['due' => $dk])) ?>"><?= e($dl) ?></a>
        <?php endforeach; ?>
    </div>
</div>

<div class="wrap">
    <table>
        <tr>
            <th>#</th>
            <th>عنوان وظیفه</th>
            <th>مهلت (حداکثر تاریخ انجام)</th>
            <th>وضعیت مهلت</th>
            <th>وضعیت</th>
            <th>تاریخ ثبت</th>
            <th>عملیات</th>
        </tr>
        <?php foreach ($rows as $r):
            $due = wl_due_meta($r['due_date'], $r['status']);
            $is_open = in_array($r['status'], ['pending', 'doing'], true);
        ?>
        <tr class="<?= $r['status'] === 'done' ? 'wl-row-done' : '' ?>">
            <td><?= (int)$r['id'] ?></td>
            <td><b class="wl-task-title"><?= e($r['title']) ?></b></td>
            <td style="white-space:nowrap"><?= $r['due_date'] ? e(to_jalali($r['due_date'])) : '<span class="muted">—</span>' ?></td>
            <td style="white-space:nowrap">
                <span class="mtg-badge mtg-due-<?= e($due['state']) ?>"><?= e($due['text']) ?></span>
            </td>
            <td style="white-space:nowrap">
                <form method="post" action="<?= e($cur_url) ?>" style="display:inline-flex;align-items:center;gap:6px">
                    <input type="hidden" name="action" value="set_status">
                    <input type="hidden" name="task_id" value="<?= (int)$r['id'] ?>">
                    <input type="hidden" name="back" value="<?= e($cur_url) ?>">
                    <select name="status" onchange="this.form.submit()" class="wl-st-sel">
                        <?php foreach ($statuses as $sk => $sv): ?>
                            <option value="<?= e($sk) ?>" <?= $r['status'] === $sk ? 'selected' : '' ?>><?= e($sv) ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </td>
            <td style="white-space:nowrap"><?= e(to_jalali(substr((string)$r['created_at'], 0, 10))) ?></td>
            <td style="white-space:nowrap">
                <div class="wl-row-acts">
                    <?php if ($is_open): ?>
                    <form method="post" action="<?= e($cur_url) ?>" style="display:inline">
                        <input type="hidden" name="action" value="set_status">
                        <input type="hidden" name="task_id" value="<?= (int)$r['id'] ?>">
                        <input type="hidden" name="status" value="done">
                        <input type="hidden" name="back" value="<?= e($cur_url) ?>">
                        <button type="submit" class="btn wl-sm-btn" title="تغییر به انجام شده">✓ انجام شد</button>
                    </form>
                    <?php endif; ?>
                    <a class="light wl-sm-btn" href="module_page.php?m=worklog&p=new_task&edit=<?= (int)$r['id'] ?>">ویرایش</a>
                    <form method="post" action="<?= e($cur_url) ?>" class="wl-del-form">
                        <input type="hidden" name="action" value="delete_task">
                        <input type="hidden" name="task_id" value="<?= (int)$r['id'] ?>">
                        <input type="hidden" name="back" value="<?= e($cur_url) ?>">
                        <button type="button" class="light wl-sm-btn wl-del-btn">حذف</button>
                    </form>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?>
            <tr><td colspan="7"><?= $has_filter ? 'وظیفه‌ای با این فیلترها پیدا نشد.' : 'هنوز وظیفه‌ای ثبت نکرده‌اید.' ?></td></tr>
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

<script>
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
</script>
