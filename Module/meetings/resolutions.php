<?php
/**
 * لیست جامع مصوبات — module_page.php?m=meetings&p=resolutions
 * قابل جستجو (حداقل ۳ کاراکتر)، فیلتر وضعیت، فیلتر مهلت (گذشته/امروز/نزدیک/بدون مهلت)، فیلتر مسئول پیگیری و فیلتر صورتجلسه،
 * تغییر سریع وضعیت، خروجی اکسل، و دکمه‌های عملیات.
 */
list_tools_handle();
$base = 'module_page.php?m=meetings&p=resolutions';
$err = mtg_handle_post($base);
$statuses = mtg_statuses();
$today = date('Y-m-d');

$q          = trim((string)($_GET['q'] ?? ''));
$q_err      = ($q !== '' && mb_strlen(normalize_fa($q), 'UTF-8') < 3) ? 'برای جستجو حداقل ۳ کاراکتر وارد کنید.' : '';
$q_eff      = $q_err === '' ? $q : '';
$st_f       = (string)($_GET['st'] ?? 'all');
if (!in_array($st_f, ['all', 'pending', 'done', 'cancelled'], true)) $st_f = 'all';
$due_f      = (string)($_GET['due'] ?? 'all');
if (!in_array($due_f, ['all', 'overdue', 'today', 'soon', 'has_due', 'no_due'], true)) $due_f = 'all';
$assignee_f = (int)($_GET['assignee'] ?? 0);
$meeting_f  = (int)($_GET['meeting_id'] ?? 0);

$where = '1';
$par   = [];

if ($st_f !== 'all') {
    $where .= ' AND r.status = :st';
    $par['st'] = $st_f;
}
if ($meeting_f > 0) {
    $where .= ' AND r.meeting_id = :mid';
    $par['mid'] = $meeting_f;
}
if ($assignee_f > 0) {
    $where .= ' AND EXISTS (SELECT 1 FROM meeting_resolution_assignees ra WHERE ra.resolution_id = r.id AND ra.person_id = :aid)';
    $par['aid'] = $assignee_f;
}
if ($due_f === 'overdue') {
    $where .= " AND r.status = 'pending' AND r.due_date IS NOT NULL AND r.due_date < :td1";
    $par['td1'] = $today;
} elseif ($due_f === 'today') {
    $where .= " AND r.status = 'pending' AND r.due_date = :td2";
    $par['td2'] = $today;
} elseif ($due_f === 'soon') {
    $where .= " AND r.status = 'pending' AND r.due_date BETWEEN :td3 AND :td3b";
    $par['td3']  = $today;
    $par['td3b'] = date('Y-m-d', strtotime('+3 days'));
} elseif ($due_f === 'has_due') {
    $where .= ' AND r.due_date IS NOT NULL';
} elseif ($due_f === 'no_due') {
    $where .= ' AND r.due_date IS NULL';
}

foreach (array_slice(preg_split('/\s+/u', fa_to_en($q_eff), -1, PREG_SPLIT_NO_EMPTY), 0, 6) as $i => $t) {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $t) . '%';
    $par["q$i"] = $like;
    $where .= " AND (
        r.content LIKE :q$i
        OR COALESCE(r.notes,'') LIKE :q$i
        OR m.title LIKE :q$i
        OR COALESCE(m.meeting_no,'') LIKE :q$i
        OR EXISTS (
            SELECT 1 FROM meeting_resolution_assignees ra2
            JOIN persons p2 ON p2.id = ra2.person_id
            WHERE ra2.resolution_id = r.id
              AND CONCAT_WS(' ', p2.first_name, p2.last_name, p2.company_name) LIKE :q$i
        )
    )";
}

$sql_base = "FROM meeting_resolutions r JOIN meetings m ON m.id = r.meeting_id WHERE $where";
$cols     = "r.*, m.title AS meeting_title, m.meeting_no, m.meeting_date";
$order    = "FIELD(r.status, 'pending', 'done', 'cancelled'), (r.due_date IS NULL), r.due_date ASC, m.meeting_date DESC, r.sort_order ASC, r.id DESC";

// خروجی اکسل
if (($_GET['export'] ?? '') === 'xlsx') {
    $ex = db()->prepare("SELECT $cols $sql_base ORDER BY $order LIMIT 50000");
    $ex->execute($par);
    $xrows = [];
    foreach (mtg_resolutions_attach($ex->fetchAll()) as $r) {
        $due = mtg_due_meta($r['due_date'], $r['status']);
        $xrows[] = [
            $r['content'],
            $r['meeting_title'] . ($r['meeting_no'] ? ' (' . $r['meeting_no'] . ')' : ''),
            to_jalali($r['meeting_date']),
            implode('، ', array_column($r['assignees'], 'name')),
            $r['due_date'] ? to_jalali($r['due_date']) : '',
            $r['status'] === 'pending' && $r['due_date'] ? $due['text'] : '',
            $statuses[$r['status']] ?? $r['status'],
            (int)$r['notify_sms'] === 1 ? 'فعال' : 'غیرفعال',
            (string)($r['notes'] ?? ''),
        ];
    }
    log_action('خروجی اکسل', 'لیست مصوبات - ' . count($xrows) . ' ردیف');
    xlsx_send(dl_name(['مصوبات', dl_today()]), 'مصوبات', ['شرح مصوبه', 'صورتجلسه', 'تاریخ جلسه', 'مسئولان پیگیری', 'مهلت', 'وضعیت مهلت', 'وضعیت', 'پیامک', 'توضیحات'], $xrows);
}

$cn = db()->prepare("SELECT COUNT(*) $sql_base");
$cn->execute($par);
$total = (int)$cn->fetchColumn();
$per   = per_page();
$pages = max(1, (int)ceil($total / $per));
$page  = min($pages, max(1, (int)($_GET['page'] ?? 1)));

$st = db()->prepare("SELECT $cols $sql_base ORDER BY $order LIMIT $per OFFSET " . (($page - 1) * $per));
$st->execute($par);
$rows = mtg_resolutions_attach($st->fetchAll());

// آمار کلی مصوبات + لیست فیلترهای مسئولان و جلسات
$pdo = db();
$kpi_all  = (int)$pdo->query("SELECT COUNT(*) FROM meeting_resolutions")->fetchColumn();
$kpi_pend = (int)$pdo->query("SELECT COUNT(*) FROM meeting_resolutions WHERE status = 'pending'")->fetchColumn();
$kpi_late = (int)$pdo->query("SELECT COUNT(*) FROM meeting_resolutions WHERE status = 'pending' AND due_date IS NOT NULL AND due_date < CURDATE()")->fetchColumn();
$kpi_done = (int)$pdo->query("SELECT COUNT(*) FROM meeting_resolutions WHERE status = 'done'")->fetchColumn();

$assignees_opt = $pdo->query("SELECT DISTINCT p.id, p.type, p.first_name, p.last_name, p.company_name
    FROM meeting_resolution_assignees ra JOIN persons p ON p.id = ra.person_id
    ORDER BY p.last_name, p.first_name, p.company_name")->fetchAll();

$meetings_opt = $pdo->query("SELECT id, title, meeting_no, meeting_date FROM meetings ORDER BY meeting_date DESC, id DESC LIMIT 100")->fetchAll();

$url = function ($over = []) use ($base, $q_eff, $st_f, $due_f, $assignee_f, $meeting_f) {
    $a = array_merge([
        'q'          => $q_eff,
        'st'         => $st_f,
        'due'        => $due_f,
        'assignee'   => $assignee_f,
        'meeting_id' => $meeting_f,
        'page'       => 1,
    ], $over);
    $a = array_filter($a, function ($v, $k) {
        if ($k === 'st' || $k === 'due') return $v !== 'all';
        if ($k === 'assignee' || $k === 'meeting_id') return (int)$v > 0;
        return $v !== '' && $v !== 1;
    }, ARRAY_FILTER_USE_BOTH);
    return $base . ($a ? '&' . http_build_query($a) : '');
};
$has_filter = ($q_eff !== '' || $st_f !== 'all' || $due_f !== 'all' || $assignee_f > 0 || $meeting_f > 0);
$cur_url = $url(['page' => $page]);
?>
<div class="head">
    <h2>لیست مصوبات (<?= $total ?>)</h2>
    <span><?= list_tools(['export' => $url(['export' => 'xlsx']), 'add' => 'module_page.php?m=meetings&p=new']) ?></span>
</div>
<?php list_tools_panel('mtg_resolutions'); ?>
<?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>

<div class="tiles" style="margin-bottom:14px">
    <a class="tile" href="<?= e($base) ?>"><b><?= number_format($kpi_all) ?></b><span>کل مصوبات</span></a>
    <a class="tile" href="<?= e($url(['st' => 'pending', 'due' => 'all'])) ?>"><b><?= number_format($kpi_pend) ?></b><span>در حال پیگیری</span></a>
    <a class="tile" href="<?= e($url(['st' => 'pending', 'due' => 'overdue'])) ?>"><b style="color:var(--c-err, #b91c1c)"><?= number_format($kpi_late) ?></b><span>مهلت گذشته</span></a>
    <a class="tile" href="<?= e($url(['st' => 'done', 'due' => 'all'])) ?>"><b style="color:var(--c-ok, #15803d)"><?= number_format($kpi_done) ?></b><span>انجام شده</span></a>
</div>

<div class="card">
    <form method="get" action="module_page.php">
        <input type="hidden" name="m" value="meetings"><input type="hidden" name="p" value="resolutions">
        <div class="searchbar" style="margin-top:0">
            <input type="text" name="q" autocomplete="chrome-off" value="<?= e($q) ?>" placeholder="جستجو (حداقل ۳ کاراکتر): متن مصوبه، صورتجلسه، مسئول پیگیری یا توضیحات...">
            <button class="btn">جستجو</button>
            <?php if ($has_filter || $q !== ''): ?><a class="light btn-clear" href="<?= e($base) ?>">پاک کردن</a><?php endif; ?>
        </div>
        <?php if ($q_err): ?><div class="search-err"><?= e($q_err) ?></div><?php endif; ?>

        <div class="filter-grid">
            <div class="fg-col">
                <label>وضعیت</label>
                <select name="st" onchange="this.form.submit()">
                    <option value="all" <?= $st_f === 'all' ? 'selected' : '' ?>>همه وضعیت‌ها</option>
                    <?php foreach ($statuses as $sk => $sl): ?>
                        <option value="<?= e($sk) ?>" <?= $st_f === $sk ? 'selected' : '' ?>><?= e($sl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="fg-col">
                <label>مهلت</label>
                <select name="due" onchange="this.form.submit()">
                    <option value="all"     <?= $due_f === 'all' ? 'selected' : '' ?>>همه مهلت‌ها</option>
                    <option value="overdue" <?= $due_f === 'overdue' ? 'selected' : '' ?>>مهلت گذشته</option>
                    <option value="today"   <?= $due_f === 'today' ? 'selected' : '' ?>>امروز موعد است</option>
                    <option value="soon"    <?= $due_f === 'soon' ? 'selected' : '' ?>>نزدیک به موعد (تا ۳ روز)</option>
                    <option value="has_due" <?= $due_f === 'has_due' ? 'selected' : '' ?>>دارای مهلت</option>
                    <option value="no_due"  <?= $due_f === 'no_due' ? 'selected' : '' ?>>بدون مهلت</option>
                </select>
            </div>
            <div class="fg-col">
                <label>مسئول پیگیری</label>
                <select name="assignee" onchange="this.form.submit()">
                    <option value="0">همه مسئولان پیگیری</option>
                    <?php foreach ($assignees_opt as $ao): ?>
                        <option value="<?= (int)$ao['id'] ?>" <?= $assignee_f === (int)$ao['id'] ? 'selected' : '' ?>><?= e(person_name($ao)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="fg-col">
                <label>صورتجلسه</label>
                <select name="meeting_id" onchange="this.form.submit()">
                    <option value="0">همه صورتجلسات</option>
                    <?php foreach ($meetings_opt as $mo): ?>
                        <option value="<?= (int)$mo['id'] ?>" <?= $meeting_f === (int)$mo['id'] ? 'selected' : '' ?>><?= e(to_jalali($mo['meeting_date']) . ' — ' . $mo['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    </form>
</div>

<div class="wrap">
    <table>
        <tr><th>#</th><th>شرح مصوبه و صورتجلسه</th><th>مسئولان پیگیری</th><th>مهلت</th><th>وضعیت</th><th>پیامک</th><th>عملیات</th></tr>
        <?php foreach ($rows as $idx => $r):
            $due = mtg_due_meta($r['due_date'], $r['status']);
        ?>
        <tr>
            <td><?= (($page - 1) * $per) + $idx + 1 ?></td>
            <td style="text-align:right;min-width:250px">
                <div><?= nl2br(e($r['content'])) ?></div>
                <?php if (!empty($r['notes'])): ?><div class="muted" style="font-size:12px;margin-top:3px">پیگیری: <?= e($r['notes']) ?></div><?php endif; ?>
                <div class="muted" style="font-size:12px;margin-top:4px">
                    از جلسه: <a href="module_page.php?m=meetings&p=list&id=<?= (int)$r['meeting_id'] ?>"><?= e($r['meeting_title']) ?></a>
                    (<?= e(to_jalali($r['meeting_date'])) ?>)
                </div>
            </td>
            <td>
                <?php if ($r['assignees']): ?>
                    <div class="mtg-chip-list" style="justify-content:center">
                        <?php foreach ($r['assignees'] as $as): ?>
                            <a class="mtg-chip mtg-chip-link" href="person.php?id=<?= (int)$as['person_id'] ?>#mod-meetings"><?= e($as['name']) ?></a>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?><span class="muted">—</span><?php endif; ?>
            </td>
            <td style="white-space:nowrap">
                <?php if ($r['due_date']): ?>
                    <div><?= e(to_jalali($r['due_date'])) ?></div>
                    <?php if ($r['status'] === 'pending'): ?>
                        <span class="mtg-badge mtg-due-<?= e($due['state']) ?>"><?= e($due['text']) ?></span>
                    <?php endif; ?>
                <?php else: ?><span class="muted">—</span><?php endif; ?>
            </td>
            <td>
                <span class="mtg-badge mtg-st-<?= e($r['status']) ?>"><?= e($statuses[$r['status']] ?? $r['status']) ?></span>
            </td>
            <td>
                <span class="badge <?= (int)$r['notify_sms'] === 1 ? 'on' : '' ?>"><?= (int)$r['notify_sms'] === 1 ? 'فعال' : 'خاموش' ?></span>
            </td>
            <td>
                <div class="act-btns">
                    <?php if ($r['status'] === 'pending'): ?>
                        <form method="post">
                            <input type="hidden" name="action" value="mtg_res_status">
                            <input type="hidden" name="resolution_id" value="<?= (int)$r['id'] ?>">
                            <input type="hidden" name="status" value="done">
                            <input type="hidden" name="back" value="<?= e($cur_url) ?>">
                            <button class="act-btn act-ok">✓ انجام شد</button>
                        </form>
                    <?php else: ?>
                        <form method="post">
                            <input type="hidden" name="action" value="mtg_res_status">
                            <input type="hidden" name="resolution_id" value="<?= (int)$r['id'] ?>">
                            <input type="hidden" name="status" value="pending">
                            <input type="hidden" name="back" value="<?= e($cur_url) ?>">
                            <button class="act-btn act-warn">بازگشایی</button>
                        </form>
                    <?php endif; ?>
                    <a class="act-btn act-view" href="module_page.php?m=meetings&p=list&id=<?= (int)$r['meeting_id'] ?>">صورتجلسه</a>
                    <a class="act-btn act-edit" href="module_page.php?m=meetings&p=new&edit=<?= (int)$r['meeting_id'] ?>">ویرایش</a>
                    <form method="post" onsubmit="return confirm('این مصوبه حذف شود؟')">
                        <input type="hidden" name="action" value="mtg_res_delete">
                        <input type="hidden" name="resolution_id" value="<?= (int)$r['id'] ?>">
                        <input type="hidden" name="back" value="<?= e($cur_url) ?>">
                        <button class="act-btn act-del del">حذف</button>
                    </form>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="7"><?= $has_filter ? 'مصوبه‌ای با این فیلتر پیدا نشد.' : 'هنوز مصوبه‌ای ثبت نشده است.' ?></td></tr><?php endif; ?>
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
