<?php
/**
 * ابزار مشترک بالای لیست‌ها (مثل صفحه‌ی اشخاص): آیکن خروجی اکسل ، ⚙ گزینه‌های صفحه (ستون‌ها + تعداد رکورد) ، + افزودن
 *   list_tools_handle()                 ← در ابتدای صفحه (ذخیره‌ی تعداد رکورد هر صفحه)
 *   list_tools(['export'=>url,'add'=>url]) ← دکمه‌ها (داخل <span> هدر)
 *   list_tools_panel('کلید', [کلید ستون => [عنوان, پیش‌فرض نمایش 0/1]], ['person'])  ← کادر ⚙ + جاوااسکریپت (th/td باید data-col داشته باشند)
 */
function list_tools_handle()
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'screen_opts') {
        $n = (int)fa_to_en($_POST['per_page'] ?? '');
        if ($n >= 5 && $n <= 200) save_setting('user.' . me_id() . '.per_page', (string)$n);
        elseif (trim((string)($_POST['per_page'] ?? '')) === '') save_setting('user.' . me_id() . '.per_page', '');
        $back = (string)($_POST['back'] ?? '');
        header('Location: ' . (preg_match('/^[\w\-]+\.php(\?[\w=&%.\-\[\]]*)?$/', $back) ? $back : 'dashboard.php'));
        exit;
    }
}

function list_tools(array $o)
{
    $svg = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12"/><path d="M7 11l5 5 5-5"/><path d="M5 20h14"/></svg>';
    $h = '';
    if (!empty($o['export'])) $h .= '<a class="btn ibtn gray" title="خروجی اکسل (همه‌ی نتایج فعلی)" aria-label="خروجی اکسل" href="' . e($o['export']) . '">' . $svg . '</a> ';
    if (($o['gear'] ?? true)) $h .= '<button type="button" class="light ibtn" id="so_btn" title="گزینه‌های صفحه (ستون‌ها و تعداد رکورد)" aria-label="گزینه‌های صفحه">⚙</button> ';
    if (!empty($o['add'])) $h .= '<a class="btn ibtn plus" title="افزودن" aria-label="افزودن" href="' . e($o['add']) . '">+</a>';
    return $h;
}

function list_tools_panel($key, $cols = 'auto', array $always = [])
{
    if ($cols === 'auto') { list_tools_panel_auto($key); return; }
    $k = 'crm_cols_' . (int)me_id() . '_' . preg_replace('/\W/', '', $key);
    ?>
<div class="card" id="so_panel" style="display:none">
    <h4 style="margin-top:0">ستون‌های نمایش‌داده‌شده <span class="hint">(در همین مرورگر ذخیره می‌شود)</span></h4>
    <div class="chkgrp">
        <?php foreach ($cols as $c => $d): $al = in_array($c, $always, true); ?>
            <label><input type="checkbox" class="so_col" value="<?= e($c) ?>" data-def="<?= (int)$d[1] ?>" <?= $al ? 'checked disabled' : '' ?>> <?= e($d[0]) ?></label>
        <?php endforeach; ?>
    </div>
    <form method="post" class="inline-setting-bar" style="margin-top:8px">
        <input type="hidden" name="action" value="screen_opts">
        <input type="hidden" name="back" value="<?= e(ltrim(basename($_SERVER['REQUEST_URI']), '/')) ?>">
        <label>تعداد رکورد در هر صفحه (5 تا 200):</label>
        <input type="text" name="per_page" value="<?= (int)(setting('user.' . me_id() . '.per_page', 0) ?: '') ?>" placeholder="<?= (int)setting('per_page', PER_PAGE) ?>" inputmode="numeric" style="max-width:90px">
        <button class="btn">ذخیره</button>
        <span class="hint">خالی = مقدار عمومی. این عدد در همه‌ی لیست‌ها فقط برای شما اعمال می‌شود.</span>
    </form>
</div>
<script>
(function () {
    var KEY = <?= json_encode($k) ?>, ALW = <?= json_encode($always) ?>, cbs = document.querySelectorAll('.so_col'), st = document.createElement('style');
    document.head.appendChild(st);
    function load() {
        try { var v = JSON.parse(localStorage.getItem(KEY) || 'null'); if (Array.isArray(v)) return v; } catch (e) {}
        var d = []; Array.prototype.forEach.call(cbs, function (c) { if (c.getAttribute('data-def') === '1') d.push(c.value); }); return d;
    }
    function apply(show) {
        var css = ''; Array.prototype.forEach.call(cbs, function (c) { if (ALW.indexOf(c.value) < 0 && show.indexOf(c.value) < 0) css += '[data-col="' + c.value + '"]{display:none}'; });
        st.textContent = css;
    }
    var cur = load(); apply(cur);
    Array.prototype.forEach.call(cbs, function (c) { if (ALW.indexOf(c.value) < 0) c.checked = cur.indexOf(c.value) > -1; });
    Array.prototype.forEach.call(cbs, function (c) { c.addEventListener('change', function () {
        var s = []; Array.prototype.forEach.call(cbs, function (x) { if (x.checked) s.push(x.value); });
        try { localStorage.setItem(KEY, JSON.stringify(s)); } catch (e) {} apply(s); }); });
    document.getElementById('so_btn').addEventListener('click', function () { var p = document.getElementById('so_panel'); p.style.display = p.style.display === 'none' ? '' : 'none'; });
})();
</script>
<?php
}

// ستون‌ها را خودکار از سرتیتر جدول لیست می‌خواند (برای صفحه‌هایی که data-col ندارند): ستون اول همیشه دیده می‌شود
function list_tools_panel_auto($key)
{
    $k = 'crm_cols_' . (int)me_id() . '_' . preg_replace('/\W/', '', $key);
    ?>
<div class="card" id="so_panel" style="display:none">
    <h4 style="margin-top:0">ستون‌های نمایش‌داده‌شده <span class="hint">(در همین مرورگر ذخیره می‌شود)</span></h4>
    <div class="chkgrp" id="so_cols"></div>
    <form method="post" class="inline-setting-bar" style="margin-top:8px">
        <input type="hidden" name="action" value="screen_opts">
        <input type="hidden" name="back" value="<?= e(ltrim(basename($_SERVER['REQUEST_URI']), '/')) ?>">
        <label>تعداد رکورد در هر صفحه (5 تا 200):</label>
        <input type="text" name="per_page" value="<?= (int)(setting('user.' . me_id() . '.per_page', 0) ?: '') ?>" placeholder="<?= (int)setting('per_page', PER_PAGE) ?>" inputmode="numeric" style="max-width:90px">
        <button class="btn">ذخیره</button>
        <span class="hint">خالی = مقدار عمومی. این عدد در همه‌ی لیست‌ها فقط برای شما اعمال می‌شود.</span>
    </form>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var KEY = <?= json_encode($k) ?>, tb = document.querySelector('.wrap table'), box = document.getElementById('so_cols'), st = document.createElement('style');
    document.head.appendChild(st);
    document.getElementById('so_btn').addEventListener('click', function () { var p = document.getElementById('so_panel'); p.style.display = p.style.display === 'none' ? '' : 'none'; });
    if (!tb) return;
    var ths = tb.querySelectorAll('tr:first-child > th'), names = [];
    Array.prototype.forEach.call(ths, function (t, i) { names.push((t.textContent || '').replace(/[▲▼]/g, '').replace(/\s+/g, ' ').trim() || ('ستون ' + (i + 1))); });
    var hidden = []; try { hidden = JSON.parse(localStorage.getItem(KEY) || '[]') || []; } catch (e) {}
    function apply() {
        var css = '';
        names.forEach(function (n, i) { if (i > 0 && hidden.indexOf(n) > -1) css += '.wrap table tr:not(:only-child) > :nth-child(' + (i + 1) + '){display:none}'; });
        st.textContent = css;
    }
    names.forEach(function (n, i) {
        var l = document.createElement('label'), c = document.createElement('input'); c.type = 'checkbox'; c.checked = hidden.indexOf(n) < 0; if (i === 0) c.disabled = true;
        c.addEventListener('change', function () {
            hidden = hidden.filter(function (x) { return x !== n; }); if (!c.checked) hidden.push(n);
            try { localStorage.setItem(KEY, JSON.stringify(hidden)); } catch (e) {} apply();
        });
        l.appendChild(c); l.appendChild(document.createTextNode(' ' + n)); box.appendChild(l);
    });
    apply();
});
</script>
<?php
}
