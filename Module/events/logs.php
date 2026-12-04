<?php
/**
 * «گزارش ارسال‌ها» (module_page.php?m=events&p=logs): ۱۰۰ ارسال آخر یادآوری (خودکار، دستی، تست) با نتیجه هر مقصد
 */
if (($_GET['export'] ?? '') === 'xlsx') {                 // اکسل: همه ردیف‌های ذخیره‌شده (حداکثر ۲۰۰)
    $xrows = [];
    foreach (db()->query("SELECT * FROM `events_logs` ORDER BY id DESC")->fetchAll() as $l) {
        $xrows[] = [to_jalali(substr($l['created_at'], 0, 10)) . ' ' . substr($l['created_at'], 11, 5), $l['title'], $l['ok'] ? 'موفق' : 'ناموفق', $l['message']];
    }
    xlsx_send(dl_name(['گزارش ارسال یادآوری مناسبت‌ها', dl_today()]), 'گزارش ارسال مناسبت‌ها', ['زمان', 'مناسبت', 'وضعیت', 'جزئیات / علت'], $xrows);
}
$logs = db()->query("SELECT * FROM `events_logs` ORDER BY id DESC LIMIT 100")->fetchAll();
?>
<div class="head">
    <h2>گزارش ارسال‌ها</h2>
    <span>
        <?= list_tools(['export' => 'module_page.php?m=events&p=logs&export=xlsx', 'gear' => false]) ?>
        <a class="btn" href="module_page.php?m=events&p=list">← لیست مناسبت‌ها</a>
    </span>
</div>
<div class="wrap">
    <table>
        <tr><th>زمان</th><th>مناسبت</th><th>وضعیت</th><th>جزئیات / علت</th></tr>
        <?php foreach ($logs as $l): ?>
        <tr>
            <td style="white-space:nowrap"><?= e(to_jalali(substr($l['created_at'], 0, 10)) . ' ' . substr($l['created_at'], 11, 5)) ?></td>
            <td><?= e($l['title']) ?></td>
            <td><?= $l['ok'] ? '✅ موفق' : '❌ ناموفق' ?></td>
            <td class="muted"><?= e($l['message']) ?></td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$logs): ?><tr><td colspan="4">هنوز یادآوری‌ای ارسال نشده است.</td></tr><?php endif; ?>
    </table>
</div>
