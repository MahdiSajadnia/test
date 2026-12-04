<?php
/**
 * توابع کمکی ماژول «وظایف و گزارش» (worklog)
 * تمام داده‌های این ماژول به‌صورت اختصاصی برای کاربر واردشده (user_id = me_id()) نگهداری و نمایش داده می‌شود.
 */

function wl_locations()
{
    return [
        'office'  => 'دفتر',
        'outside' => 'خارج دفتر',
    ];
}

function wl_work_times()
{
    return [
        'in_hours'  => 'داخل تایم کاری',
        'out_hours' => 'خارج تایم کاری',
    ];
}

function wl_task_statuses()
{
    return [
        'pending'   => 'در انتظار انجام',
        'doing'     => 'در حال انجام',
        'done'      => 'انجام شده',
        'cancelled' => 'لغو شده',
    ];
}

function wl_due_meta($due_date, $status)
{
    if ($status === 'done') {
        return ['state' => 'done', 'text' => 'انجام شده'];
    }
    if ($status === 'cancelled') {
        return ['state' => 'cancelled', 'text' => 'لغو شده'];
    }
    if (!$due_date || $due_date === '0000-00-00') {
        return ['state' => 'none', 'text' => 'بدون مهلت'];
    }
    $today = date('Y-m-d');
    $diff  = (int)round((strtotime($due_date) - strtotime($today)) / 86400);
    if ($diff < 0) {
        return ['state' => 'overdue', 'text' => abs($diff) . ' روز تاخیر'];
    }
    if ($diff === 0) {
        return ['state' => 'today', 'text' => 'موعد امروز'];
    }
    if ($diff <= 3) {
        return ['state' => 'soon', 'text' => $diff . ' روز مانده'];
    }
    return ['state' => 'ok', 'text' => to_jalali($due_date)];
}

function wl_safe_back($back, $fallback)
{
    $b = trim((string)$back);
    if ($b === 'dashboard.php') return $b;
    if (preg_match('/^module_page\.php\?m=worklog(?:&[\w=&%.\-\[\]]*)?$/', $b)) {
        return $b;
    }
    return $fallback;
}
