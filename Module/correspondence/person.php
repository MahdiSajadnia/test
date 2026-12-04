<?php
/**
 * کارت «مکاتبات» داخل پرونده هر شخص: نامه‌هایی که برای این شخص ثبت شده.
 * هر نامه «خارجه» (با دانلود Word) یا «وارده» است و می‌تواند توضیحات و فایل‌های پیوست داشته باشد (دانلود: ?corr_file=ID).
 * این‌جا همه کارها انجام می‌شود: دانلود A4/A5 (فایل Word در لحظه ساخته می‌شود و جایی ذخیره نمی‌ماند) ، ویرایش ، حذف.
 * (بخش‌های ماژول قبل از چاپ صفحه اجرا می‌شوند؛ پس این فایل می‌تواند ریدایرکت کند یا فایل بفرستد.)
 * متغیرهای در دسترس: $id (شناسه شخص) ، $p (اطلاعات شخص)
 */
$sizes = corr_sizes();
$self  = 'person.php?id=' . (int)$id;
$msg   = '';
$err   = '';

// ---------- دانلود (?corr_dl=ID&s=a4|a5): فایل Word از روی اطلاعات نامه در لحظه ساخته و فرستاده می‌شود ----------
// فقط نامه‌ای که برای همین شخص است؛ هیچ فایلی روی سرور ذخیره نمی‌شود.
if (isset($_GET['corr_dl'])) {
    $s = $_GET['s'] ?? '';
    $L = isset($sizes[$s]) ? corr_load((int)$_GET['corr_dl'], (int)$id) : null;
    if (!$L) {
        http_response_code(404);
        die('نامه پیدا نشد.');
    }
    $err = corr_send_docx($L, $s);                      // موفق باشد همین‌جا تمام می‌شود
    http_response_code(500);
    die(e($err));
}

// ---------- دانلود پیوست (?corr_file=ID) ----------
if (isset($_GET['corr_file'])) corr_send_file((int)$_GET['corr_file'], (int)$id);       // موفق باشد همین‌جا تمام می‌شود

// ---------- حذف (POST) ----------
$act = $_POST['action'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $act === 'corr_delete') {
    $lid = (int)($_POST['letter_id'] ?? 0);
    $st  = db()->prepare("SELECT * FROM correspondence WHERE id = ? AND person_id = ?");
    $st->execute([$lid, (int)$id]);
    if ($L = $st->fetch()) {
        corr_purge_legacy($L);                            // فایل قدیمیِ ذخیره‌شده (اگر بود) از دیسک پاک می‌شود
        $gone = corr_files_purge($lid);                   // پیوست‌ها هم از دیسک پاک می‌شوند
        db()->prepare("DELETE FROM correspondence WHERE id = ?")->execute([$lid]);
        log_action('حذف نامه ' . corr_dir($L['direction'] ?? ''), 'طرف مقابل: ' . person_name($p) . ' | شماره: ' . ($L['letter_no'] ?: '-') . ' | تاریخ: ' . to_jalali($L['letter_date'])
            . ' | موضوع: ' . $L['subject'] . ($gone ? ' | پیوست‌های حذف‌شده: ' . implode('، ', $gone) : ''));
        header('Location: ' . $self . '&corr_deleted=1#mod-correspondence');
        exit;
    }
}
if (isset($_GET['corr_deleted'])) $msg = 'نامه حذف شد.';
if (isset($_GET['corr_saved']))   $msg = 'نامه ثبت شد. (برای نامه‌ی خارجه، فایل Word با دکمه «دانلود» در لحظه ساخته می‌شود.)';
$saved = (int)($_GET['corr_saved'] ?? 0);

$st = db()->prepare("SELECT * FROM correspondence WHERE person_id = ? ORDER BY letter_date DESC, id DESC");
$st->execute([$id]);
$letters = $st->fetchAll();
$lfiles = [];                                          // پیوست‌ها به تفکیک نامه
if ($letters) {
    $ids = implode(',', array_map('intval', array_column($letters, 'id')));
    foreach (db()->query("SELECT * FROM correspondence_files WHERE letter_id IN ($ids) ORDER BY id")->fetchAll() as $cf) $lfiles[(int)$cf['letter_id']][] = $cf;
}
foreach ($letters as $l) corr_purge_legacy($l);       // فایل‌های Word قدیمیِ ذخیره‌شده (نسخه‌های قبل) پاک می‌شوند
// فرم «نامه جدید» همین‌جا درون پرونده (همان کد صفحه‌ی «نامه جدید»؛ گیرنده = همین شخص). ثبت موفق به همین کارت برمی‌گردد.
$new_html = render_file(__DIR__ . '/new.php', ['inline_person_id' => (int)$id]);
$new_open = ($_SERVER['REQUEST_METHOD'] === 'POST' && $act === 'corr_save');     // خطای فرم: باز بماند
$open = ($msg !== '' || $err !== '' || $act === 'corr_delete' || $new_open);
?>
<details class="card fold" id="mod-correspondence" <?= $open ? 'open' : '' ?>>
    <summary><h3>مکاتبات (<?= count($letters) ?>)</h3></summary>

    <?php if ($msg): ?><p class="ok"><?= e($msg) ?></p><?php endif; ?>
    <?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>

    <?php if ($letters): ?>
    <div class="wrap">
        <table>
            <tr><th>نوع</th><th>شماره</th><th>تاریخ</th><th>موضوع</th><th>توضیحات / پیوست</th><th>دانلود Word</th><th>عملیات</th></tr>
            <?php foreach ($letters as $l): ?>
            <tr<?= $saved === (int)$l['id'] ? ' style="background:var(--c-tint)"' : '' ?>>
                <td style="white-space:nowrap"><?= (corr_dir($l['direction'] ?? '') === CORR_IN) ? '<b style="color:#047857">وارده</b>' : '<b style="color:var(--c-primary)">خارجه</b>' ?></td>
                <td style="white-space:nowrap"><?= e($l['letter_no']) ?></td>
                <td style="white-space:nowrap"><?= e(to_jalali($l['letter_date'])) ?></td>
                <td><?= e($l['subject']) ?></td>
                <td>
                    <?php if (trim((string)($l['description'] ?? '')) !== ''): ?><div class="muted"><?= nl2br(e($l['description'])) ?></div><?php endif; ?>
                    <?php foreach (($lfiles[(int)$l['id']] ?? []) as $cf): ?>
                        <div><a href="<?= e($self) ?>&corr_file=<?= (int)$cf['id'] ?>&dl=1"><?= e(file_icon($cf['ext'])) ?> <?= e($cf['original_name']) ?></a> <span class="muted">(<?= e(file_size_text($cf['size'])) ?>)</span></div>
                    <?php endforeach; ?>
                </td>
                <td>
                    <?php if (corr_dir($l['direction'] ?? '') === CORR_OUT): ?>
                    <div class="act-btns">
                        <?php foreach ($sizes as $key => $sz): ?>
                            <a class="act-btn act-dl" href="<?= e($self) ?>&corr_dl=<?= (int)$l['id'] ?>&s=<?= $key ?>">⬇ <?= e($sz['label']) ?></a>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?><span class="muted">—</span><?php endif; ?>
                </td>
                <td>
                    <div class="act-btns">
                        <a class="act-btn act-edit" href="module_page.php?m=correspondence&p=new&edit=<?= (int)$l['id'] ?>">ویرایش</a>
                        <form method="post" onsubmit="return confirm('این نامه حذف شود؟')">
                            <input type="hidden" name="action" value="corr_delete"><input type="hidden" name="letter_id" value="<?= (int)$l['id'] ?>">
                            <button class="act-btn act-del del">حذف</button>
                        </form>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <?php else: ?>
        <p class="muted">هنوز نامه‌ای برای این شخص ثبت نشده است.</p>
    <?php endif; ?>

    <!-- فرم تاشو تا فهرست نامه‌ها شلوغ نشود -->
    <details class="subform-box" id="corr-new" <?= ($new_open || !$letters) ? 'open' : '' ?>>
        <summary>+ ثبت نامه جدید</summary>
        <?= $new_html ?>
    </details>
</details>
