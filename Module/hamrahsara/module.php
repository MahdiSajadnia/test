<?php
/**
 * ماژول «همراه‌سرا» (اقامتگاه همراهان بیمار) — پورت پروژه‌ی hamrahsara به CRM
 *
 * جدول‌ها: hs_shelters (ساختمان‌ها) ، hs_rooms (اتاق‌ها) ، hs_stays (اقامت‌ها) ، hs_caretakers (کاربر ← ساختمان)
 * - «کاربر همراه‌سرا» یک کاربر معمولی سیستم است که فقط به همین ماژول دسترسی دارد و به یک ساختمان بسته شده است.
 *   کاربرانِ بدون ساختمان (مدیر و ...) همه‌ی ساختمان‌ها را می‌بینند.
 * - زیرمنوها: اتاق‌ها (ثبت ورود/تخلیه) ، لیست اقامت‌ها (جستجو و فیلتر). تنظیمات ← ماژول‌ها ← همراه‌سرا: ساختمان‌ها و کاربران.
 * - کارت داشبورد: وضعیت اشغال هر ساختمان.
 */
require_once __DIR__ . '/lib.php';

return [
    'name'       => 'hamrahsara',
    'title'      => 'همراه‌سرا',
    'menu_title' => 'همراه‌سرا',
    'settings'   => 'settings.php',
    'home'       => 'home.php',
    // برنامه‌ی مستقل (پنل ساده‌ی مسئولان): /hamrahsara (ورودی عمومی app.php ؛ فایل standalone.php). ورود همان login.php است.
    'standalone' => [
        'slug' => 'hamrahsara', 'file' => 'standalone.php',
    ],
    'pages_first' => true,
    'menu_after'  => 'media',               // در منو درست بعد از «کتابخانه رسانه» (بالاتر از بقیه‌ی ماژول‌ها و تنظیمات)
    'pages' => [
        'rooms' => ['title' => 'اتاق‌ها و ثبت اقامت', 'file' => 'rooms.php'],
        'list'  => ['title' => 'تاریخچه اقامت‌ها',      'file' => 'list.php'],
    ],
    'schema' => function (PDO $pdo) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS hs_shelters (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(120) NOT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS hs_rooms (
            id INT AUTO_INCREMENT PRIMARY KEY,
            shelter_id INT NOT NULL,
            floor INT NOT NULL DEFAULT 1,
            number VARCHAR(20) NOT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            KEY idx_shelter (shelter_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // active_room = شناسه‌ی اتاق تا وقتی اقامت باز است (NULL بعد از تخلیه) ← UNIQUE یعنی هر اتاق هم‌زمان فقط یک اقامت باز دارد
        $pdo->exec("CREATE TABLE IF NOT EXISTS hs_stays (
            id INT AUTO_INCREMENT PRIMARY KEY,
            room_id INT NOT NULL,
            shelter_id INT NOT NULL,
            user_id INT NULL,
            guest_name VARCHAR(120) NOT NULL,
            patient_name VARCHAR(120) NULL,
            phone VARCHAR(20) NULL,
            persons SMALLINT UNSIGNED NOT NULL DEFAULT 1,
            note TEXT NULL,
            check_in DATETIME NOT NULL,
            check_out DATETIME NULL,
            check_out_by INT NULL,
            active_room INT NULL,
            UNIQUE KEY uq_active_room (active_room),
            KEY idx_shelter (shelter_id),
            KEY idx_room (room_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        add_column($pdo, 'hs_rooms', 'name', 'VARCHAR(80) NULL AFTER number');                    // اسم دلخواه واحد (خالی = نمایش شماره)
        add_column($pdo, 'hs_stays', 'person_id', 'INT NULL AFTER user_id');                      // تحویل‌گیرنده = شخصی از هسته (persons)
        $pdo->exec("CREATE TABLE IF NOT EXISTS hs_caretakers (
            user_id INT NOT NULL PRIMARY KEY,
            shelter_id INT NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    },
];
