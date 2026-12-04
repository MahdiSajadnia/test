<?php
/**
 * توابع مشترک ماژول «مکاتبات»: تنظیمات، شماره‌گذاری، چیدمان نامه و ذخیره در بایگانی.
 *
 * ساخت خود فایل Word با کتابخانه مشترک inc/lib/docx.php انجام می‌شود (docx_p ، docx_table ، docx_save)؛
 * این فایل فقط «چیدمان نامه» را مشخص می‌کند.
 * فایل‌های ساخته‌شده با نام تصادفی ۳۲ حرفی در همان پوشه uploads/ برنامه ذخیره می‌شوند (بسته با .htaccess)
 * و فقط از طریق کارت «مکاتبات» پرونده گیرنده (با ورود کاربر) دانلود می‌شوند.
 */

/* ---------------------------------------------------------------------
 *  تنظیمات ماژول (کلیدهای correspondence.*) با مقدار پیش‌فرض
 * ------------------------------------------------------------------- */
if (!function_exists('corr_conf')) {
    function corr_conf()
    {
        return [
            'signer'       => setting('correspondence.signer', ''),
            'signer_title' => setting('correspondence.signer_title', ''),
            'top'          => setting('correspondence.top', 'به نام خدا'),
            'greeting'     => setting('correspondence.greeting', 'با سلام و احترام'),
            'closing'      => setting('correspondence.closing', 'با تشکر و احترام'),
            'footer'       => setting('correspondence.footer', ''),
            'font'         => setting('correspondence.font', 'B Nazanin'),
            'font_size'    => max(9, min(20, (int)setting('correspondence.font_size', '13'))),   // اندازه قلم A4 (A5 کمی کوچک‌تر)
            'digits'       => setting('correspondence.digits', 'fa') === 'en' ? 'en' : 'fa',
            // روشن/خاموش‌کردن بخش‌های فایل Word (پیش‌فرض همه روشن؛ مدیر هر کدام را نخواست خاموش می‌کند)
            'show_top'     => setting('correspondence.show_top', '1') === '1',        // «به نام خدا»
            'show_org'     => setting('correspondence.show_org', '1') === '1',        // نام موسسه (سربرگ)
            'show_numdate' => setting('correspondence.show_numdate', '1') === '1',    // تاریخ و شماره
            'show_labels'  => setting('correspondence.show_labels', '1') === '1',     // برچسب «تاریخ:» و «شماره:» (بدون آن فقط مقدار؛ مناسب کاغذ سربرگ‌دار)
            'show_rule'    => setting('correspondence.show_rule', '1') === '1',       // خط زیر سربرگ
            'show_greeting'=> setting('correspondence.show_greeting', '1') === '1',   // «با سلام و احترام»
            'show_closing' => setting('correspondence.show_closing', '1') === '1',    // «با تشکر و احترام»
            'show_signer'  => setting('correspondence.show_signer', '1') === '1',     // امضا
            'show_cc'      => setting('correspondence.show_cc', '1') === '1',         // رونوشت
            'page_numbers' => setting('correspondence.page_numbers', '1') === '1',    // شماره صفحه
            'page_format'  => setting('correspondence.page_format', 'of') === 'n' ? 'n' : 'of',
            'head_space'   => max(0, min(12, (float)str_replace(',', '.', setting('correspondence.head_space', '0')))),   // فضای خالی سربرگ چاپی (سانتی‌متر)
            'justify'      => setting('correspondence.justify', '1') === '1',         // متن بند‌ها «تراز دوطرفه»
        ];
    }
}

// حاشیه‌های هر کاغذ (سانتی‌متر) از تنظیمات: correspondence.margin_a4 = «بالا,راست,پایین,چپ». پیش‌فرض‌ها: A4 = 2 سانتی‌متر ، A5 = 1.5 سانتی‌متر
if (!function_exists('corr_margins_cm')) {
    function corr_margins_cm($size)
    {
        $def = $size === 'a5' ? '1.5,1.5,1.5,1.5' : '2,2,2,2';
        $v = array_map(function ($x) { return str_replace(',', '.', trim($x)); }, explode(';', str_replace(['،', ' '], [';', ''], (string)setting('correspondence.margin_' . $size, str_replace(',', ';', $def)))));
        $d = array_map('floatval', explode(',', $def));
        $out = [];
        for ($i = 0; $i < 4; $i++) $out[] = isset($v[$i]) && is_numeric($v[$i]) ? max(0, min(8, (float)$v[$i])) : $d[$i];
        return $out;                                                   // [بالا, راست, پایین, چپ] سانتی‌متر
    }
}
// همان حاشیه‌ها به twip برای docx
if (!function_exists('corr_margins_twip')) {
    function corr_margins_twip($size)
    {
        return array_map(function ($cm) { return (int)round($cm * 567); }, corr_margins_cm($size));
    }
}

// اندازه‌های کاغذ (از کتابخانه مشترک)
if (!function_exists('corr_sizes')) {
    function corr_sizes()
    {
        return docx_sizes();
    }
}

// عنوان‌های پیشنهادی گیرنده (لیست پیشنهاد داخل فرم)
if (!function_exists('corr_titles')) {
    function corr_titles()
    {
        return ['جناب آقای', 'سرکار خانم', 'جناب آقای دکتر', 'سرکار خانم دکتر', 'مدیریت محترم', 'ریاست محترم', 'هیئت مدیره محترم'];
    }
}

// نوع نامه: «خارجه» (صادره؛ فایل Word دارد) یا «وارده» (دریافتی)
if (!defined('CORR_OUT')) { define('CORR_OUT', 'خارجه'); define('CORR_IN', 'وارده'); }
if (!function_exists('corr_dir')) {
    function corr_dir($v)
    {
        return $v === CORR_IN ? CORR_IN : CORR_OUT;
    }
}

// شماره نامه بعدی: خارجه «سال/شماره‌ی سه‌رقمی» ، وارده «IN-سال/شماره»؛ شمارنده هر نوع و هر سال شمسی جدا ذخیره می‌شود
if (!function_exists('corr_next_number')) {
    function corr_next_number($ymd, $dir = CORR_OUT)
    {
        $y   = (int)substr(to_jalali($ymd), 0, 4);
        $in  = ($dir === CORR_IN);
        $key = ($in ? 'correspondence.seq_in.' : 'correspondence.seq.') . $y;
        $n   = (int)setting($key, '0') + 1;
        save_setting($key, (string)$n);
        return ($in ? 'IN-' : '') . $y . '/' . sprintf('%03d', $n);
    }
}

// متن کامل لاگ یک نامه (برای لاگ فعالیت و پیام‌رسان‌ها): نوع، شماره، تاریخ، طرف مقابل، موضوع، توضیحات، پیوست‌ها
if (!function_exists('corr_log_text')) {
    function corr_log_text(array $form, array $person, $no, $date, array $added = [], array $removed = [])
    {
        $in = (($form['direction'] ?? CORR_OUT) === CORR_IN);
        $t  = ($in ? 'فرستنده: ' : 'گیرنده: ') . person_name($person) . ' | شماره: ' . $no . ' | تاریخ: ' . to_jalali($date) . ' | موضوع: ' . $form['subject'];
        if (!empty($form['description'])) $t .= ' | توضیحات: ' . mb_substr(preg_replace('/\s+/u', ' ', $form['description']), 0, 150);
        if ($added)   $t .= ' | پیوست افزوده: ' . implode('، ', $added);
        if ($removed) $t .= ' | پیوست حذف‌شده: ' . implode('، ', $removed);
        return $t;
    }
}

/* ---------------------------------------------------------------------
 *  فایل‌های پیوست نامه (جدول correspondence_files)
 *  همان قواعد امنیتی فایل‌های پیوست اشخاص: فقط پسوند مجاز + بررسی محتوای واقعی (file_validate)،
 *  نام تصادفی روی دیسک، دانلود فقط با ورود کاربر (کارت مکاتبات پرونده شخص: ?corr_file=ID)
 * ------------------------------------------------------------------- */
if (!function_exists('corr_files_of')) {
    function corr_files_of($letter_id)
    {
        $st = db()->prepare("SELECT * FROM correspondence_files WHERE letter_id = ? ORDER BY id");
        $st->execute([(int)$letter_id]);
        return $st->fetchAll();
    }
}

// آرایه‌ی $_FILES['files'] (چندتایی) ← لیست فایل‌های انتخاب‌شده؛ ورودی خالی نادیده گرفته می‌شود
if (!function_exists('corr_uploaded_list')) {
    function corr_uploaded_list($key = 'files')
    {
        $out = [];
        $f = $_FILES[$key] ?? null;
        if (!$f || !is_array($f['name'])) return $out;
        foreach ($f['name'] as $i => $name) {
            if ((int)$f['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
            $out[] = ['name' => (string)$name, 'tmp' => $f['tmp_name'][$i], 'size' => (int)$f['size'][$i], 'error' => (int)$f['error'][$i]];
        }
        return $out;
    }
}

// قبل از ثبت نامه، همه‌ی فایل‌ها بررسی می‌شوند؛ خروجی '' یا اولین خطا (تا نامه‌ی نصفه ثبت نشود)
if (!function_exists('corr_files_check')) {
    function corr_files_check(array $list)
    {
        foreach ($list as $f) {
            $orig = mb_substr(trim(preg_replace('/[\x00-\x1F\x7F\\\\\/]+/u', '', basename(str_replace('\\', '/', $f['name'])))), 0, 200);
            if ($f['error'] !== UPLOAD_ERR_OK) return 'آپلود «' . $orig . '» انجام نشد (حجم از حد مجاز سرور بیشتر است یا خطای آپلود).';
            if (!is_uploaded_file($f['tmp'])) return 'درخواست نامعتبر است.';
            $e = file_validate($f['tmp'], $orig, $f['size']);
            if ($e !== '') return '«' . $orig . '»: ' . $e;
        }
        return '';
    }
}

// ذخیره‌ی فایل‌های بررسی‌شده؛ خروجی: لیست نام اصلی فایل‌های ذخیره‌شده (برای لاگ)
if (!function_exists('corr_files_store')) {
    function corr_files_store($letter_id, array $list)
    {
        $dir = rtrim(UPLOAD_DIR, '/\\');
        if (!is_dir($dir)) @mkdir($dir, 0750, true);
        $saved = [];
        foreach ($list as $f) {
            $orig = mb_substr(trim(preg_replace('/[\x00-\x1F\x7F\\\\\/]+/u', '', basename(str_replace('\\', '/', $f['name'])))), 0, 200);
            $stored = bin2hex(random_bytes(16));
            $dest = file_path_of($stored, true);
            if (!$dest || !move_uploaded_file($f['tmp'], $dest)) continue;
            @chmod($dest, 0640);
            db()->prepare("INSERT INTO correspondence_files (letter_id, original_name, stored_name, ext, size, created_by) VALUES (?,?,?,?,?,?)")
                ->execute([(int)$letter_id, $orig, $stored, file_ext($orig), $f['size'], me_id()]);
            $saved[] = $orig;
        }
        return $saved;
    }
}

// حذف یک پیوست (فقط اگر مال همین نامه باشد)؛ خروجی نام اصلی یا ''
if (!function_exists('corr_file_delete')) {
    function corr_file_delete($file_id, $letter_id)
    {
        $st = db()->prepare("SELECT * FROM correspondence_files WHERE id = ? AND letter_id = ?");
        $st->execute([(int)$file_id, (int)$letter_id]);
        if (!($f = $st->fetch())) return '';
        db()->prepare("DELETE FROM correspondence_files WHERE id = ?")->execute([$f['id']]);
        file_unlink($f['stored_name']);
        return $f['original_name'];
    }
}

// حذف همه‌ی پیوست‌های یک نامه از دیسک (قبل از حذف خود نامه؛ ردیف‌ها با CASCADE پاک می‌شوند)
if (!function_exists('corr_files_purge')) {
    function corr_files_purge($letter_id)
    {
        $names = [];
        foreach (corr_files_of($letter_id) as $f) { file_unlink($f['stored_name']); $names[] = $f['original_name']; }
        return $names;
    }
}

// ارسال یک پیوست برای دانلود (نیاز به ورود در صفحه‌ی صدازننده)؛ فقط پیوستِ نامه‌ای که برای همین شخص است
if (!function_exists('corr_send_file')) {
    function corr_send_file($file_id, $person_id)
    {
        $st = db()->prepare("SELECT f.* FROM correspondence_files f JOIN correspondence c ON c.id = f.letter_id WHERE f.id = ? AND c.person_id = ?");
        $st->execute([(int)$file_id, (int)$person_id]);
        $f = $st->fetch();
        $path = $f ? file_path_of($f['stored_name']) : null;
        $type = $f ? (file_types()[$f['ext']] ?? null) : null;
        if (!$f || !$path || !is_file($path) || !$type) { http_response_code(404); die('فایل پیدا نشد.'); }
        $lq = db()->prepare("SELECT direction, letter_no, subject FROM correspondence WHERE id = ?");
        $lq->execute([(int)$f['letter_id']]);
        $lr = $lq->fetch() ?: [];
        $name = dl_name(['پیوست نامه ' . corr_dir($lr['direction'] ?? ''), $lr['letter_no'] ?? '', $lr['subject'] ?? '', pathinfo((string)$f['original_name'], PATHINFO_FILENAME)], $f['ext']);
        $inline = ($type[0] === 'image') && empty($_GET['dl']);
        session_write_close();
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: ' . $type[2]);
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; sandbox");
        header('Cache-Control: private, no-store');
        header('Content-Length: ' . filesize($path));
        dl_header($name, $inline);
        readfile($path);
        exit;
    }
}

/* ---------------------------------------------------------------------
 *  چیدمان نامه و ساخت یک فایل docx
 *  $L = ردیف نامه + recipient_name ؛ $size = a4 | a5 ؛ $dest = مسیر فایل خروجی
 *  خروجی: '' اگر موفق بود، وگرنه متن خطا
 * ------------------------------------------------------------------- */
if (!function_exists('corr_build_docx')) {
    function corr_build_docx(array $L, $size, $dest)
    {
        $sz = docx_sizes()[$size] ?? null;
        if (!$sz) return 'اندازه کاغذ نامعتبر است.';

        $cf    = corr_conf();
        $base  = round($cf['font_size'] * $sz['scale'], 1);               // اندازه قلم این کاغذ
        $ctx   = docx_ctx(['font' => $cf['font'], 'size' => $base, 'digits' => $cf['digits']]);
        $mg    = corr_margins_twip($size);                                // حاشیه‌ی همین کاغذ (تنظیمات ماژول)
        $width = docx_width($size, $mg);
        $in    = (corr_dir($L['direction'] ?? '') === CORR_IN);

        $body = '';

        // فضای خالی بالای صفحه برای کاغذ سربرگ‌دار (سانتی‌متر ← خط خالی)
        if ($cf['head_space'] > 0) {
            $body .= docx_p('', ['after' => 0, 'line' => (int)round($cf['head_space'] * 567), 'lineRule' => 'exact'], $ctx);
        }

        // بالای صفحه: «به نام خدا» وسط‌چین
        if ($cf['show_top'] && trim($cf['top']) !== '') {
            $body .= docx_p($cf['top'], ['jc' => 'center', 'after' => 120, 'size' => $base - 1], $ctx);
        }

        // ردیف سربرگ: سمت راست نام موسسه ، سمت چپ تاریخ و شماره (مثل نمونه: بالا-چپ) ؛ زیرش خط جداکننده
        $right = $cf['show_org'] ? docx_p(org_name(), ['bold' => true, 'size' => $base + 2, 'after' => 0], $ctx) : '';
        $lab_d = $cf['show_labels'] ? 'تاریخ: ' : '';
        $lab_n = $cf['show_labels'] ? 'شماره: ' : '';
        // تاریخ و شماره: چسبیده به لبه‌ی چپ، کمترین فاصله‌ی سطرها، قلم 9؛ ترتیب: شماره بالا، تاریخ پایین
        // (در پاراگراف راست‌به‌چپ، jc=right یعنی «سمت چپ صفحه»)
        $nd = ['after' => 0, 'before' => 0, 'line' => 240, 'size' => 9, 'jc' => 'right'];
        $left  = $cf['show_numdate'] ? docx_p($lab_n . $L['letter_no'], $nd, $ctx) . docx_p($lab_d . to_jalali($L['letter_date']), $nd, $ctx) : '';
        $lw    = min(45, max(15, (int)ceil(3000 / max(1, $width) * 100)));          // ستون باریک (حدود 5 سانتی‌متر) تا نام موسسه جا داشته باشد
        if ($right !== '' || $left !== '') {
            $body .= docx_table([[$right, 100 - $lw], [$left, $lw]], $width);
            if ($cf['show_rule']) $body .= docx_rule();
        }

        // گیرنده و موضوع
        $to = trim(($L['recipient_title'] ?? '') . ' ' . $L['recipient_name']);
        $body .= docx_p($to, ['bold' => true, 'after' => 60, 'keep' => true], $ctx);
        $body .= docx_p('موضوع: ' . $L['subject'], ['bold' => true, 'after' => 160, 'keep' => true], $ctx);

        // متن نامه (بندها بین صفحه‌ها شکسته می‌شوند؛ تک‌خط معلق در ابتدا/انتهای صفحه نمی‌ماند)
        if ($cf['show_greeting'] && trim($cf['greeting']) !== '') {
            $body .= docx_p($cf['greeting'], ['after' => 80, 'keep' => true], $ctx);
        }
        foreach (preg_split('/\R/u', (string)$L['body']) as $line) {
            $line = trim($line);
            if ($line === '') continue;
            $body .= docx_p($line, ['jc' => $cf['justify'] ? 'both' : '', 'first' => 284, 'after' => 100], $ctx);
        }
        if ($cf['show_closing'] && trim($cf['closing']) !== '') {
            $body .= docx_p($cf['closing'], ['after' => 120, 'before' => 80, 'keep' => true], $ctx);
        }

        // امضا: سمت چپ صفحه (سلول دوم)، وسط‌چین؛ با عبارت پایان همراه می‌ماند (در صفحه‌ی جدا نمی‌افتد)
        $signer = trim((string)$L['signer']);
        $stitle = trim((string)$L['signer_title']);
        if ($cf['show_signer'] && !$in && ($signer !== '' || $stitle !== '')) {
            $sig = ($signer !== '' ? docx_p($signer, ['jc' => 'center', 'bold' => true, 'after' => 0, 'keep' => true], $ctx) : '')
                 . ($stitle !== '' ? docx_p($stitle, ['jc' => 'center', 'after' => 0], $ctx) : '');
            $body .= docx_table([['', 55], [$sig, 45]], $width);
        }

        // رونوشت
        $cc = array_values(array_filter(array_map('trim', preg_split('/\R/u', (string)$L['cc']))));
        if ($cf['show_cc'] && $cc) {
            $body .= docx_p('رونوشت:', ['bold' => true, 'before' => 160, 'after' => 20, 'size' => $base - 1, 'keep' => true], $ctx);
            foreach ($cc as $c) {
                $body .= docx_p('- ' . $c, ['after' => 0, 'size' => $base - 1, 'line' => 276], $ctx);
            }
        }

        // پایین هر صفحه: آدرس/تلفن (تنظیمات) + شماره صفحه («صفحه 1 از 3» یا «1»)
        return docx_save($body, $dest, $size, $ctx, $cf['footer'], ['margins' => $mg, 'page_numbers' => $cf['page_numbers'], 'page_format' => $cf['page_format']]);
    }
}

/* ---------------------------------------------------------------------
 *  فایل Word ذخیره نمی‌شود: هر بار که کاربر «دانلود» را می‌زند، فایل از روی اطلاعات نامه (و تنظیمات فعلی) در لحظه
 *  ساخته می‌شود، در یک فایل موقت سیستم‌عامل نوشته می‌شود، برای مرورگر فرستاده می‌شود و بلافاصله پاک می‌شود.
 *  (ستون‌های file_a4 / file_a5 فقط برای نسخه‌های قدیمی مانده‌اند؛ فایل‌های قدیمی با corr_purge_legacy پاک می‌شوند.)
 * ------------------------------------------------------------------- */

// یک نامه همراه با نام گیرنده؛ null اگر نبود
if (!function_exists('corr_load')) {
    function corr_load($letter_id, $person_id = 0)
    {
        $sql = "SELECT c.*, p.type, p.first_name, p.last_name, p.company_name
                FROM correspondence c JOIN persons p ON p.id = c.person_id WHERE c.id = ?" . ($person_id ? ' AND c.person_id = ?' : '');
        $st = db()->prepare($sql);
        $st->execute($person_id ? [(int)$letter_id, (int)$person_id] : [(int)$letter_id]);
        $L = $st->fetch();
        if (!$L) return null;
        $L['recipient_name'] = person_name($L);
        return $L;
    }
}

// ساخت فایل Word در لحظه و ارسال برای دانلود. خروجی: متن خطا (در صورت موفقیت اجرا همین‌جا تمام می‌شود)
if (!function_exists('corr_send_docx')) {
    function corr_send_docx(array $L, $size)
    {
        if (!class_exists('ZipArchive')) return 'افزونه zip در PHP فعال نیست (php.ini: extension=zip).';
        $tmp = tempnam(sys_get_temp_dir(), 'corr');
        if ($tmp === false) return 'فایل موقت ساخته نشد.';
        $err = corr_build_docx($L, $size, $tmp);
        if ($err !== '' || !is_file($tmp) || filesize($tmp) === 0) {
            @unlink($tmp);
            return $err !== '' ? $err : 'فایل ساخته نشد.';
        }
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        header('Content-Length: ' . filesize($tmp));
        dl_header(corr_download_name($L, $size));
        readfile($tmp);
        @unlink($tmp);                                     // هیچ فایلی روی سرور نمی‌ماند
        exit;
    }
}

// پاک‌کردن فایل‌های Word که نسخه‌های قبلی در uploads/ ذخیره کرده بودند (یک نامه)
if (!function_exists('corr_purge_legacy')) {
    function corr_purge_legacy(array $L)
    {
        if (empty($L['file_a4']) && empty($L['file_a5'])) return;
        file_unlink($L['file_a4']);
        file_unlink($L['file_a5']);
        db()->prepare("UPDATE correspondence SET file_a4 = NULL, file_a5 = NULL WHERE id = ?")->execute([(int)$L['id']]);
    }
}

// نام فایل دانلودی (ASCII + نام فارسی)
if (!function_exists('corr_download_name')) {
    function corr_download_name(array $L, $size)
    {
        // «نامه خارجه - 1405-001 - گیرنده - موضوع - A4.docx»
        return dl_name(['نامه ' . corr_dir($L['direction'] ?? ''), $L['letter_no'] ?? '', $L['recipient_name'] ?? '', $L['subject'] ?? '', strtoupper($size)], 'docx');
    }
}
