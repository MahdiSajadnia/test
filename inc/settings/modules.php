<?php
/**
 * تب «ماژول‌ها»: تنظیمات همه ماژول‌ها در یک صفحه، با تب‌بندی بین ماژول‌ها.
 * هر ماژولی که در module.php کلید 'settings' => 'settings.php' داشته باشد، خودکار یک تب این‌جا می‌گیرد.
 * فایل تنظیمات ماژول همان‌طور که بود اجرا می‌شود (فرم، ذخیره و ریدایرکت به settings.php?tab=نام_ماژول
 * که خودکار به همین تب برمی‌گردد).
 */
$mods = settings_modules();
if (!$mods) {
    echo '<p class="muted">هیچ ماژولی تنظیماتی ندارد.</p>';
    return;
}
$cur_mod = settings_current()['mod'];
?>
<div class="tabs">
    <?php foreach ($mods as $name => $info): ?>
        <a class="<?= $name === $cur_mod ? 'active' : '' ?>" href="settings.php?tab=modules&mod=<?= e($name) ?>"><?= e($info[0]) ?></a>
    <?php endforeach; ?>
</div>
<?= render_file($mods[$cur_mod][1], ['tab' => $cur_mod]) ?>
