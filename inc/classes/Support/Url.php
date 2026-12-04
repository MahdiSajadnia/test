<?php
namespace App\Support;

/**
 * ساخت آدرس صفحه‌ها در یک نقطه.
 *   Url::page('persons', ['q' => 'علی'])        →  persons.php?q=…   (یا  persons?q=…  وقتی CLEAN_URLS روشن است)
 *   Url::module('hamrahsara', 'list', ['x'=>1]) →  module_page.php?m=hamrahsara&p=list&x=1
 * آدرس تمیز: در config.php بنویسید  define('CLEAN_URLS', true);  (نیاز به mod_rewrite و قواعد .htaccess پروژه)
 */
class Url
{
    public static function page($name, array $query = [])
    {
        $clean = defined('CLEAN_URLS') && CLEAN_URLS;
        $name  = preg_replace('/\.php$/', '', (string)$name);
        $url   = $name . ($clean ? '' : '.php');
        $query = array_filter($query, function ($v) { return $v !== null && $v !== ''; });
        return $query ? $url . '?' . http_build_query($query) : $url;
    }

    public static function module($module, $page, array $query = [])
    {
        return self::page('module_page', ['m' => $module, 'p' => $page] + $query);
    }

    public static function redirect($url)
    {
        header('Location: ' . $url);
        exit;
    }
}
