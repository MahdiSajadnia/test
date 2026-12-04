<?php
/**
 * کتابخانه رسانه (مثل وردپرس) + آپلود لحظه‌ای
 *  - فایل به‌محض انتخاب آپلود می‌شود و در جدول media می‌نشیند (هنوز به رکوردی وصل نیست).
 *  - با ذخیره‌ی فرم، media_claim() فایل‌ها را به رکورد (پرونده/مال/نامه) وصل می‌کند (فایل روی دیسک جابه‌جا نمی‌شود).
 *  - media.php همه‌ی فایل‌ها را (وصل‌شده و نشده) نشان می‌دهد؛ جستجو و تغییر عنوان دارد.
 */

// جدول‌هایی که فایل دارند: کلید = جدول ؛ مقدار = [ستون رکورد والد ، برچسب ، آدرس والد (%d = شناسه)]
function media_sources()
{
    return [
        'person_files'          => ['person_id', 'پرونده شخص',  'person.php?id=%d#files'],
        'asset_files'           => ['asset_id',  'اموال',        'module_page.php?m=assets&p=add_permanent&edit=%d'],
        'correspondence_files'  => ['letter_id', 'مکاتبات',      'module_page.php?m=correspondence&p=new&edit=%d'],
    ];
}

function media_ensure()
{
    static $done = false;
    if ($done) return;
    $pdo = db();
    // در تراکنش فعال هرگز DDL اجرا نشود؛ چون MySQL/InnoDB تراکنش را خودکار commit می‌کند و باعث خطای PDO می‌شود
    if ($pdo->inTransaction()) return;
    $done = true;
    if (!$pdo->query("SHOW TABLES LIKE 'media'")->fetch()) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS media (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(150) NOT NULL,
            original_name VARCHAR(200) NOT NULL,
            stored_name CHAR(32) NOT NULL,
            ext VARCHAR(10) NOT NULL,
            size BIGINT NOT NULL DEFAULT 0,
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if ($pdo->query("SHOW TABLES LIKE 'correspondence_files'")->fetch()) {
        try { add_column($pdo, 'correspondence_files', 'title', "VARCHAR(150) NOT NULL DEFAULT ''"); } catch (Throwable $e) { /* نادیده گرفته می‌شود */ }
    }
}

// ذخیره‌ی یک فایل آپلودشده ($_FILES[...] تکی) در media؛ خروجی [ردیف | null, خطا]
function media_store_upload(array $f, $title = '')
{
    media_ensure();
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $msgs = [UPLOAD_ERR_INI_SIZE => 'حجم فایل بیشتر از حد مجاز سرور است.', UPLOAD_ERR_FORM_SIZE => 'حجم فایل زیاد است.',
                 UPLOAD_ERR_PARTIAL => 'فایل ناقص دریافت شد؛ دوباره تلاش کنید.', UPLOAD_ERR_NO_FILE => 'فایلی انتخاب نشده است.',
                 UPLOAD_ERR_NO_TMP_DIR => 'پوشه موقت سرور موجود نیست.', UPLOAD_ERR_CANT_WRITE => 'ذخیره روی دیسک ممکن نشد.'];
        return [null, $msgs[$f['error'] ?? 0] ?? 'آپلود ناموفق بود.'];
    }
    if (!is_uploaded_file($f['tmp_name'])) return [null, 'درخواست نامعتبر است.'];
    $orig = fl_clean_name($f['name']);
    $err = file_validate($f['tmp_name'], $orig, (int)$f['size']);
    if ($err !== '') return [null, $err];
    $dir = rtrim(UPLOAD_DIR, '/\\');
    if (!is_dir($dir) && !@mkdir($dir, 0750, true)) return [null, 'پوشه ذخیره‌سازی ساخته نشد.'];
    $stored = bin2hex(random_bytes(16));
    $dest = file_path_of($stored, true);
    if (!$dest || !move_uploaded_file($f['tmp_name'], $dest)) return [null, 'ذخیره فایل ممکن نشد. دسترسی نوشتن پوشه uploads را بررسی کنید.'];
    @chmod($dest, 0640);
    $title = trim(preg_replace('/\s+/u', ' ', (string)$title));
    if ($title === '') $title = pathinfo($orig, PATHINFO_FILENAME);
    $title = mb_substr($title, 0, 150);
    $ext = file_ext($orig);
    db()->prepare("INSERT INTO media (title, original_name, stored_name, ext, size, created_by) VALUES (?,?,?,?,?,?)")
        ->execute([$title, $orig, $stored, $ext, (int)$f['size'], me_id()]);
    return [['id' => (int)db()->lastInsertId(), 'title' => $title, 'name' => $orig, 'size' => (int)$f['size'], 'ext' => $ext], ''];
}

// فایل‌های لحظه‌ای را به رکورد وصل می‌کند. $ids = $_POST['media_ids'] ، $titles = $_POST['media_title'] (کلید = شناسه)
// فقط فایل‌هایی که همین کاربر آپلود کرده (ادمین: همه). خروجی: نام اصلی فایل‌های وصل‌شده
function media_claim($table, $parent_id, $ids, $titles = [])
{
    $src = media_sources()[$table] ?? null;
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)$ids))));
    if (!$src || !$ids) return [];
    media_ensure();
    $fk = $src[0];
    $names = [];
    foreach ($ids as $mid) {
        $st = db()->prepare("SELECT * FROM media WHERE id = ?");
        $st->execute([$mid]);
        $m = $st->fetch();
        if (!$m || (!is_admin() && (int)$m['created_by'] !== me_id())) continue;
        $t = mb_substr(trim((string)(((array)$titles)[$mid] ?? '')), 0, 150);
        if ($t === '') $t = $m['title'];
        db()->prepare("INSERT INTO `$table` (`$fk`, title, original_name, stored_name, ext, size, created_by) VALUES (?,?,?,?,?,?,?)")
            ->execute([(int)$parent_id, $t, $m['original_name'], $m['stored_name'], $m['ext'], $m['size'], $m['created_by']]);
        db()->prepare("DELETE FROM media WHERE id = ?")->execute([$mid]);
        $names[] = $m['original_name'];
    }
    return $names;
}

// وقتی فرم با خطا برگشت: فایل‌های لحظه‌ایِ قبلاً آپلودشده دوباره در فیلد نشان داده شوند (attribute آماده‌ی HTML)
function media_prefill_attr()
{
    $ids = array_filter(array_map('intval', (array)($_POST['media_ids'] ?? [])));
    if (!$ids) return '';
    media_ensure();
    $in = implode(',', $ids);
    $rows = db()->query("SELECT id, title, original_name AS name, ext, size FROM media WHERE id IN ($in)" . (is_admin() ? '' : ' AND created_by = ' . (int)me_id()))->fetchAll();
    foreach ($rows as &$r) { if (isset($_POST['media_title'][$r['id']])) $r['title'] = mb_substr(trim((string)$_POST['media_title'][$r['id']]), 0, 150); $r['id'] = (int)$r['id']; $r['size'] = (int)$r['size']; }
    return $rows ? ' data-prefill="' . e(json_encode($rows, JSON_UNESCAPED_UNICODE)) . '"' : '';
}

// یک فایل از هر جدول (media یا جدول‌های media_sources) ← ردیف + [جدول]
function media_find($src, $id)
{
    media_ensure();
    if ($src !== 'media' && !isset(media_sources()[$src])) return null;
    $st = db()->prepare("SELECT * FROM `$src` WHERE id = ?");
    $st->execute([(int)$id]);
    $f = $st->fetch();
    return $f ?: null;
}

// ارسال فایل برای نمایش/دانلود (ورود قبلاً بررسی شده)
function media_send($src, $id, $dl = false)
{
    $f = media_find($src, $id);
    $path = $f ? file_path_of($f['stored_name']) : null;
    $type = $f ? (file_types()[$f['ext']] ?? null) : null;
    if (!$f || !$path || !is_file($path) || !$type) { http_response_code(404); die('فایل پیدا نشد.'); }
    $base = trim((string)($f['title'] ?? '')) !== '' ? $f['title'] : pathinfo((string)$f['original_name'], PATHINFO_FILENAME);
    $name = dl_name([$base], $f['ext']);
    $inline = ($type[0] === 'image') && !$dl;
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

// همه‌ی فایل‌ها (UNION) با جستجو؛ خروجی [ردیف‌ها ، کل]
function media_query($q, $kind, $page, $per)
{
    media_ensure();
    $parts = [];
    $parts[] = "SELECT 'media' AS src, id, title, original_name, ext, size, created_by, created_at, 0 AS parent FROM media";
    foreach (media_sources() as $t => $s) {
        if (!db()->query("SHOW TABLES LIKE '$t'")->fetch()) continue;
        $parts[] = "SELECT '$t' AS src, id, title, original_name, ext, size, created_by, created_at, `{$s[0]}` AS parent FROM `$t`";
    }
    $where = []; $par = [];
    $q = trim(normalize_fa($q));
    foreach (preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY) as $i => $w) {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $w) . '%';
        $where[] = "(title LIKE :a$i OR original_name LIKE :b$i)";
        $par["a$i"] = $like; $par["b$i"] = $like;
    }
    $img = []; $doc = [];
    foreach (file_types() as $ext => $t) { if ($t[0] === 'image') $img[] = "'" . $ext . "'"; else $doc[] = "'" . $ext . "'"; }
    if ($kind === 'image' && $img) $where[] = 'ext IN (' . implode(',', $img) . ')';
    if ($kind === 'doc' && $doc)   $where[] = 'ext IN (' . implode(',', $doc) . ')';
    if ($kind === 'free')          $where[] = "src = 'media'";
    $sql = 'FROM (' . implode(' UNION ALL ', $parts) . ') u' . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
    $c = db()->prepare("SELECT COUNT(*) $sql"); $c->execute($par);
    $total = (int)$c->fetchColumn();
    $st = db()->prepare("SELECT * $sql ORDER BY created_at DESC, id DESC LIMIT " . (int)$per . ' OFFSET ' . (int)(($page - 1) * $per));
    $st->execute($par);
    return [$st->fetchAll(), $total];
}
