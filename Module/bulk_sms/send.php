<?php
/**
 * ارسال پیام انبوه — module_page.php?m=bulk_sms&p=send
 * دو دکمه: «محاسبه هزینه» (بدون ارسال) و «ارسال». برای جلوگیری از ارسال دوباره با رفرش، هر فرم یک نانس یک‌بارمصرف دارد.
 */
$err = ''; $calc = null; $result = null;
$types = ['all' => 'همه', 'real' => 'فقط حقیقی', 'legal' => 'فقط حقوقی'];

// ---------- ورودی‌ها ----------
$f = [
    'type'    => isset($types[$_POST['type'] ?? '']) ? $_POST['type'] : 'all',
    'cats'    => array_values(array_filter((array)($_POST['cats'] ?? []), 'is_string')),
    'persons' => !isset($_POST['act']) || !empty($_POST['use_persons']),
    'manual'  => (string)($_POST['manual'] ?? ''),
    'text'    => trim(str_replace("\r", '', (string)($_POST['text'] ?? ''))),
    'sched'   => !empty($_POST['sched']),
    'sdate'   => trim(fa_to_en((string)($_POST['sdate'] ?? ''))),
    'stime'   => trim(fa_to_en((string)($_POST['stime'] ?? '09:00'))),
];

// مخاطبین ← لیست یکتای موبایل‌ها (09...) + شرح مخاطب
if (!function_exists('bsms_audience')) { function bsms_audience(array $f, &$invalid)
{
    $types = ['all' => 'همه', 'real' => 'حقیقی', 'legal' => 'حقوقی'];
    $mobiles = []; $desc = []; $invalid = [];
    if ($f['persons']) {
        $valid_cats = person_categories() + ['__none__' => ''];
        $sel = array_values(array_intersect($f['cats'], array_keys($valid_cats)));
        $rows = db()->query("SELECT p.id, p.type, p.category, ph.number FROM persons p JOIN person_phones ph ON ph.person_id = p.id")->fetchAll();
        $n = 0;
        foreach ($rows as $r) {
            if ($f['type'] !== 'all' && $r['type'] !== $f['type']) continue;
            if ($sel) {
                $cs = cats_parse($r['category']);
                $hit = !$cs ? in_array('__none__', $sel, true) : (bool)array_intersect($cs, $sel);
                if (!$hit) continue;
            }
            $m = cn_mobile($r['number']);
            if ($m) { $mobiles[$m] = true; $n++; }                      // تلفن ثابت/نامعتبر نادیده گرفته می‌شود
        }
        $desc[] = 'اشخاص (' . $types[$f['type']]
                . ($sel ? '، دسته‌بندی: ' . implode('، ', array_map(function ($c) { return $c === '__none__' ? 'بدون دسته‌بندی' : $c; }, $sel)) : '') . ')';
    }
    $man = 0;
    foreach (preg_split('/[\s,،;]+/u', $f['manual']) as $x) {
        if ($x === '') continue;
        $m = cn_mobile($x);
        if ($m) { if (!isset($mobiles[$m])) $man++; $mobiles[$m] = true; } else $invalid[] = $x;
    }
    if ($man) $desc[] = $man . ' شماره‌ی دستی';
    return [array_keys($mobiles), implode(' + ', $desc)];
}
}

if (!function_exists('bsms_utc')) { function bsms_utc($f, &$err)
{
    if (!$f['sched']) return null;
    $d = parse_jalali($f['sdate']);
    if ($d === false || !preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $f['stime'])) { $err = 'تاریخ (شمسی، مثل 1405/08/20) یا ساعت (مثل 14:30) زمان‌بندی معتبر نیست.'; return null; }
    $dt = new DateTime($d . ' ' . $f['stime'] . ':00', new DateTimeZone('Asia/Tehran'));
    $now = time();
    if ($dt->getTimestamp() < $now + 300) { $err = 'زمان ارسال باید حداقل 5 دقیقه بعد از اکنون باشد.'; return null; }
    if ($dt->getTimestamp() > $now + 86400 * 90) { $err = 'زمان‌بندی حداکثر تا 3 ماه آینده ممکن است.'; return null; }
    $dt->setTimezone(new DateTimeZone('UTC'));
    return $dt->format('Y-m-d H:i:s');
}
}

$act = (string)($_POST['act'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($act === 'calc' || $act === 'send')) {
    list($mobiles, $audience) = bsms_audience($f, $invalid);
    if (!cn_edge_ready()) $err = 'ابتدا کلید API و سرشماره را در «تنظیمات ← اتصال‌دهنده ← پیامک» ذخیره کنید.';
    elseif ($f['text'] === '') $err = 'متن پیام را بنویسید.';
    elseif (mb_strlen($f['text']) > 1400) $err = 'متن پیام نباید بیش از 1400 نویسه باشد.';
    elseif (!$mobiles) $err = 'هیچ گیرنده‌ی معتبری پیدا نشد. فیلتر اشخاص را عوض کنید یا شماره وارد کنید.';
    else {
        $utc = bsms_utc($f, $err);
        if ($err === '') {
            list($rp, $est) = cn_sms_estimate($mobiles, $f['text']);
            list($rc, $credit) = cn_sms_credit();
            if (!$est) $err = "محاسبه‌ی هزینه ناموفق بود؛ ارسال انجام نشد.\n" . cn_explain_edge($rp);
            else {
                $calc = ['n' => count($mobiles), 'est' => $est, 'credit' => $credit, 'invalid' => $invalid, 'audience' => $audience, 'enough' => $credit === null || $credit >= $est['total']];
                if ($act === 'send') {
                    $nonce = (string)($_POST['nonce'] ?? '');
                    if ($nonce === '' || empty($_SESSION['bsms_nonce'][$nonce])) $err = 'این فرم قبلا ارسال شده یا منقضی است. صفحه را دوباره باز کنید (برای جلوگیری از ارسال تکراری).';
                    elseif (!$calc['enough']) $err = 'موجودی پنل (' . number_format($credit) . ' ریال) برای هزینه‌ی برآوردی (' . number_format($est['total']) . ' ریال) کافی نیست؛ ارسال انجام نشد.';
                    else {
                        unset($_SESSION['bsms_nonce'][$nonce]);
                        $res = cn_sms_bulk_send($mobiles, $f['text'], $utc);
                        $status = $res['fail'] === 0 ? ($utc ? 'scheduled' : 'sent') : ($res['ok'] > 0 ? 'partial' : 'failed');
                        $resp = $res['errors'] ? implode("\n\n", $res['errors']) : ($res['last'] ? cn_explain_edge($res['last']) : '');
                        db()->prepare("INSERT INTO bulk_sms (user_id, user_name, message, audience, requested, accepted, parts, est_cost, scheduled_at, status, outbox_ids, response)
                                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?)")
                            ->execute([me_id(), who(me_id()), $f['text'], mb_substr($audience, 0, 500), count($mobiles), $res['sent'],
                                       $est['parts'], (int)round($est['total']), $utc, $status, implode(',', $res['ids']), $resp]);
                        $stfa = ['sent' => 'ارسال شد', 'scheduled' => 'زمان‌بندی شد', 'partial' => 'ارسال ناقص', 'failed' => 'ناموفق'][$status];
                        log_action('ارسال پیام انبوه (' . $stfa . ')', log_pairs([
                            'گیرندگان' => $audience, 'تعداد درخواستی' => count($mobiles), 'پذیرفته‌شده توسط پنل' => $res['sent'], 'پارت' => $est['parts'],
                            'هزینه برآوردی (ریال)' => number_format($est['total']), 'زمان‌بندی (به وقت ایران)' => $utc ? $f['sdate'] . ' ' . $f['stime'] : '',
                            'متن' => $f['text'], 'شناسه ارسال' => implode('،', $res['ids']), 'خطا' => $res['errors'] ? mb_substr(str_replace("\n", ' / ', $res['errors'][0]), 0, 300) : '']));
                        $result = ['status' => $status, 'stfa' => $stfa, 'res' => $res];
                    }
                }
            }
        }
    }
}

// نانس تازه برای فرمی که نمایش داده می‌شود
$nonce = bin2hex(random_bytes(8));
$_SESSION['bsms_nonce'] = array_slice(($_SESSION['bsms_nonce'] ?? []) + [$nonce => 1], -20, null, true);
$cats_all = person_categories() + ['__none__' => 'بدون دسته‌بندی'];
$fmt = function ($v) { return number_format((float)$v, 0, '.', ','); };
?>
<div class="head"><h2>ارسال پیام انبوه</h2><a class="btn light" href="module_page.php?m=bulk_sms&p=history">گزارش ارسال‌ها</a></div>

<?php if (!cn_edge_ready()): ?>
    <p class="error">اتصال پیامک مستقیم تنظیم نشده است. مدیر باید در <a href="settings.php?tab=connectors&ct=sms">تنظیمات ← اتصال‌دهنده ← پیامک</a> کلید API و سرشماره را وارد کند.</p>
<?php endif; ?>
<?php if ($err): ?><p class="error" style="white-space:pre-line"><?= e($err) ?></p><?php endif; ?>

<?php if ($result): $r = $result['res']; ?>
    <div class="card">
        <p class="<?= $result['status'] === 'failed' ? 'error' : 'ok' ?>"><b><?= e($result['stfa']) ?></b> — <?= (int)$r['sent'] ?> گیرنده توسط پنل پذیرفته شد.</p>
        <?php if ($r['ids']): ?><p>شناسه ارسال: <span dir="ltr"><?= e(implode('، ', $r['ids'])) ?></span></p><?php endif; ?>
        <?php if ($r['errors']): ?><pre style="white-space:pre-wrap"><?= e(implode("\n\n", $r['errors'])) ?></pre><?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($calc): $e = $calc['est']; ?>
    <div class="card">
        <h3 style="margin-top:0">برآورد هزینه</h3>
        <p>گیرندگان: <b><?= (int)$calc['n'] ?></b> نفر (<?= e($calc['audience']) ?>) — همراه اول: <?= (int)$e['mci_count'] ?> ، سایر: <?= (int)$e['other_count'] ?><br>
           تعداد پارت هر پیام: <b><?= (int)$e['parts'] ?></b><br>
           تعرفه‌ی هر پیام: همراه اول <?= $fmt($e['mci_price']) ?> ریال ، سایر <?= $fmt($e['other_price']) ?> ریال</p>
        <p><b>هزینه‌ی کل برآوردی: <?= $fmt($e['total']) ?> ریال (<?= $fmt($e['total'] / 10) ?> تومان)</b></p>
        <p>موجودی پنل: <?= $calc['credit'] !== null ? '<b>' . $fmt($calc['credit']) . ' ریال</b> (' . $fmt($calc['credit'] / 10) . ' تومان)' : 'نامشخص (دریافت نشد)' ?>
           <?= $calc['credit'] !== null ? ($calc['enough'] ? ' — <span class="ok">کافی است ✅</span>' : ' — <span class="error">کافی نیست ❌</span>') : '' ?></p>
        <?php if ($calc['invalid']): ?><p class="muted">شماره‌های نامعتبرِ حذف‌شده: <?= e(implode('، ', array_slice($calc['invalid'], 0, 20))) ?></p><?php endif; ?>
        <p class="hint">همراه اول = پیش‌شماره‌های 0910 تا 0919 و 0990 و 0991 (تقریبی)؛ هزینه‌ی واقعی را پنل هنگام ارسال حساب می‌کند. روی شماره‌های تلفن ثابت پیامک نمی‌رود.</p>
    </div>
<?php endif; ?>

<form method="post" class="card stack" autocomplete="off" id="bsms">
    <input type="hidden" name="nonce" value="<?= e($nonce) ?>">

    <label><input type="checkbox" name="use_persons" value="1" style="width:auto" <?= $f['persons'] ? 'checked' : '' ?>> ارسال به اشخاص بانک اطلاعات</label>
    <div class="grid">
        <div>
            <label>نوع شخص</label>
            <select name="type"><?php foreach ($types as $k => $v): ?><option value="<?= e($k) ?>" <?= $f['type'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select>
        </div>
    </div>
    <label>دسته‌بندی‌ها <span class="hint">(هیچ‌کدام تیک نخورد = همه)</span></label>
    <div class="chkgrp">
        <?php foreach ($cats_all as $cv => $cl): ?>
            <label><input type="checkbox" name="cats[]" value="<?= e($cv) ?>" <?= in_array((string)$cv, $f['cats'], true) ? 'checked' : '' ?>> <?= e($cl) ?></label>
        <?php endforeach; ?>
    </div>

    <label>شماره‌های دستی (اختیاری؛ با فاصله، خط جدید یا ویرگول جدا کنید)</label>
    <textarea name="manual" rows="3" style="direction:ltr" placeholder="09121234567"><?= e($f['manual']) ?></textarea>

    <label>متن پیام <span class="hint">(حداکثر 1400 نویسه)</span></label>
    <textarea name="text" rows="6" maxlength="1400" id="bsms_text"><?= e($f['text']) ?></textarea>
    <span class="hint" id="bsms_cnt"></span>

    <label><input type="checkbox" name="sched" value="1" id="bsms_sched" style="width:auto" <?= $f['sched'] ? 'checked' : '' ?>> ارسال زمان‌بندی‌شده</label>
    <div class="grid" id="bsms_when" style="<?= $f['sched'] ? '' : 'display:none' ?>">
        <div><label>تاریخ (شمسی)</label><input type="text" name="sdate" value="<?= e($f['sdate']) ?>" placeholder="<?= e(to_jalali(date('Y-m-d', time() + 86400))) ?>" style="direction:ltr"></div>
        <div><label>ساعت (به وقت ایران)</label><input type="text" name="stime" value="<?= e($f['stime']) ?>" placeholder="09:00" style="direction:ltr"></div>
    </div>
    <span class="hint">زمان‌بندی: حداقل 5 دقیقه بعد، حداکثر 3 ماه. تا 5 دقیقه قبل از ارسال می‌توان از پنل لغو کرد.</span>

    <div class="form-actions">
        <button class="light" name="act" value="calc">محاسبه هزینه (بدون ارسال)</button>
        <button class="btn" name="act" value="send" onclick="return confirm('پیام برای گیرندگان انتخاب‌شده ارسال می‌شود و از موجودی پنل کم می‌شود. مطمئنید؟')">ارسال</button>
    </div>
</form>

<div class="card"><?= cn_help_html() ?></div>

<script>
(function () {
    var t = document.getElementById('bsms_text'), c = document.getElementById('bsms_cnt');
    function upd() { c.textContent = t.value.length + ' / 1400 نویسه'; }
    t.addEventListener('input', upd); upd();
    var s = document.getElementById('bsms_sched'), w = document.getElementById('bsms_when');
    s.addEventListener('change', function () { w.style.display = s.checked ? '' : 'none'; });
})();
</script>
