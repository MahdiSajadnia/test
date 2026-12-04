<?php
/**
 * اتصال به دیتابیس (db) + مهاجرت‌های نسخه‌دار هسته و ماژول‌ها
 * (بخشی از هسته؛ از inc/core/functions.php بارگذاری می‌شود.)
 */

/* ======================================================================
 *  اتصال به دیتابیس + ساخت خودکار جدول‌ها
 * ====================================================================== */

// اگر ستونی در جدول نبود اضافه می‌کند؛ اگر اضافه شد true برمی‌گرداند
function add_column($pdo, $table, $column, $definition)
{
    if (!$pdo->query("SHOW COLUMNS FROM `$table` LIKE '$column'")->fetch()) {
        $pdo->exec("ALTER TABLE `$table` ADD `$column` $definition");
        return true;
    }
    return false;
}

// اگر ایندکسی در جدول نبود به‌صورت ایمن اضافه می‌کند (برای سرعت چت‌بات و جستجو)
function add_index($pdo, $table, $index_name, $cols_sql)
{
    try {
        if (!$pdo->query("SHOW TABLES LIKE " . $pdo->quote($table))->fetch()) return false;
        $st = $pdo->prepare("SHOW INDEX FROM `$table` WHERE Key_name = ?");
        $st->execute([$index_name]);
        if (!$st->fetch()) {
            $pdo->exec("ALTER TABLE `$table` ADD INDEX `$index_name` ($cols_sql)");
            return true;
        }
    } catch (Throwable $e) {
        // جدول/ستون هنوز ساخته نشده یا ایندکس موجود است
    }
    return false;
}

function db()
{
    static $pdo = null;          // اتصال فقط یک بار ساخته می‌شود

    if ($pdo === null) {
        try {
            $pdo = new PDO(
                'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]
            );
        } catch (PDOException $ex) {
            // پیام اصلی (نشانی سرور، نام کاربری ...) فقط در لاگ سرور می‌رود، نه برای کاربر
            error_log('CRM DB connection failed: ' . $ex->getMessage());
            http_response_code(503);
            die(defined('APP_DEBUG') && APP_DEBUG ? 'اتصال به دیتابیس برقرار نشد: ' . e($ex->getMessage()) : 'اتصال به دیتابیس برقرار نشد. اطلاعات دیتابیس در config.php و روشن بودن MySQL را بررسی کنید.');
        }

        // ---------- مهاجرت نسخه‌دار (نه در هر درخواست) ----------
        // وضعیت مهاجرت‌ها در جدول schema_meta نگه‌داری می‌شود: هسته با نسخه‌ی برنامه + محتوای این فایل،
        // هر ماژول با محتوای module.php (+ کلید اختیاری 'version'). فقط وقتی اثر انگشت عوض شده باشد اجرا می‌شود.
        $state = db_migration_state($pdo);
        $core_fp = APP_VERSION . ':' . md5_file(__FILE__);
        if (($state['core'] ?? '') !== $core_fp) {
            db_migrate_core($pdo);
            db_migration_set($pdo, 'core', $core_fp);
        }
        foreach (modules_all() as $m) {
            if (empty($m['schema'])) continue;
            $key = 'module:' . $m['name'];
            $fp  = md5_file($m['dir'] . '/module.php') . ':' . ($m['version'] ?? '');
            if (($state[$key] ?? '') !== $fp) {
                $m['schema']($pdo);
                db_migration_set($pdo, $key, $fp);
            }
        }
    }
    return $pdo;
}

// وضعیت مهاجرت‌ها: [کلید => اثر انگشت]؛ اگر جدول هنوز نیست آرایه‌ی خالی (یعنی همه‌چیز اجرا شود)
function db_migration_state(PDO $pdo)
{
    try {
        return $pdo->query("SELECT k, v FROM schema_meta")->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch (PDOException $ex) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS schema_meta (k VARCHAR(120) NOT NULL PRIMARY KEY, v VARCHAR(120) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        return [];
    }
}

function db_migration_set(PDO $pdo, $key, $fp)
{
    $pdo->prepare("INSERT INTO schema_meta (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)")->execute([$key, $fp]);
}

// جدول‌ها و مهاجرت‌های هسته (ایمن برای اجرای چندباره)
function db_migrate_core(PDO $pdo)
{
    // ---------- جدول کاربران سیستم ----------
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        full_name VARCHAR(100),
        role VARCHAR(20) NOT NULL DEFAULT 'user',   -- نقش: admin = مدیر ، user = کاربر
        is_active TINYINT(1) NOT NULL DEFAULT 1,    -- 0 = غیرفعال (اجازه ورود ندارد)
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) DEFAULT CHARSET=utf8mb4");

    // ---------- جدول اشخاص (حقیقی یا حقوقی) ----------
    $pdo->exec("CREATE TABLE IF NOT EXISTS persons (
        id INT AUTO_INCREMENT PRIMARY KEY,
        type ENUM('real','legal') NOT NULL,   -- real = حقیقی ، legal = حقوقی
        first_name VARCHAR(80),               -- نام (فقط حقیقی)
        last_name VARCHAR(80),                -- نام خانوادگی (فقط حقیقی)
        birth_date DATE,                      -- تاریخ تولد (میلادی ذخیره می‌شود، شمسی نمایش داده می‌شود)
        company_name VARCHAR(150),            -- نام شرکت/موسسه (فقط حقوقی)
        national_code VARCHAR(15),            -- کد ملی (حقیقی) یا شناسه ملی (حقوقی)
        address TEXT,
        bio TEXT,                             -- بیوگرافی
        notes TEXT,                           -- یادداشت داخلی
        search_text TEXT,                     -- متن نرمال‌شده برای جستجو (نام، کد، شماره‌ها)
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // ---------- شماره‌های هر شخص (تعداد نامحدود) ----------
    $pdo->exec("CREATE TABLE IF NOT EXISTS person_phones (
        id INT AUTO_INCREMENT PRIMARY KEY,
        person_id INT NOT NULL,
        number VARCHAR(20) NOT NULL,
        FOREIGN KEY (person_id) REFERENCES persons(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // ---------- اشخاص مرتبط: شخص A با شخص B رابطه دارد ----------
    $pdo->exec("CREATE TABLE IF NOT EXISTS person_relations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        person_id INT NOT NULL,               -- پرونده‌ای که ارتباط در آن ثبت شده (مثلا شرکت)
        related_id INT NOT NULL,              -- شخص مرتبط (مثلا مدیرعامل)
        title VARCHAR(100),                   -- سمت: مدیرعامل، سهامدار و ...
        notes TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (person_id)  REFERENCES persons(id) ON DELETE CASCADE,
        FOREIGN KEY (related_id) REFERENCES persons(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // ---------- فایل‌های پیوست هر شخص (عکس کارت ملی، رزومه و ...) ----------
    $pdo->exec("CREATE TABLE IF NOT EXISTS person_files (
        id INT AUTO_INCREMENT PRIMARY KEY,
        person_id INT NOT NULL,
        title VARCHAR(150) NOT NULL,          -- عنوان (مثلا: عکس کارت ملی)
        original_name VARCHAR(200) NOT NULL,  -- نام اصلی فایل (فقط برای نمایش/دانلود)
        stored_name CHAR(32) NOT NULL,        -- نام تصادفی روی دیسک (uploads/)
        ext VARCHAR(10) NOT NULL,
        size BIGINT NOT NULL DEFAULT 0,
        created_by INT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (person_id) REFERENCES persons(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // ---------- لاگ فعالیت‌ها (چه کسی، چه زمانی، چه کاری) ----------
    // نام کاربر هم کنار شناسه ذخیره می‌شود تا با حذف کاربر، لاگ‌ها معنی خود را از دست ندهند.
    $pdo->exec("CREATE TABLE IF NOT EXISTS logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NULL,
        user_name VARCHAR(100),
        action VARCHAR(60) NOT NULL,          -- مثلا: ایجاد پرونده
        detail TEXT,                  -- توضیح: نام شخص، عنوان مورد، ...
        created_at DATETIME NOT NULL
    ) DEFAULT CHARSET=utf8mb4");

    // ---------- تلاش‌های ناموفق ورود (برای قفل موقت در برابر حدس رمز) ----------
    $pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ip VARCHAR(45) NOT NULL,
        username VARCHAR(50) NOT NULL,
        created_at DATETIME NOT NULL,
        KEY idx_ip (ip, created_at),
        KEY idx_user (username, created_at)
    ) DEFAULT CHARSET=utf8mb4");

    // ---------- تنظیمات (کلید و مقدار) ----------
    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (
        k VARCHAR(100) PRIMARY KEY,
        v TEXT
    ) DEFAULT CHARSET=utf8mb4");

    // ---------- به‌روزرسانی خودکار دیتابیس نسخه‌های قبلی ----------
    // هر ستون جدیدی در آینده لازم شد، همین‌جا با add_column اضافه کنید.
    if (add_column($pdo, 'users', 'role', "VARCHAR(20) NOT NULL DEFAULT 'user'")) {
        $pdo->exec("UPDATE users SET role = 'admin' ORDER BY id LIMIT 1");   // اولین کاربر قدیمی = مدیر
    }
    add_column($pdo, 'users', 'is_active', 'TINYINT(1) NOT NULL DEFAULT 1');
    // «ثبت‌کننده»: شناسه کاربری که این اطلاعات را تعریف کرده (NULL = نامشخص/قدیمی/سیستم)
    add_column($pdo, 'users', 'created_by', 'INT NULL');
    add_column($pdo, 'persons', 'created_by', 'INT NULL');
    add_column($pdo, 'person_relations', 'created_by', 'INT NULL');
    add_column($pdo, 'persons', 'bio', 'TEXT');
    add_column($pdo, 'users', 'modules', 'TEXT NULL');          // ماژول‌های مجاز کاربر (NULL = همه)
    // «دسته‌بندی» شخص (حقیقی و حقوقی): یکی از گزینه‌های «تنظیمات عمومی > لیست دسته‌بندی اشخاص» (NULL = بدون دسته‌بندی)
    // نسخه 21: جزئیات لاگ طولانی‌تر (VARCHAR(500) ← TEXT)
    $lt = $pdo->query("SHOW COLUMNS FROM logs LIKE 'detail'")->fetch();
    if ($lt && stripos((string)$lt['Type'], 'varchar') !== false) $pdo->exec("ALTER TABLE logs MODIFY detail TEXT NULL");
    add_column($pdo, 'persons', 'category', 'TEXT NULL');
    // نسخه 21: چند دسته‌بندی برای هر شخص (|خیر|پزشک|). نصب‌های قدیمی: ستون VARCHAR(100) به TEXT تبدیل و مقدار تک‌کلمه‌ای «|مقدار|» می‌شود
    $ct = $pdo->query("SHOW COLUMNS FROM persons LIKE 'category'")->fetch();
    if ($ct && stripos((string)$ct['Type'], 'varchar') !== false) $pdo->exec("ALTER TABLE persons MODIFY category TEXT NULL");
    $pdo->exec("UPDATE persons SET category = CONCAT('|', category, '|') WHERE category IS NOT NULL AND category <> '' AND category NOT LIKE '|%'");
    // «نام پدر» (فقط حقیقی): مشخصات خود شخص است و در فرم اصلی اشخاص ثبت می‌شود (قبلا در بخش امانی بود: ستون loan_father)
    if (add_column($pdo, 'persons', 'father_name', 'VARCHAR(100) NULL')) {
        try { $pdo->exec("UPDATE persons SET father_name = loan_father WHERE loan_father IS NOT NULL AND loan_father <> ''"); }
        catch (Throwable $e) { /* ستون قدیمی loan_father وجود ندارد (نصب تازه) = چیزی برای انتقال نیست */ }
    }
    $new_search = add_column($pdo, 'persons', 'search_text', 'TEXT');
    $new_norm   = add_column($pdo, 'persons', 'norm_name', 'VARCHAR(250) NULL');
    $sv = $pdo->query("SELECT v FROM settings WHERE k = 'sys.search_v3'")->fetchColumn();
    if ($new_search || $new_norm || $sv !== '1') {
        foreach ($pdo->query("SELECT id FROM persons")->fetchAll(PDO::FETCH_COLUMN) as $pid) {
            update_search_text($pid, $pdo);
        }
        $pdo->prepare("INSERT INTO settings (k, v) VALUES ('sys.search_v2', '1') ON DUPLICATE KEY UPDATE v = '1'")->execute();
        $pdo->prepare("INSERT INTO settings (k, v) VALUES ('sys.search_v3', '1') ON DUPLICATE KEY UPDATE v = '1'")->execute();
    }

    // ---------- ایندکس‌های کارایی (جلوگیری از اسکن کامل جدول در جستجو و چت‌بات) ----------
    add_index($pdo, 'persons', 'idx_persons_type', 'type');
    add_index($pdo, 'persons', 'idx_persons_ncode', 'national_code');
    add_index($pdo, 'persons', 'idx_persons_norm_name', 'norm_name(120)');
    add_index($pdo, 'person_phones', 'idx_pp_person', 'person_id');
    add_index($pdo, 'person_phones', 'idx_pp_number', 'number');
    add_index($pdo, 'person_relations', 'idx_pr_person', 'person_id');
    add_index($pdo, 'person_relations', 'idx_pr_related', 'related_id');
    add_index($pdo, 'person_files', 'idx_pf_person', 'person_id');
    add_index($pdo, 'logs', 'idx_logs_created', 'created_at');
    add_index($pdo, 'logs', 'idx_logs_user', 'user_id');
    add_index($pdo, 'correspondence', 'idx_corr_person_date', 'person_id, letter_date');
    add_index($pdo, 'equipment_loan_items', 'idx_eql_ret_asset', 'returned_at, asset_id');
    add_index($pdo, 'equipment_loan_items', 'idx_eql_person', 'person_id');
    add_index($pdo, 'assets', 'idx_assets_kind_no', 'kind, asset_no');
    add_index($pdo, 'meetings', 'idx_meetings_date', 'meeting_date');

    // ---------- کاربر مدیر پیش‌فرض ----------
    if ($pdo->query("SELECT COUNT(*) FROM users")->fetchColumn() == 0) {
        $stmt = $pdo->prepare("INSERT INTO users (username, password, full_name, role) VALUES (?, ?, ?, 'admin')");
        $stmt->execute(['admin', password_hash('admin123', PASSWORD_DEFAULT), 'مدیر سیستم']);
    }
}
