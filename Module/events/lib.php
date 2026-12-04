<?php
/**
 * توابع ماژول «مناسبت‌ها» (پیشوند evt_)
 * تبدیل‌شده از افزونه وردپرس mojma-events؛ تبدیل شمسی/میلادی از jdf خود CRM می‌آید و تبدیل قمری این‌جا نوشته شده است.
 *
 * ⚠️ تقویم قمری با «الگوریتم جدولی» محاسبه می‌شود و ممکن است با اعلام رسمی رؤیت هلال ۱ تا ۲ روز اختلاف داشته باشد.
 */

// مقدار تنظیم ماژول (پیشوند events.)
if (!function_exists('evt_opt')) {
    function evt_opt($key, $default = '')
    {
        return trim((string)setting('events.' . $key, $default));
    }
}

// نوع تقویم‌ها
if (!function_exists('evt_types')) {
    function evt_types()
    {
        return ['jalali' => 'شمسی', 'gregorian' => 'میلادی', 'hijri' => 'قمری'];
    }
}

// نام ماه‌ها (آرایه ۱۲تایی) برای هر نوع تقویم
if (!function_exists('evt_months')) {
    function evt_months($type)
    {
        $all = [
            'jalali'    => ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'],
            'gregorian' => ['ژانویه', 'فوریه', 'مارس', 'آوریل', 'مه', 'ژوئن', 'ژوئیه', 'اوت', 'سپتامبر', 'اکتبر', 'نوامبر', 'دسامبر'],
            'hijri'     => ['محرم', 'صفر', 'ربیع‌الاول', 'ربیع‌الثانی', 'جمادی‌الاول', 'جمادی‌الثانی', 'رجب', 'شعبان', 'رمضان', 'شوال', 'ذی‌القعده', 'ذی‌الحجه'],
        ];
        return $all[$type] ?? $all['jalali'];
    }
}

// بیشترین روز مجاز هر ماه (برای اعتبارسنجی فرم): شمسی ۳۱/۳۰/۳۰ ، میلادی (فوریه ۲۹) ، قمری ۳۰
if (!function_exists('evt_max_day')) {
    function evt_max_day($type, $month)
    {
        $month = max(1, min(12, (int)$month));
        if ($type === 'gregorian') return [31, 29, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31][$month - 1];
        if ($type === 'hijri') return 30;
        return $month <= 6 ? 31 : 30;
    }
}

// ---------- تبدیل تاریخ ----------

// عدد روز ژولیَن ↔ میلادی
if (!function_exists('evt_greg_to_jd')) {
    function evt_greg_to_jd($y, $m, $d)
    {
        $a = intdiv(14 - $m, 12); $y2 = $y + 4800 - $a; $m2 = $m + 12 * $a - 3;
        return $d + intdiv(153 * $m2 + 2, 5) + 365 * $y2 + intdiv($y2, 4) - intdiv($y2, 100) + intdiv($y2, 400) - 32045;
    }
}
if (!function_exists('evt_jd_to_greg')) {
    function evt_jd_to_greg($jd)
    {
        $a = $jd + 32044; $b = intdiv(4 * $a + 3, 146097); $c = $a - intdiv(146097 * $b, 4);
        $d2 = intdiv(4 * $c + 3, 1461); $e = $c - intdiv(1461 * $d2, 4); $m2 = intdiv(5 * $e + 2, 153);
        return [100 * $b + $d2 - 4800 + intdiv($m2, 10), $m2 + 3 - 12 * intdiv($m2, 10), $e - intdiv(153 * $m2 + 2, 5) + 1];
    }
}

// قمری (جدولی/مدنی) ↔ عدد روز ژولیَن
if (!function_exists('evt_hijri_to_jd')) {
    function evt_hijri_to_jd($y, $m, $d)
    {
        return $d + (int)ceil(29.5 * ($m - 1)) + ($y - 1) * 354 + (int)floor((3 + 11 * $y) / 30) + 1948440 - 1;
    }
}
if (!function_exists('evt_jd_to_hijri')) {
    function evt_jd_to_hijri($jd)
    {
        $jd = floor($jd) + 0.5;
        $y = (int)floor((30 * ($jd - 1948440) + 10646) / 10631);
        $m = (int)min(12, ceil(($jd - (29 + evt_hijri_to_jd($y, 1, 1))) / 29.5) + 1);
        $d = (int)($jd - evt_hijri_to_jd($y, $m, 1) + 1);
        return [$y, $m, $d];
    }
}

// روزهای ماه شمسی (اسفند در سال غیرکبیسه ۲۹ روز)
if (!function_exists('evt_jalali_days')) {
    function evt_jalali_days($jy, $jm)
    {
        if ($jm <= 6) return 31;
        if ($jm <= 11) return 30;
        return ((((($jy + 12) % 33) % 4) === 1)) ? 30 : 29;
    }
}

// تایم‌استمپ UTC ساعت ۰۰:۰۰ یک روز میلادی؛ روز بیش از طول ماه (مثلا ۲۹ فوریه در سال غیرکبیسه) به آخر ماه می‌چسبد
if (!function_exists('evt_mk')) {
    function evt_mk($y, $m, $d)
    {
        $m = max(1, min(12, (int)$m));
        $dim = (int)gmdate('t', gmmktime(0, 0, 0, $m, 1, $y));
        return gmmktime(0, 0, 0, $m, max(1, min((int)$d, $dim)), $y);
    }
}

// تایم‌استمپ «امروز» (۰۰:۰۰ به وقت تهران، ولی به‌صورت UTC برای مقایسه ثابت)
if (!function_exists('evt_today_ts')) {
    function evt_today_ts()
    {
        return gmmktime(0, 0, 0, (int)date('n'), (int)date('j'), (int)date('Y'));
    }
}

// وقوع بعدی یک مناسبت (امروز یا بعد از آن) به‌صورت تایم‌استمپ؛ سه سالِ قبل/جاری/بعد بررسی می‌شود
if (!function_exists('evt_next_ts')) {
    function evt_next_ts($type, $month, $day, $ref = null)
    {
        $ref = $ref ?? evt_today_ts();
        $gy = (int)gmdate('Y', $ref); $gm = (int)gmdate('n', $ref); $gd = (int)gmdate('j', $ref);
        $out = [];
        if ($type === 'gregorian') {
            foreach ([$gy - 1, $gy, $gy + 1] as $y) $out[] = evt_mk($y, $month, $day);
        } elseif ($type === 'hijri') {
            $hy = evt_jd_to_hijri(evt_greg_to_jd($gy, $gm, $gd))[0];
            foreach ([$hy - 1, $hy, $hy + 1] as $y) {
                list($a, $b, $c) = evt_jd_to_greg(evt_hijri_to_jd($y, $month, $day));
                $out[] = evt_mk($a, $b, $c);
            }
        } else {
            $jy = gregorian_to_jalali($gy, $gm, $gd)[0];
            foreach ([$jy - 1, $jy, $jy + 1] as $y) {
                list($a, $b, $c) = jalali_to_gregorian($y, $month, min((int)$day, evt_jalali_days($y, (int)$month)));
                $out[] = evt_mk($a, $b, $c);
            }
        }
        sort($out);
        foreach ($out as $ts) if ($ts >= $ref) return $ts;
        return null;
    }
}

// ---------- نمایش تاریخ ----------
if (!function_exists('evt_weekday')) {
    function evt_weekday($ts)
    {
        return ['یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه'][(int)gmdate('w', $ts)];
    }
}
if (!function_exists('evt_fmt_jalali')) {      // 1405/01/15 یا با نام روز و ماه
    function evt_fmt_jalali($ts, $long = false)
    {
        list($y, $m, $d) = gregorian_to_jalali((int)gmdate('Y', $ts), (int)gmdate('n', $ts), (int)gmdate('j', $ts));
        if (!$long) return sprintf('%04d/%02d/%02d', $y, $m, $d);
        return evt_weekday($ts) . '، ' . $d . ' ' . evt_months('jalali')[$m - 1] . ' ' . $y;
    }
}
if (!function_exists('evt_fmt_hijri')) {
    function evt_fmt_hijri($ts)
    {
        list($y, $m, $d) = evt_jd_to_hijri(evt_greg_to_jd((int)gmdate('Y', $ts), (int)gmdate('n', $ts), (int)gmdate('j', $ts)));
        return $d . ' ' . evt_months('hijri')[$m - 1] . ' ' . $y;
    }
}
if (!function_exists('evt_days_text')) {
    function evt_days_text($d)
    {
        return $d <= 0 ? 'امروز 🎉' : ($d === 1 ? 'فردا' : ($d === 2 ? 'پس‌فردا' : $d . ' روز دیگر'));
    }
}

// ---------- داده ----------

// همه مناسبت‌ها (با جستجو در عنوان) + وقوع بعدی و روز مانده؛ مرتب: نزدیک‌ترین اول
if (!function_exists('evt_all')) {
    function evt_all($search = '')
    {
        $where = ''; $par = [];
        foreach (array_slice(preg_split('/\s+/u', trim($search), -1, PREG_SPLIT_NO_EMPTY), 0, 6) as $i => $t) {
            $where .= ($where === '' ? ' WHERE ' : ' AND ') . "title LIKE :q$i";
            $par["q$i"] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $t) . '%';
        }
        $st = db()->prepare("SELECT * FROM `events`$where");
        $st->execute($par);
        $rows = $st->fetchAll();
        $today = evt_today_ts();
        foreach ($rows as &$r) {
            $r['next_ts'] = evt_next_ts($r['calendar_type'], $r['event_month'], $r['event_day'], $today);
            $r['days'] = $r['next_ts'] === null ? null : (int)round(($r['next_ts'] - $today) / 86400);
        }
        unset($r);
        usort($rows, function ($a, $b) {
            return [$a['next_ts'] ?? PHP_INT_MAX, $a['id']] <=> [$b['next_ts'] ?? PHP_INT_MAX, $b['id']];
        });
        return $rows;
    }
}

// ---------- پیام ----------
if (!function_exists('evt_default_template')) {
    function evt_default_template()
    {
        return "📅 مناسبت: {title}\n🗓 {date_shamsi} ({date_gregorian})\n⏳ {days_left}\n\n📢 " . org_name();
    }
}
if (!function_exists('evt_build_message')) {
    function evt_build_message(array $e, $next_ts, $days_left)
    {
        $tpl = evt_opt('template', evt_default_template());
        $msg = strtr($tpl, [
            '{title}'          => $e['title'],
            '{date_shamsi}'    => evt_fmt_jalali($next_ts, true),
            '{date_gregorian}' => gmdate('Y-m-d', $next_ts),
            '{date_hijri}'     => evt_fmt_hijri($next_ts),
            '{days_left}'      => $days_left <= 0 ? 'امروز است 🎉' : $days_left . ' روز مانده',
        ]);
        if ($e['calendar_type'] === 'hijri') {
            $msg .= "\n\n⚠️ توجه: این تاریخ بر اساس محاسبه‌ی قمری تقریبی است و ممکن است با اعلام رسمی رؤیت هلال یک روز اختلاف داشته باشد.";
        }
        return $msg;
    }
}

// ---------- گزارش ----------
if (!function_exists('evt_log')) {
    function evt_log($title, $ok, $message)
    {
        db()->prepare("INSERT INTO `events_logs` (title, ok, message, created_at) VALUES (?, ?, ?, ?)")
            ->execute([mb_substr($title, 0, 255), $ok ? 1 : 0, mb_substr((string)$message, 0, 1000), date('Y-m-d H:i:s')]);
        // فقط ۲۰۰ ردیف آخر نگه داشته می‌شود تا جدول بی‌رویه بزرگ نشود
        db()->exec("DELETE FROM `events_logs` WHERE id NOT IN (SELECT id FROM (SELECT id FROM `events_logs` ORDER BY id DESC LIMIT 200) t)");
    }
}

// ---------- ارسال ----------
// مقصدها: پیام‌رسان‌های ماژول notify (اگر تیکش روشن است) . خروجی: [موفق؟ (حداقل یک مقصد), متن نتیجه]
if (!function_exists('evt_send')) {
    function evt_send($subject, $text)
    {
        $parts = []; $any_ok = false; $tried = false;

        if (evt_opt('via_msg', '1') === '1') {
            if (function_exists('ntf_networks') && ntf_networks()) {
                $tried = true;
                foreach (ntf_send_all($text) as $title => $r) {
                    $parts[] = $title . ': ' . ($r[0] ? 'ارسال شد' : 'ناموفق (' . $r[1] . ')');
                    if ($r[0]) $any_ok = true;
                }
            } else {
                $parts[] = 'پیام‌رسان: تنظیم نشده (تنظیمات ← ماژول‌ها ← اطلاع‌رسانی مجازی)';
            }
        }

        if (!$tried && !$parts) $parts[] = 'هیچ مقصدی تنظیم نشده است (پیام‌رسان).';
        return [$any_ok, implode(' | ', $parts)];
    }
}

/**
 * بررسی روزانه: برای هر مناسبتی که «روز مانده»اش در فهرست روزهای یادآوری است و قبلا برایش ارسال نشده، پیام می‌فرستد.
 * $manual فقط برای متن نتیجه است. چندبار اجرا شدن در یک روز بی‌خطر است (last_marker).
 * خروجی: ['sent' => تعداد ارسال، 'failed' => تعداد ناموفق، 'total' => تعداد مناسبت‌ها]
 */
if (!function_exists('evt_run')) {
    function evt_run()
    {
        save_setting('events.last_run', to_jalali(date('Y-m-d')) . ' ' . date('H:i'));
        $days_ok = array_map('strval', evt_days());
        $r = ['sent' => 0, 'failed' => 0, 'total' => 0];

        foreach (evt_all() as $e) {
            $r['total']++;
            if ($e['next_ts'] === null || !in_array((string)$e['days'], $days_ok, true)) continue;

            $marker = gmdate('Y-m-d', $e['next_ts']) . '_' . $e['days'];
            if ($e['last_marker'] === $marker) continue;              // همین یادآوری قبلا فرستاده شده

            list($ok, $msg) = evt_send('یادآوری مناسبت پیش رو', evt_build_message($e, $e['next_ts'], $e['days']));
            evt_log($e['title'], $ok, $msg);
            db()->prepare("UPDATE `events` SET last_marker = ? WHERE id = ?")->execute([$marker, $e['id']]);
            $ok ? $r['sent']++ : $r['failed']++;
        }
        return $r;
    }
}

// روزهای یادآوری از تنظیمات: آرایه‌ی اعداد صحیح غیرمنفی (پیش‌فرض ۳ و ۱ و ۰)
if (!function_exists('evt_days')) {
    function evt_days()
    {
        $out = [];
        foreach (preg_split('/[,\s،]+/u', fa_to_en(evt_opt('days', '3,1,0')), -1, PREG_SPLIT_NO_EMPTY) as $d) {
            if (ctype_digit($d) && (int)$d <= 365) $out[(int)$d] = (int)$d;
        }
        return array_values($out);
    }
}

if (!function_exists('evt_result_text')) {
    function evt_result_text(array $r)
    {
        return 'مناسبت‌های بررسی‌شده: ' . $r['total'] . ' — یادآوری ارسال‌شده: ' . $r['sent'] . ($r['failed'] ? ' — ناموفق: ' . $r['failed'] : '');
    }
}

// ---------- زمان‌بندی (هوک boot) ----------
// ماژول فعال + ساعت ارسال گذشته + امروز هنوز بررسی نشده ← بعد از پایان همین درخواست بررسی انجام می‌شود (کاربر معطل نمی‌ماند)
if (!function_exists('evt_boot')) {
    function evt_boot()
    {
        try {
            if (PHP_SAPI === 'cli') return;
            if (evt_opt('enabled', '0') !== '1') return;
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) return;                      // درخواست‌های AJAX
            if (in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), ['file_get.php', 'file_upload.php', 'dup_check.php', 'search.php', 'cron.php'], true)) return;
            if ((int)date('G') < max(0, min(23, (int)evt_opt('hour', 8)))) return;       // هنوز زمانش نرسیده
            if (evt_opt('last_day') === date('Y-m-d')) return;                           // امروز بررسی شده

            save_setting('events.last_day', date('Y-m-d'));
            save_setting('events.last_check', (string)time());
            register_shutdown_function('evt_shutdown');
        } catch (Throwable $ex) {
            // خطای این ماژول نباید هیچ صفحه‌ای را خراب کند
        }
    }
}

// بعد از پایان درخواست: اول مرورگر کاربر آزاد می‌شود (مثل ماژول notify) بعد یادآوری‌ها ارسال می‌شوند
if (!function_exists('evt_shutdown')) {
    function evt_shutdown()
    {
        ignore_user_abort(true);
        @set_time_limit(120);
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
            evt_run();
        } catch (Throwable $ex) {
            // بعد از پایان درخواست است؛ خطا جایی نمایش داده نمی‌شود
        }
    }
}
