<?php
/**
 * API چت‌بات (POST ، XHR ، JSON) — همه‌ی عملیات با op:
 *   send    {message, chat_id}   ← ارسال پیام به ایجنت
 *   confirm {action_id, use_person_id?} ← تایید یک پیشنهاد نوشتن (فقط با دکمه‌ی کاربر)؛ use_person_id: در کارت «ساخت شخص»، استفاده از شخص موجود به‌جای ساخت
 *   cancel  {action_id}          ← رد پیشنهاد
 *   history {chat_id?}           ← آخرین گفتگوی کاربر (برای باز کردن پنجره)
 *   new                          ← گفتگوی تازه
 * دسترسی: ورود + اجازه‌ی کاربر به ماژول «چت‌بات» (modules()) + فعال بودن چت‌بات.
 * session بعد از خواندن کاربر بسته می‌شود تا درخواست‌های طولانی مدل، بقیه‌ی صفحه‌ها را قفل نکنند.
 */
require_once __DIR__ . '/../inc/core/functions.php';
header('Content-Type: application/json; charset=utf-8');
function cbapi_out($a, $code = 200) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR); exit; }

if (empty($_SESSION['user_id'])) cbapi_out(['ok' => false, 'error' => 'نشست شما تمام شده؛ دوباره وارد شوید.'], 401);
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest') cbapi_out(['ok' => false, 'error' => 'درخواست نامعتبر.'], 403);
if (!isset(modules()['chatbot'])) cbapi_out(['ok' => false, 'error' => 'دسترسی به چت‌بات برای شما فعال نیست.'], 403);
require_once modules()['chatbot']['dir'] . '/lib.php';
if (!cb_enabled()) cbapi_out(['ok' => false, 'error' => 'چت‌بات غیرفعال است.'], 403);
session_write_close();                                  // کاربر و نقش در ثابت‌ها/حافظه خوانده شده‌اند

$op = (string)($_POST['op'] ?? '');

if ($op === 'send') {
    $r = cb_run((int)($_POST['chat_id'] ?? 0), (string)($_POST['message'] ?? ''));
    cbapi_out($r, $r['ok'] ? 200 : 200);
}
if ($op === 'transcribe') {
    if (empty($_FILES['audio']) || ($_FILES['audio']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        cbapi_out(['ok' => false, 'error' => 'فایل صوتی دریافت نشد یا ارسال آن ناقص بود.']);
    }
    $tmp = (string)($_FILES['audio']['tmp_name'] ?? '');
    $sz  = (int)($_FILES['audio']['size'] ?? 0);
    if ($sz <= 0 || $sz > 12 * 1024 * 1024 || !is_uploaded_file($tmp)) {
        cbapi_out(['ok' => false, 'error' => 'اندازه فایل صوتی مجاز نیست (حداکثر ۱۲ مگابایت).']);
    }
    $bytes = (string)@file_get_contents($tmp);
    if ($bytes === '') cbapi_out(['ok' => false, 'error' => 'فایل صوتی خالی است.']);
    $mime = (string)($_FILES['audio']['type'] ?? 'audio/webm');
    $name = (string)($_FILES['audio']['name'] ?? 'voice.webm');
    $ext  = pathinfo($name, PATHINFO_EXTENSION) ?: 'webm';
    $res  = cn_llm_transcribe(cb_profile(), $bytes, $mime, $ext);
    if (empty($res['ok']) && cb_fallback() !== '') {
        $res2 = cn_llm_transcribe(cb_fallback(), $bytes, $mime, $ext);
        if (!empty($res2['ok'])) $res = $res2;
    }
    cbapi_out($res);
}
if ($op === 'confirm') cbapi_out(cb_confirm((int)($_POST['action_id'] ?? 0), (int)($_POST['use_person_id'] ?? 0)));
if ($op === 'cancel')  cbapi_out(cb_cancel((int)($_POST['action_id'] ?? 0)));
if ($op === 'new')     cbapi_out(['ok' => true, 'chat_id' => cb_chat_create()]);
if ($op === 'history') {
    $chat = !empty($_POST['chat_id']) ? cb_chat_load((int)$_POST['chat_id']) : cb_chat_last();
    if (!$chat) cbapi_out(['ok' => true, 'chat_id' => 0, 'messages' => [], 'pending' => []]);
    $msgs = [];
    foreach (array_slice(cb_msgs($chat), -30) as $m) $msgs[] = ['role' => $m['role'], 'content' => (string)$m['content'], 'blocks' => $m['blocks'] ?? []];
    cbapi_out(['ok' => true, 'chat_id' => (int)$chat['id'], 'messages' => $msgs, 'pending' => cb_pending_for_chat($chat['id'])]);
}
cbapi_out(['ok' => false, 'error' => 'عملیات نامعتبر.'], 400);
