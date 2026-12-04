<?php
/**
 * پشتیبان‌گیری و بازیابی دیتابیس (تب «امنیت»)
 *
 *  backup_dir()              پوشه‌ی backups/ (بسته برای مرورگر؛ فقط با PHP و فقط برای مدیر خوانده می‌شود)
 *  backup_make_sql($path)    ساخت فایل SQL کامل (ساختار + داده‌ی همه‌ی جدول‌ها) بدون نیاز به mysqldump
 *  backup_make_zip($path)    فایل zip شامل database.sql + فایل‌های پیوست (uploads) ؛ نیاز به افزونه‌ی zip
 *  backup_save($with_files)  ساخت و نگه‌داشتن یک نسخه روی سرور؛ خروجی: [نام فایل|'' , خطا|'']
 *  backup_list()             فهرست نسخه‌های ذخیره‌شده روی سرور
 *  backup_restore($file)     بازیابی از .sql یا .zip ؛ قبلش خودکار یک نسخه‌ی «قبل از بازیابی» می‌سازد
 *
 * چرا خودمان نوشتیم؟ روی هاست اشتراکی و XAMPP همیشه mysqldump در دسترس نیست؛ ولی PDO هست.
 * قالب فایل: هر دستور دقیقا «یک خط» است (خط‌جدیدِ مقدارها escape می‌شود)؛ پس بازیابی ساده و امن می‌شود:
 * فقط خط‌هایی با چند پیشوند مجاز (DROP/CREATE TABLE ، INSERT ، SET) اجرا می‌شوند و هر چیز دیگر رد می‌شود.
 */

define('BACKUP_MARK', '-- CRM-BACKUP v1');

function backup_dir()
{
    $d = APP_ROOT . '/backups';
    if (!is_dir($d)) @mkdir($d, 0755, true);
    // بستن دسترسی مستقیم مرورگر (فایل پشتیبان شامل همه‌ی اطلاعات است)
    if (is_dir($d) && !is_file($d . '/.htaccess')) {
        @file_put_contents($d . '/.htaccess', "# پشتیبان‌ها فقط از طریق تنظیمات ← امنیت (مدیر) دانلود می‌شوند\nRequire all denied\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");
        @file_put_contents($d . '/index.html', '');
    }
    return $d;
}

// فقط جدول‌های واقعی (نه view)
function backup_tables()
{
    $out = [];
    foreach (db()->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM) as $r) $out[] = $r[0];
    return $out;
}

// یک مقدار برای نوشتن در SQL: همه‌چیز در یک خط
function backup_val($pdo, $v)
{
    if ($v === null) return 'NULL';
    return str_replace(["\r", "\n"], ['\\r', '\\n'], $pdo->quote((string)$v));
}

// ساخت فایل SQL؛ خروجی: true یا پیام خطا
function backup_make_sql($path)
{
    $pdo = db();
    $fh = @fopen($path, 'wb');
    if (!$fh) return 'نوشتن فایل پشتیبان ممکن نشد (دسترسی پوشه‌ی backups را بررسی کنید).';
    try {
        fwrite($fh, BACKUP_MARK . "\n-- app=" . APP_VERSION . " db=" . DB_NAME . " date=" . date('Y-m-d H:i:s') . "\n");
        fwrite($fh, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");
        foreach (backup_tables() as $t) {
            $row = $pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM);
            $create = preg_replace('/\s*\n\s*/', ' ', $row[1]);                 // چند خط ← یک خط
            fwrite($fh, "DROP TABLE IF EXISTS `$t`;\n" . $create . ";\n");
            $cols = []; foreach ($pdo->query("SHOW COLUMNS FROM `$t`")->fetchAll() as $c) $cols[] = '`' . $c['Field'] . '`';
            $head = "INSERT INTO `$t` (" . implode(',', $cols) . ") VALUES ";
            // دسته‌ای (۲۰۰ ردیف) خوانده می‌شود تا حافظه پر نشود
            for ($off = 0; ; $off += 200) {
                $rows = $pdo->query("SELECT * FROM `$t` LIMIT 200 OFFSET $off")->fetchAll(PDO::FETCH_NUM);
                if (!$rows) break;
                $vals = [];
                foreach ($rows as $r) $vals[] = '(' . implode(',', array_map(function ($v) use ($pdo) { return backup_val($pdo, $v); }, $r)) . ')';
                fwrite($fh, $head . implode(',', $vals) . ";\n");
                if (count($rows) < 200) break;
            }
        }
        fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n-- END\n");
    } catch (Exception $ex) {
        fclose($fh); @unlink($path);
        error_log('CRM backup failed: ' . $ex->getMessage());
        return 'ساخت پشتیبان با خطا روبه‌رو شد (جزئیات در لاگ سرور).';
    }
    fclose($fh);
    return true;
}

// فایل‌های پیوستی که باید داخل zip بیایند (نام تصادفی ۳۲ حرفی و لوگو)
function backup_upload_files()
{
    // [نام فایل در zip => مسیر واقعی]؛ هم فایل‌های زیرپوشه‌ای (uploads/3f/...) و هم قدیمیِ مستقیم، و لوگو
    $out = file_all_stored();
    $dir = rtrim(UPLOAD_DIR, '/\\');
    foreach ((array)@scandir($dir) as $f) {
        if (preg_match('/^logo_[a-f0-9]{12}\.(png|jpg|gif|webp)$/', $f) && is_file($dir . '/' . $f)) $out[$f] = $dir . '/' . $f;
    }
    return $out;
}

function backup_make_zip($path)
{
    if (!class_exists('ZipArchive')) return 'افزونه‌ی zip در PHP فعال نیست.';
    $tmp = $path . '.sql.tmp';
    $r = backup_make_sql($tmp);
    if ($r !== true) return $r;
    $z = new ZipArchive();
    if ($z->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) { @unlink($tmp); return 'ساخت فایل zip ممکن نشد.'; }
    $z->addFile($tmp, 'database.sql');
    foreach (backup_upload_files() as $name => $real) $z->addFile($real, 'uploads/' . $name);
    $z->close();
    @unlink($tmp);
    return true;
}

// ساخت یک نسخه و نگه‌داشتن آن روی سرور؛ خروجی [نام فایل, خطا]
function backup_save($with_files = false, $prefix = 'backup')
{
    $dir = backup_dir();
    if (!is_dir($dir) || !is_writable($dir)) return ['', 'پوشه‌ی backups قابل نوشتن نیست.'];
    $name = $prefix . '_' . date('Y-m-d_H-i-s') . '_' . bin2hex(random_bytes(3)) . ($with_files ? '.zip' : '.sql');
    $r = $with_files ? backup_make_zip($dir . '/' . $name) : backup_make_sql($dir . '/' . $name);
    return $r === true ? [$name, ''] : ['', $r];
}

// نام فایل پشتیبان معتبر (جلوگیری از پیمایش مسیر)
function backup_valid_name($n)
{
    return (bool)preg_match('/^[A-Za-z0-9_\-]+\.(sql|zip)$/', (string)$n);
}

function backup_list()
{
    $out = [];
    foreach ((array)glob(backup_dir() . '/*.{sql,zip}', GLOB_BRACE) as $f) {
        $out[] = ['name' => basename($f), 'size' => filesize($f), 'time' => filemtime($f)];
    }
    usort($out, function ($a, $b) { return $b['time'] <=> $a['time']; });
    return $out;
}

// قبل از اجرا، همه‌ی خط‌های SQL بررسی می‌شوند؛ فقط دستورهای شناخته‌شده‌ی خودِ پشتیبان مجازند.
function backup_check_line($line)
{
    return (bool)preg_match('/^(SET NAMES utf8mb4;|SET FOREIGN_KEY_CHECKS=[01];|DROP TABLE IF EXISTS `[A-Za-z0-9_]+`;|CREATE TABLE `[A-Za-z0-9_]+` |INSERT INTO `[A-Za-z0-9_]+` \()/', $line);
}

// بازیابی از مسیر یک فایل .sql یا .zip ؛ خروجی: [true, پیام] یا [false, خطا]
function backup_restore($file)
{
    $sqlfile = $file; $tmp_sql = null; $files_restored = 0;

    // zip: database.sql + uploads/
    if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'zip') {
        if (!class_exists('ZipArchive')) return [false, 'افزونه‌ی zip در PHP فعال نیست.'];
        $z = new ZipArchive();
        if ($z->open($file) !== true) return [false, 'فایل zip خراب است.'];
        $sql = $z->getFromName('database.sql');
        if ($sql === false) { $z->close(); return [false, 'فایل database.sql داخل zip نیست.'];}
        $tmp_sql = backup_dir() . '/_restore_' . bin2hex(random_bytes(4)) . '.sql.tmp';
        file_put_contents($tmp_sql, $sql); unset($sql);
        $sqlfile = $tmp_sql;
    } else {
        $z = null;
    }

    // ۱) اعتبارسنجی کل فایل قبل از اجرای هر دستور
    $fh = @fopen($sqlfile, 'rb');
    if (!$fh) return [false, 'خواندن فایل ممکن نشد.'];
    $first = rtrim((string)fgets($fh));
    if ($first !== BACKUP_MARK) { fclose($fh); if ($tmp_sql) @unlink($tmp_sql); return [false, 'این فایل، پشتیبان همین سامانه نیست (امضای فایل نادرست است).']; }
    $n = 1; $has_users = false;
    while (($line = fgets($fh)) !== false) {
        $n++; $line = rtrim($line, "\r\n");
        if ($line === '' || strncmp($line, '--', 2) === 0) continue;
        if (!backup_check_line($line) || substr($line, -1) !== ';') { fclose($fh); if ($tmp_sql) @unlink($tmp_sql); return [false, "خط $n فایل مجاز نیست؛ بازیابی انجام نشد و دیتابیس دست‌نخورده ماند."]; }
        if (strpos($line, 'CREATE TABLE `users`') === 0) $has_users = true;
    }
    fclose($fh);
    if (!$has_users) { if ($tmp_sql) @unlink($tmp_sql); return [false, 'جدول کاربران در این پشتیبان نیست.']; }

    // ۲) نسخه‌ی ایمنی از وضعیت فعلی
    list($safe, $e1) = backup_save(false, 'pre-restore');
    if ($e1) { if ($tmp_sql) @unlink($tmp_sql); return [false, 'ساخت نسخه‌ی ایمنی قبل از بازیابی انجام نشد: ' . $e1]; }

    // ۳) اجرا
    $pdo = db();
    try {
        $fh = fopen($sqlfile, 'rb'); $cnt = 0;
        while (($line = fgets($fh)) !== false) {
            $line = rtrim($line, "\r\n");
            if ($line === '' || strncmp($line, '--', 2) === 0) continue;
            $pdo->exec($line); $cnt++;
        }
        fclose($fh);
    } catch (Exception $ex) {
        error_log('CRM restore failed: ' . $ex->getMessage());
        if ($tmp_sql) @unlink($tmp_sql);
        return [false, 'بازیابی در میانه‌ی کار با خطا متوقف شد. نسخه‌ی ایمنی قبل از بازیابی: ' . $safe . ' (از همین صفحه می‌توانید آن را بازیابی کنید).'];
    }
    if ($tmp_sql) @unlink($tmp_sql);

    // ۴) فایل‌های پیوست (فقط نام‌های ایمن؛ هیچ مسیر یا پسوند دلخواهی پذیرفته نمی‌شود)
    if ($z) {
        $dir = rtrim(UPLOAD_DIR, '/\\');
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        for ($i = 0; $i < $z->numFiles; $i++) {
            $nm = $z->getNameIndex($i);
            if (strpos($nm, 'uploads/') !== 0) continue;
            $base = substr($nm, 8);
            if (!preg_match('/^([a-f0-9]{32}|logo_[a-f0-9]{12}\.(png|jpg|gif|webp))$/', $base)) continue;
            $data = $z->getFromIndex($i);
            $dest = preg_match('/^[a-f0-9]{32}$/', $base) ? file_path_of($base, true) : $dir . '/' . $base;      // فایل‌ها در زیرپوشه‌ی خودشان برمی‌گردند
            if ($dest && $data !== false && @file_put_contents($dest, $data) !== false) $files_restored++;
        }
        $z->close();
    }
    return [true, "بازیابی انجام شد ($cnt دستور" . ($files_restored ? "، $files_restored فایل پیوست" : '') . "). نسخه‌ی ایمنی قبل از بازیابی: $safe"];
}
