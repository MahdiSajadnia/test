<?php
/**
 * ماژول «اموال»
 *  - اموال دائمی: شماره ۶ رقمی، عنوان، دسته‌بندی، تاریخ خرید/اهدا، قیمت خرید/اهدا، توضیحات
 *  - اموال امانی: همه فیلدهای بالا + جریمه امانی
 *  - چهار زیرمنو: افزودن اموال دائمی ، لیست اموال دائمی ، افزودن اموال امانی ، لیست اموال امانی
 *  - هر لیست: جستجو، فیلتر دسته‌بندی، جمع قیمت، ویرایش و حذف
 *  - تنظیمات: فهرست دسته‌بندی‌ها و واحد پول
 *
 * نصب: پوشه assets را داخل Module/ بگذارید. جدول خودکار ساخته می‌شود.
 * (عمداً کلیدهای table و fields ندارد: لیست خودکار برنامه به ستون person_id نیاز دارد و اموال به شخص وابسته نیستند.)
 */
require_once __DIR__ . '/lib.php';

return [
    'name'       => 'assets',
    'title'      => 'اموال',
    'menu_title' => 'اموال',
    'settings'   => 'settings.php',
    'home'       => 'home.php',                 // کارت آمار در داشبورد (صفحه اصلی)

    // چهار زیرمنو (امانی بالاتر از دائمی)؛ هر جفت (افزودن/لیست) یک فایل مشترک دارد و نوع اموال از کلید صفحه خوانده می‌شود
    'pages' => [
        'add_loan'       => ['title' => 'افزودن اموال امانی', 'file' => 'form.php'],
        'list_loan'      => ['title' => 'لیست اموال امانی',   'file' => 'list.php'],
        'add_permanent'  => ['title' => 'افزودن اموال دائمی', 'file' => 'form.php'],
        'list_permanent' => ['title' => 'لیست اموال دائمی',   'file' => 'list.php'],
    ],

    'schema' => function (PDO $pdo) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS assets (
            id INT AUTO_INCREMENT PRIMARY KEY,
            kind VARCHAR(10) NOT NULL DEFAULT 'permanent',   -- permanent = دائمی ، loan = امانی
            asset_no CHAR(6) NOT NULL,                        -- شماره ۶ رقمی (در هر نوع یکتا)
            title VARCHAR(150) NOT NULL,                      -- عنوان
            category VARCHAR(100),                            -- دسته‌بندی
            penalty BIGINT NOT NULL DEFAULT 0,                -- جریمه امانی (فقط اموال امانی)
            acquired_at DATE NULL,                            -- تاریخ خرید / اهدا (میلادی ذخیره می‌شود)
            price BIGINT NULL,                                -- قیمت خرید / اهدا
            description TEXT,                                 -- توضیحات
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_kind_no (kind, asset_no)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // اگر این مال از یک «خیرین» ساخته شده، شناسه آن اهدا (برای نمایش «در اموال ثبت شده» در ماژول خیرین)
        add_column($pdo, 'assets', 'donation_id', 'INT NULL');
        // فایل‌های پیوست اموال (چندتایی؛ عکس فاکتور، گارانتی، عکس مال ...). نام روی دیسک تصادفی و در زیرپوشه‌ی uploads است
        $pdo->exec("CREATE TABLE IF NOT EXISTS asset_files (
            id INT AUTO_INCREMENT PRIMARY KEY,
            asset_id INT NOT NULL,
            title VARCHAR(150) NOT NULL DEFAULT '',
            original_name VARCHAR(200) NOT NULL,
            stored_name CHAR(32) NOT NULL,
            ext VARCHAR(10) NOT NULL,
            size BIGINT NOT NULL DEFAULT 0,
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (asset_id) REFERENCES assets(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    },
];
