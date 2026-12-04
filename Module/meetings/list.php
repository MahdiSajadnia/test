<?php
/**
 * لیست صورتجلسات و نمایش جزئیات یک صورتجلسه — module_page.php?m=meetings&p=list (&id=ID)
 *  - در حالت &id=ID: نمایش کامل صورتجلسه (اعضا، دستور کار، شرح جلسه، مصوبات + تغییر سریع وضعیت و چاپ)
 *  - در حالت لیست: جستجو (حداقل ۳ کاراکتر)، فیلتر بازه تاریخ شمسی، مرتب‌سازی، خروجی اکسل، دکمه‌های عملیات
 */
list_tools_handle();
$base = 'module_page.php?m=meetings&p=list';
$view_id = (int)($_GET['id'] ?? 0);
$err = mtg_handle_post($view_id ? ($base . '&id=' . $view_id) : $base);

$flash = $_SESSION['mtg_flash'] ?? null;
unset($_SESSION['mtg_flash']);

// ======================================================================
//  حالت ۱: نمایش کامل یک صورتجلسه (&id=ID)
// ======================================================================
if ($view_id > 0) {
    $m = mtg_load($view_id);
    if (!$m) {
        echo '<p class="error">صورتجلسه مورد نظر پیدا نشد.</p><p><a class="light" href="' . e($base) . '">بازگشت به لیست صورتجلسات</a></p>';
        return;
    }
    $statuses = mtg_statuses();
    $res_ids = array_column($m['resolutions'], 'id');
    $sms_cnt = [];
    if ($res_ids) {
        $in = implode(',', array_map('intval', $res_ids));
        foreach (db()->query("SELECT resolution_id, SUM(ok) AS ok_cnt, COUNT(*) AS tot FROM meeting_sms_logs WHERE resolution_id IN ($in) GROUP BY resolution_id")->fetchAll() as $sl) {
            $sms_cnt[(int)$sl['resolution_id']] = ['ok' => (int)$sl['ok_cnt'], 'tot' => (int)$sl['tot']];
        }
    }
    ?>
    <div class="p-topbar">
        <a class="p-back" href="<?= e($base) ?>">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="M13 6l6 6-6 6"/></svg>
            بازگشت به لیست صورتجلسات
        </a>
        <div class="p-topbar-actions">
            <button type="button" class="light" onclick="window.print()">چاپ صورتجلسه</button>
            <a class="btn" href="module_page.php?m=meetings&p=new&edit=<?= (int)$m['id'] ?>">ویرایش صورتجلسه</a>
            <form method="post" style="margin:0" onsubmit="return confirm('این صورتجلسه و همه مصوباتش حذف شود؟')">
                <input type="hidden" name="action" value="mtg_delete">
                <input type="hidden" name="meeting_id" value="<?= (int)$m['id'] ?>">
                <button class="act-btn act-del del" style="min-height:38px;padding:7px 14px">حذف</button>
            </form>
        </div>
    </div>

    <?php if ($flash): ?><p class="<?= $flash[0] === 'ok' ? 'ok' : 'error' ?>"><?= e($flash[1]) ?></p><?php endif; ?>
    <?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>

    <!-- کارت اطلاعات کلی و اعضا -->
    <div class="card">
        <div class="mtg-view-head">
            <div>
                <h2 style="margin:0 0 6px"><?= e($m['title']) ?></h2>
                <div class="mtg-view-meta muted">
                    <span>تاریخ: <b><?= e(to_jalali($m['meeting_date'])) ?></b></span>
                    <?php if (!empty($m['meeting_no'])): ?><span>شماره جلسه: <b><?= e($m['meeting_no']) ?></b></span><?php endif; ?>
                    <?php if (!empty($m['start_time'])): ?><span>ساعت: <b><?= e($m['start_time']) ?></b></span><?php endif; ?>
                    <?php if (!empty($m['location'])): ?><span>مکان: <b><?= e($m['location']) ?></b></span><?php endif; ?>
                    <span>ثبت‌کننده: <b><?= e(who($m['created_by'])) ?></b></span>
                </div>
            </div>
        </div>

        <div style="margin-top:14px;padding-top:12px;border-top:1px solid var(--c-line-soft)">
            <b style="font-size:13.5px;display:block;margin-bottom:8px">اعضای حاضر در جلسه (<?= count($m['members']) ?> نفر):</b>
            <?php if ($m['members']): ?>
                <div class="mtg-chip-list">
                    <?php foreach ($m['members'] as $mb): ?>
                        <a class="mtg-chip mtg-chip-link" href="person.php?id=<?= (int)$mb['person_id'] ?>#mod-meetings">
                            <b><?= e($mb['name']) ?></b>
                            <?php if (!empty($mb['role_title'])): ?><small>(<?= e($mb['role_title']) ?>)</small><?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <span class="muted">عضوی ثبت نشده است.</span>
            <?php endif; ?>
        </div>
    </div>

    <!-- بخش ۱: دستور کار -->
    <div class="card">
        <h3>۱) دستور کار جلسه (<?= count($m['agendas']) ?> مورد)</h3>
        <?php if ($m['agendas']): ?>
            <ol class="mtg-ol">
                <?php foreach ($m['agendas'] as $ag): ?>
                    <li><?= nl2br(e($ag['content'])) ?></li>
                <?php endforeach; ?>
            </ol>
        <?php else: ?>
            <p class="muted">موردی برای دستور کار ثبت نشده است.</p>
        <?php endif; ?>
    </div>

    <!-- بخش ۲: شرح جلسه -->
    <div class="card">
        <h3>۲) شرح جلسه</h3>
        <?php if (trim((string)$m['summary']) !== ''): ?>
            <div class="mtg-summary-view"><?= nl2br(e($m['summary'])) ?></div>
        <?php else: ?>
            <p class="muted">شرحی برای این جلسه ثبت نشده است.</p>
        <?php endif; ?>
    </div>

    <!-- بخش ۳: مصوبات -->
    <div class="card">
        <div class="mtg-sec-head">
            <h3>۳) مصوبات جلسه (<?= count($m['resolutions']) ?> مورد)</h3>
            <a class="light" href="module_page.php?m=meetings&p=resolutions&meeting_id=<?= (int)$m['id'] ?>" style="width:auto;margin:0">نمایش در لیست مصوبات ←</a>
        </div>
        <?php if ($m['resolutions']): ?>
            <div class="wrap">
                <table>
                    <tr><th>#</th><th>شرح مصوبه</th><th>مسئول / مسئولان پیگیری</th><th>مهلت</th><th>وضعیت</th><th>پیامک</th><th>عملیات</th></tr>
                    <?php foreach ($m['resolutions'] as $idx => $r):
                        $due = mtg_due_meta($r['due_date'], $r['status']);
                        $sc  = $sms_cnt[(int)$r['id']] ?? ['ok' => 0, 'tot' => 0];
                    ?>
                    <tr>
                        <td><?= $idx + 1 ?></td>
                        <td style="text-align:right;min-width:220px">
                            <div><?= nl2br(e($r['content'])) ?></div>
                            <?php if (!empty($r['notes'])): ?><div class="muted" style="margin-top:4px;font-size:12px">توضیح: <?= e($r['notes']) ?></div><?php endif; ?>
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
                            <?php if ($r['status'] === 'done' && !empty($r['completed_at'])): ?>
                                <div class="muted" style="font-size:11px;margin-top:2px"><?= e(to_jalali($r['completed_at'])) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ((int)$r['notify_sms'] === 1): ?>
                                <span class="badge on">فعال<?= $sc['ok'] ? ' (' . $sc['ok'] . ' ارسال)' : '' ?></span>
                            <?php else: ?>
                                <span class="badge">غیرفعال</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="act-btns">
                                <?php if ($r['status'] === 'pending'): ?>
                                    <form method="post">
                                        <input type="hidden" name="action" value="mtg_res_status">
                                        <input type="hidden" name="resolution_id" value="<?= (int)$r['id'] ?>">
                                        <input type="hidden" name="status" value="done">
                                        <input type="hidden" name="back" value="<?= e($base . '&id=' . $m['id']) ?>">
                                        <button class="act-btn act-ok">✓ انجام شد</button>
                                    </form>
                                <?php else: ?>
                                    <form method="post">
                                        <input type="hidden" name="action" value="mtg_res_status">
                                        <input type="hidden" name="resolution_id" value="<?= (int)$r['id'] ?>">
                                        <input type="hidden" name="status" value="pending">
                                        <input type="hidden" name="back" value="<?= e($base . '&id=' . $m['id']) ?>">
                                        <button class="act-btn act-warn">بازگشایی</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        <?php else: ?>
            <p class="muted">مصوبه‌ای در این جلسه ثبت نشده است.</p>
        <?php endif; ?>
    </div>
    <?php
    return;
}

// ======================================================================
//  حالت ۲: لیست صورتجلسات
// ======================================================================
$q     = trim((string)($_GET['q'] ?? ''));
$q_err = ($q !== '' && mb_strlen(normalize_fa($q), 'UTF-8') < 3) ? 'برای جستجو حداقل ۳ کاراکتر وارد کنید.' : '';
$q_eff = $q_err === '' ? $q : '';

$from_fa = trim(fa_to_en((string)($_GET['from'] ?? '')));
$to_fa   = trim(fa_to_en((string)($_GET['to'] ?? '')));
$member_f = (int)($_GET['member'] ?? 0);
$from_g  = $from_fa !== '' ? parse_jalali($from_fa) : false;
$to_g    = $to_fa !== '' ? parse_jalali($to_fa) : false;

$where = '1';
$par   = [];
if ($from_g !== false) { $where .= ' AND m.meeting_date >= :d_from'; $par['d_from'] = $from_g; } else $from_fa = '';
if ($to_g !== false)   { $where .= ' AND m.meeting_date <= :d_to';   $par['d_to']   = $to_g; } else $to_fa = '';
if ($member_f > 0) {
    $where .= ' AND EXISTS (SELECT 1 FROM meeting_members mmf WHERE mmf.meeting_id = m.id AND mmf.person_id = :mf)';
    $par['mf'] = $member_f;
}

foreach (array_slice(preg_split('/\s+/u', fa_to_en($q_eff), -1, PREG_SPLIT_NO_EMPTY), 0, 6) as $i => $t) {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $t) . '%';
    $par["q$i"] = $like;
    $where .= " AND (
        m.title LIKE :q$i
        OR COALESCE(m.meeting_no,'') LIKE :q$i
        OR COALESCE(m.location,'') LIKE :q$i
        OR COALESCE(m.summary,'') LIKE :q$i
        OR EXISTS (SELECT 1 FROM meeting_agendas a WHERE a.meeting_id = m.id AND a.content LIKE :q$i)
        OR EXISTS (SELECT 1 FROM meeting_resolutions r WHERE r.meeting_id = m.id AND r.content LIKE :q$i)
        OR EXISTS (SELECT 1 FROM meeting_members mm JOIN persons p ON p.id = mm.person_id WHERE mm.meeting_id = m.id AND CONCAT_WS(' ', p.first_name, p.last_name, p.company_name) LIKE :q$i)
    )";
}

$sql_base = "FROM meetings m WHERE $where";
$order    = 'm.meeting_date DESC, m.id DESC';

// خروجی اکسل
if (($_GET['export'] ?? '') === 'xlsx') {
    $ex = db()->prepare("SELECT m.*,
        (SELECT COUNT(*) FROM meeting_members mm WHERE mm.meeting_id = m.id) AS mem_cnt,
        (SELECT COUNT(*) FROM meeting_agendas a WHERE a.meeting_id = m.id) AS ag_cnt,
        (SELECT COUNT(*) FROM meeting_resolutions r WHERE r.meeting_id = m.id) AS res_cnt,
        (SELECT COUNT(*) FROM meeting_resolutions r WHERE r.meeting_id = m.id AND r.status = 'done') AS done_cnt
        $sql_base ORDER BY $order LIMIT 50000");
    $ex->execute($par);
    $xrows = [];
    foreach ($ex->fetchAll() as $r) {
        $xrows[] = [
            (string)($r['meeting_no'] ?: '#' . $r['id']),
            $r['title'],
            to_jalali($r['meeting_date']),
            (string)$r['location'],
            (int)$r['mem_cnt'],
            (int)$r['ag_cnt'],
            (int)$r['res_cnt'],
            (int)$r['done_cnt'],
            who($r['created_by']),
        ];
    }
    log_action('خروجی اکسل', 'لیست صورتجلسات - ' . count($xrows) . ' ردیف');
    xlsx_send(dl_name(['صورتجلسات', dl_today()]), 'صورتجلسات', ['شماره', 'عنوان جلسه', 'تاریخ', 'مکان', 'تعداد اعضا', 'موارد دستور کار', 'کل مصوبات', 'مصوبات انجام‌شده', 'ثبت‌کننده'], $xrows);
}

$cn = db()->prepare("SELECT COUNT(*) $sql_base");
$cn->execute($par);
$total = (int)$cn->fetchColumn();
$per   = per_page();
$pages = max(1, (int)ceil($total / $per));
$page  = min($pages, max(1, (int)($_GET['page'] ?? 1)));

$st = db()->prepare("SELECT m.*,
    (SELECT COUNT(*) FROM meeting_members mm WHERE mm.meeting_id = m.id) AS mem_cnt,
    (SELECT COUNT(*) FROM meeting_agendas a WHERE a.meeting_id = m.id) AS ag_cnt,
    (SELECT COUNT(*) FROM meeting_resolutions r WHERE r.meeting_id = m.id) AS res_cnt,
    (SELECT COUNT(*) FROM meeting_resolutions r WHERE r.meeting_id = m.id AND r.status = 'done') AS done_cnt,
    (SELECT COUNT(*) FROM meeting_resolutions r WHERE r.meeting_id = m.id AND r.status = 'pending') AS pend_cnt
    $sql_base ORDER BY $order LIMIT $per OFFSET " . (($page - 1) * $per));
$st->execute($par);
$rows = $st->fetchAll();

$url = function ($over = []) use ($base, $q_eff, $from_fa, $to_fa, $member_f) {
    $a = array_merge(['q' => $q_eff, 'from' => $from_fa, 'to' => $to_fa, 'member' => $member_f, 'page' => 1], $over);
    $a = array_filter($a, function ($v) { return $v !== '' && $v !== 0 && $v !== 1; });
    return $base . ($a ? '&' . http_build_query($a) : '');
};
$has_filter = ($q_eff !== '' || $from_g !== false || $to_g !== false || $member_f > 0);
?>
<div class="head">
    <h2>صورتجلسات (<?= $total ?>)</h2>
    <span><?= list_tools(['export' => $url(['export' => 'xlsx']), 'add' => 'module_page.php?m=meetings&p=new']) ?></span>
</div>
<?php list_tools_panel('mtg_list'); ?>

<?php if ($flash): ?><p class="<?= $flash[0] === 'ok' ? 'ok' : 'error' ?>"><?= e($flash[1]) ?></p><?php endif; ?>
<?php if (isset($_GET['mtg_deleted'])): ?><p class="ok">صورتجلسه حذف شد.</p><?php endif; ?>
<?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>

<div class="card">
    <form method="get" action="module_page.php">
        <input type="hidden" name="m" value="meetings"><input type="hidden" name="p" value="list">
        <div class="searchbar" style="margin-top:0">
            <input type="text" name="q" autocomplete="chrome-off" value="<?= e($q) ?>" placeholder="جستجو (حداقل ۳ کاراکتر): عنوان، شماره، مکان، اعضا، دستور کار یا مصوبات...">
            <button class="btn">جستجو</button>
            <?php if ($has_filter || $q !== ''): ?><a class="light btn-clear" href="<?= e($base) ?>">پاک کردن</a><?php endif; ?>
        </div>
        <?php if ($q_err): ?><div class="search-err"><?= e($q_err) ?></div><?php endif; ?>

        <div class="filter-grid">
            <?php if ($member_f > 0): ?><input type="hidden" name="member" value="<?= $member_f ?>"><?php endif; ?>
            <div class="fg-col">
                <label>از تاریخ</label>
                <input type="text" name="from" value="<?= e($from_fa) ?>" placeholder="1405/01/01" inputmode="numeric">
            </div>
            <div class="fg-col">
                <label>تا تاریخ</label>
                <input type="text" name="to" value="<?= e($to_fa) ?>" placeholder="1405/12/29" inputmode="numeric">
            </div>
            <div class="fg-act">
                <button class="light">اعمال تاریخ</button>
                <a class="light" href="module_page.php?m=meetings&p=resolutions">مشاهده لیست مصوبات ←</a>
            </div>
        </div>
    </form>
</div>

<div class="wrap">
    <table>
        <tr><th>شماره</th><th>عنوان جلسه</th><th>تاریخ برگزاری</th><th>مکان</th><th>اعضا</th><th>دستور کار</th><th>مصوبات</th><th>ثبت‌کننده</th><th>عملیات</th></tr>
        <?php foreach ($rows as $r): ?>
        <tr>
            <td style="white-space:nowrap"><?= e($r['meeting_no'] ?: '#' . $r['id']) ?></td>
            <td style="text-align:right">
                <a href="<?= e($base . '&id=' . (int)$r['id']) ?>"><b><?= e($r['title']) ?></b></a>
            </td>
            <td style="white-space:nowrap"><?= e(to_jalali($r['meeting_date'])) ?><?= !empty($r['start_time']) ? '<div class="muted" style="font-size:11.5px">' . e($r['start_time']) . '</div>' : '' ?></td>
            <td><?= e($r['location'] ?: '—') ?></td>
            <td><?= (int)$r['mem_cnt'] ?> نفر</td>
            <td><?= (int)$r['ag_cnt'] ?> مورد</td>
            <td style="white-space:nowrap">
                <b><?= (int)$r['res_cnt'] ?></b> مورد
                <?php if ((int)$r['res_cnt'] > 0): ?>
                    <div class="muted" style="font-size:11.5px"><?= (int)$r['done_cnt'] ?> انجام / <?= (int)$r['pend_cnt'] ?> پیگیری</div>
                <?php endif; ?>
            </td>
            <td><?= e(who($r['created_by'])) ?></td>
            <td>
                <div class="act-btns">
                    <a class="act-btn act-view" href="<?= e($base . '&id=' . (int)$r['id']) ?>">مشاهده</a>
                    <a class="act-btn act-edit" href="module_page.php?m=meetings&p=new&edit=<?= (int)$r['id'] ?>">ویرایش</a>
                    <form method="post" onsubmit="return confirm('این صورتجلسه و همه مصوباتش حذف شود؟')">
                        <input type="hidden" name="action" value="mtg_delete">
                        <input type="hidden" name="meeting_id" value="<?= (int)$r['id'] ?>">
                        <button class="act-btn act-del del">حذف</button>
                    </form>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="9"><?= $has_filter ? 'صورتجلسه‌ای با این مشخصات پیدا نشد.' : 'هنوز صورتجلسه‌ای ثبت نشده است.' ?></td></tr><?php endif; ?>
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
