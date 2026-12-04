<?php
/**
 * «گزارش ارسال‌ها» (module_page.php?m=greetings&p=logs): ۱۰۰ ارسال آخر (خودکار، دستی، تست)
 */
$logs = db()->query("SELECT * FROM greetings_logs ORDER BY id DESC LIMIT 100")->fetchAll();
$kinds = ['auto' => '🎂 خودکار', 'manual' => '🔄 دستی', 'test' => '🧪 تست'];
if (($_GET['export'] ?? '') === 'xlsx') {                 // اکسل: همه گزارش‌های ذخیره‌شده
    $xrows = [];
    foreach (db()->query("SELECT * FROM greetings_logs ORDER BY id DESC")->fetchAll() as $l) {
        $xrows[] = [to_jalali(substr($l['created_at'], 0, 10)) . ' ' . substr($l['created_at'], 11, 5), $l['name'], (string)$l['mobile'],
                    $kinds[$l['kind']] ?? $l['kind'], $l['ok'] ? 'موفق' : 'ناموفق', $l['response']];
    }
    xlsx_send(dl_name(['گزارش ارسال تبریک', dl_today()]), 'گزارش ارسال تبریک', ['زمان', 'نام', 'موبایل', 'نوع', 'وضعیت', 'پاسخ پنل'], $xrows);
}
?>
<div class="head">
    <h2>گزارش ارسال‌ها</h2>
    <span>
        <?= list_tools(['export' => 'module_page.php?m=greetings&p=logs&export=xlsx', 'gear' => false]) ?>
        <a class="btn" href="module_page.php?m=greetings&p=list">← لیست تولدها</a>
    </span>
</div>
<div class="wrap">
    <table>
        <tr><th>زمان</th><th>نام</th><th>موبایل</th><th>نوع</th><th>نتیجه</th></tr>
        <?php foreach ($logs as $l): ?>
        <tr>
            <td><?= e(to_jalali(substr($l['created_at'], 0, 10)) . ' ' . substr($l['created_at'], 11, 5)) ?></td>
            <td><?php if ($l['person_id']): ?><a href="person.php?id=<?= (int)$l['person_id'] ?>"><?= e($l['name']) ?></a><?php else: ?><?= e($l['name']) ?><?php endif; ?></td>
            <td style="direction:ltr"><?= e($l['mobile']) ?></td>
            <td><?= e($kinds[$l['kind']] ?? $l['kind']) ?></td>
            <td><?= $l['ok'] ? '✅ موفق' : '❌ ناموفق' ?> <span class="muted"><?= e($l['response']) ?></span></td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$logs): ?><tr><td colspan="5">هنوز پیامکی ارسال نشده است.</td></tr><?php endif; ?>
    </table>
</div>
