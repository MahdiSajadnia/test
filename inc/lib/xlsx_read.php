<?php
/**
 * خواندن فایل اکسل (.xlsx) بدون هیچ کتابخانه‌ی خارجی (فقط ZipArchive و SimpleXML داخلی PHP)
 *   xlsx_read($path, $max_rows = 5000)  ← [ردیف‌ها, خطا]
 * ردیف‌ها = آرایه‌ی ردیف‌ها (از ردیف اول شیت اول)؛ هر ردیف = آرایه‌ی «شماره‌ی ستون صفر‌مبنا ← متن».
 * امنیت: بدون بارگذاری موجودیت‌های خارجی XML (XXE) ، سقف حجم باز‌شده‌ی فایل‌ها (ضد zip-bomb) و سقف تعداد ردیف.
 */
if (!function_exists('xlsx_read')) {

    function xlsx_col_index($ref)            // «C5» ← 2
    {
        $n = 0;
        foreach (str_split(preg_replace('/[^A-Z]/', '', strtoupper($ref))) as $ch) $n = $n * 26 + (ord($ch) - 64);
        return $n - 1;
    }

    function xlsx_xml($zip, $name)
    {
        $st = $zip->statName($name);
        if (!$st || $st['size'] > 30 * 1024 * 1024) return null;          // سقف ۳۰MB بعد از بازشدن
        $raw = $zip->getFromName($name);
        if ($raw === false) return null;
        $prev = libxml_use_internal_errors(true);
        $x = simplexml_load_string($raw, 'SimpleXMLElement', LIBXML_NONET | LIBXML_COMPACT);
        libxml_use_internal_errors($prev);
        return $x ?: null;
    }

    function xlsx_read($path, $max_rows = 5000)
    {
        if (!class_exists('ZipArchive')) return [[], 'افزونه‌ی zip در PHP فعال نیست.'];
        $z = new ZipArchive();
        if ($z->open($path) !== true) return [[], 'فایل اکسل معتبر نیست (فقط فرمت .xlsx).'];

        // رشته‌های مشترک
        $shared = [];
        if (($ss = xlsx_xml($z, 'xl/sharedStrings.xml'))) {
            foreach ($ss->si as $si) {
                $t = '';
                if (isset($si->t)) $t = (string)$si->t;
                else foreach ($si->r as $r) $t .= (string)$r->t;          // متن چندبخشی (rich text)
                $shared[] = $t;
            }
        }
        // اولین شیت: از workbook.xml و روابطش (نه حدس نام فایل)
        $sheet_file = 'xl/worksheets/sheet1.xml';
        if (($wb = xlsx_xml($z, 'xl/workbook.xml')) && ($rels = xlsx_xml($z, 'xl/_rels/workbook.xml.rels'))) {
            $ns = $wb->getNamespaces(true);
            $first = $wb->sheets->sheet[0] ?? null;
            if ($first) {
                $rid = (string)$first->attributes($ns['r'] ?? 'http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
                foreach ($rels->Relationship as $rel) {
                    if ((string)$rel['Id'] === $rid) { $sheet_file = 'xl/' . ltrim((string)$rel['Target'], '/'); $sheet_file = str_replace('xl/xl/', 'xl/', $sheet_file); }
                }
            }
        }
        $sh = xlsx_xml($z, $sheet_file);
        $z->close();
        if (!$sh) return [[], 'محتوای شیت اول خوانده نشد.'];

        $rows = [];
        foreach ($sh->sheetData->row as $row) {
            if (count($rows) >= $max_rows + 1) return [$rows, 'فایل بیشتر از ' . $max_rows . ' ردیف دارد؛ فقط ' . $max_rows . ' ردیف اول خوانده شد.'];
            $r = [];
            foreach ($row->c as $c) {
                $i = xlsx_col_index((string)$c['r']);
                $t = (string)$c['t'];
                if ($t === 's')              $v = $shared[(int)$c->v] ?? '';
                elseif ($t === 'inlineStr')  { $v = ''; if (isset($c->is->t)) $v = (string)$c->is->t; else foreach ($c->is->r as $rr) $v .= (string)$rr->t; }
                else {
                    $v = (string)$c->v;
                    if ($t === '' && $v !== '' && is_numeric($v) && strpos($v, 'E') !== false) $v = rtrim(rtrim(sprintf('%.15F', (float)$v), '0'), '.');   // 9.12E+9 ← عدد کامل
                }
                $r[$i] = trim($v);
            }
            $rows[] = $r;
        }
        return [$rows, ''];
    }
}
