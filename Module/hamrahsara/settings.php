<?php
/** تنظیمات ماژول همراه‌سرا (فقط مدیر): ساختمان‌ها (اتاق‌ها) و کاربران همراه‌سرا */
$self = 'settings.php?tab=modules&mod=hamrahsara';
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['action'] ?? '';
    $sid = (int)($_POST['shelter_id'] ?? 0);
    if ($a === 'add_shelter') {
        $name = trim((string)($_POST['name'] ?? ''));
        $fl = max(0, min(30, (int)fa_to_en((string)($_POST['floors'] ?? '0')))); $per = max(0, min(60, (int)fa_to_en((string)($_POST['per_floor'] ?? '0'))));
        if ($name === '') $err = 'نام ساختمان را وارد کنید.';
        else { db()->prepare("INSERT INTO hs_shelters (name) VALUES (?)")->execute([mb_substr($name, 0, 120)]); $id = (int)db()->lastInsertId();
               if ($fl && $per) hs_add_rooms($id, $fl, $per); log_action('همراه‌سرا: ساختمان جدید', $name); header('Location: ' . $self . '&saved=1'); exit; }
    } elseif ($a === 'edit_shelter' && $sid) {
        db()->prepare("UPDATE hs_shelters SET name = ?, active = ? WHERE id = ?")->execute([mb_substr(trim((string)$_POST['name']), 0, 120), empty($_POST['active']) ? 0 : 1, $sid]);
        header('Location: ' . $self . '&saved=1'); exit;
    } elseif ($a === 'add_floor' && $sid) {                      // طبقه‌ی جدید (یا واحد تازه به طبقه‌ی موجود) با هر تعداد واحد
        $cnt = max(1, min(60, (int)fa_to_en((string)($_POST['units'] ?? '1'))));
        $mx = db()->prepare("SELECT COALESCE(MAX(floor),0) FROM hs_rooms WHERE shelter_id = ?"); $mx->execute([$sid]);
        $fn = (int)fa_to_en((string)($_POST['floor'] ?? '')); if ($fn < 1) $fn = (int)$mx->fetchColumn() + 1;
        hs_add_floor($sid, min(99, $fn), $cnt); log_action('همراه‌سرا: افزودن واحد', 'ساختمان #' . $sid . ' طبقه ' . $fn . ' × ' . $cnt);
        header('Location: ' . $self . '&saved=1&open=' . $sid); exit;
    } elseif ($a === 'save_floor' && $sid) {                     // ذخیره‌ی شماره/اسم/فعال‌بودن/حذف همه‌ی واحدهای یک طبقه
        $fl = (int)($_POST['floor'] ?? 0);
        $q = db()->prepare("SELECT id, number FROM hs_rooms WHERE shelter_id = ? AND floor = ?"); $q->execute([$sid, $fl]);
        $mine = []; foreach ($q->fetchAll() as $r) $mine[(int)$r['id']] = $r['number'];
        $taken = db()->prepare("SELECT COUNT(*) FROM hs_rooms WHERE shelter_id = ? AND number = ? AND id <> ?");
        $hasst = db()->prepare("SELECT COUNT(*) FROM hs_stays WHERE room_id = ?");
        $note = [];
        foreach ((array)($_POST['number'] ?? []) as $rid => $no) {
            $rid = (int)$rid; if (!isset($mine[$rid])) continue;
            if (!empty($_POST['del'][$rid])) {
                $hasst->execute([$rid]);
                if ((int)$hasst->fetchColumn()) { db()->prepare("UPDATE hs_rooms SET active = 0 WHERE id = ?")->execute([$rid]); $note[] = 'واحد ' . $mine[$rid] . ' سابقه‌ی اقامت دارد؛ حذف نشد و غیرفعال شد.'; }
                else db()->prepare("DELETE FROM hs_rooms WHERE id = ?")->execute([$rid]);
                continue;
            }
            $no = mb_substr(trim(fa_to_en((string)$no)), 0, 20);
            $taken->execute([$sid, $no, $rid]);
            if ($no === '' || (int)$taken->fetchColumn()) { $note[] = 'شماره‌ی واحد ' . $mine[$rid] . ' خالی یا تکراری بود و تغییر نکرد.'; $no = $mine[$rid]; }
            $nm = mb_substr(trim((string)($_POST['name'][$rid] ?? '')), 0, 80);
            db()->prepare("UPDATE hs_rooms SET number = ?, name = ?, active = ? WHERE id = ?")->execute([$no, $nm !== '' ? $nm : null, empty($_POST['active'][$rid]) ? 0 : 1, $rid]);
        }
        log_action('همراه‌سرا: ویرایش واحدهای طبقه', 'ساختمان #' . $sid . ' طبقه ' . $fl);
        header('Location: ' . $self . '&saved=1&open=' . $sid . ($note ? '&note=' . urlencode(implode(' ', $note)) : '')); exit;
    } elseif ($a === 'add_user') {
        $un = trim((string)($_POST['username'] ?? '')); $pw = (string)($_POST['password'] ?? ''); $fn = trim((string)($_POST['full_name'] ?? ''));
        $ex = db()->prepare("SELECT COUNT(*) FROM users WHERE username = ?"); $ex->execute([$un]);
        if (!preg_match('/^[A-Za-z0-9_.\-]{3,50}$/', $un)) $err = 'نام کاربری فقط حروف انگلیسی/عدد (حداقل ۳ کاراکتر) باشد.';
        elseif ($ex->fetchColumn()) $err = 'این نام کاربری قبلاً وجود دارد.';
        elseif (strlen($pw) < 8 || strtolower($pw) === strtolower($un)) $err = 'رمز عبور حداقل ۸ کاراکتر و غیر از نام کاربری باشد.';
        elseif (!$sid) $err = 'ساختمان را انتخاب کنید.';
        else {
            db()->prepare("INSERT INTO users (username, password, full_name, role, is_active, modules, created_by) VALUES (?, ?, ?, 'user', 1, 'hamrahsara', ?)")
                ->execute([$un, password_hash($pw, PASSWORD_DEFAULT), $fn !== '' ? $fn : $un, me_id()]);
            db()->prepare("INSERT INTO hs_caretakers (user_id, shelter_id) VALUES (?, ?)")->execute([(int)db()->lastInsertId(), $sid]);
            log_action('همراه‌سرا: کاربر جدید', $un); header('Location: ' . $self . '&saved=1'); exit;
        }
    } elseif ($a === 'edit_user') {
        $uid = (int)($_POST['user_id'] ?? 0);
        if ($uid && $sid) db()->prepare("UPDATE hs_caretakers SET shelter_id = ? WHERE user_id = ?")->execute([$sid, $uid]);
        db()->prepare("UPDATE users SET is_active = ? WHERE id = ? AND role <> 'admin'")->execute([empty($_POST['active']) ? 0 : 1, $uid]);
        $pw = (string)($_POST['password'] ?? '');
        if ($pw !== '') { if (strlen($pw) < 8) { $err = 'رمز جدید حداقل ۸ کاراکتر باشد.'; } else db()->prepare("UPDATE users SET password = ? WHERE id = ? AND role <> 'admin'")->execute([password_hash($pw, PASSWORD_DEFAULT), $uid]); }
        if (!$err) { header('Location: ' . $self . '&saved=1'); exit; }
    }
}
$shelters = db()->query("SELECT h.*, (SELECT COUNT(*) FROM hs_rooms r WHERE r.shelter_id = h.id AND r.active = 1) rooms FROM hs_shelters h ORDER BY h.id")->fetchAll();
$users = db()->query("SELECT u.id, u.username, u.full_name, u.is_active, c.shelter_id FROM hs_caretakers c JOIN users u ON u.id = c.user_id ORDER BY u.id")->fetchAll();
$rooms_all = [];     // [shelter_id][floor] => [واحدها]
foreach (db()->query("SELECT r.*, (SELECT COUNT(*) FROM hs_stays s WHERE s.room_id = r.id AND s.check_out IS NULL) busy FROM hs_rooms r ORDER BY r.shelter_id, r.floor, r.number")->fetchAll() as $r) $rooms_all[$r['shelter_id']][$r['floor']][] = $r;
$open_sid = (int)($_GET['open'] ?? 0);
$opts = function ($sel) use ($shelters) { $o = ''; foreach ($shelters as $s) $o .= '<option value="' . (int)$s['id'] . '"' . ((int)$sel === (int)$s['id'] ? ' selected' : '') . '>' . e($s['name']) . '</option>'; return $o; };
?>
<div class="box stack wide">
    <?php if (isset($_GET['saved'])): ?><p class="ok">ذخیره شد.</p><?php endif; ?>
    <?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>
    <?php if (!empty($_GET['note'])): ?><p class="hint"><?= e($_GET['note']) ?></p><?php endif; ?>

    <h3 style="margin-top:0">ساختمان‌های همراه‌سرا</h3>
    <?php foreach ($shelters as $s): ?>
    <form method="post" class="cnadd" style="margin-bottom:8px">
        <input type="hidden" name="action" value="edit_shelter"><input type="hidden" name="shelter_id" value="<?= (int)$s['id'] ?>">
        <input type="text" name="name" value="<?= e($s['name']) ?>" required>
        <span class="muted" style="white-space:nowrap"><?= (int)$s['rooms'] ?> واحد</span>
        <label style="display:flex;gap:6px;align-items:center;white-space:nowrap"><input type="checkbox" name="active" value="1" style="width:auto" <?= $s['active'] ? 'checked' : '' ?>> فعال</label>
        <button class="btn">ذخیره</button>
    </form>
    <details class="hs-floors" style="margin:0 0 18px" <?= $open_sid === (int)$s['id'] ? 'open' : '' ?>>
        <summary style="cursor:pointer;font-weight:700">طبقه‌ها و واحدها (<?= count($rooms_all[$s['id']] ?? []) ?> طبقه)</summary>
        <?php foreach (array_reverse($rooms_all[$s['id']] ?? [], true) as $fn => $units): ?>
        <form method="post" class="card" style="margin:10px 0">
            <input type="hidden" name="action" value="save_floor"><input type="hidden" name="shelter_id" value="<?= (int)$s['id'] ?>"><input type="hidden" name="floor" value="<?= (int)$fn ?>">
            <b>طبقه <?= hs_fa($fn) ?></b> <span class="muted">(<?= count($units) ?> واحد)</span>
            <?php foreach ($units as $r): ?>
            <div class="cnadd" style="margin-top:6px">
                <input type="text" name="number[<?= (int)$r['id'] ?>]" value="<?= e($r['number']) ?>" style="max-width:90px" title="شماره‌ی واحد" dir="ltr">
                <input type="text" name="name[<?= (int)$r['id'] ?>]" value="<?= e((string)$r['name']) ?>" placeholder="اسم واحد (اختیاری؛ خالی = نمایش شماره)" maxlength="80">
                <label style="display:flex;gap:6px;align-items:center;white-space:nowrap"><input type="checkbox" name="active[<?= (int)$r['id'] ?>]" value="1" style="width:auto" <?= $r['active'] ? 'checked' : '' ?>> فعال</label>
                <label style="display:flex;gap:6px;align-items:center;white-space:nowrap;color:#b3261e"><input type="checkbox" name="del[<?= (int)$r['id'] ?>]" value="1" style="width:auto" <?= $r['busy'] ? 'disabled title="مقیم دارد"' : '' ?>> حذف</label>
            </div>
            <?php endforeach; ?>
            <button class="btn" style="margin-top:10px">ذخیره‌ی طبقه <?= hs_fa($fn) ?></button>
        </form>
        <?php endforeach; ?>
        <form method="post" class="cnadd" style="margin-top:10px">
            <input type="hidden" name="action" value="add_floor"><input type="hidden" name="shelter_id" value="<?= (int)$s['id'] ?>">
            <span class="muted">طبقه‌ی جدید:</span>
            <input type="text" name="floor" placeholder="شماره‌ی طبقه (خالی = بعدی)" inputmode="numeric" style="max-width:170px">
            <input type="text" name="units" value="4" placeholder="تعداد واحد" inputmode="numeric" style="max-width:110px" title="تعداد واحد این طبقه">
            <button class="light">افزودن</button>
        </form>
        <p class="hint">هر طبقه تعداد واحد دلخواه دارد. واحدِ بی‌اسم با شماره (مثلاً ۳۰۳) نمایش داده می‌شود. واحدی که سابقه‌ی اقامت دارد حذف نمی‌شود، فقط غیرفعال می‌شود.</p>
    </details>
    <?php endforeach; ?>
    <form method="post" class="cnadd">
        <input type="hidden" name="action" value="add_shelter">
        <input type="text" name="name" placeholder="نام ساختمان جدید" required>
        <input type="text" name="floors" placeholder="تعداد طبقه" inputmode="numeric" style="max-width:110px"><input type="text" name="per_floor" placeholder="اتاق در هر طبقه" inputmode="numeric" style="max-width:130px">
        <button class="btn">+ ساختمان</button>
    </form>
    <p class="hint">واحدها با شماره‌ی طبقه×۱۰۰ + ترتیب (۱۰۱، ۱۰۲، ۲۰۱) ساخته می‌شوند؛ بعد از ساخت می‌توانید شماره و اسم هر واحد را عوض کنید و طبقه‌ی دیگر با تعداد واحد متفاوت بسازید.</p>

    <h3 style="margin:26px 0 8px">کاربران همراه‌سرا</h3>
    <?php $hs_link = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? '') . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/hamrahsara'; ?>
    <p class="muted" style="margin:0 0 10px">پنل مسئولان (ورود از همان صفحه‌ی ورود عمومی؛ بعد از ورود خودکار به این آدرس می‌روند): <a href="<?= e($hs_link) ?>" target="_blank" dir="ltr"><b><?= e($hs_link) ?></b></a> — کاربران این بخش در همان جدول کاربران اصلی ثبت می‌شوند و فقط به همراه‌سرا (و ساختمان خودشان) دسترسی دارند.</p>
    <p class="hint">هر کاربر فقط به ماژول همراه‌سرا و ساختمان خودش دسترسی دارد.</p>
    <?php foreach ($users as $u): ?>
    <form method="post" class="cnadd" style="margin-bottom:8px">
        <input type="hidden" name="action" value="edit_user"><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
        <b style="white-space:nowrap"><?= e($u['full_name']) ?> <span class="muted" dir="ltr">(<?= e($u['username']) ?>)</span></b>
        <select name="shelter_id"><?= $opts($u['shelter_id']) ?></select>
        <input type="text" name="password" placeholder="رمز جدید (اختیاری)" autocomplete="new-password">
        <label style="display:flex;gap:6px;align-items:center;white-space:nowrap"><input type="checkbox" name="active" value="1" style="width:auto" <?= $u['is_active'] ? 'checked' : '' ?>> فعال</label>
        <button class="btn">ذخیره</button>
    </form>
    <?php endforeach; ?>
    <?php if ($shelters): ?>
    <form method="post" class="cnadd">
        <input type="hidden" name="action" value="add_user">
        <input type="text" name="full_name" placeholder="نام و نام خانوادگی">
        <input type="text" name="username" placeholder="نام کاربری (انگلیسی)" dir="ltr" required autocomplete="off">
        <input type="text" name="password" placeholder="رمز (حداقل ۸ کاراکتر)" dir="ltr" required autocomplete="new-password">
        <select name="shelter_id"><?= $opts(0) ?></select>
        <button class="btn">+ کاربر همراه‌سرا</button>
    </form>
    <?php else: ?><p class="hint">اول یک ساختمان تعریف کنید.</p><?php endif; ?>
</div>
