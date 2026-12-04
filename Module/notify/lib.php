<?php
/**
 * توابع ماژول «اطلاع‌رسانی مجازی» (پیشوند ntf_)
 * تبدیل‌شده از افزونه وردپرس vnotif؛ این‌جا به‌جای ایمیل، «لاگ‌های CRM» ارسال می‌شود.
 * همه ارسال‌ها با cURL (در نبودش stream) و بدون هیچ کتابخانه خارجی است.
 */

// اعداد انگلیسی → فارسی (برای تاریخ و ساعت داخل پیام)
if (!function_exists('ntf_digits')) {
    function ntf_digits($s)
    {
        return strtr((string)$s, ['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹']);
    }
}

// مقدار تنظیم ماژول (پیشوند notify.)
if (!function_exists('ntf_opt')) {
    function ntf_opt($key, $default = '')
    {
        // اطلاعات اتصال (توکن‌ها، چت‌آیدی‌ها، SSL) فقط در «تنظیمات ← اتصال‌دهنده» نگه‌داری می‌شود
        if (isset(cn_legacy_map()[$key]) && strpos($key, 'sms_') !== 0) return cn_opt($key, $default);
        return trim((string)setting('notify.' . $key, $default));
    }
}

/**
 * یک درخواست HTTP؛ خروجی: [کد HTTP, متن پاسخ, پیام خطا]
 * $headers آرایه «نام => مقدار» ؛ $body رشته (یا null برای GET)
 * بررسی گواهی SSL پیش‌فرض روشن است؛ در XAMPP لوکال که cacert ندارد از تنظیمات خاموش کنید.
 */
if (!function_exists('ntf_http')) {
    function ntf_http($url, array $headers = [], $body = null)
    {
        $verify = ntf_opt('ssl_verify', '1') !== '0';
        $lines = [];
        foreach ($headers as $k => $v) $lines[] = $k . ': ' . $v;

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            $opts = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 4,          // کوتاه، تا اگر سرویس فیلتر بود سیستم گیر نکند
                CURLOPT_TIMEOUT        => 8,
                CURLOPT_HTTPHEADER     => $lines,
                CURLOPT_SSL_VERIFYPEER => $verify,
                CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
            ];
            if ($body !== null) { $opts[CURLOPT_POST] = true; $opts[CURLOPT_POSTFIELDS] = $body; }
            curl_setopt_array($ch, $opts);
            $res  = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err  = curl_error($ch);
            curl_close($ch);
            return [$code, (string)$res, $err];
        }

        // بدون cURL: stream (نیازمند allow_url_fopen)
        $ctx = stream_context_create([
            'http' => ['method' => $body !== null ? 'POST' : 'GET', 'header' => implode("\r\n", $lines),
                       'content' => $body ?? '', 'timeout' => 8, 'ignore_errors' => true],
            'ssl'  => ['verify_peer' => $verify, 'verify_peer_name' => $verify],
        ]);
        $res = @file_get_contents($url, false, $ctx);
        $code = 0;
        if (!empty($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $mm)) $code = (int)$mm[1];
        return [$code, (string)$res, $res === false ? 'اتصال برقرار نشد (cURL یا allow_url_fopen را فعال کنید).' : ''];
    }
}

// ---------- ارسال به هر شبکه؛ خروجی: [موفق؟, پیام خطا] ----------
if (!function_exists('ntf_send_rubika')) {
    function ntf_send_rubika($text)
    {
        return cn_send_rubika($text);      // اتصال‌دهنده
    }
}
if (!function_exists('ntf_send_bale')) {
    function ntf_send_bale($text)
    {
        return cn_send_bale($text);      // اتصال‌دهنده
    }
}
if (!function_exists('ntf_send_telegram')) {
    function ntf_send_telegram($text)
    {
        return cn_send_telegram($text);      // اتصال‌دهنده
    }
}

// شبکه‌هایی که توکن و چت‌آیدی‌شان پر است: [عنوان فارسی => تابع]
if (!function_exists('ntf_networks')) {
    function ntf_networks()
    {
        $n = [];
        if (ntf_opt('rubika_token') !== '' && ntf_opt('rubika_chat') !== '')     $n['روبیکا'] = 'ntf_send_rubika';
        if (ntf_opt('bale_token') !== '' && ntf_opt('bale_chat') !== '')         $n['بله'] = 'ntf_send_bale';
        if (ntf_opt('telegram_token') !== '' && ntf_opt('telegram_chat') !== '') $n['تلگرام'] = 'ntf_send_telegram';
        return $n;
    }
}

// ارسال یک متن به همه شبکه‌های فعال؛ خروجی: [عنوان => [موفق؟, خطا]]
if (!function_exists('ntf_send_all')) {
    function ntf_send_all($text)
    {
        $out = [];
        foreach (ntf_networks() as $title => $fn) $out[$title] = $fn($text);
        return $out;
    }
}

// ---------- هوک لاگ ----------
// پیام‌ها در صف می‌مانند و بعد از پایان درخواست ارسال می‌شوند (ntf_flush)
if (!function_exists('ntf_on_log')) {
    function ntf_on_log($action, $detail = '', $user = '')
    {
        static $queue = [], $registered = false;
        if (ntf_opt('enabled', '0') !== '1') return;

        // عملیات‌هایی که نباید فرستاده شوند (هر خط یک کلمه؛ اگر در عنوان عملیات باشد رد می‌شود)
        foreach (explode("\n", str_replace("\r", '', (string)setting('notify.skip', ''))) as $w) {
            $w = trim($w);
            if ($w !== '' && mb_stripos($action, $w) !== false) return;
        }
        if (!ntf_networks()) return;

        $when = ntf_digits(to_jalali(date('Y-m-d')) . '  ' . date('H:i'));
        $text = '📋 لاگ جدید — ' . org_name() . "\n"
              . '👤 کاربر: ' . $user . "\n"
              . '⚡ عملیات: ' . $action . "\n"
              . ($detail !== '' ? "📝 جزئیات:\n▫️ " . str_replace(' | ', "\n▫️ ", $detail) . "\n" : '')   // هر «برچسب: مقدار» در یک خط
              . "━━━━━━━━━━━━━━\n📅 " . $when;
        $queue[] = mb_substr($text, 0, 3800);       // سقف طول پیام در پیام‌رسان‌ها ۴۰۹۶ نویسه است

        if (!$registered) {
            $registered = true;
            register_shutdown_function(function () use (&$queue) { ntf_flush($queue); });
        }
    }
}

// پایان درخواست: اول مرورگر کاربر آزاد می‌شود (تا ریدایرکت/صفحه معطل نماند) بعد پیام‌ها ارسال می‌شوند
if (!function_exists('ntf_flush')) {
    function ntf_flush(array $queue)
    {
        if (!$queue) return;
        ignore_user_abort(true);
        @set_time_limit(60);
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

        $errors = [];
        foreach ($queue as $text) {
            foreach (ntf_send_all($text) as $title => $r) {
                if (!$r[0]) $errors[$title] = $r[1];
            }
        }
        // آخرین خطا برای نمایش در تنظیمات (فقط وقتی تغییر کرده)؛ با موفقیت کامل پاک می‌شود
        try {
            $msg = $errors ? ntf_digits(date('H:i')) . ' — ' . implode(' | ', array_map(function ($k, $v) { return "$k: $v"; }, array_keys($errors), $errors)) : '';
            if ($msg !== (string)setting('notify.last_error', '')) save_setting('notify.last_error', $msg);
        } catch (Exception $ex) {
            // نادیده گرفته می‌شود
        }
    }
}

// ---------- یابنده Chat ID (روبیکا و بله) ----------
if (!function_exists('ntf_get_updates')) {
    function ntf_get_updates($messenger, $token)
    {
        if ($messenger === 'rubika') {
            list($code, $res, $err) = ntf_http('https://botapi.rubika.ir/v3/' . rawurlencode($token) . '/getUpdates',
                ['Content-Type' => 'application/json'], json_encode(['start_id' => null]));
        } else {
            list($code, $res, $err) = ntf_http('https://tapi.bale.ai/bot' . rawurlencode($token) . '/getUpdates');
        }
        if ($err !== '') return 'خطا در اتصال: ' . $err;
        $j = json_decode($res, true);
        return is_array($j) ? json_encode($j, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) : $res;
    }
}
