<?php
/**
 * کارت «اهدای امانی تجهیزات» داخل پرونده هر شخص:
 *   - مشخصات امانیِ خود شخص: معرف ، مدارک تحویل داده شده (نه مشخصات قرارداد؛ POST: eql_save_info)
 *   - مال‌های امانی این شخص: هر مال یک ردیف مستقل (بازگشت ، ویرایش ، حذف)
 *   - «+ تحویل جدید برای این شخص» و دکمه‌ی «چاپ فرم» (فرم A5 با همه‌ی مال‌هایی که الان دست شخص است)
 * متغیرهای در دسترس: $id (شناسه شخص) ، $p (اطلاعات شخص)
 * (قبل از چاپ صفحه اجرا می‌شود؛ پس می‌تواند ریدایرکت کند.)
 */
$self = 'person.php?id=' . (int)$id . '#mod-equipment_loans';
$post_err = eql_handle_post($self, (int)$id);            // بازگشت / حذف / ذخیره‌ی مشخصات (فقط برای همین شخص پذیرفته می‌شود)

$items = eql_person_items((int)$id);
$info  = eql_person_info((int)$id);

$msg = '';
if (isset($_GET['eql_saved']))    $msg = (int)$_GET['eql_saved'] . ' مورد ثبت شد.' . (!empty($_GET['eql_req']) ? ' وضعیت ' . (int)$_GET['eql_req'] . ' درخواست متقاضی به «تامین شد» تغییر کرد.' : '');
if (isset($_GET['eql_returned'])) $msg = 'بازگشت ثبت شد و مال دوباره آزاد شد.';
if (isset($_GET['eql_deleted']))  $msg = 'حذف شد.';
if (isset($_GET['eql_info']))     $msg = 'مشخصات ذخیره شد.';
$n_out = 0; $fine_sum = 0;
foreach ($items as $l) { if ($l['out']) $n_out++; $fine_sum += $l['fine']; }
// فرم «تحویل جدید» همین‌جا درون پرونده (همان کد صفحه‌ی «تحویل جدید»؛ متقاضی = همین شخص). ثبت موفق به همین کارت برمی‌گردد.
$new_html = render_file(__DIR__ . '/new.php', ['inline_person_id' => (int)$id]);
$new_open = ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'eql_save');     // خطای فرم: باز بماند
$open = ($msg !== '' || $post_err !== '' || $new_open);
?>
<details class="card fold" id="mod-equipment_loans" <?= $open ? 'open' : '' ?>>
    <summary><h3>اهدای امانی تجهیزات (<?= count($items) ?><?= $n_out ? ' - ' . $n_out . ' در دست متقاضی' : '' ?>)</h3></summary>

    <?php if ($msg): ?><p class="ok"><?= e($msg) ?></p><?php endif; ?>
    <?php if ($post_err): ?><p class="error"><?= e($post_err) ?></p><?php endif; ?>

    <!-- معرف و مدارک فقط یک‌بار و در فرم «تحویل جدید» (پایین) است؛ با ثبت تحویل روی خود شخص ذخیره و دفعه‌ی بعد خودکار پر می‌شود -->

    <?php if ($items): ?>
    <div class="wrap">
        <table>
            <tr><th>مال</th><th>تاریخ تحویل</th><th>مهلت</th><th>موعد بازگشت</th><th>وضعیت</th><th>زمان عودت</th><th>جریمه دیرکرد (<?= e(eql_unit()) ?>)</th><th>عملیات</th></tr>
            <?php foreach ($items as $l): $state = eql_state($l); ?>
            <tr<?= eql_row_style($state) ?>>
                <td><?= e(eql_title($l)) ?> <span class="muted" style="color:inherit;opacity:.75">(<?= e($l['asset_no']) ?>)</span></td>
                <td style="white-space:nowrap"><?= e(to_jalali($l['delivered_at'])) ?></td>
                <td><?= (int)$l['days'] ?> روز</td>
                <td style="white-space:nowrap"><?= e(to_jalali($l['due_at'])) ?></td>
                <td><?= $l['out'] ? e(EQL_OUT) : e(EQL_BACK) . '<br><span class="muted">' . e(to_jalali($l['returned_at'])) . '</span>' ?></td>
                <td><?= e(eql_return_text($l)) ?></td>
                <td><?= eql_fine_html($l) ?></td>
                <td>
                    <div class="act-btns">
                        <?php if ($l['out']): ?><?= eql_return_form($l['id']) ?><?php endif; ?>
                        <a class="act-btn act-edit" href="module_page.php?m=equipment_loans&p=new&edit=<?= (int)$l['id'] ?>">ویرایش</a>
                        <form method="post" onsubmit="return confirm('این ردیف حذف شود؟ (اگر مال در دست متقاضی باشد آزاد می‌شود)')">
                            <input type="hidden" name="action" value="eql_delete"><input type="hidden" name="item_id" value="<?= (int)$l['id'] ?>">
                            <button class="act-btn act-del del">حذف</button>
                        </form>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <?php if ($fine_sum > 0): ?><p class="p-sum-line"><b>جمع جریمه‌ی دیرکرد: <?= e(number_format($fine_sum)) ?> <?= e(eql_unit()) ?></b></p><?php endif; ?>
    <?php else: ?>
        <p class="muted">هنوز مالی به این شخص امانت داده نشده است.</p>
    <?php endif; ?>

    <?php if ($n_out): ?>
        <p><a class="btn" style="background:#047857" href="Module/equipment_loans/print.php?person=<?= (int)$id ?>&auto=1" target="_blank">📄 چاپ فرم PDF (A5)</a></p>
    <?php endif; ?>
    <!-- فرم تاشو تا لیست امانت‌ها شلوغ نشود -->
    <details class="subform-box" id="eql-new" <?= ($new_open || !$items) ? 'open' : '' ?>>
        <summary>+ ثبت تحویل جدید</summary>
        <?= $new_html ?>
    </details>
</details>
