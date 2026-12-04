<?php
list_tools_handle();   // ⚙: تعداد رکورد هر صفحه
/**
 * «لیست تحویل‌ها» — module_page.php?m=equipment_loans&p=list
 * همه‌ی ردیف‌های امانی (هر مال یک ردیف مستقل؛ جدیدترین تحویل اول)، جستجو (متقاضی، مال، مدارک، معرف)،
 * فیلتر وضعیت، صفحه‌بندی، اکسل (?export=xlsx). اقدام‌ها: بازگشت ، ویرایش ، حذف (POST: eql_return / eql_delete)
 */
$base = 'module_page.php?m=equipment_loans&p=list';
$post_err = eql_handle_post($base);

$q     = trim((string)($_GET['q'] ?? ''));
$q_err = ($q !== '' && mb_strlen(normalize_fa($q), 'UTF-8') < 3) ? 'برای جستجو حداقل ۳ کاراکتر وارد کنید.' : '';
$q_eff = $q_err === '' ? $q : '';
// وضعیت: در ورود اول «در دست متقاضی» (منتظر بازگشت) نشان داده می‌شود؛ st=all یعنی همه
$stp = (string)($_GET['st'] ?? 'out');
$stp = in_array($stp, ['out', 'back', 'late', 'all'], true) ? $stp : 'out';
$sf  = $stp === 'all' ? '' : $stp;                                                     // در دست متقاضی | برگردانده شده | مهلت گذشته
$where = '1'; $par = [];
foreach (array_slice(preg_split('/\s+/u', fa_to_en($q_eff), -1, PREG_SPLIT_NO_EMPTY), 0, 6) as $i => $t) {
    $where .= " AND CONCAT_WS(' ', p.first_name, p.last_name, p.company_name, p.loan_documents, p.loan_referrer, a.title, a.asset_no) LIKE :q$i";
    $par["q$i"] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $t) . '%';
}
if ($sf === 'out')  $where .= ' AND i.returned_at IS NULL';
if ($sf === 'back') $where .= ' AND i.returned_at IS NOT NULL';
if ($sf === 'late') { $where .= ' AND i.returned_at IS NULL AND i.due_at < :today'; $par['today'] = date('Y-m-d'); }
$pid_f   = (int)($_GET['pid'] ?? 0);
$from_fa = trim(fa_to_en((string)($_GET['from'] ?? '')));
$to_fa   = trim(fa_to_en((string)($_GET['to'] ?? '')));
$from_g  = $from_fa !== '' ? parse_jalali($from_fa) : false;
$to_g    = $to_fa   !== '' ? parse_jalali($to_fa)   : false;
if ($pid_f > 0)       { $where .= ' AND i.person_id = :pidf';   $par['pidf']  = $pid_f;  }
if ($from_g !== false) { $where .= ' AND i.delivered_at >= :df';  $par['df']    = $from_g; } else $from_fa = '';
if ($to_g   !== false) { $where .= ' AND i.delivered_at <= :dt';  $par['dt']    = $to_g;   } else $to_fa   = '';

$from  = "FROM equipment_loan_items i JOIN persons p ON p.id = i.person_id LEFT JOIN assets a ON a.id = i.asset_id WHERE $where";
$cols  = "i.*, a.asset_no, a.title AS asset_title, a.category, COALESCE(a.penalty, 0) AS penalty, p.type, p.first_name, p.last_name, p.company_name, p.loan_documents, p.loan_referrer";
$order = 'i.delivered_at DESC, i.id DESC';

// ---------- خروجی اکسل ----------
if (($_GET['export'] ?? '') === 'xlsx') {
    $ex = db()->prepare("SELECT $cols $from ORDER BY $order LIMIT 50000");
    $ex->execute($par);
    $xrows = [];
    foreach (eql_calc_rows($ex->fetchAll()) as $r) {
        $xrows[] = [person_name($r), (string)$r['asset_no'], eql_title($r), (string)$r['loan_documents'], (string)$r['loan_referrer'],
                    to_jalali($r['delivered_at']), (int)$r['days'], to_jalali($r['due_at']), $r['out'] ? EQL_OUT : EQL_BACK,
                    $r['returned_at'] ? to_jalali($r['returned_at']) : '', eql_return_text($r), (int)$r['fine']];
    }
    log_action('خروجی اکسل', 'تحویل‌های امانی - ' . count($xrows) . ' ردیف');
    xlsx_send(dl_name(['تحویل‌های امانی', dl_today()]), 'تحویل‌های امانی',
              ['متقاضی', 'شماره مال', 'مال', 'مدارک تحویل داده شده', 'معرف', 'تاریخ تحویل', 'مهلت (روز)', 'موعد بازگشت', 'وضعیت', 'تاریخ بازگشت', 'زمان عودت', 'جریمه دیرکرد (' . eql_unit() . ')'], $xrows);
}

$cn = db()->prepare("SELECT COUNT(*) $from");
$cn->execute($par);
$total = (int)$cn->fetchColumn();
$per   = per_page();
$pages = max(1, (int)ceil($total / $per));
$page  = min($pages, max(1, (int)($_GET['page'] ?? 1)));
$rs = db()->prepare("SELECT $cols $from ORDER BY $order LIMIT $per OFFSET " . (($page - 1) * $per));
$rs->execute($par);
$rows = eql_calc_rows($rs->fetchAll());

$url = function ($over = []) use ($base, $q_eff, $stp, $pid_f, $from_fa, $to_fa) {
    $a = array_merge(['q' => $q_eff, 'st' => $stp, 'pid' => $pid_f, 'from' => $from_fa, 'to' => $to_fa, 'page' => 1], $over);
    $a = array_filter($a, function ($v, $k) { return $k === 'st' ? $v !== 'out' : ($v !== '' && $v !== 0 && $v !== 1); }, ARRAY_FILTER_USE_BOTH);   // out پیش‌فرض است و در آدرس نمی‌آید
    return $base . ($a ? '&' . http_build_query($a) : '');
};
$has_filter = ($q_eff !== '' || $stp !== 'out' || $pid_f > 0 || $from_fa !== '' || $to_fa !== '');
?>
<div class="head">
    <h2>لیست تحویل‌ها (<?= $total ?>)</h2>
    <span><?= list_tools(['export' => $url(['export' => 'xlsx']), 'add' => 'module_page.php?m=equipment_loans&p=new']) ?></span>
</div>
<?php list_tools_panel('eql_list'); ?>
<?php if ($post_err): ?><p class="error"><?= e($post_err) ?></p><?php endif; ?>
<?php if (isset($_GET['eql_returned'])): ?><p class="ok">بازگشت ثبت شد و مال دوباره آزاد شد.</p><?php endif; ?>
<?php if (isset($_GET['eql_deleted'])): ?><p class="ok">حذف شد.</p><?php endif; ?>

<div class="card">
    <form method="get" action="module_page.php" class="searchbar" style="margin-top:0">
        <input type="hidden" name="m" value="equipment_loans"><input type="hidden" name="p" value="list">
        <?php if ($stp !== 'out'): ?><input type="hidden" name="st" value="<?= e($stp) ?>"><?php endif; ?>
        <?php if ($pid_f > 0): ?><input type="hidden" name="pid" value="<?= $pid_f ?>"><?php endif; ?>
        <?php if ($from_fa !== ''): ?><input type="hidden" name="from" value="<?= e($from_fa) ?>"><?php endif; ?>
        <?php if ($to_fa !== ''): ?><input type="hidden" name="to" value="<?= e($to_fa) ?>"><?php endif; ?>
        <input type="text" name="q" autocomplete="chrome-off" value="<?= e($q) ?>" placeholder="جستجو (حداقل ۳ کاراکتر): نام متقاضی، مال، شماره مال، مدارک یا معرف...">
        <button class="btn">جستجو</button>
        <?php if ($has_filter || $q !== ''): ?><a class="light btn-clear" href="<?= e($base) ?>">پاک کردن</a><?php endif; ?>
    </form>
    <?php if ($q_err): ?><div class="search-err"><?= e($q_err) ?></div><?php endif; ?>
    <div class="filters">
        <span class="muted">وضعیت:</span>
        <a class="chip <?= $stp === 'all' ? 'on' : '' ?>"  href="<?= e($url(['st' => 'all', 'page' => 1])) ?>">همه</a>
        <a class="chip <?= $sf === 'out' ? 'on' : '' ?>"  href="<?= e($url(['st' => 'out', 'page' => 1])) ?>">در دست متقاضی</a>
        <a class="chip <?= $sf === 'late' ? 'on' : '' ?>" href="<?= e($url(['st' => 'late', 'page' => 1])) ?>">مهلت گذشته</a>
        <a class="chip <?= $sf === 'back' ? 'on' : '' ?>" href="<?= e($url(['st' => 'back', 'page' => 1])) ?>">برگردانده شده</a>
    </div>
</div>

<div class="wrap">
    <table>
        <tr><th>متقاضی</th><th>مال</th><th>تاریخ تحویل</th><th>مهلت (روز)</th><th>موعد بازگشت</th><th>وضعیت</th><th>زمان عودت</th><th>جریمه دیرکرد (<?= e(eql_unit()) ?>)</th><th>عملیات</th></tr>
        <?php foreach ($rows as $r): $state = eql_state($r); ?>
        <tr<?= eql_row_style($state) ?>>
            <td><a href="person.php?id=<?= (int)$r['person_id'] ?>#mod-equipment_loans" style="color:inherit"><?= e(person_name($r)) ?></a></td>
            <td><?= e(eql_title($r)) ?> <span class="muted" style="color:inherit;opacity:.75">(<?= e($r['asset_no']) ?>)</span></td>
            <td style="white-space:nowrap"><?= e(to_jalali($r['delivered_at'])) ?></td>
            <td><?= (int)$r['days'] ?></td>
            <td style="white-space:nowrap"><?= e(to_jalali($r['due_at'])) ?></td>
            <td><?= $r['out'] ? e(EQL_OUT) : e(EQL_BACK) . '<br><span class="muted">' . e(to_jalali($r['returned_at'])) . '</span>' ?></td>
            <td><?= e(eql_return_text($r)) ?></td>
            <td><?= eql_fine_html($r) ?></td>
            <td>
                <div class="act-btns">
                    <?php if ($r['out']): ?><?= eql_return_form($r['id']) ?><?php endif; ?>
                    <a class="act-btn act-edit" href="module_page.php?m=equipment_loans&p=new&edit=<?= (int)$r['id'] ?>">ویرایش</a>
                    <form method="post" onsubmit="return confirm('این ردیف حذف شود؟ (اگر مال در دست متقاضی باشد آزاد می‌شود)')">
                        <input type="hidden" name="action" value="eql_delete"><input type="hidden" name="item_id" value="<?= (int)$r['id'] ?>">
                        <button class="act-btn act-del del">حذف</button>
                    </form>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="9"><?= $has_filter ? 'موردی پیدا نشد.' : 'هنوز چیزی تحویل داده نشده است.' ?></td></tr><?php endif; ?>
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
