<?php
list_tools_handle();   // ⚙: تعداد رکورد هر صفحه
/**
 * گزارش ارسال‌های انبوه — module_page.php?m=bulk_sms&p=history
 * هر ردیف: زمان، کاربر، گیرندگان، تعداد، پارت، هزینه‌ی برآوردی، وضعیت و (با کلیک) متن پیام و کدهای خطا همراه تفسیر.
 */
$rows = db()->query("SELECT * FROM bulk_sms ORDER BY id DESC LIMIT 200")->fetchAll();
$stfa = ['sent' => ['ارسال شد', 'ok'], 'scheduled' => ['زمان‌بندی شد', 'ok'], 'partial' => ['ناقص', 'error'], 'failed' => ['ناموفق', 'error']];
$fmt = function ($v) { return number_format((float)$v, 0, '.', ','); };
$credit = null; $cr = null;
if (cn_edge_ready() && is_admin()) list($cr, $credit) = cn_sms_credit();
?>
<div class="head"><h2>گزارش ارسال‌ها</h2><span><?= list_tools(['add' => 'module_page.php?m=bulk_sms&p=send']) ?></span></div>
<?php list_tools_panel('bulk_history'); ?>
<?php if ($credit !== null): ?><p>موجودی پنل: <b><?= $fmt($credit) ?> ریال</b> (<?= $fmt($credit / 10) ?> تومان)</p><?php elseif ($cr && !$cr['ok']): ?><p class="error" style="white-space:pre-line">دریافت موجودی ممکن نشد:<?= "\n" . e(cn_explain_edge($cr)) ?></p><?php endif; ?>

<div class="wrap"><table>
    <tr><th>زمان</th><th>کاربر</th><th>گیرندگان</th><th>تعداد (پذیرفته/درخواستی)</th><th>پارت</th><th>هزینه (ریال)</th><th>وضعیت</th></tr>
    <?php foreach ($rows as $r): $st = $stfa[$r['status']] ?? [$r['status'], '']; ?>
        <tr>
            <td style="white-space:nowrap"><?= e(to_jalali(substr($r['created_at'], 0, 10)) . ' ' . substr($r['created_at'], 11, 5)) ?></td>
            <td><?= e($r['user_name']) ?></td>
            <td><?= e($r['audience']) ?></td>
            <td><?= (int)$r['accepted'] ?> / <?= (int)$r['requested'] ?></td>
            <td><?= (int)$r['parts'] ?></td>
            <td><?= $fmt($r['est_cost']) ?></td>
            <td><span class="<?= e($st[1]) ?>"><?= e($st[0]) ?></span></td>
        </tr>
        <tr><td colspan="7" style="background:#f9fafb">
            <details><summary>متن پیام و جزئیات</summary>
                <p style="white-space:pre-wrap"><?= e($r['message']) ?></p>
                <?php if ($r['scheduled_at']): ?><p class="muted">زمان‌بندی (UTC): <span dir="ltr"><?= e($r['scheduled_at']) ?></span></p><?php endif; ?>
                <?php if ($r['outbox_ids']): ?><p class="muted">شناسه‌های ارسال در پنل: <span dir="ltr"><?= e($r['outbox_ids']) ?></span></p><?php endif; ?>
                <?php if ($r['response']): ?><pre style="white-space:pre-wrap;background:#fff;padding:8px;border:1px solid #e5e7eb"><?= e($r['response']) ?></pre><?php endif; ?>
            </details>
        </td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7" class="muted">هنوز ارسالی ثبت نشده است.</td></tr><?php endif; ?>
</table></div>

<div class="card" style="margin-top:14px"><?= cn_help_html() ?></div>
