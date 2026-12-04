<?php
list_tools_handle();   // ⚙: تعداد رکورد هر صفحه
/**
 * «لیست تولدها» (module_page.php?m=greetings&p=list)
 * اشخاص حقیقی که تاریخ تولد دارند، مرتب بر اساس نزدیک‌ترین تولد بعدی (به تاریخ شمسی).
 * فیلتر: جستجو، دسته‌بندی، زمان (امروز / ۷ روز / ۳۰ روز)، وضعیت (دریافت‌کننده / بدون موبایل / غیرفعال‌شده).
 * عملیات: غیرفعال/فعال‌کردن تبریک برای یک نفر (جدول greetings_optout).
 * (این فایل با render_file اجرا می‌شود: بالای فایل می‌توان POST را پردازش و ریدایرکت کرد.)
 */
$here = $_SERVER['REQUEST_URI'];

// ---------- عملیات: غیرفعال/فعال‌کردن تبریک یک نفر ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'grt_toggle') {
    $pid = (int)($_POST['person_id'] ?? 0);
    $st = db()->prepare("SELECT first_name, last_name FROM persons WHERE id = ? AND type = 'real'");
    $st->execute([$pid]);
    if ($who = $st->fetch()) {
        $del = db()->prepare("DELETE FROM greetings_optout WHERE person_id = ?");
        $del->execute([$pid]);
        if ($del->rowCount() > 0) {
            log_action('فعال‌سازی تبریک تولد', person_name($who + ['type' => 'real']));
        } else {
            db()->prepare("INSERT INTO greetings_optout (person_id) VALUES (?)")->execute([$pid]);
            log_action('غیرفعال‌سازی تبریک تولد', person_name($who + ['type' => 'real']));
        }
    }
    header('Location: ' . $here);
    exit;
}

// ---------- فیلترها ----------
$q     = trim((string)($_GET['q'] ?? ''));
$q_err = ($q !== '' && mb_strlen(normalize_fa($q), 'UTF-8') < 3) ? 'برای جستجو حداقل ۳ کاراکتر وارد کنید.' : '';
$q_eff = $q_err === '' ? $q : '';
$when  = in_array($_GET['when'] ?? '', ['today', '7', '30'], true) ? $_GET['when'] : '';
$stf   = in_array($_GET['st'] ?? '', ['ok', 'nomobile', 'off'], true) ? $_GET['st'] : '';

// گزینه‌های دسته‌بندی: لیست تنظیمات عمومی + مقدارهای قدیمی ثبت‌شده برای اشخاص
$cat_opts = person_categories();
foreach (db()->query("SELECT DISTINCT category FROM persons WHERE type = 'real' AND category IS NOT NULL AND category <> ''")->fetchAll(PDO::FETCH_COLUMN) as $raw_c) {
    foreach (cats_parse($raw_c) as $c) $cat_opts[$c] = $c;
}
$cat = (string)($_GET['cat'] ?? '');
if ($cat !== '__none__' && !isset($cat_opts[$cat])) $cat = '';

// ---------- داده: جستجو (نرمال‌سازی فارسی) → فیلتر زمان/دسته‌بندی → شماره‌ها → فیلتر وضعیت ----------
$s = person_search($q_eff);
$rows = array_values(array_filter(grt_people($s['where'], $s['params']), function ($p) use ($when, $cat) {
    if (!$p['next']) return false;
    if ($when === 'today' && $p['next']['days'] !== 0) return false;
    if ($when === '7'  && $p['next']['days'] > 7)  return false;
    if ($when === '30' && $p['next']['days'] > 30) return false;
    $cs = cats_parse($p['category']);
    if ($cat === '__none__') return !$cs;
    return $cat === '' || in_array($cat, $cs, true);
}));
$rows = grt_attach($rows);
if ($stf !== '') {
    $rows = array_values(array_filter($rows, function ($p) use ($stf) {
        if ($stf === 'off')      return $p['optout'];
        if ($stf === 'nomobile') return !$p['optout'] && !$p['mobile'];
        return grt_eligibility($p)[0] !== null;                       // ok: تبریک می‌گیرد
    }));
}
usort($rows, function ($a, $b) {                                      // نزدیک‌ترین تولد اول
    return [$a['next']['days'], $a['id']] <=> [$b['next']['days'], $b['id']];
});

// وضعیت امروز: چه کسانی امروز پیامک موفق/ناموفق گرفته‌اند
$sent_ok = []; $sent_fail = [];
$st = db()->prepare("SELECT person_id, SUM(ok) AS s, SUM(1 - ok) AS f FROM greetings_logs
                     WHERE sent_date = ? AND kind IN ('auto','manual') AND person_id IS NOT NULL GROUP BY person_id");
$st->execute([date('Y-m-d')]);
foreach ($st->fetchAll() as $r) {
    if ((int)$r['s'] > 0) $sent_ok[$r['person_id']] = true; elseif ((int)$r['f'] > 0) $sent_fail[$r['person_id']] = true;
}

// ---------- صفحه‌بندی ----------
$per   = per_page();
$total = count($rows);
$pages = max(1, (int)ceil($total / $per));
$page  = min($pages, max(1, (int)($_GET['page'] ?? 1)));
$slice = array_slice($rows, ($page - 1) * $per, $per);

// آدرس همین صفحه با فیلترها؛ $over مقدارهای جایگزین (مثلا ['when' => 'today', 'page' => 1])
$url = function (array $over = []) use ($q_eff, $when, $cat, $stf, $page) {
    $a = array_merge(['q' => $q_eff, 'when' => $when, 'cat' => $cat, 'st' => $stf, 'page' => $page], $over);
    $a = array_filter($a, function ($v) { return $v !== '' && $v !== 1; });
    return 'module_page.php?' . http_build_query(['m' => 'greetings', 'p' => 'list'] + $a);
};

// متن «وضعیت» یک ردیف (مشترک بین جدول و اکسل)؛ خروجی: [متن, موبایلِ قابل‌ارسال]
$status_of = function ($p) use ($sent_ok, $sent_fail) {
    list($mobile, $why) = grt_eligibility($p);
    $d = $p['next']['days'];
    if ($d === 0) {
        if (isset($sent_ok[$p['id']]))        return ['✅ تبریک ارسال شد', $mobile];
        elseif (!$mobile)                     return ['⚠️ ' . $why, $mobile];
        elseif (isset($sent_fail[$p['id']]))  return ['❌ ارسال ناموفق (گزارش را ببینید)', $mobile];
        return ['⏳ در انتظار ارسال', $mobile];
    }
    return [$mobile ? 'دریافت‌کننده' : '⚠️ ' . $why, $mobile];
};

$days_text = function ($d) {
    return $d === 0 ? 'امروز 🎂' : ($d === 1 ? 'فردا' : ($d === 2 ? 'پس‌فردا' : $d . ' روز دیگر'));
};

// ---------- خروجی اکسل (xlsx): همه نتایج فعلی (با جستجو و فیلترها) ----------
if (($_GET['export'] ?? '') === 'xlsx') {
    $xrows = [];
    foreach ($rows as $p) {
        $xrows[] = [trim($p['first_name'] . ' ' . $p['last_name']), cats_text($p['category']),
                    sprintf('%04d/%02d/%02d', $p['birth'][0], $p['birth'][1], $p['birth'][2]),
                    to_jalali($p['next']['g']), $days_text($p['next']['days']), (int)$p['next']['age'],
                    (string)$p['mobile'], $status_of($p)[0], $p['optout'] ? 'غیرفعال' : 'فعال'];
    }
    log_action('خروجی اکسل', 'لیست تولدها - ' . count($xrows) . ' ردیف');
    xlsx_send(dl_name(['لیست تولدها', dl_today()]), 'لیست تولدها',
              ['نام', 'دسته‌بندی', 'تاریخ تولد', 'تولد بعدی', 'زمان مانده', 'سن', 'موبایل', 'وضعیت', 'تبریک'], $xrows);
}
?>
<div class="head">
    <h2>لیست تولدها (<?= $total ?>)</h2>
    <span>
        <?= list_tools(['export' => $url(['export' => 'xlsx', 'page' => 1])]) ?>
        <?php if (is_admin()): ?><a class="btn ibtn gray" title="تنظیمات تبریک خودکار" aria-label="تنظیمات تبریک خودکار" href="settings.php?tab=greetings">⚒</a><?php endif; ?>
    </span>
</div>
<?php list_tools_panel('greetings_list'); ?>
<?php if (grt_opt('enabled', '0') !== '1'): ?>
    <p class="muted">⛔ ارسال خودکار تبریک فعال نیست<?= is_admin() ? ' (از تنظیمات فعال کنید)' : '' ?>؛ این لیست فقط برای مشاهده است.</p>
<?php endif; ?>

<div class="card">
<form method="get" action="module_page.php" class="searchbar" style="margin-top:0">
    <input type="hidden" name="m" value="greetings"><input type="hidden" name="p" value="list">
    <input type="text" name="q" autocomplete="chrome-off" value="<?= e($q) ?>" placeholder="جستجو (حداقل ۳ کاراکتر): نام، کد ملی یا شماره...">
    <select name="cat" onchange="this.form.submit()" title="دسته‌بندی">
        <option value="">همه دسته‌بندی‌ها</option>
        <option value="__none__" <?= $cat === '__none__' ? 'selected' : '' ?>>بدون دسته‌بندی</option>
        <?php foreach ($cat_opts as $cv => $cl): ?>
            <option value="<?= e($cv) ?>" <?= (string)$cv === $cat ? 'selected' : '' ?>><?= e($cl) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="st" onchange="this.form.submit()" title="وضعیت">
        <option value="">همه وضعیت‌ها</option>
        <option value="ok"       <?= $stf === 'ok' ? 'selected' : '' ?>>دریافت‌کننده تبریک</option>
        <option value="nomobile" <?= $stf === 'nomobile' ? 'selected' : '' ?>>بدون موبایل معتبر</option>
        <option value="off"      <?= $stf === 'off' ? 'selected' : '' ?>>غیرفعال‌شده</option>
    </select>
    <?php if ($when !== ''): ?><input type="hidden" name="when" value="<?= e($when) ?>"><?php endif; ?>
    <button class="btn">جستجو</button>
    <?php if ($q !== '' || $when !== '' || $cat !== '' || $stf !== ''): ?><a class="light btn-clear" href="<?= e('module_page.php?m=greetings&p=list') ?>">پاک کردن</a><?php endif; ?>
</form>
<?php if ($q_err): ?><div class="search-err"><?= e($q_err) ?></div><?php endif; ?>

<div class="filters">
    <span class="muted">تولد:</span>
    <a class="chip <?= $when === '' ? 'on' : '' ?>"      href="<?= e($url(['when' => '', 'page' => 1])) ?>">همه</a>
    <a class="chip <?= $when === 'today' ? 'on' : '' ?>" href="<?= e($url(['when' => 'today', 'page' => 1])) ?>">امروز</a>
    <a class="chip <?= $when === '7' ? 'on' : '' ?>"     href="<?= e($url(['when' => '7', 'page' => 1])) ?>">۷ روز آینده</a>
    <a class="chip <?= $when === '30' ? 'on' : '' ?>"    href="<?= e($url(['when' => '30', 'page' => 1])) ?>">۳۰ روز آینده</a>
</div>
</div>

<div class="wrap">
    <table>
        <tr><th>#</th><th>نام</th><th>دسته‌بندی</th><th>تاریخ تولد</th><th>تولد بعدی</th><th>سن</th><th>موبایل</th><th>وضعیت</th><th>عملیات</th></tr>
        <?php foreach ($slice as $i => $p):
            list($status, $mobile) = $status_of($p);
            $d = $p['next']['days'];
        ?>
        <tr>
            <td><?= ($page - 1) * $per + $i + 1 ?></td>
            <td><a href="person.php?id=<?= (int)$p['id'] ?>"><?= e(trim($p['first_name'] . ' ' . $p['last_name'])) ?></a></td>
            <td><?= e(cats_text($p['category'])) ?></td>
            <td><?= sprintf('%04d/%02d/%02d', $p['birth'][0], $p['birth'][1], $p['birth'][2]) ?></td>
            <td><?= e(to_jalali($p['next']['g'])) ?> — <?= e($days_text($d)) ?></td>
            <td><?= (int)$p['next']['age'] ?></td>
            <td style="direction:ltr"><?= e($p['mobile'] ?: '—') ?></td>
            <td><?= e($status) ?></td>
            <td>
                <div class="act-btns">
                    <form method="post">
                        <input type="hidden" name="action" value="grt_toggle">
                        <input type="hidden" name="person_id" value="<?= (int)$p['id'] ?>">
                        <button class="act-btn <?= $p['optout'] ? 'act-ok' : 'act-del del' ?>" title="<?= $p['optout'] ? 'دوباره تبریک بگیرد' : 'تبریک برای این نفر ارسال نشود' ?>"><?= $p['optout'] ? 'فعال‌سازی' : 'غیرفعال‌سازی' ?></button>
                    </form>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$slice): ?>
        <tr><td colspan="9"><?= ($q_eff !== '' || $when !== '' || $cat !== '' || $stf !== '') ? 'موردی پیدا نشد.' : 'هنوز شخص حقیقی‌ای با تاریخ تولد ثبت نشده است.' ?></td></tr>
        <?php endif; ?>
    </table>
</div>

<?php if ($pages > 1): ?>
<div class="pager">
    <?php if ($page > 1): ?><a href="<?= e($url(['page' => $page - 1])) ?>">« قبلی</a><?php endif; ?>
    <?php for ($i = max(1, $page - 2); $i <= min($pages, $page + 2); $i++): ?>
        <?php if ($i == $page): ?><span class="cur"><?= $i ?></span><?php else: ?><a href="<?= e($url(['page' => $i])) ?>"><?= $i ?></a><?php endif; ?>
    <?php endfor; ?>
    <?php if ($page < $pages): ?><a href="<?= e($url(['page' => $page + 1])) ?>">بعدی »</a><?php endif; ?>
</div>
<p class="muted" style="text-align:center">صفحه <?= $page ?> از <?= $pages ?> — <?= $per ?> مورد در هر صفحه</p>
<?php endif; ?>
