<?php
/**
 * پایان صفحه‌های داخلی (جفت header.php)
 */
?>
</div>
</div><!-- پایان .main و .layout (باز شده در header.php) -->
<?php
// چت‌بات: فقط برای کاربری که ماژول «چت‌بات» به او داده شده و چت‌بات فعال است (در صفحه اتاق جلسات نمایش داده نمی‌شود).
if (isset(modules()['chatbot']) && setting('chatbot.enabled', '1') === '1' && ($_GET['m'] ?? '') !== 'meeting_room'):
    $cb_sug = array_values(array_filter(array_map('trim', explode("\n", (string)setting('chatbot.suggestions', "خیرین بالای 50 میلیون را بیاور\nمتقاضی‌های در انتظار تجهیزات\nامانی‌هایی که مهلتشان گذشته"))))); ?>
<script>window.CRM_CHATBOT = <?= json_encode(['uid' => (int)me_id(), 'name' => who(me_id()), 'welcome' => (string)setting('chatbot.welcome', 'سلام! من دستیار بانک اطلاعات هستم. هر کاری روی اشخاص، اهدایی‌ها، امانی‌ها و... بخواهید انجام می‌دهم.'), 'suggestions' => array_slice($cb_sug, 0, 6)], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<script src="assets/js/chatbot.js?v=<?= (int)@filemtime(APP_ROOT . '/assets/js/chatbot.js') ?>"></script>
<?php endif; ?>
<?php if (cn_assist_profile() !== ''): ?><script src="assets/js/ai-assist.js?v=<?= (int)@filemtime(APP_ROOT . '/assets/js/ai-assist.js') ?>"></script><?php endif; ?>
<script src="assets/js/ui.js?v=<?= (int)@filemtime(APP_ROOT . '/assets/js/ui.js') ?>"></script>
<script src="assets/js/money.js?v=<?= (int)@filemtime(APP_ROOT . '/assets/js/money.js') ?>"></script>
<script>
    // باز/بسته کردن نوار کناری و به‌خاطر سپردن آن
    document.getElementById('side-toggle').addEventListener('click', function () {
        var root = document.documentElement;
        var closed = root.className.indexOf('side-closed') === -1;
        root.className = closed ? 'side-closed' : '';
        if (window.innerWidth >= 900) { try { localStorage.setItem('crm_side', closed ? '0' : '1'); } catch (e) {} }   // موبایل: فقط موقتی
    });
    // موبایل (آکاردئونی): در هر لحظه فقط یک زیرمنو باز است. لمس عنوان گروه، زیرمنوی آن را باز می‌کند و بقیه را می‌بندد
    // (گروه صفحه‌ی فعلی هم از ابتدا «open» است؛ لمس دوباره‌ی همان گروه آن را می‌بندد). لمس یک زیرمنو به همان صفحه می‌رود.
    (function () {
        var side = document.getElementById('side');
        Array.prototype.forEach.call(side.querySelectorAll('.wp-group'), function (g) {
            if (g.querySelector('.wp-sub')) g.classList.add('has-sub');
        });
        var cur = side.querySelector('.wp-group.current.has-sub');
        if (cur) cur.classList.add('open');
        side.addEventListener('click', function (ev) {
            if (window.innerWidth >= 900) return;
            var a = ev.target.closest ? ev.target.closest('a') : null;
            if (!a) return;
            var g = a.parentNode;
            if (a.classList.contains('wp-top') && g.classList.contains('has-sub')) {
                ev.preventDefault();
                var was = g.classList.contains('open');
                Array.prototype.forEach.call(side.querySelectorAll('.wp-group.open'), function (x) { x.classList.remove('open'); });
                if (!was) g.classList.add('open');
            }
        });
    })();
    // موبایل: کلیک روی پس‌زمینه‌ی تیره منو را می‌بندد
    document.getElementById('side-backdrop').addEventListener('click', function () { document.documentElement.className = 'side-closed'; });

    // ساعت زنده نوار کناری (به وقت تهران)
    setInterval(function () {
        document.getElementById('clock-time').textContent =
            new Date().toLocaleTimeString('en-GB', { timeZone: 'Asia/Tehran' });
    }, 1000);
</script>
<?php module_hook('footer'); ?>
</body>
</html>
