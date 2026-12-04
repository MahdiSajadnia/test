<?php
/**
 * فرم سبک و سریع ایجاد / ویرایش برنامه راهبردی — module_page.php?m=strategic_plan&p=add (&edit=ID)
 */
$pdo    = db();
$ptypes = stp_period_types();
$smap   = stp_statuses();

$edit_id = (int)($_GET['edit'] ?? 0);
$err     = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'stp_delete') {
    $del_id = (int)($_POST['plan_id'] ?? 0);
    $st = $pdo->prepare("SELECT * FROM stp_plans WHERE id = ?");
    $st->execute([$del_id]);
    if ($row = $st->fetch()) {
        fl_purge('stp_files', $del_id);
        $pdo->prepare("DELETE FROM stp_plans WHERE id = ?")->execute([$del_id]);
        log_action('حذف برنامه راهبردی', log_pairs(['عنوان' => $row['title'], 'دوره' => $row['period_label']]));
    }
    header('Location: module_page.php?m=strategic_plan&p=list&deleted=1');
    exit;
}

$blank = [
    'period_type'  => 'annual',
    'period_label' => '',
    'title'        => '',
    'start_date'   => '',
    'end_date'     => '',
    'status'       => 'active',
    'vision'       => '',
    'mission'      => '',
    'values_text'  => '',
    'summary'      => '',
];
$swot = ['strengths' => '', 'weaknesses' => '', 'opportunities' => '', 'threats' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'stp_save') {
    $edit_id = (int)($_POST['plan_id'] ?? 0);
    $form = [
        'period_type'  => (string)($_POST['period_type'] ?? 'annual'),
        'period_label' => mb_substr(trim((string)($_POST['period_label'] ?? '')), 0, 100),
        'title'        => mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($_POST['title'] ?? ''))), 0, 200),
        'start_date'   => trim((string)($_POST['start_date'] ?? '')),
        'end_date'     => trim((string)($_POST['end_date'] ?? '')),
        'status'       => (string)($_POST['status'] ?? 'active'),
        'vision'       => trim(str_replace("\r", '', (string)($_POST['vision'] ?? ''))),
        'mission'      => trim(str_replace("\r", '', (string)($_POST['mission'] ?? ''))),
        'values_text'  => trim(str_replace("\r", '', (string)($_POST['values_text'] ?? ''))),
        'summary'      => trim(str_replace("\r", '', (string)($_POST['summary'] ?? ''))),
    ];
    foreach ($swot as $k => $v) {
        $swot[$k] = trim(str_replace("\r", '', (string)($_POST['swot_' . $k] ?? '')));
    }

    if (!isset($ptypes[$form['period_type']])) $form['period_type'] = 'annual';
    if (!isset($smap[$form['status']]))       $form['status'] = 'active';

    $sd = $form['start_date'] === '' ? null : parse_jalali($form['start_date']);
    $ed = $form['end_date'] === ''   ? null : parse_jalali($form['end_date']);
    $upl = fl_uploaded_list('files');

    if ($form['period_label'] === '')   $err = 'برچسب بازه زمانی را وارد کنید (مثلا ۱۴۰۵).';
    elseif ($form['title'] === '')      $err = 'عنوان برنامه راهبردی را وارد کنید.';
    elseif ($sd === false)              $err = 'تاریخ شروع بازه معتبر نیست.';
    elseif ($ed === false)              $err = 'تاریخ پایان بازه معتبر نیست.';
    elseif ($sd && $ed && $ed < $sd)    $err = 'تاریخ پایان نمی‌تواند قبل از تاریخ شروع باشد.';
    else                                $err = fl_check($upl);

    if ($err === '') {
        $swot_json = json_encode($swot, JSON_UNESCAPED_UNICODE);
        if ($edit_id > 0) {
            $pdo->prepare("UPDATE stp_plans SET period_type=?, period_label=?, title=?, start_date=?, end_date=?, status=?, vision=?, mission=?, values_text=?, swot_json=?, summary=? WHERE id=?")
                ->execute([$form['period_type'], $form['period_label'], $form['title'], $sd, $ed, $form['status'], $form['vision'], $form['mission'], $form['values_text'], $swot_json, $form['summary'], $edit_id]);
            $pid = $edit_id;
        } else {
            $pdo->prepare("INSERT INTO stp_plans (period_type, period_label, title, start_date, end_date, status, vision, mission, values_text, swot_json, summary, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)")
                ->execute([$form['period_type'], $form['period_label'], $form['title'], $sd, $ed, $form['status'], $form['vision'], $form['mission'], $form['values_text'], $swot_json, $form['summary'], me_id()]);
            $pid = (int)$pdo->lastInsertId();
        }
        if ($edit_id > 0) {
            foreach ((array)($_POST['remove_files'] ?? []) as $fid) fl_delete('stp_files', $pid, (int)$fid);
        }
        fl_store('stp_files', $pid, $upl, []);
        header('Location: module_page.php?m=strategic_plan&p=view&id=' . $pid . '&saved=1');
        exit;
    }
} else {
    $form = $blank;
    if ($edit_id > 0) {
        $st = $pdo->prepare("SELECT * FROM stp_plans WHERE id = ?");
        $st->execute([$edit_id]);
        if ($row = $st->fetch()) {
            $row['start_date'] = to_jalali($row['start_date']);
            $row['end_date']   = to_jalali($row['end_date']);
            $form = array_intersect_key($row, $blank);
            $swot = stp_swot_decode($row['swot_json'] ?? '');
        } else {
            $edit_id = 0;
        }
    }
}
$old_files = $edit_id > 0 ? fl_list('stp_files', $edit_id) : [];
?>
<div class="head">
    <h2><?= $edit_id ? 'ویرایش برنامه راهبردی' : 'برنامه راهبردی جدید' ?></h2>
    <a class="light" style="width:auto" href="module_page.php?m=strategic_plan&p=list">← بازگشت</a>
</div>

<div class="card">
    <?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>
    <form method="post" class="stack" enctype="multipart/form-data">
        <input type="hidden" name="action" value="stp_save">
        <input type="hidden" name="plan_id" value="<?= $edit_id ?>">

        <div class="grid">
            <div class="full">
                <label>عنوان برنامه راهبردی <span class="req">*</span></label>
                <input type="text" name="title" maxlength="200" value="<?= e($form['title']) ?>" placeholder="مثلا برنامه سالیانه ۱۴۰۵ مجمع خیرین سلامت" required>
            </div>
            <div>
                <label>بازه زمانی <span class="req">*</span></label>
                <input type="text" name="period_label" maxlength="100" value="<?= e($form['period_label']) ?>" placeholder="مثلا ۱۴۰۵" required>
            </div>
            <div>
                <label>نوع دوره</label>
                <select name="period_type">
                    <?php foreach ($ptypes as $k => $v): ?>
                        <option value="<?= e($k) ?>" <?= $form['period_type'] === $k ? 'selected' : '' ?>><?= e($v) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>وضعیت</label>
                <select name="status">
                    <?php foreach ($smap as $k => $v): ?>
                        <option value="<?= e($k) ?>" <?= $form['status'] === $k ? 'selected' : '' ?>><?= e($v) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>تاریخ شروع (شمسی)</label>
                <input type="text" name="start_date" value="<?= e($form['start_date']) ?>" placeholder="1405/01/01">
            </div>
            <div>
                <label>تاریخ پایان (شمسی)</label>
                <input type="text" name="end_date" value="<?= e($form['end_date']) ?>" placeholder="1405/12/29">
            </div>
            <div class="full">
                <label>خلاصه برنامه</label>
                <textarea name="summary" rows="2" data-ai="text"><?= e($form['summary']) ?></textarea>
            </div>
        </div>

        <details <?= ($edit_id && ($form['vision'] || $form['mission'] || implode('', $swot) || $old_files)) ? 'open' : '' ?>>
            <summary style="cursor:pointer;font-weight:700;color:var(--c-primary-dark)">چشم‌انداز، تحلیل SWOT و پیوست‌های بالادستی (اختیاری)</summary>
            <div class="stack" style="margin-top:10px">
                <div class="grid">
                    <div><label>چشم‌انداز</label><textarea name="vision" rows="2" data-ai="text"><?= e($form['vision']) ?></textarea></div>
                    <div><label>مأموریت</label><textarea name="mission" rows="2" data-ai="text"><?= e($form['mission']) ?></textarea></div>
                    <div class="full"><label>ارزش‌های محوری</label><textarea name="values_text" rows="2"><?= e($form['values_text']) ?></textarea></div>
                </div>
                <div class="stp-swot">
                    <div class="stp-box"><label>نقاط قوت (S)</label><textarea name="swot_strengths" rows="2"><?= e($swot['strengths']) ?></textarea></div>
                    <div class="stp-box"><label>نقاط ضعف (W)</label><textarea name="swot_weaknesses" rows="2"><?= e($swot['weaknesses']) ?></textarea></div>
                    <div class="stp-box"><label>فرصت‌ها (O)</label><textarea name="swot_opportunities" rows="2"><?= e($swot['opportunities']) ?></textarea></div>
                    <div class="stp-box"><label>تهدیدها (T)</label><textarea name="swot_threats" rows="2"><?= e($swot['threats']) ?></textarea></div>
                </div>
                <div>
                    <label>فایل‌های پیوست</label>
                    <?php foreach ($old_files as $of): ?>
                        <div style="display:flex;gap:8px;align-items:center;margin-bottom:6px;flex-wrap:wrap">
                            <a href="api/module_file.php?t=stp_files&id=<?= (int)$of['id'] ?>&dl=1"><b><?= e($of['title']) ?></b></a>
                            <label style="font-weight:normal;display:inline-flex;gap:4px;align-items:center;margin:0"><input type="checkbox" name="remove_files[]" value="<?= (int)$of['id'] ?>" style="width:auto"> حذف</label>
                        </div>
                    <?php endforeach; ?>
                    <input type="file" name="files[]" multiple accept="<?= e('.' . implode(',.', file_allowed_exts())) ?>">
                </div>
            </div>
        </details>

        <button class="btn"><?= $edit_id ? 'ذخیره تغییرات' : 'ایجاد برنامه و ثبت مستندات' ?></button>
    </form>

    <?php if ($edit_id): ?>
    <form method="post" style="margin-top:10px" onsubmit="return confirm('این برنامه راهبردی حذف شود؟')">
        <input type="hidden" name="action" value="stp_delete">
        <input type="hidden" name="plan_id" value="<?= $edit_id ?>">
        <button class="del" style="width:100%;padding:9px">حذف برنامه</button>
    </form>
    <?php endif; ?>
</div>
