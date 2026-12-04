<?php
/**
 * آرشیو جلسات اتاق جلسات هوشمند — module_page.php?m=meeting_room&p=list
 */
$pdo = db();
mr_ensure_seed($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'mr_del_session') {
    $did = (int)($_POST['session_id'] ?? 0);
    $pdo->prepare("DELETE FROM mr_sessions WHERE id = ?")->execute([$did]);
    header('Location: module_page.php?m=meeting_room&p=list&deleted=1');
    exit;
}

$rows = $pdo->query("SELECT s.*,
    (SELECT COUNT(*) FROM mr_messages m WHERE m.session_id = s.id) AS msg_cnt,
    (SELECT COUNT(*) FROM mr_resolutions r WHERE r.session_id = s.id) AS res_cnt
    FROM mr_sessions s ORDER BY s.id DESC")->fetchAll();
$pmap = mr_phase_labels();
?>
<div class="head">
    <h2>لیست جلسات</h2>
    <a class="btn" href="module_page.php?m=meeting_room&p=room">+ افزودن جدید</a>
</div>

<?php if (isset($_GET['deleted'])): ?><p class="ok">جلسه حذف شد.</p><?php endif; ?>

<div class="card">
<?php if ($rows): ?>
    <div class="wrap">
        <table>
            <tr><th>#</th><th>موضوع جلسه</th><th>مرحله</th><th>دور / پیام / مصوبه</th><th>تاریخ</th><th>عملیات</th></tr>
            <?php foreach ($rows as $r): ?>
            <tr>
                <td><?= (int)$r['id'] ?></td>
                <td style="text-align:right">
                    <a href="module_page.php?m=meeting_room&p=room&id=<?= (int)$r['id'] ?>"><b><?= e($r['topic']) ?></b></a>
                    <?php if (!empty($r['exported_meeting_id'])): ?>
                        <div><a class="muted" style="font-size:11.5px" href="module_page.php?m=meetings&p=list&id=<?= (int)$r['exported_meeting_id'] ?>">صورتجلسه رسمی #<?= (int)$r['exported_meeting_id'] ?></a></div>
                    <?php endif; ?>
                </td>
                <td><span class="mr-pill"><?= e($pmap[$r['phase']] ?? $r['phase']) ?></span></td>
                <td>دور <?= (int)$r['current_round'] ?> | <?= (int)$r['msg_cnt'] ?> پیام | <?= (int)$r['res_cnt'] ?> مصوبه</td>
                <td><?= e(to_jalali(substr((string)$r['created_at'], 0, 10))) ?></td>
                <td>
                    <div class="act-btns">
                        <a class="act-btn act-view" href="module_page.php?m=meeting_room&p=room&id=<?= (int)$r['id'] ?>">ورود به اتاق</a>
                        <form method="post" style="margin:0" onsubmit="return confirm('این جلسه و پیام‌هایش حذف شود؟')">
                            <input type="hidden" name="action" value="mr_del_session">
                            <input type="hidden" name="session_id" value="<?= (int)$r['id'] ?>">
                            <button class="act-btn act-del">حذف</button>
                        </form>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
<?php else: ?>
    <p class="muted">هنوز جلسه‌ای در اتاق جلسات هوشمند برگزار نشده است.</p>
    <a class="btn" style="width:auto" href="module_page.php?m=meeting_room&p=room">+ شروع اولین جلسه هوشمند</a>
<?php endif; ?>
</div>
