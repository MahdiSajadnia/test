<?php
/**
 * پرونده سبک و تب‌بندی‌شده پروژه یا پویش — module_page.php?m=projects&p=view&id=ID
 */
$pdo  = db();
$id   = (int)($_GET['id'] ?? 0);
$tab  = (string)($_GET['tab'] ?? 'summary');
if (!in_array($tab, ['summary', 'steps', 'team', 'archive'], true)) $tab = 'summary';
$self = 'module_page.php?m=projects&p=view&id=' . $id;

$st = $pdo->prepare("SELECT p.*,
    CONCAT_WS(' ', NULLIF(per.first_name,''), NULLIF(per.last_name,''), NULLIF(per.company_name,'')) AS lead_name
    FROM projects_items p LEFT JOIN persons per ON per.id = p.lead_person_id WHERE p.id = ?");
$st->execute([$id]);
$prj = $st->fetch();
if (!$prj) {
    echo '<p class="error">پروژه یا پویش پیدا نشد.</p><p><a class="light" href="module_page.php?m=projects&p=list">بازگشت</a></p>';
    return;
}

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = (string)($_POST['action'] ?? '');
    if ($act === 'quick_status') {
        $ns = (string)($_POST['status'] ?? 'active');
        if (isset(prj_statuses()[$ns])) {
            $arch = in_array($ns, ['completed', 'archived'], true) ? date('Y-m-d H:i:s') : null;
            $aend = ($ns === 'completed' && empty($prj['actual_end_date'])) ? date('Y-m-d') : $prj['actual_end_date'];
            $prog = $ns === 'completed' ? 100 : (int)$prj['progress_pct'];
            $pdo->prepare("UPDATE projects_items SET status=?, archived_at=COALESCE(archived_at, ?), actual_end_date=?, progress_pct=? WHERE id=?")
                ->execute([$ns, $arch, $aend, $prog, $id]);
        }
        header('Location: ' . $self . '&tab=' . $tab . '&saved=1');
        exit;
    } elseif ($act === 'ms_add') {
        $mtitle = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 220);
        if ($mtitle !== '') {
            $pdo->prepare("INSERT INTO project_milestones (project_id, title, due_date, weight) VALUES (?,?,?,?)")
                ->execute([$id, $mtitle, null, max(1, min(10, (int)($_POST['weight'] ?? 1)))]);
            prj_recalc_progress($id);
            header('Location: ' . $self . '&tab=steps&saved=1');
            exit;
        }
        $err = 'عنوان گام را وارد کنید.';
    } elseif ($act === 'ms_toggle') {
        $pdo->prepare("UPDATE project_milestones SET is_done = IF(is_done=1,0,1), done_at = IF(is_done=0, CURDATE(), NULL) WHERE id=? AND project_id=?")
            ->execute([(int)($_POST['ms_id'] ?? 0), $id]);
        prj_recalc_progress($id);
        header('Location: ' . $self . '&tab=steps');
        exit;
    } elseif ($act === 'ms_del') {
        $pdo->prepare("DELETE FROM project_milestones WHERE id=? AND project_id=?")->execute([(int)($_POST['ms_id'] ?? 0), $id]);
        prj_recalc_progress($id);
        header('Location: ' . $self . '&tab=steps');
        exit;
    } elseif ($act === 'mem_add') {
        $pid_m = (int)($_POST['person_id'] ?? 0);
        $role  = mb_substr(trim((string)($_POST['role_title'] ?? 'همکار')), 0, 100) ?: 'همکار';
        $amt   = prj_money($_POST['contribution_amount'] ?? '0');
        if ($pid_m <= 0) $err = 'شخص را انتخاب کنید.';
        elseif ($amt === false) $err = 'مبلغ معتبر نیست.';
        else {
            $pdo->prepare("INSERT INTO project_members (project_id, person_id, role_title, contribution_amount) VALUES (?,?,?,?)
                           ON DUPLICATE KEY UPDATE role_title=VALUES(role_title), contribution_amount=VALUES(contribution_amount)")
                ->execute([$id, $pid_m, $role, $amt]);
            header('Location: ' . $self . '&tab=team&saved=1');
            exit;
        }
    } elseif ($act === 'mem_del') {
        $pdo->prepare("DELETE FROM project_members WHERE id=? AND project_id=?")->execute([(int)($_POST['mem_id'] ?? 0), $id]);
        header('Location: ' . $self . '&tab=team');
        exit;
    } elseif ($act === 'upd_add') {
        $utitle = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 200);
        if ($utitle !== '') {
            $pdo->prepare("INSERT INTO project_updates (project_id, update_date, update_type, title, body, created_by) VALUES (?,CURDATE(),'report',?,?,?)")
                ->execute([$id, $utitle, trim(str_replace("\r", '', (string)($_POST['body'] ?? ''))), me_id()]);
            header('Location: ' . $self . '&tab=archive&saved=1');
            exit;
        }
        $err = 'عنوان گزارش را وارد کنید.';
    } elseif ($act === 'upd_del') {
        $pdo->prepare("DELETE FROM project_updates WHERE id=? AND project_id=?")->execute([(int)($_POST['upd_id'] ?? 0), $id]);
        header('Location: ' . $self . '&tab=archive');
        exit;
    } elseif ($act === 'files_upload') {
        $upl = fl_uploaded_list('files');
        $err = $upl ? fl_check($upl) : 'فایلی انتخاب نشده است.';
        if ($err === '') {
            $ft = trim((string)($_POST['file_title'] ?? ''));
            fl_store('project_files', $id, $upl, $ft !== '' ? array_fill(0, count($upl), $ft) : []);
            header('Location: ' . $self . '&tab=archive&saved=1');
            exit;
        }
    } elseif ($act === 'file_del') {
        fl_delete('project_files', $id, (int)($_POST['file_id'] ?? 0));
        header('Location: ' . $self . '&tab=archive');
        exit;
    }
}

$milestones = $pdo->prepare("SELECT * FROM project_milestones WHERE project_id = ? ORDER BY is_done ASC, id ASC"); $milestones->execute([$id]); $milestones = $milestones->fetchAll();
$members    = $pdo->prepare("SELECT pm.*, per.type, per.first_name, per.last_name, per.company_name FROM project_members pm JOIN persons per ON per.id = pm.person_id WHERE pm.project_id = ? ORDER BY pm.id DESC"); $members->execute([$id]); $members = $members->fetchAll();
$updates    = $pdo->prepare("SELECT * FROM project_updates WHERE project_id = ? ORDER BY id DESC"); $updates->execute([$id]); $updates = $updates->fetchAll();
$files      = fl_list('project_files', $id);
$smap       = prj_statuses();
$unit       = prj_unit();
$prog       = max(0, min(100, (int)$prj['progress_pct']));
$fund_pct   = (int)$prj['budget_target'] > 0 ? min(100, (int)round(((float)$prj['budget_raised'] / (float)$prj['budget_target']) * 100)) : 0;
?>
<div class="p-topbar">
    <a class="p-back" href="module_page.php?m=projects&p=list">← بایگانی پروژه‌ها و پویش‌ها</a>
    <div class="p-topbar-actions">
        <a class="light" style="width:auto" href="module_page.php?m=projects&p=add&edit=<?= $id ?>">ویرایش</a>
    </div>
</div>

<?php if (isset($_GET['saved'])): ?><p class="ok">تغییرات ذخیره شد.</p><?php endif; ?>
<?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>

<div class="card" style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center">
    <div>
        <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;margin-bottom:4px">
            <span class="prj-badge"><?= e($prj['code']) ?></span>
            <span class="prj-badge <?= e($prj['status']) ?>"><?= e($smap[$prj['status']] ?? $prj['status']) ?></span>
            <?php if ($prj['lead_person_id']): ?><a class="muted" style="font-size:12.5px" href="person.php?id=<?= (int)$prj['lead_person_id'] ?>#mod-projects">مسئول: <?= e(trim((string)$prj['lead_name'])) ?></a><?php endif; ?>
        </div>
        <h2 style="margin:0"><?= e($prj['title']) ?></h2>
    </div>
    <form method="post" style="display:flex;gap:6px;align-items:center;margin:0">
        <input type="hidden" name="action" value="quick_status">
        <select name="status" style="width:auto;margin:0" onchange="this.form.submit()">
            <?php foreach ($smap as $sk => $sv): ?><option value="<?= e($sk) ?>" <?= $prj['status'] === $sk ? 'selected' : '' ?>><?= e($sv) ?></option><?php endforeach; ?>
        </select>
    </form>
</div>

<div class="prj-tabs">
    <a href="<?= e($self) ?>&tab=summary" class="<?= $tab === 'summary' ? 'on' : '' ?>">خلاصه و دستاوردها</a>
    <a href="<?= e($self) ?>&tab=steps" class="<?= $tab === 'steps' ? 'on' : '' ?>">مراحل اجرا (<?= count($milestones) ?>)</a>
    <a href="<?= e($self) ?>&tab=team" class="<?= $tab === 'team' ? 'on' : '' ?>">تیم و خیرین (<?= count($members) ?>)</a>
    <a href="<?= e($self) ?>&tab=archive" class="<?= $tab === 'archive' ? 'on' : '' ?>">گزارش‌ها و فایل‌ها (<?= count($updates) + count($files) ?>)</a>
</div>

<?php if ($tab === 'summary'): ?>
<div class="card">
    <div class="prj-grid" style="margin-bottom:14px">
        <div class="prj-box">
            <div style="display:flex;justify-content:space-between"><span>پیشرفت اجرایی</span><b><?= $prog ?>٪</b></div>
            <div class="prj-prog"><b style="width:<?= $prog ?>%"></b></div>
        </div>
        <div class="prj-box">
            <div style="display:flex;justify-content:space-between"><span>جذب بودجه</span><b><?= $fund_pct ?>٪</b></div>
            <div class="prj-prog"><b style="width:<?= $fund_pct ?>%"></b></div>
            <div class="muted" style="font-size:12px;margin-top:4px"><?= number_format((float)$prj['budget_raised']) ?> از <?= number_format((float)$prj['budget_target']) ?> <?= e($unit) ?></div>
        </div>
    </div>
    <?php if (trim((string)$prj['summary']) !== ''): ?><p style="line-height:1.8"><?= nl2br(e($prj['summary'])) ?></p><?php endif; ?>
    <?php if (trim((string)$prj['outcomes']) !== '' || trim((string)$prj['lessons_learned']) !== ''): ?>
    <div class="prj-grid">
        <?php if (trim((string)$prj['outcomes']) !== ''): ?><div class="prj-box"><b>دستاوردها:</b><div style="margin-top:4px;line-height:1.8"><?= nl2br(e($prj['outcomes'])) ?></div></div><?php endif; ?>
        <?php if (trim((string)$prj['lessons_learned']) !== ''): ?><div class="prj-box"><b>درس‌آموخته‌ها:</b><div style="margin-top:4px;line-height:1.8"><?= nl2br(e($prj['lessons_learned'])) ?></div></div><?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<?php elseif ($tab === 'steps'): ?>
<div class="card">
    <h3 style="margin-top:0">مراحل اجرایی</h3>
    <?php foreach ($milestones as $ms): ?>
        <div style="display:flex;justify-content:space-between;align-items:center;padding:8px 10px;border:1px solid var(--c-line);border-radius:var(--r-sm);margin-bottom:6px;gap:8px;flex-wrap:wrap">
            <div>
                <span class="prj-badge <?= (int)$ms['is_done'] ? 'active' : 'planning' ?>"><?= (int)$ms['is_done'] ? '✓ انجام شد' : 'در انتظار' ?></span>
                <b style="margin-right:6px"><?= e($ms['title']) ?></b>
            </div>
            <div class="act-btns">
                <form method="post" style="margin:0"><input type="hidden" name="action" value="ms_toggle"><input type="hidden" name="ms_id" value="<?= (int)$ms['id'] ?>"><button class="act-btn act-ok"><?= (int)$ms['is_done'] ? 'بازگشایی' : 'انجام شد' ?></button></form>
                <form method="post" style="margin:0" onsubmit="return confirm('حذف شود؟')"><input type="hidden" name="action" value="ms_del"><input type="hidden" name="ms_id" value="<?= (int)$ms['id'] ?>"><button class="act-btn act-del">حذف</button></form>
            </div>
        </div>
    <?php endforeach; ?>
    <?php if (!$milestones): ?><p class="muted">مرحله‌ای ثبت نشده است.</p><?php endif; ?>
    <form method="post" style="display:flex;gap:8px;margin-top:10px">
        <input type="hidden" name="action" value="ms_add">
        <input type="text" name="title" required placeholder="عنوان مرحله جدید..." style="flex:1;margin:0">
        <button class="btn" style="width:auto;margin:0">+ افزودن</button>
    </form>
</div>

<?php elseif ($tab === 'team'): ?>
<div class="card">
    <h3 style="margin-top:0">تیم و خیرین مشارکت‌کننده</h3>
    <?php if ($members): ?>
    <div class="wrap" style="margin-bottom:12px">
        <table>
            <tr><th>نام</th><th>نقش</th><th>مشارکت (<?= e($unit) ?>)</th><th>حذف</th></tr>
            <?php foreach ($members as $mb): ?>
            <tr>
                <td><a href="person.php?id=<?= (int)$mb['person_id'] ?>#mod-projects"><b><?= e(person_name($mb)) ?></b></a></td>
                <td><?= e($mb['role_title']) ?></td>
                <td><?= (int)$mb['contribution_amount'] > 0 ? number_format((float)$mb['contribution_amount']) : '—' ?></td>
                <td><form method="post" style="margin:0"><input type="hidden" name="action" value="mem_del"><input type="hidden" name="mem_id" value="<?= (int)$mb['id'] ?>"><button class="act-btn act-del">حذف</button></form></td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <?php else: ?><p class="muted">هنوز عضوی اضافه نشده است.</p><?php endif; ?>

    <details>
        <summary style="cursor:pointer;font-weight:700;color:var(--c-primary-dark)">+ افزودن همکار یا خیّر</summary>
        <form method="post" class="stack" style="margin-top:8px">
            <input type="hidden" name="action" value="mem_add">
            <?php person_picker(0, '', 'انتخاب شخص', 'prj_mem'); ?>
            <div class="grid">
                <div><label>نقش</label><input type="text" name="role_title" value="همکار / حامی"></div>
                <div><label>مشارکت مالی</label><input type="text" name="contribution_amount" value="0" data-money data-unit="<?= e($unit) ?>"></div>
            </div>
            <button class="btn" style="width:auto">ثبت</button>
        </form>
    </details>
</div>

<?php else: ?>
<div class="card">
    <h3 style="margin-top:0">گزارش‌ها و تاریخچه</h3>
    <?php foreach ($updates as $u): ?>
        <div class="prj-tl-item" style="margin-bottom:8px">
            <div style="display:flex;justify-content:space-between;align-items:center">
                <b><?= e($u['title']) ?></b>
                <div style="display:flex;gap:8px;align-items:center">
                    <span class="muted" style="font-size:12px"><?= e(to_jalali($u['update_date'])) ?></span>
                    <form method="post" style="margin:0"><input type="hidden" name="action" value="upd_del"><input type="hidden" name="upd_id" value="<?= (int)$u['id'] ?>"><button class="act-btn act-del">حذف</button></form>
                </div>
            </div>
            <?php if (trim((string)$u['body']) !== ''): ?><div style="margin-top:4px;line-height:1.8"><?= nl2br(e($u['body'])) ?></div><?php endif; ?>
        </div>
    <?php endforeach; ?>
    <?php if (!$updates): ?><p class="muted">گزارشی ثبت نشده است.</p><?php endif; ?>

    <details style="margin-top:8px">
        <summary style="cursor:pointer;font-weight:700;color:var(--c-primary-dark)">+ ثبت گزارش جدید</summary>
        <form method="post" class="stack" style="margin-top:8px">
            <input type="hidden" name="action" value="upd_add">
            <input type="text" name="title" required placeholder="عنوان گزارش...">
            <textarea name="body" rows="2" data-ai="text" placeholder="توضیحات..."></textarea>
            <button class="btn" style="width:auto">ثبت گزارش</button>
        </form>
    </details>
</div>

<div class="card">
    <h3 style="margin-top:0">فایل‌ها و مستندات بایگانی</h3>
    <?php foreach ($files as $f): ?>
        <div style="display:flex;justify-content:space-between;align-items:center;padding:7px 10px;border:1px solid var(--c-line);border-radius:var(--r-sm);margin-bottom:6px">
            <a href="api/module_file.php?t=project_files&id=<?= (int)$f['id'] ?>&dl=1"><b><?= e($f['title']) ?></b> <small class="muted">(<?= e(file_size_text((int)$f['size'])) ?>)</small></a>
            <form method="post" style="margin:0"><input type="hidden" name="action" value="file_del"><input type="hidden" name="file_id" value="<?= (int)$f['id'] ?>"><button class="act-btn act-del">حذف</button></form>
        </div>
    <?php endforeach; ?>
    <form method="post" enctype="multipart/form-data" style="display:flex;gap:8px;flex-wrap:wrap;align-items:end;margin-top:8px">
        <input type="hidden" name="action" value="files_upload">
        <input type="text" name="file_title" placeholder="عنوان فایل (اختیاری)" style="flex:1;min-width:150px;margin:0">
        <input type="file" name="files[]" multiple accept="<?= e('.' . implode(',.', file_allowed_exts())) ?>" required style="flex:2;min-width:200px;margin:0">
        <button class="btn" style="width:auto;margin:0">آپلود</button>
    </form>
</div>
<?php endif; ?>
