<?php
/**
 * لیست و فیلتر خودکار هر ماژول: module_list.php?m=NAME
 * برای هر ماژولی که table و fields دارد خودکار ساخته می‌شود؛ نیازی به نوشتن فایل لیست نیست.
 * (جزئیات در inc/ui/module_list.php)
 */
require_once __DIR__ . '/inc/core/functions.php';
require_once __DIR__ . '/inc/ui/module_list.php';
require_login();
list_tools_handle();                                   // ذخیره‌ی تعداد رکورد هر صفحه (⚙)

$m = modules()[$_GET['m'] ?? ''] ?? null;           // فقط ماژول‌های ثبت‌شده
if (!$m || !module_has_list($m)) {
    http_response_code(404);
    die('صفحه پیدا نشد. <a href="dashboard.php">بازگشت</a>');
}

$table  = $m['table'];
$fields = $m['fields'];
$all    = list_fields($m);
$unit   = isset($m['unit']) ? (is_callable($m['unit']) ? ($m['unit'])() : (string)$m['unit']) : '';
$title  = $m['menu_title'] ?? $m['title'] ?? $m['name'];

// ---------- شرط‌ها: از فرم (GET) یا از JSON مدل زبانی ----------
$raw  = is_array($_GET['c'] ?? null) ? array_values($_GET['c']) : [];
$ferr = '';
$fjson = trim($_GET['fjson'] ?? '');
$jerr = '';                                            // خطای «فیلتر با هوش مصنوعی» (جدا از خطای فیلتر معمولی)
if ($fjson !== '') {
    $parsed = list_parse_json($fjson);
    if ($parsed === null) { $jerr = 'JSON معتبر نیست. خروجی مدل را کامل و بدون تغییر بچسبانید.'; }
    else { $raw = $parsed; }
}
// فیلتر دکمه‌ای (مثل «فیلتر:» در صفحه‌ی اشخاص): کلید list_default در module.php، مثلا ['status' => 'در انتظار'] ← یک فیلد لیست کشویی؛
// بالای لیست یک دکمه برای «همه» و یک دکمه برای هر گزینه‌ی آن فیلد نمایش داده می‌شود و گزینه‌ی پیش‌فرض (اینجا «در انتظار») فعال شروع می‌شود.
// انتخاب با پارامتر s (s=__all__ ← همه) ؛ مستقل از شرط‌های کارت «فیلتر» و جستجو است و با آن‌ها ترکیب می‌شود.
$chip_field = null; $chip_opts = []; $chip = '__all__';
if (!empty($m['list_default']) && is_array($m['list_default'])) {
    $dk = (string)array_key_first($m['list_default']);
    if (isset($fields[$dk]) && ($fields[$dk]['kind'] ?? '') === 'select' && preg_match('/^\w+$/', $dk)) {
        $chip_field = $dk;
        $chip_opts  = array_map('strval', array_keys(field_options($fields[$dk])));   // مقدار ذخیره‌شده = کلید گزینه
        $chip = isset($_GET['s']) ? (string)$_GET['s'] : (string)$m['list_default'][$dk];
        if ($chip !== '__all__' && !in_array($chip, $chip_opts, true)) $chip = '__all__';
    }
}
$show_all = false;
list($fsql, $params, $conds, $err2) = list_build_filter($m, $raw);
$ferr = $ferr ?: $err2;

$where = '1';
if ($fsql !== '') $where .= " AND $fsql";
if ($chip_field !== null && $chip !== '__all__') { $where .= " AND d.`$chip_field` = :chipv"; $params['chipv'] = $chip; }

// جستجوی ساده: ستون‌های search ماژول + نام شخص (حداقل ۳ کاراکتر)
$q     = trim($_GET['q'] ?? '');
$q_err = ($q !== '' && mb_strlen(normalize_fa($q), 'UTF-8') < 3) ? 'برای جستجو حداقل ۳ کاراکتر وارد کنید.' : '';
$q_eff = $q_err === '' ? $q : '';
$scols = [];
foreach (($m['search'] ?? []) as $c) {
    if (preg_match('/^\w+$/', $c)) $scols[] = "d.`$c`";
}
$scols[] = 'p.first_name'; $scols[] = 'p.last_name'; $scols[] = 'p.company_name';
foreach (array_slice(preg_split('/\s+/u', $q_eff, -1, PREG_SPLIT_NO_EMPTY), 0, 6) as $i => $t) {
    $where .= " AND CONCAT_WS(' ', " . implode(', ', $scols) . ") LIKE :q$i";
    $params["q$i"] = list_esc_like($t);
}
$has_filter = ($conds || $q_eff !== '');

// ---------- ستون‌ها و ترتیب ----------
$has_created_by = (bool)db()->query("SHOW COLUMNS FROM `$table` LIKE 'created_by'")->fetch();
$order = 'd.id DESC';
$date_dir = (($m['list_date_dir'] ?? 'desc') === 'asc') ? 'ASC' : 'DESC';        // ماژول می‌تواند «قدیمی‌ترین اول» بخواهد (list_date_dir => 'asc')
foreach ($fields as $k => $def) {
    if (($def['kind'] ?? '') === 'date' && preg_match('/^\w+$/', $k)) { $order = "d.`$k` $date_dir, d.id $date_dir"; break; }   // پیش‌فرض: جدیدترین تاریخ اول
}
$num_cols = [];
foreach ($fields as $k => $def) {
    if (($def['kind'] ?? '') === 'number' && preg_match('/^\w+$/', $k)) $num_cols[$k] = $def['label'] ?? $k;
}

// ---------- مرتب‌سازی با کلیک روی عنوان ستون (sort=KEY&dir=asc|desc) ----------
// فقط کلیدهای این فهرست پذیرفته می‌شوند (عبارت SQL ثابت است و از کاربر نمی‌آید):
//   first = نام (حقوقی: نام شرکت) ، last = نام خانوادگی (حقوقی: نام شرکت) ، و هر فیلد ماژول به‌جز متن‌های بلند
// بدون انتخاب مرتب‌سازی، ترتیب پیش‌فرض بالا (جدیدترین تاریخ) می‌ماند.
$sorts = [
    'first' => "COALESCE(NULLIF(p.first_name, ''), p.company_name)",
    'last'  => "COALESCE(NULLIF(p.last_name, ''), p.company_name)",
];
foreach ($fields as $k => $def) {
    if (preg_match('/^\w+$/', $k) && ($def['kind'] ?? 'text') !== 'textarea') $sorts[$k] = "d.`$k`";
}
// مرتب‌سازی شخص‌محور (فقط ماژول‌هایی که فیلد عددی/مبلغ دارند): psum = جمع مبلغ کل هر شخص ، pcnt = تعداد دفعات هر شخص.
// رکوردهای هر شخص کنار هم می‌آیند و داخل هر شخص از بیشترین مبلغ به کمترین؛ مثلا علیرضا با 60 اهدای یک‌میلیونی (جمع 60 میلیون) بالاتر از محمد با 55 میلیون.
$first_num = $num_cols ? array_key_first($num_cols) : null;
$p_sum = $first_num ? list_agg_expr($m, 'agg.sum.' . $first_num) : null;
$p_cnt = $first_num ? list_agg_expr($m, 'agg.count') : null;
if ($p_sum) { $sorts['psum'] = $p_sum; $sorts['pcnt'] = $p_cnt; }
$agg_cols = $p_sum ? ", $p_sum AS p_sum, $p_cnt AS p_cnt" : '';
$sort = (string)($_GET['sort'] ?? '');
if (!isset($sorts[$sort])) $sort = '';
$dir = ($_GET['dir'] ?? '') === 'desc' ? 'desc' : 'asc';
if ($sort !== '') {
    // تکمیل ترتیب: برای نام‌ها نام کوچک هم، و در برابری، جدیدترین ثبت اول
    $extra = $sort === 'last' ? ", COALESCE(NULLIF(p.first_name, ''), p.company_name) $dir" : ($sort === 'first' ? ", p.last_name $dir" : '');
    $order = $sorts[$sort] . " $dir" . $extra . ', d.id DESC';
    if ($sort === 'psum' || $sort === 'pcnt') $order = $sorts[$sort] . " $dir, d.person_id, d.`$first_num` DESC, d.id DESC";      // هر شخص یکجا
}

// آدرس لیست با همه گزینه‌های فعلی (جستجو، شرط‌ها، مرتب‌سازی)؛ $over برای تغییر چند گزینه
$list_url = function (array $over = []) use ($m, $q_eff, $conds, $sort, $dir, $chip_field, $chip) {
    $a = ['m' => $m['name']];
    if ($q_eff !== '') $a['q'] = $q_eff;
    if ($conds) $a['c'] = $conds;
    if ($chip_field !== null) $a['s'] = $chip;                                // دکمه‌ی انتخابی (یا «همه») در جابه‌جایی صفحه/مرتب‌سازی هم بماند
    if ($sort !== '') { $a['sort'] = $sort; $a['dir'] = $dir; }
    foreach ($over as $k => $v) { if ($v === null) unset($a[$k]); else $a[$k] = $v; }
    return 'module_list.php?' . http_build_query($a);
};

// ---------- خروجی اکسل واقعی (xlsx): همه نتایج فعلی (با جستجو، فیلتر و مرتب‌سازی)، نه فقط یک صفحه ----------
// قبل از هر خروجی HTML اجرا می‌شود چون فایل ارسال می‌کند.
if (($_GET['export'] ?? '') === 'xlsx') {
    $st = db()->prepare("SELECT d.*, p.type, p.first_name, p.last_name, p.company_name$agg_cols
        FROM `$table` d JOIN persons p ON p.id = d.person_id
        WHERE $where ORDER BY $order LIMIT 50000");
    $st->execute($params);

    $heads = ['نام', 'نام خانوادگی'];
    foreach ($fields as $k => $def) {
        $heads[] = ($def['label'] ?? $k) . ((($def['kind'] ?? '') === 'number' && $unit !== '') ? ' (' . $unit . ')' : '');
    }
    if ($has_created_by) $heads[] = 'ثبت‌کننده';
    if ($p_sum) { $heads[] = 'جمع کل این شخص' . ($unit !== '' ? ' (' . $unit . ')' : ''); $heads[] = 'تعداد دفعات این شخص'; }

    $xrows = []; $sum = [];
    foreach ($st->fetchAll() as $r) {
        // حقوقی: نام شرکت در ستون «نام»
        $row = [$r['type'] === 'legal' ? $r['company_name'] : $r['first_name'], $r['type'] === 'legal' ? '' : $r['last_name']];
        foreach ($fields as $k => $def) {
            $v = $r[$k] ?? ''; $kind = $def['kind'] ?? 'text';
            if ($kind === 'date')        $row[] = to_jalali($v);                     // تاریخ شمسی به‌صورت متن 1405/01/01 (مرتب‌شدنی)
            elseif ($kind === 'number')  { $row[] = ($v === '' || $v === null) ? null : (int)$v; $sum[$k] = ($sum[$k] ?? 0) + (int)$v; }   // عدد واقعی
            else                         $row[] = $v;
        }
        if ($has_created_by) $row[] = who($r['created_by']);
        if ($p_sum) { $row[] = (int)$r['p_sum']; $row[] = (int)$r['p_cnt']; }
        $xrows[] = $row;
    }
    $totals = [];
    foreach ($num_cols as $k => $l) $totals[$heads[2 + array_search($k, array_keys($fields), true)]] = $sum[$k] ?? 0;

    log_action('خروجی اکسل', $title . ' - ' . count($xrows) . ' ردیف');
    xlsx_send(dl_name([$title, dl_today()]), $title, $heads, $xrows, ['total' => $totals]);
}

// ---------- شمارش، جمع و صفحه‌بندی ----------
$sums = '';
foreach ($num_cols as $k => $l) $sums .= ", COALESCE(SUM(d.`$k`), 0) AS s_$k";
$st = db()->prepare("SELECT COUNT(*) AS n $sums FROM `$table` d JOIN persons p ON p.id = d.person_id WHERE $where");
$st->execute($params);
$agg = $st->fetch();
$total = (int)$agg['n'];

$per = per_page();
$pages  = max(1, (int)ceil($total / $per));
$page   = min($pages, max(1, (int)($_GET['page'] ?? 1)));
$offset = ($page - 1) * $per;

$st = db()->prepare("SELECT d.*, p.type, p.first_name, p.last_name, p.company_name$agg_cols
    FROM `$table` d JOIN persons p ON p.id = d.person_id
    WHERE $where ORDER BY $order LIMIT $per OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();

// آدرس صفحه‌ها: جستجو، شرط‌ها و مرتب‌سازی حفظ می‌شوند
$url = function ($pg) use ($list_url) {
    return $list_url(['page' => $pg > 1 ? $pg : null]);
};

// عنوان ستون قابل مرتب‌سازی: کلیک اول صعودی، کلیک بعدی نزولی (به صفحه اول برمی‌گردد)
$sort_link = function ($key, $label) use ($list_url, $sort, $dir) {
    $next  = ($sort === $key && $dir === 'asc') ? 'desc' : 'asc';
    $arrow = $sort === $key ? ($dir === 'asc' ? ' ▲' : ' ▼') : '';
    return '<a href="' . e($list_url(['sort' => $key, 'dir' => $next, 'page' => null])) . '">' . e($label) . $arrow . '</a>';
};

// تعریف فیلدها برای جاوااسکریپت (نوع، گزینه‌ها، عملگرها)
$js_fields = [];
foreach ($all as $k => $d) {
    $js_fields[] = ['key' => $k, 'label' => $d['label'], 'group' => $d['group'], 'kind' => $d['kind'],
                    'options' => $d['options'] ? array_values(array_map('strval', $d['options'])) : null,
                    'ops' => list_ops($d['kind'])];
}
$prompt = list_ai_prompt($m);

// دکمه‌ی «+»: اولین صفحه‌ی ماژول که لیست نیست (مثل «افزودن ...»)؛ ماژول می‌تواند با list_add آدرس دلخواه بدهد
$add_url = '';
if (!empty($m['list_add'])) $add_url = (string)$m['list_add'];
else foreach (($m['pages'] ?? []) as $pk => $pg) { if (strpos((string)$pk, 'list') !== 0) { $add_url = 'module_page.php?m=' . $m['name'] . '&p=' . $pk; break; } }
$ai_ok = cn_assist_profile() !== '';
$tool_cols = ['person' => ['شخص', 1]];
foreach ($fields as $k => $def) $tool_cols['f_' . $k] = [$def['label'] ?? $k, 1];
if ($has_created_by) $tool_cols['by'] = ['ثبت‌کننده', 1];
if ($p_sum) { $tool_cols['psum'] = ['جمع کل شخص', 1]; $tool_cols['pcnt'] = ['دفعات', 1]; }
if (!empty($m['row_actions']) && is_callable($m['row_actions'])) $tool_cols['act'] = [$m['row_actions_title'] ?? 'عملیات', 1];

$page_title = $title;
require __DIR__ . '/inc/ui/header.php';
?>
<div class="head">
    <h2><?= e($title) ?> (<?= $total ?>)</h2>
    <span><?= list_tools(['export' => $list_url(['export' => 'xlsx', 'page' => null]), 'add' => $add_url]) ?></span>
</div>
<?php list_tools_panel('m_' . $m['name'], $tool_cols, ['person']); ?>

<?php if ($chip_field !== null): ?>
<!-- فیلتر دکمه‌ای: همه + یک دکمه برای هر گزینه -->
<div class="filters">
    <span class="muted">فیلتر:</span>
    <a class="chip <?= $chip === '__all__' ? 'on' : '' ?>" href="<?= e($list_url(['s' => '__all__', 'page' => null])) ?>">همه</a>
    <?php foreach ($chip_opts as $co): ?>
        <a class="chip <?= $chip === $co ? 'on' : '' ?>" href="<?= e($list_url(['s' => $co, 'page' => null])) ?>"><?= e($co) ?></a>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<form id="fj" method="get" action="module_list.php">
    <input type="hidden" name="m" value="<?= e($m['name']) ?>"><input type="hidden" name="all" value="1">
    <?php if ($chip_field !== null): ?><input type="hidden" name="s" value="<?= e($chip) ?>"><?php endif; ?>
    <?php if ($q_eff !== ''): ?><input type="hidden" name="q" value="<?= e($q_eff) ?>"><?php endif; ?>
    <?php if ($sort !== ''): ?><input type="hidden" name="sort" value="<?= e($sort) ?>"><input type="hidden" name="dir" value="<?= e($dir) ?>"><?php endif; ?>
</form>

<form method="get" action="module_list.php" id="ff">
    <input type="hidden" name="m" value="<?= e($m['name']) ?>"><input type="hidden" name="all" value="1">
    <?php if ($chip_field !== null): ?><input type="hidden" name="s" value="<?= e($chip) ?>"><?php endif; ?>
    <?php if ($sort !== ''): ?><input type="hidden" name="sort" value="<?= e($sort) ?>"><input type="hidden" name="dir" value="<?= e($dir) ?>"><?php endif; ?>
    <div class="searchbar">
        <input type="text" name="q" autocomplete="chrome-off" value="<?= e($q) ?>" placeholder="جستجوی ساده (حداقل ۳ کاراکتر): نام شخص و متن فیلدها...">
        <button class="btn">جستجو</button>
        <?php if ($has_filter || $q !== ''): ?><a class="light btn-clear" href="module_list.php?m=<?= e($m['name']) ?>&all=1<?= $chip_field !== null ? '&s=' . urlencode($chip) : '' ?>">پاک کردن همه</a><?php endif; ?>
    </div>
</form>
<?php if ($q_err): ?><p class="error"><?= e($q_err) ?></p><?php endif; ?>

<!-- یک کادر «فیلتر» با سه تب: معمولی ، هوشمند (JSON) ، چت‌بات -->
<?php $tab0 = $jerr ? 's' : 'n'; ?>
<div class="card ftabs" id="ftabs">
    <div class="ftab-bar" role="tablist">
        <button type="button" role="tab" data-tab="n" class="<?= $tab0 === 'n' ? 'on' : '' ?>">فیلتر<?= $conds ? ' (فعال)' : '' ?></button>
        <button type="button" role="tab" data-tab="s" class="<?= $tab0 === 's' ? 'on' : '' ?>">فیلتر هوشمند</button>
        <button type="button" role="tab" data-tab="c" class="<?= $tab0 === 'c' ? 'on' : '' ?>">فیلتر با چت‌بات</button>
    </div>

    <div class="ftab-pane" data-pane="n" <?= $tab0 === 'n' ? '' : 'hidden' ?>>
        <?php if ($ferr): ?><p class="error"><?= e($ferr) ?></p><?php endif; ?>
        <div id="conds"></div>
        <div class="cond-actions">
            <button type="button" class="light" id="add_cond">+ افزودن شرط</button>
            <button class="btn" form="ff">اعمال فیلتر</button>
        </div>
    </div>

    <div class="ftab-pane" data-pane="s" <?= $tab0 === 's' ? '' : 'hidden' ?>>
        <?php if ($jerr): ?><p class="error"><?= e($jerr) ?></p><?php endif; ?>
        <ol class="muted" style="margin:0 0 8px">
            <li>«کپی پرامت» را بزنید و در Claude یا هر مدل دیگر بچسبانید؛ بعد از «درخواست من:» خواسته‌تان را بنویسید.</li>
            <li>JSON جواب را اینجا بچسبانید و «اعمال JSON» را بزنید؛ شرط‌ها در تب «فیلتر» پر می‌شوند تا بتوانید اصلاحشان کنید.</li>
        </ol>
        <div class="ftab-foot" style="margin:0 0 8px">
            <button type="button" class="light" id="copy_prompt">کپی پرامت</button>
            <span class="ok" id="copy_ok" style="display:none">کپی شد</span>
        </div>
        <textarea name="fjson" form="fj" rows="3" style="width:100%;direction:ltr" placeholder='{"conditions":[{"field":"person.name","op":"has","value":"مهدی"}]}'><?= $jerr ? e($fjson) : '' ?></textarea>
        <div class="ftab-foot">
            <button class="btn" form="fj">اعمال JSON</button>
        </div>
    </div>

    <div class="ftab-pane" data-pane="c" <?= $tab0 === 'c' ? '' : 'hidden' ?>>
        <?php if (!$ai_ok): ?>
            <p class="muted">هوش مصنوعی هنوز تنظیم نشده است (تنظیمات ← اتصال‌دهنده ← هوش مصنوعی).</p>
        <?php else: ?>
            <p class="muted" style="margin:0 0 8px">خواسته‌تان را عادی بنویسید؛ چت‌بات آن را به شرط‌های فیلتر تبدیل و اعمال می‌کند. مثال: «کسانی که اسمشان مهدی است و بالای ۱۰ میلیون داده‌اند».</p>
            <textarea id="cf_text" rows="2" maxlength="600" style="width:100%" placeholder="چه مواردی را می‌خواهید؟"></textarea>
            <div class="ftab-foot">
                <button type="button" class="btn" id="cf_go">ساخت و اعمال فیلتر</button>
                <span class="muted" id="cf_msg"></span>
            </div>
        <?php endif; ?>
    </div>
</div>

<textarea id="prompt_text" hidden><?= e($prompt) ?></textarea>
<script>
(function () {
    var FIELDS = <?= json_encode($js_fields, JSON_UNESCAPED_UNICODE) ?>;
    var INIT = <?= json_encode($conds, JSON_UNESCAPED_UNICODE) ?>;
    var box = document.getElementById('conds'), n = 0;
    function byKey(k) { for (var i = 0; i < FIELDS.length; i++) if (FIELDS[i].key === k) return FIELDS[i]; return FIELDS[0]; }
    function el(tag, attrs) { var x = document.createElement(tag); for (var a in attrs) x.setAttribute(a, attrs[a]); return x; }

    function fillOps(sel, f, cur) {
        sel.innerHTML = '';
        for (var k in f.ops) { var o = el('option', {value: k}); o.textContent = f.ops[k]; if (k === cur) o.selected = true; sel.appendChild(o); }
    }
    function valueInput(f, i, val) {
        var x;
        if (f.kind === 'select' && f.options) {
            x = el('select', {name: 'c[' + i + '][v]'});
            f.options.forEach(function (op) { var o = el('option', {value: op}); o.textContent = op; if (op === val) o.selected = true; x.appendChild(o); });
            if (val && f.options.indexOf(val) < 0) { var o2 = el('option', {value: val}); o2.textContent = val; o2.selected = true; x.appendChild(o2); }
        } else {
            x = el('input', {type: 'text', name: 'c[' + i + '][v]', autocomplete: 'off'});
            if (f.kind === 'date') x.placeholder = '1405/01/01';
            if (f.kind === 'number') x.setAttribute('inputmode', 'numeric');
            x.value = val || '';
        }
        return x;
    }
    function addRow(c) {
        var i = n++, row = el('div', {'class': 'cond'});
        var fs = el('select', {name: 'c[' + i + '][f]'}), group = null, og = null;
        FIELDS.forEach(function (f) {
            if (f.group !== group) { og = el('optgroup', {label: f.group}); fs.appendChild(og); group = f.group; }
            var o = el('option', {value: f.key}); o.textContent = f.label; if (c && c.f === f.key) o.selected = true; og.appendChild(o);
        });
        var js = el('select', {name: 'c[' + i + '][j]', 'class': 'cond-j', title: 'ارتباط با شرط قبلی'});
        [['and', 'و'], ['or', 'یا']].forEach(function (x) { var o = el('option', {value: x[0]}); o.textContent = x[1]; if (c && c.j === x[0]) o.selected = true; js.appendChild(o); });
        var os = el('select', {name: 'c[' + i + '][o]'}), vs = el('span', {'class': 'cond-v'});
        var rm = el('button', {type: 'button', 'class': 'light', title: 'حذف شرط'}); rm.textContent = '✕';
        function refresh(keepOp, keepVal) {
            var f = byKey(fs.value);
            fillOps(os, f, keepOp);
            vs.innerHTML = '';
            if (os.value === 'empty' || os.value === 'nempty') return;
            vs.appendChild(valueInput(f, i, keepVal));
            bind();
        }
        fs.addEventListener('change', function () { refresh(null, ''); });
        os.addEventListener('change', function () { refresh(os.value, vs.firstChild ? vs.firstChild.value : ''); });
        rm.addEventListener('click', function () { box.removeChild(row); sync(); });
        row.appendChild(js); row.appendChild(fs); row.appendChild(os); row.appendChild(vs); row.appendChild(rm);
        box.appendChild(row);
        refresh(c ? c.o : null, c ? c.v : '');
        sync();
    }
    // «و/یا» برای شرط اول معنی ندارد: مخفی (ولی با مقدار پیش‌فرض «و»)
    function bind() { Array.prototype.forEach.call(box.querySelectorAll('select,input'), function (x) { x.setAttribute('form', 'ff'); }); }
    function sync() {
        bind();
        for (var k = 0; k < box.children.length; k++) {
            var j = box.children[k].querySelector('.cond-j');
            j.style.visibility = k === 0 ? 'hidden' : 'visible';
            if (k === 0) j.value = 'and';
        }
    }

    document.getElementById('add_cond').addEventListener('click', function () { addRow(null); });
    INIT.forEach(addRow);
    if (!INIT.length) addRow(null);

    // تب‌ها
    var tabs = document.querySelectorAll('#ftabs .ftab-bar button'), panes = document.querySelectorAll('#ftabs .ftab-pane');
    Array.prototype.forEach.call(tabs, function (b) { b.addEventListener('click', function () {
        Array.prototype.forEach.call(tabs, function (x) { x.classList.toggle('on', x === b); });
        Array.prototype.forEach.call(panes, function (p) { p.hidden = p.getAttribute('data-pane') !== b.getAttribute('data-tab'); });
    }); });
    // فیلتر با چت‌بات: درخواست فارسی ← JSON شرط‌ها ← اعمال با همان فرم JSON
    var go = document.getElementById('cf_go');
    if (go) go.addEventListener('click', function () {
        var t = document.getElementById('cf_text').value.trim(), msg = document.getElementById('cf_msg');
        if (!t) { msg.textContent = 'اول خواسته‌تان را بنویسید.'; return; }
        go.disabled = true; msg.textContent = 'در حال ساخت فیلتر…';
        var fd = new FormData(); fd.append('m', <?= json_encode($m['name']) ?>); fd.append('text', t);
        var x = new XMLHttpRequest(); x.open('POST', 'api/list_ai_filter.php'); x.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        x.onload = function () {
            var r = null; try { r = JSON.parse(x.responseText); } catch (e) {}
            if (r && r.ok) {
                var f = document.getElementById('fj'), ta = document.querySelector('textarea[name=fjson]'); ta.value = r.json; f.submit();   // همان فیلد فرم JSON (تکراری نشود)
            } else { go.disabled = false; msg.textContent = (r && r.error) || 'ساخت فیلتر ناموفق بود.'; }
        };
        x.onerror = function () { go.disabled = false; msg.textContent = 'ارتباط با سرور قطع شد.'; };
        x.send(fd);
    });

    // کپی پرامت در کلیپ‌بورد
    document.getElementById('copy_prompt').addEventListener('click', function () {
        var text = document.getElementById('prompt_text').value;
        function done() { var ok = document.getElementById('copy_ok'); ok.style.display = 'inline-block'; setTimeout(function () { ok.style.display = 'none'; }, 2000); }
        function fallback() {
            var t = document.createElement('textarea'); t.value = text; document.body.appendChild(t); t.select();
            try { document.execCommand('copy'); done(); } catch (e) { alert('کپی نشد؛ پرامت را دستی کپی کنید.'); }
            document.body.removeChild(t);
        }
        if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(text).then(done, fallback); else fallback();
    });
})();
</script>

<?php if ($p_sum): ?>
<div class="filters" style="margin:0 0 8px">
    <span class="muted">مرتب‌سازی سریع:</span>
    <?php foreach ([
        ['', '', 'پیش‌فرض (تاریخ)', ''],
        [$first_num, 'desc', 'مبلغ ↓ (بیشترین)', 'هر ردیف جدا، از بیشترین مبلغ'], [$first_num, 'asc', 'مبلغ ↑ (کمترین)', ''],
        ['psum', 'desc', 'جمع هر شخص ↓', 'شخص‌محور: رکوردهای هر شخص کنار هم، شخصی که جمع کل بیشتری دارد اول'], ['psum', 'asc', 'جمع هر شخص ↑', ''],
        ['pcnt', 'desc', 'تعداد دفعات ↓', 'شخصی که بیشتر کمک کرده اول'],
    ] as $ch): $on = ($sort === $ch[0] && ($ch[0] === '' || $dir === $ch[1])); ?>
        <a class="chip <?= $on ? 'on' : '' ?>" title="<?= e($ch[3]) ?>" href="<?= e($list_url($ch[0] === '' ? ['sort' => null, 'dir' => null, 'page' => null] : ['sort' => $ch[0], 'dir' => $ch[1], 'page' => null])) ?>"><?= e($ch[2]) ?></a>
    <?php endforeach; ?>
</div>
<?php endif; ?>
<div class="wrap">
    <table>
        <tr>
            <!-- ستون شخص: مرتب‌سازی بر اساس نام یا نام خانوادگی -->
            <th data-col="person">شخص (<?= $sort_link('first', 'نام') ?> | <?= $sort_link('last', 'نام خانوادگی') ?>)</th>
            <?php foreach ($fields as $k => $def): $lbl = ($def['label'] ?? $k) . ((($def['kind'] ?? '') === 'number' && $unit !== '') ? ' (' . $unit . ')' : ''); ?>
                <th data-col="f_<?= e($k) ?>"><?= isset($sorts[$k]) ? $sort_link($k, $lbl) : e($lbl) ?></th>
            <?php endforeach; ?>
            <?php if ($has_created_by): ?><th data-col="by">ثبت‌کننده</th><?php endif; ?>
            <?php if ($p_sum): ?><th data-col="psum"><?= $sort_link('psum', 'جمع کل شخص' . ($unit !== '' ? ' (' . $unit . ')' : '')) ?></th><th data-col="pcnt"><?= $sort_link('pcnt', 'دفعات') ?></th><?php endif; ?>
            <?php if (!empty($m['row_actions']) && is_callable($m['row_actions'])): ?><th data-col="act"><?= e($m['row_actions_title'] ?? 'عملیات') ?></th><?php endif; ?>
        </tr>
        <?php foreach ($rows as $r): ?>
        <tr>
            <!-- کلیک روی شخص: پرونده او با بخش همین ماژول باز -->
            <td data-col="person"><a href="person.php?id=<?= (int)$r['person_id'] ?>#mod-<?= e($m['name']) ?>"><?= e(person_name($r)) ?></a></td>
            <?php foreach ($fields as $k => $def): $v = $r[$k] ?? ''; $kind = $def['kind'] ?? 'text'; ?>
                <td data-col="f_<?= e($k) ?>"<?= $kind === 'date' ? ' style="white-space:nowrap"' : '' ?>><?php
                    if ($kind === 'select' && !empty($def['inline'])) echo mc_inline_select($m, $k, $def, $r);
                    elseif ($kind === 'date')      echo e(to_jalali($v));
                    elseif ($kind === 'number')    echo $v === '' || $v === null ? '' : number_format((int)$v);
                    elseif ($kind === 'textarea')  echo nl2br(e($v));
                    else                           echo e($v);
                ?></td>
            <?php endforeach; ?>
            <?php if ($has_created_by): ?><td data-col="by"><?= e(who($r['created_by'])) ?></td><?php endif; ?>
            <?php if ($p_sum): ?><td data-col="psum"><b><?= number_format((int)$r['p_sum']) ?></b></td><td data-col="pcnt"><?= (int)$r['p_cnt'] ?></td><?php endif; ?>
            <?php if (!empty($m['row_actions']) && is_callable($m['row_actions'])): ?><td data-col="act" style="white-space:nowrap"><?= ($m['row_actions'])($r) ?></td><?php endif; ?>
        </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="<?= count($fields) + 2 + ($has_created_by ? 1 : 0) + ($p_sum ? 2 : 0) ?>"><?= $has_filter ? 'موردی پیدا نشد.' : 'هنوز موردی ثبت نشده است.' ?></td></tr><?php endif; ?>
    </table>
</div>
<?php foreach ($num_cols as $k => $l): ?>
    <p><b>جمع «<?= e($l) ?>»<?= $has_filter ? ' (نتایج فیلتر)' : '' ?>: <?= number_format((int)$agg["s_$k"]) ?><?= $unit !== '' ? ' ' . e($unit) : '' ?></b></p>
<?php endforeach; ?>

<?php if ($pages > 1): ?>
<div class="pager">
    <?php if ($page > 1): ?><a href="<?= e($url($page - 1)) ?>">« قبلی</a><?php endif; ?>
    <?php for ($i = max(1, $page - 2); $i <= min($pages, $page + 2); $i++): ?>
        <?php if ($i == $page): ?><span class="cur"><?= $i ?></span><?php else: ?><a href="<?= e($url($i)) ?>"><?= $i ?></a><?php endif; ?>
    <?php endfor; ?>
    <?php if ($page < $pages): ?><a href="<?= e($url($page + 1)) ?>">بعدی »</a><?php endif; ?>
</div>
<?php endif; ?>
<?php require __DIR__ . '/inc/ui/footer.php';
