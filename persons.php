<?php
/**
 * اشخاص: لیست اشخاص با جستجو در تمام فیلدها، فیلتر دستی/هوشمند/چت‌بات، صفحه‌بندی، فیلتر نوع و ماژول
 *   persons.php              همه
 *   persons.php?type=real    فقط حقیقی
 *   persons.php?type=legal   فقط حقوقی
 * (صفحه اصلی با آمار و لاگ‌ها: dashboard.php)
 */
require_once __DIR__ . '/inc/core/functions.php';
require_once __DIR__ . '/inc/ui/module_list.php';
require_login();

// ---------- گزینه‌های صفحه (مثل وردپرس): تعداد رکورد هر صفحه برای خود کاربر ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'screen_opts') {
    $n = (int)fa_to_en($_POST['per_page'] ?? '');
    if ($n >= 5 && $n <= 200) save_setting('user.' . me_id() . '.per_page', (string)$n);
    elseif (trim((string)($_POST['per_page'] ?? '')) === '') save_setting('user.' . me_id() . '.per_page', '');
    header('Location: ' . (preg_match('/^persons\.php[?\w=&%.\-\[\]]*$/', (string)($_POST['back'] ?? '')) ? $_POST['back'] : 'persons.php'));
    exit;
}

// فیلتر نوع شخص (از زیرمنوی «اشخاص»)
$type = $_GET['type'] ?? '';
if (!in_array($type, ['real', 'legal'], true)) $type = '';
$type_title = ['' => 'همه', 'real' => 'حقیقی', 'legal' => 'حقوقی'][$type];

// ---------- فیلتر ماژول: فقط اشخاصی که در آن ماژول رکورد دارند ----------
$mods = [];
foreach (modules() as $name => $m) {
    if (!empty($m['table']) && preg_match('/^\w+$/', $m['table'])) {
        $mods[$name] = $m;
    }
}
$mod = $_GET['m'] ?? '';
if (!isset($mods[$mod])) {
    $mod = '';
}

// ---------- فیلتر دسته‌بندی (?cat=نام یا ?cat=__none__ برای «بدون دسته‌بندی») ----------
$cat_opts = person_categories();
foreach (db()->query("SELECT DISTINCT category FROM persons WHERE category IS NOT NULL AND category <> ''")->fetchAll(PDO::FETCH_COLUMN) as $raw_c) {
    foreach (cats_parse($raw_c) as $c) $cat_opts[$c] = $c;
}
$cat = (string)($_GET['cat'] ?? '');
if ($cat !== '__none__' && !isset($cat_opts[$cat])) {
    $cat = '';
}

// ---------- فیلتر چندشرطی / هوشمند JSON / چت‌بات (فیلتر روی همه‌ی فیلدها و سن) ----------
$pm = persons_virtual_module();
$all_fields = list_fields($pm);
$raw = is_array($_GET['c'] ?? null) ? array_values($_GET['c']) : [];
$ferr = '';
$fjson = trim((string)($_GET['fjson'] ?? ''));
$jerr = '';
if ($fjson !== '') {
    $parsed = list_parse_json($fjson);
    if ($parsed === null) {
        $jerr = 'JSON معتبر نیست. خروجی مدل را کامل و بدون تغییر بچسبانید.';
    } else {
        $raw = $parsed;
    }
}
list($fsql, $fparams, $conds, $ferr) = list_build_filter($pm, $raw);

// ---------- جستجو در تمام فیلدها (نام، شرکت، کد ملی، شماره، بیوگرافی، توضیحات، آدرس، دسته‌بندی و...) ----------
$q     = trim($_GET['q'] ?? '');
$q_err = ($q !== '' && mb_strlen(normalize_fa($q), 'UTF-8') < 3) ? 'برای جستجو حداقل ۳ کاراکتر وارد کنید.' : '';
$q_eff = $q_err === '' ? $q : '';
$s = person_search($q_eff, $mod !== '' ? $mods[$mod] : null);
if ($type !== '') {
    $s['where'] .= ' AND p.type = :ptype';
    $s['params']['ptype'] = $type;
}
if ($cat === '__none__') {
    $s['where'] .= " AND (p.category IS NULL OR p.category = '')";
} elseif ($cat !== '') {
    $s['where'] .= ' AND p.category LIKE :pcat';
    $s['params']['pcat'] = cats_like($cat);
}
if ($mod !== '') {
    $s['where'] .= " AND EXISTS (SELECT 1 FROM `{$mods[$mod]['table']}` WHERE person_id = p.id)";
}
if ($fsql !== '') {
    $s['where'] .= " AND ($fsql)";
    $s['params'] += $fparams;
}

// ---------- فیلتر ستون‌های تکمیلی (سازگاری با لینک‌های قدیمی چت‌بات یا آدرس مستقیم) ----------
$fcols_map = ['father_name' => 'نام پدر', 'address' => 'آدرس', 'bio' => 'بیوگرافی', 'notes' => 'یادداشت داخلی', 'national_code' => 'کد/شناسه ملی', 'loan_referrer' => 'معرف امانی'];
$fcol = (string)($_GET['fcol'] ?? '');
$fval = trim((string)($_GET['fval'] ?? ''));
if (!isset($fcols_map[$fcol]) || $fval === '') { $fcol = ''; $fval = ''; }
if ($fcol !== '') {
    if ($fcol === 'national_code') {
        $s['where'] .= " AND p.national_code LIKE :fval";
        $s['params']['fval'] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], fa_to_en($fval)) . '%';
    } else {
        $s['where'] .= " AND REPLACE(REPLACE(COALESCE(p.`$fcol`, ''), 'ي', 'ی'), 'ك', 'ک') LIKE :fval";
        $s['params']['fval'] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], strtr($fval, ['ي' => 'ی', 'ك' => 'ک'])) . '%';
    }
}
$b_from = trim(fa_to_en((string)($_GET['b_from'] ?? '')));
$b_to   = trim(fa_to_en((string)($_GET['b_to'] ?? '')));
$bg_from = $b_from !== '' ? parse_jalali($b_from) : false;
$bg_to   = $b_to   !== '' ? parse_jalali($b_to)   : false;
if ($bg_from !== false) { $s['where'] .= ' AND p.birth_date >= :bfrom'; $s['params']['bfrom'] = $bg_from; } else $b_from = '';
if ($bg_to   !== false) { $s['where'] .= ' AND p.birth_date <= :bto';   $s['params']['bto']   = $bg_to;   } else $b_to = '';

// ---------- مرتب‌سازی با کلیک روی عنوان ستون ----------
$sorts = [
    'id'    => 'p.id',
    'first' => "COALESCE(NULLIF(p.first_name, ''), p.company_name)",
    'last'  => 'p.last_name',
];
$sort = $_GET['sort'] ?? '';
if (!isset($sorts[$sort])) $sort = '';
$dir = ($_GET['dir'] ?? '') === 'desc' ? 'desc' : 'asc';
if ($sort !== '') {
    $s['order'] = $sorts[$sort] . ' ' . $dir . ', p.id DESC';
    $s['order_params'] = [];
}

// ---------- صفحه‌بندی ----------
$per = per_page();

$stmt = db()->prepare("SELECT COUNT(*) FROM persons p WHERE {$s['where']}");
$stmt->execute($s['params']);
$total = (int)$stmt->fetchColumn();

$pages  = max(1, (int)ceil($total / $per));
$page   = min($pages, max(1, (int)($_GET['page'] ?? 1)));
$offset = ($page - 1) * $per;

$stmt = db()->prepare("SELECT p.*,
        (SELECT GROUP_CONCAT(number SEPARATOR '، ') FROM person_phones WHERE person_id = p.id) AS phones
    FROM persons p WHERE {$s['where']}
    ORDER BY {$s['order']} LIMIT $per OFFSET $offset");
$stmt->execute($s['params'] + $s['order_params']);
$persons = $stmt->fetchAll();

// تعداد رکورد هر ماژول برای اشخاص همین صفحه
$counts = [];
if ($persons) {
    $ids = implode(',', array_map('intval', array_column($persons, 'id')));
    foreach ($mods as $name => $m) {
        $rows = db()->query("SELECT person_id, COUNT(*) AS c FROM `{$m['table']}`
                             WHERE person_id IN ($ids) GROUP BY person_id")->fetchAll();
        foreach ($rows as $r) {
            $counts[$name][$r['person_id']] = (int)$r['c'];
        }
    }
}

// ساخت آدرس صفحه (جستجو، شرط‌ها، فیلتر ماژول و مرتب‌سازی حفظ می‌شوند)
function page_url($page, $q, $mod = '', $by = null, $to = null)
{
    global $sort, $dir, $type, $cat, $conds, $fcol, $fval, $b_from, $b_to;
    $by = $by ?? $sort;
    $to = $to ?? $dir;
    $args = [];
    if ($type !== '') $args['type'] = $type;
    if ($mod !== '')  $args['m'] = $mod;
    if ($cat !== '')  $args['cat'] = $cat;
    if ($q !== '')    $args['q'] = $q;
    if ($conds)       $args['c'] = $conds;
    if ($fcol !== '' && $fval !== '') { $args['fcol'] = $fcol; $args['fval'] = $fval; }
    if ($b_from !== '') $args['b_from'] = $b_from;
    if ($b_to !== '')   $args['b_to']   = $b_to;
    if ($by !== '')   { $args['sort'] = $by; $args['dir'] = $to; }
    if ($page > 1)    $args['page'] = $page;
    return 'persons.php' . ($args ? '?' . http_build_query($args) : '');
}

function sort_th($key, $title)
{
    global $sort, $dir, $q_eff, $mod;
    $next  = ($sort === $key && $dir === 'asc') ? 'desc' : 'asc';
    $arrow = $sort === $key ? ($dir === 'asc' ? ' ▲' : ' ▼') : '';
    return '<th><a href="' . e(page_url(1, $q_eff, $mod, $key, $next)) . '">' . e($title) . $arrow . '</a></th>';
}

$saved_person = null;
if (!empty($_GET['saved_id'])) {
    $sp = db()->prepare("SELECT id, type, first_name, last_name, company_name FROM persons WHERE id = ?");
    $sp->execute([(int)$_GET['saved_id']]);
    $saved_person = $sp->fetch() ?: null;
}

// تعریف فیلدهای فیلتر برای جاوااسکریپت
$js_fields = [];
foreach ($all_fields as $k => $d) {
    $js_fields[] = [
        'key'     => $k,
        'label'   => $d['label'],
        'group'   => $d['group'],
        'kind'    => $d['kind'],
        'options' => $d['options'] ? array_values(array_map('strval', $d['options'])) : null,
        'ops'     => list_ops($d['kind']),
    ];
}
$prompt = list_ai_prompt($pm);
$ai_ok = cn_assist_profile() !== '';
$has_any_filter = ($q !== '' || $conds || $fcol !== '' || $b_from !== '' || $b_to !== '' || $cat !== '' || $mod !== '');

$export_args = array_filter([
    'type' => $type,
    'q'    => $q_eff,
    'm'    => $mod,
    'cat'  => ($cat !== '' && $cat !== '__none__') ? [$cat] : ($cat === '__none__' ? ['__none__'] : null),
    'c'    => $conds ?: null,
]);

$page_title = 'اشخاص — ' . $type_title;
require __DIR__ . '/inc/ui/header.php';
require_once INC_DIR . '/ui/person_picker.php';
?>

<?php module_hook('dashboard'); ?>
<div class="head">
    <h2>اشخاص <?= $type !== '' ? e($type_title) . ' ' : '' ?>(<?= $total ?>)</h2>
    <span>
        <a class="btn ibtn gray" title="درون‌ریزی و برون‌بری (اکسل)" aria-label="درون‌ریزی و برون‌بری" href="persons_io.php?t=export&<?= e(http_build_query($export_args)) ?>">⇅</a>
        <button type="button" class="light ibtn" id="so_btn" title="گزینه‌های صفحه (ستون‌ها و تعداد رکورد)" aria-label="گزینه‌های صفحه">⚙</button>
        <button type="button" class="btn ibtn plus" id="pq_list-open" title="افزودن سریع شخص" aria-label="افزودن سریع شخص">+</button>
    </span>
</div>
<?php if ($saved_person): ?>
    <p class="ok">پرونده «<?= e(person_name($saved_person)) ?>» با موفقیت ثبت شد. <a href="person.php?id=<?= (int)$saved_person['id'] ?>">مشاهده پرونده ←</a></p>
<?php endif; ?>

<form id="fj" method="get" action="persons.php">
    <?php if ($type !== ''): ?><input type="hidden" name="type" value="<?= e($type) ?>"><?php endif; ?>
    <?php if ($mod !== ''): ?><input type="hidden" name="m" value="<?= e($mod) ?>"><?php endif; ?>
    <?php if ($cat !== ''): ?><input type="hidden" name="cat" value="<?= e($cat) ?>"><?php endif; ?>
    <?php if ($q_eff !== ''): ?><input type="hidden" name="q" value="<?= e($q_eff) ?>"><?php endif; ?>
    <?php if ($sort !== ''): ?><input type="hidden" name="sort" value="<?= e($sort) ?>"><input type="hidden" name="dir" value="<?= e($dir) ?>"><?php endif; ?>
</form>

<!-- جستجو در تمام فیلدهای شخص -->
<form method="get" action="persons.php" class="searchbar" id="ff">
    <input type="text" name="q" autocomplete="chrome-off" value="<?= e($q) ?>" placeholder="جستجو (حداقل ۳ کاراکتر): نام، شغل، بیوگرافی، توضیحات، آدرس، کد ملی یا شماره...">
    <?php if ($cat_opts): ?>
    <select name="cat" onchange="this.form.submit()" title="دسته‌بندی">
        <option value="">همه دسته‌بندی‌ها</option>
        <option value="__none__" <?= $cat === '__none__' ? 'selected' : '' ?>>بدون دسته‌بندی</option>
        <?php foreach ($cat_opts as $cv => $cl): ?>
            <option value="<?= e($cv) ?>" <?= (string)$cv === $cat ? 'selected' : '' ?>><?= e($cl) ?></option>
        <?php endforeach; ?>
    </select>
    <?php endif; ?>
    <button class="btn">جستجو</button>
    <?php if ($type !== ''): ?><input type="hidden" name="type" value="<?= e($type) ?>"><?php endif; ?>
    <?php if ($mod !== ''): ?><input type="hidden" name="m" value="<?= e($mod) ?>"><?php endif; ?>
    <?php if ($fcol !== '' && $fval !== ''): ?><input type="hidden" name="fcol" value="<?= e($fcol) ?>"><input type="hidden" name="fval" value="<?= e($fval) ?>"><?php endif; ?>
    <?php if ($b_from !== ''): ?><input type="hidden" name="b_from" value="<?= e($b_from) ?>"><?php endif; ?>
    <?php if ($b_to !== ''): ?><input type="hidden" name="b_to" value="<?= e($b_to) ?>"><?php endif; ?>
    <?php if ($sort !== ''): ?><input type="hidden" name="sort" value="<?= e($sort) ?>"><input type="hidden" name="dir" value="<?= e($dir) ?>"><?php endif; ?>
    <?php if ($has_any_filter): ?><a class="light btn-clear" href="<?= e('persons.php' . ($type !== '' ? '?type=' . urlencode($type) : '')) ?>">پاک کردن همه</a><?php endif; ?>
</form>
<?php if ($q_err): ?><div class="search-err"><?= e($q_err) ?></div><?php endif; ?>

<!-- یک کادر «فیلتر» با سه تب: فیلتر دستی (همه فیلدها و سن) ، فیلتر هوشمند (JSON) ، فیلتر با چت‌بات -->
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
            <li>«کپی پرامت» را بزنید و در مدل دلخواهتان بچسبانید؛ بعد از «درخواست من:» خواسته‌تان را بنویسید (مثلا: «افراد جوشکار بالای ۳۰ سال»).</li>
            <li>JSON جواب را اینجا بچسبانید و «اعمال JSON» را بزنید؛ شرط‌ها در تب «فیلتر» پر می‌شوند تا بتوانید اصلاحشان کنید.</li>
        </ol>
        <div class="ftab-foot" style="margin:0 0 8px">
            <button type="button" class="light" id="copy_prompt">کپی پرامت</button>
            <span class="ok" id="copy_ok" style="display:none">کپی شد</span>
        </div>
        <textarea name="fjson" form="fj" rows="3" style="width:100%;direction:ltr" placeholder='{"conditions":[{"field":"person.any","op":"has","value":"جوشکار"},{"field":"person.age","op":"gt","value":"30","join":"and"}]}'><?= $jerr ? e($fjson) : '' ?></textarea>
        <div class="ftab-foot">
            <button class="btn" form="fj">اعمال JSON</button>
        </div>
    </div>

    <div class="ftab-pane" data-pane="c" <?= $tab0 === 'c' ? '' : 'hidden' ?>>
        <?php if (!$ai_ok): ?>
            <p class="muted">هوش مصنوعی هنوز تنظیم نشده است (تنظیمات ← اتصال‌دهنده ← هوش مصنوعی).</p>
        <?php else: ?>
            <p class="muted" style="margin:0 0 8px">خواسته‌تان را به فارسی بنویسید؛ چت‌بات در تمام فیلدها (بیوگرافی، توضیحات، آدرس، سن، دسته‌بندی، شماره و...) فیلتر را می‌سازد و اعمال می‌کند. مثال: «افراد جوشکار بالای ۳۰ سال» یا «کسانی که در توضیحاتشان بیمار خاص ثبت شده».</p>
            <textarea id="cf_text" rows="2" maxlength="600" style="width:100%" placeholder="چه اشخاصی را پیدا کنم؟ (مثلا: افراد جوشکار بالای ۳۰ سال)"></textarea>
            <div class="ftab-foot">
                <button type="button" class="btn" id="cf_go">ساخت و اعمال فیلتر</button>
                <span class="muted" id="cf_msg"></span>
            </div>
        <?php endif; ?>
    </div>
</div>
<textarea id="prompt_text" hidden><?= e($prompt) ?></textarea>

<?php if ($fcol !== '' || $b_from !== '' || $b_to !== ''): ?>
    <div class="filters" style="margin-top:-6px">
        <span class="muted">فیلتر فعال:</span>
        <?php if ($fcol !== ''): ?><span class="chip on"><?= e($fcols_map[$fcol]) ?> شامل «<?= e($fval) ?>»</span><?php endif; ?>
        <?php if ($b_from !== '' || $b_to !== ''): ?><span class="chip on">تولد<?= $b_from !== '' ? ' از ' . e($b_from) : '' ?><?= $b_to !== '' ? ' تا ' . e($b_to) : '' ?></span><?php endif; ?>
    </div>
<?php endif; ?>

<!-- فیلتر حالت: عمومی (همه) یا فقط اشخاصی که در یک ماژول رکورد دارند -->
<?php if ($mods): ?>
<div class="filters">
    <span class="muted">فیلتر ماژول:</span>
    <a class="chip <?= $mod === '' ? 'on' : '' ?>" href="<?= page_url(1, $q_eff) ?>">عمومی</a>
    <?php foreach ($mods as $name => $m): ?>
        <a class="chip <?= $mod === $name ? 'on' : '' ?>" href="<?= page_url(1, $q_eff, $name) ?>"><?= e($m['short'] ?? $m['title'] ?? $name) ?></a>
    <?php endforeach; ?>
</div>
<?php endif; ?>
<?php if ($q_eff !== '' || $conds): ?>
    <p class="muted"><?= number_format($total) ?> نتیجه<?= $q_eff !== '' ? ' برای «' . e($q_eff) . '»' : '' ?><?= $conds ? ' (با ' . count($conds) . ' شرط فیلتر)' : '' ?></p>
<?php endif; ?>

<?php
$PC = [
    'id'       => ['#', 1],
    'type'     => ['نوع', 1],
    'first'    => ['نام', 1],
    'last'     => ['نام خانوادگی', 1],
    'father'   => ['نام پدر', 0],
    'national' => ['کد/شناسه ملی', 1],
    'category' => ['دسته‌بندی', 1],
    'phones'   => ['شماره‌ها', 1],
    'birth'    => ['تاریخ تولد', 0],
    'age'      => ['سن', 0],
    'address'  => ['آدرس', 0],
    'bio'      => ['بیوگرافی', 0],
    'notes'    => ['توضیحات', 0],
    'created'  => ['تاریخ ایجاد', 0],
    'creator'  => ['ثبت‌کننده', 0],
];
if ($mods) $PC['mods'] = ['پرونده‌ها', 1];
$th = function ($k) use ($PC) {
    $sortable = ['id' => 'id', 'first' => 'first', 'last' => 'last'];
    $h = isset($sortable[$k]) ? sort_th($sortable[$k], $PC[$k][0]) : '<th>' . e($PC[$k][0]) . '</th>';
    return preg_replace('/^<th/', '<th data-col="' . $k . '"', $h);
};
?>
<!-- گزینه‌های صفحه: انتخاب ستون‌ها (ذخیره در مرورگر) و تعداد رکورد هر صفحه -->
<div class="card" id="so_panel" style="display:none">
    <h4 style="margin-top:0">ستون‌های نمایش‌داده‌شده <span class="hint">(در همین مرورگر ذخیره می‌شود)</span></h4>
    <div class="chkgrp">
        <?php foreach ($PC as $k => $c): ?>
            <label><input type="checkbox" class="so_col" value="<?= e($k) ?>" data-def="<?= (int)$c[1] ?>" <?= $k === 'first' ? 'checked disabled' : '' ?>> <?= e($c[0]) ?></label>
        <?php endforeach; ?>
    </div>
    <form method="post" class="inline-setting-bar">
        <input type="hidden" name="action" value="screen_opts">
        <input type="hidden" name="back" value="<?= e(ltrim(basename($_SERVER['REQUEST_URI']), '/')) ?>">
        <label>تعداد رکورد در هر صفحه (5 تا 200):</label>
        <input type="text" name="per_page" value="<?= (int)(setting('user.' . me_id() . '.per_page', 0) ?: '') ?>" placeholder="<?= (int)setting('per_page', PER_PAGE) ?>" inputmode="numeric">
        <button class="btn">ذخیره</button>
        <span class="hint">خالی = مقدار عمومی. این عدد در همه‌ی لیست‌ها فقط برای شما اعمال می‌شود.</span>
    </form>
</div>
<script>
(function () {
    var KEY = 'crm_pcols_<?= (int)me_id() ?>', cbs = document.querySelectorAll('.so_col'), st = document.createElement('style');
    document.head.appendChild(st);
    function load() {
        try { var v = JSON.parse(localStorage.getItem(KEY) || 'null'); if (Array.isArray(v)) return v; } catch (e) {}
        var d = []; Array.prototype.forEach.call(cbs, function (c) { if (c.getAttribute('data-def') === '1') d.push(c.value); }); return d;
    }
    function apply(show) {
        var css = ''; Array.prototype.forEach.call(cbs, function (c) { if (c.value !== 'first' && show.indexOf(c.value) < 0) css += '[data-col="' + c.value + '"]{display:none}'; });
        st.textContent = css;
    }
    var cur = load(); apply(cur);
    Array.prototype.forEach.call(cbs, function (c) { if (c.value !== 'first') c.checked = cur.indexOf(c.value) > -1; });
    Array.prototype.forEach.call(cbs, function (c) { c.addEventListener('change', function () {
        var s = []; Array.prototype.forEach.call(cbs, function (x) { if (x.checked) s.push(x.value); });
        try { localStorage.setItem(KEY, JSON.stringify(s)); } catch (e) {} apply(s); }); });
    document.getElementById('so_btn').addEventListener('click', function () { var p = document.getElementById('so_panel'); p.style.display = p.style.display === 'none' ? '' : 'none'; });
})();

// ---------- اسکریپت فیلتر ۳تبه اشخاص (دستی / هوشمند JSON / چت‌بات) ----------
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
            if (f.key === 'person.any') x.placeholder = 'کلمه کلیدی (مثلا: جوشکار، بیمار...)';
            if (f.key === 'person.age') x.placeholder = 'سن به سال (مثلا: 30)';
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

    var tabs = document.querySelectorAll('#ftabs .ftab-bar button'), panes = document.querySelectorAll('#ftabs .ftab-pane');
    Array.prototype.forEach.call(tabs, function (b) { b.addEventListener('click', function () {
        Array.prototype.forEach.call(tabs, function (x) { x.classList.toggle('on', x === b); });
        Array.prototype.forEach.call(panes, function (p) { p.hidden = p.getAttribute('data-pane') !== b.getAttribute('data-tab'); });
    }); });

    var go = document.getElementById('cf_go');
    if (go) go.addEventListener('click', function () {
        var t = document.getElementById('cf_text').value.trim(), msg = document.getElementById('cf_msg');
        if (!t) { msg.textContent = 'اول خواسته‌تان را بنویسید.'; return; }
        go.disabled = true; msg.textContent = 'در حال ساخت فیلتر…';
        var fd = new FormData(); fd.append('m', '__persons__'); fd.append('text', t);
        var x = new XMLHttpRequest(); x.open('POST', 'api/list_ai_filter.php'); x.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        x.onload = function () {
            var r = null; try { r = JSON.parse(x.responseText); } catch (e) {}
            if (r && r.ok) {
                var f = document.getElementById('fj'), ta = document.querySelector('textarea[name=fjson]');
                ta.value = r.json; f.submit();
            } else { go.disabled = false; msg.textContent = (r && r.error) || 'ساخت فیلتر ناموفق بود.'; }
        };
        x.onerror = function () { go.disabled = false; msg.textContent = 'ارتباط با سرور قطع شد.'; };
        x.send(fd);
    });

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

<div class="wrap">
    <table>
        <tr>
            <?php foreach (array_keys($PC) as $k) echo $th($k); ?>
        </tr>
        <?php foreach ($persons as $p):
            $age_txt = '';
            if (!empty($p['birth_date']) && $p['birth_date'] <= date('Y-m-d')) {
                try {
                    $age_txt = (string)(new DateTimeImmutable((string)$p['birth_date']))->diff(new DateTimeImmutable('today'))->y . ' سال';
                } catch (Throwable $ex) {}
            }
        ?>
        <tr>
            <td data-col="id"><?= $p['id'] ?></td>
            <td data-col="type"><?= $p['type'] === 'real' ? 'حقیقی' : 'حقوقی' ?></td>
            <td data-col="first"><a href="person.php?id=<?= $p['id'] ?>"><?= e($p['type'] === 'legal' ? $p['company_name'] : $p['first_name']) ?></a></td>
            <td data-col="last"><?= e($p['last_name']) ?></td>
            <td data-col="father"><?= e($p['father_name']) ?></td>
            <td data-col="national"><?= e($p['national_code']) ?></td>
            <td data-col="category"><?= e(cats_text($p['category'])) ?></td>
            <td data-col="phones"><?= e($p['phones']) ?></td>
            <td data-col="birth"><?= $p['birth_date'] ? e(to_jalali($p['birth_date'])) : '' ?></td>
            <td data-col="age"><?= e($age_txt) ?></td>
            <td data-col="address"><?= e($p['address']) ?></td>
            <td data-col="bio"><?= e(mb_strimwidth(preg_replace('/\s+/u', ' ', (string)($p['bio'] ?? '')), 0, 90, '…', 'UTF-8')) ?></td>
            <td data-col="notes"><?= e(mb_strimwidth(preg_replace('/\s+/u', ' ', (string)($p['notes'] ?? '')), 0, 90, '…', 'UTF-8')) ?></td>
            <td data-col="created"><?= e(to_jalali(substr((string)$p['created_at'], 0, 10))) ?></td>
            <td data-col="creator"><?= $p['created_by'] ? e(who($p['created_by'])) : '' ?></td>
            <?php if ($mods): ?>
            <td class="mods" data-col="mods">
                <?php foreach ($mods as $name => $m): ?>
                    <?php if (!empty($counts[$name][$p['id']])): ?>
                        <a href="person.php?id=<?= $p['id'] ?>#mod-<?= e($name) ?>"><?= e($m['short'] ?? $name) ?> <?= $counts[$name][$p['id']] ?> <?= e($m['count_word'] ?? 'مورد') ?></a>
                    <?php endif; ?>
                <?php endforeach; ?>
            </td>
            <?php endif; ?>
        </tr>
        <?php endforeach; ?>

        <?php if (!$persons): ?>
        <tr><td colspan="<?= count($PC) ?>"><?= ($q_eff !== '' || $mod !== '' || $type !== '' || $cat !== '' || $conds || $fcol !== '' || $b_from !== '' || $b_to !== '') ? 'موردی پیدا نشد.' : 'هنوز پرونده‌ای ثبت نشده است.' ?></td></tr>
        <?php endif; ?>
    </table>
</div>

<!-- صفحه‌بندی -->
<?php if ($pages > 1): ?>
<div class="pager">
    <?php if ($page > 1): ?><a href="<?= page_url($page - 1, $q_eff, $mod) ?>">« قبلی</a><?php endif; ?>

    <?php if ($page > 3): ?><a href="<?= page_url(1, $q_eff, $mod) ?>">1</a><span>...</span><?php endif; ?>

    <?php for ($i = max(1, $page - 2); $i <= min($pages, $page + 2); $i++): ?>
        <?php if ($i == $page): ?>
            <span class="cur"><?= $i ?></span>
        <?php else: ?>
            <a href="<?= page_url($i, $q_eff, $mod) ?>"><?= $i ?></a>
        <?php endif; ?>
    <?php endfor; ?>

    <?php if ($page < $pages - 2): ?><span>...</span><a href="<?= page_url($pages, $q_eff, $mod) ?>"><?= $pages ?></a><?php endif; ?>

    <?php if ($page < $pages): ?><a href="<?= page_url($page + 1, $q_eff, $mod) ?>">بعدی »</a><?php endif; ?>
</div>
<p class="muted" style="text-align:center">صفحه <?= $page ?> از <?= $pages ?> — <?= $per ?> مورد در هر صفحه</p>
<?php endif; ?>

<?php person_quick_add_dialog('', '', '', 'pq_list', ['btn' => 'ذخیره پرونده', 'sub' => 'همه‌ی مشخصات پرونده را می‌توانید همین‌جا وارد کنید.']); ?>
<script>
document.addEventListener('crm:person-saved', function (ev) {
    if (ev.detail && ev.detail.id) {
        location.href = 'persons.php?saved_id=' + encodeURIComponent(ev.detail.id);
    }
});
(function () {
    if (!window.URLSearchParams) return;
    var sp = new URLSearchParams(location.search);
    if (sp.get('add') === '1') {
        sp.delete('add');
        var cleanUrl = location.pathname + (sp.toString() ? '?' + sp.toString() : '') + location.hash;
        if (window.history && history.replaceState) history.replaceState(null, '', cleanUrl);
        var ob = document.getElementById('pq_list-open');
        if (ob) ob.click();
    }
})();
</script>
<?php require __DIR__ . '/inc/ui/footer.php'; ?>
