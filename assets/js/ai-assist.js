/*
 * دستیار نگارش: زیر هر textarea[data-ai] نوار کوچکی با دکمه‌های ✨ اضافه می‌کند.
 *   data-ai="letter" → «✨ نگارش نامه‌ی رسمی» (از موضوع و گیرنده‌ی همان فرم هم کمک می‌گیرد) + بازنویسی/غلط‌گیری/خلاصه
 *   data-ai="text"   → «✨ رسمی‌تر» ، «✓ غلط‌گیری» ، «⤵ خلاصه»
 *   هر دو: دکمه‌ی «✏️ دستور دلخواه» ← یک کادر باز می‌شود؛ کاربر دستور خودش را می‌نویسد (مثلا «کوتاه‌تر و مهربان‌تر کن») و روی همان متن اجرا می‌شود
 * نتیجه فقط داخل همان کادر گذاشته می‌شود (با دکمه‌ی «↩ برگشت»)؛ چیزی خودکار ذخیره نمی‌شود. بدون کتابخانه‌ی بیرونی.
 */
(function () {
    function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }
    function field(form, name) { var f = form && form.querySelector('[name="' + name + '"]'); return f ? f.value : ''; }

    function setup(ta) {
        if (ta._ai) return; ta._ai = true;
        var kind = ta.getAttribute('data-ai');
        var bar = el('div', 'ai-bar'), msg = el('span', 'ai-msg'), prev = null;
        var crow = el('div', 'ai-custom'), cin = el('input', 'ai-cin'), crun = el('button', 'ai-btn', 'اجرا');
        cin.type = 'text'; cin.maxLength = 500; cin.placeholder = 'دستور دلخواه، مثلا: کوتاه‌تر و مهربان‌تر کن / به انگلیسی ترجمه کن / سه بند بنویس';
        crun.type = 'button'; crow.style.display = 'none'; crow.appendChild(cin); crow.appendChild(crun);
        function btn(label, op, title) {
            var b = el('button', 'ai-btn', label); b.type = 'button'; if (title) b.title = title;
            b.onclick = function () {
                var form = ta.form, text = ta.value.trim();
                if (op !== 'letter' && op !== 'custom' && !text) { msg.textContent = 'اول چیزی در کادر بنویسید.'; return; }
                var data = { op: op, text: text };
                if (op === 'custom') { data.instruction = cin.value.trim(); if (!data.instruction) { msg.textContent = 'دستور را بنویسید.'; cin.focus(); return; } data.subject = field(form, 'subject'); }
                if (op === 'letter') { data.subject = field(form, 'subject'); data.to = field(form, 'recipient_title').trim(); }
                Array.prototype.forEach.call(bar.querySelectorAll('button'), function (x) { x.disabled = true; }); crun.disabled = true;
                msg.textContent = 'در حال نوشتن…';
                fetch('api/ai_assist.php', { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams(data), credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (j) {
                        Array.prototype.forEach.call(bar.querySelectorAll('button'), function (x) { x.disabled = false; }); crun.disabled = false;
                        if (!j.ok) { msg.textContent = '⚠ ' + (j.error || 'خطا'); return; }
                        prev = ta.value; ta.value = j.text; undo.style.display = '';
                        ta.dispatchEvent(new Event('input', { bubbles: true }));
                        msg.textContent = 'انجام شد؛ متن را بخوانید و در صورت نیاز ویرایش کنید.';
                    })
                    .catch(function () { Array.prototype.forEach.call(bar.querySelectorAll('button'), function (x) { x.disabled = false; }); crun.disabled = false; msg.textContent = '⚠ ارتباط با سرور برقرار نشد.'; });
            };
            bar.appendChild(b); return b;
        }
        if (kind === 'letter') btn('✨ نگارش نامه‌ی رسمی', 'letter', 'از موضوع و چند کلمه‌ی شما، متن رسمی می‌نویسد');
        btn(kind === 'letter' ? '✨ رسمی‌تر' : '✨ رسمی‌تر', 'formal', 'بازنویسی به فارسی رسمی');
        btn('✓ غلط‌گیری', 'fix', 'اصلاح املا و نگارش');
        btn('⤵ خلاصه', 'short', 'خلاصه‌کردن');
        var tog = el('button', 'ai-btn', '✏️ دستور دلخواه'); tog.type = 'button'; tog.title = 'دستور خودتان را برای هوش مصنوعی بنویسید';
        tog.onclick = function () { var open = crow.style.display === 'none'; crow.style.display = open ? '' : 'none'; if (open) cin.focus(); };
        bar.appendChild(tog);
        var customRun = btn('', 'custom'); customRun.style.display = 'none';          // دکمه‌ی پنهانِ اجرا (منطق مشترک با بقیه)
        crun.onclick = function () { customRun.click(); };
        cin.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); } });
        var undo = el('button', 'ai-btn', '↩ برگشت'); undo.type = 'button'; undo.style.display = 'none';
        undo.onclick = function () { if (prev !== null) { ta.value = prev; prev = null; undo.style.display = 'none'; msg.textContent = 'متن قبلی برگشت.'; } };
        bar.appendChild(undo); bar.appendChild(msg);
        ta.parentNode.insertBefore(bar, ta.nextSibling);
        ta.parentNode.insertBefore(crow, bar.nextSibling);
    }
    function init(root) { Array.prototype.forEach.call((root || document).querySelectorAll('textarea[data-ai]'), setup); }
    window.crmAiInit = init;
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { init(); }); else init();
})();
