<?php
/** نمایش/دانلود هر فایلِ کتابخانه‌ی رسانه: ?src=media|person_files|asset_files|correspondence_files&id=..&dl=1 (فقط کاربر واردشده) */
require_once __DIR__ . '/../inc/core/functions.php';
require_login();
media_send((string)($_GET['src'] ?? 'media'), (int)($_GET['id'] ?? 0), !empty($_GET['dl']));
