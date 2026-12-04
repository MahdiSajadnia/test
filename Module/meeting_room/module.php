<?php
/**
 * ماژول اتاق جلسات هوشمند — محیط گفتگوی تلگرامی چندایجنته با شناخت زنده از کل سامانه،
 * ایجنت راهبر و ۱۹+ ایجنت متخصص حوزه سلامت و خیرین سلامت.
 */
require_once __DIR__ . '/lib.php';

return [
    'name'       => 'meeting_room',
    'title'      => 'اتاق جلسات',
    'menu_title' => 'اتاق جلسات',
    'version'    => '1.3',
    'icon'       => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',

    'schema' => function (PDO $pdo) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS mr_agents (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(50) NOT NULL,
            name VARCHAR(120) NOT NULL,
            role_type ENUM('moderator','memory','specialist') NOT NULL DEFAULT 'specialist',
            specialty VARCHAR(150) NOT NULL DEFAULT '',
            persona TEXT,
            system_prompt TEXT,
            focus_areas VARCHAR(300) NOT NULL DEFAULT '',
            temperature_override VARCHAR(10) NOT NULL DEFAULT '',
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            is_core TINYINT(1) NOT NULL DEFAULT 0,
            sort_order INT NOT NULL DEFAULT 100,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_mr_agent_code (code),
            KEY idx_mr_role_active (role_type, is_active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS mr_sessions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            topic VARCHAR(250) NOT NULL,
            goal TEXT,
            context_scopes VARCHAR(300) NOT NULL DEFAULT 'strategic_plan,projects,persons,donations,operations',
            selected_agents_json TEXT,
            phase ENUM('setup','ready','round1','discussion','concluded') NOT NULL DEFAULT 'setup',
            current_round INT NOT NULL DEFAULT 0,
            working_memory_json LONGTEXT,
            final_consensus LONGTEXT,
            exported_meeting_id INT NULL,
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_mr_phase (phase)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS mr_messages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            session_id INT NOT NULL,
            round_no INT NOT NULL DEFAULT 0,
            phase VARCHAR(30) NOT NULL DEFAULT 'round1',
            agent_id INT NULL,
            speaker_name VARCHAR(120) NOT NULL,
            speaker_role VARCHAR(40) NOT NULL DEFAULT 'specialist',
            is_isolated TINYINT(1) NOT NULL DEFAULT 0,
            content LONGTEXT,
            model_used VARCHAR(120) NOT NULL DEFAULT '',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_mrmsg_sess (session_id, round_no, id),
            FOREIGN KEY (session_id) REFERENCES mr_sessions(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS mr_memory (
            id INT AUTO_INCREMENT PRIMARY KEY,
            session_id INT NULL,
            layer ENUM('working','episodic','semantic') NOT NULL DEFAULT 'episodic',
            category VARCHAR(80) NOT NULL DEFAULT '',
            title VARCHAR(180) NOT NULL,
            content TEXT NOT NULL,
            importance TINYINT UNSIGNED NOT NULL DEFAULT 3,
            is_pinned TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_mrm_layer (layer, is_pinned, importance)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS mr_resolutions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            session_id INT NOT NULL,
            title VARCHAR(250) NOT NULL,
            owner_role VARCHAR(120) NOT NULL DEFAULT '',
            due_hint VARCHAR(80) NOT NULL DEFAULT '',
            priority VARCHAR(30) NOT NULL DEFAULT 'medium',
            status ENUM('proposed','approved','rejected') NOT NULL DEFAULT 'approved',
            FOREIGN KEY (session_id) REFERENCES mr_sessions(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        mr_ensure_seed($pdo);
    },

    // دقیقاً ۳ زیرمنو با ترتیب درخواستی: ۱) افزودن جدید  ۲) لیست جلسات  ۳) حافظه و ایجنت‌ها
    'pages' => [
        'room'     => ['title' => 'افزودن جدید',      'file' => 'room.php'],
        'list'     => ['title' => 'لیست جلسات',       'file' => 'list.php'],
        'settings' => ['title' => 'حافظه و ایجنت‌ها', 'file' => 'settings.php'],
    ],

    'home'     => 'home.php',
    'settings' => 'settings.php',
];
