<?php
/**
 * ساخت assets/css/style.css از روی بخش‌های assets/css/src/*.css (به ترتیب نام فایل).
 *   php tools/build_css.php            ← ساخت
 *   php tools/build_css.php --check    ← فقط بررسی اینکه style.css با src هماهنگ است (کد خروج ۱ = نیاز به ساخت)
 * CSS را فقط در src ویرایش کنید؛ style.css خروجی است (بدون build، یک درخواست HTTP برای مرورگر).
 */
if (PHP_SAPI !== "cli") { http_response_code(404); exit; }   // فقط خط فرمان
$dir = dirname(__DIR__) . '/assets/css';
$out = '';
foreach (glob($dir . '/src/*.css') as $f) {
    $out .= "/* ===== " . basename($f) . " ===== */\n" . rtrim(file_get_contents($f)) . "\n\n";
}
$out = "/* فایل ساخته‌شده — مستقیم ویرایش نکنید؛ منبع: assets/css/src/*.css ؛ ساخت: php tools/build_css.php */\n\n" . $out;
if (in_array('--check', $argv ?? [], true)) {
    $same = is_file("$dir/style.css") && file_get_contents("$dir/style.css") === $out;
    echo $same ? "OK\n" : "style.css با src هماهنگ نیست؛ php tools/build_css.php را اجرا کنید\n";
    exit($same ? 0 : 1);
}
file_put_contents("$dir/style.css", $out);
echo "ساخته شد: " . strlen($out) . " بایت از " . count(glob($dir . '/src/*.css')) . " بخش\n";
