<?php
/**
 * توابع مشترک ماژول «اموال» (پیشوند ast_)
 * دو نوع اموال در یک جدول (assets) با ستون kind نگهداری می‌شود:
 *   permanent = اموال دائمی      loan = اموال امانی (فیلد اضافه: جریمه امانی)
 */
if (!function_exists('ast_kinds')) {
    function ast_kinds()
    {
        return ['permanent' => 'اموال دائمی', 'loan' => 'اموال امانی'];
    }
}

// نوع اموال از کلید صفحه: add_permanent / list_permanent / add_loan / list_loan  (پیش‌فرض: دائمی)
if (!function_exists('ast_page_kind')) {
    function ast_page_kind()
    {
        return preg_match('/_(permanent|loan)$/', (string)($_GET['p'] ?? ''), $m) ? $m[1] : 'permanent';
    }
}

// کلید تنظیمات فهرست دسته‌بندی هر نوع (دائمی: assets.categories ، امانی: assets.categories_loan)
if (!function_exists('ast_cat_key')) {
    function ast_cat_key($kind)
    {
        return $kind === 'loan' ? 'assets.categories_loan' : 'assets.categories';
    }
}

// گزینه‌های «دسته‌بندی» هر نوع از تنظیمات (هر خط یک مورد) → [مقدار => مقدار]
if (!function_exists('ast_categories')) {
    function ast_categories($kind = 'permanent')
    {
        $items = array_values(array_unique(array_filter(array_map('trim', explode("\n", str_replace("\r", '', setting(ast_cat_key($kind), '')))))));
        return $items ? array_combine($items, $items) : [];
    }
}

if (!function_exists('ast_unit')) {
    function ast_unit()
    {
        return setting('assets.unit', 'تومان');
    }
}

// شماره پیشنهادی بعدی (۶ رقمی): بزرگ‌ترین شماره همان نوع + ۱ ؛ اگر چیزی نبود 100001
if (!function_exists('ast_next_no')) {
    function ast_next_no($kind)
    {
        $st = db()->prepare("SELECT MAX(CAST(asset_no AS UNSIGNED)) FROM assets WHERE kind = ?");
        $st->execute([$kind]);
        $max = (int)$st->fetchColumn();
        return $max >= 1 && $max < 999999 ? sprintf('%06d', $max + 1) : '100001';
    }
}

// عدد اختیاری از ورودی کاربر: '' → null ، نامعتبر → false ، وگرنه رشته عددی
if (!function_exists('ast_money')) {
    function ast_money($s)
    {
        $s = str_replace([',', '،', '٬', ' '], '', fa_to_en(trim((string)$s)));
        if ($s === '') return null;
        return preg_match('/^\d{1,15}$/', $s) ? $s : false;
    }
}
