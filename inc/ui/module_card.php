<?php
/**
 * کارت پرونده، تنظیمات و کارت داشبورد عمومی برای «ماژول‌های ساده‌ی وابسته به شخص»
 * (مثل حمایت دارویی و حمایت معیشتی): ماژول فقط جدول و fields را در module.php تعریف می‌کند
 * و سه فایل یک‌خطی (person.php ، settings.php ، home.php) این توابع را صدا می‌زنند؛ هیچ کد تکراری لازم نیست.
 *
 * کلیدهای module.php که این توابع می‌خوانند:
 *   name ، title ، table (ستون‌های id و person_id و created_by لازم است) ، fields (kind: text | textarea | number | date | select)
 *   unit (تابع/رشته: واحد مبلغ) ، noun (اختیاری: «مورد» در متن‌ها ؛ مثلا «مورد حمایت»)
 * فیلد date با mode=today در فرم جدید تاریخ امروز را پر می‌کند (field_defaults)؛ تاریخ خالی هم هنگام ذخیره «امروز» می‌شود.
 * اقدام‌های POST با نام ماژول یکتا می‌شوند: NAME_save ، NAME_delete ؛ ویرایش: person.php?id=..&edit_NAME=ID
 */

// واحد مبلغ ماژول
/**
 * متن کامل جزئیات یک ردیف ماژول برای لاگ (و در نتیجه پیام‌رسان‌ها): «دارو: ... | کد رهگیری: ... | مبلغ حمایت: ... تومان»
 * $vals مقدارهای ذخیره‌شده (کلید فیلد ← مقدار)؛ با $old (ردیف قبلی) در ویرایش فقط فیلدهای تغییرکرده به‌صورت «قبل ← بعد» می‌آیند.
 */
/**
 * لیست کشویی «تغییر سریع» برای فیلد select با 'inline' => true در module.php (مثل «وضعیت» متقاضی‌ها)
 * با تغییر مقدار، همان لحظه با XHR به api/inline_update.php ذخیره می‌شود؛ نیازی به فرم ویرایش نیست.
 */
function mc_inline_select(array $m, $k, array $def, array $row)
{
    static $js = false;
    $cur = (string)($row[$k] ?? '');
    $opts = $def['options'] ?? [];
    if ($cur !== '' && !isset($opts[$cur])) $opts = [$cur => $cur] + $opts;           // مقدار قدیمیِ خارج از لیست هم دیده شود
    $h = '<select class="inl" data-m="' . e($m['name']) . '" data-id="' . (int)$row['id'] . '" data-k="' . e($k) . '" data-old="' . e($cur) . '" style="width:auto;padding:4px 8px">';
    foreach ($opts as $v => $l) $h .= '<option value="' . e($v) . '"' . ((string)$v === $cur ? ' selected' : '') . '>' . e($l) . '</option>';
    $h .= '</select>';
    if (!$js) {
        $js = true;
        $h .= '<script>document.addEventListener("change",function(ev){var s=ev.target;if(!s.classList||!s.classList.contains("inl"))return;'
            . 'var fd=new URLSearchParams({m:s.dataset.m,id:s.dataset.id,k:s.dataset.k,v:s.value});s.disabled=true;'
            . 'fetch("api/inline_update.php",{method:"POST",headers:{"X-Requested-With":"XMLHttpRequest","Content-Type":"application/x-www-form-urlencoded"},body:fd,credentials:"same-origin"})'
            . '.then(function(r){return r.json()}).then(function(j){s.disabled=false;if(j.ok){s.dataset.old=s.value;s.style.outline="2px solid #16a34a";setTimeout(function(){s.style.outline=""},1200)}else{s.value=s.dataset.old;alert(j.error||"ذخیره نشد")}})'
            . '.catch(function(){s.disabled=false;s.value=s.dataset.old;alert("ارتباط با سرور برقرار نشد")});});</script>';
    }
    return $h;
}

function mc_log_text(array $m, array $vals, array $old = null)
{
    $unit = isset($m['unit']) && is_callable($m['unit']) ? (string)($m['unit'])() : '';
    $fmt = function ($def, $v) use ($unit) {
        $v = (string)$v;
        if ($v === '') return '';
        $k = $def['kind'] ?? 'text';
        if ($k === 'date')   return to_jalali($v);
        if ($k === 'number') return number_format((float)$v) . ($unit !== '' ? ' ' . $unit : '');
        return $v;
    };
    $pairs = [];
    foreach ($m['fields'] as $k => $def) {
        $new = array_key_exists($k, $vals) ? $fmt($def, $vals[$k]) : '';
        if ($old === null) { $pairs[$def['label']] = $new; continue; }
        $was = $fmt($def, $old[$k] ?? '');
        if ($was !== $new) $pairs[$def['label']] = ($was === '' ? '-' : $was) . ' ← ' . ($new === '' ? '-' : $new);
    }
    $t = log_pairs($pairs);
    return $t !== '' ? $t : 'بدون تغییر در مقادیر';
}

function mc_unit(array $m)
{
    return isset($m['unit']) ? (is_callable($m['unit']) ? ($m['unit'])() : (string)$m['unit']) : '';
}

// عنوان ستون بدون توضیح داخل پرانتز (برای پیام خطا)
function mc_label($def)
{
    return preg_replace('/\s*\(.*\)$/u', '', (string)$def['label']);
}

// اعتبارسنجی و تبدیل مقدارهای فرم یک ماژول (مشترک بین کارت پرونده و صفحه‌ی «جدید»)
// $form = [کلید فیلد => متن خام] ؛ $err با مرجع برمی‌گردد ('' = بدون خطا) ؛ خروجی: [کلید => مقدار آماده‌ی ذخیره]
function mc_parse(array $m, array $form, &$err)
{
    $name   = $m['name'];
    $fields = $m['fields'];
    $err    = field_check($name, $form);                       // اجباری‌ها طبق تنظیمات ماژول
    $vals   = [];
    if ($err !== '') return $vals;
    foreach ($fields as $k => $def) {
        $kind = $def['kind'] ?? 'text';
        $v    = $form[$k];
        if ($kind === 'number') {                              // جداکننده هزارگان حذف؛ خالی = ۰
            $n = str_replace([',', '،', '٬', ' '], '', fa_to_en($v));
            if ($n === '') $n = '0';
            if (!preg_match('/^\d{1,15}$/', $n)) { $err = '«' . mc_label($def) . '» باید عدد باشد.'; break; }
            $vals[$k] = $n;
        } elseif ($kind === 'date') {                          // خالی = امروز
            $g = $v === '' ? date('Y-m-d') : parse_jalali($v);
            if ($g === false) { $err = '«' . mc_label($def) . '» معتبر نیست. نمونه: ' . to_jalali(date('Y-m-d')); break; }
            if ($g > date('Y-m-d')) { $err = '«' . mc_label($def) . '» نمی‌تواند در آینده باشد.'; break; }
            $vals[$k] = $g;
        } else {
            $vals[$k] = $v;
        }
    }
    return $vals;
}

// یک کادر فرم (برچسب + ورودی) برای فیلد $k ماژول؛ $val = مقدار فعلی
function mc_field_html(array $m, $k, array $def, $val, $unit)
{
    $name = $m['name'];
    $kind = $def['kind'] ?? 'text';
    $val  = (string)$val;
    $req  = field_required($name, $k) ? 'required' : '';
    ?>
    <div<?= $kind === 'textarea' ? ' class="full"' : '' ?>>
        <label><?= e($def['label']) ?><?= ($kind === 'number' && $unit !== '') ? ' (' . e($unit) . ')' : '' ?><?= field_star($name, $k) ?></label>
        <?php if ($kind === 'textarea'): ?>
            <textarea name="<?= e($k) ?>" rows="4" data-ai="text" <?= $req ?>><?= e($val) ?></textarea>
        <?php elseif ($kind === 'select'): $opts = field_options($def); if ($val !== '' && !isset($opts[$val])) $opts[$val] = $val; ?>
            <select name="<?= e($k) ?>" <?= $req ?>>
                <option value="">— انتخاب کنید —</option>
                <?php foreach ($opts as $ov => $ol): ?><option value="<?= e($ov) ?>" <?= $val === (string)$ov ? 'selected' : '' ?>><?= e($ol) ?></option><?php endforeach; ?>
            </select>
        <?php else: ?>
            <input type="text" name="<?= e($k) ?>" value="<?= e($val) ?>" autocomplete="off" <?= $req ?>
                   <?= $kind === 'number' ? 'data-money data-unit="' . e($unit) . '"' : ($kind === 'date' ? 'inputmode="numeric"' : '') ?>>
        <?php endif; ?>
    </div>
    <?php
}

// کارت داخل پرونده شخص (تاشو، با آدرس #mod-NAME) ؛ داخل person.php با render_file اجرا می‌شود، پس می‌تواند ریدایرکت کند
function module_card(array $m, $id, array $p)
{
    $id     = (int)$id;
    $name   = $m['name'];
    $table  = $m['table'];
    $fields = $m['fields'];
    $unit   = mc_unit($m);
    $noun   = $m['noun'] ?? 'مورد';
    $save   = $name . '_save';
    $delete = $name . '_delete';
    $self   = 'person.php?id=' . $id . '#mod-' . $name;
    $err    = '';
    $form   = null;
    $act    = $_SERVER['REQUEST_METHOD'] === 'POST' ? (string)($_POST['action'] ?? '') : '';

    // ---------- حذف ----------
    if ($act === $delete) {
        $old_st = db()->prepare("SELECT * FROM `$table` WHERE id = ? AND person_id = ?");
        $old_st->execute([(int)($_POST['rid'] ?? 0), $id]);
        $old_row = $old_st->fetch() ?: [];
        db()->prepare("DELETE FROM `$table` WHERE id = ? AND person_id = ?")->execute([(int)($_POST['rid'] ?? 0), $id]);
        log_action('حذف ' . $noun . ' (' . $m['title'] . ')', 'شخص: ' . person_name($p) . ' | ' . mc_log_text($m, $old_row));
        header('Location: ' . $self);
        exit;
    }

    // ---------- ثبت / ویرایش ----------
    if ($act === $save) {
        $rid  = (int)($_POST['rid'] ?? 0);                 // 0 = مورد جدید
        $form = [];
        foreach ($fields as $k => $def) $form[$k] = trim((string)($_POST[$k] ?? ''));

        $vals = mc_parse($m, $form, $err);                 // اجباری‌ها طبق تنظیمات ماژول + تبدیل عدد/تاریخ
        if ($err === '') {
            $cols = array_keys($vals);                     // کلیدها از تعریف ماژول‌اند (نه از کاربر)
            if ($rid) {
                $old_st = db()->prepare("SELECT * FROM `$table` WHERE id = ? AND person_id = ?");
                $old_st->execute([$rid, $id]);
                $old_row = $old_st->fetch() ?: [];
                db()->prepare("UPDATE `$table` SET " . implode(', ', array_map(function ($c) { return "`$c` = ?"; }, $cols)) . " WHERE id = ? AND person_id = ?")
                    ->execute(array_merge(array_values($vals), [$rid, $id]));
                log_action('ویرایش ' . $noun . ' (' . $m['title'] . ')', 'شخص: ' . person_name($p) . ' | ' . mc_log_text($m, $vals, $old_row));
            } else {
                db()->prepare("INSERT INTO `$table` (" . implode(', ', array_map(function ($c) { return "`$c`"; }, $cols)) . ", person_id, created_by) VALUES ("
                    . implode(', ', array_fill(0, count($cols), '?')) . ", ?, ?)")
                    ->execute(array_merge(array_values($vals), [$id, me_id()]));
                log_action('ثبت ' . $noun . ' (' . $m['title'] . ')', 'شخص: ' . person_name($p) . ' | ' . mc_log_text($m, $vals));
            }
            header('Location: ' . $self);
            exit;
        }
        $edit_id = $rid;                                   // خطا داشت: فرم همان حالت بماند
    } else {
        $edit_id = (int)($_GET['edit_' . $name] ?? 0);
    }

    // ---------- مقادیر اولیه فرم ----------
    if ($form === null) {
        $form = field_defaults($name);                     // مورد جدید: پیش‌فرض‌ها (مثلا تاریخ امروز)
        if ($edit_id) {
            $st = db()->prepare("SELECT * FROM `$table` WHERE id = ? AND person_id = ?");
            $st->execute([$edit_id, $id]);
            if ($row = $st->fetch()) {
                foreach ($fields as $k => $def) {
                    if (($def['kind'] ?? '') === 'date') $row[$k] = to_jalali($row[$k]);
                }
                $form = array_intersect_key($row, $form);
            } else {
                $edit_id = 0;
            }
        }
    }

    // ---------- لیست و جمع ----------
    $order = 'id DESC';
    $nums  = [];
    foreach ($fields as $k => $def) {
        if (($def['kind'] ?? '') === 'date' && $order === 'id DESC') $order = "`$k` DESC, id DESC";
        if (($def['kind'] ?? '') === 'number') $nums[$k] = 0;
    }
    $st = db()->prepare("SELECT * FROM `$table` WHERE person_id = ? ORDER BY $order");
    $st->execute([$id]);
    $rows = $st->fetchAll();
    foreach ($rows as $r) foreach ($nums as $k => $_) $nums[$k] += (int)$r[$k];
    ?>
    <details class="card fold" id="mod-<?= e($name) ?>" <?= ($edit_id || $err) ? 'open' : '' ?>>
        <summary><h3><?= e($m['title']) ?> (<?= count($rows) ?>)</h3></summary>

        <?php if ($rows): ?>
        <div class="wrap">
            <table>
                <tr>
                    <?php foreach ($fields as $k => $def): ?>
                        <th><?= e($def['label']) ?><?= (($def['kind'] ?? '') === 'number' && $unit !== '') ? ' (' . e($unit) . ')' : '' ?></th>
                    <?php endforeach; ?>
                    <th>ثبت‌کننده</th><th>عملیات</th>
                </tr>
                <?php foreach ($rows as $r): ?>
                <tr>
                    <?php foreach ($fields as $k => $def): $kind = $def['kind'] ?? 'text'; $v = $r[$k] ?? ''; ?>
                        <td<?= $kind === 'date' ? ' style="white-space:nowrap"' : '' ?>><?php
                            if ($kind === 'select' && !empty($def['inline'])) echo mc_inline_select($m, $k, $def, $r);
                            elseif ($kind === 'date')     echo e(to_jalali($v));
                            elseif ($kind === 'number')   echo number_format((int)$v);
                            elseif ($kind === 'textarea') echo nl2br(e($v));
                            else                          echo e($v);
                        ?></td>
                    <?php endforeach; ?>
                    <td><?= e(who($r['created_by'])) ?></td>
                    <td>
                        <div class="act-btns">
                            <a class="act-btn act-edit" href="person.php?id=<?= $id ?>&edit_<?= e($name) ?>=<?= (int)$r['id'] ?>#mod-<?= e($name) ?>">ویرایش</a>
                            <form method="post" action="person.php?id=<?= $id ?>" onsubmit="return confirm('این مورد حذف شود؟')">
                                <input type="hidden" name="action" value="<?= e($delete) ?>">
                                <input type="hidden" name="rid" value="<?= (int)$r['id'] ?>">
                                <button class="act-btn act-del del">حذف</button>
                            </form>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table>
        </div>
        <?php foreach ($nums as $k => $sum): ?>
            <p class="p-sum-line"><b>جمع «<?= e(mc_label($fields[$k])) ?>»: <?= number_format($sum) ?><?= $unit !== '' ? ' ' . e($unit) : '' ?></b></p>
        <?php endforeach; ?>
        <?php else: ?>
            <p class="muted">هنوز موردی ثبت نشده است.</p>
        <?php endif; ?>

        <!-- فرم ثبت / ویرایش (تاشو تا لیست شلوغ نشود) -->
        <details class="subform-box" <?= ($edit_id || $err || !$rows) ? 'open' : '' ?>>
            <summary><?= $edit_id ? 'ویرایش ' . e($noun) : '+ ثبت ' . e($noun) . ' جدید' ?></summary>
            <?php if ($err): ?><p class="error" style="margin-top:8px"><?= e($err) ?></p><?php endif; ?>

            <form method="post" action="person.php?id=<?= $id ?>#mod-<?= e($name) ?>" class="stack" style="margin-top:8px">
                <input type="hidden" name="action" value="<?= e($save) ?>">
                <input type="hidden" name="rid" value="<?= (int)$edit_id ?>">
                <div class="grid">
                    <?php foreach ($fields as $k => $def) mc_field_html($m, $k, $def, $form[$k] ?? '', $unit); ?>
                </div>
                <div class="subform-foot">
                    <button class="btn"><?= $edit_id ? 'ذخیره تغییرات' : 'ثبت ' . e($noun) ?></button>
                    <?php if ($edit_id): ?><a class="light" href="<?= e($self) ?>">انصراف</a><?php endif; ?>
                </div>
            </form>
        </details>
    </details>
    <?php
}

// صفحه‌ی «جدید» (زیرمنوی اول ماژول): انتخاب شخص از بانک اطلاعات (+ «شخص جدید» با پاپ‌آپ) و پر کردن فیلدهای ماژول.
// در module.php:  'pages_first' => true ,  'pages' => ['new' => ['title' => 'جدید', 'file' => 'new.php']]
// و فایل new.php فقط یک خط:  module_new_page($module);   (module_page.php?m=NAME&p=new ؛ از پرونده: &person=ID)
// بعد از ثبت به کارت همان ماژول در پرونده‌ی شخص می‌رود؛ ماژول می‌تواند با کلید after_new (تابع ← رشته‌ی کوئری اضافه) مقصد را تکمیل کند.
// (POST: NAME_new ؛ همان قواعد کارت پرونده: اجباری‌ها، عدد، تاریخ شمسی/امروز، بدون تاریخ آینده)
function module_new_page(array $m)
{
    $name   = $m['name'];
    $table  = $m['table'];
    $fields = $m['fields'];
    $unit   = mc_unit($m);
    $noun   = $m['noun'] ?? 'مورد';
    $err    = '';
    $form   = field_defaults($name);                         // پیش‌فرض‌ها (مثلا تاریخ امروز)
    $pid    = 0;
    $pname  = '';

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === $name . '_new') {
        $pid = (int)($_POST['person_id'] ?? 0);
        $form = [];
        foreach ($fields as $k => $def) $form[$k] = trim((string)($_POST[$k] ?? ''));

        $ps = db()->prepare("SELECT * FROM persons WHERE id = ?");
        $ps->execute([$pid]);
        $person = $pid ? $ps->fetch() : false;
        if ($person) $pname = person_name($person);

        if (!$person) {
            $err = 'شخص را از بانک اطلاعات انتخاب کنید (چند حرف از نام را بنویسید و یکی را از لیست بزنید) یا با «+ شخص جدید» ذخیره کنید.';
        } else {
            $vals = mc_parse($m, $form, $err);
            if ($err === '') {
                $cols = array_keys($vals);                   // کلیدها از تعریف ماژول‌اند (نه از کاربر)
                db()->prepare("INSERT INTO `$table` (" . implode(', ', array_map(function ($c) { return "`$c`"; }, $cols)) . ", person_id, created_by) VALUES ("
                    . implode(', ', array_fill(0, count($cols), '?')) . ", ?, ?)")
                    ->execute(array_merge(array_values($vals), [$pid, me_id()]));
                $rid = (int)db()->lastInsertId();
                log_action('ثبت ' . $noun . ' (' . $m['title'] . ')', 'شخص: ' . $pname . ' | ' . mc_log_text($m, $vals));
                $extra = isset($m['after_new']) && is_callable($m['after_new']) ? (string)($m['after_new'])($rid) : '';
                header('Location: person.php?id=' . $pid . $extra . '#mod-' . $name);
                exit;
            }
        }
    } elseif (!empty($_GET['person'])) {                     // از پرونده‌ی شخص: «ثبت جدید برای این شخص»
        $ps = db()->prepare("SELECT * FROM persons WHERE id = ?");
        $ps->execute([(int)$_GET['person']]);
        if ($pp = $ps->fetch()) { $pid = (int)$pp['id']; $pname = person_name($pp); }
    }
    ?>
    <div class="head"><h2>ثبت <?= e($noun) ?> جدید</h2></div>
    <div class="card">
        <?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>
        <form method="post" class="stack" autocomplete="off">
            <input type="hidden" name="action" value="<?= e($name . '_new') ?>">
            <?php person_picker($pid, $pname, 'شخص (از بانک اطلاعات)', 'pk'); ?>
            <div class="grid" style="margin-top:4px">
                <?php foreach ($fields as $k => $def) mc_field_html($m, $k, $def, $form[$k] ?? '', $unit); ?>
            </div>
            <div class="form-actions">
                <button class="btn">ثبت <?= e($noun) ?></button>
            </div>
        </form>
    </div>
    <?php
}

// تب تنظیمات ماژول (فقط مدیر): واحد مبلغ + جدول اجباری/اختیاری و پیش‌فرض فیلدها. کلیدها: NAME.unit ، NAME.fields
function module_settings(array $m)
{
    $name = $m['name'];
    $err  = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        save_setting($name . '.unit', mb_substr(trim((string)($_POST['unit'] ?? '')), 0, 30));
        $err = fields_settings_save($name);
        if ($err === '') {
            log_action('ذخیره تنظیمات ' . $m['title']);
            header('Location: settings.php?tab=' . $name . '&saved=1');
            exit;
        }
    }
    ?>
    <div class="box stack wide">
        <?php if (isset($_GET['saved'])): ?><p class="ok">تنظیمات ذخیره شد.</p><?php endif; ?>
        <?php if ($err !== ''): ?><p class="error"><?= e($err) ?></p><?php endif; ?>
        <form method="post">
            <label>واحد مبلغ</label>
            <input type="text" name="unit" value="<?= e(mc_unit($m)) ?>">
            <?php fields_settings_html($name); ?>
            <button class="btn">ذخیره</button>
        </form>
    </div>
    <?php
}

// کارت داشبورد: تعداد، جمع اولین فیلد عددی، آخرین موارد (با لینک به همان بخش در پرونده شخص)
function module_home_card(array $m)
{
    $name = $m['name']; $table = $m['table']; $fields = $m['fields'];
    $unit = mc_unit($m);
    $num = null; $label = null;                                  // اولین فیلد عددی، و اولین فیلد متنی برای عنوان آخرین موارد
    foreach ($fields as $k => $def) {
        $kind = $def['kind'] ?? 'text';
        if ($num === null && $kind === 'number') $num = $k;
        if ($label === null && in_array($kind, ['text', 'textarea'], true)) $label = $k;
    }
    $agg  = db()->query("SELECT COUNT(*) AS n" . ($num ? ", COALESCE(SUM(`$num`),0) AS s" : '') . " FROM `$table`")->fetch();
    $last = db()->query("SELECT d.*, p.type, p.first_name, p.last_name, p.company_name
        FROM `$table` d JOIN persons p ON p.id = d.person_id ORDER BY d.id DESC LIMIT 3")->fetchAll();
    ?>
    <div class="mcard">
        <div class="mhead"><h4><?= e($m['title']) ?></h4><a href="module_list.php?m=<?= e($name) ?>">مشاهده لیست ←</a></div>
        <div class="metrics">
            <div class="m"><b><?= number_format((int)$agg['n']) ?></b><span>تعداد موارد</span></div>
            <?php if ($num): ?><div class="m"><b><?= number_format((int)$agg['s']) ?></b><span>جمع مبلغ (<?= e($unit) ?>)</span></div><?php endif; ?>
        </div>
        <?php if ($last): ?>
        <div class="recent">
            <h5>آخرین موارد</h5>
            <ul>
                <?php foreach ($last as $l): ?>
                    <li><a href="person.php?id=<?= (int)$l['person_id'] ?>#mod-<?= e($name) ?>"><?= e(person_name($l)) ?></a>
                        <?php if ($label && trim((string)$l[$label]) !== ''): ?>— <?= e(mb_substr(preg_replace('/\s+/u', ' ', (string)$l[$label]), 0, 40)) ?><?php endif; ?>
                        <?php if ($num): ?><span class="muted">(<?= number_format((int)$l[$num]) ?>)</span><?php endif; ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>
        <?php if (isset($m['pages']['new'])): ?>
        <div class="mfoot"><a href="module_page.php?m=<?= e($name) ?>&p=new">+ <?= e($m['new_label'] ?? 'جدید') ?></a></div>
        <?php endif; ?>
    </div>
    <?php
}
