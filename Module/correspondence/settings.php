<?php
/**
 * تنظیمات ماژول «مکاتبات» (زیرمنوی تنظیمات، فقط مدیر)
 * کلیدها: correspondence.signer, .signer_title, .top, .greeting, .closing, .footer, .font, .font_size, .digits ، correspondence.fields (JSON فیلدها)
 *   .margin_a4 / .margin_a5 (حاشیه‌ها به سانتی‌متر: بالا;راست;پایین;چپ) ، .show_* (روشن/خاموش بخش‌ها) ، .page_numbers ، .page_format ، .head_space ، .justify
 * تغییر تنظیمات روی نامه‌های قبلی اثر نمی‌گذارد، مگر با «ساخت دوباره» در بایگانی.
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $one = function ($k, $max) { return mb_substr(trim(str_replace(["\r", "\n"], ' ', (string)($_POST[$k] ?? ''))), 0, $max); };
    save_setting('correspondence.signer',       $one('signer', 150));
    save_setting('correspondence.signer_title', $one('signer_title', 150));
    save_setting('correspondence.top',          $one('top', 100));
    save_setting('correspondence.greeting',     $one('greeting', 100));
    save_setting('correspondence.closing',      $one('closing', 100));
    save_setting('correspondence.footer',       $one('footer', 300));
    save_setting('correspondence.font',         $one('font', 60) ?: 'B Nazanin');
    save_setting('correspondence.font_size',    (string)max(9, min(20, (int)fa_to_en($_POST['font_size'] ?? '13'))));
    save_setting('correspondence.digits',       ($_POST['digits'] ?? 'fa') === 'en' ? 'en' : 'fa');
    // حاشیه‌ی هر کاغذ (سانتی‌متر؛ 0 تا 8)؛ ورودی‌ها: m_a4[] و m_a5[] به ترتیب بالا، راست، پایین، چپ
    foreach (['a4', 'a5'] as $sz) {
        $vals = [];
        foreach ((array)($_POST['m_' . $sz] ?? []) as $i => $v) {
            if ($i > 3) break;
            $x = str_replace(['٫', ','], '.', fa_to_en(trim((string)$v)));
            $vals[] = is_numeric($x) ? (string)max(0, min(8, round((float)$x, 2))) : '';
        }
        save_setting('correspondence.margin_' . $sz, implode(';', array_pad($vals, 4, '')));
    }
    foreach (['show_top', 'show_org', 'show_numdate', 'show_labels', 'show_rule', 'show_greeting', 'show_closing', 'show_signer', 'show_cc', 'page_numbers', 'justify'] as $k) {
        save_setting('correspondence.' . $k, !empty($_POST[$k]) ? '1' : '0');
    }
    save_setting('correspondence.page_format', ($_POST['page_format'] ?? 'of') === 'n' ? 'n' : 'of');
    save_setting('correspondence.head_space', (string)max(0, min(12, round((float)str_replace(['٫', ','], '.', fa_to_en((string)($_POST['head_space'] ?? '0'))), 1))));
    $err = fields_settings_save('correspondence');
    if ($err === '') {
        log_action('ذخیره تنظیمات مکاتبات');
        header('Location: settings.php?tab=correspondence&saved=1');
        exit;
    }
}
$c = corr_conf();
?>
<div class="box stack wide">
    <?php if (isset($_GET['saved'])): ?><p class="ok">تنظیمات ذخیره شد.</p><?php endif; ?>
    <?php if (!empty($err)): ?><p class="error"><?= e($err) ?></p><?php endif; ?>

    <form method="post">
        <h4>مقدارهای پیش‌فرض فرم نامه</h4>
        <label>امضاکننده</label>
        <input type="text" name="signer" value="<?= e($c['signer']) ?>">
        <label>سمت امضاکننده</label>
        <input type="text" name="signer_title" value="<?= e($c['signer_title']) ?>">

        <h4>بخش‌های فایل Word <span class="hint">(هر بخشی را نخواستید خاموش کنید؛ متن آن‌ها همین‌جا قابل ویرایش است)</span></h4>
        <div class="chkgrp">
            <label><input type="checkbox" name="show_top" value="1" <?= $c['show_top'] ? 'checked' : '' ?>> سطر بالا («به نام خدا»)</label>
            <label><input type="checkbox" name="show_org" value="1" <?= $c['show_org'] ? 'checked' : '' ?>> نام موسسه (سربرگ)</label>
            <label><input type="checkbox" name="show_numdate" value="1" <?= $c['show_numdate'] ? 'checked' : '' ?>> تاریخ و شماره</label>
            <label><input type="checkbox" name="show_labels" value="1" <?= $c['show_labels'] ? 'checked' : '' ?>> برچسب «تاریخ:» و «شماره:»</label>
            <label><input type="checkbox" name="show_rule" value="1" <?= $c['show_rule'] ? 'checked' : '' ?>> خط زیر سربرگ</label>
            <label><input type="checkbox" name="show_greeting" value="1" <?= $c['show_greeting'] ? 'checked' : '' ?>> جمله آغاز («با سلام و احترام»)</label>
            <label><input type="checkbox" name="show_closing" value="1" <?= $c['show_closing'] ? 'checked' : '' ?>> جمله پایان</label>
            <label><input type="checkbox" name="show_signer" value="1" <?= $c['show_signer'] ? 'checked' : '' ?>> امضا</label>
            <label><input type="checkbox" name="show_cc" value="1" <?= $c['show_cc'] ? 'checked' : '' ?>> رونوشت</label>
            <label><input type="checkbox" name="page_numbers" value="1" <?= $c['page_numbers'] ? 'checked' : '' ?>> شماره صفحه (پایین صفحه، صفحه‌بندی)</label>
            <label><input type="checkbox" name="justify" value="1" <?= $c['justify'] ? 'checked' : '' ?>> تراز دوطرفه‌ی متن</label>
        </div>

        <h4>ظاهر فایل Word</h4>
        <label>سطر بالای نامه (وسط‌چین)</label>
        <input type="text" name="top" value="<?= e($c['top']) ?>">
        <label>جمله آغاز نامه</label>
        <input type="text" name="greeting" value="<?= e($c['greeting']) ?>">
        <label>جمله پایان نامه (قبل از امضا)</label>
        <input type="text" name="closing" value="<?= e($c['closing']) ?>">
        <label>پایین هر صفحه (آدرس، تلفن و...؛ خالی = چاپ نشود)</label>
        <input type="text" name="footer" value="<?= e($c['footer']) ?>">
        <label>قالب شماره صفحه</label>
        <select name="page_format">
            <option value="of" <?= $c['page_format'] === 'of' ? 'selected' : '' ?>>صفحه 2 از 3</option>
            <option value="n" <?= $c['page_format'] === 'n' ? 'selected' : '' ?>>فقط عدد (2)</option>
        </select>
        <label>فضای خالی بالای صفحه برای کاغذ سربرگ‌دار (سانتی‌متر؛ 0 = بدون فضا)</label>
        <input type="text" name="head_space" value="<?= e((string)$c['head_space']) ?>" inputmode="decimal" style="max-width:120px">

        <h4>حاشیه‌ی کاغذ (سانتی‌متر)</h4>
        <?php foreach (['a4' => 'A4', 'a5' => 'A5'] as $szk => $szl): $m = corr_margins_cm($szk); ?>
            <label>حاشیه‌ی <?= e($szl) ?></label>
            <div class="grid" style="grid-template-columns:repeat(4,1fr)">
                <?php foreach (['بالا', 'راست', 'پایین', 'چپ'] as $i => $side): ?>
                    <div><span class="hint"><?= e($side) ?></span><input type="text" name="m_<?= e($szk) ?>[]" value="<?= e((string)$m[$i]) ?>" inputmode="decimal"></div>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
        <span class="hint">مقدار بین 0 تا 8 سانتی‌متر. حاشیه‌ی A4 و A5 جدا ذخیره می‌شود. نمونه‌ی ارسالی شما: 2.54 سانتی‌متر در هر چهار طرف. تغییر حاشیه روی دانلود بعدی همه‌ی نامه‌ها (حتی قدیمی) اثر می‌کند.</span>
        <label>نام قلم</label>
        <input type="text" name="font" value="<?= e($c['font']) ?>">
        <span class="hint">قلمی که روی رایانه‌ای که فایل را باز می‌کند نصب است (مثلا B Nazanin ، B Mitra ، Vazirmatn ، Tahoma). اگر نصب نباشد Word قلم دیگری جایگزین می‌کند.</span>
        <label>اندازه قلم در A4 (۹ تا ۲۰)</label>
        <input type="text" name="font_size" value="<?= (int)$c['font_size'] ?>" inputmode="numeric">
        <span class="hint">در A5 خودکار حدود ۱۵٪ کوچک‌تر می‌شود.</span>
        <label>نوع رقم‌ها در فایل Word</label>
        <select name="digits">
            <option value="fa" <?= $c['digits'] === 'fa' ? 'selected' : '' ?>>فارسی (۱۴۰۵/۰۸/۱۰)</option>
            <option value="en" <?= $c['digits'] === 'en' ? 'selected' : '' ?>>انگلیسی (1405/08/10)</option>
        </select>

        <?php fields_settings_html('correspondence'); ?>

        <button class="btn">ذخیره</button>
    </form>
</div>
