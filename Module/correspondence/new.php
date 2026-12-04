<?php
/**
 * زیرمنوی «نامه جدید» (p=new ؛ ?dir=in = شروع با نوع «وارده») و ویرایش (?edit=ID) — module_page.php?m=correspondence&p=new
 * نوع نامه (خارجه/وارده) با دو دکمه‌ی بالای فرم قابل تغییر است؛ برای «وارده» فیلدهای مخصوص نامه‌ی خروجی (عنوان گیرنده، رونوشت، امضا) پنهان می‌شود
 * و متن نامه اختیاری است. توضیحات (داخلی، در فایل Word چاپ نمی‌شود) و فایل‌های پیوست برای هر دو نوع هست.
 * گیرنده/فرستنده با جستجوی زنده از بانک اطلاعات اشخاص انتخاب می‌شود (search.php).
 * فایل Word ذخیره نمی‌شود؛ بعد از ثبت، کاربر به کارت «مکاتبات» پرونده گیرنده می‌رود و با «دانلود» فایل در لحظه ساخته می‌شود.
 */
// حالت «درون پرونده»: کارت مکاتبات پرونده‌ی شخص این فایل را با inline_person_id صدا می‌زند؛ گیرنده ثابت (همان شخص) و فقط ثبت جدید است.
$inline  = !empty($inline_person_id);
$conf    = corr_conf();
$edit_id = $inline ? 0 : (int)($_GET['edit'] ?? 0);
$err     = '';
$dir_default = (($_GET['dir'] ?? '') === 'in' || ($_GET['p'] ?? '') === 'new_in') ? CORR_IN : CORR_OUT;   // ?dir=in ← وارده (پیوند «+ نامه وارده»)      // از کدام زیرمنو آمده‌ایم (در ویرایش، نوع خود نامه می‌ماند)

// ---------- ذخیره ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'corr_save') {
    $edit_id = $inline ? 0 : (int)($_POST['letter_id'] ?? 0);
    $dir = corr_dir($_POST['direction'] ?? '');
    $is_in = ($dir === CORR_IN);
    $form = [
        'direction'       => $dir,
        'description'     => trim(str_replace("\r", '', (string)($_POST['description'] ?? ''))),
        'person_id'       => $inline ? (int)$inline_person_id : (int)($_POST['person_id'] ?? 0),
        'recipient_title' => mb_substr(trim($_POST['recipient_title'] ?? ''), 0, 60),
        'subject'         => mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($_POST['subject'] ?? ''))), 0, 250),
        'body'            => trim(str_replace("\r", '', (string)($_POST['body'] ?? ''))),
        'cc'              => trim(str_replace("\r", '', (string)($_POST['cc'] ?? ''))),
        'letter_no'       => mb_substr(trim(fa_to_en($_POST['letter_no'] ?? '')), 0, 50),
        'letter_date'     => trim($_POST['letter_date'] ?? ''),
        'signer'          => mb_substr(trim($_POST['signer'] ?? ''), 0, 150),
        'signer_title'    => mb_substr(trim($_POST['signer_title'] ?? ''), 0, 150),
    ];
    if ($is_in) { $form['recipient_title'] = ''; $form['cc'] = ''; $form['signer'] = ''; $form['signer_title'] = ''; }   // مخصوص نامه‌ی خارجه
    $upl = corr_uploaded_list();                                    // فایل‌های پیوست تازه

    $person = null;
    if ($form['person_id']) {
        $ps = db()->prepare("SELECT * FROM persons WHERE id = ?");
        $ps->execute([$form['person_id']]);
        $person = $ps->fetch();
    }
    $date = $form['letter_date'] === '' ? date('Y-m-d') : parse_jalali($form['letter_date']);

    $err = field_check('correspondence', $form);                    // فیلدهای اجباری طبق تنظیمات
    if ($err === '' && !$person)                  $err = ($is_in ? 'فرستنده' : 'گیرنده') . ' را از بانک اطلاعات انتخاب کنید (نام، شماره موبایل یا کد ملی را بنویسید و یکی را از لیست بزنید) یا با «+ شخص جدید» ذخیره‌اش کنید.';
    elseif ($err === '' && $form['body'] === '' && !$is_in) $err = 'متن نامه را بنویسید.';    // نامه‌ی وارده: متن اختیاری (اصل نامه به‌صورت پیوست)
    elseif ($err === '' && $date === false)       $err = 'تاریخ نامه معتبر نیست. نمونه: ' . to_jalali(date('Y-m-d'));
    if ($err === '') $err = corr_files_check($upl);                 // همه‌ی پیوست‌ها قبل از ثبت بررسی می‌شوند

    if ($err === '') {
        if ($edit_id) {
            $own = db()->prepare("SELECT letter_no FROM correspondence WHERE id = ?");
            $own->execute([$edit_id]);
            $old = $own->fetch();
            if (!$old) { $err = 'نامه‌ای که ویرایش می‌کردید دیگر وجود ندارد.'; }
            else {
                $no = $form['letter_no'] !== '' ? $form['letter_no'] : ($old['letter_no'] !== '' ? $old['letter_no'] : corr_next_number($date, $dir));
                db()->prepare("UPDATE correspondence SET person_id=?, direction=?, recipient_title=?, letter_no=?, letter_date=?, subject=?, body=?, cc=?, description=?, signer=?, signer_title=? WHERE id=?")
                    ->execute([$form['person_id'], $dir, $form['recipient_title'], $no, $date, $form['subject'], $form['body'], $form['cc'], $form['description'], $form['signer'], $form['signer_title'], $edit_id]);
                $lid = $edit_id;
                $removed = [];
                foreach ((array)($_POST['remove_files'] ?? []) as $rid) { $rn = corr_file_delete((int)$rid, $lid); if ($rn !== '') $removed[] = $rn; }
                $added = array_merge(corr_files_store($lid, $upl), media_claim('correspondence_files', $lid, $_POST['media_ids'] ?? [], $_POST['media_title'] ?? []));
                log_action('ویرایش نامه ' . $dir, corr_log_text($form, $person, $no, $date, $added, $removed));
            }
        } else {
            $no = $form['letter_no'] !== '' ? $form['letter_no'] : corr_next_number($date, $dir);
            db()->prepare("INSERT INTO correspondence (person_id, direction, recipient_title, letter_no, letter_date, subject, body, cc, description, signer, signer_title, created_by)
                           VALUES (?,?,?,?,?,?,?,?,?,?,?,?)")
                ->execute([$form['person_id'], $dir, $form['recipient_title'], $no, $date, $form['subject'], $form['body'], $form['cc'], $form['description'], $form['signer'], $form['signer_title'], me_id()]);
            $lid = (int)db()->lastInsertId();
            $added = array_merge(corr_files_store($lid, $upl), media_claim('correspondence_files', $lid, $_POST['media_ids'] ?? [], $_POST['media_title'] ?? []));
            log_action('ثبت نامه ' . $dir, corr_log_text($form, $person, $no, $date, $added, []));
        }
        if ($err === '') {
            if ($L = corr_load($lid)) corr_purge_legacy($L);          // فایل Word قدیمیِ ذخیره‌شده (اگر بود) پاک می‌شود
            // بعد از ثبت: کارت «مکاتبات» پرونده گیرنده (دانلود A4/A5 همان‌جاست)
            header('Location: person.php?id=' . (int)$form['person_id'] . '&corr_saved=' . $lid . '#mod-correspondence');
            exit;
        }
    }
    $recipient_name = $person ? person_name($person) : '';
    $form['direction'] = $dir;
} else {
    // ---------- مقدار اولیه فرم ----------
    $form = [
        'direction' => $dir_default, 'description' => '',
        'person_id' => 0, 'recipient_title' => '', 'subject' => '', 'body' => '', 'cc' => '', 'letter_no' => '',
        'letter_date' => to_jalali(date('Y-m-d')), 'signer' => $conf['signer'], 'signer_title' => $conf['signer_title'],
    ];
    foreach (field_defaults('correspondence') as $k => $v) {         // پیش‌فرض‌های تنظیمات (مثلا موضوع ثابت)
        if ($v !== '') $form[$k] = $v;
    }
    $recipient_name = '';

    $pre = 0;
    if ($edit_id) {
        $st = db()->prepare("SELECT * FROM correspondence WHERE id = ?");
        $st->execute([$edit_id]);
        if ($row = $st->fetch()) {
            $row['letter_date'] = to_jalali($row['letter_date']);
            $form = array_intersect_key($row, $form) + $form;
            $pre  = (int)$row['person_id'];
        } else {
            $edit_id = 0;
        }
    } elseif ($inline) {
        $pre = (int)$inline_person_id;
    } elseif (!empty($_GET['person'])) {                             // از کارت پرونده شخص: «نامه جدید برای این شخص»
        $pre = (int)$_GET['person'];
    }
    if ($pre) {
        $ps = db()->prepare("SELECT * FROM persons WHERE id = ?");
        $ps->execute([$pre]);
        if ($pp = $ps->fetch()) {
            $form['person_id'] = (int)$pp['id'];
            $recipient_name    = person_name($pp);
            if ($form['recipient_title'] === '' && $pp['type'] === 'legal' && $form['direction'] === CORR_OUT) $form['recipient_title'] = 'مدیریت محترم';
        }
    }
}
$cur_dir  = corr_dir($form['direction'] ?? $dir_default);
$old_files = $edit_id ? corr_files_of($edit_id) : [];                // پیوست‌های فعلیِ نامه‌ای که ویرایش می‌شود
?>
<?php if (!$inline): ?><div class="head"><h2><?= $edit_id ? 'ویرایش نامه' : ('نامه جدید') ?></h2></div><?php endif; ?>

<div<?= $inline ? ' style="margin-top:10px"' : ' class="card"' ?>>
    <?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>
    <form method="post" class="stack" autocomplete="off" enctype="multipart/form-data" id="corr_form">
        <input type="hidden" name="action" value="corr_save">
        <input type="hidden" name="letter_id" value="<?= $edit_id ?>">
        <input type="hidden" name="person_id" id="corr_pid" value="<?= (int)$form['person_id'] ?>">

        <!-- نوع نامه: خارجه (صادره؛ فایل Word دارد) یا وارده (دریافتی) -->
        <div class="chkgrp" style="margin-top:0">
            <label><input type="radio" name="direction" value="<?= e(CORR_OUT) ?>" <?= $cur_dir === CORR_OUT ? 'checked' : '' ?>> نامه خارجه (صادره)</label>
            <label><input type="radio" name="direction" value="<?= e(CORR_IN) ?>" <?= $cur_dir === CORR_IN ? 'checked' : '' ?>> نامه وارده (دریافتی)</label>
        </div>

        <div class="grid">
            <div class="full"<?= $inline ? ' hidden' : '' ?>>
                <label><span data-out>گیرنده</span><span data-in>فرستنده</span> (از بانک اطلاعات) <span class="req">*</span></label>
                <div class="pickrow">
                    <div class="finder">
                        <input type="text" id="corr_q" autocomplete="chrome-off" readonly onfocus="this.removeAttribute('readonly')" value="<?= e($recipient_name) ?>" placeholder="نام و نام خانوادگی، شماره موبایل یا کد ملی را بنویسید و گیرنده را انتخاب کنید...">
                        <div id="results"></div>
                    </div>
                    <?php if (!$inline) person_quick_add_button('pq'); ?>   <!-- «+ شخص جدید»: ذخیره سریع با پاپ‌آپ؛ همان شخص انتخاب می‌شود -->
                </div>
                <span class="hint" id="corr_hint"><?= $form['person_id'] ? 'گیرنده انتخاب شده است. برای تغییر، دوباره جستجو کنید.' : 'اگر گیرنده در بانک اطلاعات نیست، با «+ شخص جدید» همین‌جا ذخیره‌اش کنید.' ?></span>
                <?php if (!$inline) person_quick_add_dialog('corr_q', 'corr_pid', 'corr_hint', 'pq'); ?>
            </div>

            <div data-out>
                <label>عنوان گیرنده</label>
                <input type="text" name="recipient_title" list="corr_titles" value="<?= e($form['recipient_title']) ?>" placeholder="مثلا: جناب آقای / مدیریت محترم">
                <datalist id="corr_titles"><?php foreach (corr_titles() as $t): ?><option value="<?= e($t) ?>"><?php endforeach; ?></datalist>
            </div>
            <div>
                <label>تاریخ نامه (شمسی)<?= field_star('correspondence', 'letter_date') ?></label>
                <input type="text" name="letter_date" value="<?= e($form['letter_date']) ?>" inputmode="numeric">
            </div>

            <div>
                <label>شماره نامه<?= field_star('correspondence', 'letter_no') ?></label>
                <input type="text" name="letter_no" value="<?= e($form['letter_no']) ?>" inputmode="numeric" placeholder="خالی = خودکار (مثلا <?= e(substr(to_jalali(date('Y-m-d')), 0, 4)) ?>/001)">
            </div>
            <div>
                <label>موضوع<?= field_star('correspondence', 'subject') ?></label>
                <input type="text" name="subject" maxlength="250" value="<?= e($form['subject']) ?>">
            </div>

            <div class="full">
                <label>متن نامه (بدنه) <span class="req" data-out>*</span><span class="muted" data-in>(اختیاری؛ خلاصه یا متن نامه‌ی دریافتی)</span></label>
                <textarea name="body" rows="12" data-ai="letter"><?= e($form['body']) ?></textarea>
                <span class="hint" data-out>هر خط = یک بند. «با سلام و احترام» و «با تشکر و احترام» خودکار در فایل Word می‌آید (قابل تغییر در تنظیمات).</span>
            </div>

            <div class="full">
                <label>توضیحات<?= field_star('correspondence', 'description') ?> <span class="hint">(یادداشت داخلی؛ در فایل Word چاپ نمی‌شود)</span></label>
                <textarea name="description" rows="3" data-ai="text"><?= e($form['description'] ?? '') ?></textarea>
            </div>

            <div class="full">
                <label>فایل‌های پیوست <span class="hint">(اختیاری؛ چند فایل همزمان؛ حداکثر <?= e(file_size_text(file_max_bytes())) ?> برای هر فایل)</span></label>
                <?php if ($old_files): ?>
                    <div style="margin-bottom:6px">
                        <?php foreach ($old_files as $of): ?>
                            <label style="display:flex;gap:6px;font-weight:normal;align-items:center">
                                <input type="checkbox" name="remove_files[]" value="<?= (int)$of['id'] ?>" style="width:auto">
                                <?= e(file_icon($of['ext'])) ?> <?= e($of['original_name']) ?> <span class="muted">(<?= e(file_size_text($of['size'])) ?>)</span> — تیک = حذف
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <input type="file" multiple data-instant accept="<?= e('.' . implode(',.', file_allowed_exts())) ?>"<?= media_prefill_attr() ?>>
            </div>

            <div class="full" data-out>
                <label>رونوشت (هر خط یک گیرنده، اختیاری)</label>
                <textarea name="cc" rows="3" placeholder="مثلا: هیئت مدیره&#10;واحد مالی"><?= e($form['cc']) ?></textarea>
            </div>

            <div data-out>
                <label>امضاکننده</label>
                <input type="text" name="signer" maxlength="150" value="<?= e($form['signer']) ?>">
            </div>
            <div data-out>
                <label>سمت امضاکننده</label>
                <input type="text" name="signer_title" maxlength="150" value="<?= e($form['signer_title']) ?>">
            </div>
        </div>

        <button class="btn" id="corr_btn" data-t-out="<?= $edit_id ? 'ذخیره‌ی نامه' : 'ثبت نامه‌ی خارجه (فایل Word A4 و A5 با دکمه‌ی دانلود)' ?>" data-t-in="<?= $edit_id ? 'ذخیره‌ی نامه' : 'ثبت نامه‌ی وارده' ?>"></button>
        <?php if ($edit_id && $form['person_id']): ?><p><a href="person.php?id=<?= (int)$form['person_id'] ?>#mod-correspondence">← انصراف</a></p><?php endif; ?>
    </form>
</div>

<script>
// نوع نامه: بخش‌های مخصوص «خارجه» (data-out) یا «وارده» (data-in) را نشان/پنهان می‌کند
(function () {
    var form = document.getElementById('corr_form'), btn = document.getElementById('corr_btn');
    function apply() {
        var isIn = form.querySelector('input[name=direction]:checked').value === <?= json_encode(CORR_IN) ?>;
        Array.prototype.forEach.call(form.querySelectorAll('[data-out]'), function (x) { x.style.display = isIn ? 'none' : ''; });
        Array.prototype.forEach.call(form.querySelectorAll('[data-in]'), function (x) { x.style.display = isIn ? '' : 'none'; });
        btn.textContent = btn.getAttribute(isIn ? 'data-t-in' : 'data-t-out');
    }
    Array.prototype.forEach.call(form.querySelectorAll('input[name=direction]'), function (r) { r.addEventListener('change', apply); });
    apply();
})();
// جستجوی زنده گیرنده در بانک اطلاعات (همان search.php صفحه پرونده)
(function () {
    var q = document.getElementById('corr_q'), box = document.getElementById('results'),
        pid = document.getElementById('corr_pid'), hint = document.getElementById('corr_hint'), timer = null;
    q.addEventListener('input', function () {
        pid.value = '0';                                   // با تایپ دوباره، انتخاب قبلی باطل می‌شود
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
                            q.dispatchEvent(new CustomEvent('person-picked', {detail: {id: p.id, name: p.name}}));   // تا دکمه‌ی «ویرایش» دیده شود
                            hint.textContent = 'گیرنده انتخاب شد.';
                        });
                        box.appendChild(d);
                    });
                    if (!list.length) { var n = document.createElement('div'); n.textContent = 'موردی پیدا نشد'; n.style.color = '#6b7280'; box.appendChild(n); }
                });
        }, 250);
    });
    document.addEventListener('click', function (ev) { if (ev.target !== q) box.innerHTML = ''; });
})();
</script>
