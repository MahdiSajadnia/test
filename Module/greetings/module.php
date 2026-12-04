<?php
/**
 * ماژول «تبریک خودکار» (greetings)
 * ارسال خودکار پیامک تبریک تولد (به تاریخ «شمسی») برای اشخاص حقیقی CRM که تاریخ تولد و شماره موبایل دارند.
 * (تبدیل‌شده از افزونه وردپرس «تبریک تولد پیامکی»؛ پنل پیامک: ippanel با پترن)
 *
 * - لیست افراد: منوی اصلی ← تبریک خودکار ← «لیست تولدها» (فیلتر دسته‌بندی/زمان/وضعیت، غیرفعال‌سازی تبریک هر نفر)
 * - تنظیمات: تنظیمات ← ماژول‌ها ← تبریک خودکار (پنل پیامک، ساعت ارسال، دسته‌بندی‌های مجاز، تست، اجرای دستی)
 * - زمان‌بندی: هوک boot (با اولین درخواست بعد از ساعت ارسال) + cron.php برای کرون واقعی سیستم‌عامل
 * - جدول‌ها: greetings_logs (گزارش ارسال‌ها)، greetings_optout (افرادی که تبریک نمی‌گیرند)
 * - کلیدهای تنظیمات: greetings.enabled/username/password/sender/pattern/var/hour/minute/name_mode/cats/cron_key/last_run/last_check
 * - غیرفعال‌کردن: تیک «فعال» در تنظیمات، یا نام پوشه را با _ شروع کنید (_greetings)
 */
require_once __DIR__ . '/lib.php';

return [
    'name'       => 'greetings',
    'title'      => 'تبریک خودکار',
    'menu_title' => 'تبریک خودکار',
    'settings'   => 'settings.php',
    'home'       => 'home.php',                  // کارت داشبورد: متولدین امروز و هفته آینده

    // زیرمنوهای اختصاصی (module_page.php?m=greetings&p=KEY)
    'pages' => [
        'list' => ['title' => 'لیست تولدها',   'file' => 'list.php'],
        'logs' => ['title' => 'گزارش ارسال‌ها', 'file' => 'logs.php'],
    ],

    // هوک boot: اگر ساعت ارسال رسیده باشد، بعد از پایان درخواست، تبریک‌های امروز فرستاده می‌شود
    'boot' => 'grt_boot',

    'schema' => function (PDO $pdo) {
        // گزارش ارسال‌ها. person_id عمداً کلید خارجی نیست تا با حذف شخص، گزارش (با نام ثابت) بماند.
        $pdo->exec("CREATE TABLE IF NOT EXISTS greetings_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            person_id INT NULL,                  -- NULL = پیامک تست
            name VARCHAR(150),                   -- نامی که در پیامک رفت
            mobile VARCHAR(20),
            kind VARCHAR(10) NOT NULL,           -- auto = خودکار ، manual = دستی ، test = تست
            ok TINYINT(1) NOT NULL DEFAULT 0,    -- 1 = موفق
            response VARCHAR(255),               -- پاسخ پنل / خطا
            sent_date DATE NOT NULL,             -- روز ارسال (برای جلوگیری از پیامک تکراری در یک روز)
            created_at DATETIME NOT NULL,
            KEY idx_person_day (person_id, sent_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // افرادی که مدیر تبریک را برایشان غیرفعال کرده است
        $pdo->exec("CREATE TABLE IF NOT EXISTS greetings_optout (
            person_id INT PRIMARY KEY,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (person_id) REFERENCES persons(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    },
];
