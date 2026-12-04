<?php
/**
 * درون‌ریزی اشخاص از فایل اکسل (.xlsx)
 *   persons_io.php?t=import       (این فایل را persons_io.php صدا می‌زند) فرم آپلود + راهنما
 *   persons_io.php?t=import&sample=1   دانلود فایل نمونه (با چند ردیف مثال)
 *
 * ستون‌ها از روی «عنوان ستون ردیف اول» شناخته می‌شوند (ترتیب مهم نیست)؛ ستون‌های ناشناخته نادیده گرفته می‌شوند.
 * قاعده‌ی فیلدهای اجباری: هر فیلد متنیِ اجباری (نام و نام‌خانوادگی / نام شرکت، و هر فیلدی که در تنظیمات عمومی اجباری شده)
 * اگر در اکسل خالی بود با «-» پر می‌شود تا ردیف رد نشود. (شماره‌ی تلفن، تاریخ و دسته‌بندی را نمی‌شود با «-» پر کرد؛ خالی می‌مانند.)
 * کد/شناسه‌ی ملی تکراری (که قبلا در بانک هست) ردیف را رد می‌کند و در گزارش می‌آید.
 * هر ردیف جدا ذخیره می‌شود؛ خرابیِ یک ردیف باقی را متوقف نمی‌کند.
 */
require_once INC_DIR . '/core/functions.php';
require_once INC_DIR . '/lib/xlsx_read.php';
require_login();

// ستون‌های فایل: کلید داخلی => [عنوان در نمونه، شکل‌های قابل‌قبول عنوان]
$COLS = [
    'type'          => ['نوع', ['نوع', 'نوعشخص', 'حقیقیحقوقی']],
    'first_name'    => ['نام', ['نام']],
    'last_name'     => ['نام خانوادگی', ['نامخانوادگی', 'فامیل', 'فامیلی']],
    'father_name'   => ['نام پدر', ['نامپدر', 'پدر']],
    'company_name'  => ['نام شرکت', ['نامشرکت', 'نامشرکتموسسه', 'شرکت', 'موسسه', 'نامموسسه']],
    'national_code' => ['کد ملی', ['کدملی', 'شناسهملی', 'کدملیشناسهملی', 'کدشناسهملی']],
    'phones'        => ['شماره‌ها', ['شمارهها', 'شماره', 'موبایل', 'تلفن', 'شمارهتماس', 'شمارههایتماس']],
    'category'      => ['دسته‌بندی', ['دستهبندی', 'دسته', 'دستهبندیها']],
    'birth_date'    => ['تاریخ تولد', ['تاریختولد', 'تولد', 'تاریختولدشمسی']],
    'address'       => ['آدرس', ['آدرس', 'نشانی']],
    'notes'         => ['توضیحات', ['توضیحات', 'یادداشت', 'توضیح']],
];
$norm = function ($s) { return preg_replace('/[\s\x{200C}\x{200B}\-_\(\)\/،:]+/u', '', str_replace(['ي', 'ك'], ['ی', 'ک'], (string)$s)); };

// ---------- فایل نمونه ----------
if (isset($_GET['sample'])) {
    $h = array_map(function ($c) { return $c[0]; }, array_values($COLS));
    $cats = array_values(person_categories());
    $c1 = $cats[0] ?? ''; $c2 = $cats[1] ?? $c1;
    $rows = [
        ['حقیقی', 'علی', 'رضایی', 'محمد', '', '0012345678', '09121234567، 09351234567', $c1, '1370/05/21', 'تهران، خیابان آزادی', 'نمونه‌ی شخص حقیقی با دو شماره'],
        ['حقیقی', 'مریم', 'احمدی', '', '', '', '09131112233', trim($c1 . '، ' . $c2, '، '), '', '', 'چند دسته‌بندی را با «،» جدا کنید'],
        ['حقوقی', '', '', '', 'شرکت نمونه', '10101234567', '02188776655', '', '', 'اصفهان', 'برای حقوقی «نام شرکت» را پر کنید'],
        ['', 'رضا', '', '', '', '', '', '', '', '', 'نوع خالی = حقیقی؛ نام‌خانوادگی خالی اگر اجباری باشد با «-» پر می‌شود'],
    ];
    xlsx_send('فایل نمونه درون‌ریزی اشخاص', 'اشخاص', $h, $rows);     // خروجی را می‌فرستد و تمام می‌کند
}

$report = null; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $f = $_FILES['file'] ?? null;
    if (!$f || (int)$f['error'] !== UPLOAD_ERR_OK) $err = 'فایلی انتخاب نشد یا آپلود نشد (حجم از حد سرور بیشتر است؟).';
    elseif (strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)) !== 'xlsx') $err = 'فقط فایل اکسل با پسوند .xlsx پذیرفته می‌شود (در اکسل: Save As ← Excel Workbook).';
    elseif ($f['size'] > 5 * 1024 * 1024) $err = 'حجم فایل بیشتر از 5 مگابایت است.';
    else {
        list($rows, $rerr) = xlsx_read($f['tmp_name'], 5000);
        if (!$rows) $err = $rerr ?: 'فایل خالی است.';
        else {
            // نگاشت ستون‌ها از روی ردیف عنوان
            $map = [];
            foreach ($rows[0] as $ci => $title) {
                $t = $norm($title);
                foreach ($COLS as $key => $c) {
                    if (!isset($map[$key]) && in_array($t, array_map($norm, $c[1]), true)) { $map[$key] = $ci; break; }
                }
            }
            if (!isset($map['first_name']) && !isset($map['company_name'])) {
                $err = 'ستون «نام» یا «نام شرکت» در ردیف اول پیدا نشد. فایل نمونه را دانلود و از همان عنوان‌ها استفاده کنید.';
            } else {
                $report = ['ok' => 0, 'skip' => 0, 'dash' => 0, 'problems' => [], 'warn' => $rerr];
                $cats_ok = person_categories();
                $pdo = db();
                $ins = $pdo->prepare("INSERT INTO persons (type, first_name, last_name, birth_date, father_name, company_name, national_code, category, address, notes, created_by)
                                      VALUES (:type, :first_name, :last_name, :birth_date, :father_name, :company_name, :national_code, :category, :address, :notes, :created_by)");
                $dupq = $pdo->prepare("SELECT id, type, first_name, last_name, company_name FROM persons WHERE national_code = ? LIMIT 1");
                $seen_codes = [];
                $names_log = [];

                foreach (array_slice($rows, 1, null, true) as $ri => $r) {
                    $get = function ($k) use ($map, $r) { return isset($map[$k]) ? trim((string)($r[$map[$k]] ?? '')) : ''; };
                    $line = $ri + 1;                                               // شماره‌ی ردیف در اکسل
                    if (trim(implode('', $r)) === '') continue;                    // ردیف کاملا خالی

                    $d = [];
                    foreach (['first_name', 'last_name', 'father_name', 'company_name', 'national_code', 'address', 'notes'] as $k) $d[$k] = $get($k);
                    $tx = $norm($get('type'));
                    $d['type'] = ($tx === 'حقوقی' || $tx === 'legal' || ($tx === '' && $d['company_name'] !== '' && $d['first_name'] === '' && $d['last_name'] === '')) ? 'legal' : 'real';
                    $notes = [];

                    // نوع شخص: فیلدهای نامربوط خالی می‌شوند
                    if ($d['type'] === 'real')  $d['company_name'] = '';
                    else { $d['first_name'] = ''; $d['last_name'] = ''; $d['father_name'] = ''; }

                    // کد ملی: ردیف عددیِ بدون صفر ابتدا (اکسل صفر را می‌خورد) تکمیل می‌شود
                    $len = $d['type'] === 'legal' ? 11 : 10;
                    $d['national_code'] = fa_to_en($d['national_code']);
                    if (preg_match('/^\d+$/', $d['national_code']) && strlen($d['national_code']) < $len) $d['national_code'] = str_pad($d['national_code'], $len, '0', STR_PAD_LEFT);
                    if ($d['national_code'] !== '' && !preg_match('/^\d{' . $len . '}$/', $d['national_code'])) {
                        $notes[] = 'کد ملی «' . $d['national_code'] . '» معتبر نبود و خالی ثبت شد';
                        $d['national_code'] = '';
                    }

                    // تاریخ تولد (فقط حقیقی)
                    $birth = null; $bt = $d['type'] === 'real' ? $get('birth_date') : '';
                    if ($bt !== '') {
                        $b = parse_jalali(fa_to_en($bt));
                        if ($b === false || $b > date('Y-m-d')) $notes[] = 'تاریخ تولد «' . $bt . '» معتبر نبود و خالی ثبت شد'; else $birth = $b;
                    }

                    // دسته‌بندی‌ها (چندتایی؛ جداکننده: ، , ; | یا خط جدید). فقط موارد تعریف‌شده در تنظیمات
                    $cl = [];
                    foreach (preg_split('/[،,;|\n]+/u', $get('category')) as $c) {
                        $c = trim($c);
                        if ($c === '') continue;
                        if (isset($cats_ok[$c])) $cl[] = $c; else $notes[] = 'دسته‌بندی «' . $c . '» در تنظیمات نیست و نادیده گرفته شد';
                    }
                    $d['category'] = cats_store($cl);

                    // شماره‌ها
                    $phones = [];
                    foreach (preg_split('/[،,;|\n]+/u', $get('phones')) as $ph) {
                        $ph = trim($ph);
                        if ($ph === '') continue;
                        $c = clean_phone($ph);
                        if ($c !== false && preg_match('/^9\d{9}$/', $c)) $c = '0' . $c;      // اکسل صفر ابتدای موبایل را می‌اندازد
                        if ($c === false) { $notes[] = 'شماره «' . $ph . '» معتبر نبود'; continue; }
                        if (!in_array(phone_key($c), array_map('phone_key', $phones), true)) $phones[] = $c;
                    }

                    // فیلدهای اجباری خالی ← «-»
                    $dashed = [];
                    foreach (['first_name', 'last_name', 'company_name', 'father_name', 'national_code', 'address', 'notes'] as $k) {
                        if ($d[$k] !== '') continue;
                        $only = (field_defs('general')['fields'][$k]['only'] ?? null);
                        if ($only !== null && $only !== $d['type']) continue;               // مخصوص نوع دیگر
                        $must = in_array($k, ['first_name', 'last_name', 'company_name'], true) || field_required('general', $k);
                        if ($must) { $d[$k] = '-'; $dashed[] = field_defs('general')['fields'][$k]['label']; }
                    }
                    if ($dashed) { $report['dash']++; $notes[] = 'با «-» پر شد: ' . implode('، ', array_map(function ($x) { return preg_replace('/\s*\(.*\)$/u', '', $x); }, $dashed)); }

                    // کد ملی تکراری (در بانک یا داخل همین فایل) ← رد ردیف
                    if ($d['national_code'] !== '' && $d['national_code'] !== '-') {
                        $dupq->execute([$d['national_code']]);
                        $o = $dupq->fetch();
                        if ($o || isset($seen_codes[$d['national_code']])) {
                            $report['skip']++;
                            $report['problems'][] = "ردیف $line: رد شد — کد/شناسه‌ی ملی " . $d['national_code'] . ($o ? ' قبلا برای «' . person_name($o) . '» ثبت شده است.' : ' در همین فایل تکراری است.');
                            continue;
                        }
                    }

                    try {
                        $pdo->beginTransaction();
                        $ins->execute($d + ['birth_date' => $birth, 'created_by' => me_id()]);
                        $pid = (int)$pdo->lastInsertId();
                        $pp = $pdo->prepare("INSERT INTO person_phones (person_id, number) VALUES (?, ?)");
                        foreach ($phones as $num) $pp->execute([$pid, $num]);
                        update_search_text($pid, $pdo);
                        $pdo->commit();
                        if ($d['national_code'] !== '') $seen_codes[$d['national_code']] = true;
                        $report['ok']++;
                        if (count($names_log) < 30) $names_log[] = person_name($d);
                    } catch (Throwable $ex) {
                        if ($pdo->inTransaction()) $pdo->rollBack();
                        error_log('CRM import row ' . $line . ': ' . $ex->getMessage());
                        $report['skip']++;
                        $report['problems'][] = "ردیف $line: ذخیره نشد (خطای دیتابیس).";
                        continue;
                    }
                    foreach ($notes as $n) $report['problems'][] = "ردیف $line: $n";
                }
                log_action('درون‌ریزی اشخاص از اکسل', log_pairs(['فایل' => $f['name'], 'ثبت‌شده' => $report['ok'], 'ردشده' => $report['skip'], 'پرشده با «-»' => $report['dash'],
                    'نمونه' => implode('، ', $names_log) . ($report['ok'] > 30 ? ' ...' : '')]));
            }
        }
    }
}

$page_title = 'درون‌ریزی اشخاص از اکسل';
require INC_DIR . '/ui/header.php';
?>
<div class="head"><h2>درون‌ریزی و برون‌بری اشخاص</h2><a class="btn light" href="persons.php">بازگشت به اشخاص</a></div>
<div class="chkgrp" style="margin:0 0 12px">
    <a class="btn" style="padding:6px 18px" href="persons_io.php?t=import">درون‌ریزی</a>
    <a class="btn light" style="padding:6px 18px" href="persons_io.php?t=export">برون‌بری</a>
</div>

<?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>

<?php if ($report): ?>
<div class="card">
    <h3 style="margin-top:0">نتیجه</h3>
    <p class="ok"><?= (int)$report['ok'] ?> شخص ثبت شد<?= $report['dash'] ? ' (' . (int)$report['dash'] . ' ردیف دارای فیلد خالیِ پر‌شده با «-»)' : '' ?>.</p>
    <?php if ($report['skip']): ?><p class="error"><?= (int)$report['skip'] ?> ردیف رد شد.</p><?php endif; ?>
    <?php if ($report['warn']): ?><p class="error"><?= e($report['warn']) ?></p><?php endif; ?>
    <?php if ($report['problems']): ?>
        <h4>ملاحظات (<?= count($report['problems']) ?>)</h4>
        <div style="max-height:320px;overflow:auto"><ul style="margin:0">
            <?php foreach (array_slice($report['problems'], 0, 300) as $pr): ?><li><?= e($pr) ?></li><?php endforeach; ?>
            <?php if (count($report['problems']) > 300): ?><li>... و <?= count($report['problems']) - 300 ?> مورد دیگر</li><?php endif; ?>
        </ul></div>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="card">
    <form method="post" action="persons_io.php?t=import" enctype="multipart/form-data" class="stack">
        <label>فایل اکسل (.xlsx)</label>
        <input type="file" name="file" accept=".xlsx" required>
        <button class="btn" style="width:auto">درون‌ریزی</button>
        <a href="persons_import.php?sample=1">⬇ دانلود فایل نمونه</a>
    </form>
    <h4>راهنما</h4>
    <ul>
        <li>ردیف اول باید عنوان ستون‌ها باشد (ترتیب مهم نیست): نوع، نام، نام خانوادگی، نام پدر، نام شرکت، کد ملی، شماره‌ها، دسته‌بندی، تاریخ تولد، آدرس، توضیحات.</li>
        <li>فقط ستون «نام» (یا «نام شرکت» برای حقوقی) لازم است. نوع خالی = حقیقی.</li>
        <li>چند شماره یا چند دسته‌بندی را با «،» جدا کنید. دسته‌بندی باید در تنظیمات عمومی تعریف شده باشد.</li>
        <li>فیلد اجباریِ خالی با «-» پر می‌شود. کد ملی تکراری ردیف را رد می‌کند. حداکثر 5000 ردیف و 5 مگابایت.</li>
    </ul>
</div>
<?php require INC_DIR . '/ui/footer.php'; ?>
