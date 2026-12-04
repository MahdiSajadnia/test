<?php
/**
 * ماژول «متقاضی تجهیزات امانی»
 * هر مورد = درخواست یک شخص برای دریافت یک دستگاه/تجهیز به‌صورت امانی.
 * فیلدها: دستگاه مورد نیاز / توضیحات / تاریخ (مورد جدید خودکار امروز) / وضعیت (لیست کشویی؛ پیش‌فرض «در انتظار»)
 *
 * - کارت داخل پرونده هر شخص، تنظیمات (اجباری/پیش‌فرض فیلدها)، کارت داشبورد و «لیست و فیلتر» خودکار
 *   از کد مشترک inc/ui/module_card.php و inc/ui/module_list.php می‌آیند؛ این‌جا فقط تعریف ماژول است.
 * - لیست پیش‌فرض (module_list.php?m=equipment_requests): فقط «در انتظار»ها، به ترتیب «قدیمی‌ترین تاریخ اول»
 *   (چون نوبتِ دستگاه با کسی است که زودتر درخواست داده). با «نمایش همه» یا هر فیلتر/جستجو، همه وضعیت‌ها دیده می‌شوند.
 *   از 19.7: list_default یک «فیلتر دکمه‌ای» می‌سازد (همه | در انتظار | تامین شد | ...) که «در انتظار» فعال شروع می‌شود؛ خوانده‌شدن در module_list.php.
 * - کلید تنظیمات: equipment_requests.fields
 */
return [
    'name'           => 'equipment_requests',
    'title'          => 'متقاضی تجهیزات امانی',
    'menu_title'     => 'متقاضی تجهیزات امانی',
    'person_section' => 'person.php',
    'settings'       => 'settings.php',
    'home'           => 'home.php',
    'pages_first'    => true,
    'pages'          => ['new' => ['title' => 'جدید', 'file' => 'new.php']],   // زیرمنوی اول: ثبت سریع (module_new_page)
    'new_label'      => 'متقاضی جدید',   // متن دکمه «+ ...» در کارت داشبورد


    // داشبورد و فیلتر لیست اشخاص
    'table'          => 'equipment_requests',
    'short'          => 'متقاضی تجهیزات',
    'count_word'     => 'درخواست',
    'noun'           => 'درخواست تجهیزات امانی',
    'search'         => ['device', 'description', 'status'],

    // لیست خودکار: پیش‌فرض فقط وضعیت «در انتظار»، قدیمی‌ترین تاریخ اول
    'list_default'      => ['status' => 'در انتظار'],
    'list_date_dir'     => 'asc',
    'list_default_note' => 'فقط متقاضیانِ «در انتظار» نمایش داده می‌شوند، از قدیمی‌ترین درخواست (اولویت تأمین دستگاه).',

    'fields' => [
        'device'       => ['label' => 'دستگاه مورد نیاز', 'required' => true],
        'description'  => ['label' => 'توضیحات', 'kind' => 'textarea'],
        // تاریخ: برای مورد جدید خودکار امروز (قابل تغییر در فرم و در تنظیمات)
        'requested_at' => ['label' => 'تاریخ (شمسی)', 'kind' => 'date', 'mode' => 'today'],
        // مقدار ذخیره‌شده همان عنوان فارسی است (تا فیلتر لیست و اکسل مستقیم کار کنند)
        'status'       => ['label' => 'وضعیت', 'kind' => 'select', 'inline' => true, 'required' => true, 'mode' => 'fixed', 'default' => 'در انتظار',   // inline: لیست کشویی تغییر سریع در لیست و کارت
                          
                           'options' => [
                               'در انتظار'   => 'در انتظار',
                               'تامین شد'    => 'تامین شد',
                               'پاسخگو نبود' => 'پاسخگو نبود',
                               'منصرف شد'    => 'منصرف شد',
                           ]],
    ],

    'schema' => function (PDO $pdo) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS equipment_requests (
            id INT AUTO_INCREMENT PRIMARY KEY,
            person_id INT NOT NULL,                  -- شخص متقاضی
            device VARCHAR(200),                     -- دستگاه مورد نیاز
            description TEXT,                        -- توضیحات
            requested_at DATE NOT NULL,              -- تاریخ درخواست (میلادی ذخیره می‌شود)
            status VARCHAR(30) NOT NULL DEFAULT 'در انتظار',   -- در انتظار | تامین شد | پاسخگو نبود | منصرف شد
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (person_id) REFERENCES persons(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    },
];
