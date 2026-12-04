<?php
/**
 * لیست و فیلتر خودکار ماژول‌ها (مشترک بین همه ماژول‌ها)
 *
 * ماژول فقط در module.php این کلیدها را دارد و بقیه خودکار است:
 *   table   جدول ماژول (باید ستون‌های id و person_id داشته باشد)
 *   fields  فیلدهای ماژول (kind: text | textarea | number | date | select)  ← همان تعریف تب تنظیمات
 *   search  (اختیاری) ستون‌های متنی کادر جستجوی ساده
 *   unit    (اختیاری) واحد مبلغ/عدد: رشته یا تابع
 *
 * فیلتر = فهرستی از «شرط»ها؛ هر شرط: فیلد + عملگر + مقدار + «و / یا» (ارتباط با شرط قبلی؛ پیش‌فرض «و»).
 * شرط‌ها از بالا به پایین ترکیب می‌شوند:  ((الف و ب) یا ج) و د ...
 * در آدرس (GET):  c[0][f]=amount ، c[0][o]=gte ، c[0][v]=1000000 ، c[1][j]=or
 * مقدارها هیچ‌وقت داخل SQL نمی‌روند (prepared statement) و فیلد/عملگر فقط از فهرست مجاز پذیرفته می‌شوند.
 */

// آیا این ماژول لیست خودکار دارد؟ (جدول و فیلدهایش تعریف شده باشد)
function module_has_list($m)
{
    return !empty($m['table']) && preg_match('/^\w+$/', $m['table']) && !empty($m['fields']);
}

// ماژول مجازی «اشخاص» برای استفاده مشترک در فیلتر هوشمند و چت‌بات
function persons_virtual_module()
{
    return ['name' => 'persons', 'title' => 'اشخاص', 'menu_title' => 'اشخاص', 'fields' => []];
}

// عملگرهای هر نوع فیلد: [کلید => عنوان] ؛ needs_value=false برای «خالی است / خالی نیست»
function list_ops($kind)
{
    $empty = ['empty' => 'خالی است', 'nempty' => 'خالی نیست'];
    switch ($kind) {
        case 'number': return ['eq' => 'برابر', 'ne' => 'مخالف', 'gte' => 'بزرگ‌تر یا مساوی', 'lte' => 'کوچک‌تر یا مساوی', 'gt' => 'بزرگ‌تر از', 'lt' => 'کوچک‌تر از'] + $empty;
        case 'date':   return ['eq' => 'در تاریخ', 'gte' => 'از تاریخ', 'lte' => 'تا تاریخ'] + $empty;
        case 'select': return ['eq' => 'برابر', 'ne' => 'برابر نیست'] + $empty;
        default:       return ['has' => 'شامل', 'nhas' => 'شامل نیست', 'eq' => 'برابر', 'starts' => 'شروع با'] + $empty;
    }
}

// ستون‌های اختیاری جدول persons (مثل ستون‌های اضافه‌شده توسط ماژول امانی)
function list_person_extra_cols()
{
    static $cols = null;
    if ($cols !== null) return $cols;
    $cols = [];
    $cand = [
        'loan_referrer'  => ['label' => 'معرف امانی', 'kind' => 'text'],
        'loan_documents' => ['label' => 'مدارک امانی', 'kind' => 'text'],
    ];
    try {
        $existing = db()->query("SHOW COLUMNS FROM persons")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($cand as $k => $def) {
            if (in_array($k, $existing, true)) $cols[$k] = $def;
        }
    } catch (Throwable $e) {
    }
    return $cols;
}

// فیلدهای قابل فیلتر: [کلید => ['label','kind','group','options'?]]
// فیلد ماژول: کلید خودش (مثلا amount) ؛ فیلد شخص: person.<کلید> ؛ نام اهداکننده: person.name
function list_fields($m)
{
    $out = [];
    $is_persons = (($m['name'] ?? '') === 'persons');
    foreach ($m['fields'] as $k => $def) {
        if (!preg_match('/^\w+$/', $k)) continue;
        $out[$k] = [
            'label' => $def['label'] ?? $k,
            'kind'  => $def['kind'] ?? 'text',
            'group' => $m['title'] ?? $m['name'],
            'options' => (($def['kind'] ?? '') === 'select') ? field_options($def) : null,
        ];
    }
    // فیلدهای «جمع/تعداد کل همین شخص» در این ماژول (مثلا خیرینی که مجموع اهدایشان بالای 50 میلیون است):
    //   agg.sum.<فیلد عددی> = جمع آن فیلد در همه‌ی رکوردهای همان شخص ؛ agg.count = تعداد دفعات (رکوردها)
    if (!empty($m['table']) && preg_match('/^\w+$/', $m['table'])) {
        foreach ($m['fields'] as $k => $def) {
            if (preg_match('/^\w+$/', $k) && ($def['kind'] ?? '') === 'number') {
                $out['agg.sum.' . $k] = ['label' => 'جمع کل «' . ($def['label'] ?? $k) . '» این شخص', 'kind' => 'number', 'group' => 'جمع و تعداد هر شخص', 'options' => null];
            }
        }
        if (array_filter($m['fields'], function ($d) { return ($d['kind'] ?? '') === 'number'; })) {
            $out['agg.count'] = ['label' => 'تعداد دفعات (رکورد) این شخص', 'kind' => 'number', 'group' => 'جمع و تعداد هر شخص', 'options' => null];
        }
    }
    if ($is_persons) {
        $out['person.any'] = ['label' => 'همه فیلدها (نام، بیوگرافی، توضیحات، آدرس، شماره...)', 'kind' => 'text', 'group' => 'جستجوی جامع و سن', 'options' => null];
        $out['person.age'] = ['label' => 'سن (سال)', 'kind' => 'number', 'group' => 'جستجوی جامع و سن', 'options' => null];
    }
    $out['person.name'] = ['label' => 'نام شخص', 'kind' => 'text', 'group' => 'مشخصات شخص', 'options' => null];
    $pfields = person_fields();
    foreach (['type', 'father_name', 'national_code', 'category', 'birth_date'] as $k) {
        $d = $pfields[$k];
        $out['person.' . $k] = [
            'label' => $d['label'], 'kind' => $d['kind'] ?? 'text', 'group' => 'مشخصات شخص',
            'options' => ($d['kind'] ?? '') === 'select' ? field_options($d) : null,
        ];
    }
    if (!$is_persons) {
        $out['person.age'] = ['label' => 'سن (سال)', 'kind' => 'number', 'group' => 'مشخصات شخص', 'options' => null];
    }
    $out['person.phones'] = ['label' => 'شماره‌ها', 'kind' => 'text', 'group' => 'مشخصات شخص', 'options' => null];
    foreach (['address', 'bio', 'notes'] as $k) {
        $d = $pfields[$k];
        $out['person.' . $k] = [
            'label' => $d['label'], 'kind' => $d['kind'] ?? 'textarea', 'group' => 'مشخصات شخص', 'options' => null,
        ];
    }
    foreach (list_person_extra_cols() as $ek => $ed) {
        $out['person.' . $ek] = ['label' => $ed['label'], 'kind' => $ed['kind'], 'group' => 'مشخصات شخص', 'options' => null];
    }
    $out['person.created_at'] = ['label' => 'تاریخ ثبت پرونده', 'kind' => 'date', 'group' => 'مشخصات شخص', 'options' => null];
    return $out;
}

// عبارت SQL فیلدهای agg.* (زیرپرسش هم‌بسته با d.person_id)؛ null = فیلد aggregate نیست
function list_agg_expr($m, $f)
{
    if (empty($m['table']) || !preg_match('/^\w+$/', $m['table'])) return null;
    $t = $m['table'];
    if ($f === 'agg.count') return "(SELECT COUNT(*) FROM `$t` x WHERE x.person_id = d.person_id)";
    if (strpos($f, 'agg.sum.') === 0) {
        $k = substr($f, 8);
        if (preg_match('/^\w+$/', $k) && ($m['fields'][$k]['kind'] ?? '') === 'number') return "(SELECT COALESCE(SUM(x.`$k`), 0) FROM `$t` x WHERE x.person_id = d.person_id)";
    }
    return null;
}

// آدرس لیست خودکار یک ماژول با شرط‌های آماده (مثلا برای لینک چت‌بات یا دکمه‌ی «نمایش در لیست»)
// $conds = خروجی تمیزِ list_build_filter (کلیدهای f,o,v,j) ؛ $opt: sort (کلید مرتب‌سازی) ، dir (asc|desc) ، q (جستجوی ساده)
// خروجی همیشه آدرس نسبیِ داخلی است و فقط از کلیدهای تمیزشده ساخته می‌شود؛ خودِ module_list.php دوباره همه‌ی ورودی‌ها را اعتبارسنجی می‌کند.
function list_link(array $m, array $conds = [], array $opt = [])
{
    $a = [];
    foreach ($conds as $x) {
        $a['c'][] = ['f' => (string)($x['f'] ?? ''), 'o' => (string)($x['o'] ?? ''), 'v' => (string)($x['v'] ?? ''), 'j' => (($x['j'] ?? 'and') === 'or') ? 'or' : 'and'];
    }
    if (!empty($opt['q'])) $a['q'] = (string)$opt['q'];
    if (isset($opt['s']) && $opt['s'] !== '') $a['s'] = (string)$opt['s'];
    if (!empty($opt['sort'])) { $a['sort'] = (string)$opt['sort']; $a['dir'] = (($opt['dir'] ?? '') === 'asc') ? 'asc' : 'desc'; }
    if (($m['name'] ?? '') === 'persons') {
        return url('persons', $a);
    }
    return url('module_list', ['m' => $m['name']] + $a);
}

// پارامتر یکتا برای شرط‌ها
function list_esc_like($t)
{
    return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $t) . '%';
}

/**
 * ورودی: شرط‌های خام [['f'=>..,'o'=>..,'v'=>..,'j'=>'and'|'or'], ...]
 * خروجی: [شرط SQL یا '' ، پارامترها ، شرط‌های تمیزشده برای نمایش در فرم ، پیام خطا]
 */
function list_build_filter($m, array $raw)
{
    $fields = list_fields($m);
    $parts = []; $joins = []; $params = []; $clean = []; $err = '';
    $i = 0; $last_j = 'and';

    // هر شرطِ ساخته‌شده، «و/یا»ی خودش را می‌گیرد (همگام‌سازی در ابتدای هر دور و بعد از حلقه)
    $sync = function () use (&$parts, &$joins, &$clean, &$last_j) {
        while (count($joins) < count($parts)) $joins[] = $last_j;
        foreach ($clean as $k => $x) if (!isset($x['j'])) $clean[$k]['j'] = $last_j;
    };

    foreach (array_slice($raw, 0, 20) as $c) {
        $sync();
        if (!is_array($c)) continue;
        $f = (string)($c['f'] ?? ''); $o = (string)($c['o'] ?? ''); $v = trim((string)($c['v'] ?? ''));
        if (!isset($fields[$f])) continue;
        $kind = $fields[$f]['kind'];
        $ops  = list_ops($kind);
        if (!isset($ops[$o])) continue;
        $no_value = in_array($o, ['empty', 'nempty'], true);
        if (!$no_value && $v === '') continue;                 // شرط بدون مقدار نادیده گرفته می‌شود

        // ستون SQL: ماژول = d.<کلید> ، شخص = p.<کلید>
        $is_person = strpos($f, 'person.') === 0;
        $key = $is_person ? substr($f, 7) : $f;
        $p = 'c' . $i++;
        $last_j = (($c['j'] ?? 'and') === 'or') ? 'or' : 'and';
        $sym = ['eq' => '=', 'ne' => '<>', 'gt' => '>', 'gte' => '>=', 'lt' => '<', 'lte' => '<='];

        if ($f === 'person.name') {
            $col = "COALESCE(NULLIF(p.norm_name, ''), CONCAT_WS(' ', p.first_name, p.last_name, p.company_name))";
            if ($no_value) { $parts[] = $o === 'empty' ? "TRIM($col) = ''" : "TRIM($col) <> ''"; $clean[] = compact('f', 'o') + ['v' => '']; continue; }
            $nv = normalize_fa($v);
            $words = array_slice(preg_split('/\s+/u', $nv, -1, PREG_SPLIT_NO_EMPTY), 0, 4);   // همه کلمه‌ها به هر ترتیب روی نام نرمال‌شده
            $w = [];
            foreach ($words as $j => $t) {
                $w[] = "$col " . ($o === 'nhas' ? 'NOT ' : '') . "LIKE :{$p}_$j";
                $params["{$p}_$j"] = list_esc_like($t);
            }
            if ($o === 'eq')     { $parts[] = "$col = :$p"; $params[$p] = $nv; }
            elseif ($o === 'starts') { $parts[] = "$col LIKE :$p"; $params[$p] = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $nv) . '%'; }
            elseif ($w)          { $parts[] = '(' . implode($o === 'nhas' ? ' OR ' : ' AND ', $w) . ')'; }
            $clean[] = ['f' => $f, 'o' => $o, 'v' => $v];
            continue;
        }

        // جستجو در تمام فیلدهای شخص (ستون search_text تمام مشخصات، بیوگرافی، توضیحات، آدرس، دسته‌بندی، کد ملی و شماره‌ها را نرمال‌شده دارد)
        if ($f === 'person.any') {
            $hay = "COALESCE(p.search_text, '')";
            if ($no_value) {
                $parts[] = $o === 'empty'
                    ? "(TRIM(CONCAT_WS('', COALESCE(p.bio,''), COALESCE(p.notes,''), COALESCE(p.address,''))) = '')"
                    : "(TRIM(CONCAT_WS('', COALESCE(p.first_name,''), COALESCE(p.last_name,''), COALESCE(p.company_name,''), COALESCE(p.bio,''), COALESCE(p.notes,''))) <> '')";
                $clean[] = ['f' => $f, 'o' => $o, 'v' => ''];
                continue;
            }
            if ($o === 'eq') {
                $nv = normalize_fa($v);
                $parts[] = "(COALESCE(p.norm_name,'') = :{$p}_1 OR COALESCE(p.national_code,'') = :{$p}_2 OR $hay LIKE :{$p}_3 OR EXISTS (SELECT 1 FROM person_phones pp WHERE pp.person_id = p.id AND pp.number = :{$p}_4))";
                $params["{$p}_1"] = $nv; $params["{$p}_2"] = fa_to_en($v);
                $params["{$p}_3"] = list_esc_like($nv); $params["{$p}_4"] = fa_to_en($v);
            } elseif ($o === 'starts') {
                $pre_fa = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], normalize_fa($v)) . '%';
                $parts[] = "(COALESCE(p.norm_name,'') LIKE :{$p}_1 OR COALESCE(p.national_code,'') LIKE :{$p}_2 OR $hay LIKE :{$p}_1)";
                $params["{$p}_1"] = $pre_fa;
                $params["{$p}_2"] = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], fa_to_en($v)) . '%';
            } else {
                $words = array_slice(preg_split('/\s+/u', normalize_fa($v), -1, PREG_SPLIT_NO_EMPTY), 0, 5);
                $w = [];
                foreach ($words as $j => $t) {
                    $params["{$p}_n$j"] = list_esc_like($t);
                    $digits = ltrim(preg_replace('/[\s\-+]/', '', $t), '0');
                    if (preg_match('/^\d{3,}$/', $digits)) {
                        $params["{$p}_p$j"] = list_esc_like($digits);
                        $ph_sql = "EXISTS (SELECT 1 FROM person_phones pp WHERE pp.person_id = p.id AND pp.number LIKE :{$p}_p$j)";
                        $w[] = $o === 'nhas'
                            ? "($hay NOT LIKE :{$p}_n$j AND NOT $ph_sql)"
                            : "($hay LIKE :{$p}_n$j OR $ph_sql)";
                    } else {
                        $w[] = $o === 'nhas' ? "($hay NOT LIKE :{$p}_n$j)" : "($hay LIKE :{$p}_n$j)";
                    }
                }
                if ($w) $parts[] = '(' . implode($o === 'nhas' ? ' OR ' : ' AND ', $w) . ')';
            }
            $clean[] = ['f' => $f, 'o' => $o, 'v' => $v];
            continue;
        }

        // سن شخص (محاسبه بر اساس تاریخ تولد نسبت به امروز)
        if ($f === 'person.age') {
            if ($no_value) {
                $parts[] = $o === 'empty' ? "p.birth_date IS NULL" : "p.birth_date IS NOT NULL";
                $clean[] = ['f' => $f, 'o' => $o, 'v' => ''];
                continue;
            }
            $n = str_replace([',', '،', '٬', ' '], '', fa_to_en($v));
            if (!preg_match('/^\d{1,3}$/', $n) || (int)$n > 150) {
                $err = 'مقدار «سن» باید عدد معتبر (۰ تا ۱۵۰) باشد.';
                continue;
            }
            $parts[] = "(p.birth_date IS NOT NULL AND p.birth_date <= CURDATE() AND TIMESTAMPDIFF(YEAR, p.birth_date, CURDATE()) {$sym[$o]} :$p)";
            $params[$p] = (int)$n;
            $clean[] = ['f' => $f, 'o' => $o, 'v' => (string)(int)$n];
            continue;
        }

        // شماره‌های شخص در جدول person_phones
        if ($f === 'person.phones') {
            if ($no_value) {
                $parts[] = ($o === 'empty' ? 'NOT ' : '') . "EXISTS (SELECT 1 FROM person_phones pp WHERE pp.person_id = p.id)";
                $clean[] = ['f' => $f, 'o' => $o, 'v' => ''];
                continue;
            }
            $v_en = fa_to_en($v);
            $digits = ltrim(preg_replace('/[\s\-+]/', '', $v_en), '0');
            if ($o === 'has') {
                if ($digits !== '') {
                    $parts[] = "EXISTS (SELECT 1 FROM person_phones pp WHERE pp.person_id = p.id AND (pp.number LIKE :{$p}_1 OR REPLACE(pp.number, '+', '') LIKE :{$p}_2))";
                    $params["{$p}_1"] = list_esc_like($v_en);
                    $params["{$p}_2"] = list_esc_like($digits);
                } else {
                    $parts[] = "EXISTS (SELECT 1 FROM person_phones pp WHERE pp.person_id = p.id AND pp.number LIKE :$p)";
                    $params[$p] = list_esc_like($v_en);
                }
            } elseif ($o === 'nhas') {
                $parts[] = "NOT EXISTS (SELECT 1 FROM person_phones pp WHERE pp.person_id = p.id AND pp.number LIKE :$p)";
                $params[$p] = list_esc_like($v_en);
            } elseif ($o === 'starts') {
                $parts[] = "EXISTS (SELECT 1 FROM person_phones pp WHERE pp.person_id = p.id AND pp.number LIKE :$p)";
                $params[$p] = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $v_en) . '%';
            } else {
                $parts[] = "EXISTS (SELECT 1 FROM person_phones pp WHERE pp.person_id = p.id AND pp.number = :$p)";
                $params[$p] = $v_en;
            }
            $clean[] = ['f' => $f, 'o' => $o, 'v' => $v];
            continue;
        }

        if ($f === 'person.created_at') {
            $col = 'DATE(p.created_at)';
        } else {
            $col = ($is_person ? 'p.' : 'd.') . '`' . $key . '`';
        }
        if (strpos($f, 'agg.') === 0) { $col = list_agg_expr($m, $f); if ($col === null) continue; }      // جمع/تعداد شخص

        if ($no_value) {
            $parts[] = $o === 'empty' ? "($col IS NULL OR $col = '')" : "($col IS NOT NULL AND $col <> '')";
            $clean[] = ['f' => $f, 'o' => $o, 'v' => ''];
            continue;
        }

        if ($kind === 'number') {
            $n = str_replace([',', '،', '٬', ' '], '', fa_to_en($v));
            if (!preg_match('/^-?\d{1,15}$/', $n)) { $err = 'مقدار «' . $fields[$f]['label'] . '» باید عدد باشد.'; continue; }
            $parts[] = "$col {$sym[$o]} :$p"; $params[$p] = $n;
        } elseif ($kind === 'date') {
            $g = parse_jalali($v);
            if ($g === false) { $err = 'تاریخ «' . $fields[$f]['label'] . '» معتبر نیست. نمونه: ' . to_jalali(date('Y-m-d')); continue; }
            $parts[] = "$col {$sym[$o]} :$p"; $params[$p] = $g;
        } elseif ($kind === 'select' && $f === 'person.category') {      // چند دسته‌بندی: «برابر» = این دسته را دارد
            $parts[] = $o === 'ne' ? "($col IS NULL OR $col NOT LIKE :$p)" : "$col LIKE :$p"; $params[$p] = cats_like($v);
        } elseif ($kind === 'select') {
            $parts[] = "$col {$sym[$o]} :$p"; $params[$p] = $v;
        } else {
            $col_norm = "REPLACE(REPLACE(COALESCE($col, ''), 'ي', 'ی'), 'ك', 'ک')";
            $v_norm = strtr($v, ['ي' => 'ی', 'ك' => 'ک']);
            if ($o === 'has')        { $parts[] = "$col_norm LIKE :$p";     $params[$p] = list_esc_like($v_norm); }
            elseif ($o === 'nhas')   { $parts[] = "($col IS NULL OR $col_norm NOT LIKE :$p)"; $params[$p] = list_esc_like($v_norm); }
            elseif ($o === 'starts') { $parts[] = "$col_norm LIKE :$p";     $params[$p] = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $v_norm) . '%'; }
            else                     { $parts[] = "$col = :$p";        $params[$p] = $v; }
        }
        $clean[] = ['f' => $f, 'o' => $o, 'v' => $v];
    }

    $sync();
    $sql = '';
    foreach ($parts as $k => $part) {
        $sql = $k === 0 ? $part : '(' . $sql . ($joins[$k] === 'or' ? ' OR ' : ' AND ') . $part . ')';   // از بالا به پایین
    }
    return [$sql, $params, $clean, $err];
}

// پرامت آماده برای مدل زبانی؛ از فیلدهای خود ماژول ساخته می‌شود
function list_ai_prompt($m)
{
    $is_persons = (($m['name'] ?? '') === 'persons');
    $lines = [];
    foreach (list_fields($m) as $k => $d) {
        $t = ['number' => 'عدد', 'date' => 'تاریخ شمسی مثل 1405/01/01', 'select' => 'یکی از گزینه‌ها', 'textarea' => 'متن'][$d['kind']] ?? 'متن';
        $s = "- $k: {$d['label']} ($t" . ($d['kind'] === 'select' && $d['options'] ? '؛ گزینه‌ها: ' . implode('، ', array_map('strval', array_values($d['options']))) : '') . '؛ عملگرها: ' . implode(' ، ', array_keys(list_ops($d['kind']))) . ')';
        $lines[] = $s;
    }
    $agg_note = '';
    $sum_key = null;
    foreach (list_fields($m) as $k => $d) if (strpos($k, 'agg.sum.') === 0) { $sum_key = $k; break; }
    if ($sum_key) {
        $agg_note = "فیلدهای agg.* مجموع/تعداد «کل رکوردهای همان شخص» هستند، نه فقط همین ردیف. برای درخواست‌هایی مثل «کسانی که جمعاً بالای ۵۰ میلیون داده‌اند» یا «بیش از ۵ بار» از آن‌ها استفاده کن.\n"
                  . "مثال: «کسانی که جمع مبلغشان بالای ۵۰ میلیون است و بیشتر از ۵ بار آمده‌اند» ← "
                  . "{\"conditions\":[{\"field\":\"" . $sum_key . "\",\"op\":\"gt\",\"value\":\"50000000\"},{\"field\":\"agg.count\",\"op\":\"gt\",\"value\":\"5\",\"join\":\"and\"}]}\n";
    }
    if ($is_persons) {
        return "تو دستیار ساخت فیلتر برای لیست «اشخاص» یک CRM هستی. درخواست فارسی من را به یک JSON تبدیل کن.\n"
            . "فقط و فقط خود JSON را برگردان (بدون توضیح و بدون ```).\n\n"
            . "قالب: {\"conditions\": [{\"field\": کلید, \"op\": عملگر, \"value\": مقدار, \"join\": \"and\" یا \"or\"}, ...]}\n"
            . "join ارتباط همان شرط با شرط قبلی است (برای شرط اول لازم نیست؛ اگر ننویسی and). برای empty و nempty مقدار لازم نیست.\n"
            . "نکته‌ی مهم: وقتی کاربر دنبال شغل، تخصص، کلمه یا ویژگی عمومی می‌گردد (مثل «جوشکار»، «خیاط»، «بیمار قلبی»)، از فیلد person.any استفاده کن تا همه‌ی فیلدها از جمله بیوگرافی، توضیحات، آدرس، دسته‌بندی، نام و شماره‌ها جستجو شوند.\n"
            . "برای سن (مثل «افراد بالای ۳۰ سال» یا «بین ۲۰ تا ۴۰ سال») از person.age استفاده کن («بالای X» = gt، «حداقل X» = gte، «زیر X» = lt).\n"
            . "اعداد را انگلیسی و بدون جداکننده بنویس.\n\n"
            . "فیلدهای مجاز:\n" . implode("\n", $lines) . "\n\n"
            . "امروز " . to_jalali(date('Y-m-d')) . " است.\n"
            . "مثال ۱: «افراد جوشکار بالای ۳۰ سال» ← "
            . "{\"conditions\":[{\"field\":\"person.any\",\"op\":\"has\",\"value\":\"جوشکار\"},{\"field\":\"person.age\",\"op\":\"gt\",\"value\":\"30\",\"join\":\"and\"}]}\n"
            . "مثال ۲: «بانوانی که در بیوگرافی‌شان دانشجو ثبت شده یا خیر هستند» ← "
            . "{\"conditions\":[{\"field\":\"person.bio\",\"op\":\"has\",\"value\":\"دانشجو\"},{\"field\":\"person.category\",\"op\":\"eq\",\"value\":\"خیر\",\"join\":\"or\"}]}\n\n"
            . "درخواست من: ";
    }
    return "تو دستیار ساخت فیلتر برای لیست «" . ($m['menu_title'] ?? $m['title']) . "» یک CRM هستی. درخواست فارسی من را به یک JSON تبدیل کن.\n"
        . "فقط و فقط خود JSON را برگردان (بدون توضیح و بدون ```).\n\n"
        . "قالب: {\"conditions\": [{\"field\": کلید, \"op\": عملگر, \"value\": مقدار, \"join\": \"and\" یا \"or\"}, ...]}\n"
        . "join ارتباط همان شرط با شرط قبلی است (برای شرط اول لازم نیست؛ اگر ننویسی and). برای empty و nempty مقدار لازم نیست.\n"
        . "اعداد را انگلیسی و بدون جداکننده بنویس (۱۰ میلیون = 10000000).\n\n"
        . "فیلدهای مجاز:\n" . implode("\n", $lines) . "\n\n"
        . ($agg_note)
        . "امروز " . to_jalali(date('Y-m-d')) . " است. «بالای X» یعنی gt و «حداقل X» یعنی gte.\n"
        . "مثال: «کسانی که اسمشان مهدی است و بالای ۱۰ میلیون» ← "
        . "{\"conditions\":[{\"field\":\"person.name\",\"op\":\"has\",\"value\":\"مهدی\"},{\"field\":\"amount\",\"op\":\"gt\",\"value\":\"10000000\",\"join\":\"and\"}]}\n\n"
        . "درخواست من: ";
}

// خلاصه JSON مدل زبانی → شرط‌های خام همین سیستم
function list_parse_json($text)
{
    $a = strpos($text, '{'); $z = strrpos($text, '}');
    $data = ($a !== false && $z > $a) ? json_decode(substr($text, $a, $z - $a + 1), true) : null;
    if (!is_array($data) || !isset($data['conditions']) || !is_array($data['conditions'])) return null;
    $out = [];
    foreach ($data['conditions'] as $c) {
        if (is_array($c)) {
            $out[] = ['f' => (string)($c['field'] ?? ''), 'o' => (string)($c['op'] ?? ''), 'v' => is_scalar($c['value'] ?? '') ? (string)($c['value'] ?? '') : '',
                    'j' => (($c['join'] ?? 'and') === 'or') ? 'or' : 'and'];
        }
    }
    return $out;
}
