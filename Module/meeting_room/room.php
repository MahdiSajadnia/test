<?php
/**
 * اتاق جلسات هوشمند — ثبت جلسه با فرم استاندارد CRM و محیط گفتگوی گروهی به سبک تلگرام
 */
$pdo = db();
mr_ensure_seed($pdo);

$sid = (int)($_GET['id'] ?? 0);

// ایجاد جلسه جدید و انتقال مستقیم به محیط گروه برای انتخاب و دعوت افراد مرتبط
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'mr_create_session') {
    $topic  = mb_substr(trim((string)($_POST['topic'] ?? '')), 0, 250);
    $goal   = trim(str_replace("\r", '', (string)($_POST['goal'] ?? '')));
    $scopes = array_values(array_intersect(array_keys(mr_context_options()), array_map('strval', (array)($_POST['scopes'] ?? []))));
    if (!$scopes) $scopes = ['strategic_plan', 'projects', 'persons', 'donations', 'operations'];

    if ($topic !== '') {
        $pdo->prepare("INSERT INTO mr_sessions (topic, goal, context_scopes, selected_agents_json, phase, current_round, created_by) VALUES (?,?,?, '[]', 'setup', 0, ?)")
            ->execute([$topic, $goal, implode(',', $scopes), me_id()]);
        $new_id = (int)$pdo->lastInsertId();
        log_action('شروع جلسه در اتاق جلسات', log_pairs(['موضوع' => $topic]));
        header('Location: module_page.php?m=meeting_room&p=room&id=' . $new_id . '&just_started=1');
        exit;
    }
}

$session = $sid > 0 ? mr_load_session($sid) : null;
$ctx_opts = mr_context_options();
$all_agents = mr_agents(false);
$all_specialists = mr_agents(true, 'specialist');
$ai_ready = cn_assist_profile() !== '' && cn_provider_ready(cn_assist_profile());

$agent_map = [];
$agents_js = [];
foreach ($all_agents as $ag) {
    $aid = (int)$ag['id'];
    $col = mr_agent_color($aid, $ag['role_type'], $ag['code']);
    $ag['color'] = $col;
    $agent_map[$aid] = $ag;
    $agents_js[$aid] = [
        'id'        => $aid,
        'name'      => $ag['name'],
        'specialty' => (string)$ag['specialty'],
        'role'      => $ag['role_type'],
        'color'     => $col,
    ];
}

if (!$ai_ready): ?>
<p class="error">هوش مصنوعی هنوز در «تنظیمات ← اتصال‌دهنده ← هوش مصنوعی» فعال نشده است.</p>
<?php endif; ?>

<?php if (!$session): ?>
    <div class="head">
        <h2><?= $sid > 0 ? 'جلسه پیدا نشد' : 'افزودن جلسه جدید' ?></h2>
        <a class="light" style="width:auto" href="module_page.php?m=meeting_room&p=list">لیست جلسات</a>
    </div>

    <?php if ($sid > 0): ?>
        <p class="error">جلسه درخواستی وجود ندارد یا حذف شده است.</p>
    <?php endif; ?>

    <div class="card">
        <form method="post" class="stack">
            <input type="hidden" name="action" value="mr_create_session">
            <div>
                <label>عنوان جلسه <span class="req">*</span></label>
                <input type="text" name="topic" required maxlength="250" placeholder="مثلاً: برنامه‌ریزی پویش تجهیز بخش دیالیز و راهکار جذب خیرین">
            </div>
            <div>
                <label>نکات جلسه (بودجه، مهلت، محدودیت‌ها و توضیحات)</label>
                <textarea name="goal" rows="4" placeholder="بودجه در دسترس، بازه زمانی اجرا، محدودیت‌های اجرایی یا نکاتی که ایجنت‌ها باید رعایت کنند..."></textarea>
            </div>
            <details>
                <summary style="cursor:pointer;font-size:13px;color:var(--c-primary-dark);font-weight:600">بخش‌های در دسترس ایجنت‌ها از اطلاعات سامانه (اختیاری)</summary>
                <div class="tg-chip-grid" style="margin-top:10px">
                    <?php foreach ($ctx_opts as $ck => $cl): ?>
                        <label class="tg-chip on"><input type="checkbox" name="scopes[]" value="<?= e($ck) ?>" checked onchange="this.closest('.tg-chip').classList.toggle('on',this.checked)"> <?= e($cl) ?></label>
                    <?php endforeach; ?>
                </div>
            </details>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <button class="btn" style="width:auto;padding:10px 24px">شروع جلسه ←</button>
                <a class="light" style="width:auto" href="module_page.php?m=meeting_room&p=list">انصراف</a>
            </div>
        </form>
    </div>

<?php else:
    $sel_ids = $session['selected_agent_ids'];
    $need_auto_invite = ($session['phase'] === 'setup' && empty($sel_ids) && (int)$session['current_round'] === 0);
    if (!$sel_ids && !$need_auto_invite) {
        $sel_ids = mr_preselect_agents($session['topic'], (string)$session['goal']);
    }
    $wm = $session['working_memory'];
    $cur_round = (int)$session['current_round'];
    $is_concluded = ($session['phase'] === 'concluded');
    $just_started = !empty($_GET['just_started']) || $need_auto_invite;
    $scopes = array_filter(array_map('trim', explode(',', (string)$session['context_scopes'])));
    $crm_snapshot = mr_build_crm_context($scopes);
    $topic_ch = mb_substr(trim((string)$session['topic']), 0, 1) ?: 'ج';
?>
<div class="tg-shell">
    <!-- هدر چسبان بالای گروه تلگرامی -->
    <header class="tg-top">
        <div class="tg-top-info">
            <span class="tg-av tg-group-av"><?= e($topic_ch) ?></span>
            <div style="min-width:0;flex:1">
                <b class="tg-top-title"><?= e($session['topic']) ?></b>
                <div class="tg-top-meta">
                    <span id="mr_cnt_badge"><?= count($sel_ids) ? (count($sel_ids) . ' متخصص حاضر') : 'در حال انتخاب اعضا' ?></span>
                    <span>•</span>
                    <span id="mr_round_badge"><?= $is_concluded ? 'جمع‌بندی‌شده' : ($cur_round > 0 ? 'دور ' . $cur_round : 'آماده‌سازی گروه') ?></span>
                </div>
            </div>
        </div>
        <div class="tg-top-actions">
            <button type="button" id="mr_round_btn" class="btn" onclick="mrTriggerRound()" <?= ($cur_round === 0 && $just_started) ? 'style="display:none"' : '' ?>>
                <?= $cur_round === 0 ? 'شروع دور اول' : ($is_concluded ? ('ادامه گفتگو (دور ' . ($cur_round + 1) . ')') : ('دور بعدی (دور ' . ($cur_round + 1) . ')')) ?>
            </button>
            <button type="button" id="mr_stop_btn" class="light tg-btn-stop" disabled onclick="mrStopRound()">توقف</button>
            <button type="button" id="mr_conclude_btn" class="btn tg-btn-ok" style="<?= $cur_round > 0 ? '' : 'display:none' ?>" onclick="mrConcludeSession()"><?= $is_concluded ? 'جمع‌بندی مجدد' : 'جمع‌بندی و مصوبات' ?></button>
            <button type="button" class="light" onclick="document.getElementById('mr_dlg_agents').showModal()">اعضای گروه</button>
            <button type="button" class="light" onclick="document.getElementById('mr_dlg_memory').showModal()">حافظه ۳ لایه</button>
            <a class="light" href="module_page.php?m=meeting_room&p=list">لیست جلسات</a>
        </div>
    </header>

    <!-- نوار سنجاق‌شده حافظه ۳ لایه مخصوص مدیر (خاموش و در پس‌زمینه) -->
    <div class="tg-pin" id="mr_pin_bar" style="<?= !empty($wm['summary']) ? '' : 'display:none' ?>" onclick="document.getElementById('mr_dlg_memory').showModal()">
        <div class="tg-pin-txt">
            <b>حافظه ۳ لایه مدیر:</b>
            <span class="muted" id="mr_pin_txt"><?= e((string)($wm['summary'] ?? '')) ?></span>
        </div>
        <span class="mr-pill">مشاهده</span>
    </div>

    <!-- جریان گفتگوی گروه تلگرام -->
    <div class="tg-stream" id="tg_stream">
        <div class="tg-divider">امروز • آغاز نشست تخصصی</div>

        <?php if (trim((string)$session['goal']) !== ''): ?>
            <div class="tg-sys">نکات و محدودیت‌های مدیر ثبت شد</div>
            <div class="tg-row out">
                <div class="tg-bubble tg-goal-bubble">
                    <div class="tg-bhead">
                        <span class="tg-bname">دستور کار و نکات مدیر</span>
                        <span class="tg-bsub">پین‌شده</span>
                    </div>
                    <div class="tg-body"><?= mr_format_message_html($session['goal']) ?></div>
                    <div class="tg-bfoot"><span></span><span>دستور کار</span></div>
                </div>
            </div>
        <?php endif; ?>

        <?php
        $last_round = -1;
        foreach ($session['messages'] as $m):
            // مدیر حافظه سه‌لایه در سایه کار می‌کند و هرگز در چت گروه پیام نمی‌دهد
            if (($m['speaker_role'] ?? '') === 'memory' || ($m['phase'] ?? '') === 'memory_sync') continue;
            $rno = (int)$m['round_no'];
            if ($rno !== $last_round):
                $last_round = $rno;
                if ($rno > 0):
                    $dlabel = $rno === 1 ? 'دور اول — نظرات مستقل و بدون سوگیری' : ('دور ' . $rno . ' — هم‌فکری و جمع‌بندی متقابل');
        ?>
            <div class="tg-divider" data-round-div="<?= $rno ?>"><?= e($dlabel) ?></div>
        <?php
                endif;
            endif;
            $aid = (int)$m['agent_id'];
            $ag = $aid > 0 && isset($agent_map[$aid]) ? $agent_map[$aid] : null;
            $role = (string)$m['speaker_role'];
            $is_out = ($role === 'manager');
            $color = $ag ? $ag['color'] : mr_agent_color($aid, $role, '');
            $ch = mb_substr(trim((string)$m['speaker_name']), 0, 1) ?: '؟';
            $sub = '';
            if ($role === 'moderator') $sub = 'راهبر جلسه';
            elseif ($role === 'memory') $sub = 'حافظه ۳ لایه';
            elseif ($role === 'manager') $sub = 'مدیر جلسه';
            elseif ($ag) $sub = mb_strimwidth((string)$ag['specialty'], 0, 44, '…', 'UTF-8');
        ?>
            <div class="tg-row <?= $is_out ? 'out' : 'in' ?>">
                <?php if (!$is_out): ?>
                    <span class="tg-av" style="background:<?= e($color) ?>"><?= e($ch) ?></span>
                <?php endif; ?>
                <div class="tg-bubble">
                    <div class="tg-bhead">
                        <span class="tg-bname" style="<?= $is_out ? '' : ('color:' . e($color)) ?>"><?= e($m['speaker_name']) ?></span>
                        <?php if ($sub !== ''): ?><span class="tg-bsub"><?= e($sub) ?></span><?php endif; ?>
                    </div>
                    <div class="tg-body"><?= mr_format_message_html($m['content']) ?></div>
                    <div class="tg-bfoot">
                        <span><?= (int)$m['is_isolated'] === 1 ? '<span class="tg-iso-tag">نظر مستقل</span>' : '' ?></span>
                        <span><?= e(substr((string)$m['created_at'], 11, 5)) ?></span>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>

        <?php if ($cur_round === 0 && !$is_concluded): ?>
            <!-- پیام وضعیت زنده هنگام انتخاب افراد مرتبط -->
            <div class="tg-sys tg-sys-wait" id="mr_inviting_banner" style="<?= $need_auto_invite ? '' : 'display:none' ?>">
                <span class="tg-pulse"></span>
                <span>مدیر در حال افزودن افراد مرتبط به جلسه است...</span>
            </div>

            <!-- کارت لیست افراد دعوت‌شده به گروه پیش از تایید و شروع -->
            <div class="tg-invite-card" id="mr_invite_card" style="<?= $need_auto_invite ? 'display:none' : '' ?>">
                <div class="tg-invite-head">
                    <div>
                        <b>افراد مرتبط دعوت‌شده به جلسه</b>
                        <div class="muted" style="font-size:12px">متخصصان زیر متناسب با موضوع انتخاب شده‌اند؛ می‌توانید ترکیب را تغییر داده و سپس جلسه را شروع کنید.</div>
                    </div>
                    <span class="mr-pill" id="mr_invite_cnt"><?= count($sel_ids) ?> نفر آماده حضور</span>
                </div>

                <div class="tg-invite-list" id="mr_invited_list">
                    <?php foreach ($all_specialists as $sp):
                        $sid_ag = (int)$sp['id'];
                        if (!in_array($sid_ag, $sel_ids, true)) continue;
                        $col = $agent_map[$sid_ag]['color'] ?? mr_agent_color($sid_ag, 'specialist', $sp['code']);
                        $sch = mb_substr(trim((string)$sp['name']), 0, 1) ?: 'م';
                    ?>
                    <label class="tg-invite-item on" data-inv-id="<?= $sid_ag ?>">
                        <input type="checkbox" class="mr-inv-chk" value="<?= $sid_ag ?>" checked onchange="mrToggleInvited(this)">
                        <span class="tg-av" style="width:34px;height:34px;font-size:12.5px;background:<?= e($col) ?>"><?= e($sch) ?></span>
                        <div style="min-width:0;flex:1">
                            <div style="font-weight:700;font-size:13px;color:<?= e($col) ?>"><?= e($sp['name']) ?></div>
                            <div class="muted" style="font-size:11.5px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= e($sp['specialty']) ?></div>
                        </div>
                    </label>
                    <?php endforeach; ?>
                </div>

                <details class="tg-more-specs">
                    <summary>افزودن یا حذف سایر متخصصان (<?= count($all_specialists) ?> نفر)</summary>
                    <div class="tg-chip-grid" style="margin-top:8px;max-height:190px;overflow-y:auto">
                        <?php foreach ($all_specialists as $sp):
                            $sid_ag = (int)$sp['id'];
                            $on = in_array($sid_ag, $sel_ids, true);
                            $col = $agent_map[$sid_ag]['color'] ?? mr_agent_color($sid_ag, 'specialist', $sp['code']);
                        ?>
                        <label class="tg-chip <?= $on ? 'on' : '' ?>" data-aid="<?= $sid_ag ?>" title="<?= e($sp['specialty']) ?>">
                            <input type="checkbox" class="mr-ag-chk" value="<?= $sid_ag ?>" <?= $on ? 'checked' : '' ?> onchange="mrSyncChips(this)">
                            <span class="tg-dot" style="background:<?= e($col) ?>"></span>
                            <span><?= e($sp['name']) ?></span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </details>

                <div class="tg-invite-foot">
                    <button type="button" class="btn" id="mr_confirm_btn" onclick="mrConfirmAndStart()">تایید افراد و شروع جلسه ←</button>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($session['resolutions']): ?>
            <div class="tg-divider">مصوبات نهایی جلسه</div>
            <div class="tg-res-card">
                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:8px">
                    <b style="color:var(--c-ok)">لیست مصوبات اجرایی</b>
                </div>
                <ol style="margin:0;padding-right:18px;line-height:1.85;font-size:13px">
                    <?php foreach ($session['resolutions'] as $rs): ?>
                        <li>
                            <b><?= e($rs['title']) ?></b>
                            <?php if ($rs['owner_role'] || $rs['due_hint']): ?>
                                <span class="muted"> (<?= e($rs['owner_role']) ?><?= $rs['due_hint'] ? ' • ' . e($rs['due_hint']) : '' ?>)</span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ol>
            </div>
        <?php endif; ?>

        <!-- حباب زنده «در حال نوشتن...» حین اجرای موازی -->
        <div id="tg_typing" class="tg-row in" style="display:none">
            <span class="tg-av" style="background:var(--c-primary)">…</span>
            <div class="tg-bubble tg-typing-bubble">
                <div class="tg-bhead"><b id="tg_typing_who" class="tg-bname" style="color:var(--c-primary-dark)">در حال ارسال هم‌زمان...</b></div>
                <div id="tg_typing_msg" class="muted" style="font-size:12.5px">لطفاً صبر کنید</div>
            </div>
        </div>
    </div>

    <!-- فوتر چسبان باکس ارسال پیام مدیر -->
    <form class="tg-comp" onsubmit="mrSendMessage(event)">
        <input type="text" id="mr_mgr_note" placeholder="پیام، نکته یا دستور مدیر را بنویسید و Enter بزنید...">
        <button type="submit" class="btn tg-send">ارسال</button>
    </form>
</div>

<!-- پاپ‌آپ اعضای گروه -->
<dialog id="mr_dlg_agents" class="tg-dlg">
    <div class="tg-dlg-head">
        <h3 style="margin:0">اعضای متخصص حاضر در جلسه</h3>
        <button type="button" class="light" style="width:auto;padding:4px 10px" onclick="this.closest('dialog').close()">بستن</button>
    </div>
    <p class="muted" style="font-size:12.5px;margin-top:0">ایجنت‌های انتخاب‌شده در هر دور به صورت هم‌زمان نظر خود را ارائه می‌دهند.</p>
    <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px">
        <button type="button" class="light" style="width:auto;padding:5px 10px;font-size:12px" onclick="mrRunOpening(this)">انتخاب هوشمند</button>
        <button type="button" class="light" style="width:auto;padding:5px 10px;font-size:12px" onclick="mrSelectAll(true)">انتخاب همه</button>
        <button type="button" class="light" style="width:auto;padding:5px 10px;font-size:12px" onclick="mrSelectAll(false)">لغو همه</button>
    </div>
    <div class="tg-chip-grid" style="max-height:320px;overflow-y:auto">
        <?php foreach ($all_specialists as $sp):
            $sid_ag = (int)$sp['id'];
            $on = in_array($sid_ag, $sel_ids, true);
            $col = $agent_map[$sid_ag]['color'] ?? mr_agent_color($sid_ag, 'specialist', $sp['code']);
        ?>
        <label class="tg-chip <?= $on ? 'on' : '' ?>" data-aid="<?= $sid_ag ?>" title="<?= e($sp['specialty']) ?>">
            <input type="checkbox" class="mr-ag-chk" value="<?= $sid_ag ?>" <?= $on ? 'checked' : '' ?> onchange="mrSyncChips(this)">
            <span class="tg-dot" style="background:<?= e($col) ?>"></span>
            <span><?= e($sp['name']) ?></span>
        </label>
        <?php endforeach; ?>
    </div>
    <div style="margin-top:12px;display:flex;gap:8px;justify-content:flex-end">
        <button type="button" class="btn" style="width:auto" onclick="mrSaveAgents().then(function(ok){if(ok)document.getElementById('mr_dlg_agents').close();})">ذخیره اعضا</button>
    </div>
</dialog>

<!-- پاپ‌آپ حافظه ۳ لایه مدیر و داده‌های سامانه -->
<dialog id="mr_dlg_memory" class="tg-dlg">
    <div class="tg-dlg-head">
        <h3 style="margin:0">حافظه ۳ لایه مدیر و داده‌های سامانه</h3>
        <button type="button" class="light" style="width:auto;padding:4px 10px" onclick="this.closest('dialog').close()">بستن</button>
    </div>
    <div id="mr_dlg_memory_body">
    <?php if (!empty($wm)): ?>
        <div class="card" style="margin-bottom:10px">
            <h4 style="margin:0 0 6px">خلاصه حافظه کاری جلسه (لایه ۱)</h4>
            <?php if (!empty($wm['summary'])): ?><p style="margin:0 0 6px;line-height:1.8"><?= mr_format_message_html($wm['summary']) ?></p><?php endif; ?>
            <?php if (!empty($wm['consensus_areas'])): ?><div><b>اشتراکات:</b> <?= e(implode('؛ ', (array)$wm['consensus_areas'])) ?></div><?php endif; ?>
            <?php if (!empty($wm['tensions_and_risks'])): ?><div><b>تضادها/ریسک‌ها:</b> <?= e(implode('؛ ', (array)$wm['tensions_and_risks'])) ?></div><?php endif; ?>
            <?php if (!empty($wm['open_questions'])): ?><div><b>پرسش‌های باز:</b> <?= e(implode('؛ ', (array)$wm['open_questions'])) ?></div><?php endif; ?>
        </div>
    <?php else: ?>
        <p class="muted" style="font-size:13px">این حافظه به صورت پنهان در پس‌زمینه عمل می‌کند و پس از پایان دور اول به‌طور خودکار برای شما به‌روزرسانی می‌شود.</p>
    <?php endif; ?>
    </div>
    <details>
        <summary style="cursor:pointer;font-weight:700">داده‌های زنده سامانه در دسترس این جلسه</summary>
        <pre style="white-space:pre-wrap;font-family:inherit;font-size:12px;line-height:1.7;max-height:280px;overflow:auto"><?= e($crm_snapshot) ?></pre>
    </details>
</dialog>

<script>
(function () {
    var SID = <?= (int)$session['id'] ?>;
    var CUR_ROUND = <?= $cur_round ?>;
    var NEED_AUTO_INVITE = <?= $need_auto_invite ? 'true' : 'false' ?>;
    var AI_READY = <?= $ai_ready ? 'true' : 'false' ?>;
    var AGENTS_META = <?= json_encode($agents_js, JSON_UNESCAPED_UNICODE) ?>;
    var PRESELECT_FALLBACK = <?= json_encode(mr_preselect_agents($session['topic'], (string)$session['goal'])) ?>;
    var ROLE_COLORS = {
        manager: <?= json_encode(mr_agent_color(0, 'manager', '')) ?>,
        moderator: <?= json_encode(mr_agent_color(0, 'moderator', '')) ?>,
        memory: <?= json_encode(mr_agent_color(0, 'memory', '')) ?>
    };

    var stream = document.getElementById('tg_stream');
    var roundBtn = document.getElementById('mr_round_btn');
    var stopBtn = document.getElementById('mr_stop_btn');
    var concludeBtn = document.getElementById('mr_conclude_btn');
    var roundCtrl = null;
    var running = false;

    if (stream) stream.scrollTop = stream.scrollHeight;

    function el(tag, cls, txt) {
        var n = document.createElement(tag);
        if (cls) n.className = cls;
        if (txt !== undefined && txt !== null) n.textContent = txt;
        return n;
    }

    // رندر ایمن متن با حذف کامل علائم ** و # و تبدیل امن به بخش‌های برجسته (بدون آسیب‌پذیری XSS)
    function renderCleanBody(container, rawText) {
        container.textContent = '';
        var s = String(rawText || '').replace(/\r\n?/g, '\n').replace(/^#{1,6}\s*/gm, '');
        var lines = s.split('\n');
        for (var i = 0; i < lines.length; i++) {
            if (i > 0) container.appendChild(document.createElement('br'));
            var ln = lines[i];
            if (/^\[[^\]\n]{2,70}\]$/.test(ln.trim())) {
                container.appendChild(el('strong', 'mr-sec', ln.trim()));
                continue;
            }
            var parts = ln.split(/\*\*([^*\n]+)\*\*/g);
            for (var j = 0; j < parts.length; j++) {
                var seg = parts[j].replace(/\*\*/g, '');
                if (!seg) continue;
                if (j % 2 === 1) container.appendChild(el('strong', 'mr-b', seg));
                else container.appendChild(document.createTextNode(seg));
            }
        }
    }

    function api(payload) {
        payload.session_id = SID;
        return fetch('api/meeting_room.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        }).then(function (r) { return r.json(); });
    }

    function setBusy(on) {
        running = !!on;
        if (roundBtn) roundBtn.disabled = !!on;
        if (concludeBtn) concludeBtn.disabled = !!on;
        if (stopBtn) stopBtn.disabled = !on;
    }

    function setTyping(who, msg) {
        var box = document.getElementById('tg_typing');
        if (!box) return;
        if (!who) { box.style.display = 'none'; return; }
        document.getElementById('tg_typing_who').textContent = who;
        document.getElementById('tg_typing_msg').textContent = msg || 'در حال دریافت پاسخ‌ها...';
        box.style.display = 'flex';
        if (stream) stream.scrollTop = stream.scrollHeight;
    }

    function addDivider(rno) {
        if (stream.querySelector('[data-round-div="' + rno + '"]')) return;
        var label = rno === 1 ? 'دور اول — نظرات مستقل و بدون سوگیری' : ('دور ' + rno + ' — هم‌فکری و جمع‌بندی متقابل');
        var d = el('div', 'tg-divider', label);
        d.setAttribute('data-round-div', String(rno));
        stream.insertBefore(d, document.getElementById('tg_typing'));
    }

    function addSysNotice(txt) {
        var d = el('div', 'tg-sys', txt);
        stream.insertBefore(d, document.getElementById('tg_typing'));
        stream.scrollTop = stream.scrollHeight;
    }

    function appendBubble(opts) {
        var role = opts.role || 'specialist';
        var name = opts.speaker || 'متخصص';
        var text = opts.content || '';
        var sub = opts.specialty || (role === 'moderator' ? 'راهبر جلسه' : (role === 'memory' ? 'حافظه ۳ لایه' : (role === 'manager' ? 'مدیر جلسه' : '')));
        var color = opts.color || (opts.agent_id && AGENTS_META[opts.agent_id] ? AGENTS_META[opts.agent_id].color : ROLE_COLORS[role]) || '#0284c7';
        var isOut = (role === 'manager');

        var row = el('div', 'tg-row ' + (isOut ? 'out' : 'in'));
        if (!isOut) {
            var av = el('span', 'tg-av', Array.from(name.trim())[0] || '؟');
            av.style.background = color;
            row.appendChild(av);
        }
        var bub = el('div', 'tg-bubble');
        var bhead = el('div', 'tg-bhead');
        var bname = el('span', 'tg-bname', name);
        if (!isOut) bname.style.color = color;
        bhead.appendChild(bname);
        if (sub) bhead.appendChild(el('span', 'tg-bsub', sub));
        bub.appendChild(bhead);

        var body = el('div', 'tg-body');
        renderCleanBody(body, text);
        bub.appendChild(body);

        var foot = el('div', 'tg-bfoot');
        var leftSpan = el('span');
        if (opts.is_isolated) leftSpan.appendChild(el('span', 'tg-iso-tag', 'نظر مستقل'));
        foot.appendChild(leftSpan);
        foot.appendChild(el('span', '', 'اکنون'));
        bub.appendChild(foot);
        row.appendChild(bub);

        stream.insertBefore(row, document.getElementById('tg_typing'));
        stream.scrollTop = stream.scrollHeight;
    }

    function selectedIds() {
        var seen = {}, ids = [];
        document.querySelectorAll('.mr-ag-chk:checked').forEach(function (c) {
            var v = parseInt(c.value, 10);
            if (!seen[v]) { seen[v] = true; ids.push(v); }
        });
        return ids;
    }

    function updateCounts(roundNo) {
        var cnt = selectedIds().length;
        var cb = document.getElementById('mr_cnt_badge');
        if (cb) cb.textContent = cnt ? (cnt + ' متخصص حاضر') : 'در حال انتخاب اعضا';
        var ic = document.getElementById('mr_invite_cnt');
        if (ic) ic.textContent = cnt + ' نفر آماده حضور';
        var rb = document.getElementById('mr_round_badge');
        if (rb && roundNo > 0) rb.textContent = 'دور ' + roundNo;
        if (roundBtn && roundNo > 0) {
            roundBtn.style.display = '';
            roundBtn.textContent = 'دور بعدی (دور ' + (roundNo + 1) + ')';
        }
        if (concludeBtn && roundNo > 0) {
            concludeBtn.style.display = '';
            concludeBtn.textContent = 'جمع‌بندی و مصوبات';
        }
    }

    // بازسازی لیست کارت دعوت‌شده‌ها متناسب با چک‌باکس‌های فعلی
    function rebuildInvitedCards() {
        var box = document.getElementById('mr_invited_list');
        if (!box) return;
        box.textContent = '';
        var ids = selectedIds();
        ids.forEach(function (aid) {
            var ag = AGENTS_META[aid];
            if (!ag) return;
            var lb = el('label', 'tg-invite-item on');
            lb.setAttribute('data-inv-id', String(aid));
            var chk = el('input');
            chk.type = 'checkbox';
            chk.className = 'mr-inv-chk';
            chk.value = String(aid);
            chk.checked = true;
            chk.onchange = function () { mrToggleInvited(chk); };
            lb.appendChild(chk);

            var av = el('span', 'tg-av', Array.from(ag.name.trim())[0] || 'م');
            av.style.width = '34px';
            av.style.height = '34px';
            av.style.fontSize = '12.5px';
            av.style.background = ag.color;
            lb.appendChild(av);

            var info = el('div');
            info.style.minWidth = '0';
            info.style.flex = '1';
            var nm = el('div', '', ag.name);
            nm.style.fontWeight = '700';
            nm.style.fontSize = '13px';
            nm.style.color = ag.color;
            var sp = el('div', 'muted', ag.specialty);
            sp.style.fontSize = '11.5px';
            sp.style.whiteSpace = 'nowrap';
            sp.style.overflow = 'hidden';
            sp.style.textOverflow = 'ellipsis';
            info.appendChild(nm);
            info.appendChild(sp);
            lb.appendChild(info);
            box.appendChild(lb);
        });
        updateCounts(0);
    }

    function applySelectedIds(ids) {
        var set = {};
        (ids || []).forEach(function (x) { set[parseInt(x, 10)] = true; });
        document.querySelectorAll('.mr-ag-chk').forEach(function (c) {
            var on = !!set[parseInt(c.value, 10)];
            c.checked = on;
            c.closest('.tg-chip').classList.toggle('on', on);
        });
        rebuildInvitedCards();
    }

    window.mrToggleInvited = function (inp) {
        var val = inp.value, on = inp.checked;
        document.querySelectorAll('.mr-ag-chk[value="' + val + '"]').forEach(function (c) {
            c.checked = on;
            c.closest('.tg-chip').classList.toggle('on', on);
        });
        inp.closest('.tg-invite-item').classList.toggle('on', on);
        updateCounts(0);
    };

    window.mrSyncChips = function (inp) {
        var val = inp.value, on = inp.checked;
        document.querySelectorAll('.mr-ag-chk[value="' + val + '"]').forEach(function (c) {
            c.checked = on;
            c.closest('.tg-chip').classList.toggle('on', on);
        });
        rebuildInvitedCards();
    };

    window.mrSelectAll = function (on) {
        document.querySelectorAll('.mr-ag-chk').forEach(function (c) {
            c.checked = !!on;
            c.closest('.tg-chip').classList.toggle('on', !!on);
        });
        rebuildInvitedCards();
    };

    window.mrSaveAgents = function () {
        var ids = selectedIds();
        if (!ids.length) { alert('حداقل یک متخصص را انتخاب کنید.'); return Promise.resolve(false); }
        return api({ action: 'save_selected_agents', agent_ids: ids }).then(function (r) {
            if (!r.ok) { alert(r.error || 'خطا در ذخیره اعضا'); return false; }
            updateCounts(CUR_ROUND);
            return true;
        });
    };

    window.mrRunOpening = function (btn) {
        if (!AI_READY) {
            applySelectedIds(PRESELECT_FALLBACK);
            return Promise.resolve();
        }
        var oldTxt = btn ? btn.textContent : '';
        if (btn) { btn.disabled = true; btn.textContent = 'در حال انتخاب...'; }
        return api({ action: 'run_opening' }).then(function (res) {
            var sug = (res && res.ok && res.suggested_agent_ids && res.suggested_agent_ids.length)
                ? res.suggested_agent_ids : PRESELECT_FALLBACK;
            applySelectedIds(sug);
            if (res && res.brief) {
                appendBubble({ speaker: 'دبیر و راهبر جلسه', role: 'moderator', content: res.brief, color: ROLE_COLORS.moderator });
            }
        }).catch(function () {
            applySelectedIds(PRESELECT_FALLBACK);
        }).finally(function () {
            if (btn) { btn.disabled = false; btn.textContent = oldTxt; }
        });
    };

    window.mrConfirmAndStart = function () {
        var ids = selectedIds();
        if (!ids.length) { alert('حداقل یک متخصص را تایید کنید.'); return; }
        var card = document.getElementById('mr_invite_card');
        if (card) card.style.display = 'none';
        if (roundBtn) roundBtn.style.display = '';
        addSysNotice('مدیر ' + ids.length + ' متخصص را تایید کرد — دور اول آغاز شد');
        runRoundParallel(1);
    };

    async function runRoundParallel(roundNo) {
        if (!AI_READY) { alert('ابتدا در تنظیمات، هوش مصنوعی را فعال کنید.'); return; }
        if (running) return;
        var ids = selectedIds();
        if (!ids.length) { alert('حداقل یک متخصص را از «اعضای گروه» انتخاب کنید.'); return; }

        var card = document.getElementById('mr_invite_card');
        if (card) card.style.display = 'none';

        addDivider(roundNo);
        setBusy(true);
        setTyping('دریافت هم‌زمان نظرات ' + ids.length + ' متخصص', 'در حال دریافت پاسخ‌ها (۰ از ' + ids.length + ')...');

        roundCtrl = new AbortController();
        var gotAny = false;
        try {
            var resp = await fetch('api/meeting_room.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'run_round_stream', session_id: SID, agent_ids: ids, round_no: roundNo }),
                signal: roundCtrl.signal
            });

            if (!resp.body || !resp.body.getReader) {
                var done = 0;
                await mrSaveAgents();
                await Promise.all(ids.map(function (aid) {
                    return api({ action: 'run_agent_turn', agent_id: aid, round_no: roundNo }).then(function (r) {
                        done++;
                        setTyping('در حال دریافت هم‌زمان', done + ' از ' + ids.length + ' متخصص پاسخ دادند...');
                        if (r.ok) { gotAny = true; appendBubble(r); }
                    });
                }));
                var mr = await api({ action: 'run_memory_sync', round_no: roundNo });
                if (mr && mr.ok) updateManagerMemoryUI(mr.working_memory, mr.summary);
            } else {
                var reader = resp.body.getReader();
                var dec = new TextDecoder('utf-8');
                var buf = '';
                while (true) {
                    var part = await reader.read();
                    if (part.done) break;
                    buf += dec.decode(part.value, { stream: true });
                    var lines = buf.split('\n');
                    buf = lines.pop();
                    for (var i = 0; i < lines.length; i++) {
                        var ln = lines[i].trim();
                        if (!ln) continue;
                        var ev = null;
                        try { ev = JSON.parse(ln); } catch (e) { continue; }
                        if (ev.type === 'agent') {
                            if (ev.ok) {
                                gotAny = true;
                                appendBubble(ev);
                            } else {
                                appendBubble({ speaker: ev.speaker || 'سیستم', role: 'moderator', content: 'خطا در پاسخ‌گویی: ' + (ev.error || 'خطای مدل') });
                            }
                            setTyping('در حال دریافت هم‌زمان', (ev.done || 0) + ' از ' + (ev.total || ids.length) + ' متخصص پاسخ دادند...');
                        } else if (ev.type === 'status') {
                            setTyping(ev.speaker || 'در حال پردازش', ev.message || '...');
                        } else if (ev.type === 'memory_sync') {
                            updateManagerMemoryUI(ev.working_memory, ev.summary);
                        } else if (ev.type === 'error') {
                            alert(ev.error || 'خطا');
                        }
                    }
                }
            }

            if (gotAny) {
                CUR_ROUND = roundNo;
                updateCounts(CUR_ROUND);
            }
        } catch (err) {
            if (err && err.name === 'AbortError') {
                addSysNotice('اجرای دور توسط مدیر متوقف شد');
            } else {
                alert('خطا در ارتباط با سرور');
            }
        } finally {
            setBusy(false);
            setTyping(null);
            roundCtrl = null;
        }
    }

    function updateManagerMemoryUI(wm, summaryFallback) {
        var sum = (wm && wm.summary) ? wm.summary : (summaryFallback || '');
        var pt = document.getElementById('mr_pin_txt');
        var pb = document.getElementById('mr_pin_bar');
        if (pt && pb && sum) {
            pt.textContent = String(sum).replace(/\*\*/g, '').slice(0, 140);
            pb.style.display = 'flex';
        }
        var dlgBody = document.getElementById('mr_dlg_memory_body');
        if (!dlgBody || !wm) return;
        dlgBody.textContent = '';
        var card = el('div', 'card');
        card.style.marginBottom = '10px';
        var h4 = el('h4', '', 'خلاصه حافظه کاری جلسه (لایه ۱)');
        h4.style.margin = '0 0 6px';
        card.appendChild(h4);
        if (sum) {
            var p = el('p');
            p.style.margin = '0 0 6px';
            p.style.lineHeight = '1.8';
            renderCleanBody(p, sum);
            card.appendChild(p);
        }
        function addListRow(label, items) {
            if (!Array.isArray(items) || !items.length) return;
            var d = el('div');
            d.appendChild(el('b', '', label + ': '));
            d.appendChild(document.createTextNode(items.join('؛ ')));
            card.appendChild(d);
        }
        addListRow('اشتراکات', wm.consensus_areas);
        addListRow('تضادها/ریسک‌ها', wm.tensions_and_risks);
        addListRow('پرسش‌های باز', wm.open_questions);
        dlgBody.appendChild(card);
    }

    window.mrTriggerRound = function () {
        var nextRound = CUR_ROUND === 0 ? 1 : CUR_ROUND + 1;
        runRoundParallel(nextRound);
    };

    window.mrStopRound = function () {
        if (roundCtrl) roundCtrl.abort();
    };

    window.mrConcludeSession = async function () {
        if (!AI_READY || running) return;
        setBusy(true);
        setTyping('دبیر و راهبر علمی جلسه', 'در حال تدوین جمع‌بندی نهایی و استخراج مصوبات...');
        try {
            var res = await api({ action: 'run_moderator_synthesis', stage: 'conclude' });
            setTyping(null);
            setBusy(false);
            if (!res.ok) { alert(res.error || 'خطا'); return; }
            location.replace('module_page.php?m=meeting_room&p=room&id=' + SID);
        } catch (e) {
            setTyping(null);
            setBusy(false);
            alert('خطای شبکه در جمع‌بندی');
        }
    };

    window.mrSendMessage = function (ev) {
        ev.preventDefault();
        var inp = document.getElementById('mr_mgr_note');
        var txt = inp.value.trim();
        if (!txt) return;
        inp.value = '';
        appendBubble({ speaker: 'شما (مدیر)', role: 'manager', content: txt, color: ROLE_COLORS.manager });
        api({ action: 'post_manager_note', note: txt }).then(function (r) {
            if (!r.ok) alert(r.error || 'خطا در ثبت پیام');
        });
    };

    // اجرای فوری دعوت و انتخاب افراد مرتبط بلافاصله پس از ایجاد جلسه
    if (NEED_AUTO_INVITE && CUR_ROUND === 0) {
        var invWait = document.getElementById('mr_inviting_banner');
        var invCard = document.getElementById('mr_invite_card');
        mrRunOpening().then(function () {
            if (invWait) invWait.style.display = 'none';
            if (invCard) invCard.style.display = '';
            if (stream) stream.scrollTop = stream.scrollHeight;
        });
    }
})();
</script>
<?php endif; ?>
