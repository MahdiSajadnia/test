<?php
/**
 * صفحه جزئیات سبک و تب‌بندی‌شده برنامه راهبردی — module_page.php?m=strategic_plan&p=view&id=ID
 */
$pdo  = db();
$id   = (int)($_GET['id'] ?? 0);
$tab  = (string)($_GET['tab'] ?? 'goals');
if (!in_array($tab, ['overview', 'goals', 'docs'], true)) $tab = 'goals';
$self = 'module_page.php?m=strategic_plan&p=view&id=' . $id;

$st = $pdo->prepare("SELECT * FROM stp_plans WHERE id = ?");
$st->execute([$id]);
$plan = $st->fetch();
if (!$plan) {
    echo '<p class="error">برنامه راهبردی پیدا نشد.</p><p><a class="light" href="module_page.php?m=strategic_plan&p=list">بازگشت</a></p>';
    return;
}

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = (string)($_POST['action'] ?? '');
    if ($act === 'pillar_add') {
        $ptitle = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 200);
        if ($ptitle !== '') {
            $pdo->prepare("INSERT INTO stp_pillars (plan_id, code, title, weight, description) VALUES (?,?,?,?,?)")
                ->execute([$id, mb_substr(trim((string)($_POST['code'] ?? '')), 0, 30), $ptitle, max(0, min(100, (int)($_POST['weight'] ?? 0))), trim((string)($_POST['description'] ?? ''))]);
            header('Location: ' . $self . '&tab=goals&saved=1');
            exit;
        }
        $err = 'عنوان محور را وارد کنید.';
    } elseif ($act === 'pillar_del') {
        $pdo->prepare("DELETE FROM stp_pillars WHERE id = ? AND plan_id = ?")->execute([(int)($_POST['pillar_id'] ?? 0), $id]);
        header('Location: ' . $self . '&tab=goals');
        exit;
    } elseif ($act === 'goal_add') {
        $gtitle = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 250);
        $pil_id = (int)($_POST['pillar_id'] ?? 0) ?: null;
        $kname  = mb_substr(trim((string)($_POST['kpi_name'] ?? '')), 0, 180);
        $kunit  = mb_substr(trim((string)($_POST['kpi_unit'] ?? '')), 0, 60);
        $targ_v = (float)str_replace(',', '', fa_to_en((string)($_POST['target_value'] ?? '0')));
        $prog   = max(0, min(100, (int)fa_to_en((string)($_POST['progress_pct'] ?? '0'))));
        $due = trim((string)($_POST['due_date'] ?? ''));
        $due_sql = $due === '' ? null : parse_jalali($due);
        if ($gtitle === '') $err = 'عنوان هدف را وارد کنید.';
        elseif ($due_sql === false) $err = 'تاریخ سررسید معتبر نیست.';
        else {
            $pdo->prepare("INSERT INTO stp_goals (plan_id, pillar_id, code, title, kpi_name, kpi_unit, baseline_value, target_value, current_value, progress_pct, due_date, status) VALUES (?,?,?,?,?,?,0,?,0,?,?,'in_progress')")
                ->execute([$id, $pil_id, mb_substr(trim((string)($_POST['code'] ?? '')), 0, 40), $gtitle, $kname, $kunit, $targ_v, $prog, $due_sql]);
            header('Location: ' . $self . '&tab=goals&saved=1');
            exit;
        }
    } elseif ($act === 'goal_update') {
        $gid  = (int)($_POST['goal_id'] ?? 0);
        $curr = (float)str_replace(',', '', fa_to_en((string)($_POST['current_value'] ?? '0')));
        $prog = max(0, min(100, (int)fa_to_en((string)($_POST['progress_pct'] ?? '0'))));
        $gst  = (string)($_POST['status'] ?? 'in_progress');
        if (!isset(stp_goal_statuses()[$gst])) $gst = 'in_progress';
        if ($gst === 'achieved' && $prog < 100) $prog = 100;
        $pdo->prepare("UPDATE stp_goals SET current_value=?, progress_pct=?, status=? WHERE id=? AND plan_id=?")
            ->execute([$curr, $prog, $gst, $gid, $id]);
        header('Location: ' . $self . '&tab=goals&saved=1');
        exit;
    } elseif ($act === 'goal_del') {
        $pdo->prepare("DELETE FROM stp_goals WHERE id = ? AND plan_id = ?")->execute([(int)($_POST['goal_id'] ?? 0), $id]);
        header('Location: ' . $self . '&tab=goals');
        exit;
    } elseif ($act === 'doc_add') {
        $dtype  = mb_substr(trim((string)($_POST['doc_type'] ?? 'سند راهبردی')), 0, 60);
        $dtitle = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 200);
        $body   = trim(str_replace("\r", '', (string)($_POST['body'] ?? '')));
        if ($dtitle === '' || $body === '') $err = 'عنوان و متن مستند را وارد کنید.';
        else {
            $pdo->prepare("INSERT INTO stp_docs (plan_id, doc_type, title, doc_date, body, created_by) VALUES (?,?,?,?,?,?)")
                ->execute([$id, $dtype, $dtitle, date('Y-m-d'), $body, me_id()]);
            header('Location: ' . $self . '&tab=docs&saved=1');
            exit;
        }
    } elseif ($act === 'doc_del') {
        $pdo->prepare("DELETE FROM stp_docs WHERE id = ? AND plan_id = ?")->execute([(int)($_POST['doc_id'] ?? 0), $id]);
        header('Location: ' . $self . '&tab=docs');
        exit;
    } elseif ($act === 'files_upload') {
        $upl = fl_uploaded_list('files');
        $err = $upl ? fl_check($upl) : 'فایلی انتخاب نشده است.';
        if ($err === '') {
            $ft = trim((string)($_POST['file_title'] ?? ''));
            fl_store('stp_files', $id, $upl, $ft !== '' ? array_fill(0, count($upl), $ft) : []);
            header('Location: ' . $self . '&tab=docs&saved=1');
            exit;
        }
    } elseif ($act === 'file_del') {
        fl_delete('stp_files', $id, (int)($_POST['file_id'] ?? 0));
        header('Location: ' . $self . '&tab=docs');
        exit;
    }
}

$pillars = $pdo->prepare("SELECT * FROM stp_pillars WHERE plan_id = ? ORDER BY id"); $pillars->execute([$id]); $pillars = $pillars->fetchAll();
$goals   = $pdo->prepare("SELECT g.*, pl.title AS pillar_title FROM stp_goals g LEFT JOIN stp_pillars pl ON pl.id = g.pillar_id WHERE g.plan_id = ? ORDER BY g.id"); $goals->execute([$id]); $goals = $goals->fetchAll();
$docs    = $pdo->prepare("SELECT * FROM stp_docs WHERE plan_id = ? ORDER BY id DESC"); $docs->execute([$id]); $docs = $docs->fetchAll();
$files   = fl_list('stp_files', $id);
$swot    = stp_swot_decode($plan['swot_json'] ?? '');
$smap    = stp_statuses();
$gmap    = stp_goal_statuses();
$dtypes  = stp_doc_types();
$avg_prog = $goals ? (int)round(array_sum(array_column($goals, 'progress_pct')) / count($goals)) : 0;
?>
<div class="p-topbar">
    <a class="p-back" href="module_page.php?m=strategic_plan&p=list">← برنامه‌های راهبردی</a>
    <div class="p-topbar-actions">
        <a class="light" style="width:auto" href="module_page.php?m=strategic_plan&p=add&edit=<?= $id ?>">ویرایش مشخصات</a>
    </div>
</div>

<?php if (isset($_GET['saved'])): ?><p class="ok">تغییرات ذخیره شد.</p><?php endif; ?>
<?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>

<div class="card" style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center">
    <div>
        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:4px">
            <span class="stp-tag <?= $plan['status'] === 'active' ? 'ok' : ($plan['status'] === 'draft' ? 'warn' : '') ?>"><?= e($smap[$plan['status']] ?? $plan['status']) ?></span>
            <span class="muted">بازه: <b><?= e($plan['period_label']) ?></b></span>
        </div>
        <h2 style="margin:0"><?= e($plan['title']) ?></h2>
    </div>
    <div style="min-width:160px">
        <div style="display:flex;justify-content:space-between;font-size:12.5px"><span>پیشرفت کلی</span><b><?= $avg_prog ?>٪</b></div>
        <div class="stp-prog"><b style="width:<?= $avg_prog ?>%"></b></div>
    </div>
</div>

<div class="stp-tabs">
    <a href="<?= e($self) ?>&tab=goals" class="<?= $tab === 'goals' ? 'on' : '' ?>">اهداف و محورها (<?= count($goals) ?>)</a>
    <a href="<?= e($self) ?>&tab=docs" class="<?= $tab === 'docs' ? 'on' : '' ?>">مستندات و فایل‌ها (<?= count($docs) + count($files) ?>)</a>
    <a href="<?= e($self) ?>&tab=overview" class="<?= $tab === 'overview' ? 'on' : '' ?>">چشم‌انداز و SWOT</a>
</div>

<?php if ($tab === 'goals'): ?>
<div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;flex-wrap:wrap;gap:8px">
        <h3 style="margin:0">اهداف راهبردی و شاخص‌ها</h3>
        <span class="muted" style="font-size:12.5px"><?= count($pillars) ?> محور تعریف‌شده</span>
    </div>

    <?php if ($pillars): ?>
    <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px">
        <?php foreach ($pillars as $pl): ?>
        <span class="stp-tag" style="display:inline-flex;align-items:center;gap:6px">
            <?= e($pl['title']) ?>
            <form method="post" style="margin:0;display:inline" onsubmit="return confirm('محور حذف شود؟')">
                <input type="hidden" name="action" value="pillar_del"><input type="hidden" name="pillar_id" value="<?= (int)$pl['id'] ?>">
                <button style="background:none;border:0;color:inherit;cursor:pointer;padding:0;font-weight:900" title="حذف">×</button>
            </form>
        </span>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if ($goals): ?>
    <div style="display:flex;flex-direction:column;gap:8px;margin-bottom:14px">
        <?php foreach ($goals as $g):
            $gst_cls = $g['status'] === 'achieved' ? 'ok' : ($g['status'] === 'at_risk' ? 'err' : ($g['status'] === 'in_progress' ? 'warn' : ''));
        ?>
        <div class="stp-box">
            <div style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;align-items:center">
                <div>
                    <b><?= e($g['title']) ?></b>
                    <?php if ($g['pillar_title']): ?><span class="muted" style="font-size:12px"> • <?= e($g['pillar_title']) ?></span><?php endif; ?>
                    <?php if ($g['kpi_name']): ?><div class="muted" style="font-size:12px">شاخص: <?= e($g['kpi_name']) ?> (<?= number_format((float)$g['current_value']) ?> از <?= number_format((float)$g['target_value']) ?> <?= e($g['kpi_unit']) ?>)</div><?php endif; ?>
                </div>
                <div style="display:flex;gap:8px;align-items:center">
                    <span class="stp-tag <?= e($gst_cls) ?>"><?= e($gmap[$g['status']] ?? $g['status']) ?></span>
                    <b><?= (int)$g['progress_pct'] ?>٪</b>
                </div>
            </div>
            <div class="stp-prog" style="margin:6px 0"><b style="width:<?= (int)$g['progress_pct'] ?>%"></b></div>
            <details style="margin-top:6px">
                <summary style="cursor:pointer;font-size:12px;color:var(--c-primary-dark)">به‌روزرسانی پیشرفت / حذف</summary>
                <form method="post" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin-top:8px">
                    <input type="hidden" name="action" value="goal_update">
                    <input type="hidden" name="goal_id" value="<?= (int)$g['id'] ?>">
                    <input type="text" name="current_value" value="<?= e((string)$g['current_value']) ?>" style="width:90px;margin:0" placeholder="مقدار فعلی">
                    <input type="number" name="progress_pct" min="0" max="100" value="<?= (int)$g['progress_pct'] ?>" style="width:80px;margin:0" placeholder="٪">
                    <select name="status" style="width:auto;margin:0">
                        <?php foreach ($gmap as $gk => $gv): ?><option value="<?= e($gk) ?>" <?= $g['status'] === $gk ? 'selected' : '' ?>><?= e($gv) ?></option><?php endforeach; ?>
                    </select>
                    <button class="btn" style="width:auto;padding:6px 12px;margin:0">ثبت</button>
                    <button type="submit" name="action" value="goal_del" onclick="return confirm('حذف شود؟')" class="act-btn act-del">حذف</button>
                </form>
            </details>
        </div>
        <?php endforeach; ?>
    </div>
    <?php else: ?><p class="muted">هنوز هدفی ثبت نشده است.</p><?php endif; ?>

    <div style="display:flex;gap:12px;flex-wrap:wrap">
        <details style="flex:1;min-width:260px">
            <summary style="cursor:pointer;font-weight:700;color:var(--c-primary-dark)">+ افزودن هدف جدید</summary>
            <form method="post" class="grid" style="margin-top:8px">
                <input type="hidden" name="action" value="goal_add">
                <div class="full"><label>عنوان هدف <span class="req">*</span></label><input type="text" name="title" required></div>
                <div><label>محور</label><select name="pillar_id"><option value="">— عمومی —</option><?php foreach ($pillars as $pl): ?><option value="<?= (int)$pl['id'] ?>"><?= e($pl['title']) ?></option><?php endforeach; ?></select></div>
                <div><label>نام شاخص (KPI)</label><input type="text" name="kpi_name"></div>
                <div><label>مقدار هدف</label><input type="text" name="target_value" value="10"></div>
                <div><label>واحد</label><input type="text" name="kpi_unit"></div>
                <div class="full"><button class="btn" style="width:auto">ثبت هدف</button></div>
            </form>
        </details>
        <details style="flex:1;min-width:240px">
            <summary style="cursor:pointer;font-weight:700;color:var(--c-primary-dark)">+ افزودن محور راهبردی</summary>
            <form method="post" style="display:flex;gap:6px;margin-top:8px">
                <input type="hidden" name="action" value="pillar_add">
                <input type="text" name="title" required placeholder="عنوان محور..." style="flex:1;margin:0">
                <button class="btn" style="width:auto;margin:0">افزودن</button>
            </form>
        </details>
    </div>
</div>

<?php elseif ($tab === 'docs'): ?>
<div class="card">
    <h3 style="margin-top:0">مستندات متنی راهبردی</h3>
    <?php foreach ($docs as $d): ?>
    <div class="stp-doc-card">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;flex-wrap:wrap;gap:6px">
            <div><span class="stp-tag"><?= e($d['doc_type']) ?></span> <b style="margin-right:6px"><?= e($d['title']) ?></b></div>
            <form method="post" style="margin:0" onsubmit="return confirm('مستند حذف شود؟')">
                <input type="hidden" name="action" value="doc_del"><input type="hidden" name="doc_id" value="<?= (int)$d['id'] ?>">
                <button class="act-btn act-del">حذف</button>
            </form>
        </div>
        <div style="line-height:1.8;white-space:pre-line"><?= e($d['body']) ?></div>
    </div>
    <?php endforeach; ?>
    <?php if (!$docs): ?><p class="muted">مستند متنی ثبت نشده است.</p><?php endif; ?>

    <details style="margin-top:8px">
        <summary style="cursor:pointer;font-weight:700;color:var(--c-primary-dark)">+ نوشتن مستند راهبردی جدید</summary>
        <form method="post" class="grid" style="margin-top:8px">
            <input type="hidden" name="action" value="doc_add">
            <div><label>نوع</label><select name="doc_type"><?php foreach ($dtypes as $dt): ?><option value="<?= e($dt) ?>"><?= e($dt) ?></option><?php endforeach; ?></select></div>
            <div><label>عنوان <span class="req">*</span></label><input type="text" name="title" required></div>
            <div class="full"><label>متن <span class="req">*</span></label><textarea name="body" rows="4" data-ai="text" required></textarea></div>
            <div class="full"><button class="btn" style="width:auto">ثبت مستند</button></div>
        </form>
    </details>
</div>

<div class="card">
    <h3 style="margin-top:0">فایل‌های پیوست</h3>
    <?php foreach ($files as $f): ?>
        <div style="display:flex;justify-content:space-between;align-items:center;padding:7px 10px;border:1px solid var(--c-line);border-radius:var(--r-sm);margin-bottom:6px">
            <a href="api/module_file.php?t=stp_files&id=<?= (int)$f['id'] ?>&dl=1"><b><?= e($f['title']) ?></b> <small class="muted">(<?= e(file_size_text((int)$f['size'])) ?>)</small></a>
            <form method="post" style="margin:0" onsubmit="return confirm('حذف شود؟')"><input type="hidden" name="action" value="file_del"><input type="hidden" name="file_id" value="<?= (int)$f['id'] ?>"><button class="act-btn act-del">حذف</button></form>
        </div>
    <?php endforeach; ?>
    <form method="post" enctype="multipart/form-data" style="display:flex;gap:8px;flex-wrap:wrap;align-items:end;margin-top:8px">
        <input type="hidden" name="action" value="files_upload">
        <input type="text" name="file_title" placeholder="عنوان فایل (اختیاری)" style="flex:1;min-width:150px;margin:0">
        <input type="file" name="files[]" multiple accept="<?= e('.' . implode(',.', file_allowed_exts())) ?>" required style="flex:2;min-width:200px;margin:0">
        <button class="btn" style="width:auto;margin:0">آپلود</button>
    </form>
</div>

<?php else: ?>
<div class="card">
    <?php if (trim((string)$plan['summary']) !== ''): ?><p style="margin-top:0;line-height:1.8"><?= nl2br(e($plan['summary'])) ?></p><?php endif; ?>
    <div class="stp-grid" style="margin-bottom:12px">
        <div class="stp-box"><h4>چشم‌انداز</h4><div><?= $plan['vision'] !== '' ? nl2br(e($plan['vision'])) : '<span class="muted">—</span>' ?></div></div>
        <div class="stp-box"><h4>مأموریت</h4><div><?= $plan['mission'] !== '' ? nl2br(e($plan['mission'])) : '<span class="muted">—</span>' ?></div></div>
    </div>
    <div class="stp-swot">
        <div class="stp-box"><h4>قوت‌ها (S)</h4><div><?= $swot['strengths'] !== '' ? nl2br(e($swot['strengths'])) : '<span class="muted">—</span>' ?></div></div>
        <div class="stp-box"><h4>ضعف‌ها (W)</h4><div><?= $swot['weaknesses'] !== '' ? nl2br(e($swot['weaknesses'])) : '<span class="muted">—</span>' ?></div></div>
        <div class="stp-box"><h4>فرصت‌ها (O)</h4><div><?= $swot['opportunities'] !== '' ? nl2br(e($swot['opportunities'])) : '<span class="muted">—</span>' ?></div></div>
        <div class="stp-box"><h4>تهدیدها (T)</h4><div><?= $swot['threats'] !== '' ? nl2br(e($swot['threats'])) : '<span class="muted">—</span>' ?></div></div>
    </div>
</div>
<?php endif; ?>
