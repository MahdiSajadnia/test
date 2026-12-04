<?php
/**
 * فیلتر با چت‌بات: درخواست فارسی کاربر ← شرط‌های فیلتر یک لیست (JSON). XHR؛ ورودی: m (نام ماژول) ، text
 * فقط نام و نوع فیلدهای لیست به مدل می‌رود (نه داده‌ی دیتابیس). خروجی: {ok, json} که صفحه با پارامتر fjson اعمال می‌کند.
 */
require_once __DIR__ . '/../inc/core/functions.php';
require_once __DIR__ . '/../inc/ui/module_list.php';
header('Content-Type: application/json; charset=utf-8');
function lf_out($a, $code = 200) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit; }
if (empty($_SESSION['user_id'])) lf_out(['ok' => false, 'error' => 'نشست شما تمام شده؛ دوباره وارد شوید.'], 401);
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest') lf_out(['ok' => false, 'error' => 'درخواست نامعتبر.'], 403);
$mkey = (string)($_POST['m'] ?? '');
if ($mkey === '__persons__' || $mkey === 'persons') {
    $m = persons_virtual_module();
} else {
    $m = modules()[$mkey] ?? null;
    if (!$m || !module_has_list($m)) lf_out(['ok' => false, 'error' => 'لیست پیدا نشد.'], 404);
}
$profile = cn_assist_profile();
if ($profile === '') lf_out(['ok' => false, 'error' => 'هوش مصنوعی فعال یا تنظیم نشده است (تنظیمات ← اتصال‌دهنده ← هوش مصنوعی).'], 403);
$text = mb_substr(trim((string)($_POST['text'] ?? '')), 0, 600);
if ($text === '') lf_out(['ok' => false, 'error' => 'بنویسید چه کسانی/چه مواردی را می‌خواهید.']);
session_write_close();
$uid = me_id(); $key = 'ai_assist.' . $uid . '.' . date('YmdH'); $n = (int)setting($key, '0');
if ($n >= 60) lf_out(['ok' => false, 'error' => 'سقف 60 درخواست در ساعت پر شده است.'], 429);
save_setting($key, (string)($n + 1));
$opts = cn_llm_params($profile, 'filter');
$r = cn_llm_chat($profile, [['role' => 'system', 'content' => list_ai_prompt($m)], ['role' => 'user', 'content' => $text]], [], $opts);
if (!$r['ok']) lf_out(['ok' => false, 'error' => $r['error']]);
$c = (string)$r['content']; $a = strpos($c, '{'); $z = strrpos($c, '}');
$json = ($a !== false && $z > $a) ? substr($c, $a, $z - $a + 1) : '';
$p = $json !== '' ? list_parse_json($json) : null;
if ($p === null || !$p) lf_out(['ok' => false, 'error' => 'مدل شرط معتبری نساخت؛ درخواست را دقیق‌تر بنویسید.']);
lf_out(['ok' => true, 'json' => $json, 'count' => count($p)]);
