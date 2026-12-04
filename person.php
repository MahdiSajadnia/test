<?php
/**
 * صفحه پرونده یک شخص: نمای خلاصه، شماره‌ها، اشخاص مرتبط، فایل‌ها و بخش‌های ماژول‌ها با تب‌بندی منظم
 */
require_once __DIR__ . '/inc/core/functions.php';
require_login();

$id = (int)($_GET['id'] ?? 0);

// گرفتن شخص
$stmt = db()->prepare("SELECT * FROM persons WHERE id = ?");
$stmt->execute([$id]);
$p = $stmt->fetch();
if (!$p) {
    http_response_code(404);
    die('پرونده پیدا نشد. <a href="persons.php">بازگشت</a>');
}

$error = '';

// ---------- عملیات اصلی (افزودن/حذف شماره، ارتباط و فایل) ----------
// عملیات ماژول‌ها (مثل donation_save) داخل فایل خود ماژول انجام می‌شود.
$core_actions = ['add_phone', 'del_phone', 'add_relation', 'del_relation', 'del_file', 'rename_file'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', $core_actions)) {
    $action = $_POST['action'];

    if ($action === 'add_phone') {
        $clean = clean_phone($_POST['number'] ?? '');
        $same = false;                                  // این شماره قبلا برای همین شخص ثبت شده؟
        if ($clean !== false) {
            $have = db()->prepare("SELECT number FROM person_phones WHERE person_id = ?");
            $have->execute([$id]);
            foreach ($have->fetchAll(PDO::FETCH_COLUMN) as $old) {
                if (phone_key($old) === phone_key($clean)) { $same = true; break; }
            }
        }
        if ($clean === false) {
            $error = 'شماره معتبر نیست.';
        } elseif ($same) {
            $error = 'این شماره قبلا برای همین شخص ثبت شده است؛ یک شخص نمی‌تواند شماره تکراری داشته باشد.';
        } else {
            db()->prepare("INSERT INTO person_phones (person_id, number) VALUES (?, ?)")
                ->execute([$id, $clean]);
            log_action('افزودن شماره', person_name($p) . ' - ' . $clean);
            update_search_text($id);                  // جستجو به‌روز شود
        }

    } elseif ($action === 'del_phone') {
        db()->prepare("DELETE FROM person_phones WHERE id = ? AND person_id = ?")
            ->execute([(int)$_POST['phone_id'], $id]);
        update_search_text($id);
        log_action('حذف شماره', person_name($p));

    } elseif ($action === 'add_relation') {
        $rel = (int)($_POST['related_id'] ?? 0);
        $exists = db()->prepare("SELECT COUNT(*) FROM persons WHERE id = ?");
        $exists->execute([$rel]);
        if ($rel === $id || !$exists->fetchColumn()) {
            $error = 'شخص مرتبط را از نتایج جستجو انتخاب کنید.';
        } else {
            db()->prepare("INSERT INTO person_relations (person_id, related_id, title, notes, created_by) VALUES (?, ?, ?, ?, ?)")
                ->execute([$id, $rel, trim($_POST['title'] ?? ''), trim($_POST['notes'] ?? ''), me_id()]);
            log_action('افزودن شخص مرتبط', person_name($p) . ' ← شناسه ' . $rel);
        }

    } elseif ($action === 'del_relation') {
        db()->prepare("DELETE FROM person_relations WHERE id = ? AND (person_id = ? OR related_id = ?)")
            ->execute([(int)$_POST['relation_id'], $id, $id]);
        log_action('حذف شخص مرتبط', person_name($p));

    } elseif ($action === 'rename_file') {
        // تغییر عنوان فایل (خود فایل و نام اصلی‌اش ثابت می‌ماند)
        $nt = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($_POST['title'] ?? ''))), 0, 150);
        if ($nt === '') {
            $error = 'عنوان فایل نمی‌تواند خالی باشد.';
        } else {
            db()->prepare("UPDATE person_files SET title = ? WHERE id = ? AND person_id = ?")->execute([$nt, (int)($_POST['file_id'] ?? 0), $id]);
            log_action('تغییر عنوان فایل', person_name($p) . ' - ' . $nt);
        }

    } elseif ($action === 'del_file') {
        // فایل هم از دیسک پاک می‌شود، نه فقط از دیتابیس
        $fs = db()->prepare("SELECT * FROM person_files WHERE id = ? AND person_id = ?");
        $fs->execute([(int)($_POST['file_id'] ?? 0), $id]);
        if ($fr = $fs->fetch()) {
            db()->prepare("DELETE FROM person_files WHERE id = ?")->execute([$fr['id']]);
            file_unlink($fr['stored_name']);
            log_action('حذف فایل', person_name($p) . ' - ' . $fr['title']);
        }
    }

    // اگر خطا نبود، صفحه را دوباره باز کن (تا با رفرش دوباره ثبت نشود)
    if ($error === '') {
        // بخشی که کاربر روی آن کار کرده بعد از بازشدن صفحه باز بماند
        $anchor = in_array($action, ['add_phone', 'del_phone']) ? '#phones' : (in_array($action, ['del_file', 'rename_file']) ? '#files' : '#relations');
        header('Location: person.php?id=' . $id . $anchor);
        exit;
    }
}

// ---------- گرفتن اطلاعات برای نمایش ----------
$phones = db()->prepare("SELECT * FROM person_phones WHERE person_id = ? ORDER BY id");
$phones->execute([$id]);
$phones = $phones->fetchAll();

// کسانی که برای این شخص ثبت شده‌اند (مثلا مدیرعامل و سهامدار شرکت)
$related = db()->prepare("SELECT r.id, r.title, r.notes, r.created_by, x.id AS pid, x.type, x.first_name, x.last_name, x.company_name
    FROM person_relations r JOIN persons x ON x.id = r.related_id
    WHERE r.person_id = ? ORDER BY r.id");
$related->execute([$id]);
$related = $related->fetchAll();

// پرونده‌هایی که این شخص در آنها به عنوان مرتبط معرفی شده
$inverse = db()->prepare("SELECT r.id, r.title, r.notes, r.created_by, x.id AS pid, x.type, x.first_name, x.last_name, x.company_name
    FROM person_relations r JOIN persons x ON x.id = r.person_id
    WHERE r.related_id = ? ORDER BY r.id");
$inverse->execute([$id]);
$inverse = $inverse->fetchAll();

// فایل‌های پیوست
$files = db()->prepare("SELECT * FROM person_files WHERE person_id = ? ORDER BY id DESC");
$files->execute([$id]);
$files = $files->fetchAll();

// ---------- بخش‌های ماژول‌ها (مثلا موارد اهدایی) ----------
// هر ماژولی که person_section داشته باشد اینجا خودکار نمایش داده می‌شود.
$module_sections = '';
foreach (modules() as $m) {
    if (!empty($m['person_section'])) {
        $module_sections .= render_file($m['dir'] . '/' . $m['person_section'], ['id' => $id, 'p' => $p]);
    }
}

$is_legal   = ($p['type'] === 'legal');
$pname      = person_name($p);
$cat_list   = cats_parse($p['category'] ?? '');
$rel_total  = count($related) + count($inverse);
$created_fa = !empty($p['created_at']) ? to_jalali(substr((string)$p['created_at'], 0, 10)) : '';
$birth_fa   = !$is_legal && !empty($p['birth_date']) ? to_jalali($p['birth_date']) : '';
$act        = $_POST['action'] ?? '';
$page_title = $pname;
require __DIR__ . '/inc/ui/header.php';
?>

<!-- نوار بالای صفحه پرونده -->
<div class="p-topbar">
    <a class="p-back" href="persons.php">
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="M13 6l6 6-6 6"/></svg>
        بازگشت به لیست اشخاص
    </a>
    <div class="p-topbar-actions">
        <button type="button" class="btn" id="pq_person-edit" data-edit-id="<?= (int)$p['id'] ?>">ویرایش مشخصات</button>
        <button type="button" class="light" id="pq_person-open">+ پرونده جدید</button>
    </div>
</div>

<?php if (isset($_GET['saved'])): ?><p class="ok">پرونده ثبت شد. اکنون می‌توانید شماره‌ها و اشخاص مرتبط را اضافه کنید.</p><?php endif; ?>
<?php if (isset($_GET['updated'])): ?><p class="ok">تغییرات پرونده ذخیره شد.</p><?php endif; ?>
<?php if ($error): ?><p class="error"><?= e($error) ?></p><?php endif; ?>

<!-- کارت خلاصه مشخصات پرونده (Hero) -->
<section class="card p-hero">
    <div class="p-hero-top">
        <div class="p-avatar<?= $is_legal ? ' legal' : '' ?>" aria-hidden="true">
            <?php if ($is_legal): ?>
                <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 21V6l8-3 8 3v15"/><path d="M2 21h20"/><path d="M9 9h2M13 9h2M9 13h2M13 13h2"/><path d="M10 21v-4h4v4"/></svg>
            <?php else: ?>
                <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 20c.8-4 4-6 8-6s7.2 2 8 6"/></svg>
            <?php endif; ?>
        </div>
        <div class="p-hero-main">
            <div class="p-title-row">
                <h1 class="p-name"><?= e($pname) ?></h1>
                <span class="p-type-badge <?= $is_legal ? 'legal' : 'real' ?>"><?= $is_legal ? 'شخص حقوقی' : 'شخص حقیقی' ?></span>
                <?php if (!empty($p['national_code'])): ?>
                    <button type="button" class="p-code-pill" data-copy="<?= e($p['national_code']) ?>" title="کپی <?= $is_legal ? 'شناسه ملی' : 'کد ملی' ?>">
                        <span><?= $is_legal ? 'شناسه ملی' : 'کد ملی' ?>:</span>
                        <b dir="ltr"><?= e($p['national_code']) ?></b>
                    </button>
                <?php endif; ?>
            </div>
            <?php if ($cat_list): ?>
                <div class="p-cat-list">
                    <?php foreach ($cat_list as $c): ?><span class="p-cat-chip"><?= e($c) ?></span><?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <div class="p-kpis">
            <a class="p-kpi" href="#phones"><b><?= count($phones) ?></b><span>شماره تماس</span></a>
            <a class="p-kpi" href="#relations"><b><?= $rel_total ?></b><span>ارتباط</span></a>
            <a class="p-kpi" href="#files"><b><?= count($files) ?></b><span>فایل پیوست</span></a>
        </div>
    </div>

    <div class="p-meta-grid">
        <?php if (!$is_legal): ?>
            <div class="p-meta-item">
                <span>نام پدر</span>
                <b><?= e($p['father_name'] ?: '—') ?></b>
            </div>
            <div class="p-meta-item">
                <span>تاریخ تولد</span>
                <b><?= e($birth_fa ?: '—') ?></b>
            </div>
        <?php endif; ?>
        <div class="p-meta-item">
            <span><?= $is_legal ? 'شناسه ملی' : 'کد ملی' ?></span>
            <b dir="ltr" style="display:inline-block"><?= e($p['national_code'] ?: '—') ?></b>
        </div>
        <div class="p-meta-item">
            <span>دسته‌بندی</span>
            <b><?= e(cats_text($p['category']) ?: '—') ?></b>
        </div>
        <div class="p-meta-item p-meta-wide">
            <span>آدرس</span>
            <b><?= e($p['address'] ?: '—') ?></b>
        </div>
    </div>

    <?php if (trim((string)$p['bio']) !== '' || trim((string)$p['notes']) !== ''): ?>
    <div class="p-notes-row">
        <?php if (trim((string)$p['bio']) !== ''): ?>
            <div class="p-note-box">
                <div class="p-note-lbl">بیوگرافی</div>
                <div class="p-note-txt"><?= nl2br(e($p['bio'])) ?></div>
            </div>
        <?php endif; ?>
        <?php if (trim((string)$p['notes']) !== ''): ?>
            <div class="p-note-box internal">
                <div class="p-note-lbl">یادداشت داخلی</div>
                <div class="p-note-txt"><?= nl2br(e($p['notes'])) ?></div>
            </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="p-hero-foot muted">
        <span>ثبت‌شده توسط «<?= e(who($p['created_by'])) ?>»<?= $created_fa !== '' ? ' در تاریخ ' . e($created_fa) : '' ?></span>
        <span>کد پرونده: #<?= (int)$p['id'] ?></span>
    </div>
</section>

<!-- فضای کاری تب‌بندی پرونده (برای دسترسی سریع بدون اسکرول شلوغ) -->
<div class="p-workspace" id="p-workspace">
    <div class="p-tabs-bar">
        <div class="p-tabs" role="tablist" id="p-tabs"></div>
    </div>

    <div class="p-panes" id="p-panes">
        <!-- تب ۱: تماس‌ها و اشخاص مرتبط -->
        <div class="p-pane" data-pane-key="contacts" data-pane-title="تماس و ارتباطات" data-pane-count="<?= count($phones) + $rel_total ?>">
            <div class="p-split">
                <!-- شماره‌های تماس -->
                <div class="card p-subcard" id="phones">
                    <div class="p-card-head">
                        <h3>شماره‌های تماس (<?= count($phones) ?>)</h3>
                    </div>
                    <?php if ($phones): ?>
                    <div class="p-phone-list">
                        <?php foreach ($phones as $ph): ?>
                        <div class="p-phone-row">
                            <a class="p-phone-num" href="tel:<?= e($ph['number']) ?>" dir="ltr"><?= e($ph['number']) ?></a>
                            <form method="post" onsubmit="return confirm('این شماره حذف شود؟')">
                                <input type="hidden" name="action" value="del_phone">
                                <input type="hidden" name="phone_id" value="<?= $ph['id'] ?>">
                                <button class="act-btn act-del del">حذف</button>
                            </form>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                        <p class="muted">شماره‌ای ثبت نشده است.</p>
                    <?php endif; ?>

                    <form method="post" class="p-inline-add">
                        <input type="hidden" name="action" value="add_phone">
                        <input type="text" name="number" placeholder="شماره جدید (مثلا 0915...)" inputmode="tel" dir="ltr" required>
                        <button class="btn">+ افزودن</button>
                    </form>
                </div>

                <!-- اشخاص مرتبط -->
                <div class="card p-subcard" id="relations">
                    <div class="p-card-head">
                        <h3>اشخاص مرتبط (<?= count($related) ?>)</h3>
                    </div>
                    <?php if ($related): ?>
                        <div class="p-rel-list">
                        <?php foreach ($related as $r): ?>
                            <div class="item">
                                <div>
                                    <a href="person.php?id=<?= $r['pid'] ?>"><b><?= e(person_name($r)) ?></b></a>
                                    <?php if ($r['title']): ?><span class="p-role-badge"><?= e($r['title']) ?></span><?php endif; ?>
                                    <?php if ($r['notes']): ?><div class="muted" style="margin-top:3px"><?= nl2br(e($r['notes'])) ?></div><?php endif; ?>
                                    <div class="muted" style="font-size:11.5px;margin-top:2px"><?= e(by_text($r['created_by'])) ?></div>
                                </div>
                                <form method="post" onsubmit="return confirm('این ارتباط حذف شود؟')">
                                    <input type="hidden" name="action" value="del_relation">
                                    <input type="hidden" name="relation_id" value="<?= $r['id'] ?>">
                                    <button class="act-btn act-del del">حذف</button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="muted">شخص مرتبطی ثبت نشده است.</p>
                    <?php endif; ?>

                    <details class="subform-box" <?= ($act === 'add_relation' && $error) || !$related ? 'open' : '' ?>>
                        <summary>+ افزودن شخص مرتبط</summary>
                        <form method="post" id="rel_form" class="stack" style="margin-top:8px">
                            <input type="hidden" name="action" value="add_relation">
                            <input type="hidden" name="related_id" id="related_id">
                            <div class="finder">
                                <input type="text" id="q" autocomplete="off" placeholder="جستجوی شخص (حداقل ۳ کاراکتر): نام، شرکت، کد ملی یا شماره...">
                                <div id="results"></div>
                            </div>
                            <div class="search-err" id="rel_pick_err" hidden></div>
                            <input type="text" name="title" placeholder="سمت یا نسبت (مثلا مدیرعامل، سهامدار، همکار)">
                            <textarea name="notes" rows="2" placeholder="توضیحات (اختیاری)"></textarea>
                            <button class="btn" style="width:auto">ثبت شخص مرتبط</button>
                            <span class="hint">اگر شخص پیدا نشد، ابتدا برایش پرونده بسازید.</span>
                        </form>
                    </details>
                </div>
            </div>

            <?php if ($inverse): ?>
            <div class="card p-subcard" id="inverse" style="margin-top:14px">
                <h3>معرفی‌شده در پرونده‌های دیگر (<?= count($inverse) ?>)</h3>
                <div class="p-rel-list">
                <?php foreach ($inverse as $r): ?>
                    <div class="item">
                        <div>
                            <a href="person.php?id=<?= $r['pid'] ?>"><b><?= e(person_name($r)) ?></b></a>
                            <?php if ($r['title']): ?><span class="p-role-badge">به عنوان <?= e($r['title']) ?></span><?php endif; ?>
                            <?php if ($r['notes']): ?><div class="muted" style="margin-top:3px"><?= nl2br(e($r['notes'])) ?></div><?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- تب ۲: فایل‌های پیوست -->
        <div class="p-pane" data-pane-key="files" data-pane-title="فایل‌ها" data-pane-count="<?= count($files) ?>">
            <div class="card p-subcard" id="files">
                <div class="p-card-head">
                    <h3>فایل‌های پیوست (<?= count($files) ?>)</h3>
                </div>
                <?php if ($files): ?>
                <?php foreach ($files as $f): ?>
                    <div class="item file-item">
                        <div class="file-main">
                            <?php if ((file_types()[$f['ext']][0] ?? '') === 'image'): ?>
                                <a href="api/file_get.php?id=<?= $f['id'] ?>" target="_blank" rel="noopener"><img class="file-thumb" loading="lazy" src="api/file_get.php?id=<?= $f['id'] ?>" alt=""></a>
                            <?php else: ?>
                                <span class="file-ico"><?= file_icon($f['ext']) ?></span>
                            <?php endif; ?>
                            <div>
                                <b class="file-title"><?= e($f['title']) ?></b>
                                <form method="post" class="file-rename" hidden>
                                    <input type="hidden" name="action" value="rename_file">
                                    <input type="hidden" name="file_id" value="<?= $f['id'] ?>">
                                    <input type="text" name="title" value="<?= e($f['title']) ?>" maxlength="150" required>
                                    <button class="btn">ذخیره</button>
                                    <button type="button" class="light file-rename-cancel">لغو</button>
                                </form>
                                <div class="muted"><?= e($f['original_name']) ?> — <?= e(file_size_text((int)$f['size'])) ?></div>
                                <div class="muted"><?= e(by_text($f['created_by'])) ?><?= $f['created_at'] ? ' (' . e(to_jalali(substr($f['created_at'], 0, 10))) . ')' : '' ?></div>
                            </div>
                        </div>
                        <div class="act-btns">
                            <?php if ((file_types()[$f['ext']][0] ?? '') === 'image'): ?><a class="act-btn act-view" href="api/file_get.php?id=<?= $f['id'] ?>" target="_blank" rel="noopener">مشاهده</a><?php endif; ?>
                            <a class="act-btn act-dl" href="api/file_get.php?id=<?= $f['id'] ?>&dl=1">دانلود</a>
                            <button type="button" class="act-btn act-edit file-rename-btn">ویرایش عنوان</button>
                            <form method="post" onsubmit="return confirm('این فایل حذف شود؟')">
                                <input type="hidden" name="action" value="del_file">
                                <input type="hidden" name="file_id" value="<?= $f['id'] ?>">
                                <button class="act-btn act-del del">حذف</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php else: ?>
                    <p class="muted">فایلی ثبت نشده است.</p>
                <?php endif; ?>

                <details class="subform-box" <?= !$files ? 'open' : '' ?>>
                    <summary>+ آپلود فایل جدید</summary>
                    <form id="file_form" class="stack" autocomplete="off" style="margin-top:8px">
                        <div class="row">
                            <input type="text" id="file_title" maxlength="150" placeholder="عنوان فایل (مثلا: عکس کارت ملی، رزومه)">
                        </div>
                        <div class="row">
                            <input type="file" id="file_input" accept="<?= e('.' . implode(',.', file_allowed_exts())) ?>">
                        </div>
                        <div class="row"><button class="btn" id="file_btn" style="width:auto">آپلود فایل</button></div>
                        <div id="file_prog" hidden>
                            <div class="pbar"><div id="file_bar"></div></div>
                            <div class="row" style="align-items:center">
                                <span id="file_pct" class="muted">0٪</span>
                                <button type="button" class="light" id="file_cancel" style="flex:none">لغو</button>
                            </div>
                        </div>
                        <p id="file_err" class="error" hidden></p>
                        <span class="hint">فرمت‌های مجاز: <?= e(implode('، ', file_allowed_exts())) ?> — حداکثر <?= e(file_size_text(file_max_bytes())) ?> برای هر فایل.</span>
                    </form>
                </details>
            </div>
        </div>

        <!-- بخش‌های ماژول‌ها (هر <details class="card fold" id="mod-..."> خودکار یک تب می‌شود) -->
        <?= $module_sections ?>
    </div>
</div>

<script>
    // ---------- سازمان‌دهی تب‌بندی بخش‌های پرونده + باز کردن بخش با آدرس/پارامتر ----------
    (function () {
        var ws = document.getElementById('p-workspace'),
            tabsEl = document.getElementById('p-tabs'),
            panesEl = document.getElementById('p-panes');
        if (!ws || !tabsEl || !panesEl) return;

        // هر کارت ماژول سطح‌بالا که داخل #p-panes رندر شده را داخل یک .p-pane می‌گذاریم
        var direct = Array.prototype.slice.call(panesEl.children);
        direct.forEach(function (node) {
            if (node.classList.contains('p-pane')) return;
            if (node.id && node.id.indexOf('mod-') === 0) {
                var wrap = document.createElement('div');
                wrap.className = 'p-pane';
                wrap.setAttribute('data-pane-key', node.id);
                var sumH = node.querySelector(':scope > summary h3');
                var raw = sumH ? sumH.textContent.trim() : node.id;
                var m = raw.match(/^(.*?)\s*\(([^)]+)\)\s*$/);
                wrap.setAttribute('data-pane-title', m ? m[1] : raw);
                wrap.setAttribute('data-pane-count', m ? m[2] : '');
                panesEl.insertBefore(wrap, node);
                wrap.appendChild(node);
            }
        });

        var panes = Array.prototype.slice.call(panesEl.querySelectorAll(':scope > .p-pane'));
        var btns = {};

        function activate(key, scroll) {
            if (!btns[key]) key = panes[0] ? panes[0].getAttribute('data-pane-key') : '';
            if (!key) return;
            panes.forEach(function (pn) {
                var k = pn.getAttribute('data-pane-key');
                var isCur = (k === key);
                pn.hidden = !isCur;
                if (isCur) {
                    var det = pn.querySelector(':scope > details.fold');
                    if (det) det.open = true;
                    if (scroll) pn.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }
            });
            Object.keys(btns).forEach(function (k) { btns[k].classList.toggle('on', k === key); });
            try { sessionStorage.setItem('crm_person_tab_<?= (int)$id ?>', key); } catch (e) {}
        }

        panes.forEach(function (pn) {
            var key = pn.getAttribute('data-pane-key');
            var title = pn.getAttribute('data-pane-title') || key;
            var cnt = pn.getAttribute('data-pane-count') || '';
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'p-tab-btn';
            b.setAttribute('role', 'tab');
            b.appendChild(document.createTextNode(title));
            if (cnt !== '' && cnt !== '0') {
                var sp = document.createElement('span'); sp.className = 'p-tab-cnt'; sp.textContent = cnt; b.appendChild(sp);
            }
            b.addEventListener('click', function () {
                activate(key, false);
            });
            tabsEl.appendChild(b);
            btns[key] = b;
        });

        function detectTargetFromHashOrState() {
            var h = location.hash ? location.hash.slice(1) : '';
            if (h === 'phones' || h === 'relations' || h === 'inverse') return { key: 'contacts', el: document.getElementById(h) };
            if (h === 'files') return { key: 'files', el: document.getElementById('files') };
            if (h && btns[h]) return { key: h, el: document.getElementById(h) };
            // اگر یکی از بخش‌های ماژول یا فایل‌ها به خاطر خطا/ویرایش در سرور باز است
            for (var i = 0; i < panes.length; i++) {
                var det = panes[i].querySelector(':scope > details.fold[open]');
                if (det) return { key: panes[i].getAttribute('data-pane-key'), el: det };
            }
            <?php if ($error && in_array($act, ['rename_file', 'del_file'], true)): ?>
            return { key: 'files', el: document.getElementById('files') };
            <?php elseif ($error && in_array($act, ['add_phone', 'del_phone', 'add_relation', 'del_relation'], true)): ?>
            return { key: 'contacts', el: document.getElementById('phones') };
            <?php endif; ?>
            var savedTab = null;
            try { savedTab = sessionStorage.getItem('crm_person_tab_<?= (int)$id ?>'); } catch (e) {}
            return { key: (savedTab && btns[savedTab]) ? savedTab : 'contacts', el: null };
        }

        function syncFromUrl(scroll) {
            var t = detectTargetFromHashOrState();
            activate(t.key, scroll && !!t.el);
            if (scroll && t.el) setTimeout(function () { t.el.scrollIntoView({ behavior: 'smooth', block: 'start' }); }, 40);
        }
        syncFromUrl(!!location.hash);
        window.addEventListener('hashchange', function () {
            syncFromUrl(true);
        });
        document.querySelectorAll('.p-kpis a[href^="#"]').forEach(function (a) {
            a.addEventListener('click', function (ev) {
                var h = a.getAttribute('href').slice(1);
                if (h === 'phones' || h === 'relations' || h === 'files') {
                    ev.preventDefault();
                    activate(h === 'files' ? 'files' : 'contacts', true);
                }
            });
        });
    })();

    // ---------- کپی سریع کد ملی با کلیک ----------
    document.querySelectorAll('.p-code-pill[data-copy]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var val = btn.getAttribute('data-copy');
            if (!val) return;
            var ok = function () {
                btn.classList.add('copied');
                setTimeout(function () { btn.classList.remove('copied'); }, 1500);
            };
            if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(val).then(ok, function () {});
        });
    });

    // ---------- آپلود فایل با نوار پیشرفت ----------
    (function () {
        var MAX = <?= (int)file_max_bytes() ?>, EXTS = <?= json_encode(file_allowed_exts()) ?>;
        var form = document.getElementById('file_form'), input = document.getElementById('file_input'),
            title = document.getElementById('file_title'), btn = document.getElementById('file_btn'),
            prog = document.getElementById('file_prog'), bar = document.getElementById('file_bar'),
            pct = document.getElementById('file_pct'), err = document.getElementById('file_err'),
            cancel = document.getElementById('file_cancel'), xhr = null;

        function fail(msg) { err.textContent = msg; err.hidden = false; prog.hidden = true; btn.disabled = false; input.disabled = false; }
        function mb(n) { return (n / 1048576).toFixed(1); }

        form.addEventListener('submit', function (ev) {
            ev.preventDefault();
            err.hidden = true;
            var f = input.files[0];
            if (!f) return fail('ابتدا یک فایل انتخاب کنید.');
            var ext = (f.name.split('.').pop() || '').toLowerCase();
            if (EXTS.indexOf(ext) < 0) return fail('این نوع فایل مجاز نیست. فرمت‌های مجاز: ' + EXTS.join('، '));
            if (f.size > MAX) return fail('حجم فایل (' + mb(f.size) + ' مگابایت) بیشتر از حد مجاز (' + mb(MAX) + ' مگابایت) است.');
            if (f.size === 0) return fail('فایل خالی است.');

            var fd = new FormData();
            fd.append('person_id', '<?= $id ?>');
            fd.append('title', title.value);
            fd.append('file', f);

            xhr = new XMLHttpRequest();
            xhr.open('POST', 'api/file_upload.php');
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            xhr.upload.onprogress = function (e) {
                if (!e.lengthComputable) return;
                var p = Math.round(e.loaded / e.total * 100);
                bar.style.width = p + '%';
                pct.textContent = p + '٪  (' + mb(e.loaded) + ' از ' + mb(e.total) + ' مگابایت)' + (p === 100 ? ' — در حال ذخیره...' : '');
            };
            xhr.onload = function () {
                var r = null; try { r = JSON.parse(xhr.responseText); } catch (x) {}
                if (xhr.status === 200 && r && r.ok) { location.href = 'person.php?id=<?= $id ?>#files'; location.reload(); return; }
                fail((r && r.error) || 'آپلود ناموفق بود (کد ' + xhr.status + ').');
            };
            xhr.onerror = function () { fail('ارتباط با سرور قطع شد؛ دوباره تلاش کنید.'); };
            xhr.onabort = function () { fail('آپلود لغو شد.'); };

            bar.style.width = '0'; pct.textContent = '0٪'; prog.hidden = false;
            btn.disabled = true; input.disabled = true;
            xhr.send(fd);
        });
        cancel.addEventListener('click', function () { if (xhr) xhr.abort(); });
    })();

    // ---------- ویرایش عنوان فایل (نمایش فرم کوچک کنار عنوان) ----------
    document.querySelectorAll('.file-item').forEach(function (it) {
        var t = it.querySelector('.file-title'), fm = it.querySelector('.file-rename');
        function toggle(show) { fm.hidden = !show; t.hidden = show; if (show) fm.querySelector('input[type=text]').focus(); }
        it.querySelector('.file-rename-btn').addEventListener('click', function (ev) { ev.preventDefault(); toggle(true); });
        it.querySelector('.file-rename-cancel').addEventListener('click', function () { toggle(false); });
    });

    // ---------- جستجوی زنده شخص مرتبط (حداقل ۳ کاراکتر) ----------
    var q = document.getElementById('q');
    var relId = document.getElementById('related_id');
    var box = document.getElementById('results');
    var pickErr = document.getElementById('rel_pick_err');
    var timer;

    q.addEventListener('input', function () {
        relId.value = '';                       // با تایپ جدید، انتخاب قبلی پاک می‌شود
        if (pickErr) pickErr.hidden = true;
        clearTimeout(timer);
        var text = q.value.trim();
        var len = Array.from ? Array.from(text).length : text.length;
        if (len === 0) { box.innerHTML = ''; return; }
        if (len < 3) {
            box.innerHTML = '';
            var h = document.createElement('div'); h.className = 'sr-hint'; h.textContent = 'حداقل ۳ کاراکتر وارد کنید…';
            box.appendChild(h);
            return;
        }

        // ۲۵۰ میلی‌ثانیه بعد از توقف تایپ، جستجو انجام می‌شود
        timer = setTimeout(function () {
            fetch('api/search.php?exclude=<?= $id ?>&q=' + encodeURIComponent(text))
                .then(function (r) { return r.json(); })
                .then(function (list) {
                    box.innerHTML = '';
                    if (!list.length) {
                        var none = document.createElement('div');
                        none.className = 'sr-hint';
                        none.textContent = 'موردی پیدا نشد';
                        box.appendChild(none);
                        return;
                    }
                    list.forEach(function (p) {
                        var item = document.createElement('div');
                        var nm = document.createElement('b'); nm.textContent = p.name; item.appendChild(nm);
                        if (p.info) { var sm = document.createElement('small'); sm.textContent = '- ' + p.info; item.appendChild(sm); }
                        item.onclick = function () {          // انتخاب شخص
                            relId.value = p.id;
                            q.value = p.name;
                            box.innerHTML = '';
                            if (pickErr) pickErr.hidden = true;
                        };
                        box.appendChild(item);
                    });
                });
        }, 250);
    });
    document.addEventListener('click', function (ev) { if (ev.target !== q) box.innerHTML = ''; });

    // بدون انتخاب شخص، فرم ارسال نشود
    document.getElementById('rel_form').addEventListener('submit', function (ev) {
        if (!relId.value) {
            ev.preventDefault();
            if (pickErr) {
                pickErr.textContent = 'ابتدا شخص را جستجو و از فهرست نتایج انتخاب کنید.';
                pickErr.hidden = false;
            }
            q.focus();
        }
    });
</script>

<?php
require_once INC_DIR . '/ui/person_picker.php';
person_quick_add_dialog('', '', '', 'pq_person', ['btn' => 'ذخیره پرونده', 'sub' => 'همه‌ی مشخصات پرونده را می‌توانید همین‌جا وارد یا ویرایش کنید.']);
?>
<script>
    // ---------- بازگشت از پاپ‌آپ افزودن/ویرایش شخص + بازکردن خودکار با ?edit=1 ----------
    document.addEventListener('crm:person-saved', function (ev) {
        if (ev.detail && ev.detail.id) {
            var flag = ev.detail.editing ? 'updated=1' : 'saved=1';
            location.href = 'person.php?id=' + encodeURIComponent(ev.detail.id) + '&' + flag;
        }
    });
    (function () {
        if (!window.URLSearchParams) return;
        var sp = new URLSearchParams(location.search);
        if (sp.get('edit') === '1') {
            sp.delete('edit');
            var cleanUrl = location.pathname + (sp.toString() ? '?' + sp.toString() : '') + location.hash;
            if (window.history && history.replaceState) history.replaceState(null, '', cleanUrl);
            var eb = document.getElementById('pq_person-edit');
            if (eb) eb.click();
        }
    })();
</script>

<?php require __DIR__ . '/inc/ui/footer.php'; ?>
