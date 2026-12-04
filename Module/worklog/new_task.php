<?php
/**
 * ثبت / ویرایش وظیفه جدید (اختصاصی هر کاربر) — module_page.php?m=worklog&p=new_task
 * فقط ۳ فیلد: عنوان، مهلت (حداکثر تاریخ انجام) و وضعیت
 */
$uid      = me_id();
$statuses = wl_task_statuses();

$edit_id = (int)($_GET['edit'] ?? ($_POST['edit_id'] ?? 0));
$cur     = null;
if ($edit_id > 0) {
    $st = db()->prepare("SELECT * FROM work_tasks WHERE id = ? AND user_id = ?");
    $st->execute([$edit_id, $uid]);
    $cur = $st->fetch();
    if (!$cur) {
        http_response_code(404);
        echo '<p class="error">وظیفه‌ی مورد نظر پیدا نشد یا به حساب کاربری شما تعلق ندارد.</p><p><a class="btn light" href="module_page.php?m=worklog&p=tasks">بازگشت به لیست وظایف</a></p>';
        return;
    }
}

$d = $cur ? [
    'title'    => (string)$cur['title'],
    'due_date' => $cur['due_date'] ? to_jalali($cur['due_date']) : '',
    'status'   => (string)$cur['status'],
] : [
    'title'    => '',
    'due_date' => '',
    'status'   => 'pending',
];

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_task') {
    $d['title']    = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($_POST['title'] ?? ''))), 0, 250);
    $d['due_date'] = trim(fa_to_en((string)($_POST['due_date'] ?? '')));
    $d['status']   = isset($statuses[$_POST['status'] ?? '']) ? (string)$_POST['status'] : '';

    $gdue = null;
    if ($d['due_date'] !== '') {
        $gdue = parse_jalali($d['due_date']);
    }

    if ($d['title'] === '') {
        $err = 'عنوان وظیفه الزامی است.';
    } elseif ($d['due_date'] !== '' && $gdue === false) {
        $err = 'تاریخ مهلت (حداکثر تاریخ انجام) معتبر نیست (مثال: ' . to_jalali(date('Y-m-d', strtotime('+3 days'))) . ').';
    } elseif ($d['status'] === '') {
        $err = 'وضعیت وظیفه معتبر نیست.';
    } else {
        $completed_at = $d['status'] === 'done' ? ($cur && !empty($cur['completed_at']) ? $cur['completed_at'] : date('Y-m-d')) : null;
        if ($cur) {
            db()->prepare("UPDATE work_tasks SET title = ?, due_date = ?, status = ?, completed_at = ?, updated_at = NOW() WHERE id = ? AND user_id = ?")
                ->execute([$d['title'], $gdue, $d['status'], $completed_at, $edit_id, $uid]);
            log_action('ویرایش وظیفه', log_pairs([
                'عنوان' => $d['title'],
                'مهلت'  => $gdue ? to_jalali($gdue) : 'بدون مهلت',
                'وضعیت' => $statuses[$d['status']],
            ]));
            header('Location: module_page.php?m=worklog&p=tasks&updated=1');
            exit;
        } else {
            db()->prepare("INSERT INTO work_tasks (user_id, title, due_date, status, completed_at) VALUES (?, ?, ?, ?, ?)")
                ->execute([$uid, $d['title'], $gdue, $d['status'], $completed_at]);
            log_action('ثبت وظیفه جدید', log_pairs([
                'عنوان' => $d['title'],
                'مهلت'  => $gdue ? to_jalali($gdue) : 'بدون مهلت',
                'وضعیت' => $statuses[$d['status']],
            ]));
            if (!empty($_POST['save_next'])) {
                header('Location: module_page.php?m=worklog&p=new_task&saved=1');
                exit;
            }
            header('Location: module_page.php?m=worklog&p=tasks&saved=1');
            exit;
        }
    }
}
?>
<div class="head">
    <h2><?= $cur ? 'ویرایش وظیفه' : 'ثبت وظیفه جدید' ?></h2>
    <a class="btn light" href="module_page.php?m=worklog&p=tasks">لیست وظایف</a>
</div>

<?php if (!empty($_GET['saved'])): ?><p class="ok">وظیفه ثبت شد؛ می‌توانید مورد بعدی را اضافه کنید.</p><?php endif; ?>
<?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>

<form method="post" class="card stack" autocomplete="off">
    <input type="hidden" name="action" value="save_task">
    <?php if ($cur): ?><input type="hidden" name="edit_id" value="<?= (int)$cur['id'] ?>"><?php endif; ?>

    <div class="grid">
        <div class="full">
            <label>عنوان <span class="req">*</span></label>
            <input type="text" name="title" maxlength="250" required autofocus value="<?= e($d['title']) ?>" placeholder="مثلا: تماس با خیر محترم برای پیگیری تعهد ماهانه">
        </div>
        <div>
            <label>مهلت (حداکثر تاریخ انجام)</label>
            <input type="text" name="due_date" inputmode="numeric" maxlength="10" value="<?= e($d['due_date']) ?>" placeholder="مثلا <?= e(to_jalali(date('Y-m-d', strtotime('+3 days')))) ?>">
            <span class="hint">اختیاری — به شمسی وارد کنید؛ وظایف با مهلت نزدیک‌تر اولویت بالاتری در داشبورد دارند.</span>
        </div>
        <div>
            <label>وضعیت <span class="req">*</span></label>
            <select name="status">
                <?php foreach ($statuses as $k => $v): ?>
                    <option value="<?= e($k) ?>" <?= $d['status'] === $k ? 'selected' : '' ?>><?= e($v) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <div class="form-actions">
        <button class="btn"><?= $cur ? 'ذخیره تغییرات' : 'ثبت وظیفه' ?></button>
        <?php if (!$cur): ?>
            <button type="submit" name="save_next" value="1" class="light">ذخیره و ثبت وظیفه بعدی</button>
        <?php endif; ?>
        <a class="light" href="module_page.php?m=worklog&p=tasks">بازگشت به لیست وظایف</a>
    </div>
</form>
