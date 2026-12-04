<?php
/**
 * میان‌بر توابع آدرس (کلاس App\Support\Url): url() ، module_url() ، redirect()
 */
use App\Support\Url;

if (!function_exists('url')) {
    // لایه‌ی داده‌ی یک جدول (App\Data\Repository) با دیتابیس برنامه
    function repo($table, array $columns) { return new \App\Data\Repository(db(), $table, $columns); }
    function url($page, array $query = []) { return Url::page($page, $query); }
    function module_url($module, $page, array $query = []) { return Url::module($module, $page, $query); }
    function redirect($url) { Url::redirect($url); }
}
