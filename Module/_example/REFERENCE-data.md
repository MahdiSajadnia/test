# مرجع داده: تاریخ شمسی، مبلغ، دیتابیس، فایل، لاگ

## ۱. تاریخ شمسی

قانون: **در دیتابیس میلادی (`DATE` / `DATETIME`)، در رابط شمسی (`1405/09/08`)**. تبدیل را فقط با این توابع انجام دهید.

| تابع | کار |
|---|---|
| `to_jalali('2026-11-29')` | میلادی دیتابیس ← `'1405/09/08'` (برای نمایش؛ خالی ← `''`) |
| `parse_jalali('1405/09/08')` | شمسی کاربر ← `'2026-11-29'` یا `false` اگر نامعتبر. فرمت‌ها: `1379/03/21` ، `21/03/1379` ، `1379.03.21` ، `1379 03 21`؛ ارقام فارسی هم پذیرفته است |
| `today_text()` | «یکشنبه 1405/09/08» (هدر) |
| `fa_to_en($s)` | ارقام فارسی/عربی ← انگلیسی (قبل از هر اعتبارسنجی عددی) |
| `normalize_fa($s)` | یکسان‌سازی حروف عربی ← فارسی (ی/ک) برای جستجو |
| `gregorian_to_jalali($gy,$gm,$gd,$mod='')` | آرایه `[jy,jm,jd]` ؛ با `$mod='/'` رشته‌ی `jy/jm/jd` (jdf) |
| `jalali_to_gregorian($jy,$jm,$jd,$mod='')` | معکوس بالا |
| `jcheckdate($jm,$jd,$jy)` | معتبر بودن تاریخ شمسی |
| `tr_num($str,'fa'|'en')` | تبدیل ارقام در رشته |

الگوی فرم:

```php
// نمایش
<input type="text" name="at" value="<?= e(to_jalali($row['at'] ?? '')) ?>" inputmode="numeric" placeholder="1405/09/08">
// ذخیره
$d = trim((string)($_POST['at'] ?? ''));
$at = $d === '' ? null : parse_jalali($d);
if ($d !== '' && $at === false) $err = 'تاریخ معتبر نیست (مثال: 1405/09/08).';
```

در لیست خودکار (`fields`) نوع `'kind' => 'date'` همین کار را خودکار می‌کند؛ `'mode' => 'today'` یعنی پیش‌فرض امروز.
زمان‌ها (`created_at`) به‌صورت `date('Y-m-d H:i:s')` و منطقه‌ی زمانی `Asia/Tehran` است (در هسته تنظیم شده).

## ۲. مبلغ و عدد

- ورودی مبلغ: `<input data-money data-unit="تومان">` (راهنما در `REFERENCE-ui.md`).
- ذخیره: `BIGINT`؛ قبل از ذخیره: `$n = (int)preg_replace('/\D/', '', fa_to_en($_POST['amount'] ?? ''));`
- نمایش: `number_format($n)` و واحد از `setting('نام.unit','تومان')` یا `mc_unit($module)`.
- شماره موبایل: `clean_phone($s)` ← شماره‌ی تمیز یا `false`.

## ۳. دیتابیس

- همیشه `db()` (PDO، حالت استثنا، `FETCH_ASSOC`) و **`prepare` + پارامتر**؛ نام جدول/ستون هرگز از کاربر نیاید (فقط از لیست سفید).
- **مهاجرت نسخه‌دار:** `schema` ماژول در هر درخواست اجرا **نمی‌شود**؛ هسته اثر انگشت `module.php` (+ کلید اختیاری `'version' => 3`) را در جدول `schema_meta` نگه می‌دارد و فقط وقتی عوض شد `schema` را اجرا می‌کند. پس هر تغییر ساختار (جدول/ستون تازه) را داخل `schema` بنویسید و `module.php` (یا `version`) را تغییر بدهید؛ `schema` باید **چندبار اجرا شدن** را تحمل کند (`IF NOT EXISTS` ، `add_column`).
- **لایه‌ی داده:** برای CRUD ساده از `repo('جدول', ['ستون‌های قابل نوشتن'])` استفاده کنید: `find` ، `all` ، `count` ، `paginate` ، `insert` ، `update` ، `delete` (لیست سفید ستون + پارامتر؛ بدون SQL دستی). پرس‌وجوهای پیچیده (JOIN، گزارش) را با `db()->prepare()` بنویسید.
- ساخت جدول در `schema`: `CREATE TABLE IF NOT EXISTS`, `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4`، ستون‌های `id INT AUTO_INCREMENT PRIMARY KEY` ، `created_by INT NULL` ، `created_at DATETIME`.
- ستون تازه روی جدول موجود: `add_column($pdo, 'جدول', 'ستون', 'INT NULL')` (امن برای اجرای چندباره؛ تغییر ساختار را هرگز با `ALTER` مستقیم ننویسید).
- ارتباط با شخص: ستون `person_id INT NOT NULL` + `FOREIGN KEY (person_id) REFERENCES persons(id) ON DELETE CASCADE` (برای ماژول‌های `table`+`fields` لازم است).
- نام جدول‌های ماژول را با پیشوند ماژول بنویسید (`hs_rooms`، `events_logs`) تا تداخل نشود.
- تنظیمات: `setting('ماژول.کلید','پیش‌فرض')` / `save_setting('ماژول.کلید', $v)` (متن کوتاه؛ داده‌ی ساخت‌یافته را `json_encode` کنید).

## ۴. کاربر، دسترسی، لاگ

| تابع | کار |
|---|---|
| `require_login()` | (صفحه‌های ماژول از قبل لاگین‌اند) |
| `is_admin()` / `require_admin()` | نقش مدیر؛ صفحه‌ی تنظیمات را با `require_admin()` ببندید |
| `me_id()` | شناسه‌ی کاربر؛ برای `created_by` |
| `$_SESSION['user']` / `['role']` / `['modules']` | نام کاربری، نقش، فهرست ماژول‌های مجاز (`NULL` = همه) |
| `log_action('عنوان', log_pairs(['کلید'=>'مقدار']))` | ثبت در «لاگ فعالیت‌ها» (و هوک `log` و ارسال خودکار به پیام‌رسان‌ها)؛ هر ثبت/ویرایش/حذف را لاگ کنید |

## ۵. فایل و رسانه

- آپلود با `<input type="file">` (UI خودکار)؛ اعتبارسنجی: `file_validate($tmp, $name, $size)` (پسوند مجاز، حجم، نوع). نام روی دیسک تصادفی (`stored_name` ۳۲ نویسه) در `uploads/` و **هرگز نام اصلی** برای ذخیره استفاده نشود.
- دانلود: از `api/file_get.php` / `api/asset_file_get.php` / `api/media_get.php` (کنترل دسترسی دارند)؛ مستقیم به `uploads/` لینک ندهید.
- کتابخانه‌ی رسانه و آپلود لحظه‌ای: `inc/lib/media.php` + `data-instant` (نمونه: ماژول `assets`).
- خروجی Excel: `inc/lib/xlsx.php` ؛ ورودی Excel: `xlsx_read.php` ؛ Word: `docx.php` (نمونه: `correspondence` دانلود نامه).

## ۶. الگوی امن صفحه‌ی POST (PRG)

1. ریدایرکت‌ها و پردازش POST **اول فایل** و قبل از هر خروجی.
2. اعتبارسنجی ← خطا: همان فرم با مقادیر وارد‌شده و `<p class="error">`.
3. موفق: `header('Location: module_page.php?m=NAME&p=list&saved=1'); exit;` (جلوگیری از ارسال دوباره) و نمایش پیام با `?saved=1`.
4. هر ورودی: `trim` + `mb_substr` برای طول؛ عدد با `(int)`؛ مقدار انتخابی در لیست سفید.
5. هر خروجی: `e()` ؛ در `value=""` هم.
6. حذف فقط با POST + `confirm`.
7. CSRF هم‌مبدأ را هسته خودش برای همه‌ی POSTها بررسی می‌کند.
