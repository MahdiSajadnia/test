<?php
/**
 * توابع کمکی ماژول برنامه راهبردی (پیشوند stp_).
 */

function stp_period_types()
{
    return [
        'annual'    => 'سالیانه (۱ ساله)',
        'biennial'  => 'میان‌مدت (۲ تا ۳ ساله)',
        'five_year' => 'بلندمدت (۵ ساله)',
        'custom'    => 'بازه زمانی دلخواه / فصلی',
    ];
}

function stp_statuses()
{
    return [
        'active'   => 'فعال و در حال اجرا',
        'draft'    => 'پیش‌نویس / در حال تدوین',
        'archived' => 'بایگانی‌شده (خاتمه‌یافته)',
    ];
}

function stp_goal_statuses()
{
    return [
        'not_started' => 'شروع‌نشده',
        'in_progress' => 'در حال پیشرفت',
        'achieved'    => 'محقق‌شده',
        'at_risk'     => 'نیازمند توجه / ریسک',
    ];
}

function stp_doc_types()
{
    $raw = trim((string)setting('strategic_plan.doc_types', "سند بالادستی و چشم‌انداز\nبرنامه عملیاتی\nگزارش ارزیابی دوره\nآیین‌نامه و خط‌مشی\nتحلیل محیطی و SWOT\nمصوبه راهبردی هیئت‌مدیره"));
    $out = [];
    foreach (explode("\n", str_replace("\r", '', $raw)) as $line) {
        $line = trim($line);
        if ($line !== '') $out[] = $line;
    }
    return $out ?: ['سند راهبردی', 'برنامه عملیاتی', 'گزارش ارزیابی'];
}

function stp_swot_decode($json)
{
    $j = json_decode((string)$json, true);
    $d = ['strengths' => '', 'weaknesses' => '', 'opportunities' => '', 'threats' => ''];
    if (!is_array($j)) return $d;
    foreach ($d as $k => $v) $d[$k] = (string)($j[$k] ?? '');
    return $d;
}

// لیست اهداف فعال برای اتصال پروژه‌ها و پویش‌ها
function stp_active_goals()
{
    try {
        return db()->query("SELECT g.id, g.code, g.title, p.period_label, p.title AS plan_title
                            FROM stp_goals g JOIN stp_plans p ON p.id = g.plan_id
                            WHERE p.status IN ('active','draft')
                            ORDER BY p.start_date DESC, g.id DESC")->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

// خلاصه‌ی ساختاریافته برنامه‌های راهبردی و مستندات برای اتاق جلسات و چت‌بات
function stp_context_summary($limit = 3)
{
    try {
        $plans = db()->query("SELECT * FROM stp_plans ORDER BY (status='active') DESC, start_date DESC, id DESC LIMIT " . max(1, (int)$limit))->fetchAll();
    } catch (Throwable $e) {
        return '';
    }
    if (!$plans) return 'هنوز برنامه‌ی راهبردی در سامانه ثبت نشده است.';
    $smap = stp_statuses();
    $lines = [];
    foreach ($plans as $p) {
        $pid = (int)$p['id'];
        $hdr = "برنامه #{$pid} [{$p['period_label']}] «{$p['title']}» (" . ($smap[$p['status']] ?? $p['status']) . ")";
        if (!empty($p['start_date']) || !empty($p['end_date'])) {
            $hdr .= ' | بازه: ' . to_jalali($p['start_date']) . ' تا ' . to_jalali($p['end_date']);
        }
        $lines[] = $hdr;
        if (trim((string)$p['vision']) !== '') $lines[] = '  چشم‌انداز: ' . mb_substr(trim((string)$p['vision']), 0, 260);
        if (trim((string)$p['mission']) !== '') $lines[] = '  مأموریت: ' . mb_substr(trim((string)$p['mission']), 0, 220);

        $goals = db()->prepare("SELECT code, title, kpi_name, kpi_unit, current_value, target_value, progress_pct, status FROM stp_goals WHERE plan_id = ? ORDER BY id LIMIT 12");
        $goals->execute([$pid]);
        foreach ($goals->fetchAll() as $g) {
            $kpi = $g['kpi_name'] !== '' ? " [شاخص: {$g['kpi_name']} {$g['current_value']}/{$g['target_value']} {$g['kpi_unit']}]" : '';
            $lines[] = "  - هدف" . ($g['code'] !== '' ? " ({$g['code']})" : '') . ": {$g['title']}{$kpi} — پیشرفت {$g['progress_pct']}%";
        }

        $docs = db()->prepare("SELECT doc_type, title, body FROM stp_docs WHERE plan_id = ? ORDER BY id DESC LIMIT 6");
        $docs->execute([$pid]);
        foreach ($docs->fetchAll() as $d) {
            $snip = mb_substr(preg_replace('/\s+/u', ' ', trim((string)$d['body'])), 0, 220);
            $lines[] = "  * سند [{$d['doc_type']}]: {$d['title']}" . ($snip !== '' ? " — {$snip}" : '');
        }
    }
    return implode("\n", $lines);
}
