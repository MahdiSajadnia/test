/*
 * رابط کاربری مشترک (بدون کتابخانه‌ی بیرونی و بدون CDN):
 *  ۱) هر input[type=file] به «فیلد آپلود» (کشیدن‌ورها کردن، پیش‌نمایش، حذف تک‌تک فایل) تبدیل می‌شود؛ خود input همان‌جا می‌ماند، پس نام و ارسال فرم تغییری نمی‌کند.
 *  ۲) فرم‌های POST که فایل انتخاب‌شده دارند با XHR ارسال می‌شوند تا نوار پیشرفت واقعی (درصد، حجم، سرعت، لغو) نشان داده شود؛
 *     جواب سرور (بعد از ریدایرکت) جای صفحه می‌نشیند. اگر چیزی خراب شد، فرم به روش عادی ارسال می‌شود. فرم‌های دارای نوار پیشرفت اختصاصی
 *     (آپلود فایل پرونده) دست‌نخورده می‌مانند؛ برای کنار گذاشتن یک فرم: data-noxhr.
 *  ۳) شمارش نرم اعداد درشت داشبورد.
 */
(function () {
    'use strict';
    function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }
    function fa(n) { return String(n).replace(/\d/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; }); }
    function size(b) { return b >= 1048576 ? fa((b / 1048576).toFixed(1)) + ' مگابایت' : b >= 1024 ? fa(Math.round(b / 1024)) + ' کیلوبایت' : fa(b) + ' بایت'; }
    var ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4"/><path d="M7 9l5-5 5 5"/><path d="M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg>';


    /* ---------- آپلود لحظه‌ای (data-instant): فایل به‌محض انتخاب با نوار پیشرفت آپلود می‌شود ----------
       در فرم‌ها: شناسه‌ی فایل در input مخفیِ media_ids[] و عنوان در media_title[شناسه] می‌ماند و با ذخیره‌ی فرم به رکورد وصل می‌شود.
       data-lib: حالت کتابخانه‌ی رسانه (بدون عنوان و فیلد مخفی؛ بعد از پایان همه‌ی آپلودها رویداد media:done) */
    function instant(inp, zone, list, multi) {
        var form = inp.form, lib = inp.hasAttribute('data-lib'), pend = 0, warn = el('div', 'fz-warn');
        var acc = (inp.getAttribute('accept') || '').split(',').map(function (x) { return x.trim().replace(/^\./, '').toLowerCase(); }).filter(Boolean);
        inp.removeAttribute('name'); inp.removeAttribute('required'); zone.appendChild(warn);
        function thumb(ext, file) {
            var th;
            if (file && /^image\//.test(file.type) && window.URL) { th = el('img', 'th'); th.alt = ''; th.src = URL.createObjectURL(file); th.onload = function () { URL.revokeObjectURL(th.src); }; }
            else th = el('span', 'th', (ext || '').slice(0, 4).toUpperCase());
            return th;
        }
        function addItem(o, file) {
            var row = el('div', 'fz-item'), body = el('div', 'fz-b'), meta = el('div', 'fz-m'), nm = el('span', 'n', o.name), sz = el('span', 's', size(o.size)), st = el('span', 'st');
            var ext = (o.ext || (o.name.split('.').pop() || '')).toLowerCase(), title = null, x = el('button', 'x', '×'), bar = el('div', 'pbar'), fill = el('div');
            x.type = 'button'; x.title = 'حذف این فایل'; bar.appendChild(fill);
            if (!lib) {
                title = el('input', 'fz-title'); title.type = 'text'; title.maxLength = 150; title.placeholder = 'عنوان فایل';
                title.value = o.title || o.name.replace(/\.[^.]+$/, '');
                title.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
                body.appendChild(title);
            }
            meta.appendChild(nm); meta.appendChild(sz); meta.appendChild(st); body.appendChild(meta); body.appendChild(bar);
            row.appendChild(thumb(ext, file)); row.appendChild(body); row.appendChild(x); list.appendChild(row); zone.classList.add('has');
            var xhr = null, id = o.id || 0;
            function ready(newId) {
                id = newId; row.classList.add('ok'); st.textContent = 'آپلود شد ✓'; fill.style.width = '100%'; bar.classList.add('done');
                setTimeout(function () { bar.style.display = 'none'; }, 700);
                if (!lib) {
                    var h = el('input'); h.type = 'hidden'; h.name = 'media_ids[]'; h.value = id; row.appendChild(h);
                    title.name = 'media_title[' + id + ']';
                }
            }
            function gone() {
                if (row.parentNode) row.parentNode.removeChild(row);
                if (!list.children.length) zone.classList.remove('has');
            }
            x.onclick = function (ev) {
                ev.preventDefault(); ev.stopPropagation();
                if (xhr) { xhr.abort(); }
                else if (id && !lib) { var d = new FormData(); d.append('op', 'delete'); d.append('src', 'media'); d.append('id', id); var r = new XMLHttpRequest(); r.open('POST', 'api/media_save.php'); r.setRequestHeader('X-Requested-With', 'XMLHttpRequest'); r.send(d); }
                gone();
            };
            if (o.id) { ready(o.id); return; }
            // ---- آپلود ----
            var err = '';
            if (acc.length && acc.indexOf(ext) < 0) err = 'این نوع فایل مجاز نیست.';
            else if (o.size === 0) err = 'فایل خالی است.';
            if (err) { row.classList.add('err'); st.textContent = err; bar.style.display = 'none'; return; }
            pend++; st.textContent = 'در حال آپلود…';
            var fd = new FormData(); fd.append('file', file); if (title && title.value) fd.append('title', title.value);
            xhr = new XMLHttpRequest(); xhr.open('POST', 'api/media_upload.php'); xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            var t0 = Date.now();
            xhr.upload.onprogress = function (ev) {
                if (!ev.lengthComputable) return;
                var p = Math.min(100, Math.round(ev.loaded * 100 / ev.total)); fill.style.width = p + '%';
                st.textContent = p >= 100 ? 'در حال ذخیره…' : fa(p) + '٪';
            };
            function fin() { pend--; xhr = null; if (form) form._pend = Math.max(0, (form._pend || 1) - 1); if (!pend) { warn.textContent = ''; document.dispatchEvent(new CustomEvent('media:done', { detail: { input: inp } })); } }
            xhr.onload = function () {
                var r = null; try { r = JSON.parse(xhr.responseText); } catch (e) {}
                if (xhr.status === 200 && r && r.ok) { ready(r.id); if (title && !title.value) title.value = r.title; }
                else { row.classList.add('err'); st.textContent = (r && r.error) || 'آپلود ناموفق بود.'; bar.style.display = 'none'; }
                fin();
            };
            xhr.onerror = function () { row.classList.add('err'); st.textContent = 'ارتباط با سرور قطع شد.'; bar.style.display = 'none'; fin(); };
            xhr.onabort = function () { fin(); };
            if (form) form._pend = (form._pend || 0) + 1;
            xhr.send(fd);
        }
        inp.addEventListener('change', function () {
            Array.prototype.slice.call(inp.files || []).forEach(function (f) { addItem({ name: f.name, size: f.size }, f); });
            inp.value = '';
        });
        if (form) {
            form.addEventListener('submit', function (e) {
                if (form._pend > 0) { e.preventDefault(); warn.textContent = 'چند لحظه صبر کنید تا آپلود فایل‌ها تمام شود، بعد دوباره ذخیره کنید.'; zone.scrollIntoView({ block: 'center', behavior: 'smooth' }); }
            }, true);
        }
        try { JSON.parse(inp.getAttribute('data-prefill') || '[]').forEach(function (o) { addItem(o); }); } catch (e) {}
    }

    /* ---------- ۱) فیلد آپلود ---------- */
    function upgrade(inp) {
        if (inp._fz || inp.type !== 'file' || inp.hasAttribute('data-plain')) return;
        inp._fz = true;
        var multi = inp.multiple;
        var zone = el('label', 'fz');
        inp.parentNode.insertBefore(zone, inp); zone.appendChild(inp);
        var ui = el('div', 'fz-ui'), ico = el('span', 'fz-ico'), t = el('div', 'fz-t'), head = el('b'), hint = el('small'), btn = el('span', 'fz-btn', 'انتخاب');
        ico.innerHTML = ICON;
        head.textContent = multi ? 'فایل‌ها را بکشید و رها کنید، یا انتخاب کنید' : 'فایل را بکشید و رها کنید، یا انتخاب کنید';
        var acc = (inp.getAttribute('accept') || '').split(',').map(function (x) { return x.trim().replace(/^\./, ''); }).filter(function (x) { return x && x.indexOf('/') < 0; });
        hint.textContent = acc.length ? 'فرمت‌های مجاز: ' + acc.slice(0, 8).join('، ') + (acc.length > 8 ? '، ...' : '') : (inp.getAttribute('accept') ? 'فقط تصویر' : '');
        t.appendChild(head); if (hint.textContent) t.appendChild(hint);
        ui.appendChild(ico); ui.appendChild(t); ui.appendChild(btn);
        var list = el('div', 'fz-list');
        zone.appendChild(ui); zone.appendChild(list);
        if (inp.hasAttribute('data-instant')) { instant(inp, zone, list, multi); return; }

        function render() {
            list.textContent = '';
            var files = Array.prototype.slice.call(inp.files || []);
            zone.classList.toggle('has', files.length > 0);
            files.forEach(function (f, i) {
                var row = el('div', 'fz-item'), th;
                if (/^image\//.test(f.type) && window.URL) { th = el('img', 'th'); th.src = URL.createObjectURL(f); th.alt = ''; th.onload = function () { URL.revokeObjectURL(th.src); }; }
                else { var ext = (f.name.split('.').pop() || '').slice(0, 4).toUpperCase(); th = el('span', 'th', ext); }
                var x = el('button', 'x', '×'); x.type = 'button'; x.title = 'حذف این فایل';
                x.onclick = function (ev) {
                    ev.preventDefault(); ev.stopPropagation();
                    try { var dt = new DataTransfer(); files.forEach(function (g, j) { if (j !== i) dt.items.add(g); }); inp.files = dt.files; } catch (e) { inp.value = ''; }
                    render(); inp.dispatchEvent(new Event('change', { bubbles: true }));
                };
                row.appendChild(th); row.appendChild(el('span', 'n', f.name)); row.appendChild(el('span', 's', size(f.size))); row.appendChild(x);
                list.appendChild(row);
            });
        }
        inp.addEventListener('change', render);
        ['dragenter', 'dragover'].forEach(function (n) { zone.addEventListener(n, function () { zone.classList.add('drag'); }); });
        ['dragleave', 'drop'].forEach(function (n) { zone.addEventListener(n, function () { zone.classList.remove('drag'); }); });
        if (inp.form) inp.form.addEventListener('reset', function () { setTimeout(render, 0); });
        render();
    }
    function initFiles(root) { Array.prototype.forEach.call((root || document).querySelectorAll('input[type=file]'), upgrade); }

    /* ---------- ۲) ارسال با نوار پیشرفت ---------- */
    function hasFile(form) {
        var any = false;
        Array.prototype.forEach.call(form.querySelectorAll('input[type=file]'), function (i) { if (i.files && i.files.length) any = true; });
        return any;
    }
    document.addEventListener('submit', function (e) {
        var f = e.target;
        if (e.defaultPrevented || !f || f.tagName !== 'FORM' || (f.method || '').toLowerCase() !== 'post' || f.hasAttribute('data-noxhr')) return;
        if (!window.FormData || !window.XMLHttpRequest || !hasFile(f)) return;
        var fd;
        try { fd = e.submitter ? new FormData(f, e.submitter) : new FormData(f); } catch (err) { return; }     // مرورگر قدیمی: ارسال عادی
        e.preventDefault();

        var box = el('div', 'upl'), top = el('div', 'upl-top'), ttl = el('b', '', 'در حال ارسال فایل‌ها…'), pct = el('div', 'upl-pct', '۰٪'), cancel = el('button', 'upl-x', 'لغو');
        cancel.type = 'button'; top.appendChild(ttl); top.appendChild(pct); top.appendChild(cancel);
        var bar = el('div', 'pbar'), fill = el('div'); bar.appendChild(fill);
        var info = el('small', '', 'آماده‌سازی…');
        box.appendChild(top); box.appendChild(bar); box.appendChild(info); document.body.appendChild(box);
        var btns = f.querySelectorAll('button[type=submit], input[type=submit]');
        Array.prototype.forEach.call(btns, function (b) { b.disabled = true; });
        function end() { if (box.parentNode) box.parentNode.removeChild(box); Array.prototype.forEach.call(btns, function (b) { b.disabled = false; }); }

        var xhr = new XMLHttpRequest(), t0 = Date.now();
        xhr.open('POST', f.getAttribute('action') || location.href);
        xhr.upload.onprogress = function (ev) {
            if (!ev.lengthComputable) return;
            var p = Math.min(100, Math.round(ev.loaded * 100 / ev.total)), sp = ev.loaded / Math.max(1, (Date.now() - t0) / 1000);
            fill.style.width = p + '%'; pct.textContent = fa(p) + '٪';
            info.textContent = size(ev.loaded) + ' از ' + size(ev.total) + (sp > 0 ? ' — ' + size(sp) + ' در ثانیه' : '');
            if (p >= 100) { ttl.textContent = 'در حال پردازش روی سرور…'; cancel.style.display = 'none'; }
        };
        xhr.onload = function () {
            fill.style.width = '100%'; bar.classList.add('done');
            var url = xhr.responseURL || location.href;                    // آدرس بعد از ریدایرکت (الگوی POST → redirect → GET)
            try { document.open(); document.write(xhr.responseText); document.close(); try { history.replaceState(null, '', url); } catch (x) {} }
            catch (err) { location.href = url; }
        };
        xhr.onerror = function () { end(); try { f.submit(); } catch (err) {} };       // شبکه/سرور جواب نداد: ارسال عادی
        xhr.onabort = end;
        cancel.onclick = function () { xhr.abort(); };
        xhr.send(fd);
    });

    /* ---------- ۳) شمارش نرم اعداد داشبورد ---------- */
    function countUp(node) {
        var raw = node.textContent.trim();
        if (!/^[\d,٬]+$/.test(raw)) return;                              // فقط عدد خالص (واحدهای مثل «م» دست‌نخورده می‌مانند)
        var target = parseInt(raw.replace(/[,٬]/g, ''), 10), sep = raw.indexOf(',') >= 0 ? ',' : (raw.indexOf('٬') >= 0 ? '٬' : '');
        if (!isFinite(target) || target < 2 || target > 1e9) return;
        var t0 = null, dur = 700;
        function fmt(n) { var s = String(n); return sep ? s.replace(/\B(?=(\d{3})+(?!\d))/g, sep) : s; }
        function step(ts) {
            if (t0 === null) t0 = ts;
            var k = Math.min(1, (ts - t0) / dur), v = Math.round(target * (1 - Math.pow(1 - k, 3)));
            node.textContent = fmt(v);
            if (k < 1) requestAnimationFrame(step); else node.textContent = raw;
        }
        node.textContent = fmt(0); requestAnimationFrame(step);
    }
    function initCounts() {
        if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        Array.prototype.forEach.call(document.querySelectorAll('.tile b, .metrics .m b'), countUp);
    }

    /* ---------- ۴) اعتبارسنجی کادرهای جستجو: جلوگیری از جستجوی خالی یا کمتر از ۳ کاراکتر ---------- */
    function initSearchGuard() {
        document.addEventListener('submit', function (e) {
            var f = e.target;
            if (!f || f.tagName !== 'FORM' || (f.method || 'get').toLowerCase() !== 'get') return;
            var q = f.querySelector('input[name="q"]');
            if (!q) return;
            var bar = q.closest ? (q.closest('.searchbar') || q.closest('.ml-bar') || f) : f;
            var oldErr = bar.nextElementSibling && bar.nextElementSibling.classList && bar.nextElementSibling.classList.contains('search-err')
                ? bar.nextElementSibling : null;
            var val = q.value.trim();
            var len = Array.from ? Array.from(val).length : val.length;
            var sub = e.submitter || null;
            // اگر ارسال توسط دکمه‌ای خارج از نوار جستجو (مثل «اعمال فیلتر» در module_list) انجام شده و کادر جستجو خالی است، آزاد است
            var externalSubmit = sub && !bar.contains(sub);
            if (len === 0 && externalSubmit) {
                if (oldErr) oldErr.remove();
                return;
            }
            if (len < 3) {
                e.preventDefault();
                if (!oldErr) {
                    oldErr = el('div', 'search-err');
                    bar.insertAdjacentElement('afterend', oldErr);
                }
                oldErr.textContent = len === 0
                    ? 'برای جستجو عبارت را وارد کنید (حداقل ۳ کاراکتر).'
                    : 'حداقل ۳ کاراکتر برای جستجو وارد کنید.';
                q.focus();
            } else if (oldErr) {
                oldErr.remove();
            }
        });
        document.addEventListener('input', function (e) {
            var q = e.target;
            if (!q || q.name !== 'q' || !q.form || (q.form.method || 'get').toLowerCase() !== 'get') return;
            var bar = q.closest ? (q.closest('.searchbar') || q.closest('.ml-bar') || q.form) : q.form;
            var msg = bar.nextElementSibling;
            if (msg && msg.classList && msg.classList.contains('search-err')) {
                var val = q.value.trim();
                var len = Array.from ? Array.from(val).length : val.length;
                if (len === 0 || len >= 3) msg.remove();
            }
        });
    }

    window.crmUiInit = function (root) { initFiles(root); };
    function boot() {
        initFiles(); initCounts(); initSearchGuard();
        // فیلدهای فایلی که بعدا با جاوااسکریپت ساخته می‌شوند (مثلا «+ افزودن فایل» در فرم پرونده) هم همان‌لحظه ارتقا می‌یابند
        if (window.MutationObserver) new MutationObserver(function (ms) {
            ms.forEach(function (m) { Array.prototype.forEach.call(m.addedNodes, function (n) { if (n.nodeType === 1) { if (n.matches && n.matches('input[type=file]')) upgrade(n); else if (n.querySelectorAll) initFiles(n); } }); });
        }).observe(document.body, { childList: true, subtree: true });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
