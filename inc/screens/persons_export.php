<?php
/**
 * برون‌بری اشخاص به اکسل (تب «برون‌بری» در «درون‌ریزی و برون‌بری»؛ از طریق persons_io.php?t=export)
 *   فیلترها: نوع ، دسته‌بندی (چندتایی) ، جستجوی ساده ، فیلتر ماژول (شخصی که در آن ماژول رکورد دارد)
 *   فیلتر هوشمند: همان سازنده‌ی شرط‌ها و «فیلتر با هوش مصنوعی (JSON)» لیست ماژول‌ها (inc/ui/module_list.php)
 *   ستون‌های خروجی قابل انتخاب‌اند؛ عنوان ستون‌ها با فایل درون‌ریزی سازگار است (خروجی را می‌شود دوباره درون‌ریزی کرد).
 * همه‌ی پارامترها GET هستند؛ دکمه‌ی «برون‌بری» همان فیلترها را با go=1 می‌فرستد و فایل را می‌سازد (حداکثر 50000 ردیف).
 */
require_once INC_DIR . '/core/functions.php';
require_once INC_DIR . '/ui/module_list.php';
require_login();

// ---------- ستون‌های قابل انتخاب: کلید => [عنوان فایل, پیش‌فرض روشن؟] ----------
$XC = [
    'id'      => ['شناسه', true],        'type'    => ['نوع', true],           'first'   => ['نام', true],
    'last'    => ['نام خانوادگی', true], 'father'  => ['نام پدر', false],      'company' => ['نام شرکت', true],
    'national'=> ['کد ملی', true],       'phones'  => ['شماره‌ها', true],      'category'=> ['دسته‌بندی', true],
    'birth'   => ['تاریخ تولد', false],  'address' => ['آدرس', false],         'bio'     => ['بیوگرافی', false],
    'notes'   => ['توضیحات', false],    'created' => ['تاریخ ایجاد', false],  'creator' => ['ثبت‌کننده', false],
];

// ---------- ورودی‌ها ----------
$type = in_array($_GET['type'] ?? '', ['real', 'legal'], true) ? $_GET['type'] : '';
$mods = [];
foreach (modules() as $name => $mm) if (!empty($mm['table']) && preg_match('/^\w+$/', $mm['table'])) $mods[$name] = $mm;
$mod = isset($mods[$_GET['m'] ?? '']) ? $_GET['m'] : '';
$cat_opts = person_categories() + ['__none__' => 'بدون دسته‌بندی'];
foreach (db()->query("SELECT DISTINCT category FROM persons WHERE category IS NOT NULL AND category <> ''")->fetchAll(PDO::FETCH_COLUMN) as $rc) foreach (cats_parse($rc) as $c) if (!isset($cat_opts[$c])) $cat_opts[$c] = $c;
$cats = array_values(array_intersect(array_map('strval', (array)($_GET['cat'] ?? [])), array_map('strval', array_keys($cat_opts))));
$q = trim((string)($_GET['q'] ?? ''));
$cols = array_values(array_intersect(array_map('strval', (array)($_GET['x'] ?? [])), array_keys($XC)));
if (!$cols) $cols = array_keys(array_filter($XC, function ($c) { return $c[1]; }));
if (isset($_GET['go']) && !isset($_GET['x'])) $cols = array_keys(array_filter($XC, function ($c) { return $c[1]; }));

// فیلتر هوشمند (شرط‌ها یا JSON هوش مصنوعی) روی «ماژول فرضی اشخاص»
$pm = persons_virtual_module();
$raw = is_array($_GET['c'] ?? null) ? array_values($_GET['c']) : [];
$fjson = trim((string)($_GET['fjson'] ?? '')); $jerr = '';
if ($fjson !== '') {
    $parsed = list_parse_json($fjson);
    if ($parsed === null) $jerr = 'JSON معتبر نیست. خروجی مدل را کامل و بدون تغییر بچسبانید.'; else $raw = $parsed;
}
list($fsql, $fparams, $conds, $ferr) = list_build_filter($pm, $raw);

// ---------- ساخت شرط نهایی ----------
$s = person_search($q, $mod !== '' ? $mods[$mod] : null);
$where = $s['where']; $params = $s['params'];
if ($type !== '') { $where .= ' AND p.type = :ptype'; $params['ptype'] = $type; }
if ($cats) {
    $or = [];
    foreach ($cats as $i => $c) {
        if ($c === '__none__') $or[] = "(p.category IS NULL OR p.category = '')";
        else { $or[] = "p.category LIKE :xc$i"; $params["xc$i"] = cats_like($c); }
    }
    $where .= ' AND (' . implode(' OR ', $or) . ')';
}
if ($mod !== '') $where .= " AND EXISTS (SELECT 1 FROM `{$mods[$mod]['table']}` WHERE person_id = p.id)";
if ($fsql !== '') { $where .= " AND ($fsql)"; $params += $fparams; }

$cnt = db()->prepare("SELECT COUNT(*) FROM persons p WHERE $where");
$cnt->execute($params);
$total = (int)$cnt->fetchColumn();

// ---------- ساخت فایل ----------
if (isset($_GET['go']) && $ferr === '' && $jerr === '') {
    $st = db()->prepare("SELECT p.*, (SELECT GROUP_CONCAT(number SEPARATOR '، ') FROM person_phones WHERE person_id = p.id) AS phones
                         FROM persons p WHERE $where ORDER BY p.id LIMIT 50000");
    $st->execute($params);
    $head = []; foreach ($cols as $k) $head[] = $XC[$k][0];
    $rows = [];
    foreach ($st->fetchAll() as $p) {
        $r = [];
        foreach ($cols as $k) {
            switch ($k) {
                case 'id':       $r[] = (int)$p['id']; break;
                case 'type':     $r[] = $p['type'] === 'real' ? 'حقیقی' : 'حقوقی'; break;
                case 'first':    $r[] = $p['type'] === 'real' ? (string)$p['first_name'] : ''; break;
                case 'last':     $r[] = $p['type'] === 'real' ? (string)$p['last_name'] : ''; break;
                case 'father':   $r[] = (string)$p['father_name']; break;
                case 'company':  $r[] = $p['type'] === 'legal' ? (string)$p['company_name'] : ''; break;
                case 'national': $r[] = (string)$p['national_code']; break;            // متن، تا صفر ابتدا نپرد
                case 'phones':   $r[] = (string)$p['phones']; break;
                case 'category': $r[] = cats_text($p['category']); break;
                case 'birth':    $r[] = $p['birth_date'] ? to_jalali($p['birth_date']) : ''; break;
                case 'address':  $r[] = (string)$p['address']; break;
                case 'bio':      $r[] = (string)($p['bio'] ?? ''); break;
                case 'notes':    $r[] = (string)$p['notes']; break;
                case 'created':  $r[] = to_jalali(substr((string)$p['created_at'], 0, 10)); break;
                case 'creator':  $r[] = $p['created_by'] ? who($p['created_by']) : ''; break;
            }
        }
        $rows[] = $r;
    }
    log_action('برون‌بری اشخاص به اکسل', log_pairs([
        'تعداد' => count($rows), 'نوع' => ['' => 'همه', 'real' => 'حقیقی', 'legal' => 'حقوقی'][$type],
        'دسته‌بندی' => implode('، ', array_map(function ($c) use ($cat_opts) { return $cat_opts[$c] ?? $c; }, $cats)),
        'ماژول' => $mod !== '' ? ($mods[$mod]['short'] ?? $mod) : '', 'جستجو' => $q, 'فیلتر هوشمند' => $conds ? count($conds) . ' شرط' : '',
        'ستون‌ها' => implode('، ', $head)]));
    xlsx_send(dl_name(['اشخاص', ['' => '', 'real' => 'حقیقی', 'legal' => 'حقوقی'][$type], count($rows) . ' نفر', dl_today()]), 'اشخاص', $head, $rows);
}

// ---------- صفحه ----------
$all = list_fields($pm);
$js_fields = [];
foreach ($all as $k => $d) {
    $js_fields[] = ['key' => $k, 'label' => $d['label'], 'group' => $d['group'], 'kind' => $d['kind'],
                    'options' => $d['options'] ? array_values(array_map('strval', $d['options'])) : null, 'ops' => list_ops($d['kind'])];
}
$prompt = list_ai_prompt($pm);
$page_title = 'برون‌بری اشخاص';
require INC_DIR . '/ui/header.php';
?>
<div class="head"><h2>درون‌ریزی و برون‌بری اشخاص</h2><a class="btn light" href="persons.php">بازگشت به اشخاص</a></div>
<div class="chkgrp" style="margin:0 0 12px">
    <a class="btn light" style="padding:6px 18px" href="persons_io.php?t=import">درون‌ریزی</a>
    <a class="btn" style="padding:6px 18px" href="persons_io.php?t=export">برون‌بری</a>
</div>

<form id="fj" method="get" action="persons_io.php"><input type="hidden" name="t" value="export"></form>

<form method="get" action="persons_io.php" class="card stack" id="ff">
    <input type="hidden" name="t" value="export">
    <h3 style="margin-top:0">فیلتر</h3>
    <div class="grid">
        <div><label>نوع شخص</label>
            <select name="type"><?php foreach (['' => 'همه', 'real' => 'حقیقی', 'legal' => 'حقوقی'] as $k => $v): ?><option value="<?= e($k) ?>" <?= $type === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
        <?php if ($mods): ?><div><label>فقط اشخاصی که در این ماژول رکورد دارند</label>
            <select name="m"><option value="">همه</option><?php foreach ($mods as $name => $mm): ?><option value="<?= e($name) ?>" <?= $mod === $name ? 'selected' : '' ?>><?= e($mm['short'] ?? $mm['title'] ?? $name) ?></option><?php endforeach; ?></select></div><?php endif; ?>
        <div><label>جستجوی ساده</label><input type="text" name="q" value="<?= e($q) ?>" placeholder="نام، شرکت، کد ملی یا شماره" autocomplete="off"></div>
    </div>
    <label>دسته‌بندی <span class="hint">(چندتا که بزنید هرکدام را داشته باشد می‌آید؛ هیچ‌کدام = همه)</span></label>
    <div class="chkgrp"><?php foreach ($cat_opts as $cv => $cl): ?>
        <label><input type="checkbox" name="cat[]" value="<?= e($cv) ?>" <?= in_array((string)$cv, $cats, true) ? 'checked' : '' ?>> <?= e($cl) ?></label><?php endforeach; ?></div>

    <details class="card fold" <?= ($conds || $ferr) ? 'open' : '' ?>>
        <summary><h3>فیلتر هوشمند<?= $conds ? ' (فعال)' : '' ?></h3></summary>
        <?php if ($ferr): ?><p class="error"><?= e($ferr) ?></p><?php endif; ?>
        <div id="conds"></div>
        <div class="cond-actions"><button type="button" class="light" id="add_cond">+ افزودن شرط</button></div>
    </details>

    <h3>ستون‌های فایل</h3>
    <div class="chkgrp"><?php foreach ($XC as $k => $c): ?>
        <label><input type="checkbox" name="x[]" value="<?= e($k) ?>" <?= in_array($k, $cols, true) ? 'checked' : '' ?>> <?= e($c[0]) ?></label><?php endforeach; ?></div>

    <p><b><?= number_format($total) ?></b> شخص با این فیلترها پیدا شد<?= $total > 50000 ? ' (فایل فقط 50000 ردیف اول را می‌گیرد)' : '' ?>.</p>
    <div class="form-actions">
        <button class="light">اعمال فیلتر و شمارش</button>
        <button class="btn" name="go" value="1" <?= $total === 0 ? 'disabled' : '' ?>>⬇ برون‌بری به اکسل</button>
    </div>
</form>

<details class="card fold" <?= $jerr ? 'open' : '' ?>>
    <summary><h3>فیلتر با هوش مصنوعی (JSON)</h3></summary>
    <?php if ($jerr): ?><p class="error"><?= e($jerr) ?></p><?php endif; ?>
    <ol class="muted" style="margin:0 0 8px">
        <li>«کپی پرامت» را بزنید و در Claude یا هر مدل دیگر بچسبانید؛ بعد از «درخواست من:» خواسته‌تان را بنویسید.</li>
        <li>JSON جواب را این‌جا بچسبانید و «اعمال JSON» را بزنید؛ شرط‌ها در «فیلتر هوشمند» پر می‌شوند تا اصلاحشان کنید.</li>
    </ol>
    <textarea name="fjson" form="fj" rows="3" style="width:100%;direction:ltr" placeholder='{"conditions":[{"field":"person.name","op":"has","value":"مهدی"}]}'><?= $jerr ? e($fjson) : '' ?></textarea>
    <div class="ftab-foot">
        <button class="btn" form="fj">اعمال JSON</button>
        <button type="button" class="light" id="copy_prompt">کپی پرامت</button>
        <span class="ok" id="copy_ok" style="display:none">کپی شد</span>
    </div>
</details>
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
    function sync() {
        for (var k = 0; k < box.children.length; k++) {
            var j = box.children[k].querySelector('.cond-j');
            j.style.visibility = k === 0 ? 'hidden' : 'visible';
            if (k === 0) j.value = 'and';
        }
    }

    document.getElementById('add_cond').addEventListener('click', function () { addRow(null); });
    INIT.forEach(addRow);
    if (!INIT.length) addRow(null);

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
<?php require INC_DIR . '/ui/footer.php'; ?>
