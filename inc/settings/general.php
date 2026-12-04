<?php
/**
 * تب «تنظیمات عمومی»
 * مقادیر در جدول settings ذخیره می‌شوند و روی مقدار config.php اولویت دارند.
 */
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['org_name'] ?? '');
    $per  = (int)fa_to_en($_POST['per_page'] ?? '');
    $mb   = (int)fa_to_en($_POST['upload_max_mb'] ?? '');

    // لوگوی موسسه (برای چاپ فرم‌ها): فقط تصویر PNG/JPG/GIF/WEBP تا 1 مگابایت؛ نوع از محتوای واقعی فایل تشخیص داده می‌شود نه از پسوند
    $logo_ext = ''; $logo_err = '';
    $lf = $_FILES['org_logo'] ?? null;
    if ($lf && (int)$lf['error'] !== UPLOAD_ERR_NO_FILE) {
        $types = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
        $gi = ((int)$lf['error'] === UPLOAD_ERR_OK) ? @getimagesize($lf['tmp_name']) : false;
        if ((int)$lf['error'] !== UPLOAD_ERR_OK)         $logo_err = 'آپلود لوگو انجام نشد (حجم فایل از حد مجاز سرور بیشتر است یا خطای آپلود).';
        elseif ($lf['size'] > 1048576)                   $logo_err = 'حجم لوگو باید کمتر از 1 مگابایت باشد.';
        elseif (!$gi || !isset($types[$gi[2]]))          $logo_err = 'لوگو باید تصویر PNG، JPG، GIF یا WEBP باشد.';
        else                                             $logo_ext = $types[$gi[2]];
    }

    // مدیریت منو: ترتیب (به ترتیب ردیف‌های ارسال‌شده)، عنوان سفارشی و نمایش هر گروه
    $mk = array_map('strval', (array)($_POST['menu_key'] ?? []));
    $mt = array_map('strval', (array)($_POST['menu_title'] ?? []));
    $valid_keys = array_keys(menu_default_groups());
    $lay = [];
    foreach ($mk as $i => $k) {
        if (!in_array($k, $valid_keys, true)) continue;
        $lay[] = ['key' => $k, 'title' => mb_substr(trim($mt[$i] ?? ''), 0, 40), 'show' => (!empty($_POST['menu_show'][$k]) || $k === 'settings') ? 1 : 0];
    }

    if ($logo_err) {
        $err = $logo_err;
    } elseif ($per < 5 || $per > 200) {
        $err = 'تعداد در هر صفحه باید بین 5 تا 200 باشد.';
    } elseif ($mb < 1 || $mb > 2048) {
        $err = 'حداکثر حجم آپلود باید بین 1 تا 2048 مگابایت باشد.';
    } elseif ($err = fields_settings_save('general')) {
        // خطای مقدار پیش‌فرض فیلدها (متن خطا در $err است)
    } else {
        save_setting('org_name', $name);
        if ($mk) save_setting('menu.layout', json_encode($lay, JSON_UNESCAPED_UNICODE));
        if (!empty($_POST['menu_reset'])) save_setting('menu.layout', '');
        // لوگو: فایل جدید جایگزین قبلی می‌شود؛ تیک «حذف لوگو» هم لوگو را برمی‌دارد
        $dir = rtrim(UPLOAD_DIR, '/\\');
        if ($logo_ext !== '') {
            if (!is_dir($dir)) @mkdir($dir, 0755, true);
            $new_logo = 'logo_' . bin2hex(random_bytes(6)) . '.' . $logo_ext;
            if (@move_uploaded_file($lf['tmp_name'], $dir . '/' . $new_logo)) {
                if ($old_logo = org_logo_path()) @unlink($old_logo);
                save_setting('org_logo', $new_logo);
            }
        } elseif (!empty($_POST['logo_remove'])) {
            if ($old_logo = org_logo_path()) @unlink($old_logo);
            save_setting('org_logo', '');
        }
        save_setting('per_page', (string)$per);
        save_setting('upload_max_mb', (string)$mb);
        // لیست دسته‌بندی اشخاص (هر خط یک مورد)
        save_setting('general.categories', implode("\n", category_lines($_POST['categories'] ?? '')));
        log_action('ذخیره تنظیمات عمومی');
        header('Location: settings.php?tab=general&saved=1');
        exit;
    }
}
?>
<div class="box stack wide">
    <?php if (isset($_GET['saved'])): ?><p class="ok">تنظیمات ذخیره شد.</p><?php endif; ?>
    <?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>

    <form method="post" enctype="multipart/form-data">
        <label>نام موسسه</label>
        <input type="text" name="org_name" value="<?= e(org_name()) ?>">

        <label>لوگوی موسسه (برای چاپ فرم‌ها)</label>
        <?php if ($logo_uri = org_logo_data_uri()): ?>
            <div style="margin:6px 0"><img src="<?= e($logo_uri) ?>" alt="لوگو" style="max-height:80px;max-width:160px;border:1px solid #d1d5db;border-radius:6px;padding:4px;background:#fff"></div>
            <label style="display:block;font-weight:normal"><input type="checkbox" name="logo_remove" value="1" style="width:auto"> حذف لوگوی فعلی</label>
        <?php endif; ?>
        <input type="file" name="org_logo" accept="image/png,image/jpeg,image/gif,image/webp">
        <span class="hint">PNG، JPG، GIF یا WEBP تا 1 مگابایت. فایل جدید جایگزین لوگوی قبلی می‌شود. لوگو بالای «فرم تحویل تجهیزات پزشکی» (چاپ A5) می‌آید.</span>

        <label>تعداد اشخاص در هر صفحه لیست</label>
        <input type="text" name="per_page" value="<?= per_page() ?>" inputmode="numeric">

        <label>حداکثر حجم هر فایل پیوست (مگابایت)</label>
        <input type="text" name="upload_max_mb" value="<?= (int)upload_max_mb() ?>" inputmode="numeric">
        <span class="hint">حجم مؤثر فعلی: <b><?= e(file_size_text(file_max_bytes())) ?></b>.
            اگر عدد بزرگ‌تر از حد سرور بگذارید، حد سرور اعمال می‌شود
            (upload_max_filesize=<?= e(ini_get('upload_max_filesize')) ?> ، post_max_size=<?= e(ini_get('post_max_size')) ?> در php.ini؛ بعد از تغییر php.ini، Apache را ریستارت کنید).</span>

        <label>لیست دسته‌بندی اشخاص (هر خط یک مورد)</label>
        <textarea name="categories" rows="6" placeholder="خیر&#10;پزشک&#10;مدیر"><?= e(implode("\n", category_lines(setting('general.categories', '')))) ?></textarea>
        <span class="hint">گزینه‌های لیست کشویی «دسته‌بندی» در فرم پرونده (برای حقیقی و حقوقی). حذف یک مورد از این لیست،
            دسته‌بندی ثبت‌شده برای اشخاص قبلی را پاک نمی‌کند (فقط دیگر قابل انتخاب نیست).</span>

        <?php fields_settings_html('general'); // مدیریت فیلدهای پرونده اشخاص ?>


        <h4>مدیریت منو <span class="hint">(ترتیب نمایش، عنوان و نمایش/پنهان‌کردن گروه‌های منوی کناری)</span></h4>
        <?php
        $defs = menu_default_groups(); $cur_lay = menu_layout(); $order = []; $titles = []; $shows = [];
        foreach ($cur_lay as $r) if (isset($defs[$r['key'] ?? ''])) { $order[] = $r['key']; $titles[$r['key']] = (string)($r['title'] ?? ''); $shows[$r['key']] = !empty($r['show']); }
        foreach ($defs as $k => $t) if (!in_array($k, $order, true)) { $order[] = $k; $shows[$k] = true; }
        ?>
        <div class="wrap"><table id="menu_tbl">
            <tr><th style="width:90px">ترتیب</th><th>عنوان پیش‌فرض</th><th>عنوان در منو (خالی = پیش‌فرض)</th><th>نمایش</th></tr>
            <?php foreach ($order as $k): ?>
            <tr>
                <td style="white-space:nowrap"><input type="hidden" name="menu_key[]" value="<?= e($k) ?>">
                    <button type="button" class="light mv" data-d="-1" title="بالا" style="width:auto;padding:2px 9px">▲</button>
                    <button type="button" class="light mv" data-d="1" title="پایین" style="width:auto;padding:2px 9px">▼</button></td>
                <td><?= e($defs[$k]) ?></td>
                <td><input type="text" name="menu_title[]" value="<?= e($titles[$k] ?? '') ?>" placeholder="<?= e($defs[$k]) ?>" maxlength="40"></td>
                <td><?php if ($k === 'settings'): ?><span class="muted">همیشه</span><?php else: ?><input type="checkbox" name="menu_show[<?= e($k) ?>]" value="1" style="width:auto" <?= !empty($shows[$k]) ? 'checked' : '' ?>><?php endif; ?></td>
            </tr>
            <?php endforeach; ?>
        </table></div>
        <label style="font-weight:normal"><input type="checkbox" name="menu_reset" value="1" style="width:auto"> بازگشت منو به ترتیب و عنوان‌های پیش‌فرض</label>
        <script>
        document.getElementById('menu_tbl').addEventListener('click', function (e) {
            var b = e.target.closest ? e.target.closest('.mv') : null; if (!b) return;
            var tr = b.closest('tr'), d = parseInt(b.getAttribute('data-d'), 10), sib = d < 0 ? tr.previousElementSibling : tr.nextElementSibling;
            if (!sib || !sib.querySelector('.mv')) return;          // ردیف عنوان ستون‌ها جابه‌جا نمی‌شود
            tr.parentNode.insertBefore(tr, d < 0 ? sib : sib.nextSibling);
        });
        </script>
        <button class="btn">ذخیره</button>
    </form>
</div>
