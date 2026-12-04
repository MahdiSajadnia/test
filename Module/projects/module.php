<?php
/**
 * ماژول پروژه‌ها و پویش‌ها — بایگانی کامل و پرونده جامع پروژه‌های عمرانی/تجهیزاتی و پویش‌های مردمی (در حال اجرا و اجراشده)
 */
require_once __DIR__ . '/lib.php';

return [
    'name'           => 'projects',
    'title'          => 'پروژه‌ها و پویش‌ها',
    'menu_title'     => 'پروژه‌ها و پویش‌ها',
    'version'        => '1.0',
    'icon'           => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M8 2v4M16 2v4M3 10h18"/><path d="M9 15l2 2 4-4"/>',
    'person_section' => 'person.php',
    'home'           => 'home.php',
    'settings'       => 'settings.php',

    'schema' => function (PDO $pdo) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS projects_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(40) NOT NULL,
            kind ENUM('project','campaign') NOT NULL DEFAULT 'project',
            title VARCHAR(220) NOT NULL,
            category VARCHAR(100) NOT NULL DEFAULT '',
            status ENUM('planning','active','paused','completed','archived') NOT NULL DEFAULT 'active',
            priority ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
            start_date DATE NULL,
            end_date DATE NULL,
            actual_end_date DATE NULL,
            budget_target BIGINT NOT NULL DEFAULT 0,
            budget_raised BIGINT NOT NULL DEFAULT 0,
            budget_spent BIGINT NOT NULL DEFAULT 0,
            progress_pct TINYINT UNSIGNED NOT NULL DEFAULT 0,
            beneficiaries_target INT NOT NULL DEFAULT 0,
            beneficiaries_reached INT NOT NULL DEFAULT 0,
            location VARCHAR(180) NOT NULL DEFAULT '',
            strategic_goal_id INT NULL,
            lead_person_id INT NULL,
            summary TEXT,
            outcomes TEXT,
            lessons_learned TEXT,
            archived_at DATETIME NULL,
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_prj_code (code),
            KEY idx_prj_kind_status (kind, status),
            KEY idx_prj_goal (strategic_goal_id),
            KEY idx_prj_lead (lead_person_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS project_milestones (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            title VARCHAR(220) NOT NULL,
            due_date DATE NULL,
            is_done TINYINT(1) NOT NULL DEFAULT 0,
            done_at DATE NULL,
            weight TINYINT UNSIGNED NOT NULL DEFAULT 1,
            sort_order INT NOT NULL DEFAULT 0,
            notes VARCHAR(300) NOT NULL DEFAULT '',
            FOREIGN KEY (project_id) REFERENCES projects_items(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS project_members (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            person_id INT NOT NULL,
            role_title VARCHAR(100) NOT NULL DEFAULT 'همکار',
            contribution_amount BIGINT NOT NULL DEFAULT 0,
            notes VARCHAR(250) NOT NULL DEFAULT '',
            UNIQUE KEY uniq_pmem (project_id, person_id),
            FOREIGN KEY (project_id) REFERENCES projects_items(id) ON DELETE CASCADE,
            FOREIGN KEY (person_id) REFERENCES persons(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS project_updates (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            update_date DATE NOT NULL,
            update_type ENUM('report','milestone','financial','archive','issue') NOT NULL DEFAULT 'report',
            title VARCHAR(200) NOT NULL,
            body TEXT,
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (project_id) REFERENCES projects_items(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS project_files (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            title VARCHAR(150) NOT NULL,
            original_name VARCHAR(200) NOT NULL,
            stored_name CHAR(32) NOT NULL,
            ext VARCHAR(10) NOT NULL,
            size BIGINT NOT NULL DEFAULT 0,
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (project_id) REFERENCES projects_items(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    },

    'pages' => [
        'list'     => ['title' => 'همه پروژه‌ها و پویش‌ها', 'file' => 'list.php', 'menu' => true],
        'active'   => ['title' => 'در حال اجرا', 'file' => 'list.php', 'menu' => true],
        'archived' => ['title' => 'بایگانی اجراشده‌ها', 'file' => 'list.php', 'menu' => true],
        'add'      => ['title' => 'پروژه / پویش جدید', 'file' => 'form.php', 'menu' => true],
        'view'     => ['title' => 'پرونده و بایگانی پروژه', 'file' => 'view.php', 'menu' => false],
    ],

    'head' => function () {
        return '<style>
.prj-tabs { display:flex; gap:6px; flex-wrap:wrap; margin-bottom:12px; }
.prj-tabs a { padding:7px 14px; border-radius:var(--r-sm); border:1px solid var(--c-line); text-decoration:none; color:var(--c-text); background:var(--surface); font-size:13px; font-weight:600; }
.prj-tabs a.on { background:var(--c-primary); border-color:var(--c-primary); color:#fff; }
.prj-badge { display:inline-block; padding:2px 9px; border-radius:99px; font-size:11.5px; font-weight:700; background:var(--c-tint); color:var(--c-primary-dark); }
.prj-badge.active { background:var(--c-ok-bg); color:var(--c-ok); }
.prj-badge.planning { background:var(--c-warn-bg); color:var(--c-warn); }
.prj-badge.paused { background:var(--c-err-bg); color:var(--c-err); }
.prj-badge.completed, .prj-badge.archived { background:var(--c-line-soft); color:var(--c-muted); }
.prj-prog { height:8px; background:var(--c-line-soft); border-radius:99px; overflow:hidden; margin-top:4px; }
.prj-prog > b { display:block; height:100%; background:var(--c-primary); border-radius:99px; }
.prj-box { border:1px solid var(--c-line); border-radius:var(--r-sm); padding:12px 14px; background:var(--surface-2,var(--surface)); }
.prj-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(240px,1fr)); gap:12px; }
.prj-timeline { border-right:2px solid var(--c-line); padding-right:14px; display:flex; flex-direction:column; gap:10px; }
.prj-tl-item { border:1px solid var(--c-line); border-radius:var(--r-sm); padding:10px 12px; background:var(--surface); }
</style>';
    },
];
