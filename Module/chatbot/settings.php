<?php
/**
 * تنظیمات ماژول «چت‌بات» (تنظیمات ← ماژول‌ها ← چت‌بات، فقط مدیر)
 * اتصال به مدل در «تنظیمات ← اتصال‌دهنده ← Cloudflare AI (چت‌بات)» است؛ این‌جا فقط رفتار ایجنت.
 * کلیدها: chatbot.enabled ، .provider (cf|ai) ، .allow_write ، .mask ، .rate_limit ، .max_rows ، .history ، .welcome ، .suggestions ، .extra_prompt
 * پایین صفحه: ممیزی (آخرین پیام‌ها و پیشنهادهای نوشتن) برای نظارت مدیر.
 */
require_once __DIR__ . '/lib.php';
$do = (string)($_POST['do'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $do === 'save') {
    $n = function ($k, $d, $lo, $hi) { return (string)max($lo, min($hi, (int)fa_to_en((string)($_POST[$k] ?? $d)))); };
    save_setting('chatbot.enabled', !empty($_POST['enabled']) ? '1' : '0');
    $pv = (string)($_POST['provider'] ?? 'ai');
    $pv = ($pv === 'ai' || cn_api($pv)) ? $pv : 'ai';
    save_setting('chatbot.provider', $pv);
    $fbk = (string)($_POST['fallback'] ?? '');
    $fbk = cn_api($fbk) ? $fbk : '';
    save_setting('chatbot.fallback', $fbk);
    save_setting('chatbot.allow_write', !empty($_POST['allow_write']) ? '1' : '0');
    save_setting('chatbot.mask', !empty($_POST['mask']) ? '1' : '0');
    save_setting('chatbot.rate_limit', $n('rate_limit', 40, 5, 500));
    save_setting('chatbot.max_rows', $n('max_rows', 25, 5, 50));
    save_setting('chatbot.history', $n('history', 6, 2, 20));
    save_setting('chatbot.welcome', mb_substr(trim((string)($_POST['welcome'] ?? '')), 0, 300));
    save_setting('chatbot.suggestions', mb_substr(trim(str_replace("\r", '', (string)($_POST['suggestions'] ?? ''))), 0, 800));
    save_setting('chatbot.extra_prompt', mb_substr(trim(str_replace("\r", '', (string)($_POST['extra_prompt'] ?? ''))), 0, 1500));
    log_action('ذخیره تنظیمات چت‌بات', log_pairs(['فعال' => !empty($_POST['enabled']) ? 'بله' : 'خیر', 'مدل' => $pv === 'ai' ? 'خودکار' : (cn_api($pv)['name'] ?? $pv), 'پشتیبان' => $fbk !== '' ? (cn_api($fbk)['name'] ?? $fbk) : 'ندارد',
        'اجازه‌ی نوشتن' => !empty($_POST['allow_write']) ? 'بله' : 'خیر', 'ماسک' => !empty($_POST['mask']) ? 'بله' : 'خیر']));
    header('Location: settings.php?tab=chatbot&saved=1');
    exit;
}
$conn_err = cb_conn_error();
$usage = db()->query("SELECT u.*, COALESCE(NULLIF(x.full_name,''), x.username) AS uname FROM chatbot_usage u LEFT JOIN users x ON x.id = u.user_id ORDER BY u.id DESC LIMIT 25")->fetchAll();
$acts = db()->query("SELECT a.*, COALESCE(NULLIF(x.full_name,''), x.username) AS uname FROM chatbot_actions a LEFT JOIN users x ON x.id = a.user_id ORDER BY a.id DESC LIMIT 25")->fetchAll();
$stfa = ['pending' => 'در انتظار تایید', 'running' => 'در حال اجرا', 'done' => 'اجرا شد', 'failed' => 'ناموفق', 'cancelled' => 'رد/منقضی'];
$def_sug = "خیرین بالای ۵۰ میلیون را بیاور\nنامه‌های وارده این ماه\nیک ویلچر برای علی رضایی امانت ثبت کن\nاهدای ۱۰ میلیونی برای مریم کریمی ثبت کن\nاتاق‌های خالی همراه‌سرا";
?>
<div class="box stack wide">
    <?php if (isset($_GET['saved'])): ?><p class="ok">تنظیمات ذخیره شد.</p><?php endif; ?>
    <p class="muted">چت‌بات به تمام ماژول‌های سیستم (اشخاص، اهدای خیرین، امانی تجهیزات، حمایت دارویی/معیشتی، همراه‌سرا، مکاتبات، صورتجلسات، اموال، مناسبت‌ها و ماژول‌های سفارشی) دسترسی هوشمند دارد: جستجو و فیلترها را در قالب یک کارت واحد («N مورد یافت شد» + دکمه‌ی «مشاهده») نمایش می‌دهد و تمام ثبت‌ها با تایید دکمه‌ای کاربر (و ساخت خودکار شخص در صورت نبود پرونده) انجام می‌شوند.</p>
    <?php if ($conn_err !== ''): ?>
        <p class="error">اتصال مدل آماده نیست: <?= e($conn_err) ?> <a href="settings.php?tab=connectors&ct=ai">تنظیمات ← اتصال‌دهنده ← هوش مصنوعی</a></p>
    <?php else: ?>
        <p class="ok">اتصال مدل تنظیم شده است (<a href="settings.php?tab=connectors&ct=ai">اتصال‌دهنده</a>). تست «زنجیره‌ی خودکار» را یک بار از همان‌جا بزنید.</p>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="do" value="save">
        <div class="chkgrp">
            <label><input type="checkbox" name="enabled" value="1" <?= cb_enabled() ? 'checked' : '' ?>> چت‌بات فعال باشد (دکمه‌ی شناور پایین-چپ)</label>
            <label><input type="checkbox" name="allow_write" value="1" <?= cb_opt('allow_write', '1') === '1' ? 'checked' : '' ?>> اجازه‌ی «پیشنهاد ثبت» (همیشه با تایید دکمه‌ای کاربر)</label>
            <label><input type="checkbox" name="mask" value="1" <?= cb_opt('mask', '1') === '1' ? 'checked' : '' ?>> ماسک‌کردن کد ملی و شماره‌ی تلفن در داده‌هایی که به مدل می‌رود</label>
        </div>
        <label>API مدل (از تب «هوش مصنوعی» اتصال‌دهنده)</label>
        <select name="provider">
            <option value="ai" <?= cb_profile() === 'ai' ? 'selected' : '' ?>>🔁 خودکار — همه‌ی APIها و مدل‌ها به‌ترتیب اولویت (پیشنهادی)</option>
            <?php foreach (cn_apis() as $A): ?>
                <option value="<?= e($A['id']) ?>" <?= cb_profile() === $A['id'] ? 'selected' : '' ?>><?= cn_provider_ready($A['id']) ? '✓ ' : '' ?><?= e($A['name']) ?><?= cn_proxy_on($A['id']) ? ' 🌐' : '' ?></option>
            <?php endforeach; ?>
        </select>
        <label>API پشتیبان (فقط وقتی API بالا یک API مشخص است؛ در حالت «خودکار» لازم نیست)</label>
        <select name="fallback">
            <option value="">بدون پشتیبان</option>
            <?php foreach (cn_apis() as $A): ?>
                <option value="<?= e($A['id']) ?>" <?= cb_opt('fallback', '') === $A['id'] ? 'selected' : '' ?>><?= cn_provider_ready($A['id']) ? '✓ ' : '' ?><?= e($A['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <span class="hint">✓ = اتصال کامل · 🌐 = از پروکسی Cloudflare. برای ایجنت، مدل باید function calling داشته باشد (ChatGPT، Claude، DeepSeek-chat، Gemini و مدل‌های ⚙ دار Cloudflare/OpenRouter). اگر سرویس انتخاب‌شده خطا یا اتمام سهمیه بدهد، چت‌بات خودکار به زنجیره‌ی «خودکار» مراجعه می‌کند.</span>
        <div class="grid">
            <div><label>سقف پیام هر کاربر در ساعت</label><input type="text" name="rate_limit" value="<?= e(cb_opt('rate_limit', '40')) ?>" inputmode="numeric" style="direction:ltr"></div>
            <div><label>حداکثر ردیف هر ابزار (5 تا 50)</label><input type="text" name="max_rows" value="<?= e(cb_opt('max_rows', '25')) ?>" inputmode="numeric" style="direction:ltr"></div>
            <div><label>تعداد پیام‌های حافظه‌ی گفتگو (2 تا 20)</label><input type="text" name="history" value="<?= e(cb_opt('history', '6')) ?>" inputmode="numeric" style="direction:ltr"></div>
        </div>
        <label>پیام خوش‌آمد</label>
        <input type="text" name="welcome" value="<?= e(cb_opt('welcome', 'سلام! من دستیار بانک اطلاعات هستم. هر کاری روی اشخاص، اهدایی‌ها، امانی‌ها و... بخواهید انجام می‌دهم.')) ?>">
        <label>پیشنهادهای کلیک‌خور (هر خط یکی)</label>
        <textarea name="suggestions" rows="4"><?= e(cb_opt('suggestions', $def_sug)) ?></textarea>
        <label>دستورهای تکمیلی برای ایجنت (اختیاری؛ در چارچوب قواعد امنیتی ثابت)</label>
        <textarea name="extra_prompt" rows="4" placeholder="مثلا: مبلغ‌ها را همیشه به تومان و با جداکننده بنویس."><?= e(cb_opt('extra_prompt', '')) ?></textarea>
        <button class="btn">ذخیره</button>
    </form>
</div>

<div class="box stack wide">
    <h3>ممیزی: آخرین پیام‌ها</h3>
    <div class="wrap"><table>
        <tr><th>زمان</th><th>کاربر</th><th>پیام</th><th>ابزارها</th><th>مدت</th><th>وضعیت</th></tr>
        <?php foreach ($usage as $u): $ms = (int)($u['duration_ms'] ?? 0); ?>
            <tr><td style="white-space:nowrap"><?= e(to_jalali(substr($u['created_at'], 0, 10)) . ' ' . substr($u['created_at'], 11, 5)) ?></td><td><?= e($u['uname']) ?></td>
                <td><?= e(mb_substr($u['prompt'], 0, 140)) ?></td><td dir="ltr" style="text-align:right"><?= e($u['tools']) ?></td>
                <td dir="ltr" style="white-space:nowrap"><?= $ms > 0 ? e($ms >= 1000 ? round($ms / 1000, 1) . 's' : $ms . 'ms') : '—' ?></td>
                <td><?= $u['ok'] ? '<span class="ok">✔</span>' : '<span class="error" title="' . e($u['error']) . '">✘</span>' ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$usage): ?><tr><td colspan="6" class="muted">هنوز پیامی نیست.</td></tr><?php endif; ?>
    </table></div>
    <h3>ممیزی: پیشنهادهای نوشتن</h3>
    <div class="wrap"><table>
        <tr><th>زمان</th><th>کاربر</th><th>ابزار</th><th>خلاصه</th><th>وضعیت</th></tr>
        <?php foreach ($acts as $a): ?>
            <tr><td style="white-space:nowrap"><?= e(to_jalali(substr($a['created_at'], 0, 10)) . ' ' . substr($a['created_at'], 11, 5)) ?></td><td><?= e($a['uname']) ?></td>
                <td dir="ltr" style="text-align:right"><?= e($a['tool']) ?></td><td><?= e(mb_substr($a['summary'], 0, 220)) ?></td><td><?= e($stfa[$a['status']] ?? $a['status']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$acts): ?><tr><td colspan="5" class="muted">هنوز پیشنهادی ثبت نشده است.</td></tr><?php endif; ?>
    </table></div>
</div>
