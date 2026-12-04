<?php
/**
 * افزودن / ویرایش اموال:
 *   module_page.php?m=assets&p=add_permanent   افزودن اموال دائمی
 *   module_page.php?m=assets&p=add_loan        افزودن اموال امانی (فیلد اضافه: جریمه امانی)
 *   ویرایش: همان صفحه با &edit=ID
 * اقدام POST: asset_save. نوع اموال از کلید صفحه می‌آید (نه از فرم)؛ پس شماره یکتا در همان نوع بررسی می‌شود.
 */
$kinds   = ast_kinds();
$kind    = ast_page_kind();
$loan    = ($kind === 'loan');
$edit_id = (int)($_GET['edit'] ?? 0);
$err     = '';
$popup   = !empty($_GET['popup']);      // داخل پاپ‌آپ (iframe) باز شده؟

// بعد از ذخیره در پاپ‌آپ: به صفحه اصلی خبر می‌دهیم تا پنجره بسته و صفحه تازه شود
if ($popup && isset($_GET['done'])) {
    echo '<p class="ok">' . ($_GET['done'] === 'del' ? 'از اموال حذف شد.' : 'در اموال ثبت شد.') . '</p><script>parent.postMessage("asset_saved", location.origin);</script>';
    return;
}

$blank = ['kind' => $kind, 'asset_no' => '', 'title' => '', 'category' => '',
          'penalty' => '', 'acquired_at' => '', 'price' => '', 'description' => ''];

// ---------- ساخت مال از یک «مورد اهدایی» (پیشنهاد ماژول موارد اهدایی) ----------
// آدرس: ...&p=add_permanent&from_donation=ID . فقط برای مورد جدید؛ مقدارها فقط پیش‌فرض فرم‌اند و قابل تغییرند.
// شناسه اهدا از فرم هم می‌آید (hidden) تا بعد از خطا حفظ شود؛ در هر دو حالت وجودش در دیتابیس بررسی می‌شود.
$from = null;
$from_id = (int)($_POST['donation_id'] ?? $_GET['from_donation'] ?? 0);
if ($from_id && !$edit_id && isset(modules()['donations'])) {
    $st = db()->prepare("SELECT d.*, p.type, p.first_name, p.last_name, p.company_name
                         FROM donations d JOIN persons p ON p.id = d.person_id WHERE d.id = ?");
    $st->execute([$from_id]);
    $from = $st->fetch() ?: null;
}

// ---------- حذف از اموال (دکمه «حذف از اموال» در حالت ویرایش؛ تایید با confirm مرورگر) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'asset_delete') {
    $st = db()->prepare("SELECT * FROM assets WHERE id = ?");
    $st->execute([(int)($_POST['asset_id'] ?? 0)]);
    if ($a = $st->fetch()) {
        $gone = fl_purge('asset_files', $a['id']);                          // فایل‌های پیوست از دیسک پاک می‌شوند
        db()->prepare("DELETE FROM assets WHERE id = ?")->execute([$a['id']]);
        log_action('حذف اموال', log_pairs(['شماره اموال' => $a['asset_no'], 'عنوان' => $a['title'], 'دسته' => $a['category'] ?? '', 'فایل‌های حذف‌شده' => implode('، ', $gone)]));
    }
    if ($popup) { header('Location: module_page.php?m=assets&p=add_' . $kind . '&popup=1&done=del'); exit; }
    header('Location: module_page.php?m=assets&p=list_' . $kind . '&deleted=1');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'asset_save') {
    $edit_id = (int)($_POST['asset_id'] ?? 0);
    $form = [
        'kind'        => $kind,
        'asset_no'    => trim(fa_to_en((string)($_POST['asset_no'] ?? ''))),
        'title'       => mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($_POST['title'] ?? ''))), 0, 150),
        'category'    => mb_substr(trim((string)($_POST['category'] ?? '')), 0, 100),
        'penalty'     => trim((string)($_POST['penalty'] ?? '')),
        'acquired_at' => trim((string)($_POST['acquired_at'] ?? '')),
        'price'       => trim((string)($_POST['price'] ?? '')),
        'description' => trim(str_replace("\r", '', (string)($_POST['description'] ?? ''))),
    ];
    $price   = ast_money($form['price']);
    $penalty = ast_money($form['penalty']);
    $date    = $form['acquired_at'] === '' ? null : parse_jalali($form['acquired_at']);
    $upl     = fl_uploaded_list();                                          // فایل‌های پیوست تازه
    $titles  = array_map('strval', (array)($_POST['file_titles'] ?? []));

    if (!preg_match('/^\d{6}$/', $form['asset_no']))  $err = 'شماره اموال باید دقیقا ۶ رقم باشد.';
    elseif ($form['title'] === '')                        $err = 'عنوان را وارد کنید.';
    elseif ($price === false)                             $err = 'قیمت خرید / اهدا باید عدد باشد.';
    elseif ($loan && $penalty === false) $err = 'جریمه امانی باید عدد باشد.';
    elseif ($date === false)                              $err = 'تاریخ خرید / اهدا معتبر نیست. نمونه: ' . to_jalali(date('Y-m-d'));
    elseif ($date !== null && $date > date('Y-m-d'))      $err = 'تاریخ خرید / اهدا نمی‌تواند در آینده باشد.';
    else {
        // شماره در هر نوع یکتاست
        $dup = db()->prepare("SELECT id FROM assets WHERE kind = ? AND asset_no = ? AND id <> ?");
        $dup->execute([$form['kind'], $form['asset_no'], $edit_id]);
        if ($dup->fetch()) $err = 'شماره ' . $form['asset_no'] . ' قبلا برای یک مورد از «' . $kinds[$form['kind']] . '» ثبت شده است.';
    }

    if ($err === '') $err = fl_check($upl);                                 // همه‌ی فایل‌ها قبل از ثبت بررسی می‌شوند

    if ($err === '') {
        $pen = $loan ? (int)($penalty ?? 0) : 0;                          // جریمه فقط برای امانی
        $data = [$form['kind'], $form['asset_no'], $form['title'], $form['category'], $pen, $date, $price, $form['description']];
        if ($edit_id) {
            db()->prepare("UPDATE assets SET kind=?, asset_no=?, title=?, category=?, penalty=?, acquired_at=?, price=?, description=? WHERE id=?")
                ->execute(array_merge($data, [$edit_id]));
            log_action('ویرایش اموال', log_pairs(['شماره اموال' => $form['asset_no'], 'عنوان' => $form['title'], 'نوع' => $form['kind'], 'دسته' => $form['category'], 'قیمت' => $price !== null && $price !== '' ? number_format((float)$price) : '', 'تاریخ' => $date ? to_jalali($date) : '', 'جریمه' => $pen ?: '']));
        } else {
            db()->prepare("INSERT INTO assets (kind, asset_no, title, category, penalty, acquired_at, price, description, created_by, donation_id) VALUES (?,?,?,?,?,?,?,?,?,?)")
                ->execute(array_merge($data, [me_id(), $from ? (int)$from['id'] : null]));
            log_action('ثبت اموال', log_pairs(['شماره اموال' => $form['asset_no'], 'عنوان' => $form['title'], 'نوع' => $form['kind'], 'دسته' => $form['category'], 'قیمت' => $price !== null && $price !== '' ? number_format((float)$price) : '', 'تاریخ' => $date ? to_jalali($date) : '', 'جریمه' => $pen ?: '', 'از مورد اهدایی' => $from ? (int)$from['id'] : '']));
        }
        // پیوست‌ها: حذف‌های تیک‌خورده + فایل‌های تازه
        $aid = $edit_id ?: (int)db()->lastInsertId();
        $removed = [];
        if ($edit_id) foreach ((array)($_POST['remove_files'] ?? []) as $rid) { $rn = fl_delete('asset_files', $aid, (int)$rid); if ($rn !== '') $removed[] = $rn; }
        $added = fl_store('asset_files', $aid, $upl, $titles);
        $added = array_merge($added, media_claim('asset_files', $aid, $_POST['media_ids'] ?? [], $_POST['media_title'] ?? []));       // فایل‌های لحظه‌ای
        if ($added || $removed) log_action('پیوست اموال ' . $form['asset_no'], log_pairs(['عنوان' => $form['title'], 'افزوده‌شده' => implode('، ', $added), 'حذف‌شده' => implode('، ', $removed)]));
        if ($popup) { header('Location: module_page.php?m=assets&p=add_' . $kind . '&popup=1&done=1'); exit; }
        header('Location: module_page.php?m=assets&p=list_' . $kind . '&saved=1');
        exit;
    }
} else {
    $form = $blank;
    if ($edit_id) {
        $st = db()->prepare("SELECT * FROM assets WHERE id = ?");
        $st->execute([$edit_id]);
        if ($row = $st->fetch()) {
            if ($row['kind'] !== $kind) {                         // رکورد از نوع دیگری است: به صفحه درست برو
                header('Location: module_page.php?m=assets&p=add_' . $row['kind'] . '&edit=' . $edit_id . ($popup ? '&popup=1' : ''));
                exit;
            }
            $row['acquired_at'] = to_jalali($row['acquired_at']);
            $row['penalty']     = (string)$row['penalty'];
            $row['price']       = $row['price'] === null ? '' : (string)$row['price'];
            $form = array_intersect_key($row, $blank);
        } else {
            $edit_id = 0;
        }
    } else {
        $form['asset_no'] = ast_next_no($form['kind']);          // شماره پیشنهادی (قابل تغییر)
        if ($from) {                                             // پیش‌فرض‌ها از مورد اهدایی
            $form['title']       = mb_substr($from['title'], 0, 150);
            $form['acquired_at'] = to_jalali($from['donated_at']);
            $form['price']       = (int)$from['amount'] > 0 ? (string)(int)$from['amount'] : '';
            $form['description'] = trim(($from['memorial'] !== null && $from['memorial'] !== '' ? $from['memorial'] . "\n" : '')
                                   . 'اهدایی از طرف: ' . person_name($from));
        }
    }
}

// گزینه‌های دسته‌بندی؛ مقدار فعلی رکورد اگر دیگر در تنظیمات نبود حفظ می‌شود
$cats = ast_categories($kind);
if ($form['category'] !== '' && !isset($cats[$form['category']])) $cats[$form['category']] = $form['category'];
$unit = ast_unit();
?>
<div class="head"><h2><?= $edit_id ? 'ویرایش ' : 'افزودن ' ?><?= e($kinds[$kind]) ?></h2></div>

<div class="card">
    <?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>
    <?php if ($from): ?>
        <!-- اطلاعات از مورد اهدایی آمده؛ همه قابل تغییرند. دسته‌بندی و شماره را خودتان تعیین کنید. -->
        <p class="ok">این فرم با اطلاعات مورد اهدایی «<?= e($from['title']) ?>» (<?= e(person_name($from)) ?>) پر شده است؛ هر بخش را می‌توانید تغییر دهید.</p>
        <?php
            // قبلا از همین اهدا مالی ساخته شده؟ (ممکن است چند قلم باشد؛ فقط هشدار)
            $dup_a = db()->prepare("SELECT kind, asset_no FROM assets WHERE donation_id = ?");
            $dup_a->execute([(int)$from['id']]);
            foreach ($dup_a->fetchAll() as $da): ?>
            <p class="hint">توجه: قبلا از همین مورد اهدایی «<?= e($kinds[$da['kind']] ?? $da['kind']) ?>» شماره <?= e($da['asset_no']) ?> ساخته شده است.</p>
        <?php endforeach; ?>
    <?php endif; ?>
    <form method="post" class="stack" autocomplete="off" enctype="multipart/form-data">
        <input type="hidden" name="action" value="asset_save">
        <input type="hidden" name="asset_id" value="<?= $edit_id ?>">
        <?php if ($from): ?><input type="hidden" name="donation_id" value="<?= (int)$from['id'] ?>"><?php endif; ?>

        <div class="grid">
            <div>
                <label>شماره (۶ رقمی) <span class="req">*</span></label>
                <input type="text" name="asset_no" id="ast_no" value="<?= e($form['asset_no']) ?>" maxlength="6" inputmode="numeric" pattern="[0-9۰-۹]{6}" required>
                <span class="hint">در هر نوع یکتاست. شماره پیشنهادی بعدی پر شده است؛ قابل تغییر.</span>
            </div>

            <div>
                <label>عنوان <span class="req">*</span></label>
                <input type="text" name="title" maxlength="150" value="<?= e($form['title']) ?>" required>
            </div>
            <div>
                <label>دسته‌بندی</label>
                <?php if ($cats): ?>
                    <select name="category">
                        <option value="">— انتخاب کنید —</option>
                        <?php foreach ($cats as $c): ?><option value="<?= e($c) ?>" <?= $form['category'] === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?>
                    </select>
                <?php else: ?>
                    <input type="text" name="category" maxlength="100" value="<?= e($form['category']) ?>">
                    <span class="hint">فهرست دسته‌بندی‌های «<?= e($kinds[$kind]) ?>» را در «تنظیمات ← ماژول‌ها ← اموال» بسازید تا این‌جا لیست کشویی شود.</span>
                <?php endif; ?>
            </div>

            <div>
                <label>تاریخ خرید / اهدا (شمسی)</label>
                <input type="text" name="acquired_at" value="<?= e($form['acquired_at']) ?>" inputmode="numeric" placeholder="مثلا 1405/01/01">
            </div>
            <div>
                <label>قیمت خرید / اهدا (<?= e($unit) ?>)</label>
                <input type="text" name="price" value="<?= e($form['price']) ?>" data-money data-unit="<?= e($unit) ?>">
            </div>

            <?php if ($loan): ?>
            <div>
                <label>جریمه امانی (<?= e($unit) ?>)</label>
                <input type="text" name="penalty" value="<?= e($form['penalty']) ?>" data-money data-unit="<?= e($unit) ?>">
            </div>
            <?php endif; ?>

            <div class="full">
                <label>توضیحات</label>
                <textarea name="description" rows="4" data-ai="text"><?= e($form['description']) ?></textarea>
            </div>

            <!-- فایل‌های پیوست (مثل فایل‌های پرونده‌ی اشخاص): چند فایل همزمان؛ عنوان اختیاری است (پیش‌فرض نام فایل) -->
            <div class="full">
                <label>فایل‌ها <span class="hint">(عکس مال، فاکتور، گارانتی و ...؛ حداکثر <?= e(file_size_text(file_max_bytes())) ?> برای هر فایل)</span></label>
                <?php $old_files = $edit_id ? fl_list('asset_files', $edit_id) : []; ?>
                <?php foreach ($old_files as $of): ?>
                    <div style="display:flex;gap:8px;align-items:center;margin-bottom:6px;flex-wrap:wrap">
                        <?php if ((file_types()[$of['ext']][0] ?? '') === 'image'): ?>
                            <a href="api/asset_file_get.php?id=<?= (int)$of['id'] ?>" target="_blank" rel="noopener"><img loading="lazy" src="api/asset_file_get.php?id=<?= (int)$of['id'] ?>" alt="" style="width:44px;height:44px;object-fit:cover;border-radius:6px;border:1px solid #d1d5db"></a>
                        <?php else: ?><span style="font-size:24px"><?= e(file_icon($of['ext'])) ?></span><?php endif; ?>
                        <a href="api/asset_file_get.php?id=<?= (int)$of['id'] ?>&dl=1"><b><?= e($of['title']) ?></b></a>
                        <span class="muted"><?= e($of['original_name']) ?> (<?= e(file_size_text((int)$of['size'])) ?>)</span>
                        <label style="font-weight:normal;display:inline-flex;gap:4px;align-items:center;margin:0"><input type="checkbox" name="remove_files[]" value="<?= (int)$of['id'] ?>" style="width:auto"> حذف</label>
                    </div>
                <?php endforeach; ?>
                <input type="file" multiple data-instant accept="<?= e('.' . implode(',.', file_allowed_exts())) ?>"<?= media_prefill_attr() ?>>
            </div>
        </div>

        <button class="btn"><?= $edit_id ? 'ذخیره تغییرات' : 'ثبت اموال' ?></button>
        <?php if ($popup): ?>
            <p><a href="#" onclick="parent.postMessage('asset_close', location.origin); return false;">انصراف و بستن</a></p>
        <?php else: ?>
            <p><a href="module_page.php?m=assets&p=list_<?= e($kind) ?>">← بازگشت به لیست</a></p>
        <?php endif; ?>
    </form>
    <?php if ($edit_id): ?>
    <!-- فرم جدا (فرم تو در تو مجاز نیست): حذف با تایید -->
    <form method="post" style="margin-top:10px" onsubmit="return confirm('این مورد از اموال حذف شود؟ این کار قابل بازگشت نیست.')">
        <input type="hidden" name="action" value="asset_delete">
        <input type="hidden" name="asset_id" value="<?= (int)$edit_id ?>">
        <button class="del" style="width:100%;padding:9px">حذف از اموال</button>
    </form>
    <?php endif; ?>
</div>
