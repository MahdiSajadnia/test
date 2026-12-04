/*
 * ویجت چت‌بات: دکمه‌ی شناور پایین-چپ + پاپ‌آپ ریسپانسیو. بدون کتابخانه‌ی بیرونی.
 * چیدمان مثل تلگرام: پیام‌های کاربر سمت چپ، جواب‌های دستیار سمت راست.
 * موبایل: دکمه کوچک است و هنگام تایپ در فیلدهای صفحه پنهان می‌شود؛ پنجره با فاصله از لبه‌ها از پایین باز می‌شود.
 * همه‌ی متن‌ها با textContent ساخته می‌شوند (بدون innerHTML از داده‌ی مدل/دیتابیس) → امن در برابر XSS.
 * تایید پیشنهادها فقط با کلیک کاربر (op=confirm). گام‌های وابسته (مثلا «ساخت شخص» ← «ثبت اهدایی») تا تایید گام قبل غیرفعال‌اند.
 */
(function () {
    var cfg = window.CRM_CHATBOT || {};
    var API = 'api/chatbot.php', chatId = 0, busy = false;
    var KEY = 'crm_cb_chat_' + (cfg.uid || 0);
    var cards = {};                                   // action_id -> {card, ok, no, res, done, dep}

    function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }
    // آیکن‌های خطی هم‌خانواده با نوار کناری (header.php) — امن بدون innerHTML
    function svg(items, size) {
        var s = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        s.setAttribute('viewBox', '0 0 24 24');
        s.setAttribute('width', String(size || 22));
        s.setAttribute('height', String(size || 22));
        s.setAttribute('fill', 'none');
        s.setAttribute('stroke', 'currentColor');
        s.setAttribute('stroke-width', '1.8');
        s.setAttribute('stroke-linecap', 'round');
        s.setAttribute('stroke-linejoin', 'round');
        s.setAttribute('aria-hidden', 'true');
        items.forEach(function (it) {
            var n = document.createElementNS('http://www.w3.org/2000/svg', it[0]);
            Object.keys(it[1]).forEach(function (k) { n.setAttribute(k, String(it[1][k])); });
            s.appendChild(n);
        });
        return s;
    }
    var BOT_PATHS = [
        ['rect', { x: 4, y: 8, width: 16, height: 11, rx: 3 }],
        ['path', { d: 'M12 4v4' }],
        ['circle', { cx: 12, cy: 3.5, r: 1 }],
        ['path', { d: 'M9 13h.01M15 13h.01' }],
        ['path', { d: 'M9.5 16.5h5' }]
    ];
    // آیکن ارسال (سمت چپ در RTL) و آیکن میکروفن (دقیقاً زیر دکمه ارسال)
    var SEND_PATHS = [
        ['path', { d: 'M21 12H5' }],
        ['path', { d: 'M11 6l-6 6 6 6' }]
    ];
    var MIC_PATHS = [
        ['rect', { x: 9, y: 2.5, width: 6, height: 11, rx: 3 }],
        ['path', { d: 'M5 10v1a7 7 0 0 0 14 0v-1' }],
        ['path', { d: 'M12 18v4' }],
        ['path', { d: 'M8 22h8' }]
    ];
    var STOP_PATHS = [
        ['rect', { x: 6, y: 6, width: 12, height: 12, rx: 2, fill: 'currentColor' }]
    ];
    var FILTER_PATHS = [
        ['polygon', { points: '22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3' }]
    ];
    var GO_PATHS = [
        ['path', { d: 'M19 12H5' }],
        ['path', { d: 'M12 5l-7 7 7 7' }]
    ];
    function post(data) {
        return fetch(API, { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams(data), credentials: 'same-origin' })
            .then(function (r) { return r.json(); });
    }
    function postAudio(blob, ext) {
        var fd = new FormData();
        fd.append('op', 'transcribe');
        fd.append('audio', blob, 'voice.' + (ext || 'webm'));
        return fetch(API, { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: fd, credentials: 'same-origin' })
            .then(function (r) { return r.json(); });
    }

    // ---------- ساختار ----------
    var fab = el('button', 'cb-fab'); fab.type = 'button'; fab.title = 'دستیار هوشمند'; fab.setAttribute('aria-label', 'دستیار هوشمند');
    fab.appendChild(svg(BOT_PATHS, 24));
    var panel = el('div', 'cb-panel'); panel.setAttribute('role', 'dialog'); panel.setAttribute('aria-label', 'دستیار هوشمند بانک اطلاعات');
    var head = el('div', 'cb-head');
    var title = el('div', 'cb-title');
    var titleB = el('b'); titleB.appendChild(svg(BOT_PATHS, 18)); titleB.appendChild(document.createTextNode(' دستیار بانک اطلاعات'));
    title.appendChild(titleB);
    if (cfg.name) title.appendChild(el('small', '', cfg.name));
    var btnNew = el('button', 'cb-ibtn', '+'); btnNew.type = 'button'; btnNew.title = 'گفتگوی تازه';
    var btnClose = el('button', 'cb-ibtn', '×'); btnClose.type = 'button'; btnClose.title = 'بستن';
    head.appendChild(title); head.appendChild(btnNew); head.appendChild(btnClose);
    var list = el('div', 'cb-list');
    var sugg = el('div', 'cb-sugg');
    var recbar = el('div', 'cb-recbar'); recbar.hidden = true;
    var recDot = el('span', 'cb-recdot');
    var recTxt = el('span', 'cb-rectxt', '');
    var recCancel = el('button', 'cb-reccancel', 'انصراف'); recCancel.type = 'button';
    recbar.appendChild(recDot); recbar.appendChild(recTxt); recbar.appendChild(recCancel);
    var form = el('div', 'cb-form');
    var input = el('textarea', 'cb-input'); input.rows = 1; input.maxLength = 1000; input.placeholder = 'بنویسید... (ارسال با دکمه)';
    var btns = el('div', 'cb-btns');
    var send = el('button', 'cb-send'); send.type = 'button'; send.title = 'ارسال'; send.setAttribute('aria-label', 'ارسال');
    send.appendChild(svg(SEND_PATHS, 18));
    var mic = el('button', 'cb-mic'); mic.type = 'button'; mic.title = 'ضبط صوت و تبدیل به متن'; mic.setAttribute('aria-label', 'ضبط صوت و تبدیل به متن');
    mic.appendChild(svg(MIC_PATHS, 17));
    btns.appendChild(send); btns.appendChild(mic);
    form.appendChild(input); form.appendChild(btns);
    panel.appendChild(head); panel.appendChild(list); panel.appendChild(sugg); panel.appendChild(recbar); panel.appendChild(form);
    document.body.appendChild(fab); document.body.appendChild(panel);

    // ---------- نمایش ----------
    function scroll() { list.scrollTop = list.scrollHeight; }
    function bubble(role, text) {
        var b = el('div', 'cb-msg cb-' + role);
        String(text).split('\n').forEach(function (line, i) { if (i) b.appendChild(document.createElement('br')); b.appendChild(document.createTextNode(line)); });
        list.appendChild(b); scroll(); return b;
    }
    // لینک فقط وقتی ساخته می‌شود که آدرسی نسبیِ داخلی باشد (بدون پروتکل و بدون //) ؛ هر چیز دیگر نادیده گرفته می‌شود
    function safeUrl(u) { return typeof u === 'string' && u.length > 0 && u.length < 2000 && /^[^\s"'<>\\]+$/.test(u) && !/^[a-z][a-z0-9+.\-]*:/i.test(u) && u.indexOf('//') !== 0; }
    function linkBtn(l, cls) {
        if (!l || !safeUrl(l.url)) return null;
        var a = el('a', cls || 'cb-link');
        a.href = l.url;
        a.appendChild(svg(GO_PATHS, 14));
        a.appendChild(document.createTextNode(' ' + String(l.label || 'باز کردن')));
        return a;
    }
    function block(blk) {
        if (!blk) return;
        if (blk.type === 'filter') filterCard(blk);
        else if (blk.type === 'links') links(blk);
        else table(blk);
    }
    function filterCard(blk) {
        var wrap = el('div', 'cb-flt');
        var hd = el('div', 'cb-flt-head');
        var ttl = el('div', 'cb-flt-title');
        ttl.appendChild(svg(FILTER_PATHS, 15));
        ttl.appendChild(document.createTextNode(' ' + String(blk.title || 'نتیجه فیلتر')));
        hd.appendChild(ttl);
        wrap.appendChild(hd);
        if (blk.count !== null && blk.count !== undefined && !isNaN(Number(blk.count))) {
            var cnt = el('div', 'cb-flt-cnt');
            var num = el('strong', 'cb-flt-num', Number(blk.count).toLocaleString('fa-IR'));
            cnt.appendChild(num);
            cnt.appendChild(document.createTextNode(' مورد یافت شد'));
            wrap.appendChild(cnt);
        }
        if (blk.summary) wrap.appendChild(el('div', 'cb-flt-sum', String(blk.summary)));
        var tags = Array.isArray(blk.tags) ? blk.tags : [];
        if (tags.length) {
            var tg = el('div', 'cb-flt-tags');
            tags.forEach(function (t) { if (t) tg.appendChild(el('span', 'cb-flt-tag', String(t))); });
            if (tg.firstChild) wrap.appendChild(tg);
        }
        if (safeUrl(blk.url)) {
            var go = el('a', 'cb-flt-go');
            go.href = blk.url;
            go.appendChild(document.createTextNode(String(blk.action || 'مشاهده')));
            go.appendChild(svg(GO_PATHS, 15));
            wrap.appendChild(go);
        }
        list.appendChild(wrap); scroll();
    }
    function links(blk) {
        var wrap = el('div', 'cb-tblwrap');
        if (blk.title) wrap.appendChild(el('div', 'cb-tbltitle', blk.title));
        var box = el('div', 'cb-links');
        (blk.items || []).forEach(function (l) { var a = linkBtn(l); if (a) box.appendChild(a); });
        if (!box.firstChild) return;
        wrap.appendChild(box); list.appendChild(wrap); scroll();
    }
    // پشتیبانی فقط برای پیام‌های تاریخچه‌ی قدیمی؛ گزارش‌های جدید همگی کارت فیلتر هستند
    function table(blk) {
        var wrap = el('div', 'cb-tblwrap');
        if (blk.title) wrap.appendChild(el('div', 'cb-tbltitle', blk.title));
        var sc = el('div', 'cb-scroll'), t = el('table', 'cb-tbl'), hr = el('tr');
        (blk.columns || []).forEach(function (c) { hr.appendChild(el('th', '', c)); });
        t.appendChild(hr);
        (blk.rows || []).forEach(function (r) {
            var tr = el('tr');
            (r.c || []).forEach(function (cell, i) {
                var td = el('td');
                if (i === 0 && safeUrl(r.u)) { var a = el('a', '', cell); a.href = r.u; td.appendChild(a); } else td.textContent = cell;
                tr.appendChild(td);
            });
            t.appendChild(tr);
        });
        sc.appendChild(t); wrap.appendChild(sc);
        var lb = linkBtn(blk.link); if (lb) { var lw = el('div', 'cb-links'); lw.appendChild(lb); wrap.appendChild(lw); }
        list.appendChild(wrap); scroll();
    }

    // ----- کارت پیشنهاد (با گام‌های وابسته) -----
    function refreshCards() {
        Object.keys(cards).forEach(function (id) {
            var c = cards[id];
            if (c.done || c.closed) return;
            var blocked = c.dep && cards[c.dep] && !cards[c.dep].done;
            var needs = c.needChoice && !c.chosen;
            c.ok.disabled = !!blocked || c.busy || needs; c.no.disabled = c.busy;
            c.note.textContent = blocked ? 'این گام بعد از تایید گام ' + cards[c.dep].step + ' فعال می‌شود.' : (needs ? 'اول یکی از گزینه‌ها را انتخاب کنید.' : '');
        });
    }
    function confirmCard(id) {
        var c = cards[id];
        return new Promise(function (resolve) {
            if (!c || c.done || c.closed) { resolve(!!(c && c.done)); return; }
            if (c.needChoice && !c.chosen) { c.res.textContent = 'اول یکی از گزینه‌ها (شخص موجود یا ساخت جدید) را انتخاب کنید.'; resolve(false); return; }
            c.busy = true; refreshCards(); c.res.textContent = 'در حال ثبت...';
            var req = { op: 'confirm', action_id: id };
            if (c.needChoice && c.chosen !== 'new') req.use_person_id = c.chosen;
            post(req).then(function (j) {
                c.busy = false;
                if (j.ok) {
                    c.done = true; c.res.textContent = '✅ ' + (j.message || 'انجام شد');
                    if (safeUrl(j.url)) { var l = el('a', '', ' ← مشاهده'); l.href = j.url; c.res.appendChild(l); }
                    c.card.className = 'cb-act cb-done'; c.ok.disabled = true; c.no.disabled = true; c.note.textContent = '';
                } else { c.res.textContent = '❌ ' + (j.error || 'انجام نشد'); }
                refreshCards(); resolve(!!j.ok);
            }).catch(function () { c.busy = false; c.res.textContent = '❌ ارتباط با سرور برقرار نشد'; refreshCards(); resolve(false); });
        });
    }
    function cancelCard(id) {
        var c = cards[id]; if (!c) return;
        c.busy = true; refreshCards();
        post({ op: 'cancel', action_id: id }).then(function () {
            c.busy = false; c.closed = true; c.res.textContent = '🚫 رد شد'; c.card.className = 'cb-act cb-fail'; c.ok.disabled = true; c.no.disabled = true;
            Object.keys(cards).forEach(function (k) { if (cards[k].dep === id && !cards[k].done) { cards[k].closed = true; cards[k].res.textContent = '🚫 رد شد (گام قبل رد شد)'; cards[k].card.className = 'cb-act cb-fail'; cards[k].ok.disabled = true; cards[k].no.disabled = true; } });
            refreshCards();
        });
    }
    function action(a, step, total) {
        if (cards[a.id]) return;
        var card = el('div', 'cb-act');
        card.appendChild(el('div', 'cb-acttitle', (total > 1 ? 'گام ' + step + ' از ' + total + ' — ' : '') + '⚠ پیشنهاد ثبت (هنوز انجام نشده)'));
        var cands = a.cands || [];
        if (cands.length) card.firstChild.textContent = (total > 1 ? 'گام ' + step + ' از ' + total + ' — ' : '') + '⚠ شخصی مشابه در بانک اطلاعات هست؛ انتخاب کنید';
        card.appendChild(el('div', 'cb-actsum', a.summary));
        var pick = null;
        if (cands.length) {
            // کادر انتخاب: یکی از اشخاص موجود، یا ساخت پرونده‌ی جدید
            pick = el('div', 'cb-pick'); var gname = 'cbp' + a.id;
            function opt(val, label, sub, url) {
                var lb = el('label', 'cb-popt'); var r = el('input'); r.type = 'radio'; r.name = gname; r.value = val;
                r.onchange = function () { cards[a.id].chosen = val; refreshCards(); };
                lb.appendChild(r); lb.appendChild(el('span', '', ' ' + label));
                if (sub) lb.appendChild(el('small', '', ' — ' + sub));
                if (safeUrl(url)) { var l = el('a', '', ' ↗'); l.href = url; l.target = '_blank'; l.rel = 'noopener'; lb.appendChild(l); }
                pick.appendChild(lb);
            }
            cands.forEach(function (c) { opt(String(c.id), 'استفاده از «' + c.name + '»', c.sub, c.url); });
            opt('new', '➕ ساخت پرونده‌ی جدید', '', '');
            card.appendChild(pick);
        }
        var note = el('div', 'cb-actnote');
        var row = el('div', 'cb-actrow');
        var ok = el('button', 'cb-yes', '✔ تایید و ثبت'); ok.type = 'button';
        var no = el('button', 'cb-no', '✕ رد'); no.type = 'button';
        var res = el('div', 'cb-actres');
        row.appendChild(ok); row.appendChild(no); card.appendChild(note); card.appendChild(row); card.appendChild(res);
        cards[a.id] = { card: card, ok: ok, no: no, res: res, note: note, done: false, closed: false, busy: false, dep: a.depends || 0, step: step, needChoice: cands.length > 0, chosen: '' };
        ok.onclick = function () { confirmCard(a.id); };
        no.onclick = function () { cancelCard(a.id); };
        list.appendChild(card); scroll();
    }
    // یک دسته پیشنهاد (به ترتیب) + دکمه‌ی «تایید همه»
    function actionBatch(actions) {
        var fresh = (actions || []).filter(function (a) { return !cards[a.id]; });
        if (!fresh.length) return;
        // گام ۱ ممکن است قبلا تایید شده باشد؛ شماره‌ی گام فقط برای نمایش است
        fresh.forEach(function (a, i) { action(a, i + 1, fresh.length); });
        fresh.forEach(function (a) { if (a.depends && !cards[a.depends]) { cards[a.id].dep = 0; } });   // گام قبلیِ انجام‌شده، مانع نیست
        refreshCards();
        if (fresh.length > 1) {
            var all = el('button', 'cb-yes cb-all', '✔ تایید همه (به ترتیب)'); all.type = 'button';
            all.onclick = function () {
                all.disabled = true;
                var chain = Promise.resolve(true);
                fresh.forEach(function (a) { chain = chain.then(function (okSoFar) { return okSoFar ? confirmCard(a.id) : false; }); });
                chain.then(function () { all.disabled = false; });
            };
            list.appendChild(all); scroll();
        }
    }
    function typing(on) {
        var t = list.querySelector('.cb-typing');
        if (on && !t) { t = el('div', 'cb-msg cb-assistant cb-typing', 'در حال فکر کردن…'); list.appendChild(t); scroll(); }
        if (!on && t) list.removeChild(t);
    }

    // ---------- منطق و ضبط ویس تلگرامی (نگه‌داشتن = ضبط، رها کردن = ارسال + پخش در چت) ----------
    var recState = null; // { mr, sr, stream, timer, sec, chunks, srText, srLive, aborted, holdStart, dragCancel, autoSend, finished }
    var voiceBusy = false;
    var PLAY_PATHS = [['polygon', { points: '7 4 19 12 7 20 7 4', fill: 'currentColor' }]];
    var PAUSE_PATHS = [
        ['rect', { x: 6, y: 4, width: 4, height: 16, fill: 'currentColor' }],
        ['rect', { x: 14, y: 4, width: 4, height: 16, fill: 'currentColor' }]
    ];

    function setBusy(b) { busy = b; send.disabled = b; input.disabled = b; mic.disabled = b || voiceBusy; }
    function setMicIcon(isRec) {
        mic.textContent = '';
        mic.appendChild(svg(isRec ? STOP_PATHS : MIC_PATHS, 16));
        mic.classList.toggle('cb-rec', !!isRec);
        mic.classList.remove('cb-dragcancel');
        mic.title = isRec ? 'رها کنید تا ویس ارسال شود' : 'برای ارسال ویس نگه دارید و رها کنید';
    }
    function fmtTime(s) {
        var m = Math.floor(s / 60), r = s % 60;
        return m + ':' + (r < 10 ? '0' : '') + r;
    }
    function showVoiceHint(msg) {
        recbar.className = 'cb-recbar cb-recbar-hint';
        recDot.style.display = 'none';
        recCancel.style.display = 'none';
        recTxt.textContent = msg;
        recbar.hidden = false;
        setTimeout(function () { if (!recState && !voiceBusy) recbar.hidden = true; }, 2600);
    }
    var activeVoice = null;
    function createVoiceBubble(blob, durStr) {
        var b = el('div', 'cb-msg cb-user cb-voice');
        var vrow = el('div', 'cb-vrow');
        var playBtn = el('button', 'cb-vplay'); playBtn.type = 'button'; playBtn.title = 'پخش ویس';
        playBtn.appendChild(svg(PLAY_PATHS, 15));

        var wave = el('div', 'cb-vwave');
        var heights = [7, 13, 18, 11, 21, 15, 9, 19, 14, 22, 12, 17, 10, 16, 20, 13, 8, 15, 11, 14];
        var bars = [];
        heights.forEach(function (h) {
            var bar = el('span', 'cb-vbar');
            bar.style.height = h + 'px';
            wave.appendChild(bar);
            bars.push(bar);
        });

        var dur = el('span', 'cb-vdur', durStr || '0:01');
        vrow.appendChild(playBtn); vrow.appendChild(wave); vrow.appendChild(dur);
        b.appendChild(vrow);

        var cap = el('div', 'cb-vcap', 'در حال تبدیل صدا به متن...');
        b.appendChild(cap);

        if (blob) {
            var aurl = URL.createObjectURL(blob);
            var audio = new Audio(aurl);
            audio.onpause = function () {
                playBtn.textContent = '';
                playBtn.appendChild(svg(PLAY_PATHS, 15));
            };
            audio.onended = function () {
                if (activeVoice === audio) activeVoice = null;
                playBtn.textContent = '';
                playBtn.appendChild(svg(PLAY_PATHS, 15));
                bars.forEach(function (br) { br.classList.remove('on'); });
                dur.textContent = durStr || '0:01';
            };
            audio.ontimeupdate = function () {
                if (!audio.duration || isNaN(audio.duration)) return;
                var pct = audio.currentTime / audio.duration;
                var lit = Math.round(pct * bars.length);
                bars.forEach(function (br, idx) { br.classList.toggle('on', idx < lit); });
                dur.textContent = fmtTime(Math.floor(audio.currentTime));
            };
            playBtn.onclick = function () {
                if (audio.paused) {
                    if (activeVoice && activeVoice !== audio) { try { activeVoice.pause(); } catch (e) {} }
                    activeVoice = audio;
                    audio.play().catch(function () {});
                    playBtn.textContent = '';
                    playBtn.appendChild(svg(PAUSE_PATHS, 15));
                } else {
                    audio.pause();
                }
            };
        } else {
            playBtn.disabled = true;
            playBtn.style.opacity = '.55';
        }

        list.appendChild(b);
        scroll();
        return { bubble: b, cap: cap };
    }
    function submitVoiceText(text, sec, vUi) {
        text = (text || '').trim();
        if (!text) {
            vUi.cap.textContent = 'متنی از صدا تشخیص داده نشد.';
            voiceBusy = false; mic.disabled = busy;
            return;
        }
        vUi.cap.textContent = '«' + text + '»';
        if (busy) {
            input.value = (input.value.trim() ? input.value.trim() + ' ' : '') + text;
            autosize();
            voiceBusy = false; mic.disabled = busy;
            return;
        }
        sugg.style.display = 'none';
        setBusy(true); typing(true);
        post({ op: 'send', message: text, chat_id: chatId, voice_sec: sec || 1 }).then(function (j) {
            typing(false); setBusy(false); voiceBusy = false; mic.disabled = busy;
            if (j.chat_id) { chatId = j.chat_id; try { sessionStorage.setItem(KEY, String(chatId)); } catch (e) {} }
            (j.blocks || []).forEach(block);
            (j.confirmed || []).forEach(function (id) { var c = cards[id]; if (c) { c.done = true; c.closed = true; c.card.className = 'cb-act cb-done'; c.ok.disabled = true; c.no.disabled = true; c.note.textContent = ''; c.res.textContent = '✅ انجام شد'; } });
            if (!j.ok) bubble('error', j.error || 'خطا'); else bubble('assistant', j.reply || '');
            var seen = {}, acts = [];
            (j.actions || []).concat(j.pending || []).forEach(function (a) { if (!seen[a.id]) { seen[a.id] = 1; acts.push(a); } });
            actionBatch(acts);
        }).catch(function () {
            typing(false); setBusy(false); voiceBusy = false; mic.disabled = busy;
            bubble('error', 'ارتباط با سرور برقرار نشد.');
        });
    }
    function stopRecCleanup() {
        if (!recState) return;
        if (recState.timer) { clearInterval(recState.timer); recState.timer = null; }
        if (recState.stream) {
            recState.stream.getTracks().forEach(function (t) { try { t.stop(); } catch (e) {} });
            recState.stream = null;
        }
        setMicIcon(false);
    }
    function finishVoice(st) {
        if (!st || st.finished) return;
        st.finished = true;
        stopRecCleanup();
        recState = null;

        if (st.aborted) {
            if (!st.silentCancel) recbar.hidden = true;
            voiceBusy = false;
            mic.disabled = busy;
            return;
        }

        recbar.hidden = true;
        var mime = st.mime || 'audio/webm';
        var blob = (st.chunks && st.chunks.length) ? new Blob(st.chunks, { type: mime }) : null;
        if (blob && blob.size < 350) blob = null;
        var durSec = Math.max(1, st.sec || Math.round((Date.now() - st.holdStart) / 1000));
        var durStr = fmtTime(durSec);
        var spoken = (st.srText || st.srLive || '').trim();

        if (!blob && spoken.length < 2) {
            showVoiceHint('صدایی دریافت نشد؛ لطفاً هنگام صحبت دکمه میکروفن را نگه دارید.');
            voiceBusy = false;
            mic.disabled = busy;
            return;
        }

        var vUi = createVoiceBubble(blob, durStr);

        if (spoken.length >= 2) {
            submitVoiceText(spoken, durSec, vUi);
            return;
        }

        if (blob) {
            var ext = mime.indexOf('mp4') !== -1 ? 'mp4' : (mime.indexOf('ogg') !== -1 ? 'ogg' : 'webm');
            voiceBusy = true;
            mic.classList.add('cb-busy');
            mic.disabled = true;
            postAudio(blob, ext).then(function (res) {
                mic.classList.remove('cb-busy');
                if (res && res.ok && res.text) {
                    submitVoiceText(res.text, durSec, vUi);
                } else {
                    voiceBusy = false;
                    mic.disabled = busy;
                    vUi.cap.textContent = (res && res.error) ? res.error : 'تبدیل ویس به متن انجام نشد.';
                }
            }).catch(function () {
                mic.classList.remove('cb-busy');
                voiceBusy = false;
                mic.disabled = busy;
                vUi.cap.textContent = 'خطا در ارسال فایل صوتی به سرور.';
            });
        }
    }
    function stopRecording(abortIt, silentCancel) {
        var st = recState;
        if (!st) return;
        st.aborted = !!abortIt;
        st.silentCancel = !!silentCancel;
        if (st.sr) { try { st.sr.stop(); } catch (e) {} st.sr = null; }
        if (st.mr && st.mr.state !== 'inactive') {
            try { st.mr.stop(); } catch (e) { finishVoice(st); }
        } else {
            finishVoice(st);
        }
    }
    function startRecording(startX) {
        if (busy || voiceBusy || recState) return;
        var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
        var hasGUM = !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia && window.MediaRecorder);
        if (!hasGUM && !SR) {
            bubble('error', 'مرورگر از میکروفن پشتیبانی نمی‌کند یا صفحه با HTTPS باز نشده است.');
            return;
        }

        var st = { mr: null, sr: null, stream: null, timer: null, sec: 0, chunks: [], mime: '', srText: '', srLive: '', aborted: false, silentCancel: false, finished: false, holdStart: Date.now(), startX: startX || 0, dragCancel: false };
        recState = st;

        function updateBar() {
            if (st.dragCancel) { recTxt.textContent = 'رها کنید تا ضبط لغو شود'; return; }
            var base = 'در حال ضبط ' + fmtTime(st.sec) + ' — برای ارسال رها کنید';
            recTxt.textContent = st.srLive ? (fmtTime(st.sec) + ' • ' + st.srLive) : base;
        }

        recbar.className = 'cb-recbar';
        recDot.style.display = '';
        recCancel.style.display = '';
        recbar.hidden = false;
        setMicIcon(true);
        updateBar();

        st.timer = setInterval(function () {
            st.sec++;
            updateBar();
            if (st.sec >= 60) stopRecording(false);
        }, 1000);

        if (SR) {
            try {
                var sr = new SR();
                sr.lang = 'fa-IR';
                sr.continuous = true;
                sr.interimResults = true;
                sr.onresult = function (ev) {
                    var fin = '', intr = '';
                    for (var i = 0; i < ev.results.length; i++) {
                        if (ev.results[i].isFinal) fin += ev.results[i][0].transcript + ' ';
                        else intr += ev.results[i][0].transcript;
                    }
                    st.srText = fin.trim();
                    st.srLive = (fin + intr).trim();
                    updateBar();
                };
                sr.onerror = function () {};
                sr.onend = function () { if (!hasGUM) finishVoice(st); };
                sr.start();
                st.sr = sr;
            } catch (e) { st.sr = null; }
        }

        if (hasGUM) {
            navigator.mediaDevices.getUserMedia({ audio: true }).then(function (stream) {
                if (st.finished || st.aborted) {
                    stream.getTracks().forEach(function (t) { t.stop(); });
                    return;
                }
                st.stream = stream;
                var mimes = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg;codecs=opus'];
                var chosen = '';
                for (var i = 0; i < mimes.length; i++) {
                    if (MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(mimes[i])) { chosen = mimes[i]; break; }
                }
                var mr = chosen ? new MediaRecorder(stream, { mimeType: chosen }) : new MediaRecorder(stream);
                st.mime = mr.mimeType || chosen || 'audio/webm';
                st.mr = mr;
                mr.ondataavailable = function (ev) { if (ev.data && ev.data.size > 0) st.chunks.push(ev.data); };
                mr.onstop = function () { finishVoice(st); };
                mr.start(200);
            }).catch(function () {
                if (st.sr) return;
                stopRecording(true);
                bubble('error', 'دسترسی به میکروفن داده نشد یا میکروفن متصل نیست.');
            });
        }
    }

    // ژست نگه‌داشتن و رهاکردن شبیه ویس تلگرام (با پشتیبانی دسکتاپ و موبایل)
    mic.addEventListener('contextmenu', function (e) { e.preventDefault(); });
    mic.addEventListener('pointerdown', function (e) {
        if (e.button && e.button !== 0) return;
        e.preventDefault();
        try { if (mic.setPointerCapture) mic.setPointerCapture(e.pointerId); } catch (err) {}
        startRecording(e.clientX);
    });
    mic.addEventListener('pointermove', function (e) {
        if (!recState || recState.finished) return;
        var moved = Math.abs((e.clientX || 0) - recState.startX) > 85;
        if (moved !== recState.dragCancel) {
            recState.dragCancel = moved;
            mic.classList.toggle('cb-dragcancel', moved);
            recTxt.textContent = moved ? 'رها کنید تا ضبط لغو شود' : ('در حال ضبط ' + fmtTime(recState.sec) + ' — برای ارسال رها کنید');
        }
    });
    function releaseMic(e) {
        if (!recState) return;
        try { if (mic.releasePointerCapture && e.pointerId != null) mic.releasePointerCapture(e.pointerId); } catch (err) {}
        if (recState.dragCancel || e.type === 'pointercancel') {
            stopRecording(true);
            return;
        }
        var held = Date.now() - recState.holdStart;
        if (held < 350) {
            stopRecording(true, true);
            showVoiceHint('برای ضبط ویس، دکمه میکروفن را نگه دارید و پس از صحبت رها کنید.');
            return;
        }
        stopRecording(false);
    }
    mic.addEventListener('pointerup', releaseMic);
    mic.addEventListener('pointercancel', releaseMic);
    recCancel.onclick = function () { stopRecording(true); };
    function sendMsg(text) {
        text = (text || input.value).trim();
        if (!text || busy) return;
        input.value = ''; autosize(); sugg.style.display = 'none';
        bubble('user', text); setBusy(true); typing(true);
        post({ op: 'send', message: text, chat_id: chatId }).then(function (j) {
            typing(false); setBusy(false);
            if (j.chat_id) { chatId = j.chat_id; try { sessionStorage.setItem(KEY, String(chatId)); } catch (e) {} }
            (j.blocks || []).forEach(block);
            (j.confirmed || []).forEach(function (id) { var c = cards[id]; if (c) { c.done = true; c.closed = true; c.card.className = 'cb-act cb-done'; c.ok.disabled = true; c.no.disabled = true; c.note.textContent = ''; c.res.textContent = '✅ انجام شد'; } });
            if (!j.ok) bubble('error', j.error || 'خطا'); else bubble('assistant', j.reply || '');
            // پیشنهادهای این پیام + هر پیشنهاد تاییدنشده‌ای که هنوز نمایش داده نشده (حتی اگر پاسخ با خطا برگشته باشد)
            var seen = {}, acts = [];
            (j.actions || []).concat(j.pending || []).forEach(function (a) { if (!seen[a.id]) { seen[a.id] = 1; acts.push(a); } });
            actionBatch(acts);
        }).catch(function () { typing(false); setBusy(false); bubble('error', 'ارتباط با سرور برقرار نشد.'); });
    }
    function welcome() {
        var w = cfg.welcome || 'سلام! چه کاری برایتان انجام دهم؟';
        bubble('assistant', (cfg.name ? 'سلام ' + cfg.name + '! ' : '') + w.replace(/^سلام!?\s*/, ''));
        sugg.textContent = '';
        (cfg.suggestions || []).forEach(function (s) { var c = el('button', 'cb-chip', s); c.type = 'button'; c.onclick = function () { sendMsg(s); }; sugg.appendChild(c); });
        sugg.style.display = (cfg.suggestions || []).length ? '' : 'none';
    }
    function load() {
        list.textContent = ''; cards = {};
        var saved = 0; try { saved = parseInt(sessionStorage.getItem(KEY) || '0', 10) || 0; } catch (e) {}
        post({ op: 'history', chat_id: saved }).then(function (j) {
            chatId = j.chat_id || 0;
            if (!j.ok || !(j.messages || []).length) { welcome(); return; }
            j.messages.forEach(function (m) { (m.blocks || []).forEach(block); bubble(m.role === 'user' ? 'user' : 'assistant', m.content); });
            actionBatch(j.pending || []);
            sugg.style.display = 'none';
        }).catch(function () { welcome(); });
    }
    var loaded = false;
    function open() { panel.classList.add('cb-open'); fab.classList.add('cb-off'); if (!loaded) { loaded = true; load(); } setTimeout(function () { input.focus(); }, 150); }
    function close() { panel.classList.remove('cb-open'); fab.classList.remove('cb-off'); }
    function autosize() { input.style.height = 'auto'; input.style.height = Math.min(110, input.scrollHeight) + 'px'; }

    fab.onclick = open; btnClose.onclick = close;
    btnNew.onclick = function () { if (busy) return; post({ op: 'new' }).then(function (j) { chatId = j.chat_id || 0; cards = {}; try { sessionStorage.setItem(KEY, String(chatId)); } catch (e) {} list.textContent = ''; welcome(); }); };
    send.onclick = function () { sendMsg(); };
    input.addEventListener('input', autosize);
    // دسکتاپ: Enter = ارسال (Shift+Enter = خط جدید) ؛ موبایل/لمسی: Enter فقط خط جدید می‌زند و ارسال با دکمه است
    function touchy() { return !!(window.matchMedia && (window.matchMedia('(pointer: coarse)').matches || window.matchMedia('(max-width: 700px)').matches)); }
    function setHint() { input.placeholder = touchy() ? 'بنویسید... (ارسال با دکمه)' : 'بنویسید... (Enter = ارسال، Shift+Enter = خط جدید)'; }
    setHint(); window.addEventListener('resize', setHint);
    input.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' || e.isComposing) return;
        if (e.ctrlKey || e.metaKey || (!e.shiftKey && !touchy())) { e.preventDefault(); sendMsg(); }
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && panel.classList.contains('cb-open')) close(); });

    // موبایل: وقتی کاربر داخل یکی از فیلدهای صفحه تایپ می‌کند، دکمه‌ی شناور پنهان شود تا مزاحم نباشد
    // فقط فیلد متنیِ واقعی در صفحه‌ی کوچک؛ رادیو/چک‌باکس/لیست/دکمه (مثل رادیوی «خارجه/وارده») دیگر آیکن را پنهان نمی‌کنند
    function isField(t) {
        if (!t || panel.contains(t) || !window.matchMedia || !window.matchMedia('(max-width: 700px)').matches) return false;
        if (t.tagName === 'TEXTAREA') return true;
        return t.tagName === 'INPUT' && /^(text|search|number|tel|email|url|password|date|datetime-local|time|month|week|)$/i.test(t.getAttribute('type') || 'text');
    }
    document.addEventListener('focusin', function (e) { if (isField(e.target)) fab.classList.add('cb-hide'); });
    document.addEventListener('focusout', function (e) { if (isField(e.target)) fab.classList.remove('cb-hide'); });
})();
