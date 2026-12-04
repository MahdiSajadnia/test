<?php
/**
 * ورودی کرون واقعی برای ماژول «مناسبت‌ها» (اختیاری؛ بدون آن هم با اولین ورود بعد از ساعت ارسال کار می‌کند)
 *
 * روزی یک بار (یا هر ساعت) اجرا شود؛ چندبار اجرا شدن در یک روز بی‌خطر است (هر یادآوری فقط یک بار می‌رود).
 * اگر ساعت ارسال هنوز نرسیده باشد، چیزی نمی‌فرستد.
 *   کرون لینوکس / Task Scheduler ویندوز (CLI):   php /مسیر/crm/Module/events/cron.php
 *   یا از راه وب:                                  curl "https://دامنه/crm/Module/events/cron.php?key=کلید"
 * کلید وب در «تنظیمات ← ماژول‌ها ← مناسبت‌ها» نمایش داده می‌شود. در CLI کلید لازم نیست.
 */
require_once __DIR__ . '/../../inc/core/functions.php';

if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
    $key = evt_opt('cron_key');
    if ($key === '' || !hash_equals($key, (string)($_GET['key'] ?? ''))) {
        http_response_code(403);
        die('forbidden');
    }
}

if (evt_opt('enabled', '0') !== '1') die("غیرفعال است\n");
if ((int)date('G') < max(0, min(23, (int)evt_opt('hour', 8)))) die("هنوز ساعت ارسال نرسیده است\n");

save_setting('events.last_day', date('Y-m-d'));
echo evt_result_text(evt_run()) . "\n";
