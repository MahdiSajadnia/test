<?php
/**
 * گزارش پیامک‌های ماژول «صورتجلسات» — module_page.php?m=meetings&p=logs
 */
$base = 'module_page.php?m=meetings&p=logs';
$ev_f = (string)($_GET['ev'] ?? 'all');
if (!in_array($ev_f, ['all', 'assign', 'remind', 'due', 'test'], true)) $ev_f = 'all';
$ok_f = (string)($_GET['ok'] ?? 'all');
if (!in_array($ok_f, ['all', '1', '0'], true)) $ok_f = 'all';

$where = '1';
$par   = [];
if ($ev_f !== 'all') { $where .= ' AND l.event_type = :ev'; $par['ev'] = $ev_f; }
if ($ok_f !== 'all') { $where .= ' AND l.ok = :ok';         $par['ok'] = (int)$ok_f; }

$st = db()->prepare("SELECT l.*, m.title AS meeting_title
    FROM meeting_sms_logs l
    LEFT JOIN meetings m ON m.id = l.meeting_id
    WHERE $where
    ORDER BY l.id DESC
    LIMIT 300");
$st->execute($par);
$rows = $st->fetchAll();

$ev_labels = [
    'assign' => 'ابلاغ مصوبه',
    'remind' => 'یادآوری قبل موعد',
    'due'    => 'یادآوری روز موعد',
    'test'   => 'تست',
];
?>
<div class="head">
    <h2>گزارش پیامک‌های صورتجلسات</h2>
    <div class="p-topbar-actions">
        <a class="light" href="module_page.php?m=meetings&p=list">لیست صورتجلسات</a>
        <a class="light" href="module_page.php?m=meetings&p=resolutions">لیست مصوبات</a>
    </div>
</div>

<div class="card">
    <form method="get" action="module_page.php" class="filters" style="margin:0">
        <input type="hidden" name="m" value="meetings"><input type="hidden" name="p" value="logs">
        <select name="ev" onchange="this.form.submit()">
            <option value="all" <?= $ev_f === 'all' ? 'selected' : '' ?>>همه نوع‌های ارسال</option>
            <?php foreach ($ev_labels as $k => $lbl): ?>
                <option value="<?= e($k) ?>" <?= $ev_f === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="ok" onchange="this.form.submit()">
            <option value="all" <?= $ok_f === 'all' ? 'selected' : '' ?>>همه وضعیت‌ها</option>
            <option value="1"   <?= $ok_f === '1' ? 'selected' : '' ?>>موفق</option>
            <option value="0"   <?= $ok_f === '0' ? 'selected' : '' ?>>ناموفق</option>
        </select>
    </form>
</div>

<div class="wrap">
    <table>
        <tr><th>تاریخ و ساعت</th><th>نوع</th><th>گیرنده</th><th>موبایل</th><th>صورتجلسه</th><th>نتیجه</th><th>پاسخ پنل / توضیح</th></tr>
        <?php foreach ($rows as $r): ?>
        <tr>
            <td style="white-space:nowrap"><?= e(to_jalali(substr($r['created_at'], 0, 10)) . ' ' . substr($r['created_at'], 11, 5)) ?></td>
            <td><span class="badge"><?= e($ev_labels[$r['event_type']] ?? $r['event_type']) ?></span></td>
            <td>
                <?php if (!empty($r['person_id'])): ?>
                    <a href="person.php?id=<?= (int)$r['person_id'] ?>#mod-meetings"><?= e($r['person_name'] ?: ('#' . $r['person_id'])) ?></a>
                <?php else: ?>
                    <?= e($r['person_name'] ?: '—') ?>
                <?php endif; ?>
            </td>
            <td dir="ltr"><?= e($r['mobile']) ?></td>
            <td>
                <?php if (!empty($r['meeting_id']) && !empty($r['meeting_title'])): ?>
                    <a href="module_page.php?m=meetings&p=list&id=<?= (int)$r['meeting_id'] ?>"><?= e($r['meeting_title']) ?></a>
                <?php else: ?><span class="muted">—</span><?php endif; ?>
            </td>
            <td><span class="badge <?= (int)$r['ok'] === 1 ? 'on' : 'off' ?>"><?= (int)$r['ok'] === 1 ? 'موفق' : 'ناموفق' ?></span></td>
            <td style="text-align:right;font-size:12.5px"><?= e($r['response'] ?: '—') ?></td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="7">هنوز پیامکی ثبت نشده است.</td></tr><?php endif; ?>
    </table>
</div>
