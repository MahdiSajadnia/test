<?php
/**
 * ماژول «حمایت معیشتی»
 * هر مورد = حمایت معیشتی که از یک شخص (دریافت‌کننده‌ی حمایت) انجام شده.
 * فیلدها: توضیحات / مبلغ حمایت / تاریخ حمایت (برای مورد جدید خودکار امروز)
 *
 * - کارت پرونده، تنظیمات، کارت داشبورد و «لیست و فیلتر» خودکار از کد مشترک inc/ui/module_card.php و inc/ui/module_list.php می‌آیند.
 * - کلیدهای تنظیمات: living_support.unit ، living_support.fields
 */
return [
    'name'           => 'living_support',
    'title'          => 'حمایت معیشتی',
    'menu_title'     => 'حمایت معیشتی',
    'person_section' => 'person.php',
    'settings'       => 'settings.php',
    'home'           => 'home.php',
    'pages_first'    => true,
    'pages'          => ['new' => ['title' => 'جدید', 'file' => 'new.php']],   // زیرمنوی اول: ثبت سریع (module_new_page)
    'new_label'      => 'حمایت معیشتی جدید',   // متن دکمه «+ ...» در کارت داشبورد


    'table'          => 'living_support',
    'short'          => 'حمایت معیشتی',
    'count_word'     => 'مورد',
    'noun'           => 'مورد حمایت معیشتی',
    'search'         => ['description'],
    'unit'           => function () { return setting('living_support.unit', 'تومان'); },

    'fields' => [
        'description'  => ['label' => 'توضیحات', 'kind' => 'textarea'],
        'amount'       => ['label' => 'مبلغ حمایت', 'kind' => 'number', 'required' => true],
        'supported_at' => ['label' => 'تاریخ حمایت (شمسی)', 'kind' => 'date', 'mode' => 'today'],
    ],

    'schema' => function (PDO $pdo) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS living_support (
            id INT AUTO_INCREMENT PRIMARY KEY,
            person_id INT NOT NULL,                  -- شخص دریافت‌کننده‌ی حمایت
            description TEXT,                        -- توضیحات
            amount BIGINT NOT NULL DEFAULT 0,        -- مبلغ حمایت
            supported_at DATE NOT NULL,              -- تاریخ حمایت (میلادی ذخیره می‌شود)
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (person_id) REFERENCES persons(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    },
];
