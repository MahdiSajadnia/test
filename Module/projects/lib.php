<?php
/**
 * توابع کمکی ماژول پروژه‌ها و پویش‌ها (پیشوند prj_).
 */

function prj_kinds()
{
    return [
        'project'  => 'پروژه اجرایی / عمرانی / تجهیزاتی',
        'campaign' => 'پویش مردمی / کمپین سلامت',
    ];
}

function prj_statuses()
{
    return [
        'planning'  => 'در حال برنامه‌ریزی',
        'active'    => 'در حال اجرا',
        'paused'    => 'متوقف موقت',
        'completed' => 'اجراشده (تکمیل کامل)',
        'archived'  => 'بایگانی راکد / مختومه',
    ];
}

function prj_priorities()
{
    return [
        'low'      => 'عادی',
        'medium'   => 'متوسط',
        'high'     => 'مهم',
        'critical' => 'حیاتی و فوری',
    ];
}

function prj_update_types()
{
    return [
        'report'    => 'گزارش پیشرفت میدانی',
        'milestone' => 'تحقق گام اجرایی',
        'financial' => 'گزارش جذب / هزینه بودجه',
        'issue'     => 'چالش یا مانع اجرایی',
        'archive'   => 'مستند اختتام و بایگانی',
    ];
}

function prj_categories()
{
    $raw = trim((string)setting('projects.categories', "تجهیز مراکز درمانی\nعمران و ساخت‌وساز سلامت\nتأمین دارو و درمان بیماران\nپویش حمایت مالی و نذر سلامت\nغربالگری و پیشگیری\nهمراه‌سرا و رفاه همراه بیمار\nآموزش و پژوهش سلامت"));
    $out = [];
    foreach (explode("\n", str_replace("\r", '', $raw)) as $line) {
        $line = trim($line);
        if ($line !== '') $out[$line] = $line;
    }
    return $out;
}

function prj_unit()
{
    return mb_substr(trim((string)setting('projects.unit', 'تومان')), 0, 30) ?: 'تومان';
}

function prj_money($s)
{
    $s = str_replace([',', '،', ' ', "\xC2\xA0"], '', fa_to_en(trim((string)$s)));
    if ($s === '') return 0;
    if (!preg_match('/^\d+$/', $s)) return false;
    return (int)$s;
}

function prj_next_code($kind = 'project')
{
    $prefix = $kind === 'campaign' ? 'CMP-' : 'PRJ-';
    $st = db()->prepare("SELECT code FROM projects_items WHERE code LIKE ? ORDER BY id DESC LIMIT 30");
    $st->execute([$prefix . '%']);
    $max = 100;
    foreach ($st->fetchAll() as $r) {
        if (preg_match('/(\d+)$/', (string)$r['code'], $m)) {
            $n = (int)$m[1];
            if ($n > $max) $max = $n;
        }
    }
    return $prefix . ($max + 1);
}

// محاسبه مجدد درصد پیشرفت بر اساس گام‌های اجرایی (در صورت فعال بودن تنظیم و وجود گام)
function prj_recalc_progress($project_id)
{
    if (setting('projects.auto_progress', '1') !== '1') return;
    $pdo = db();
    $st = $pdo->prepare("SELECT weight, is_done FROM project_milestones WHERE project_id = ?");
    $st->execute([(int)$project_id]);
    $rows = $st->fetchAll();
    if (!$rows) return;
    $tot_w = 0;
    $done_w = 0;
    foreach ($rows as $r) {
        $w = max(1, (int)$r['weight']);
        $tot_w += $w;
        if ((int)$r['is_done'] === 1) $done_w += $w;
    }
    $pct = $tot_w > 0 ? (int)round(($done_w / $tot_w) * 100) : 0;
    $pdo->prepare("UPDATE projects_items SET progress_pct = ? WHERE id = ?")->execute([$pct, (int)$project_id]);
}

// خلاصه پروژه‌ها و پویش‌ها (در حال اجرا و بایگانی‌شده) برای اتاق جلسات و چت‌بات
function prj_context_summary($limit = 8)
{
    try {
        $rows = db()->query("SELECT p.*, CONCAT_WS(' ', NULLIF(per.first_name,''), NULLIF(per.last_name,''), NULLIF(per.company_name,'')) AS lead_name
                             FROM projects_items p
                             LEFT JOIN persons per ON per.id = p.lead_person_id
                             ORDER BY FIELD(p.status,'active','planning','paused','completed','archived'), p.id DESC
                             LIMIT " . max(1, (int)$limit))->fetchAll();
    } catch (Throwable $e) {
        return '';
    }
    if (!$rows) return 'هنوز پروژه یا پویشی در بایگانی ثبت نشده است.';
    $kmap = ['project' => 'پروژه', 'campaign' => 'پویش'];
    $smap = prj_statuses();
    $unit = prj_unit();
    $out = [];
    foreach ($rows as $r) {
        $line = "- [{$r['code']}] ({$kmap[$r['kind']]}) «{$r['title']}» | وضعیت: " . ($smap[$r['status']] ?? $r['status'])
              . " | پیشرفت: {$r['progress_pct']}%"
              . " | بودجه جذب/هدف: " . number_format((float)$r['budget_raised']) . " / " . number_format((float)$r['budget_target']) . " {$unit}";
        if (trim((string)$r['lead_name']) !== '') $line .= " | مسئول: " . trim((string)$r['lead_name']);
        if (trim((string)$r['outcomes']) !== '' && in_array($r['status'], ['completed', 'archived'], true)) {
            $line .= " | دستاورد: " . mb_substr(preg_replace('/\s+/u', ' ', (string)$r['outcomes']), 0, 140);
        }
        $out[] = $line;
    }
    return implode("\n", $out);
}
