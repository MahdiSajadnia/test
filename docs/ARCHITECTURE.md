# معماری پروژه

```
/
├── index.php            نقطه‌ی ورود (ریدایرکت به login)
├── config.php           تنظیمات پایه (دیتابیس، نام سازمان)
├── .htaccess            امنیت + آدرس‌های تمیز (بدون .php)
│
├── login.php  dashboard.php  persons.php  person.php
├── media.php  settings.php  persons_io.php
├── module_list.php  module_page.php        ← صفحه‌های قابل‌دسترسی (کنترلرهای نازک؛ هر کدام آدرس عمومی‌اند)
├── app.php              ← ورودی عمومیِ «برنامه‌ی مستقل» ماژول‌ها (/slug)؛ هیچ فایل مخصوص ماژولی در ریشه نیست
│
├── inc/                 ← تمام کد برنامه (از وب مستقیم اجرا نمی‌شود)
│   ├── core/            هسته (هر فایل یک مسئولیت): functions.php (فقط بوت‌استرپ)، security، helpers، dates، jdf، options (تنظیمات)،
│   │                    database (db + مهاجرت نسخه‌دار)، auth، activity (لاگ)، menu، modules (ثبت ماژول و هوک)، search، url، autoload، style
│   ├── classes/         کلاس‌های namespace شده App\… (PSR-4، بارگذاری خودکار): Support\Url ، Data\Repository
│   ├── lib/             کتابخانه‌ها: fields، files، media، docx، xlsx، xlsx_read، backup، connectors (AI/SMS/پیام‌رسان)
│   ├── ui/              قالب و اجزای مشترک: header، footer، list_tools، module_card، module_list، person_picker
│   ├── screens/         محتوای صفحه‌هایی که یک روتر آن‌ها را include می‌کند (درون‌ریزی/برون‌بری اشخاص)
│   └── settings/        تب‌های «تنظیمات» (general، users، style، connectors، security، system، logs، modules)
│
├── Module/              ← افزونه‌ها؛ هر پوشه یک ماژول با README.md (راهنما: Module/_example/README.md)
├── api/                 ← endpointهای JSON/Ajax (جستجو، آپلود، چت‌بات، AI)
├── assets/
│   ├── css/src/*.css    منبع استایل به ترتیب لایه‌ها (base ← look ← professional ← luxury ← connectors ← theme-v24 ← hamrahsara)
│   ├── css/style.css    خروجی ساخته‌شده (php tools/build_css.php)
│   ├── js/              ui، theme، money، chatbot، ai-assist
│   └── fonts/           فونت‌های آپلودی (از تب استایل)
├── uploads/             فایل‌های کاربران (اجرای PHP ممنوع)
├── tools/               ابزارها: reset.php (روی سرور واقعی حذف شود)، build_css.php (فقط CLI)
├── composer.json        تعریف autoload PSR-4 (بدون نیاز به Composer هم کار می‌کند)
└── docs/                مستندات (این فایل)
```

## اصول

1. **ریشه فقط صفحه‌هاست.** هر فایل ریشه یک آدرس عمومی است و فقط ورودی را آماده می‌کند؛ منطق در `inc/` است.
2. **یک نقطه‌ی بوت:** هر صفحه با `require_once __DIR__ . '/inc/core/functions.php'` شروع می‌شود؛ آن فایل ثابت‌های `APP_ROOT` و `INC_DIR` را می‌سازد و بقیه‌ی `inc/lib` و `inc/ui` را بار می‌کند. مسیرها همیشه با `INC_DIR` / `APP_ROOT` ساخته شوند، نه `../`.
3. **لایه‌بندی وابستگی:** `core` ← `lib` ← `ui` ← صفحه‌ها/ماژول‌ها. کد هسته به ماژول خاصی وابسته نیست؛ ماژول‌ها فقط از طریق `module.php` و هوک‌ها وصل می‌شوند.
4. **ماژول = پوشه.** افزودن/حذف قابلیت بدون تغییر هسته (راهنما: `Module/_example/README.md`).
5. **assets بر اساس نوع:** `css/` ، `js/` ، `fonts/`؛ مسیرها در قالب‌ها با `filemtime` نسخه‌دار می‌شوند.
6. **مهاجرت نسخه‌دار:** ساخت/تغییر جدول در `db_migrate_core()` و `schema` ماژول‌ها فقط وقتی اجرا می‌شود که اثر انگشت فایل (جدول `schema_meta`) عوض شده باشد؛ نه در هر درخواست.
7. **کد تازه کلاس‌محور:** کلاس‌های `App\…` در `inc/classes`؛ توابع قدیمی (`e`، `db`، `setting` …) برای سازگاری می‌مانند. آدرس‌ها با `url()` / `module_url()`؛ CRUD ساده با `repo()`.
8. **نام‌گذاری:** فایل‌ها `snake_case` ؛ توابع ماژول با پیشوند یکتا (`hs_` ، `evt_`)؛ کلید تنظیمات با نام ماژول (`events.hour`).

## افزودن چیز جدید

| می‌خواهم… | کجا |
|---|---|
| یک قابلیت/بخش جدید | ماژول جدید در `Module/` |
| تب جدید تنظیمات هسته | فایل در `inc/settings/` + ثبت در `settings_tabs()` |
| تابع کمکی عمومی | `inc/lib/` (یا `inc/core/functions.php` اگر هسته‌ای است) |
| جزء رابط مشترک | `inc/ui/` |
| endpoint Ajax | `api/` |
