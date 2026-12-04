<?php
/**
 * ایجاد و ویرایش صورتجلسه — module_page.php?m=meetings&p=new (&edit=ID)
 * بخش‌ها:
 *  1) اطلاعات پایه و اعضای جلسه (انتخاب از بانک اشخاص یا ایجاد سریع با پاپ‌آپ)
 *  2) دستور کار جلسه (موردی، دوخطی، قابل جابه‌جایی بالا/پایین، دکمه‌های هوش مصنوعی)
 *  3) شرح جلسه (متن طولانی، دکمه‌های هوش مصنوعی)
 *  4) مصوبات جلسه (موردی، دوخطی، قابل جابه‌جایی، دکمه‌های هوش مصنوعی، مسئول/مسئولان اختیاری، مهلت اختیاری، تیک اطلاع‌رسانی پیامکی پیش‌فرض فعال)
 */
$edit_id = (int)($_GET['edit'] ?? 0);
$err = '';
$statuses = mtg_statuses();
$sms_assign_on = mtg_opt('notify_on_assign', '1') === '1';

// بارگذاری داده‌های اولیه یا بازیابی هنگام خطا
$form = [
    'meeting_no'   => '',
    'title'        => '',
    'meeting_date' => to_jalali(date('Y-m-d')),
    'start_time'   => '',
    'location'     => '',
    'summary'      => '',
];
$members     = [];   // [['person_id'=>, 'name'=>, 'role_title'=>]]
$agendas     = [['content' => '']];
$resolutions = [['id' => 0, 'content' => '', 'due_date' => '', 'notify_sms' => 1, 'status' => 'pending', 'notes' => '', 'assignees' => []]];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'mtg_save') {
    $edit_id = (int)($_POST['meeting_id'] ?? 0);
    $form = [
        'meeting_no'   => mb_substr(trim(fa_to_en((string)($_POST['meeting_no'] ?? ''))), 0, 50),
        'title'        => mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($_POST['title'] ?? ''))), 0, 250),
        'meeting_date' => trim(fa_to_en((string)($_POST['meeting_date'] ?? ''))),
        'start_time'   => mb_substr(trim(fa_to_en((string)($_POST['start_time'] ?? ''))), 0, 20),
        'location'     => mb_substr(trim((string)($_POST['location'] ?? '')), 0, 150),
        'summary'      => trim(str_replace("\r", '', (string)($_POST['summary'] ?? ''))),
    ];

    // خواندن اعضای جلسه از POST (با حفظ ترتیب و حذف تکراری)
    $m_ids   = (array)($_POST['member_id'] ?? []);
    $m_roles = (array)($_POST['member_role'] ?? []);
    $seen_m  = [];
    $members = [];
    $raw_mids = [];
    foreach ($m_ids as $idx => $pid) {
        $pid = (int)$pid;
        if ($pid <= 0 || isset($seen_m[$pid])) continue;
        $seen_m[$pid] = true;
        $raw_mids[] = $pid;
        $members[] = [
            'person_id'  => $pid,
            'name'       => '',
            'role_title' => mb_substr(trim((string)($m_roles[$idx] ?? '')), 0, 100),
        ];
    }

    // خواندن دستور کارها
    $ag_texts = (array)($_POST['agenda_text'] ?? []);
    $agendas = [];
    foreach ($ag_texts as $txt) {
        $t = trim(str_replace("\r", '', (string)$txt));
        if ($t !== '') $agendas[] = ['content' => $t];
    }
    if (!$agendas) $agendas = [['content' => '']];

    // خواندن مصوبات
    $r_ids      = (array)($_POST['res_id'] ?? []);
    $r_texts    = (array)($_POST['res_text'] ?? []);
    $r_dues     = (array)($_POST['res_due'] ?? []);
    $r_statuses = (array)($_POST['res_status'] ?? []);
    $r_notes    = (array)($_POST['res_notes'] ?? []);
    $r_assigns  = (array)($_POST['res_assignees'] ?? []);
    $r_notifies = (array)($_POST['res_notify'] ?? []);

    $resolutions = [];
    $all_pids = $raw_mids;
    foreach ($r_texts as $idx => $txt) {
        $t     = trim(str_replace("\r", '', (string)$txt));
        $rid   = (int)($r_ids[$idx] ?? 0);
        $due   = trim(fa_to_en((string)($r_dues[$idx] ?? '')));
        $st    = (string)($r_statuses[$idx] ?? 'pending');
        if (!isset($statuses[$st])) $st = 'pending';
        $note  = trim(str_replace("\r", '', (string)($r_notes[$idx] ?? '')));
        $notif = !empty($r_notifies[$idx]) ? 1 : 0;

        $apids = [];
        $seen_a = [];
        foreach ((array)($r_assigns[$idx] ?? []) as $apid) {
            $apid = (int)$apid;
            if ($apid > 0 && !isset($seen_a[$apid])) {
                $seen_a[$apid] = true;
                $apids[] = ['person_id' => $apid, 'name' => ''];
                $all_pids[] = $apid;
            }
        }
        if ($t === '' && !$apids && $due === '' && $note === '') continue;
        $resolutions[] = [
            'id'        => $rid,
            'content'   => $t,
            'due_date'  => $due,
            'notify_sms'=> $notif,
            'status'    => $st,
            'notes'     => $note,
            'assignees' => $apids,
        ];
    }

    // گرفتن نام اشخاص برای نمایش (در صورت خطا) و بررسی اعتبار شناسه‌ها
    $valid_persons = [];
    $all_pids = array_values(array_unique(array_filter($all_pids)));
    if ($all_pids) {
        $in = implode(',', array_map('intval', $all_pids));
        foreach (db()->query("SELECT id, type, first_name, last_name, company_name FROM persons WHERE id IN ($in)")->fetchAll() as $pr) {
            $valid_persons[(int)$pr['id']] = person_name($pr);
        }
    }
    foreach ($members as &$mb) $mb['name'] = $valid_persons[$mb['person_id']] ?? ('شخص #' . $mb['person_id']);
    unset($mb);
    foreach ($resolutions as &$rs) {
        foreach ($rs['assignees'] as &$as) $as['name'] = $valid_persons[$as['person_id']] ?? ('شخص #' . $as['person_id']);
        unset($as);
    }
    unset($rs);

    // اعتبارسنجی
    $mdate_g = $form['meeting_date'] === '' ? date('Y-m-d') : parse_jalali($form['meeting_date']);
    if ($form['title'] === '') {
        $err = 'عنوان یا موضوع جلسه را وارد کنید.';
    } elseif ($mdate_g === false) {
        $err = 'تاریخ جلسه معتبر نیست. نمونه: ' . to_jalali(date('Y-m-d'));
    } else {
        $parsed_dues = [];
        foreach ($resolutions as $k => $rs) {
            if ($rs['content'] === '') {
                $err = 'متن مصوبه ردیف ' . ($k + 1) . ' خالی است (متن را بنویسید یا ردیف را حذف کنید).';
                break;
            }
            if ($rs['due_date'] !== '') {
                $dg = parse_jalali($rs['due_date']);
                if ($dg === false) {
                    $err = 'تاریخ مهلت در مصوبه ردیف ' . ($k + 1) . ' معتبر نیست. نمونه: ' . to_jalali(date('Y-m-d'));
                    break;
                }
                $parsed_dues[$k] = $dg;
            } else {
                $parsed_dues[$k] = null;
            }
        }
    }

    if ($err === '') {
        $pdo = db();
        $clean_agendas = array_values(array_filter($agendas, function ($a) { return $a['content'] !== ''; }));
        $mno = $form['meeting_no'] !== '' ? $form['meeting_no'] : mtg_next_no($mdate_g);

        $pdo->beginTransaction();
        try {
            if ($edit_id) {
                $chk = $pdo->prepare("SELECT id FROM meetings WHERE id = ?");
                $chk->execute([$edit_id]);
                if (!$chk->fetchColumn()) {
                    throw new RuntimeException('صورتجلسه‌ای که ویرایش می‌کردید دیگر وجود ندارد.');
                }
                $pdo->prepare("UPDATE meetings SET meeting_no=?, title=?, meeting_date=?, start_time=?, location=?, summary=?, updated_at=? WHERE id=?")
                    ->execute([$mno, $form['title'], $mdate_g, $form['start_time'], $form['location'], $form['summary'], date('Y-m-d H:i:s'), $edit_id]);
                $mid = $edit_id;
            } else {
                $pdo->prepare("INSERT INTO meetings (meeting_no, title, meeting_date, start_time, location, summary, created_by) VALUES (?,?,?,?,?,?,?)")
                    ->execute([$mno, $form['title'], $mdate_g, $form['start_time'], $form['location'], $form['summary'], me_id()]);
                $mid = (int)$pdo->lastInsertId();
            }

            // ذخیره اعضای جلسه
            $pdo->prepare("DELETE FROM meeting_members WHERE meeting_id = ?")->execute([$mid]);
            $ins_m = $pdo->prepare("INSERT INTO meeting_members (meeting_id, person_id, role_title, sort_order) VALUES (?,?,?,?)");
            foreach ($members as $ord => $mb) {
                if (!isset($valid_persons[$mb['person_id']])) continue;
                $ins_m->execute([$mid, $mb['person_id'], $mb['role_title'], $ord + 1]);
            }

            // ذخیره دستور کارها
            $pdo->prepare("DELETE FROM meeting_agendas WHERE meeting_id = ?")->execute([$mid]);
            $ins_a = $pdo->prepare("INSERT INTO meeting_agendas (meeting_id, sort_order, content) VALUES (?,?,?)");
            foreach ($clean_agendas as $ord => $ag) {
                $ins_a->execute([$mid, $ord + 1, $ag['content']]);
            }

            // ذخیره مصوبات (با حفظ شناسه مصوبات قبلی تا سابقه پیامک‌ها و لینک‌ها از بین نرود)
            $old_res_map = [];
            if ($edit_id) {
                $oq = $pdo->prepare("SELECT id, status, completed_at FROM meeting_resolutions WHERE meeting_id = ?");
                $oq->execute([$mid]);
                foreach ($oq->fetchAll() as $orow) $old_res_map[(int)$orow['id']] = $orow;
            }

            $kept_rids = [];
            $upd_r = $pdo->prepare("UPDATE meeting_resolutions SET sort_order=?, content=?, due_date=?, notify_sms=?, status=?, completed_at=?, notes=? WHERE id=? AND meeting_id=?");
            $ins_r = $pdo->prepare("INSERT INTO meeting_resolutions (meeting_id, sort_order, content, due_date, notify_sms, status, completed_at, notes) VALUES (?,?,?,?,?,?,?,?)");
            $del_ra = $pdo->prepare("DELETE FROM meeting_resolution_assignees WHERE resolution_id = ?");
            $ins_ra = $pdo->prepare("INSERT INTO meeting_resolution_assignees (resolution_id, person_id) VALUES (?,?)");

            foreach ($resolutions as $k => $rs) {
                $ord = $k + 1;
                $due_g = $parsed_dues[$k];
                $rid = (int)$rs['id'];
                $comp_at = null;
                if ($rs['status'] === 'done') {
                    $comp_at = ($rid && isset($old_res_map[$rid]) && $old_res_map[$rid]['status'] === 'done' && $old_res_map[$rid]['completed_at'])
                        ? $old_res_map[$rid]['completed_at']
                        : date('Y-m-d');
                }

                if ($rid && isset($old_res_map[$rid])) {
                    $upd_r->execute([$ord, $rs['content'], $due_g, $rs['notify_sms'], $rs['status'], $comp_at, $rs['notes'], $rid, $mid]);
                    $del_ra->execute([$rid]);
                } else {
                    $ins_r->execute([$mid, $ord, $rs['content'], $due_g, $rs['notify_sms'], $rs['status'], $comp_at, $rs['notes']]);
                    $rid = (int)$pdo->lastInsertId();
                }
                $kept_rids[] = $rid;
                foreach ($rs['assignees'] as $as) {
                    if (!isset($valid_persons[$as['person_id']])) continue;
                    $ins_ra->execute([$rid, $as['person_id']]);
                }
            }

            // حذف مصوباتی که در فرم پاک شده‌اند
            if ($edit_id && $old_res_map) {
                $to_del = array_diff(array_keys($old_res_map), $kept_rids);
                if ($to_del) {
                    $in_del = implode(',', array_map('intval', $to_del));
                    $pdo->exec("DELETE FROM meeting_resolutions WHERE meeting_id = $mid AND id IN ($in_del)");
                }
            }

            $pdo->commit();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $err = $ex instanceof RuntimeException ? $ex->getMessage() : 'خطا در ذخیره صورتجلسه: ' . $ex->getMessage();
        }

        if ($err === '') {
            log_action($edit_id ? 'ویرایش صورتجلسه' : 'ثبت صورتجلسه', $form['title'] . ' (' . to_jalali($mdate_g) . ') — ' . count($resolutions) . ' مصوبه');
            $sms = mtg_notify_assigned($mid);
            $msg_parts = [$edit_id ? 'تغییرات صورتجلسه ذخیره شد.' : 'صورتجلسه با موفقیت ثبت شد.'];
            if ($sms['sent'] > 0)      $msg_parts[] = $sms['sent'] . ' پیامک اطلاع‌رسانی به مسئولان مصوبات ارسال شد.';
            if ($sms['failed'] > 0)    $msg_parts[] = $sms['failed'] . ' پیامک با خطا مواجه شد (جزئیات در گزارش پیامک‌ها).';
            if ($sms['no_mobile'] > 0) $msg_parts[] = $sms['no_mobile'] . ' مسئول شماره موبایل معتبر نداشتند.';
            if ($sms['not_ready'])     $msg_parts[] = 'توجه: پیامک ابلاغ مصوبه ارسال نشد چون تنظیمات پنل پیامک در اتصال‌دهنده یا تنظیمات صورتجلسات کامل نیست.';

            $_SESSION['mtg_flash'] = [$sms['failed'] > 0 ? 'error' : 'ok', implode(' ', $msg_parts)];
            header('Location: module_page.php?m=meetings&p=list&id=' . $mid);
            exit;
        }
    }

    if (!$resolutions) {
        $resolutions = [['id' => 0, 'content' => '', 'due_date' => '', 'notify_sms' => 1, 'status' => 'pending', 'notes' => '', 'assignees' => []]];
    }
} elseif ($edit_id) {
    $loaded = mtg_load($edit_id);
    if (!$loaded) {
        $edit_id = 0;
    } else {
        $form = [
            'meeting_no'   => (string)($loaded['meeting_no'] ?? ''),
            'title'        => (string)$loaded['title'],
            'meeting_date' => to_jalali($loaded['meeting_date']),
            'start_time'   => (string)($loaded['start_time'] ?? ''),
            'location'     => (string)($loaded['location'] ?? ''),
            'summary'      => (string)($loaded['summary'] ?? ''),
        ];
        $members = array_map(function ($m) {
            return ['person_id' => (int)$m['person_id'], 'name' => $m['name'], 'role_title' => (string)($m['role_title'] ?? '')];
        }, $loaded['members']);
        $agendas = $loaded['agendas']
            ? array_map(function ($a) { return ['content' => (string)$a['content']]; }, $loaded['agendas'])
            : [['content' => '']];
        $resolutions = $loaded['resolutions']
            ? array_map(function ($r) {
                return [
                    'id'         => (int)$r['id'],
                    'content'    => (string)$r['content'],
                    'due_date'   => $r['due_date'] ? to_jalali($r['due_date']) : '',
                    'notify_sms' => (int)$r['notify_sms'],
                    'status'     => (string)$r['status'],
                    'notes'      => (string)($r['notes'] ?? ''),
                    'assignees'  => $r['assignees'],
                ];
            }, $loaded['resolutions'])
            : [['id' => 0, 'content' => '', 'due_date' => '', 'notify_sms' => 1, 'status' => 'pending', 'notes' => '', 'assignees' => []]];
    }
} else {
    $form['meeting_no'] = mtg_next_no();
}

$ai_enabled = cn_assist_profile() !== '';
?>
<div class="head">
    <h2><?= $edit_id ? 'ویرایش صورتجلسه' : 'صورتجلسه جدید' ?></h2>
    <div class="p-topbar-actions">
        <a class="light" href="module_page.php?m=meetings&p=list">لیست صورتجلسات</a>
        <a class="light" href="module_page.php?m=meetings&p=resolutions">لیست مصوبات</a>
    </div>
</div>

<?php if ($err): ?><p class="error"><?= e($err) ?></p><?php endif; ?>

<form method="post" class="stack" autocomplete="off" id="mtg_form">
    <input type="hidden" name="action" value="mtg_save">
    <input type="hidden" name="meeting_id" value="<?= $edit_id ?>">

    <!-- کارت ۱: مشخصات کلی و اعضای جلسه -->
    <div class="card">
        <h3>مشخصات و اعضای جلسه</h3>
        <div class="grid">
            <div class="full">
                <label>عنوان / موضوع جلسه <span class="req">*</span></label>
                <input type="text" name="title" maxlength="250" value="<?= e($form['title']) ?>" placeholder="مثلا: جلسه هیئت مدیره — بررسی تجهیزات مرکز جدید" required>
            </div>
            <div>
                <label>تاریخ برگزاری (شمسی) <span class="req">*</span></label>
                <input type="text" name="meeting_date" value="<?= e($form['meeting_date']) ?>" inputmode="numeric" placeholder="مثلا <?= e(to_jalali(date('Y-m-d'))) ?>" required>
            </div>
            <div>
                <label>شماره جلسه <span class="hint">(خالی = خودکار)</span></label>
                <input type="text" name="meeting_no" maxlength="50" value="<?= e($form['meeting_no']) ?>" placeholder="مثلا <?= e(mtg_next_no()) ?>">
            </div>
            <div>
                <label>ساعت برگزاری <span class="hint">(اختیاری)</span></label>
                <input type="text" name="start_time" maxlength="20" value="<?= e($form['start_time']) ?>" placeholder="مثلا 10:00">
            </div>
            <div>
                <label>مکان جلسه <span class="hint">(اختیاری)</span></label>
                <input type="text" name="location" maxlength="150" value="<?= e($form['location']) ?>" placeholder="مثلا دفتر مرکزی مجمع">
            </div>
        </div>

        <hr style="margin:18px 0 14px;border:0;border-top:1px solid var(--c-line-soft)">
        <label style="margin-top:0">اعضای جلسه <span class="hint">(از بانک اشخاص انتخاب کنید یا با «+ شخص جدید» بسازید)</span></label>
        <input type="hidden" id="mq_pid" value="0">
        <div class="pickrow" style="margin-top:6px">
            <div class="finder">
                <input type="text" id="mq_q" autocomplete="chrome-off" placeholder="جستجوی عضو (حداقل ۳ کاراکتر): نام، کد ملی یا شماره...">
                <div id="results" class="mtg-results-box"></div>
            </div>
            <?php person_quick_add_button('mq'); ?>
        </div>
        <span class="hint" id="mq_hint">با انتخاب هر شخص از لیست یا ایجاد سریع، به فهرست اعضای جلسه اضافه می‌شود.</span>

        <div class="mtg-members-list" id="mtg_members_list">
            <?php foreach ($members as $mb): ?>
            <div class="mtg-member-row" data-pid="<?= (int)$mb['person_id'] ?>" data-pname="<?= e($mb['name']) ?>">
                <input type="hidden" name="member_id[]" value="<?= (int)$mb['person_id'] ?>">
                <a class="mtg-member-name" href="person.php?id=<?= (int)$mb['person_id'] ?>" target="_blank"><?= e($mb['name']) ?></a>
                <input type="text" name="member_role[]" value="<?= e($mb['role_title']) ?>" maxlength="100" placeholder="سمت در جلسه (اختیاری)">
                <button type="button" class="act-btn act-del del mtg-rm-member" title="حذف از جلسه">حذف</button>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- کارت ۲: دستور کار جلسه -->
    <div class="card">
        <div class="mtg-sec-head">
            <div>
                <h3>۱) دستور کار جلسه</h3>
                <span class="hint">به‌صورت موردی (دو خطی) و قابل جابه‌جایی؛ دکمه‌های اصلاح هوش مصنوعی زیر هر کادر فعال است.</span>
            </div>
            <button type="button" class="light" id="mtg_add_agenda" style="width:auto;margin:0">+ افزودن مورد دستور کار</button>
        </div>

        <div class="mtg-items-list" id="mtg_agendas">
            <?php foreach ($agendas as $idx => $ag): ?>
            <div class="mtg-item-card mtg-agenda-item">
                <div class="mtg-item-head">
                    <span class="mtg-num">دستور کار <?= $idx + 1 ?></span>
                    <div class="mtg-order-btns">
                        <button type="button" class="mtg-move-btn mtg-up" title="انتقال به بالا">▲</button>
                        <button type="button" class="mtg-move-btn mtg-down" title="انتقال به پایین">▼</button>
                        <button type="button" class="act-btn act-del del mtg-del-agenda" title="حذف این مورد">حذف</button>
                    </div>
                </div>
                <div class="mtg-ai-wrap">
                    <textarea name="agenda_text[]" rows="2" data-ai="text" placeholder="شرح مورد دستور کار..."><?= e($ag['content']) ?></textarea>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- کارت ۳: شرح جلسه -->
    <div class="card">
        <div class="mtg-sec-head">
            <div>
                <h3>۲) شرح جلسه</h3>
                <span class="hint">گزارش تفصیلی مذاکرات، نظرات و مباحث مطرح‌شده در جلسه.</span>
            </div>
        </div>
        <div class="mtg-ai-wrap">
            <textarea name="summary" rows="7" data-ai="text" placeholder="شرح کامل مباحث و مذاکرات جلسه..."><?= e($form['summary']) ?></textarea>
        </div>
    </div>

    <!-- کارت ۴: مصوبات جلسه -->
    <div class="card">
        <div class="mtg-sec-head">
            <div>
                <h3>۳) مصوبات جلسه</h3>
                <span class="hint">موردی (دو خطی) و قابل جابه‌جایی؛ مسئول پیگیری و مهلت اختیاری است.<?php if (!$sms_assign_on): ?> (پیامک خودکار هنگام ثبت در تنظیمات خاموش است)<?php endif; ?></span>
            </div>
            <button type="button" class="light" id="mtg_add_res" style="width:auto;margin:0">+ افزودن مصوبه</button>
        </div>

        <div class="mtg-items-list" id="mtg_resolutions">
            <?php foreach ($resolutions as $idx => $rs): ?>
            <div class="mtg-item-card mtg-res-item" data-idx="<?= $idx ?>">
                <input type="hidden" name="res_id[]" value="<?= (int)$rs['id'] ?>">
                <div class="mtg-item-head">
                    <span class="mtg-num">مصوبه <?= $idx + 1 ?></span>
                    <div class="mtg-order-btns">
                        <button type="button" class="mtg-move-btn mtg-up" title="انتقال به بالا">▲</button>
                        <button type="button" class="mtg-move-btn mtg-down" title="انتقال به پایین">▼</button>
                        <button type="button" class="act-btn act-del del mtg-del-res" title="حذف این مصوبه">حذف</button>
                    </div>
                </div>

                <div class="mtg-ai-wrap">
                    <textarea name="res_text[]" rows="2" data-ai="text" placeholder="متن دقیق مصوبه..."><?= e($rs['content']) ?></textarea>
                </div>

                <div class="mtg-res-meta">
                    <div class="mtg-res-assign-col">
                        <label>مسئول / مسئولان پیگیری <span class="hint">(اختیاری)</span></label>
                        <div class="mtg-quick-members" title="افزودن سریع از اعضای همین جلسه"></div>
                        <div class="mtg-chip-list">
                            <?php foreach ($rs['assignees'] as $as): ?>
                            <span class="mtg-chip" data-pid="<?= (int)$as['person_id'] ?>">
                                <input type="hidden" name="res_assignees[<?= $idx ?>][]" value="<?= (int)$as['person_id'] ?>">
                                <span><?= e($as['name']) ?></span>
                                <button type="button" class="mtg-chip-x" title="حذف مسئول">×</button>
                            </span>
                            <?php endforeach; ?>
                        </div>
                        <div class="mtg-mini-picker">
                            <div class="finder">
                                <input type="text" class="mtg-res-q" autocomplete="chrome-off" placeholder="جستجوی مسئول (حداقل ۳ کاراکتر)...">
                                <div class="mtg-res-results"></div>
                            </div>
                            <button type="button" class="light mtg-res-newperson" title="ایجاد شخص جدید در بانک اطلاعات و افزودن به این مصوبه">+ شخص</button>
                        </div>
                    </div>

                    <div>
                        <label>مهلت پیگیری (شمسی) <span class="hint">(اختیاری)</span></label>
                        <input type="text" name="res_due[]" value="<?= e($rs['due_date']) ?>" inputmode="numeric" placeholder="مثلا 1405/09/25">
                    </div>

                    <div>
                        <label>وضعیت پیگیری</label>
                        <select name="res_status[]">
                            <?php foreach ($statuses as $sk => $sl): ?>
                                <option value="<?= e($sk) ?>" <?= $rs['status'] === $sk ? 'selected' : '' ?>><?= e($sl) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label>توضیحات پیگیری <span class="hint">(اختیاری)</span></label>
                        <input type="text" name="res_notes[]" value="<?= e($rs['notes']) ?>" placeholder="نتیجه یا نکته پیگیری...">
                    </div>
                </div>

                <div class="mtg-res-foot">
                    <label class="mtg-sms-chk">
                        <input type="checkbox" class="mtg-res-notify" name="res_notify[<?= $idx ?>]" value="1" <?= !empty($rs['notify_sms']) ? 'checked' : '' ?>>
                        اطلاع‌رسانی پیامکی به مسئولان (ثبت و یادآوری مهلت)
                    </label>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <?php if (!$ai_enabled): ?>
        <p class="hint" style="margin:0 0 8px">برای فعال‌شدن دکمه‌های اصلاح متن با هوش مصنوعی زیر فیلدها، سرویس هوش مصنوعی را در «تنظیمات ← اتصال‌دهنده ← هوش مصنوعی» فعال کنید.</p>
    <?php endif; ?>

    <div class="subform-foot">
        <button class="btn"><?= $edit_id ? 'ذخیره تغییرات صورتجلسه' : 'ثبت صورتجلسه' ?></button>
        <a class="light" href="module_page.php?m=meetings&p=list">انصراف</a>
    </div>
</form>

<!-- پاپ‌آپ مشترک ایجاد سریع شخص (هم برای اعضای جلسه و هم برای مسئولان مصوبات) -->
<?php person_quick_add_dialog('mq_q', 'mq_pid', 'mq_hint', 'mq', ['btn' => 'ذخیره و افزودن', 'sub' => 'شخص جدید در بانک اطلاعات ثبت شده و بلافاصله به لیست اضافه می‌شود.']); ?>

<script>
(function () {
    var membersList = document.getElementById('mtg_members_list');
    var agendasBox  = document.getElementById('mtg_agendas');
    var resBox      = document.getElementById('mtg_resolutions');
    var mqQ         = document.getElementById('mq_q');
    var mqPid       = document.getElementById('mq_pid');
    var mqResBox    = document.querySelector('.mtg-results-box');
    var mqOpen      = document.getElementById('mq-open');
    var quickTarget = null; // null = اعضای جلسه ، یا عنصر .mtg-res-item

    function escAttr(s) { return String(s || ''); }

    // بازخوانی لیست اعضای فعلی جلسه (برای دکمه‌های انتخاب سریع در مصوبات)
    function currentMembers() {
        var out = [];
        Array.prototype.forEach.call(membersList.querySelectorAll('.mtg-member-row'), function (r) {
            var id = parseInt(r.getAttribute('data-pid'), 10);
            var nm = r.getAttribute('data-pname') || '';
            if (id > 0) out.push({ id: id, name: nm });
        });
        return out;
    }

    function refreshQuickMembers() {
        var mems = currentMembers();
        Array.prototype.forEach.call(resBox.querySelectorAll('.mtg-res-item'), function (item) {
            var bar = item.querySelector('.mtg-quick-members');
            if (!bar) return;
            bar.innerHTML = '';
            if (!mems.length) return;
            var lbl = document.createElement('span');
            lbl.className = 'hint';
            lbl.textContent = 'از اعضای جلسه: ';
            bar.appendChild(lbl);
            mems.forEach(function (m) {
                var b = document.createElement('button');
                b.type = 'button';
                b.className = 'mtg-qm-btn';
                b.textContent = '+ ' + m.name;
                b.addEventListener('click', function () { addAssignee(item, m.id, m.name); });
                bar.appendChild(b);
            });
        });
    }

    // ---------- مدیریت اعضای جلسه ----------
    function addMember(id, name) {
        id = parseInt(id, 10);
        if (!id || !name) return;
        if (membersList.querySelector('.mtg-member-row[data-pid="' + id + '"]')) {
            if (mqQ) mqQ.value = '';
            if (mqPid) mqPid.value = '0';
            return;
        }
        var row = document.createElement('div');
        row.className = 'mtg-member-row';
        row.setAttribute('data-pid', id);
        row.setAttribute('data-pname', name);

        var hid = document.createElement('input');
        hid.type = 'hidden'; hid.name = 'member_id[]'; hid.value = id;

        var link = document.createElement('a');
        link.className = 'mtg-member-name'; link.href = 'person.php?id=' + id; link.target = '_blank';
        link.textContent = name;

        var role = document.createElement('input');
        role.type = 'text'; role.name = 'member_role[]'; role.maxLength = 100; role.placeholder = 'سمت در جلسه (اختیاری)';

        var rm = document.createElement('button');
        rm.type = 'button'; rm.className = 'act-btn act-del del mtg-rm-member'; rm.textContent = 'حذف';

        row.appendChild(hid); row.appendChild(link); row.appendChild(role); row.appendChild(rm);
        membersList.appendChild(row);
        if (mqQ) mqQ.value = '';
        if (mqPid) mqPid.value = '0';
        refreshQuickMembers();
    }

    membersList.addEventListener('click', function (ev) {
        var b = ev.target.closest ? ev.target.closest('.mtg-rm-member') : null;
        if (b) {
            b.closest('.mtg-member-row').remove();
            refreshQuickMembers();
        }
    });

    // جستجوی زنده اعضای جلسه (حداقل ۳ کاراکتر)
    function bindLiveSearch(inputEl, dropEl, onPick) {
        var timer = null;
        inputEl.addEventListener('input', function () {
            clearTimeout(timer);
            var text = inputEl.value.trim();
            var len = Array.from ? Array.from(text).length : text.length;
            if (len === 0) { dropEl.innerHTML = ''; return; }
            if (len < 3) {
                dropEl.innerHTML = '';
                var h = document.createElement('div'); h.className = 'sr-hint'; h.textContent = 'حداقل ۳ کاراکتر وارد کنید…';
                dropEl.appendChild(h);
                return;
            }
            timer = setTimeout(function () {
                fetch('api/search.php?q=' + encodeURIComponent(text))
                    .then(function (r) { return r.json(); })
                    .then(function (list) {
                        dropEl.innerHTML = '';
                        if (!list.length) {
                            var n = document.createElement('div'); n.className = 'sr-hint'; n.textContent = 'موردی پیدا نشد — با «+ شخص جدید» بسازید';
                            dropEl.appendChild(n);
                            return;
                        }
                        list.forEach(function (p) {
                            var d = document.createElement('div'), nm = document.createElement('b');
                            nm.textContent = p.name; d.appendChild(nm);
                            if (p.info) { var sm = document.createElement('small'); sm.textContent = '- ' + p.info; d.appendChild(sm); }
                            d.addEventListener('click', function () {
                                dropEl.innerHTML = '';
                                onPick(p.id, p.name);
                            });
                            dropEl.appendChild(d);
                        });
                    });
            }, 240);
        });
        document.addEventListener('click', function (ev) { if (ev.target !== inputEl) dropEl.innerHTML = ''; });
    }

    if (mqQ && mqResBox) {
        bindLiveSearch(mqQ, mqResBox, function (id, name) {
            addMember(id, name);
            mqQ.focus();
        });
    }
    if (mqOpen) {
        mqOpen.addEventListener('click', function () {
            if (!mqOpen._fromRes) quickTarget = null;
            mqOpen._fromRes = false;
        });
    }
    document.addEventListener('crm:person-saved', function (ev) {
        var d = ev.detail || {};
        if (!d.id || !d.name) return;
        if (quickTarget && document.body.contains(quickTarget)) {
            addAssignee(quickTarget, d.id, d.name);
            quickTarget = null;
            if (mqQ) mqQ.value = '';
            if (mqPid) mqPid.value = '0';
        } else {
            addMember(d.id, d.name);
        }
    });

    // ---------- جابه‌جایی و همگام‌سازی شماره‌ها ----------
    function syncAgendas() {
        var items = agendasBox.querySelectorAll('.mtg-agenda-item');
        Array.prototype.forEach.call(items, function (it, idx) {
            var num = it.querySelector('.mtg-num');
            if (num) num.textContent = 'دستور کار ' + (idx + 1);
            var up = it.querySelector('.mtg-up'), dn = it.querySelector('.mtg-down');
            if (up) up.disabled = (idx === 0);
            if (dn) dn.disabled = (idx === items.length - 1);
        });
    }

    function syncResolutions() {
        var items = resBox.querySelectorAll('.mtg-res-item');
        Array.prototype.forEach.call(items, function (it, idx) {
            it.setAttribute('data-idx', idx);
            var num = it.querySelector('.mtg-num');
            if (num) num.textContent = 'مصوبه ' + (idx + 1);
            var up = it.querySelector('.mtg-up'), dn = it.querySelector('.mtg-down');
            if (up) up.disabled = (idx === 0);
            if (dn) dn.disabled = (idx === items.length - 1);

            Array.prototype.forEach.call(it.querySelectorAll('.mtg-chip input[type="hidden"]'), function (hid) {
                hid.name = 'res_assignees[' + idx + '][]';
            });
            var chk = it.querySelector('.mtg-res-notify');
            if (chk) chk.name = 'res_notify[' + idx + ']';
        });
    }

    function moveCard(card, dir, container, syncFn) {
        if (!card || !container) return;
        if (dir === -1 && card.previousElementSibling) {
            container.insertBefore(card, card.previousElementSibling);
        } else if (dir === 1 && card.nextElementSibling) {
            container.insertBefore(card.nextElementSibling, card);
        }
        syncFn();
    }

    agendasBox.addEventListener('click', function (ev) {
        var t = ev.target;
        var card = t.closest ? t.closest('.mtg-agenda-item') : null;
        if (!card) return;
        if (t.classList.contains('mtg-up'))        moveCard(card, -1, agendasBox, syncAgendas);
        else if (t.classList.contains('mtg-down')) moveCard(card, 1, agendasBox, syncAgendas);
        else if (t.classList.contains('mtg-del-agenda')) {
            if (agendasBox.querySelectorAll('.mtg-agenda-item').length <= 1) {
                card.querySelector('textarea').value = '';
            } else {
                card.remove();
                syncAgendas();
            }
        }
    });

    document.getElementById('mtg_add_agenda').addEventListener('click', function () {
        var card = document.createElement('div');
        card.className = 'mtg-item-card mtg-agenda-item';
        card.innerHTML =
            '<div class="mtg-item-head">' +
                '<span class="mtg-num"></span>' +
                '<div class="mtg-order-btns">' +
                    '<button type="button" class="mtg-move-btn mtg-up" title="انتقال به بالا">▲</button>' +
                    '<button type="button" class="mtg-move-btn mtg-down" title="انتقال به پایین">▼</button>' +
                    '<button type="button" class="act-btn act-del del mtg-del-agenda" title="حذف این مورد">حذف</button>' +
                '</div>' +
            '</div>' +
            '<div class="mtg-ai-wrap">' +
                '<textarea name="agenda_text[]" rows="2" data-ai="text" placeholder="شرح مورد دستور کار..."></textarea>' +
            '</div>';
        agendasBox.appendChild(card);
        syncAgendas();
        if (window.crmAiInit) window.crmAiInit(card);
        card.querySelector('textarea').focus();
    });

    // ---------- مدیریت مسئولان پیگیری هر مصوبه ----------
    function addAssignee(resCard, id, name) {
        id = parseInt(id, 10);
        if (!id || !name) return;
        var chips = resCard.querySelector('.mtg-chip-list');
        if (chips.querySelector('.mtg-chip[data-pid="' + id + '"]')) return;
        var idx = resCard.getAttribute('data-idx') || '0';

        var ch = document.createElement('span');
        ch.className = 'mtg-chip';
        ch.setAttribute('data-pid', id);

        var hid = document.createElement('input');
        hid.type = 'hidden'; hid.name = 'res_assignees[' + idx + '][]'; hid.value = id;

        var sp = document.createElement('span');
        sp.textContent = name;

        var bx = document.createElement('button');
        bx.type = 'button'; bx.className = 'mtg-chip-x'; bx.title = 'حذف مسئول'; bx.textContent = '×';

        ch.appendChild(hid); ch.appendChild(sp); ch.appendChild(bx);
        chips.appendChild(ch);
    }

    function wireResolutionItem(card) {
        var qIn  = card.querySelector('.mtg-res-q');
        var drop = card.querySelector('.mtg-res-results');
        if (qIn && drop) {
            bindLiveSearch(qIn, drop, function (id, name) {
                addAssignee(card, id, name);
                qIn.value = '';
                qIn.focus();
            });
        }
    }

    Array.prototype.forEach.call(resBox.querySelectorAll('.mtg-res-item'), wireResolutionItem);

    resBox.addEventListener('click', function (ev) {
        var t = ev.target;
        var card = t.closest ? t.closest('.mtg-res-item') : null;
        if (!card) return;
        if (t.classList.contains('mtg-up'))        { moveCard(card, -1, resBox, syncResolutions); return; }
        if (t.classList.contains('mtg-down'))      { moveCard(card, 1, resBox, syncResolutions); return; }
        if (t.classList.contains('mtg-chip-x'))    { t.closest('.mtg-chip').remove(); return; }
        if (t.classList.contains('mtg-res-newperson')) {
            if (!mqOpen) return;
            quickTarget = card;
            if (mqQ) mqQ.value = '';
            if (mqPid) mqPid.value = '0';
            mqOpen._fromRes = true;
            mqOpen.click();
            return;
        }
        if (t.classList.contains('mtg-del-res')) {
            if (resBox.querySelectorAll('.mtg-res-item').length <= 1) {
                card.querySelector('input[name="res_id[]"]').value = '0';
                card.querySelector('textarea').value = '';
                card.querySelector('input[name="res_due[]"]').value = '';
                card.querySelector('input[name="res_notes[]"]').value = '';
                card.querySelector('.mtg-chip-list').innerHTML = '';
                card.querySelector('.mtg-res-notify').checked = true;
            } else {
                card.remove();
                syncResolutions();
            }
        }
    });

    document.getElementById('mtg_add_res').addEventListener('click', function () {
        var optsHtml = <?= json_encode((function () use ($statuses) {
            $s = '';
            foreach ($statuses as $sk => $sl) $s .= '<option value="' . e($sk) . '">' . e($sl) . '</option>';
            return $s;
        })(), JSON_UNESCAPED_UNICODE) ?>;
        var card = document.createElement('div');
        card.className = 'mtg-item-card mtg-res-item';
        card.innerHTML =
            '<input type="hidden" name="res_id[]" value="0">' +
            '<div class="mtg-item-head">' +
                '<span class="mtg-num"></span>' +
                '<div class="mtg-order-btns">' +
                    '<button type="button" class="mtg-move-btn mtg-up" title="انتقال به بالا">▲</button>' +
                    '<button type="button" class="mtg-move-btn mtg-down" title="انتقال به پایین">▼</button>' +
                    '<button type="button" class="act-btn act-del del mtg-del-res" title="حذف این مصوبه">حذف</button>' +
                '</div>' +
            '</div>' +
            '<div class="mtg-ai-wrap">' +
                '<textarea name="res_text[]" rows="2" data-ai="text" placeholder="متن دقیق مصوبه..."></textarea>' +
            '</div>' +
            '<div class="mtg-res-meta">' +
                '<div class="mtg-res-assign-col">' +
                    '<label>مسئول / مسئولان پیگیری <span class="hint">(اختیاری)</span></label>' +
                    '<div class="mtg-quick-members" title="افزودن سریع از اعضای همین جلسه"></div>' +
                    '<div class="mtg-chip-list"></div>' +
                    '<div class="mtg-mini-picker">' +
                        '<div class="finder">' +
                            '<input type="text" class="mtg-res-q" autocomplete="chrome-off" placeholder="جستجوی مسئول (حداقل ۳ کاراکتر)...">' +
                            '<div class="mtg-res-results"></div>' +
                        '</div>' +
                        '<button type="button" class="light mtg-res-newperson" title="ایجاد شخص جدید در بانک اطلاعات و افزودن به این مصوبه">+ شخص</button>' +
                    '</div>' +
                '</div>' +
                '<div><label>مهلت پیگیری (شمسی) <span class="hint">(اختیاری)</span></label><input type="text" name="res_due[]" inputmode="numeric" placeholder="مثلا 1405/09/25"></div>' +
                '<div><label>وضعیت پیگیری</label><select name="res_status[]">' + optsHtml + '</select></div>' +
                '<div><label>توضیحات پیگیری <span class="hint">(اختیاری)</span></label><input type="text" name="res_notes[]" placeholder="نتیجه یا نکته پیگیری..."></div>' +
            '</div>' +
            '<div class="mtg-res-foot">' +
                '<label class="mtg-sms-chk"><input type="checkbox" class="mtg-res-notify" value="1" checked> اطلاع‌رسانی پیامکی به مسئولان (ثبت و یادآوری مهلت)</label>' +
            '</div>';
        resBox.appendChild(card);
        wireResolutionItem(card);
        syncResolutions();
        refreshQuickMembers();
        if (window.crmAiInit) window.crmAiInit(card);
        card.querySelector('textarea').focus();
    });

    syncAgendas();
    syncResolutions();
    refreshQuickMembers();
})();
</script>
