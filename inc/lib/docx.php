<?php
/**
 * کتابخانه ساخت فایل Word (docx) — مشترک برای همه ماژول‌ها (پیشوند docx_)
 *
 * docx یک zip از چند فایل XML است؛ این کتابخانه بدون هیچ پکیج خارجی، فقط با ZipArchive (افزونه zip در PHP) آن را می‌نویسد.
 * همه متن‌ها راست‌به‌چپ (فارسی) هستند.
 *
 * نحوه استفاده در یک ماژول (نمونه):
 *   $ctx  = docx_ctx(['font' => 'B Nazanin', 'size' => 13, 'digits' => 'fa']);   // قلم، اندازه پایه (pt)، نوع رقم
 *   $body = docx_p('عنوان', ['bold' => true, 'jc' => 'center'], $ctx)
 *         . docx_p('یک بند متن', ['jc' => 'both', 'first' => 284], $ctx)
 *         . docx_table([[docx_p('راست', [], $ctx), 50], [docx_p('چپ', [], $ctx), 50]], docx_width('a4'));
 *   $err  = docx_save($body, '/مسیر/خروجی.docx', 'a4', $ctx, 'متن پایین صفحه (اختیاری)');   // '' = موفق ، وگرنه پیام خطا
 *
 * اندازه کاغذ: docx_sizes() → a4 ، a5 (برای اضافه کردن اندازه جدید فقط همان‌جا یک ردیف اضافه کنید).
 * ماژول «مکاتبات» (Module/correspondence/lib.php) نمونه کامل استفاده است.
 */

// اندازه‌های کاغذ به twip (۱ سانتی‌متر ≈ ۵۶۷) ، حاشیه ، و مقیاس قلم نسبت به اندازه پایه
if (!function_exists('docx_sizes')) {
    function docx_sizes()
    {
        return [
            'a4' => ['label' => 'A4', 'w' => 11906, 'h' => 16838, 'margin' => 1134, 'scale' => 1.0],
            'a5' => ['label' => 'A5', 'w' => 8392,  'h' => 11906, 'margin' => 850,  'scale' => 0.85],
        ];
    }
}

// حاشیه‌ها به ترتیب [بالا, راست, پایین, چپ] به twip. $custom (اختیاری) همان آرایه با مقدارهای دلخواه (مثلا از تنظیمات ماژول)؛
// مقدار نامعتبر/خالی به حاشیه‌ی پیش‌فرض آن کاغذ برمی‌گردد. هر حاشیه بین 0 و 8 سانتی‌متر (۱ سانتی‌متر ≈ ۵۶۷ twip).
if (!function_exists('docx_margins')) {
    function docx_margins($size, $custom = null)
    {
        $s = docx_sizes()[$size] ?? docx_sizes()['a4'];
        $out = [];
        for ($i = 0; $i < 4; $i++) {
            $v = is_array($custom) && isset($custom[$i]) && is_numeric($custom[$i]) ? (int)$custom[$i] : $s['margin'];
            $out[] = max(0, min(4536, $v));
        }
        return $out;
    }
}

// عرض قابل چاپ (twip) برای یک اندازه کاغذ؛ برای جدول‌ها (با حاشیه‌های چپ و راست دلخواه)
if (!function_exists('docx_width')) {
    function docx_width($size, $margins = null)
    {
        $s = docx_sizes()[$size] ?? docx_sizes()['a4'];
        $m = docx_margins($size, $margins);
        return max(1000, $s['w'] - $m[1] - $m[3]);
    }
}

// شماره صفحه (فیلد PAGE / NUMPAGES ورد): $fmt = 'n' ← «3»  یا  'of' ← «صفحه 3 از 5»
if (!function_exists('docx_page_number')) {
    function docx_page_number(array $ctx, $fmt = 'n')
    {
        $size = (int)round(max(8, $ctx['size'] - 3) * 2);
        $font = docx_x($ctx['font']);
        $rpr  = '<w:rPr><w:rFonts w:ascii="' . $font . '" w:hAnsi="' . $font . '" w:cs="' . $font . '"/><w:sz w:val="' . $size . '"/><w:szCs w:val="' . $size . '"/><w:rtl/></w:rPr>';
        $fld  = function ($instr, $cached) use ($rpr) {
            return '<w:r>' . $rpr . '<w:fldChar w:fldCharType="begin"/></w:r><w:r>' . $rpr . '<w:instrText xml:space="preserve"> ' . $instr . ' </w:instrText></w:r>'
                 . '<w:r>' . $rpr . '<w:fldChar w:fldCharType="separate"/></w:r><w:r>' . $rpr . '<w:t>' . $cached . '</w:t></w:r><w:r>' . $rpr . '<w:fldChar w:fldCharType="end"/></w:r>';
        };
        $txt = function ($t) use ($rpr) { return '<w:r>' . $rpr . '<w:t xml:space="preserve">' . docx_x($t) . '</w:t></w:r>'; };
        $runs = $fmt === 'of' ? $txt('صفحه ') . $fld('PAGE', '1') . $txt(' از ') . $fld('NUMPAGES', '1') : $fld('PAGE', '1');
        return '<w:p><w:pPr><w:bidi/><w:spacing w:before="0" w:after="0"/><w:jc w:val="center"/></w:pPr>' . $runs . '</w:p>';
    }
}

// تنظیمات نوشتاری: font (نام قلم) ، size (اندازه پایه pt) ، digits (fa = رقم فارسی ، en = انگلیسی)
if (!function_exists('docx_ctx')) {
    function docx_ctx(array $o = [])
    {
        return [
            'font'   => (string)($o['font'] ?? 'B Nazanin'),
            'size'   => (float)($o['size'] ?? 13),
            'digits' => ($o['digits'] ?? 'fa') === 'en' ? 'en' : 'fa',
        ];
    }
}

// اعداد انگلیسی ← فارسی
if (!function_exists('docx_fa_digits')) {
    function docx_fa_digits($s)
    {
        return strtr((string)$s, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);
    }
}

// متن امن برای XML (کاراکترهای کنترلی نامعتبر حذف می‌شوند)
if (!function_exists('docx_x')) {
    function docx_x($s)
    {
        $s = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string)$s);
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}

/**
 * یک پاراگراف راست‌به‌چپ (XML).
 * گزینه‌ها: size (pt؛ پیش‌فرض اندازه ctx) ، bold ، jc (center|both) ، after / before (twip) ، line (۲۴۰ = تک‌فاصله) ،
 *           first (تورفتگی خط اول، twip) ، keep (همراه پاراگراف بعدی بماند)
 * $ctx = خروجی docx_ctx()
 */
if (!function_exists('docx_p')) {
    function docx_p($text, array $o, array $ctx)
    {
        $size = (int)round(($o['size'] ?? $ctx['size']) * 2);                // نیم‌نقطه
        $font = docx_x($ctx['font']);
        $rpr  = '<w:rFonts w:ascii="' . $font . '" w:hAnsi="' . $font . '" w:cs="' . $font . '"/>'
              . (!empty($o['bold']) ? '<w:b/><w:bCs/>' : '')
              . '<w:sz w:val="' . $size . '"/><w:szCs w:val="' . $size . '"/><w:rtl/>';
        $ppr  = (!empty($o['keep']) ? '<w:keepNext/>' : '') . '<w:bidi/>'
              . '<w:spacing w:before="' . (int)($o['before'] ?? 0) . '" w:after="' . (int)($o['after'] ?? 100)
              . '" w:line="' . (int)($o['line'] ?? 336) . '" w:lineRule="' . (($o['lineRule'] ?? '') === 'exact' ? 'exact' : 'auto') . '"/>'
              . (!empty($o['first']) ? '<w:ind w:firstLine="' . (int)$o['first'] . '"/>' : '')
              . (!empty($o['jc']) ? '<w:jc w:val="' . $o['jc'] . '"/>' : '');
        if ($ctx['digits'] === 'fa') {
            $text = docx_fa_digits($text);
        }
        $run = ($text === '') ? '' : '<w:r><w:rPr>' . $rpr . '</w:rPr><w:t xml:space="preserve">' . docx_x($text) . '</w:t></w:r>';
        return '<w:p><w:pPr>' . $ppr . '<w:rPr>' . $rpr . '</w:rPr></w:pPr>' . $run . '</w:p>';
    }
}

/**
 * یک خط افقی (جداکننده) به‌صورت پاراگراف خالی با خط زیر آن
 */
if (!function_exists('docx_rule')) {
    function docx_rule($after = 160)
    {
        return '<w:p><w:pPr><w:pBdr><w:bottom w:val="single" w:sz="6" w:space="1" w:color="808080"/></w:pBdr><w:bidi/>'
             . '<w:spacing w:before="0" w:after="' . (int)$after . '"/></w:pPr></w:p>';
    }
}

/**
 * جدول بدون خط با یک ردیف و چند سلول. سلول اول سمت «راست» صفحه است (جدول راست‌به‌چپ).
 * $cells = [[xml پاراگراف‌ها, درصد عرض], ...] ؛ $total = عرض کل (twip، docx_width())
 */
if (!function_exists('docx_table')) {
    function docx_table(array $cells, $total)
    {
        $grid = '';
        $tcs  = '';
        foreach ($cells as $c) {
            $w     = (int)round($total * $c[1] / 100);
            $grid .= '<w:gridCol w:w="' . $w . '"/>';
            $tcs  .= '<w:tc><w:tcPr><w:tcW w:w="' . $w . '" w:type="dxa"/></w:tcPr>' . ($c[0] !== '' ? $c[0] : '<w:p><w:pPr><w:bidi/></w:pPr></w:p>') . '</w:tc>';
        }
        return '<w:tbl><w:tblPr><w:bidiVisual/><w:tblW w:w="' . (int)$total . '" w:type="dxa"/><w:tblLayout w:type="fixed"/></w:tblPr>'
             . '<w:tblGrid>' . $grid . '</w:tblGrid><w:tr>' . $tcs . '</w:tr></w:tbl>';
    }
}

/**
 * ساخت و ذخیره فایل docx.
 *   $body   = XML بدنه (ترکیب خروجی docx_p / docx_table / docx_rule)
 *   $dest   = مسیر فایل خروجی
 *   $size   = a4 | a5 (docx_sizes)
 *   $ctx    = docx_ctx() (قلم و اندازه پایه برای پیش‌فرض سند؛ اندازه کاغذ مقیاس قلم را در docx_ctx_for() اعمال می‌کند)
 *   $footer = متن پایین هر صفحه (خالی = بدون پایین‌صفحه)
 *   $o      = گزینه‌ها: margins [بالا,راست,پایین,چپ] به twip (docx_margins) ، page_numbers (شماره صفحه‌ی وسط پایین) ، page_format ('n' | 'of')
 * خروجی: '' اگر موفق بود، وگرنه پیام خطا
 */
if (!function_exists('docx_save')) {
    function docx_save($body, $dest, $size, array $ctx, $footer = '', array $o = [])
    {
        if (!class_exists('ZipArchive')) {
            return 'افزونه zip در PHP فعال نیست (در php.ini خط extension=zip را فعال کنید).';
        }
        $sz = docx_sizes()[$size] ?? null;
        if (!$sz) return 'اندازه کاغذ نامعتبر است.';

        $mg = docx_margins($size, $o['margins'] ?? null);
        $numbers = !empty($o['page_numbers']);
        $has_footer = trim((string)$footer) !== '' || $numbers;
        $foot_pos = (int)min(567, max(200, $mg[2] - 200));            // فاصله‌ی پایین‌صفحه از لبه (از حاشیه‌ی پایین بیشتر نشود)
        $sect = ($has_footer ? '<w:footerReference w:type="default" r:id="rId2"/>' : '')
              . '<w:pgSz w:w="' . $sz['w'] . '" w:h="' . $sz['h'] . '"/>'
              . '<w:pgMar w:top="' . $mg[0] . '" w:right="' . $mg[1] . '" w:bottom="' . $mg[2] . '" w:left="' . $mg[3]
              . '" w:header="567" w:footer="' . $foot_pos . '" w:gutter="0"/><w:cols w:space="720"/><w:bidi/>';

        $ns   = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';
        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';

        $document = $head . '<w:document ' . $ns . '><w:body>' . $body . '<w:sectPr>' . $sect . '</w:sectPr></w:body></w:document>';

        $font   = docx_x($ctx['font']);
        $half   = (int)round($ctx['size'] * 2);
        $styles = $head . '<w:styles ' . $ns . '><w:docDefaults><w:rPrDefault><w:rPr>'
                . '<w:rFonts w:ascii="' . $font . '" w:hAnsi="' . $font . '" w:cs="' . $font . '"/>'
                . '<w:sz w:val="' . $half . '"/><w:szCs w:val="' . $half . '"/>'
                . '<w:lang w:val="en-US" w:bidi="fa-IR"/></w:rPr></w:rPrDefault>'
                . '<w:pPrDefault><w:pPr><w:bidi/></w:pPr></w:pPrDefault></w:docDefaults>'
                . '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style></w:styles>';

        $types = $head . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
               . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
               . '<Default Extension="xml" ContentType="application/xml"/>'
               . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
               . '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
               . ($has_footer ? '<Override PartName="/word/footer1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/>' : '')
               . '</Types>';

        $rels = $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
              . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>';

        $docrels = $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                 . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
                 . ($has_footer ? '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/footer" Target="footer1.xml"/>' : '')
                 . '</Relationships>';

        $zip = new ZipArchive();
        if ($zip->open($dest, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return 'ساخت فایل ممکن نشد. دسترسی نوشتن پوشه مقصد را بررسی کنید.';
        }
        $zip->addFromString('[Content_Types].xml', $types);
        $zip->addFromString('_rels/.rels', $rels);
        $zip->addFromString('word/document.xml', $document);
        $zip->addFromString('word/styles.xml', $styles);
        $zip->addFromString('word/_rels/document.xml.rels', $docrels);
        if ($has_footer) {
            $fctx = $ctx;
            $fx = (trim((string)$footer) !== '' ? docx_p($footer, ['jc' => 'center', 'size' => max(8, $ctx['size'] - 3), 'after' => 0, 'line' => 252], $fctx) : '')
                . ($numbers ? docx_page_number($ctx, ($o['page_format'] ?? 'n') === 'of' ? 'of' : 'n') : '');
            $zip->addFromString('word/footer1.xml', $head . '<w:ftr ' . $ns . '>' . $fx . '</w:ftr>');
        }
        return $zip->close() ? '' : 'بستن فایل ممکن نشد.';
    }
}
