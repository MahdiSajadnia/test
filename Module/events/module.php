<?php
/**
 * ماژول «یادآوری مناسبت‌ها» (events؛ تا نسخه 21.1 «مناسبت‌ها» نام داشت)
 * تبدیل‌شده از افزونه وردپرس «مناسبت‌های مجمع خیرین سلامت سبزوار» (mojma-events).
 *
 *  - تعریف مناسبت با تقویم شمسی، میلادی یا قمری (هر مناسبت هرسال خودکار تکرار می‌شود)
 *  - لیست مناسبت‌ها مرتب بر اساس «وقوع بعدی» (نزدیک‌ترین اول) با جستجو و صفحه‌بندی
 *  - یادآوری خودکار: چند روز قبل از هر مناسبت (مثلا ۳ و ۱ و ۰ روز) به پیام‌رسان‌ها (ماژول «اطلاع‌رسانی مجازی») و/یا ایمیل
 *  - گزارش ارسال‌ها (۲۰۰ ارسال آخر) و کارت داشبورد
 *
 * - منو: لیست مناسبت‌ها ، افزودن مناسبت ، گزارش ارسال‌ها (module_page.php?m=events&p=list|add|logs)
 * - تنظیمات: تنظیمات ← ماژول‌ها ← یادآوری مناسبت‌ها (فعال‌سازی، مقصد ارسال، روزهای یادآوری، ساعت، قالب پیام، ارسال تستی، کرون)
 * - زمان‌بندی: هوک boot (اولین درخواست بعد از ساعت ارسال، روزی یک بار) + cron.php برای کرون واقعی سیستم‌عامل
 * - جدول‌ها: events (مناسبت‌ها) ، events_logs (گزارش ارسال)
 * - کلیدهای تنظیمات: events.enabled/via_msg/days/hour/template/cron_key/last_run/last_check/last_day
 * - غیرفعال‌کردن: تیک «فعال» در تنظیمات، یا نام پوشه را با _ شروع کنید (_events)
 * - ارسال به پیام‌رسان‌ها از توابع ماژول notify استفاده می‌کند.
 */
require_once __DIR__ . '/lib.php';

return [
    'name'       => 'events',
    'title'      => 'یادآوری مناسبت‌ها',
    'menu_title' => 'یادآوری مناسبت‌ها',
    'settings'   => 'settings.php',
    'home'       => 'home.php',                  // کارت داشبورد: مناسبت‌های نزدیک

    // زیرمنوها (module_page.php?m=events&p=KEY) ؛ افزودن و ویرایش یک فایل‌اند (ویرایش: &edit=ID)
    'pages' => [
        'list' => ['title' => 'لیست مناسبت‌ها',  'file' => 'list.php'],
        'add'  => ['title' => 'افزودن مناسبت',   'file' => 'form.php'],
        'logs' => ['title' => 'گزارش ارسال‌ها',   'file' => 'logs.php'],
    ],

    // هوک boot: اگر ساعت ارسال رسیده و امروز بررسی نشده، بعد از پایان درخواست یادآوری‌ها فرستاده می‌شود
    'boot' => 'evt_boot',

    'schema' => function (PDO $pdo) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `events` (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(255) NOT NULL,                 -- عنوان مناسبت
            calendar_type VARCHAR(20) NOT NULL DEFAULT 'jalali',   -- jalali | gregorian | hijri
            event_month TINYINT UNSIGNED NOT NULL DEFAULT 1,
            event_day TINYINT UNSIGNED NOT NULL DEFAULT 1,
            last_marker VARCHAR(40) NULL,                -- جلوگیری از یادآوری تکراری: «تاریخ وقوع_روز مانده»
            created_by INT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // گزارش ارسال‌ها؛ فقط ۲۰۰ ردیف آخر نگه داشته می‌شود (evt_log)
        $pdo->exec("CREATE TABLE IF NOT EXISTS `events_logs` (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(255) NOT NULL,                 -- عنوان مناسبت (یا «ارسال تستی»)
            ok TINYINT(1) NOT NULL DEFAULT 0,            -- 1 = موفق
            message TEXT NULL,                           -- مقصدها / دلیل خطا
            created_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    },
];
