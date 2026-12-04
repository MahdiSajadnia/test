<?php
/**
 * «تحویل جدید» و ویرایش یک مال (?edit=ID) — module_page.php?m=equipment_loans&p=new  (از کارت پرونده: &person=ID)
 * متقاضی با جستجوی زنده از بانک اشخاص (search.php) انتخاب می‌شود؛ مال‌ها فقط از «اموال امانی» و فقط آزادها.
 *
 * غیر قراردادمحور: «معرف ، مدارک تحویل داده شده» مشخصات خود شخص‌اند (روی persons ذخیره می‌شوند)،
 * و هر مالِ تیک‌خورده یک ردیف کاملا مستقل می‌شود (می‌شود بعدا هرکدام را جدا برگرداند/ویرایش/حذف کرد).
 * ثبت تحویل: درخواست‌های «در انتظار» همان شخص (ماژول متقاضی تجهیزات امانی) به «تامین شد» تغییر می‌کنند.
 * بعد از ثبت به کارت پرونده متقاضی می‌رود. (POST: eql_save)
 */
// حالت «درون پرونده»: کارت امانیِ پرونده‌ی شخص این فایل را با inline_person_id صدا می‌زند؛ متقاضی ثابت (همان شخص) و فقط ثبت جدید است.
$inline  = !empty($inline_person_id);
$edit_id = $inline ? 0 : (int)($_GET['edit'] ?? 0);
$err = '';
$form = ['person_id' => 0, 'referrer' => '', 'documents' => '', 'delivered_at' => to_jalali(date('Y-m-d')),
         'days' => (string)eql_default_days(), 'status' => EQL_OUT, 'returned_at' => ''];
$sel = [];                    // مال‌های انتخاب‌شده (شناسه اموال)
$fulfill = null;              // درخواست‌های تیک‌خورده برای «تامین شد» (null = همه تیک بخورند)
$recipient_name = '';

// ---------- ذخیره ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'eql_save') {
    $edit_id = $inline ? 0 : (int)($_POST['item_id'] ?? 0);
    $info = eql_clean_info($_POST);
    $form = [
        'person_id'    => $inline ? (int)$inline_person_id : (int)($_POST['person_id'] ?? 0),
        'referrer'     => $info['referrer'],
        'documents'    => $info['documents'],
        'delivered_at' => trim((string)($_POST['delivered_at'] ?? '')),
        'days'         => trim(fa_to_en((string)($_POST['days'] ?? ''))),
        'status'       => ($edit_id && ($_POST['status'] ?? '') === EQL_BACK) ? EQL_BACK : EQL_OUT,    // وضعیت فقط در ویرایش قابل تغییر است
        'returned_at'  => trim((string)($_POST['returned_at'] ?? '')),
    ];
    // ثبت جدید: چند مال (assets[]) ؛ ویرایش: فقط یک مال (asset_id)
    $sel = $edit_id ? array_filter([(int)($_POST['asset_id'] ?? 0)])
                    : array_values(array_unique(array_filter(array_map('intval', (array)($_POST['assets'] ?? [])))));
    $sel = array_values($sel);
    $fulfill = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['fulfill'] ?? [])))));

    $person = null;
    if ($form['person_id']) {
        $ps = db()->prepare("SELECT * FROM persons WHERE id = ?");
        $ps->execute([$form['person_id']]);
        $person = $ps->fetch();
    }
    $date = $form['delivered_at'] === '' ? date('Y-m-d') : parse_jalali($form['delivered_at']);
    $days = ctype_digit($form['days']) ? (int)$form['days'] : 0;
    $ret  = null;
    if ($form['status'] === EQL_BACK) $ret = $form['returned_at'] === '' ? date('Y-m-d') : parse_jalali($form['returned_at']);

    // مال‌های معتبر: همه‌ی اموال امانیِ موجود؛ برای «در دست متقاضی» فقط آزادها (مالِ همین ردیف در ویرایش آزاد حساب می‌شود)
    $known = [];
    if ($sel) {
        $q = db()->prepare("SELECT id, asset_no, title FROM assets WHERE kind = 'loan' AND id IN (" . implode(',', array_fill(0, count($sel), '?')) . ")");
        $q->execute($sel);
        foreach ($q->fetchAll() as $a) $known[(int)$a['id']] = $a;
    }
    $free = [];
    foreach (eql_available_assets($edit_id) as $a) $free[(int)$a['id']] = true;

    if (!$person)                                  $err = 'متقاضی را از بانک اطلاعات انتخاب کنید (چند حرف از نام را بنویسید و یکی را از لیست بزنید).';
    elseif ($edit_id && !eql_load($edit_id))       $err = 'مورد پیدا نشد (شاید حذف شده باشد).';
    elseif (!$sel)                                 $err = 'حداقل یک مال را انتخاب کنید.';
    elseif (count($known) !== count($sel))         $err = 'یکی از مال‌های انتخابی در اموال امانی پیدا نشد.';
    elseif ($date === false)                       $err = 'تاریخ تحویل معتبر نیست. نمونه: ' . to_jalali(date('Y-m-d'));
    elseif ($days < 1 || $days > 3650)             $err = 'مهلت باید عددی بین ۱ تا ۳۶۵۰ روز باشد.';
    elseif ($form['status'] === EQL_BACK && $ret === false) $err = 'تاریخ بازگشت معتبر نیست. نمونه: ' . to_jalali(date('Y-m-d'));
    elseif ($form['status'] === EQL_BACK && $ret < $date)   $err = 'تاریخ بازگشت نمی‌تواند قبل از تاریخ تحویل باشد.';
    elseif ($form['status'] === EQL_OUT) {
        foreach ($sel as $aid) {
            if (empty($free[$aid])) { $err = '«' . $known[$aid]['title'] . ' (' . $known[$aid]['asset_no'] . ')» هم‌اکنون در دست متقاضی دیگری است و قابل تحویل نیست.'; break; }
        }
    }

    if ($err === '') {
        $pdo = db();
        $n_req = 0;
        try {
            $pdo->beginTransaction();
            $due = eql_due($date, $days);
            eql_save_person_info($form['person_id'], $info);         // معرف / مدارک روی خود شخص
            if ($edit_id) {
                $pdo->prepare("UPDATE equipment_loan_items SET person_id=?, asset_id=?, delivered_at=?, days=?, due_at=?, returned_at=? WHERE id=?")
                    ->execute([$form['person_id'], $sel[0], $date, $days, $due, $form['status'] === EQL_BACK ? $ret : null, $edit_id]);
            } else {
                // هر مال = یک ردیف مستقل
                $ins = $pdo->prepare("INSERT INTO equipment_loan_items (person_id, asset_id, delivered_at, days, due_at, created_by) VALUES (?,?,?,?,?,?)");
                foreach ($sel as $aid) $ins->execute([$form['person_id'], $aid, $date, $days, $due, me_id()]);
                if ($fulfill) $n_req = eql_fulfill_requests($fulfill, $form['person_id']);   // «در انتظار» ← «تامین شد»
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $err = 'ذخیره انجام نشد. دوباره تلاش کنید.';
        }
        if ($err === '') {
            $lg_assets = [];
            if ($sel) { $q = db()->prepare("SELECT asset_no, title FROM assets WHERE id IN (" . implode(',', array_map('intval', $sel)) . ")"); $q->execute(); foreach ($q->fetchAll() as $ar) $lg_assets[] = $ar['title'] . ' (' . $ar['asset_no'] . ')'; }
            log_action($edit_id ? 'ویرایش مال امانی' : 'ثبت تحویل امانی', log_pairs(['شخص' => person_name($person), 'اموال' => implode('، ', $lg_assets), 'تعداد' => count($sel), 'تاریخ تحویل' => $form['delivered_at'], 'معرف' => $form['referrer'], 'مدارک' => $form['documents']]));
            header('Location: person.php?id=' . (int)$form['person_id'] . '&eql_saved=' . count($sel) . ($n_req ? '&eql_req=' . $n_req : '') . '#mod-equipment_loans');
            exit;
        }
    }
    $recipient_name = $person ? person_name($person) : '';
} else {
    // ---------- مقدار اولیه فرم ----------
    $pre = 0;
    if ($edit_id) {
        $L = eql_load($edit_id);
        if ($L) {
            $form['delivered_at'] = to_jalali($L['delivered_at']);
            $form['days']         = (string)$L['days'];
            $form['status']       = $L['returned_at'] ? EQL_BACK : EQL_OUT;
            $form['returned_at']  = $L['returned_at'] ? to_jalali($L['returned_at']) : '';
            $sel = [(int)$L['asset_id']];
            $pre = (int)$L['person_id'];
        } else {
            $edit_id = 0;
        }
    } elseif ($inline) {
        $pre = (int)$inline_person_id;
    } elseif (!empty($_GET['person'])) {
        $pre = (int)$_GET['person'];                       // از کارت پرونده: «تحویل جدید برای این شخص»
    }
    if ($pre) {
        $ps = db()->prepare("SELECT * FROM persons WHERE id = ?");
        $ps->execute([$pre]);
        if ($pp = $ps->fetch()) {
            $form['person_id'] = (int)$pp['id']; $recipient_name = person_name($pp);
            $pi = eql_person_info($pp['id']);
            $form['referrer'] = $pi['referrer']; $form['documents'] = $pi['documents'];
        }
    }
}

// ---------- فهرست مال‌های قابل انتخاب: آزادها + مالِ خود همین ردیف (در ویرایش) ----------
$choices = [];
foreach (eql_available_assets($edit_id) as $a) $choices[(int)$a['id']] = $a;
$missing = array_diff($sel, array_keys($choices));         // مثلا ردیف برگشته‌ای که مالش الان دست دیگری است
if ($missing) {
    $q = db()->prepare("SELECT * FROM assets WHERE kind = 'loan' AND id IN (" . implode(',', array_fill(0, count($missing), '?')) . ")");
    $q->execute(array_values($missing));
    foreach ($q->fetchAll() as $a) $choices[(int)$a['id']] = $a;
    ksort($choices);
}
$is_back = ($form['status'] === EQL_BACK);
?>
<?php if (!$inline): ?><div class="head"><h2><?= $edit_id ? 'ویرایش مال امانی' : 'تحویل جدید' ?></h2></div><?php endif; ?>

<div<?= $inline ? ' style="margin-top:10px"' : ' class="card"' ?>>
    <?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>
    <form method="post" class="stack" autocomplete="off">
        <input type="hidden" name="action" value="eql_save">
        <input type="hidden" name="item_id" value="<?= (int)$edit_id ?>">
        <input type="hidden" name="person_id" id="eql_pid" value="<?= (int)$form['person_id'] ?>">

        <div class="grid">
            <div class="full"<?= $inline ? ' hidden' : '' ?>>
                <label>متقاضی (از بانک اطلاعات) <span class="req">*</span></label>
                <div class="pickrow">
                    <div class="finder">
                        <input type="text" id="eql_q" autocomplete="chrome-off" readonly onfocus="this.removeAttribute('readonly')" value="<?= e($recipient_name) ?>" placeholder="نام و نام خانوادگی، شماره موبایل یا کد ملی را بنویسید و متقاضی را انتخاب کنید...">
                        <div id="results"></div>
                    </div>
                    <?php if (!$inline) person_quick_add_button('pq'); ?>   <!-- «+ شخص جدید»: ذخیره سریع با پاپ‌آپ؛ همان شخص انتخاب می‌شود -->
                </div>
                <span class="hint" id="eql_hint"><?= $form['person_id'] ? 'متقاضی انتخاب شده است. برای تغییر، دوباره جستجو کنید.' : 'اگر متقاضی در بانک اطلاعات نیست، با «+ شخص جدید» همین‌جا ذخیره‌اش کنید.' ?></span>
                <?php if (!$inline) person_quick_add_dialog('eql_q', 'eql_pid', 'eql_hint', 'pq'); ?>
            </div>

            <!-- مشخصات خود شخص (نه قرارداد): با انتخاب متقاضی از پرونده‌اش پر می‌شود و با ثبت، روی همان شخص ذخیره می‌شود -->
            <!-- معرف و مدارک کنار هم (در موبایل زیر هم) -->
            <div>
                <label>معرف</label>
                <input type="text" name="referrer" id="eql_ref" maxlength="200" value="<?= e($form['referrer']) ?>">
            </div>
            <div>
                <label>مدارک تحویل داده شده</label>
                <textarea name="documents" id="eql_docs" rows="1" maxlength="1000" style="resize:vertical" placeholder="مثلا: کپی شناسنامه، کپی کارت ملی، یک فقره چک"><?= e($form['documents']) ?></textarea>
            </div>
            <div class="full"><span class="hint">معرف و مدارک مشخصات خود شخص‌اند؛ برای همه‌ی مال‌هایی که به او داده می‌شود (و در فرم چاپی) یکسان است. «نام پدر» را در پرونده‌ی شخص (ویرایش) وارد کنید.</span></div>

            <?php if (!$edit_id): ?>
            <div class="full" id="eql_reqs_box" hidden>
                <div class="ok" style="background:var(--c-tint);color:var(--c-primary-dark)">
                    <b>درخواست‌های «در انتظار» این شخص</b> (با ثبت تحویل، وضعیت تیک‌خورده‌ها به «تامین شد» تغییر می‌کند):
                    <div id="eql_reqs"></div>
                </div>
            </div>
            <?php endif; ?>

            <div class="full">
                <?php if ($edit_id): ?>
                    <label>مال <span class="req">*</span></label>
                    <select name="asset_id">
                        <?php foreach ($choices as $aid => $a): ?>
                            <option value="<?= (int)$aid ?>" <?= in_array($aid, $sel, true) ? 'selected' : '' ?>><?= e($a['title']) ?> (<?= e($a['asset_no']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                <?php else: ?>
                    <label>مال‌ها (از اموال امانی؛ فقط آن‌هایی که الان دست کسی نیستند) <span class="req">*</span></label>
                    <input type="text" id="eql_filter" autocomplete="off" placeholder="جستجو در مال‌ها: شماره یا عنوان..." style="margin-bottom:6px">
                    <div id="eql_assets" style="max-height:240px;overflow:auto;border:1px solid #d1d5db;border-radius:6px;padding:6px 10px;background:#fff">
                        <?php foreach ($choices as $aid => $a): ?>
                            <label class="eql-asset" style="margin:4px 0">
                                <input type="checkbox" name="assets[]" value="<?= (int)$aid ?>" style="width:auto" <?= in_array($aid, $sel, true) ? 'checked' : '' ?>>
                                <?= e($a['title']) ?> <span class="muted">(<?= e($a['asset_no']) ?><?= $a['category'] ? ' - ' . e($a['category']) : '' ?>)</span>
                            </label>
                        <?php endforeach; ?>
                        <?php if (!$choices): ?><p class="muted">هیچ مال امانیِ آزادی نیست. اول از «اموال ← افزودن اموال امانی» مال ثبت کنید یا منتظر بازگشت مال‌ها باشید.</p><?php endif; ?>
                    </div>
                    <span class="hint">می‌توانید چند مال را همزمان تیک بزنید؛ هرکدام یک ردیف مستقل می‌شود (جدا برمی‌گردد، جدا ویرایش/حذف می‌شود).</span>
                <?php endif; ?>
            </div>

            <div>
                <label>تاریخ تحویل (شمسی)</label>
                <input type="text" name="delivered_at" id="eql_date" value="<?= e($form['delivered_at']) ?>" inputmode="numeric">
            </div>
            <div>
                <label>مهلت (تعداد روز)</label>
                <input type="text" name="days" id="eql_days" value="<?= e($form['days']) ?>" inputmode="numeric">
                <span class="hint" id="eql_due"></span>
            </div>

            <?php if ($edit_id): ?>
            <div>
                <label>وضعیت</label>
                <select name="status" id="eql_status">
                    <?php foreach ([EQL_OUT, EQL_BACK] as $s): ?><option value="<?= e($s) ?>" <?= $form['status'] === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div id="eql_ret_box" <?= $is_back ? '' : 'hidden' ?>>
                <label>تاریخ بازگشت (شمسی)</label>
                <input type="text" name="returned_at" value="<?= e($form['returned_at']) ?>" inputmode="numeric" placeholder="خالی = امروز">
            </div>
            <?php endif; ?>
        </div>

        <button class="btn"><?= $edit_id ? 'ذخیره تغییرات' : 'ثبت تحویل' ?></button>
        <?php if ($edit_id && $form['person_id']): ?><p><a href="person.php?id=<?= (int)$form['person_id'] ?>#mod-equipment_loans">← انصراف</a></p><?php endif; ?>
    </form>
</div>

<script>
(function () {
    var q = document.getElementById('eql_q'), box = document.getElementById('results'),
        pid = document.getElementById('eql_pid'), hint = document.getElementById('eql_hint'), timer = null;
    var reqBox = document.getElementById('eql_reqs_box'), reqList = document.getElementById('eql_reqs');
    var fRef = document.getElementById('eql_ref'), fDocs = document.getElementById('eql_docs');
    var CHECKED = <?= json_encode($fulfill, JSON_UNESCAPED_UNICODE) ?>;        // null = همه تیک بخورند

    // درخواست‌های «در انتظار» شخص انتخاب‌شده (فقط در ثبت جدید)
    function loadReqs() {
        if (!reqBox) return;
        reqList.innerHTML = ''; reqBox.hidden = true;
        var id = parseInt(pid.value, 10);
        if (!id) return;
        fetch('Module/equipment_loans/ajax.php?do=reqs&person=' + id)
            .then(function (r) { return r.json(); })
            .then(function (list) {
                list.forEach(function (r) {
                    var l = document.createElement('label'), c = document.createElement('input');
                    l.style.display = 'block'; l.style.margin = '4px 0';
                    c.type = 'checkbox'; c.name = 'fulfill[]'; c.value = r.id; c.style.width = 'auto';
                    c.checked = CHECKED === null || CHECKED.indexOf(r.id) >= 0;
                    l.appendChild(c); l.appendChild(document.createTextNode(' ' + r.device + ' (درخواست ' + r.date + ')'));
                    reqList.appendChild(l);
                });
                reqBox.hidden = !list.length;
            });
    }
    loadReqs();

    // معرف / مدارکِ ثبت‌شده‌ی شخص انتخاب‌شده را در فرم می‌گذارد (شخص تازه ← خالی)
    function loadInfo() {
        var id = parseInt(pid.value, 10);
        if (!id) return;
        fetch('Module/equipment_loans/ajax.php?do=info&person=' + id)
            .then(function (r) { return r.json(); })
            .then(function (i) { fRef.value = i.referrer || ''; fDocs.value = i.documents || ''; });
    }

    // جستجوی زنده متقاضی (همان search.php)
    q.addEventListener('input', function () {
        pid.value = '0'; loadReqs();                        // با تایپ دوباره، انتخاب قبلی باطل می‌شود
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
                            hint.textContent = 'متقاضی انتخاب شد.';
                            CHECKED = null; loadReqs(); loadInfo();
                        });
                        box.appendChild(d);
                    });
                    if (!list.length) { var n = document.createElement('div'); n.textContent = 'موردی پیدا نشد'; n.style.color = '#6b7280'; box.appendChild(n); }
                });
        }, 250);
    });
    document.addEventListener('click', function (ev) { if (ev.target !== q) box.innerHTML = ''; });
    // شخص تازه‌ذخیره‌شده با پاپ‌آپ «+ شخص جدید»: مثل انتخاب از لیست
    q.addEventListener('person-picked', function () { CHECKED = null; loadReqs(); loadInfo(); });

    // فیلتر مال‌ها (فقط در ثبت جدید)
    var f = document.getElementById('eql_filter');
    if (f) f.addEventListener('input', function () {
        var t = f.value.trim().toLowerCase();
        Array.prototype.forEach.call(document.querySelectorAll('#eql_assets .eql-asset'), function (l) {
            l.style.display = (t === '' || l.textContent.toLowerCase().indexOf(t) >= 0) ? '' : 'none';
        });
    });

    // موعد بازگشت زنده
    var date = document.getElementById('eql_date'), days = document.getElementById('eql_days'), due = document.getElementById('eql_due'), t2 = null;
    function showDue() {
        clearTimeout(t2);
        t2 = setTimeout(function () {
            fetch('Module/equipment_loans/ajax.php?do=due&date=' + encodeURIComponent(date.value) + '&days=' + encodeURIComponent(days.value))
                .then(function (r) { return r.json(); })
                .then(function (r) { due.textContent = r.due ? 'موعد بازگشت: ' + r.due : ''; });
        }, 250);
    }
    date.addEventListener('input', showDue); days.addEventListener('input', showDue); showDue();

    // ویرایش: کادر تاریخ بازگشت فقط برای «برگردانده شده»
    var st = document.getElementById('eql_status'), rb = document.getElementById('eql_ret_box');
    if (st && rb) st.addEventListener('change', function () { rb.hidden = st.value !== <?= json_encode(EQL_BACK, JSON_UNESCAPED_UNICODE) ?>; });
})();
</script>
