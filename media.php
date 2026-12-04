<?php
/**
 * کتابخانه رسانه (مثل وردپرس): همه‌ی فایل‌های سامانه (پرونده‌ها، اموال، مکاتبات و فایل‌های آزاد) در یک‌جا
 * جستجو در عنوان و نام فایل ، فیلتر نوع/منبع ، تغییر عنوان با یک کلیک ، آپلود گروهی با نوار پیشرفت
 */
require_once __DIR__ . '/inc/core/functions.php';
require_login();
media_ensure();

$q     = trim((string)($_GET['q'] ?? ''));
$q_err = ($q !== '' && mb_strlen(normalize_fa($q), 'UTF-8') < 3) ? 'برای جستجو حداقل ۳ کاراکتر وارد کنید.' : '';
$q_eff = $q_err === '' ? $q : '';
$kind  = (string)($_GET['kind'] ?? '');
if (!in_array($kind, ['image', 'doc', 'free'], true)) $kind = '';
$per  = 24;
$page = max(1, (int)($_GET['page'] ?? 1));
[$rows, $total] = media_query($q_eff, $kind, $page, $per);
$pages = max(1, (int)ceil($total / $per));
if ($page > $pages) { $page = $pages; [$rows, $total] = media_query($q_eff, $kind, $page, $per); }

function ml_url($p) { global $q_eff, $kind; $a = ['page' => $p]; if ($q_eff !== '') $a['q'] = $q_eff; if ($kind !== '') $a['kind'] = $kind; return 'media.php?' . http_build_query($a); }

$srcs = media_sources();
$page_title = 'کتابخانه رسانه';
require __DIR__ . '/inc/ui/header.php';
?>
<h2>کتابخانه رسانه</h2>
<p class="muted">همه‌ی فایل‌های سامانه یک‌جاست. فایلی که این‌جا آپلود کنید «آزاد» است و می‌توانید بعدا نگهش دارید. عنوان هر فایل را با کلیک روی آن عوض کنید (با Enter ذخیره می‌شود).</p>

<div class="card">
    <input type="file" multiple data-instant data-lib accept="<?= e('.' . implode(',.', file_allowed_exts())) ?>">
    <span class="hint">حداکثر <?= e(file_size_text(file_max_bytes())) ?> برای هر فایل — فایل‌ها به‌محض انتخاب آپلود می‌شوند.</span>
</div>

<form method="get" class="ml-bar">
    <input type="text" name="q" value="<?= e($q) ?>" placeholder="جستجو در عنوان یا نام فایل (حداقل ۳ کاراکتر)…">
    <select name="kind" onchange="this.form.submit()">
        <option value="">همه‌ی نوع‌ها</option>
        <option value="image"<?= $kind === 'image' ? ' selected' : '' ?>>تصویرها</option>
        <option value="doc"<?= $kind === 'doc' ? ' selected' : '' ?>>سندها و فایل‌ها</option>
        <option value="free"<?= $kind === 'free' ? ' selected' : '' ?>>آزاد (بدون پیوست)</option>
    </select>
    <button class="btn" type="submit">جستجو</button>
    <?php if ($q !== '' || $kind !== ''): ?><a class="light btn-clear" href="media.php">پاک کردن</a><?php endif; ?>
    <span class="muted"><?= number_format($total) ?> فایل</span>
</form>
<?php if ($q_err): ?><p class="error"><?= e($q_err) ?></p><?php endif; ?>

<?php if (!$rows): ?>
    <p class="card muted"><?= $q_eff !== '' || $kind !== '' ? 'فایلی با این جستجو پیدا نشد.' : 'هنوز فایلی نیست؛ از کادر بالا آپلود کنید.' ?></p>
<?php else: ?>
<div class="ml-grid">
<?php foreach ($rows as $r):
    $src = $r['src']; $isimg = ((file_types()[$r['ext']][0] ?? '') === 'image');
    $get = 'api/media_get.php?src=' . urlencode($src) . '&id=' . (int)$r['id'];
    $label = $src === 'media' ? 'آزاد' : $srcs[$src][1];
    $plink = ($src !== 'media' && $r['parent']) ? sprintf($srcs[$src][2], (int)$r['parent']) : '';
    $can_del = is_admin() || (int)$r['created_by'] === me_id();
?>
    <div class="ml-card" data-src="<?= e($src) ?>" data-id="<?= (int)$r['id'] ?>">
        <a class="ml-prev" href="<?= e($get) ?>" target="_blank" rel="noopener"><?php if ($isimg): ?><img loading="lazy" src="<?= e($get) ?>" alt=""><?php else: ?><b><?= e(strtoupper($r['ext'])) ?></b><?php endif; ?></a>
        <div class="ml-body">
            <input class="ml-title" type="text" maxlength="150" value="<?= e($r['title']) ?>" aria-label="عنوان فایل">
            <div class="ml-meta">
                <?php if ($plink): ?><a class="ml-src" href="<?= e($plink) ?>"><?= e($label) ?></a><?php else: ?><span class="ml-src free"><?= e($label) ?></span><?php endif; ?>
                <span><?= e(file_size_text((int)$r['size'])) ?></span>
                <span><?= e(to_jalali(substr((string)$r['created_at'], 0, 10))) ?></span>
                <span class="ml-orig"><?= e($r['original_name']) ?></span>
            </div>
            <div class="ml-act act-btns">
                <a class="act-btn act-view" href="<?= e($get) ?>" target="_blank" rel="noopener">مشاهده</a>
                <a class="act-btn act-dl" href="<?= e($get) ?>&dl=1">دانلود</a>
                <?php if ($can_del): ?><button type="button" class="act-btn act-del del">حذف</button><?php endif; ?>
            </div>
        </div>
    </div>
<?php endforeach; ?>
</div>

<?php if ($pages > 1): ?>
<div class="pager">
    <?php if ($page > 1): ?><a href="<?= e(ml_url($page - 1)) ?>">« قبلی</a><?php endif; ?>
    <?php for ($i = max(1, $page - 2); $i <= min($pages, $page + 2); $i++): ?>
        <?php if ($i == $page): ?><span class="cur"><?= $i ?></span><?php else: ?><a href="<?= e(ml_url($i)) ?>"><?= $i ?></a><?php endif; ?>
    <?php endfor; ?>
    <?php if ($page < $pages): ?><a href="<?= e(ml_url($page + 1)) ?>">بعدی »</a><?php endif; ?>
</div>
<?php endif; ?>
<?php endif; ?>

<script>
(function () {
    function post(data, cb) {
        var fd = new FormData(); for (var k in data) fd.append(k, data[k]);
        var x = new XMLHttpRequest(); x.open('POST', 'api/media_save.php'); x.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        x.onload = function () { var r = null; try { r = JSON.parse(x.responseText); } catch (e) {} cb(r || { ok: false, error: 'پاسخ نامعتبر' }); };
        x.onerror = function () { cb({ ok: false, error: 'ارتباط قطع شد' }); };
        x.send(fd);
    }
    Array.prototype.forEach.call(document.querySelectorAll('.ml-card'), function (card) {
        var t = card.querySelector('.ml-title'), orig = t.value, src = card.dataset.src, id = card.dataset.id;
        function save() {
            var v = t.value.trim();
            if (v === orig) return;
            if (v === '') { t.value = orig; return; }
            post({ op: 'title', src: src, id: id, title: v }, function (r) {
                t.classList.remove('saved', 'bad');
                if (r.ok) { orig = r.title; t.value = r.title; t.classList.add('saved'); setTimeout(function () { t.classList.remove('saved'); }, 1200); }
                else { t.classList.add('bad'); t.title = r.error || ''; }
            });
        }
        t.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); t.blur(); } if (e.key === 'Escape') { t.value = orig; t.blur(); } });
        t.addEventListener('blur', save);
        var del = card.querySelector('.del');
        if (del) del.addEventListener('click', function () {
            if (!confirm(src === 'media' ? 'این فایل برای همیشه حذف شود؟' : 'این فایل از پرونده/رکوردی که به آن پیوست است هم برای همیشه حذف می‌شود. ادامه می‌دهید؟')) return;
            post({ op: 'delete', src: src, id: id }, function (r) { if (r.ok) card.remove(); else alert(r.error || 'حذف نشد.'); });
        });
    });
    document.addEventListener('media:done', function () { setTimeout(function () { location.reload(); }, 900); });
})();
</script>
<?php require __DIR__ . '/inc/ui/footer.php'; ?>
