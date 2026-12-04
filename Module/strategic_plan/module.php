<?php
/**
 * ماژول برنامه راهبردی — تعریف برنامه استراتژیک برای هر بازه زمانی + محورها، اهداف کمی (KPI) و مستندات راهبردی.
 */
require_once __DIR__ . '/lib.php';

return [
    'name'       => 'strategic_plan',
    'title'      => 'برنامه راهبردی',
    'menu_title' => 'برنامه راهبردی',
    'version'    => '1.0',
    'icon'       => '<path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/>',

    'schema' => function (PDO $pdo) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS stp_plans (
            id INT AUTO_INCREMENT PRIMARY KEY,
            period_type ENUM('annual','biennial','five_year','custom') NOT NULL DEFAULT 'annual',
            period_label VARCHAR(100) NOT NULL,
            title VARCHAR(200) NOT NULL,
            start_date DATE NULL,
            end_date DATE NULL,
            status ENUM('draft','active','archived') NOT NULL DEFAULT 'active',
            vision TEXT,
            mission TEXT,
            values_text TEXT,
            swot_json TEXT,
            summary TEXT,
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_stp_status (status),
            KEY idx_stp_dates (start_date, end_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS stp_pillars (
            id INT AUTO_INCREMENT PRIMARY KEY,
            plan_id INT NOT NULL,
            code VARCHAR(30) NOT NULL DEFAULT '',
            title VARCHAR(200) NOT NULL,
            weight TINYINT UNSIGNED NOT NULL DEFAULT 0,
            description TEXT,
            sort_order INT NOT NULL DEFAULT 0,
            FOREIGN KEY (plan_id) REFERENCES stp_plans(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS stp_goals (
            id INT AUTO_INCREMENT PRIMARY KEY,
            plan_id INT NOT NULL,
            pillar_id INT NULL,
            code VARCHAR(40) NOT NULL DEFAULT '',
            title VARCHAR(250) NOT NULL,
            kpi_name VARCHAR(180) NOT NULL DEFAULT '',
            kpi_unit VARCHAR(60) NOT NULL DEFAULT '',
            baseline_value DECIMAL(16,2) NOT NULL DEFAULT 0,
            target_value DECIMAL(16,2) NOT NULL DEFAULT 0,
            current_value DECIMAL(16,2) NOT NULL DEFAULT 0,
            progress_pct TINYINT UNSIGNED NOT NULL DEFAULT 0,
            due_date DATE NULL,
            status ENUM('not_started','in_progress','achieved','at_risk') NOT NULL DEFAULT 'in_progress',
            notes TEXT,
            FOREIGN KEY (plan_id) REFERENCES stp_plans(id) ON DELETE CASCADE,
            FOREIGN KEY (pillar_id) REFERENCES stp_pillars(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS stp_docs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            plan_id INT NOT NULL,
            doc_type VARCHAR(60) NOT NULL DEFAULT 'سند راهبردی',
            title VARCHAR(200) NOT NULL,
            doc_date DATE NULL,
            version_label VARCHAR(40) NOT NULL DEFAULT '',
            author_name VARCHAR(120) NOT NULL DEFAULT '',
            body LONGTEXT,
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (plan_id) REFERENCES stp_plans(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS stp_files (
            id INT AUTO_INCREMENT PRIMARY KEY,
            plan_id INT NOT NULL,
            title VARCHAR(150) NOT NULL,
            original_name VARCHAR(200) NOT NULL,
            stored_name CHAR(32) NOT NULL,
            ext VARCHAR(10) NOT NULL,
            size BIGINT NOT NULL DEFAULT 0,
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (plan_id) REFERENCES stp_plans(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    },

    'pages' => [
        'list' => ['title' => 'برنامه‌های راهبردی', 'file' => 'list.php', 'menu' => true],
        'add'  => ['title' => 'برنامه راهبردی جدید', 'file' => 'form.php', 'menu' => true],
        'view' => ['title' => 'جزئیات و مستندات برنامه', 'file' => 'view.php', 'menu' => false],
    ],

    'head' => function () {
        return '<style>
.stp-tabs { display:flex; gap:6px; flex-wrap:wrap; margin-bottom:12px; }
.stp-tabs a { padding:7px 14px; border-radius:var(--r-sm); border:1px solid var(--c-line); text-decoration:none; color:var(--c-text); background:var(--surface); font-size:13px; font-weight:600; }
.stp-tabs a.on { background:var(--c-primary); border-color:var(--c-primary); color:#fff; }
.stp-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(260px,1fr)); gap:14px; }
.stp-swot { display:grid; grid-template-columns:repeat(auto-fit,minmax(230px,1fr)); gap:12px; }
.stp-box { border:1px solid var(--c-line); border-radius:var(--r-sm); padding:12px 14px; background:var(--surface-2,var(--surface)); }
.stp-box h4 { margin:0 0 8px; font-size:13.5px; color:var(--c-primary-dark); }
.stp-prog { height:8px; background:var(--c-line-soft); border-radius:99px; overflow:hidden; margin-top:4px; }
.stp-prog > b { display:block; height:100%; background:var(--c-primary); border-radius:99px; }
.stp-doc-card { border:1px solid var(--c-line); border-radius:var(--r-sm); padding:12px 14px; background:var(--surface); margin-bottom:10px; }
.stp-tag { display:inline-block; padding:2px 9px; border-radius:99px; font-size:11.5px; font-weight:700; background:var(--c-tint); color:var(--c-primary-dark); }
.stp-tag.ok { background:var(--c-ok-bg); color:var(--c-ok); }
.stp-tag.warn { background:var(--c-warn-bg); color:var(--c-warn); }
.stp-tag.err { background:var(--c-err-bg); color:var(--c-err); }
</style>';
    },

    'home'     => 'home.php',
    'settings' => 'settings.php',
];
