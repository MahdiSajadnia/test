<?php
/**
 * کتابخانه ساخت فایل اکسل واقعی (xlsx) - مشترک بین همه لیست‌ها
 *
 * xlsx هم مثل docx یک zip از چند فایل XML است؛ بدون هیچ پکیج خارجی و فقط با ZipArchive (افزونه zip) نوشته می‌شود.
 * (CSV یا جدول HTML با پسوند xls «اکسل واقعی» نیست و اکسل هشدار می‌دهد؛ این فایل سالم و استاندارد است.)
 *
 * استفاده:
 *   xlsx_send('donations.xlsx', 'خیرین',
 *       ['نام', 'مبلغ'],                              // سرستون‌ها
 *       [ ['علی', 1500000], ['رضا', 2000000] ],      // ردیف‌ها: عدد = سلول عددی ، متن = سلول متنی
 *       ['total' => ['مبلغ' => 3500000]]);           // (اختیاری) ردیف جمع: [عنوان ستون => مقدار]
 *
 * قواعد:
 *   - عدد (int/float) در اکسل عدد واقعی است (قابل جمع و مرتب‌سازی، با جداکننده هزارگان)؛ هر چیز دیگر متن است.
 *   - مقدار null یا '' = سلول خالی.
 *   - متن هرگز فرمول حساب نمی‌شود (inlineStr)، پس تزریق فرمول (=cmd...) ممکن نیست.
 *   - برگه راست‌به‌چپ، سطر سرستون ثابت (Freeze) و دارای فیلتر خودکار است.
 */

// شماره ستون (0 = A) → حرف ستون: 0=A ، 25=Z ، 26=AA
if (!function_exists('xlsx_col')) {
    function xlsx_col($i)
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26) . $s;
        }
        return $s;
    }
}

// متن امن برای XML: کاراکترهای کنترلی غیرمجاز حذف و نشانه‌های XML تبدیل می‌شوند
if (!function_exists('xlsx_x')) {
    function xlsx_x($s)
    {
        $s = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string)$s);
        return htmlspecialchars((string)$s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}

// یک سلول: s = شماره استایل (0 عادی ، 1 سرستون ، 2 عدد هزارگان ، 3 ردیف جمع متن ، 4 ردیف جمع عدد)
if (!function_exists('xlsx_cell')) {
    function xlsx_cell($col, $row, $v, $style = 0)
    {
        if ($v === null || $v === '') {
            return $style ? '<c r="' . xlsx_col($col) . $row . '" s="' . $style . '"/>' : '';
        }
        $ref = xlsx_col($col) . $row;
        if (is_int($v) || is_float($v)) {
            return '<c r="' . $ref . '" s="' . ($style === 3 ? 4 : ($style ?: 2)) . '"><v>' . $v . '</v></c>';
        }
        // xml:space="preserve" تا فاصله ابتدا/انتهای متن حفظ شود
        return '<c r="' . $ref . '"' . ($style ? ' s="' . $style . '"' : '') . ' t="inlineStr"><is><t xml:space="preserve">' . xlsx_x($v) . '</t></is></c>';
    }
}

/**
 * ساخت فایل xlsx در مسیر $dest. خروجی: '' اگر موفق بود، وگرنه پیام خطا
 *   $rows  آرایه‌ای از ردیف‌ها (هر ردیف آرایه‌ای هم‌اندازه سرستون‌ها)
 *   $total (اختیاری) ردیف جمع: آرایه هم‌اندازه سرستون‌ها (null = خالی)؛ برچسب «جمع» در اولین ستون خالی گذاشته می‌شود
 */
if (!function_exists('xlsx_save')) {
    function xlsx_save($dest, $sheet_title, array $headers, array $rows, ?array $total = null)
    {
        if (!class_exists('ZipArchive')) {
            return 'افزونه zip در PHP فعال نیست (در php.ini خط extension=zip را فعال کنید).';
        }
        $ncols = count($headers);
        if ($ncols === 0) return 'ستونی برای خروجی نیست.';

        // ---- عرض ستون‌ها از روی بلندترین متن (حداکثر ۵۰ نویسه) ----
        $w = [];
        foreach ($headers as $i => $h) $w[$i] = mb_strlen((string)$h);
        foreach ($rows as $r) {
            foreach ($r as $i => $v) {
                $len = is_numeric($v) && !is_string($v) ? strlen(number_format((float)$v)) : mb_strlen((string)$v);
                if (isset($w[$i]) && $len > $w[$i]) $w[$i] = $len;
            }
        }
        $cols = '';
        foreach ($w as $i => $len) {
            $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . min(50, max(8, $len + 3)) . '" customWidth="1"/>';
        }

        // ---- ردیف‌ها: سطر ۱ سرستون ----
        $x = '<row r="1">';
        foreach ($headers as $i => $h) $x .= xlsx_cell($i, 1, (string)$h, 1);
        $x .= '</row>';
        $n = 1;
        foreach ($rows as $r) {
            $n++;
            $x .= '<row r="' . $n . '">';
            for ($i = 0; $i < $ncols; $i++) $x .= xlsx_cell($i, $n, $r[$i] ?? null, 0);
            $x .= '</row>';
        }
        $last_data = $n;                                   // آخرین ردیف داده (محدوده فیلتر خودکار)
        if ($total !== null) {
            $n++;
            $x .= '<row r="' . $n . '">';
            $labeled = false;
            for ($i = 0; $i < $ncols; $i++) {
                $v = $total[$i] ?? null;
                if (($v === null || $v === '') && !$labeled) { $v = 'جمع'; $labeled = true; }
                $x .= xlsx_cell($i, $n, $v, 3);
            }
            $x .= '</row>';
        }

        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $ns   = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';
        $rel  = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $range = 'A1:' . xlsx_col($ncols - 1) . max(1, $last_data);

        $sheetxml = $head . '<worksheet ' . $ns . ' xmlns:r="' . $rel . '">'
            . '<sheetViews><sheetView rightToLeft="1" workbookViewId="0">'
            . '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>'
            . '<selection pane="bottomLeft"/></sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="18"/>'
            . '<cols>' . $cols . '</cols>'
            . '<sheetData>' . $x . '</sheetData>'
            . '<autoFilter ref="' . $range . '"/>'
            . '<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>'
            . '<pageSetup orientation="landscape" fitToHeight="0"/>'
            . '</worksheet>';

        // نام برگه: حداکثر ۳۱ نویسه و بدون نویسه‌های ممنوع اکسل
        $title = mb_substr(trim(preg_replace('/[\\\\\/\?\*\[\]:]/u', ' ', (string)$sheet_title)), 0, 31) ?: 'Sheet1';

        $workbook = $head . '<workbook ' . $ns . ' xmlns:r="' . $rel . '"><bookViews><workbookView/></bookViews>'
            . '<sheets><sheet name="' . xlsx_x($title) . '" sheetId="1" r:id="rId1"/></sheets>'
            // نام تعریف‌شده‌ی مخصوص اکسل برای فیلتر خودکار
            . '<definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">\'' . str_replace("'", "''", xlsx_x($title)) . '\'!$A$1:$' . xlsx_col($ncols - 1) . '$' . max(1, $last_data) . '</definedName></definedNames>'
            . '</workbook>';

        // استایل‌ها: 0 عادی ، 1 سرستون (پررنگ + پس‌زمینه + وسط) ، 2 عدد هزارگان ، 3 جمع (متن) ، 4 جمع (عدد)
        $styles = $head . '<styleSheet ' . $ns . '>'
            . '<fonts count="2"><font><sz val="11"/><name val="Tahoma"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Tahoma"/></font></fonts>'
            . '<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF0F766E"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFE5E7EB"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><left style="thin"><color rgb="FFD1D5DB"/></left><right style="thin"><color rgb="FFD1D5DB"/></right><top style="thin"><color rgb="FFD1D5DB"/></top><bottom style="thin"><color rgb="FFD1D5DB"/></bottom><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="5">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"><alignment vertical="top" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="3" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"><alignment vertical="top"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFill="1" applyBorder="1"/>'
            . '<xf numFmtId="3" fontId="0" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFill="1" applyBorder="1"/>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';

        $types = $head . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
        $rels = $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="' . $rel . '/officeDocument" Target="xl/workbook.xml"/></Relationships>';
        $wbrels = $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="' . $rel . '/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="' . $rel . '/styles" Target="styles.xml"/></Relationships>';

        $zip = new ZipArchive();
        if ($zip->open($dest, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return 'ساخت فایل ممکن نشد. دسترسی نوشتن پوشه موقت را بررسی کنید.';
        }
        $zip->addFromString('[Content_Types].xml', $types);
        $zip->addFromString('_rels/.rels', $rels);
        $zip->addFromString('xl/workbook.xml', $workbook);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $wbrels);
        $zip->addFromString('xl/styles.xml', $styles);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetxml);
        return $zip->close() ? '' : 'بستن فایل ممکن نشد.';
    }
}

/**
 * ساخت و ارسال فایل به مرورگر (دانلود) و پایان اجرا. باید قبل از هر خروجی HTML صدا زده شود.
 * $opts['total'] = ['عنوان ستون' => مقدار] ردیف جمع (اختیاری)
 */
if (!function_exists('xlsx_send')) {
    function xlsx_send($filename, $sheet_title, array $headers, array $rows, array $opts = [])
    {
        $total = null;
        if (!empty($opts['total'])) {
            $total = array_fill(0, count($headers), null);
            foreach ($opts['total'] as $title => $val) {
                $i = array_search($title, $headers, true);
                if ($i !== false) $total[$i] = $val;
            }
        }
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $err = xlsx_save($tmp, $sheet_title, $headers, $rows, $total);
        if ($err !== '') {
            @unlink($tmp);
            http_response_code(500);
            die(e($err));
        }
        // نام فایل امن: فقط حروف/عدد/خط تیره؛ بقیه حذف (نام فارسی در هدر مشکل‌ساز است)
        $name = dl_name([preg_replace('/\.xlsx$/i', '', (string)$filename)], 'xlsx');       // نام فارسی مرتبط با محتوا
        while (ob_get_level()) ob_end_clean();             // هیچ خروجی قبلی داخل فایل نیفتد
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        dl_header($name);
        header('Content-Length: ' . filesize($tmp));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        readfile($tmp);
        @unlink($tmp);
        exit;
    }
}
