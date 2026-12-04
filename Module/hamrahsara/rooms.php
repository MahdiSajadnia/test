<?php
/**
 * «اتاق‌ها و ثبت اقامت» — نمای ساختمان (فقط نمایش)، سپس فرم ثبت اقامت که همیشه باز است.
 * تحویل‌گیرنده = شخصی از بانک اطلاعات (هسته)، با همان کادر «انتخاب شخص / + شخص جدید» ماژول‌های دیگر.
 * تخلیه/ویرایش/حذف در تب «تاریخچه» است. فقط مدیر و مسئولان همراه‌سرا می‌توانند ثبت کنند.
 */
$hs_sa = !empty($hs_standalone);
$base = $hs_sa ? 'hamrahsara' : 'module_page.php?m=hamrahsara&p=rooms';
$sep = strpos($base, '?') === false ? '?' : '&';
$can = hs_can_write();
$err = ''; $form = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'hs_in') {
    $form = $_POST;
    list($ok, $msg) = hs_checkin($_POST);
    if ($ok) { header('Location: ' . $base . $sep . 'done=' . urlencode($msg)); exit; }
    $err = $msg;
}
$stats = hs_stats();
$rooms = hs_rooms_by_floor($stats);
$free = $can ? hs_free_rooms() : [];
$pid = (int)($form['person_id'] ?? 0);
$pname = ($pid && ($pp = hs_person($pid))) ? $pp[1] : '';
?>
<?php if (!$hs_sa): ?><div class="head"><h2>اتاق‌ها و ثبت اقامت</h2><span><a class="btn" href="module_page.php?m=hamrahsara&p=list">تاریخچه اقامت‌ها</a></span></div><?php endif; ?>
<?php if (!empty($_GET['done'])): ?><p class="ok"><?= e($_GET['done']) ?></p><?php endif; ?>
<?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>

<?php if (!$stats): ?>
<div class="card">هنوز ساختمانی تعریف نشده است. (تنظیمات ← ماژول‌ها ← همراه‌سرا)</div>
<?php else: ?>

<?php if (!$can): ?>
<p class="muted">این بخش برای شما فقط مشاهده است؛ ثبت و تخلیه‌ی اقامت را مدیر و مسئولان همراه‌سرا انجام می‌دهند.</p>
<?php endif; ?>

<div class="hs-sites">
<?php foreach ($stats as $sid => $s): $pc = $s['total'] ? round($s['busy'] * 100 / $s['total']) : 0; $fl = $rooms[$sid] ?? []; ?>
<div class="card hs-site" id="s<?= (int)$sid ?>">
    <h3><?= e($s['name']) ?><span><?= hs_fa($s['busy']) ?> از <?= hs_fa($s['total']) ?> پر · <?= hs_fa($pc) ?>٪ · <?= hs_fa($s['persons']) ?> نفر</span></h3>
    <div class="hs-meter"><i style="width:<?= $pc ?>%"></i></div>
    <?= hs_facade($sid, $s['name'], $fl, $s['busy'], $s['total']) ?>
</div>
<?php endforeach; ?>
</div>
<?php if ($can): ?>
<?php if ($err): ?><script>window.addEventListener('DOMContentLoaded',function(){var f=document.getElementById('hs-new');if(f)f.scrollIntoView()})</script><?php endif; ?>
<div class="card" id="hs-new">
    <h3 style="margin-top:0">ثبت اقامت جدید</h3>
    <?php if (!$free): ?>
        <p class="muted">همه‌ی واحدها پر هستند.</p>
    <?php else: ?>
    <form method="post" class="stack">
        <input type="hidden" name="action" value="hs_in">
        <label>واحد *</label>
        <select name="room_id" required>
            <option value="">— انتخاب واحد خالی —</option>
            <?php foreach ($free as $sid => $g): ?>
            <optgroup label="<?= e($g['name']) ?>">
                <?php foreach ($g['rooms'] as $r): $lab = hs_room_label($r); ?>
                <option value="<?= (int)$r['id'] ?>" <?= (int)($form['room_id'] ?? 0) === (int)$r['id'] ? 'selected' : '' ?>>طبقه <?= hs_fa($r['floor']) ?> — <?= e($lab) ?><?= $lab !== (string)$r['number'] ? ' (' . e($r['number']) . ')' : '' ?></option>
                <?php endforeach; ?>
            </optgroup>
            <?php endforeach; ?>
        </select>
        <?php person_picker($pid, $pname, 'تحویل‌گیرنده (از بانک اطلاعات)', 'hs'); ?>
        <label>موبایل *</label><input type="text" name="phone" id="hs_phone" required inputmode="numeric" placeholder="09123456789" value="<?= e($form['phone'] ?? '') ?>">
        <label>نام بیمار</label><input type="text" name="patient_name" value="<?= e($form['patient_name'] ?? '') ?>">
        <label>تعداد نفرات</label><input type="text" name="persons" inputmode="numeric" value="<?= e($form['persons'] ?? '1') ?>">
        <label>توضیحات</label><textarea name="note" rows="2" data-ai="text"><?= e($form['note'] ?? '') ?></textarea>
        <button class="btn">ثبت اقامت</button>
    </form>
    <script>
    // با انتخاب تحویل‌گیرنده، موبایل او (اگر در پرونده‌اش هست و کادر خالی است) خودکار پر می‌شود
    document.getElementById('hs_q').addEventListener('person-picked', function (e) {
        var p = document.getElementById('hs_phone');
        if (p && !p.value && e.detail && e.detail.phone) p.value = e.detail.phone;
    });
    </script>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php endif; ?>
