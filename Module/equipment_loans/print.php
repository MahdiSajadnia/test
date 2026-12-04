<?php
/**
 * چاپ «فرم (د) تحویل تجهیزات پزشکی به افراد» — Module/equipment_loans/print.php?person=ID  (&auto=1 ← خودکار پنجره‌ی چاپ را باز می‌کند)
 * خروجی اصلی: فایل PDF با اندازه‌ی دقیق A5 (عمودی) که همین‌جا در مرورگر ساخته می‌شود (بدون کتابخانه‌ی خارجی؛ تنظیمات چاپ مرورگر
 * و اندازه‌ی کاغذ پیش‌فرض چاپگر دیگر چینش را به‌هم نمی‌ریزد). &auto=1 ← خودکار PDF ساخته و در همان تب باز می‌شود (از آنجا چاپ/ذخیره).
 * همه‌ی مال‌هایی که الان دست شخص است (هر کدام یک ردیف) در جدول می‌آیند.
 *   - لوگو: از «تنظیمات عمومی» (org_logo) ؛ اگر انتخاب نشده باشد جای آن خالی می‌ماند.
 *   - جریمه‌ی هر روز تاخیر در متن تعهد، خودکار = جمع «جریمه امانی» مال‌های همین فهرست (فیلد جریمه در ماژول اموال).
 *   - نام پدر: از فرم اصلی اشخاص (persons.father_name) ؛ معرف و مدارک: مشخصات امانیِ شخص (کارت پرونده یا فرم «تحویل جدید»).
 *   - «شماره» نامه اختیاری است و از نوار بالای همین صفحه (که در چاپ دیده نمی‌شود) وارد می‌شود.
 * صفحه‌ی مستقل است (بدون منو و هدر سامانه) و فقط برای کاربر واردشده.
 */
require_once __DIR__ . '/../../inc/core/functions.php';
require_login();
if (!isset(modules()['equipment_loans'])) { http_response_code(403); die('به این ماژول دسترسی ندارید.'); }
db();                                            // ساخت جدول‌ها و لود شدن lib.php ماژول

$pid = (int)($_GET['person'] ?? 0);
$ps = db()->prepare("SELECT * FROM persons WHERE id = ?");
$ps->execute([$pid]);
$p = $ps->fetch();
if (!$p) { http_response_code(404); die('شخص پیدا نشد.'); }

$items = eql_person_items($pid, true);           // فقط مال‌های در دست شخص (جدیدترین تحویل اول)
$info  = eql_person_info($pid);
$ph = db()->prepare("SELECT number FROM person_phones WHERE person_id = ? ORDER BY id");
$ph->execute([$pid]);
$phones = $ph->fetchAll(PDO::FETCH_COLUMN);

$legal  = ($p['type'] === 'legal');
$manual = mb_substr(trim((string)($_GET['no'] ?? '')), 0, 40);   // شماره‌ی دستی (اختیاری؛ اگر وارد شود جای شماره‌ی خودکار را می‌گیرد)
// شماره‌ی خودکار = «شناسه‌ی شخص / شناسه‌ی جدیدترین تحویل» با حداقل دو رقم؛ مثلا 21/04
$last_item = 0;
foreach ($items as $it) $last_item = max($last_item, (int)$it['id']);
$auto   = $last_item ? $pid . '/' . str_pad((string)$last_item, 2, '0', STR_PAD_LEFT) : '';
$letter = $manual !== '' ? $manual : $auto;
$daily  = eql_daily_fine($items);                // جریمه‌ی هر روز تاخیر (جمع همه‌ی مال‌های فهرست)
$logo   = org_logo_data_uri();
$dots   = '.............';                       // جای خالی برای چیزی که ثبت نشده (با خودکار پر می‌شود)

// اعداد فارسی + چینش چپ‌به‌راست برای تاریخ، شماره و کد (تا در متن راست‌به‌چپ به‌هم نریزند)
$num = function ($s) { return '<bdi dir="ltr">' . eql_fa(e($s)) . '</bdi>'; };
$val = function ($s, $ltr = false) use ($dots, $num) {
    $s = trim((string)$s);
    if ($s === '') return $dots;
    return $ltr ? $num($s) : e($s);
};
$address = trim(preg_replace('/\s+/u', ' ', (string)$p['address']));
$unit = eql_unit();

// ---- متن‌های قابل‌تنظیم (تنظیمات ماژول) با جایگزینی متغیرها ----
$fa_name  = person_name($p);
$giver    = (string)($_SESSION['user'] ?? '');                    // کاربر واردشده‌ی سیستم
$fine_txt = $daily > 0 ? $num(number_format($daily)) . ' ' . e($unit) : $dots;
$father_h = (!$legal && trim((string)$info['father']) !== '') ? 'فرزند <b>' . e($info['father']) . '</b>' : (!$legal ? 'فرزند <b>' . $dots . '</b>' : '');
$vars = [
    '{نام}' => '<b>' . e($fa_name) . '</b>', '{فرزند}' => $father_h, '{نام_پدر}' => $val($info['father']),
    '{عنوان_کد}' => $legal ? 'شناسه ملی' : 'کد ملی', '{کد_ملی}' => '<b>' . $val($p['national_code'], true) . '</b>',
    '{موسسه}' => e(org_name()), '{جریمه_روزانه}' => '<b>' . $fine_txt . '</b>', '{واحد}' => e($unit),
    '{تاریخ}' => $num(to_jalali(date('Y-m-d'))), '{شماره_نامه}' => $letter === '' ? '' : $num($letter),
    '{معرف}' => $val($info['referrer']), '{مدارک}' => trim($info['documents']) === '' ? $dots : e(preg_replace('/\s*\n\s*/u', '، ', trim($info['documents']))),
    '{آدرس}' => $val($address), '{تلفن}' => $phones ? implode(' &nbsp; ', array_map($num, $phones)) : $dots,
    '{تحویل_دهنده}' => e($giver),
];
// متن را escape می‌کنیم و بعد متغیرها (که خودشان HTML امن‌اند) جایگزین می‌شوند؛ خط جدید = <br>
$tpl = function ($key) use ($vars) { return nl2br(strtr(e(eql_print_setting($key)), $vars)); };
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<title>فرم تحویل تجهیزات پزشکی - <?= e(person_name($p)) ?></title>
<style>
    /* کاغذ A5 عمودی */
    @page { size: A5 portrait; margin: 8mm 9mm; }
    * { box-sizing: border-box; }
    body, .pdfroot { margin: 0; background: #e5e7eb; color: #000; font-family: "B Nazanin", "Nazanin", "Vazirmatn", "Vazir", Tahoma, sans-serif; font-size: 11pt; line-height: 1.75; }

    /* نوار ابزار (فقط روی صفحه، در چاپ دیده نمی‌شود) */
    .bar { background: #1f2937; color: #fff; padding: 10px 14px; display: flex; gap: 10px; align-items: center; flex-wrap: wrap; font-family: Tahoma, sans-serif; font-size: 13px; }
    .bar input { padding: 5px 8px; border-radius: 4px; border: 0; width: 130px; font-family: inherit; }
    .bar button, .bar a { background: #3E55B7; color: #fff; border: 0; border-radius: 4px; padding: 6px 14px; cursor: pointer; text-decoration: none; font-family: inherit; font-size: 13px; }
    .bar .print { background: #047857; font-weight: bold; }
    .bar .note { opacity: .75; font-size: 12px; }

    .bar .pdfmsg { background: none; padding: 0; color: #fde68a; }

    /* برگه‌ی A5 (روی صفحه به اندازه‌ی واقعی نمایش داده می‌شود) */
    .sheet { width: 148mm; min-height: 210mm; margin: 14px auto; background: #fff; padding: 8mm 9mm; box-shadow: 0 2px 10px rgba(0,0,0,.25); }

    .hd { display: grid; grid-template-columns: 1fr auto 1fr; align-items: start; }
    .hd .logo { justify-self: start; }                       /* راست‌چین (جهت صفحه RTL است) */
    .hd .logo img { max-height: 20mm; max-width: 30mm; display: block; }
    .hd .meta { justify-self: end; text-align: right; font-size: 10.5pt; line-height: 1.6; }   /* سمت چپ صفحه */
    .bism { font-weight: bold; font-size: 12pt; text-align: center; }
    h1 { font-size: 13pt; text-align: center; margin: 4mm 0 3mm; font-weight: bold; }

    .who { margin: 0 0 2mm; text-align: justify; }
    .who b { font-weight: bold; }

    table { width: 100%; border-collapse: collapse; margin: 1mm 0 3mm; font-size: 10pt; }
    th, td { border: 1px solid #555; padding: 0 4px; text-align: center; line-height: 1.6; }
    th { background: #e5e7eb; font-weight: bold; }
    tr { page-break-inside: avoid; }

    .txt { text-align: justify; margin: 0 0 2mm; }
    ul { margin: 0 0 3mm; padding: 0 5mm 0 0; list-style: disc; }
    li { margin: 0; }
    li b { font-weight: bold; }

    .sname { font-weight: normal; }
    .sign { display: flex; justify-content: space-between; margin-top: 10mm; padding: 0 6mm; font-weight: bold; text-align: center; page-break-inside: avoid; }

    /* حالت ساخت PDF: همان برگه، بدون پس‌زمینه و سایه (داخل یک div با کلاس pdfroot رسم می‌شود) */
    .pdfroot { background: #fff; }
    .pdfroot .sheet { margin: 0; box-shadow: none; }

    @media print {
        body { background: #fff; }
        .bar { display: none; }
        .sheet { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; }
    }
</style>
</head>
<body>

<form class="bar" method="get">
    <input type="hidden" name="person" value="<?= (int)$pid ?>">
    <button type="button" class="print" id="btn_pdf">📄 دانلود PDF (A5)</button>
    <button type="button" id="btn_open">🖨 باز کردن PDF برای چاپ</button>
    <label>شماره نامه (خالی = خودکار):</label>
    <input type="text" name="no" value="<?= e($manual) ?>" placeholder="خودکار: <?= e($auto) ?>">
    <button>اعمال</button>
    <a href="../../person.php?id=<?= (int)$pid ?>#mod-equipment_loans">← بازگشت به پرونده</a>
    <span class="note">فایل PDF با اندازه‌ی ثابت A5 ساخته می‌شود<?= $logo === '' ? ' — لوگو: از «تنظیمات ← تنظیمات عمومی» انتخاب کنید' : '' ?></span>
    <span class="note pdfmsg" id="pdfmsg"></span>
</form>

<?php if (!$items): ?>
    <div class="sheet" style="min-height:0"><p>این شخص الان هیچ مال امانی‌ای در دست ندارد؛ چیزی برای چاپ نیست.</p></div>
<?php else: ?>
<div class="sheet">
    <div class="hd">
        <div class="logo"><?php if ($logo !== ''): ?><img src="<?= e($logo) ?>" alt=""><?php endif; ?></div>
        <div class="bism">بسمه تعالی</div>
        <div class="meta">
            تاریخ: <?= $num(to_jalali(date('Y-m-d'))) ?><br>
            شماره: <?= $letter === '' ? '' : $num($letter) ?>
        </div>
    </div>

    <h1><?= strtr(e(eql_print_setting('title')), $vars) ?></h1>

    <p class="who"><?= $tpl('intro') ?></p>

    <table>
        <tr><th>عنوان</th><th>تاریخ واگذاری</th><th>مدت استفاده</th><th>تاریخ عودت</th></tr>
        <?php foreach ($items as $r): ?>
        <tr>
            <td><?= e(eql_title($r)) ?></td>
            <td><?= $num(to_jalali($r['delivered_at'])) ?></td>
            <td><?= $num((string)(int)$r['days']) ?></td>
            <td><?= $num(to_jalali($r['due_at'])) ?></td>
        </tr>
        <?php endforeach; ?>
    </table>

    <p class="txt"><?= $tpl('body') ?></p>

    <ul>
        <li><b>معرف:</b> <?= $val($info['referrer']) ?></li>
        <li><b>مدارک تحویل داده شده:</b> <?= trim($info['documents']) === '' ? $dots : e(preg_replace('/\s*\n\s*/u', '، ', trim($info['documents']))) ?></li>
        <li><b>آدرس:</b> <?= $val($address) ?></li>
        <li><b>تلفن همراه و منزل:</b> <?= $phones ? implode(' &nbsp; ', array_map($num, $phones)) : $dots ?></li>
    </ul>

    <!-- اولین ستون در صفحه‌ی راست‌به‌چپ سمت راست می‌نشیند: تحویل دهنده راست ، تحویل گیرنده چپ -->
    <div class="sign">
        <div><?= $tpl('giver') ?><?php if (eql_print_setting('sign_names') === '1'): ?><br><span class="sname"><?= e($giver) ?></span><?php endif; ?></div>
        <div><?= $tpl('taker') ?><?php if (eql_print_setting('sign_names') === '1'): ?><br><span class="sname"><?= e($fa_name) ?></span><?php endif; ?></div>
    </div>
</div>
<?php endif; ?>

<?php if ($items): ?>
<script>
/* ---------- ساخت PDF دقیقا A5 داخل مرورگر (بدون کتابخانه) ----------
   ۱) برگه (.sheet) با استایل‌هایش داخل یک SVG/foreignObject گذاشته و با کیفیت ۳۰۰dpi روی canvas رسم می‌شود
      (مرورگر خودش متن فارسی را درست می‌چسباند و راست‌به‌چپ می‌کند)
   ۲) هر صفحه به JPEG تبدیل و داخل یک PDF ساده (هر صفحه = یک تصویر روی کاغذ A5) گذاشته می‌شود.
   اگر جدول آن‌قدر بلند باشد که از یک A5 بیرون بزند، برگه به چند صفحه‌ی A5 بریده می‌شود. */
(function () {
    var MM = 96 / 25.4, W_MM = 148, H_MM = 210, DPI = 300;
    var msg = document.getElementById('pdfmsg');
    function say(t) { msg.textContent = t; }
    function px(mm) { return mm * MM; }

    function build() {
        var sheet = document.querySelector('.sheet');
        var css = document.querySelector('style').textContent;
        // ارتفاع واقعی محتوا (در عرض دقیق A5) ← تعداد صفحه
        var probe = document.createElement('div');
        probe.className = 'pdfroot'; probe.style.cssText = 'position:absolute;left:-9999px;top:0;width:' + W_MM + 'mm';
        probe.appendChild(sheet.cloneNode(true)); document.body.appendChild(probe);
        var hPx = probe.firstChild.getBoundingClientRect().height;
        document.body.removeChild(probe);
        var pages = Math.max(1, Math.ceil(hPx / px(H_MM) - 0.02));
        // کمی بلندتر از یک A5؟ به‌جای بریدن وسط جدول، کل برگه تا حداکثر ۳۰٪ کوچک می‌شود تا در یک صفحه جا شود
        var scale = 1;
        if (pages > 1 && px(H_MM) / hPx >= 0.7) { scale = px(H_MM) / hPx * 0.97; pages = 1; }
        var totalMm = pages * H_MM;

        var holder = document.createElement('div');
        holder.className = 'pdfroot'; holder.setAttribute('dir', 'rtl'); holder.setAttribute('lang', 'fa');
        holder.setAttribute('style', 'width:' + W_MM + 'mm;height:' + totalMm + 'mm;overflow:hidden');
        var st = document.createElement('style'); st.textContent = css.replace(/@media print\s*\{[\s\S]*?\n    \}/, '');
        holder.appendChild(st);
        var cl = sheet.cloneNode(true); cl.setAttribute('style', scale < 1
            ? 'width:' + (W_MM / scale) + 'mm;min-height:0;margin:0;transform:scale(' + scale + ');transform-origin:top right'
            : 'min-height:' + totalMm + 'mm;margin:0'); holder.appendChild(cl);
        var xhtml = new XMLSerializer().serializeToString(holder);

        var wPx = px(W_MM), hAll = px(totalMm);
        var svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' + wPx + '" height="' + hAll + '"><foreignObject x="0" y="0" width="100%" height="100%">' + xhtml + '</foreignObject></svg>';
        var img = new Image();
        return new Promise(function (ok, bad) {
            img.onload = function () { ok({img: img, pages: pages}); };
            img.onerror = function () { bad(new Error('رسم صفحه ناموفق بود')); };
            img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg);
        });
    }

    function toJpegPages(r) {
        var cw = Math.round(W_MM / 25.4 * DPI), ch = Math.round(H_MM / 25.4 * DPI), out = [];
        for (var i = 0; i < r.pages; i++) {
            var c = document.createElement('canvas'); c.width = cw; c.height = ch;
            var g = c.getContext('2d');
            g.fillStyle = '#fff'; g.fillRect(0, 0, cw, ch);
            // برش صفحه‌ی i از کل تصویر (مختصات منبع بر حسب پیکسل SVG)
            var sh = r.img.height / r.pages;
            g.drawImage(r.img, 0, i * sh, r.img.width, sh, 0, 0, cw, ch);
            var d = c.toDataURL('image/jpeg', 0.92).split(',')[1], bin = atob(d), u = new Uint8Array(bin.length);
            for (var k = 0; k < bin.length; k++) u[k] = bin.charCodeAt(k);
            out.push({bytes: u, w: cw, h: ch});
        }
        return out;
    }

    // PDF ساده: هر صفحه یک تصویر JPEG (DCTDecode) تمام‌صفحه روی کاغذ A5
    function makePdf(jpgs) {
        var PW = (W_MM / 25.4 * 72).toFixed(2), PH = (H_MM / 25.4 * 72).toFixed(2);
        var enc = new TextEncoder(), parts = [], len = 0, offs = [];
        function put(x) { var b = typeof x === 'string' ? enc.encode(x) : x; parts.push(b); len += b.length; }
        function obj(n, body) { offs[n] = len; put(n + ' 0 obj\n'); if (typeof body === 'string') put(body); else body(); put('\nendobj\n'); }
        var n = jpgs.length, kids = [];
        put('%PDF-1.4\n');
        obj(1, '<< /Type /Catalog /Pages 2 0 R >>');
        for (var i = 0; i < n; i++) kids.push((3 + i * 3) + ' 0 R');
        obj(2, '<< /Type /Pages /Count ' + n + ' /Kids [' + kids.join(' ') + '] >>');
        jpgs.forEach(function (j, i) {
            var p = 3 + i * 3, im = p + 1, ct = p + 2, cs = 'q ' + PW + ' 0 0 ' + PH + ' 0 0 cm /Im0 Do Q';
            obj(p, '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' + PW + ' ' + PH + '] /Resources << /XObject << /Im0 ' + im + ' 0 R >> >> /Contents ' + ct + ' 0 R >>');
            obj(im, function () {
                put('<< /Type /XObject /Subtype /Image /Width ' + j.w + ' /Height ' + j.h + ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' + j.bytes.length + ' >>\nstream\n');
                put(j.bytes); put('\nendstream');
            });
            obj(ct, '<< /Length ' + cs.length + ' >>\nstream\n' + cs + '\nendstream');
        });
        var total = 3 + n * 3, xref = len;
        put('xref\n0 ' + total + '\n0000000000 65535 f \n');
        for (var o = 1; o < total; o++) put(('0000000000' + offs[o]).slice(-10) + ' 00000 n \n');
        put('trailer\n<< /Size ' + total + ' /Root 1 0 R >>\nstartxref\n' + xref + '\n%%EOF');
        return new Blob(parts, {type: 'application/pdf'});
    }

    function generate() {
        say('در حال ساخت PDF...');
        return build().then(function (r) { return makePdf(toJpegPages(r)); });
    }
    var fname = <?= json_encode('فرم تحویل تجهیزات - ' . person_name($p) . '.pdf', JSON_UNESCAPED_UNICODE) ?>;

    document.getElementById('btn_pdf').addEventListener('click', function () {
        generate().then(function (blob) {
            var a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = fname;
            document.body.appendChild(a); a.click(); a.remove(); say('PDF ساخته شد.');
        }).catch(function (e) { say('خطا: ' + e.message + ' — از مرورگر Chrome یا Edge استفاده کنید.'); });
    });
    document.getElementById('btn_open').addEventListener('click', function () {
        var w = window.open('', '_blank');                      // همین‌جا (هنگام کلیک) باز می‌شود تا مسدود نشود
        generate().then(function (blob) {
            var u = URL.createObjectURL(blob);
            if (w) w.location = u; else location.href = u;
            say('');
        }).catch(function (e) { if (w) w.close(); say('خطا: ' + e.message); });
    });
    window.__eqlPdf = generate;                                 // برای آزمایش
    <?php if (isset($_GET['auto'])): ?>
    window.addEventListener('load', function () {
        generate().then(function (blob) { location.replace(URL.createObjectURL(blob)); })
                  .catch(function (e) { say('خطا: ' + e.message + ' — دکمه‌ی «دانلود PDF» را بزنید.'); });
    });
    <?php endif; ?>
})();
</script>
<?php endif; ?>
</body>
</html>
