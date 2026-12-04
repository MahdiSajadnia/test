<?php
/**
 * ابزارهای ایجنت بازطراحی‌شده چت‌بات (Module/chatbot/tools.php).
 *
 * ویژگی‌ها:
 *   - تمام ابزارهای فیلتر/گزارش یک کارت منحصربه‌فرد با «تعداد یافته‌ها» و دکمه‌ی «مشاهده» تولید می‌کنند.
 *   - دسترسی کامل به تمام ماژول‌های سامانه (اشخاص، اهدایی خیرین، حمایت دارویی/معیشتی، متقاضی تجهیزات،
 *     اموال، تحویل امانی، مکاتبات، همراه‌سرا، صورتجلسات/مصوبات، مناسبت‌ها و ماژول‌های سفارشی).
 *   - پشتیبانی از ساخت هوشمند شخص + رکوردهای وابسته در یک درخواست بدون نیاز به شناسه‌های داخلی.
 */

// ---------- کمک‌ها و ماسک اطلاعات حساس ----------
function cb_maskp($n)
{
    $n = (string)$n;
    if (cb_opt('mask', '1') !== '1' || strlen($n) < 8) return $n;
    return substr($n, 0, 4) . '***' . substr($n, -3);
}

function cb_maskc($c)
{
    $c = (string)$c;
    if ($c === '' || cb_opt('mask', '1') !== '1' || strlen($c) < 6) return $c;
    return substr($c, 0, 3) . '*****' . substr($c, -2);
}

function cb_max_rows()
{
    return max(5, min(50, (int)cb_opt('max_rows', '25')));
}

function cb_modules()
{
    $out = [];
    foreach (modules() as $name => $m) {
        if ($name !== 'chatbot' && module_has_list($m)) {
            $out[$name] = $m;
        }
    }
    return $out;
}

function cb_writable_modules()
{
    $block = ['correspondence', 'assets', 'equipment_loans', 'bulk_sms', 'events', 'greetings', 'notify', 'chatbot', 'meetings', 'hamrahsara', 'worklog'];
    return array_diff_key(cb_modules(), array_flip($block));
}

function cb_get_person($id)
{
    $st = db()->prepare("SELECT * FROM persons WHERE id = ?");
    $st->execute([(int)$id]);
    return $st->fetch() ?: null;
}

function cb_unit(array $m)
{
    return function_exists('mc_unit') ? mc_unit($m) : '';
}

function cb_jal($v)
{
    return ($v === null || $v === '' || $v === '0000-00-00') ? '' : to_jalali(substr((string)$v, 0, 10));
}

function cb_row_view(array $m, array $r)
{
    $o = [];
    foreach ($m['fields'] as $k => $def) {
        $kind = $def['kind'] ?? 'text';
        if ($kind === 'textarea' && trim((string)($r[$k] ?? '')) === '') continue;
        $v = $r[$k] ?? '';
        if ($kind === 'date') $v = cb_jal($v);
        elseif ($kind === 'number') $v = ($v === '' || $v === null) ? '' : (int)$v;
        else $v = mb_substr((string)$v, 0, 120);
        if ($v !== '') $o[mc_label($def)] = $v;
    }
    return $o;
}

// تبدیل مبلغ متنی فارسی/انگلیسی (مثلا «5 میلیون تومان» یا «500 هزار») به عدد و هم‌ترازی با واحد ماژول
function cb_parse_amount($raw, $explicit_unit = '', $target_unit = '')
{
    $s = trim(fa_to_en((string)$raw));
    if ($s === '') return '';
    $s = str_replace([',', '،', ' '], ['', '', ' '], $s);

    $mult = 1;
    if (preg_match('/میلیارد/u', $s)) $mult = 1000000000;
    elseif (preg_match('/میلیون/u', $s)) $mult = 1000000;
    elseif (preg_match('/هزار/u', $s)) $mult = 1000;

    $detected_unit = trim((string)$explicit_unit);
    if ($detected_unit === '') {
        if (preg_match('/تومان/u', $s)) $detected_unit = 'تومان';
        elseif (preg_match('/ریال/u', $s)) $detected_unit = 'ریال';
    }

    if (!preg_match('/\d+(?:\.\d+)?/', $s, $mm)) {
        return trim((string)$raw);
    }
    $val = (float)$mm[0] * $mult;
    if (in_array($detected_unit, ['ریال', 'تومان'], true) && in_array($target_unit, ['ریال', 'تومان'], true) && $detected_unit !== $target_unit) {
        $val = ($detected_unit === 'ریال') ? ($val / 10) : ($val * 10);
    }
    return (string)(int)round($val);
}

// ---------- کارت‌های تک‌موردی فیلتر و لینک ----------
function cb_link($url, $label)
{
    return ['url' => (string)$url, 'label' => (string)$label];
}

function cb_links_block($title, array $items)
{
    return ['type' => 'links', 'title' => (string)$title, 'items' => array_values($items)];
}

// خروجی کارت فیلتر بازطراحی‌شده: یک کارت واحد با تعداد (مثلا «۲۰ مورد یافت شد») و دکمه‌ی «مشاهده»
function cb_filter_block($title, $url, $count = null, array $tags = [], $summary = '', array $items = [], $action = 'مشاهده')
{
    return [
        'type'    => 'filter',
        'title'   => (string)$title,
        'count'   => $count === null ? null : (int)$count,
        'summary' => (string)$summary,
        'tags'    => array_values(array_filter(array_map('strval', $tags), function ($x) { return $x !== ''; })),
        'url'     => (string)$url,
        'action'  => $action !== '' ? (string)$action : 'مشاهده',
        'items'   => [],
    ];
}

function cb_cond_tags(array $m, array $conds, $q = '', $sort = '', $dir = 'desc')
{
    $fields = list_fields($m);
    $tags = [];
    foreach ($conds as $c) {
        $f = $c['f'] ?? '';
        $o = $c['o'] ?? '';
        $v = (string)($c['v'] ?? '');
        $fl = $fields[$f]['label'] ?? $f;
        $ops = list_ops($fields[$f]['kind'] ?? 'text');
        $ol = $ops[$o] ?? $o;
        if (($fields[$f]['kind'] ?? '') === 'number' && is_numeric($v)) $v = number_format((float)$v);
        $tags[] = $fl . ' ' . $ol . ($v !== '' ? ' «' . $v . '»' : '');
    }
    if ($q !== '') $tags[] = 'جستجو: ' . $q;
    if ($sort === 'psum') $tags[] = 'مرتب: جمع کل (' . ($dir === 'asc' ? 'صعودی' : 'نزولی') . ')';
    elseif ($sort === 'pcnt') $tags[] = 'مرتب: تعداد دفعات (' . ($dir === 'asc' ? 'صعودی' : 'نزولی') . ')';
    elseif ($sort !== '' && isset($fields[$sort])) $tags[] = 'مرتب: ' . $fields[$sort]['label'];
    return $tags;
}

function cb_module_arg(array $a)
{
    $m = cb_modules()[(string)($a['module'] ?? '')] ?? null;
    return $m ?: null;
}

function cb_raw_conditions(array $a)
{
    $raw = [];
    foreach (array_slice((array)($a['conditions'] ?? []), 0, 8) as $c) {
        if (!is_array($c)) continue;
        $raw[] = [
            'f' => (string)($c['field'] ?? $c['f'] ?? ''),
            'o' => (string)($c['op'] ?? $c['o'] ?? ''),
            'v' => is_scalar($c['value'] ?? $c['v'] ?? '') ? (string)($c['value'] ?? $c['v'] ?? '') : '',
            'j' => (($c['join'] ?? $c['j'] ?? 'and') === 'or') ? 'or' : 'and',
        ];
    }
    return $raw;
}

function cb_filter(array $m, array $a)
{
    $raw = cb_raw_conditions($a);
    $num = cb_first_field($m, 'number');
    if ($num && (int)($a['min_total'] ?? 0) > 0) $raw[] = ['f' => 'agg.sum.' . $num, 'o' => 'gte', 'v' => (string)(int)$a['min_total'], 'j' => 'and'];
    if ($num && (int)($a['min_count'] ?? 0) > 0) $raw[] = ['f' => 'agg.count', 'o' => 'gte', 'v' => (string)(int)$a['min_count'], 'j' => 'and'];
    list($fsql, $fp, $conds, $err) = list_build_filter($m, $raw);
    if ($err === '' && count($conds) < count($raw)) $err = 'یکی از شرط‌ها نامعتبر بود؛ کلیدهای مجاز را از طرح ماژول بررسی کن.';
    return [$fsql !== '' ? "($fsql)" : '1', $fp, $conds, $err];
}

function cb_first_field(array $m, $kind)
{
    foreach ($m['fields'] as $k => $def) {
        if (($def['kind'] ?? '') === $kind && preg_match('/^\w+$/', $k)) return $k;
    }
    return null;
}

// یافتن شخص موجود در بانک با نام (عنوان‌زدایی و نرمال‌سازی هوشمند)
function cb_resolve_existing_person($pid_in, $name_in)
{
    $pid = (int)$pid_in;
    if ($pid > 0) {
        if (!cb_is_known($pid)) {
            return [null, 'این person_id در این گفتگو واکشی نشده؛ اول با filter_persons جستجو کن یا person_name بده.'];
        }
        $p = cb_get_person($pid);
        return $p ? [$p, ''] : [null, 'شخص پیدا نشد.'];
    }
    $clean = cb_strip_titles($name_in);
    if ($clean === '') return [null, 'نام یا شناسه‌ی شخص مشخص نشده است.'];
    if (mb_strlen(normalize_fa($clean)) < 2) return [null, 'نام شخص کوتاه است؛ نام کامل را بنویسید.'];

    $nn = cb_norm_person_key($clean);
    $nn_compact = str_replace(' ', '', $nn);
    $all = cb_search_name_rows($clean, '', 20);
    if (!$all) return [null, 'شخصی با نام «' . $clean . '» در بانک پیدا نشد.'];

    $exact = [];
    foreach ($all as $p) {
        $pk = cb_norm_person_key(person_name($p));
        if ($pk === $nn || str_replace(' ', '', $pk) === $nn_compact) $exact[] = $p;
    }
    $pick = $exact ?: $all;
    if (count($pick) === 1) {
        cb_known_add((int)($GLOBALS['cb_chat_id'] ?? 0), [(int)$pick[0]['id']]);
        return [$pick[0], ''];
    }
    cb_known_add((int)($GLOBALS['cb_chat_id'] ?? 0), array_map('intval', array_column(array_slice($pick, 0, 6), 'id')));
    $opts = array_map(function ($p) {
        return '#' . $p['id'] . ' ' . person_name($p)
            . ($p['father_name'] !== '' ? ' (فرزند ' . $p['father_name'] . ')' : '')
            . ($p['national_code'] !== '' ? ' [کد ' . cb_maskc($p['national_code']) . ']' : '');
    }, array_slice($pick, 0, 6));
    return [null, 'چند شخص مشابه «' . $clean . '» پیدا شد: ' . implode(' ، ', $opts) . ' — از کاربر بپرس کدام یکی است.'];
}

// ---------- تعریف ابزارها ----------
function cb_tool_defs()
{
    $s = function ($props, $req = []) { return ['type' => 'object', 'properties' => $props, 'required' => $req]; };
    $str = function ($d) { return ['type' => 'string', 'description' => $d]; };
    $int = function ($d) { return ['type' => 'integer', 'description' => $d]; };
    $bool = function ($d) { return ['type' => 'boolean', 'description' => $d]; };
    $cond = ['type' => 'array', 'description' => 'شرط‌های فیلتر', 'items' => [
        'type' => 'object',
        'properties' => [
            'field' => $str('کلید فیلد یا person.name / person.father_name / person.category / person.type / agg.sum.X / agg.count'),
            'op'    => $str('eq|ne|gt|gte|lt|lte|has|nhas|starts|empty|nempty'),
            'value' => $str('مقدار (تاریخ شمسی 1405/01/01)'),
            'join'  => $str('and|or'),
        ],
        'required' => ['field', 'op'],
    ]];

    return [
        // ----- خواندن و فیلتر (خروجی: کارت شمارنده + دکمه مشاهده) -----
        'overview' => ['desc' => 'آمار کلی بانک و همه ماژول‌ها با لینک هر بخش.', 'params' => $s([]), 'write' => false],
        'find_pages' => ['desc' => 'پیدا کردن صفحه‌های سامانه و دادن لینکشان.', 'params' => $s(['query' => $str('بخشی از نام صفحه')]), 'write' => false],
        'filter_persons' => [
            'desc' => 'جستجو و فیلتر اشخاص در تمام فیلدها (نام، شغل، بیوگرافی، توضیحات، آدرس، شماره، سن و...) + کارت «N مورد یافت شد» با دکمه مشاهده.',
            'params' => $s([
                'query'      => $str('متن جستجو در همه فیلدهای شخص (نام، شغل، بیوگرافی، توضیحات، کد ملی، شماره...)'),
                'type'       => $str('real|legal'),
                'category'   => $str('نام دسته‌بندی یا __none__'),
                'module'     => $str('نام ماژول (فقط کسانی که در آن رکورد دارند)'),
                'age_min'    => $int('حداقل سن (سال)'),
                'age_max'    => $int('حداکثر سن (سال)'),
                'conditions' => ['type' => 'array', 'description' => 'شرط‌های دقیق فیلتر اشخاص', 'items' => [
                    'type' => 'object',
                    'properties' => [
                        'field' => $str('person.any | person.age | person.name | person.type | person.father_name | person.national_code | person.category | person.birth_date | person.phones | person.address | person.bio | person.notes | person.created_at'),
                        'op'    => $str('eq|ne|gt|gte|lt|lte|has|nhas|starts|empty|nempty'),
                        'value' => $str('مقدار (سن به سال، تاریخ شمسی 1405/01/01)'),
                        'join'  => $str('and|or'),
                    ],
                    'required' => ['field', 'op'],
                ]],
                'fcol'       => $str('father_name|address|bio|notes|national_code|loan_referrer'),
                'fval'       => $str('مقدار جستجو در ستون fcol'),
                'b_from'     => $str('تاریخ تولد از (شمسی)'),
                'b_to'       => $str('تاریخ تولد تا (شمسی)'),
                'sort'       => $str('id|first|last'),
                'dir'        => $str('asc|desc'),
                'limit'      => $int('حداکثر نمونه برای پاسخ داخلی'),
            ]),
            'write' => false,
        ],
        'get_person' => [
            'desc' => 'مشخصات کامل پرونده یک شخص و سوابقش در همه ماژول‌ها + کارت مشاهده پرونده.',
            'params' => $s(['person_id' => $int('شناسه شخص'), 'person_name' => $str('نام کامل شخص')]),
            'write' => false,
        ],
        'filter_module' => [
            'desc' => 'فیلتر، جستجو و تجمیع یک ماژول جدول‌دار (اهدایی خیرین، حمایت دارویی/معیشتی، متقاضی تجهیزات و...) + کارت «N مورد یافت شد» با دکمه مشاهده.',
            'params' => $s([
                'module'     => $str('نام ماژول'),
                'conditions' => $cond,
                'min_total'  => $int('حداقل جمع کل هر شخص'),
                'min_count'  => $int('حداقل تعداد دفعات هر شخص'),
                'query'      => $str('جستجوی متنی'),
                'sort'       => $str('فیلد ماژول یا psum یا pcnt یا first'),
                'dir'        => $str('asc|desc'),
                'limit'      => $int('حداکثر نمونه'),
            ], ['module']),
            'write' => false,
        ],
        'aggregate_records' => [
            'desc' => 'آمار گروهی یک ماژول (به تفکیک فیلد لیستی، person.type، month یا year) + کارت مشاهده.',
            'params' => $s(['module' => $str('نام ماژول'), 'group_by' => $str('فیلد لیستی | person.type | month | year'), 'sum_field' => $str('فیلد عددی برای جمع'), 'conditions' => $cond], ['module', 'group_by']),
            'write' => false,
        ],
        'filter_letters' => [
            'desc' => 'فیلتر نامه‌ها و مکاتبات (وارده/خارجه، موضوع، تاریخ، شخص) + کارت «N مورد یافت شد» با دکمه مشاهده.',
            'params' => $s([
                'direction'   => $str('خارجه|وارده|all'),
                'person_id'   => $int('شناسه شخص'),
                'person_name' => $str('نام گیرنده/فرستنده'),
                'query'       => $str('جستجو در موضوع/متن/شماره نامه'),
                'from'        => $str('از تاریخ (شمسی)'),
                'to'          => $str('تا تاریخ (شمسی)'),
                'limit'       => $int('حداکثر نمونه'),
            ]),
            'write' => false, 'module' => 'correspondence',
        ],
        'filter_loans' => [
            'desc' => 'فیلتر تحویل‌های امانی (در دست متقاضی/مهلت‌گذشته/برگشته) + کارت «N مورد یافت شد» با دکمه مشاهده.',
            'params' => $s(['status' => $str('out|late|back|all'), 'person_id' => $int('شناسه شخص'), 'person_name' => $str('نام شخص'), 'query' => $str('نام کالا/شماره/متقاضی'), 'from' => $str('تحویل از (شمسی)'), 'to' => $str('تحویل تا (شمسی)'), 'limit' => $int('حداکثر نمونه')]),
            'write' => false, 'module' => 'equipment_loans',
        ],
        'filter_assets' => [
            'desc' => 'فیلتر اموال دائمی و امانی + کارت «N مورد یافت شد» با دکمه مشاهده.',
            'params' => $s(['kind' => $str('loan|permanent'), 'category' => $str('دسته‌بندی'), 'avail' => $str('free|out|all'), 'available_only' => $bool('فقط اموال امانی آزاد'), 'query' => $str('عنوان، شماره یا توضیح'), 'from' => $str('از تاریخ (شمسی)'), 'to' => $str('تا تاریخ (شمسی)'), 'limit' => $int('حداکثر نمونه')]),
            'write' => false, 'module' => 'assets',
        ],
        'filter_meetings' => [
            'desc' => 'فیلتر صورتجلسات + کارت «N مورد یافت شد» با دکمه مشاهده.',
            'params' => $s(['query' => $str('جستجو در عنوان/مکان/دستورکار/مصوبات'), 'from' => $str('از تاریخ شمسی'), 'to' => $str('تا تاریخ شمسی'), 'member_id' => $int('شناسه عضو'), 'member_name' => $str('نام عضو'), 'limit' => $int('حداکثر نمونه')]),
            'write' => false, 'module' => 'meetings',
        ],
        'filter_resolutions' => [
            'desc' => 'فیلتر مصوبات جلسات + کارت «N مورد یافت شد» با دکمه مشاهده.',
            'params' => $s(['status' => $str('pending|done|cancelled|all'), 'due' => $str('overdue|today|soon|has_due|no_due|all'), 'assignee_id' => $int('شناسه مسئول'), 'assignee_name' => $str('نام مسئول'), 'meeting_id' => $int('شناسه جلسه'), 'query' => $str('متن مصوبه یا جلسه'), 'limit' => $int('حداکثر نمونه')]),
            'write' => false, 'module' => 'meetings',
        ],
        'filter_stays' => [
            'desc' => 'فیلتر اقامت‌های همراه‌سرا + کارت «N مورد یافت شد» با دکمه مشاهده.',
            'params' => $s(['status' => $str('in|out|all'), 'shelter_id' => $int('شناسه ساختمان'), 'query' => $str('نام مهمان/بیمار/واحد'), 'limit' => $int('حداکثر نمونه')]),
            'write' => false, 'module' => 'hamrahsara',
        ],
        'list_rooms' => [
            'desc' => 'وضعیت اتاق‌ها و ساختمان‌های همراه‌سرا + کارت «N مورد یافت شد» با دکمه مشاهده.',
            'params' => $s(['shelter_id' => $int('شناسه ساختمان'), 'free_only' => $bool('فقط اتاق‌های خالی')]),
            'write' => false, 'module' => 'hamrahsara',
        ],
        'filter_events' => [
            'desc' => 'فیلتر مناسبت‌های تقویمی + کارت «N مورد یافت شد» با دکمه مشاهده.',
            'params' => $s(['when' => $str('today|7|30|all'), 'query' => $str('بخشی از عنوان'), 'limit' => $int('حداکثر نمونه')]),
            'write' => false, 'module' => 'events',
        ],
        'filter_projects' => [
            'desc' => 'فیلتر پروژه‌ها و پویش‌ها (فعال، تکمیل‌شده، بایگانی) + کارت «N مورد یافت شد» با دکمه مشاهده.',
            'params' => $s([
                'kind'   => $str('project|campaign|all'),
                'status' => $str('planning|active|paused|completed|archived|all'),
                'query'  => $str('جستجو در عنوان/کد/توضیحات'),
                'limit'  => $int('حداکثر نمونه'),
            ]),
            'write' => false, 'module' => 'projects',
        ],
        'filter_strategic_plans' => [
            'desc' => 'فیلتر برنامه‌های راهبردی و بازه‌های زمانی به همراه محورها و مستندات + کارت مشاهده.',
            'params' => $s([
                'status' => $str('draft|active|archived|all'),
                'query'  => $str('جستجو در بازه/عنوان/چشم‌انداز/اسناد'),
                'limit'  => $int('حداکثر نمونه'),
            ]),
            'write' => false, 'module' => 'strategic_plan',
        ],
        'activity_report' => [
            'desc' => 'گزارش فعالیت کاربران (فقط مدیر) + کارت مشاهده لاگ‌ها.',
            'params' => $s(['user' => $str('نام یا نام‌کاربری'), 'days' => $int('چند روز اخیر'), 'from' => $str('از تاریخ شمسی'), 'to' => $str('تا تاریخ شمسی'), 'action_contains' => $str('عبارت در عملیات'), 'limit' => $int('حداکثر نمونه')]),
            'write' => false, 'admin' => true,
        ],
        'list_users' => [
            'desc' => 'فهرست کاربران سامانه (فقط مدیر) + کارت مشاهده.',
            'params' => $s([]),
            'write' => false, 'admin' => true,
        ],

        // ----- نوشتن / ایجاد هوشمند (همیشه با تایید کاربر) -----
        'create_person' => [
            'desc' => 'پیشنهاد ساخت پرونده‌ی شخص جدید (حقیقی یا حقوقی).',
            'params' => $s([
                'type' => $str('real|legal'), 'first_name' => $str('نام'), 'last_name' => $str('نام خانوادگی'), 'company_name' => $str('نام شرکت/موسسه'),
                'national_code' => $str('کد/شناسه ملی'), 'father_name' => $str('نام پدر'), 'birth_date' => $str('تاریخ تولد شمسی'),
                'phones' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'شماره‌های تماس'],
                'category' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'دسته‌بندی‌ها'],
                'address' => $str('آدرس'), 'bio' => $str('بیوگرافی'), 'notes' => $str('یادداشت داخلی'),
                'loan_referrer' => $str('معرف امانی'), 'loan_documents' => $str('مدارک امانی'),
            ], ['type']),
            'write' => true,
        ],
        'add_person_phone' => [
            'desc' => 'پیشنهاد افزودن شماره تماس جدید به پرونده شخص (در صورت نیاز شخص را می‌سازد).',
            'params' => $s(['person_name' => $str('نام کامل شخص'), 'person_id' => $int('شناسه شخص'), 'person_ref' => $int('action_id شخص جدید'), 'phones' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'شماره‌ها'], 'phone' => $str('یک شماره تکی')], []),
            'write' => true,
        ],
        'add_person_relation' => [
            'desc' => 'پیشنهاد ثبت ارتباط بین دو شخص در پرونده.',
            'params' => $s(['person_name' => $str('نام شخص اصلی'), 'person_id' => $int('شناسه شخص اصلی'), 'person_ref' => $int('action_id شخص جدید'), 'related_name' => $str('نام شخص مرتبط'), 'related_id' => $int('شناسه شخص مرتبط'), 'title' => $str('نسبت/سمت'), 'notes' => $str('توضیحات')]),
            'write' => true,
        ],
        'add_record' => [
            'desc' => 'پیشنهاد ثبت رکورد جدید در ماژول‌های جدول‌دار (اهدای خیرین، حمایت دارویی، حمایت معیشتی، متقاضی تجهیزات، سفارشی). اگر شخص جدید باشد گام ساخت شخص را خودکار اضافه می‌کند.',
            'params' => $s([
                'module'          => $str('نام ماژول (مثلا donations، drug_support، living_support، equipment_requests)'),
                'person_name'     => $str('نام کامل شخص'),
                'person_type'     => $str('real|legal'),
                'person_id'       => $int('شناسه شخص'),
                'person_ref'      => $int('action_id شخص جدید'),
                'person_phones'   => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'تلفن برای شخص جدید'],
                'national_code'   => $str('کد ملی برای شخص جدید'),
                'father_name'     => $str('نام پدر برای شخص جدید'),
                'person_category' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'دسته‌بندی شخص جدید'],
                'amount_unit'     => $str('ریال یا تومان'),
                'fields'          => ['type' => 'object', 'description' => 'کلید یا برچسب فیلد ← مقدار'],
            ], ['module', 'fields']),
            'write' => true,
        ],
        'create_letter' => [
            'desc' => 'پیشنهاد ثبت نامه وارده/خارجه (در صورت نیاز شخص را هم می‌سازد).',
            'params' => $s([
                'person_name' => $str('نام کامل گیرنده/فرستنده'), 'person_type' => $str('real|legal'), 'person_id' => $int('شناسه شخص'), 'person_ref' => $int('action_id شخص جدید'),
                'direction' => $str('خارجه|وارده'), 'subject' => $str('موضوع'), 'body' => $str('متن بدنه (هر بند در یک خط)'),
                'recipient_title' => $str('عنوان گیرنده'), 'letter_date' => $str('تاریخ شمسی'), 'cc' => $str('رونوشت'), 'signer' => $str('امضاکننده'), 'signer_title' => $str('سمت'), 'description' => $str('یادداشت داخلی'),
            ], ['subject', 'body']),
            'write' => true, 'module' => 'correspondence',
        ],
        'create_asset' => [
            'desc' => 'پیشنهاد ثبت مال جدید (دائمی یا امانی). شماره ۶ رقمی در صورت خالی بودن خودکار ساخته می‌شود.',
            'params' => $s(['kind' => $str('permanent|loan'), 'title' => $str('عنوان مال'), 'asset_no' => $str('شماره ۶ رقمی (اختیاری)'), 'category' => $str('دسته‌بندی'), 'price' => $str('قیمت'), 'penalty' => $str('جریمه دیرکرد امانی'), 'amount_unit' => $str('ریال یا تومان'), 'acquired_at' => $str('تاریخ خرید/اهدا شمسی'), 'description' => $str('توضیحات')], ['kind', 'title']),
            'write' => true, 'module' => 'assets',
        ],
        'create_loan' => [
            'desc' => 'پیشنهاد ثبت پرونده/تحویل امانی به شخص. می‌توانی asset_ids بدهی یا مستقیما نام کالا را در asset_names / asset_query بدهی تا از اموال آزاد انتخاب شود (اگر شخص جدید باشد گام ساخت پرونده‌اش خودکار اضافه می‌شود).',
            'params' => $s([
                'person_name'     => $str('نام کامل متقاضی'),
                'person_type'     => $str('real|legal'),
                'person_id'       => $int('شناسه متقاضی'),
                'person_ref'      => $int('action_id شخص جدید'),
                'person_phones'   => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'تلفن برای شخص جدید'],
                'national_code'   => $str('کد ملی برای شخص جدید'),
                'father_name'     => $str('نام پدر برای شخص جدید'),
                'person_address'  => $str('آدرس برای شخص جدید'),
                'asset_ids'       => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'شناسه‌های مال امانی آزاد'],
                'asset_names'     => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'نام یا شماره اموال امانی درخواستی (مثلا ["ویلچر"])'],
                'asset_query'     => $str('نام یک کالا برای انتخاب خودکار از اموال آزاد (مثلا ویلچر)'),
                'count'           => $int('تعداد مورد نیاز از asset_query (پیش‌فرض 1)'),
                'delivered_at'    => $str('تاریخ تحویل شمسی (پیش‌فرض امروز)'),
                'days'            => $int('مهلت به روز'),
                'referrer'        => $str('معرف'),
                'documents'       => $str('مدارک'),
            ]),
            'write' => true, 'module' => 'equipment_loans',
        ],
        'return_loan' => [
            'desc' => 'پیشنهاد ثبت بازگشت مال امانی (با item_id یا با نام شخص و نام کالا).',
            'params' => $s(['item_id' => $int('شناسه ردیف تحویل'), 'person_id' => $int('شناسه شخص'), 'person_name' => $str('نام متقاضی'), 'asset_query' => $str('نام یا شماره کالا'), 'return_date' => $str('تاریخ بازگشت شمسی')]),
            'write' => true, 'module' => 'equipment_loans',
        ],
        'set_request_status' => [
            'desc' => 'پیشنهاد تغییر وضعیت درخواست تجهیزات.',
            'params' => $s(['request_id' => $int('شناسه درخواست'), 'status' => $str('وضعیت جدید')], ['request_id', 'status']),
            'write' => true, 'module' => 'equipment_requests',
        ],
        'create_stay' => [
            'desc' => 'پیشنهاد ثبت ورود مهمان در همراه‌سرا (شماره موبایل در صورت موجود بودن در پرونده خودکار برداشته می‌شود؛ اگر اتاق خالی دلخواه است auto_room=true بده).',
            'params' => $s([
                'person_name' => $str('نام کامل تحویل‌گیرنده'), 'person_type' => $str('real|legal'), 'person_id' => $int('شناسه تحویل‌گیرنده'), 'person_ref' => $int('action_id شخص جدید'),
                'room_id' => $int('شناسه اتاق خالی'), 'room_number' => $str('شماره اتاق'), 'auto_room' => $bool('انتخاب خودکار اولین اتاق خالی'), 'shelter_id' => $int('شناسه ساختمان'),
                'phone' => $str('شماره موبایل 09xxxxxxxxx'), 'patient_name' => $str('نام بیمار'), 'persons' => $int('تعداد نفرات'), 'note' => $str('توضیحات'),
            ]),
            'write' => true, 'module' => 'hamrahsara',
        ],
        'checkout_stay' => [
            'desc' => 'پیشنهاد ثبت تخلیه و خروج مهمان همراه‌سرا (با stay_id یا room_number یا guest_name).',
            'params' => $s(['stay_id' => $int('شناسه اقامت'), 'room_number' => $str('شماره اتاق'), 'guest_name' => $str('نام مهمان')]),
            'write' => true, 'module' => 'hamrahsara',
        ],
        'create_event' => [
            'desc' => 'پیشنهاد ثبت مناسبت تقویمی جدید.',
            'params' => $s(['title' => $str('عنوان مناسبت'), 'calendar_type' => $str('jalali|gregorian|hijri'), 'event_month' => $int('ماه 1 تا 12'), 'event_day' => $int('روز 1 تا 31')], ['title', 'event_month', 'event_day']),
            'write' => true, 'module' => 'events',
        ],
        'create_meeting' => [
            'desc' => 'پیشنهاد ثبت صورتجلسه جدید با اعضا، دستور کارها، شرح جلسه و مصوبات.',
            'params' => $s([
                'title' => $str('عنوان یا موضوع جلسه'), 'meeting_date' => $str('تاریخ جلسه شمسی (پیش‌فرض امروز)'), 'meeting_no' => $str('شماره جلسه'), 'start_time' => $str('ساعت شروع'), 'location' => $str('مکان'), 'summary' => $str('شرح جلسه'),
                'members' => ['type' => 'array', 'description' => 'اعضای حاضر', 'items' => ['type' => 'object', 'properties' => ['person_name' => $str('نام کامل عضو'), 'person_id' => $int('شناسه عضو'), 'role_title' => $str('سمت در جلسه')]]],
                'agendas' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'موارد دستور کار'],
                'resolutions' => ['type' => 'array', 'description' => 'مصوبات', 'items' => ['type' => 'object', 'properties' => [
                    'content' => $str('شرح مصوبه'), 'due_date' => $str('مهلت شمسی'), 'notify_sms' => $bool('اطلاع‌رسانی پیامکی'),
                    'assignees' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'نام کامل مسئولان پیگیری'],
                ], 'required' => ['content']]],
            ], ['title']),
            'write' => true, 'module' => 'meetings',
        ],
        'set_resolution_status' => [
            'desc' => 'پیشنهاد تغییر وضعیت یک مصوبه (pending|done|cancelled).',
            'params' => $s(['resolution_id' => $int('شناسه مصوبه'), 'status' => $str('pending|done|cancelled'), 'notes' => $str('توضیح پیگیری')], ['resolution_id', 'status']),
            'write' => true, 'module' => 'meetings',
        ],
        'filter_work_reports' => [
            'desc' => 'فیلتر گزارش‌های فعالیت خود کاربر + کارت «N مورد یافت شد» با دکمه مشاهده.',
            'params' => $s([
                'location_type' => $str('office|outside|all'),
                'work_time'     => $str('in_hours|out_hours|all'),
                'from'          => $str('از تاریخ شمسی'),
                'to'            => $str('تا تاریخ شمسی'),
                'query'         => $str('جستجو در عنوان/نتیجه/توضیحات'),
                'limit'         => $int('حداکثر نمونه'),
            ]),
            'write' => false, 'module' => 'worklog',
        ],
        'filter_work_tasks' => [
            'desc' => 'فیلتر لیست وظایف خود کاربر (در انتظار، در حال انجام، مهلت‌گذشته، امروز و...) + کارت «N مورد یافت شد» با دکمه مشاهده.',
            'params' => $s([
                'status' => $str('open|pending|doing|done|cancelled|all'),
                'due'    => $str('overdue|today|soon|has_due|no_due|all'),
                'query'  => $str('جستجو در عنوان وظیفه'),
                'limit'  => $int('حداکثر نمونه'),
            ]),
            'write' => false, 'module' => 'worklog',
        ],
        'create_work_report' => [
            'desc' => 'پیشنهاد ثبت گزارش جدید در ماژول وظایف و گزارش.',
            'params' => $s([
                'title'         => $str('عنوان گزارش'),
                'activity_date' => $str('تاریخ فعالیت شمسی (پیش‌فرض امروز)'),
                'location_type' => $str('office (دفتر) | outside (خارج دفتر)'),
                'work_time'     => $str('in_hours (داخل تایم کاری) | out_hours (خارج تایم کاری)'),
                'result'        => $str('نتیجه فعالیت'),
                'description'   => $str('توضیحات'),
            ], ['title']),
            'write' => true, 'module' => 'worklog',
        ],
        'create_work_task' => [
            'desc' => 'پیشنهاد ثبت وظیفه‌ی جدید برای خود کاربر.',
            'params' => $s([
                'title'    => $str('عنوان وظیفه'),
                'due_date' => $str('مهلت / حداکثر تاریخ انجام (شمسی، اختیاری)'),
                'status'   => $str('pending|doing|done|cancelled (پیش‌فرض pending)'),
            ], ['title']),
            'write' => true, 'module' => 'worklog',
        ],
        'set_work_task_status' => [
            'desc' => 'پیشنهاد تغییر وضعیت یک وظیفه‌ی کاربر (pending|doing|done|cancelled).',
            'params' => $s([
                'task_id' => $int('شناسه وظیفه'),
                'status'  => $str('pending|doing|done|cancelled'),
            ], ['task_id', 'status']),
            'write' => true, 'module' => 'worklog',
        ],
    ];
}

function cb_tools_for_user()
{
    $out = [];
    $mods = modules();
    $can_write = cb_opt('allow_write', '1') === '1';
    foreach (cb_tool_defs() as $name => $d) {
        if (!empty($d['admin']) && !is_admin()) continue;
        if (!empty($d['module']) && !isset($mods[$d['module']])) continue;
        if (!empty($d['write']) && !$can_write) continue;
        if ($name === 'add_record' && !cb_writable_modules()) continue;
        if (in_array($name, ['create_stay', 'checkout_stay'], true) && function_exists('hs_can_write') && !hs_can_write()) continue;
        $out[$name] = $d;
    }
    return $out;
}

function cb_tools_schema(array $tools)
{
    $o = [];
    foreach ($tools as $name => $d) {
        $params = $d['params'];
        if (empty($params['properties'])) $params['properties'] = new stdClass();
        if (empty($params['required'])) unset($params['required']);
        $o[] = ['type' => 'function', 'function' => ['name' => $name, 'description' => $d['desc'] . (!empty($d['write']) ? ' (فقط پیشنهاد)' : ''), 'parameters' => $params]];
    }
    return $o;
}

/* ======================================================================
 *  ابزارهای خواندنی و ساخت کارت واحد فیلتر («N مورد یافت شد» + دکمه «مشاهده»)
 * ====================================================================== */

function cb_t_overview(array $a)
{
    $mods = modules();
    $data = [];
    $items = [];
    $n = (int)db()->query("SELECT COUNT(*) FROM persons")->fetchColumn();
    $data['persons'] = $n;
    $items[] = cb_link(url('persons'), 'اشخاص — ' . number_format($n) . ' پرونده');

    foreach (cb_modules() as $name => $m) {
        $num = cb_first_field($m, 'number');
        $st = db()->query("SELECT COUNT(*) n" . ($num ? ", COALESCE(SUM(`$num`),0) s" : '') . " FROM `{$m['table']}`");
        $r = $st->fetch();
        $title = $m['menu_title'] ?? $m['title'] ?? $name;
        $row = ['module' => $name, 'title' => $title, 'records' => (int)$r['n']];
        $label = number_format((int)$r['n']) . ' مورد';
        if ($num) {
            $row['total'] = (int)$r['s'];
            $row['unit'] = cb_unit($m);
            $label .= ' | جمع ' . number_format((int)$r['s']) . ' ' . cb_unit($m);
        }
        $data['modules'][] = $row;
        $items[] = cb_link(list_link($m, [], !empty($m['list_default']) ? ['s' => '__all__'] : []), $title . ' — ' . $label);
    }
    if (isset($mods['equipment_loans'])) {
        $lo = (int)db()->query("SELECT COUNT(*) FROM equipment_loan_items WHERE returned_at IS NULL")->fetchColumn();
        $ll = (int)db()->query("SELECT COUNT(*) FROM equipment_loan_items WHERE returned_at IS NULL AND due_at < CURDATE()")->fetchColumn();
        $data['equipment_loans'] = ['active' => $lo, 'late' => $ll];
        $items[] = cb_link(module_url('equipment_loans', 'list', ['st' => 'out']), 'تحویل‌های امانی — ' . number_format($lo) . ' فعال' . ($ll ? ' (' . number_format($ll) . ' مهلت‌گذشته)' : ''));
    }
    if (isset($mods['assets'])) {
        $ap = (int)db()->query("SELECT COUNT(*) FROM assets WHERE kind = 'permanent'")->fetchColumn();
        $al = (int)db()->query("SELECT COUNT(*) FROM assets WHERE kind = 'loan'")->fetchColumn();
        $data['assets'] = ['permanent' => $ap, 'loan' => $al];
        $items[] = cb_link(module_url('assets', 'list_loan'), 'اموال — ' . number_format($al) . ' امانی و ' . number_format($ap) . ' دائمی');
    }
    if (isset($mods['meetings'])) {
        $mc = (int)db()->query("SELECT COUNT(*) FROM meetings")->fetchColumn();
        $rp = (int)db()->query("SELECT COUNT(*) FROM meeting_resolutions WHERE status = 'pending'")->fetchColumn();
        $data['meetings'] = ['meetings' => $mc, 'pending_resolutions' => $rp];
        $items[] = cb_link(module_url('meetings', 'list'), 'صورتجلسات — ' . number_format($mc) . ' جلسه (' . number_format($rp) . ' مصوبه‌ی باز)');
    }
    if (isset($mods['hamrahsara'])) {
        $sc = function_exists('hs_scope') ? (int)hs_scope() : 0;
        $si = (int)db()->query("SELECT COUNT(*) FROM hs_stays WHERE check_out IS NULL" . ($sc ? " AND shelter_id = $sc" : ''))->fetchColumn();
        $data['hamrahsara'] = ['active_stays' => $si];
        $items[] = cb_link(module_url('hamrahsara', 'list', ['st' => 'in']), 'همراه‌سرا — ' . number_format($si) . ' واحد اشغال');
    }
    if (isset($mods['events'])) {
        $ev = (int)db()->query("SELECT COUNT(*) FROM `events`")->fetchColumn();
        $data['events'] = ['count' => $ev];
        $items[] = cb_link(module_url('events', 'list'), 'یادآوری مناسبت‌ها — ' . number_format($ev) . ' مورد');
    }
    if (isset($mods['worklog'])) {
        $wtq = db()->prepare("SELECT COUNT(*) FROM work_tasks WHERE user_id = ? AND status IN ('pending','doing')");
        $wtq->execute([me_id()]);
        $wto = (int)$wtq->fetchColumn();
        $wrq = db()->prepare("SELECT COUNT(*) FROM work_reports WHERE user_id = ?");
        $wrq->execute([me_id()]);
        $wrc = (int)$wrq->fetchColumn();
        $data['worklog'] = ['open_tasks' => $wto, 'reports' => $wrc];
        $items[] = cb_link(module_url('worklog', 'tasks', ['st' => 'open']), 'وظایف و گزارش — ' . number_format($wto) . ' وظیفه‌ی باز و ' . number_format($wrc) . ' گزارش');
    }
    if (isset($mods['projects'])) {
        try {
            $pr_tot = (int)db()->query("SELECT COUNT(*) FROM projects_items")->fetchColumn();
            $pr_act = (int)db()->query("SELECT COUNT(*) FROM projects_items WHERE status = 'active'")->fetchColumn();
            $pr_arch = (int)db()->query("SELECT COUNT(*) FROM projects_items WHERE status IN ('completed','archived')")->fetchColumn();
            $data['projects'] = ['total' => $pr_tot, 'active' => $pr_act, 'archived' => $pr_arch];
            $items[] = cb_link(module_url('projects', 'list'), 'پروژه‌ها و پویش‌ها — ' . number_format($pr_tot) . ' مورد (' . number_format($pr_act) . ' در حال اجرا)');
        } catch (Throwable $e) {}
    }
    if (isset($mods['strategic_plan'])) {
        try {
            $sp_tot = (int)db()->query("SELECT COUNT(*) FROM stp_plans")->fetchColumn();
            $sp_act = (int)db()->query("SELECT COUNT(*) FROM stp_plans WHERE status = 'active'")->fetchColumn();
            $data['strategic_plan'] = ['total' => $sp_tot, 'active' => $sp_act];
            $items[] = cb_link(module_url('strategic_plan', 'list'), 'برنامه‌ی راهبردی — ' . number_format($sp_tot) . ' دوره (' . number_format($sp_act) . ' فعال)');
        } catch (Throwable $e) {}
    }
    return ['data' => $data, 'block' => cb_links_block('نمای کلی سامانه', $items)];
}

function cb_t_find_pages(array $a)
{
    $q = mb_strtolower(trim((string)($a['query'] ?? '')));
    $all = [['title' => 'داشبورد', 'url' => url('dashboard')], ['title' => 'لیست اشخاص', 'url' => url('persons')], ['title' => 'افزودن شخص جدید', 'url' => url('persons', ['add' => 1])]];
    foreach (modules() as $name => $m) {
        if ($name === 'chatbot') continue;
        $mt = $m['menu_title'] ?? $m['title'] ?? $name;
        foreach (($m['pages'] ?? []) as $key => $pg) {
            if (!is_array($pg) || (!empty($pg['admin']) && !is_admin())) continue;
            $all[] = ['title' => $mt . ' ← ' . ($pg['title'] ?? $key), 'url' => module_url($name, $key)];
        }
        if (module_has_list($m)) $all[] = ['title' => $mt . ' ← لیست و فیلتر', 'url' => list_link($m)];
        if (is_admin() && !empty($m['settings'])) $all[] = ['title' => $mt . ' ← تنظیمات', 'url' => url('settings', ['tab' => 'modules', 'mod' => $name])];
    }
    if (is_admin()) {
        $all[] = ['title' => 'لاگ فعالیت‌ها', 'url' => url('settings', ['tab' => 'logs'])];
        $all[] = ['title' => 'کاربران و نقش‌ها', 'url' => url('settings', ['tab' => 'users'])];
    }
    $items = [];
    $data = [];
    foreach ($all as $p) {
        if ($q !== '' && mb_strpos(mb_strtolower($p['title']), $q) === false) continue;
        $items[] = cb_link($p['url'], $p['title']);
        $data[] = $p['title'];
        if (count($items) >= 25) break;
    }
    if (!$items) return ['error' => 'صفحه‌ای با این عنوان پیدا نشد.'];
    return ['data' => ['pages' => $data], 'block' => cb_links_block('صفحه‌های سامانه', $items)];
}

function cb_t_filter_persons(array $a)
{
    $q = trim((string)($a['query'] ?? ''));
    $type = in_array($a['type'] ?? '', ['real', 'legal'], true) ? $a['type'] : '';
    $cat = trim((string)($a['category'] ?? ''));
    $mod = trim((string)($a['module'] ?? ''));
    $mods = cb_modules();
    if ($mod !== '' && !isset($mods[$mod])) return ['error' => 'ماژول نامعتبر یا بدون دسترسی است.'];

    $pm = persons_virtual_module();
    $raw_conds = [];
    $alias = [
        'any' => 'person.any', 'all' => 'person.any', 'age' => 'person.age', 'name' => 'person.name',
        'type' => 'person.type', 'father_name' => 'person.father_name', 'national_code' => 'person.national_code',
        'category' => 'person.category', 'birth_date' => 'person.birth_date', 'phones' => 'person.phones',
        'phone' => 'person.phones', 'address' => 'person.address', 'bio' => 'person.bio', 'notes' => 'person.notes',
        'created_at' => 'person.created_at', 'loan_referrer' => 'person.loan_referrer', 'loan_documents' => 'person.loan_documents',
    ];
    foreach (cb_raw_conditions($a) as $rc) {
        $f = $rc['f'];
        if (isset($alias[$f])) $rc['f'] = $alias[$f];
        $raw_conds[] = $rc;
    }

    if (isset($a['age_min']) && $a['age_min'] !== '' && $a['age_min'] !== null) {
        $amin = (int)fa_to_en((string)$a['age_min']);
        if ($amin >= 0 && $amin <= 150) $raw_conds[] = ['f' => 'person.age', 'o' => 'gte', 'v' => (string)$amin, 'j' => 'and'];
    }
    if (isset($a['age_max']) && $a['age_max'] !== '' && $a['age_max'] !== null) {
        $amax = (int)fa_to_en((string)$a['age_max']);
        if ($amax >= 0 && $amax <= 150) $raw_conds[] = ['f' => 'person.age', 'o' => 'lte', 'v' => (string)$amax, 'j' => 'and'];
    }

    $fcols_map = ['father_name' => 'نام پدر', 'address' => 'آدرس', 'bio' => 'بیوگرافی', 'notes' => 'یادداشت داخلی', 'national_code' => 'کد/شناسه ملی', 'loan_referrer' => 'معرف امانی'];
    $fcol = (string)($a['fcol'] ?? '');
    $fval = trim((string)($a['fval'] ?? ''));
    if ($fcol !== '' && !isset($fcols_map[$fcol])) return ['error' => 'فیلد fcol نامعتبر است. مجاز: ' . implode('، ', array_keys($fcols_map))];
    if ($fcol !== '' && $fval !== '') {
        $raw_conds[] = ['f' => 'person.' . $fcol, 'o' => 'has', 'v' => $fval, 'j' => 'and'];
    }

    $b_from = trim(fa_to_en((string)($a['b_from'] ?? '')));
    $b_to   = trim(fa_to_en((string)($a['b_to'] ?? '')));
    if ($b_from !== '') {
        if (parse_jalali($b_from) === false) return ['error' => 'تاریخ تولد شروع (b_from) معتبر نیست.'];
        $raw_conds[] = ['f' => 'person.birth_date', 'o' => 'gte', 'v' => $b_from, 'j' => 'and'];
    }
    if ($b_to !== '') {
        if (parse_jalali($b_to) === false) return ['error' => 'تاریخ تولد پایان (b_to) معتبر نیست.'];
        $raw_conds[] = ['f' => 'person.birth_date', 'o' => 'lte', 'v' => $b_to, 'j' => 'and'];
    }

    list($fsql, $fparams, $conds, $ferr) = list_build_filter($pm, $raw_conds);
    if ($ferr !== '') return ['error' => $ferr];
    if (count($conds) < count($raw_conds)) return ['error' => 'یکی از شرط‌های فیلتر اشخاص نامعتبر بود.'];

    $s = person_search(mb_substr($q, 0, 100), $mod !== '' ? $mods[$mod] : null);
    $where = $s['where'];
    $par = $s['params'] + $s['order_params'];
    if ($type !== '') { $where .= ' AND p.type = :xt'; $par['xt'] = $type; }
    if ($cat === '__none__') { $where .= " AND (p.category IS NULL OR p.category = '')"; }
    elseif ($cat !== '') { $where .= ' AND p.category LIKE :xc'; $par['xc'] = cats_like($cat); }
    if ($mod !== '') { $where .= " AND EXISTS (SELECT 1 FROM `{$mods[$mod]['table']}` WHERE person_id = p.id)"; }
    if ($fsql !== '') { $where .= " AND ($fsql)"; $par += $fparams; }

    $sorts = ['id' => 'p.id', 'first' => "COALESCE(NULLIF(p.first_name, ''), p.company_name)", 'last' => 'p.last_name'];
    $sort = isset($sorts[$a['sort'] ?? '']) ? (string)$a['sort'] : '';
    $dir  = ($a['dir'] ?? '') === 'desc' ? 'desc' : 'asc';
    $order = $sort !== '' ? ($sorts[$sort] . ' ' . $dir . ', p.id DESC') : $s['order'];

    $cn_par = array_diff_key($par, $s['order_params']);
    $cnt = db()->prepare("SELECT COUNT(*) FROM persons p WHERE $where");
    $cnt->execute($cn_par);
    $total = (int)$cnt->fetchColumn();

    $lim = max(1, min(cb_max_rows(), (int)($a['limit'] ?? 10)));
    $st = db()->prepare("SELECT p.*, (SELECT GROUP_CONCAT(number SEPARATOR ',') FROM person_phones WHERE person_id = p.id) AS phones FROM persons p WHERE $where ORDER BY $order LIMIT $lim");
    $st->execute($par);

    $rows = [];
    foreach ($st->fetchAll() as $p) {
        $ph = array_map('cb_maskp', array_filter(explode(',', (string)$p['phones'])));
        $age_v = null;
        if (!empty($p['birth_date']) && $p['birth_date'] <= date('Y-m-d')) {
            try { $age_v = (int)(new DateTimeImmutable((string)$p['birth_date']))->diff(new DateTimeImmutable('today'))->y; } catch (Throwable $ex) {}
        }
        $rows[] = [
            'person_id'     => (int)$p['id'],
            'name'          => person_name($p),
            'type'          => $p['type'] === 'real' ? 'حقیقی' : 'حقوقی',
            'father_name'   => (string)$p['father_name'],
            'age'           => $age_v,
            'category'      => cats_text($p['category']),
            'national_code' => cb_maskc($p['national_code']),
            'phones'        => $ph,
            'address'       => mb_substr((string)$p['address'], 0, 80),
            'bio'           => mb_substr((string)($p['bio'] ?? ''), 0, 90),
            'notes'         => mb_substr((string)($p['notes'] ?? ''), 0, 90),
        ];
    }

    $q_url = ($q !== '' && mb_strlen(normalize_fa($q), 'UTF-8') >= 3) ? mb_substr($q, 0, 100) : '';
    $url_conds = $conds;
    if ($q !== '' && $q_url === '') {
        $url_conds[] = ['f' => 'person.any', 'o' => 'has', 'v' => mb_substr($q, 0, 100), 'j' => 'and'];
    }
    $uargs = array_filter([
        'type' => $type,
        'm'    => $mod,
        'cat'  => $cat,
        'q'    => $q_url,
        'c'    => $url_conds ?: null,
        'sort' => $sort,
        'dir'  => $sort !== '' ? $dir : '',
    ], function ($v) { return $v !== '' && $v !== null; });

    $tags = [];
    if ($type !== '') $tags[] = 'نوع: ' . ($type === 'real' ? 'حقیقی' : 'حقوقی');
    if ($mod !== '')  $tags[] = 'ماژول: ' . ($mods[$mod]['title'] ?? $mod);
    if ($cat !== '')  $tags[] = 'دسته‌بندی: ' . ($cat === '__none__' ? 'بدون دسته‌بندی' : $cat);
    $tags = array_merge($tags, cb_cond_tags($pm, $conds, $q));

    return [
        'data'  => ['total_matching' => $total, 'shown' => count($rows), 'persons' => $rows],
        'block' => cb_filter_block('فیلتر اشخاص', url('persons', $uargs), $total, $tags, '', [], 'مشاهده'),
    ];
}

function cb_t_get_person(array $a)
{
    list($p, $err) = cb_resolve_existing_person($a['person_id'] ?? 0, $a['person_name'] ?? '');
    if ($err !== '') return ['error' => $err];

    $ph = db()->prepare("SELECT number FROM person_phones WHERE person_id = ? ORDER BY id");
    $ph->execute([$p['id']]);
    $phones = array_map('cb_maskp', $ph->fetchAll(PDO::FETCH_COLUMN));

    $rel1 = db()->prepare("SELECT r.title, x.id AS person_id, x.type, x.first_name, x.last_name, x.company_name FROM person_relations r JOIN persons x ON x.id = r.related_id WHERE r.person_id = ? ORDER BY r.id LIMIT 15");
    $rel1->execute([$p['id']]);
    $rels = array_map(function ($r) { return ['person_id' => (int)$r['person_id'], 'name' => person_name($r), 'title' => (string)$r['title']]; }, $rel1->fetchAll());

    $rel2 = db()->prepare("SELECT r.title, x.id AS person_id, x.type, x.first_name, x.last_name, x.company_name FROM person_relations r JOIN persons x ON x.id = r.person_id WHERE r.related_id = ? ORDER BY r.id LIMIT 15");
    $rel2->execute([$p['id']]);
    $inv = array_map(function ($r) { return ['person_id' => (int)$r['person_id'], 'name' => person_name($r), 'title' => (string)$r['title']]; }, $rel2->fetchAll());

    $fc = db()->prepare("SELECT COUNT(*) FROM person_files WHERE person_id = ?");
    $fc->execute([$p['id']]);

    $d = [
        'person_id'      => (int)$p['id'],
        'name'           => person_name($p),
        'type'           => $p['type'] === 'real' ? 'حقیقی' : 'حقوقی',
        'category'       => cats_text($p['category']),
        'national_code'  => cb_maskc($p['national_code']),
        'father_name'    => (string)$p['father_name'],
        'birth_date'     => cb_jal($p['birth_date']),
        'address'        => mb_substr((string)$p['address'], 0, 200),
        'bio'            => mb_substr((string)$p['bio'], 0, 250),
        'notes'          => mb_substr((string)$p['notes'], 0, 250),
        'loan_referrer'  => (string)($p['loan_referrer'] ?? ''),
        'loan_documents' => (string)($p['loan_documents'] ?? ''),
        'created_at'     => cb_jal($p['created_at']),
        'phones'         => $phones,
        'relations'      => $rels,
        'inverse_relations' => $inv,
        'files_count'    => (int)$fc->fetchColumn(),
        'modules'        => [],
    ];

    $tags = [$d['type']];
    if ($d['category'] !== '') $tags[] = $d['category'];
    if ($d['father_name'] !== '') $tags[] = 'فرزند ' . $d['father_name'];
    if ($phones) $tags[] = count($phones) . ' شماره تماس';
    $sum_parts = [];

    foreach (cb_modules() as $name => $m) {
        $t = $m['table'];
        $num = cb_first_field($m, 'number');
        $st = db()->prepare("SELECT COUNT(*) c" . ($num ? ", COALESCE(SUM(`$num`),0) s" : '') . " FROM `$t` WHERE person_id = ?");
        $st->execute([$p['id']]);
        $r = $st->fetch();
        if (!(int)$r['c']) continue;
        $last = db()->prepare("SELECT * FROM `$t` WHERE person_id = ? ORDER BY id DESC LIMIT 3");
        $last->execute([$p['id']]);
        $item = ['title' => $m['title'] ?? $name, 'count' => (int)$r['c']];
        if ($num) $item['total_' . $num] = (int)$r['s'];
        $item['recent'] = array_map(function ($row) use ($m) { return cb_row_view($m, $row); }, $last->fetchAll());
        $d['modules'][$name] = $item;
        $sum_parts[] = ($m['title'] ?? $name) . ': ' . (int)$r['c'] . ' مورد' . ($num ? ' (' . number_format((int)$r['s']) . ' ' . cb_unit($m) . ')' : '');
    }
    $mods = modules();
    if (isset($mods['equipment_loans'])) {
        $d['loans_out'] = [];
        foreach (eql_person_items($p['id'], true) as $it) $d['loans_out'][] = eql_title($it) . ' (' . $it['asset_no'] . ') تحویل ' . cb_jal($it['delivered_at']);
        if ($d['loans_out']) $sum_parts[] = 'امانی باز: ' . count($d['loans_out']);
    }
    if (isset($mods['meetings'])) {
        $mc = db()->prepare("SELECT COUNT(*) FROM meeting_members WHERE person_id = ?");
        $mc->execute([$p['id']]);
        $rc = db()->prepare("SELECT COUNT(*) FROM meeting_resolution_assignees a JOIN meeting_resolutions r ON r.id = a.resolution_id WHERE a.person_id = ? AND r.status = 'pending'");
        $rc->execute([$p['id']]);
        $d['meetings'] = ['attended' => (int)$mc->fetchColumn(), 'pending_resolutions' => (int)$rc->fetchColumn()];
        if ($d['meetings']['attended'] || $d['meetings']['pending_resolutions']) {
            $sum_parts[] = 'جلسات: ' . $d['meetings']['attended'] . ' | مصوبه باز: ' . $d['meetings']['pending_resolutions'];
        }
    }
    return [
        'data'  => $d,
        'block' => cb_filter_block('پرونده: ' . $d['name'], 'person.php?id=' . (int)$p['id'], null, $tags, implode(' | ', $sum_parts), [], 'مشاهده'),
    ];
}

function cb_t_filter_module(array $a)
{
    $m = cb_module_arg($a);
    if (!$m) return ['error' => 'ماژول نامعتبر یا بدون دسترسی.'];
    list($where, $fp, $conds, $err) = cb_filter($m, $a);
    if ($err !== '') return ['error' => $err];

    $q = mb_substr(trim((string)($a['query'] ?? '')), 0, 100);
    $q_warn = ($q !== '' && mb_strlen(normalize_fa($q), 'UTF-8') < 3);
    if ($q !== '') {
        $scols = [];
        foreach (($m['search'] ?? []) as $c) if (preg_match('/^\w+$/', $c)) $scols[] = "d.`$c`";
        array_push($scols, 'p.first_name', 'p.last_name', 'p.company_name');
        foreach (array_slice(preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY), 0, 6) as $i => $t) {
            $where .= " AND CONCAT_WS(' ', " . implode(', ', $scols) . ") LIKE :q$i";
            $fp["q$i"] = list_esc_like($t);
        }
    }

    $t = $m['table'];
    $num_cols = [];
    foreach ($m['fields'] as $k => $def) if (($def['kind'] ?? '') === 'number' && preg_match('/^\w+$/', $k)) $num_cols[$k] = $def['label'] ?? $k;
    $first_num = $num_cols ? array_key_first($num_cols) : null;

    $sums = '';
    foreach ($num_cols as $k => $l) $sums .= ", COALESCE(SUM(d.`$k`),0) AS s_$k";
    $cn = db()->prepare("SELECT COUNT(*) AS n, COUNT(DISTINCT d.person_id) AS pn$sums FROM `$t` d JOIN persons p ON p.id = d.person_id WHERE $where");
    $cn->execute($fp);
    $agg = $cn->fetch();
    $n = (int)$agg['n'];
    $pn = (int)$agg['pn'];

    $sort = (string)($a['sort'] ?? '');
    if ($sort === '' && ((int)($a['min_total'] ?? 0) > 0 || (int)($a['min_count'] ?? 0) > 0) && $first_num) $sort = 'psum';
    $need_pagg_join = ($first_num && ($sort === 'psum' || $sort === 'pcnt'));

    $sorts = ['first' => "COALESCE(NULLIF(p.first_name, ''), p.company_name)"];
    foreach ($m['fields'] as $k => $def) if (preg_match('/^\w+$/', $k) && ($def['kind'] ?? 'text') !== 'textarea') $sorts[$k] = "d.`$k`";
    if ($need_pagg_join) {
        $sorts['psum'] = 'pagg.p_sum';
        $sorts['pcnt'] = 'pagg.p_cnt';
    }
    $dir = (($a['dir'] ?? 'desc') === 'asc') ? 'asc' : 'desc';
    $order = isset($sorts[$sort])
        ? ((($sort === 'psum' || $sort === 'pcnt') && $first_num) ? ($sorts[$sort] . " $dir, d.person_id, d.`$first_num` DESC, d.id DESC") : ($sorts[$sort] . " $dir, d.id DESC"))
        : 'd.id DESC';

    $lim = max(1, min(cb_max_rows(), (int)($a['limit'] ?? 10)));
    // به‌جای زیرپرسش هم‌بسته برای هر ردیف، در صورت نیاز یک derived join واحد و وگرنه فقط برای شناسه‌های خروجی می‌خوانیم
    if ($need_pagg_join) {
        $join_sql = "LEFT JOIN (SELECT person_id, COUNT(*) AS p_cnt, COALESCE(SUM(`$first_num`),0) AS p_sum FROM `$t` GROUP BY person_id) pagg ON pagg.person_id = d.person_id";
        $st = db()->prepare("SELECT d.*, p.type, p.first_name, p.last_name, p.company_name, COALESCE(pagg.p_sum,0) AS p_sum, COALESCE(pagg.p_cnt,0) AS p_cnt FROM `$t` d JOIN persons p ON p.id = d.person_id $join_sql WHERE $where ORDER BY $order LIMIT $lim");
        $st->execute($fp);
        $fetched = $st->fetchAll();
    } else {
        $st = db()->prepare("SELECT d.*, p.type, p.first_name, p.last_name, p.company_name FROM `$t` d JOIN persons p ON p.id = d.person_id WHERE $where ORDER BY $order LIMIT $lim");
        $st->execute($fp);
        $fetched = $st->fetchAll();
        if ($first_num && $fetched) {
            $pids = array_values(array_unique(array_map('intval', array_column($fetched, 'person_id'))));
            $ph = implode(',', array_fill(0, count($pids), '?'));
            $ps = db()->prepare("SELECT person_id, COUNT(*) AS p_cnt, COALESCE(SUM(`$first_num`),0) AS p_sum FROM `$t` WHERE person_id IN ($ph) GROUP BY person_id");
            $ps->execute($pids);
            $pmap = [];
            foreach ($ps->fetchAll() as $pr) $pmap[(int)$pr['person_id']] = $pr;
            foreach ($fetched as &$fr) {
                $pr = $pmap[(int)$fr['person_id']] ?? ['p_sum' => 0, 'p_cnt' => 0];
                $fr['p_sum'] = (int)$pr['p_sum'];
                $fr['p_cnt'] = (int)$pr['p_cnt'];
            }
            unset($fr);
        }
    }

    $rows = [];
    foreach ($fetched as $r) {
        $row = ['record_id' => (int)$r['id'], 'person_id' => (int)$r['person_id'], 'person' => person_name($r)] + cb_row_view($m, $r);
        if ($first_num) { $row['جمع کل شخص'] = (int)($r['p_sum'] ?? 0); $row['دفعات شخص'] = (int)($r['p_cnt'] ?? 0); }
        $rows[] = $row;
    }

    $unit = cb_unit($m);
    $totals = [];
    $sum_parts = [];
    if ($pn > 0) $sum_parts[] = number_format($pn) . ' شخص';
    foreach ($num_cols as $k => $l) {
        $totals['جمع ' . $l] = (int)$agg['s_' . $k];
        if ((int)$agg['s_' . $k] > 0) $sum_parts[] = 'جمع ' . $l . ': ' . number_format((int)$agg['s_' . $k]) . ($unit ? ' ' . $unit : '');
    }

    $title = $m['menu_title'] ?? $m['title'] ?? $m['name'];
    $lopt = ['sort' => isset($sorts[$sort]) ? $sort : '', 'dir' => $dir];
    if (!$q_warn && $q !== '') $lopt['q'] = $q;
    if (!empty($m['list_default'])) $lopt['s'] = '__all__';

    $tags = cb_cond_tags($m, $conds, $q, isset($sorts[$sort]) ? $sort : '', $dir);
    return [
        'data'  => ['module' => $title, 'unit' => $unit, 'total_matching' => $n, 'matching_persons' => $pn, 'totals' => $totals, 'rows' => $rows],
        'block' => cb_filter_block('فیلتر ' . $title, list_link($m, $conds, $lopt), $n, $tags, implode(' | ', $sum_parts), [], 'مشاهده'),
    ];
}

function cb_t_aggregate_records(array $a)
{
    $m = cb_module_arg($a);
    if (!$m) return ['error' => 'ماژول نامعتبر یا بدون دسترسی.'];
    list($where, $fp, $conds, $err) = cb_filter($m, $a);
    if ($err !== '') return ['error' => $err];
    $t = $m['table'];
    $sum = (string)($a['sum_field'] ?? '');
    if ($sum !== '' && !(preg_match('/^\w+$/', $sum) && ($m['fields'][$sum]['kind'] ?? '') === 'number')) return ['error' => 'sum_field باید یکی از فیلدهای عددی ماژول باشد.'];
    if ($sum === '') $sum = (string)(cb_first_field($m, 'number') ?? '');
    $sumsql = $sum !== '' ? ", COALESCE(SUM(d.`$sum`),0) AS s" : ', 0 AS s';
    $gb = (string)($a['group_by'] ?? '');
    $groups = [];
    if ($gb === 'month' || $gb === 'year') {
        $dk = cb_first_field($m, 'date');
        if (!$dk) return ['error' => 'این ماژول فیلد تاریخ ندارد.'];
        $st = db()->prepare("SELECT d.`$dk` AS g, COUNT(*) AS n$sumsql FROM `$t` d JOIN persons p ON p.id = d.person_id WHERE $where AND d.`$dk` IS NOT NULL AND d.`$dk` <> '0000-00-00' GROUP BY d.`$dk` LIMIT 5000");
        $st->execute($fp);
        foreach ($st->fetchAll() as $r) {
            $j = explode('/', to_jalali(substr((string)$r['g'], 0, 10)));
            $key = $gb === 'year' ? $j[0] : $j[0] . '/' . ($j[1] ?? '');
            if (!isset($groups[$key])) $groups[$key] = ['n' => 0, 's' => 0];
            $groups[$key]['n'] += (int)$r['n'];
            $groups[$key]['s'] += (int)$r['s'];
        }
        ksort($groups);
    } else {
        $col = null;
        if ($gb === 'person.type') $col = 'p.type';
        elseif (preg_match('/^\w+$/', $gb) && ($m['fields'][$gb]['kind'] ?? '') === 'select') $col = "d.`$gb`";
        if (!$col) return ['error' => 'group_by فقط: فیلد لیستی ماژول، person.type ، month یا year.'];
        $st = db()->prepare("SELECT $col AS g, COUNT(*) AS n$sumsql FROM `$t` d JOIN persons p ON p.id = d.person_id WHERE $where GROUP BY $col ORDER BY n DESC LIMIT 50");
        $st->execute($fp);
        foreach ($st->fetchAll() as $r) {
            $g = (string)$r['g'];
            if ($gb === 'person.type') $g = $g === 'legal' ? 'حقوقی' : 'حقیقی';
            $groups[$g !== '' ? $g : '(خالی)'] = ['n' => (int)$r['n'], 's' => (int)$r['s']];
        }
    }
    $unit = cb_unit($m);
    $rows = [];
    $tot_n = 0;
    $tot_s = 0;
    foreach (array_slice($groups, 0, 40, true) as $k => $g) {
        $rows[] = ['group' => (string)$k, 'count' => $g['n']] + ($sum !== '' ? ['sum' => $g['s']] : []);
        $tot_n += $g['n'];
        $tot_s += $g['s'];
    }
    $title = $m['menu_title'] ?? $m['title'] ?? $m['name'];
    $gbl = $gb === 'month' ? 'ماه' : ($gb === 'year' ? 'سال' : ($gb === 'person.type' ? 'نوع شخص' : ($m['fields'][$gb]['label'] ?? $gb)));
    $tags = array_merge(['تفکیک: ' . $gbl], cb_cond_tags($m, $conds));
    $summary = count($rows) . ' گروه' . ($sum !== '' ? ' | جمع کل: ' . number_format($tot_s) . ($unit ? ' ' . $unit : '') : '');
    return [
        'data'  => ['module' => $title, 'unit' => $unit, 'groups' => $rows],
        'block' => cb_filter_block('آمار ' . $title . ' به تفکیک ' . $gbl, list_link($m, $conds, !empty($m['list_default']) ? ['s' => '__all__'] : []), $tot_n, $tags, $summary, [], 'مشاهده'),
    ];
}

function cb_t_filter_letters(array $a)
{
    $m = modules()['correspondence'] ?? null;
    if (!$m) return ['error' => 'ماژول مکاتبات در دسترس نیست.'];

    $dir_in = trim((string)($a['direction'] ?? ''));
    $dir = in_array($dir_in, ['خارجه', 'وارده'], true) ? $dir_in : ($dir_in === 'in' ? 'وارده' : ($dir_in === 'out' ? 'خارجه' : ''));

    $where = '1';
    $par = [];
    $raw_conds = [];
    if ($dir !== '') {
        $where .= ' AND d.direction = :dir';
        $par['dir'] = $dir;
        $raw_conds[] = ['f' => 'direction', 'o' => 'eq', 'v' => $dir, 'j' => 'and'];
    }

    $pid = (int)($a['person_id'] ?? 0);
    $pname = '';
    if ($pid > 0 || trim((string)($a['person_name'] ?? '')) !== '') {
        list($per, $perr) = cb_resolve_existing_person($pid, $a['person_name'] ?? '');
        if ($perr !== '') return ['error' => $perr];
        $pid = (int)$per['id'];
        $pname = person_name($per);
        $where .= ' AND d.person_id = :pid';
        $par['pid'] = $pid;
        $raw_conds[] = ['f' => 'person.name', 'o' => 'eq', 'v' => $pname, 'j' => 'and'];
    }

    $from_fa = trim(fa_to_en((string)($a['from'] ?? '')));
    $to_fa   = trim(fa_to_en((string)($a['to'] ?? '')));
    $from_g  = $from_fa !== '' ? parse_jalali($from_fa) : false;
    $to_g    = $to_fa   !== '' ? parse_jalali($to_fa)   : false;
    if ($from_fa !== '' && $from_g === false) return ['error' => 'تاریخ شروع معتبر نیست.'];
    if ($to_fa   !== '' && $to_g === false)   return ['error' => 'تاریخ پایان معتبر نیست.'];
    if ($from_g !== false) {
        $where .= ' AND d.letter_date >= :df';
        $par['df'] = $from_g;
        $raw_conds[] = ['f' => 'letter_date', 'o' => 'gte', 'v' => $from_fa, 'j' => 'and'];
    }
    if ($to_g !== false) {
        $where .= ' AND d.letter_date <= :dt';
        $par['dt'] = $to_g;
        $raw_conds[] = ['f' => 'letter_date', 'o' => 'lte', 'v' => $to_fa, 'j' => 'and'];
    }

    $q = mb_substr(trim((string)($a['query'] ?? '')), 0, 80);
    foreach (array_slice(preg_split('/\s+/u', fa_to_en($q), -1, PREG_SPLIT_NO_EMPTY), 0, 5) as $i => $t) {
        $where .= " AND CONCAT_WS(' ', p.first_name, p.last_name, p.company_name, COALESCE(d.subject,''), COALESCE(d.letter_no,''), COALESCE(d.body,''), COALESCE(d.description,'')) LIKE :q$i";
        $par["q$i"] = list_esc_like($t);
    }

    $cnt = db()->prepare("SELECT COUNT(*) FROM correspondence d JOIN persons p ON p.id = d.person_id WHERE $where");
    $cnt->execute($par);
    $total = (int)$cnt->fetchColumn();

    $lim = max(1, min(cb_max_rows(), (int)($a['limit'] ?? 15)));
    $st = db()->prepare("SELECT d.id, d.person_id, d.direction, d.letter_no, d.letter_date, d.subject, p.type, p.first_name, p.last_name, p.company_name
                         FROM correspondence d JOIN persons p ON p.id = d.person_id WHERE $where ORDER BY d.letter_date DESC, d.id DESC LIMIT $lim");
    $st->execute($par);
    $rows = [];
    foreach ($st->fetchAll() as $r) {
        $rows[] = [
            'letter_id' => (int)$r['id'],
            'person_id' => (int)$r['person_id'],
            'person'    => person_name($r),
            'direction' => (string)$r['direction'],
            'no'        => (string)$r['letter_no'],
            'date'      => cb_jal($r['letter_date']),
            'subject'   => mb_substr((string)$r['subject'], 0, 120),
        ];
    }

    list(, , $conds) = list_build_filter($m, $raw_conds);
    $lopt = ['s' => $dir !== '' ? $dir : '__all__'];
    if ($q !== '' && mb_strlen(normalize_fa($q), 'UTF-8') >= 3) $lopt['q'] = $q;

    $tags = [];
    if ($dir !== '') $tags[] = 'نوع: ' . $dir;
    if ($pname !== '') $tags[] = 'طرف مکاتبه: ' . $pname;
    if ($q !== '') $tags[] = 'جستجو: ' . $q;
    if ($from_g !== false || $to_g !== false) $tags[] = 'تاریخ' . ($from_g !== false ? ' از ' . $from_fa : '') . ($to_g !== false ? ' تا ' . $to_fa : '');

    return [
        'data'  => ['total_matching' => $total, 'shown' => count($rows), 'letters' => $rows],
        'block' => cb_filter_block('فیلتر مکاتبات', list_link($m, $conds, $lopt), $total, $tags, '', [], 'مشاهده'),
    ];
}

function cb_t_filter_loans(array $a)
{
    $st_f = in_array($a['status'] ?? '', ['out', 'late', 'back', 'all'], true) ? $a['status'] : 'out';
    $where = '1';
    $par = [];
    if ($st_f === 'out')  $where .= ' AND i.returned_at IS NULL';
    if ($st_f === 'back') $where .= ' AND i.returned_at IS NOT NULL';
    if ($st_f === 'late') { $where .= ' AND i.returned_at IS NULL AND i.due_at < :today'; $par['today'] = date('Y-m-d'); }

    $pid = (int)($a['person_id'] ?? 0);
    $pname = '';
    if ($pid > 0 || trim((string)($a['person_name'] ?? '')) !== '') {
        list($per, $perr) = cb_resolve_existing_person($pid, $a['person_name'] ?? '');
        if ($perr !== '') return ['error' => $perr];
        $pid = (int)$per['id'];
        $pname = person_name($per);
        $where .= ' AND i.person_id = :pid';
        $par['pid'] = $pid;
    }

    $q = mb_substr(trim((string)($a['query'] ?? '')), 0, 80);
    foreach (array_slice(preg_split('/\s+/u', fa_to_en($q), -1, PREG_SPLIT_NO_EMPTY), 0, 5) as $i => $t) {
        $where .= " AND CONCAT_WS(' ', p.first_name, p.last_name, p.company_name, p.loan_documents, p.loan_referrer, a.title, a.asset_no) LIKE :q$i";
        $par["q$i"] = list_esc_like($t);
    }

    $from_fa = trim(fa_to_en((string)($a['from'] ?? '')));
    $to_fa   = trim(fa_to_en((string)($a['to'] ?? '')));
    $from_g  = $from_fa !== '' ? parse_jalali($from_fa) : false;
    $to_g    = $to_fa   !== '' ? parse_jalali($to_fa)   : false;
    if ($from_fa !== '' && $from_g === false) return ['error' => 'تاریخ شروع معتبر نیست.'];
    if ($to_fa   !== '' && $to_g === false)   return ['error' => 'تاریخ پایان معتبر نیست.'];
    if ($from_g !== false) { $where .= ' AND i.delivered_at >= :df'; $par['df'] = $from_g; }
    if ($to_g   !== false) { $where .= ' AND i.delivered_at <= :dt'; $par['dt'] = $to_g; }

    $cnt = db()->prepare("SELECT COUNT(*) FROM equipment_loan_items i JOIN persons p ON p.id = i.person_id LEFT JOIN assets a ON a.id = i.asset_id WHERE $where");
    $cnt->execute($par);
    $total = (int)$cnt->fetchColumn();

    $lim = max(1, min(cb_max_rows(), (int)($a['limit'] ?? 15)));
    $stm = db()->prepare("SELECT i.*, a.asset_no, a.title AS asset_title, a.category, COALESCE(a.penalty,0) AS penalty, p.type, p.first_name, p.last_name, p.company_name
                          FROM equipment_loan_items i JOIN persons p ON p.id = i.person_id LEFT JOIN assets a ON a.id = i.asset_id WHERE $where ORDER BY i.delivered_at DESC, i.id DESC LIMIT $lim");
    $stm->execute($par);
    $rows = [];
    $fine_sum = 0;
    foreach (eql_calc_rows($stm->fetchAll()) as $r) {
        $stt = eql_state($r);
        $fine_sum += (int)$r['fine'];
        $rows[] = [
            'item_id' => (int)$r['id'], 'person_id' => (int)$r['person_id'], 'person' => person_name($r),
            'asset' => eql_title($r), 'asset_no' => $r['asset_no'], 'delivered' => cb_jal($r['delivered_at']),
            'due' => cb_jal($r['due_at']), 'returned' => cb_jal($r['returned_at']), 'state' => $stt, 'late_fine' => (int)$r['fine'],
        ];
    }

    $st_labels = ['out' => 'در دست متقاضی', 'late' => 'مهلت گذشته', 'back' => 'برگردانده شده', 'all' => 'همه وضعیت‌ها'];
    $q_url = ($q !== '' && mb_strlen(normalize_fa($q), 'UTF-8') >= 3) ? $q : '';
    $uargs = array_filter(['st' => $st_f, 'pid' => $pid ?: '', 'q' => $q_url, 'from' => $from_g !== false ? $from_fa : '', 'to' => $to_g !== false ? $to_fa : ''], function ($v) { return $v !== ''; });
    $tags = ['وضعیت: ' . $st_labels[$st_f]];
    if ($pname !== '') $tags[] = 'متقاضی: ' . $pname;
    if ($q !== '') $tags[] = 'جستجو: ' . $q;
    if ($from_g !== false || $to_g !== false) $tags[] = 'تحویل' . ($from_g !== false ? ' از ' . $from_fa : '') . ($to_g !== false ? ' تا ' . $to_fa : '');

    return [
        'data'  => ['status' => $st_f, 'total_matching' => $total, 'shown' => count($rows), 'loans' => $rows],
        'block' => cb_filter_block('تحویل‌های امانی', module_url('equipment_loans', 'list', $uargs), $total, $tags, $fine_sum ? 'جریمه نمونه: ' . number_format($fine_sum) : '', [], 'مشاهده'),
    ];
}

function cb_t_filter_assets(array $a)
{
    $avail = (string)($a['avail'] ?? (!empty($a['available_only']) ? 'free' : ''));
    if (!in_array($avail, ['', 'free', 'out', 'all'], true)) $avail = '';
    if ($avail === 'all') $avail = '';
    $kind = in_array($a['kind'] ?? '', ['loan', 'permanent'], true) ? $a['kind'] : ($avail !== '' ? 'loan' : '');

    $where = '1';
    $par = [];
    if ($kind !== '') { $where .= ' AND a.kind = :k'; $par['k'] = $kind; }
    $cat = trim((string)($a['category'] ?? ''));
    if ($cat !== '') { $where .= ' AND a.category = :cat'; $par['cat'] = $cat; }
    $q = trim((string)($a['query'] ?? ''));
    if ($q !== '') { $where .= " AND CONCAT_WS(' ', a.asset_no, a.title, a.category, COALESCE(a.description,'')) LIKE :q"; $par['q'] = list_esc_like(mb_substr(fa_to_en($q), 0, 80)); }

    $from_fa = trim(fa_to_en((string)($a['from'] ?? '')));
    $to_fa   = trim(fa_to_en((string)($a['to'] ?? '')));
    $from_g  = $from_fa !== '' ? parse_jalali($from_fa) : false;
    $to_g    = $to_fa   !== '' ? parse_jalali($to_fa)   : false;
    if ($from_fa !== '' && $from_g === false) return ['error' => 'تاریخ شروع معتبر نیست.'];
    if ($to_fa   !== '' && $to_g === false)   return ['error' => 'تاریخ پایان معتبر نیست.'];
    if ($from_g !== false) { $where .= ' AND a.acquired_at >= :df'; $par['df'] = $from_g; }
    if ($to_g   !== false) { $where .= ' AND a.acquired_at <= :dt'; $par['dt'] = $to_g; }

    $has_loan_tbl = (bool)db()->query("SHOW TABLES LIKE 'equipment_loan_items'")->fetch();
    $join_loan = $has_loan_tbl
        ? "LEFT JOIN (SELECT DISTINCT asset_id FROM equipment_loan_items WHERE returned_at IS NULL) el ON el.asset_id = a.id"
        : '';
    if ($avail === 'free') {
        $where .= $has_loan_tbl ? " AND a.kind = 'loan' AND el.asset_id IS NULL" : " AND a.kind = 'loan'";
    } elseif ($avail === 'out') {
        if (!$has_loan_tbl) $where .= " AND 0";
        else $where .= " AND a.kind = 'loan' AND el.asset_id IS NOT NULL";
    }

    $cn = db()->prepare("SELECT COUNT(*), COALESCE(SUM(a.price),0) FROM assets a $join_loan WHERE $where");
    $cn->execute($par);
    list($total, $sum_price) = $cn->fetch(PDO::FETCH_NUM);
    $total = (int)$total;
    $sum_price = (int)$sum_price;

    $lim = max(1, min(cb_max_rows(), (int)($a['limit'] ?? 15)));
    $av_col = $has_loan_tbl ? ", (el.asset_id IS NULL) AS is_free" : ", 1 AS is_free";
    $st = db()->prepare("SELECT a.id, a.asset_no, a.title, a.kind, a.category, a.price, a.acquired_at$av_col FROM assets a $join_loan WHERE $where ORDER BY a.asset_no LIMIT $lim");
    $st->execute($par);
    $rows = [];
    foreach ($st->fetchAll() as $r) {
        $av = $r['kind'] === 'loan' ? (bool)$r['is_free'] : null;
        $rows[] = ['asset_id' => (int)$r['id'], 'asset_no' => $r['asset_no'], 'title' => $r['title'], 'kind' => $r['kind'] === 'loan' ? 'امانی' : 'دائمی', 'category' => (string)$r['category'], 'price' => $r['price'] !== null ? (int)$r['price'] : null, 'available' => $av];
    }

    $page = $kind === 'permanent' ? 'list_permanent' : 'list_loan';
    $q_url = ($q !== '' && mb_strlen(normalize_fa($q), 'UTF-8') >= 3) ? $q : '';
    $uargs = array_filter(['q' => $q_url, 'cat' => $cat, 'avail' => $page === 'list_loan' ? $avail : '', 'from' => $from_g !== false ? $from_fa : '', 'to' => $to_g !== false ? $to_fa : ''], function ($v) { return $v !== ''; });
    $tags = [$kind === 'permanent' ? 'نوع: اموال دائمی' : ($kind === 'loan' ? 'نوع: اموال امانی' : 'همه اموال')];
    if ($cat !== '') $tags[] = 'دسته: ' . $cat;
    if ($avail === 'free') $tags[] = 'فقط آزاد'; elseif ($avail === 'out') $tags[] = 'در دست متقاضی';
    if ($q !== '') $tags[] = 'جستجو: ' . $q;
    if ($from_g !== false || $to_g !== false) $tags[] = 'تاریخ' . ($from_g !== false ? ' از ' . $from_fa : '') . ($to_g !== false ? ' تا ' . $to_fa : '');

    return [
        'data'  => ['total_matching' => $total, 'total_price' => $sum_price, 'shown' => count($rows), 'assets' => $rows],
        'block' => cb_filter_block('فیلتر اموال', module_url('assets', $page, $uargs), $total, $tags, $sum_price > 0 ? 'جمع ارزش: ' . number_format($sum_price) . ' ' . ast_unit() : '', [], 'مشاهده'),
    ];
}

function cb_t_filter_meetings(array $a)
{
    $where = '1';
    $par = [];
    $q = mb_substr(trim((string)($a['query'] ?? '')), 0, 80);
    foreach (array_slice(preg_split('/\s+/u', fa_to_en($q), -1, PREG_SPLIT_NO_EMPTY), 0, 6) as $i => $t) {
        $par["q$i"] = list_esc_like($t);
        $where .= " AND (m.title LIKE :q$i OR COALESCE(m.meeting_no,'') LIKE :q$i OR COALESCE(m.location,'') LIKE :q$i OR COALESCE(m.summary,'') LIKE :q$i
                    OR EXISTS (SELECT 1 FROM meeting_agendas a WHERE a.meeting_id = m.id AND a.content LIKE :q$i)
                    OR EXISTS (SELECT 1 FROM meeting_resolutions r WHERE r.meeting_id = m.id AND r.content LIKE :q$i)
                    OR EXISTS (SELECT 1 FROM meeting_members mm JOIN persons p ON p.id = mm.person_id WHERE mm.meeting_id = m.id AND CONCAT_WS(' ', p.first_name, p.last_name, p.company_name) LIKE :q$i))";
    }
    $from_fa = trim(fa_to_en((string)($a['from'] ?? '')));
    $to_fa   = trim(fa_to_en((string)($a['to'] ?? '')));
    $from_g  = $from_fa !== '' ? parse_jalali($from_fa) : false;
    $to_g    = $to_fa   !== '' ? parse_jalali($to_fa)   : false;
    if ($from_fa !== '' && $from_g === false) return ['error' => 'تاریخ شروع معتبر نیست.'];
    if ($to_fa   !== '' && $to_g === false)   return ['error' => 'تاریخ پایان معتبر نیست.'];
    if ($from_g !== false) { $where .= ' AND m.meeting_date >= :df'; $par['df'] = $from_g; }
    if ($to_g   !== false) { $where .= ' AND m.meeting_date <= :dt'; $par['dt'] = $to_g; }

    $mid_f = (int)($a['member_id'] ?? 0);
    $mname = '';
    if ($mid_f > 0 || trim((string)($a['member_name'] ?? '')) !== '') {
        list($per, $perr) = cb_resolve_existing_person($mid_f, $a['member_name'] ?? '');
        if ($perr !== '') return ['error' => $perr];
        $mid_f = (int)$per['id'];
        $mname = person_name($per);
        $where .= ' AND EXISTS (SELECT 1 FROM meeting_members mmf WHERE mmf.meeting_id = m.id AND mmf.person_id = :mf)';
        $par['mf'] = $mid_f;
    }

    $cnt = db()->prepare("SELECT COUNT(*) FROM meetings m WHERE $where");
    $cnt->execute($par);
    $total = (int)$cnt->fetchColumn();

    $lim = max(1, min(cb_max_rows(), (int)($a['limit'] ?? 10)));
    $st = db()->prepare("SELECT m.id, m.meeting_no, m.title, m.meeting_date, m.location,
        (SELECT COUNT(*) FROM meeting_members mm WHERE mm.meeting_id = m.id) AS mem_cnt,
        (SELECT COUNT(*) FROM meeting_resolutions r WHERE r.meeting_id = m.id) AS res_cnt,
        (SELECT COUNT(*) FROM meeting_resolutions r WHERE r.meeting_id = m.id AND r.status = 'pending') AS pend_cnt
        FROM meetings m WHERE $where ORDER BY m.meeting_date DESC, m.id DESC LIMIT $lim");
    $st->execute($par);
    $rows = [];
    foreach ($st->fetchAll() as $r) {
        $rows[] = ['meeting_id' => (int)$r['id'], 'no' => (string)$r['meeting_no'], 'title' => $r['title'], 'date' => cb_jal($r['meeting_date']), 'location' => (string)$r['location'], 'members' => (int)$r['mem_cnt'], 'resolutions' => (int)$r['res_cnt'], 'pending_resolutions' => (int)$r['pend_cnt']];
    }

    $q_url = ($q !== '' && mb_strlen(normalize_fa($q), 'UTF-8') >= 3) ? $q : '';
    $uargs = array_filter(['q' => $q_url, 'from' => $from_g !== false ? $from_fa : '', 'to' => $to_g !== false ? $to_fa : '', 'member' => $mid_f ?: ''], function ($v) { return $v !== ''; });
    $tags = [];
    if ($q !== '') $tags[] = 'جستجو: ' . $q;
    if ($mname !== '') $tags[] = 'عضو: ' . $mname;
    if ($from_g !== false || $to_g !== false) $tags[] = 'تاریخ' . ($from_g !== false ? ' از ' . $from_fa : '') . ($to_g !== false ? ' تا ' . $to_fa : '');

    return [
        'data'  => ['total_matching' => $total, 'shown' => count($rows), 'meetings' => $rows],
        'block' => cb_filter_block('صورتجلسات', module_url('meetings', 'list', $uargs), $total, $tags, '', [], 'مشاهده'),
    ];
}

function cb_t_filter_resolutions(array $a)
{
    $st_f  = in_array($a['status'] ?? '', ['all', 'pending', 'done', 'cancelled'], true) ? $a['status'] : 'pending';
    $due_f = in_array($a['due'] ?? '', ['all', 'overdue', 'today', 'soon', 'has_due', 'no_due'], true) ? $a['due'] : 'all';
    $mid_f = (int)($a['meeting_id'] ?? 0);
    $aid_f = (int)($a['assignee_id'] ?? 0);
    $aname = '';
    if ($aid_f > 0 || trim((string)($a['assignee_name'] ?? '')) !== '') {
        list($per, $perr) = cb_resolve_existing_person($aid_f, $a['assignee_name'] ?? '');
        if ($perr !== '') return ['error' => $perr];
        $aid_f = (int)$per['id'];
        $aname = person_name($per);
    }

    $where = '1';
    $par = [];
    $today = date('Y-m-d');
    if ($st_f !== 'all') { $where .= ' AND r.status = :st'; $par['st'] = $st_f; }
    if ($mid_f > 0)      { $where .= ' AND r.meeting_id = :mid'; $par['mid'] = $mid_f; }
    if ($aid_f > 0)      { $where .= ' AND EXISTS (SELECT 1 FROM meeting_resolution_assignees ra WHERE ra.resolution_id = r.id AND ra.person_id = :aid)'; $par['aid'] = $aid_f; }
    if ($due_f === 'overdue')      { $where .= " AND r.status = 'pending' AND r.due_date IS NOT NULL AND r.due_date < :td1"; $par['td1'] = $today; }
    elseif ($due_f === 'today')    { $where .= " AND r.status = 'pending' AND r.due_date = :td2"; $par['td2'] = $today; }
    elseif ($due_f === 'soon')     { $where .= " AND r.status = 'pending' AND r.due_date BETWEEN :td3 AND :td3b"; $par['td3'] = $today; $par['td3b'] = date('Y-m-d', strtotime('+3 days')); }
    elseif ($due_f === 'has_due')  { $where .= ' AND r.due_date IS NOT NULL'; }
    elseif ($due_f === 'no_due')   { $where .= ' AND r.due_date IS NULL'; }

    $q = mb_substr(trim((string)($a['query'] ?? '')), 0, 80);
    foreach (array_slice(preg_split('/\s+/u', fa_to_en($q), -1, PREG_SPLIT_NO_EMPTY), 0, 6) as $i => $t) {
        $par["q$i"] = list_esc_like($t);
        $where .= " AND (r.content LIKE :q$i OR COALESCE(r.notes,'') LIKE :q$i OR m.title LIKE :q$i OR EXISTS (SELECT 1 FROM meeting_resolution_assignees ra2 JOIN persons p2 ON p2.id = ra2.person_id WHERE ra2.resolution_id = r.id AND CONCAT_WS(' ', p2.first_name, p2.last_name, p2.company_name) LIKE :q$i))";
    }

    $cnt = db()->prepare("SELECT COUNT(*) FROM meeting_resolutions r JOIN meetings m ON m.id = r.meeting_id WHERE $where");
    $cnt->execute($par);
    $total = (int)$cnt->fetchColumn();

    $lim = max(1, min(cb_max_rows(), (int)($a['limit'] ?? 15)));
    $st = db()->prepare("SELECT r.*, m.title AS meeting_title, m.meeting_date FROM meeting_resolutions r JOIN meetings m ON m.id = r.meeting_id WHERE $where ORDER BY (r.due_date IS NULL), r.due_date ASC, r.id DESC LIMIT $lim");
    $st->execute($par);
    $statuses = mtg_statuses();
    $rows = [];
    foreach (mtg_resolutions_attach($st->fetchAll()) as $r) {
        $due = mtg_due_meta($r['due_date'], $r['status']);
        $asg = array_map(function ($x) { return ['person_id' => (int)$x['person_id'], 'name' => $x['name']]; }, $r['assignees']);
        $rows[] = ['resolution_id' => (int)$r['id'], 'meeting_id' => (int)$r['meeting_id'], 'meeting' => $r['meeting_title'], 'content' => mb_substr($r['content'], 0, 140), 'status' => $statuses[$r['status']] ?? $r['status'], 'due' => $r['due_date'] ? cb_jal($r['due_date']) : '', 'due_state' => $due['text'], 'assignees' => $asg];
    }

    $due_labels = ['all' => 'همه مهلت‌ها', 'overdue' => 'مهلت گذشته', 'today' => 'امروز موعد', 'soon' => 'تا ۳ روز آینده', 'has_due' => 'دارای مهلت', 'no_due' => 'بدون مهلت'];
    $q_url = ($q !== '' && mb_strlen(normalize_fa($q), 'UTF-8') >= 3) ? $q : '';
    $uargs = array_filter(['st' => $st_f !== 'all' ? $st_f : '', 'due' => $due_f !== 'all' ? $due_f : '', 'assignee' => $aid_f ?: '', 'meeting_id' => $mid_f ?: '', 'q' => $q_url], function ($v) { return $v !== ''; });
    $tags = [$st_f === 'all' ? 'همه وضعیت‌ها' : 'وضعیت: ' . $statuses[$st_f]];
    if ($due_f !== 'all') $tags[] = 'مهلت: ' . $due_labels[$due_f];
    if ($aname !== '') $tags[] = 'مسئول: ' . $aname;
    if ($q !== '') $tags[] = 'جستجو: ' . $q;

    return [
        'data'  => ['total_matching' => $total, 'shown' => count($rows), 'resolutions' => $rows],
        'block' => cb_filter_block('مصوبات جلسات', module_url('meetings', 'resolutions', $uargs), $total, $tags, '', [], 'مشاهده'),
    ];
}

function cb_t_filter_stays(array $a)
{
    $raw_st = (string)($a['status'] ?? 'in');
    if ($raw_st === 'active') $raw_st = 'in';
    if ($raw_st === 'left')   $raw_st = 'out';
    $stt = in_array($raw_st, ['in', 'out', 'all'], true) ? $raw_st : 'in';

    $where = '1';
    $par = [];
    if ($stt === 'in')  $where .= ' AND s.check_out IS NULL';
    if ($stt === 'out') $where .= ' AND s.check_out IS NOT NULL';

    $sc = function_exists('hs_scope') ? (int)hs_scope() : 0;
    $sh = (int)($a['shelter_id'] ?? 0);
    if ($sc > 0) { $where .= ' AND s.shelter_id = :sh'; $par['sh'] = $sc; $sh = 0; }
    elseif ($sh > 0) { $where .= ' AND s.shelter_id = :sh'; $par['sh'] = $sh; }

    $q = mb_substr(trim((string)($a['query'] ?? '')), 0, 60);
    foreach (array_slice(preg_split('/\s+/u', fa_to_en($q), -1, PREG_SPLIT_NO_EMPTY), 0, 5) as $i => $t) {
        $where .= " AND CONCAT_WS(' ', s.guest_name, s.patient_name, s.phone, COALESCE(s.note,''), r.number, COALESCE(r.name,'')) LIKE :q$i";
        $par["q$i"] = list_esc_like($t);
    }

    $cnt = db()->prepare("SELECT COUNT(*) FROM hs_stays s JOIN hs_rooms r ON r.id = s.room_id JOIN hs_shelters h ON h.id = s.shelter_id WHERE $where");
    $cnt->execute($par);
    $total = (int)$cnt->fetchColumn();

    $lim = max(1, min(cb_max_rows(), (int)($a['limit'] ?? 15)));
    $st = db()->prepare("SELECT s.*, r.floor, r.number, r.name AS room_name, h.name AS shelter FROM hs_stays s JOIN hs_rooms r ON r.id = s.room_id JOIN hs_shelters h ON h.id = s.shelter_id WHERE $where ORDER BY s.check_in DESC, s.id DESC LIMIT $lim");
    $st->execute($par);
    $rows = [];
    foreach ($st->fetchAll() as $r) {
        $rows[] = ['stay_id' => (int)$r['id'], 'person_id' => $r['person_id'] ? (int)$r['person_id'] : null, 'guest' => $r['guest_name'], 'patient' => (string)$r['patient_name'], 'building' => $r['shelter'], 'floor' => (int)$r['floor'], 'room' => hs_room_label(['name' => $r['room_name'], 'number' => $r['number']]), 'persons' => (int)$r['persons'], 'phone' => cb_maskp($r['phone']), 'check_in' => cb_jal($r['check_in']), 'check_out' => cb_jal($r['check_out'])];
    }

    $q_url = ($q !== '' && mb_strlen(normalize_fa($q), 'UTF-8') >= 3) ? $q : '';
    $uargs = array_filter(['st' => $stt, 'sh' => $sh ?: '', 'q' => $q_url], function ($v) { return $v !== ''; });
    $tags = ['وضعیت: ' . ($stt === 'in' ? 'مقیم' : ($stt === 'out' ? 'تخلیه‌شده' : 'همه'))];
    if ($q !== '') $tags[] = 'جستجو: ' . $q;

    return [
        'data'  => ['status' => $stt, 'total_matching' => $total, 'shown' => count($rows), 'stays' => $rows],
        'block' => cb_filter_block('اقامت‌های همراه‌سرا', module_url('hamrahsara', 'list', $uargs), $total, $tags, '', [], 'مشاهده'),
    ];
}

function cb_t_list_rooms(array $a)
{
    $sc = function_exists('hs_scope') ? (int)hs_scope() : 0;
    $sh = (int)($a['shelter_id'] ?? 0);
    if ($sc > 0) $sh = $sc;
    $free_only = !empty($a['free_only']);
    $where = 'r.active = 1 AND h.active = 1' . ($sh > 0 ? ' AND r.shelter_id = ' . $sh : '');
    $rows_raw = db()->query("SELECT r.id, r.shelter_id, r.floor, r.number, r.name, h.name AS shelter, s.id AS stay_id, s.guest_name
                             FROM hs_rooms r JOIN hs_shelters h ON h.id = r.shelter_id
                             LEFT JOIN hs_stays s ON s.room_id = r.id AND s.check_out IS NULL
                             WHERE $where ORDER BY h.id, r.floor, r.number")->fetchAll();
    $rooms = [];
    $free_cnt = 0;
    $busy_cnt = 0;
    foreach ($rows_raw as $r) {
        $is_free = empty($r['stay_id']);
        if ($is_free) $free_cnt++; else $busy_cnt++;
        if ($free_only && !$is_free) continue;
        $rooms[] = ['room_id' => (int)$r['id'], 'shelter_id' => (int)$r['shelter_id'], 'shelter' => $r['shelter'], 'floor' => (int)$r['floor'], 'number' => $r['number'], 'label' => hs_room_label($r), 'free' => $is_free, 'guest' => $is_free ? '' : (string)$r['guest_name']];
    }
    $count = $free_only ? $free_cnt : count($rows_raw);
    return [
        'data'  => ['free_count' => $free_cnt, 'busy_count' => $busy_cnt, 'rooms' => array_slice($rooms, 0, 50)],
        'block' => cb_filter_block($free_only ? 'اتاق‌های خالی همراه‌سرا' : 'وضعیت اتاق‌های همراه‌سرا', module_url('hamrahsara', 'rooms'), $count, [$free_cnt . ' واحد خالی', $busy_cnt . ' واحد اشغال'], '', [], 'مشاهده'),
    ];
}

function cb_t_filter_events(array $a)
{
    $when = in_array($a['when'] ?? '', ['today', '7', '30'], true) ? $a['when'] : '';
    $q = mb_substr(trim((string)($a['query'] ?? '')), 0, 60);
    $all = function_exists('evt_all') ? evt_all($q) : [];
    $filtered = array_values(array_filter($all, function ($r) use ($when) {
        if ($when === '') return true;
        if ($r['days'] === null) return false;
        return $when === 'today' ? $r['days'] === 0 : $r['days'] <= (int)$when;
    }));
    $lim = max(1, min(cb_max_rows(), (int)($a['limit'] ?? 15)));
    $names = ['jalali' => 'شمسی', 'gregorian' => 'میلادی', 'hijri' => 'قمری'];
    $rows = [];
    foreach (array_slice($filtered, 0, $lim) as $r) {
        $rows[] = ['title' => $r['title'], 'calendar' => $names[$r['calendar_type']] ?? $r['calendar_type'], 'month_day' => (int)$r['event_month'] . '/' . (int)$r['event_day'], 'days_left' => $r['days']];
    }
    $q_url = ($q !== '' && mb_strlen(normalize_fa($q), 'UTF-8') >= 3) ? $q : '';
    $uargs = array_filter(['when' => $when, 'q' => $q_url], function ($v) { return $v !== ''; });
    $wlabels = ['today' => 'امروز', '7' => '۷ روز آینده', '30' => '۳۰ روز آینده'];
    $tags = [];
    if ($when !== '') $tags[] = 'بازه: ' . $wlabels[$when];
    if ($q !== '') $tags[] = 'جستجو: ' . $q;
    return [
        'data'  => ['total_matching' => count($filtered), 'shown' => count($rows), 'events' => $rows],
        'block' => cb_filter_block('یادآوری مناسبت‌ها', module_url('events', 'list', $uargs), count($filtered), $tags, '', [], 'مشاهده'),
    ];
}

function cb_t_activity_report(array $a)
{
    $days = max(1, min(90, (int)($a['days'] ?? 7)));
    $from = date('Y-m-d 00:00:00', time() - $days * 86400);
    $to = date('Y-m-d 23:59:59');
    $from_fa = cb_jal($from);
    $to_fa = cb_jal($to);
    if (!empty($a['from'])) { $g = parse_jalali(fa_to_en((string)$a['from'])); if ($g === false) return ['error' => 'تاریخ شروع معتبر نیست.']; $from = $g . ' 00:00:00'; $from_fa = cb_jal($g); }
    if (!empty($a['to']))   { $g = parse_jalali(fa_to_en((string)$a['to']));   if ($g === false) return ['error' => 'تاریخ پایان معتبر نیست.']; $to = $g . ' 23:59:59'; $to_fa = cb_jal($g); }
    $where = 'l.created_at BETWEEN :f AND :t';
    $par = ['f' => $from, 't' => $to];
    $users_found = [];
    $user_label = 'همه';
    $u = trim((string)($a['user'] ?? ''));
    if ($u !== '') {
        $us = db()->prepare("SELECT id, username, full_name FROM users WHERE username LIKE :u OR full_name LIKE :u LIMIT 6");
        $us->execute(['u' => list_esc_like($u)]);
        $users_found = $us->fetchAll();
        if (!$users_found) return ['error' => 'کاربری با این نام پیدا نشد.'];
        if (count($users_found) > 1) return ['error' => 'چند کاربر با این نام هست: ' . implode('، ', array_map(function ($x) { return ($x['full_name'] ?: $x['username']) . ' (' . $x['username'] . ')'; }, $users_found))];
        $where .= ' AND l.user_id = :uid';
        $par['uid'] = (int)$users_found[0]['id'];
        $user_label = $users_found[0]['full_name'] ?: $users_found[0]['username'];
    }
    $ac = mb_substr(trim((string)($a['action_contains'] ?? '')), 0, 60);
    if ($ac !== '') { $where .= ' AND l.action LIKE :ac'; $par['ac'] = list_esc_like($ac); }

    $tot = db()->prepare("SELECT COUNT(*) FROM logs l WHERE $where");
    $tot->execute($par);
    $total = (int)$tot->fetchColumn();
    $by = db()->prepare("SELECT l.action, COUNT(*) c FROM logs l WHERE $where GROUP BY l.action ORDER BY c DESC LIMIT 15");
    $by->execute($par);
    $daily = db()->prepare("SELECT DATE(l.created_at) d, COUNT(*) c FROM logs l WHERE $where GROUP BY DATE(l.created_at) ORDER BY d");
    $daily->execute($par);
    $lim = max(1, min(25, (int)($a['limit'] ?? 15)));
    $ent = db()->prepare("SELECT l.user_name, l.action, l.detail, l.created_at FROM logs l WHERE $where ORDER BY l.id DESC LIMIT $lim");
    $ent->execute($par);
    $entries = [];
    foreach ($ent->fetchAll() as $e) {
        $entries[] = ['time' => cb_jal($e['created_at']) . ' ' . substr($e['created_at'], 11, 5), 'user' => $e['user_name'], 'action' => $e['action'], 'detail' => mb_substr((string)$e['detail'], 0, 180)];
    }
    $pd = [];
    foreach ($daily->fetchAll() as $r) $pd[cb_jal($r['d'])] = (int)$r['c'];

    $uargs = array_filter(['tab' => 'logs', 'user' => $users_found ? $user_label : '', 'from' => $from_fa, 'to' => $to_fa, 'q' => $ac], function ($v) { return $v !== ''; });
    $tags = ['کاربر: ' . $user_label, 'بازه: ' . $from_fa . ' تا ' . $to_fa];
    if ($ac !== '') $tags[] = 'عملیات: ' . $ac;

    return [
        'data'  => ['period' => $from_fa . ' تا ' . $to_fa, 'user' => $user_label, 'total_actions' => $total, 'by_action' => $by->fetchAll(PDO::FETCH_KEY_PAIR), 'per_day' => $pd, 'latest' => $entries],
        'block' => cb_filter_block('گزارش فعالیت‌ها', url('settings', $uargs), $total, $tags, '', [], 'مشاهده'),
    ];
}

function cb_t_list_users(array $a)
{
    $rows = db()->query("SELECT id, username, full_name, role, is_active FROM users ORDER BY id")->fetchAll();
    $users = array_map(function ($u) { return ['id' => (int)$u['id'], 'username' => $u['username'], 'name' => $u['full_name'], 'role' => $u['role'] === 'admin' ? 'مدیر' : 'کاربر', 'active' => (bool)$u['is_active']]; }, $rows);
    return [
        'data'  => ['users' => $users],
        'block' => cb_filter_block('کاربران سامانه', url('settings', ['tab' => 'users']), count($users), [], '', [], 'مشاهده'),
    ];
}

function cb_t_filter_projects(array $a)
{
    if (!isset(modules()['projects'])) return ['error' => 'ماژول پروژه‌ها و پویش‌ها فعال نیست.'];
    $where = '1'; $par = [];
    $kind = in_array($a['kind'] ?? '', ['project', 'campaign'], true) ? $a['kind'] : '';
    $st_f = in_array($a['status'] ?? '', ['planning', 'active', 'paused', 'completed', 'archived'], true) ? $a['status'] : '';
    if ($kind !== '') { $where .= ' AND p.kind = :kd'; $par['kd'] = $kind; }
    if ($st_f !== '') { $where .= ' AND p.status = :st'; $par['st'] = $st_f; }
    $q = mb_substr(trim((string)($a['query'] ?? '')), 0, 80);
    foreach (array_slice(preg_split('/\s+/u', fa_to_en($q), -1, PREG_SPLIT_NO_EMPTY), 0, 5) as $i => $t) {
        $par["q$i"] = list_esc_like($t);
        $where .= " AND CONCAT_WS(' ', p.code, p.title, COALESCE(p.category,''), COALESCE(p.summary,''), COALESCE(p.location,'')) LIKE :q$i";
    }
    $cnt = db()->prepare("SELECT COUNT(*) FROM projects_items p WHERE $where");
    $cnt->execute($par);
    $total = (int)$cnt->fetchColumn();
    $lim = max(1, min(cb_max_rows(), (int)($a['limit'] ?? 12)));
    $st = db()->prepare("SELECT p.id, p.code, p.kind, p.title, p.status, p.progress_pct, p.budget_target, p.budget_raised, p.start_date, p.end_date FROM projects_items p WHERE $where ORDER BY p.id DESC LIMIT $lim");
    $st->execute($par);
    $kmap = ['project' => 'پروژه', 'campaign' => 'پویش'];
    $smap = ['planning' => 'برنامه‌ریزی', 'active' => 'در حال اجرا', 'paused' => 'متوقف', 'completed' => 'تکمیل‌شده', 'archived' => 'بایگانی'];
    $rows = [];
    foreach ($st->fetchAll() as $r) {
        $rows[] = [
            'id' => (int)$r['id'], 'code' => (string)$r['code'], 'kind' => $kmap[$r['kind']] ?? $r['kind'],
            'title' => $r['title'], 'status' => $smap[$r['status']] ?? $r['status'], 'progress' => (int)$r['progress_pct'] . '%',
            'budget_target' => (int)$r['budget_target'], 'budget_raised' => (int)$r['budget_raised'],
            'start' => cb_jal($r['start_date']), 'end' => cb_jal($r['end_date']),
        ];
    }
    $uargs = array_filter(['kind' => $kind, 'status' => $st_f, 'q' => $q], function ($v) { return $v !== ''; });
    $tags = [];
    if ($kind !== '') $tags[] = 'نوع: ' . ($kmap[$kind] ?? $kind);
    if ($st_f !== '') $tags[] = 'وضعیت: ' . ($smap[$st_f] ?? $st_f);
    if ($q !== '') $tags[] = 'جستجو: ' . $q;
    return [
        'data'  => ['total_matching' => $total, 'shown' => count($rows), 'projects' => $rows],
        'block' => cb_filter_block('پروژه‌ها و پویش‌ها', module_url('projects', 'list', $uargs), $total, $tags, '', [], 'مشاهده'),
    ];
}

function cb_t_filter_strategic_plans(array $a)
{
    if (!isset(modules()['strategic_plan'])) return ['error' => 'ماژول برنامه راهبردی فعال نیست.'];
    $where = '1'; $par = [];
    $st_f = in_array($a['status'] ?? '', ['draft', 'active', 'archived'], true) ? $a['status'] : '';
    if ($st_f !== '') { $where .= ' AND sp.status = :st'; $par['st'] = $st_f; }
    $q = mb_substr(trim((string)($a['query'] ?? '')), 0, 80);
    foreach (array_slice(preg_split('/\s+/u', fa_to_en($q), -1, PREG_SPLIT_NO_EMPTY), 0, 5) as $i => $t) {
        $par["q$i"] = list_esc_like($t);
        $where .= " AND (CONCAT_WS(' ', sp.period_label, sp.title, COALESCE(sp.vision,''), COALESCE(sp.mission,'')) LIKE :q$i OR EXISTS (SELECT 1 FROM stp_docs sd WHERE sd.plan_id = sp.id AND CONCAT_WS(' ', sd.title, sd.body) LIKE :q$i))";
    }
    $cnt = db()->prepare("SELECT COUNT(*) FROM stp_plans sp WHERE $where");
    $cnt->execute($par);
    $total = (int)$cnt->fetchColumn();
    $lim = max(1, min(cb_max_rows(), (int)($a['limit'] ?? 10)));
    $st = db()->prepare("SELECT sp.*, (SELECT COUNT(*) FROM stp_goals g WHERE g.plan_id = sp.id) AS gcnt, (SELECT COUNT(*) FROM stp_docs d WHERE d.plan_id = sp.id) AS dcnt FROM stp_plans sp WHERE $where ORDER BY sp.start_date DESC, sp.id DESC LIMIT $lim");
    $st->execute($par);
    $smap = ['draft' => 'پیش‌نویس', 'active' => 'فعال', 'archived' => 'بایگانی'];
    $rows = [];
    foreach ($st->fetchAll() as $r) {
        $rows[] = [
            'id' => (int)$r['id'], 'period' => $r['period_label'], 'title' => $r['title'],
            'status' => $smap[$r['status']] ?? $r['status'], 'start' => cb_jal($r['start_date']), 'end' => cb_jal($r['end_date']),
            'goals' => (int)$r['gcnt'], 'docs' => (int)$r['dcnt'], 'vision' => mb_substr((string)$r['vision'], 0, 140),
        ];
    }
    $tags = [];
    if ($st_f !== '') $tags[] = 'وضعیت: ' . ($smap[$st_f] ?? $st_f);
    if ($q !== '') $tags[] = 'جستجو: ' . $q;
    return [
        'data'  => ['total_matching' => $total, 'shown' => count($rows), 'plans' => $rows],
        'block' => cb_filter_block('برنامه‌های راهبردی', module_url('strategic_plan', 'list', array_filter(['status' => $st_f, 'q' => $q])), $total, $tags, '', [], 'مشاهده'),
    ];
}

/* ======================================================================
 *  ابزارهای نوشتنی / ایجاد هوشمند
 * ====================================================================== */

function cb_w_create_person_prepare(array $a)
{
    $type = ($a['type'] ?? '') === 'legal' ? 'legal' : 'real';
    $d = [
        'type'           => $type,
        'first_name'     => $type === 'real' ? mb_substr(trim((string)($a['first_name'] ?? '')), 0, 80) : '',
        'last_name'      => $type === 'real' ? mb_substr(trim((string)($a['last_name'] ?? '')), 0, 80) : '',
        'father_name'    => $type === 'real' ? mb_substr(trim((string)($a['father_name'] ?? '')), 0, 100) : '',
        'company_name'   => $type === 'legal' ? mb_substr(trim((string)($a['company_name'] ?? '')), 0, 150) : '',
        'national_code'  => fa_to_en(mb_substr(trim((string)($a['national_code'] ?? '')), 0, 20)),
        'address'        => mb_substr(trim((string)($a['address'] ?? '')), 0, 500),
        'bio'            => mb_substr(trim(str_replace("\r", '', (string)($a['bio'] ?? ''))), 0, 2000),
        'notes'          => mb_substr(trim(str_replace("\r", '', (string)($a['notes'] ?? ''))), 0, 2000),
        'loan_referrer'  => mb_substr(trim((string)($a['loan_referrer'] ?? '')), 0, 150),
        'loan_documents' => mb_substr(trim((string)($a['loan_documents'] ?? '')), 0, 250),
    ];
    if ($type === 'real' && ($d['first_name'] === '' || $d['last_name'] === '')) return ['نام و نام خانوادگی لازم است.', null, ''];
    if ($type === 'legal' && $d['company_name'] === '') return ['نام شرکت/موسسه لازم است.', null, ''];
    // اگر مدل نام خانوادگی مرکبی مثل «کاظم نیا» را به اشتباه در نام+پسوند شکسته باشد، اصلاح خودکار انجام شود
    if ($type === 'real' && preg_match('/\s/u', $d['first_name'])) {
        $bare_suffixes = ['نیا', 'پور', 'زاده', 'زاد', 'نژاد', 'آبادی', 'ابادی', 'آباد', 'اباد', 'نسب', 'تبار', 'مقدم', 'اصل', 'منش', 'شعار', 'پناه', 'دوست', 'خواه', 'بخش', 'ثانی', 'مطلق'];
        if (in_array(normalize_fa($d['last_name']), $bare_suffixes, true)) {
            list($fn_fix, $ln_fix) = cb_split_real_name($d['first_name'] . ' ' . $d['last_name']);
            if ($fn_fix !== '' && $ln_fix !== '') {
                $d['first_name'] = mb_substr($fn_fix, 0, 80);
                $d['last_name']  = mb_substr($ln_fix, 0, 80);
            }
        }
    }

    $phones = [];
    $raw_ph = (array)($a['phones'] ?? []);
    if (!empty($a['phone']) && is_string($a['phone'])) $raw_ph[] = $a['phone'];
    foreach (array_slice($raw_ph, 0, 5) as $n) {
        $n = trim((string)$n);
        if ($n === '') continue;
        $c = clean_phone($n);
        if ($c === false) return ['شماره «' . $n . '» معتبر نیست.', null, ''];
        if (!in_array(phone_key($c), array_map('phone_key', $phones), true)) $phones[] = $c;
    }
    $d['phones'] = $phones;

    $birth = null;
    $bt = trim((string)($a['birth_date'] ?? ''));
    if ($type === 'real' && $bt !== '') {
        $birth = parse_jalali(fa_to_en($bt));
        if ($birth === false || $birth > date('Y-m-d')) return ['تاریخ تولد معتبر نیست.', null, ''];
    }
    $d['birth_date'] = $birth;

    // نگاشت هوشمند دسته‌بندی‌ها با نرمال‌سازی فارسی
    $avail_cats = person_categories();
    $cats_clean = [];
    foreach ((array)($a['category'] ?? []) as $rc) {
        $rc = trim((string)$rc);
        if ($rc === '') continue;
        if (isset($avail_cats[$rc])) { $cats_clean[] = $rc; continue; }
        $nrc = normalize_fa($rc);
        $matched = null;
        foreach ($avail_cats as $cv => $cl) {
            if (normalize_fa($cv) === $nrc) { $matched = $cv; break; }
        }
        $cats_clean[] = $matched ?? $rc;
    }
    $d['category'] = (string)cats_store($cats_clean);
    if (($ce = cats_validate($d['category'], '')) !== '') {
        return [$ce . ' دسته‌بندی‌های مجاز: ' . implode('، ', $avail_cats), null, ''];
    }
    if ($msg = field_check('general', $d + ['phones' => implode(',', $phones)], $type)) return [$msg, null, ''];
    if ($d['national_code'] !== '') {
        $len = $type === 'legal' ? 11 : 10;
        if (!preg_match('/^\d{' . $len . '}$/', $d['national_code'])) {
            return [($type === 'legal' ? 'شناسه ملی باید 11' : 'کد ملی باید 10') . ' رقم باشد.', null, ''];
        }
        $dup = db()->prepare("SELECT id, type, first_name, last_name, company_name FROM persons WHERE national_code = ? LIMIT 1");
        $dup->execute([$d['national_code']]);
        if ($o = $dup->fetch()) return ['این کد قبلا برای «' . person_name($o) . '» (شناسه ' . $o['id'] . ') ثبت شده است.', null, ''];
    }

    $sum = 'ساخت پرونده‌ی ' . ($type === 'real' ? 'حقیقی' : 'حقوقی') . ': ' . log_pairs([
        'نام' => $type === 'real' ? $d['first_name'] . ' ' . $d['last_name'] : $d['company_name'],
        'نام پدر' => $d['father_name'], 'کد ملی' => $d['national_code'], 'تاریخ تولد' => $birth ? to_jalali($birth) : '',
        'شماره‌ها' => implode('، ', $phones), 'دسته‌بندی' => cats_text($d['category']), 'آدرس' => $d['address'],
        'بیوگرافی' => mb_substr($d['bio'], 0, 80), 'یادداشت' => mb_substr($d['notes'], 0, 80),
        'معرف امانی' => $d['loan_referrer'], 'مدارک امانی' => $d['loan_documents'],
    ]);
    return ['', $d, $sum];
}

function cb_w_create_person_run(array $d)
{
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO persons (type, first_name, last_name, birth_date, father_name, company_name, national_code, category, address, bio, notes, loan_referrer, loan_documents, created_by)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
            ->execute([$d['type'], $d['first_name'], $d['last_name'], $d['birth_date'], $d['father_name'], $d['company_name'], $d['national_code'], $d['category'] === '' ? null : $d['category'], $d['address'], $d['bio'] ?? '', $d['notes'] ?? '', $d['loan_referrer'] ?? '', $d['loan_documents'] ?? '', me_id()]);
        $id = (int)$pdo->lastInsertId();
        $ph = $pdo->prepare("INSERT INTO person_phones (person_id, number) VALUES (?, ?)");
        foreach ($d['phones'] as $n) $ph->execute([$id, $n]);
        update_search_text($id, $pdo);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('CRM chatbot create_person: ' . $e->getMessage());
        return [false, 'ذخیره انجام نشد.', ''];
    }
    log_action('ایجاد پرونده (چت‌بات)', log_pairs(['شخص' => $d['type'] === 'real' ? $d['first_name'] . ' ' . $d['last_name'] : $d['company_name'], 'شناسه' => $id, 'کد ملی' => $d['national_code'], 'شماره‌ها' => implode('، ', $d['phones']), 'دسته‌بندی' => cats_text($d['category'])]));
    return [true, 'پرونده ساخته شد (شناسه ' . $id . ').', 'person.php?id=' . $id];
}

function cb_w_add_person_phone_prepare(array $a)
{
    list($pid, $dep, $pname, $perr, $newp) = cb_resolve_person($a);
    if ($perr !== '') return [$perr, null, ''];
    $raw = (array)($a['phones'] ?? []);
    if (trim((string)($a['phone'] ?? '')) !== '') $raw[] = (string)$a['phone'];
    $phones = [];
    foreach (array_slice($raw, 0, 5) as $n) {
        $n = trim((string)$n);
        if ($n === '') continue;
        $c = clean_phone($n);
        if ($c === false) return ['شماره «' . $n . '» معتبر نیست.', null, ''];
        if (!in_array(phone_key($c), array_map('phone_key', $phones), true)) $phones[] = $c;
    }
    if (!$phones) return ['حداقل یک شماره‌ی معتبر بفرستید.', null, ''];
    if ($pid > 0) {
        $have = db()->prepare("SELECT number FROM person_phones WHERE person_id = ?");
        $have->execute([$pid]);
        $existing = array_map('phone_key', $have->fetchAll(PDO::FETCH_COLUMN));
        $fresh = [];
        foreach ($phones as $c) if (!in_array(phone_key($c), $existing, true)) $fresh[] = $c;
        if (!$fresh) return ['این شماره(ها) قبلا برای «' . $pname . '» ثبت شده است.', null, ''];
        $phones = $fresh;
    }
    $sum = 'افزودن شماره‌ی جدید برای ' . $pname . ': ' . implode('، ', $phones);
    return ['', ['person_id' => $pid, 'phones' => $phones, '_depends_on' => $dep, '_new_person' => $newp], $sum];
}

function cb_w_add_person_phone_run(array $a)
{
    $p = empty($a['person_id']) ? null : cb_get_person($a['person_id']);
    if (!$p) return [false, 'شخص پیدا نشد.', ''];
    $have = db()->prepare("SELECT number FROM person_phones WHERE person_id = ?");
    $have->execute([$p['id']]);
    $existing = array_map('phone_key', $have->fetchAll(PDO::FETCH_COLUMN));
    $ins = db()->prepare("INSERT INTO person_phones (person_id, number) VALUES (?, ?)");
    $added = [];
    foreach ((array)$a['phones'] as $c) {
        if (in_array(phone_key($c), $existing, true)) continue;
        $ins->execute([$p['id'], $c]);
        $existing[] = phone_key($c);
        $added[] = $c;
    }
    if (!$added) return [false, 'همه شماره‌ها قبلا ثبت شده بودند.', 'person.php?id=' . (int)$p['id'] . '#phones'];
    update_search_text($p['id']);
    log_action('افزودن شماره (چت‌بات)', person_name($p) . ' - ' . implode('، ', $added));
    return [true, count($added) . ' شماره اضافه شد.', 'person.php?id=' . (int)$p['id'] . '#phones'];
}

function cb_w_add_person_relation_prepare(array $a)
{
    list($pid, $dep, $pname, $perr, $newp) = cb_resolve_person($a);
    if ($perr !== '') return [$perr, null, ''];
    list($rel, $rerr) = cb_resolve_existing_person($a['related_id'] ?? 0, $a['related_name'] ?? '');
    if ($rerr !== '') return [$rerr, null, ''];
    if ($pid > 0 && $pid === (int)$rel['id']) return ['یک شخص نمی‌تواند به خودش مرتبط شود.', null, ''];
    $title = mb_substr(trim((string)($a['title'] ?? '')), 0, 100);
    $notes = mb_substr(trim(str_replace("\r", '', (string)($a['notes'] ?? ''))), 0, 500);
    $sum = 'ثبت ارتباط در پرونده‌ی ' . $pname . ': ' . log_pairs(['شخص مرتبط' => person_name($rel), 'نسبت/سمت' => $title, 'توضیحات' => $notes]);
    return ['', ['person_id' => $pid, 'related_id' => (int)$rel['id'], 'title' => $title, 'notes' => $notes, '_depends_on' => $dep, '_new_person' => $newp], $sum];
}

function cb_w_add_person_relation_run(array $a)
{
    $p = empty($a['person_id']) ? null : cb_get_person($a['person_id']);
    $r = empty($a['related_id']) ? null : cb_get_person($a['related_id']);
    if (!$p || !$r || (int)$p['id'] === (int)$r['id']) return [false, 'اشخاص معتبر نیستند.', ''];
    db()->prepare("INSERT INTO person_relations (person_id, related_id, title, notes, created_by) VALUES (?, ?, ?, ?, ?)")
        ->execute([$p['id'], $r['id'], $a['title'], $a['notes'], me_id()]);
    log_action('افزودن شخص مرتبط (چت‌بات)', person_name($p) . ' ← ' . person_name($r) . ($a['title'] !== '' ? ' (' . $a['title'] . ')' : ''));
    return [true, 'ارتباط ثبت شد.', 'person.php?id=' . (int)$p['id'] . '#relations'];
}

function cb_w_add_record_prepare(array $a)
{
    $m = cb_writable_modules()[(string)($a['module'] ?? '')] ?? null;
    if (!$m) return ['ثبت در این ماژول با add_record مجاز نیست. ماژول‌های مجاز: ' . implode('، ', array_keys(cb_writable_modules())), null, ''];
    list($pid, $dep, $pname, $perr, $newp) = cb_resolve_person($a);
    if ($perr !== '') return [$perr, null, ''];

    // نگاشت کلید فیلد حتی اگر مدل برچسب فارسی فیلد را فرستاده باشد
    $label_to_key = [];
    foreach ($m['fields'] as $k => $def) {
        $label_to_key[normalize_fa(mc_label($def))] = $k;
        $label_to_key[normalize_fa((string)($def['label'] ?? $k))] = $k;
    }

    $in_raw = is_array($a['fields'] ?? null) ? $a['fields'] : [];
    $in = [];
    $unknown = [];
    foreach ($in_raw as $rk => $rv) {
        if (isset($m['fields'][$rk])) {
            $in[$rk] = $rv;
        } else {
            $nrk = normalize_fa((string)$rk);
            if (isset($label_to_key[$nrk])) {
                $in[$label_to_key[$nrk]] = $rv;
            } else {
                $unknown[] = $rk;
            }
        }
    }
    if ($unknown) {
        return ['فیلد نامعتبر: ' . implode('، ', $unknown) . ' — کلیدهای مجاز: ' . implode('، ', array_keys($m['fields'])), null, ''];
    }

    $defaults = function_exists('field_defaults') ? field_defaults($m['name']) : [];
    $mu = cb_unit($m);
    $au = trim((string)($a['amount_unit'] ?? ''));

    $form = [];
    foreach ($m['fields'] as $k => $def) {
        $val = array_key_exists($k, $in) && is_scalar($in[$k]) ? trim((string)$in[$k]) : (string)($defaults[$k] ?? '');
        $kind = $def['kind'] ?? 'text';
        if ($val === '' && $kind === 'date' && !empty($def['required'])) {
            $val = to_jalali(date('Y-m-d'));
        }
        if ($val !== '' && $kind === 'number') {
            $val = cb_parse_amount($val, $au, $mu);
        } elseif ($val !== '' && $kind === 'select') {
            $opts = field_options($def);
            if (!isset($opts[$val])) {
                $nv = normalize_fa($val);
                foreach ($opts as $ok => $ol) {
                    if (normalize_fa((string)$ok) === $nv || normalize_fa((string)$ol) === $nv) {
                        $val = (string)$ok;
                        break;
                    }
                }
            }
        }
        $form[$k] = $val;
    }

    $err = '';
    $vals = mc_parse($m, $form, $err);
    if ($err !== '') return [$err, null, ''];
    $unit = cb_unit($m);
    $sum = 'ثبت ' . ($m['noun'] ?? 'رکورد') . ' (' . ($m['title'] ?? $m['name']) . ') برای ' . $pname . ': ' . mc_log_text($m, $vals) . ($unit ? ' [' . $unit . ']' : '');
    return ['', ['module' => $m['name'], 'person_id' => $pid, 'vals' => $vals, '_depends_on' => $dep, '_new_person' => $newp], $sum];
}

function cb_w_add_record_run(array $a)
{
    $m = cb_writable_modules()[$a['module']] ?? null;
    $p = empty($a['person_id']) ? null : cb_get_person($a['person_id']);
    if (!$m || !$p) return [false, 'ماژول یا شخص دیگر در دسترس نیست.', ''];
    $cols = array_keys($a['vals']);
    foreach ($cols as $c) if (!isset($m['fields'][$c])) return [false, 'فیلد نامعتبر.', ''];
    $t = $m['table'];
    try {
        db()->prepare("INSERT INTO `$t` (" . implode(', ', array_map(function ($c) { return "`$c`"; }, $cols)) . ", person_id, created_by) VALUES (" . implode(', ', array_fill(0, count($cols), '?')) . ", ?, ?)")
            ->execute(array_merge(array_values($a['vals']), [$p['id'], me_id()]));
        if (!(int)db()->lastInsertId()) return [false, 'رکورد ذخیره نشد.', ''];
    } catch (Throwable $e) {
        error_log('CRM chatbot add_record: ' . $e->getMessage());
        return [false, 'ذخیره انجام نشد.', ''];
    }
    log_action('ثبت ' . ($m['noun'] ?? 'رکورد') . ' (' . ($m['title'] ?? $m['name']) . ') — چت‌بات', 'شخص: ' . person_name($p) . ' | ' . mc_log_text($m, $a['vals']));
    return [true, 'ثبت شد.', 'person.php?id=' . (int)$p['id'] . '#mod-' . $m['name']];
}

function cb_w_create_asset_prepare(array $a)
{
    if (!function_exists('ast_next_no')) return ['ماژول اموال بارگذاری نشده است.', null, ''];
    $kind = ($a['kind'] ?? '') === 'loan' ? 'loan' : 'permanent';
    $title = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($a['title'] ?? ''))), 0, 150);
    if ($title === '') return ['عنوان مال لازم است.', null, ''];
    $no = trim(fa_to_en((string)($a['asset_no'] ?? '')));
    if ($no === '') $no = ast_next_no($kind);
    if (!preg_match('/^\d{6}$/', $no)) return ['شماره اموال باید دقیقا ۶ رقم باشد.', null, ''];
    $dup = db()->prepare("SELECT id FROM assets WHERE kind = ? AND asset_no = ? LIMIT 1");
    $dup->execute([$kind, $no]);
    if ($dup->fetch()) return ['شماره اموال ' . $no . ' در این نوع قبلا ثبت شده است.', null, ''];

    $au = trim((string)($a['amount_unit'] ?? ''));
    $mu = ast_unit();
    $conv = function ($raw) use ($au, $mu) {
        $p = cb_parse_amount($raw, $au, $mu);
        if ($p === '') return null;
        return ast_money($p);
    };
    $price = $conv($a['price'] ?? '');
    if ($price === false) return ['قیمت خرید / اهدا معتبر نیست.', null, ''];
    $penalty = $kind === 'loan' ? $conv($a['penalty'] ?? '') : null;
    if ($kind === 'loan' && $penalty === false) return ['جریمه امانی معتبر نیست.', null, ''];
    $dt = trim(fa_to_en((string)($a['acquired_at'] ?? '')));
    $date = $dt === '' ? null : parse_jalali($dt);
    if ($date === false || ($date !== null && $date > date('Y-m-d'))) return ['تاریخ خرید / اهدا معتبر نیست.', null, ''];

    $cat = mb_substr(trim((string)($a['category'] ?? '')), 0, 100);
    $cats = ast_categories($kind);
    if ($cats && $cat !== '' && !isset($cats[$cat])) return ['دسته‌بندی نامعتبر؛ مجاز: ' . implode('، ', $cats), null, ''];
    $desc = mb_substr(trim(str_replace("\r", '', (string)($a['description'] ?? ''))), 0, 2000);
    $pen = $kind === 'loan' ? (int)($penalty ?? 0) : 0;

    $sum = 'ثبت ' . ($kind === 'loan' ? 'اموال امانی' : 'اموال دائمی') . ': ' . log_pairs([
        'شماره' => $no, 'عنوان' => $title, 'دسته' => $cat,
        'قیمت' => $price !== null ? number_format((int)$price) . ' ' . $mu : '',
        'جریمه روزانه' => $pen ? number_format($pen) . ' ' . $mu : '',
        'تاریخ' => $date ? to_jalali($date) : '',
    ]);
    return ['', ['kind' => $kind, 'asset_no' => $no, 'title' => $title, 'category' => $cat, 'price' => $price, 'penalty' => $pen, 'acquired_at' => $date, 'description' => $desc], $sum];
}

function cb_w_create_asset_run(array $d)
{
    $dup = db()->prepare("SELECT id FROM assets WHERE kind = ? AND asset_no = ? LIMIT 1");
    $dup->execute([$d['kind'], $d['asset_no']]);
    if ($dup->fetch()) return [false, 'شماره اموال ' . $d['asset_no'] . ' قبلا استفاده شده است.', ''];
    db()->prepare("INSERT INTO assets (kind, asset_no, title, category, penalty, acquired_at, price, description, created_by) VALUES (?,?,?,?,?,?,?,?,?)")
        ->execute([$d['kind'], $d['asset_no'], $d['title'], $d['category'], $d['penalty'], $d['acquired_at'], $d['price'], $d['description'], me_id()]);
    log_action('ثبت اموال (چت‌بات)', log_pairs(['شماره' => $d['asset_no'], 'عنوان' => $d['title'], 'نوع' => $d['kind'], 'دسته' => $d['category']]));
    return [true, 'اموال ثبت شد (' . $d['asset_no'] . ').', 'module_page.php?m=assets&p=list_' . $d['kind']];
}

// انتخاب هوشمند اموال امانی آزاد از شناسه یا نام/شماره کالا
function cb_pick_free_loan_assets(array $a)
{
    $free_rows = function_exists('eql_available_assets') ? eql_available_assets() : [];
    $reserved = (array)($GLOBALS['cb_reserved_assets'] ?? []);
    $free_map = [];
    foreach ($free_rows as $f) {
        if (!in_array((int)$f['id'], $reserved, true)) {
            $free_map[(int)$f['id']] = $f;
        }
    }

    $ids = array_values(array_unique(array_filter(array_map('intval', (array)($a['asset_ids'] ?? [])))));
    if ($ids) return [$ids, ''];

    $names = array_values(array_filter(array_map(function ($x) { return trim((string)$x); }, (array)($a['asset_names'] ?? []))));
    $q = trim((string)($a['asset_query'] ?? ''));
    if ($q !== '') {
        $cnt = max(1, min(10, (int)($a['count'] ?? 1)));
        for ($i = 0; $i < $cnt; $i++) $names[] = $q;
    }
    if (!$names) {
        return [[], 'کدام مال امانی تحویل شود؟ asset_ids یا نام کالا (asset_names / asset_query) را مشخص کنید.'];
    }
    if (count($names) > 10) return [[], 'حداکثر ۱۰ مال در یک تحویل مجاز است.'];

    $picked = [];
    $local_used = [];
    foreach ($names as $needle) {
        $n_clean = trim(fa_to_en($needle));
        $nn = normalize_fa($n_clean);
        $tokens = array_values(array_filter(preg_split('/\s+/u', $nn, -1, PREG_SPLIT_NO_EMPTY), function ($w) { return mb_strlen($w) >= 2; }));

        $matches = [];
        foreach ($free_map as $aid => $f) {
            if (in_array($aid, $local_used, true)) continue;
            if ((string)$f['asset_no'] === $n_clean) {
                $matches = [$f];
                break;
            }
            $hay = normalize_fa($f['title'] . ' ' . ($f['category'] ?? '') . ' ' . $f['asset_no']);
            $ok = $nn !== '' && mb_strpos($hay, $nn) !== false;
            if (!$ok && $tokens) {
                $ok = true;
                foreach ($tokens as $tk) {
                    if (mb_strpos($hay, $tk) === false) { $ok = false; break; }
                }
            }
            if ($ok) $matches[] = $f;
        }

        if (!$matches) {
            return [[], 'مال امانی آزادی با عنوان/شماره «' . $needle . '» در انبار موجود نیست (ممکن است همه تحویل داده شده باشند).'];
        }

        // اگر چند مورد با عنوان یکسان (مثل ۱۰ عدد «ویلچر») پیدا شد، اولین مورد آزاد برداشته می‌شود؛
        // اگر عنوان‌های کاملا متفاوت پیدا شد، فقط تا ۳ عنوان نمونه برای انتخاب معرفی می‌شود
        $titles = array_values(array_unique(array_map(function ($x) { return normalize_fa($x['title']); }, $matches)));
        if (count($titles) > 1) {
            $has_exact_title = array_values(array_filter($matches, function ($x) use ($nn) { return normalize_fa($x['title']) === $nn; }));
            if ($has_exact_title) {
                $matches = $has_exact_title;
            } else {
                $opts = array_map(function ($x) { return '#' . $x['id'] . ' ' . $x['title'] . ' (' . $x['asset_no'] . ')'; }, array_slice($matches, 0, 5));
                return [[], 'چند مال امانی مختلف با نام «' . $needle . '» آزاد است: ' . implode(' ، ', $opts) . ' — کدام را می‌خواهید؟'];
            }
        }

        $chosen = (int)$matches[0]['id'];
        $picked[] = $chosen;
        $local_used[] = $chosen;
    }

    $GLOBALS['cb_reserved_assets'] = array_values(array_unique(array_merge($reserved, $picked)));
    return [$picked, ''];
}

function cb_w_create_loan_prepare(array $a)
{
    list($pid, $dep, $pname, $perr, $newp) = cb_resolve_person($a);
    if ($perr !== '') return [$perr, null, ''];

    list($ids, $aerr) = cb_pick_free_loan_assets($a);
    if ($aerr !== '') return [$aerr, null, ''];
    if (count($ids) > 10) return ['حداکثر ۱۰ مال در یک تحویل.', null, ''];

    $q = db()->prepare("SELECT id, asset_no, title FROM assets WHERE kind = 'loan' AND id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")");
    $q->execute($ids);
    $known = [];
    foreach ($q->fetchAll() as $r) $known[(int)$r['id']] = $r;
    if (count($known) !== count($ids)) return ['یکی از مال‌ها در اموال امانی پیدا نشد.', null, ''];

    $free = [];
    foreach (eql_available_assets() as $f) $free[(int)$f['id']] = true;
    foreach ($ids as $id) {
        if (empty($free[$id])) return ['«' . $known[$id]['title'] . ' (' . $known[$id]['asset_no'] . ')» هم‌اکنون در دست متقاضی دیگری است.', null, ''];
    }

    $dt = trim((string)($a['delivered_at'] ?? ''));
    $date = $dt === '' ? date('Y-m-d') : parse_jalali(fa_to_en($dt));
    if ($date === false) return ['تاریخ تحویل معتبر نیست.', null, ''];
    $days = (int)($a['days'] ?? 0) ?: eql_default_days();
    if ($days < 1 || $days > 3650) return ['مهلت باید بین 1 تا 3650 روز باشد.', null, ''];

    $info = eql_clean_info(['referrer' => $a['referrer'] ?? '', 'documents' => $a['documents'] ?? '']);
    if ($pid) {
        $old = eql_person_info($pid);
        if ($info['referrer'] === '') $info['referrer'] = $old['referrer'];
        if ($info['documents'] === '') $info['documents'] = $old['documents'];
    }

    $sum = 'تحویل امانی به ' . $pname . ': ' . log_pairs([
        'اموال' => implode('، ', array_map(function ($r) { return $r['title'] . ' (' . $r['asset_no'] . ')'; }, $known)),
        'تاریخ تحویل' => to_jalali($date), 'مهلت' => $days . ' روز', 'موعد بازگشت' => to_jalali(eql_due($date, $days)),
        'معرف' => $info['referrer'], 'مدارک' => $info['documents'],
    ]);
    return ['', ['person_id' => $pid, 'asset_ids' => $ids, 'date' => $date, 'days' => $days, 'info' => $info, '_depends_on' => $dep, '_new_person' => $newp], $sum];
}

function cb_w_create_loan_run(array $a)
{
    $pdo = db();
    if (empty($a['person_id']) || !cb_get_person($a['person_id'])) return [false, 'متقاضی پیدا نشد.', ''];
    $free = [];
    foreach (eql_available_assets() as $f) $free[(int)$f['id']] = true;
    foreach ($a['asset_ids'] as $id) if (empty($free[(int)$id])) return [false, 'یکی از مال‌ها دیگر آزاد نیست؛ دوباره درخواست بدهید.', ''];
    try {
        $pdo->beginTransaction();
        eql_save_person_info($a['person_id'], $a['info']);
        $ins = $pdo->prepare("INSERT INTO equipment_loan_items (person_id, asset_id, delivered_at, days, due_at, created_by) VALUES (?,?,?,?,?,?)");
        foreach ($a['asset_ids'] as $aid) $ins->execute([$a['person_id'], (int)$aid, $a['date'], $a['days'], eql_due($a['date'], $a['days']), me_id()]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('CRM chatbot create_loan: ' . $e->getMessage());
        return [false, 'ذخیره انجام نشد.', ''];
    }
    $p = cb_get_person($a['person_id']);
    log_action('ثبت تحویل امانی (چت‌بات)', log_pairs(['شخص' => person_name($p), 'تعداد مال' => count($a['asset_ids']), 'تاریخ تحویل' => to_jalali($a['date']), 'مهلت' => $a['days'] . ' روز']));
    return [true, 'تحویل امانی ثبت شد.', 'person.php?id=' . (int)$a['person_id'] . '#mod-equipment_loans'];
}

function cb_w_return_loan_prepare(array $a)
{
    $item_id = (int)($a['item_id'] ?? 0);
    if ($item_id <= 0) {
        $pid = (int)($a['person_id'] ?? 0);
        $pname = trim((string)($a['person_name'] ?? ''));
        $aq = trim((string)($a['asset_query'] ?? ''));
        $where = 'i.returned_at IS NULL';
        $par = [];
        if ($pid > 0 || $pname !== '') {
            list($per, $perr) = cb_resolve_existing_person($pid, $pname);
            if ($perr !== '') return [$perr, null, ''];
            $where .= ' AND i.person_id = :pid';
            $par['pid'] = (int)$per['id'];
        }
        if ($aq !== '') {
            $where .= " AND CONCAT_WS(' ', COALESCE(a.title,''), COALESCE(a.asset_no,'')) LIKE :aq";
            $par['aq'] = list_esc_like(mb_substr(fa_to_en($aq), 0, 60));
        }
        if (!$par) return ['برای بازگشت مال، item_id یا نام متقاضی/کالا را مشخص کنید.', null, ''];
        $q = db()->prepare("SELECT i.id, i.delivered_at, a.title, a.asset_no, p.type, p.first_name, p.last_name, p.company_name
                            FROM equipment_loan_items i JOIN persons p ON p.id = i.person_id LEFT JOIN assets a ON a.id = i.asset_id
                            WHERE $where ORDER BY i.id DESC LIMIT 6");
        $q->execute($par);
        $hits = $q->fetchAll();
        if (!$hits) return ['امانت فعالی با این مشخصات پیدا نشد.', null, ''];
        if (count($hits) > 1) {
            $opts = array_map(function ($x) { return '#' . $x['id'] . ' ' . $x['title'] . ' (' . $x['asset_no'] . ') — ' . person_name($x); }, $hits);
            return ['چند مورد امانی فعال پیدا شد: ' . implode(' ، ', $opts) . ' — کدام یکی برگردانده شد؟', null, ''];
        }
        $item_id = (int)$hits[0]['id'];
    }

    $L = eql_load($item_id);
    if (!$L) return ['ردیف تحویل پیدا نشد.', null, ''];
    if ($L['returned_at']) return ['این مال قبلا برگشته است.', null, ''];
    $t = trim((string)($a['return_date'] ?? ''));
    $ret = $t === '' ? date('Y-m-d') : parse_jalali(fa_to_en($t));
    if ($ret === false) return ['تاریخ بازگشت معتبر نیست.', null, ''];
    if ($ret < $L['delivered_at']) return ['تاریخ بازگشت قبل از تحویل (' . to_jalali($L['delivered_at']) . ') است.', null, ''];
    return ['', ['item_id' => (int)$L['id'], 'date' => $ret], 'ثبت بازگشت «' . eql_title($L) . ' (' . $L['asset_no'] . ')» از ' . person_name($L) . ' — تاریخ بازگشت: ' . to_jalali($ret)];
}

function cb_w_return_loan_run(array $a)
{
    $L = eql_load($a['item_id']);
    if (!$L) return [false, 'ردیف پیدا نشد.', ''];
    $u = db()->prepare("UPDATE equipment_loan_items SET returned_at = ? WHERE id = ? AND returned_at IS NULL");
    $u->execute([$a['date'], $L['id']]);
    if (!$u->rowCount()) return [false, 'این مال قبلا برگشته است.', ''];
    log_action('ثبت بازگشت مال امانی (چت‌بات)', log_pairs(['شخص' => person_name($L), 'مال' => eql_title($L), 'شماره اموال' => $L['asset_no'], 'تاریخ بازگشت' => to_jalali($a['date'])]));
    return [true, 'بازگشت ثبت شد.', 'person.php?id=' . (int)$L['person_id'] . '#mod-equipment_loans'];
}

function cb_w_set_request_status_prepare(array $a)
{
    $m = modules()['equipment_requests'] ?? null;
    if (!$m || empty($m['fields']['status'])) return ['ماژول متقاضی‌ها در دسترس نیست.', null, ''];
    $opts = array_map('strval', array_keys(field_options($m['fields']['status'])));
    $status = trim((string)($a['status'] ?? ''));
    if (!in_array($status, $opts, true)) {
        $ns = normalize_fa($status);
        foreach ($opts as $op) if (normalize_fa($op) === $ns) { $status = $op; break; }
    }
    if (!in_array($status, $opts, true)) return ['وضعیت نامعتبر؛ مجاز: ' . implode('، ', $opts), null, ''];
    $st = db()->prepare("SELECT r.*, p.type, p.first_name, p.last_name, p.company_name FROM equipment_requests r JOIN persons p ON p.id = r.person_id WHERE r.id = ?");
    $st->execute([(int)($a['request_id'] ?? 0)]);
    $r = $st->fetch();
    if (!$r) return ['درخواست پیدا نشد.', null, ''];
    if ((string)$r['status'] === $status) return ['وضعیت همین است؛ تغییری لازم نیست.', null, ''];
    return ['', ['request_id' => (int)$r['id'], 'status' => $status], 'تغییر وضعیت درخواست «' . $r['device'] . '» ' . person_name($r) . ': ' . $r['status'] . ' ← ' . $status];
}

function cb_w_set_request_status_run(array $a)
{
    $st = db()->prepare("SELECT r.*, p.type, p.first_name, p.last_name, p.company_name FROM equipment_requests r JOIN persons p ON p.id = r.person_id WHERE r.id = ?");
    $st->execute([$a['request_id']]);
    $r = $st->fetch();
    if (!$r) return [false, 'درخواست پیدا نشد.', ''];
    db()->prepare("UPDATE equipment_requests SET status = ? WHERE id = ?")->execute([$a['status'], $r['id']]);
    log_action('تغییر وضعیت (متقاضی تجهیزات امانی) — چت‌بات', log_pairs(['شخص' => person_name($r), 'دستگاه' => $r['device'], 'وضعیت' => $r['status'] . ' ← ' . $a['status']]));
    return [true, 'وضعیت تغییر کرد.', 'person.php?id=' . (int)$r['person_id'] . '#mod-equipment_requests'];
}

function cb_w_create_letter_prepare(array $a)
{
    list($pid, $dep, $pname, $perr, $newp) = cb_resolve_person($a);
    if ($perr !== '') return [$perr, null, ''];
    $dir = (($a['direction'] ?? '') === 'وارده' || ($a['direction'] ?? '') === 'in') ? 'وارده' : 'خارجه';
    $subject = mb_substr(trim((string)($a['subject'] ?? '')), 0, 250);
    $body = trim(str_replace("\r", '', (string)($a['body'] ?? '')));
    if ($subject === '') return ['موضوع نامه لازم است.', null, ''];
    if ($body === '' && $dir === 'خارجه') return ['متن نامه‌ی خارجه لازم است.', null, ''];
    if (mb_strlen($body) > 8000) return ['متن نامه بیش از حد طولانی است.', null, ''];
    $dt = trim((string)($a['letter_date'] ?? ''));
    $date = $dt === '' ? date('Y-m-d') : parse_jalali(fa_to_en($dt));
    if ($date === false) return ['تاریخ نامه معتبر نیست.', null, ''];
    $d = [
        'person_id' => $pid, 'direction' => $dir, 'subject' => $subject, 'body' => $body, 'letter_date' => $date,
        'recipient_title' => $dir === 'خارجه' ? mb_substr(trim((string)($a['recipient_title'] ?? '')), 0, 100) : '',
        'cc' => $dir === 'خارجه' ? mb_substr(trim(str_replace("\r", '', (string)($a['cc'] ?? ''))), 0, 1000) : '',
        'signer' => $dir === 'خارجه' ? mb_substr(trim((string)($a['signer'] ?? '')), 0, 150) : '',
        'signer_title' => $dir === 'خارجه' ? mb_substr(trim((string)($a['signer_title'] ?? '')), 0, 150) : '',
        'description' => mb_substr(trim((string)($a['description'] ?? '')), 0, 1500),
        '_depends_on' => $dep, '_new_person' => $newp,
    ];
    $sum = 'ثبت نامه‌ی ' . $dir . ' — ' . ($dir === 'وارده' ? 'فرستنده' : 'گیرنده') . ': ' . $pname . ' | موضوع: ' . $subject . ' | تاریخ: ' . to_jalali($date) . "\n" . 'متن: ' . mb_substr(preg_replace('/\s+/u', ' ', $body), 0, 350) . (mb_strlen($body) > 350 ? '…' : '');
    return ['', $d, $sum];
}

function cb_w_create_letter_run(array $a)
{
    if (empty($a['person_id']) || !($p = cb_get_person($a['person_id']))) return [false, 'گیرنده/فرستنده پیدا نشد.', ''];
    if (!function_exists('corr_next_number')) return [false, 'ماژول مکاتبات در دسترس نیست.', ''];
    try {
        $no = corr_next_number($a['letter_date'], $a['direction']);
        db()->prepare("INSERT INTO correspondence (person_id, direction, recipient_title, letter_no, letter_date, subject, body, cc, description, signer, signer_title, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)")
            ->execute([$p['id'], $a['direction'], $a['recipient_title'], $no, $a['letter_date'], $a['subject'], $a['body'], $a['cc'], $a['description'], $a['signer'], $a['signer_title'], me_id()]);
        if (!(int)db()->lastInsertId()) return [false, 'نامه ذخیره نشد.', ''];
    } catch (Throwable $e) {
        error_log('CRM chatbot create_letter: ' . $e->getMessage());
        return [false, 'ذخیره انجام نشد.', ''];
    }
    log_action('ثبت نامه ' . $a['direction'] . ' (چت‌بات)', corr_log_text($a, $p, $no, $a['letter_date']));
    return [true, 'نامه ثبت شد (شماره ' . $no . ').', 'person.php?id=' . (int)$p['id'] . '#mod-correspondence'];
}

function cb_w_create_stay_prepare(array $a)
{
    if (!function_exists('hs_can_write') || !hs_can_write()) return ['شما اجازه‌ی ثبت اقامت در همراه‌سرا را ندارید.', null, ''];
    list($pid, $dep, $pname, $perr, $newp) = cb_resolve_person($a);
    if ($perr !== '') return [$perr, null, ''];

    $raw_phone = trim((string)($a['phone'] ?? ''));
    $phone = $raw_phone !== '' ? hs_phone($raw_phone) : false;
    // اگر شماره ذکر نشده ولی شخص در بانک موجود است، از شماره‌های ثبت‌شده‌اش بخوان
    if ($phone === false && $pid > 0) {
        $pq = db()->prepare("SELECT number FROM person_phones WHERE person_id = ? ORDER BY id");
        $pq->execute([$pid]);
        foreach ($pq->fetchAll(PDO::FETCH_COLUMN) as $pnum) {
            if (($cand = hs_phone($pnum)) !== false) { $phone = $cand; break; }
        }
    }
    if ($phone === false) return ['شماره موبایل معتبر (۱۱ رقمی با ۰۹) برای ثبت اقامت لازم است.', null, ''];
    if ($newp && empty($newp['phones'])) $newp['phones'] = [$phone];

    $rid = (int)($a['room_id'] ?? 0);
    $rno = trim(fa_to_en((string)($a['room_number'] ?? '')));
    $sh  = hs_scope() ?: (int)($a['shelter_id'] ?? 0);
    $auto_room = !empty($a['auto_room']);

    if ($rid > 0) {
        $q = db()->prepare("SELECT r.*, h.name AS shelter FROM hs_rooms r JOIN hs_shelters h ON h.id = r.shelter_id WHERE r.id = ? AND r.active = 1 AND h.active = 1");
        $q->execute([$rid]);
        $room = $q->fetch();
        if (!$room) return ['واحد انتخاب‌شده پیدا نشد یا غیرفعال است.', null, ''];
    } elseif ($rno !== '') {
        $q = db()->prepare("SELECT r.*, h.name AS shelter FROM hs_rooms r JOIN hs_shelters h ON h.id = r.shelter_id WHERE r.active = 1 AND h.active = 1 AND (r.number = ? OR r.name = ?)" . ($sh > 0 ? ' AND r.shelter_id = ' . (int)$sh : '') . " LIMIT 5");
        $q->execute([$rno, $rno]);
        $hits = $q->fetchAll();
        if (!$hits) return ['اتاق «' . $rno . '» پیدا نشد؛ با list_rooms اتاق‌های خالی را ببین.', null, ''];
        if (count($hits) > 1) return ['چند اتاق با این شماره در ساختمان‌های مختلف هست؛ با list_rooms دقیق انتخاب کن.', null, ''];
        $room = $hits[0];
    } elseif ($auto_room) {
        $q = db()->query("SELECT r.*, h.name AS shelter FROM hs_rooms r JOIN hs_shelters h ON h.id = r.shelter_id
                          LEFT JOIN hs_stays s ON s.room_id = r.id AND s.check_out IS NULL
                          WHERE r.active = 1 AND h.active = 1 AND s.id IS NULL" . ($sh > 0 ? ' AND r.shelter_id = ' . (int)$sh : '') . "
                          ORDER BY h.id, r.floor, r.number LIMIT 1");
        $room = $q->fetch();
        if (!$room) return ['هیچ اتاق خالی‌ای در همراه‌سرا موجود نیست.', null, ''];
    } else {
        return ['واحد/اتاق (room_id، room_number یا auto_room=true) را مشخص کنید.', null, ''];
    }

    if (hs_scope() && (int)$room['shelter_id'] !== hs_scope()) return ['این واحد در ساختمان تحت مسئولیت شما نیست.', null, ''];
    $chk = db()->prepare("SELECT id FROM hs_stays WHERE room_id = ? AND check_out IS NULL LIMIT 1");
    $chk->execute([$room['id']]);
    if ($chk->fetchColumn()) return ['اتاق «' . hs_room_label($room) . '» در حال حاضر اشغال است.', null, ''];

    $patient = mb_substr(trim((string)($a['patient_name'] ?? '')), 0, 120);
    $persons = max(1, min(50, (int)fa_to_en((string)($a['persons'] ?? 1))));
    $note    = mb_substr(trim(str_replace("\r", '', (string)($a['note'] ?? ''))), 0, 500);

    $sum = 'ثبت اقامت همراه‌سرا: ' . log_pairs([
        'ساختمان / واحد' => $room['shelter'] . ' / ' . hs_room_label($room),
        'تحویل‌گیرنده' => $pname, 'موبایل' => $phone, 'بیمار' => $patient, 'نفرات' => $persons . ' نفر', 'توضیحات' => $note,
    ]);
    return ['', ['person_id' => $pid, 'room_id' => (int)$room['id'], 'phone' => $phone, 'patient_name' => $patient, 'persons' => $persons, 'note' => $note, '_depends_on' => $dep, '_new_person' => $newp], $sum];
}

function cb_w_create_stay_run(array $a)
{
    if (!function_exists('hs_can_write') || !hs_can_write()) return [false, 'شما اجازه‌ی ثبت اقامت ندارید.', ''];
    if (empty($a['person_id']) || !($per = hs_person($a['person_id']))) return [false, 'تحویل‌گیرنده پیدا نشد.', ''];
    $q = db()->prepare("SELECT * FROM hs_rooms WHERE id = ? AND active = 1");
    $q->execute([(int)$a['room_id']]);
    $room = $q->fetch();
    if (!$room || (hs_scope() && (int)$room['shelter_id'] !== hs_scope())) return [false, 'واحد دیگر مجاز نیست.', ''];
    try {
        db()->prepare("INSERT INTO hs_stays (room_id, shelter_id, user_id, person_id, guest_name, patient_name, phone, persons, note, check_in, active_room) VALUES (?,?,?,?,?,?,?,?,?,NOW(),?)")
            ->execute([$room['id'], $room['shelter_id'], me_id(), $per[0], $per[1], $a['patient_name'], $a['phone'], $a['persons'], $a['note'], $room['id']]);
    } catch (PDOException $e) {
        return [false, 'این واحد همین الان توسط کاربر دیگری اشغال شد.', ''];
    }
    log_action('همراه‌سرا: ثبت ورود (چت‌بات)', $per[1] . ' - واحد ' . hs_room_label($room));
    return [true, 'اقامت ثبت شد.', 'module_page.php?m=hamrahsara&p=list&st=in'];
}

function cb_w_checkout_stay_prepare(array $a)
{
    if (!function_exists('hs_can_write') || !hs_can_write()) return ['شما اجازه‌ی ثبت تخلیه در همراه‌سرا را ندارید.', null, ''];
    $sid = (int)($a['stay_id'] ?? 0);
    $rno = trim(fa_to_en((string)($a['room_number'] ?? '')));
    $gname = trim((string)($a['guest_name'] ?? ''));
    $sc = function_exists('hs_scope') ? (int)hs_scope() : 0;

    $where = 's.check_out IS NULL' . ($sc > 0 ? ' AND s.shelter_id = ' . $sc : '');
    $par = [];
    if ($sid > 0) {
        $where .= ' AND s.id = :sid';
        $par['sid'] = $sid;
    } elseif ($rno !== '') {
        $where .= ' AND (r.number = :rno OR r.name = :rno)';
        $par['rno'] = $rno;
    } elseif ($gname !== '') {
        $where .= ' AND s.guest_name LIKE :gn';
        $par['gn'] = list_esc_like(cb_strip_titles($gname));
    } else {
        return ['stay_id، شماره اتاق یا نام مهمان برای تخلیه لازم است.', null, ''];
    }

    $q = db()->prepare("SELECT s.id, s.guest_name, s.patient_name, r.number, r.name AS room_name, h.name AS shelter
                        FROM hs_stays s JOIN hs_rooms r ON r.id = s.room_id JOIN hs_shelters h ON h.id = s.shelter_id
                        WHERE $where ORDER BY s.id DESC LIMIT 5");
    $q->execute($par);
    $hits = $q->fetchAll();
    if (!$hits) return ['اقامت فعالی با این مشخصات پیدا نشد.', null, ''];
    if (count($hits) > 1) {
        $opts = array_map(function ($x) { return '#' . $x['id'] . ' ' . $x['guest_name'] . ' (اتاق ' . hs_room_label(['name' => $x['room_name'], 'number' => $x['number']]) . ')'; }, $hits);
        return ['چند اقامت فعال مطابق است: ' . implode(' ، ', $opts) . ' — کدام اتاق تخلیه شود؟', null, ''];
    }
    $r = $hits[0];
    $sum = 'تخلیه اتاق همراه‌سرا: ' . $r['shelter'] . ' / واحد ' . hs_room_label(['name' => $r['room_name'], 'number' => $r['number']]) . ' — مهمان: ' . $r['guest_name'];
    return ['', ['stay_id' => (int)$r['id']], $sum];
}

function cb_w_checkout_stay_run(array $a)
{
    if (!function_exists('hs_checkout')) return [false, 'ماژول همراه‌سرا در دسترس نیست.', ''];
    list($ok, $msg) = hs_checkout((int)$a['stay_id']);
    return [$ok, $msg, 'module_page.php?m=hamrahsara&p=list&st=out'];
}

function cb_w_create_event_prepare(array $a)
{
    if (!function_exists('evt_types')) return ['ماژول مناسبت‌ها بارگذاری نشده است.', null, ''];
    $types = evt_types();
    $title = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($a['title'] ?? ''))), 0, 255);
    if ($title === '') return ['عنوان مناسبت لازم است.', null, ''];
    $cal = isset($types[$a['calendar_type'] ?? '']) ? $a['calendar_type'] : 'jalali';
    $m = max(1, min(12, (int)($a['event_month'] ?? 0)));
    $d = max(1, min(31, (int)($a['event_day'] ?? 0)));
    if ((int)($a['event_month'] ?? 0) < 1 || (int)($a['event_month'] ?? 0) > 12) return ['ماه مناسبت باید بین ۱ تا ۱۲ باشد.', null, ''];
    $maxd = evt_max_day($cal, $m);
    if ((int)($a['event_day'] ?? 0) < 1 || $d > $maxd) return ['روز مناسبت برای این ماه باید بین ۱ تا ' . $maxd . ' باشد.', null, ''];
    $mname = evt_months($cal)[$m - 1] ?? $m;
    $sum = 'ثبت مناسبت جدید: ' . log_pairs(['عنوان' => $title, 'تقویم' => $types[$cal], 'تاریخ' => $d . ' ' . $mname]);
    return ['', ['title' => $title, 'calendar_type' => $cal, 'event_month' => $m, 'event_day' => $d], $sum];
}

function cb_w_create_event_run(array $a)
{
    $now = date('Y-m-d H:i:s');
    db()->prepare("INSERT INTO `events` (title, calendar_type, event_month, event_day, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)")
        ->execute([$a['title'], $a['calendar_type'], $a['event_month'], $a['event_day'], me_id(), $now, $now]);
    log_action('ثبت مناسبت (چت‌بات)', log_pairs(['عنوان' => $a['title'], 'تقویم' => $a['calendar_type'], 'ماه' => $a['event_month'], 'روز' => $a['event_day']]));
    return [true, 'مناسبت ثبت شد.', 'module_page.php?m=events&p=list'];
}

function cb_w_create_meeting_prepare(array $a)
{
    if (!function_exists('mtg_next_no')) return ['ماژول صورتجلسات بارگذاری نشده است.', null, ''];
    $title = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($a['title'] ?? ''))), 0, 250);
    if ($title === '') return ['عنوان جلسه لازم است.', null, ''];
    $dt = trim(fa_to_en((string)($a['meeting_date'] ?? '')));
    $mdate = $dt === '' ? date('Y-m-d') : parse_jalali($dt);
    if ($mdate === false) return ['تاریخ جلسه معتبر نیست.', null, ''];
    $mno = mb_substr(trim(fa_to_en((string)($a['meeting_no'] ?? ''))), 0, 50);
    $stime = mb_substr(trim(fa_to_en((string)($a['start_time'] ?? ''))), 0, 20);
    $loc = mb_substr(trim((string)($a['location'] ?? '')), 0, 150);
    $summary = trim(str_replace("\r", '', (string)($a['summary'] ?? '')));

    $members = [];
    $seen_m = [];
    foreach (array_slice((array)($a['members'] ?? []), 0, 30) as $mb) {
        if (!is_array($mb)) continue;
        list($per, $err) = cb_resolve_existing_person($mb['person_id'] ?? 0, $mb['person_name'] ?? '');
        if ($err !== '') return ['عضو جلسه: ' . $err, null, ''];
        if (isset($seen_m[(int)$per['id']])) continue;
        $seen_m[(int)$per['id']] = true;
        $members[] = ['person_id' => (int)$per['id'], 'name' => person_name($per), 'role_title' => mb_substr(trim((string)($mb['role_title'] ?? '')), 0, 100)];
    }

    $agendas = [];
    foreach (array_slice((array)($a['agendas'] ?? []), 0, 30) as $ag) {
        $txt = trim(str_replace("\r", '', (string)$ag));
        if ($txt !== '') $agendas[] = $txt;
    }

    $resolutions = [];
    foreach (array_slice((array)($a['resolutions'] ?? []), 0, 30) as $idx => $rs) {
        if (!is_array($rs)) continue;
        $content = trim(str_replace("\r", '', (string)($rs['content'] ?? '')));
        if ($content === '') return ['شرح مصوبه‌ی ردیف ' . ($idx + 1) . ' خالی است.', null, ''];
        $due_raw = trim(fa_to_en((string)($rs['due_date'] ?? '')));
        $due = $due_raw !== '' ? parse_jalali($due_raw) : null;
        if ($due === false) return ['مهلت مصوبه‌ی ردیف ' . ($idx + 1) . ' معتبر نیست.', null, ''];
        $asg = [];
        $seen_a = [];
        foreach (array_slice((array)($rs['assignees'] ?? []), 0, 15) as $an) {
            list($per, $err) = cb_resolve_existing_person(0, (string)$an);
            if ($err !== '') return ['مسئول مصوبه ردیف ' . ($idx + 1) . ': ' . $err, null, ''];
            if (!isset($seen_a[(int)$per['id']])) {
                $seen_a[(int)$per['id']] = true;
                $asg[] = ['person_id' => (int)$per['id'], 'name' => person_name($per)];
            }
        }
        $resolutions[] = [
            'content'    => $content,
            'due_date'   => $due,
            'notify_sms' => array_key_exists('notify_sms', $rs) ? (!empty($rs['notify_sms']) ? 1 : 0) : 1,
            'assignees'  => $asg,
        ];
    }

    $sum = 'ثبت صورتجلسه: ' . log_pairs([
        'عنوان' => $title, 'تاریخ' => to_jalali($mdate), 'مکان' => $loc,
        'اعضا' => $members ? implode('، ', array_column($members, 'name')) : '',
        'دستور کار' => $agendas ? count($agendas) . ' مورد' : '',
        'مصوبات' => $resolutions ? count($resolutions) . ' مورد' : '',
    ]);
    return ['', ['title' => $title, 'meeting_date' => $mdate, 'meeting_no' => $mno, 'start_time' => $stime, 'location' => $loc, 'summary' => $summary, 'members' => $members, 'agendas' => $agendas, 'resolutions' => $resolutions], $sum];
}

function cb_w_create_meeting_run(array $a)
{
    $pdo = db();
    $mno = $a['meeting_no'] !== '' ? $a['meeting_no'] : mtg_next_no($a['meeting_date']);
    try {
        $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO meetings (meeting_no, title, meeting_date, start_time, location, summary, created_by) VALUES (?,?,?,?,?,?,?)")
            ->execute([$mno, $a['title'], $a['meeting_date'], $a['start_time'], $a['location'], $a['summary'], me_id()]);
        $mid = (int)$pdo->lastInsertId();

        $ins_m = $pdo->prepare("INSERT INTO meeting_members (meeting_id, person_id, role_title, sort_order) VALUES (?,?,?,?)");
        foreach ($a['members'] as $i => $mb) $ins_m->execute([$mid, (int)$mb['person_id'], $mb['role_title'], $i + 1]);

        $ins_a = $pdo->prepare("INSERT INTO meeting_agendas (meeting_id, sort_order, content) VALUES (?,?,?)");
        foreach ($a['agendas'] as $i => $txt) $ins_a->execute([$mid, $i + 1, $txt]);

        $ins_r = $pdo->prepare("INSERT INTO meeting_resolutions (meeting_id, sort_order, content, due_date, notify_sms, status) VALUES (?,?,?,?,?,?)");
        $ins_ra = $pdo->prepare("INSERT INTO meeting_resolution_assignees (resolution_id, person_id) VALUES (?,?)");
        foreach ($a['resolutions'] as $i => $rs) {
            $ins_r->execute([$mid, $i + 1, $rs['content'], $rs['due_date'], $rs['notify_sms'], 'pending']);
            $rid = (int)$pdo->lastInsertId();
            foreach ($rs['assignees'] as $as) $ins_ra->execute([$rid, (int)$as['person_id']]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('CRM chatbot create_meeting: ' . $e->getMessage());
        return [false, 'ذخیره صورتجلسه انجام نشد.', ''];
    }
    $sms = function_exists('mtg_notify_assigned') ? mtg_notify_assigned($mid) : ['sent' => 0];
    log_action('ثبت صورتجلسه (چت‌بات)', $a['title'] . ' (' . to_jalali($a['meeting_date']) . ') — ' . count($a['resolutions']) . ' مصوبه');
    $msg = 'صورتجلسه ثبت شد (' . $mno . ')' . (!empty($sms['sent']) ? ' — ' . (int)$sms['sent'] . ' پیامک ابلاغ ارسال شد' : '') . '.';
    return [true, $msg, 'module_page.php?m=meetings&p=list&id=' . $mid];
}

function cb_w_set_resolution_status_prepare(array $a)
{
    if (!function_exists('mtg_statuses')) return ['ماژول صورتجلسات بارگذاری نشده است.', null, ''];
    $statuses = mtg_statuses();
    $st_new = trim((string)($a['status'] ?? ''));
    if (!isset($statuses[$st_new])) return ['وضعیت نامعتبر؛ مجاز: pending، done یا cancelled.', null, ''];
    $rid = (int)($a['resolution_id'] ?? 0);
    $q = db()->prepare("SELECT r.*, m.title AS meeting_title FROM meeting_resolutions r JOIN meetings m ON m.id = r.meeting_id WHERE r.id = ?");
    $q->execute([$rid]);
    $r = $q->fetch();
    if (!$r) return ['مصوبه پیدا نشد.', null, ''];
    $notes = isset($a['notes']) ? mb_substr(trim(str_replace("\r", '', (string)$a['notes'])), 0, 500) : (string)$r['notes'];
    if ($r['status'] === $st_new && $notes === (string)$r['notes']) return ['وضعیت همین است؛ تغییری لازم نیست.', null, ''];
    $sum = 'تغییر وضعیت مصوبه‌ی «' . mb_substr($r['content'], 0, 70) . '» (جلسه: ' . $r['meeting_title'] . '): ' . ($statuses[$r['status']] ?? $r['status']) . ' ← ' . $statuses[$st_new];
    return ['', ['resolution_id' => (int)$r['id'], 'meeting_id' => (int)$r['meeting_id'], 'status' => $st_new, 'notes' => $notes], $sum];
}

function cb_w_set_resolution_status_run(array $a)
{
    $statuses = mtg_statuses();
    $comp = $a['status'] === 'done' ? date('Y-m-d') : null;
    db()->prepare("UPDATE meeting_resolutions SET status = ?, completed_at = ?, notes = ? WHERE id = ?")
        ->execute([$a['status'], $comp, $a['notes'], (int)$a['resolution_id']]);
    log_action('تغییر وضعیت مصوبه (چت‌بات)', 'مصوبه #' . (int)$a['resolution_id'] . ' ← ' . ($statuses[$a['status']] ?? $a['status']));
    return [true, 'وضعیت مصوبه به «' . ($statuses[$a['status']] ?? $a['status']) . '» تغییر کرد.', 'module_page.php?m=meetings&p=list&id=' . (int)$a['meeting_id']];
}

function cb_t_filter_work_reports(array $a)
{
    $uid   = me_id();
    $locs  = wl_locations();
    $times = wl_work_times();
    $loc_f = in_array($a['location_type'] ?? '', ['office', 'outside'], true) ? (string)$a['location_type'] : 'all';
    $wt_f  = in_array($a['work_time'] ?? '', ['in_hours', 'out_hours'], true) ? (string)$a['work_time'] : 'all';

    $from_fa = trim(fa_to_en((string)($a['from'] ?? '')));
    $to_fa   = trim(fa_to_en((string)($a['to'] ?? '')));
    $from_g  = $from_fa !== '' ? parse_jalali($from_fa) : false;
    $to_g    = $to_fa   !== '' ? parse_jalali($to_fa)   : false;
    if ($from_fa !== '' && $from_g === false) return ['error' => 'تاریخ شروع معتبر نیست.'];
    if ($to_fa   !== '' && $to_g === false)   return ['error' => 'تاریخ پایان معتبر نیست.'];

    $where = 'user_id = :uid';
    $par   = ['uid' => $uid];
    if ($loc_f !== 'all') { $where .= ' AND location_type = :loc'; $par['loc'] = $loc_f; }
    if ($wt_f !== 'all')  { $where .= ' AND work_time = :wt';      $par['wt']  = $wt_f; }
    if ($from_g !== false){ $where .= ' AND activity_date >= :df';  $par['df']  = $from_g; }
    if ($to_g !== false)  { $where .= ' AND activity_date <= :dt';  $par['dt']  = $to_g; }

    $q = mb_substr(trim((string)($a['query'] ?? '')), 0, 80);
    foreach (array_slice(preg_split('/\s+/u', fa_to_en($q), -1, PREG_SPLIT_NO_EMPTY), 0, 5) as $i => $t) {
        $par["q$i"] = list_esc_like(strtr($t, ['ي' => 'ی', 'ك' => 'ک']));
        $where .= " AND REPLACE(REPLACE(CONCAT_WS(' ', title, COALESCE(result,''), COALESCE(description,'')), 'ي', 'ی'), 'ك', 'ک') LIKE :q$i";
    }

    $cn = db()->prepare("SELECT COUNT(*) FROM work_reports WHERE $where");
    $cn->execute($par);
    $total = (int)$cn->fetchColumn();

    $lim = max(1, min(cb_max_rows(), (int)($a['limit'] ?? 15)));
    $st = db()->prepare("SELECT * FROM work_reports WHERE $where ORDER BY activity_date DESC, id DESC LIMIT $lim");
    $st->execute($par);
    $rows = [];
    foreach ($st->fetchAll() as $r) {
        $rows[] = [
            'report_id'     => (int)$r['id'],
            'title'         => (string)$r['title'],
            'activity_date' => cb_jal($r['activity_date']),
            'location'      => $locs[$r['location_type']] ?? $r['location_type'],
            'work_time'     => $times[$r['work_time']] ?? $r['work_time'],
            'result'        => mb_substr((string)($r['result'] ?? ''), 0, 120),
        ];
    }

    $q_url = ($q !== '' && mb_strlen(normalize_fa($q), 'UTF-8') >= 3) ? $q : '';
    $uargs = array_filter([
        'loc'  => $loc_f !== 'all' ? $loc_f : '',
        'wt'   => $wt_f !== 'all' ? $wt_f : '',
        'from' => $from_g !== false ? $from_fa : '',
        'to'   => $to_g !== false ? $to_fa : '',
        'q'    => $q_url,
    ], function ($v) { return $v !== ''; });

    $tags = [];
    if ($loc_f !== 'all') $tags[] = 'محل: ' . $locs[$loc_f];
    if ($wt_f !== 'all')  $tags[] = 'تایم: ' . $times[$wt_f];
    if ($q !== '')        $tags[] = 'جستجو: ' . $q;
    if ($from_g !== false || $to_g !== false) $tags[] = 'تاریخ' . ($from_g !== false ? ' از ' . $from_fa : '') . ($to_g !== false ? ' تا ' . $to_fa : '');

    return [
        'data'  => ['total_matching' => $total, 'shown' => count($rows), 'reports' => $rows],
        'block' => cb_filter_block('گزارش‌های من', module_url('worklog', 'reports', $uargs), $total, $tags, '', [], 'مشاهده'),
    ];
}

function cb_t_filter_work_tasks(array $a)
{
    $uid      = me_id();
    $statuses = wl_task_statuses();
    $st_f     = in_array($a['status'] ?? '', ['all', 'open', 'pending', 'doing', 'done', 'cancelled'], true) ? (string)$a['status'] : 'open';
    $due_f    = in_array($a['due'] ?? '', ['all', 'overdue', 'today', 'soon', 'has_due', 'no_due'], true) ? (string)$a['due'] : 'all';
    $today    = date('Y-m-d');

    $where = 'user_id = :uid';
    $par   = ['uid' => $uid];
    if ($st_f === 'open') { $where .= " AND status IN ('pending','doing')"; }
    elseif ($st_f !== 'all') { $where .= ' AND status = :st'; $par['st'] = $st_f; }

    if ($due_f === 'overdue')      { $where .= " AND status IN ('pending','doing') AND due_date IS NOT NULL AND due_date < :td1"; $par['td1'] = $today; }
    elseif ($due_f === 'today')    { $where .= " AND status IN ('pending','doing') AND due_date = :td2"; $par['td2'] = $today; }
    elseif ($due_f === 'soon')     { $where .= " AND status IN ('pending','doing') AND due_date BETWEEN :td3 AND :td3b"; $par['td3'] = $today; $par['td3b'] = date('Y-m-d', strtotime('+3 days')); }
    elseif ($due_f === 'has_due')  { $where .= ' AND due_date IS NOT NULL'; }
    elseif ($due_f === 'no_due')   { $where .= ' AND due_date IS NULL'; }

    $q = mb_substr(trim((string)($a['query'] ?? '')), 0, 80);
    foreach (array_slice(preg_split('/\s+/u', fa_to_en($q), -1, PREG_SPLIT_NO_EMPTY), 0, 5) as $i => $t) {
        $par["q$i"] = list_esc_like(strtr($t, ['ي' => 'ی', 'ك' => 'ک']));
        $where .= " AND REPLACE(REPLACE(title, 'ي', 'ی'), 'ك', 'ک') LIKE :q$i";
    }

    $cn = db()->prepare("SELECT COUNT(*) FROM work_tasks WHERE $where");
    $cn->execute($par);
    $total = (int)$cn->fetchColumn();

    $lim = max(1, min(cb_max_rows(), (int)($a['limit'] ?? 15)));
    $st = db()->prepare("SELECT * FROM work_tasks WHERE $where ORDER BY FIELD(status, 'doing', 'pending', 'done', 'cancelled'), (due_date IS NULL), due_date ASC, id DESC LIMIT $lim");
    $st->execute($par);
    $rows = [];
    foreach ($st->fetchAll() as $r) {
        $due = wl_due_meta($r['due_date'], $r['status']);
        $rows[] = [
            'task_id'   => (int)$r['id'],
            'title'     => (string)$r['title'],
            'due_date'  => $r['due_date'] ? cb_jal($r['due_date']) : '',
            'due_state' => $due['text'],
            'status'    => $statuses[$r['status']] ?? $r['status'],
        ];
    }

    $q_url = ($q !== '' && mb_strlen(normalize_fa($q), 'UTF-8') >= 3) ? $q : '';
    $uargs = array_filter([
        'st'  => $st_f !== 'all' ? $st_f : '',
        'due' => $due_f !== 'all' ? $due_f : '',
        'q'   => $q_url,
    ], function ($v) { return $v !== ''; });

    $due_labels = ['all' => 'همه مهلت‌ها', 'overdue' => 'مهلت گذشته', 'today' => 'موعد امروز', 'soon' => 'تا ۳ روز آینده', 'has_due' => 'دارای مهلت', 'no_due' => 'بدون مهلت'];
    $tags = [$st_f === 'all' ? 'همه وضعیت‌ها' : ($st_f === 'open' ? 'وظایف باز' : 'وضعیت: ' . $statuses[$st_f])];
    if ($due_f !== 'all') $tags[] = 'مهلت: ' . $due_labels[$due_f];
    if ($q !== '') $tags[] = 'جستجو: ' . $q;

    return [
        'data'  => ['total_matching' => $total, 'shown' => count($rows), 'tasks' => $rows],
        'block' => cb_filter_block('لیست وظایف من', module_url('worklog', 'tasks', $uargs), $total, $tags, '', [], 'مشاهده'),
    ];
}

function cb_w_create_work_report_prepare(array $a)
{
    if (!function_exists('wl_locations')) return ['ماژول وظایف و گزارش بارگذاری نشده است.', null, ''];
    $locs  = wl_locations();
    $times = wl_work_times();
    $title = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($a['title'] ?? ''))), 0, 250);
    if ($title === '') return ['عنوان گزارش لازم است.', null, ''];

    $dt_raw = trim(fa_to_en((string)($a['activity_date'] ?? '')));
    $gdate  = $dt_raw === '' ? date('Y-m-d') : parse_jalali($dt_raw);
    if ($gdate === false) return ['تاریخ فعالیت معتبر نیست.', null, ''];

    $loc = trim((string)($a['location_type'] ?? 'office'));
    if ($loc === 'خارج دفتر') $loc = 'outside';
    elseif ($loc === 'دفتر') $loc = 'office';
    if (!isset($locs[$loc])) $loc = 'office';

    $wt = trim((string)($a['work_time'] ?? 'in_hours'));
    if (mb_strpos($wt, 'خارج') !== false) $wt = 'out_hours';
    elseif (mb_strpos($wt, 'داخل') !== false) $wt = 'in_hours';
    if (!isset($times[$wt])) $wt = 'in_hours';

    $result = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($a['result'] ?? ''))), 0, 500);
    $desc   = trim(str_replace("\r", '', (string)($a['description'] ?? '')));

    $sum = 'ثبت گزارش جدید: ' . log_pairs([
        'عنوان' => $title, 'تاریخ' => to_jalali($gdate), 'محل' => $locs[$loc], 'تایم' => $times[$wt],
        'نتیجه' => $result, 'توضیحات' => mb_substr($desc, 0, 120),
    ]);
    return ['', ['title' => $title, 'activity_date' => $gdate, 'location_type' => $loc, 'work_time' => $wt, 'result' => $result, 'description' => $desc], $sum];
}

function cb_w_create_work_report_run(array $a)
{
    db()->prepare("INSERT INTO work_reports (user_id, title, activity_date, location_type, work_time, result, description) VALUES (?, ?, ?, ?, ?, ?, ?)")
        ->execute([me_id(), $a['title'], $a['activity_date'], $a['location_type'], $a['work_time'], $a['result'], $a['description']]);
    log_action('ثبت گزارش فعالیت (چت‌بات)', $a['title'] . ' (' . to_jalali($a['activity_date']) . ')');
    return [true, 'گزارش فعالیت ثبت شد.', 'module_page.php?m=worklog&p=reports'];
}

function cb_w_create_work_task_prepare(array $a)
{
    if (!function_exists('wl_task_statuses')) return ['ماژول وظایف و گزارش بارگذاری نشده است.', null, ''];
    $statuses = wl_task_statuses();
    $title = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($a['title'] ?? ''))), 0, 250);
    if ($title === '') return ['عنوان وظیفه لازم است.', null, ''];

    $due_raw = trim(fa_to_en((string)($a['due_date'] ?? '')));
    $gdue    = $due_raw !== '' ? parse_jalali($due_raw) : null;
    if ($gdue === false) return ['تاریخ مهلت معتبر نیست.', null, ''];

    $st = trim((string)($a['status'] ?? 'pending'));
    if (!isset($statuses[$st])) $st = 'pending';

    $sum = 'ثبت وظیفه‌ی جدید: ' . log_pairs([
        'عنوان' => $title,
        'مهلت'  => $gdue ? to_jalali($gdue) : 'بدون مهلت',
        'وضعیت' => $statuses[$st],
    ]);
    return ['', ['title' => $title, 'due_date' => $gdue, 'status' => $st], $sum];
}

function cb_w_create_work_task_run(array $a)
{
    $comp = $a['status'] === 'done' ? date('Y-m-d') : null;
    db()->prepare("INSERT INTO work_tasks (user_id, title, due_date, status, completed_at) VALUES (?, ?, ?, ?, ?)")
        ->execute([me_id(), $a['title'], $a['due_date'], $a['status'], $comp]);
    log_action('ثبت وظیفه جدید (چت‌بات)', $a['title']);
    return [true, 'وظیفه ثبت شد.', 'module_page.php?m=worklog&p=tasks'];
}

function cb_w_set_work_task_status_prepare(array $a)
{
    if (!function_exists('wl_task_statuses')) return ['ماژول وظایف و گزارش بارگذاری نشده است.', null, ''];
    $statuses = wl_task_statuses();
    $nst = trim((string)($a['status'] ?? ''));
    if (!isset($statuses[$nst])) return ['وضعیت نامعتبر؛ مجاز: pending، doing، done یا cancelled.', null, ''];
    $tid = (int)($a['task_id'] ?? 0);
    $st = db()->prepare("SELECT * FROM work_tasks WHERE id = ? AND user_id = ?");
    $st->execute([$tid, me_id()]);
    $r = $st->fetch();
    if (!$r) return ['وظیفه پیدا نشد یا متعلق به شما نیست.', null, ''];
    if ($r['status'] === $nst) return ['وضعیت همین است؛ تغییری لازم نیست.', null, ''];
    $sum = 'تغییر وضعیت وظیفه‌ی «' . mb_substr($r['title'], 0, 80) . '»: ' . ($statuses[$r['status']] ?? $r['status']) . ' ← ' . $statuses[$nst];
    return ['', ['task_id' => $tid, 'status' => $nst], $sum];
}

function cb_w_set_work_task_status_run(array $a)
{
    $statuses = wl_task_statuses();
    $comp = $a['status'] === 'done' ? date('Y-m-d') : null;
    db()->prepare("UPDATE work_tasks SET status = ?, completed_at = ?, updated_at = NOW() WHERE id = ? AND user_id = ?")
        ->execute([$a['status'], $comp, (int)$a['task_id'], me_id()]);
    log_action('تغییر وضعیت وظیفه (چت‌بات)', 'وظیفه #' . (int)$a['task_id'] . ' ← ' . ($statuses[$a['status']] ?? $a['status']));
    return [true, 'وضعیت وظیفه به «' . ($statuses[$a['status']] ?? $a['status']) . '» تغییر کرد.', 'module_page.php?m=worklog&p=tasks'];
}
