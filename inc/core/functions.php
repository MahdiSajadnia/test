<?php
/**
 * بوت‌استرپ هسته — هر صفحه فقط همین فایل را require می‌کند.
 * منطق در فایل‌های کوچک inc/core/ است (security ، helpers ، dates ، options ، database ، auth ، activity ، menu ، modules ، search)
 * و کتابخانه‌ها/رابط در inc/lib و inc/ui. کلاس‌های نام‌دار (namespace App\) خودکار از inc/classes بارگذاری می‌شوند.
 * شامل: اتصال و ساخت دیتابیس، ورود و نقش‌ها، تنظیمات، تاریخ شمسی، جستجو، بارگذاری ماژول‌ها
 */

define('APP_ROOT', dirname(__DIR__, 2));        // ریشه‌ی پروژه
define('INC_DIR', APP_ROOT . '/inc');            // کد برنامه (core ، lib ، ui ، settings ، screens)
require_once APP_ROOT . '/config.php';           // تنظیمات اصلی (ریشه پروژه)
require_once INC_DIR . '/core/jdf.php';         // توابع تاریخ شمسی (نسخه سبک)
// (inc/lib/fields.php بعد از تعریف توابع این فایل، در انتهای آن لود می‌شود)

// تعداد اشخاص در هر صفحه لیست (پیش‌فرض؛ از «تنظیمات عمومی» هم قابل تغییر است)
if (!defined('PER_PAGE')) {
    define('PER_PAGE', 20);
}

// پوشه ماژول‌ها
define('MODULE_DIR', APP_ROOT . '/Module');

// نسخه برنامه (در تنظیمات ← بررسی سیستم نشان داده می‌شود تا معلوم باشد کدام نسخه روی سرور اجراست)
define('APP_VERSION', '22.7');

// منطقه زمانی ایران (برای تاریخ و ساعت درست)
date_default_timezone_set('Asia/Tehran');

// ---------- فایل‌های هسته (ترتیب مهم است: امنیت/سشن اول) ----------
require_once INC_DIR . '/core/autoload.php';        // بارگذار خودکار کلاس‌های App\ (PSR-4)
require_once INC_DIR . '/core/security.php';         // هدرهای امنیتی ، سشن ، CSRF
require_once INC_DIR . '/core/helpers.php';          // e ، per_page ، fa_to_en ، ...
require_once INC_DIR . '/core/dates.php';            // تاریخ شمسی
require_once INC_DIR . '/core/options.php';          // تنظیمات (setting / save_setting)
require_once INC_DIR . '/core/database.php';         // db() + مهاجرت‌های نسخه‌دار
require_once INC_DIR . '/core/auth.php';             // ورود و نقش‌ها
require_once INC_DIR . '/core/activity.php';         // لاگ فعالیت‌ها
require_once INC_DIR . '/core/menu.php';             // چیدمان منو
require_once INC_DIR . '/core/modules.php';          // ماژول‌ها و هوک‌ها
require_once INC_DIR . '/core/search.php';           // جستجوی اشخاص
require_once INC_DIR . '/lib/download.php';          // نام/هدر دانلود
require_once INC_DIR . '/core/url.php';              // url() ، redirect()

// کتابخانه‌ها و اجزای رابط (بعد از هسته). مدیریت فیلدها (اجباری/اختیاری و مقدار پیش‌فرض) (setting, db, modules) نیاز دارد
require_once INC_DIR . '/lib/fields.php';

// فایل‌های پیوست اشخاص (آپلود امن)
require_once INC_DIR . '/lib/files.php';
require_once INC_DIR . '/ui/list_tools.php';       // نوار ابزار مشترک لیست‌ها (⚙ ، + ، خروجی)
require_once INC_DIR . '/lib/media.php';             // کتابخانه رسانه و آپلود لحظه‌ای

// کتابخانه ساخت فایل Word (docx) برای ماژول‌ها: docx_p ، docx_table ، docx_save ... (inc/lib/docx.php)
require_once INC_DIR . '/lib/docx.php';

// کتابخانه ساخت فایل اکسل واقعی (xlsx) برای خروجی لیست‌ها: xlsx_send ، xlsx_save (inc/lib/xlsx.php)
require_once INC_DIR . '/lib/xlsx.php';

// کارت پرونده/تنظیمات/داشبورد عمومی ماژول‌های ساده‌ی وابسته به شخص: module_card ، module_settings ، module_home_card (inc/ui/module_card.php)
require_once INC_DIR . '/ui/module_card.php';

// انتخاب شخص با جستجوی زنده + پاپ‌آپ «شخص جدید» (مشترک بین فرم‌های ماژول‌ها): person_picker ، person_quick_add_* (inc/ui/person_picker.php)
require_once INC_DIR . '/ui/person_picker.php';
require_once INC_DIR . '/core/style.php';            // استایل قابل تنظیم (رنگ/فونت)
require_once INC_DIR . '/lib/connectors.php';       // اتصال‌دهنده‌ها (پیامک ، پیام‌رسان‌ها ، هوش مصنوعی)
require_once INC_DIR . '/lib/backup.php';           // پشتیبان‌گیری و بازیابی (تنظیمات ← امنیت)

// هوک boot ماژول‌ها (بعد از بارگذاری همه توابع)
module_hook('boot');
