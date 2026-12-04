<?php
/**
 * فایل‌های پیوست اشخاص (عکس کارت ملی، رزومه و ...)
 *
 * فرمت‌های پشتیبانی‌شده: jpg jpeg png webp gif | pdf | docx xlsx pptx doc xls ppt | odt ods odp | txt csv rtf | zip rar 7z
 *
 * امنیت (خلاصه):
 *  - فقط پسوندهای فهرست سفید (UPLOAD_ALLOWED) و فقط وقتی «محتوای واقعی» فایل با پسوند می‌خواند (finfo + امضای فایل)
 *  - فایل با نام تصادفی و بدون پسوند در uploads/ ذخیره می‌شود؛ نام اصلی فقط در دیتابیس است
 *  - uploads/ با .htaccess بسته است؛ دانلود فقط با file_get.php (نیاز به ورود، nosniff، CSP، نوع فایل از فهرست خودمان)
 *  - اسکریپت‌ها، فایل‌های اجرایی، SVG/HTML و فایل‌های ماکرودار (docm, xlsm) هرگز مجاز نیستند
 *  - فایل‌های آفیس قدیمی (doc/xls/ppt) با ماکرو و فایل zip که داخلش فایل اجرایی/اسکریپت باشد رد می‌شوند
 *  - فایل‌ها هرگز روی سرور باز (extract) نمی‌شوند؛ فقط ذخیره و با دانلود اجباری تحویل داده می‌شوند
 *
 * تنظیمات اختیاری در config.php:
 *   define('UPLOAD_MAX_MB', 20);                                         // حداکثر حجم هر فایل
 *   define('UPLOAD_ALLOWED', 'jpg,png,pdf,docx,zip');                    // پسوندهای مجاز (پیش‌فرض: فهرست کامل زیر)
 *   define('UPLOAD_DIR', '/مسیر/خارج/از/وب/uploads');                    // (بهتر) پوشه‌ای بیرون از public_html
 */
if (!defined('UPLOAD_MAX_MB'))  define('UPLOAD_MAX_MB', 20);
// پیش‌فرض: تصویر، PDF، آفیس (جدید و قدیمی)، OpenDocument، متنی/CSV/RTF و فایل فشرده (zip, rar, 7z)
if (!defined('UPLOAD_ALLOWED')) define('UPLOAD_ALLOWED', 'jpg,jpeg,png,webp,gif,pdf,docx,xlsx,pptx,doc,xls,ppt,odt,ods,odp,txt,csv,rtf,zip,rar,7z');
if (!defined('UPLOAD_DIR'))     define('UPLOAD_DIR', APP_ROOT . '/uploads');

// همه پسوندهای شناخته‌شده: پسوند => [نوع (image|pdf|ooxml|ole|text) ، MIMEهای قابل قبول finfo ، MIME خروجی]
function file_types()
{
    $ooxml_zip = ['application/zip', 'application/x-zip-compressed', 'application/octet-stream'];
    return [
        'jpg'  => ['image', ['image/jpeg'], 'image/jpeg'],
        'jpeg' => ['image', ['image/jpeg'], 'image/jpeg'],
        'png'  => ['image', ['image/png'], 'image/png'],
        'webp' => ['image', ['image/webp'], 'image/webp'],
        'gif'  => ['image', ['image/gif'], 'image/gif'],
        'pdf'  => ['pdf',   ['application/pdf'], 'application/pdf'],
        'docx' => ['ooxml', array_merge(['application/vnd.openxmlformats-officedocument.wordprocessingml.document'], $ooxml_zip),
                   'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'xlsx' => ['ooxml', array_merge(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'], $ooxml_zip),
                   'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        'pptx' => ['ooxml', array_merge(['application/vnd.openxmlformats-officedocument.presentationml.presentation'], $ooxml_zip),
                   'application/vnd.openxmlformats-officedocument.presentationml.presentation'],
        // OpenDocument (LibreOffice): zip با فایل mimetype؛ اسکریپت/ماکرو (Basic/ ، Scripts/) رد می‌شود
        'odt'  => ['odf', array_merge(['application/vnd.oasis.opendocument.text'], $ooxml_zip), 'application/vnd.oasis.opendocument.text'],
        'ods'  => ['odf', array_merge(['application/vnd.oasis.opendocument.spreadsheet'], $ooxml_zip), 'application/vnd.oasis.opendocument.spreadsheet'],
        'odp'  => ['odf', array_merge(['application/vnd.oasis.opendocument.presentation'], $ooxml_zip), 'application/vnd.oasis.opendocument.presentation'],
        // فایل فشرده: فقط ذخیره می‌شود (هرگز باز نمی‌شود). zip: فهرست داخلش بررسی می‌شود؛ rar/7z: امضای فایل
        'zip'  => ['zip', ['application/zip', 'application/x-zip-compressed', 'application/x-zip', 'application/octet-stream'], 'application/zip'],
        'rar'  => ['sig', ['application/x-rar', 'application/vnd.rar', 'application/x-rar-compressed', 'application/octet-stream'], 'application/vnd.rar'],
        '7z'   => ['sig', ['application/x-7z-compressed', 'application/octet-stream'], 'application/x-7z-compressed'],
        // فرمت‌های قدیمی آفیس (ماکرو داخلشان تشخیص داده و رد می‌شود)
        'ppt'  => ['ole', ['application/vnd.ms-powerpoint', 'application/x-ole-storage', 'application/CDFV2', 'application/vnd.ms-office', 'application/msword'], 'application/vnd.ms-powerpoint'],
        'doc'  => ['ole', ['application/msword', 'application/x-ole-storage', 'application/CDFV2', 'application/vnd.ms-office'], 'application/msword'],
        'xls'  => ['ole', ['application/vnd.ms-excel', 'application/x-ole-storage', 'application/CDFV2', 'application/vnd.ms-office', 'application/msword'], 'application/vnd.ms-excel'],
        'txt'  => ['text',  ['text/plain'], 'text/plain; charset=utf-8'],
        'csv'  => ['text',  ['text/plain', 'text/csv', 'application/csv'], 'text/csv; charset=utf-8'],
        'rtf'  => ['rtf',   ['text/rtf', 'application/rtf', 'text/plain'], 'application/rtf'],
    ];
}

// حداکثر حجم هر فایل (مگابایت): مقدار «تنظیمات عمومی» اولویت دارد، بعد UPLOAD_MAX_MB در config.php
// (حد واقعی هم‌چنان از upload_max_filesize و post_max_size در php.ini بیشتر نمی‌شود؛ file_max_bytes() همه را در نظر می‌گیرد)
function upload_max_mb()
{
    $v = (int)setting('upload_max_mb', '0');
    return $v >= 1 ? min($v, 2048) : (int)UPLOAD_MAX_MB;
}

// پسوندهای مجاز فعلی (فقط اشتراک تنظیمات و فهرست شناخته‌شده)
function file_allowed_exts()
{
    $want = array_filter(array_map('trim', explode(',', strtolower(UPLOAD_ALLOWED))));
    return array_values(array_intersect($want, array_keys(file_types())));
}

// حداکثر حجم مؤثر (بایت): کمترین مقدار بین تنظیم برنامه و محدودیت‌های php.ini
function file_max_bytes()
{
    $ini = function ($k) {
        $v = trim((string)ini_get($k)); if ($v === '') return PHP_INT_MAX;
        $n = (float)$v; $u = strtolower(substr($v, -1));
        if ($u === 'g') $n *= 1073741824; elseif ($u === 'm') $n *= 1048576; elseif ($u === 'k') $n *= 1024;
        return $n > 0 ? (int)$n : PHP_INT_MAX;
    };
    return (int)min(upload_max_mb() * 1048576, $ini('upload_max_filesize'), $ini('post_max_size') - 65536);
}

function file_size_text($b)
{
    if ($b >= 1048576) return round($b / 1048576, 1) . ' مگابایت';
    return max(1, round($b / 1024)) . ' کیلوبایت';
}

// پسوند فایل (حروف کوچک) از نام
function file_ext($name)
{
    return strtolower(pathinfo((string)$name, PATHINFO_EXTENSION));
}

/**
 * بررسی فایل آپلودشده. خروجی: '' اگر سالم است، وگرنه پیام خطا (فارسی)
 */
function file_validate($tmp, $name, $size)
{
    $ext = file_ext($name);
    $types = file_types();
    if ($ext === '' || !in_array($ext, file_allowed_exts(), true)) {
        return 'این نوع فایل مجاز نیست. فرمت‌های مجاز: ' . implode('، ', file_allowed_exts());
    }
    // نام‌هایی مثل shell.php.jpg : هیچ بخشی از نام نباید پسوند اجرایی باشد
    if (preg_match('/\.(php\d?|phtml|phar|pl|py|cgi|sh|exe|bat|cmd|com|js|jsx|html?|svg|htaccess|ini)(\.|$)/i', $name)) {
        return 'نام فایل مجاز نیست.';
    }
    if ($size <= 0) return 'فایل خالی است.';
    if ($size > file_max_bytes()) return 'حجم فایل بیشتر از ' . file_size_text(file_max_bytes()) . ' است.';

    list($kind, $mimes) = $types[$ext];
    $fi = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string)$fi->file($tmp);
    if (!in_array($mime, $mimes, true)) return 'محتوای فایل با فرمت «' . $ext . '» نمی‌خواند.';

    $head = (string)file_get_contents($tmp, false, null, 0, 8);
    switch ($kind) {
        case 'image':
            if (@getimagesize($tmp) === false) return 'تصویر معتبر نیست.';
            break;
        case 'pdf':
            if (strncmp($head, '%PDF-', 5) !== 0) return 'فایل PDF معتبر نیست.';
            break;
        case 'ooxml':
            // docx/xlsx یک zip است؛ باید [Content_Types].xml داشته باشد و vbaProject.bin (ماکرو) نداشته باشد
            if (strncmp($head, "PK", 2) !== 0) return 'فایل آفیس معتبر نیست.';
            if (class_exists('ZipArchive')) {
                $z = new ZipArchive();
                if ($z->open($tmp) !== true || $z->locateName('[Content_Types].xml') === false) return 'فایل آفیس معتبر نیست.';
                for ($i = 0; $i < $z->numFiles; $i++) {
                    if (stripos($z->getNameIndex($i), 'vbaProject') !== false) { $z->close(); return 'فایل‌های دارای ماکرو مجاز نیستند.'; }
                }
                $z->close();
            }
            break;
        case 'ole':
            if (strncmp($head, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1", 8) !== 0) return 'فایل آفیس معتبر نیست.';
            // ماکرو (VBA) در فایل‌های قدیمی: نام استریم‌ها در فایل به‌صورت UTF-16 ذخیره است
            $data = (string)file_get_contents($tmp);
            if (strpos($data, "_\0V\0B\0A\0_\0P\0R\0O\0J\0E\0C\0T") !== false || strpos($data, "\0M\0a\0c\0r\0o\0s\0") !== false) {
                return 'فایل‌های دارای ماکرو مجاز نیستند.';
            }
            break;
        case 'odf':
            // OpenDocument: zip با mimetype درست و بدون اسکریپت/ماکرو
            if (strncmp($head, "PK", 2) !== 0) return 'فایل معتبر نیست.';
            if (class_exists('ZipArchive')) {
                $z = new ZipArchive();
                if ($z->open($tmp) !== true) return 'فایل معتبر نیست.';
                $mt = (string)$z->getFromName('mimetype');
                if (strpos($mt, 'application/vnd.oasis.opendocument.') !== 0) { $z->close(); return 'فایل معتبر نیست.'; }
                for ($i = 0; $i < $z->numFiles; $i++) {
                    if (preg_match('#^(Basic|Scripts)/#i', $z->getNameIndex($i))) { $z->close(); return 'فایل‌های دارای ماکرو مجاز نیستند.'; }
                }
                $z->close();
            }
            break;
        case 'zip':
            // فایل zip: فقط ذخیره می‌شود؛ اگر داخلش فایل اجرایی/اسکریپت باشد یا مسیر مشکوک (../) داشته باشد رد می‌شود
            if (strncmp($head, "PK", 2) !== 0) return 'فایل zip معتبر نیست.';
            if (class_exists('ZipArchive')) {
                $z = new ZipArchive();
                if ($z->open($tmp) !== true) return 'فایل zip معتبر یا سالم نیست.';
                $bad = '/\.(exe|dll|bat|cmd|com|scr|pif|msi|sys|vbs|vbe|js|jse|wsf|wsh|ps1|psm1|hta|cpl|lnk|reg|jar|php\d?|phtml|phar|sh|py|pl|cgi)$/i';
                for ($i = 0; $i < $z->numFiles; $i++) {
                    $n = (string)$z->getNameIndex($i);
                    if (preg_match('#(^|[/\\\\])\.\.([/\\\\]|$)#', $n)) { $z->close(); return 'فایل zip حاوی مسیر نامعتبر است.'; }
                    if (preg_match($bad, $n)) { $z->close(); return 'فایل zip حاوی فایل اجرایی یا اسکریپت است («' . basename($n) . '») و مجاز نیست.'; }
                }
                $z->close();
            }
            break;
        case 'sig':
            // rar و 7z: بررسی امضای ابتدای فایل
            $sigs = ['rar' => "Rar!\x1A\x07", '7z' => "7z\xBC\xAF\x27\x1C"];
            if (strncmp($head, $sigs[$ext], strlen($sigs[$ext])) !== 0) return 'فایل فشرده معتبر نیست.';
            break;
        case 'rtf':
            if (strncmp($head, '{\\rtf', 5) !== 0) return 'فایل RTF معتبر نیست.';
            break;
        case 'text':
            if (strpos((string)file_get_contents($tmp, false, null, 0, 65536), "\0") !== false) return 'فایل متنی معتبر نیست.';
            break;
    }
    return '';
}

// مسیر روی دیسک (نام ذخیره‌شده فقط 32 حرف hex است؛ هر چیز دیگر رد می‌شود)
/*
 * پوشه‌بندی فایل‌های آپلودی (برای سرعت):
 * همه‌ی فایل‌ها در یک پوشه باشند، با هزاران فایل باز کردن/جستجوی پوشه کند می‌شود. نام فایل‌ها تصادفی (hex) است، پس دو حرف اولِ نام
 * را زیرپوشه می‌گیریم: uploads/3f/3fa9... (حداکثر 256 زیرپوشه با توزیع یکنواخت). فایل‌های قدیمی که هنوز مستقیم در uploads/ هستند
 * همچنان پیدا می‌شوند (سازگاری)؛ تنظیمات ← امنیت ← «مرتب‌سازی فایل‌های قدیمی» آن‌ها را به زیرپوشه می‌برد.
 * $for_write = true: زیرپوشه ساخته می‌شود و مسیر جدید (برای ذخیره) برگردانده می‌شود.
 */
function file_path_of($stored, $for_write = false)
{
    if (!preg_match('/^[a-f0-9]{32}$/', (string)$stored)) return null;
    $root  = rtrim(UPLOAD_DIR, '/\\');
    $shard = $root . '/' . substr($stored, 0, 2);
    $new   = $shard . '/' . $stored;
    if ($for_write) {
        if (!is_dir($shard)) @mkdir($shard, 0750, true);
        return $new;
    }
    if (is_file($new)) return $new;
    $flat = $root . '/' . $stored;                       // محل قدیمی
    return is_file($flat) ? $flat : $new;
}
// انتقال فایل‌های قدیمیِ مستقیم‌در‌uploads به زیرپوشه‌ها؛ خروجی: تعداد فایل منتقل‌شده
function file_migrate_flat($limit = 5000)
{
    $root = rtrim(UPLOAD_DIR, '/\\');
    $n = 0;
    foreach ((array)@scandir($root) as $f) {
        if ($n >= $limit) break;
        if (!preg_match('/^[a-f0-9]{32}$/', $f) || !is_file($root . '/' . $f)) continue;
        $dest = file_path_of($f, true);
        if ($dest && !is_file($dest) && @rename($root . '/' . $f, $dest)) $n++;
    }
    return $n;
}
// همه‌ی فایل‌های آپلودی (قدیمی و زیرپوشه‌ای): [نام => مسیر کامل]
function file_all_stored()
{
    $root = rtrim(UPLOAD_DIR, '/\\');
    $out = [];
    foreach ((array)@scandir($root) as $f) {
        if ($f === '.' || $f === '..') continue;
        if (preg_match('/^[a-f0-9]{32}$/', $f) && is_file($root . '/' . $f)) $out[$f] = $root . '/' . $f;
        elseif (preg_match('/^[a-f0-9]{2}$/', $f) && is_dir($root . '/' . $f)) {
            foreach ((array)@scandir($root . '/' . $f) as $g) if (preg_match('/^[a-f0-9]{32}$/', $g)) $out[$g] = $root . '/' . $f . '/' . $g;
        }
    }
    return $out;
}
function file_unlink($stored)
{
    $p = file_path_of($stored);
    if ($p && is_file($p)) @unlink($p);
}

// آیکون ساده برای نوع فایل
function file_icon($ext)
{
    $t = file_types()[$ext][0] ?? '';
    return ['image' => '🖼️', 'pdf' => '📕', 'ooxml' => '📄', 'ole' => '📄', 'odf' => '📄', 'text' => '📝', 'rtf' => '📝', 'zip' => '🗜️', 'sig' => '🗜️'][$t] ?? '📎';
}

/* ======================================================================
 *  پیوست‌های چندفایلی یک رکورد (اموال و ...): توابع عمومی fl_*
 *  جدول باید ستون‌های id ، <fk> ، title ، original_name ، stored_name ، ext ، size ، created_by داشته باشد.
 *  فهرست جدول‌های مجاز ثابت است (نام جدول هرگز از کاربر نمی‌آید).
 * ====================================================================== */
function fl_tables()
{
    return [
        'asset_files'   => 'asset_id',
        'project_files' => 'project_id',
        'stp_files'     => 'plan_id',
    ];
}

function fl_list($table, $id)
{
    $fk = fl_tables()[$table] ?? null;
    if (!$fk) return [];
    $st = db()->prepare("SELECT * FROM `$table` WHERE `$fk` = ? ORDER BY id");
    $st->execute([(int)$id]);
    return $st->fetchAll();
}

// $_FILES['files'] (چندتایی) ← لیست؛ ورودی خالی نادیده گرفته می‌شود
function fl_uploaded_list($key = 'files')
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

function fl_clean_name($n)
{
    return mb_substr(trim(preg_replace('/[\x00-\x1F\x7F\\\\\/]+/u', '', basename(str_replace('\\', '/', (string)$n)))), 0, 200);
}

// همه‌ی فایل‌ها قبل از ذخیره‌ی رکورد بررسی می‌شوند؛ خروجی '' یا اولین خطا
function fl_check(array $list)
{
    foreach ($list as $f) {
        $orig = fl_clean_name($f['name']);
        if ($f['error'] !== UPLOAD_ERR_OK) return 'آپلود «' . $orig . '» انجام نشد (حجم از حد مجاز سرور بیشتر است یا خطای آپلود).';
        if (!is_uploaded_file($f['tmp'])) return 'درخواست نامعتبر است.';
        $e = file_validate($f['tmp'], $orig, $f['size']);
        if ($e !== '') return '«' . $orig . '»: ' . $e;
    }
    return '';
}

// ذخیره‌ی فایل‌های بررسی‌شده؛ $titles (اختیاری) عنوان هر فایل به ترتیب؛ خروجی: نام اصلی فایل‌های ذخیره‌شده
function fl_store($table, $id, array $list, array $titles = [])
{
    $fk = fl_tables()[$table] ?? null;
    if (!$fk) return [];
    $saved = [];
    foreach (array_values($list) as $i => $f) {
        $orig = fl_clean_name($f['name']);
        $stored = bin2hex(random_bytes(16));
        $dest = file_path_of($stored, true);
        if (!$dest || !move_uploaded_file($f['tmp'], $dest)) continue;
        @chmod($dest, 0640);
        $title = mb_substr(trim((string)($titles[$i] ?? '')), 0, 150);
        db()->prepare("INSERT INTO `$table` (`$fk`, title, original_name, stored_name, ext, size, created_by) VALUES (?,?,?,?,?,?,?)")
            ->execute([(int)$id, $title !== '' ? $title : $orig, $orig, $stored, file_ext($orig), $f['size'], me_id()]);
        $saved[] = $orig;
    }
    return $saved;
}

// حذف یک پیوست (فقط اگر مال همین رکورد باشد)؛ خروجی نام اصلی یا ''
function fl_delete($table, $id, $file_id)
{
    $fk = fl_tables()[$table] ?? null;
    if (!$fk) return '';
    $st = db()->prepare("SELECT * FROM `$table` WHERE id = ? AND `$fk` = ?");
    $st->execute([(int)$file_id, (int)$id]);
    if (!($f = $st->fetch())) return '';
    db()->prepare("DELETE FROM `$table` WHERE id = ?")->execute([$f['id']]);
    file_unlink($f['stored_name']);
    return $f['original_name'];
}

// حذف همه‌ی پیوست‌ها از دیسک (قبل از حذف رکورد اصلی)؛ خروجی نام فایل‌ها
function fl_purge($table, $id)
{
    $names = [];
    foreach (fl_list($table, $id) as $f) { file_unlink($f['stored_name']); $names[] = $f['original_name']; }
    return $names;
}

// ارسال یک پیوست برای نمایش/دانلود (صدازننده باید ورود را بررسی کرده باشد)
function fl_send($table, $file_id)
{
    if (!isset(fl_tables()[$table])) { http_response_code(404); die('فایل پیدا نشد.'); }
    $st = db()->prepare("SELECT * FROM `$table` WHERE id = ?");
    $st->execute([(int)$file_id]);
    $f = $st->fetch();
    $path = $f ? file_path_of($f['stored_name']) : null;
    $type = $f ? (file_types()[$f['ext']] ?? null) : null;
    if (!$f || !$path || !is_file($path) || !$type) { http_response_code(404); die('فایل پیدا نشد.'); }
    $fk = fl_tables()[$table];
    $ctx = [];
    if ($table === 'asset_files') {
        $q = db()->prepare("SELECT asset_no, title FROM assets WHERE id = ?");
        $q->execute([(int)$f[$fk]]);
        if ($a = $q->fetch()) $ctx = [$a['asset_no'], $a['title']];
    } elseif ($table === 'project_files') {
        $q = db()->prepare("SELECT code, title FROM projects_items WHERE id = ?");
        $q->execute([(int)$f[$fk]]);
        if ($a = $q->fetch()) $ctx = [$a['code'], $a['title']];
    } elseif ($table === 'stp_files') {
        $q = db()->prepare("SELECT period_label, title FROM stp_plans WHERE id = ?");
        $q->execute([(int)$f[$fk]]);
        if ($a = $q->fetch()) $ctx = [$a['period_label'], $a['title']];
    }
    $base = trim((string)$f['title']) !== '' ? $f['title'] : pathinfo((string)$f['original_name'], PATHINFO_FILENAME);
    $name = dl_name(array_merge($ctx, [$base]), $f['ext']);               // نام مرتبط با رکورد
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
