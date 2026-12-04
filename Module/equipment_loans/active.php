<?php
list_tools_handle();   // ⚙: تعداد رکورد هر صفحه
/**
 * «اموال در دست متقاضیان» — module_page.php?m=equipment_loans&p=active
 * هر ردیف = یک مال که الان دست متقاضی است (ردیف مستقل؛ ربطی به مال‌های دیگر همان شخص ندارد).
 * پیش‌فرض: جدیدترین تحویل اول (از آخر به اول)؛ ترتیب «نزدیک‌ترین موعد» هم هست.
 * رنگ: مهلت گذشته = قرمز ، امروز موعد بازگشت است = نارنجی. اکسل: ?export=xlsx
 * جریمه‌ی دیرکرد هر ردیف خودکار محاسبه می‌شود (روز تاخیر × جریمه امانی همان مال).
 */
$base = 'module_page.php?m=equipment_loans&p=active';
$post_err = eql_handle_post($base);

$sort = ($_GET['sort'] ?? '') === 'due' ? 'due' : 'new';
$order = $sort === 'due' ? 'i.due_at ASC, i.id ASC' : 'i.delivered_at DESC, i.id DESC';
$st = db()->query(eql_select() . " WHERE i.returned_at IS NULL ORDER BY $order LIMIT 5000");
$rows = eql_calc_rows($st->fetchAll());
$sum_fine = 0;
foreach ($rows as $r_) $sum_fine += $r_['fine'];

// وضعیت زمانی هر ردیف (متن)
$when_text = function (array $r) {
    $state = eql_state($r);
    $gap = eql_gap(date('Y-m-d'), $r['due_at']);
    if ($state === 'overdue') return abs($gap) . ' روز تاخیر';
    if ($state === 'today')   return 'امروز موعد بازگشت است';
    return $gap . ' روز تا موعد';
};

// ---------- خروجی اکسل ----------
if (($_GET['export'] ?? '') === 'xlsx') {
    $xrows = [];
    foreach ($rows as $r) {
        $pi = eql_person_info($r['person_id']);
        $xrows[] = [(string)$r['asset_no'], eql_title($r), (string)$r['category'], person_name($r), to_jalali($r['delivered_at']),
                    (int)$r['days'], to_jalali($r['due_at']), $when_text($r), (int)$r['fine'], $pi['documents'], $pi['referrer']];
    }
    log_action('خروجی اکسل', 'اموال در دست متقاضیان - ' . count($xrows) . ' ردیف');
    xlsx_send(dl_name(['اموال در دست متقاضیان', dl_today()]), 'اموال در دست متقاضیان',
              ['شماره مال', 'عنوان', 'دسته‌بندی', 'متقاضی', 'تاریخ تحویل', 'مهلت (روز)', 'موعد بازگشت', 'وضعیت زمان', 'جریمه دیرکرد (' . eql_unit() . ')', 'مدارک تحویل داده شده', 'معرف'], $xrows);
}

$n_over = 0; $n_today = 0;
foreach ($rows as $r) { $s = eql_state($r); if ($s === 'overdue') $n_over++; elseif ($s === 'today') $n_today++; }

$per   = per_page();
$total = count($rows);
$pages = max(1, (int)ceil($total / $per));
$page  = min($pages, max(1, (int)($_GET['page'] ?? 1)));
$slice = array_slice($rows, ($page - 1) * $per, $per);
$url = function ($pg, $s = null) use ($base, $sort) {
    $s = $s ?? $sort;
    return $base . ($s === 'due' ? '&sort=due' : '') . ($pg > 1 ? '&page=' . $pg : '');
};
?>
<div class="head">
    <h2>اموال در دست متقاضیان (<?= $total ?>)</h2>
    <span><?= list_tools(['export' => $url(1) . '&export=xlsx', 'add' => 'module_page.php?m=equipment_loans&p=new']) ?></span>
</div>
<?php list_tools_panel('eql_active'); ?>
<?php if ($post_err): ?><p class="error"><?= e($post_err) ?></p><?php endif; ?>
<?php if (isset($_GET['eql_returned'])): ?><p class="ok">بازگشت ثبت شد و مال دوباره آزاد شد.</p><?php endif; ?>
<?php if (isset($_GET['eql_deleted'])): ?><p class="ok">حذف شد.</p><?php endif; ?>

<div class="card">
    <div class="filters" style="margin:0">
        <span class="muted">ترتیب:</span>
        <a class="chip <?= $sort === 'new' ? 'on' : '' ?>" href="<?= e($url(1, 'new')) ?>">جدیدترین تحویل اول</a>
        <a class="chip <?= $sort === 'due' ? 'on' : '' ?>" href="<?= e($url(1, 'due')) ?>">نزدیک‌ترین موعد اول</a>
        <span class="muted" style="margin-right:12px">
            <span style="background:#fee2e2;color:#b91c1c;padding:2px 8px;border-radius:4px">قرمز: مهلت گذشته (<?= $n_over ?>)</span>
            <span style="background:#ffedd5;color:#c2410c;padding:2px 8px;border-radius:4px">نارنجی: امروز موعد بازگشت (<?= $n_today ?>)</span>
        </span>
    </div>
</div>

<div class="wrap">
    <table>
        <tr><th>شماره</th><th>مال</th><th>متقاضی</th><th>تاریخ تحویل</th><th>مهلت (روز)</th><th>موعد بازگشت</th><th>وضعیت زمان</th><th>جریمه دیرکرد (<?= e(eql_unit()) ?>)</th><th>عملیات</th></tr>
        <?php foreach ($slice as $r): $state = eql_state($r); ?>
        <tr<?= eql_row_style($state) ?>>
            <td style="white-space:nowrap"><?= e($r['asset_no']) ?></td>
            <td><?= e(eql_title($r)) ?></td>
            <td><a href="person.php?id=<?= (int)$r['person_id'] ?>#mod-equipment_loans" style="color:inherit"><?= e(person_name($r)) ?></a></td>
            <td style="white-space:nowrap"><?= e(to_jalali($r['delivered_at'])) ?></td>
            <td><?= (int)$r['days'] ?></td>
            <td style="white-space:nowrap"><?= e(to_jalali($r['due_at'])) ?></td>
            <td><b><?= e($when_text($r)) ?></b></td>
            <td><?= eql_fine_html($r) ?></td>
            <td>
                <div class="act-btns">
                    <?= eql_return_form($r['id']) ?>
                    <a class="act-btn act-edit" href="module_page.php?m=equipment_loans&p=new&edit=<?= (int)$r['id'] ?>">ویرایش</a>
                    <a class="act-btn act-view" href="Module/equipment_loans/print.php?person=<?= (int)$r['person_id'] ?>&auto=1" target="_blank">چاپ فرم</a>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$slice): ?><tr><td colspan="9">الان هیچ مال امانی‌ای دست متقاضی نیست.</td></tr><?php endif; ?>
    </table>
</div>
<p class="muted">«بازگشت» فقط برای همان مال ثبت می‌شود؛ مال‌های دیگر همان شخص دست او می‌مانند. جریمه‌ی دیرکرد = روز تاخیر × «جریمه امانی» همان مال (تا امروز).
    <?php if ($sum_fine > 0): ?> <b>جمع جریمه‌ی دیرکرد این لیست: <?= e(number_format($sum_fine)) ?> <?= e(eql_unit()) ?></b><?php endif; ?></p>

<?php if ($pages > 1): ?>
<div class="pager">
    <?php if ($page > 1): ?><a href="<?= e($url($page - 1)) ?>">« قبلی</a><?php endif; ?>
    <?php for ($i = max(1, $page - 2); $i <= min($pages, $page + 2); $i++): ?>
        <?php if ($i == $page): ?><span class="cur"><?= $i ?></span><?php else: ?><a href="<?= e($url($i)) ?>"><?= $i ?></a><?php endif; ?>
    <?php endfor; ?>
    <?php if ($page < $pages): ?><a href="<?= e($url($page + 1)) ?>">بعدی »</a><?php endif; ?>
</div>
<?php endif; ?>
