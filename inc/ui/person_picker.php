<?php
/**
 * انتخاب شخص از بانک اطلاعات (جستجوی زنده) + دکمه «+ شخص جدید» با پاپ‌آپ ذخیره سریع.
 * همه‌ی فرم‌هایی که «شخص» انتخاب می‌کنند از همین‌جا استفاده می‌کنند (قرارداد امانی، صفحه‌ی «جدید» ماژول‌ها).
 *
 *  person_picker($pid, $name, $label, $prefix)   کل بخش: برچسب + کادر جستجو + دکمه شخص جدید + پاپ‌آپ
 *  person_quick_add_button($prefix)              فقط دکمه (برای فرم‌هایی که کادر جستجوی خودشان را دارند)
 *  person_quick_add_dialog($q, $pid, $hint, $prefix)   فقط پاپ‌آپ + جاوااسکریپتش (کادرها را با id می‌شناسد)
 *
 * بعد از ذخیره‌ی شخص جدید: شناسه در کادر مخفی $pid و نام در کادر $q گذاشته می‌شود (= انتخاب شد)
 * و روی کادر $q رویداد 'person-picked' (detail: {id, name}) پخش می‌شود تا فرم‌ها کار اضافه‌شان را بکنند.
 * ذخیره سمت سرور: person_quick.php
 */

// دکمه‌ی باز کردن پاپ‌آپ (کنار کادر جستجو می‌نشیند؛ width:auto چون .stack دکمه‌ها را تمام‌عرض می‌کند)
function person_quick_add_button($prefix = 'pq')
{
    ?><button type="button" class="light" id="<?= e($prefix) ?>-open" style="width:auto;margin-top:0;flex:none;padding:8px 12px;white-space:nowrap">+ شخص جدید</button>
    <?php /* «ویرایش/تکمیل مشخصات»: فقط وقتی شخصی انتخاب شده دیده می‌شود (جاوااسکریپت پاپ‌آپ نمایش/پنهانش می‌کند) */ ?>
    <?php if (!is_confined()): /* کاربر محدود (مسئول همراه‌سرا) پرونده‌ی موجود را ویرایش نمی‌کند */ ?>    <button type="button" class="light" id="<?= e($prefix) ?>-edit" hidden style="width:auto;margin-top:0;flex:none;padding:8px 12px;white-space:nowrap" title="ویرایش یا تکمیل مشخصات شخص انتخاب‌شده">ویرایش</button><?php endif;
}

// پاپ‌آپ یکپارچه‌ی ایجاد و ویرایش شخص: تمام فیلدهای پرونده را دارد: نوع، نام، تاریخ تولد، کد ملی، چند شماره، دسته‌بندی،
// آدرس، بیوگرافی، توضیحات و فایل‌ها. ستاره‌ی اجباری و مقدار پیش‌فرض‌ها هم از «تنظیمات عمومی» می‌آید.
// نکته: کادرها عمدا name ندارند (فقط data-f)؛ چون پاپ‌آپ گاهی داخل <form> صفحه است و نباید همراه آن فرم ارسال شوند
// (مثلا نام «notes» یا «address» با فیلدهای خود فرم صفحه یکی می‌شد).
function person_quick_add_dialog($q = '', $pid = '', $hint = '', $prefix = 'pq', array $opts = [])
{
    $p    = e($prefix);
    $def  = field_defaults('general');                       // مقدار پیش‌فرض فیلدها (تنظیمات عمومی)
    $cats = person_categories();
    $exts = file_allowed_exts();
    $sub_text = (string)($opts['sub'] ?? 'همه‌ی مشخصات پرونده را می‌توانید همین‌جا وارد کنید؛ بعد از ذخیره، شخص خودکار انتخاب می‌شود.');
    $btn_text = (string)($opts['btn'] ?? 'ذخیره و انتخاب');
    ?>
    <dialog id="<?= $p ?>-dlg" class="dlg-scroll" style="width:min(720px,96vw);max-height:92vh;padding:0">
        <div class="dlg-head"><b id="<?= $p ?>-title">افزودن سریع شخص</b><button type="button" class="dlg-x" id="<?= $p ?>-x" title="بستن" aria-label="بستن">×</button></div>
        <div style="padding:16px 18px">
            <p class="hint" style="margin:6px 0 0"><?= e($sub_text) ?></p>
            <p class="error" id="<?= $p ?>-err" hidden></p>
            <div id="<?= $p ?>-form" class="stack">
                <div class="grid">
                    <div>
                        <label>نوع شخص</label>
                        <select data-f="type" data-def="<?= e(($def['type'] ?? '') ?: 'real') ?>" id="<?= $p ?>-type">
                            <option value="real">حقیقی</option>
                            <option value="legal">حقوقی</option>
                        </select>
                    </div>
                    <div>
                        <label><span id="<?= $p ?>-codel">کد ملی</span><?= field_star('general', 'national_code') ?></label>
                        <input type="text" data-f="national_code" data-def="<?= e($def['national_code'] ?? '') ?>" inputmode="numeric" maxlength="11" autocomplete="off">
                        <div class="dup-err" id="<?= $p ?>-codedup" hidden></div>
                    </div>

                    <!-- فقط حقیقی -->
                    <div data-real>
                        <label>نام<?= field_star('general', 'first_name') ?></label>
                        <input type="text" data-f="first_name" data-def="<?= e($def['first_name'] ?? '') ?>" maxlength="80">
                    </div>
                    <div data-real>
                        <label>نام خانوادگی<?= field_star('general', 'last_name') ?></label>
                        <input type="text" data-f="last_name" data-def="<?= e($def['last_name'] ?? '') ?>" maxlength="80">
                    </div>
                    <div data-real>
                        <label>تاریخ تولد (شمسی)<?= field_star('general', 'birth_date') ?></label>
                        <input type="text" data-f="birth_date" data-def="<?= e($def['birth_date'] ?? '') ?>" placeholder="مثلا 1379/03/21" inputmode="numeric" autocomplete="off">
                    </div>

                    <div data-real>
                        <label>نام پدر<?= field_star('general', 'father_name') ?></label>
                        <input type="text" data-f="father_name" data-def="<?= e($def['father_name'] ?? '') ?>" maxlength="100">
                    </div>

                    <!-- فقط حقوقی -->
                    <div class="full" data-legal hidden>
                        <label>نام شرکت / موسسه<?= field_star('general', 'company_name') ?></label>
                        <input type="text" data-f="company_name" data-def="<?= e($def['company_name'] ?? '') ?>" maxlength="150">
                    </div>

                    <div class="full">
                        <label>شماره‌ها<?= field_star('general', 'phones') ?></label>
                        <div class="dup-err" id="<?= $p ?>-samephone" hidden></div>
                        <div id="<?= $p ?>-phones"><input type="text" data-phone inputmode="tel" placeholder="شماره" autocomplete="off"></div>
                        <div class="dup-warn" id="<?= $p ?>-phonedup" hidden></div>
                        <button type="button" class="light" id="<?= $p ?>-addphone" style="width:auto;margin-top:6px;padding:6px 12px">+ شماره دیگر</button>
                    </div>

                    <div>
                        <label>دسته‌بندی<?= field_star('general', 'category') ?></label>
                        <!-- چند دسته‌بندی: مقدار واقعی در این فیلد پنهان («الف|ب») است و چک‌باکس‌ها با جاوااسکریپت آن را به‌روز می‌کنند -->
                        <input type="hidden" data-f="category" data-def="<?= e(implode('|', cats_parse($def['category'] ?? ''))) ?>">
                        <div class="chkgrp" id="<?= $p ?>-cats">
                            <?php foreach ($cats as $cv => $cl): ?><label><input type="checkbox" value="<?= e($cv) ?>"> <?= e($cl) ?></label><?php endforeach; ?>
                            <?php if (!$cats): ?><span class="hint">دسته‌بندی تعریف نشده است.</span><?php endif; ?>
                        </div>
                    </div>

                    <div class="full">
                        <label>آدرس<?= field_star('general', 'address') ?></label>
                        <textarea data-f="address" data-def="<?= e($def['address'] ?? '') ?>" rows="2"></textarea>
                    </div>
                    <div class="full">
                        <label>بیوگرافی<?= field_star('general', 'bio') ?></label>
                        <textarea data-f="bio" data-def="<?= e($def['bio'] ?? '') ?>" rows="3" data-ai="text"></textarea>
                    </div>
                    <div class="full">
                        <label>توضیحات (یادداشت داخلی)<?= field_star('general', 'notes') ?></label>
                        <textarea data-f="notes" data-def="<?= e($def['notes'] ?? '') ?>" rows="2" data-ai="text"></textarea>
                    </div>

                    <div class="full">
                        <label>فایل‌ها (عکس کارت ملی، رزومه و ...)</label>
                        <div class="muted" id="<?= $p ?>-curfiles" hidden style="margin-bottom:6px"></div>
                        <div id="<?= $p ?>-files"></div>
                        <button type="button" class="light" id="<?= $p ?>-addfile" style="width:auto;margin-top:6px;padding:6px 12px">+ افزودن فایل</button>
                        <span class="hint">مجاز: <?= e(implode('، ', $exts)) ?> — حداکثر <?= e(file_size_text(file_max_bytes())) ?> برای هر فایل</span>
                    </div>
                </div>
                <div class="dlg-foot">
                    <button type="button" class="btn" id="<?= $p ?>-save"><?= e($btn_text) ?></button>
                </div>
            </div>
        </div>
    </dialog>
    <script>
    (function () {
        var P = '<?= $p ?>', EXTS = <?= json_encode($exts) ?>, MAX = <?= (int)file_max_bytes() ?>, BTN_DEF = <?= json_encode($btn_text, JSON_UNESCAPED_UNICODE) ?>;
        var dlg = document.getElementById(P + '-dlg'), form = document.getElementById(P + '-form'),
            err = document.getElementById(P + '-err'), type = document.getElementById(P + '-type'),
            open = document.getElementById(P + '-open'), editBtn = document.getElementById(P + '-edit'), title = document.getElementById(P + '-title'),
            editId = 0, save = document.getElementById(P + '-save'),
            phones = document.getElementById(P + '-phones'), files = document.getElementById(P + '-files'),
            curFiles = document.getElementById(P + '-curfiles'), samePhoneMsg = document.getElementById(P + '-samephone'),
            q = <?= $q !== '' ? 'document.getElementById(' . json_encode($q) . ')' : 'null' ?>,
            pid = <?= $pid !== '' ? 'document.getElementById(' . json_encode($pid) . ')' : 'null' ?>,
            hint = <?= $hint !== '' ? 'document.getElementById(' . json_encode($hint) . ')' : 'null' ?>;
        if (!dlg || (!open && !editBtn)) return;

        var fields = form.querySelectorAll('[data-f]');
        function f(name) { return form.querySelector('[data-f=' + name + ']'); }
        // دسته‌بندی چندتایی: فیلد پنهان ↔ چک‌باکس‌ها (مقدار ذخیره‌نشده در لیست تنظیمات هم به‌صورت چک‌باکس موقت اضافه می‌شود تا گم نشود)
        var catH = f('category'), catBox = document.getElementById(P + '-cats');
        function catsFromHidden() {
            Array.prototype.forEach.call(catBox.querySelectorAll('[data-dyn]'), function (x) { catBox.removeChild(x); });
            var cur = (catH.value || '').split('|').filter(function (x) { return x !== ''; });
            var have = Array.prototype.map.call(catBox.querySelectorAll('input'), function (x) { return x.value; });
            cur.forEach(function (c) {
                if (have.indexOf(c) === -1) {
                    var l = document.createElement('label'); l.setAttribute('data-dyn', '1');
                    var i = document.createElement('input'); i.type = 'checkbox'; i.value = c;
                    l.appendChild(i); l.appendChild(document.createTextNode(' ' + c)); catBox.appendChild(l);
                }
            });
            Array.prototype.forEach.call(catBox.querySelectorAll('input'), function (x) { x.checked = cur.indexOf(x.value) > -1; });
        }
        catBox.addEventListener('change', function () {
            catH.value = Array.prototype.filter.call(catBox.querySelectorAll('input'), function (x) { return x.checked; }).map(function (x) { return x.value; }).join('|');
        });
        function el(tag, attrs) { var x = document.createElement(tag); for (var a in attrs) x.setAttribute(a, attrs[a]); return x; }
        function safeRelUrl(u) { return typeof u === 'string' && u.length > 0 && u.length < 500 && /^[^\s"'<>\\]+$/.test(u) && !/^[a-z][a-z0-9+.\-]*:/i.test(u) && u.indexOf('//') !== 0; }
        function pickExisting(m) {
            if (!m || !parseInt(m.id, 10)) return;
            var id = parseInt(m.id, 10), nm = m.name || ('پرونده #' + id), ph = m.phone || '';
            var ev = new CustomEvent('crm:person-picked', {detail: {id: id, name: nm, phone: ph}, cancelable: true});
            var cont = document.dispatchEvent(ev);
            if (pid && q) {
                pid.value = id;
                q.value = nm;
                var rbox = document.getElementById('results'); if (rbox) rbox.innerHTML = '';
                if (hint) hint.textContent = 'شخص انتخاب شد.';
                q.dispatchEvent(new CustomEvent('person-picked', {detail: {id: id, name: nm, phone: ph}}));
                close();
            } else {
                close();
                if (cont) location.href = 'person.php?id=' + encodeURIComponent(id);
            }
        }
        function makePickBtn(m) {
            var btn = el('button', {type: 'button', 'class': 'dup-pick-btn'});
            btn.textContent = 'انتخاب این فرد';
            btn.addEventListener('click', function () { pickExisting(m); });
            return btn;
        }
        function showErr(m, href, dup) {
            err.textContent = m;
            if (dup && parseInt(dup.id, 10) > 0) {
                err.appendChild(document.createTextNode(' '));
                err.appendChild(makePickBtn(dup));
            } else if (safeRelUrl(href)) {
                var a = el('a', {href: href}); a.textContent = 'مشاهده پرونده';
                err.appendChild(document.createTextNode(' ')); err.appendChild(a);
            }
            err.hidden = false;
        }

        // ---------- شماره‌ها: هر چقدر لازم است کادر اضافه می‌شود؛ کادر خالی ذخیره نمی‌شود ----------
        function pKey(v) { var d = (v || '').replace(/\D/g, ''); return d.length >= 10 ? d.slice(-10) : d; }
        function checkSamePhones() {
            var seen = {}, any = false;
            Array.prototype.forEach.call(phones.querySelectorAll('input'), function (i) {
                var k = pKey(i.value); i.style.borderColor = ''; i.title = '';
                if (!k) return;
                if (seen[k]) { i.style.borderColor = '#b91c1c'; i.title = 'شماره تکراری'; any = true; }
                seen[k] = true;
            });
            if (samePhoneMsg) {
                samePhoneMsg.hidden = !any;
                samePhoneMsg.textContent = any ? 'یک شماره را بیش از یک بار وارد کرده‌اید؛ شماره تکراری برای یک شخص مجاز نیست.' : '';
            }
        }
        function resetPhones() { phones.innerHTML = ''; addPhone(); checkSamePhones(); }
        function watchPhoneInput(i) {
            var pTimer = null;
            i.addEventListener('input', function () {
                checkSamePhones();
                clearTimeout(pTimer);
                pTimer = setTimeout(function () { dupCheck('phone', i.value, document.getElementById(P + '-phonedup')); }, 350);
            });
            i.addEventListener('blur', function () { dupCheck('phone', i.value, document.getElementById(P + '-phonedup')); });
        }
        function addPhone() {
            var i = el('input', {type: 'text', 'data-phone': '', inputmode: 'tel', placeholder: 'شماره', autocomplete: 'off'});
            watchPhoneInput(i);
            phones.appendChild(i);
        }
        document.getElementById(P + '-addphone').addEventListener('click', addPhone);
        watchPhoneInput(phones.querySelector('input'));

        // ---------- فایل‌ها: صف (بعد از ذخیره شخص، یکی‌یکی آپلود می‌شوند) ----------
        function addFile() {
            var row = el('div', {style: 'display:flex;gap:6px;margin-top:6px;align-items:center'});
            var t = el('input', {type: 'text', maxlength: '150', placeholder: 'عنوان فایل (مثلا: عکس کارت ملی)'});
            var fi = el('input', {type: 'file', accept: '.' + EXTS.join(',.')});
            var rm = el('button', {type: 'button', 'class': 'light', title: 'حذف', style: 'width:auto;margin:0;padding:6px 10px'}); rm.textContent = '✕';
            fi.addEventListener('change', function () { if (fi.files[0] && t.value.trim() === '') t.value = fi.files[0].name.replace(/\.[^.]+$/, ''); });
            rm.addEventListener('click', function () { files.removeChild(row); });
            row.appendChild(t); row.appendChild(fi); row.appendChild(rm);
            row._t = t; row._f = fi; files.appendChild(row);
        }
        document.getElementById(P + '-addfile').addEventListener('click', addFile);
        function collectFiles() {                           // [{title, file}] یا null (با پیام خطا)
            var list = [];
            for (var i = 0; i < files.children.length; i++) {
                var r = files.children[i], fl = r._f.files[0];
                if (!fl) continue;
                var ext = (fl.name.split('.').pop() || '').toLowerCase();
                if (EXTS.indexOf(ext) < 0) { showErr('فایل «' + fl.name + '»: این نوع فایل مجاز نیست.'); return null; }
                if (fl.size > MAX) { showErr('فایل «' + fl.name + '» از حد مجاز بزرگ‌تر است.'); return null; }
                if (fl.size === 0) { showErr('فایل «' + fl.name + '» خالی است.'); return null; }
                list.push({title: r._t.value, file: fl});
            }
            return list;
        }

        // ---------- هشدار تکراری (dup_check.php): کد ملی و شماره ← دکمه‌ی انتخاب این فرد و بستن پاپ‌آپ ----------
        function dupCheck(kind, value, box) {
            value = (value || '').trim();
            if (value.length < (kind === 'code' ? 10 : 5)) { box.hidden = true; box.dataset.lastVal = ''; return; }
            if (box.dataset.lastVal === value && !box.hidden) return;
            fetch('api/dup_check.php?kind=' + kind + '&id=' + editId + '&value=' + encodeURIComponent(value))
                .then(function (r) { return r.json(); })
                .then(function (r) {
                    box.dataset.lastVal = value;
                    box.textContent = '';
                    if (!r.dup) { box.hidden = true; return; }
                    var lbl = document.createElement('span');
                    lbl.textContent = kind === 'code' ? 'این کد قبلا ثبت شده است:' : 'این شماره قبلا ثبت شده است:';
                    box.appendChild(lbl);
                    r.matches.forEach(function (m) {
                        var item = el('span', {'class': 'dup-match-item'});
                        var nm = el('b', {'class': 'dup-match-name'});
                        nm.textContent = m.name;
                        item.appendChild(nm);
                        item.appendChild(makePickBtn(m));
                        box.appendChild(item);
                    });
                    box.hidden = false;
                }).catch(function () {});
        }
        var codeIn = f('national_code'), codeBox = document.getElementById(P + '-codedup'), codeTimer = null;
        codeIn.addEventListener('input', function () {
            clearTimeout(codeTimer);
            codeTimer = setTimeout(function () { dupCheck('code', codeIn.value, codeBox); }, 350);
        });
        codeIn.addEventListener('blur', function () { dupCheck('code', codeIn.value, codeBox); });

        // ---------- نوع شخص: کادرهای مربوط نمایش داده می‌شوند ----------
        function sync() {
            var legal = type.value === 'legal';
            Array.prototype.forEach.call(form.querySelectorAll('[data-real]'), function (d) { d.hidden = legal; });
            Array.prototype.forEach.call(form.querySelectorAll('[data-legal]'), function (d) { d.hidden = !legal; });
            document.getElementById(P + '-codel').textContent = legal ? 'شناسه ملی' : 'کد ملی';
        }
        type.addEventListener('change', function () { sync(); dupCheck('code', codeIn.value, codeBox); });

        function renderCurFiles(list) {
            if (!curFiles) return;
            curFiles.textContent = '';
            if (!list || !list.length) { curFiles.hidden = true; return; }
            curFiles.appendChild(document.createTextNode('فایل‌های فعلی پرونده (' + list.length + ' مورد): '));
            list.forEach(function (cf, idx) {
                if (idx) curFiles.appendChild(document.createTextNode('، '));
                var a = el('a', {href: 'api/file_get.php?id=' + parseInt(cf.id, 10) + '&dl=1'});
                a.textContent = cf.title || 'فایل';
                curFiles.appendChild(a);
            });
            curFiles.hidden = false;
        }

        function reset() {                                  // مقدار پیش‌فرض (تنظیمات عمومی) برگردد
            Array.prototype.forEach.call(fields, function (x) { x.value = x.getAttribute('data-def') || ''; });
            catsFromHidden();
            resetPhones(); files.innerHTML = ''; addFile(); renderCurFiles([]);
            codeBox.hidden = true; codeBox.dataset.lastVal = '';
            var pdup = document.getElementById(P + '-phonedup'); pdup.hidden = true; pdup.dataset.lastVal = '';
        }

        // حالت پاپ‌آپ: جدید (editId=0) یا ویرایش شخص
        function mode(id) {
            editId = id;
            title.textContent = id ? 'ویرایش مشخصات پرونده' : 'افزودن شخص جدید';
            save.textContent = id ? 'ذخیره تغییرات' : BTN_DEF;
        }
        // دکمه‌ی ویرایش در انتخابگر فقط وقتی شخصی انتخاب شده دیده می‌شود؛ اگر data-edit-id دارد همیشه نمایان است
        function refreshEdit() { if (editBtn && pid) editBtn.hidden = !(parseInt(pid.value, 10) > 0); }
        if (q && pid) {
            q.addEventListener('input', function () { setTimeout(refreshEdit, 0); });
            q.addEventListener('person-picked', refreshEdit);
            refreshEdit();
        }

        function showDlg() {
            if (dlg.showModal) dlg.showModal(); else dlg.setAttribute('open', '');
            if (window.crmAiInit) window.crmAiInit(dlg);
        }

        function openEdit(id) {
            id = parseInt(id, 10);
            if (!id) return;
            if (editBtn) editBtn.disabled = true;
            fetch('api/person_quick.php?load=' + id, {headers: {'X-Requested-With': 'XMLHttpRequest'}})
                .then(function (r) { return r.json(); })
                .then(function (r) {
                    if (editBtn) editBtn.disabled = false;
                    if (!r.ok) { mode(id); reset(); sync(); showErr(r.error || 'خواندن مشخصات انجام نشد.'); showDlg(); return; }
                    mode(id); reset();
                    Array.prototype.forEach.call(fields, function (x) { var v = r.d[x.getAttribute('data-f')]; if (v !== undefined) x.value = v; });
                    catsFromHidden();
                    phones.innerHTML = '';
                    (r.phones && r.phones.length ? r.phones : ['']).forEach(function (n) { addPhone(); phones.lastChild.value = n; });
                    checkSamePhones();
                    renderCurFiles(r.files || []);
                    sync(); err.hidden = true; err.textContent = '';
                    showDlg();
                    var firstF = f(type.value === 'legal' ? 'company_name' : 'first_name');
                    if (firstF) firstF.focus();
                }).catch(function () {
                    if (editBtn) editBtn.disabled = false;
                    mode(id); reset(); sync(); showErr('ارتباط با سرور قطع شد.'); showDlg();
                });
        }
        if (editBtn) editBtn.addEventListener('click', function () {
            var id = (pid && parseInt(pid.value, 10)) || parseInt(editBtn.getAttribute('data-edit-id') || '0', 10);
            openEdit(id);
        });

        if (open) open.addEventListener('click', function () {
            mode(0); reset(); sync(); err.hidden = true; err.textContent = '';
            // اگر کاربر چیزی در کادر جستجو نوشته و شخصی انتخاب نشده، همان را پیشنهاد می‌دهیم:
            // عدد = شماره/کد ملی ، متن = نام
            var t = (q && pid) ? q.value.trim() : '';
            if (t && pid && !parseInt(pid.value, 10)) {
                var digits = t.replace(/[\s\-+]/g, '');
                if (/^[0-9۰-۹]+$/.test(digits)) {
                    if (digits.length === 10 && digits.charAt(0) !== '0') f('national_code').value = digits;
                    else phones.querySelector('input').value = digits;
                } else {
                    var parts = t.split(/\s+/);
                    f('first_name').value = parts.shift() || '';
                    f('last_name').value = parts.join(' ');
                }
            }
            showDlg();
            (f('first_name').value ? f('last_name') : f('first_name')).focus();
        });
        function close() { if (dlg.close) dlg.close(); else dlg.removeAttribute('open'); }
        document.getElementById(P + '-x').addEventListener('click', close);

        // Enter داخل کادرهای تک‌خطی = ذخیره (چون فرم نیست، خودمان می‌گیریم؛ در کادر چندخطی Enter خط جدید است)
        form.addEventListener('keydown', function (ev) {
            if (ev.key === 'Enter' && ev.target.tagName === 'INPUT' && ev.target.type !== 'file') { ev.preventDefault(); save.click(); }
        });

        // ---------- ذخیره ----------
        save.addEventListener('click', function () {
            err.hidden = true;
            var list = collectFiles(); if (list === null) return;
            save.disabled = true;
            var fd = new FormData();
            Array.prototype.forEach.call(fields, function (x) { fd.append(x.getAttribute('data-f'), x.value); });
            if (editId) fd.append('id', editId);
            Array.prototype.forEach.call(phones.querySelectorAll('input'), function (x) { fd.append('phone_number[]', x.value); });
            var x = new XMLHttpRequest();
            x.open('POST', 'api/person_quick.php');
            x.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            x.onload = function () {
                var r = null; try { r = JSON.parse(x.responseText); } catch (e) {}
                if (!r || !r.ok) { save.disabled = false; showErr((r && r.error) || 'ذخیره انجام نشد.', r && r.link, r && r.dup); return; }
                // شخص ذخیره شد: اگر فیلد انتخابگر وجود دارد پر می‌شود، بعد فایل‌ها (اگر بود) آپلود می‌شوند
                if (pid && q) {
                    pid.value = r.id; q.value = r.name;
                    var box = document.getElementById('results'); if (box) box.innerHTML = '';
                    q.dispatchEvent(new CustomEvent('person-picked', {detail: {id: r.id, name: r.name}}));
                }
                upload(list, 0, r.id, [], r.name);
            };
            x.onerror = function () { save.disabled = false; showErr('ارتباط با سرور قطع شد.'); };
            x.send(fd);
        });
        function upload(list, i, id, failed, savedName) {
            if (i >= list.length) {
                save.disabled = false; save.textContent = editId ? 'ذخیره تغییرات' : BTN_DEF;
                var what = editId ? 'مشخصات شخص ذخیره شد' : (q ? 'شخص جدید ذخیره و انتخاب شد' : 'شخص جدید ذخیره شد');
                if (hint) hint.textContent = failed.length ? what + '، اما فایل‌های «' + failed.join('، ') + '» آپلود نشد (از صفحه پرونده دوباره امتحان کنید).' : what + '.';
                close();
                document.dispatchEvent(new CustomEvent('crm:person-saved', {detail: {id: id, name: savedName || '', editing: !!editId}}));
                return;
            }
            save.textContent = 'آپلود فایل ' + (i + 1) + ' از ' + list.length + '...';
            var fd = new FormData();
            fd.append('person_id', id); fd.append('title', list[i].title); fd.append('file', list[i].file);
            var u = new XMLHttpRequest();
            u.open('POST', 'api/file_upload.php');
            u.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            u.onload = function () {
                var r = null; try { r = JSON.parse(u.responseText); } catch (e) {}
                if (!(u.status === 200 && r && r.ok)) failed.push(list[i].file.name);
                upload(list, i + 1, id, failed, savedName);
            };
            u.onerror = function () { failed.push(list[i].file.name); upload(list, i + 1, id, failed, savedName); };
            u.send(fd);
        }
    })();
    </script>
    <?php
}

// بخش کامل انتخاب شخص برای فرم‌های تازه: برچسب + کادر جستجو + «+ شخص جدید» + راهنما + پاپ‌آپ
// $pid شناسه‌ی شخص انتخاب‌شده (۰ = هنوز نه) ، $name نام او برای نمایش. کادر مخفی به نام person_id ارسال می‌شود.
function person_picker($pid, $name, $label = 'شخص (از بانک اطلاعات)', $prefix = 'pk')
{
    $p = e($prefix);
    ?>
    <input type="hidden" name="person_id" id="<?= $p ?>_pid" value="<?= (int)$pid ?>">
    <label><?= e($label) ?> <span class="req">*</span></label>
    <div class="pickrow">
        <div class="finder">
            <input type="text" id="<?= $p ?>_q" autocomplete="chrome-off" readonly onfocus="this.removeAttribute('readonly')" value="<?= e($name) ?>" placeholder="نام و نام خانوادگی، شماره موبایل یا کد ملی را بنویسید و یکی را از لیست بزنید...">
            <div id="results"></div>
        </div>
        <?php person_quick_add_button($prefix); ?>
    </div>
    <span class="hint" id="<?= $p ?>_hint"><?= $pid ? 'شخص انتخاب شده است. برای تغییر، دوباره جستجو کنید.' : 'اگر شخص در بانک اطلاعات نیست، با «+ شخص جدید» همین‌جا ذخیره‌اش کنید.' ?></span>
    <?php person_quick_add_dialog($p . '_q', $p . '_pid', $p . '_hint', $prefix); ?>
    <script>
    // جستجوی زنده (search.php): تایپ دوباره، انتخاب قبلی را باطل می‌کند
    (function () {
        var q = document.getElementById('<?= $p ?>_q'), box = document.getElementById('results'),
            pid = document.getElementById('<?= $p ?>_pid'), hint = document.getElementById('<?= $p ?>_hint'), timer = null;
        q.addEventListener('input', function () {
            pid.value = '0';
            clearTimeout(timer);
            var text = q.value.trim();
            var len = Array.from ? Array.from(text).length : text.length;
            if (len === 0) { box.innerHTML = ''; return; }
            if (len < 3) {
                box.innerHTML = '';
                var h = document.createElement('div'); h.className = 'sr-hint'; h.textContent = 'حداقل ۳ کاراکتر وارد کنید…';
                box.appendChild(h);
                return;
            }
            timer = setTimeout(function () {
                fetch('api/search.php?q=' + encodeURIComponent(text))
                    .then(function (r) { return r.json(); })
                    .then(function (list) {
                        box.innerHTML = '';
                        list.forEach(function (p) {
                            var d = document.createElement('div'), nm = document.createElement('b');
                            nm.textContent = p.name; d.appendChild(nm);
                            if (p.info) { var sm = document.createElement('small'); sm.textContent = '- ' + p.info; d.appendChild(sm); }
                            d.addEventListener('click', function () {
                                pid.value = p.id; q.value = p.name; box.innerHTML = '';
                                hint.textContent = 'شخص انتخاب شد.';
                                q.dispatchEvent(new CustomEvent('person-picked', {detail: {id: p.id, name: p.name, phone: p.phone || ''}}));
                            });
                            box.appendChild(d);
                        });
                        if (!list.length) { var n = document.createElement('div'); n.textContent = 'موردی پیدا نشد — با «+ شخص جدید» ذخیره‌اش کنید'; n.style.color = '#6b7280'; box.appendChild(n); }
                    });
            }, 250);
        });
        document.addEventListener('click', function (ev) { if (ev.target !== q) box.innerHTML = ''; });
    })();
    </script>
    <?php
}
