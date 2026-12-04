<?php
/**
 * تب «لاگ فعالیت‌ها»: آخرین N رویداد (چه کسی، کی، چه کاری)
 * تعداد نمایش با کلید log_limit در settings ذخیره می‌شود (پیش‌فرض 200).
 */
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $n = (int)fa_to_en($_POST['log_limit'] ?? '');
    if ($n < 10 || $n > 5000) {
        $err = 'تعداد لاگ باید بین 10 تا 5000 باشد.';
    } else {
        save_setting('log_limit', (string)$n);
        header('Location: settings.php?tab=logs&saved=1');
        exit;
    }
}

// فیلترهای اختیاری لاگ (کاربر، بازه تاریخ شمسی، جستجو)
$q_f    = trim((string)($_GET['q'] ?? ''));
$user_f = trim((string)($_GET['user'] ?? ''));
$from_f = trim(fa_to_en((string)($_GET['from'] ?? '')));
$to_f   = trim(fa_to_en((string)($_GET['to'] ?? '')));
$from_g = $from_f !== '' ? parse_jalali($from_f) : false;
$to_g   = $to_f   !== '' ? parse_jalali($to_f)   : false;

$where = '1'; $par = [];
if ($user_f !== '') {
    $where .= ' AND user_name LIKE :uf';
    $par['uf'] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $user_f) . '%';
}
if ($from_g !== false) { $where .= ' AND created_at >= :lf'; $par['lf'] = $from_g . ' 00:00:00'; } else $from_f = '';
if ($to_g   !== false) { $where .= ' AND created_at <= :lt'; $par['lt'] = $to_g . ' 23:59:59'; }   else $to_f = '';
if ($q_f !== '') {
    $where .= " AND CONCAT_WS(' ', user_name, action, detail) LIKE :lq";
    $par['lq'] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q_f) . '%';
}

// خروجی اکسل (xlsx) همین لاگ‌ها
if (($_GET['export'] ?? '') === 'xlsx') {
    $xrows = [];
    $ex = db()->prepare("SELECT * FROM logs WHERE $where ORDER BY id DESC LIMIT " . log_limit());
    $ex->execute($par);
    foreach ($ex->fetchAll() as $l) {
        $xrows[] = [to_jalali(substr($l['created_at'], 0, 10)) . ' ' . substr($l['created_at'], 11, 5), $l['user_name'], $l['action'], $l['detail']];
    }
    xlsx_send(dl_name(['لاگ فعالیت‌ها', dl_today()]), 'لاگ فعالیت‌ها', ['زمان', 'کاربر', 'عملیات', 'توضیح'], $xrows);
}

// LIMIT باید عدد باشد (از log_limit که int است)
$st = db()->prepare("SELECT * FROM logs WHERE $where ORDER BY id DESC LIMIT " . log_limit());
$st->execute($par);
$logs = $st->fetchAll();
$export_url = 'settings.php?' . http_build_query(array_filter(['tab' => 'logs', 'q' => $q_f, 'user' => $user_f, 'from' => $from_f, 'to' => $to_f, 'export' => 'xlsx']));
?>
<?php if (isset($_GET['saved'])): ?><p class="ok">تنظیمات ذخیره شد.</p><?php endif; ?>
<?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>

<div class="card">
    <form method="get" action="settings.php">
        <input type="hidden" name="tab" value="logs">
        <div class="filter-grid" style="margin-top:0">
            <div class="fg-col">
                <label>جستجو</label>
                <input type="text" name="q" value="<?= e($q_f) ?>" placeholder="عملیات یا توضیحات...">
            </div>
            <div class="fg-col">
                <label>کاربر</label>
                <input type="text" name="user" value="<?= e($user_f) ?>" placeholder="نام کاربر...">
            </div>
            <div class="fg-col">
                <label>از تاریخ</label>
                <input type="text" name="from" value="<?= e($from_f) ?>" placeholder="1405/01/01" inputmode="numeric">
            </div>
            <div class="fg-col">
                <label>تا تاریخ</label>
                <input type="text" name="to" value="<?= e($to_f) ?>" placeholder="1405/12/29" inputmode="numeric">
            </div>
            <div class="fg-act">
                <button class="btn">فیلتر</button>
                <?php if ($q_f !== '' || $user_f !== '' || $from_f !== '' || $to_f !== ''): ?><a class="light btn-clear" href="settings.php?tab=logs">پاک کردن</a><?php endif; ?>
                <a class="light" href="<?= e($export_url) ?>">⬇ خروجی اکسل</a>
            </div>
        </div>
    </form>

    <form method="post" class="inline-setting-bar">
        <label>تعداد لاگ‌های نمایش‌داده‌شده:</label>
        <input type="text" name="log_limit" value="<?= log_limit() ?>" inputmode="numeric" style="max-width:100px">
        <button class="btn">ذخیره</button>
    </form>

    <div class="wrap">
        <table>
            <tr><th>زمان</th><th>کاربر</th><th>عملیات</th><th>توضیح</th></tr>
            <?php foreach ($logs as $l): ?>
            <tr>
                <td style="white-space:nowrap"><?= e(to_jalali(substr($l['created_at'], 0, 10)) . ' ' . substr($l['created_at'], 11, 5)) ?></td>
                <td><?= e($l['user_name']) ?></td>
                <td><?= e($l['action']) ?></td>
                <td><?= e($l['detail']) ?></td>
            </tr>
            <?php endforeach; ?>
            <?php if (!$logs): ?><tr><td colspan="4">موردی یافت نشد.</td></tr><?php endif; ?>
        </table>
    </div>
</div>
