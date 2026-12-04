<?php
/**
 * ماژول «ارسال پیام انبوه» (پیامک مستقیم با متن آزاد از طریق ippanel Edge)
 *
 *  - ارسال به: اشخاص بانک اطلاعات (فیلتر نوع و دسته‌بندی) و/یا شماره‌های واردشده‌ی دستی
 *  - پیش از ارسال: برآورد هزینه (پارت، همراه اول/سایر، جمع به ریال و تومان) و مقایسه با موجودی پنل
 *  - ارسال فوری یا زمان‌بندی‌شده (حداقل 5 دقیقه بعد، حداکثر 3 ماه)
 *  - گزارش هر ارسال با کدهای خطا و تفسیر فارسی، و لاگ فعالیت با جزئیات (به پیام‌رسان‌ها هم می‌رسد)
 *  - هیچ تنظیم API ندارد: کلید و سرشماره در «تنظیمات ← اتصال‌دهنده ← پیامک» است.
 * جدول: bulk_sms (یک ردیف به ازای هر ارسال)
 */
return [
    'name'  => 'bulk_sms',
    'title' => 'ارسال پیام انبوه',
    'menu_before' => 'events',        // در منو درست بالای «یادآوری مناسبت‌ها»

    'pages_first' => true,
    'pages' => [
        'send'    => ['title' => 'ارسال پیام جدید', 'file' => 'send.php'],
        'history' => ['title' => 'گزارش ارسال‌ها',  'file' => 'history.php'],
    ],

    'schema' => function (PDO $pdo) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS bulk_sms (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NULL,
            user_name VARCHAR(100) NOT NULL DEFAULT '',
            message TEXT NOT NULL,
            audience VARCHAR(500) NOT NULL DEFAULT '',
            requested INT NOT NULL DEFAULT 0,
            accepted INT NOT NULL DEFAULT 0,
            parts INT NOT NULL DEFAULT 1,
            est_cost BIGINT NOT NULL DEFAULT 0,
            scheduled_at VARCHAR(30) NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'sent',
            outbox_ids TEXT NULL,
            response TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    },
];
