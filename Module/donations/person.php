<?php
/**
 * کارت «خیرین» داخل صفحه پرونده هر شخص
 * متغیرهای در دسترس: $id (شناسه شخص) ، $p (اطلاعات شخص)
 */

$unit = setting('donations.unit', 'تومان');
$err  = '';
$form = null;            // مقادیر فرم (برای ویرایش یا نمایش دوباره بعد از خطا)

// ---------- عملیات: ثبت / ویرایش / حذف ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['donation_save', 'donation_delete'])) {

    // حذف
    if ($_POST['action'] === 'donation_delete') {
        $dq = db()->prepare("SELECT * FROM donations WHERE id = ? AND person_id = ?");
        $dq->execute([(int)$_POST['donation_id'], $id]);
        $dold = $dq->fetch() ?: [];
        db()->prepare("DELETE FROM donations WHERE id = ? AND person_id = ?")
            ->execute([(int)$_POST['donation_id'], $id]);
        log_action('حذف مورد اهدایی', log_pairs(['شخص' => person_name($p), 'عنوان' => $dold['title'] ?? '', 'اهدا به' => $dold['donated_to'] ?? '', 'مبلغ' => isset($dold['amount']) && $dold['amount'] !== null ? number_format((float)$dold['amount']) : '', 'تاریخ' => !empty($dold['donated_at']) ? to_jalali($dold['donated_at']) : '']));
        header('Location: person.php?id=' . $id . '#mod-donations');
        exit;
    }

    // ثبت یا ویرایش
    $did  = (int)($_POST['donation_id'] ?? 0);          // 0 = مورد جدید
    $form = [
        'title'      => trim($_POST['title'] ?? ''),
        'context'    => trim($_POST['context'] ?? ''),
        'donated_to' => trim($_POST['donated_to'] ?? ''),
        'amount'     => trim($_POST['amount'] ?? ''),
        'memorial'   => trim($_POST['memorial'] ?? ''),
        'city'       => trim($_POST['city'] ?? ''),
        'donated_at' => trim($_POST['donated_at'] ?? ''),
    ];

    // مبلغ: جداکننده هزارگان حذف می‌شود و فقط عدد پذیرفته می‌شود
    $amount = str_replace([',', '،', '٬', ' '], '', fa_to_en($form['amount']));

    // تاریخ: اگر خالی بود، امروز
    $date = $form['donated_at'] === '' ? date('Y-m-d') : parse_jalali($form['donated_at']);

    // فیلدهای اجباری طبق تنظیمات ماژول (تب «خیرین» > فیلدها)
    $err = field_check('donations', $form);

    if ($err === '' && $amount === '') {
        $amount = '0';                                  // مبلغ اختیاری و خالی = صفر (اگر اجباری بود بالا خطا داده شده)
    }

    if ($err !== '') {
        // خطای فیلد اجباری: متن آن در $err است و پایین نمایش داده می‌شود
    } elseif (!preg_match('/^\d{1,15}$/', $amount)) {
        $err = 'مبلغ اهدایی باید عدد باشد.';
    } elseif ($date === false) {
        $err = 'تاریخ اهدا معتبر نیست. نمونه: ' . to_jalali(date('Y-m-d'));
    } elseif ($date > date('Y-m-d')) {
        $err = 'تاریخ اهدا نمی‌تواند در آینده باشد.';
    } else {
        $data = [$form['title'], $form['context'], $form['donated_to'], $amount,
                 $form['memorial'], $form['city'], $date];
        if ($did) {
            db()->prepare("UPDATE donations SET title = ?, context = ?, donated_to = ?, amount = ?,
                    memorial = ?, city = ?, donated_at = ? WHERE id = ? AND person_id = ?")
                ->execute(array_merge($data, [$did, $id]));
            log_action('ویرایش مورد اهدایی', log_pairs(['شخص' => person_name($p), 'عنوان' => $form['title'], 'اهدا به' => $form['donated_to'], 'مبلغ' => $amount !== null && $amount !== '' ? number_format((float)$amount) : '', 'یادبود' => $form['memorial'], 'شهر' => $form['city'], 'تاریخ' => $date ? to_jalali($date) : '']));
        } else {
            db()->prepare("INSERT INTO donations (title, context, donated_to, amount, memorial, city, donated_at, person_id, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute(array_merge($data, [$id, me_id()]));
            log_action('ثبت مورد اهدایی', log_pairs(['شخص' => person_name($p), 'عنوان' => $form['title'], 'اهدا به' => $form['donated_to'], 'مبلغ' => $amount !== null && $amount !== '' ? number_format((float)$amount) : '', 'یادبود' => $form['memorial'], 'شهر' => $form['city'], 'تاریخ' => $date ? to_jalali($date) : '']));
            // مورد جدید: اگر ماژول اموال فعال است، پیشنهاد افزودن به اموال (دائمی یا امانی) نشان داده می‌شود
            $new_id = (int)db()->lastInsertId();
        }
        header('Location: person.php?id=' . $id . (!empty($new_id) && isset(modules()['assets']) ? '&asset_offer=' . $new_id : '') . '#mod-donations');
        exit;
    }
    $edit_id = $did;                                    // خطا داشت: فرم همان حالت بماند
} else {
    $edit_id = (int)($_GET['edit_donation'] ?? 0);
}

// ---------- مقادیر اولیه فرم ----------
if ($form === null) {
    // مورد جدید
    // مقدار پیش‌فرض هر فیلد طبق تنظیمات ماژول (ثابت / آخرین مقدار ثبت‌شده / امروز)
    $form = field_defaults('donations');

    if ($edit_id) {                                     // ویرایش: مقادیر فعلی
        $st = db()->prepare("SELECT * FROM donations WHERE id = ? AND person_id = ?");
        $st->execute([$edit_id, $id]);
        if ($row = $st->fetch()) {
            $row['donated_at'] = to_jalali($row['donated_at']);
            $form = array_intersect_key($row, $form);
        } else {
            $edit_id = 0;
        }
    }
}

// ---------- لیست و جمع ----------
$st = db()->prepare("SELECT * FROM donations WHERE person_id = ? ORDER BY donated_at DESC, id DESC");
$st->execute([$id]);
$donations = $st->fetchAll();
$total = array_sum(array_column($donations, 'amount'));

// ---------- ارتباط با ماژول اموال ----------
// اموالی که از هر مورد اهدایی ساخته شده‌اند: $linked[شناسه اهدا] = [['kind'=>..,'asset_no'=>..], ...]
// (فقط وقتی ماژول اموال فعال است و ستون donation_id دارد؛ یک کوئری برای همه ردیف‌ها)
$has_assets = isset(modules()['assets']);
$linked = [];
if ($has_assets && $donations) {
    $ids = implode(',', array_map('intval', array_column($donations, 'id')));
    foreach (db()->query("SELECT id, donation_id, kind, asset_no FROM assets WHERE donation_id IN ($ids) ORDER BY id")->fetchAll() as $a) {
        $linked[$a['donation_id']][] = $a;
    }
}
// پیشنهاد بعد از ثبت مورد جدید (?asset_offer=شناسه اهدا): فقط برای اهدای همین شخص
$offer = null;
if ($has_assets && ($oid = (int)($_GET['asset_offer'] ?? 0))) {
    foreach ($donations as $d) { if ((int)$d['id'] === $oid) $offer = $d; }
}

// گزینه‌های لیست‌های کشویی (از تب تنظیمات ماژول). مقدار فعلی رکورد اگر دیگر در لیست نبود، حفظ می‌شود.
$opt = function ($key, $current) {
    $list = donation_list($key);
    if ($current !== '' && !isset($list[$current])) $list[$current] = $current;
    return $list;
};
$contexts = $opt('donations.contexts', $form['context']);
$cities   = $opt('donations.cities', $form['city']);
?>
<!-- بخش تاشو: بسته است، مگر آدرس #mod-donations باشد (از داشبورد) یا در حال ویرایش/خطا باشیم -->
<details class="card fold" id="mod-donations" <?= ($edit_id || $err || $offer) ? 'open' : '' ?>>
    <summary><h3>خیرین (<?= count($donations) ?>)</h3></summary>

    <?php if ($offer): ?>
    <!-- پیشنهاد بعد از ثبت: افزودن همین مورد به اموال (فرم اموال با اطلاعات این مورد پر می‌شود) -->
    <div class="ok" style="margin-bottom:12px">
        <b>«<?= e($offer['title']) ?>» ثبت شد.</b> آیا این مورد را به اموال هم اضافه می‌کنید؟
        <div class="form-actions" style="margin-top:10px">
            <a class="btn ast-pop" href="module_page.php?m=assets&p=add_permanent&from_donation=<?= (int)$offer['id'] ?>">افزودن به اموال دائمی</a>
            <a class="btn ast-pop" href="module_page.php?m=assets&p=add_loan&from_donation=<?= (int)$offer['id'] ?>">افزودن به اموال امانی</a>
            <a class="light btn-clear" href="person.php?id=<?= $id ?>#mod-donations">نه، فعلا نیازی نیست</a>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($donations): ?>
    <div class="wrap">
        <table>
            <tr>
                <th>تاریخ</th><th>عنوان</th><th>زمینه</th><th>اهدا به</th>
                <th>مبلغ (<?= e($unit) ?>)</th><th>توضیحات</th><th>شهرستان</th><th>ثبت‌کننده</th><th>عملیات</th>
            </tr>
            <?php foreach ($donations as $d): ?>
            <tr>
                <td><?= e(to_jalali($d['donated_at'])) ?></td>
                <td><?= e($d['title']) ?></td>
                <td><?= e($d['context']) ?></td>
                <td><?= e($d['donated_to']) ?></td>
                <td><?= number_format((int)$d['amount']) ?></td>
                <td><?= nl2br(e($d['memorial'])) ?></td>
                <td><?= e($d['city']) ?></td>
                <td><?= e(who($d['created_by'])) ?></td>
                <td>
                    <div class="act-btns">
                        <a class="act-btn act-edit" href="person.php?id=<?= $id ?>&edit_donation=<?= $d['id'] ?>#mod-donations">ویرایش</a>
                        <?php if ($has_assets): ?>
                            <?php foreach (($linked[$d['id']] ?? []) as $a): ?>
                                <!-- قبلا به اموال اضافه شده: پاپ‌آپ ویرایش همان مال -->
                                <a class="act-btn act-ok ast-pop" href="module_page.php?m=assets&p=add_<?= e($a['kind']) ?>&edit=<?= (int)$a['id'] ?>" title="ویرایش مال ثبت‌شده (پاپ‌آپ)">✓ اموال <?= $a['kind'] === 'loan' ? 'امانی' : 'دائمی' ?> <?= e($a['asset_no']) ?></a>
                            <?php endforeach; ?>
                            <?php if (empty($linked[$d['id']])): ?>
                                <a class="act-btn act-view ast-pop" title="افزودن به اموال دائمی" href="module_page.php?m=assets&p=add_permanent&from_donation=<?= (int)$d['id'] ?>">+ اموال دائمی</a>
                                <a class="act-btn act-warn ast-pop" title="افزودن به اموال امانی" href="module_page.php?m=assets&p=add_loan&from_donation=<?= (int)$d['id'] ?>">+ اموال امانی</a>
                            <?php endif; ?>
                        <?php endif; ?>
                        <form method="post" action="person.php?id=<?= $id ?>" onsubmit="return confirm('این مورد حذف شود؟')">
                            <input type="hidden" name="action" value="donation_delete">
                            <input type="hidden" name="donation_id" value="<?= $d['id'] ?>">
                            <button class="act-btn act-del del">حذف</button>
                        </form>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <p class="p-sum-line"><b>جمع کل: <?= number_format((int)$total) ?> <?= e($unit) ?></b></p>
    <?php else: ?>
        <p class="muted">هنوز موردی ثبت نشده است.</p>
    <?php endif; ?>

    <!-- فرم ثبت / ویرایش (تاشو) -->
    <details class="subform-box" <?= ($edit_id || $err || !$donations) ? 'open' : '' ?>>
        <summary><?= $edit_id ? 'ویرایش مورد اهدایی' : '+ ثبت مورد اهدایی جدید' ?></summary>
        <?php if ($err): ?><p class="error" style="margin-top:8px"><?= e($err) ?></p><?php endif; ?>

        <form method="post" action="person.php?id=<?= $id ?>#mod-donations" class="stack" style="margin-top:8px">
            <input type="hidden" name="action" value="donation_save">
            <input type="hidden" name="donation_id" value="<?= $edit_id ?>">

            <div class="grid">
                <div>
                    <label>عنوان مشارکت<?= field_star('donations', 'title') ?></label>
                    <input type="text" name="title" value="<?= e($form['title']) ?>" <?= field_required('donations', 'title') ? 'required' : '' ?>>
                </div>
                <div>
                    <label>زمینه مشارکت<?= field_star('donations', 'context') ?></label>
                    <select name="context" <?= field_required('donations', 'context') ? 'required' : '' ?>>
                        <option value="">— انتخاب کنید —</option>
                        <?php foreach ($contexts as $c): ?><option value="<?= e($c) ?>" <?= $form['context'] === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label>اهدا به<?= field_star('donations', 'donated_to') ?></label>
                    <input type="text" name="donated_to" value="<?= e($form['donated_to']) ?>">
                </div>
                <div>
                    <label>مبلغ اهدایی (<?= e($unit) ?>)<?= field_star('donations', 'amount') ?></label>
                    <input type="text" name="amount" value="<?= e($form['amount']) ?>" data-money data-unit="<?= e($unit) ?>" <?= field_required('donations', 'amount') ? 'required' : '' ?> autocomplete="off">
                </div>
                <div>
                    <label>شهرستان<?= field_star('donations', 'city') ?></label>
                    <select name="city" <?= field_required('donations', 'city') ? 'required' : '' ?>>
                        <option value="">— انتخاب کنید —</option>
                        <?php foreach ($cities as $c): ?><option value="<?= e($c) ?>" <?= $form['city'] === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label>تاریخ اهدا (شمسی)<?= field_star('donations', 'donated_at') ?></label>
                    <input type="text" name="donated_at" value="<?= e($form['donated_at']) ?>" inputmode="numeric" autocomplete="off">
                </div>
                <div class="full">
                    <label>توضیحات (یادبود، نیت و...)<?= field_star('donations', 'memorial') ?></label>
                    <textarea name="memorial" rows="4" data-ai="text"><?= e($form['memorial']) ?></textarea>
                </div>
            </div>

            <div class="subform-foot">
                <button class="btn"><?= $edit_id ? 'ذخیره تغییرات' : 'ثبت مورد اهدایی' ?></button>
                <?php if ($edit_id): ?><a class="light" href="person.php?id=<?= $id ?>#mod-donations">انصراف</a><?php endif; ?>
            </div>
        </form>
    </details>

    <?php if ($has_assets): ?>
    <!-- پاپ‌آپ افزودن به اموال: همان فرم ماژول اموال داخل iframe (حالت popup=1 بدون منو) -->
    <dialog id="ast-dlg" style="width:min(780px,96vw);height:min(640px,92vh);height:min(640px,92dvh);max-height:92dvh;padding:0">
        <!-- نوار بالا با دکمه بستن؛ iframe بقیه ارتفاع را می‌گیرد تا فقط یک اسکرول (داخل فرم) داشته باشیم -->
        <div style="display:flex;flex-direction:column;height:100%">
            <div class="dlg-head"><b>اموال</b><button type="button" class="dlg-x" id="ast-x" title="بستن" aria-label="بستن">×</button></div>
            <iframe id="ast-frame" style="flex:1;width:100%;border:0;display:block" title="اموال"></iframe>
        </div>
    </dialog>
    <style>.sep{color:#9ca3af;margin:0 4px}#ast-dlg::backdrop{background:rgba(0,0,0,.45)}</style>
    <script>
    (function () {
        var dlg = document.getElementById('ast-dlg'), fr = document.getElementById('ast-frame');
        if (!dlg || !dlg.showModal) return;                       // مرورگر قدیمی: لینک عادی (بدون پاپ‌آپ) کار می‌کند
        document.addEventListener('click', function (ev) {
            var a = ev.target.closest ? ev.target.closest('a.ast-pop') : null;
            if (!a) return;
            ev.preventDefault();
            fr.src = a.getAttribute('href') + '&popup=1';
            dlg.showModal();
        });
        // پیام از داخل پاپ‌آپ: ذخیره شد (صفحه تازه شود) یا انصراف
        window.addEventListener('message', function (ev) {
            if (ev.origin !== location.origin) return;
            if (ev.data === 'asset_close') { dlg.close(); fr.src = 'about:blank'; }
            if (ev.data === 'asset_saved') { location.href = 'person.php?id=<?= (int)$id ?>#mod-donations'; location.reload(); }
        });
        dlg.addEventListener('click', function (ev) { if (ev.target === dlg) dlg.close(); });
        document.getElementById('ast-x').addEventListener('click', function () { dlg.close(); fr.src = 'about:blank'; });   // کلیک روی پس‌زمینه
    })();
    </script>
    <?php endif; ?>
</details>
