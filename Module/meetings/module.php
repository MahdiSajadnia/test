<?php
/**
 * ماژول «صورتجلسات» (meetings)
 *  - ثبت صورتجلسه شامل: مشخصات جلسه، اعضای جلسه (انتخاب از بانک اشخاص یا ایجاد سریع)،
 *    دستور کار (موردی، دوخطی، قابل جابه‌جایی، اصلاح هوش مصنوعی)، شرح جلسه (متن طولانی، اصلاح هوش مصنوعی)،
 *    و مصوبات (موردی، دوخطی، قابل جابه‌جایی، اصلاح هوش مصنوعی، مسئول/مسئولان اختیاری، مهلت اختیاری، تیک اطلاع‌رسانی پیامکی).
 *  - لیست جامع مصوبات با فیلتر، جستجو و تغییر سریع وضعیت + خروجی اکسل.
 *  - اطلاع‌رسانی پیامکی هنگام ثبت مصوبه دارای مسئول + یادآوری خودکار چند روز مانده به مهلت و روز موعد (قابل تنظیم).
 *  - کارت داخل پرونده‌ی هر شخص (#mod-meetings) برای مشاهده و پیگیری مصوبات و جلسات او.
 */
require_once __DIR__ . '/lib.php';

return [
    'name'           => 'meetings',
    'title'          => 'صورتجلسات',
    'menu_title'     => 'صورتجلسات',
    'icon'           => 'meetings',
    'person_section' => 'person.php',
    'settings'       => 'settings.php',
    'home'           => 'home.php',
    'boot'           => 'mtg_boot',

    'pages_first' => true,
    'pages' => [
        'new'         => ['title' => 'صورتجلسه جدید',    'file' => 'new.php'],
        'list'        => ['title' => 'لیست صورتجلسات',   'file' => 'list.php'],
        'resolutions' => ['title' => 'لیست مصوبات',       'file' => 'resolutions.php'],
        'logs'        => ['title' => 'گزارش پیامک‌ها',    'file' => 'logs.php'],
    ],

    'schema' => function (PDO $pdo) {
        // جدول اصلی صورتجلسات
        $pdo->exec("CREATE TABLE IF NOT EXISTS meetings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            meeting_no VARCHAR(50) NULL,
            title VARCHAR(250) NOT NULL,
            meeting_date DATE NOT NULL,
            start_time VARCHAR(20) NULL,
            location VARCHAR(150) NULL,
            summary MEDIUMTEXT NULL,
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL DEFAULT NULL,
            KEY idx_mtg_date (meeting_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // اعضای هر جلسه (از جدول persons)
        $pdo->exec("CREATE TABLE IF NOT EXISTS meeting_members (
            id INT AUTO_INCREMENT PRIMARY KEY,
            meeting_id INT NOT NULL,
            person_id INT NOT NULL,
            role_title VARCHAR(100) NULL,
            sort_order INT NOT NULL DEFAULT 0,
            UNIQUE KEY uniq_mtg_member (meeting_id, person_id),
            FOREIGN KEY (meeting_id) REFERENCES meetings(id) ON DELETE CASCADE,
            FOREIGN KEY (person_id) REFERENCES persons(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // دستور کار جلسه (موردی و قابل مرتب‌سازی)
        $pdo->exec("CREATE TABLE IF NOT EXISTS meeting_agendas (
            id INT AUTO_INCREMENT PRIMARY KEY,
            meeting_id INT NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            content TEXT NOT NULL,
            KEY idx_agenda_sort (meeting_id, sort_order),
            FOREIGN KEY (meeting_id) REFERENCES meetings(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // مصوبات جلسه (موردی، قابل مرتب‌سازی، با مهلت و اطلاع‌رسانی پیامکی اختیاری)
        $pdo->exec("CREATE TABLE IF NOT EXISTS meeting_resolutions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            meeting_id INT NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            content TEXT NOT NULL,
            due_date DATE NULL,
            notify_sms TINYINT(1) NOT NULL DEFAULT 1,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            completed_at DATE NULL,
            notes TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_res_sort (meeting_id, sort_order),
            KEY idx_res_due (status, due_date),
            FOREIGN KEY (meeting_id) REFERENCES meetings(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // مسئولان پیگیری هر مصوبه (چندتایی، اختیاری)
        $pdo->exec("CREATE TABLE IF NOT EXISTS meeting_resolution_assignees (
            id INT AUTO_INCREMENT PRIMARY KEY,
            resolution_id INT NOT NULL,
            person_id INT NOT NULL,
            UNIQUE KEY uniq_res_person (resolution_id, person_id),
            FOREIGN KEY (resolution_id) REFERENCES meeting_resolutions(id) ON DELETE CASCADE,
            FOREIGN KEY (person_id) REFERENCES persons(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // گزارش پیامک‌های ابلاغ مصوبه و یادآوری مهلت (و جلوگیری از ارسال تکراری)
        $pdo->exec("CREATE TABLE IF NOT EXISTS meeting_sms_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            meeting_id INT NULL,
            resolution_id INT NULL,
            person_id INT NULL,
            person_name VARCHAR(150) NULL,
            mobile VARCHAR(20) NOT NULL,
            event_type VARCHAR(20) NOT NULL,
            dedup_key VARCHAR(100) NULL,
            ok TINYINT(1) NOT NULL DEFAULT 0,
            response VARCHAR(255) NULL,
            sent_date DATE NOT NULL,
            created_at DATETIME NOT NULL,
            KEY idx_mtg_sms_dedup (dedup_key),
            KEY idx_mtg_sms_res (resolution_id),
            KEY idx_mtg_sms_date (sent_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    },
];
