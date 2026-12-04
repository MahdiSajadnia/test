<?php
/**
 * تب «کاربران و نقش‌ها»: افزودن، ویرایش (نام، نقش، رمز، فعال/غیرفعال) و حذف کاربر
 * نقش‌ها در تابع roles() فایل inc/core/functions.php تعریف شده‌اند.
 * دسترسی به ماژول‌ها: تیک‌باکس هر ماژول (ستون users.modules؛ NULL = همه‌ی ماژول‌ها، حتی ماژول‌های بعدی). مدیر همیشه به همه دسترسی دارد.
 */
$all_mods = [];                                       // نام ماژول => عنوان (بدون توجه به دسترسی خودِ مدیر)
foreach (modules_all() as $mk => $mm) $all_mods[$mk] = $mm['menu_title'] ?? $mm['title'] ?? $mk;
// متن ستون «ماژول‌ها» در جدول: همه / فهرست عنوان‌ها / هیچ
$mods_text = function ($role, $val) use ($all_mods) {
    if ($role === 'admin' || $val === null) return 'همه';
    $keys = array_filter(explode(',', (string)$val), 'strlen');
    $names = [];
    foreach ($keys as $k) if (isset($all_mods[$k])) $names[] = $all_mods[$k];
    return $names ? implode('، ', $names) : 'هیچ';
};
$err   = '';
$me    = (int)$_SESSION['user_id'];
$roles = roles();
$form  = null;                                        // مقادیر فرم
$edit_id = (int)($_GET['edit'] ?? 0);

// تعداد مدیران فعال به‌جز یک کاربر مشخص (برای جلوگیری از قفل شدن سیستم)
$other_admins = function ($uid) {
    $st = db()->prepare("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1 AND id != ?");
    $st->execute([$uid]);
    return (int)$st->fetchColumn();
};

// گرفتن یک کاربر
$get_user = function ($uid) {
    $st = db()->prepare("SELECT id, username, full_name, role, is_active, modules FROM users WHERE id = ?");
    $st->execute([$uid]);
    return $st->fetch();
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $uid    = (int)($_POST['user_id'] ?? 0);

    // ---------- حذف ----------
    if ($action === 'delete_user') {
        $u = $get_user($uid);
        if ($uid === $me) {
            $err = 'نمی‌توانید حساب خودتان را حذف کنید.';
        } elseif ($u && $u['role'] === 'admin' && $u['is_active'] && !$other_admins($uid)) {
            $err = 'حداقل یک مدیر فعال باید باقی بماند.';
        } else {
            db()->prepare("DELETE FROM users WHERE id = ?")->execute([$uid]);
            log_action('حذف کاربر', $u ? $u['username'] : '#' . $uid);
            header('Location: settings.php?tab=users&saved=1');
            exit;
        }
    }

    // ---------- افزودن / ویرایش ----------
    if ($action === 'save_user') {
        $form = [
            'username'  => trim($_POST['username'] ?? ''),
            'full_name' => trim($_POST['full_name'] ?? ''),
            'role'      => $_POST['role'] ?? 'user',
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ];
        // ماژول‌های تیک‌خورده (فقط نام‌های معتبر)؛ همه‌ی ماژول‌ها تیک خورده باشد ← NULL (= همه، حتی ماژول‌های آینده)
        $picked = array_values(array_intersect(array_keys($all_mods), array_map('strval', (array)($_POST['mods'] ?? []))));
        $form['modules'] = (count($picked) === count($all_mods)) ? null : implode(',', $picked);
        $password = $_POST['password'] ?? '';
        $current  = $uid ? $get_user($uid) : null;

        // مدیر نمی‌تواند نقش یا وضعیت خودش را عوض کند (جلوگیری از قفل شدن)
        if ($uid === $me && $current) {
            $form['role'] = $current['role'];
            $form['is_active'] = 1;
        }
        if ($form['role'] === 'admin') $form['modules'] = null;       // مدیر همیشه همه‌ی ماژول‌ها

        $dup = db()->prepare("SELECT COUNT(*) FROM users WHERE username = ? AND id != ?");
        $dup->execute([$form['username'], $uid]);

        if (!preg_match('/^[A-Za-z0-9_.]{3,30}$/', $form['username'])) {
            $err = 'نام کاربری فقط حروف انگلیسی، عدد، نقطه و _ و بین 3 تا 30 کاراکتر باشد.';
        } elseif ($dup->fetchColumn()) {
            $err = 'این نام کاربری قبلا ثبت شده است.';
        } elseif (!isset($roles[$form['role']])) {
            $err = 'نقش نامعتبر است.';
        } elseif ((!$uid || $password !== '') && (strlen($password) < 8 || $password === 'admin123' || strtolower($password) === strtolower($form['username']))) {
            $err = 'رمز عبور حداقل 8 کاراکتر باشد و نباید رمز پیش‌فرض (admin123) یا همان نام کاربری باشد.';
        } elseif ($current && $current['role'] === 'admin' && $current['is_active']
                  && ($form['role'] !== 'admin' || !$form['is_active']) && !$other_admins($uid)) {
            $err = 'حداقل یک مدیر فعال باید باقی بماند.';
        } else {
            if ($uid) {
                // ویرایش: رمز فقط اگر وارد شده باشد تغییر می‌کند
                db()->prepare("UPDATE users SET username = ?, full_name = ?, role = ?, is_active = ?, modules = ? WHERE id = ?")
                    ->execute([$form['username'], $form['full_name'], $form['role'], $form['is_active'], $form['modules'], $uid]);
                if ($password !== '') {
                    db()->prepare("UPDATE users SET password = ? WHERE id = ?")
                        ->execute([password_hash($password, PASSWORD_DEFAULT), $uid]);
                    if ($uid === $me) unset($_SESSION['weak_pw']);          // رمز خودش را عوض کرد: هشدار رمز پیش‌فرض برداشته شود
                }
                log_action('ویرایش کاربر', $form['username'] . ($password !== '' ? ' (تغییر رمز)' : ''));
            } else {
                db()->prepare("INSERT INTO users (username, password, full_name, role, is_active, modules, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)")
                    ->execute([$form['username'], password_hash($password, PASSWORD_DEFAULT),
                               $form['full_name'], $form['role'], $form['is_active'], $form['modules'], me_id()]);
                log_action('تعریف کاربر', $form['username'] . ' - نقش: ' . ($roles[$form['role']] ?? $form['role']));
            }
            header('Location: settings.php?tab=users&saved=1');
            exit;
        }
        $edit_id = $uid;                              // خطا داشت: فرم همان حالت بماند
    }
}

// مقادیر فرم: ویرایش کاربر انتخاب‌شده، یا فرم خالی برای کاربر جدید
if ($form === null) {
    $row  = $edit_id ? $get_user($edit_id) : null;
    $form = $row ?: ['username' => '', 'full_name' => '', 'role' => 'user', 'is_active' => 1, 'modules' => null];
    if (!$row) $edit_id = 0;
}

$users = db()->query("SELECT id, username, full_name, role, is_active, modules, created_by FROM users ORDER BY id")->fetchAll();

// خروجی اکسل (xlsx) فهرست کاربران (بدون رمز)
if (($_GET['export'] ?? '') === 'xlsx') {
    $xrows = [];
    foreach ($users as $u) {
        $xrows[] = [$u['username'], $u['full_name'], $roles[$u['role']] ?? $u['role'], $u['is_active'] ? 'فعال' : 'غیرفعال', $u['created_by'] ? who($u['created_by']) : ''];
    }
    xlsx_send(dl_name(['کاربران', dl_today()]), 'کاربران', ['نام کاربری', 'نام', 'نقش', 'وضعیت', 'تعریف‌کننده'], $xrows);
}
?>
<?php if (isset($_GET['saved'])): ?><p class="ok">تغییرات ذخیره شد.</p><?php endif; ?>

<div class="card">
    <h3>کاربران سیستم <a class="btn" style="float:left;font-size:13px;padding:5px 12px" href="settings.php?tab=users&export=xlsx">خروجی اکسل</a></h3>
    <div class="wrap">
        <table>
            <tr><th>نام کاربری</th><th>نام</th><th>نقش</th><th>ماژول‌های مجاز</th><th>وضعیت</th><th>تعریف‌کننده</th><th>عملیات</th></tr>
            <?php foreach ($users as $u): ?>
            <tr>
                <td><?= e($u['username']) ?></td>
                <td><?= e($u['full_name']) ?></td>
                <td><?= e($roles[$u['role']] ?? $u['role']) ?></td>
                <td class="muted" style="font-size:12px"><?= e($mods_text($u['role'], $u['modules'])) ?></td>
                <td><span class="badge <?= $u['is_active'] ? 'on' : 'off' ?>"><?= $u['is_active'] ? 'فعال' : 'غیرفعال' ?></span></td>
                <td><?= $u['created_by'] ? e(who($u['created_by'])) : '<span class="muted">سیستم / نامشخص</span>' ?></td>
                <td>
                    <div class="act-btns">
                        <a class="act-btn act-edit" href="settings.php?tab=users&edit=<?= $u['id'] ?>">ویرایش</a>
                        <?php if ((int)$u['id'] !== $me): ?>
                        <form method="post" onsubmit="return confirm('این کاربر حذف شود؟')">
                            <input type="hidden" name="action" value="delete_user">
                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                            <button class="act-btn act-del del">حذف</button>
                        </form>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
</div>

<div class="box stack">
    <h3><?= $edit_id ? 'ویرایش کاربر' : 'افزودن کاربر' ?></h3>
    <?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>

    <form method="post" action="settings.php?tab=users<?= $edit_id ? '&edit=' . $edit_id : '' ?>">
        <input type="hidden" name="action" value="save_user">
        <input type="hidden" name="user_id" value="<?= $edit_id ?>">

        <label>نام کاربری (انگلیسی)</label>
        <input type="text" name="username" value="<?= e($form['username']) ?>" required autocomplete="off">

        <label>نام و نام خانوادگی</label>
        <input type="text" name="full_name" value="<?= e($form['full_name']) ?>">

        <label><?= $edit_id ? 'رمز عبور جدید (خالی = بدون تغییر)' : 'رمز عبور' ?></label>
        <input type="password" name="password" autocomplete="new-password" <?= $edit_id ? '' : 'required' ?>>

        <?php $self = ($edit_id === $me); ?>
        <label>نقش</label>
        <select name="role" <?= $self ? 'disabled' : '' ?>>
            <?php foreach ($roles as $key => $title): ?>
                <option value="<?= e($key) ?>" <?= $form['role'] === $key ? 'selected' : '' ?>><?= e($title) ?></option>
            <?php endforeach; ?>
        </select>

        <!-- دسترسی به ماژول‌ها: کاربر فقط ماژول‌های تیک‌خورده را در منو، پرونده‌ی اشخاص و داشبورد می‌بیند (مدیر همیشه همه را) -->
        <?php
            $cur_mods = $form['modules'] === null ? array_keys($all_mods) : array_filter(explode(',', (string)$form['modules']), 'strlen');
        ?>
        <label>دسترسی به ماژول‌ها <span class="hint">(برای نقش «مدیر» همه‌ی ماژول‌ها همیشه فعال است)</span></label>
        <div id="mods_box" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:4px 12px;border:1px solid #d1d5db;border-radius:6px;padding:8px 10px;background:#fff">
            <?php foreach ($all_mods as $mk => $mt): ?>
                <label style="margin:0;display:flex;gap:6px;align-items:center"><input type="checkbox" name="mods[]" value="<?= e($mk) ?>" style="width:auto" <?= in_array($mk, $cur_mods, true) ? 'checked' : '' ?>> <?= e($mt) ?></label>
            <?php endforeach; ?>
        </div>
        <button type="button" class="light" id="mods_all" style="width:auto;margin-top:6px;padding:5px 12px">تیک / برداشتن همه</button>
        <script>
            document.getElementById('mods_all').addEventListener('click', function () {
                var c = document.querySelectorAll('#mods_box input'), on = false;
                Array.prototype.forEach.call(c, function (x) { if (!x.checked) on = true; });   // اگر حتی یکی خالی است ← همه تیک
                Array.prototype.forEach.call(c, function (x) { x.checked = on; });
            });
        </script>

        <label>
            <input type="checkbox" name="is_active" value="1" style="width:auto" <?= $form['is_active'] ? 'checked' : '' ?> <?= $self ? 'disabled' : '' ?>>
            کاربر فعال است
        </label>
        <?php if ($self): ?><p class="hint">نقش و وضعیت حساب خودتان قابل تغییر نیست.</p><?php endif; ?>

        <button class="btn"><?= $edit_id ? 'ذخیره تغییرات' : 'افزودن کاربر' ?></button>
        <?php if ($edit_id): ?><p><a href="settings.php?tab=users">← افزودن کاربر جدید</a></p><?php endif; ?>
    </form>
</div>
