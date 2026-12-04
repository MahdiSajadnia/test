<?php
/**
 * تنظیمات ← اتصال‌دهنده (فقط مدیر) — تنها جای تنظیم همه‌ی اتصال‌های بیرونی. چهار بخش:
 *   ct=ai          🤖 هوش مصنوعی: لیست «API»ها (مثل پنل ربات تلگرام) ؛ هر API چند مدل دارد ؛ ▲▼ اولویت ؛ جایگزینی خودکار ؛ تست هر مدل
 *   ct=sms         ✉️ پیامک: ۱) پترنی (نام‌کاربری/رمز)  ۲) مستقیم/انبوه (کلید API)
 *   ct=messengers  💬 پیام‌رسان‌ها: تلگرام ، روبیکا ، بله (هرکدام یک کارت: تنظیم + تست)
 *   ct=proxy       🌐 پروکسی Cloudflare (ورکر جامع برای سرویس‌های فیلتر/تحریم‌شده)
 * قالب هر کارت: عنوان + وضعیت ← فیلدها ← دکمه‌ها ← نتیجه (پیام یک‌بارمصرف بالای صفحه).
 * کلیدها: connector.* (inc/lib/connectors.php) ؛ رمزها هرگز در HTML نمایش داده نمی‌شوند (فقط «ذخیره شده است» یا چند نویسه‌ی ماسک‌شده).
 * هر عملیات POST → ریدایرکت (الگوی PRG).
 */
$tabs_ct = ['ai' => '🤖 هوش مصنوعی', 'sms' => '✉️ پیامک', 'messengers' => '💬 پیام‌رسان‌ها', 'proxy' => '🌐 پروکسی Cloudflare'];
$ct = (string)($_GET['ct'] ?? 'ai');
$legacy_ct = ['telegram' => 'messengers', 'rubika' => 'messengers', 'bale' => 'messengers', 'cf' => 'ai'];     // آدرس‌های قدیمی
if (isset($legacy_ct[$ct])) { header('Location: settings.php?tab=connectors&ct=' . $legacy_ct[$ct]); exit; }
if (!isset($tabs_ct[$ct])) $ct = 'ai';
$self = 'settings.php?tab=connectors&ct=' . $ct;

$flash = function ($type, $text, $to = null) use ($self) {
    $_SESSION['cn_flash'] = [$type, $text];
    header('Location: ' . ($to ?: $self));
    exit;
};
$in = function ($k, $max = 200) { return mb_substr(trim((string)($_POST[$k] ?? '')), 0, $max); };
$secret = function ($post, $key, $max = 300) use ($in) { $v = $in($post, $max); if ($v !== '') cn_set($key, $v); };
$fmt = function ($rial) { return number_format((float)$rial, 0, '.', ','); };
$ok_model = function ($m) { return (bool)preg_match('#^[@\w][\w@./:\-+]{1,149}$#u', $m); };

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = (string)($_POST['do'] ?? '');

    // ---------- مشترک ----------
    if ($do === 'ssl') {
        cn_set('ssl_verify', !empty($_POST['ssl_verify']) ? '1' : '0');
        log_action('تنظیم SSL اتصال‌دهنده', !empty($_POST['ssl_verify']) ? 'بررسی گواهی روشن' : 'بررسی گواهی خاموش');
        $flash('ok', 'ذخیره شد.');
    }

    // ---------- پیامک پترنی ----------
    if ($do === 'sms_pat_save') {
        cn_set('sms_pat_user', $in('user', 100));
        cn_set('sms_pat_sender', $in('sender', 50));
        $secret('pass', 'sms_pat_pass', 100);
        log_action('ذخیره اتصال پیامک پترنی', log_pairs(['نام‌کاربری' => $in('user', 100), 'سرشماره' => $in('sender', 50), 'رمز' => $in('pass', 100) !== '' ? 'تغییر کرد' : 'بدون تغییر']));
        $flash('ok', 'اطلاعات پیامک پترنی ذخیره شد.');
    }
    if ($do === 'sms_pat_test') {
        $mobile = cn_mobile($_POST['mobile'] ?? '');
        $code = $in('code', 50);
        $vars = [];
        foreach (explode("\n", str_replace("\r", '', (string)($_POST['vars'] ?? ''))) as $line) {
            if (strpos($line, '=') === false) continue;
            list($k, $v) = array_map('trim', explode('=', $line, 2));
            if (preg_match('/^\w{1,50}$/', $k)) $vars[$k] = $v;
        }
        if (!$mobile) $flash('error', 'شماره موبایل معتبر نیست. نمونه: 09121234567');
        if ($code === '') $flash('error', 'کد پترن را بنویسید.');
        if (!cn_sms_pattern_ready()) $flash('error', 'ابتدا نام‌کاربری، رمز و سرشماره‌ی پترنی را ذخیره کنید.');
        list($ok, $msg) = cn_sms_pattern($mobile, $code, $vars);
        log_action('تست پیامک پترنی', log_pairs(['به' => $mobile, 'کد پترن' => $code, 'متغیرها' => json_encode($vars, JSON_UNESCAPED_UNICODE), 'نتیجه' => $ok ? 'موفق' : 'ناموفق', 'پاسخ' => $msg]));
        $flash($ok ? 'ok' : 'error', ($ok ? 'پیامک پترنی ارسال شد.' : 'ارسال پترنی ناموفق بود.') . "\n" . $msg);
    }

    // ---------- پیامک مستقیم/انبوه ----------
    if ($do === 'sms_bulk_save') {
        $sender = preg_replace('/\s+/', '', $in('sender', 30));
        if ($sender !== '' && !preg_match('/^\+\d{4,20}$/', $sender)) $flash('error', 'سرشماره باید با فرمت E.164 باشد؛ با + شروع شود و بعد کد کشور بیاید. نمونه: +983000505');
        cn_set('sms_bulk_sender', $sender);
        $secret('key', 'sms_bulk_key', 400);
        log_action('ذخیره اتصال پیامک مستقیم/انبوه', log_pairs(['سرشماره' => $sender, 'کلید API' => $in('key', 400) !== '' ? 'تغییر کرد' : 'بدون تغییر']));
        $flash('ok', 'اطلاعات پیامک مستقیم/انبوه ذخیره شد.');
    }
    if ($do === 'sms_bulk_check') {
        list($r, $credit) = cn_sms_credit();
        log_action('تست اتصال پیامک انبوه', log_pairs(['نتیجه' => $r['ok'] ? 'موفق' : 'ناموفق', 'موجودی (ریال)' => $credit !== null ? $fmt($credit) : '']));
        if ($r['ok'] && $credit !== null) {
            $flash('ok', "اتصال برقرار است ✅\nموجودی پنل: " . $fmt($credit) . " ریال (" . $fmt($credit / 10) . " تومان)\n(طبق مستندات پنل، مبلغ‌ها ریال است.)");
        }
        $flash('error', "بررسی اتصال ناموفق بود.\n" . cn_explain_edge($r));
    }
    if ($do === 'sms_bulk_price') {
        $text = trim(str_replace("\r", '', (string)($_POST['text'] ?? '')));
        if ($text === '') $flash('error', 'متن پیام را بنویسید.');
        if (!cn_edge_ready()) $flash('error', 'ابتدا کلید API و سرشماره را ذخیره کنید.');
        list($r, $p) = cn_sms_price($text);
        if ($p) $flash('ok', "هزینه‌ی یک پیام با این متن:\nتعداد پارت: " . $p['parts'] . "\nهمراه اول: " . $fmt($p['mci']) . " ریال\nسایر اپراتورها: " . $fmt($p['other']) . " ریال");
        $flash('error', "محاسبه‌ی هزینه ناموفق بود.\n" . cn_explain_edge($r));
    }
    if ($do === 'sms_bulk_test') {
        $mobile = cn_mobile($_POST['mobile'] ?? '');
        $text = trim(str_replace("\r", '', (string)($_POST['text'] ?? '')));
        if (!$mobile) $flash('error', 'شماره موبایل معتبر نیست. نمونه: 09121234567');
        if ($text === '') $flash('error', 'متن پیام را بنویسید.');
        if (!cn_edge_ready()) $flash('error', 'ابتدا کلید API و سرشماره را ذخیره کنید.');
        $res = cn_sms_bulk_send([$mobile], $text);
        log_action('تست پیامک مستقیم', log_pairs(['به' => $mobile, 'متن' => $text, 'نتیجه' => $res['ok'] ? 'موفق' : 'ناموفق', 'شناسه ارسال' => implode('،', $res['ids']), 'خطا' => $res['errors'] ? $res['errors'][0] : '']));
        if ($res['ok']) $flash('ok', "پیامک مستقیم به پنل تحویل داده شد ✅\nشناسه ارسال: " . implode('، ', $res['ids']));
        $flash('error', "ارسال مستقیم ناموفق بود.\n" . implode("\n", $res['errors']));
    }

    // ---------- پیام‌رسان‌ها ----------
    foreach (['telegram' => 'تلگرام', 'rubika' => 'روبیکا', 'bale' => 'بله'] as $net => $netfa) {
        if ($do === $net . '_save') {
            $secret('token', $net . '_token');
            cn_set($net . '_chat', $in('chat', 100));
            if ($net === 'telegram') {
                $worker = $in('worker', 300);
                if ($worker !== '' && !preg_match('#^https?://#i', $worker)) $flash('error', 'آدرس ورکر باید با http:// یا https:// شروع شود.');
                cn_set('telegram_mode', in_array($_POST['mode'] ?? '', ['worker', 'proxy'], true) ? $_POST['mode'] : 'direct');
                cn_set('telegram_topic', $in('topic', 30));
                cn_set('telegram_worker_url', $worker);
            }
            log_action('ذخیره اتصال ' . $netfa, log_pairs(['چت‌آیدی' => $in('chat', 100), 'توکن' => $in('token') !== '' ? 'تغییر کرد' : 'بدون تغییر']));
            $flash('ok', 'اطلاعات ' . $netfa . ' ذخیره شد.');
        }
        if ($do === $net . '_test') {
            $text = trim(str_replace("\r", '', (string)($_POST['text'] ?? '')));
            if ($text === '') $text = '🔔 پیام آزمایشی از CRM';
            $fn = 'cn_send_' . $net;
            list($ok, $err) = $fn($text);
            log_action('تست ' . $netfa, log_pairs(['نتیجه' => $ok ? 'موفق' : 'ناموفق', 'خطا' => $err]));
            $flash($ok ? 'ok' : 'error', $ok ? 'پیام آزمایشی به ' . $netfa . ' ارسال شد ✅' : 'ارسال به ' . $netfa . ' ناموفق بود: ' . $err);
        }
    }
    if ($do === 'finder') {
        $mes = ($_POST['net'] ?? '') === 'bale' ? 'bale' : 'rubika';
        $tok = $in('bot_token', 300);
        if ($tok === '') $tok = cn_opt($mes . '_token');
        if ($tok === '') $flash('error', 'توکن ربات را بنویسید (یا اول ذخیره کنید).');
        $_SESSION['cn_finder'] = cn_get_updates($mes, $tok);
        $flash('ok', 'خروجی API در پایین صفحه آمده است. شناسه چت معمولا در کلید chat_id است.');
    }


    // ---------- هوش مصنوعی: APIها ----------
    $aid = (string)($_POST['id'] ?? '');
    $apis = cn_apis();
    $idx = null;
    foreach ($apis as $i => $a) if ((string)$a['id'] === $aid) $idx = $i;
    $ai_url = 'settings.php?tab=connectors&ct=ai';
    $mname = trim((string)($_POST['m'] ?? ''));
    $midx = null;
    if ($idx !== null) foreach ($apis[$idx]['models'] as $j => $m) if ((string)$m['m'] === $mname) $midx = $j;
    $swap = function (array &$arr, $i, $dir) { $j = $dir === 'up' ? $i - 1 : $i + 1; if ($j < 0 || $j >= count($arr)) return; $t = $arr[$i]; $arr[$i] = $arr[$j]; $arr[$j] = $t; };

    if ($do === 'api_save') {
        $type = (string)($_POST['type'] ?? 'openai');
        if (!isset(cn_providers()[$type])) $flash('error', 'نوع API نامعتبر است.', $ai_url);
        $P = cn_providers()[$type];
        $name = $in('name', 60); if ($name === '') $name = $P[0];
        $key = $in('key', 400); $acc = strtolower($in('account', 64)); $base = rtrim($in('base', 300), '/');
        if ($type === 'cloudflare' && $acc !== '' && !preg_match('/^[a-f0-9]{32}$/', $acc)) $flash('error', 'Account ID باید 32 نویسه‌ی هگز (0-9 و a-f) باشد؛ از داشبورد Cloudflare کپی کنید.', $ai_url . '&edit=' . ($aid !== '' ? $aid : 'new'));
        if ($base !== '' && !preg_match('#^https://#i', $base) && !preg_match('#^http://(localhost|127\.0\.0\.1)(:\d+)?(/|$)#i', $base)) $flash('error', 'آدرس (Base URL) باید با https:// شروع شود.', $ai_url . '&edit=' . ($aid !== '' ? $aid : 'new'));
        if (in_array($type, ['custom', 'cfworker'], true) && $base === '') $flash('error', 'برای این نوع، آدرس (Base URL) لازم است.', $ai_url . '&edit=' . ($aid !== '' ? $aid : 'new'));
        $first = $in('model', 150);
        if ($first !== '' && !$ok_model($first)) $flash('error', 'نام مدل نامعتبر است. نمونه: gpt-4o-mini', $ai_url . '&edit=' . ($aid !== '' ? $aid : 'new'));
        $proxy = !empty($_POST['proxy']) ? 1 : 0;
        if ($idx === null) {
            if ($key === '') $flash('error', 'کلید API را وارد کنید.', $ai_url . '&edit=new');
            $apis[] = ['id' => cn_api_new_id(), 'name' => $name, 'type' => $type, 'key' => $key, 'account' => $acc, 'base' => $base, 'proxy' => $proxy, 'off' => 0,
                       'models' => $first !== '' ? [['m' => $first]] : ($P[3] !== '' ? [['m' => $P[3]]] : [])];
            log_action('افزودن API هوش مصنوعی', log_pairs(['نام' => $name, 'نوع' => $P[0]]));
            cn_apis_save($apis);
            $flash('ok', 'API «' . $name . '» اضافه شد. حالا «تست» بزنید یا مدل‌های بیشتری اضافه کنید.', $ai_url);
        }
        $apis[$idx]['name'] = $name; $apis[$idx]['type'] = $type; $apis[$idx]['account'] = $acc; $apis[$idx]['base'] = $base; $apis[$idx]['proxy'] = $proxy;
        if ($key !== '') $apis[$idx]['key'] = $key;
        if ($first !== '' && !in_array($first, array_column($apis[$idx]['models'], 'm'), true)) $apis[$idx]['models'][] = ['m' => $first];
        cn_apis_save($apis);
        log_action('ویرایش API هوش مصنوعی', log_pairs(['نام' => $name, 'کلید' => $key !== '' ? 'تغییر کرد' : 'بدون تغییر']));
        $flash('ok', 'ذخیره شد.', $ai_url);
    }
    if ($idx !== null && $do === 'api_move') { $swap($apis, $idx, ($_POST['dir'] ?? '') === 'up' ? 'up' : 'down'); cn_apis_save($apis); $flash('ok', 'ترتیب اولویت ذخیره شد.', $ai_url); }
    if ($idx !== null && $do === 'api_toggle') { $apis[$idx]['off'] = empty($apis[$idx]['off']) ? 1 : 0; cn_apis_save($apis); log_action('تغییر وضعیت API هوش مصنوعی', $apis[$idx]['name'] . ': ' . ($apis[$idx]['off'] ? 'غیرفعال' : 'فعال')); $flash('ok', 'ذخیره شد.', $ai_url); }
    if ($idx !== null && $do === 'api_del') { $nm = $apis[$idx]['name']; array_splice($apis, $idx, 1); cn_apis_save($apis); log_action('حذف API هوش مصنوعی', $nm); $flash('ok', 'API «' . $nm . '» حذف شد.', $ai_url); }

    // ---------- مدل‌های هر API ----------
    if ($idx !== null && $do === 'model_add') {
        $names = preg_split('/[\s,،]+/u', (string)($_POST['models'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        $add = 0; $bad = [];
        foreach ($names as $n) {
            $n = mb_substr(trim($n), 0, 150);
            if (!$ok_model($n)) { $bad[] = $n; continue; }
            if (in_array($n, array_column($apis[$idx]['models'], 'm'), true)) continue;
            $apis[$idx]['models'][] = ['m' => $n]; $add++;
        }
        cn_apis_save($apis);
        $flash($add ? 'ok' : 'error', $add ? $add . ' مدل اضافه شد.' . ($bad ? ' (نامعتبر: ' . implode('، ', $bad) . ')' : '') : 'مدل جدیدی اضافه نشد (خالی، تکراری یا نامعتبر).', $ai_url);
    }
    if ($idx !== null && $midx !== null && $do === 'model_move') { $swap($apis[$idx]['models'], $midx, ($_POST['dir'] ?? '') === 'up' ? 'up' : 'down'); cn_apis_save($apis); $flash('ok', 'ترتیب مدل‌ها ذخیره شد.', $ai_url); }
    if ($idx !== null && $midx !== null && $do === 'model_toggle') { $apis[$idx]['models'][$midx]['off'] = empty($apis[$idx]['models'][$midx]['off']) ? 1 : 0; cn_apis_save($apis); $flash('ok', 'ذخیره شد.', $ai_url); }
    if ($idx !== null && $midx !== null && $do === 'model_del') { array_splice($apis[$idx]['models'], $midx, 1); cn_apis_save($apis); $flash('ok', 'مدل حذف شد.', $ai_url); }
    if ($idx !== null && $midx !== null && $do === 'model_test') {
        $t0 = microtime(true);
        $r = cn_llm_chat($aid, [['role' => 'user', 'content' => 'با یک جمله‌ی کوتاه فارسی بگو آماده‌ای.']], [], ['model' => $mname, 'max_tokens' => 120, 'timeout' => 40]);
        log_action('تست مدل هوش مصنوعی', log_pairs(['API' => $apis[$idx]['name'], 'مدل' => $mname, 'نتیجه' => $r['ok'] ? 'موفق' : 'ناموفق', 'خطا' => $r['error']]));
        $flash($r['ok'] ? 'ok' : 'error', $r['ok'] ? "✅ «" . $mname . "» کار می‌کند (" . (int)((microtime(true) - $t0) * 1000) . " میلی‌ثانیه)\nپاسخ: " . $r['content'] : "❌ «" . $mname . "» جواب نداد.\n" . $r['error'], $ai_url);
    }
    if ($idx !== null && $midx !== null && $do === 'model_tools') {
        $tools = [['type' => 'function', 'function' => ['name' => 'get_server_time', 'description' => 'ساعت و تاریخ فعلی سرور را برمی‌گرداند', 'parameters' => ['type' => 'object', 'properties' => ['timezone' => ['type' => 'string', 'description' => 'مثلا Asia/Tehran']], 'required' => ['timezone']]]]];
        $r = cn_llm_chat($aid, [['role' => 'user', 'content' => 'ساعت الان در تهران چند است؟ حتما از ابزار استفاده کن.']], $tools, ['model' => $mname, 'max_tokens' => 200, 'timeout' => 40]);
        log_action('تست function calling', log_pairs(['API' => $apis[$idx]['name'], 'مدل' => $mname, 'نتیجه' => ($r['ok'] && $r['tool_calls']) ? 'ابزار صدا زده شد' : 'ابزار صدا زده نشد', 'خطا' => $r['error']]));
        if (!$r['ok']) $flash('error', "تست ناموفق بود.\n" . $r['error'], $ai_url);
        if ($r['tool_calls']) $flash('ok', "✅ مدل ابزار را درست صدا زد (" . $r['tool_calls'][0]['name'] . "). برای ایجنت چت‌بات مناسب است.", $ai_url);
        $flash('error', "مدل ابزار را صدا نزد و فقط متن داد. برای ایجنت چت‌بات مدل دیگری (دارای function calling) انتخاب کنید.\nپاسخ: " . mb_substr($r['content'], 0, 200), $ai_url);
    }
    if ($idx !== null && $do === 'api_testall') {
        $lines = []; $okn = 0;
        foreach ($apis[$idx]['models'] as $m) {
            $t0 = microtime(true);
            $r = cn_llm_chat($aid, [['role' => 'user', 'content' => 'فقط بگو: آماده']], [], ['model' => $m['m'], 'max_tokens' => 60, 'timeout' => 30]);
            $lines[] = ($r['ok'] ? '✅ ' : '❌ ') . $m['m'] . ($r['ok'] ? ' (' . (int)((microtime(true) - $t0) * 1000) . 'ms)' : ' — ' . mb_substr($r['error'], 0, 140));
            if ($r['ok']) $okn++;
        }
        if (!$lines) $flash('error', 'این API هنوز مدلی ندارد.', $ai_url);
        $flash($okn ? 'ok' : 'error', 'نتیجه‌ی تست «' . $apis[$idx]['name'] . '»: ' . $okn . ' از ' . count($lines) . " مدل جواب داد.\n" . implode("\n", $lines), $ai_url);
    }
    if ($idx !== null && $do === 'api_fetch') {
        list($list, $e) = cn_models_fetch($aid);
        log_action('دریافت لیست مدل‌ها', $apis[$idx]['name'] . ': ' . ($list ? count($list) . ' مدل' : 'ناموفق: ' . $e));
        if ($list) { $nfc = count(array_filter($list, function ($x) { return $x['fc'] === true; })); $flash('ok', count($list) . ' مدل دریافت شد' . ($nfc ? ' (' . $nfc . ' مدل با function calling؛ برای ایجنت چت‌بات از همین‌ها انتخاب کنید)' : '') . '. حالا در کادر «افزودن مدل» با تایپ، پیشنهاد می‌شوند.', $ai_url); }
        $flash('error', "دریافت لیست مدل‌ها ناموفق بود.\n" . $e, $ai_url);
    }

    // ---------- زنجیره و تنظیمات عمومی ----------
    if ($do === 'failover_save') {
        cn_set('ai_failover', !empty($_POST['failover']) ? '1' : '0');
        $flash('ok', !empty($_POST['failover']) ? 'جایگزینی خودکار روشن شد: اگر API اول خطا داد، API بعدی امتحان می‌شود.' : 'جایگزینی خودکار خاموش شد: فقط اولین API (با مدل‌هایش) استفاده می‌شود.', $ai_url);
    }
    if ($do === 'retry_rounds_save') {
        $rr = max(1, min(5, (int)fa_to_en($_POST['retry_rounds'] ?? '1')));
        cn_set('ai_retry_rounds', (string)$rr);
        log_action('تنظیم تعداد دور بررسی هوش مصنوعی', $rr . ' دور');
        $flash('ok', $rr === 1 ? 'تعداد دور بررسی لیست روی ۱ دور (بدون تکرار) تنظیم شد.' : "تعداد دور بررسی لیست روی {$rr} دور تنظیم شد: اگر یک دور همه خطا بدهند، لیست مجدداً بررسی می‌شود.", $ai_url);
    }
    if ($do === 'chain_test') {
        $r = cn_llm_chat('ai', [['role' => 'user', 'content' => 'با یک جمله‌ی کوتاه فارسی بگو آماده‌ای.']], [], ['max_tokens' => 120, 'timeout' => 40]);
        $lines = [];
        $rounds_total = (int)($r['rounds'] ?? 1);
        foreach ((array)($r['tried'] ?? []) as $x) {
            $a = cn_api($x[0]);
            $rt = $rounds_total > 1 && isset($x[3]) ? ' [دور ' . (int)$x[3] . ']' : '';
            $lines[] = '❌ ' . ($a ? $a['name'] : $x[0]) . ' / ' . $x[1] . $rt . ' — ' . mb_substr($x[2], 0, 140);
        }
        $who = $r['ok'] ? ((cn_api($r['provider'])['name'] ?? $r['provider']) . ' / ' . ($r['model'] ?? '')) : '';
        $rinfo = ($r['ok'] && (int)($r['round'] ?? 1) > 1) ? ' [دور ' . (int)$r['round'] . ']' : '';
        log_action('تست زنجیره‌ی هوش مصنوعی', log_pairs(['نتیجه' => $r['ok'] ? 'موفق: ' . $who . $rinfo : 'ناموفق']));
        if ($r['ok']) $flash('ok', "✅ زنجیره کار می‌کند. پاسخ‌دهنده: " . $who . $rinfo . (!empty($r['fallback']) ? ' (جایگزین؛ موارد قبلی خطا دادند)' : '') . "\nپاسخ: " . $r['content'] . ($lines ? "\n\nخطاهای قبلی:\n" . implode("\n", $lines) : ''), $ai_url);
        $flash('error', "هیچ‌کدام جواب ندادند.\n" . ($lines ? implode("\n", $lines) : $r['error']), $ai_url);
    }
    if ($do === 'ai_global_save') {
        $num = function ($key, $def, $min, $max, $float = true) {
            $raw = str_replace(',', '.', fa_to_en((string)($_POST[$key] ?? $def)));
            $v = $float ? (float)$raw : (int)$raw;
            return (string)max($min, min($max, $v));
        };
        $mode = function ($key) { return (($_POST[$key] ?? '') === 'auto') ? 'auto' : 'manual'; };

        cn_set('ai_enabled', !empty($_POST['enabled']) ? '1' : '0');
        cn_set('ai_assist', !empty($_POST['assist']) ? '1' : '0');

        cn_set('ai_temp_mode', $mode('temp_mode'));
        cn_set('ai_temp', $num('temp', '0.25', 0, 2, true));

        cn_set('ai_max_mode', $mode('max_mode'));
        cn_set('ai_max', $num('max', '1400', 50, 16000, false));

        cn_set('ai_top_p_mode', $mode('top_p_mode'));
        cn_set('ai_top_p', $num('top_p', '0.92', 0.05, 1, true));

        cn_set('ai_freq_penalty_mode', $mode('freq_penalty_mode'));
        cn_set('ai_freq_penalty', $num('freq_penalty', '0', -2, 2, true));

        cn_set('ai_pres_penalty_mode', $mode('pres_penalty_mode'));
        cn_set('ai_pres_penalty', $num('pres_penalty', '0', -2, 2, true));

        cn_set('ai_timeout_mode', $mode('timeout_mode'));
        cn_set('ai_timeout', $num('timeout', '60', 10, 300, false));

        cn_set('ai_max_rounds_mode', $mode('max_rounds_mode'));
        cn_set('ai_max_rounds', $num('max_rounds', '6', 1, 15, false));

        cn_set('ai_retry_delay_mode', $mode('retry_delay_mode'));
        cn_set('ai_retry_delay', $num('retry_delay', '350', 0, 5000, false));

        cn_set('ai_reasoning_mode', $mode('reasoning_mode'));
        $re = (string)($_POST['reasoning'] ?? 'auto');
        cn_set('ai_reasoning', in_array($re, ['auto', 'none', 'low', 'medium', 'high'], true) ? $re : 'auto');

        if (isset($_POST['retry_rounds'])) {
            cn_set('ai_retry_rounds', (string)max(1, min(5, (int)fa_to_en($_POST['retry_rounds']))));
        }
        log_action('ذخیره تنظیمات عمومی هوش مصنوعی', log_pairs([
            'فعال' => !empty($_POST['enabled']) ? 'بله' : 'خیر',
            'دستیار نگارش' => !empty($_POST['assist']) ? 'بله' : 'خیر',
            'دما' => cn_llm_is_auto('temp') ? 'هوشمند' : cn_opt('ai_temp'),
            'حداکثر توکن' => cn_llm_is_auto('max') ? 'هوشمند' : cn_opt('ai_max'),
            'دور بررسی' => cn_ai_retry_rounds(),
        ]));
        $flash('ok', 'تنظیمات عمومی هوش مصنوعی ذخیره شد.', $ai_url);
    }

    // ---------- پروکسی Cloudflare ----------
    if ($do === 'proxy_save') {
        $u = $in('url', 300);
        if ($u !== '' && !preg_match('#^https://#i', $u)) $flash('error', 'آدرس پروکسی باید با https:// شروع شود.');
        cn_set('ai_proxy_url', rtrim($u, '/'));
        $secret('secret', 'ai_proxy_secret', 200);
        log_action('ذخیره پروکسی Cloudflare', log_pairs(['آدرس' => $u, 'رمز' => $in('secret', 200) !== '' ? 'تغییر کرد' : 'بدون تغییر']));
        $flash('ok', 'تنظیمات پروکسی ذخیره شد.');
    }
    if ($do === 'proxy_test') {
        $tid = (($_POST['target'] ?? '') === 'telegram' || isset(cn_providers()[$_POST['target'] ?? ''])) ? $_POST['target'] : 'openai';
        $T = $tid === 'telegram' ? ['تلگرام', 'telegram', 'https://api.telegram.org'] : cn_providers()[$tid];
        $base = $tid === 'telegram' ? 'https://api.telegram.org' : rtrim($T[2], '/');
        $purl = cn_opt('ai_proxy_url');
        if (!preg_match('#^https://#i', $purl) || cn_opt('ai_proxy_secret') === '') $flash('error', 'اول آدرس و رمز پروکسی را ذخیره کنید.');
        $target = $tid === 'telegram' ? 'https://api.telegram.org/bot0/getMe' : ($tid === 'cloudflare' ? CN_CF_BASE . '/ips' : $base . ($T[1] === 'anthropic' ? '/v1/models' : '/models'));
        list($code, $body, $err) = cn_http($purl, ['X-Target-URL' => $target, 'X-Proxy-Secret' => cn_opt('ai_proxy_secret')], '', 30, 'GET');
        $own = in_array(trim($body), ['Unauthorized', 'Target not allowed', 'Bad target', 'Method not allowed'], true);
        log_action('تست پروکسی Cloudflare', log_pairs(['مقصد' => $T[0], 'کد' => $code, 'خطا' => $err]));
        if ($err !== '') $flash('error', "به Worker پروکسی نرسید.\n" . $err . "\nآدرس Worker را بررسی کنید (ممکن است workers.dev روی شبکه‌ی شما فیلتر باشد؛ دامنه‌ی شخصی روی Cloudflare بگذارید).");
        if ($own) $flash('error', "Worker پاسخ داد ولی رد کرد: " . trim($body) . (trim($body) === 'Unauthorized' ? "\nرمز پروکسی (SECRET) با رمز Worker یکی نیست." : "\nمقصد در فهرست ALLOWED کد Worker نیست؛ کد را به‌روز کنید."));
        $flash('ok', "پروکسی کار می‌کند ✅ و به " . $T[0] . " رسید.\nکد پاسخ مقصد: " . $code . ($code === 401 || $code === 403 ? ' (کلید نداشتن/نامعتبر بودن مقصد؛ برای تست مسیر طبیعی است)' : ''));
    }
}

$msg = $_SESSION['cn_flash'] ?? null; unset($_SESSION['cn_flash']);
$finder = $_SESSION['cn_finder'] ?? ''; unset($_SESSION['cn_finder']);
$saved = function ($key) { return cn_opt($key) !== '' ? '•••••••• (ذخیره شده؛ برای تغییر، مقدار جدید را بنویسید)' : ''; };
$ltr = 'style="direction:ltr"';
$mask = function ($k) { $k = (string)$k; return $k === '' ? '—' : (mb_strlen($k) > 10 ? mb_substr($k, 0, 4) . '••••' . mb_substr($k, -3) : '••••••'); };
// دکمه‌ی کوچک = یک فرم POST مستقل (بدون تو‌در‌تو شدن فرم‌ها)
$btn = function ($do, array $fields, $label, $cls = 'light sm', $confirm = '', $title = '', $disabled = false) {
    $h = '<form method="post" class="cnf"' . ($confirm !== '' ? ' onsubmit="return confirm(\'' . e($confirm) . '\')"' : '') . '><input type="hidden" name="do" value="' . e($do) . '">';
    foreach ($fields as $k => $v) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    return $h . '<button class="' . e($cls) . '"' . ($title !== '' ? ' title="' . e($title) . '"' : '') . ($disabled ? ' disabled' : '') . '>' . $label . '</button></form>';
};
?>
<div class="cnhub">
    <div class="tabs">
        <?php foreach ($tabs_ct as $k => $t): ?>
            <a class="<?= $k === $ct ? 'active' : '' ?>" href="settings.php?tab=connectors&ct=<?= e($k) ?>"><?= e($t) ?></a>
        <?php endforeach; ?>
    </div>
    <?php if ($msg): ?><p class="<?= $msg[0] === 'ok' ? 'ok' : 'error' ?>" style="white-space:pre-line"><?= e($msg[1]) ?></p><?php endif; ?>
</div>

<?php if ($ct === 'ai'):
    $apis = cn_apis(); $edit = (string)($_GET['edit'] ?? ''); $types = cn_providers();
    $ep = null;
    if ($edit === 'new') $ep = ['id' => '', 'name' => '', 'type' => 'openai', 'key' => '', 'account' => '', 'base' => '', 'proxy' => 0, 'models' => []];
    elseif ($edit !== '') $ep = cn_api($edit);
    $pairs = cn_ai_pairs('ai');
?>
<div class="cnbar">
    <a class="btn cnbtn" href="settings.php?tab=connectors&ct=ai&edit=new">➕ API جدید</a>
    <?= $btn('chain_test', [], '▶ تست زنجیره', 'light', '', 'همان مسیر واقعی؛ می‌گوید کدام API و مدل جواب داد') ?>
    <form method="post" class="cnf cnchk"><input type="hidden" name="do" value="failover_save">
        <label><input type="checkbox" name="failover" value="1" <?= cn_ai_failover_on() ? 'checked' : '' ?> onchange="this.form.submit()"> جایگزینی خودکار</label></form>
    <form method="post" class="cnf cnchk cnrounds"><input type="hidden" name="do" value="retry_rounds_save">
        <label>دور بررسی لیست:
            <select name="retry_rounds" onchange="this.form.submit()" title="اگر یک دور کل لیست خطا داد، چند بار کل لیست دوباره بررسی شود">
                <?php $cur_rr = cn_ai_retry_rounds(); foreach ([1 => '۱ دور (بدون تکرار)', 2 => '۲ دور', 3 => '۳ دور', 4 => '۴ دور', 5 => '۵ دور'] as $rk => $rl): ?>
                    <option value="<?= $rk ?>" <?= $cur_rr === $rk ? 'selected' : '' ?>><?= e($rl) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    </form>
    <span class="cnsum muted"><?= $pairs ? 'ترتیب تلاش: ' . count($pairs) . ' مدل آماده' . ($cur_rr > 1 ? ' × ' . $cur_rr . ' دور' : '') : '⚠ هیچ مدل آماده‌ای نیست' ?></span>
</div>

<?php if ($ep !== null): $pt = $ep['type']; ?>
<div class="cncard cnedit" id="apiform">
    <div class="cnhead"><b><?= $ep['id'] !== '' ? 'ویرایش API' : 'API جدید' ?></b></div>
    <form method="post" class="stack">
        <input type="hidden" name="do" value="api_save"><input type="hidden" name="id" value="<?= e($ep['id']) ?>">
        <div class="grid">
            <div><label>نام (برای خودتان)</label><input type="text" name="name" value="<?= e($ep['name']) ?>" placeholder="مثلا Gemini شخصی" autocomplete="off"></div>
            <div><label>نوع</label><select name="type" id="apitype" onchange="cnType()"><?php foreach ($types as $id => $P): ?><option value="<?= e($id) ?>" data-base="<?= e($P[2]) ?>" data-model="<?= e($P[3]) ?>" data-help="<?= e($P[4]) ?>" <?= $pt === $id ? 'selected' : '' ?>><?= e($P[0]) ?></option><?php endforeach; ?></select></div>
        </div>
        <label>کلید API (یا توکن)</label>
        <input type="password" name="key" value="" autocomplete="new-password" placeholder="<?= $ep['id'] !== '' ? 'خالی = حفظ کلید فعلی (' . e($mask($ep['key'])) . ')' : 'کلید را اینجا بچسبانید' ?>" <?= $ltr ?>>
        <span class="hint" id="apihelp"></span>
        <div id="f-acc"><label>Account ID کلودفلر (۳۲ نویسه)</label><input type="text" name="account" value="<?= e($ep['account']) ?>" autocomplete="off" <?= $ltr ?>></div>
        <div id="f-base"><label>آدرس پایه (Base URL)</label><input type="text" name="base" value="<?= e($ep['base']) ?>" placeholder="https://openrouter.ai/api/v1" autocomplete="off" <?= $ltr ?>><span class="hint">برای سرویس‌های آماده خالی بگذارید (آدرس پیش‌فرض خودکار استفاده می‌شود).</span></div>
        <label><?= $ep['id'] !== '' ? 'افزودن یک مدل (اختیاری؛ بقیه را در کارت API اضافه کنید)' : 'مدل اول' ?></label>
        <input type="text" name="model" list="mdl-edit" value="" autocomplete="off" placeholder="" <?= $ltr ?> id="apimodel">
        <datalist id="mdl-edit"><?php foreach ($ep['id'] !== '' ? cn_models_cached($ep['id']) : [] as $m): ?><option value="<?= e($m['id']) ?>"><?php endforeach; ?></datalist>
        <label class="chk"><input type="checkbox" name="proxy" value="1" <?= !empty($ep['proxy']) ? 'checked' : '' ?>> عبور از پروکسی Cloudflare <?= preg_match('#^https://#i', cn_opt('ai_proxy_url')) ? '' : '<span class="muted">(اول تب «پروکسی» را تنظیم کنید)</span>' ?></label>
        <div class="cnrow"><button class="btn cnbtn">💾 ذخیره</button><a class="light cnbtn" href="settings.php?tab=connectors&ct=ai">انصراف</a></div>
    </form>
</div>
<script>
function cnType() {
    var s = document.getElementById('apitype'), o = s.options[s.selectedIndex], t = s.value;
    document.getElementById('f-acc').style.display = t === 'cloudflare' ? '' : 'none';
    document.getElementById('f-base').style.display = (t === 'cloudflare') ? 'none' : '';
    document.getElementById('apihelp').textContent = o.dataset.help || '';
    var m = document.getElementById('apimodel'); m.placeholder = o.dataset.model ? 'مثلا ' + o.dataset.model : 'نام مدل';
    var b = document.querySelector('#f-base input'); if (b) b.placeholder = o.dataset.base || 'https://...';
}
cnType();
</script>
<?php endif; ?>

<?php if (!$apis && $ep === null): ?>
<div class="cncard cnempty"><b>هنوز APIای اضافه نشده</b><p class="muted">روی «➕ API جدید» بزنید، نوع سرویس (OpenAI، Claude، Gemini، DeepSeek، Cloudflare، ...) و کلید را بدهید. هر API چند مدل می‌تواند داشته باشد و اگر یکی خطا داد، خودکار نفر بعدی امتحان می‌شود.</p></div>
<?php endif; ?>

<?php foreach ($apis as $i => $a):
    $P = $types[$a['type']] ?? $types['custom']; $on = cn_api_enabled($a); $ms = $a['models']; $cached = cn_models_cached($a['id']);
    $ready = cn_provider_ready($a['id']);
?>
<div class="cncard <?= $on ? '' : 'cnoff' ?>">
    <div class="cnhead">
        <b><?= e($a['name']) ?></b><span class="cntag"><?= e($P[0]) ?></span>
        <?php if (!$on): ?><span class="cntag off">غیرفعال</span><?php elseif (!$ready): ?><span class="cntag warn">ناقص</span><?php else: ?><span class="cntag on">آماده</span><?php endif; ?>
        <?php if (!empty($a['proxy'])): ?><span class="cntag">🌐 پروکسی</span><?php endif; ?>
        <span class="muted small">اولویت <?= $i + 1 ?></span>
        <span class="muted small cnkey" dir="ltr"><?= e($mask($a['key'])) ?></span>
    </div>
    <div class="cnrow">
        <a class="light sm cnbtn" href="settings.php?tab=connectors&ct=ai&edit=<?= e($a['id']) ?>#apiform">✏️ ویرایش</a>
        <?= $btn('api_move', ['id' => $a['id'], 'dir' => 'up'], '▲', 'light sm', '', 'اولویت بالاتر', $i === 0) ?>
        <?= $btn('api_move', ['id' => $a['id'], 'dir' => 'down'], '▼', 'light sm', '', 'اولویت پایین‌تر', $i === count($apis) - 1) ?>
        <?= $btn('api_toggle', ['id' => $a['id']], $on ? '⏸ غیرفعال کن' : '▶️ فعال کن') ?>
        <?= $btn('api_del', ['id' => $a['id']], '🗑 حذف', 'light sm del', 'این API و مدل‌هایش حذف شود؟') ?>
    </div>
    <div class="cnsub muted small">مدل‌ها — به ترتیب اولویت امتحان می‌شوند</div>
    <?php if (!$ms): ?><div class="muted small cnnone">هنوز مدلی تعریف نشده.</div><?php endif; ?>
    <?php foreach ($ms as $j => $m):
        if (!empty($m['off'])) $st = '<span class="muted">⏸ غیرفعال</span>';
        elseif (!empty($m['err']) && (int)($m['errat'] ?? 0) >= (int)($m['ok'] ?? 0)) $st = '<span class="cnbad" title="' . e($m['err']) . '">❌ ' . e(mb_substr($m['err'], 0, 70)) . '</span>';
        elseif (!empty($m['ok'])) $st = '<span class="cngood">✅ ' . (!empty($m['ms']) ? (int)$m['ms'] . 'ms' : 'ok') . '</span>';
        else $st = '<span class="muted">تست نشده</span>';
        $f = ['id' => $a['id'], 'm' => $m['m']];
    ?>
    <div class="cnmodel">
        <span class="cnmn" dir="ltr"><?= e($m['m']) ?></span><span class="cnms"><?= $st ?></span>
        <span class="cnma">
            <?= $btn('model_test', $f, '🧪 تست') ?>
            <?= $btn('model_move', $f + ['dir' => 'up'], '▲', 'light sm', '', '', $j === 0) ?>
            <?= $btn('model_move', $f + ['dir' => 'down'], '▼', 'light sm', '', '', $j === count($ms) - 1) ?>
            <?= $btn('model_toggle', $f, !empty($m['off']) ? '▶️' : '⏸', 'light sm', '', !empty($m['off']) ? 'فعال کن' : 'غیرفعال کن') ?>
            <?= $btn('model_del', $f, '🗑', 'light sm del', 'این مدل حذف شود؟') ?>
        </span>
    </div>
    <?php endforeach; ?>
    <form method="post" class="cnadd"><input type="hidden" name="do" value="model_add"><input type="hidden" name="id" value="<?= e($a['id']) ?>">
        <input type="text" name="models" list="mdl-<?= e($a['id']) ?>" placeholder="اسم مدل (چندتا را با کاما جدا کنید)" autocomplete="off" <?= $ltr ?>>
        <datalist id="mdl-<?= e($a['id']) ?>"><?php foreach ($cached as $c): ?><option value="<?= e($c['id']) ?>"><?= e(($c['fc'] === true ? '⚙ ' : '') . $c['desc']) ?></option><?php endforeach; ?></datalist>
        <button class="btn sm">➕ افزودن</button>
    </form>
    <div class="cnrow">
        <?= $btn('api_fetch', ['id' => $a['id']], '📋 دریافت لیست مدل‌ها' . ($cached ? ' (' . count($cached) . ')' : '')) ?>
        <?= $btn('api_testall', ['id' => $a['id']], '🧪 تست همه‌ی مدل‌ها', 'light sm', '', 'هر مدل یک پیام آزمایشی می‌گیرد') ?>
        <?php if ($ms): ?><details class="cnmore"><summary class="light sm">⚙ تست function calling</summary>
            <div class="cnrow"><?php foreach ($ms as $m): ?><?= $btn('model_tools', ['id' => $a['id'], 'm' => $m['m']], e($m['m']), 'light sm') ?><?php endforeach; ?></div>
            <span class="hint">ایجنت چت‌بات فقط با مدلی کار می‌کند که ابزار را صدا بزند.</span></details><?php endif; ?>
    </div>
</div>
<?php endforeach; ?>

<div class="cnnote">هر API می‌تواند چند مدل داشته باشد. هر درخواست به ترتیب اولویت (▲▼) APIها و مدل‌ها را امتحان می‌کند و اولین پاسخ موفق را برمی‌گرداند؛ فقط اگر همه خطا بدهند خطا نشان داده می‌شود. چت‌بات می‌تواند یک API مشخص یا «خودکار (همه)» را انتخاب کند. کلیدها فقط در پایگاه‌داده‌ی همین سامانه ذخیره و ماسک‌شده نمایش داده می‌شوند.</div>

<details class="cncard cnglobal" open><summary><b>⚙ تنظیمات عمومی هوش مصنوعی (پارامترهای هوشمند و دستی)</b></summary>
    <p class="hint" style="margin:8px 0 12px">هر متغیر را می‌توانید روی حالت <b>«خودکار (هوشمند)»</b> بگذارید تا سامانه بر اساس نوع کار (چت‌بات، فیلتر، دستیار نگارش، اعضای اتاق جلسه یا ناظر جلسه) بهترین مقدار را انتخاب کند، یا مقدار دقیق دلخواه بدهید.</p>
    <style>
        .ai-param-card { border: 1px solid var(--c-line); border-radius: 10px; padding: 10px 12px; background: var(--surface-2, var(--surface)); display: flex; flex-direction: column; gap: 6px; }
        .ai-param-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; }
        .ai-param-head label.title { margin: 0; font-weight: 700; font-size: 13px; color: var(--c-text); }
        .ai-auto-chk { display: inline-flex; align-items: center; gap: 5px; font-size: 12px; font-weight: 700; color: var(--c-primary-dark); background: var(--c-tint); padding: 3px 9px; border-radius: 99px; cursor: pointer; margin: 0 !important; }
        .ai-auto-chk input { width: auto; margin: 0; }
        .ai-param-card input.is-auto, .ai-param-card select.is-auto { opacity: .55; background: var(--c-bg); }
    </style>
    <form method="post" class="stack">
        <input type="hidden" name="do" value="ai_global_save">
        <div style="display:flex;gap:18px;flex-wrap:wrap;margin-bottom:6px">
            <label class="chk"><input type="checkbox" name="enabled" value="1" <?= cn_opt('ai_enabled', '0') === '1' ? 'checked' : '' ?>> استفاده‌ی عمومی از هوش مصنوعی برای ماژول‌ها</label>
            <label class="chk"><input type="checkbox" name="assist" value="1" <?= cn_opt('ai_assist', '1') === '1' ? 'checked' : '' ?>> دکمه‌ی «✨ دستیار نگارش» زیر فیلدهای متنی فرم‌ها</label>
        </div>
        <?php
        $ai_fields = [
            ['temp',         'دمای پاسخ (Temperature: ۰ تا ۲)',               '0.25', '0.05', 'چت‌بات ۰.۲ | نگارش ۰.۴ | اتاق جلسه ۰.۵۵', 'text'],
            ['max',          'حداکثر توکن پاسخ (Max Tokens: ۵۰ تا ۱۶۰۰۰)',   '1400', '1600', 'فیلتر ۹۰۰ | چت‌بات ۱۶۰۰ | جمع‌بندی ۲۴۰۰', 'text'],
            ['top_p',        'تنوع احتمالی (Top-P: ۰.۰۵ تا ۱)',               '0.92', '0.90', 'تمرکز واژگان در محدوده‌ی ۰.۸۵ تا ۰.۹۵', 'text'],
            ['freq_penalty', 'جریمه‌ی تکرار (Frequency Penalty: -۲ تا ۲)',    '0',    '0.05', 'جلوگیری از تکرار جملات تکراری (پیشنهادی ۰ تا ۰.۲)', 'text'],
            ['pres_penalty', 'تنوع موضوعی (Presence Penalty: -۲ تا ۲)',      '0',    '0.00', 'تشویق به مطرح کردن زاویه‌های جدید در گفتگو', 'text'],
            ['timeout',      'مهلت انتظار پاسخ (Timeout: ۱۰ تا ۳۰۰ ثانیه)',   '60',   '55',   'مدل‌های استدلالی یا جلسات زمان بیشتری می‌خواهند', 'text'],
            ['max_rounds',   'سقف دور ابزارها (Max Tool Rounds: ۱ تا ۱۵)',    '6',    '7',    'حداکثر رفت‌وبرگشت چت‌بات با ابزارهای دیتابیس', 'text'],
            ['retry_delay',  'مکث بین دورهای خطا (Retry Delay: میلی‌ثانیه)', '350',  '350',  'تأخیر کوتاه قبل از تلاش مجدد برای جلوگیری از 429', 'text'],
        ];
        ?>
        <div class="grid">
            <?php foreach ($ai_fields as $af):
                list($fk, $flabel, $fdef, $fauto, $fhint) = $af;
                $is_auto = cn_llm_is_auto($fk);
                $fval = cn_opt('ai_' . $fk, $fdef);
            ?>
            <div class="ai-param-card">
                <div class="ai-param-head">
                    <label class="title" for="ai_in_<?= e($fk) ?>"><?= e($flabel) ?></label>
                    <label class="ai-auto-chk">
                        <input type="checkbox" name="<?= e($fk) ?>_mode" value="auto" <?= $is_auto ? 'checked' : '' ?> onchange="aiToggleAuto('<?= e($fk) ?>', this.checked)">
                        خودکار (هوشمند)
                    </label>
                </div>
                <input type="text" id="ai_in_<?= e($fk) ?>" name="<?= e($fk) ?>" value="<?= e($fval) ?>" class="<?= $is_auto ? 'is-auto' : '' ?>" <?= $is_auto ? 'readonly' : '' ?> <?= $ltr ?>>
                <span class="hint"><?= e($fhint) ?></span>
            </div>
            <?php endforeach; ?>

            <div class="ai-param-card">
                <div class="ai-param-head">
                    <label class="title" for="ai_in_reasoning">عمق استدلال (Reasoning Effort)</label>
                    <?php $r_auto = cn_llm_is_auto('reasoning'); $r_val = cn_opt('ai_reasoning', 'auto'); ?>
                    <label class="ai-auto-chk">
                        <input type="checkbox" name="reasoning_mode" value="auto" <?= $r_auto ? 'checked' : '' ?> onchange="aiToggleAuto('reasoning', this.checked)">
                        خودکار (هوشمند)
                    </label>
                </div>
                <select id="ai_in_reasoning" name="reasoning" class="<?= $r_auto ? 'is-auto' : '' ?>" <?= $r_auto ? 'disabled' : '' ?>>
                    <?php foreach (['auto' => 'خودکار مدل', 'none' => 'خاموش (سریع)', 'low' => 'کم (Low)', 'medium' => 'متوسط (Medium)', 'high' => 'عمیق (High)'] as $rk => $rl): ?>
                        <option value="<?= e($rk) ?>" <?= $r_val === $rk ? 'selected' : '' ?>><?= e($rl) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if ($r_auto): ?><input type="hidden" id="ai_hid_reasoning" name="reasoning" value="<?= e($r_val) ?>"><?php endif; ?>
                <span class="hint">برای مدل‌های استدلالی (مثل o3، gpt-5، OpenRouter)؛ اگر مدلی نپذیرد خودکار نادیده گرفته می‌شود.</span>
            </div>

            <div class="ai-param-card">
                <div class="ai-param-head">
                    <label class="title" for="ai_in_retry_rounds">تعداد دور بررسی زنجیره‌ی API</label>
                </div>
                <select id="ai_in_retry_rounds" name="retry_rounds">
                    <?php $cur_rr = cn_ai_retry_rounds(); foreach ([1 => '۱ دور (فقط یک بار)', 2 => '۲ دور (یک بار بررسی مجدد)', 3 => '۳ دور', 4 => '۴ دور', 5 => '۵ دور'] as $rk => $rl): ?>
                        <option value="<?= $rk ?>" <?= $cur_rr === $rk ? 'selected' : '' ?>><?= e($rl) ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="hint">در صورت خطای همه‌ی مدل‌ها، چند بار کل زنجیره دوباره امتحان شود.</span>
            </div>
        </div>
        <div><button class="btn cnbtn">💾 ذخیره تنظیمات عمومی هوش مصنوعی</button></div>
    </form>
    <script>
    function aiToggleAuto(k, isAuto) {
        var el = document.getElementById('ai_in_' + k);
        if (!el) return;
        el.classList.toggle('is-auto', isAuto);
        if (el.tagName === 'SELECT') {
            el.disabled = isAuto;
            var hid = document.getElementById('ai_hid_' + k);
            if (isAuto && !hid) {
                hid = document.createElement('input');
                hid.type = 'hidden'; hid.id = 'ai_hid_' + k; hid.name = k; hid.value = el.value;
                el.parentNode.appendChild(hid);
            } else if (!isAuto && hid) {
                hid.remove();
            }
        } else {
            el.readOnly = isAuto;
        }
    }
    </script>
</details>

<?php elseif ($ct === 'sms'):
    $pat_ok = cn_sms_pattern_ready(); $bulk_ok = cn_edge_ready();
?>
<div class="cncard">
    <div class="cnhead"><b>پیامک پترنی</b><span class="cntag">ippanel — نام‌کاربری و رمز</span><span class="cntag <?= $pat_ok ? 'on' : 'warn' ?>"><?= $pat_ok ? 'تنظیم شده' : 'ناقص' ?></span></div>
    <p class="muted">برای پیام‌های قالب‌دار (مثل تبریک تولد). قالب (کد پترن) را خود ماژول نگه می‌دارد.</p>
    <form method="post" class="stack">
        <input type="hidden" name="do" value="sms_pat_save">
        <div class="grid">
            <div><label>نام کاربری پنل</label><input type="text" name="user" value="<?= e(cn_opt('sms_pat_user')) ?>" autocomplete="off" <?= $ltr ?>></div>
            <div><label>رمز عبور پنل</label><input type="password" name="pass" value="" autocomplete="new-password" placeholder="<?= e($saved('sms_pat_pass')) ?>" <?= $ltr ?>></div>
            <div><label>سرشماره‌ی پترن</label><input type="text" name="sender" value="<?= e(cn_opt('sms_pat_sender')) ?>" autocomplete="off" <?= $ltr ?>></div>
        </div>
        <div class="cnrow"><button class="btn cnbtn">💾 ذخیره</button></div>
    </form>
    <details class="cnmore"><summary class="light sm">🧪 تست ارسال پترنی</summary>
        <form method="post" class="stack">
            <input type="hidden" name="do" value="sms_pat_test">
            <div class="grid">
                <div><label>شماره موبایل</label><input type="text" name="mobile" placeholder="09xxxxxxxxx" <?= $ltr ?>></div>
                <div><label>کد پترن</label><input type="text" name="code" value="<?= e(function_exists('grt_opt') ? grt_opt('pattern') : '') ?>" autocomplete="off" <?= $ltr ?>></div>
            </div>
            <label>متغیرهای پترن (هر خط «نام=مقدار»)</label>
            <textarea name="vars" rows="2" <?= $ltr ?>>name=علی رضایی</textarea>
            <div class="cnrow"><button class="btn cnbtn">ارسال تست</button></div>
        </form>
    </details>
</div>

<div class="cncard">
    <div class="cnhead"><b>پیامک مستقیم / انبوه</b><span class="cntag">ippanel Edge — کلید API</span><span class="cntag <?= $bulk_ok ? 'on' : 'warn' ?>"><?= $bulk_ok ? 'تنظیم شده' : 'ناقص' ?></span></div>
    <p class="muted">برای متن آزاد به یک یا چند گیرنده (ماژول «ارسال پیام انبوه»). کلید: پنل ← حساب کاربری ← برنامه‌نویسان ← کلیدهای دسترسی. آدرس سرویس: <span dir="ltr"><?= e(CN_EDGE_BASE) ?></span></p>
    <form method="post" class="stack">
        <input type="hidden" name="do" value="sms_bulk_save">
        <div class="grid">
            <div><label>کلید API</label><input type="password" name="key" value="" autocomplete="new-password" placeholder="<?= e($saved('sms_bulk_key')) ?>" <?= $ltr ?>></div>
            <div><label>سرشماره (قالب E.164 با +)</label><input type="text" name="sender" value="<?= e(cn_opt('sms_bulk_sender')) ?>" placeholder="+983000505" autocomplete="off" <?= $ltr ?>></div>
        </div>
        <span class="hint">سرشماره باید یکی از شماره‌های خود پنل باشد؛ قالبش با سرشماره‌ی پترنی فرق دارد.</span>
        <div class="cnrow"><button class="btn cnbtn">💾 ذخیره</button><?= $btn('sms_bulk_check', [], '🔎 بررسی اتصال و موجودی', 'light') ?></div>
    </form>
    <details class="cnmore"><summary class="light sm">🧪 محاسبه‌ی هزینه و تست ارسال</summary>
        <form method="post" class="stack"><input type="hidden" name="do" value="sms_bulk_price">
            <label>محاسبه‌ی هزینه‌ی یک متن</label><textarea name="text" rows="2" placeholder="متن پیام"></textarea>
            <div class="cnrow"><button class="light cnbtn">محاسبه هزینه</button></div></form>
        <form method="post" class="stack" onsubmit="return confirm('یک پیامک واقعی ارسال می‌شود و از موجودی کم می‌شود. ادامه؟')"><input type="hidden" name="do" value="sms_bulk_test">
            <div class="grid"><div><label>شماره موبایل</label><input type="text" name="mobile" placeholder="09xxxxxxxxx" <?= $ltr ?>></div></div>
            <label>متن</label><textarea name="text" rows="2">پیامک آزمایشی از CRM</textarea>
            <div class="cnrow"><button class="btn cnbtn">ارسال تست مستقیم</button></div></form>
    </details>
</div>
<details class="cncard"><summary><b>راهنمای کدهای خطای پیامک</b></summary><?= cn_help_html() ?></details>

<?php elseif ($ct === 'messengers'): $mode = cn_opt('telegram_mode', 'direct');
    $nets = ['telegram' => ['تلگرام', 'cn_opt'], 'rubika' => ['روبیکا', 'cn_opt'], 'bale' => ['بله', 'cn_opt']];
    foreach ($nets as $net => $N): $netfa = $N[0]; $set = cn_opt($net . '_token') !== '' && cn_opt($net . '_chat') !== ''; ?>
<div class="cncard">
    <div class="cnhead"><b><?= e($netfa) ?></b><span class="cntag <?= $set ? 'on' : 'warn' ?>"><?= $set ? 'تنظیم شده' : 'ناقص' ?></span></div>
    <form method="post" class="stack">
        <input type="hidden" name="do" value="<?= $net ?>_save">
        <div class="grid">
            <div><label>توکن ربات</label><input type="password" name="token" value="" autocomplete="new-password" placeholder="<?= e($saved($net . '_token')) ?>" <?= $ltr ?>></div>
            <div><label>چت‌آیدی</label><input type="text" name="chat" value="<?= e(cn_opt($net . '_chat')) ?>" autocomplete="off" <?= $ltr ?>></div>
        </div>
<?php if ($net === 'telegram'): ?>
        <div class="grid">
            <div><label>روش ارسال</label>
                <select name="mode">
                    <option value="direct" <?= $mode === 'direct' ? 'selected' : '' ?>>مستقیم (api.telegram.org)</option>
                    <option value="proxy" <?= $mode === 'proxy' ? 'selected' : '' ?>>از طریق ورکر جامع (تب پروکسی) — پیشنهادی</option>
                    <option value="worker" <?= $mode === 'worker' ? 'selected' : '' ?>>از طریق ورکر اختصاصی (قدیمی)</option>
                </select></div>
            <div><label>شناسه‌ی تاپیک (اختیاری، گروه فورومی)</label><input type="text" name="topic" value="<?= e(cn_opt('telegram_topic')) ?>" autocomplete="off" <?= $ltr ?>></div>
        </div>
        <span class="hint">اگر تلگرام روی سرور فیلتر است «ورکر جامع» را بزنید<?= cn_opt('ai_proxy_url') === '' ? ' (هنوز در تب «پروکسی» ذخیره نشده)' : '' ?>.</span>
        <label>آدرس ورکر اختصاصی (فقط روش قدیمی)</label><input type="text" name="worker" value="<?= e(cn_opt('telegram_worker_url')) ?>" placeholder="https://xxxx.workers.dev/" autocomplete="off" <?= $ltr ?>>
<?php endif; ?>
        <div class="cnrow"><button class="btn cnbtn">💾 ذخیره</button></div>
    </form>
    <form method="post" class="cnadd"><input type="hidden" name="do" value="<?= $net ?>_test">
        <input type="text" name="text" value="🔔 پیام آزمایشی از CRM"><button class="light sm">🧪 ارسال تست</button></form>
<?php if ($net !== 'telegram'): ?>
    <details class="cnmore"><summary class="light sm">🔎 پیدا کردن چت‌آیدی</summary>
        <p class="muted">اول به ربات (یا گروه/کانالی که ربات در آن است) یک پیام بفرستید، بعد «دریافت اطلاعات» را بزنید. توکن خالی = توکن ذخیره‌شده.</p>
        <form method="post" class="cnadd"><input type="hidden" name="do" value="finder"><input type="hidden" name="net" value="<?= $net ?>">
            <input type="text" name="bot_token" value="" autocomplete="off" placeholder="توکن ربات (اختیاری)" <?= $ltr ?>><button class="light sm">دریافت اطلاعات</button></form>
        <?php if ($finder !== '' && ($_GET['net'] ?? '') === $net): ?><pre class="cncode"><?= e($finder) ?></pre><?php endif; ?>
    </details>
<?php endif; ?>
</div>
<?php endforeach; ?>
<?php if ($finder !== ''): ?><div class="cncard"><b>خروجی دریافت اطلاعات (شناسه چت معمولا در کلید chat_id است)</b><pre class="cncode"><?= e($finder) ?></pre></div><?php endif; ?>
<div class="cnnote">برای ارسال از طریق Cloudflare Worker (تلگرام یا سایر سرویس‌ها)، از کد یکپارچه‌ی <a href="settings.php?tab=connectors&amp;ct=proxy">تب «پروکسی Cloudflare»</a> استفاده کنید؛ همان یک ورکر همه‌ی سرویس‌ها (هوش مصنوعی، Workers AI و پیام‌رسان‌ها) را پشتیبانی می‌کند.</div>

<?php else: /* proxy */ $purl = cn_opt('ai_proxy_url'); $pset = preg_match('#^https://#i', $purl) && cn_opt('ai_proxy_secret') !== ''; ?>
<div class="cncard">
    <div class="cnhead"><b>پروکسی Cloudflare — ورکر جامع (یک کد برای همه‌چیز)</b><span class="cntag <?= $pset ? 'on' : 'warn' ?>"><?= $pset ? 'تنظیم شده' : 'ناقص' ?></span></div>
    <p class="muted">یک Worker واحد روی Cloudflare که همزمان نقش <b>پروکسی هوش مصنوعی</b> (OpenAI، Claude، Gemini، DeepSeek و...)، <b>ورکر شخصی Workers AI</b> و <b>پروکسی پیام‌رسان‌ها</b> (تلگرام و...) را انجام می‌دهد.</p>
    <form method="post" class="stack">
        <input type="hidden" name="do" value="proxy_save">
        <div class="grid">
            <div><label>آدرس Worker</label><input type="text" name="url" value="<?= e($purl) ?>" placeholder="https://crm-worker.xxxx.workers.dev" autocomplete="off" <?= $ltr ?>></div>
            <div><label>رمز پروکسی (SECRET)</label><input type="password" name="secret" value="" autocomplete="new-password" placeholder="<?= e($saved('ai_proxy_secret')) ?>" <?= $ltr ?>></div>
        </div>
        <div class="cnrow"><button class="btn cnbtn">💾 ذخیره</button></div>
    </form>
    <form method="post" class="cnadd"><input type="hidden" name="do" value="proxy_test">
        <label class="muted small" style="margin:0">تست عبور به:</label>
        <select name="target"><?php foreach (cn_providers() as $id => $P): if (in_array($id, ['custom', 'cfworker'], true)) continue; ?><option value="<?= e($id) ?>"><?= e($P[0]) ?></option><?php endforeach; ?><option value="telegram">تلگرام</option></select>
        <button class="light sm">🧪 تست</button></form>
    <span class="hint">تست فقط لیست مدل‌ها را (بدون کلید) از مقصد می‌خواهد؛ کد 401 از مقصد یعنی مسیر باز است.</span>
</div>
<details class="cncard" open><summary><b>ساخت Worker یکپارچه (۵ دقیقه) و کد واحد</b></summary>
    <ol class="muted">
        <li>داشبورد Cloudflare ← Workers &amp; Pages ← Create ← «Hello World» ← نام دلخواه ← Deploy. (اگر قبلاً ساخته‌اید، همان را باز کنید و کد زیر را جایگزین کنید.)</li>
        <li>Edit code: کد واحد زیر را جایگزین کنید و Deploy بزنید.</li>
        <li>Settings ← Variables and Secrets ← Add ← نوع <b>Secret</b> با نام <code>SECRET</code> و یک رمز طولانی تصادفی.</li>
        <li><i>(اختیاری — فقط اگر در بخش هوش مصنوعی نوع «Cloudflare — ورکر شخصی» اضافه می‌کنید):</i> در Settings ← Bindings ← Add ← یک <b>Workers AI</b> با نام متغیر <code>AI</code> بسازید و همین آدرس و رمز <code>SECRET</code> را در فرم آن API وارد کنید.</li>
        <li>آدرس Worker و همان رمز را بالا ذخیره و «تست» بزنید. برای هر API در فرم ویرایشش تیک «عبور از پروکسی»، و برای تلگرام روش «ورکر جامع» را انتخاب کنید.</li>
        <li>اگر <span dir="ltr">workers.dev</span> روی شبکه‌ی شما فیلتر بود، یک دامنه‌ی خودتان را به Worker وصل کنید (Settings ← Domains &amp; Routes ← Custom Domain).</li>
    </ol>
    <div class="cnrow" style="justify-content:space-between;margin-bottom:8px">
        <span class="hint" style="margin:0">امنیت: فقط دامنه‌های فهرست <code>ALLOWED</code> مجازند و رمز پروکسی هرگز به مقصد نمی‌رسد.</span>
        <button type="button" class="light sm" onclick="var el=document.getElementById('cn-unified-worker'),btn=this;navigator.clipboard&&navigator.clipboard.writeText(el.textContent).then(function(){var t=btn.textContent;btn.textContent='✅ کپی شد';setTimeout(function(){btn.textContent=t;},1600);});">📋 کپی کد ورکر</button>
    </div>
    <pre class="cncode" id="cn-unified-worker"><?= e(cn_proxy_worker_code()) ?></pre>
</details>
<?php endif; ?>

<form method="post" class="cnssl"><input type="hidden" name="do" value="ssl">
    <label><input type="checkbox" name="ssl_verify" value="1" <?= cn_opt('ssl_verify', '1') !== '0' ? 'checked' : '' ?>> بررسی گواهی SSL برای همه‌ی اتصال‌ها (پیشنهادی)</label>
    <button class="light sm">ذخیره</button>
    <span class="hint">روی XAMPP لوکال اگر خطای «SSL certificate problem» گرفتید فقط برای تست خاموشش کنید.</span>
</form>
