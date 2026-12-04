<?php
/**
 * تنظیمات ماژول «اهدای امانی تجهیزات» (تنظیمات ← ماژول‌ها، فقط مدیر)
 * کلیدها: equipment_loans.default_days = مهلت پیش‌فرض (روز) در فرم تحویل جدید
 *         equipment_loans.print_{title,intro,body,giver,taker,sign_names} = متن‌های فرم چاپی (خالی = متن پیش‌فرض)
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $n = (int)fa_to_en((string)($_POST['default_days'] ?? ''));
    save_setting('equipment_loans.default_days', (string)max(1, min(3650, $n ?: 15)));
    // متن‌های فرم چاپی؛ خالی = پیش‌فرض
    foreach (['title' => 200, 'intro' => 2000, 'body' => 4000, 'giver' => 100, 'taker' => 100] as $k => $max) {
        save_setting('equipment_loans.print_' . $k, mb_substr(trim(str_replace("\r", '', (string)($_POST['print_' . $k] ?? ''))), 0, $max));
    }
    save_setting('equipment_loans.print_sign_names', isset($_POST['print_sign_names']) ? '1' : '0');   // «0» هم ذخیره شود (خالی = پیش‌فرض ۱)
    log_action('ذخیره تنظیمات اهدای امانی تجهیزات');
    header('Location: settings.php?tab=equipment_loans&saved=1');
    exit;
}
?>
<div class="box stack wide">
    <?php if (isset($_GET['saved'])): ?><p class="ok">تنظیمات ذخیره شد.</p><?php endif; ?>
    <form method="post">
        <label>مهلت پیش‌فرض (روز)</label>
        <input type="text" name="default_days" value="<?= (int)eql_default_days() ?>" inputmode="numeric">
        <span class="hint">در فرم «تحویل جدید» همین عدد پر می‌شود (قابل تغییر برای هر تحویل). موعد بازگشت = تاریخ تحویل + مهلت.</span>

        <h3 style="margin:22px 0 4px;color:var(--c-primary)">متن فرم چاپی تحویل</h3>
        <p class="hint">هر کادر را خالی بگذارید و ذخیره کنید تا متن پیش‌فرض برگردد. متغیرها را همان‌طور با آکولاد در متن بنویسید؛ هنگام چاپ جایگزین می‌شوند.</p>
        <?php $pd = eql_print_defaults(); ?>
        <label>عنوان فرم</label>
        <input type="text" name="print_title" maxlength="200" value="<?= e(eql_print_setting('title')) ?>">
        <label>متن بالای جدول</label>
        <textarea name="print_intro" rows="3"><?= e(eql_print_setting('intro')) ?></textarea>
        <label>متن زیر جدول (تعهدنامه)</label>
        <textarea name="print_body" rows="7"><?= e(eql_print_setting('body')) ?></textarea>
        <div class="grid">
            <div><label>برچسب امضای تحویل‌دهنده</label><textarea name="print_giver" rows="2" maxlength="100"><?= e(eql_print_setting('giver')) ?></textarea></div>
            <div><label>برچسب امضای تحویل‌گیرنده</label><textarea name="print_taker" rows="2" maxlength="100"><?= e(eql_print_setting('taker')) ?></textarea></div>
        </div>
        <label style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="print_sign_names" value="1" style="width:auto" <?= eql_print_setting('sign_names') === '1' ? 'checked' : '' ?>>
            زیر امضاها نام نوشته شود (تحویل‌دهنده = کاربر واردشده‌ی سیستم ، تحویل‌گیرنده = متقاضی)</label>

        <details style="margin-top:12px"><summary style="cursor:pointer">متغیرهای قابل استفاده</summary>
            <table style="margin-top:8px"><tr><th>متغیر</th><th>معنی</th></tr>
                <?php foreach (eql_print_vars() as $v => $t): ?><tr><td dir="ltr" style="direction:rtl"><code><?= e($v) ?></code></td><td><?= e($t) ?></td></tr><?php endforeach; ?>
            </table>
        </details>
        <details style="margin-top:8px"><summary style="cursor:pointer">نمونه‌ی متن پیش‌فرض</summary>
            <p class="hint" style="white-space:pre-wrap"><b>بالای جدول:</b> <?= e($pd['intro']) ?>

<b>زیر جدول:</b> <?= e($pd['body']) ?></p>
        </details>

        <button class="btn">ذخیره</button>
    </form>
</div>
