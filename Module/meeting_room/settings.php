<?php
/**
 * تنظیمات ماژول اتاق جلسات هوشمند — نسخه ساده‌شده با تب و جستجو
 * تب‌ها: ۱) شخصیت و پرامپت ایجنت‌ها  ۲) معرفی ایجنت جدید  ۳) بانک حافظه ۳ لایه
 */
$pdo = db();
mr_ensure_seed($pdo);
$err = '';

$in_settings_tab = (basename($_SERVER['PHP_SELF'] ?? '') === 'settings.php');
$tab = (string)($_GET['sub'] ?? 'agents');
if (!in_array($tab, ['agents', 'new', 'memory'], true)) $tab = 'agents';
$base = $in_settings_tab ? 'settings.php?tab=meeting_room' : 'module_page.php?m=meeting_room&p=settings';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = (string)($_POST['action'] ?? '');

    if ($act === 'mr_agent_save') {
        $aid   = (int)($_POST['agent_id'] ?? 0);
        $name  = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 120);
        $spec  = mb_substr(trim((string)($_POST['specialty'] ?? '')), 0, 150);
        $focus = mb_substr(trim((string)($_POST['focus_areas'] ?? '')), 0, 300);
        $pers  = trim(str_replace("\r", '', (string)($_POST['persona'] ?? '')));
        $sysp  = trim(str_replace("\r", '', (string)($_POST['system_prompt'] ?? '')));
        $temp  = trim(fa_to_en((string)($_POST['temperature_override'] ?? '')));
        if ($temp !== '' && (!is_numeric($temp) || (float)$temp < 0 || (float)$temp > 1.5)) $temp = '';
        $on    = isset($_POST['is_active']) ? 1 : 0;

        if ($name === '') $err = 'نام ایجنت نمی‌تواند خالی باشد.';
        else {
            if ($aid > 0) {
                $pdo->prepare("UPDATE mr_agents SET name=?, specialty=?, focus_areas=?, persona=?, system_prompt=?, temperature_override=?, is_active=? WHERE id=?")
                    ->execute([$name, $spec, $focus, $pers, $sysp, $temp, $on, $aid]);
            } else {
                $code = 'custom_' . substr(md5(uniqid('', true)), 0, 8);
                $pdo->prepare("INSERT INTO mr_agents (code, name, role_type, specialty, focus_areas, persona, system_prompt, temperature_override, is_active, is_core, sort_order) VALUES (?,?,'specialist',?,?,?,?,?,1,0,200)")
                    ->execute([$code, $name, $spec, $focus, $pers, $sysp, $temp]);
            }
            header('Location: ' . $base . '&sub=agents&saved=1');
            exit;
        }
    } elseif ($act === 'mr_agent_del') {
        $pdo->prepare("DELETE FROM mr_agents WHERE id = ? AND is_core = 0")->execute([(int)($_POST['agent_id'] ?? 0)]);
        header('Location: ' . $base . '&sub=agents&saved=1');
        exit;
    } elseif ($act === 'mr_mem_add') {
        $layer = in_array(($_POST['layer'] ?? ''), ['semantic', 'episodic'], true) ? (string)$_POST['layer'] : 'semantic';
        $cat   = mb_substr(trim((string)($_POST['category'] ?? 'قاعده مدیریتی')), 0, 80);
        $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 180);
        $cont  = trim(str_replace("\r", '', (string)($_POST['content'] ?? '')));
        $imp   = max(1, min(5, (int)($_POST['importance'] ?? 4)));
        $pin   = isset($_POST['is_pinned']) ? 1 : 0;
        if ($title === '' || $cont === '') $err = 'عنوان و متن حافظه را وارد کنید.';
        else {
            $pdo->prepare("INSERT INTO mr_memory (layer, category, title, content, importance, is_pinned) VALUES (?,?,?,?,?,?)")
                ->execute([$layer, $cat, $title, $cont, $imp, $pin]);
            header('Location: ' . $base . '&sub=memory&saved=1');
            exit;
        }
    } elseif ($act === 'mr_mem_del') {
        $pdo->prepare("DELETE FROM mr_memory WHERE id = ?")->execute([(int)($_POST['mem_id'] ?? 0)]);
        header('Location: ' . $base . '&sub=memory&saved=1');
        exit;
    }
}

$agents = mr_agents(false);
$memories = $pdo->query("SELECT * FROM mr_memory ORDER BY is_pinned DESC, importance DESC, id DESC LIMIT 40")->fetchAll();
$role_lbl = ['moderator' => 'راهبر جلسه', 'specialist' => 'متخصص'];
?>
<div class="head">
    <h2>حافظه و ایجنت‌ها</h2>
    <?php if (!$in_settings_tab): ?>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <a class="btn" href="module_page.php?m=meeting_room&p=room">+ افزودن جدید</a>
            <a class="light" href="module_page.php?m=meeting_room&p=list">لیست جلسات</a>
        </div>
    <?php endif; ?>
</div>

<?php if (isset($_GET['saved'])): ?><p class="ok">تغییرات با موفقیت ذخیره شد.</p><?php endif; ?>
<?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>

<div class="mr-tabs">
    <a href="<?= e($base) ?>&sub=agents" class="<?= $tab === 'agents' ? 'on' : '' ?>">لیست و شخصیت ایجنت‌ها (<?= count($agents) ?>)</a>
    <a href="<?= e($base) ?>&sub=new" class="<?= $tab === 'new' ? 'on' : '' ?>">+ معرفی ایجنت جدید</a>
    <a href="<?= e($base) ?>&sub=memory" class="<?= $tab === 'memory' ? 'on' : '' ?>">بانک حافظه ۳ لایه (<?= count($memories) ?>)</a>
</div>

<?php if ($tab === 'agents'): ?>
<div class="card">
    <div style="margin-bottom:10px">
        <input type="text" id="mr_ag_search" placeholder="جستجوی سریع نام یا تخصص ایجنت..." oninput="mrFilterAgents(this.value)">
    </div>
    <div style="display:flex;flex-direction:column;gap:8px" id="mr_ag_rows">
    <?php foreach ($agents as $ag):
        $ag_col = mr_agent_color((int)$ag['id'], $ag['role_type'], $ag['code']);
        $ag_ch = mb_substr(trim((string)$ag['name']), 0, 1) ?: 'ا';
    ?>
        <details class="mr-ag-row" style="border:1px solid var(--c-line);border-radius:var(--r-sm);padding:10px 12px;background:var(--surface-2,var(--surface))">
            <summary style="cursor:pointer;display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap">
                <div style="display:flex;align-items:center;gap:10px;min-width:0">
                    <span class="tg-av" style="width:32px;height:32px;font-size:12.5px;background:<?= e($ag_col) ?>"><?= e($ag_ch) ?></span>
                    <div>
                        <b style="color:<?= e($ag_col) ?>"><?= e($ag['name']) ?></b>
                        <span class="mr-pill" style="margin-right:6px"><?= e($role_lbl[$ag['role_type']] ?? $ag['role_type']) ?></span>
                        <div class="muted" style="font-size:12px"><?= e($ag['specialty']) ?></div>
                    </div>
                </div>
                <span class="mr-pill"><?= (int)$ag['is_active'] === 1 ? 'فعال' : 'غیرفعال' ?></span>
            </summary>

            <form method="post" class="grid" style="margin-top:12px">
                <input type="hidden" name="action" value="mr_agent_save">
                <input type="hidden" name="agent_id" value="<?= (int)$ag['id'] ?>">
                <div><label>نام ایجنت</label><input type="text" name="name" value="<?= e($ag['name']) ?>" required></div>
                <div><label>تخصص</label><input type="text" name="specialty" value="<?= e($ag['specialty']) ?>"></div>
                <div><label>حوزه تمرکز</label><input type="text" name="focus_areas" value="<?= e($ag['focus_areas']) ?>"></div>
                <div><label>دمای اختصاصی (خالی = هوشمند)</label><input type="text" name="temperature_override" value="<?= e($ag['temperature_override']) ?>"></div>
                <div class="full"><label>شخصیت (Persona)</label><textarea name="persona" rows="2"><?= e($ag['persona']) ?></textarea></div>
                <div class="full"><label>دستورالعمل سیستمی (System Prompt)</label><textarea name="system_prompt" rows="3"><?= e($ag['system_prompt']) ?></textarea></div>
                <div class="full" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">
                    <label style="display:flex;gap:6px;align-items:center;font-weight:normal;margin:0">
                        <input type="checkbox" name="is_active" value="1" <?= (int)$ag['is_active'] === 1 ? 'checked' : '' ?> style="width:auto">
                        فعال برای حضور در جلسات
                    </label>
                    <button class="btn" style="width:auto">ذخیره</button>
                </div>
            </form>
            <?php if ((int)$ag['is_core'] === 0): ?>
            <form method="post" style="margin-top:6px" onsubmit="return confirm('این ایجنت حذف شود؟')">
                <input type="hidden" name="action" value="mr_agent_del">
                <input type="hidden" name="agent_id" value="<?= (int)$ag['id'] ?>">
                <button class="act-btn act-del">حذف</button>
            </form>
            <?php endif; ?>
        </details>
    <?php endforeach; ?>
    </div>
</div>
<script>
function mrFilterAgents(q) {
    q = (q || '').trim().toLowerCase();
    document.querySelectorAll('#mr_ag_rows .mr-ag-row').forEach(function (el) {
        el.style.display = !q || el.textContent.toLowerCase().indexOf(q) !== -1 ? '' : 'none';
    });
}
</script>

<?php elseif ($tab === 'new'): ?>
<div class="card">
    <h3 style="margin-top:0">معرفی ایجنت متخصص جدید</h3>
    <form method="post" class="grid">
        <input type="hidden" name="action" value="mr_agent_save">
        <input type="hidden" name="agent_id" value="0">
        <div><label>نام و عنوان ایجنت <span class="req">*</span></label><input type="text" name="name" required placeholder="مثلا: کارشناس تجهیزات تصویربرداری"></div>
        <div><label>تخصص علمی</label><input type="text" name="specialty"></div>
        <div><label>حوزه‌های تمرکز</label><input type="text" name="focus_areas"></div>
        <div><label>دمای اختصاصی (اختیاری)</label><input type="text" name="temperature_override" placeholder="خالی = هوشمند"></div>
        <div class="full"><label>شخصیت و سبک تفکر (Persona)</label><textarea name="persona" rows="2"></textarea></div>
        <div class="full"><label>دستورالعمل سیستمی (System Prompt)</label><textarea name="system_prompt" rows="3"></textarea></div>
        <div class="full"><button class="btn" style="width:auto">افزودن ایجنت به شورا</button></div>
    </form>
</div>

<?php else: ?>
<div class="card">
    <h3 style="margin-top:0">بانک حافظه ۳ لایه سازمانی</h3>
    <?php if ($memories): ?>
    <div class="wrap" style="margin-bottom:14px">
        <table>
            <tr><th>لایه</th><th>عنوان و محتوا</th><th>عملیات</th></tr>
            <?php foreach ($memories as $mm): ?>
            <tr>
                <td style="white-space:nowrap"><span class="mr-pill"><?= $mm['layer'] === 'semantic' ? 'معنایی (لایه ۳)' : ($mm['layer'] === 'episodic' ? 'رویدادی (لایه ۲)' : 'کاری (لایه ۱)') ?></span></td>
                <td style="text-align:right"><b><?= e($mm['title']) ?></b><?= (int)$mm['is_pinned'] ? ' ★' : '' ?><div class="muted" style="font-size:12px"><?= e($mm['content']) ?></div></td>
                <td>
                    <form method="post" style="margin:0" onsubmit="return confirm('از حافظه حذف شود؟')">
                        <input type="hidden" name="action" value="mr_mem_del">
                        <input type="hidden" name="mem_id" value="<?= (int)$mm['id'] ?>">
                        <button class="act-btn act-del">حذف</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <?php endif; ?>

    <form method="post" class="grid">
        <input type="hidden" name="action" value="mr_mem_add">
        <div>
            <label>لایه حافظه</label>
            <select name="layer">
                <option value="semantic">لایه ۳ — حافظه معنایی (اصل/خط‌مشی ماندگار)</option>
                <option value="episodic">لایه ۲ — حافظه رویدادی (تجربه و رویداد قبلی)</option>
            </select>
        </div>
        <div><label>دسته‌بندی</label><input type="text" name="category" value="قاعده سازمانی"></div>
        <div><label>عنوان <span class="req">*</span></label><input type="text" name="title" required></div>
        <div><label>اهمیت (۱ تا ۵)</label><input type="number" name="importance" min="1" max="5" value="4"></div>
        <div class="full"><label>متن قاعده یا تجربه <span class="req">*</span></label><textarea name="content" rows="2" required></textarea></div>
        <div class="full" style="display:flex;justify-content:space-between;align-items:center">
            <label style="display:flex;gap:6px;align-items:center;font-weight:normal;margin:0"><input type="checkbox" name="is_pinned" value="1" checked style="width:auto"> سنجاق در همه جلسات</label>
            <button class="btn" style="width:auto">ثبت در حافظه</button>
        </div>
    </form>
</div>
<?php endif; ?>
