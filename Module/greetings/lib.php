<?php
/**
 * توابع ماژول «تبریک خودکار» (پیشوند grt_)
 * تبدیل‌شده از افزونه وردپرس «تبریک تولد پیامکی»؛ این‌جا به‌جای جدول جدا، از «اشخاص حقیقی» CRM
 * (ستون birth_date و شماره‌های person_phones) استفاده می‌شود.
 *
 * قواعد مهم:
 *  - تاریخ تولد میلادی ذخیره شده؛ مقایسه با «امروز» روی ماه/روز «شمسی» انجام می‌شود (نه میلادی).
 *  - هر شخص در هر روز حداکثر یک پیامک موفق می‌گیرد (بررسی از جدول greetings_logs، نه قفل موقت)؛
 *    پس اجرای چندباره (کرون + دستی) هیچ‌وقت پیامک تکراری نمی‌فرستد.
 *  - فقط به «اولین شماره موبایل معتبر» هر شخص ارسال می‌شود (شماره‌های CRM عنوان ندارند).
 */

// مقدار تنظیم ماژول (پیشوند greetings.)
if (!function_exists('grt_opt')) {
    function grt_opt($key, $default = '')
    {
        // اطلاعات پنل پیامک فقط در «تنظیمات ← اتصال‌دهنده» است (نام‌کاربری ، رمز ، سرشماره)
        $cn = ['username' => 'sms_pat_user', 'password' => 'sms_pat_pass', 'sender' => 'sms_pat_sender'];
        if (isset($cn[$key])) return cn_opt($cn[$key], $default);
        return trim((string)setting('greetings.' . $key, $default));
    }
}

/* ======================================================================
 *  شماره موبایل
 * ====================================================================== */

// همه فرمت‌ها به 09xxxxxxxxx تبدیل می‌شوند؛ نامعتبر = false
// فرمت‌های قابل قبول: 09121234567 | 9121234567 | +989121234567 | 00989121234567 (با فاصله/خط‌تیره هم)
if (!function_exists('grt_normalize_mobile')) {
    function grt_normalize_mobile($mobile)
    {
        $digits = preg_replace('/\D/', '', fa_to_en(trim((string)$mobile)));
        if ($digits === '' || $digits === null) return false;

        if (substr($digits, 0, 4) === '0098' && strlen($digits) === 14) {
            $digits = substr($digits, 4);
        } elseif (substr($digits, 0, 2) === '98' && strlen($digits) === 12) {
            $digits = substr($digits, 2);
        } elseif (substr($digits, 0, 1) === '0' && strlen($digits) === 11) {
            $digits = substr($digits, 1);
        }
        // الان باید ۱۰ رقم و با 9 شروع شود
        return (strlen($digits) === 10 && $digits[0] === '9') ? '0' . $digits : false;
    }
}

// اولین شماره موبایل معتبر از رشته شماره‌های جداشده با کاما؛ اگر نبود false
if (!function_exists('grt_pick_mobile')) {
    function grt_pick_mobile($phones_csv)
    {
        foreach (explode(',', (string)$phones_csv) as $n) {
            $m = grt_normalize_mobile($n);
            if ($m !== false) return $m;
        }
        return false;
    }
}

/* ======================================================================
 *  تاریخ شمسی: امروز، تولد بعدی، فاصله تا آن
 * ====================================================================== */

// تاریخ امروز: ['g' => 'Y-m-d' میلادی, 'jy','jm','jd' شمسی]
if (!function_exists('grt_today')) {
    function grt_today()
    {
        list($jy, $jm, $jd) = gregorian_to_jalali((int)date('Y'), (int)date('n'), (int)date('j'));
        return ['g' => date('Y-m-d'), 'jy' => (int)$jy, 'jm' => (int)$jm, 'jd' => (int)$jd];
    }
}

// تولد شمسی از تاریخ میلادی دیتابیس: [سال، ماه، روز] یا null (تاریخ نامعتبر)
if (!function_exists('grt_birth_jalali')) {
    function grt_birth_jalali($ymd)
    {
        $p = explode('-', (string)$ymd);
        if (count($p) !== 3 || !checkdate((int)$p[1], (int)$p[2], (int)$p[0])) return null;
        list($jy, $jm, $jd) = gregorian_to_jalali((int)$p[0], (int)$p[1], (int)$p[2]);
        return [(int)$jy, (int)$jm, (int)$jd];
    }
}

// تعداد روز بین دو تاریخ میلادی (Y-m-d)؛ با UTC حساب می‌شود تا ساعت تابستانی اثر نگذارد
if (!function_exists('grt_days_between')) {
    function grt_days_between($from, $to)
    {
        $f = explode('-', $from); $t = explode('-', $to);
        return (int)round((gmmktime(0, 0, 0, (int)$t[1], (int)$t[2], (int)$t[0])
                         - gmmktime(0, 0, 0, (int)$f[1], (int)$f[2], (int)$f[0])) / 86400);
    }
}

/**
 * تولد بعدی (یا امروز) یک شخص نسبت به امروز.
 * خروجی: ['g' => تاریخ میلادی, 'jy','jm','jd' => تاریخ شمسی تولد بعدی, 'days' => روز مانده (0 = امروز), 'age' => سنی که می‌شود]
 * نکته: متولد ۳۰ اسفند در سال غیرکبیسه، روز ۲۹ اسفند تبریک می‌گیرد.
 */
if (!function_exists('grt_next_birthday')) {
    function grt_next_birthday(array $birth, array $today)
    {
        list($by, $bm, $bd) = $birth;
        foreach ([$today['jy'], $today['jy'] + 1] as $y) {
            $d = ($bm === 12 && $bd === 30 && !jcheckdate(12, 30, $y)) ? 29 : $bd;
            list($gy, $gm, $gd) = jalali_to_gregorian($y, $bm, $d);
            $g = sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
            if ($g >= $today['g']) {
                return ['g' => $g, 'jy' => $y, 'jm' => $bm, 'jd' => $d,
                        'days' => grt_days_between($today['g'], $g), 'age' => $y - $by];
            }
        }
        return null;   // نباید پیش بیاید
    }
}

/* ======================================================================
 *  اشخاص، شرایط دریافت تبریک
 * ====================================================================== */

// دسته‌بندی‌های انتخاب‌شده برای ارسال؛ خالی = همه. '__none__' یعنی «بدون دسته‌بندی»
if (!function_exists('grt_selected_cats')) {
    function grt_selected_cats()
    {
        return category_lines(setting('greetings.cats', ''));
    }
}

if (!function_exists('grt_cat_ok')) {
    function grt_cat_ok($category)
    {
        $sel = grt_selected_cats();
        if (!$sel) return true;
        $cs = cats_parse($category);                          // شخص چند دسته‌بندی دارد: یکی از آن‌ها در انتخاب باشد کافی است
        if (!$cs) return in_array('__none__', $sel, true);
        foreach ($cs as $c) if (in_array($c, $sel, true)) return true;
        return false;
    }
}

/**
 * اشخاص حقیقی دارای تاریخ تولد (ستون‌های اصلی)؛ $where و $params شرط اختیاریِ اضافه روی جدول p هستند.
 * هر ردیف: id, first_name, last_name, birth_date, category + کلید 'birth' (تولد شمسی) و 'next' (تولد بعدی)
 */
if (!function_exists('grt_people')) {
    function grt_people($where = '1', array $params = [])
    {
        $today = grt_today();
        $st = db()->prepare("SELECT p.id, p.first_name, p.last_name, p.birth_date, p.category
            FROM persons p WHERE p.type = 'real' AND p.birth_date IS NOT NULL AND ($where)");
        $st->execute($params);
        $out = [];
        foreach ($st->fetchAll() as $r) {
            $b = grt_birth_jalali($r['birth_date']);
            if (!$b) continue;
            $r['birth'] = $b;
            $r['next']  = grt_next_birthday($b, $today);
            $out[] = $r;
        }
        return $out;
    }
}

// شماره‌ها و وضعیت «غیرفعال‌شده» را به ردیف‌های grt_people اضافه می‌کند (دسته‌های ۱۰۰۰تایی تا کوئری سنگین نشود)
if (!function_exists('grt_attach')) {
    function grt_attach(array $rows)
    {
        $phones = []; $off = [];
        foreach (array_chunk(array_column($rows, 'id'), 1000) as $chunk) {
            $in = implode(',', array_map('intval', $chunk));
            foreach (db()->query("SELECT person_id, number FROM person_phones WHERE person_id IN ($in) ORDER BY id")->fetchAll() as $r) {
                $phones[$r['person_id']][] = $r['number'];
            }
            foreach (db()->query("SELECT person_id FROM greetings_optout WHERE person_id IN ($in)")->fetchAll(PDO::FETCH_COLUMN) as $pid) {
                $off[$pid] = true;
            }
        }
        foreach ($rows as $k => $r) {
            $rows[$k]['phones'] = implode(',', $phones[$r['id']] ?? []);
            $rows[$k]['mobile'] = grt_pick_mobile($rows[$k]['phones']);
            $rows[$k]['optout'] = isset($off[$r['id']]);
        }
        return $rows;
    }
}

// آیا این شخص (ردیف attach‌شده) تبریک می‌گیرد؟ خروجی: [مقصد (09...) یا null, علت نگرفتن یا '']
if (!function_exists('grt_eligibility')) {
    function grt_eligibility(array $p)
    {
        if (!empty($p['optout']))        return [null, 'غیرفعال شده'];
        if (empty($p['mobile']))         return [null, 'بدون موبایل معتبر'];
        if (!grt_cat_ok($p['category'])) return [null, 'دسته‌بندی خارج از انتخاب'];
        return [$p['mobile'], ''];
    }
}

// نامی که در پیامک می‌رود (تنظیم: نام کامل یا فقط نام کوچک)
if (!function_exists('grt_sms_name')) {
    function grt_sms_name(array $p)
    {
        $first = trim((string)$p['first_name']);
        if (grt_opt('name_mode', 'full') === 'first' && $first !== '') return $first;
        return trim($first . ' ' . $p['last_name']);
    }
}

/* ======================================================================
 *  ارسال پیامک (پترن ippanel) و ثبت گزارش
 * ====================================================================== */

// یک درخواست GET؛ خروجی: [کد HTTP, متن پاسخ, پیام خطا]
if (!function_exists('grt_http')) {
    function grt_http($url)
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 20]);
            $res  = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err  = curl_error($ch);
            curl_close($ch);
            return [$code, (string)$res, $err];
        }
        $ctx = stream_context_create(['http' => ['timeout' => 20, 'ignore_errors' => true]]);
        $res = @file_get_contents($url, false, $ctx);
        $code = 0;
        if (!empty($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $mm)) $code = (int)$mm[1];
        return [$code, (string)$res, $res === false ? 'اتصال برقرار نشد (cURL یا allow_url_fopen را فعال کنید).' : ''];
    }
}

// آیا اطلاعات پنل کامل است؟
if (!function_exists('grt_panel_ready')) {
    function grt_panel_ready()
    {
        foreach (['username', 'password', 'sender', 'pattern'] as $k) {
            if (grt_opt($k) === '') return false;
        }
        return true;
    }
}

// ارسال یک پیامک پترنی؛ $mobile به شکل 09xxxxxxxxx ؛ خروجی: [موفق؟, توضیح]
// موفقیت مثل افزونه قبلی: کد HTTP برابر 200 (بدنه پاسخ هم در توضیح می‌آید تا در گزارش دیده شود)
if (!function_exists('grt_send_sms')) {
    function grt_send_sms($mobile, $name)
    {
        return cn_sms_pattern($mobile, grt_opt('pattern'), [grt_opt('var', 'name') => $name]);     // اتصال‌دهنده (با تفسیر خطا)
    }
}

// ثبت یک ارسال در گزارش (kind: auto | manual | test) و نگه‌داشتن فقط ۲۰۰۰ ردیف آخر
if (!function_exists('grt_log')) {
    function grt_log($person_id, $name, $mobile, $kind, $ok, $response)
    {
        $pdo = db();
        $pdo->prepare("INSERT INTO greetings_logs (person_id, name, mobile, kind, ok, response, sent_date, created_at)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([$person_id, mb_substr((string)$name, 0, 150), $mobile, $kind, $ok ? 1 : 0,
                       mb_substr((string)$response, 0, 250), date('Y-m-d'), date('Y-m-d H:i:s')]);
        $last = (int)$pdo->lastInsertId();
        if ($last > 2000) {
            $pdo->exec('DELETE FROM greetings_logs WHERE id <= ' . ($last - 2000));
        }
    }
}

// لاگ فعالیت سیستمی (کاربر = «سیستم»)؛ برای اجرای خودکار که کاربر واقعی ندارد.
// هوک log هم صدا زده می‌شود تا ماژول اطلاع‌رسانی (notify) این گزارش را به پیام‌رسان‌ها بفرستد.
if (!function_exists('grt_system_log')) {
    function grt_system_log($action, $detail)
    {
        try {
            $detail = mb_substr((string)$detail, 0, 2000);
            db()->prepare("INSERT INTO logs (user_id, user_name, action, detail, created_at) VALUES (NULL, ?, ?, ?, ?)")
                ->execute(['سیستم', $action, $detail, date('Y-m-d H:i:s')]);
            module_hook('log', (string)$action, $detail, 'سیستم');
        } catch (Throwable $ex) {
            // نادیده گرفته می‌شود
        }
    }
}

/* ======================================================================
 *  اجراکننده اصلی (کرون / هوک boot / دکمه دستی)
 * ====================================================================== */

// دقیقه‌ی روز برای زمان ارسال تنظیم‌شده (مثلا 9:05 → 545)
if (!function_exists('grt_send_minutes')) {
    function grt_send_minutes()
    {
        return max(0, min(23, (int)grt_opt('hour', 9))) * 60 + max(0, min(59, (int)grt_opt('minute', 0)));
    }
}

/**
 * ارسال تبریک به متولدین امروز که هنوز پیامک موفق نگرفته‌اند.
 *   $kind = 'auto'   : فقط اگر ماژول فعال باشد و ساعت ارسال رسیده باشد؛ برای هر نفر حداکثر ۳ تلاش ناموفق در روز
 *   $kind = 'manual' : بدون توجه به فعال‌بودن و ساعت (دکمه مدیر)
 * خروجی: ['skip' => علت اجرا نشدن] یا ['total','sent','failed','already','blocked' => [نام => علت]]
 */
if (!function_exists('grt_run')) {
    function grt_run($kind = 'auto')
    {
        $pdo = db();

        if ($kind === 'auto') {
            if (grt_opt('enabled', '0') !== '1') return ['skip' => 'ماژول غیرفعال است'];
            if ((int)date('G') * 60 + (int)date('i') < grt_send_minutes()) return ['skip' => 'هنوز به ساعت ارسال نرسیده'];
        }
        if (!grt_panel_ready()) return ['skip' => 'اطلاعات پنل پیامک (نام کاربری، رمز، شماره ارسال‌کننده، کد پترن) کامل نیست'];

        // قفل: دو درخواست هم‌زمان (مثلا کرون و یک کاربر) نباید با هم ارسال کنند
        if (!(int)$pdo->query("SELECT GET_LOCK('crm_greetings_run', 0)")->fetchColumn()) {
            return ['skip' => 'ارسال دیگری در حال اجراست'];
        }

        try {
            @set_time_limit(300);
            $today = grt_today();

            // متولدین امروز (ستون‌های اصلی)، بعد شماره‌ها فقط برای همین‌ها
            $born = [];
            foreach (grt_people() as $p) {
                if ($p['next'] && $p['next']['days'] === 0) $born[] = $p;
            }
            $born = grt_attach($born);

            // سابقه امروز: [person_id => ['ok' => تعداد موفق, 'fail' => تعداد ناموفق]]
            $hist = [];
            $st = $pdo->prepare("SELECT person_id, SUM(ok) AS s, SUM(1 - ok) AS f FROM greetings_logs
                                 WHERE sent_date = ? AND kind IN ('auto','manual') AND person_id IS NOT NULL GROUP BY person_id");
            $st->execute([$today['g']]);
            foreach ($st->fetchAll() as $r) $hist[$r['person_id']] = ['ok' => (int)$r['s'], 'fail' => (int)$r['f']];

            $res = ['total' => count($born), 'sent' => 0, 'failed' => 0, 'already' => 0, 'blocked' => [], 'sent_names' => [], 'failed_names' => []];

            foreach ($born as $p) {
                $name = grt_sms_name($p);
                list($mobile, $why) = grt_eligibility($p);
                if (!$mobile) { $res['blocked'][$name] = $why; continue; }

                $h = $hist[$p['id']] ?? ['ok' => 0, 'fail' => 0];
                if ($h['ok'] > 0) { $res['already']++; continue; }                 // امروز قبلا موفق ارسال شده
                if ($kind === 'auto' && $h['fail'] >= 3) continue;                  // سه بار ناموفق بوده؛ خودکار دیگر تلاش نمی‌کند

                list($ok, $msg) = grt_send_sms($mobile, $name);
                grt_log($p['id'], $name, $mobile, $kind, $ok, $msg);
                if ($ok) { $res['sent']++;   $res['sent_names'][]   = $name; }
                else     { $res['failed']++; $res['failed_names'][] = $name; }
            }

            // یک لاگ خلاصه برای کل اجرا (نه یکی برای هر نفر) — فقط اگر ارسالی انجام شده باشد
            if ($res['sent'] + $res['failed'] > 0) {
                $detail = 'موفق: ' . $res['sent'] . ($res['sent_names'] ? ' (' . implode('، ', $res['sent_names']) . ')' : '')
                        . ' | ناموفق: ' . $res['failed'] . ($res['failed_names'] ? ' (' . implode('، ', $res['failed_names']) . ')' : '');
                if ($kind === 'auto') grt_system_log('تبریک خودکار تولد', $detail);
                else                  log_action('تبریک تولد (دستی)', $detail);
                save_setting('greetings.last_run', to_jalali($today['g']) . ' ' . date('H:i') . ' — ' . $res['sent'] . ' موفق، ' . $res['failed'] . ' ناموفق');
            }
            return $res;
        } finally {
            $pdo->query("SELECT RELEASE_LOCK('crm_greetings_run')")->fetchColumn();
        }
    }
}

// متن خلاصه نتیجه grt_run (برای پیام تنظیمات و خروجی کرون)
if (!function_exists('grt_result_text')) {
    function grt_result_text(array $r)
    {
        if (isset($r['skip'])) return 'اجرا نشد: ' . $r['skip'];
        if ($r['total'] === 0) return 'امروز هیچ متولدی نیست.';
        $t = 'متولدین امروز: ' . $r['total'] . ' | ارسال موفق: ' . $r['sent'] . ' | ناموفق: ' . $r['failed']
           . ' | قبلا ارسال شده: ' . $r['already'] . ' | بدون ارسال: ' . count($r['blocked']);
        foreach ($r['blocked'] as $n => $why) $t .= "\n  - $n: $why";
        if ($r['failed_names']) $t .= "\n  ناموفق: " . implode('، ', $r['failed_names']);
        return $t;
    }
}

/* ======================================================================
 *  زمان‌بندی داخلی (بدون کرون سیستم): هوک boot
 *  اگر ماژول فعال باشد و ساعت ارسال گذشته باشد، حداکثر هر ۱۰ دقیقه یک بار (با اولین درخواستی که به سامانه می‌رسد)
 *  اجرا بعد از پایان پاسخ همان درخواست انجام می‌شود. برای قطعیت بیشتر از cron.php (کرون واقعی) استفاده کنید.
 * ====================================================================== */
if (!function_exists('grt_boot')) {
    function grt_boot()
    {
        try {
            if (PHP_SAPI === 'cli') return;
            if (grt_opt('enabled', '0') !== '1') return;
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) return;                      // درخواست‌های AJAX (جستجوی زنده، آپلود)
            if (in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), ['file_get.php', 'file_upload.php', 'dup_check.php', 'search.php', 'cron.php'], true)) return;
            if ((int)date('G') * 60 + (int)date('i') < grt_send_minutes()) return;       // هنوز زمانش نرسیده
            if (time() - (int)grt_opt('last_check', 0) < 600) return;                    // حداکثر هر ۱۰ دقیقه

            save_setting('greetings.last_check', (string)time());
            register_shutdown_function('grt_shutdown');
        } catch (Throwable $ex) {
            // خطای این ماژول نباید هیچ صفحه‌ای را خراب کند
        }
    }
}

// بعد از پایان درخواست: اول مرورگر کاربر آزاد می‌شود (مثل ماژول notify) بعد ارسال‌ها انجام می‌شوند
if (!function_exists('grt_shutdown')) {
    function grt_shutdown()
    {
        ignore_user_abort(true);
        @set_time_limit(300);
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (!headers_sent() && !ini_get('zlib.output_compression')) {
            // mod_php (XAMPP): خروجی تا اینجا را با Content-Length ببند تا مرورگر منتظر نماند (بهترین تلاش)
            $out = '';
            while (ob_get_level()) $out = ob_get_clean() . $out;
            header('Connection: close');
            header('Content-Length: ' . strlen($out));
            echo $out;
            flush();
        }

        try {
            grt_run('auto');
        } catch (Throwable $ex) {
            error_log('greetings: ' . $ex->getMessage());
        }
    }
}
