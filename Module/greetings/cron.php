<?php
/**
 * ورودی کرون واقعی برای ماژول «تبریک خودکار» (اختیاری ولی مطمئن‌تر از هوک داخلی)
 *
 * هر ۱۰ دقیقه اجرا شود؛ خودش ساعت ارسال و فعال‌بودن را بررسی می‌کند و به هر نفر در هر روز فقط یک پیامک موفق می‌فرستد.
 *   کرون لینوکس / Task Scheduler ویندوز (CLI):   php /مسیر/crm/Module/greetings/cron.php
 *   یا از راه وب:                                  curl "https://دامنه/crm/Module/greetings/cron.php?key=کلید"
 * کلید وب در «تنظیمات ← ماژول‌ها ← تبریک خودکار» نمایش داده می‌شود. در CLI کلید لازم نیست.
 */
require_once __DIR__ . '/../../inc/core/functions.php';

if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
    $key = grt_opt('cron_key');
    if ($key === '' || !hash_equals($key, (string)($_GET['key'] ?? ''))) {
        http_response_code(403);
        die('forbidden');
    }
}

echo grt_result_text(grt_run('auto')) . "\n";
