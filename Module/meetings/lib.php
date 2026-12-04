<?php
/**
 * توابع ماژول «صورتجلسات» (پیشوند mtg_)
 *  - بارگذاری صورتجلسه، اعضا، دستور کارها و مصوبات همراه با مسئولان پیگیری
 *  - محاسبه‌ی مهلت و وضعیت مصوبات
 *  - ارسال پیامک ابلاغ مصوبه (هنگام ثبت مسئول) و یادآوری خودکار پیش از موعد و روز موعد (هوک boot و کرون)
 *  - ارسال از طریق اتصال‌دهنده‌ی پیامک CRM (مستقیم/Edge یا پترنی ippanel)
 */

// خواندن تنظیمات ماژول (پیشوند meetings.)
if (!function_exists('mtg_opt')) {
    function mtg_opt($key, $default = '')
    {
        return trim((string)setting('meetings.' . $key, $default));
    }
}

// وضعیت‌های مجاز مصوبه
if (!function_exists('mtg_statuses')) {
    function mtg_statuses()
    {
        return [
            'pending'   => 'در حال پیگیری',
            'done'      => 'انجام شده',
            'cancelled' => 'منتفی',
        ];
    }
}

// روزهای یادآوری مهلت (مثلا [3, 1, 0]) — عدد ۰ یعنی روز خودِ موعد
if (!function_exists('mtg_remind_days')) {
    function mtg_remind_days()
    {
        $raw = mtg_opt('remind_days', '3,1,0');
        $out = [];
        foreach (preg_split('/[,\s،]+/u', fa_to_en($raw), -1, PREG_SPLIT_NO_EMPTY) as $d) {
            if (ctype_digit($d) && (int)$d <= 365) {
                $out[(int)$d] = (int)$d;
            }
        }
        if (!$out) {
            return [3, 1, 0];
        }
        rsort($out);
        return array_values($out);
    }
}

// دقیقه ارسال روزانه (برای مقایسه با ساعت فعلی سرور)
if (!function_exists('mtg_send_minutes')) {
    function mtg_send_minutes()
    {
        $h = max(0, min(23, (int)mtg_opt('remind_hour', 9)));
        $m = max(0, min(59, (int)mtg_opt('remind_minute', 0)));
        return $h * 60 + $m;
    }
}

// پیشنهاد شماره جلسه بعدی بر اساس سال شمسی (مثلا 1405/001)
if (!function_exists('mtg_next_no')) {
    function mtg_next_no($greg_date = null)
    {
        $jy = substr(to_jalali($greg_date ?: date('Y-m-d')), 0, 4);
        if (!preg_match('/^\d{4}$/', $jy)) {
            $jy = (string)gregorian_to_jalali((int)date('Y'), (int)date('n'), (int)date('j'))[0];
        }
        $st = db()->prepare("SELECT meeting_no FROM meetings WHERE meeting_no LIKE ?");
        $st->execute([$jy . '/%']);
        $max = 0;
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $no) {
            if (preg_match('/^' . preg_quote($jy, '/') . '\/(\d+)$/', fa_to_en(trim((string)$no)), $m)) {
                if ((int)$m[1] > $max) $max = (int)$m[1];
            }
        }
        return $jy . '/' . sprintf('%03d', $max + 1);
    }
}

// فاصله روزی بین دو تاریخ Y-m-d (با UTC برای مصونیت از ساعت تابستانی)
if (!function_exists('mtg_days_diff')) {
    function mtg_days_diff($from_ymd, $to_ymd)
    {
        $f = explode('-', (string)$from_ymd);
        $t = explode('-', (string)$to_ymd);
        if (count($f) !== 3 || count($t) !== 3) return null;
        return (int)round((gmmktime(0, 0, 0, (int)$t[1], (int)$t[2], (int)$t[0])
                         - gmmktime(0, 0, 0, (int)$f[1], (int)$f[2], (int)$f[0])) / 86400);
    }
}

// متن و وضعیت مهلت یک مصوبه نسبت به امروز
if (!function_exists('mtg_due_meta')) {
    function mtg_due_meta($due_date, $status = 'pending')
    {
        if (empty($due_date)) {
            return ['state' => 'none', 'days' => null, 'text' => 'بدون مهلت'];
        }
        if ($status !== 'pending') {
            return ['state' => 'closed', 'days' => null, 'text' => to_jalali($due_date)];
        }
        $diff = mtg_days_diff(date('Y-m-d'), $due_date);
        if ($diff === null) return ['state' => 'none', 'days' => null, 'text' => '—'];
        if ($diff < 0)  return ['state' => 'overdue', 'days' => $diff, 'text' => abs($diff) . ' روز تاخیر'];
        if ($diff === 0) return ['state' => 'today',   'days' => 0,     'text' => 'امروز موعد است'];
        if ($diff <= 3)  return ['state' => 'soon',    'days' => $diff, 'text' => $diff . ' روز مانده'];
        return ['state' => 'normal', 'days' => $diff, 'text' => $diff . ' روز مانده'];
    }
}

// اتصال نام مسئولان به آرایه‌ای از ردیف‌های مصوبات (در یک کوئری دسته‌ای، بدون N+1)
if (!function_exists('mtg_resolutions_attach')) {
    function mtg_resolutions_attach(array $rows)
    {
        if (!$rows) return [];
        $ids = array_values(array_unique(array_map('intval', array_column($rows, 'id'))));
        $map = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $in = implode(',', $chunk);
            $sql = "SELECT a.resolution_id, p.id AS person_id, p.type, p.first_name, p.last_name, p.company_name
                    FROM meeting_resolution_assignees a
                    JOIN persons p ON p.id = a.person_id
                    WHERE a.resolution_id IN ($in)
                    ORDER BY a.id";
            foreach (db()->query($sql)->fetchAll() as $r) {
                $r['name'] = person_name($r);
                $map[(int)$r['resolution_id']][] = $r;
            }
        }
        foreach ($rows as &$row) {
            $row['assignees'] = $map[(int)$row['id']] ?? [];
        }
        unset($row);
        return $rows;
    }
}

// بارگذاری کامل یک صورتجلسه همراه با اعضا، دستور کارها و مصوبات (با مسئولان)
if (!function_exists('mtg_load')) {
    function mtg_load($id)
    {
        $pdo = db();
        $st = $pdo->prepare("SELECT * FROM meetings WHERE id = ?");
        $st->execute([(int)$id]);
        $m = $st->fetch();
        if (!$m) return null;

        $ms = $pdo->prepare("SELECT mm.*, p.type, p.first_name, p.last_name, p.company_name
                             FROM meeting_members mm
                             JOIN persons p ON p.id = mm.person_id
                             WHERE mm.meeting_id = ?
                             ORDER BY mm.sort_order, mm.id");
        $ms->execute([$m['id']]);
        $m['members'] = [];
        foreach ($ms->fetchAll() as $r) {
            $r['name'] = person_name($r);
            $m['members'][] = $r;
        }

        $ag = $pdo->prepare("SELECT * FROM meeting_agendas WHERE meeting_id = ? ORDER BY sort_order, id");
        $ag->execute([$m['id']]);
        $m['agendas'] = $ag->fetchAll();

        $rs = $pdo->prepare("SELECT * FROM meeting_resolutions WHERE meeting_id = ? ORDER BY sort_order, id");
        $rs->execute([$m['id']]);
        $m['resolutions'] = mtg_resolutions_attach($rs->fetchAll());

        return $m;
    }
}

/* ======================================================================
 *  پیامک (مستقیم/Edge و پترنی ippanel) و گزارش‌گیری
 * ====================================================================== */

// روش فعال ارسال پیامک برای این ماژول: edge (متن آزاد) | pattern (پترنی)
if (!function_exists('mtg_sms_mode')) {
    function mtg_sms_mode()
    {
        $m = mtg_opt('sms_mode', '');
        if ($m === 'edge' || $m === 'pattern') return $m;
        if (cn_edge_ready()) return 'edge';
        if (cn_sms_pattern_ready()) return 'pattern';
        return 'edge';
    }
}

// آیا تنظیمات پنل برای نوع پیامک ($kind: assign | remind) آماده است؟
if (!function_exists('mtg_sms_ready')) {
    function mtg_sms_ready($kind = 'assign')
    {
        $mode = mtg_sms_mode();
        if ($mode === 'pattern') {
            if (!cn_sms_pattern_ready()) return false;
            $pat = mtg_opt($kind === 'assign' ? 'pattern_assign' : 'pattern_remind');
            return $pat !== '';
        }
        return cn_edge_ready();
    }
}

// قالب پیش‌فرض ابلاغ مصوبه (مستقیم)
if (!function_exists('mtg_default_assign_tpl')) {
    function mtg_default_assign_tpl()
    {
        return "{name} گرامی، در صورتجلسه «{meeting}» مورخ {meeting_date} پیگیری مصوبه زیر به شما محول شد:\n{resolution}{due_line}\n\n{org}";
    }
}

// قالب پیش‌فرض یادآوری مهلت (مستقیم)
if (!function_exists('mtg_default_remind_tpl')) {
    function mtg_default_remind_tpl()
    {
        return "{name} گرامی، یادآوری مهلت مصوبه «{resolution}» (صورتجلسه {meeting}): {days_text} (موعد: {due_date}).\n{org}";
    }
}

// پر کردن متغیرهای قالب متن
if (!function_exists('mtg_render_template')) {
    function mtg_render_template($tpl, array $vars)
    {
        $due = (string)($vars['due_date'] ?? '');
        $days_left = $vars['days_left'] ?? null;
        $days_text = '';
        if ($days_left !== null && $days_left !== '') {
            $d = (int)$days_left;
            $days_text = $d <= 0 ? 'امروز روز موعد است' : ($d === 1 ? 'فردا موعد است (۱ روز مانده)' : $d . ' روز مانده به مهلت');
        }
        $due_line = $due !== '' ? ("\nمهلت پیگیری: " . $due) : '';
        return strtr($tpl, [
            '{name}'         => (string)($vars['name'] ?? ''),
            '{meeting}'      => (string)($vars['meeting'] ?? ''),
            '{meeting_no}'   => (string)($vars['meeting_no'] ?? ''),
            '{meeting_date}' => (string)($vars['meeting_date'] ?? ''),
            '{resolution}'   => (string)($vars['resolution'] ?? ''),
            '{due_date}'     => $due !== '' ? $due : 'تعیین نشده',
            '{due_line}'     => $due_line,
            '{days_left}'    => $days_left !== null ? (string)$days_left : '',
            '{days_text}'    => $days_text,
            '{org}'          => org_name(),
        ]);
    }
}

// اولین شماره موبایل معتبر یک شخص از جدول person_phones
if (!function_exists('mtg_person_mobile')) {
    function mtg_person_mobile($person_id)
    {
        $st = db()->prepare("SELECT number FROM person_phones WHERE person_id = ? ORDER BY id");
        $st->execute([(int)$person_id]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $n) {
            $m = cn_mobile($n);
            if ($m !== false) return $m;
        }
        return false;
    }
}

// ارسال یک پیامک بر اساس نوع (assign | remind) با روش انتخابی
if (!function_exists('mtg_send_sms_one')) {
    function mtg_send_sms_one($mobile, $kind, array $vars)
    {
        $mode = mtg_sms_mode();
        if ($mode === 'pattern') {
            $pat = mtg_opt($kind === 'assign' ? 'pattern_assign' : 'pattern_remind');
            if ($pat === '' || !cn_sms_pattern_ready()) {
                return [false, 'تنظیمات پیامک پترنی یا کد پترن کامل نیست'];
            }
            // متغیرهای پترن قابل تنظیم: فهرست با کاما مثل name,meeting,resolution,due_date
            $raw_keys = mtg_opt($kind === 'assign' ? 'vars_assign' : 'vars_remind', $kind === 'assign' ? 'name,meeting,resolution,due_date' : 'name,meeting,resolution,due_date,days_left');
            $pvars = [];
            $short_res = mb_substr((string)($vars['resolution'] ?? ''), 0, 120);
            $all = [
                'name'         => (string)($vars['name'] ?? ''),
                'meeting'      => mb_substr((string)($vars['meeting'] ?? ''), 0, 80),
                'meeting_no'   => (string)($vars['meeting_no'] ?? ''),
                'meeting_date' => (string)($vars['meeting_date'] ?? ''),
                'resolution'   => $short_res,
                'due_date'     => (string)(($vars['due_date'] ?? '') !== '' ? $vars['due_date'] : 'ندارد'),
                'days_left'    => (string)($vars['days_left'] ?? '0'),
            ];
            foreach (preg_split('/[,\s،]+/u', $raw_keys, -1, PREG_SPLIT_NO_EMPTY) as $k) {
                $k = trim($k);
                if (preg_match('/^\w{1,50}$/', $k)) {
                    $pvars[$k] = $all[$k] ?? '';
                }
            }
            if (!$pvars) $pvars = ['name' => $all['name']];
            return cn_sms_pattern($mobile, $pat, $pvars);
        }

        if (!cn_edge_ready()) {
            return [false, 'تنظیمات پیامک مستقیم در اتصال‌دهنده کامل نیست'];
        }
        $tpl = mtg_opt($kind === 'assign' ? 'tpl_assign' : 'tpl_remind');
        if ($tpl === '') {
            $tpl = $kind === 'assign' ? mtg_default_assign_tpl() : mtg_default_remind_tpl();
        }
        $text = mtg_render_template($tpl, $vars);
        $res = cn_sms_bulk_send([$mobile], $text);
        $ok = $res['ok'] > 0;
        $msg = $ok ? ('ارسال شد' . ($res['ids'] ? ' (شناسه: ' . implode(',', $res['ids']) . ')' : '')) : ($res['errors'][0] ?? 'ارسال ناموفق');
        return [$ok, mb_substr(str_replace("\n", ' | ', $msg), 0, 250)];
    }
}

// ثبت لاگ پیامک و نگهداری حداکثر ۳۰۰۰ ردیف آخر
if (!function_exists('mtg_log_sms')) {
    function mtg_log_sms($meeting_id, $res_id, $person_id, $person_name, $mobile, $event_type, $dedup_key, $ok, $resp)
    {
        $pdo = db();
        $pdo->prepare("INSERT INTO meeting_sms_logs (meeting_id, resolution_id, person_id, person_name, mobile, event_type, dedup_key, ok, response, sent_date, created_at)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([
                $meeting_id ?: null,
                $res_id ?: null,
                $person_id ?: null,
                mb_substr((string)$person_name, 0, 150),
                $mobile,
                $event_type,
                $dedup_key,
                $ok ? 1 : 0,
                mb_substr((string)$resp, 0, 250),
                date('Y-m-d'),
                date('Y-m-d H:i:s'),
            ]);
        $last = (int)$pdo->lastInsertId();
        if ($last > 3000) {
            $pdo->exec('DELETE FROM meeting_sms_logs WHERE id <= ' . ($last - 3000));
        }
    }
}

/**
 * ارسال پیامک ابلاغ مصوبه به مسئولان تازه اضافه‌شده یا هنوز اطلاع‌رسانی‌نشده
 * خروجی: ['sent'=>int, 'failed'=>int, 'no_mobile'=>int, 'not_ready'=>bool]
 */
if (!function_exists('mtg_notify_assigned')) {
    function mtg_notify_assigned($meeting_id)
    {
        $stats = ['sent' => 0, 'failed' => 0, 'no_mobile' => 0, 'not_ready' => false];
        if (mtg_opt('notify_on_assign', '1') !== '1') {
            return $stats;
        }
        $m = mtg_load($meeting_id);
        if (!$m || !$m['resolutions']) return $stats;

        // بررسی نیاز به ارسال پیش از چک آماده بودن پنل
        $pending_list = [];
        $pdo = db();
        $chk = $pdo->prepare("SELECT COUNT(*) FROM meeting_sms_logs WHERE dedup_key = ? AND ok = 1");
        foreach ($m['resolutions'] as $r) {
            if ((int)$r['notify_sms'] !== 1 || $r['status'] !== 'pending' || !$r['assignees']) continue;
            foreach ($r['assignees'] as $a) {
                $dkey = 'r' . (int)$r['id'] . '_p' . (int)$a['person_id'] . '_assign';
                $chk->execute([$dkey]);
                if ((int)$chk->fetchColumn() > 0) continue;
                $pending_list[] = [$r, $a, $dkey];
            }
        }
        if (!$pending_list) return $stats;

        if (!mtg_sms_ready('assign')) {
            $stats['not_ready'] = true;
            return $stats;
        }

        $mdate_fa = to_jalali($m['meeting_date']);
        foreach ($pending_list as $pair) {
            list($r, $a, $dkey) = $pair;
            $mobile = mtg_person_mobile($a['person_id']);
            if (!$mobile) {
                $stats['no_mobile']++;
                continue;
            }
            $vars = [
                'name'         => $a['name'],
                'meeting'      => $m['title'],
                'meeting_no'   => (string)($m['meeting_no'] ?? ''),
                'meeting_date' => $mdate_fa,
                'resolution'   => $r['content'],
                'due_date'     => $r['due_date'] ? to_jalali($r['due_date']) : '',
                'days_left'    => null,
            ];
            list($ok, $resp) = mtg_send_sms_one($mobile, 'assign', $vars);
            mtg_log_sms($m['id'], $r['id'], $a['person_id'], $a['name'], $mobile, 'assign', $dkey, $ok, $resp);
            if ($ok) $stats['sent']++;
            else     $stats['failed']++;
        }
        return $stats;
    }
}

/**
 * اجرای یادآوری خودکار/دستی مهلت مصوبات (قبل از موعد و روز موعد)
 * $kind = 'auto' | 'manual'
 */
if (!function_exists('mtg_run_reminders')) {
    function mtg_run_reminders($kind = 'auto')
    {
        $pdo = db();
        if ($kind === 'auto') {
            if (mtg_opt('remind_enabled', '1') !== '1') return ['skip' => 'یادآوری مهلت در تنظیمات خاموش است'];
            if ((int)date('G') * 60 + (int)date('i') < mtg_send_minutes()) return ['skip' => 'هنوز به ساعت ارسال نرسیده'];
        }
        if (!mtg_sms_ready('remind')) {
            return ['skip' => 'تنظیمات پنل پیامک (اتصال‌دهنده یا کد پترن یادآوری) کامل نیست'];
        }
        if (!(int)$pdo->query("SELECT GET_LOCK('crm_meetings_remind', 0)")->fetchColumn()) {
            return ['skip' => 'ارسال یادآوری دیگری در حال اجراست'];
        }

        try {
            @set_time_limit(300);
            $today = date('Y-m-d');
            $days_list = mtg_remind_days();

            $sql = "SELECT r.*, m.title AS meeting_title, m.meeting_no, m.meeting_date
                    FROM meeting_resolutions r
                    JOIN meetings m ON m.id = r.meeting_id
                    WHERE r.status = 'pending' AND r.notify_sms = 1 AND r.due_date IS NOT NULL";
            $rows = mtg_resolutions_attach($pdo->query($sql)->fetchAll());

            $res = ['checked' => count($rows), 'matched' => 0, 'sent' => 0, 'failed' => 0, 'already' => 0, 'no_mobile' => 0];
            $chk = $pdo->prepare("SELECT SUM(ok) AS s, SUM(1 - ok) AS f FROM meeting_sms_logs WHERE dedup_key = ?");

            foreach ($rows as $r) {
                if (!$r['assignees']) continue;
                $left = mtg_days_diff($today, $r['due_date']);
                if ($left === null || !in_array($left, $days_list, true)) continue;
                $res['matched']++;

                $ev_type = ($left === 0) ? 'due' : 'remind';
                $due_fa  = to_jalali($r['due_date']);
                $mdate_fa = to_jalali($r['meeting_date']);

                foreach ($r['assignees'] as $a) {
                    $dkey = 'r' . (int)$r['id'] . '_p' . (int)$a['person_id'] . '_' . $r['due_date'] . '_d' . $left;
                    $chk->execute([$dkey]);
                    $h = $chk->fetch();
                    if ((int)($h['s'] ?? 0) > 0) { $res['already']++; continue; }
                    if ($kind === 'auto' && (int)($h['f'] ?? 0) >= 3) continue;

                    $mobile = mtg_person_mobile($a['person_id']);
                    if (!$mobile) { $res['no_mobile']++; continue; }

                    $vars = [
                        'name'         => $a['name'],
                        'meeting'      => $r['meeting_title'],
                        'meeting_no'   => (string)($r['meeting_no'] ?? ''),
                        'meeting_date' => $mdate_fa,
                        'resolution'   => $r['content'],
                        'due_date'     => $due_fa,
                        'days_left'    => $left,
                    ];
                    list($ok, $resp) = mtg_send_sms_one($mobile, 'remind', $vars);
                    mtg_log_sms($r['meeting_id'], $r['id'], $a['person_id'], $a['name'], $mobile, $ev_type, $dkey, $ok, $resp);
                    if ($ok) $res['sent']++;
                    else     $res['failed']++;
                }
            }

            if ($res['sent'] + $res['failed'] > 0) {
                $detail = 'موفق: ' . $res['sent'] . ' | ناموفق: ' . $res['failed'];
                if ($kind === 'auto') {
                    try {
                        $pdo->prepare("INSERT INTO logs (user_id, user_name, action, detail, created_at) VALUES (NULL, ?, ?, ?, ?)")
                            ->execute(['سیستم', 'یادآوری خودکار مصوبات', $detail, date('Y-m-d H:i:s')]);
                        module_hook('log', 'یادآوری خودکار مصوبات', $detail, 'سیستم');
                    } catch (Throwable $ex) {}
                } else {
                    log_action('یادآوری دستی مصوبات', $detail);
                }
                save_setting('meetings.last_run', to_jalali($today) . ' ' . date('H:i') . ' — ' . $res['sent'] . ' موفق، ' . $res['failed'] . ' ناموفق');
            }
            return $res;
        } finally {
            $pdo->query("SELECT RELEASE_LOCK('crm_meetings_remind')")->fetchColumn();
        }
    }
}

// هوک boot برای اجرای خودکار یادآوری‌های مهلت مصوبات (بدون نیاز به کرون، حداکثر هر ۱۰ دقیقه پس از ساعت تعیین‌شده)
if (!function_exists('mtg_boot')) {
    function mtg_boot()
    {
        try {
            if (PHP_SAPI === 'cli') return;
            if (mtg_opt('remind_enabled', '1') !== '1') return;
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) return;
            if (in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), ['file_get.php', 'file_upload.php', 'dup_check.php', 'search.php', 'cron.php'], true)) return;
            if ((int)date('G') * 60 + (int)date('i') < mtg_send_minutes()) return;
            if (time() - (int)mtg_opt('last_check', 0) < 600) return;

            save_setting('meetings.last_check', (string)time());
            register_shutdown_function('mtg_shutdown');
        } catch (Throwable $ex) {}
    }
}

if (!function_exists('mtg_shutdown')) {
    function mtg_shutdown()
    {
        ignore_user_abort(true);
        @set_time_limit(300);
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (!headers_sent() && !ini_get('zlib.output_compression')) {
            $out = '';
            while (ob_get_level()) $out = ob_get_clean() . $out;
            header('Connection: close');
            header('Content-Length: ' . strlen($out));
            echo $out;
            flush();
        }

        try {
            mtg_run_reminders('auto');
        } catch (Throwable $ex) {
            error_log('meetings remind: ' . $ex->getMessage());
        }
    }
}

// عملیات مشترک POST (حذف صورتجلسه، تغییر وضعیت مصوبه، حذف مصوبه)
if (!function_exists('mtg_handle_post')) {
    function mtg_handle_post($redirect_base)
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') return '';
        $act = (string)($_POST['action'] ?? '');
        $pdo = db();

        if ($act === 'mtg_delete') {
            $mid = (int)($_POST['meeting_id'] ?? 0);
            $st = $pdo->prepare("SELECT title, meeting_date FROM meetings WHERE id = ?");
            $st->execute([$mid]);
            if ($row = $st->fetch()) {
                $pdo->prepare("DELETE FROM meetings WHERE id = ?")->execute([$mid]);
                log_action('حذف صورتجلسه', $row['title'] . ' (' . to_jalali($row['meeting_date']) . ')');
            }
            header('Location: ' . $redirect_base . (strpos($redirect_base, '?') !== false ? '&' : '?') . 'mtg_deleted=1');
            exit;
        }

        if ($act === 'mtg_res_status') {
            $rid = (int)($_POST['resolution_id'] ?? 0);
            $st_new = (string)($_POST['status'] ?? '');
            if (!isset(mtg_statuses()[$st_new])) return 'وضعیت نامعتبر است.';
            $comp = $st_new === 'done' ? date('Y-m-d') : null;
            $pdo->prepare("UPDATE meeting_resolutions SET status = ?, completed_at = ? WHERE id = ?")->execute([$st_new, $comp, $rid]);
            log_action('تغییر وضعیت مصوبه', 'مصوبه #' . $rid . ' → ' . mtg_statuses()[$st_new]);
            $back = trim((string)($_POST['back'] ?? ''));
            header('Location: ' . ($back !== '' ? $back : $redirect_base));
            exit;
        }

        if ($act === 'mtg_res_delete') {
            $rid = (int)($_POST['resolution_id'] ?? 0);
            $pdo->prepare("DELETE FROM meeting_resolutions WHERE id = ?")->execute([$rid]);
            log_action('حذف مصوبه', 'مصوبه #' . $rid);
            $back = trim((string)($_POST['back'] ?? ''));
            header('Location: ' . ($back !== '' ? $back : $redirect_base));
            exit;
        }

        return '';
    }
}
