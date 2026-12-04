<?php
/**
 * بارگذار خودکار کلاس‌ها (PSR-4، سازگار با Composer)
 *   App\Support\Url   ←  inc/classes/Support/Url.php
 *   App\Data\Repository ← inc/classes/Data/Repository.php
 * کدهای قدیمی تابعی (e ، db ، setting ...) بدون تغییر کار می‌کنند؛ کد تازه می‌تواند از کلاس‌های App\ استفاده کند.
 */
spl_autoload_register(function ($class) {
    if (strncmp($class, 'App\\', 4) !== 0) return;
    $file = INC_DIR . '/classes/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) require $file;
});
