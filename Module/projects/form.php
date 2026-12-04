<?php
/**
 * فرم سبک ثبت / ویرایش پروژه یا پویش — module_page.php?m=projects&p=add (&edit=ID)
 */
$pdo  = db();
$kmap = prj_kinds();
$smap = prj_statuses();
$pmap = prj_priorities();
$cats = prj_categories();
$unit = prj_unit();

$edit_id = (int)($_GET['edit'] ?? 0);
$err     = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'prj_delete') {
    $del_id = (int)($_POST['project_id'] ?? 0);
    $st = $pdo->prepare("SELECT * FROM projects_items WHERE id = ?");
    $st->execute([$del_id]);
    if ($row = $st->fetch()) {
        fl_purge('project_files', $del_id);
        $pdo->prepare("DELETE FROM projects_items WHERE id = ?")->execute([$del_id]);
        log_action('حذف پروژه/پویش', log_pairs(['کد' => $row['code'], 'عنوان' => $row['title']]));
    }
    header('Location: module_page.php?m=projects&p=list&deleted=1');
    exit;
}

$blank = [
    'code'                  => prj_next_code('project'),
    'kind'                  => 'project',
    'title'                 => '',
    'category'              => '',
    'status'                => 'active',
    'priority'              => 'medium',
    'start_date'            => '',
    'end_date'              => '',
    'actual_end_date'       => '',
    'budget_target'         => '0',
    'budget_raised'         => '0',
    'budget_spent'          => '0',
    'progress_pct'          => '0',
    'beneficiaries_target'  => '0',
    'beneficiaries_reached' => '0',
    'location'              => '',
    'strategic_goal_id'     => 0,
    'lead_person_id'        => 0,
    'summary'               => '',
    'outcomes'              => '',
    'lessons_learned'       => '',
];
$lead_name = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'prj_save') {
    $edit_id = (int)($_POST['project_id'] ?? 0);
    $form = [
        'code'                  => mb_substr(trim(fa_to_en((string)($_POST['code'] ?? ''))), 0, 40),
        'kind'                  => (string)($_POST['kind'] ?? 'project'),
        'title'                 => mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($_POST['title'] ?? ''))), 0, 220),
        'category'              => mb_substr(trim((string)($_POST['category'] ?? '')), 0, 100),
        'status'                => (string)($_POST['status'] ?? 'active'),
        'priority'              => (string)($_POST['priority'] ?? 'medium'),
        'start_date'            => trim((string)($_POST['start_date'] ?? '')),
        'end_date'              => trim((string)($_POST['end_date'] ?? '')),
        'actual_end_date'       => trim((string)($_POST['actual_end_date'] ?? '')),
        'budget_target'         => trim((string)($_POST['budget_target'] ?? '0')),
        'budget_raised'         => trim((string)($_POST['budget_raised'] ?? '0')),
        'budget_spent'          => trim((string)($_POST['budget_spent'] ?? '0')),
        'progress_pct'          => max(0, min(100, (int)fa_to_en((string)($_POST['progress_pct'] ?? '0')))),
        'beneficiaries_target'  => max(0, (int)fa_to_en((string)($_POST['beneficiaries_target'] ?? '0'))),
        'beneficiaries_reached' => max(0, (int)fa_to_en((string)($_POST['beneficiaries_reached'] ?? '0'))),
        'location'              => mb_substr(trim((string)($_POST['location'] ?? '')), 0, 180),
        'strategic_goal_id'     => (int)($_POST['strategic_goal_id'] ?? 0),
        'lead_person_id'        => (int)($_POST['person_id'] ?? 0),
        'summary'               => trim(str_replace("\r", '', (string)($_POST['summary'] ?? ''))),
        'outcomes'              => trim(str_replace("\r", '', (string)($_POST['outcomes'] ?? ''))),
        'lessons_learned'       => trim(str_replace("\r", '', (string)($_POST['lessons_learned'] ?? ''))),
    ];

    if (!isset($kmap[$form['kind']])) $form['kind'] = 'project';
    if (!isset($smap[$form['status']])) $form['status'] = 'active';
    if (!isset($pmap[$form['priority']])) $form['priority'] = 'medium';

    $bt = prj_money($form['budget_target']);
    $br = prj_money($form['budget_raised']);
    $bs = prj_money($form['budget_spent']);
    $sd = $form['start_date'] === '' ? null : parse_jalali($form['start_date']);
    $ed = $form['end_date'] === '' ? null : parse_jalali($form['end_date']);
    $ad = $form['actual_end_date'] === '' ? null : parse_jalali($form['actual_end_date']);
    $upl = fl_uploaded_list('files');

    if ($form['code'] === '')        $err = 'کد پروژه را وارد کنید.';
    elseif ($form['title'] === '')   $err = 'عنوان را وارد کنید.';
    elseif ($bt === false || $br === false || $bs === false) $err = 'مبالغ بودجه باید عدد باشند.';
    elseif ($sd === false || $ed === false || $ad === false) $err = 'تاریخ واردشده معتبر نیست.';
    else {
        $dup = $pdo->prepare("SELECT id FROM projects_items WHERE code = ? AND id <> ?");
        $dup->execute([$form['code'], $edit_id]);
        if ($dup->fetch()) $err = 'کد «' . $form['code'] . '» تکراری است.';
    }
    if ($err === '') $err = fl_check($upl);

    if ($err === '') {
        $is_arch = in_array($form['status'], ['completed', 'archived'], true);
        if ($form['status'] === 'completed' && $form['progress_pct'] < 100) $form['progress_pct'] = 100;
        $arch_at = $is_arch ? date('Y-m-d H:i:s') : null;
        $goal_id = $form['strategic_goal_id'] > 0 ? $form['strategic_goal_id'] : null;
        $lead_id = $form['lead_person_id'] > 0 ? $form['lead_person_id'] : null;

        if ($edit_id > 0) {
            $pdo->prepare("UPDATE projects_items SET code=?, kind=?, title=?, category=?, status=?, priority=?, start_date=?, end_date=?, actual_end_date=?, budget_target=?, budget_raised=?, budget_spent=?, progress_pct=?, beneficiaries_target=?, beneficiaries_reached=?, location=?, strategic_goal_id=?, lead_person_id=?, summary=?, outcomes=?, lessons_learned=?, archived_at=COALESCE(archived_at, ?) WHERE id=?")
                ->execute([$form['code'], $form['kind'], $form['title'], $form['category'], $form['status'], $form['priority'], $sd, $ed, $ad, $bt, $br, $bs, $form['progress_pct'], $form['beneficiaries_target'], $form['beneficiaries_reached'], $form['location'], $goal_id, $lead_id, $form['summary'], $form['outcomes'], $form['lessons_learned'], $arch_at, $edit_id]);
            $pid = $edit_id;
        } else {
            $pdo->prepare("INSERT INTO projects_items (code, kind, title, category, status, priority, start_date, end_date, actual_end_date, budget_target, budget_raised, budget_spent, progress_pct, beneficiaries_target, beneficiaries_reached, location, strategic_goal_id, lead_person_id, summary, outcomes, lessons_learned, archived_at, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
                ->execute([$form['code'], $form['kind'], $form['title'], $form['category'], $form['status'], $form['priority'], $sd, $ed, $ad, $bt, $br, $bs, $form['progress_pct'], $form['beneficiaries_target'], $form['beneficiaries_reached'], $form['location'], $goal_id, $lead_id, $form['summary'], $form['outcomes'], $form['lessons_learned'], $arch_at, me_id()]);
            $pid = (int)$pdo->lastInsertId();
        }
        if ($edit_id > 0) {
            foreach ((array)($_POST['remove_files'] ?? []) as $rfid) fl_delete('project_files', $pid, (int)$rfid);
        }
        fl_store('project_files', $pid, $upl, []);
        header('Location: module_page.php?m=projects&p=view&id=' . $pid . '&saved=1');
        exit;
    }
} else {
    $form = $blank;
    if ($edit_id > 0) {
        $st = $pdo->prepare("SELECT * FROM projects_items WHERE id = ?");
        $st->execute([$edit_id]);
        if ($row = $st->fetch()) {
            $row['start_date']      = to_jalali($row['start_date']);
            $row['end_date']        = to_jalali($row['end_date']);
            $row['actual_end_date'] = to_jalali($row['actual_end_date']);
            $form = array_intersect_key($row, $blank);
        } else {
            $edit_id = 0;
        }
    }
}

if ((int)$form['lead_person_id'] > 0) {
    $ps = $pdo->prepare("SELECT * FROM persons WHERE id = ?");
    $ps->execute([(int)$form['lead_person_id']]);
    if ($pr = $ps->fetch()) $lead_name = person_name($pr);
}
$goals_list = function_exists('stp_active_goals') ? stp_active_goals() : [];
$old_files  = $edit_id > 0 ? fl_list('project_files', $edit_id) : [];
?>
<div class="head">
    <h2><?= $edit_id ? 'ویرایش پروژه / پویش' : 'پروژه یا پویش جدید' ?></h2>
    <a class="light" style="width:auto" href="module_page.php?m=projects&p=list">← بازگشت</a>
</div>

<div class="card">
    <?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>
    <form method="post" class="stack" enctype="multipart/form-data">
        <input type="hidden" name="action" value="prj_save">
        <input type="hidden" name="project_id" value="<?= $edit_id ?>">

        <div class="grid">
            <div class="full">
                <label>عنوان پروژه یا پویش <span class="req">*</span></label>
                <input type="text" name="title" maxlength="220" value="<?= e($form['title']) ?>" required placeholder="مثلا پویش تأمین ۱۰ دستگاه دیالیز سبزوار">
            </div>
            <div>
                <label>نوع</label>
                <select name="kind">
                    <?php foreach ($kmap as $kk => $kv): ?><option value="<?= e($kk) ?>" <?= $form['kind'] === $kk ? 'selected' : '' ?>><?= e($kv) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>کد یکتا <span class="req">*</span></label>
                <input type="text" name="code" value="<?= e($form['code']) ?>" required>
            </div>
            <div>
                <label>وضعیت</label>
                <select name="status">
                    <?php foreach ($smap as $sk => $sv): ?><option value="<?= e($sk) ?>" <?= $form['status'] === $sk ? 'selected' : '' ?>><?= e($sv) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>درصد پیشرفت (۰-۱۰۰)</label>
                <input type="number" name="progress_pct" min="0" max="100" value="<?= (int)$form['progress_pct'] ?>">
            </div>
            <div>
                <label>بودجه هدف (<?= e($unit) ?>)</label>
                <input type="text" name="budget_target" value="<?= e((string)$form['budget_target']) ?>" data-money data-unit="<?= e($unit) ?>">
            </div>
            <div>
                <label>منابع جذب‌شده (<?= e($unit) ?>)</label>
                <input type="text" name="budget_raised" value="<?= e((string)$form['budget_raised']) ?>" data-money data-unit="<?= e($unit) ?>">
            </div>
            <div>
                <label>تاریخ شروع (شمسی)</label>
                <input type="text" name="start_date" value="<?= e($form['start_date']) ?>" placeholder="1405/01/15">
            </div>
            <div>
                <label>پایان پیش‌بینی (شمسی)</label>
                <input type="text" name="end_date" value="<?= e($form['end_date']) ?>" placeholder="1405/06/31">
            </div>
            <div class="full">
                <label>خلاصه و شرح</label>
                <textarea name="summary" rows="2" data-ai="text"><?= e($form['summary']) ?></textarea>
            </div>
        </div>

        <details <?= ($edit_id && ($form['outcomes'] || $form['lessons_learned'] || $old_files || (int)$form['lead_person_id'] > 0)) ? 'open' : '' ?>>
            <summary style="cursor:pointer;font-weight:700;color:var(--c-primary-dark)">جزئیات تکمیلی، مسئول، دستاوردها و پیوست‌ها (اختیاری)</summary>
            <div class="stack" style="margin-top:10px">
                <?php person_picker((int)$form['lead_person_id'], $lead_name, 'مسئول / مجری اصلی', 'prj_lead'); ?>
                <div class="grid">
                    <div><label>دسته‌بندی</label><select name="category"><option value="">— انتخاب —</option><?php foreach ($cats as $ck): ?><option value="<?= e($ck) ?>" <?= $form['category'] === $ck ? 'selected' : '' ?>><?= e($ck) ?></option><?php endforeach; ?></select></div>
                    <div><label>اولویت</label><select name="priority"><?php foreach ($pmap as $pk => $pv): ?><option value="<?= e($pk) ?>" <?= $form['priority'] === $pk ? 'selected' : '' ?>><?= e($pv) ?></option><?php endforeach; ?></select></div>
                    <div><label>محل اجرا</label><input type="text" name="location" value="<?= e($form['location']) ?>"></div>
                    <div><label>تاریخ اختتام واقعی</label><input type="text" name="actual_end_date" value="<?= e($form['actual_end_date']) ?>"></div>
                    <div><label>هزینه انجام‌شده</label><input type="text" name="budget_spent" value="<?= e((string)$form['budget_spent']) ?>" data-money data-unit="<?= e($unit) ?>"></div>
                    <div><label>بهره‌بردار هدف / واقعی</label><div style="display:flex;gap:6px"><input type="number" name="beneficiaries_target" value="<?= (int)$form['beneficiaries_target'] ?>" placeholder="هدف"><input type="number" name="beneficiaries_reached" value="<?= (int)$form['beneficiaries_reached'] ?>" placeholder="واقعی"></div></div>
                    <?php if ($goals_list): ?>
                    <div class="full"><label>هدف راهبردی مرتبط</label><select name="strategic_goal_id"><option value="0">— ندارد —</option><?php foreach ($goals_list as $gl): ?><option value="<?= (int)$gl['id'] ?>" <?= (int)$form['strategic_goal_id'] === (int)$gl['id'] ? 'selected' : '' ?>>[<?= e($gl['period_label']) ?>] <?= e($gl['title']) ?></option><?php endforeach; ?></select></div>
                    <?php endif; ?>
                    <div><label>دستاوردهای نهایی</label><textarea name="outcomes" rows="2" data-ai="text"><?= e($form['outcomes']) ?></textarea></div>
                    <div><label>درس‌آموخته‌ها</label><textarea name="lessons_learned" rows="2" data-ai="text"><?= e($form['lessons_learned']) ?></textarea></div>
                </div>
                <div>
                    <label>فایل‌ها و اسناد</label>
                    <?php foreach ($old_files as $of): ?>
                        <div style="display:flex;gap:8px;align-items:center;margin-bottom:6px">
                            <a href="api/module_file.php?t=project_files&id=<?= (int)$of['id'] ?>&dl=1"><b><?= e($of['title']) ?></b></a>
                            <label style="font-weight:normal;margin:0"><input type="checkbox" name="remove_files[]" value="<?= (int)$of['id'] ?>" style="width:auto"> حذف</label>
                        </div>
                    <?php endforeach; ?>
                    <input type="file" name="files[]" multiple accept="<?= e('.' . implode(',.', file_allowed_exts())) ?>">
                </div>
            </div>
        </details>

        <button class="btn"><?= $edit_id ? 'ذخیره تغییرات' : 'ثبت پروژه / پویش' ?></button>
    </form>

    <?php if ($edit_id): ?>
    <form method="post" style="margin-top:10px" onsubmit="return confirm('این پروژه حذف شود؟')">
        <input type="hidden" name="action" value="prj_delete"><input type="hidden" name="project_id" value="<?= $edit_id ?>">
        <button class="del" style="width:100%;padding:9px">حذف کامل</button>
    </form>
    <?php endif; ?>
</div>
