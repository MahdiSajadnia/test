<?php
/**
 * ماژول «وظایف و گزارش» (worklog)
 *  - زیرمنوها:
 *      ۱) ثبت گزارش جدید (عنوان، تاریخ فعالیت با پیش‌فرض روز جاری، محل انجام، تایم کاری، نتیجه، توضیحات)
 *      ۲) لیست گزارش‌های من (اختصاصی هر کاربر همراه با جزئیات، ویرایش، حذف و خروجی اکسل)
 *      ۳) ثبت وظیفه جدید (عنوان، مهلت/حداکثر تاریخ انجام، وضعیت)
 *      ۴) لیست وظایف (اختصاصی هر کاربر همراه با تغییر وضعیت سریع، فیلتر مهلت و خروجی اکسل)
 *  - کارت داشبورد: نمایش وظایفی که کاربر باید انجام دهد با امکان علامت‌زدن سریع انجام.
 */
require_once __DIR__ . '/lib.php';

return [
    'name'       => 'worklog',
    'title'      => 'وظایف و گزارش',
    'menu_title' => 'وظایف و گزارش',
    'icon'       => 'worklog',
    'home'       => 'home.php',
    'pages_first'=> true,

    'pages' => [
        'new_report' => ['title' => 'ثبت گزارش جدید',   'file' => 'new_report.php'],
        'reports'    => ['title' => 'لیست گزارش‌های من', 'file' => 'reports.php'],
        'new_task'   => ['title' => 'ثبت وظیفه جدید',   'file' => 'new_task.php'],
        'tasks'      => ['title' => 'لیست وظایف',       'file' => 'tasks.php'],
    ],

    'schema' => function (PDO $pdo) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS work_reports (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            title VARCHAR(250) NOT NULL,
            activity_date DATE NOT NULL,
            location_type ENUM('office','outside') NOT NULL DEFAULT 'office',
            work_time ENUM('in_hours','out_hours') NOT NULL DEFAULT 'in_hours',
            result VARCHAR(500) NULL,
            description TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL DEFAULT NULL,
            KEY idx_wr_user_date (user_id, activity_date),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS work_tasks (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            title VARCHAR(250) NOT NULL,
            due_date DATE NULL,
            status ENUM('pending','doing','done','cancelled') NOT NULL DEFAULT 'pending',
            completed_at DATE NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL DEFAULT NULL,
            KEY idx_wt_user_st (user_id, status, due_date),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    },
];
