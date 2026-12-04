<?php
/**
 * ماژول «اهدای امانی تجهیزات» (نسخه 19.0: غیر قراردادمحور)
 *
 * هر مالی که به یک شخص امانت داده می‌شود یک «ردیف مستقل» است (شخص + مال + تاریخ تحویل + مهلت + تاریخ بازگشت).
 * دیگر «قرارداد» که چند مال را به هم ببندد وجود ندارد؛ هر مال جدا تحویل می‌شود، جدا برمی‌گردد، جدا ویرایش/حذف می‌شود
 * و در لیست «اموال در دست متقاضیان» هم ردیف مستقل دارد.
 *
 *  - مشخصات خود شخص: «معرف» و «مدارک تحویل داده شده» (ستون‌های persons.loan_referrer / loan_documents)؛ «نام پدر» در فرم اصلی اشخاص است (persons.father_name).
 *    در فرم «تحویل جدید» و کارت پرونده‌ی شخص ویرایش می‌شوند و همین‌ها در فرم چاپی می‌آیند.
 *  - مال‌ها فقط از ماژول «اموال» (نوع امانی) انتخاب می‌شوند و فقط آن‌هایی که الان دست کسی نیستند.
 *  - ثبت تحویل: اگر شخص «متقاضی تجهیزات امانی» با وضعیت «در انتظار» دارد، وضعیت آن‌ها به «تامین شد» تغییر می‌کند.
 *  - موعد بازگشت = تاریخ تحویل + مهلت (روز) ؛ «زمان عودت» = روز تاخیر یا برگشت زودهنگام نسبت به موعد.
 *  - جریمه دیرکرد (خودکار) = روز تاخیر × «جریمه امانی» همان مال (فیلد جریمه در ماژول اموال)؛ ذخیره نمی‌شود، هر بار محاسبه می‌شود.
 *  - چاپ (print.php): «فرم (د) تحویل تجهیزات پزشکی به افراد» روی A5 با همه‌ی مال‌های در دست شخص؛ لوگو از «تنظیمات عمومی».
 *  - زیرمنوها: تحویل جدید ، اموال در دست متقاضیان ، لیست تحویل‌ها
 *
 * جدول‌ها: equipment_loan_items (ردیف مستقل هر مال؛ asset_id از جدول assets)
 *          equipment_loans (قدیمی؛ فقط برای انتقال داده‌های قبل از 19.0، دیگر استفاده نمی‌شود و پاک هم نمی‌شود)
 * کلید تنظیمات: equipment_loans.default_days
 * عمداً کلید fields ندارد؛ لیست‌ها دست‌نویس‌اند.
 */
require_once __DIR__ . '/lib.php';

return [
    'name'           => 'equipment_loans',
    'title'          => 'اهدای امانی تجهیزات',
    'menu_title'     => 'اهدای امانی تجهیزات',
    'person_section' => 'person.php',
    'settings'       => 'settings.php',
    'home'           => 'home.php',

    // داشبورد/لیست اشخاص: دکمه فیلتر و شمارنده «امانی تجهیزات 2 مورد» جلوی هر شخص (هر ردیف مال = یک مورد؛ ستون person_id دارد)
    'table'          => 'equipment_loan_items',
    'short'          => 'امانی تجهیزات',
    'count_word'     => 'مورد',

    'pages_first' => true,
    'pages' => [
        'new'    => ['title' => 'تحویل جدید',             'file' => 'new.php'],
        'active' => ['title' => 'اموال در دست متقاضیان',   'file' => 'active.php'],
        'list'   => ['title' => 'لیست تحویل‌ها',            'file' => 'list.php'],
    ],

    'schema' => function (PDO $pdo) {
        // ---- جدول قدیمی قراردادها: فقط برای انتقال داده‌ی قبل از 19.0 (دیگر نوشته نمی‌شود) ----
        $pdo->exec("CREATE TABLE IF NOT EXISTS equipment_loans (
            id INT AUTO_INCREMENT PRIMARY KEY,
            person_id INT NOT NULL,
            documents TEXT,
            referrer VARCHAR(200),
            delivered_at DATE NOT NULL,
            days SMALLINT UNSIGNED NOT NULL DEFAULT 15,
            due_at DATE NOT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'در دست متقاضی',
            returned_at DATE NULL,
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (person_id) REFERENCES persons(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // ---- مشخصات امانیِ خود شخص (نه قرارداد) ----
        add_column($pdo, 'persons', 'loan_referrer',  'VARCHAR(200) NULL');   // معرف
        add_column($pdo, 'persons', 'loan_documents', 'TEXT NULL');           // مدارک تحویل داده شده

        // ---- هر مال امانی = یک ردیف مستقل ----
        // asset_id به جدول assets اشاره می‌کند (بدون FOREIGN KEY تا ماژول اموال وابسته نباشد؛ حذف مالِ دارای سابقه با eql_asset_used مسدود می‌شود)
        // loan_id فقط یادگارِ نسخه‌های قبل از 19.0 است (NULL برای ردیف‌های جدید)
        $pdo->exec("CREATE TABLE IF NOT EXISTS equipment_loan_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            loan_id INT NULL,
            person_id INT NOT NULL DEFAULT 0,        -- متقاضی (گیرنده‌ی مال)
            asset_id INT NOT NULL,
            delivered_at DATE NULL,                  -- تاریخ تحویل (میلادی ذخیره می‌شود)
            days SMALLINT UNSIGNED NOT NULL DEFAULT 15,   -- مهلت (تعداد روز)
            due_at DATE NULL,                        -- موعد بازگشت = تحویل + مهلت
            returned_at DATE NULL,                   -- NULL = هنوز دست متقاضی است
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_asset (asset_id),
            KEY idx_person (person_id),
            FOREIGN KEY (person_id) REFERENCES persons(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // ---- انتقال خودکار داده‌های قبل از 19.0 (فقط یک بار، وقتی ستون person_id تازه ساخته شد) ----
        add_column($pdo, 'equipment_loan_items', 'returned_at', 'DATE NULL');
        if (add_column($pdo, 'equipment_loan_items', 'person_id', 'INT NOT NULL DEFAULT 0')) {
            add_column($pdo, 'equipment_loan_items', 'delivered_at', 'DATE NULL');
            add_column($pdo, 'equipment_loan_items', 'days', 'SMALLINT UNSIGNED NOT NULL DEFAULT 15');
            add_column($pdo, 'equipment_loan_items', 'due_at', 'DATE NULL');
            add_column($pdo, 'equipment_loan_items', 'created_by', 'INT NULL');
            add_column($pdo, 'equipment_loan_items', 'created_at', 'TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP');
            // loan_id برای ردیف‌های جدید NULL است؛ اگر کلید خارجی قدیمی مانع شد، اول آن حذف می‌شود (دیگر لازم نیست)
            try {
                $pdo->exec("ALTER TABLE equipment_loan_items MODIFY loan_id INT NULL");
            } catch (Throwable $e) {
                try {
                    $pdo->exec("ALTER TABLE equipment_loan_items DROP FOREIGN KEY equipment_loan_items_ibfk_1");
                    $pdo->exec("ALTER TABLE equipment_loan_items MODIFY loan_id INT NULL");
                } catch (Throwable $e2) {}
            }
            // هر مال، تاریخ‌ها و شخص قرارداد قبلی‌اش را می‌گیرد (مالِ قراردادِ «برگردانده شده» تاریخ بازگشت قرارداد را)
            $pdo->exec("UPDATE equipment_loan_items i JOIN equipment_loans l ON l.id = i.loan_id
                SET i.person_id = l.person_id, i.delivered_at = l.delivered_at, i.days = l.days, i.due_at = l.due_at, i.created_by = l.created_by,
                    i.returned_at = IF(i.returned_at IS NULL AND l.status = 'برگردانده شده', COALESCE(l.returned_at, l.due_at), i.returned_at)");
            // معرف و مدارک قراردادهای قبلی ← مشخصات خود شخص (قراردادهای جدیدتر روی قدیمی‌تر می‌نشینند؛ مقدارِ خالی چیزی را پاک نمی‌کند)
            foreach ($pdo->query("SELECT person_id, documents, referrer FROM equipment_loans ORDER BY delivered_at, id")->fetchAll() as $l) {
                if (trim((string)$l['referrer']) !== '')  $pdo->prepare("UPDATE persons SET loan_referrer = ? WHERE id = ?")->execute([$l['referrer'], $l['person_id']]);
                if (trim((string)$l['documents']) !== '') $pdo->prepare("UPDATE persons SET loan_documents = ? WHERE id = ?")->execute([$l['documents'], $l['person_id']]);
            }
            // ردیف‌های بی‌صاحب (قرارداد حذف‌شده) و کلید خارجی شخص (با حذف شخص، ردیف‌هایش هم پاک شوند)
            try {
                $pdo->exec("DELETE FROM equipment_loan_items WHERE person_id = 0");
                $pdo->exec("ALTER TABLE equipment_loan_items ADD CONSTRAINT fk_eli_person FOREIGN KEY (person_id) REFERENCES persons(id) ON DELETE CASCADE");
            } catch (Throwable $e) {}
        }
    },
];
