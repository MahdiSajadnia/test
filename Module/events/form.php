<?php
/**
 * افزودن / ویرایش مناسبت: module_page.php?m=events&p=add  (ویرایش: &edit=ID)
 * اقدام POST: evt_save. هر مناسبت هرسال در همان تقویم انتخابی تکرار می‌شود (سال ثبت نمی‌شود).
 */
$edit_id = (int)($_GET['edit'] ?? 0);
$err = '';
$types = evt_types();

$form = ['title' => '', 'calendar_type' => 'jalali', 'event_month' => 1, 'event_day' => 1];

if ($edit_id) {
    $st = db()->prepare("SELECT * FROM `events` WHERE id = ?");
    $st->execute([$edit_id]);
    $row = $st->fetch();
    if (!$row) { echo '<p class="error">مناسبت پیدا نشد.</p>'; return; }
    $form = array_intersect_key($row, $form);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'evt_save') {
    $edit_id = (int)($_POST['event_id'] ?? 0);
    $form = [
        'title'         => mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($_POST['title'] ?? ''))), 0, 255),
        'calendar_type' => isset($types[$_POST['calendar_type'] ?? '']) ? $_POST['calendar_type'] : 'jalali',
        'event_month'   => max(1, min(12, (int)($_POST['event_month'] ?? 1))),
        'event_day'     => max(1, min(31, (int)($_POST['event_day'] ?? 1))),
    ];
    if ($form['title'] === '') {
        $err = 'عنوان مناسبت نمی‌تواند خالی باشد.';
    } elseif ($form['event_day'] > evt_max_day($form['calendar_type'], $form['event_month'])) {
        $err = 'این ماه بیشتر از ' . evt_max_day($form['calendar_type'], $form['event_month']) . ' روز ندارد.';
    } else {
        $now = date('Y-m-d H:i:s');
        if ($edit_id) {
            // با تغییر تاریخ، نشانه «ارسال شده» پاک می‌شود تا یادآوری تاریخ جدید ارسال شود
            db()->prepare("UPDATE `events` SET title=?, calendar_type=?, event_month=?, event_day=?, last_marker=NULL, updated_at=? WHERE id=?")
                ->execute([$form['title'], $form['calendar_type'], $form['event_month'], $form['event_day'], $now, $edit_id]);
            log_action('ویرایش مناسبت', log_pairs(['عنوان' => $form['title'], 'تقویم' => $form['calendar_type'], 'ماه' => $form['event_month'], 'روز' => $form['event_day']]));
        } else {
            db()->prepare("INSERT INTO `events` (title, calendar_type, event_month, event_day, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)")
                ->execute([$form['title'], $form['calendar_type'], $form['event_month'], $form['event_day'], me_id(), $now, $now]);
            log_action('ثبت مناسبت', log_pairs(['عنوان' => $form['title'], 'تقویم' => $form['calendar_type'], 'ماه' => $form['event_month'], 'روز' => $form['event_day']]));
        }
        header('Location: module_page.php?m=events&p=list&saved=1');
        exit;
    }
}

$names = [];
foreach ($types as $k => $l) $names[$k] = evt_months($k);
?>
<div class="head">
    <h2><?= $edit_id ? 'ویرایش مناسبت' : 'افزودن مناسبت' ?></h2>
    <a class="btn" href="module_page.php?m=events&p=list">← لیست مناسبت‌ها</a>
</div>
<div class="box stack wide">
    <?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>
    <form method="post">
        <input type="hidden" name="action" value="evt_save">
        <input type="hidden" name="event_id" value="<?= (int)$edit_id ?>">

        <label>عنوان مناسبت *</label>
        <input type="text" name="title" value="<?= e($form['title']) ?>" required maxlength="255">

        <label>نوع تقویم *</label>
        <select name="calendar_type" id="ev_type">
            <?php foreach ($types as $k => $l): ?><option value="<?= e($k) ?>" <?= $form['calendar_type'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
        </select>
        <span class="hint">تاریخ قمری با الگوریتم محاسباتی تخمین زده می‌شود و ممکن است با اعلام رسمی رؤیت هلال ۱ روز اختلاف داشته باشد.</span>

        <label>تاریخ مناسبت *</label>
        <div style="display:flex;gap:8px">
            <select name="event_day">
                <?php for ($d = 1; $d <= 31; $d++): ?><option value="<?= $d ?>" <?= (int)$form['event_day'] === $d ? 'selected' : '' ?>>روز <?= $d ?></option><?php endfor; ?>
            </select>
            <select name="event_month" id="ev_month"></select>
        </div>
        <span class="hint">این مناسبت هرسال (در همان تقویم انتخابی) خودکار تکرار می‌شود.</span>

        <button class="btn"><?= $edit_id ? 'به‌روزرسانی مناسبت' : 'ذخیره مناسبت' ?></button>
    </form>
    <?php if (is_admin()): ?><p class="hint">روزهای یادآوری، مقصد ارسال و قالب پیام برای همه مناسبت‌ها یکسان است: <a href="settings.php?tab=events">تنظیمات مناسبت‌ها</a></p><?php endif; ?>
</div>
<script>
// گزینه‌های ماه بر اساس نوع تقویم (نام ماه + شماره)
(function () {
    var NAMES = <?= json_encode($names, JSON_UNESCAPED_UNICODE) ?>;
    var type = document.getElementById('ev_type'), month = document.getElementById('ev_month');
    function fill(t, sel) {
        month.innerHTML = '';
        NAMES[t].forEach(function (n, i) {
            var o = document.createElement('option');
            o.value = i + 1; o.textContent = n + ' - ' + (i + 1);
            if (i + 1 === sel) o.selected = true;
            month.appendChild(o);
        });
    }
    fill(type.value, <?= (int)$form['event_month'] ?>);
    type.addEventListener('change', function () { fill(this.value, 1); });
})();
</script>
