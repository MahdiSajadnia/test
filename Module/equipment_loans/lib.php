<?php
/**
 * توابع ماژول «اهدای امانی تجهیزات» (پیشوند eql_)
 *
 * مدل داده (از نسخه 19.0): «قرارداد‌محور» نیست.
 *   - هر مالی که به شخص امانت داده می‌شود یک ردیف مستقل در equipment_loan_items است
 *     (شخص + مال + تاریخ تحویل + مهلت + موعد + تاریخ بازگشت). ردیف‌ها به هم وابسته نیستند.
 *   - «معرف» و «مدارک تحویل داده شده» مشخصات خود شخص‌اند (ستون‌های persons.loan_referrer / loan_documents)؛ «نام پدر» از فرم اصلی اشخاص می‌آید (persons.father_name)،
 *     نه مشخصات یک قرارداد؛ هم در فرم، هم در چاپ، از روی شخص خوانده می‌شوند.
 *   - مالی که returned_at ندارد «در دست متقاضی» است.
 */
if (!defined('EQL_OUT'))  define('EQL_OUT',  'در دست متقاضی');
if (!defined('EQL_BACK')) define('EQL_BACK', 'برگردانده شده');

// مهلت پیش‌فرض (روز) برای تحویل جدید؛ از تنظیمات ماژول
if (!function_exists('eql_default_days')) {
    function eql_default_days()
    {
        return max(1, min(3650, (int)setting('equipment_loans.default_days', '15')));
    }
}

// ---------- متن‌های قابل‌تنظیم فرم چاپی (تنظیمات ← ماژول‌ها ← اهدای امانی) ----------
// کلیدها: title ، intro (قبل از جدول) ، body (بعد از جدول) ، giver و taker (برچسب زیر امضاها) ، sign_names (۱ = نام زیر امضا چاپ شود)
if (!function_exists('eql_print_defaults')) {
    function eql_print_defaults()
    {
        return [
            'title'  => 'فرم (د) تحویل تجهیزات پزشکی به افراد',
            'intro'  => 'با احترام: اینجانب {نام} {فرزند} دارنده {عنوان_کد} {کد_ملی} تجهیزات پزشکی شامل:',
            'body'   => "تجهیزات پزشکی فوق را صحیح و سالم و به‌صورت امانی از {موسسه} دریافت نمودم. همچنین متعهد می‌گردم ضمن مراقبت و نگهداری کامل از تجهیزات پزشکی فوق، در صورت هرگونه آسیب، صدمه‌دیدگی یا مفقود شدن، متعهد به پرداخت خسارات وارده می‌باشم و در صورت عدم عودت تجهیزات در موعد مقرر، موظف به پرداخت مبلغ {جریمه_روزانه} به ازای هر روز تأخیر به‌عنوان جریمه می‌باشم.",
            'giver'  => "امضا و اثر انگشت\nتحویل دهنده",
            'taker'  => "امضا و اثر انگشت\nتحویل گیرنده",
            'sign_names' => '1',
        ];
    }
}
// متغیرهای قابل استفاده در متن‌ها: [نام متغیر => توضیح]
if (!function_exists('eql_print_vars')) {
    function eql_print_vars()
    {
        return [
            '{نام}' => 'نام و نام خانوادگی متقاضی (یا نام شرکت)', '{فرزند}' => '«فرزند ...» با نام پدر (فقط حقیقی؛ برای حقوقی خالی)',
            '{نام_پدر}' => 'فقط نام پدر', '{عنوان_کد}' => '«کد ملی» یا «شناسه ملی»', '{کد_ملی}' => 'کد ملی / شناسه ملی',
            '{موسسه}' => 'نام موسسه', '{جریمه_روزانه}' => 'مبلغ جریمه‌ی هر روز تاخیر همراه واحد', '{واحد}' => 'واحد مبلغ',
            '{تاریخ}' => 'تاریخ امروز', '{شماره_نامه}' => 'شماره نامه', '{معرف}' => 'معرف', '{مدارک}' => 'مدارک تحویل داده شده',
            '{آدرس}' => 'آدرس متقاضی', '{تلفن}' => 'شماره‌های متقاضی', '{تحویل_دهنده}' => 'نام کاربر واردشده‌ی سیستم',
        ];
    }
}
if (!function_exists('eql_print_setting')) {
    function eql_print_setting($key)
    {
        $d = eql_print_defaults();
        return setting('equipment_loans.print_' . $key, $d[$key] ?? '');
    }
}

// تعداد روز از تاریخ $from تا $to (هر دو Y-m-d)؛ منفی اگر $to زودتر باشد
if (!function_exists('eql_gap')) {
    function eql_gap($from, $to)
    {
        return (int)round((strtotime($to . ' 00:00:00 UTC') - strtotime($from . ' 00:00:00 UTC')) / 86400);
    }
}

// موعد بازگشت = تاریخ تحویل + مهلت (روز)
if (!function_exists('eql_due')) {
    function eql_due($ymd, $days)
    {
        return gmdate('Y-m-d', strtotime($ymd . ' 00:00:00 UTC') + (int)$days * 86400);
    }
}

// اعداد انگلیسی ← فارسی (برای چاپ)
if (!function_exists('eql_fa')) {
    function eql_fa($s)
    {
        return strtr((string)$s, ['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹']);
    }
}

// وضعیت زمانی یک ردیف: back (برگردانده شده) | overdue (مهلت گذشته) | today (امروز موعد است) | ok
if (!function_exists('eql_state')) {
    function eql_state(array $r)
    {
        if (!empty($r['returned_at'])) return 'back';
        $today = date('Y-m-d');
        if ($r['due_at'] < $today) return 'overdue';
        return $r['due_at'] === $today ? 'today' : 'ok';
    }
}

// رنگ ردیف: مهلت گذشته قرمز ، امروز موعد نارنجی
if (!function_exists('eql_row_style')) {
    function eql_row_style($state)
    {
        if ($state === 'overdue') return ' style="background:#fee2e2;color:#b91c1c"';
        if ($state === 'today')   return ' style="background:#ffedd5;color:#c2410c"';
        return '';
    }
}

// واحد پول (از ماژول اموال)
if (!function_exists('eql_unit')) {
    function eql_unit()
    {
        return function_exists('ast_unit') ? ast_unit() : setting('assets.unit', 'تومان');
    }
}

// محاسبه‌ی خودکار جریمه‌ی «یک ردیف».
//   ret  = تاریخ بازگشت (null = هنوز در دست متقاضی)
//   late = روز تاخیر (تا تاریخ بازگشت، یا تا امروز اگر هنوز در دست متقاضی است؛ منفی = صفر)
//   fine = جریمه = روز تاخیر × «جریمه امانی» همان مال (فیلد جریمه در ماژول اموال؛ مبلغ «هر روز» تاخیر)
// جریمه ذخیره نمی‌شود و هر بار محاسبه می‌شود (تغییر «جریمه امانی» مال روی همه‌ی ردیف‌ها اثر می‌گذارد).
if (!function_exists('eql_item_calc')) {
    function eql_item_calc(array $r)
    {
        $ret  = !empty($r['returned_at']) ? $r['returned_at'] : null;
        $end  = $ret ?: date('Y-m-d');
        $late = max(0, eql_gap($r['due_at'], $end));
        return ['ret' => $ret, 'out' => $ret === null, 'late' => $late, 'fine' => $late * max(0, (int)$r['penalty'])];
    }
}

// SELECT مشترک: هر ردیف همراه با مشخصات مال و نام شخص
if (!function_exists('eql_select')) {
    function eql_select()
    {
        return "SELECT i.*, a.asset_no, a.title AS asset_title, a.category, COALESCE(a.penalty, 0) AS penalty,
                p.type, p.first_name, p.last_name, p.company_name
            FROM equipment_loan_items i
            JOIN persons p ON p.id = i.person_id
            LEFT JOIN assets a ON a.id = i.asset_id";
    }
}

// ردیف‌ها را با محاسبه‌ی بازگشت/تاخیر/جریمه کامل می‌کند
if (!function_exists('eql_calc_rows')) {
    function eql_calc_rows(array $rows)
    {
        foreach ($rows as $k => $r) $rows[$k] = $r + eql_item_calc($r);
        return $rows;
    }
}

// یک ردیف (با محاسبه)؛ null اگر نبود
if (!function_exists('eql_load')) {
    function eql_load($id)
    {
        $st = db()->prepare(eql_select() . " WHERE i.id = ?");
        $st->execute([(int)$id]);
        $r = $st->fetch();
        return $r ? $r + eql_item_calc($r) : null;
    }
}

// ردیف‌های یک شخص (جدیدترین تحویل اول). $only_out = فقط آن‌هایی که الان دست شخص هستند
if (!function_exists('eql_person_items')) {
    function eql_person_items($person_id, $only_out = false)
    {
        $st = db()->prepare(eql_select() . " WHERE i.person_id = ?" . ($only_out ? " AND i.returned_at IS NULL" : "")
            . " ORDER BY i.delivered_at DESC, i.id DESC");
        $st->execute([(int)$person_id]);
        return eql_calc_rows($st->fetchAll());
    }
}

// نام مال برای نمایش
if (!function_exists('eql_title')) {
    function eql_title(array $r)
    {
        return $r['asset_title'] === null ? 'مال حذف‌شده' : $r['asset_title'];
    }
}

// فیلد «زمان عودت»: بعد از بازگشت ← تاخیر/زودتر/سر موعد ؛ هنوز در دست و گذشته از موعد ← تاخیر تا امروز
if (!function_exists('eql_return_text')) {
    function eql_return_text(array $r)
    {
        if (!empty($r['returned_at'])) {
            $d = eql_gap($r['due_at'], $r['returned_at']);
            return $d > 0 ? $d . ' روز تاخیر' : ($d < 0 ? abs($d) . ' روز زودتر' : 'سر موعد');
        }
        if ($r['due_at'] < date('Y-m-d')) {
            return eql_gap($r['due_at'], date('Y-m-d')) . ' روز تاخیر (تا امروز)';
        }
        return '—';
    }
}

// متن جریمه برای نمایش: «۱۲۰٬۰۰۰ تومان» یا «—»
if (!function_exists('eql_fine_text')) {
    function eql_fine_text($amount)
    {
        return (int)$amount > 0 ? number_format((int)$amount) . ' ' . eql_unit() : '—';
    }
}

// سلول جریمه‌ی یک ردیف (HTML): مبلغ + توضیح «روز × مبلغ هر روز»
if (!function_exists('eql_fine_html')) {
    function eql_fine_html(array $r)
    {
        if ($r['fine'] <= 0) return '—';
        return '<b>' . e(number_format($r['fine'])) . '</b><br><span class="muted" style="color:inherit;opacity:.8">'
            . (int)$r['late'] . ' روز × ' . e(number_format((int)$r['penalty'])) . '</span>';
    }
}

// جمع «جریمه‌ی هر روز تاخیر» چند ردیف (برای متن فرم چاپی): جمع penalty مال‌هایی که الان در دست‌اند
if (!function_exists('eql_daily_fine')) {
    function eql_daily_fine(array $rows)
    {
        $t = 0;
        foreach ($rows as $r) if (empty($r['returned_at'])) $t += max(0, (int)$r['penalty']);
        return $t;
    }
}

// ---------- مشخصات امانی خود شخص: معرف ، مدارک تحویل داده شده (+ نام پدر فقط برای خواندن؛ در فرم اصلی اشخاص ثبت می‌شود) ----------
if (!function_exists('eql_person_info')) {
    function eql_person_info($person_id)
    {
        $st = db()->prepare("SELECT father_name, loan_referrer, loan_documents FROM persons WHERE id = ?");
        $st->execute([(int)$person_id]);
        $r = $st->fetch() ?: [];
        return ['father' => (string)($r['father_name'] ?? ''), 'referrer' => (string)($r['loan_referrer'] ?? ''), 'documents' => (string)($r['loan_documents'] ?? '')];
    }
}
if (!function_exists('eql_clean_info')) {
    // ورودی فرم (POST) ← مقدارهای تمیز و کوتاه‌شده
    function eql_clean_info(array $src)
    {
        return [
            'referrer'  => mb_substr(trim((string)($src['referrer'] ?? '')), 0, 200),
            'documents' => mb_substr(trim(str_replace("\r", '', (string)($src['documents'] ?? ''))), 0, 1000),
        ];
    }
}
if (!function_exists('eql_save_person_info')) {
    function eql_save_person_info($person_id, array $info)
    {
        db()->prepare("UPDATE persons SET loan_referrer = ?, loan_documents = ? WHERE id = ?")
            ->execute([$info['referrer'], $info['documents'], (int)$person_id]);
    }
}

// اموال امانی که الان دست کسی نیستند (برای انتخاب). $exclude_item: ردیفی که در حال ویرایش است (مالِ خودش آزاد حساب می‌شود)
if (!function_exists('eql_available_assets')) {
    function eql_available_assets($exclude_item = 0)
    {
        $st = db()->prepare("SELECT a.* FROM assets a WHERE a.kind = 'loan'
            AND NOT EXISTS (SELECT 1 FROM equipment_loan_items i WHERE i.asset_id = a.id AND i.returned_at IS NULL AND i.id <> :ex)
            ORDER BY a.asset_no, a.id");
        $st->execute(['ex' => (int)$exclude_item]);
        return $st->fetchAll();
    }
}

// نگهدارنده‌ی فعلی چند مال: [asset_id => ['loan_id'(=شناسه ردیف),'person_id','due_at','name']] (برای ستون «وضعیت امانت» در ماژول اموال)
if (!function_exists('eql_holders')) {
    function eql_holders(array $asset_ids)
    {
        $ids = array_values(array_filter(array_map('intval', $asset_ids)));
        $out = [];
        if (!$ids) return $out;
        $st = db()->prepare("SELECT i.id AS item_id, i.asset_id, i.person_id, i.due_at, p.type, p.first_name, p.last_name, p.company_name
            FROM equipment_loan_items i JOIN persons p ON p.id = i.person_id
            WHERE i.returned_at IS NULL AND i.asset_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")");
        $st->execute($ids);
        foreach ($st->fetchAll() as $r) {
            $out[(int)$r['asset_id']] = ['loan_id' => (int)$r['item_id'], 'person_id' => (int)$r['person_id'], 'due_at' => $r['due_at'], 'name' => person_name($r)];
        }
        return $out;
    }
}

// آیا این مال در (هر) تحویلی ثبت شده؟ (ماژول اموال با آن حذف مال را مسدود می‌کند تا سابقه نشکند)
if (!function_exists('eql_asset_used')) {
    function eql_asset_used($asset_id)
    {
        $st = db()->prepare("SELECT COUNT(*) FROM equipment_loan_items WHERE asset_id = ?");
        $st->execute([(int)$asset_id]);
        return (int)$st->fetchColumn() > 0;
    }
}

// ---------- ارتباط با ماژول «متقاضی تجهیزات امانی» (اختیاری؛ اگر آن ماژول نبود بی‌اثر است) ----------
if (!function_exists('eql_has_requests')) {
    function eql_has_requests()
    {
        static $has = null;
        if ($has === null) {
            try { $has = (bool)db()->query("SHOW TABLES LIKE 'equipment_requests'")->fetch(); } catch (Throwable $e) { $has = false; }
        }
        return $has;
    }
}
// درخواست‌های «در انتظار» یک شخص (قدیمی‌ترین اول)
if (!function_exists('eql_pending_requests')) {
    function eql_pending_requests($person_id)
    {
        if (!eql_has_requests()) return [];
        $st = db()->prepare("SELECT id, device, requested_at FROM equipment_requests WHERE person_id = ? AND status = 'در انتظار' ORDER BY requested_at, id");
        $st->execute([(int)$person_id]);
        return $st->fetchAll();
    }
}
// تغییر وضعیت درخواست‌های انتخاب‌شده‌ی «در انتظار» همین شخص به «تامین شد»؛ خروجی: تعداد تغییرکرده
if (!function_exists('eql_fulfill_requests')) {
    function eql_fulfill_requests(array $req_ids, $person_id)
    {
        $ids = array_values(array_filter(array_map('intval', $req_ids)));
        if (!$ids || !eql_has_requests()) return 0;
        $st = db()->prepare("UPDATE equipment_requests SET status = 'تامین شد'
            WHERE person_id = ? AND status = 'در انتظار' AND id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")");
        $st->execute(array_merge([(int)$person_id], $ids));
        return $st->rowCount();
    }
}

// ---------- اقدام‌های مشترک لیست‌ها (ثبت بازگشت، حذف، ذخیره‌ی مشخصات شخص) ----------
// پارامتر به آدرس اضافه می‌کند و بخش #anchor را نگه می‌دارد
if (!function_exists('eql_url_add')) {
    function eql_url_add($url, $qs)
    {
        $hash = '';
        if (($p = strpos($url, '#')) !== false) { $hash = substr($url, $p); $url = substr($url, 0, $p); }
        return $url . (strpos($url, '?') === false ? '?' : '&') . $qs . $hash;
    }
}

// فرم کوچک «ثبت بازگشت» برای یک ردیف (تاریخ بازگشت پیش‌فرض امروز)
if (!function_exists('eql_return_form')) {
    function eql_return_form($item_id)
    {
        return '<form method="post" class="eql-ret-form" onsubmit="return confirm(\'بازگشت این مال ثبت شود؟\')">'
             . '<input type="hidden" name="action" value="eql_return"><input type="hidden" name="item_id" value="' . (int)$item_id . '">'
             . '<input type="text" name="return_at" value="' . e(to_jalali(date('Y-m-d'))) . '" inputmode="numeric" title="تاریخ بازگشت (شمسی)">'
             . '<button class="act-btn act-ok">ثبت بازگشت</button></form>';
    }
}

// اجرای اقدام‌های POST لیست‌ها ($person_id: در کارت پرونده فقط ردیف‌های همان شخص)؛
// اگر موفق باشد ریدایرکت می‌کند، وگرنه متن خطا را برمی‌گرداند ('' = اقدامی نبود)
if (!function_exists('eql_handle_post')) {
    function eql_handle_post($back, $person_id = 0)
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') return '';
        $act = (string)($_POST['action'] ?? '');

        // ذخیره‌ی نام پدر / معرف / مدارک شخص (فقط در کارت پرونده)
        if ($act === 'eql_save_info') {
            if (!$person_id) return '';
            eql_save_person_info($person_id, eql_clean_info($_POST));
            log_action('ذخیره مشخصات امانی شخص', 'شخص ' . (int)$person_id);
            header('Location: ' . eql_url_add($back, 'eql_info=1'));
            exit;
        }

        if (!in_array($act, ['eql_return', 'eql_delete'], true)) return '';
        $L = eql_load((int)($_POST['item_id'] ?? 0));
        if (!$L || ($person_id && (int)$L['person_id'] !== (int)$person_id)) return 'مورد پیدا نشد.';

        if ($act === 'eql_delete') {
            db()->prepare("DELETE FROM equipment_loan_items WHERE id = ?")->execute([$L['id']]);
            log_action('حذف مال امانی', log_pairs(['شخص' => person_name($L), 'مال' => eql_title($L), 'شماره اموال' => $L['asset_no'], 'تاریخ تحویل' => to_jalali($L['delivered_at'])]));
            header('Location: ' . eql_url_add($back, 'eql_deleted=1'));
            exit;
        }

        $txt = trim((string)($_POST['return_at'] ?? ''));
        $ret = $txt === '' ? date('Y-m-d') : parse_jalali($txt);
        if ($ret === false) return 'تاریخ بازگشت معتبر نیست. نمونه: ' . to_jalali(date('Y-m-d'));
        if ($ret < $L['delivered_at']) return 'تاریخ بازگشت نمی‌تواند قبل از تاریخ تحویل (' . to_jalali($L['delivered_at']) . ') باشد.';
        $u = db()->prepare("UPDATE equipment_loan_items SET returned_at = ? WHERE id = ? AND returned_at IS NULL");
        $u->execute([$ret, $L['id']]);
        if (!$u->rowCount()) return 'این مال قبلا برگشته است.';
        log_action('ثبت بازگشت مال امانی', log_pairs(['شخص' => person_name($L), 'مال' => eql_title($L), 'شماره اموال' => $L['asset_no'], 'تاریخ تحویل' => to_jalali($L['delivered_at']), 'تاریخ بازگشت' => to_jalali($ret)]));
        header('Location: ' . eql_url_add($back, 'eql_returned=1'));
        exit;
    }
}
