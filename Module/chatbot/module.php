<?php
/**
 * ماژول «چت‌بات» — ایجنت سریع و امن داخل بانک اطلاعات (دکمه‌ی شناور پایین-چپ، پاپ‌آپ ریسپانسیو)
 *
 * چه می‌کند: فارسی می‌فهمد و با «ابزارهای از پیش تعریف‌شده» روی کل بانک اطلاعات کار می‌کند:
 *   خواندن و ساخت فیلتر (کارت لینک‌دار به صفحه‌ی مربوطه؛ بدون جدول شلوغ داخل چت):
 *     جستجوی عمیق اشخاص (حتی نام پدر، بیوگرافی، یادداشت، کد ملی، آدرس، معرف، تاریخ تولد)، فیلتر ماژول‌ها، امانی‌ها، اموال،
 *     صورتجلسات و مصوبات، همراه‌سرا (با محدودیت ساختمان مسئول)، مناسبت‌ها و گزارش فعالیت کاربران (فقط مدیر).
 *   نوشتن/ایجاد (همیشه ابتدا پیشنهاد + تایید دکمه‌ای کاربر):
 *     ساخت پرونده شخص (با همه فیلدها)، افزودن شماره/ارتباط، ثبت رکورد ماژول‌ها، ثبت نامه، افزودن اموال،
 *     تحویل/بازگشت امانی، تغییر وضعیت متقاضی، ثبت اقامت همراه‌سرا، ثبت مناسبت، ثبت صورتجلسه و تغییر وضعیت مصوبه.
 * امنیت (همه در Module/chatbot/lib.php و tools.php):
 *   - هیچ ابزار حذف، ویرایش گسترده، تنظیمات، کاربران، رمز یا بک‌آپ وجود ندارد؛ SQL خام هرگز ساخته نمی‌شود.
 *   - هر نوشتن ابتدا «پیشنهاد» است؛ کاربر پارامترهای دقیق را می‌بیند و با کلیک تایید می‌کند.
 *   - دسترسی‌ها و محدودیت‌ها (از جمله hs_scope در همراه‌سرا و دسترسی مدیر) عینا رعایت می‌شوند.
 *   - فقط درباره‌ی همین بانک اطلاعات جواب می‌دهد؛ سقف تعداد پیام در ساعت؛ کد ملی و شماره ماسک می‌شوند؛ همه اقدام‌ها لاگ می‌شوند.
 */
return [
    'name'     => 'chatbot',
    'title'    => 'چت‌بات',
    'settings' => 'settings.php',

    'schema' => function (PDO $pdo) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS chatbot_chats (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            messages MEDIUMTEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS chatbot_actions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            chat_id INT NOT NULL,
            user_id INT NOT NULL,
            tool VARCHAR(50) NOT NULL,
            args TEXT NOT NULL,
            summary TEXT NOT NULL,
            status VARCHAR(12) NOT NULL DEFAULT 'pending',   -- pending | running | done | failed | cancelled
            result TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            done_at DATETIME NULL,
            INDEX (chat_id), INDEX (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // نسخه 21.6: شخص‌های «شناخته‌شده» در گفتگو (ضد شناسه‌ی جعلی مدل) ، وابستگی گام‌ها و نتیجه‌ی ساخت‌یافته
        add_column($pdo, 'chatbot_chats', 'known', 'TEXT NULL');
        add_column($pdo, 'chatbot_actions', 'depends_on', 'INT NULL');
        add_column($pdo, 'chatbot_actions', 'result_json', 'TEXT NULL');
        $pdo->exec("CREATE TABLE IF NOT EXISTS chatbot_usage (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            prompt VARCHAR(400) NOT NULL DEFAULT '',
            tools VARCHAR(400) NOT NULL DEFAULT '',
            ok TINYINT(1) NOT NULL DEFAULT 1,
            error VARCHAR(400) NOT NULL DEFAULT '',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX (user_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // ثبت مدت‌زمان پاسخ‌گویی (میلی‌ثانیه) برای پایش سرعت در تب ممیزی
        add_column($pdo, 'chatbot_usage', 'duration_ms', 'INT NOT NULL DEFAULT 0');
    },
];
