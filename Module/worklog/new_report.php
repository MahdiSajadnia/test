<?php
/**
 * ثبت / ویرایش گزارش فعالیت (اختصاصی هر کاربر) — module_page.php?m=worklog&p=new_report
 * فیلدها: عنوان، تاریخ فعالیت (پیش‌فرض روز جاری)، محل انجام (دفتر / خارج دفتر)، تایم کاری (داخل / خارج)، نتیجه، توضیحات
 */
$uid   = me_id();
$locs  = wl_locations();
$times = wl_work_times();

$edit_id = (int)($_GET['edit'] ?? ($_POST['edit_id'] ?? 0));
$cur     = null;
if ($edit_id > 0) {
    $st = db()->prepare("SELECT * FROM work_reports WHERE id = ? AND user_id = ?");
    $st->execute([$edit_id, $uid]);
    $cur = $st->fetch();
    if (!$cur) {
        http_response_code(404);
        echo '<p class="error">گزارش مورد نظر پیدا نشد یا به حساب کاربری شما تعلق ندارد.</p><p><a class="btn light" href="module_page.php?m=worklog&p=reports">بازگشت به لیست گزارش‌های من</a></p>';
        return;
    }
}

$today_fa = to_jalali(date('Y-m-d'));
$d = $cur ? [
    'title'         => (string)$cur['title'],
    'activity_date' => to_jalali($cur['activity_date']),
    'location_type' => (string)$cur['location_type'],
    'work_time'     => (string)$cur['work_time'],
    'result'        => (string)($cur['result'] ?? ''),
    'description'   => (string)($cur['description'] ?? ''),
] : [
    'title'         => '',
    'activity_date' => $today_fa,
    'location_type' => 'office',
    'work_time'     => 'in_hours',
    'result'        => '',
    'description'   => '',
];

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_report') {
    $d['title']         = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($_POST['title'] ?? ''))), 0, 250);
    $d['activity_date'] = trim(fa_to_en((string)($_POST['activity_date'] ?? '')));
    $d['location_type'] = isset($locs[$_POST['location_type'] ?? '']) ? (string)$_POST['location_type'] : '';
    $d['work_time']     = isset($times[$_POST['work_time'] ?? '']) ? (string)$_POST['work_time'] : '';
    $d['result']        = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($_POST['result'] ?? ''))), 0, 500);
    $d['description']   = trim(str_replace("\r", '', (string)($_POST['description'] ?? '')));

    $gdate = $d['activity_date'] !== '' ? parse_jalali($d['activity_date']) : false;

    if ($d['title'] === '') {
        $err = 'عنوان گزارش الزامی است.';
    } elseif ($gdate === false) {
        $err = 'تاریخ فعالیت معتبر نیست (مثال: ' . $today_fa . ').';
    } elseif ($d['location_type'] === '') {
        $err = 'محل انجام را انتخاب کنید.';
    } elseif ($d['work_time'] === '') {
        $err = 'وضعیت تایم کاری را انتخاب کنید.';
    } else {
        if ($cur) {
            db()->prepare("UPDATE work_reports SET title = ?, activity_date = ?, location_type = ?, work_time = ?, result = ?, description = ?, updated_at = NOW() WHERE id = ? AND user_id = ?")
                ->execute([$d['title'], $gdate, $d['location_type'], $d['work_time'], $d['result'], $d['description'], $edit_id, $uid]);
            log_action('ویرایش گزارش فعالیت', log_pairs([
                'عنوان' => $d['title'],
                'تاریخ' => to_jalali($gdate),
                'محل'   => $locs[$d['location_type']],
                'تایم'  => $times[$d['work_time']],
            ]));
            header('Location: module_page.php?m=worklog&p=reports&updated=1');
            exit;
        } else {
            db()->prepare("INSERT INTO work_reports (user_id, title, activity_date, location_type, work_time, result, description) VALUES (?, ?, ?, ?, ?, ?, ?)")
                ->execute([$uid, $d['title'], $gdate, $d['location_type'], $d['work_time'], $d['result'], $d['description']]);
            log_action('ثبت گزارش فعالیت', log_pairs([
                'عنوان' => $d['title'],
                'تاریخ' => to_jalali($gdate),
                'محل'   => $locs[$d['location_type']],
                'تایم'  => $times[$d['work_time']],
            ]));
            if (!empty($_POST['save_next'])) {
                header('Location: module_page.php?m=worklog&p=new_report&saved=1');
                exit;
            }
            header('Location: module_page.php?m=worklog&p=reports&saved=1');
            exit;
        }
    }
}
?>
<div class="head">
    <h2><?= $cur ? 'ویرایش گزارش فعالیت' : 'ثبت گزارش جدید' ?></h2>
    <a class="btn light" href="module_page.php?m=worklog&p=reports">لیست گزارش‌های من</a>
</div>

<?php if (!empty($_GET['saved'])): ?><p class="ok">گزارش فعالیت ثبت شد؛ می‌توانید گزارش بعدی را بنویسید.</p><?php endif; ?>
<?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>

<form method="post" class="card stack" autocomplete="off">
    <input type="hidden" name="action" value="save_report">
    <?php if ($cur): ?><input type="hidden" name="edit_id" value="<?= (int)$cur['id'] ?>"><?php endif; ?>

    <div class="grid">
        <div>
            <label>عنوان <span class="req">*</span></label>
            <input type="text" name="title" maxlength="250" required autofocus value="<?= e($d['title']) ?>" placeholder="مثلا: پیگیری تامین ویلچر یا جلسه هماهنگی خیرین">
        </div>
        <div>
            <label>تاریخ فعالیت <span class="req">*</span></label>
            <input type="text" name="activity_date" inputmode="numeric" maxlength="10" required value="<?= e($d['activity_date']) ?>" placeholder="<?= e($today_fa) ?>">
            <span class="hint">پیش‌فرض: روز جاری (<?= e($today_fa) ?>)</span>
        </div>

        <div>
            <label>محل انجام <span class="req">*</span></label>
            <div class="wl-seg">
                <?php foreach ($locs as $k => $lbl): ?>
                <label class="wl-seg-opt">
                    <input type="radio" name="location_type" value="<?= e($k) ?>" <?= $d['location_type'] === $k ? 'checked' : '' ?>>
                    <span><?= e($lbl) ?></span>
                </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div>
            <label>زمان انجام (تایم کاری) <span class="req">*</span></label>
            <div class="wl-seg">
                <?php foreach ($times as $k => $lbl): ?>
                <label class="wl-seg-opt">
                    <input type="radio" name="work_time" value="<?= e($k) ?>" <?= $d['work_time'] === $k ? 'checked' : '' ?>>
                    <span><?= e($lbl) ?></span>
                </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="full">
            <label>نتیجه</label>
            <input type="text" name="result" maxlength="500" data-ai="text" value="<?= e($d['result']) ?>" placeholder="خلاصه نتیجه یا دستاورد این فعالیت...">
        </div>

        <div class="full">
            <label>توضیحات</label>
            <textarea name="description" rows="4" data-ai="text" placeholder="جزئیات کامل اقدام انجام‌شده..."><?= e($d['description']) ?></textarea>
        </div>
    </div>

    <div class="form-actions">
        <button class="btn"><?= $cur ? 'ذخیره تغییرات' : 'ثبت گزارش' ?></button>
        <?php if (!$cur): ?>
            <button type="submit" name="save_next" value="1" class="light">ذخیره و ثبت گزارش بعدی</button>
        <?php endif; ?>
        <a class="light" href="module_page.php?m=worklog&p=reports">بازگشت به لیست</a>
    </div>
</form>
