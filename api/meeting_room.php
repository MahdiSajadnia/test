<?php
/**
 * نقطه پایانی AJAX اتاق جلسات هوشمند — api/meeting_room.php
 * هر مرحله (دعوت، نظر یک ایجنت، همگام‌سازی حافظه ۳ لایه، راهبری، اختتام) را مستقل اجرا می‌کند تا هرگز تایم‌اوت HTTP رخ ندهد.
 */
require_once __DIR__ . '/../inc/core/functions.php';
require_login();
header('Content-Type: application/json; charset=utf-8');

if (!isset(modules()['meeting_room'])) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'ماژول اتاق جلسات فعال نیست.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'فقط درخواست POST مجاز است.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$raw = (string)file_get_contents('php://input');
$in  = json_decode($raw, true);
if (!is_array($in)) $in = $_POST;

$action     = (string)($in['action'] ?? '');
$session_id = (int)($in['session_id'] ?? 0);

// آزاد کردن قفل سشن PHP پیش از فراخوانی‌های طولانی مدل هوش مصنوعی
session_write_close();
@set_time_limit(180);

$out = ['ok' => false, 'error' => 'عملیات ناشناخته است.'];
$pdo = db();

if ($action === 'run_opening') {
    $out = mr_run_moderator_synthesis($session_id, 'opening');
} elseif ($action === 'save_selected_agents') {
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)($in['agent_ids'] ?? [])))));
    if (!$ids) {
        $out = ['ok' => false, 'error' => 'حداقل یک ایجنت متخصص را انتخاب کنید.'];
    } else {
        $pdo->prepare("UPDATE mr_sessions SET selected_agents_json=?, phase=IF(phase='setup','ready',phase) WHERE id=?")
            ->execute([json_encode($ids), $session_id]);
        $out = ['ok' => true, 'agent_ids' => $ids];
    }
} elseif ($action === 'run_agent_turn') {
    $agent_id = (int)($in['agent_id'] ?? 0);
    $round_no = max(1, (int)($in['round_no'] ?? 1));
    $out = mr_run_agent_turn($session_id, $agent_id, $round_no);
} elseif ($action === 'run_round_stream') {
    while (ob_get_level() > 0) @ob_end_clean();
    @ini_set('zlib.output_compression', '0');
    ignore_user_abort(false);
    header('Content-Type: application/x-ndjson; charset=utf-8');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('X-Accel-Buffering: no');

    $emit = function (array $row) {
        echo json_encode($row, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
        @flush();
    };

    $s = mr_load_session($session_id);
    if (!$s) {
        $emit(['type' => 'error', 'error' => 'جلسه پیدا نشد.']);
        exit;
    }

    $round_no = max(1, (int)($in['round_no'] ?? 1));
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)($in['agent_ids'] ?? $s['selected_agent_ids'] ?? [])))));
    if (!$ids) {
        $emit(['type' => 'error', 'error' => 'حداقل یک متخصص انتخاب کنید.']);
        exit;
    }

    // ذخیره ترکیب جدید اعضای انتخاب‌شده در جلسه
    $pdo->prepare("UPDATE mr_sessions SET selected_agents_json=?, phase=IF(phase='setup','ready',phase) WHERE id=?")
        ->execute([json_encode($ids), $session_id]);

    $emit(['type' => 'start', 'round_no' => $round_no, 'total' => count($ids)]);

    $res = mr_run_round_parallel($session_id, $ids, $round_no, $emit);

    if (!connection_aborted() && !empty($res['completed'])) {
        $mres = mr_run_memory_sync($session_id, $round_no);
        if (!empty($mres['ok'])) {
            $emit([
                'type'           => 'memory_sync',
                'ok'             => true,
                'summary'        => $mres['summary'] ?? '',
                'working_memory' => $mres['working_memory'] ?? [],
            ]);
        }
    }

    $emit([
        'type'      => 'done',
        'ok'        => !empty($res['ok']),
        'completed' => (int)($res['completed'] ?? 0),
        'total'     => (int)($res['total'] ?? count($ids)),
        'aborted'   => (bool)connection_aborted(),
        'round_no'  => $round_no,
    ]);
    exit;
} elseif ($action === 'run_memory_sync') {
    $round_no = max(1, (int)($in['round_no'] ?? 1));
    $out = mr_run_memory_sync($session_id, $round_no);
} elseif ($action === 'run_moderator_synthesis') {
    $stage = in_array(($in['stage'] ?? ''), ['synthesis', 'conclude'], true) ? (string)$in['stage'] : 'synthesis';
    $out = mr_run_moderator_synthesis($session_id, $stage);
} elseif ($action === 'post_manager_note') {
    $note = trim(str_replace("\r", '', (string)($in['note'] ?? '')));
    $s = mr_load_session($session_id);
    if (!$s) {
        $out = ['ok' => false, 'error' => 'جلسه پیدا نشد.'];
    } elseif ($note === '') {
        $out = ['ok' => false, 'error' => 'متن پیام مدیر خالی است.'];
    } else {
        $rno = max(1, (int)$s['current_round']);
        $pdo->prepare("INSERT INTO mr_messages (session_id, round_no, phase, agent_id, speaker_name, speaker_role, is_isolated, content) VALUES (?,?, 'manager_note', NULL, ?, 'manager', 0, ?)")
            ->execute([$session_id, $rno, who(me_id()), $note]);
        $out = ['ok' => true, 'speaker' => who(me_id()), 'color' => mr_agent_color(0, 'manager', '')];
    }
} elseif ($action === 'export_to_meetings') {
    $out = mr_export_to_meetings($session_id);
} elseif ($action === 'get_state') {
    $s = mr_load_session($session_id);
    $out = $s ? ['ok' => true, 'session' => $s] : ['ok' => false, 'error' => 'جلسه یافت نشد.'];
}

echo json_encode($out, JSON_UNESCAPED_UNICODE);
