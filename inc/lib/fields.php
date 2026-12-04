<?php
/**
 * مدیریت فیلدها (اجباری/اختیاری + مقدار پیش‌فرض)
 *
 * ایده: هر «محدوده» (scope) یک مجموعه فیلد دارد:
 *   general  = مشخصات اشخاص (جدول persons)         ← تعریف در person_fields() همین فایل
 *   <module> = فیلدهای یک ماژول (مثلا donations)   ← کلیدهای table و fields در module.php ماژول
 *
 * تعریف هر فیلد (آرایه):
 *   label     عنوان فارسی
 *   kind      text (پیش‌فرض) | textarea | number | date | select
 *   options   (برای select) [مقدار => عنوان] ، یا تابعی که همین آرایه را برمی‌گرداند (برای لیست‌هایی که در تنظیمات ویرایش می‌شوند)
 *   required  آیا به‌صورت پیش‌فرض اجباری است؟
 *   locked    همیشه اجباری است و در تنظیمات قابل تغییر نیست (مثل نام)
 *   only      فقط برای یک نوع شخص (real یا legal)؛ فقط در محدوده general
 *   mode      حالت پیش‌فرض مقدار اولیه (none | fixed | last | today)
 *   default   مقدار ثابت پیش‌فرض (برای mode = fixed، تا وقتی در تنظیمات چیزی ذخیره نشده؛ مثل وضعیت «در انتظار»)
 *   legacy    کلید تنظیم قدیمی که اگر چیزی ذخیره نشده بود به‌عنوان مقدار ثابت خوانده شود
 *   nodefault این فیلد مقدار پیش‌فرض ندارد (مثل شماره‌ها)
 *
 * تنظیمات کاربر در جدول settings با کلید  <scope>.fields  به‌صورت JSON ذخیره می‌شود:
 *   {"city": {"req":0, "mode":"fixed", "val":"سبزوار"}, ...}
 *
 * حالت‌های مقدار پیش‌فرض (فقط هنگام «ایجاد» اعمال می‌شود، نه ویرایش):
 *   none  = خالی      fixed = مقدار ثابت      last = آخرین مقدار ثبت‌شده در دیتابیس برای همین فیلد
 *   today = تاریخ امروز (فقط فیلد تاریخ)
 */

// متن چندخطی → آرایه‌ی تمیز (هر خط یک مورد؛ خط خالی و تکراری حذف می‌شود، حداکثر ۱۰۰ نویسه)
function category_lines($text)
{
    $out = [];
    foreach (preg_split('/\R/u', (string)$text) ?: [] as $line) {
        $line = mb_substr(trim(str_replace('|', ' ', $line)), 0, 100);   // «|» جداکننده‌ی داخلی دسته‌بندی‌هاست؛ در نام مجاز نیست
        if ($line !== '' && !in_array($line, $out, true)) {
            $out[] = $line;
        }
    }
    return $out;
}

// ---------- دسته‌بندی چندتایی ----------
// یک شخص می‌تواند چند دسته‌بندی داشته باشد. در ستون persons.category با جداکننده‌ی «|» و دو سر بسته ذخیره می‌شود: |خیر|پزشک|
// (دو سرِ بسته یعنی جستجوی دقیق با LIKE '%|خیر|%' ممکن است؛ «خیر» با «خیرین» اشتباه نمی‌شود.)
// مقدار تک‌کلمه‌ای قدیمی («خیر») و مقدار پیش‌فرض فیلد هم خوانده می‌شوند.
function cats_parse($raw)
{
    $out = [];
    foreach (explode('|', (string)$raw) as $c) {
        $c = trim($c);
        if ($c !== '' && !in_array($c, $out, true)) $out[] = $c;
    }
    return $out;
}
// آرایه ← مقدار ذخیره‌شده (NULL اگر خالی)
function cats_store(array $items)
{
    $items = cats_parse(implode('|', $items));
    return $items ? '|' . implode('|', $items) . '|' : null;
}
// نمایش برای کاربر: «خیر، پزشک»
function cats_text($raw)
{
    return implode('، ', cats_parse($raw));
}
// مقدار الگوی LIKE برای «این دسته‌بندی را دارد»:  p.category LIKE :x  (همراه ESCAPE پیش‌فرض بک‌اسلش)
function cats_like($cat)
{
    return '%|' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $cat) . '|%';
}
// خطای اعتبارسنجی؛ '' = درست. هر دسته‌بندی باید در لیست تنظیمات باشد (یا از قبل برای همین شخص ذخیره شده باشد)
function cats_validate($raw, $stored = '')
{
    $ok = person_categories(); $old = cats_parse($stored);
    foreach (cats_parse($raw) as $c) {
        if (!isset($ok[$c]) && !in_array($c, $old, true)) return 'دسته‌بندی «' . $c . '» معتبر نیست.';
    }
    return '';
}
// چک‌باکس‌های دسته‌بندی (فرم اشخاص): $selected آرایه‌ی انتخاب‌شده‌ها؛ $stored دسته‌بندی‌های قدیمیِ حذف‌شده از لیست هم نمایش داده می‌شوند
function cats_checkboxes($name, array $selected, array $extra = [])
{
    $opts = person_categories();
    foreach (array_merge($selected, $extra) as $c) if (!isset($opts[$c])) $opts[$c] = $c;
    if (!$opts) return '<span class="hint">هنوز دسته‌بندی تعریف نشده است (مدیر: تنظیمات ← تنظیمات عمومی).</span>';
    $h = '<div class="chkgrp">';
    foreach ($opts as $v => $l) {
        $h .= '<label><input type="checkbox" name="' . e($name) . '[]" value="' . e($v) . '"' . (in_array((string)$v, $selected, true) ? ' checked' : '') . '> ' . e($l) . '</label>';
    }
    return $h . '</div>';
}

// گزینه‌های «دسته‌بندی» اشخاص از تنظیمات عمومی (کلید general.categories) → [مقدار => مقدار]
function person_categories()
{
    $items = category_lines(setting('general.categories', ''));
    return array_combine($items, $items) ?: [];
}

// فیلدهای اشخاص (محدوده general)
function person_fields()
{
    return [
        'type'          => ['label' => 'نوع شخص', 'kind' => 'select', 'locked' => true,
                            'options' => ['real' => 'حقیقی', 'legal' => 'حقوقی']],
        'first_name'    => ['label' => 'نام',            'locked' => true, 'only' => 'real'],
        'last_name'     => ['label' => 'نام خانوادگی',   'locked' => true, 'only' => 'real'],
        'birth_date'    => ['label' => 'تاریخ تولد (شمسی)', 'kind' => 'date', 'only' => 'real'],
        'father_name'   => ['label' => 'نام پدر', 'only' => 'real'],
        'company_name'  => ['label' => 'نام شرکت / موسسه', 'locked' => true, 'only' => 'legal'],
        'national_code' => ['label' => 'کد ملی / شناسه ملی'],
        // لیست کشویی قابل برنامه‌ریزی: گزینه‌ها را مدیر در «تنظیمات عمومی» (هر خط یک مورد) تعیین می‌کند
        'category'      => ['label' => 'دسته‌بندی', 'kind' => 'select',
                            'options' => function () { return person_categories(); }],
        'phones'        => ['label' => 'شماره‌ها', 'nodefault' => true],   // چند ردیف دارد؛ فقط اجباری‌بودنش قابل تنظیم است
        'address'       => ['label' => 'آدرس',  'kind' => 'textarea'],
        'bio'           => ['label' => 'بیوگرافی', 'kind' => 'textarea'],
        'notes'         => ['label' => 'توضیحات (یادداشت داخلی)', 'kind' => 'textarea'],
    ];
}

// مشخصات یک محدوده: ['table' => جدول، 'fields' => فیلدها] ؛ اگر محدوده ناشناخته بود null
function field_defs($scope)
{
    if ($scope === 'general') {
        return ['table' => 'persons', 'fields' => person_fields()];
    }
    $m = modules_all()[$scope] ?? null;
    if (!$m || empty($m['fields'])) {
        return null;
    }
    return ['table' => $m['table'] ?? '', 'fields' => $m['fields']];
}

// گزینه‌های یک فیلد select (آرایه ثابت یا تابع)
function field_options($def)
{
    $o = $def['options'] ?? [];
    return is_callable($o) ? $o() : $o;
}

// حالت‌های مجاز مقدار پیش‌فرض برای یک فیلد
function field_modes($def)
{
    $modes = ['none' => 'بدون مقدار پیش‌فرض', 'fixed' => 'مقدار ثابت', 'last' => 'آخرین مقدار ثبت‌شده'];
    if (($def['kind'] ?? 'text') === 'date') {
        $modes['today'] = 'تاریخ امروز';
    }
    return $modes;
}

// تنظیم فعلی یک فیلد: ['req' => bool, 'mode' => ..., 'val' => ...]
function field_conf($scope, $key)
{
    $d   = field_defs($scope);
    $def = $d['fields'][$key] ?? [];
    $all = json_decode(setting($scope . '.fields', '{}'), true) ?: [];

    if (isset($all[$key])) {
        $c = $all[$key];
        $conf = ['req' => !empty($c['req']), 'mode' => $c['mode'] ?? 'none', 'val' => (string)($c['val'] ?? '')];
    } else {
        // هنوز چیزی ذخیره نشده: مقادیر پیش‌فرض تعریف فیلد (و تنظیم قدیمی در صورت وجود)
        $conf = ['req' => !empty($def['required']), 'mode' => $def['mode'] ?? 'none', 'val' => (string)($def['default'] ?? '')];
        if (!empty($def['legacy']) && setting($def['legacy'], '') !== '') {
            $conf['mode'] = 'fixed';
            $conf['val']  = setting($def['legacy'], '');
        }
    }
    if (!empty($def['locked'])) {
        $conf['req'] = true;
    }
    return $conf;
}

// آیا این فیلد اجباری است؟
function field_required($scope, $key)
{
    return field_conf($scope, $key)['req'];
}

// ستاره قرمز کنار برچسب فیلدهای اجباری
function field_star($scope, $key)
{
    return field_required($scope, $key) ? ' <span class="req">*</span>' : '';
}

// آخرین مقدار ثبت‌شده برای یک فیلد در دیتابیس ('' اگر نبود)
function field_last_value($scope, $key)
{
    $d = field_defs($scope);
    // نام جدول و ستون از تعریف کد می‌آید (نه از کاربر)؛ فقط برای اطمینان بررسی می‌شود
    if (!$d || !preg_match('/^\w+$/', $d['table']) || !preg_match('/^\w+$/', $key)) {
        return '';
    }
    $t = $d['table'];
    $v = db()->query("SELECT `$key` FROM `$t` WHERE `$key` IS NOT NULL AND CAST(`$key` AS CHAR) <> ''
                      ORDER BY id DESC LIMIT 1")->fetchColumn();
    if ($v === false) {
        return '';
    }
    // تاریخ‌ها میلادی ذخیره شده‌اند؛ در فرم شمسی لازم است
    return (($d['fields'][$key]['kind'] ?? '') === 'date') ? to_jalali($v) : (string)$v;
}

// مقدار پیش‌فرض یک فیلد برای فرم «ایجاد»
function field_default($scope, $key)
{
    $def = field_defs($scope)['fields'][$key] ?? [];
    if (!empty($def['nodefault'])) {
        return '';
    }
    $c = field_conf($scope, $key);
    switch ($c['mode']) {
        case 'fixed': return $c['val'];
        case 'today': return to_jalali(date('Y-m-d'));
        case 'last':  return field_last_value($scope, $key);
    }
    return '';
}

// مقدار پیش‌فرض همه فیلدهای یک محدوده: [کلید => مقدار]
function field_defaults($scope)
{
    $out = [];
    foreach ((field_defs($scope)['fields'] ?? []) as $key => $def) {
        $out[$key] = field_default($scope, $key);
    }
    return $out;
}

// بررسی فیلدهای اجباری روی داده‌های فرم؛ خروجی: متن خطا یا '' (اگر همه خوب بود)
// $type فقط برای محدوده general: فیلدهای مخصوص نوع دیگر بررسی نمی‌شوند
function field_check($scope, array $data, $type = null)
{
    foreach ((field_defs($scope)['fields'] ?? []) as $key => $def) {
        if (!empty($def['only']) && $type !== null && $def['only'] !== $type) {
            continue;
        }
        if (field_required($scope, $key) && trim((string)($data[$key] ?? '')) === '') {
            return '«' . preg_replace('/\s*\(.*\)$/u', '', $def['label']) . '» را وارد کنید.';
        }
    }
    return '';
}


/* ----------------------------------------------------------------------
 *  بخش تنظیمات: جدول مدیریت فیلدها (داخل فرم تب تنظیمات) و ذخیره آن
 * ---------------------------------------------------------------------- */

// چاپ جدول مدیریت فیلدها؛ باید داخل یک <form method="post"> باشد
function fields_settings_html($scope)
{
    $d = field_defs($scope);
    if (!$d) return;
    ?>
    <h4>فیلدها: اجباری/اختیاری و مقدار پیش‌فرض</h4>
    <span class="hint">مقدار پیش‌فرض فقط هنگام ایجاد مورد جدید در فرم پر می‌شود (در ویرایش اعمال نمی‌شود).</span>
    <div class="wrap">
    <table class="ftable">
        <tr><th>فیلد</th><th>اجباری</th><th>مقدار پیش‌فرض</th><th>مقدار ثابت</th></tr>
        <?php foreach ($d['fields'] as $key => $def):
            $c = field_conf($scope, $key);
            $n = 'f[' . e($key) . ']';
        ?>
        <tr>
            <td><?= e($def['label']) ?></td>
            <td>
                <?php if (!empty($def['locked'])): ?>
                    <span class="muted">همیشه</span>
                <?php else: ?>
                    <input type="checkbox" name="<?= $n ?>[req]" value="1" <?= $c['req'] ? 'checked' : '' ?>>
                <?php endif; ?>
            </td>
            <?php if (!empty($def['nodefault'])): ?>
                <td colspan="2" class="muted">—</td>
            <?php else: ?>
            <td>
                <!-- فقط وقتی «مقدار ثابت» انتخاب شده، کادر مقدار فعال است -->
                <select name="<?= $n ?>[mode]" onchange="this.closest('tr').querySelector('.fval').disabled = this.value !== 'fixed'">
                    <?php foreach (field_modes($def) as $mv => $ml): ?>
                        <option value="<?= $mv ?>" <?= $c['mode'] === $mv ? 'selected' : '' ?>><?= e($ml) ?></option>
                    <?php endforeach; ?>
                </select>
            </td>
            <td>
                <?php if (($def['kind'] ?? '') === 'select'): ?>
                    <?php $opts = field_options($def);
                          if ($c['val'] !== '' && !isset($opts[$c['val']]) && is_callable($def['options'])) $opts[$c['val']] = $c['val'];   // مقدار قدیمی که دیگر در لیست نیست ?>
                    <select class="fval" name="<?= $n ?>[val]" <?= $c['mode'] === 'fixed' ? '' : 'disabled' ?>>
                        <?php if (is_callable($def['options'])): ?><option value="">—</option><?php endif; ?>
                        <?php foreach ($opts as $ov => $ol): ?>
                            <option value="<?= e($ov) ?>" <?= $c['val'] === (string)$ov ? 'selected' : '' ?>><?= e($ol) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php else: ?>
                    <input class="fval" type="text" name="<?= $n ?>[val]" value="<?= e($c['val']) ?>"
                           <?= $c['mode'] === 'fixed' ? '' : 'disabled' ?>
                           <?= ($def['kind'] ?? '') === 'date' ? 'placeholder="مثلا 1405/01/01"' : '' ?>>
                <?php endif; ?>
            </td>
            <?php endif; ?>
        </tr>
        <?php endforeach; ?>
    </table>
    </div>
    <?php
}

// ذخیره جدول بالا (از $_POST['f']) ؛ خروجی: متن خطا یا '' (اگر ذخیره شد)
function fields_settings_save($scope)
{
    $d = field_defs($scope);
    if (!$d) return '';

    $post = $_POST['f'] ?? [];
    $out  = [];
    foreach ($d['fields'] as $key => $def) {
        $in   = is_array($post[$key] ?? null) ? $post[$key] : [];
        $mode = $in['mode'] ?? 'none';
        if (!isset(field_modes($def)[$mode]) || !empty($def['nodefault'])) {
            $mode = 'none';
        }

        $val = trim(fa_to_en((string)($in['val'] ?? '')));
        if ($mode !== 'fixed') {
            $val = '';
        } elseif (($def['kind'] ?? '') === 'date' && $val !== '') {
            $g = parse_jalali($val);
            if ($g === false) {
                return 'مقدار ثابت «' . $def['label'] . '» معتبر نیست. نمونه: ' . to_jalali(date('Y-m-d'));
            }
            $val = to_jalali($g);
        } elseif (($def['kind'] ?? '') === 'select' && !is_callable($def['options'] ?? null) && !isset($def['options'][$val])) {
            $val = '';
        }

        $out[$key] = ['req' => (!empty($in['req']) || !empty($def['locked'])) ? 1 : 0, 'mode' => $mode, 'val' => $val];
    }
    save_setting($scope . '.fields', json_encode($out, JSON_UNESCAPED_UNICODE));
    return '';
}
