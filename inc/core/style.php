<?php
/**
 * استایل قابل تنظیم (تنظیمات > استایل): رنگ‌ها + دو فونت آپلودی (تیتر / متن)
 *
 *  style_defaults()      رنگ‌های پیش‌فرض (همان‌هایی که در assets/css/style.css هست)
 *  style_theme_tag()     تگ <style> بعد از style.css را چاپ می‌کند (متغیرهای CSS + @font-face)
 *  style_font_save()     اعتبارسنجی و ذخیره‌ی فایل فونت در assets/fonts/ (برای تب استایل)
 *  style_diagnose()      پیدا کردن خرابی‌های واقعی استایل (رنگ نامعتبر / کنتراست کم / فونت گم‌شده / فایل اضافه)
 *  style_repair()        تعمیر فقط همان خرابی‌ها؛ تنظیمات سالم کاربر دست‌نخورده می‌ماند (ریست نیست)
 *
 * امنیت: فقط پسوند woff2/woff/ttf/otf، حجم تا 2 مگابایت، نوع از «امضای» واقعی فایل بررسی می‌شود،
 * اسم فایل تصادفی است و پوشه‌ی assets/fonts/ اجرای PHP را ندارد (.htaccess).
 * رنگ‌ها فقط به شکل #RRGGBB قبول می‌شوند (جلوگیری از تزریق CSS).
 * اگر رنگ بدی ذخیره شد و صفحه ناخوانا شد: هر صفحه را با ?default_style=1 باز کنید (استایل ذخیره‌شده نادیده گرفته می‌شود).
 */

function style_defaults()
{
    return ['primary' => '#3E55B7', 'primary_dark' => '#2f4294', 'bg' => '#eef0f7', 'text' => '#222222'];
}

// رنگ‌های فعلی (پیش‌فرض + تنظیمات ذخیره‌شده)
function style_colors()
{
    $out = style_defaults();
    foreach ($out as $k => $def) {
        $v = setting('style_' . $k, '');
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $v)) $out[$k] = strtolower($v);
    }
    return $out;
}

// روشنایی نسبی (WCAG) و نسبت کنتراست دو رنگ
function style_lum($hex)
{
    $c = [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
    foreach ($c as &$v) { $v /= 255; $v = $v <= 0.03928 ? $v / 12.92 : pow(($v + 0.055) / 1.055, 2.4); }
    return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
}
function style_contrast($a, $b)
{
    $l1 = style_lum($a); $l2 = style_lum($b);
    if ($l1 < $l2) { $t = $l1; $l1 = $l2; $l2 = $t; }
    return ($l1 + 0.05) / ($l2 + 0.05);
}

// یک رنگ را تیره‌تر کن (۰..۱)
function style_darken($hex, $f)
{
    $o = '#';
    foreach ([1, 3, 5] as $i) $o .= str_pad(dechex((int)round(hexdec(substr($hex, $i, 2)) * (1 - $f))), 2, '0', STR_PAD_LEFT);
    return $o;
}

// فونت‌های ذخیره‌شده: ['head' => 'نام فایل', 'body' => 'نام فایل'] (فقط اگر فایل واقعا هست)
function style_fonts()
{
    $out = [];
    foreach (['head', 'body'] as $k) {
        $fn = setting('style_font_' . $k, '');
        if ($fn !== '' && preg_match('/^[a-z]+_[0-9a-f]{12}\.(woff2|woff|ttf|otf)$/', $fn) && is_file(APP_ROOT . '/assets/fonts/' . $fn)) $out[$k] = $fn;
    }
    return $out;
}

function style_theme_tag()
{
    if (isset($_GET['default_style'])) return;                 // راه نجات: استایل ذخیره‌شده نادیده گرفته شود
    $c = style_colors(); $d = style_defaults(); $fonts = style_fonts();
    if ($c === $d && !$fonts) return;                          // چیزی عوض نشده؛ همان style.css کافی است
    $fmt = ['woff2' => 'woff2', 'woff' => 'woff', 'ttf' => 'truetype', 'otf' => 'opentype'];
    echo "<style>\n";
    foreach ($fonts as $k => $fn) {                            // @font-face با آدرس نسبی به ریشه‌ی برنامه
        $ext = pathinfo($fn, PATHINFO_EXTENSION);
        echo "@font-face{font-family:'crm-$k';src:url('assets/fonts/$fn') format('{$fmt[$ext]}');font-display:swap}\n";
    }
    echo ":root{--c-primary:{$c['primary']};--c-primary-dark:{$c['primary_dark']};--c-primary-darker:" . style_darken($c['primary_dark'], .15)
       . ";--c-bg:{$c['bg']};--c-text:{$c['text']};";
    if (isset($fonts['body'])) echo "--f-body:'crm-body',Tahoma,sans-serif;";
    if (isset($fonts['head'])) echo "--f-head:'crm-head',Tahoma,sans-serif;";
    echo "}\n</style>\n";
}

// ذخیره‌ی فونت آپلودشده ($_FILES[...]) برای نقش head|body ؛ خروجی: [نام فایل|'' , خطا|'']
function style_font_save($file, $role)
{
    if (!$file || (int)$file['error'] === UPLOAD_ERR_NO_FILE) return ['', ''];
    if ((int)$file['error'] !== UPLOAD_ERR_OK)  return ['', 'آپلود فونت انجام نشد (خطای آپلود یا حجم بیشتر از حد سرور).'];
    if ($file['size'] > 2 * 1048576)            return ['', 'حجم هر فونت حداکثر 2 مگابایت است.'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['woff2', 'woff', 'ttf', 'otf'], true)) return ['', 'فونت باید woff2، woff، ttf یا otf باشد.'];
    $magic = (string)file_get_contents($file['tmp_name'], false, null, 0, 4);       // امضای واقعی فایل
    $ok = ['woff2' => 'wOF2', 'woff' => 'wOFF', 'ttf' => "\x00\x01\x00\x00", 'otf' => 'OTTO'];
    if ($magic !== $ok[$ext] && !($ext === 'ttf' && $magic === 'true')) return ['', 'محتوای فایل با پسوند فونت نمی‌خواند.'];
    $dir = APP_ROOT . '/assets/fonts';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $name = $role . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!@move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) return ['', 'ذخیره‌ی فونت روی سرور انجام نشد (دسترسی نوشتن پوشه‌ی assets/fonts).'];
    return [$name, ''];
}

function style_font_delete($role)
{
    $fn = setting('style_font_' . $role, '');
    if ($fn !== '' && preg_match('/^[a-z]+_[0-9a-f]{12}\.(woff2|woff|ttf|otf)$/', $fn)) @unlink(APP_ROOT . '/assets/fonts/' . $fn);
    save_setting('style_font_' . $role, '');
}

// ---------- تشخیص و تعمیر ----------
// خروجی: لیست مشکل‌ها؛ هر مشکل ['text' => شرح فارسی, 'fix' => تابع تعمیر یا null (null = فقط گزارش)]
function style_diagnose()
{
    $out = [];
    $def = style_defaults();
    $fdir = APP_ROOT . '/assets/fonts';

    // ۱) رنگ ذخیره‌شده‌ای که قالب #RRGGBB ندارد (نادیده گرفته می‌شود ولی در دیتابیس مانده)
    foreach ($def as $k => $dv) {
        $v = (string)setting('style_' . $k, '');
        if ($v !== '' && !preg_match('/^#[0-9a-fA-F]{6}$/', $v)) {
            $out[] = ['text' => "رنگ «$k» مقدار نامعتبر دارد ($v)", 'fix' => function () use ($k) { save_setting('style_' . $k, ''); }];
        }
    }
    // ۲) کنتراست: فقط جفتِ خراب به پیش‌فرض برمی‌گردد، نه کل رنگ‌ها
    $c = style_colors();
    foreach (['primary', 'primary_dark'] as $k) {
        if (style_contrast($c[$k], '#ffffff') < 3) {
            $out[] = ['text' => "رنگ «$k» آن‌قدر روشن است که متن سفید روی آن ناخوانا می‌شود", 'fix' => function () use ($k) { save_setting('style_' . $k, ''); }];
        }
    }
    if (style_contrast($c['bg'], $c['text']) < 4.5) {
        $out[] = ['text' => 'رنگ متن و پس‌زمینه کنتراست کافی ندارند', 'fix' => function () { save_setting('style_bg', ''); save_setting('style_text', ''); }];
    }
    // ۳) فونتی که در تنظیمات ثبت شده ولی فایلش نیست (یا نامش غیرمجاز است)
    foreach (['head' => 'تیتر', 'body' => 'متن'] as $role => $lb) {
        $fn = (string)setting('style_font_' . $role, '');
        if ($fn !== '' && !isset(style_fonts()[$role])) {
            $out[] = ['text' => "فایل فونت $lb ($fn) روی سرور پیدا نشد", 'fix' => function () use ($role) { save_setting('style_font_' . $role, ''); }];
        }
    }
    // ۴) فایل‌های فونتِ بی‌صاحب (آپلود قبلی که جایگزین شده ولی پاک نشده)
    $used = array_values(style_fonts());
    foreach ((array)@glob($fdir . '/*.{woff2,woff,ttf,otf}', GLOB_BRACE) as $f) {
        if (!in_array(basename($f), $used, true)) {
            $out[] = ['text' => 'فایل فونت بی‌استفاده: ' . basename($f), 'fix' => function () use ($f) { @unlink($f); }];
        }
    }
    // ۵) پوشه‌ی فونت یا .htaccess امنیتی آن گم شده
    if (!is_dir($fdir)) {
        $out[] = ['text' => 'پوشه‌ی assets/fonts وجود ندارد', 'fix' => function () use ($fdir) { @mkdir($fdir, 0755, true); }];
    } elseif (!is_file($fdir . '/.htaccess')) {
        $out[] = ['text' => 'فایل .htaccess پوشه‌ی فونت (مانع اجرای PHP) گم شده', 'fix' => function () use ($fdir) {
            @file_put_contents($fdir . '/.htaccess', "# فقط فایل فونت؛ اجرای هر اسکریپتی ممنوع\n<FilesMatch \"\\.(php|phtml|php5|phar|html?|js)$\">\n    Require all denied\n</FilesMatch>\nphp_flag engine off\nOptions -Indexes\n");
        }];
    }
    if (is_dir($fdir) && !is_writable($fdir)) {
        $out[] = ['text' => 'پوشه‌ی assets/fonts قابل نوشتن نیست (آپلود فونت کار نمی‌کند؛ دسترسی پوشه را روی سرور درست کنید)', 'fix' => null];
    }
    return $out;
}

// تعمیر: همه‌ی مشکل‌های قابل‌تعمیر را رفع می‌کند و شرح کارهای انجام‌شده را برمی‌گرداند
function style_repair()
{
    $done = [];
    foreach (style_diagnose() as $p) {
        if ($p['fix']) { ($p['fix'])(); $done[] = $p['text']; }
    }
    return $done;
}
