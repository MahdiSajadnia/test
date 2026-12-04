<?php
/**
 * تب «استایل»: رنگ‌های اصلی، فونت تیتر، فونت متن، و «بازسازی استایل».
 * منطق در inc/core/style.php ؛ مقدارها در جدول settings (کلیدهای style_*).
 */
$err = '';
$def = style_defaults();
$cur = style_colors();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['repair'])) {                                          // تعمیر: فقط خرابی‌های واقعی رفع می‌شود، تنظیمات سالم می‌ماند
        $done = style_repair();
        if ($done) log_action('تعمیر استایل', implode('، ', $done));
        header('Location: settings.php?tab=style&repaired=' . count($done));
        exit;
    }
    $new = [];
    foreach ($def as $k => $dv) {
        $v = trim($_POST['c_' . $k] ?? '');
        $new[$k] = preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? strtolower($v) : null;
    }
    if (in_array(null, $new, true)) {
        $err = 'رنگ‌ها باید به شکل #RRGGBB باشند.';
    } elseif (style_contrast($new['primary'], '#ffffff') < 3 || style_contrast($new['primary_dark'], '#ffffff') < 3) {
        $err = 'رنگ اصلی/تیره باید آن‌قدر تیره باشد که متن سفید روی آن خوانا بماند (نوار کناری و دکمه‌ها سفیدنویس‌اند).';
    } elseif (style_contrast($new['bg'], $new['text']) < 4.5) {
        $err = 'رنگ متن و پس‌زمینه کنتراست کافی ندارند (صفحه ناخوانا می‌شود).';
    } else {
        $files = [];
        foreach (['head', 'body'] as $role) {                                // اول همه‌ی آپلودها اعتبارسنجی شوند
            list($fn, $fe) = style_font_save($_FILES['font_' . $role] ?? null, $role);
            if ($fe) { $err = ($role === 'head' ? 'فونت تیتر: ' : 'فونت متن: ') . $fe; break; }
            $files[$role] = $fn;
        }
        if (!$err) {
            foreach ($new as $k => $v) save_setting('style_' . $k, $v === $def[$k] ? '' : $v);
            foreach (['head', 'body'] as $role) {
                if ($files[$role] !== '') { style_font_delete($role); save_setting('style_font_' . $role, $files[$role]); }
                elseif (!empty($_POST['rm_' . $role])) style_font_delete($role);
            }
            log_action('ذخیره تنظیمات استایل');
            header('Location: settings.php?tab=style&saved=1');
            exit;
        }
    }
    $cur = array_map(function ($v) { return $v; }, array_filter($new) + $cur);   // رنگ‌های واردشده در فرم بمانند
}
$fonts = style_fonts();
$labels = ['primary' => 'رنگ اصلی (نوار کناری، دکمه‌ها، لینک‌ها)', 'primary_dark' => 'رنگ تیره (منوی فعال، هاور)', 'bg' => 'پس‌زمینه‌ی صفحه', 'text' => 'رنگ متن'];
?>
<div class="box stack wide">
    <?php if (isset($_GET['repaired'])): ?><p class="ok"><?= (int)$_GET['repaired'] ?> مورد تعمیر شد.</p><?php endif; ?>
    <?php if (isset($_GET['saved'])): ?><p class="ok">استایل ذخیره شد. (اگر تغییر دیده نشد، یک بار صفحه را با Ctrl+F5 تازه کنید.)</p><?php endif; ?>
    <?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>

    <form method="post" enctype="multipart/form-data" class="stack" autocomplete="off">
        <h3 style="margin:0">رنگ‌ها</h3>
        <div class="grid">
<?php foreach ($labels as $k => $lb): ?>
            <div>
                <label><?= e($lb) ?></label>
                <div style="display:flex;gap:8px;align-items:center">
                    <input type="color" value="<?= e($cur[$k]) ?>" style="width:56px;height:38px;padding:2px;flex:none"
                           oninput="this.nextElementSibling.value=this.value">
                    <input type="text" name="c_<?= e($k) ?>" value="<?= e($cur[$k]) ?>" dir="ltr" maxlength="7" pattern="#[0-9a-fA-F]{6}"
                           oninput="if(/^#[0-9a-fA-F]{6}$/.test(this.value))this.previousElementSibling.value=this.value">
                </div>
                <span class="hint">پیش‌فرض: <?= e($def[$k]) ?></span>
            </div>
<?php endforeach; ?>
        </div>

        <h3 style="margin:14px 0 0">فونت‌ها</h3>
        <div class="grid">
<?php foreach (['head' => 'فونت تیترها', 'body' => 'فونت نوشته‌ها (متن)'] as $role => $lb): ?>
            <div>
                <label><?= e($lb) ?></label>
                <input type="file" name="font_<?= e($role) ?>" accept=".woff2,.woff,.ttf,.otf">
                <?php if (isset($fonts[$role])): ?>
                    <span class="hint">فونت فعلی: <b dir="ltr"><?= e($fonts[$role]) ?></b></span>
                    <label style="display:block;font-weight:normal"><input type="checkbox" name="rm_<?= e($role) ?>" value="1" style="width:auto"> حذف این فونت (بازگشت به فونت پیش‌فرض)</label>
                <?php else: ?>
                    <span class="hint">هنوز فونتی آپلود نشده؛ فونت پیش‌فرض (Tahoma) است.</span>
                <?php endif; ?>
            </div>
<?php endforeach; ?>
        </div>
        <span class="hint">فرمت‌های مجاز: woff2، woff، ttf، otf — حداکثر 2 مگابایت برای هر فونت. فونت جدید جایگزین قبلی می‌شود. فونت فقط روی صفحه‌های برنامه اعمال می‌شود (چاپ و PDF فرم‌ها فونت خودشان را دارند).</span>

        <button type="submit" class="btn">ذخیره‌ی استایل</button>
    </form>

<?php $problems = style_diagnose(); if ($problems): ?>
    <!-- فقط وقتی واقعا خرابی هست دیده می‌شود؛ تنظیمات سالم (رنگ‌ها و فونت‌های درست) دست نمی‌خورد -->
    <hr style="width:100%;border:0;border-top:1px solid #d1d5db">
    <form method="post">
        <h3 style="margin:0 0 6px">تعمیر استایل</h3>
        <p class="error" style="margin:0 0 6px">این مشکل‌ها پیدا شد:</p>
        <ul style="margin:0 0 8px">
            <?php foreach ($problems as $pr): ?><li><?= e($pr['text']) ?><?= $pr['fix'] ? '' : ' <span class="muted">(قابل تعمیر خودکار نیست)</span>' ?></li><?php endforeach; ?>
        </ul>
        <p class="hint" style="margin:0 0 8px">تعمیر فقط همین موارد را درست می‌کند؛ رنگ‌ها و فونت‌های سالمِ شما دست نمی‌خورد.
            اگر خود صفحه‌ها ناخوانا شده‌اند، آدرس هر صفحه را با <b dir="ltr">?default_style=1</b> باز کنید.</p>
        <button type="submit" name="repair" value="1" class="light" style="width:auto;padding:8px 14px">تعمیر موارد بالا</button>
    </form>
<?php endif; ?>
</div>
