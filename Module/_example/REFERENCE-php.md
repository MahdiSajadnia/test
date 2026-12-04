# مرجع توابع PHP

فهرست خودکارِ توابع هسته که ماژول‌ها می‌توانند صدا بزنند (امضا + توضیح کوتاه از کامنت بالای تابع). کلاس‌های نام‌دار `App\…` در انتهای فایل آمده‌اند.


## کمکی‌های عمومی
`inc/core/helpers.php`

| تابع | توضیح |
|---|---|
| `e($text)` | نمایش امن متن در HTML |
| `fa_to_en($s)` | تبدیل اعداد فارسی/عربی به انگلیسی |
| `clean_phone($number)` | پاکسازی و اعتبارسنجی شماره؛ خروجی: شماره تمیز، یا false اگر نامعتبر بود |
| `person_name($p)` | نام نمایشی شخص: حقیقی = نام + نام خانوادگی ، حقوقی = نام شرکت |


## تنظیمات
`inc/core/options.php`

| تابع | توضیح |
|---|---|
| `setting($key, $default = '')` | خواندن یک تنظیم؛ اگر ثبت نشده یا خالی بود مقدار پیش‌فرض برمی‌گردد کلید تنظیمات ماژول‌ها با نام ماژول شروع شود، مثلا: donations.unit |
| `save_setting($key, $value)` | ذخیره یک تنظیم |
| `phone_key($number)` | کلید مقایسه شماره‌ها: ۱۰ رقم آخر (09121234567 و +989121234567 یکی حساب می‌شوند)؛ شماره کوتاه‌تر عیناً |
| `org_name()` | نام موسسه (اول از تنظیمات عمومی، بعد از config.php) |
| `org_logo_name()` | لوگوی موسسه (از «تنظیمات عمومی» آپلود می‌شود؛ در چاپ فرم‌ها می‌آید). فایل در پوشه‌ی uploads با نام logo_XXXXXXXXXXXX.ext ذخیره می‌شود و فقط نامش در تنظیمات (کلید org_logo) می‌ماند. |
| `org_logo_path()` | مسیر فایل لوگو روی دیسک؛ null اگر لوگویی انتخاب نشده یا فایل نبود |
| `org_logo_data_uri()` | لوگو به‌صورت data: URI برای گذاشتن مستقیم در <img> (پوشه‌ی uploads از بیرون قابل دسترسی نیست)؛ '' اگر لوگویی نیست |
| `per_page()` | تعداد اشخاص در هر صفحه لیست |


## دیتابیس و مهاجرت‌ها
`inc/core/database.php`

| تابع | توضیح |
|---|---|
| `add_column($pdo, $table, $column, $definition)` | اگر ستونی در جدول نبود اضافه می‌کند؛ اگر اضافه شد true برمی‌گرداند |
| `db()` |  |
| `db_migration_state(PDO $pdo)` | وضعیت مهاجرت‌ها: [کلید => اثر انگشت]؛ اگر جدول هنوز نیست آرایه‌ی خالی (یعنی همه‌چیز اجرا شود) |
| `db_migration_set(PDO $pdo, $key, $fp)` |  |
| `db_migrate_core(PDO $pdo)` | جدول‌ها و مهاجرت‌های هسته (ایمن برای اجرای چندباره) |


## ورود و نقش‌ها
`inc/core/auth.php`

| تابع | توضیح |
|---|---|
| `roles()` | نقش‌های سیستم (برای افزودن نقش جدید فقط یک خط اضافه کنید) |
| `idle_minutes()` | مدت بی‌کاری تا خروج خودکار (دقیقه): تنظیمات ← امنیت (کلید security.idle_min) ؛ اگر نبود SESSION_IDLE_MIN در config.php ؛ وگرنه 480 |
| `require_login()` | در ابتدای هر صفحه محافظت‌شده صدا بزنید. هر بار نقش و فعال‌بودن کاربر از دیتابیس خوانده می‌شود (تغییر نقش یا غیرفعال‌سازی فوری اعمال می‌شود). |
| `is_admin()` | آیا کاربر فعلی مدیر است؟ |
| `require_admin()` | صفحه‌هایی که فقط مدیر می‌بیند |


## لاگ فعالیت‌ها
`inc/core/activity.php`

| تابع | توضیح |
|---|---|
| `me_id()` | شناسه کاربر واردشده (برای ستون created_by)؛ اگر کسی وارد نشده باشد null |
| `who($user_id)` | نام نمایشی کاربر با شناسه (نام کامل، وگرنه نام کاربری). برای null یا کاربر حذف‌شده: «نامشخص» |
| `log_action($action, $detail = '')` | ثبت یک رویداد در لاگ؛ کاربر از سشن گرفته می‌شود. خطای لاگ هرگز نباید کار اصلی را خراب کند. |
| `log_pairs(array $pairs)` | لاگ با جزئیات: «برچسب: مقدار | برچسب: مقدار» (فقط مقدارهای غیرخالی). $pairs = [برچسب => مقدار] |


## چیدمان منو
`inc/core/menu.php`

| تابع | توضیح |
|---|---|
| `menu_default_groups()` | --------------------------------------------------------------------- شخصی‌سازی منوی کناری: ترتیب، عنوان و نمایش هر گروه (تنظیمات ← تنظیمات عمومی ← «مدیریت منو») ذخیره در تنظیم menu.layout به شکل JSON: [{"key": |
| `menu_layout()` |  |
| `menu_apply(array $nav)` | $nav: آرایه‌ی گروه‌ها با کلید 'key'؛ خروجی: همان گروه‌ها با ترتیب/عنوان/نمایش سفارشی |
| `log_limit()` | تعداد لاگ‌های نمایش‌داده‌شده در تب لاگ (از تنظیمات؛ پیش‌فرض ۲۰۰) |
| `by_text($user_id)` | «ثبت: نام کاربر» برای زیر هر اطلاعات |


## ماژول‌ها و هوک‌ها
`inc/core/modules.php`

| تابع | توضیح |
|---|---|
| `modules()` | دسترسی کاربران به ماژول‌ها: ستون users.modules = فهرست نام ماژول‌های مجاز (با کاما)؛ NULL = همه‌ی ماژول‌ها. مدیر همیشه به همه دسترسی دارد. modules() فقط ماژول‌های مجازِ کاربر واردشده را برمی‌گرداند (منو ، پروند |
| `modules_all()` | لیست همه‌ی ماژول‌ها بدون توجه به دسترسی کاربر (فقط یک بار خوانده می‌شود) |
| `module_hook($hook, ...$args)` | اجرای «هوک» ماژول‌ها: هر ماژول می‌تواند در module.php تابعی با نام هوک بدهد (مثل افزونه‌های وردپرس). هوک‌ها: boot (اول هر درخواست) ، head (داخل <head>) ، footer (پایین صفحه) ، dashboard (بالای داشبورد) ، log (ب |
| `settings_tabs()` | زیرمنوهای تنظیمات (فقط مدیر):  کلید => [عنوان، مسیر فایل] تنظیمات همه ماژول‌ها داخل یک زیرمنوی «ماژول‌ها» (با تب‌بندی بین ماژول‌ها) جمع شده‌اند تا منو شلوغ نشود. |
| `settings_modules()` | ماژول‌هایی که تنظیمات دارند (کلید settings در module.php):  نام ماژول => [عنوان، مسیر فایل] |
| `settings_current()` | تب فعال تنظیمات از آدرس: ['tab' => ..., 'mod' => ...] آدرس‌های ماژول‌ها (settings.php?tab=نام_ماژول) که ماژول‌ها بعد از ذخیره به آن ریدایرکت می‌کنند، خودکار به تب «ماژول‌ها» با همان ماژول فعال تبدیل می‌شوند. |
| `render_file($file, array $vars = [])` | اجرای یک فایل و برگرداندن خروجی آن به‌صورت متن (برای تب‌ها و بخش‌های ماژول) چون خروجی ذخیره می‌شود، فایل می‌تواند قبل از نمایش صفحه ریدایرکت هم بکند. |


## تاریخ شمسی (ورودی/نمایش)
`inc/core/dates.php`

| تابع | توضیح |
|---|---|
| `parse_jalali($text)` | تاریخ شمسی واردشده -> میلادی (برای ذخیره در دیتابیس) فرمت‌های قابل قبول: 1379/03/21 ، 21/03/1379 ، 1379.03.21 ، 1379 03 21 خروجی: تاریخ میلادی مثل 2000-06-10 ، یا false اگر نامعتبر بود |
| `to_jalali($ymd)` | تاریخ میلادی دیتابیس -> شمسی برای نمایش (1379/03/21) |
| `today_text()` | نام روز هفته + تاریخ شمسی امروز (برای هدر) |


## تاریخ شمسی (jdf)
`inc/core/jdf.php`

| تابع | توضیح |
|---|---|
| `jcheckdate($jm, $jd, $jy)` | بررسی معتبر بودن تاریخ شمسی (ماه، روز، سال) |
| `tr_num($str, $mod = 'en', $mf = '٫')` | تبدیل اعداد فارسی به انگلیسی |
| `gregorian_to_jalali($gy, $gm, $gd, $mod = '')` | میلادی به شمسی:  خروجی [سال، ماه، روز] |
| `jalali_to_gregorian($jy, $jm, $jd, $mod = '')` | شمسی به میلادی:  خروجی [سال، ماه، روز] |


## جستجوی اشخاص
`inc/core/search.php`

| تابع | توضیح |
|---|---|
| `normalize_fa($s)` | نرمال‌سازی متن فارسی: ی/ي ، ک/ك ، آ/ا/أ/إ ، اعراب ، کشیده ، نیم‌فاصله ، اعداد فارسی ، حروف بزرگ و کوچک |
| `update_search_text($id, $pdo = null)` | ساخت دوباره متن جستجوی یک شخص؛ بعد از هر تغییر در مشخصات یا شماره‌ها صدا زده شود |
| `person_search($q, $module = null)` | ساخت شرط جستجو (جدول persons باید با نام مستعار p در کوئری باشد) - چند کلمه: همه کلمه‌ها باید پیدا شوند (به هر ترتیبی) - مرتب‌سازی: اول نتایجی که با عبارت جستجو شروع می‌شوند، بعد نتایجی که یک کلمه‌شان با آن شرو |


## آدرس و ریدایرکت
`inc/core/url.php`

| تابع | توضیح |
|---|---|
| `repo($table, array $columns) { return new \App\Data\Repository(db(), $table)` | لایه‌ی داده‌ی یک جدول (App\Data\Repository) با دیتابیس برنامه |
| `url($page, array $query = []) { return Url::page($page, $query); })` |  |
| `module_url($module, $page, array $query = []) { return Url::module($module, $page)` |  |
| `redirect($url) { Url::redirect($url); })` |  |


## تم/استایل قابل تنظیم
`inc/core/style.php`

| تابع | توضیح |
|---|---|
| `style_defaults()` |  |
| `style_colors()` | رنگ‌های فعلی (پیش‌فرض + تنظیمات ذخیره‌شده) |
| `style_lum($hex)` | روشنایی نسبی (WCAG) و نسبت کنتراست دو رنگ |
| `style_contrast($a, $b)` |  |
| `style_darken($hex, $f)` | یک رنگ را تیره‌تر کن (۰..۱) |
| `style_fonts()` | فونت‌های ذخیره‌شده: ['head' => 'نام فایل', 'body' => 'نام فایل'] (فقط اگر فایل واقعا هست) |
| `style_theme_tag()` |  |
| `style_font_save($file, $role)` | ذخیره‌ی فونت آپلودشده ($_FILES[...]) برای نقش head|body ؛ خروجی: [نام فایل|'' , خطا|''] |
| `style_font_delete($role)` |  |
| `style_diagnose()` | ---------- تشخیص و تعمیر ---------- خروجی: لیست مشکل‌ها؛ هر مشکل ['text' => شرح فارسی, 'fix' => تابع تعمیر یا null (null = فقط گزارش)] |
| `style_repair()` | تعمیر: همه‌ی مشکل‌های قابل‌تعمیر را رفع می‌کند و شرح کارهای انجام‌شده را برمی‌گرداند |


## نام/هدر دانلود
`inc/lib/download.php`

| تابع | توضیح |
|---|---|
| `dl_name(array $parts, $ext = '')` | --------------------------------------------------------------------- نام فایل‌های دانلودی: نام باید به محتوای فایل مربوط باشد (نه کد انگلیسی بی‌معنی) dl_name(['نامه خارجه', '1405/001', 'موضوع'], 'docx')  ←  «ن |
| `dl_today()` | تاریخ امروز شمسی برای نام فایل: 1405-08-16 |
| `dl_header($name, $inline = false)` |  |


## فیلدهای اشخاص
`inc/lib/fields.php`

| تابع | توضیح |
|---|---|
| `category_lines($text)` | متن چندخطی → آرایه‌ی تمیز (هر خط یک مورد؛ خط خالی و تکراری حذف می‌شود، حداکثر ۱۰۰ نویسه) |
| `cats_parse($raw)` | ---------- دسته‌بندی چندتایی ---------- یک شخص می‌تواند چند دسته‌بندی داشته باشد. در ستون persons.category با جداکننده‌ی «|» و دو سر بسته ذخیره می‌شود: |خیر|پزشک| (دو سرِ بسته یعنی جستجوی دقیق با LIKE '%|خیر|%' |
| `cats_store(array $items)` | آرایه ← مقدار ذخیره‌شده (NULL اگر خالی) |
| `cats_text($raw)` | نمایش برای کاربر: «خیر، پزشک» |
| `cats_like($cat)` | مقدار الگوی LIKE برای «این دسته‌بندی را دارد»:  p.category LIKE :x  (همراه ESCAPE پیش‌فرض بک‌اسلش) |
| `cats_validate($raw, $stored = '')` | خطای اعتبارسنجی؛ '' = درست. هر دسته‌بندی باید در لیست تنظیمات باشد (یا از قبل برای همین شخص ذخیره شده باشد) |
| `cats_checkboxes($name, array $selected, array $extra = [])` | چک‌باکس‌های دسته‌بندی (فرم اشخاص): $selected آرایه‌ی انتخاب‌شده‌ها؛ $stored دسته‌بندی‌های قدیمیِ حذف‌شده از لیست هم نمایش داده می‌شوند |
| `person_categories()` | گزینه‌های «دسته‌بندی» اشخاص از تنظیمات عمومی (کلید general.categories) → [مقدار => مقدار] |
| `person_fields()` | فیلدهای اشخاص (محدوده general) |
| `field_defs($scope)` | مشخصات یک محدوده: ['table' => جدول، 'fields' => فیلدها] ؛ اگر محدوده ناشناخته بود null |
| `field_options($def)` | گزینه‌های یک فیلد select (آرایه ثابت یا تابع) |
| `field_modes($def)` | حالت‌های مجاز مقدار پیش‌فرض برای یک فیلد |
| `field_conf($scope, $key)` | تنظیم فعلی یک فیلد: ['req' => bool, 'mode' => ..., 'val' => ...] |
| `field_required($scope, $key)` | آیا این فیلد اجباری است؟ |
| `field_star($scope, $key)` | ستاره قرمز کنار برچسب فیلدهای اجباری |
| `field_last_value($scope, $key)` | آخرین مقدار ثبت‌شده برای یک فیلد در دیتابیس ('' اگر نبود) |
| `field_default($scope, $key)` | مقدار پیش‌فرض یک فیلد برای فرم «ایجاد» |
| `field_defaults($scope)` | مقدار پیش‌فرض همه فیلدهای یک محدوده: [کلید => مقدار] |
| `field_check($scope, array $data, $type = null)` | بررسی فیلدهای اجباری روی داده‌های فرم؛ خروجی: متن خطا یا '' (اگر همه خوب بود) $type فقط برای محدوده general: فیلدهای مخصوص نوع دیگر بررسی نمی‌شوند |
| `fields_settings_html($scope)` | چاپ جدول مدیریت فیلدها؛ باید داخل یک <form method="post"> باشد |
| `fields_settings_save($scope)` | ذخیره جدول بالا (از $_POST['f']) ؛ خروجی: متن خطا یا '' (اگر ذخیره شد) |


## فایل و آپلود
`inc/lib/files.php`

| تابع | توضیح |
|---|---|
| `file_types()` | همه پسوندهای شناخته‌شده: پسوند => [نوع (image|pdf|ooxml|ole|text) ، MIMEهای قابل قبول finfo ، MIME خروجی] |
| `upload_max_mb()` | حداکثر حجم هر فایل (مگابایت): مقدار «تنظیمات عمومی» اولویت دارد، بعد UPLOAD_MAX_MB در config.php (حد واقعی هم‌چنان از upload_max_filesize و post_max_size در php.ini بیشتر نمی‌شود؛ file_max_bytes() همه را در نظر |
| `file_allowed_exts()` | پسوندهای مجاز فعلی (فقط اشتراک تنظیمات و فهرست شناخته‌شده) |
| `file_max_bytes()` | حداکثر حجم مؤثر (بایت): کمترین مقدار بین تنظیم برنامه و محدودیت‌های php.ini |
| `file_size_text($b)` |  |
| `file_ext($name)` | پسوند فایل (حروف کوچک) از نام |
| `file_validate($tmp, $name, $size)` | بررسی فایل آپلودشده. خروجی: '' اگر سالم است، وگرنه پیام خطا (فارسی) |
| `file_path_of($stored, $for_write = false)` | مسیر روی دیسک (نام ذخیره‌شده فقط 32 حرف hex است؛ هر چیز دیگر رد می‌شود) پوشه‌بندی فایل‌های آپلودی (برای سرعت): همه‌ی فایل‌ها در یک پوشه باشند، با هزاران فایل باز کردن/جستجوی پوشه کند می‌شود. نام فایل‌ها تصادفی  |
| `file_migrate_flat($limit = 5000)` | انتقال فایل‌های قدیمیِ مستقیم‌در‌uploads به زیرپوشه‌ها؛ خروجی: تعداد فایل منتقل‌شده |
| `file_all_stored()` | همه‌ی فایل‌های آپلودی (قدیمی و زیرپوشه‌ای): [نام => مسیر کامل] |
| `file_unlink($stored)` |  |
| `file_icon($ext)` | آیکون ساده برای نوع فایل |
| `fl_tables()` | ====================================================================== پیوست‌های چندفایلی یک رکورد (اموال و ...): توابع عمومی fl_* جدول باید ستون‌های id ، <fk> ، title ، original_name ، stored_name ، ext ، size |
| `fl_list($table, $id)` |  |
| `fl_uploaded_list($key = 'files')` | $_FILES['files'] (چندتایی) ← لیست؛ ورودی خالی نادیده گرفته می‌شود |
| `fl_clean_name($n)` |  |
| `fl_check(array $list)` | همه‌ی فایل‌ها قبل از ذخیره‌ی رکورد بررسی می‌شوند؛ خروجی '' یا اولین خطا |
| `fl_store($table, $id, array $list, array $titles = [])` | ذخیره‌ی فایل‌های بررسی‌شده؛ $titles (اختیاری) عنوان هر فایل به ترتیب؛ خروجی: نام اصلی فایل‌های ذخیره‌شده |
| `fl_delete($table, $id, $file_id)` | حذف یک پیوست (فقط اگر مال همین رکورد باشد)؛ خروجی نام اصلی یا '' |
| `fl_purge($table, $id)` | حذف همه‌ی پیوست‌ها از دیسک (قبل از حذف رکورد اصلی)؛ خروجی نام فایل‌ها |
| `fl_send($table, $file_id)` | ارسال یک پیوست برای نمایش/دانلود (صدازننده باید ورود را بررسی کرده باشد) |


## کتابخانه رسانه
`inc/lib/media.php`

| تابع | توضیح |
|---|---|
| `media_sources()` | جدول‌هایی که فایل دارند: کلید = جدول ؛ مقدار = [ستون رکورد والد ، برچسب ، آدرس والد (%d = شناسه)] |
| `media_ensure()` |  |
| `media_store_upload(array $f, $title = '')` | ذخیره‌ی یک فایل آپلودشده ($_FILES[...] تکی) در media؛ خروجی [ردیف | null, خطا] |
| `media_claim($table, $parent_id, $ids, $titles = [])` | فایل‌های لحظه‌ای را به رکورد وصل می‌کند. $ids = $_POST['media_ids'] ، $titles = $_POST['media_title'] (کلید = شناسه) فقط فایل‌هایی که همین کاربر آپلود کرده (ادمین: همه). خروجی: نام اصلی فایل‌های وصل‌شده |
| `media_prefill_attr()` | وقتی فرم با خطا برگشت: فایل‌های لحظه‌ایِ قبلاً آپلودشده دوباره در فیلد نشان داده شوند (attribute آماده‌ی HTML) |
| `media_find($src, $id)` | یک فایل از هر جدول (media یا جدول‌های media_sources) ← ردیف + [جدول] |
| `media_send($src, $id, $dl = false)` | ارسال فایل برای نمایش/دانلود (ورود قبلاً بررسی شده) |
| `media_query($q, $kind, $page, $per)` | همه‌ی فایل‌ها (UNION) با جستجو؛ خروجی [ردیف‌ها ، کل] |


## پشتیبان
`inc/lib/backup.php`

| تابع | توضیح |
|---|---|
| `backup_dir()` |  |
| `backup_tables()` | فقط جدول‌های واقعی (نه view) |
| `backup_val($pdo, $v)` | یک مقدار برای نوشتن در SQL: همه‌چیز در یک خط |
| `backup_make_sql($path)` | ساخت فایل SQL؛ خروجی: true یا پیام خطا |
| `backup_upload_files()` | فایل‌های پیوستی که باید داخل zip بیایند (نام تصادفی ۳۲ حرفی و لوگو) |
| `backup_make_zip($path)` |  |
| `backup_save($with_files = false, $prefix = 'backup')` | ساخت یک نسخه و نگه‌داشتن آن روی سرور؛ خروجی [نام فایل, خطا] |
| `backup_valid_name($n)` | نام فایل پشتیبان معتبر (جلوگیری از پیمایش مسیر) |
| `backup_list()` |  |
| `backup_check_line($line)` | قبل از اجرا، همه‌ی خط‌های SQL بررسی می‌شوند؛ فقط دستورهای شناخته‌شده‌ی خودِ پشتیبان مجازند. |
| `backup_restore($file)` | بازیابی از مسیر یک فایل .sql یا .zip ؛ خروجی: [true, پیام] یا [false, خطا] |


## خروجی Word
`inc/lib/docx.php`

| تابع | توضیح |
|---|---|
| `docx_sizes()` |  |
| `docx_margins($size, $custom = null)` |  |
| `docx_width($size, $margins = null)` |  |
| `docx_page_number(array $ctx, $fmt = 'n')` |  |
| `docx_ctx(array $o = [])` |  |
| `docx_fa_digits($s)` |  |
| `docx_x($s)` |  |
| `docx_p($text, array $o, array $ctx)` |  |
| `docx_rule($after = 160)` |  |
| `docx_table(array $cells, $total)` |  |
| `docx_save($body, $dest, $size, array $ctx, $footer = '', array $o = [])` |  |


## خروجی Excel
`inc/lib/xlsx.php`

| تابع | توضیح |
|---|---|
| `xlsx_col($i)` |  |
| `xlsx_x($s)` |  |
| `xlsx_cell($col, $row, $v, $style = 0)` |  |
| `xlsx_save($dest, $sheet_title, array $headers, array $rows, ?array $total = null)` |  |
| `xlsx_send($filename, $sheet_title, array $headers, array $rows, array $opts = [])` |  |


## خواندن Excel
`inc/lib/xlsx_read.php`

| تابع | توضیح |
|---|---|
| `xlsx_col_index($ref)            // «C5» ← 2)` |  |
| `xlsx_xml($zip, $name)` |  |
| `xlsx_read($path, $max_rows = 5000)` |  |


## اتصال‌دهنده‌ها (پیامک/AI/پیام‌رسان)
`inc/lib/connectors.php`

| تابع | توضیح |
|---|---|
| `cn_legacy_map()` | کلیدهای قدیمی ← کلید جدید (برای مهاجرت یک‌باره) |
| `cn_migrate()` |  |
| `cn_migrate_ai()` | نسخه 21.6: تنظیمات تک‌سرویسِ قدیمی «هوش مصنوعی» (ai_provider/ai_key/ai_model/ai_base) به ساختار چندسرویسی منتقل می‌شود |
| `cn_opt($key, $default = '')` |  |
| `cn_set($key, $value)` |  |
| `cn_http($url, array $headers = [], $body = null, $timeout = 10, $method = null)` | یک درخواست HTTP؛ خروجی [کد HTTP, متن پاسخ, خطای اتصال] |
| `cn_http_table()` |  |
| `cn_code_table()` |  |
| `cn_recipient_status_table()` | وضعیت هر گیرنده (message_status در گزارش گیرندگان) |
| `cn_explain_http($http, $err = '')` | تفسیر یک نتیجه‌ی HTTP عمومی؛ خروجی [عنوان, علت, راه‌حل] |
| `cn_explain_edge(array $r)` | پاسخ Edge (خروجی cn_edge) ← متن کامل «کد + تفسیر» برای نمایش و لاگ |
| `cn_mobile($n)` | هر شکل شماره‌ی موبایل ایران ← 09xxxxxxxxx ؛ نامعتبر = false |
| `cn_e164($mobile)` | 09121234567 ← +989121234567 (قالب E.164 که Edge می‌خواهد) |
| `cn_is_mci($mobile)` | همراه اول؟ (تقریبی: 0910 تا 0919 و 0990 و 0991) |
| `cn_sms_pattern_ready()` |  |
| `cn_sms_pattern($mobile, $pattern_code, array $vars)` | $vars آرایه‌ی «نام متغیر ← مقدار» ؛ خروجی [موفق؟, توضیح] |
| `cn_edge_ready()` |  |
| `cn_edge($method, $path, $body = null, $timeout = 30)` | درخواست به Edge؛ خروجی ['http','ok','data','meta','raw','err'] |
| `cn_sms_credit()` | موجودی پنل (ریال)؛ خروجی [آرایه‌ی نتیجه, اعتبار|null] |
| `cn_sms_price($message)` | هزینه‌ی یک پیام (ریال) برای سرشماره‌ی تنظیم‌شده؛ خروجی [نتیجه, ['mci'=>,'other'=>,'parts'=>]|null] |
| `cn_sms_estimate(array $mobiles, $message)` | برآورد هزینه‌ی ارسال یک متن به یک لیست موبایل (09...)؛ مبلغ‌ها ریال |
| `cn_sms_bulk_send(array $mobiles, $message, $utc = null)` | ارسال مستقیم؛ همه‌ی موبایل‌ها در دسته‌های 1000تایی. $utc = 'Y-m-d H:i:s' (UTC) یا null. خروجی: ['ok'=>تعداد دسته‌ی موفق, 'fail'=>..., 'ids'=>[...], 'sent'=>تعداد گیرنده‌ی پذیرفته‌شده, 'errors'=>[متن تفسیر], 'la |
| `cn_send_rubika($text)` |  |
| `cn_send_bale($text)` |  |
| `cn_send_telegram($text)` |  |
| `cn_get_updates($messenger, $token)` | دریافت آخرین پیام‌های ربات (برای پیدا کردن chat_id روبیکا/بله) |
| `cn_providers()` | id => [عنوان, نوع API (cloudflare|openai|anthropic), آدرس پایه‌ی پیش‌فرض, مدل پیشنهادی, راهنمای گرفتن کلید] |
| `cn_apis_migrate()` | ---------- ذخیره و خواندن APIها ---------- |
| `cn_apis()` |  |
| `cn_apis_save(array $list)` |  |
| `cn_api($id)` |  |
| `cn_provider_id($p)` | نام‌های قدیمی/ویژه: ai (و خالی) = زنجیره‌ی همه‌ی APIها ، cf = اولین API نوع Cloudflare ؛ شناسه‌ی ناشناس = ai |
| `cn_api_new_id()` |  |
| `cn_api_enabled($a)` | فقط حروف/عدد ؛ کلید/آدرس بیرون از این به‌هم نمی‌ریزد |
| `cn_api_models($a, $only_on = true)` |  |
| `cn_proxy_on($id)` | ---------- پروکسی ---------- |
| `cn_llm_send($id, $url, array $headers, $body, $timeout = 60, $method = null)` | ارسال درخواست (مستقیم یا از طریق ورکر پروکسی). پروکسی: همان درخواست + هدرهای X-Target-URL و X-Proxy-Secret |
| `cn_llm_conf($id, $model = null)` | پیکربندی اتصال یک API و یک مدل؛ خروجی [url, headers, model, خطا, نوع API, شناسه] |
| `cn_api_note($id, $model, $ok, $err = '', $ms = 0)` | ---------- وضعیت و آمادگی ---------- ثبت نتیجه‌ی آخرین استفاده‌ی یک مدل (برای نمایش ✅/❌ در کارت API). موفقیتِ تکراری هر بار نوشته نمی‌شود. |
| `cn_provider_ready($id)` | آیا اتصال یک API (یا زنجیره‌ی 'ai') آماده است؟ |
| `cn_ai_failover_on()` |  |
| `cn_ai_pairs($profile, $force_model = null)` | زنجیره‌ی تلاش: [[apiId, model], ...] به‌ترتیب اولویت. $force_model: تست یک مدل مشخص (بدون توجه به روشن/خاموش بودن) |
| `cn_llm_chat($profile, array $messages, array $tools = [], array $opts = [])` | ---------- گفتگو با مدل ---------- برای هر پروفایل: 'ai' = زنجیره‌ی همه‌ی APIها ؛ شناسه‌ی API = مدل‌های همان API ؛ $opts['model'] = فقط همان مدل (تست) |
| `cn_llm_chat_one($id, $model, array $messages, array $tools = [], array $opts = [])` | یک تماس با یک API و یک مدل مشخص (بدون جایگزینی) |
| `cn_llm_params($profile = 'ai')` | پارامترهای پیش‌فرض (دما/حداکثر توکن) — برای همه‌ی APIها یکی است (تنظیمات عمومی هوش مصنوعی) |
| `cn_assist_profile()` | سرویس دستیار نگارش (دکمه‌ی ✨ در فرم‌ها): زنجیره‌ی APIها اگر آماده بود؛ '' = غیرفعال/ناآماده |
| `cn_ai_ready()` | استفاده‌ی عمومی (برای ماژول‌ها): list($ok, $text, $err) = cn_ai_complete('سوال', 'نقش سیستم'); |
| `cn_ai_complete($prompt, $system = '', array $opts = [])` |  |
| `cn_models_fetch($id)` | ---------- لیست آنلاین مدل‌های هر API (کش‌شده در ai_<id>_models) ---------- خروجی [مدل‌ها|null, خطا]؛ هر مدل ['id','desc','fc'] ؛ fc: true/false/null (پشتیبانی function calling؛ null = نامعلوم) |
| `cn_models_cached($id)` |  |
| `cn_llm_error($code, $res, $err, $pid = '')` | پیام خطای خوانا از پاسخ سرویس (Cloudflare: errors[0].message ؛ OpenAI/Claude: error.message) |
| `cn_anthropic_convert(array $messages, array $tools)` | تبدیل پیام‌ها/ابزارهای فرمت OpenAI به فرمت Messages API شرکت Anthropic |
| `cn_proxy_worker_code()` | کد «ورکر جامع» Cloudflare: یک ورکر برای همه‌ی اتصال‌های بیرونی (هوش مصنوعی ، تلگرام ، و هر سرویس بعدی) قرارداد: همان درخواست + هدرهای X-Target-URL (مقصد) و X-Proxy-Secret (رمز). برای سرویس تازه فقط دامنه‌اش را  |
| `cn_worker_code()` | کد نمونه‌ی Cloudflare Worker برای تلگرام |
| `cn_help_html()` | جدول راهنمای کدهای خطا (در تنظیمات اتصال‌دهنده و صفحه‌ی پیام انبوه) |
| `cn_cf_worker_code()` | کد نمونه‌ی ورکر Workers AI شخصی (نوع «Cloudflare — ورکر شخصی») کد نمونه‌ی ورکر (حالت worker): binding با نام AI و راز SECRET ؛ ورودی/خروجی را به فرمت OpenAI تبدیل می‌کند |


## کارت/فرم/تنظیمات/داشبورد ماژول‌های شخص‌محور
`inc/ui/module_card.php`

| تابع | توضیح |
|---|---|
| `mc_inline_select(array $m, $k, array $def, array $row)` | واحد مبلغ ماژول متن کامل جزئیات یک ردیف ماژول برای لاگ (و در نتیجه پیام‌رسان‌ها): «دارو: ... | کد رهگیری: ... | مبلغ حمایت: ... تومان» $vals مقدارهای ذخیره‌شده (کلید فیلد ← مقدار)؛ با $old (ردیف قبلی) در ویرایش |
| `mc_log_text(array $m, array $vals, array $old = null)` |  |
| `mc_unit(array $m)` |  |
| `mc_label($def)` | عنوان ستون بدون توضیح داخل پرانتز (برای پیام خطا) |
| `mc_parse(array $m, array $form, &$err)` | اعتبارسنجی و تبدیل مقدارهای فرم یک ماژول (مشترک بین کارت پرونده و صفحه‌ی «جدید») $form = [کلید فیلد => متن خام] ؛ $err با مرجع برمی‌گردد ('' = بدون خطا) ؛ خروجی: [کلید => مقدار آماده‌ی ذخیره] |
| `mc_field_html(array $m, $k, array $def, $val, $unit)` | یک کادر فرم (برچسب + ورودی) برای فیلد $k ماژول؛ $val = مقدار فعلی |
| `module_card(array $m, $id, array $p)` | کارت داخل پرونده شخص (تاشو، با آدرس #mod-NAME) ؛ داخل person.php با render_file اجرا می‌شود، پس می‌تواند ریدایرکت کند |
| `module_new_page(array $m)` | صفحه‌ی «جدید» (زیرمنوی اول ماژول): انتخاب شخص از بانک اطلاعات (+ «شخص جدید» با پاپ‌آپ) و پر کردن فیلدهای ماژول. در module.php:  'pages_first' => true ,  'pages' => ['new' => ['title' => 'جدید', 'file' => 'new.p |
| `module_settings(array $m)` | تب تنظیمات ماژول (فقط مدیر): واحد مبلغ + جدول اجباری/اختیاری و پیش‌فرض فیلدها. کلیدها: NAME.unit ، NAME.fields |
| `module_home_card(array $m)` | کارت داشبورد: تعداد، جمع اولین فیلد عددی، آخرین موارد (با لینک به همان بخش در پرونده شخص) |


## لیست و فیلتر ماژول
`inc/ui/module_list.php`

| تابع | توضیح |
|---|---|
| `module_has_list($m)` | آیا این ماژول لیست خودکار دارد؟ (جدول و فیلدهایش تعریف شده باشد) |
| `list_ops($kind)` | عملگرهای هر نوع فیلد: [کلید => عنوان] ؛ needs_value=false برای «خالی است / خالی نیست» |
| `list_fields($m)` | فیلدهای قابل فیلتر: [کلید => ['label','kind','group','options'?]] فیلد ماژول: کلید خودش (مثلا amount) ؛ فیلد شخص: person.<کلید> ؛ نام اهداکننده: person.name |
| `list_agg_expr($m, $f)` | عبارت SQL فیلدهای agg.* (زیرپرسش هم‌بسته با d.person_id)؛ null = فیلد aggregate نیست |
| `list_esc_like($t)` | پارامتر یکتا برای شرط‌ها |
| `list_build_filter($m, array $raw)` | ورودی: شرط‌های خام [['f'=>..,'o'=>..,'v'=>..,'j'=>'and'|'or'], ...] خروجی: [شرط SQL یا '' ، پارامترها ، شرط‌های تمیزشده برای نمایش در فرم ، پیام خطا] |
| `list_ai_prompt($m)` | پرامت آماده برای مدل زبانی؛ از فیلدهای خود ماژول ساخته می‌شود |
| `list_parse_json($text)` | خلاصه JSON مدل زبانی → شرط‌های خام همین سیستم |


## نوار ابزار لیست‌ها
`inc/ui/list_tools.php`

| تابع | توضیح |
|---|---|
| `list_tools_handle()` | ابزار مشترک بالای لیست‌ها (مثل صفحه‌ی اشخاص): آیکن خروجی اکسل ، ⚙ گزینه‌های صفحه (ستون‌ها + تعداد رکورد) ، + افزودن list_tools_handle()                 ← در ابتدای صفحه (ذخیره‌ی تعداد رکورد هر صفحه) list_tools( |
| `list_tools(array $o)` |  |
| `list_tools_panel($key, $cols = 'auto', array $always = [])` |  |
| `load()` |  |
| `apply(show)` |  |
| `list_tools_panel_auto($key)` | ستون‌ها را خودکار از سرتیتر جدول لیست می‌خواند (برای صفحه‌هایی که data-col ندارند): ستون اول همیشه دیده می‌شود |
| `apply()` |  |


## انتخاب‌گر شخص
`inc/ui/person_picker.php`

| تابع | توضیح |
|---|---|
| `person_quick_add_button($prefix = 'pq')` | دکمه‌ی باز کردن پاپ‌آپ (کنار کادر جستجو می‌نشیند؛ width:auto چون .stack دکمه‌ها را تمام‌عرض می‌کند) |
| `person_quick_add_dialog($q, $pid, $hint = '', $prefix = 'pq')` | پاپ‌آپ ذخیره سریع + جاوااسکریپت. $q = id کادر متنی، $pid = id کادر مخفی شناسه، $hint = id متن راهنما (اختیاری) پاپ‌آپ «همه‌ی فیلدهای فرم پرونده» (form.php) را دارد: نوع، نام، تاریخ تولد، کد ملی، چند شماره، دسته |
| `f(name) { return form.querySelector('[data-f=' + name + ']'); })` |  |
| `catsFromHidden()` |  |
| `el(tag, attrs) { var x = document.createElement(tag); for (var a in attrs)` |  |
| `showErr(m, href)` |  |
| `resetPhones() { phones.innerHTML = ''; addPhone(); })` | ---------- شماره‌ها: هر چقدر لازم است کادر اضافه می‌شود؛ کادر خالی ذخیره نمی‌شود ---------- |
| `addPhone()` |  |
| `addFile()` | ---------- فایل‌ها: صف (بعد از ذخیره شخص، یکی‌یکی آپلود می‌شوند) ---------- |
| `collectFiles() {                           // [{title, file}] یا null (با پیام خطا)` |  |
| `dupCheck(kind, value, box)` | ---------- هشدار تکراری (dup_check.php): کد ملی = خطا ، شماره = فقط اطلاع‌رسانی ---------- |
| `sync()` | ---------- نوع شخص: کادرهای مربوط نمایش داده می‌شوند ---------- |
| `reset() {                                  // مقدار پیش‌فرض (تنظیمات عمومی) )` |  |
| `mode(id)` | حالت پاپ‌آپ: جدید (editId=0) یا ویرایش شخص انتخاب‌شده |
| `refreshEdit() { if (editBtn) editBtn.hidden = !(parseInt(pid.value, 10) > 0); })` | دکمه‌ی ویرایش فقط وقتی شخصی انتخاب شده دیده می‌شود (با تایپ دوباره در کادر جستجو، انتخاب باطل و دکمه پنهان می‌شود) |
| `close() { if (dlg.close) dlg.close(); else dlg.removeAttribute('open'); })` |  |
| `upload(list, i, id, failed)` |  |
| `person_picker($pid, $name, $label = 'شخص (از بانک اطلاعات)', $prefix = 'pk')` | بخش کامل انتخاب شخص برای فرم‌های تازه: برچسب + کادر جستجو + «+ شخص جدید» + راهنما + پاپ‌آپ $pid شناسه‌ی شخص انتخاب‌شده (۰ = هنوز نه) ، $name نام او برای نمایش. کادر مخفی به نام person_id ارسال می‌شود. |


## کلاس‌ها (`inc/classes` ، namespace `App\`، بارگذاری خودکار PSR-4)

| کلاس / متد | کار |
|---|---|
| `App\Support\Url::page($name, $query)` | آدرس صفحه؛ با `CLEAN_URLS` بدون `.php` (میان‌بر: `url()`) |
| `App\Support\Url::module($module, $page, $query)` | آدرس صفحه‌ی ماژول (میان‌بر: `module_url()`) |
| `App\Support\Url::redirect($url)` | ریدایرکت و خروج (میان‌بر: `redirect()`) |
| `App\Data\Repository` (میان‌بر: `repo($table, $columns)`) | لایه‌ی داده‌ی یک جدول: `find($id)` ، `all($where,$args,$order,$limit,$offset)` ، `count($where,$args)` ، `paginate($page,$per,$where,$args,$order)` ← `['rows','total','pages','page']` ، `insert(array)` ← id ، `update($id,array)` ، `delete($id)` |
