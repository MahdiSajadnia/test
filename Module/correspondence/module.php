<?php
/**
 * ماژول «مکاتبات»
 *  - دو نوع نامه: «خارجه» (صادره؛ با فایل Word A4/A5) و «وارده» (دریافتی؛ ثبت و بایگانی با پیوست)
 *  - ثبت نامه: گیرنده/فرستنده (از بانک اطلاعات اشخاص)، موضوع، متن بدنه، رونوشت، شماره، تاریخ، توضیحات داخلی و فایل‌های پیوست
 *  - فایل Word (A4 و A5) ذخیره نمی‌شود؛ هر بار که «دانلود» زده شود از روی اطلاعات نامه در لحظه ساخته و فرستاده می‌شود
 *  - کارت «مکاتبات» داخل پرونده گیرنده: لیست نامه‌ها، دانلود A4 و A5 (ساخت در لحظه)، ویرایش حذف
 *  - لیست و فیلتر خودکار برنامه (از کلیدهای table و fields) + دکمه فیلتر در داشبورد
 *
 * نصب: پوشه correspondence را داخل Module/ بگذارید. هیچ ثبت‌نامی لازم نیست؛ جدول خودکار ساخته می‌شود.
 * پیش‌نیاز: افزونه zip در PHP (در XAMPP پیش‌فرض روشن است) و قابل نوشتن بودن پوشه uploads/
 * ساخت فایل Word: کتابخانه مشترک inc/lib/docx.php
 */
require_once __DIR__ . '/lib.php';

return [
    'name'           => 'correspondence',
    'title'          => 'مکاتبات',
    'menu_title'     => 'مکاتبات',
    'person_section' => 'person.php',
    'settings'       => 'settings.php',
    'home'           => 'home.php',          // کارت آمار در داشبورد

    // داشبورد: فیلتر «مکاتبات» و شمارنده «مکاتبه 2 نامه» جلوی هر شخص
    'table'          => 'correspondence',
    'short'          => 'مکاتبه',
    'count_word'     => 'نامه',

    // ستون‌های متنی که در جستجوی داشبورد (فیلتر ماژول) هم دنبال می‌شوند
    'search'         => ['subject', 'body', 'cc', 'letter_no', 'description', 'signer', 'recipient_title'],

    // فیلتر دکمه‌ای بالای لیست: همه | خارجه | وارده
    'list_default'   => ['direction' => '__all__'],

    // زیرمنوها (علاوه بر «لیست و فیلتر» خودکار)؛ pages_first: «نامه جدید» بالاتر از «لیست و فیلتر» بیاید
    // ستون «دانلود» در لیست و فیلتر: دکمه‌های A4 و A5 (فقط نامه‌ی خارجه فایل Word دارد)؛ دانلود از مسیر کارت پرونده (با کنترل دسترسی)
    'row_actions_title' => 'دانلود Word',
    'row_actions' => function ($r) {
        if (($r['direction'] ?? '') === 'وارده') return '<span class="muted">—</span>';
        $b = 'person.php?id=' . (int)$r['person_id'] . '&corr_dl=' . (int)$r['id'] . '&s=';
        return '<div class="act-btns"><a class="act-btn act-dl" href="' . e($b . 'a4') . '" title="دانلود فایل Word با اندازه A4">⬇ A4</a><a class="act-btn act-dl" href="' . e($b . 'a5') . '" title="دانلود فایل Word با اندازه A5">⬇ A5</a></div>';
    },

    'pages_first' => true,
    'pages' => [
        'new' => ['title' => 'نامه جدید', 'file' => 'new.php'],      // یک صفحه برای هر دو نوع؛ نوع (وارده/خارجه) با دکمه‌ی انتخاب بالای فرم
    ],

    // فیلدهای قابل مدیریت (اجباری/پیش‌فرض در تنظیمات) و ستون‌های لیست خودکار
    // (متن بدنه عمداً در لیست خودکار نیست تا لیست طولانی نشود؛ در بایگانی و جستجو هست)
    'fields' => [
        'direction'   => ['label' => 'نوع نامه', 'kind' => 'select', 'locked' => true, 'options' => ['خارجه' => 'خارجه', 'وارده' => 'وارده']],
        'subject'     => ['label' => 'موضوع', 'required' => true],
        'letter_no'   => ['label' => 'شماره نامه'],
        'letter_date' => ['label' => 'تاریخ نامه (شمسی)', 'kind' => 'date', 'mode' => 'today'],
        'description' => ['label' => 'توضیحات', 'kind' => 'textarea'],
    ],

    'schema' => function (PDO $pdo) {
        // نسخه 21: نوع نامه (خارجه/وارده)، توضیحات و فایل‌های پیوست؛ نامه‌های قبلی همگی «خارجه» محسوب می‌شوند
        $mig = function () use ($pdo) {
            add_column($pdo, 'correspondence', 'direction', "VARCHAR(10) NOT NULL DEFAULT 'خارجه'");
            add_column($pdo, 'correspondence', 'description', 'TEXT NULL');
        };
        $pdo->exec("CREATE TABLE IF NOT EXISTS correspondence (
            id INT AUTO_INCREMENT PRIMARY KEY,
            person_id INT NOT NULL,                  -- گیرنده (از جدول persons)
            recipient_title VARCHAR(60),             -- عنوان گیرنده: جناب آقای / مدیریت محترم ...
            letter_no VARCHAR(50),                   -- شماره نامه
            letter_date DATE NOT NULL,               -- تاریخ نامه (میلادی ذخیره می‌شود)
            subject VARCHAR(250) NOT NULL,           -- موضوع
            body MEDIUMTEXT,                         -- متن بدنه
            cc TEXT,                                 -- رونوشت (هر خط یک گیرنده)
            signer VARCHAR(150),                     -- امضاکننده
            signer_title VARCHAR(150),               -- سمت امضاکننده
            file_a4 CHAR(32),                        -- (قدیمی، دیگر استفاده نمی‌شود)
            file_a5 CHAR(32),                        -- (قدیمی، دیگر استفاده نمی‌شود)
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (person_id) REFERENCES persons(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $mig();
        // فایل‌های پیوست نامه (چندتایی). نام روی دیسک تصادفی ۳۲ حرفی در uploads/ است (مثل فایل‌های پیوست اشخاص)
        $pdo->exec("CREATE TABLE IF NOT EXISTS correspondence_files (
            id INT AUTO_INCREMENT PRIMARY KEY,
            letter_id INT NOT NULL,
            original_name VARCHAR(200) NOT NULL,
            stored_name CHAR(32) NOT NULL,
            ext VARCHAR(10) NOT NULL,
            size BIGINT NOT NULL DEFAULT 0,
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (letter_id) REFERENCES correspondence(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    },
];
