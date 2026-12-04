# قالب کامل یک ماژول CRUD (قابل کپی)

ماژول نمونه‌ی «یادداشت» (`notes`): جدول، لیست با جستجو و صفحه‌بندی، افزودن/ویرایش با تاریخ شمسی و مبلغ، حذف، تنظیمات، کارت داشبورد.
پوشه‌ی `Module/notes/` بسازید و فایل‌ها را کپی کنید. همه‌ی نام‌ها (`notes`, `nt_`) را با نام ماژول خودتان عوض کنید.

## `module.php`

```php
<?php
/**
 * ماژول «یادداشت‌ها» — ثبت یادداشت با تاریخ و مبلغ اختیاری
 *  - منو: لیست یادداشت‌ها ، یادداشت جدید (module_page.php?m=notes&p=list|form)
 *  - جدول: notes ؛ کلید تنظیمات: notes.unit
 */
require_once __DIR__ . '/lib.php';

return [
    'name'       => 'notes',
    'title'      => 'یادداشت‌ها',
    'menu_title' => 'یادداشت‌ها',
    'menu_after' => 'media',                 // اختیاری: جای گروه در منو
    'settings'   => 'settings.php',
    'home'       => 'home.php',
    'pages'      => [
        'list' => ['title' => 'لیست یادداشت‌ها', 'file' => 'list.php'],
        'form' => ['title' => 'یادداشت جدید',    'file' => 'form.php'],
    ],
    'schema' => function (PDO $pdo) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS notes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(200) NOT NULL,
            body TEXT NULL,
            noted_at DATE NULL,                 -- میلادی
            amount BIGINT NULL,
            created_by INT NULL,
            created_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    },
];
```

## `lib.php`

```php
<?php
if (!function_exists('nt_unit')) {
    function nt_unit() { return setting('notes.unit', 'تومان'); }
    function nt_url($p, array $q = []) { return module_url('notes', $p, $q); }          // آدرس صفحه‌ی ماژول (بدون hard-code)
    function nt_repo() { return repo('notes', ['title', 'body', 'noted_at', 'amount', 'created_by', 'created_at']); }   // لایه‌ی داده (ستون‌های قابل نوشتن)
    function nt_money($v) { return (int)preg_replace('/\D/', '', fa_to_en((string)$v)); }
}
```

## `list.php`

```php
<?php
$q    = trim((string)($_GET['q'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$per  = per_page();

// حذف (فقط POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'nt_del') {
    $id = (int)($_POST['id'] ?? 0);
    nt_repo()->delete($id);
    log_action('حذف یادداشت', log_pairs(['شناسه' => $id]));
    header('Location: ' . nt_url('list', ['deleted' => 1])); exit;
}

$where = ''; $args = [];
if ($q !== '') { $where = 'title LIKE ? OR body LIKE ?'; $args = ["%$q%", "%$q%"]; }
$pg = nt_repo()->paginate($page, $per, $where, $args, 'id DESC');   // ['rows','total','pages','page']
$rows = $pg['rows']; $pages = $pg['pages']; $page = $pg['page'];
$url = function (array $x) use ($q) { return nt_url('list', array_filter(['q' => $q] + $x, 'strlen')); };
?>
<div class="head"><h2>یادداشت‌ها</h2><a class="btn" href="<?= e(nt_url('form')) ?>">+ یادداشت جدید</a></div>
<?php if (!empty($_GET['saved'])): ?><p class="ok">ذخیره شد.</p><?php endif; ?>
<?php if (!empty($_GET['deleted'])): ?><p class="ok">حذف شد.</p><?php endif; ?>

<form method="get" action="<?= e(url('module_page')) ?>" class="searchbar">
    <input type="hidden" name="m" value="notes"><input type="hidden" name="p" value="list">
    <input type="text" name="q" value="<?= e($q) ?>" placeholder="جستجو…"><button class="btn">جستجو</button>
</form>

<div class="wrap"><table>
    <tr><th>عنوان</th><th>تاریخ</th><th>مبلغ (<?= e(nt_unit()) ?>)</th><th></th></tr>
    <?php foreach ($rows as $r): ?>
    <tr>
        <td><?= e($r['title']) ?></td>
        <td><?= e(to_jalali($r['noted_at'])) ?></td>
        <td><?= $r['amount'] !== null ? number_format((int)$r['amount']) : '—' ?></td>
        <td style="white-space:nowrap">
            <a href="<?= e(nt_url('form', ['edit' => $r['id']])) ?>">ویرایش</a>
            <form method="post" style="display:inline" onsubmit="return confirm('حذف شود؟')">
                <input type="hidden" name="action" value="nt_del"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button class="del">حذف</button>
            </form>
        </td>
    </tr>
    <?php endforeach; if (!$rows): ?><tr><td colspan="4" class="muted">موردی نیست.</td></tr><?php endif; ?>
</table></div>

<?php if ($pages > 1): ?>
<div class="pager">
    <?php if ($page > 1): ?><a href="<?= e($url(['page' => $page - 1])) ?>">« قبلی</a><?php endif; ?>
    <?php for ($i = max(1, $page - 2); $i <= min($pages, $page + 2); $i++): ?>
        <?php if ($i == $page): ?><span class="cur"><?= $i ?></span><?php else: ?><a href="<?= e($url(['page' => $i])) ?>"><?= $i ?></a><?php endif; ?>
    <?php endfor; ?>
    <?php if ($page < $pages): ?><a href="<?= e($url(['page' => $page + 1])) ?>">بعدی »</a><?php endif; ?>
</div>
<?php endif; ?>
```

## `form.php` (افزودن و ویرایش)

```php
<?php
$edit = (int)($_GET['edit'] ?? 0);
$err  = '';
$f = ['title' => '', 'body' => '', 'noted_at' => '', 'amount' => ''];     // noted_at به‌صورت شمسی در فرم

if ($edit) {
    $row = nt_repo()->find($edit);
    if (!$row) { echo '<p class="error">پیدا نشد.</p>'; return; }
    $f = ['title' => $row['title'], 'body' => (string)$row['body'], 'noted_at' => to_jalali($row['noted_at']), 'amount' => (string)$row['amount']];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'nt_save') {
    $edit = (int)($_POST['id'] ?? 0);
    $f = [
        'title'    => mb_substr(trim((string)($_POST['title'] ?? '')), 0, 200),
        'body'     => mb_substr(trim((string)($_POST['body'] ?? '')), 0, 5000),
        'noted_at' => trim((string)($_POST['noted_at'] ?? '')),
        'amount'   => trim((string)($_POST['amount'] ?? '')),
    ];
    $date = $f['noted_at'] === '' ? null : parse_jalali($f['noted_at']);
    if ($f['title'] === '')                         $err = 'عنوان لازم است.';
    elseif ($f['noted_at'] !== '' && $date === false) $err = 'تاریخ معتبر نیست (مثال: 1405/09/08).';
    else {
        $amount = $f['amount'] === '' ? null : nt_money($f['amount']);
        if ($edit) {
            nt_repo()->update($edit, ['title' => $f['title'], 'body' => $f['body'], 'noted_at' => $date, 'amount' => $amount]);
            log_action('ویرایش یادداشت', log_pairs(['عنوان' => $f['title']]));
        } else {
            nt_repo()->insert(['title' => $f['title'], 'body' => $f['body'], 'noted_at' => $date, 'amount' => $amount, 'created_by' => me_id(), 'created_at' => date('Y-m-d H:i:s')]);
            log_action('ثبت یادداشت', log_pairs(['عنوان' => $f['title']]));
        }
        header('Location: ' . nt_url('list', ['saved' => 1])); exit;
    }
}
?>
<div class="head"><h2><?= $edit ? 'ویرایش یادداشت' : 'یادداشت جدید' ?></h2><a class="btn light" href="<?= e(nt_url('list')) ?>">← لیست</a></div>
<div class="box stack wide">
    <?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>
    <form method="post">
        <input type="hidden" name="action" value="nt_save"><input type="hidden" name="id" value="<?= (int)$edit ?>">
        <label>عنوان <span class="req">*</span></label>
        <input type="text" name="title" value="<?= e($f['title']) ?>" required maxlength="200">
        <label>متن</label>
        <textarea name="body" rows="5" data-ai="text"><?= e($f['body']) ?></textarea>
        <label>تاریخ (شمسی)</label>
        <input type="text" name="noted_at" value="<?= e($f['noted_at']) ?>" inputmode="numeric" placeholder="1405/09/08">
        <label>مبلغ (<?= e(nt_unit()) ?>)</label>
        <input type="text" name="amount" value="<?= e($f['amount']) ?>" data-money data-unit="<?= e(nt_unit()) ?>">
        <button class="btn"><?= $edit ? 'به‌روزرسانی' : 'ذخیره' ?></button>
    </form>
</div>
```

## `settings.php` (فقط مدیر؛ تب تنظیمات ماژول)

```php
<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    save_setting('notes.unit', mb_substr(trim((string)($_POST['unit'] ?? '')), 0, 30));
    log_action('ذخیره تنظیمات یادداشت‌ها');
    header('Location: ' . ($_SERVER['REQUEST_URI'])); exit;
}
?>
<h3>تنظیمات یادداشت‌ها</h3>
<form method="post" class="box stack wide">
    <label>واحد مبلغ</label><input type="text" name="unit" value="<?= e(nt_unit()) ?>">
    <button class="btn">ذخیره</button>
</form>
```

## `home.php` (کارت داشبورد)

```php
<?php
$n = (int)db()->query("SELECT COUNT(*) FROM notes")->fetchColumn();
if (!$n) return;                                       // کارت خالی نشان داده نشود
$last = db()->query("SELECT id, title FROM notes ORDER BY id DESC LIMIT 3")->fetchAll();
?>
<div class="mcard">
    <div class="mhead"><h4>یادداشت‌ها</h4><a href="<?= e(nt_url('list')) ?>">مشاهده ←</a></div>
    <div class="metrics"><div class="m"><b><?= number_format($n) ?></b><span>یادداشت</span></div></div>
    <div class="recent"><?php foreach ($last as $r): ?><div><a href="<?= e(nt_url('form', ['edit' => $r['id']])) ?>"><?= e($r['title']) ?></a></div><?php endforeach; ?></div>
    <div class="mfoot"><a href="<?= e(nt_url('form')) ?>">+ جدید</a></div>
</div>
```

## `README.md` ماژول

عنوان، هدف، فایل‌ها، جدول‌ها، کلیدهای تنظیمات (`notes.unit`)، زیرمنوها، و نحوه‌ی غیرفعال‌سازی را بنویسید.

> نکته: بعد از ساخت، با یک کاربر غیرمدیر (فقط دسترسی به همین ماژول) صفحه‌ها را امتحان کنید؛ تنظیمات فقط مدیر را می‌پذیرد.
