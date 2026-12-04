<?php
/**
 * «اتصال‌دهنده‌ها» — تنها جای نگه‌داری اطلاعات اتصال به سرویس‌های بیرونی (پیشوند cn_ ، کلیدهای تنظیم: connector.*)
 *
 *   پیامک پترنی (API قدیمی ippanel با نام‌کاربری/رمز)  : cn_sms_pattern()
 *   پیامک مستقیم/انبوه (ippanel Edge با کلید API)       : cn_edge() ، cn_sms_credit() ، cn_sms_price() ، cn_sms_estimate() ، cn_sms_bulk_send()
 *   پیام‌رسان‌ها: تلگرام ، روبیکا ، بله                  : cn_send_telegram() ، cn_send_rubika() ، cn_send_bale()
 *   هوش مصنوعی (فعلا فقط زیرساخت)                       : cn_ai_complete()
 *   تفسیر خطاها                                          : cn_explain_http() ، cn_explain_edge()
 *
 * ماژول‌ها (تبریک خودکار ، اطلاع‌رسانی مجازی ، پیام انبوه) هیچ تنظیم API ندارند؛ همه از این‌جا می‌خوانند.
 * نصب‌های قبلی: مقدارهای قدیمیِ greetings.* و notify.* یک‌بار خودکار به connector.* کپی می‌شوند (cn_migrate).
 * فقط درخواست‌های بیرونیِ مجاز: پنل پیامک ، پیام‌رسان‌ها ، و (در صورت فعال‌کردن توسط مدیر) سرویس هوش مصنوعی.
 */

if (!defined('CN_CF_BASE')) define('CN_CF_BASE', 'https://api.cloudflare.com/client/v4');     // قابل تغییر در config.php (مثلا برای تست)
if (!defined('CN_EDGE_BASE')) define('CN_EDGE_BASE', 'https://edge.ippanel.com/v1');     // قابل تغییر در config.php (مثلا برای تست)

// کلیدهای قدیمی ← کلید جدید (برای مهاجرت یک‌باره)
function cn_legacy_map()
{
    return [
        'sms_pat_user'        => 'greetings.username',
        'sms_pat_pass'        => 'greetings.password',
        'sms_pat_sender'      => 'greetings.sender',
        'telegram_token'      => 'notify.telegram_token',
        'telegram_chat'       => 'notify.telegram_chat',
        'telegram_topic'      => 'notify.telegram_topic',
        'telegram_mode'       => 'notify.telegram_mode',
        'telegram_worker_url' => 'notify.telegram_worker_url',
        'rubika_token'        => 'notify.rubika_token',
        'rubika_chat'         => 'notify.rubika_chat',
        'bale_token'          => 'notify.bale_token',
        'bale_chat'           => 'notify.bale_chat',
        'ssl_verify'          => 'notify.ssl_verify',
    ];
}

function cn_migrate()
{
    static $done = false;
    if ($done) return;
    $done = true;
    if ((string)setting('connector.migrated', '') === '1') return;
    foreach (cn_legacy_map() as $new => $old) {
        $v = (string)setting($old, '');
        if ($v !== '' && (string)setting('connector.' . $new, '') === '') save_setting('connector.' . $new, $v);
    }
    save_setting('connector.migrated', '1');
}

// نسخه 21.6: تنظیمات تک‌سرویسِ قدیمی «هوش مصنوعی» (ai_provider/ai_key/ai_model/ai_base) به ساختار چندسرویسی منتقل می‌شود
function cn_migrate_ai()
{
    static $done = false;
    if ($done) return;
    $done = true;
    if ((string)setting('connector.ai_v2', '') === '1') return;
    $old = (string)setting('connector.ai_provider', '');
    $key = (string)setting('connector.ai_key', '');
    if ($key !== '' && in_array($old, ['openai', 'anthropic', 'gemini'], true)) {
        $pid = $old;
        $base = (string)setting('connector.ai_base', '');
        if ($old === 'openai' && $base !== '' && stripos($base, 'api.openai.com') === false) $pid = 'custom';
        if ($old === 'gemini') { $pid = 'gemini'; $base = ''; }        // قبلا با API بومی Gemini بود؛ اکنون نقطه‌ی سازگار با OpenAI
        save_setting('connector.ai_' . $pid . '_key', $key);
        save_setting('connector.ai_' . $pid . '_model', (string)setting('connector.ai_model', ''));
        if ($base !== '') save_setting('connector.ai_' . $pid . '_base', $base);
        save_setting('connector.ai_active', $pid);
    }
    save_setting('connector.ai_v2', '1');
}

function cn_opt($key, $default = '')
{
    cn_migrate();
    cn_migrate_ai();
    return trim((string)setting('connector.' . $key, $default));
}

function cn_set($key, $value)
{
    cn_migrate();
    cn_migrate_ai();
    save_setting('connector.' . $key, (string)$value);
}

/* ======================================================================
 *  HTTP
 * ====================================================================== */

// یک درخواست HTTP؛ خروجی [کد HTTP, متن پاسخ, خطای اتصال]
function cn_http($url, array $headers = [], $body = null, $timeout = 10, $method = null)
{
    $verify = cn_opt('ssl_verify', '1') !== '0';
    $lines = [];
    foreach ($headers as $k => $v) $lines[] = $k . ': ' . $v;
    $method = $method ?: ($body !== null ? 'POST' : 'GET');

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        $o = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_HTTPHEADER     => $lines,
            CURLOPT_SSL_VERIFYPEER => $verify,
            CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
            CURLOPT_CUSTOMREQUEST  => $method,
        ];
        if ($body !== null) $o[CURLOPT_POSTFIELDS] = $body;
        curl_setopt_array($ch, $o);
        $res  = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        return [$code, (string)$res, $err];
    }
    $ctx = stream_context_create([
        'http' => ['method' => $method, 'header' => implode("\r\n", $lines), 'content' => $body ?? '', 'timeout' => $timeout, 'ignore_errors' => true],
        'ssl'  => ['verify_peer' => $verify, 'verify_peer_name' => $verify],
    ]);
    $res = @file_get_contents($url, false, $ctx);
    $code = 0;
    if (!empty($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $mm)) $code = (int)$mm[1];
    return [$code, (string)$res, $res === false ? 'اتصال برقرار نشد (cURL یا allow_url_fopen را در PHP فعال کنید).' : ''];
}

/* ======================================================================
 *  تفسیر خطاها
 *  فهرست رسمی کدهای پنل در مستندات نیامده؛ این جدول از همان چیزی ساخته شده که مستندات Edge نشان می‌دهد
 *  (کدهای HTTP ، message_code های 200-1 ، 201-1 ، 400-1 ، 400-2 ، قاعده‌ی 429 و وضعیت‌های پیام) و برای بقیه‌ی خطاها
 *  متن خودِ پنل هم کنار تفسیر نشان داده می‌شود.
 * ====================================================================== */

function cn_http_table()
{
    return [
        0   => ['اتصال به پنل برقرار نشد', 'سرور شما به edge.ippanel.com نرسیده (اینترنت/DNS/فایروال یا فیلتر)، یا زمان انتظار تمام شد، یا مشکل گواهی SSL.', 'اینترنت و DNS سرور را بررسی کنید؛ روی XAMPP لوکال در «اتصال‌دهنده‌ها» تیک «بررسی گواهی SSL» را فقط برای تست بردارید؛ cURL باید فعال باشد.'],
        200 => ['موفق', 'درخواست پذیرفته شد.', ''],
        201 => ['ایجاد شد', 'درخواست پذیرفته شد و مورد جدید ساخته شد.', ''],
        400 => ['درخواست نامعتبر', 'اطلاعات ارسالی (یا کلید/توکن) درست نیست. معمولا message_code برابر 400-1 یا 400-2 است.', 'کلید API را دوباره از پنل کپی کنید و فیلدهای ارسالی را بررسی کنید.'],
        401 => ['عدم احراز هویت', 'کلید API یا توکن نامعتبر، منقضی یا ابطال‌شده است (توکن ورود 10 ساعت اعتبار دارد؛ کلید API منقضی نمی‌شود).', 'در پنل: حساب کاربری ← برنامه‌نویسان ← کلیدهای دسترسی، کلید را بررسی/بازسازی و اینجا ذخیره کنید.'],
        403 => ['دسترسی ممنوع', 'حساب شما اجازه‌ی این کار را ندارد (مثلا سرشماره‌ی مال شما نیست یا دسترسی به این API برای حساب شما باز نیست).', 'سرشماره را از لیست شماره‌های پنل خودتان بردارید؛ در صورت لزوم با پشتیبانی پنل تماس بگیرید.'],
        404 => ['پیدا نشد', 'آدرس API یا مورد درخواستی وجود ندارد.', 'آدرس پایه را بررسی کنید؛ احتمالا نسخه‌ی API تغییر کرده است.'],
        422 => ['خطای اعتبارسنجی', 'یکی از فیلدها خالی یا فرمتش غلط است (مثل متن خالی، شماره بدون فرمت +98..، یا سرشماره نامعتبر).', 'جزئیات فیلدها زیر همین پیام نوشته شده؛ همان‌ها را اصلاح کنید.'],
        429 => ['درخواست بیش از حد / تکراری', 'طبق مستندات، دو ارسال کاملا یکسان (گیرنده، فرستنده و متن) در کمتر از 40 ثانیه رد می‌شود؛ یا تعداد درخواست‌ها از حد مجاز گذشته.', 'حدود 40 ثانیه صبر کنید و دوباره بزنید؛ متن را بی‌دلیل تکراری نفرستید.'],
        500 => ['خطای سرور پنل', 'مشکل از سمت پنل است، نه تنظیمات شما.', 'چند دقیقه بعد دوباره تلاش کنید؛ تکرار شد به پشتیبانی پنل خبر بدهید.'],
        502 => ['درگاه پنل در دسترس نیست', 'سرور پنل موقتا پاسخ نمی‌دهد.', 'چند دقیقه بعد دوباره تلاش کنید.'],
        503 => ['سرویس پنل موقتا در دسترس نیست', 'پنل در حال بروزرسانی یا شلوغ است.', 'چند دقیقه بعد دوباره تلاش کنید.'],
        504 => ['زمان پاسخ پنل تمام شد', 'پنل دیر پاسخ داد.', 'دوباره تلاش کنید؛ برای لیست‌های بزرگ، تعداد گیرنده را کمتر کنید.'],
    ];
}

function cn_code_table()
{
    return [
        '200-1' => ['انجام شد', 'عملیات موفق بود.'],
        '201-1' => ['ایجاد شد', 'مورد جدید با موفقیت ساخته شد.'],
        '400-1' => ['اطلاعات وارد‌شده صحیح نیست', 'معمولا کلید API/توکن نامعتبر یا منقضی است.'],
        '400-2' => ['خطای اعتبارسنجی فیلدها', 'یک یا چند فیلد درخواست خالی یا نامعتبر است؛ نام فیلدها در بخش errors آمده.'],
    ];
}

// وضعیت هر گیرنده (message_status در گزارش گیرندگان)
function cn_recipient_status_table()
{
    return [
        0 => 'ارسال شده به اپراتور',
        1 => 'اپراتور پیام را دریافت کرده',
        2 => 'به گیرنده تحویل داده شده',
        3 => 'به گیرنده تحویل داده نشده',
        4 => 'شماره در لیست سیاه است',
    ];
}

// تفسیر یک نتیجه‌ی HTTP عمومی؛ خروجی [عنوان, علت, راه‌حل]
function cn_explain_http($http, $err = '')
{
    $t = cn_http_table();
    if ($http === 0 && $err !== '') { $x = $t[0]; $x[1] .= ' (پیام فنی: ' . mb_substr($err, 0, 160) . ')'; return $x; }
    if (isset($t[$http])) return $t[$http];
    if ($http >= 500) return $t[500];
    if ($http >= 400) return ['خطای ' . $http, 'پنل درخواست را نپذیرفت.', 'متن پاسخ پنل را بخوانید و فیلدها را بررسی کنید.'];
    return ['کد ' . $http, 'پاسخ غیرمنتظره از پنل.', ''];
}

// پاسخ Edge (خروجی cn_edge) ← متن کامل «کد + تفسیر» برای نمایش و لاگ
function cn_explain_edge(array $r)
{
    $http = (int)$r['http'];
    list($title, $cause, $fix) = cn_explain_http($http, (string)($r['err'] ?? ''));
    $meta = is_array($r['meta'] ?? null) ? $r['meta'] : [];
    $code = (string)($meta['message_code'] ?? '');
    $panel = trim((string)($meta['message'] ?? ''));
    $lines = ['کد HTTP: ' . $http . ' — ' . $title];
    if ($code !== '') {
        $ct = cn_code_table();
        $lines[] = 'کد پنل: ' . $code . (isset($ct[$code]) ? ' — ' . $ct[$code][0] : '');
        if (isset($ct[$code]) && empty($r['ok'])) $cause = $ct[$code][1] . ' ' . ($http >= 400 ? '' : $cause);
    }
    if ($panel !== '') $lines[] = 'پیام پنل: ' . $panel;
    if (!empty($meta['errors']) && is_array($meta['errors'])) {
        foreach ($meta['errors'] as $field => $msgs) $lines[] = 'فیلد «' . $field . '»: ' . implode('، ', (array)$msgs);
    }
    if (empty($r['ok'])) {
        // تشخیص تقریبی از متن پنل (فهرست رسمی در دست نیست)
        $hint = '';
        if (preg_match('/اعتبار|موجودی|credit|balance/iu', $panel)) $hint = 'به نظر می‌رسد موجودی/اعتبار پنل کافی نیست؛ پنل را شارژ کنید.';
        elseif (preg_match('/سرشماره|فرستنده|number|from/iu', $panel)) $hint = 'به نظر می‌رسد سرشماره‌ی فرستنده معتبر نیست یا مال این حساب نیست.';
        elseif (preg_match('/لیست سیاه|blacklist/iu', $panel)) $hint = 'شماره (ها) در لیست سیاه است.';
        elseif (preg_match('/گیرنده|recipient|شماره/iu', $panel)) $hint = 'شماره‌ی گیرنده را بررسی کنید (قالب +989xxxxxxxxx).';
        if ($hint !== '') $lines[] = 'برداشت: ' . $hint;
        $lines[] = 'علت: ' . trim($cause);
        if ($fix !== '') $lines[] = 'راه‌حل: ' . $fix;
    }
    return implode("\n", $lines);
}

/* ======================================================================
 *  شماره‌ها
 * ====================================================================== */

// هر شکل شماره‌ی موبایل ایران ← 09xxxxxxxxx ؛ نامعتبر = false
function cn_mobile($n)
{
    $n = preg_replace('/[\s\-()]+/', '', fa_to_en(trim((string)$n)));
    $n = preg_replace('/^(\+98|0098|98)/', '0', $n);
    if (preg_match('/^9\d{9}$/', $n)) $n = '0' . $n;
    return preg_match('/^09\d{9}$/', $n) ? $n : false;
}

// 09121234567 ← +989121234567 (قالب E.164 که Edge می‌خواهد)
function cn_e164($mobile)
{
    return '+98' . substr($mobile, 1);
}

// همراه اول؟ (تقریبی: 0910 تا 0919 و 0990 و 0991)
function cn_is_mci($mobile)
{
    return (bool)preg_match('/^09(1\d|9[01])/', $mobile);
}

/* ======================================================================
 *  پیامک پترنی (API قدیمی ippanel)
 * ====================================================================== */

function cn_sms_pattern_ready()
{
    return cn_opt('sms_pat_user') !== '' && cn_opt('sms_pat_pass') !== '' && cn_opt('sms_pat_sender') !== '';
}

// $vars آرایه‌ی «نام متغیر ← مقدار» ؛ خروجی [موفق؟, توضیح]
function cn_sms_pattern($mobile, $pattern_code, array $vars)
{
    $url = 'https://ippanel.com/patterns/pattern?' . http_build_query([
        'username'     => cn_opt('sms_pat_user'),
        'password'     => cn_opt('sms_pat_pass'),
        'from'         => cn_opt('sms_pat_sender'),
        'to'           => '98' . ltrim($mobile, '0'),
        'pattern_code' => $pattern_code,
        'input_data'   => json_encode($vars, JSON_UNESCAPED_UNICODE),
    ], '', '&');
    list($code, $body, $err) = cn_http($url, [], null, 20);
    $ok = ($err === '' && $code === 200);
    $body = mb_substr(trim(strip_tags($body)), 0, 150);
    if ($err !== '') { $x = cn_explain_http(0, $err); $msg = $x[0] . ' — ' . $x[1] . ' ' . $x[2]; }
    else {
        list($title, $cause) = cn_explain_http($code);
        $msg = 'کد ' . $code . ' (' . $title . ')' . ($body !== '' ? ' — پاسخ پنل: ' . $body : '') . ($ok ? '' : ' — ' . $cause);
    }
    return [$ok, $msg];
}

/* ======================================================================
 *  پیامک مستقیم/انبوه (ippanel Edge)
 * ====================================================================== */

function cn_edge_ready()
{
    return cn_opt('sms_bulk_key') !== '' && cn_opt('sms_bulk_sender') !== '';
}

// درخواست به Edge؛ خروجی ['http','ok','data','meta','raw','err']
function cn_edge($method, $path, $body = null, $timeout = 30)
{
    $key = cn_opt('sms_bulk_key');
    if ($key === '') return ['http' => 0, 'ok' => false, 'data' => null, 'meta' => [], 'raw' => '', 'err' => 'کلید API ذخیره نشده است.'];
    $h = ['Authorization' => $key, 'Content-Type' => 'application/json'];
    list($code, $res, $err) = cn_http(CN_EDGE_BASE . $path, $h, $body === null ? null : json_encode($body, JSON_UNESCAPED_UNICODE), $timeout, $method);
    $j = json_decode($res, true);
    $meta = is_array($j) && is_array($j['meta'] ?? null) ? $j['meta'] : [];
    $ok = $err === '' && $code >= 200 && $code < 300 && (!isset($meta['status']) || $meta['status'] === true);
    return ['http' => $code, 'ok' => $ok, 'data' => is_array($j) ? ($j['data'] ?? null) : null, 'meta' => $meta, 'raw' => $res, 'err' => $err];
}

// موجودی پنل (ریال)؛ خروجی [آرایه‌ی نتیجه, اعتبار|null]
function cn_sms_credit()
{
    $r = cn_edge('GET', '/api/payment/credit/mine', null, 15);
    $credit = ($r['ok'] && is_array($r['data']) && isset($r['data']['credit'])) ? (float)$r['data']['credit'] : null;
    return [$r, $credit];
}

// هزینه‌ی یک پیام (ریال) برای سرشماره‌ی تنظیم‌شده؛ خروجی [نتیجه, ['mci'=>,'other'=>,'parts'=>]|null]
function cn_sms_price($message)
{
    $r = cn_edge('POST', '/api/send/calculate-price', ['number' => cn_opt('sms_bulk_sender'), 'message' => $message], 15);
    $p = null;
    if ($r['ok'] && is_array($r['data'])) $p = ['mci' => (float)($r['data']['mci_price'] ?? 0), 'other' => (float)($r['data']['other_price'] ?? 0), 'parts' => (int)($r['data']['parts'] ?? 1)];
    return [$r, $p];
}

// برآورد هزینه‌ی ارسال یک متن به یک لیست موبایل (09...)؛ مبلغ‌ها ریال
function cn_sms_estimate(array $mobiles, $message)
{
    list($r, $p) = cn_sms_price($message);
    if (!$p) return [$r, null];
    $m = 0; foreach ($mobiles as $x) if (cn_is_mci($x)) $m++;
    $o = count($mobiles) - $m;
    return [$r, ['parts' => $p['parts'], 'mci_count' => $m, 'other_count' => $o, 'mci_price' => $p['mci'], 'other_price' => $p['other'],
                 'total' => $m * $p['mci'] + $o * $p['other']]];
}

// ارسال مستقیم؛ همه‌ی موبایل‌ها در دسته‌های 1000تایی. $utc = 'Y-m-d H:i:s' (UTC) یا null.
// خروجی: ['ok'=>تعداد دسته‌ی موفق, 'fail'=>..., 'ids'=>[...], 'sent'=>تعداد گیرنده‌ی پذیرفته‌شده, 'errors'=>[متن تفسیر], 'last'=>آخرین نتیجه]
function cn_sms_bulk_send(array $mobiles, $message, $utc = null)
{
    @set_time_limit(300);
    $out = ['ok' => 0, 'fail' => 0, 'ids' => [], 'sent' => 0, 'errors' => [], 'last' => null];
    foreach (array_chunk(array_values($mobiles), 1000) as $i => $chunk) {
        $body = ['sending_type' => 'webservice', 'from_number' => cn_opt('sms_bulk_sender'), 'message' => $message,
                 'params' => ['recipients' => array_map('cn_e164', $chunk)]];
        if ($utc) $body['send_time'] = $utc;
        $r = cn_edge('POST', '/api/send', $body, 60);
        $out['last'] = $r;
        if ($r['ok']) {
            $out['ok']++; $out['sent'] += count($chunk);
            foreach ((array)($r['data']['message_outbox_ids'] ?? []) as $id) $out['ids'][] = $id;
        } else {
            $out['fail']++;
            $out['errors'][] = 'دسته ' . ($i + 1) . ' (' . count($chunk) . ' شماره):' . "\n" . cn_explain_edge($r);
            if (in_array((int)$r['http'], [401, 403], true)) break;          // ادامه بی‌فایده است
        }
    }
    return $out;
}

/* ======================================================================
 *  پیام‌رسان‌ها (خروجی: [موفق؟, پیام خطا])
 * ====================================================================== */

function cn_send_rubika($text)
{
    $token = cn_opt('rubika_token'); $chat = cn_opt('rubika_chat');
    if ($token === '' || $chat === '') return [false, 'توکن یا چت‌آیدی خالی است'];
    list($code, $res, $err) = cn_http('https://botapi.rubika.ir/v3/' . rawurlencode($token) . '/sendMessage', ['Content-Type' => 'application/json'],
        json_encode(['chat_id' => $chat, 'text' => $text], JSON_UNESCAPED_UNICODE), 8);
    $j = json_decode($res, true);
    $ok = $code === 200 && (!is_array($j) || !isset($j['status']) || $j['status'] === 'OK');
    return [$ok, $ok ? '' : ($err ?: 'کد ' . $code . ' ' . mb_substr($res, 0, 150))];
}

function cn_send_bale($text)
{
    $token = cn_opt('bale_token'); $chat = cn_opt('bale_chat');
    if ($token === '' || $chat === '') return [false, 'توکن یا چت‌آیدی خالی است'];
    list($code, $res, $err) = cn_http('https://tapi.bale.ai/bot' . rawurlencode($token) . '/sendMessage', ['Content-Type' => 'application/x-www-form-urlencoded'],
        http_build_query(['chat_id' => $chat, 'text' => $text]), 8);
    $j = json_decode($res, true);
    $ok = is_array($j) && !empty($j['ok']);
    return [$ok, $ok ? '' : ($err ?: (is_array($j) && !empty($j['description']) ? $j['description'] : 'کد ' . $code))];
}

function cn_send_telegram($text)
{
    $token = cn_opt('telegram_token'); $chat = cn_opt('telegram_chat'); $topic = cn_opt('telegram_topic');
    if ($token === '' || $chat === '') return [false, 'توکن یا چت‌آیدی خالی است'];
    if (cn_opt('telegram_mode', 'direct') === 'worker') {
        $worker = cn_opt('telegram_worker_url');
        if ($worker === '') return [false, 'آدرس ورکر خالی است'];
        $h = ['X-Bot-Token' => $token, 'X-Chat-Id' => $chat, 'Content-Type' => 'application/json'];
        if ($topic !== '') $h['X-Topic-Id'] = $topic;
        list($code, $res, $err) = cn_http($worker, $h, json_encode(['message' => htmlspecialchars($text, ENT_NOQUOTES, 'UTF-8')], JSON_UNESCAPED_UNICODE), 8);
        $j = json_decode($res, true);
        $ok = is_array($j) && !empty($j['success']);
        return [$ok, $ok ? '' : ($err ?: (is_array($j) && !empty($j['error']) ? $j['error'] : 'کد ' . $code))];
    }
    $payload = ['chat_id' => $chat, 'text' => $text];
    if ($topic !== '') $payload['message_thread_id'] = (int)$topic;
    $tg_url = 'https://api.telegram.org/bot' . rawurlencode($token) . '/sendMessage';
    if (cn_opt('telegram_mode', 'direct') === 'proxy') {          // ورکر جامع (همان «پروکسی Cloudflare»؛ همان آدرس و SECRET هوش مصنوعی)
        $purl = cn_opt('ai_proxy_url'); $psec = cn_opt('ai_proxy_secret');
        if (!preg_match('#^https://#i', $purl) || $psec === '') return [false, 'آدرس/رمز پروکسی Cloudflare ذخیره نشده (تب «پروکسی Cloudflare»)'];
        list($code, $res, $err) = cn_http($purl, ['X-Target-URL' => $tg_url, 'X-Proxy-Secret' => $psec, 'Content-Type' => 'application/json'], json_encode($payload, JSON_UNESCAPED_UNICODE), 12);
        $j = json_decode($res, true);
        $ok = is_array($j) && !empty($j['ok']);
        if (!$ok && in_array(trim($res), ['Unauthorized', 'Target not allowed', 'Bad target'], true)) $err = 'ورکر رد کرد: ' . trim($res) . (trim($res) === 'Target not allowed' ? ' (کد ورکر قدیمی است؛ کد جدید را از تب «پروکسی Cloudflare» جایگزین کنید)' : '');
        return [$ok, $ok ? '' : ($err ?: (is_array($j) && !empty($j['description']) ? $j['description'] : 'کد ' . $code))];
    }
    list($code, $res, $err) = cn_http($tg_url, ['Content-Type' => 'application/json'],
        json_encode($payload, JSON_UNESCAPED_UNICODE), 8);
    $j = json_decode($res, true);
    $ok = is_array($j) && !empty($j['ok']);
    return [$ok, $ok ? '' : ($err ?: (is_array($j) && !empty($j['description']) ? $j['description'] : 'کد ' . $code))];
}

// دریافت آخرین پیام‌های ربات (برای پیدا کردن chat_id روبیکا/بله)
function cn_get_updates($messenger, $token)
{
    if ($messenger === 'rubika') {
        list($code, $res, $err) = cn_http('https://botapi.rubika.ir/v3/' . rawurlencode($token) . '/getUpdates', ['Content-Type' => 'application/json'], json_encode(['start_id' => null]), 10);
    } else {
        list($code, $res, $err) = cn_http('https://tapi.bale.ai/bot' . rawurlencode($token) . '/getUpdates', [], null, 10);
    }
    if ($err !== '') return 'خطا در اتصال: ' . $err;
    $j = json_decode($res, true);
    return is_array($j) ? json_encode($j, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) : $res;
}

/* ======================================================================
 *  هوش مصنوعی — ساختار «APIها» (مثل پنل ربات تلگرام)
 *
 *  • هر «API» یک اتصال است: نام ، نوع (OpenAI ، Claude ، Gemini ، DeepSeek ، Cloudflare ...) ، کلید ، (آدرس/Account ID) و چند «مدل».
 *  • ترتیب APIها = اولویت. داخل هر API هم ترتیب مدل‌ها = اولویت.
 *  • درخواست با پروفایل 'ai' به‌ترتیب (API۱ مدل۱ ، API۱ مدل۲ ، API۲ مدل۱ ، ...) امتحان می‌شود تا یکی جواب بدهد.
 *    اگر «جایگزینی خودکار» خاموش باشد فقط اولین API (با همه‌ی مدل‌هایش) امتحان می‌شود.
 *  • پروفایل = شناسه‌ی یک API: فقط مدل‌های همان API (مثلا چت‌بات که API مخصوص خودش را انتخاب کرده).
 *  • ذخیره: connector.ai_apis (JSON، به‌ترتیب اولویت). تنظیم‌های عمومی: ai_failover ، ai_enabled ، ai_assist ، ai_temp ، ai_max ،
 *    ai_proxy_url ، ai_proxy_secret. لیست آنلاین مدل‌ها: ai_<id>_models (کش).
 *  • نصب‌های قدیمی (کلید هر سرویس در ai_<سرویس>_* و Cloudflare در cf_*) یک‌بار خودکار به APIهای جدید منتقل می‌شوند (cn_apis_migrate)؛
 *    شناسه‌ی API منتقل‌شده همان نام قدیمی (openai ، cloudflare ...) می‌ماند تا تنظیم چت‌بات به‌هم نخورد.
 * ====================================================================== */

// id => [عنوان, نوع API (cloudflare|openai|anthropic), آدرس پایه‌ی پیش‌فرض, مدل پیشنهادی, راهنمای گرفتن کلید]
function cn_providers()
{
    return [
        'cloudflare' => ['Cloudflare Workers AI', 'cloudflare', 'https://api.cloudflare.com/client/v4', '@cf/meta/llama-3.3-70b-instruct-fp8-fast', 'داشبورد Cloudflare ← My Profile ← API Tokens (دسترسی Workers AI) + Account ID'],
        'openai'     => ['OpenAI (ChatGPT)', 'openai', 'https://api.openai.com/v1', 'gpt-4o-mini', 'platform.openai.com ← API keys'],
        'anthropic'  => ['Anthropic (Claude)', 'anthropic', 'https://api.anthropic.com', 'claude-sonnet-4-5', 'console.anthropic.com ← API Keys'],
        'deepseek'   => ['DeepSeek', 'openai', 'https://api.deepseek.com', 'deepseek-chat', 'platform.deepseek.com ← API keys'],
        'openrouter' => ['OpenRouter (صدها مدل)', 'openai', 'https://openrouter.ai/api/v1', 'openai/gpt-4o-mini', 'openrouter.ai ← Keys'],
        'gemini'     => ['Google Gemini', 'openai', 'https://generativelanguage.googleapis.com/v1beta/openai', 'gemini-2.0-flash', 'aistudio.google.com ← Get API key (از نقطه‌ی سازگار با OpenAI استفاده می‌شود)'],
        'groq'       => ['Groq', 'openai', 'https://api.groq.com/openai/v1', 'llama-3.3-70b-versatile', 'console.groq.com ← API Keys'],
        'cfworker'   => ['Cloudflare — ورکر شخصی', 'cloudflare', '', '@cf/meta/llama-3.3-70b-instruct-fp8-fast', 'از «ورکر جامع» در تب «پروکسی Cloudflare» استفاده کنید (با Binding به نام AI)؛ آدرس Worker را در Base URL و SECRET را در کلید بنویسید'],
        'custom'     => ['سرویس سازگار با OpenAI (سفارشی)', 'openai', '', '', 'هر سرویسی با /chat/completions (مثلا Together، Mistral، سرور لوکال)؛ آدرس پایه را بنویسید'],
    ];
}


// ---------- ذخیره و خواندن APIها ----------
function cn_apis_migrate()
{
    static $done = false;
    if ($done) return;
    $done = true;
    if ((string)setting('connector.apis_v3', '') === '1') return;
    cn_migrate(); cn_migrate_ai();
    $o = function ($k) { return trim((string)setting('connector.' . $k, '')); };
    $order = array_filter(array_map('trim', explode(',', $o('ai_order'))));
    $act = $o('ai_active');
    if ($act !== '') array_unshift($order, $act);
    foreach (array_keys(cn_providers()) as $id) $order[] = $id;
    $apis = []; $seen = [];
    foreach ($order as $id) {
        if (isset($seen[$id]) || !isset(cn_providers()[$id]) || $id === 'cfworker') continue;
        $seen[$id] = 1; $P = cn_providers()[$id];
        if ($id === 'cloudflare') {
            $worker = $o('cf_mode') === 'worker' && $o('cf_worker_url') !== '';
            if (!$worker && $o('cf_token') === '') continue;
            $a = ['id' => 'cloudflare', 'name' => $P[0], 'type' => $worker ? 'cfworker' : 'cloudflare', 'key' => $worker ? $o('cf_worker_secret') : $o('cf_token'),
                  'account' => $o('cf_account'), 'base' => $worker ? $o('cf_worker_url') : '', 'proxy' => $o('ai_cloudflare_proxy') === '1' ? 1 : 0, 'off' => $o('ai_cloudflare_off') === '1' ? 1 : 0,
                  'models' => $o('cf_model') !== '' ? [['m' => $o('cf_model')]] : []];
        } else {
            if ($o('ai_' . $id . '_key') === '') continue;
            $a = ['id' => $id, 'name' => $P[0], 'type' => $id, 'key' => $o('ai_' . $id . '_key'), 'account' => '', 'base' => $o('ai_' . $id . '_base'),
                  'proxy' => $o('ai_' . $id . '_proxy') === '1' ? 1 : 0, 'off' => $o('ai_' . $id . '_off') === '1' ? 1 : 0,
                  'models' => $o('ai_' . $id . '_model') !== '' ? [['m' => $o('ai_' . $id . '_model')]] : []];
        }
        $apis[] = $a;
    }
    save_setting('connector.ai_apis', json_encode($apis, JSON_UNESCAPED_UNICODE));
    save_setting('connector.apis_v3', '1');
}
function cn_apis()
{
    cn_apis_migrate();
    $j = json_decode((string)setting('connector.ai_apis', '[]'), true);
    return is_array($j) ? array_values($j) : [];
}
function cn_apis_save(array $list)
{
    cn_apis_migrate();
    save_setting('connector.ai_apis', json_encode(array_values($list), JSON_UNESCAPED_UNICODE));
}
function cn_api($id)
{
    foreach (cn_apis() as $a) if ((string)$a['id'] === (string)$id) return $a;
    return null;
}
// نام‌های قدیمی/ویژه: ai (و خالی) = زنجیره‌ی همه‌ی APIها ، cf = اولین API نوع Cloudflare ؛ شناسه‌ی ناشناس = ai
function cn_provider_id($p)
{
    $p = (string)$p;
    if ($p === '' || $p === 'ai') return 'ai';
    if (cn_api($p)) return $p;
    if ($p === 'cf') foreach (cn_apis() as $a) if (in_array($a['type'], ['cloudflare', 'cfworker'], true)) return $a['id'];
    return 'ai';
}
function cn_api_new_id()
{
    return 'a' . substr(md5(uniqid('', true)), 0, 8);
}
// فقط حروف/عدد ؛ کلید/آدرس بیرون از این به‌هم نمی‌ریزد
function cn_api_enabled($a)
{
    return empty($a['off']);
}
function cn_api_models($a, $only_on = true)
{
    $o = [];
    foreach ((array)($a['models'] ?? []) as $m) if (!$only_on || empty($m['off'])) $o[] = $m;
    return $o;
}

// ---------- پروکسی ----------
function cn_proxy_on($id)
{
    $a = cn_api($id);
    return $a && !empty($a['proxy']) && $a['type'] !== 'cfworker' && preg_match('#^https://#i', cn_opt('ai_proxy_url')) && cn_opt('ai_proxy_secret') !== '';
}
// ارسال درخواست (مستقیم یا از طریق ورکر پروکسی). پروکسی: همان درخواست + هدرهای X-Target-URL و X-Proxy-Secret
function cn_llm_send($id, $url, array $headers, $body, $timeout = 60, $method = null)
{
    if ($id !== null && cn_proxy_on($id)) {
        $headers['X-Target-URL'] = $url;
        $headers['X-Proxy-Secret'] = cn_opt('ai_proxy_secret');
        return cn_http(cn_opt('ai_proxy_url'), $headers, $body === null ? '' : $body, $timeout, $method ?: ($body === null ? 'GET' : 'POST'));
    }
    return cn_http($url, $headers, $body, $timeout, $method);
}

// پیکربندی اتصال یک API و یک مدل؛ خروجی [url, headers, model, خطا, نوع API, شناسه]
function cn_llm_conf($id, $model = null)
{
    $a = cn_api($id);
    if (!$a) return [null, [], '', 'API پیدا نشد (تنظیمات ← اتصال‌دهنده ← هوش مصنوعی).', 'openai', (string)$id];
    $P = cn_providers()[$a['type']] ?? cn_providers()['custom'];
    $kind = $P[1]; $id = (string)$a['id'];
    if ($model === null || $model === '') { $ms = cn_api_models($a); $model = $ms ? (string)$ms[0]['m'] : ''; }
    $key = (string)($a['key'] ?? '');
    if ($model === '') return [null, [], '', 'برای «' . $a['name'] . '» هنوز مدلی اضافه نشده است.', $kind, $id];
    if ($a['type'] === 'cloudflare') {
        $acc = (string)($a['account'] ?? '');
        if (!preg_match('/^[a-f0-9]{32}$/i', $acc)) return [null, [], $model, 'Account ID باید 32 نویسه‌ی هگز باشد.', $kind, $id];
        if ($key === '') return [null, [], $model, 'توکن API ذخیره نشده است.', $kind, $id];
        return [CN_CF_BASE . '/accounts/' . $acc . '/ai/v1/chat/completions', ['Authorization' => 'Bearer ' . $key, 'Content-Type' => 'application/json'], $model, '', $kind, $id];
    }
    $base = rtrim((string)($a['base'] ?? '') !== '' ? $a['base'] : $P[2], '/');
    if ($base === '') return [null, [], $model, 'آدرس پایه (Base URL) را وارد کنید.', $kind, $id];
    if (!preg_match('#^https://#i', $base) && !preg_match('#^http://(localhost|127\.0\.0\.1)(:\d+)?(/|$)#i', $base)) return [null, [], $model, 'آدرس باید با https:// شروع شود.', $kind, $id];
    if ($a['type'] === 'cfworker') return [$base, ['Authorization' => 'Bearer ' . $key, 'Content-Type' => 'application/json'], $model, '', $kind, $id];
    if ($key === '') return [null, [], $model, 'کلید API ذخیره نشده است.', $kind, $id];
    if ($kind === 'anthropic') return [$base . '/v1/messages', ['x-api-key' => $key, 'anthropic-version' => '2023-06-01', 'content-type' => 'application/json'], $model, '', $kind, $id];
    return [$base . '/chat/completions', ['Authorization' => 'Bearer ' . $key, 'Content-Type' => 'application/json'], $model, '', $kind, $id];
}

// ---------- وضعیت و آمادگی ----------
// ثبت نتیجه‌ی آخرین استفاده‌ی یک مدل (برای نمایش ✅/❌ در کارت API). موفقیتِ تکراری هر بار نوشته نمی‌شود.
function cn_api_note($id, $model, $ok, $err = '', $ms = 0)
{
    $list = cn_apis(); $ch = false;
    foreach ($list as $i => $a) {
        if ((string)$a['id'] !== (string)$id) continue;
        foreach ($a['models'] as $j => $m) {
            if ((string)$m['m'] !== (string)$model) continue;
            if ($ok && !empty($m['ok']) && empty($m['err']) && time() - (int)$m['ok'] < 600) return;
            $m['ms'] = (int)$ms;
            if ($ok) { $m['ok'] = time(); $m['err'] = ''; } else { $m['err'] = mb_substr(preg_replace('/\s+/u', ' ', (string)$err), 0, 220); $m['errat'] = time(); }
            $list[$i]['models'][$j] = $m; $ch = true; break 2;
        }
    }
    if ($ch) cn_apis_save($list);
}
// آیا اتصال یک API (یا زنجیره‌ی 'ai') آماده است؟
function cn_provider_ready($id)
{
    if ($id === 'ai' || $id === '' || $id === null) return (bool)cn_ai_pairs('ai');
    $id = cn_provider_id($id);
    if ($id === 'ai') return (bool)cn_ai_pairs('ai');
    $a = cn_api($id);
    if (!$a) return false;
    list($u, $h, $m, $e) = cn_llm_conf($id);
    return $e === '';
}
function cn_ai_failover_on()
{
    return cn_opt('ai_failover', '1') === '1';
}
function cn_ai_retry_rounds()
{
    return max(1, min(5, (int)cn_opt('ai_retry_rounds', '1')));
}
// زنجیره‌ی تلاش: [[apiId, model], ...] به‌ترتیب اولویت. $force_model: تست یک مدل مشخص (بدون توجه به روشن/خاموش بودن)
function cn_ai_pairs($profile, $force_model = null)
{
    $pairs = [];
    $apis = cn_apis();
    if ($profile !== 'ai') {
        $a = cn_api($profile);
        if (!$a) return [];
        foreach ($force_model !== null ? [['m' => $force_model]] : cn_api_models($a) as $m) {
            list($u, $h, $mm, $e) = cn_llm_conf($a['id'], $m['m']);
            if ($e === '') $pairs[] = [$a['id'], $m['m']];
        }
        return $pairs;
    }
    foreach ($apis as $a) {
        if (!cn_api_enabled($a)) continue;
        $before = count($pairs);
        foreach (cn_api_models($a) as $m) {
            list($u, $h, $mm, $e) = cn_llm_conf($a['id'], $m['m']);
            if ($e === '') $pairs[] = [$a['id'], $m['m']];
        }
        if (!cn_ai_failover_on() && count($pairs) > $before) break;           // جایگزینی خاموش: فقط اولین API آماده
    }
    return $pairs;
}

// ---------- گفتگو با مدل ----------
// برای هر پروفایل: 'ai' = زنجیره‌ی همه‌ی APIها ؛ شناسه‌ی API = مدل‌های همان API ؛ $opts['model'] = فقط همان مدل (تست)
function cn_llm_chat($profile, array $messages, array $tools = [], array $opts = [])
{
    $profile = cn_provider_id($profile);
    $force = isset($opts['model']) ? (string)$opts['model'] : null;
    $pairs = cn_ai_pairs($profile, $force);
    $exclude = array_map('strval', (array)($opts['exclude_providers'] ?? []));
    if ($exclude && $force === null) {
        $pairs = array_values(array_filter($pairs, function ($pr) use ($exclude) { return !in_array((string)$pr[0], $exclude, true); }));
    }
    if (!$pairs) {
        $a = $profile === 'ai' ? null : cn_api($profile);
        if ($a) { list($u, $h, $m, $e) = cn_llm_conf($a['id'], $force); return ['ok' => false, 'content' => '', 'tool_calls' => [], 'message' => null, 'error' => $e, 'provider' => $profile, 'tried' => []]; }
        return ['ok' => false, 'content' => '', 'tool_calls' => [], 'message' => null, 'error' => 'هیچ API آماده‌ای نیست. تنظیمات ← اتصال‌دهنده ← هوش مصنوعی: یک API با کلید و حداقل یک مدل اضافه و روشن کنید.', 'provider' => $profile, 'tried' => []];
    }
    $rounds = $force !== null ? 1 : max(1, min(5, (int)($opts['retry_rounds'] ?? cn_ai_retry_rounds())));
    $retry_ms = isset($opts['retry_delay_ms']) ? max(0, min(5000, (int)$opts['retry_delay_ms'])) : cn_llm_params($profile)['retry_delay_ms'];
    $errs = []; $r = null;
    for ($round = 1; $round <= $rounds; $round++) {
        if ($round > 1 && $retry_ms > 0) usleep($retry_ms * 1000);
        foreach ($pairs as $i => $pr) {
            $t0 = microtime(true);
            $r = cn_llm_chat_one($pr[0], $pr[1], $messages, $tools, $opts);
            cn_api_note($pr[0], $pr[1], $r['ok'], $r['error'], (int)((microtime(true) - $t0) * 1000));
            if ($r['ok']) {
                $r['model'] = $pr[1];
                $r['tried'] = $errs;
                $r['fallback'] = ($i > 0 || $round > 1);
                $r['round'] = $round;
                $r['rounds'] = $rounds;
                return $r;
            }
            $errs[] = [$pr[0], $pr[1], $r['error'], $round];
        }
    }
    $msg = [];
    foreach ($errs as $x) {
        $a = cn_api($x[0]);
        $rtag = $rounds > 1 ? ' [دور ' . (int)($x[3] ?? 1) . ']' : '';
        $msg[] = ($a ? $a['name'] : $x[0]) . ' / ' . $x[1] . $rtag . ': ' . mb_substr($x[2], 0, 140);
    }
    $r['error'] = count($errs) > 1
        ? ($rounds > 1 ? "همه‌ی APIها/مدل‌ها در {$rounds} دور بررسی جواب ندادند. " : 'همه‌ی API ها/مدل‌ها جواب ندادند. ') . implode(' | ', array_slice($msg, -8))
        : $errs[0][2];
    $r['tried'] = $errs; $r['fallback'] = count($errs) > 1; $r['rounds'] = $rounds;
    return $r;
}
// آماده‌سازی بدنه‌ی خام و هدرها برای یک درخواست مدل (قابل استفاده در تماس تکی و موازی curl_multi)
function cn_llm_prepare_request($id, $model, array $messages, array $tools = [], array $opts = [], $minimal = false)
{
    list($url, $headers, $model, $cerr, $kind, $pid) = cn_llm_conf($id, $model);
    if ($cerr !== '') return ['ok' => false, 'error' => $cerr, 'provider' => $pid];
    $a = cn_api($pid);
    $ptype = (string)($a['type'] ?? $kind);
    $temp    = isset($opts['temperature']) ? (float)$opts['temperature'] : 0.25;
    $max     = max(50, (int)($opts['max_tokens'] ?? 1400));
    $timeout = max(10, min(300, (int)($opts['timeout'] ?? 60)));
    $top_p   = isset($opts['top_p']) ? (float)$opts['top_p'] : null;
    $freq_p  = isset($opts['frequency_penalty']) ? (float)$opts['frequency_penalty'] : 0.0;
    $pres_p  = isset($opts['presence_penalty']) ? (float)$opts['presence_penalty'] : 0.0;
    $reason  = (string)($opts['reasoning_effort'] ?? 'auto');

    if ($kind === 'anthropic') {
        list($system, $am, $at) = cn_anthropic_convert($messages, $tools);
        $body = ['model' => $model, 'max_tokens' => $max, 'temperature' => min(1, max(0, $temp)), 'messages' => $am];
        if (!$minimal && $top_p !== null && $top_p > 0.05 && $top_p < 0.999) $body['top_p'] = round($top_p, 3);
        if ($system !== '') $body['system'] = $system;
        if ($at) { $body['tools'] = $at; $body['tool_choice'] = ['type' => 'auto']; }
    } else {
        $body = ['model' => $model, 'messages' => $messages, 'max_tokens' => $max];
        if (!$minimal) {
            $body['temperature'] = max(0, min(2, $temp));
            if ($top_p !== null && $top_p > 0.05 && $top_p < 0.999) $body['top_p'] = round($top_p, 3);
            if ($kind === 'openai') {
                if (abs($freq_p) >= 0.01) $body['frequency_penalty'] = round(max(-2, min(2, $freq_p)), 2);
                if (abs($pres_p) >= 0.01) $body['presence_penalty']  = round(max(-2, min(2, $pres_p)), 2);
                if (in_array($reason, ['low', 'medium', 'high'], true) && in_array($ptype, ['openai', 'openrouter', 'custom'], true)) {
                    $body['reasoning_effort'] = $reason;
                }
            }
        }
        if ($tools) { $body['tools'] = $tools; $body['tool_choice'] = 'auto'; }
    }

    $payload = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    if (!is_string($payload) || $payload === '') {
        return ['ok' => false, 'error' => 'درخواست برای مدل ساخته نشد (نویسه‌ی نامعتبر در پیام‌ها).', 'provider' => $pid];
    }

    $final_url = $url;
    $final_headers = $headers;
    if ($pid !== '' && cn_proxy_on($pid)) {
        $final_headers['X-Target-URL'] = $url;
        $final_headers['X-Proxy-Secret'] = cn_opt('ai_proxy_secret');
        $final_url = cn_opt('ai_proxy_url');
    }

    return [
        'ok'      => true,
        'url'     => $final_url,
        'headers' => $final_headers,
        'payload' => $payload,
        'timeout' => $timeout,
        'kind'    => $kind,
        'provider'=> $pid,
        'model'   => $model,
        'verify'  => cn_opt('ssl_verify', '1') !== '0',
    ];
}

// پارس پاسخ متنی/ابزاری مدل از JSON خام (مشترک در تماس تکی و موازی)
function cn_llm_parse_response($kind, $code, $res, $err, $pid)
{
    $fail = function ($e) use ($pid) { return ['ok' => false, 'content' => '', 'tool_calls' => [], 'message' => null, 'error' => $e, 'provider' => $pid]; };
    $j = json_decode((string)$res, true);
    if ($err !== '' || $code < 200 || $code >= 300 || !is_array($j)) return $fail(cn_llm_error($code, $res, $err, $pid));

    $content = ''; $calls = []; $reasoning = '';
    if ($kind === 'anthropic') {
        foreach ((array)($j['content'] ?? []) as $i => $blk) {
            if (($blk['type'] ?? '') === 'text') $content .= (string)$blk['text'];
            elseif (($blk['type'] ?? '') === 'tool_use') $calls[] = ['id' => (string)($blk['id'] ?? 'call_' . $i), 'name' => (string)$blk['name'], 'args' => (array)($blk['input'] ?? [])];
        }
    } elseif (isset($j['choices'][0]['message'])) {
        $m = $j['choices'][0]['message'];
        $content = is_string($m['content'] ?? null) ? $m['content'] : '';
        $reasoning = is_string($m['reasoning_content'] ?? null) ? $m['reasoning_content'] : '';
        foreach ((array)($m['tool_calls'] ?? []) as $i => $c) {
            $fn = $c['function'] ?? $c;
            $args = $fn['arguments'] ?? [];
            if (is_string($args)) { $d = json_decode($args, true); $args = is_array($d) ? $d : []; }
            if (!empty($fn['name'])) $calls[] = ['id' => (string)($c['id'] ?? 'call_' . $i), 'name' => (string)$fn['name'], 'args' => (array)$args];
        }
    } elseif (isset($j['result']) && is_array($j['result'])) {
        $r = $j['result'];
        $content = is_string($r['response'] ?? null) ? $r['response'] : '';
        foreach ((array)($r['tool_calls'] ?? []) as $i => $c) {
            $args = $c['arguments'] ?? [];
            if (is_string($args)) { $d = json_decode($args, true); $args = is_array($d) ? $d : []; }
            if (!empty($c['name'])) $calls[] = ['id' => 'call_' . $i . '_' . substr(md5(json_encode($c)), 0, 6), 'name' => (string)$c['name'], 'args' => (array)$args];
        }
    } else {
        return $fail('پاسخ مدل قابل فهم نبود: ' . mb_substr((string)$res, 0, 200));
    }
    $msg = ['role' => 'assistant', 'content' => $content];
    if ($reasoning !== '') $msg['reasoning_content'] = $reasoning;
    if ($calls) $msg['tool_calls'] = array_map(function ($c) { return ['id' => $c['id'], 'type' => 'function', 'function' => ['name' => $c['name'], 'arguments' => json_encode((object)$c['args'], JSON_UNESCAPED_UNICODE)]]; }, $calls);
    return ['ok' => true, 'content' => $content, 'tool_calls' => $calls, 'message' => $msg, 'error' => '', 'provider' => $pid];
}

// یک تماس با یک API و یک مدل مشخص (بدون جایگزینی)
function cn_llm_chat_one($id, $model, array $messages, array $tools = [], array $opts = [])
{
    $req = cn_llm_prepare_request($id, $model, $messages, $tools, $opts, false);
    if (!$req['ok']) return ['ok' => false, 'content' => '', 'tool_calls' => [], 'message' => null, 'error' => $req['error'], 'provider' => $req['provider']];

    $pid = $req['provider'];
    $kind = $req['kind'];
    $timeout = $req['timeout'];
    list($code, $res, $err) = cn_http($req['url'], $req['headers'], $req['payload'], $timeout, 'POST');

    // اگر سرویس‌دهنده به دلیل پارامترهای اختیاری خطای 400/422 داد، یک بار با بدنه‌ی پایه دوباره می‌فرستیم
    if ($err === '' && ($code === 400 || $code === 422) && preg_match('/unsupported|unknown|invalid|parameter|reasoning_effort|frequency_penalty|presence_penalty|top_p|temperature|max_tokens/i', (string)$res)) {
        $min_req = cn_llm_prepare_request($id, $model, $messages, $tools, $opts, true);
        if ($min_req['ok'] && $min_req['payload'] !== $req['payload']) {
            list($code, $res, $err) = cn_http($min_req['url'], $min_req['headers'], $min_req['payload'], $timeout, 'POST');
        }
    }

    return cn_llm_parse_response($kind, $code, $res, $err, $pid);
}

// تبدیل ویس/صدا به متن فارسی (برای میکروفن چت‌بات): پشتیبانی از Whisper، Gemini، OpenRouter و Cloudflare
function cn_llm_transcribe($profile, $audio_bytes, $mime = 'audio/webm', $ext = 'webm')
{
    $profile = cn_provider_id($profile);
    $pairs = cn_ai_pairs($profile);
    if (!$pairs) return ['ok' => false, 'text' => '', 'error' => 'هیچ API هوش مصنوعی فعالی تنظیم نشده است.'];

    $ext = preg_replace('/[^a-z0-9]/i', '', strtolower((string)$ext)) ?: 'webm';
    $mime = trim(preg_replace('/;.*$/', '', (string)$mime)) ?: 'audio/webm';
    $b64 = base64_encode((string)$audio_bytes);
    $prompt_stt = 'فایل صوتی پیوست را با دقت کامل به متن فارسی تایپ کن. فقط متن گفته‌شده را برگردان و هیچ توضیح یا علامت اضافه‌ای ننویس.';
    $errs = [];

    foreach ($pairs as $pr) {
        $a = cn_api($pr[0]);
        if (!$a) continue;
        $pid = (string)$a['id'];
        $ptype = (string)($a['type'] ?? 'custom');
        $key = (string)($a['key'] ?? '');
        $P = cn_providers()[$ptype] ?? cn_providers()['custom'];
        $base = rtrim((string)($a['base'] ?? '') !== '' ? $a['base'] : $P[2], '/');
        $m = (string)$pr[1];

        // ۱) Cloudflare Workers AI (@cf/openai/whisper)
        if ($ptype === 'cloudflare') {
            $acc = (string)($a['account'] ?? '');
            if ($acc !== '' && $key !== '') {
                $url = CN_CF_BASE . '/accounts/' . $acc . '/ai/run/@cf/openai/whisper';
                $pl = json_encode(['audio' => array_values(unpack('C*', (string)$audio_bytes))]);
                list($code, $res, $err) = cn_llm_send($pid, $url, ['Authorization' => 'Bearer ' . $key, 'Content-Type' => 'application/json'], $pl, 45, 'POST');
                $j = json_decode((string)$res, true);
                if ($err === '' && $code >= 200 && $code < 300 && !empty($j['result']['text'])) {
                    return ['ok' => true, 'text' => trim((string)$j['result']['text']), 'error' => ''];
                }
                $errs[] = $a['name'] . ': ' . mb_substr(cn_llm_error($code, $res, $err, $pid), 0, 90);
            }
            continue;
        }

        // ۲) Google Gemini (از نقطه بومی generateContent با inline_data که همه مدل‌های gemini پشتیبانی می‌کنند)
        if ($ptype === 'gemini' || stripos($base, 'generativelanguage.googleapis.com') !== false || stripos($m, 'gemini') !== false) {
            if ($ptype === 'gemini' || stripos($base, 'generativelanguage.googleapis.com') !== false) {
                $g_model = preg_replace('#^models/#', '', $m);
                $g_url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($g_model) . ':generateContent';
                $g_body = json_encode([
                    'contents' => [[
                        'parts' => [
                            ['text' => $prompt_stt],
                            ['inline_data' => ['mime_type' => $mime, 'data' => $b64]],
                        ],
                    ]],
                    'generationConfig' => ['temperature' => 0.1, 'maxOutputTokens' => 800],
                ], JSON_UNESCAPED_UNICODE);
                list($code, $res, $err) = cn_llm_send($pid, $g_url, ['x-goog-api-key' => $key, 'Content-Type' => 'application/json'], $g_body, 45, 'POST');
                $j = json_decode((string)$res, true);
                $txt = trim((string)($j['candidates'][0]['content']['parts'][0]['text'] ?? ''));
                if ($err === '' && $code >= 200 && $code < 300 && $txt !== '') {
                    return ['ok' => true, 'text' => $txt, 'error' => ''];
                }
            }
        }

        // ۳) سرویس‌های سازگار با OpenAI: اول /audio/transcriptions (Whisper) ، اگر نشد چندرسانه‌ای input_audio
        if ($P[1] === 'openai' && $base !== '' && $key !== '') {
            $stt_model = ($ptype === 'groq') ? 'whisper-large-v3-turbo' : (preg_match('/whisper|transcribe/i', $m) ? $m : 'whisper-1');
            $boundary = '----crmAudio' . md5(uniqid('', true));
            $mp = "--{$boundary}\r\n"
                . "Content-Disposition: form-data; name=\"model\"\r\n\r\n{$stt_model}\r\n"
                . "--{$boundary}\r\n"
                . "Content-Disposition: form-data; name=\"language\"\r\n\r\nfa\r\n"
                . "--{$boundary}\r\n"
                . "Content-Disposition: form-data; name=\"file\"; filename=\"voice.{$ext}\"\r\n"
                . "Content-Type: {$mime}\r\n\r\n"
                . $audio_bytes . "\r\n"
                . "--{$boundary}--\r\n";
            list($code, $res, $err) = cn_llm_send($pid, $base . '/audio/transcriptions', [
                'Authorization' => 'Bearer ' . $key,
                'Content-Type'  => 'multipart/form-data; boundary=' . $boundary,
            ], $mp, 45, 'POST');
            $j = json_decode((string)$res, true);
            if ($err === '' && $code >= 200 && $code < 300 && !empty($j['text'])) {
                return ['ok' => true, 'text' => trim((string)$j['text']), 'error' => ''];
            }

            // تلاش دوم: پیام چندرسانه‌ای input_audio (OpenRouter / مدل‌های صوتی چت)
            $fmt = in_array($ext, ['wav', 'mp3', 'ogg', 'webm', 'm4a', 'mp4', 'aac', 'flac'], true) ? $ext : 'webm';
            $c_body = json_encode([
                'model' => $m,
                'temperature' => 0.1,
                'max_tokens' => 800,
                'messages' => [[
                    'role' => 'user',
                    'content' => [
                        ['type' => 'text', 'text' => $prompt_stt],
                        ['type' => 'input_audio', 'input_audio' => ['data' => $b64, 'format' => $fmt]],
                    ],
                ]],
            ], JSON_UNESCAPED_UNICODE);
            list($c2, $r2, $e2) = cn_llm_send($pid, $base . '/chat/completions', [
                'Authorization' => 'Bearer ' . $key,
                'Content-Type'  => 'application/json',
            ], $c_body, 45, 'POST');
            $j2 = json_decode((string)$r2, true);
            $txt2 = trim((string)($j2['choices'][0]['message']['content'] ?? ''));
            if ($e2 === '' && $c2 >= 200 && $c2 < 300 && $txt2 !== '') {
                return ['ok' => true, 'text' => $txt2, 'error' => ''];
            }
            $errs[] = $a['name'] . ': ' . mb_substr(cn_llm_error($code, $res, $err, $pid), 0, 90);
        }
    }

    return [
        'ok' => false,
        'text' => '',
        'error' => 'تبدیل صدا به متن در سرویس فعال پشتیبانی نشد.' . ($errs ? ' (' . implode(' | ', array_slice($errs, 0, 2)) . ')' : ''),
    ];
}

// پیش‌فرض‌های هوشمند بر اساس نوع وظیفه (برای وقتی هر متغیر در حالت «خودکار/هوشمند» است)
function cn_llm_smart_presets($task = 'general')
{
    $presets = [
        'general'           => ['temperature' => 0.25, 'max_tokens' => 1400, 'top_p' => 0.92, 'frequency_penalty' => 0.00, 'presence_penalty' => 0.00, 'timeout' => 60, 'max_tools_rounds' => 6, 'retry_delay_ms' => 350, 'reasoning_effort' => 'auto'],
        'chatbot'           => ['temperature' => 0.20, 'max_tokens' => 1600, 'top_p' => 0.90, 'frequency_penalty' => 0.05, 'presence_penalty' => 0.00, 'timeout' => 55, 'max_tools_rounds' => 7, 'retry_delay_ms' => 350, 'reasoning_effort' => 'medium'],
        'assist'            => ['temperature' => 0.40, 'max_tokens' => 1600, 'top_p' => 0.92, 'frequency_penalty' => 0.10, 'presence_penalty' => 0.05, 'timeout' => 60, 'max_tools_rounds' => 2, 'retry_delay_ms' => 350, 'reasoning_effort' => 'low'],
        'filter'            => ['temperature' => 0.05, 'max_tokens' => 900,  'top_p' => 0.85, 'frequency_penalty' => 0.00, 'presence_penalty' => 0.00, 'timeout' => 45, 'max_tools_rounds' => 3, 'retry_delay_ms' => 300, 'reasoning_effort' => 'low'],
        'meeting_agent'     => ['temperature' => 0.55, 'max_tokens' => 1500, 'top_p' => 0.92, 'frequency_penalty' => 0.15, 'presence_penalty' => 0.15, 'timeout' => 75, 'max_tools_rounds' => 4, 'retry_delay_ms' => 400, 'reasoning_effort' => 'medium'],
        'meeting_moderator' => ['temperature' => 0.25, 'max_tokens' => 2400, 'top_p' => 0.90, 'frequency_penalty' => 0.10, 'presence_penalty' => 0.05, 'timeout' => 90, 'max_tools_rounds' => 4, 'retry_delay_ms' => 400, 'reasoning_effort' => 'high'],
        'meeting_memory'    => ['temperature' => 0.15, 'max_tokens' => 1400, 'top_p' => 0.85, 'frequency_penalty' => 0.05, 'presence_penalty' => 0.00, 'timeout' => 60, 'max_tools_rounds' => 3, 'retry_delay_ms' => 350, 'reasoning_effort' => 'medium'],
    ];
    return $presets[$task] ?? $presets['general'];
}

// آیا یک متغیر هوش مصنوعی در حالت «خودکار (هوشمند)» است؟
function cn_llm_is_auto($param)
{
    $v = cn_opt('ai_' . $param . '_mode', 'auto');
    return $v !== 'manual';
}

// پارامترهای نهایی (ترکیب حالت هوشمند بر اساس وظیفه + تنظیم دستی مدیر در تنظیمات عمومی هوش مصنوعی)
function cn_llm_params($profile = 'ai', $task = 'general')
{
    $smart = cn_llm_smart_presets($task);
    return [
        'temperature'       => cn_llm_is_auto('temp')         ? $smart['temperature']       : max(0.0, min(2.0, (float)cn_opt('ai_temp', (string)$smart['temperature']))),
        'max_tokens'        => cn_llm_is_auto('max')          ? $smart['max_tokens']        : max(50, min(16000, (int)cn_opt('ai_max', (string)$smart['max_tokens']))),
        'top_p'             => cn_llm_is_auto('top_p')        ? $smart['top_p']             : max(0.05, min(1.0, (float)cn_opt('ai_top_p', (string)$smart['top_p']))),
        'frequency_penalty' => cn_llm_is_auto('freq_penalty') ? $smart['frequency_penalty'] : max(-2.0, min(2.0, (float)cn_opt('ai_freq_penalty', (string)$smart['frequency_penalty']))),
        'presence_penalty'  => cn_llm_is_auto('pres_penalty') ? $smart['presence_penalty']  : max(-2.0, min(2.0, (float)cn_opt('ai_pres_penalty', (string)$smart['presence_penalty']))),
        'timeout'           => cn_llm_is_auto('timeout')      ? $smart['timeout']           : max(10, min(300, (int)cn_opt('ai_timeout', (string)$smart['timeout']))),
        'max_tools_rounds'  => cn_llm_is_auto('max_rounds')   ? $smart['max_tools_rounds']  : max(1, min(15, (int)cn_opt('ai_max_rounds', (string)$smart['max_tools_rounds']))),
        'retry_delay_ms'    => cn_llm_is_auto('retry_delay')  ? $smart['retry_delay_ms']    : max(0, min(5000, (int)cn_opt('ai_retry_delay', (string)$smart['retry_delay_ms']))),
        'reasoning_effort'  => cn_llm_is_auto('reasoning')    ? $smart['reasoning_effort']  : (in_array(cn_opt('ai_reasoning', 'auto'), ['auto', 'none', 'low', 'medium', 'high'], true) ? cn_opt('ai_reasoning', 'auto') : 'auto'),
    ];
}

// سرویس دستیار نگارش (دکمه‌ی ✨ در فرم‌ها): زنجیره‌ی APIها اگر آماده بود؛ '' = غیرفعال/ناآماده
function cn_assist_profile()
{
    if (cn_opt('ai_assist', '1') !== '1') return '';
    return cn_provider_ready('ai') ? 'ai' : '';
}

// استفاده‌ی عمومی (برای ماژول‌ها): list($ok, $text, $err) = cn_ai_complete('سوال', 'نقش سیستم');
function cn_ai_ready()
{
    return cn_opt('ai_enabled', '0') === '1' && cn_provider_ready('ai');
}
function cn_ai_complete($prompt, $system = '', array $opts = [])
{
    $m = [];
    if ($system !== '') $m[] = ['role' => 'system', 'content' => $system];
    $m[] = ['role' => 'user', 'content' => $prompt];
    $task = (string)($opts['task'] ?? 'general');
    unset($opts['task']);
    $r = cn_llm_chat('ai', $m, [], $opts + cn_llm_params('ai', $task));
    return [$r['ok'], $r['content'], $r['error']];
}

// ---------- لیست آنلاین مدل‌های هر API (کش‌شده در ai_<id>_models) ----------
// خروجی [مدل‌ها|null, خطا]؛ هر مدل ['id','desc','fc'] ؛ fc: true/false/null (پشتیبانی function calling؛ null = نامعلوم)
function cn_models_fetch($id)
{
    $a = cn_api($id);
    if (!$a) return [null, 'API پیدا نشد.'];
    $P = cn_providers()[$a['type']] ?? cn_providers()['custom'];
    $key = (string)($a['key'] ?? '');
    $out = [];
    if ($a['type'] === 'cloudflare') {
        $acc = (string)($a['account'] ?? '');
        if (!preg_match('/^[a-f0-9]{32}$/i', $acc) || $key === '') return [null, 'برای دریافت لیست مدل‌ها، Account ID و توکن API لازم است.'];
        $seen = [];
        for ($page = 1; $page <= 5; $page++) {
            $url = CN_CF_BASE . '/accounts/' . $acc . '/ai/models/search?' . http_build_query(['task' => 'Text Generation', 'per_page' => 100, 'page' => $page]);
            list($code, $res, $err) = cn_llm_send($a['id'], $url, ['Authorization' => 'Bearer ' . $key], null, 25, 'GET');
            $j = json_decode($res, true);
            if ($err !== '' || $code !== 200 || !is_array($j) || empty($j['success'])) return [null, cn_llm_error($code, $res, $err, $a['id'])];
            $items = (array)($j['result'] ?? []);
            foreach ($items as $it) {
                if (!is_array($it) || empty($it['name']) || isset($seen[$it['name']])) continue;
                $seen[$it['name']] = true; $fc = null;
                foreach ((array)($it['properties'] ?? []) as $pr) if (is_array($pr) && ($pr['property_id'] ?? '') === 'function_calling') $fc = in_array(strtolower((string)($pr['value'] ?? '')), ['true', '1', 'yes'], true);
                $out[] = ['id' => (string)$it['name'], 'desc' => mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($it['description'] ?? ''))), 0, 160), 'fc' => $fc];
            }
            if (count($items) < 100) break;
        }
    } else {
        $base = rtrim((string)($a['base'] ?? '') !== '' ? $a['base'] : $P[2], '/');
        if ($key === '' || $base === '' || $a['type'] === 'cfworker') return [null, $a['type'] === 'cfworker' ? 'ورکر شخصی لیست مدل ندارد؛ نام مدل را دستی بنویسید.' : 'اول کلید API (و برای سرویس سفارشی، آدرس پایه) را ذخیره کنید.'];
        $headers = $P[1] === 'anthropic' ? ['x-api-key' => $key, 'anthropic-version' => '2023-06-01'] : ['Authorization' => 'Bearer ' . $key];
        list($code, $res, $err) = cn_llm_send($a['id'], $base . ($P[1] === 'anthropic' ? '/v1/models?limit=100' : '/models'), $headers, null, 25, 'GET');
        $j = json_decode($res, true);
        if ($err !== '' || $code !== 200 || !is_array($j)) return [null, cn_llm_error($code, $res, $err, $a['id'])];
        foreach ((array)($j['data'] ?? $j['models'] ?? []) as $it) {
            if (!is_array($it)) continue;
            $mid = preg_replace('#^models/#', '', (string)($it['id'] ?? $it['name'] ?? ''));
            if ($mid === '') continue;
            $fc = null;
            if (isset($it['supported_parameters']) && is_array($it['supported_parameters'])) $fc = in_array('tools', $it['supported_parameters'], true);
            elseif ($a['type'] === 'anthropic') $fc = true;
            $desc = (string)($it['display_name'] ?? $it['name'] ?? '');
            if ($desc === $mid) $desc = '';
            $out[] = ['id' => $mid, 'desc' => mb_substr(trim($desc), 0, 120), 'fc' => $fc];
        }
        if ($a['type'] === 'openai') $out = array_values(array_filter($out, function ($m) { return preg_match('/^(gpt|o\d|chatgpt)/i', $m['id']) && !preg_match('/(embed|whisper|tts|dall|image|audio|realtime|moderation|transcribe)/i', $m['id']); }));
    }
    usort($out, function ($x, $y) { return [(int)($y['fc'] === true), $x['id']] <=> [(int)($x['fc'] === true), $y['id']]; });
    if (!$out) return [null, 'لیستی دریافت نشد (کلید/حساب را بررسی کنید).'];
    cn_set('ai_' . $a['id'] . '_models', json_encode($out, JSON_UNESCAPED_UNICODE));
    return [$out, ''];
}
function cn_models_cached($id)
{
    $j = json_decode(cn_opt('ai_' . $id . '_models', '[]'), true);
    return is_array($j) ? $j : [];
}


// پیام خطای خوانا از پاسخ سرویس (Cloudflare: errors[0].message ؛ OpenAI/Claude: error.message)
function cn_llm_error($code, $res, $err, $pid = '')
{
    if ($err !== '') {
        $extra = ($pid !== '' && $pid !== null && !cn_proxy_on($pid)) ? ' اگر سرور شما در ایران است و سرویس مسدود/فیلتر است، «پروکسی Cloudflare» را برای این سرویس روشن کنید.' : ' (مسیر پروکسی هم جواب نداد؛ آدرس Worker و رمز را در تب «پروکسی Cloudflare» تست کنید.)';
        return 'اتصال به سرویس هوش مصنوعی برقرار نشد — اینترنت/DNS/فایروال سرور، فیلتر بودن سرویس یا تمام شدن زمان انتظار. پیام فنی: ' . mb_substr($err, 0, 160) . '.' . $extra;
    }
    $j = json_decode($res, true);
    $msg = '';
    if (is_array($j)) {
        if (!empty($j['errors'][0]['message'])) $msg = (string)$j['errors'][0]['message'] . (isset($j['errors'][0]['code']) ? ' (کد ' . $j['errors'][0]['code'] . ')' : '');
        elseif (!empty($j['error']['message'])) $msg = (string)$j['error']['message'];
        elseif (!empty($j['error']) && is_string($j['error'])) $msg = $j['error'];
        elseif (!empty($j['message'])) $msg = (string)$j['message'];
    }
    if ($msg === '' && trim((string)$res) !== '') $msg = trim(preg_replace('/\s+/u', ' ', strip_tags((string)$res)));      // متن خام پاسخ سرویس برای عیب‌یابی
    $http = (int)$code;
    // جدول خطای مخصوص سرویس‌های هوش مصنوعی (جدا از خطاهای پنل پیامک ippanel)
    $ai_http = [
        400 => ['درخواست نامعتبر', 'ساختار پیام، پارامترها یا نام مدل برای این سرویس معتبر نیست.'],
        401 => ['عدم احراز هویت', 'کلید یا توکن API نامعتبر یا منقضی است.'],
        402 => ['نیاز به شارژ حساب', 'اعتبار/موجودی حساب این سرویس کافی نیست.'],
        403 => ['دسترسی ممنوع', 'کلید/توکن اجازه‌ی این کار را ندارد یا سرویس برای IP سرور محدود است (پروکسی Cloudflare را امتحان کنید).'],
        404 => ['پیدا نشد', 'آدرس API یا مدل پیدا نشد (نام مدل را از لیست آنلاین انتخاب کنید).'],
        422 => ['خطای اعتبارسنجی', 'یکی از پارامترها یا ورودی‌های ارسالی به مدل معتبر نیست.'],
        429 => ['محدودیت درخواست یا اتمام سهمیه', 'سهمیه یا سقف مجاز درخواست‌های این سرویس موقتاً پر شده است؛ سرویس/مدل دیگری را امتحان کنید یا کمی بعد دوباره تلاش کنید.'],
        500 => ['خطای سرور هوش مصنوعی', 'مشکل موقت از سمت سرویس‌دهنده‌ی هوش مصنوعی است.'],
        502 => ['درگاه هوش مصنوعی در دسترس نیست', 'سرور سرویس‌دهنده موقتاً پاسخ نمی‌دهد.'],
        503 => ['سرویس موقتاً شلوغ است', 'سرویس‌دهنده‌ی هوش مصنوعی موقتاً در دسترس نیست.'],
        504 => ['زمان پاسخ مدل تمام شد', 'مدل در زمان مجاز پاسخ نداد؛ دوباره تلاش کنید یا مدل سریع‌تری بگذارید.'],
    ];
    if (isset($ai_http[$http])) {
        list($title, $cause) = $ai_http[$http];
    } elseif ($http >= 500) {
        list($title, $cause) = $ai_http[500];
    } elseif ($http >= 400) {
        $title = 'خطای ' . $http; $cause = 'سرویس هوش مصنوعی درخواست را نپذیرفت.';
    } else {
        $title = 'کد ' . $http; $cause = 'پاسخ غیرمنتظره از سرویس هوش مصنوعی.';
    }
    $hint = '';
    if (($http === 401 || $http === 403) && $pid === 'cloudflare') {
        $hint = ' توکن باید دسترسی Account ← Workers AI ← Read داشته باشد.';
    }
    return 'کد ' . $http . ' (' . $title . ')' . ($msg !== '' ? ' — ' . mb_substr($msg, 0, 250) : '') . ' — ' . $cause . $hint;
}

// تبدیل پیام‌ها/ابزارهای فرمت OpenAI به فرمت Messages API شرکت Anthropic
function cn_anthropic_convert(array $messages, array $tools)
{
    $system = ''; $out = [];
    foreach ($messages as $m) {
        $role = $m['role'] ?? '';
        if ($role === 'system') { $system .= ($system !== '' ? "\n\n" : '') . (string)$m['content']; continue; }
        if ($role === 'tool') {
            $blk = ['type' => 'tool_result', 'tool_use_id' => (string)$m['tool_call_id'], 'content' => (string)$m['content']];
            $n = count($out);
            if ($n && $out[$n - 1]['role'] === 'user' && is_array($out[$n - 1]['content']) && ($out[$n - 1]['content'][0]['type'] ?? '') === 'tool_result') $out[$n - 1]['content'][] = $blk;   // نتیجه‌های پشت‌سرهم یک پیام
            else $out[] = ['role' => 'user', 'content' => [$blk]];
            continue;
        }
        if ($role === 'assistant') {
            $c = [];
            if (trim((string)($m['content'] ?? '')) !== '') $c[] = ['type' => 'text', 'text' => (string)$m['content']];
            foreach ((array)($m['tool_calls'] ?? []) as $tc) {
                $in = json_decode((string)($tc['function']['arguments'] ?? '{}'), true);
                $c[] = ['type' => 'tool_use', 'id' => (string)$tc['id'], 'name' => (string)$tc['function']['name'], 'input' => is_array($in) && $in ? $in : new stdClass()];
            }
            if (!$c) $c[] = ['type' => 'text', 'text' => '…'];
            $out[] = ['role' => 'assistant', 'content' => $c];
            continue;
        }
        $out[] = ['role' => 'user', 'content' => (string)($m['content'] ?? '')];
    }
    $t = [];
    foreach ($tools as $tool) {
        $f = $tool['function'] ?? $tool;
        $t[] = ['name' => $f['name'], 'description' => (string)($f['description'] ?? ''), 'input_schema' => $f['parameters'] ?? ['type' => 'object', 'properties' => new stdClass()]];
    }
    return [$system, $out, $t];
}

// کد «ورکر جامع» Cloudflare: یک کد ورکر برای همه‌ی اتصال‌های بیرونی (پروکسی OpenAI/Claude/Gemini/DeepSeek/...، Workers AI شخصی، تلگرام و پیام‌رسان‌ها)
function cn_proxy_worker_code()
{
    return <<<'JS'
// Cloudflare Worker یکپارچه برای CRM (یک ورکر برای همه چی):
// ۱) پروکسی امن هوش مصنوعی و پیام‌رسان‌ها (با هدرهای X-Target-URL و X-Proxy-Secret)
// ۲) اجرای مستقیم Workers AI (با هدر Authorization: Bearer <SECRET> و Binding به نام AI)
// ۳) سازگار با پیام‌رسان تلگرام (هدر X-Bot-Token یا X-Target-URL)
//
// تنظیمات در داشبورد Cloudflare Worker:
//   • Settings -> Variables and Secrets -> Add -> Secret با نام:  SECRET
//   • (اختیاری؛ فقط برای حالت «Cloudflare — ورکر شخصی»):
//     Settings -> Bindings -> Add -> Workers AI با نام متغیر:  AI

const ALLOWED = [
  // سرویس‌های هوش مصنوعی
  'api.openai.com', 'api.anthropic.com', 'api.deepseek.com', 'openrouter.ai',
  'generativelanguage.googleapis.com', 'api.groq.com', 'api.cloudflare.com',
  // پیام‌رسان‌ها
  'api.telegram.org', 'botapi.rubika.ir', 'tapi.bale.ai',
  // سرویس‌های جدید: دامنه‌ی مقصد را اینجا اضافه کنید
];

const json = (obj, status = 200) =>
  new Response(JSON.stringify(obj), {
    status,
    headers: { 'Content-Type': 'application/json; charset=utf-8' },
  });

export default {
  async fetch(request, env) {
    // 1) حالت قدیمی تلگرام (بدون X-Target-URL، با X-Bot-Token)
    if (request.headers.get('X-Bot-Token') && !request.headers.get('X-Target-URL')) {
      if (request.method !== 'POST') return new Response('POST only', { status: 405 });
      try {
        const botToken = request.headers.get('X-Bot-Token');
        const chatId = request.headers.get('X-Chat-Id');
        const topicId = request.headers.get('X-Topic-Id');
        const body = await request.json();
        if (!chatId || !body.message || !String(body.message).trim()) {
          return new Response('X-Chat-Id and message are required', { status: 400 });
        }
        const payload = { chat_id: chatId, text: body.message, parse_mode: 'HTML' };
        if (topicId) payload.message_thread_id = parseInt(topicId, 10);
        const r = await fetch(`https://api.telegram.org/bot${botToken}/sendMessage`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload),
        });
        const res = await r.json();
        return res.ok ? json({ success: true, result: res.result }) : json({ success: false, error: res.description }, 500);
      } catch (err) {
        return json({ success: false, error: err.message }, 500);
      }
    }

    // 2) حالت پروکسی جامع (X-Target-URL + X-Proxy-Secret)
    if (request.headers.get('X-Target-URL')) {
      if (request.method !== 'POST' && request.method !== 'GET') {
        return new Response('Method not allowed', { status: 405 });
      }
      if (!env.SECRET || request.headers.get('X-Proxy-Secret') !== env.SECRET) {
        return new Response('Unauthorized', { status: 401 });
      }
      let target;
      try {
        target = new URL(request.headers.get('X-Target-URL') || '');
      } catch (e) {
        return new Response('Bad target', { status: 400 });
      }
      if (target.protocol !== 'https:' || !ALLOWED.includes(target.hostname)) {
        return new Response('Target not allowed', { status: 403 });
      }

      const pass = ['authorization', 'x-api-key', 'anthropic-version', 'x-goog-api-key', 'content-type', 'accept', 'http-referer', 'x-title'];
      const headers = new Headers();
      for (const [k, v] of request.headers) {
        if (pass.includes(k.toLowerCase())) headers.set(k, v);
      }
      const init = { method: request.method, headers };
      if (request.method === 'POST') init.body = await request.arrayBuffer();
      const r = await fetch(target.toString(), init);
      return new Response(r.body, {
        status: r.status,
        headers: { 'Content-Type': r.headers.get('Content-Type') || 'application/json' },
      });
    }

    // 3) حالت Workers AI شخصی (Authorization: Bearer SECRET و بدون X-Target-URL)
    if (request.method === 'POST') {
      const auth = request.headers.get('Authorization') || '';
      if (!env.SECRET || auth !== 'Bearer ' + env.SECRET) {
        return new Response('Unauthorized', { status: 401 });
      }
      if (!env.AI || typeof env.AI.run !== 'function') {
        return json({ error: { message: 'Workers AI binding (AI) روی این Worker تنظیم نشده است.' } }, 500);
      }
      try {
        const body = await request.json();
        const model = body.model || '@cf/meta/llama-3.3-70b-instruct-fp8-fast';
        const input = {
          messages: body.messages || [],
          max_tokens: body.max_tokens || 1200,
          temperature: body.temperature ?? 0.2,
        };
        if (Array.isArray(body.tools) && body.tools.length) {
          input.tools = body.tools.map((t) => (t.function ? t.function : t));
        }
        const r = await env.AI.run(model, input);
        if (r && r.choices) return json(r);
        const calls = ((r && r.tool_calls) || []).map((c, i) => ({
          id: 'call_' + i,
          type: 'function',
          function: {
            name: c.name,
            arguments: typeof c.arguments === 'string' ? c.arguments : JSON.stringify(c.arguments || {}),
          },
        }));
        return json({
          choices: [
            {
              message: {
                role: 'assistant',
                content: (r && r.response) || '',
                tool_calls: calls.length ? calls : undefined,
              },
            },
          ],
        });
      } catch (e) {
        return json({ error: { message: String((e && e.message) || e) } }, 500);
      }
    }

    return new Response('CRM Unified Cloudflare Worker Ready', { status: 200 });
  },
};
JS;
}

function cn_worker_code() { return cn_proxy_worker_code(); }
function cn_cf_worker_code() { return cn_proxy_worker_code(); }

/* ======================================================================
 *  کمک‌ها برای صفحه‌ها
 * ====================================================================== */

// جدول راهنمای کدهای خطا (در تنظیمات اتصال‌دهنده و صفحه‌ی پیام انبوه)
function cn_help_html()
{
    $h = '<details><summary><b>راهنمای کدهای خطا و تفسیر آن‌ها</b></summary>';
    $h .= '<p class="hint">فهرست رسمی و کامل کدها در مستندات پنل نیست؛ این جدول از چیزی که مستندات Edge نشان می‌دهد ساخته شده. متن خودِ پنل هم همیشه کنار تفسیر نمایش داده می‌شود.</p>';
    $h .= '<h4>کدهای HTTP</h4><div class="wrap"><table><tr><th>کد</th><th>معنا</th><th>علت</th><th>راه‌حل</th></tr>';
    foreach (cn_http_table() as $c => $x) {
        $h .= '<tr><td dir="ltr">' . (int)$c . '</td><td>' . e($x[0]) . '</td><td>' . e($x[1]) . '</td><td>' . e($x[2]) . '</td></tr>';
    }
    $h .= '</table></div><h4>کدهای پیام پنل (message_code)</h4><div class="wrap"><table><tr><th>کد</th><th>معنا</th><th>توضیح</th></tr>';
    foreach (cn_code_table() as $c => $x) $h .= '<tr><td dir="ltr">' . e($c) . '</td><td>' . e($x[0]) . '</td><td>' . e($x[1]) . '</td></tr>';
    $h .= '</table></div><h4>وضعیت هر گیرنده در گزارش پنل</h4><div class="wrap"><table><tr><th>کد</th><th>معنا</th></tr>';
    foreach (cn_recipient_status_table() as $c => $x) $h .= '<tr><td>' . (int)$c . '</td><td>' . e($x) . '</td></tr>';
    $h .= '</table></div><h4>نکته‌های مستندات</h4><ul style="list-style:disc;margin-right:20px">'
        . '<li>متن پیام حداکثر 1400 نویسه یا 20 پارت است.</li>'
        . '<li>برای بیش از 1000 گیرنده در یک درخواست مشکل پیش می‌آید؛ سامانه خودکار دسته‌های 1000تایی می‌فرستد.</li>'
        . '<li>ارسال دو درخواست کاملا یکسان (گیرنده، فرستنده، متن) در کمتر از 40 ثانیه خطای 429 می‌دهد.</li>'
        . '<li>ارسال زمان‌بندی‌شده: حداقل 5 دقیقه بعد و حداکثر 3 ماه آینده؛ تعرفه در لحظه‌ی ارسال محاسبه می‌شود و ممکن است با برآورد فرق کند.</li>'
        . '<li>هزینه‌ها ریال‌اند و کلمه‌ی «لغو11» در محاسبه نمی‌آید.</li></ul></details>';
    return $h;
}
