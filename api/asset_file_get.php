<?php
/**
 * نمایش/دانلود فایل پیوست اموال: api/asset_file_get.php?id=ID (&dl=1 برای دانلود اجباری)
 * نیاز به ورود و دسترسی کاربر به ماژول «اموال».
 */
require_once __DIR__ . '/../inc/core/functions.php';
require_login();
if (!isset(modules()['assets'])) { http_response_code(403); die('دسترسی ندارید.'); }
fl_send('asset_files', (int)($_GET['id'] ?? 0));
