<?php
/**
 * ماژول «حمایت دارویی»
 * هر مورد = حمایتی که از یک شخص (دریافت‌کننده‌ی حمایت) برای دارو انجام شده.
 * فیلدها: دارو / کد رهگیری / مبلغ حمایت / نام داروخانه / نام دکتر / تاریخ حمایت (برای مورد جدید خودکار امروز)
 *
 * - کارت داخل پرونده هر شخص، تنظیمات (واحد مبلغ و اجباری/پیش‌فرض فیلدها)، کارت داشبورد و «لیست و فیلتر» خودکار
 *   همه از کد مشترک inc/ui/module_card.php و inc/ui/module_list.php می‌آیند؛ فقط همین تعریف و سه فایل یک‌خطی لازم است.
 * - کلیدهای تنظیمات: drug_support.unit ، drug_support.fields
 */
return [
    'name'           => 'drug_support',
    'title'          => 'حمایت دارویی',
    'menu_title'     => 'حمایت دارویی',
    'person_section' => 'person.php',
    'settings'       => 'settings.php',
    'home'           => 'home.php',
    'pages_first'    => true,
    'pages'          => ['new' => ['title' => 'جدید', 'file' => 'new.php']],   // زیرمنوی اول: ثبت سریع (module_new_page)
    'new_label'      => 'حمایت دارویی جدید',   // متن دکمه «+ ...» در کارت داشبورد


    // داشبورد و فیلتر لیست اشخاص: جدول (ستون person_id لازم است)، عنوان کوتاه و واحد شمارش
    'table'          => 'drug_support',
    'short'          => 'حمایت دارویی',
    'count_word'     => 'مورد',
    'noun'           => 'مورد حمایت دارویی',
    'search'         => ['drug', 'tracking_code', 'pharmacy', 'doctor'],
    'unit'           => function () { return setting('drug_support.unit', 'تومان'); },

    // ترتیب فیلدها = ترتیب ستون‌ها و فرم
    'fields' => [
        'drug'          => ['label' => 'دارو', 'required' => true],
        'tracking_code' => ['label' => 'کد رهگیری'],
        'amount'        => ['label' => 'مبلغ حمایت', 'kind' => 'number', 'required' => true],
        'pharmacy'      => ['label' => 'نام داروخانه'],
        'doctor'        => ['label' => 'نام دکتر'],
        // تاریخ: برای مورد جدید خودکار امروز (قابل تغییر در فرم و در تنظیمات)؛ خالی بماند هم امروز ثبت می‌شود
        'supported_at'  => ['label' => 'تاریخ حمایت (شمسی)', 'kind' => 'date', 'mode' => 'today'],
    ],

    'schema' => function (PDO $pdo) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS drug_support (
            id INT AUTO_INCREMENT PRIMARY KEY,
            person_id INT NOT NULL,                  -- شخص دریافت‌کننده‌ی حمایت
            drug VARCHAR(200),                       -- دارو
            tracking_code VARCHAR(100),              -- کد رهگیری
            amount BIGINT NOT NULL DEFAULT 0,        -- مبلغ حمایت
            pharmacy VARCHAR(150),                   -- نام داروخانه
            doctor VARCHAR(150),                     -- نام دکتر
            supported_at DATE NOT NULL,              -- تاریخ حمایت (میلادی ذخیره می‌شود)
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (person_id) REFERENCES persons(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    },
];
