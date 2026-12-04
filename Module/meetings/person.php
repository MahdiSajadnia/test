<?php
/**
 * بخش «صورتجلسات و مصوبات» درون صفحه پرونده یک شخص (person.php?id=ID#mod-meetings)
 *  - مصوبات پیگیری‌شدنی محول‌شده به این شخص + دکمه ثبت انجام / بازگشایی
 *  - جلساتی که این شخص به عنوان عضو در آن‌ها حضور داشته است
 */
$self = 'person.php?id=' . (int)$id . '#mod-meetings';
$err = mtg_handle_post($self);
$statuses = mtg_statuses();
$pdo = db();

// مصوبات محول‌شده به این شخص
$st_r = $pdo->prepare("SELECT r.*, m.title AS meeting_title, m.meeting_no, m.meeting_date
    FROM meeting_resolution_assignees ra
    JOIN meeting_resolutions r ON r.id = ra.resolution_id
    JOIN meetings m ON m.id = r.meeting_id
    WHERE ra.person_id = ?
    ORDER BY FIELD(r.status, 'pending', 'done', 'cancelled'), (r.due_date IS NULL), r.due_date ASC, m.meeting_date DESC");
$st_r->execute([$id]);
$assigned = mtg_resolutions_attach($st_r->fetchAll());

// جلسات حضوریافته
$st_m = $pdo->prepare("SELECT m.id, m.title, m.meeting_no, m.meeting_date, mm.role_title
    FROM meeting_members mm
    JOIN meetings m ON m.id = mm.meeting_id
    WHERE mm.person_id = ?
    ORDER BY m.meeting_date DESC, m.id DESC");
$st_m->execute([$id]);
$attended = $st_m->fetchAll();

$total_cnt = count($assigned) + count($attended);
?>
<details class="card fold" id="mod-meetings" <?= $err ? 'open' : '' ?>>
    <summary><h3>صورتجلسات و مصوبات (<?= $total_cnt ?>)</h3></summary>
    <?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>

    <h4 style="margin:6px 0 8px">مصوبات محول‌شده برای پیگیری (<?= count($assigned) ?>)</h4>
    <?php if ($assigned): ?>
    <div class="wrap" style="margin-bottom:16px">
        <table>
            <tr><th>شرح مصوبه</th><th>صورتجلسه</th><th>مهلت</th><th>وضعیت</th><th>عملیات</th></tr>
            <?php foreach ($assigned as $r): $due = mtg_due_meta($r['due_date'], $r['status']); ?>
            <tr>
                <td style="text-align:right">
                    <div><?= nl2br(e($r['content'])) ?></div>
                    <?php if (!empty($r['notes'])): ?><div class="muted" style="font-size:12px">توضیح: <?= e($r['notes']) ?></div><?php endif; ?>
                </td>
                <td>
                    <a href="module_page.php?m=meetings&p=list&id=<?= (int)$r['meeting_id'] ?>"><?= e($r['meeting_title']) ?></a>
                    <div class="muted" style="font-size:11.5px"><?= e(to_jalali($r['meeting_date'])) ?></div>
                </td>
                <td style="white-space:nowrap">
                    <?php if ($r['due_date']): ?>
                        <div><?= e(to_jalali($r['due_date'])) ?></div>
                        <?php if ($r['status'] === 'pending'): ?><span class="mtg-badge mtg-due-<?= e($due['state']) ?>"><?= e($due['text']) ?></span><?php endif; ?>
                    <?php else: ?><span class="muted">—</span><?php endif; ?>
                </td>
                <td><span class="mtg-badge mtg-st-<?= e($r['status']) ?>"><?= e($statuses[$r['status']] ?? $r['status']) ?></span></td>
                <td>
                    <div class="act-btns">
                        <?php if ($r['status'] === 'pending'): ?>
                            <form method="post">
                                <input type="hidden" name="action" value="mtg_res_status">
                                <input type="hidden" name="resolution_id" value="<?= (int)$r['id'] ?>">
                                <input type="hidden" name="status" value="done">
                                <input type="hidden" name="back" value="<?= e($self) ?>">
                                <button class="act-btn act-ok">✓ انجام شد</button>
                            </form>
                        <?php else: ?>
                            <form method="post">
                                <input type="hidden" name="action" value="mtg_res_status">
                                <input type="hidden" name="resolution_id" value="<?= (int)$r['id'] ?>">
                                <input type="hidden" name="status" value="pending">
                                <input type="hidden" name="back" value="<?= e($self) ?>">
                                <button class="act-btn act-warn">بازگشایی</button>
                            </form>
                        <?php endif; ?>
                        <a class="act-btn act-view" href="module_page.php?m=meetings&p=list&id=<?= (int)$r['meeting_id'] ?>">مشاهده</a>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <?php else: ?>
        <p class="muted" style="margin-bottom:16px">مصوبه‌ای به این شخص محول نشده است.</p>
    <?php endif; ?>

    <h4 style="margin:6px 0 8px">جلسات حضوریافته (<?= count($attended) ?>)</h4>
    <?php if ($attended): ?>
        <div class="mtg-chip-list">
            <?php foreach ($attended as $at): ?>
                <a class="mtg-chip mtg-chip-link" href="module_page.php?m=meetings&p=list&id=<?= (int)$at['id'] ?>">
                    <b><?= e($at['title']) ?></b>
                    <small><?= e(to_jalali($at['meeting_date'])) ?><?= !empty($at['role_title']) ? ' — ' . e($at['role_title']) : '' ?></small>
                </a>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p class="muted">در صورتجلسه‌ای به عنوان عضو ثبت نشده است.</p>
    <?php endif; ?>

    <div class="subform-foot" style="margin-top:14px">
        <a class="btn" href="module_page.php?m=meetings&p=new">+ صورتجلسه جدید</a>
        <a class="light" href="module_page.php?m=meetings&p=resolutions&assignee=<?= (int)$id ?>">همه مصوبات این شخص در لیست کامل ←</a>
    </div>
</details>
