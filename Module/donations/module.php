<?php
/**
 * ماژول «خیرین»
 * این فایل مشخصات ماژول را برمی‌گرداند؛ پوشه Module/ خودکار خوانده می‌شود.
 *
 * کلیدها:
 *   name           نام لاتین یکتا (برای تب تنظیمات و کلید تنظیمات)
 *   title          عنوان فارسی (نام تب تنظیمات)
 *   person_section فایلی که داخل صفحه پرونده هر شخص نمایش داده می‌شود
 *   settings       فایلی که تب تنظیمات ماژول است (فقط مدیر)
 *   menu           (اختیاری) آیتم‌های منو:  [['title' => 'عنوان', 'url' => 'آدرس']]
 *   schema         تابعی که جدول‌های ماژول را می‌سازد (خودکار اجرا می‌شود)
 */
// گزینه‌های یک لیست کشویی ماژول از تنظیمات (هر خط یک مورد) → [مقدار => مقدار]
// (شرط function_exists چون module.php ممکن است بیش از یک بار خوانده شود)
if (!function_exists('donation_list')) {
    function donation_list($key)
    {
        $items = array_filter(array_map('trim', explode("\n", setting($key, ''))));
        return array_combine($items, $items) ?: [];
    }
}

return [
    'name'           => 'donations',
    'title'          => 'خیرین',
    'person_section' => 'person.php',
    'settings'       => 'settings.php',
    'home'           => 'home.php',
    'pages_first'    => true,
    'pages'          => ['new' => ['title' => 'جدید', 'file' => 'new.php']],   // زیرمنوی اول: ثبت سریع (module_new_page)
    'noun'           => 'مورد اهدایی',
    // بعد از ثبت از صفحه «جدید»: اگر ماژول اموال فعال است، پیشنهاد «افزودن به اموال» (مثل ثبت از کارت پرونده)
    'after_new'      => function ($rid) { return isset(modules()['assets']) ? '&asset_offer=' . (int)$rid : ''; },
    'new_label'      => 'اهدای جدید',   // متن دکمه «+ ...» در کارت داشبورد
          // کارت آمار در داشبورد

    // برای فیلتر و شمارش در داشبورد: جدول ماژول (باید ستون person_id داشته باشد)،
    // عنوان کوتاه و واحد شمارش؛ مثلا «اهدایی 3 مورد»
    'table'          => 'donations',
    'short'          => 'اهدایی',
    'count_word'     => 'مورد',

    // ستون‌های متنی که در فیلتر این ماژول (داشبورد) هم جستجو می‌شوند
    'search'         => ['title', 'context', 'donated_to', 'memorial', 'city'],

    // عنوان گروه ماژول در منوی کناری. زیرمنوی «لیست و فیلتر» خودکار ساخته می‌شود (از table و fields)
    'menu_title'     => 'اهدای خیرین',
    // واحد مبلغ برای لیست خودکار (جمع فیلدهای عددی با همین واحد نمایش داده می‌شود)
    'unit'           => function () { return setting('donations.unit', 'تومان'); },


    // فیلدهای قابل مدیریت (اجباری/اختیاری و مقدار پیش‌فرض) در تب تنظیمات؛ توضیح کلیدها در inc/lib/fields.php
    'fields' => [
        'title'      => ['label' => 'عنوان مشارکت', 'required' => true],
        // لیست‌های کشویی: گزینه‌ها از تب تنظیمات ماژول (هر خط یک مورد) خوانده می‌شود
        'context'    => ['label' => 'زمینه مشارکت', 'kind' => 'select',
                         'options' => function () { return donation_list('donations.contexts'); }],
        'donated_to' => ['label' => 'اهدا به'],
        'amount'     => ['label' => 'مبلغ اهدایی', 'kind' => 'number', 'required' => true],
        'memorial'   => ['label' => 'توضیحات (یادبود، نیت و...)', 'kind' => 'textarea'],
        // legacy: تنظیم قدیمی «شهرستان پیش‌فرض» تا وقتی فیلدها ذخیره نشده‌اند کار می‌کند
        'city'       => ['label' => 'شهرستان', 'kind' => 'select', 'legacy' => 'donations.city',
                         'options' => function () { return donation_list('donations.cities'); }],
        // تاریخ: اگر خالی بماند امروز ثبت می‌شود (ستون در دیتابیس اجباری است)
        'donated_at' => ['label' => 'تاریخ اهدا (شمسی)', 'kind' => 'date', 'mode' => 'today'],
    ],

    'schema' => function (PDO $pdo) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS donations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            person_id INT NOT NULL,              -- شخص اهداکننده
            title VARCHAR(150) NOT NULL,         -- عنوان مشارکت
            context VARCHAR(100),                -- زمینه مشارکت
            donated_to VARCHAR(150),             -- اهدا به
            amount BIGINT NOT NULL DEFAULT 0,    -- مبلغ اهدایی
            memorial VARCHAR(255),               -- یادبود (نیت)
            city VARCHAR(80),                    -- شهرستان
            donated_at DATE NOT NULL,            -- تاریخ اهدا (میلادی ذخیره می‌شود)
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (person_id) REFERENCES persons(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        add_column($pdo, 'donations', 'created_by', 'INT NULL');   // کاربر ثبت‌کننده
        // «توضیحات (یادبود، نیت و...)» متن طولانی شد: اگر هنوز VARCHAR است به TEXT تبدیل شود
        $t = $pdo->query("SHOW COLUMNS FROM donations LIKE 'memorial'")->fetch();
        if ($t && stripos($t['Type'], 'varchar') !== false) {
            $pdo->exec("ALTER TABLE donations MODIFY memorial TEXT");
        }
    },
];
