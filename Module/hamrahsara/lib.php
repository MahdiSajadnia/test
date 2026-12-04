<?php
/** توابع مشترک ماژول همراه‌سرا (hs_...) */

// ساختمانِ مسئولِ واردشده (از hs_caretakers)؛ 0 = کاربر مسئول ساختمان نیست
function hs_caretaker_shelter()
{
    static $v = null;
    if ($v === null) {
        $q = db()->prepare("SELECT shelter_id FROM hs_caretakers WHERE user_id = ?");
        $q->execute([me_id()]);
        $v = (int)$q->fetchColumn();
    }
    return $v;
}
// ساختمانِ قابل‌دسترس: مسئول فقط ساختمان خودش؛ مدیر و کاربرِ دیگر = 0 یعنی همه‌ی ساختمان‌ها (کاربرِ غیرمسئول فقط می‌بیند، نمی‌نویسد)
function hs_scope()
{
    return is_admin() ? 0 : hs_caretaker_shelter();
}
// ثبت/ویرایش/تخلیه/حذف اقامت: فقط مدیر و مسئولان همراه‌سرا (کاربرانِ دیگری که به ماژول دسترسی دارند فقط مشاهده می‌کنند)
function hs_can_write()
{
    return is_admin() || hs_caretaker_shelter() > 0;
}
// نام نمایشی واحد: اسم واحد؛ اگر نداشت شماره (مثلا 303)
function hs_room_label(array $r)
{
    return trim((string)($r['name'] ?? '')) !== '' ? trim((string)$r['name']) : (string)$r['number'];
}
function hs_shelters($all = false)
{
    $sql = "SELECT * FROM hs_shelters" . ($all ? '' : ' WHERE active = 1');
    if (hs_scope()) $sql .= ($all ? ' WHERE' : ' AND') . ' id = ' . (int)hs_scope();
    return db()->query($sql . ' ORDER BY id')->fetchAll();
}
function hs_phone($s)
{
    $p = preg_replace('/[\s\-]+/', '', fa_to_en((string)$s));
    if (preg_match('/^(?:\+98|0098|98)(9\d{9})$/', $p, $m)) $p = '0' . $m[1];
    return preg_match('/^09\d{9}$/', $p) ? $p : false;
}
function hs_dt($dt)
{
    return $dt ? to_jalali(substr($dt, 0, 10)) . ' ' . substr($dt, 11, 5) : '';
}
// آمار اشغال هر ساختمان: [id => [name, total, busy]]
function hs_stats()
{
    $out = [];
    foreach (hs_shelters() as $s) $out[$s['id']] = ['id' => $s['id'], 'name' => $s['name'], 'total' => 0, 'busy' => 0, 'persons' => 0];
    if (!$out) return [];
    $in = implode(',', array_keys($out));
    foreach (db()->query("SELECT shelter_id, COUNT(*) c FROM hs_rooms WHERE active = 1 AND shelter_id IN ($in) GROUP BY shelter_id") as $r) $out[$r['shelter_id']]['total'] = (int)$r['c'];
    foreach (db()->query("SELECT shelter_id, COUNT(*) c, SUM(persons) p FROM hs_stays WHERE check_out IS NULL AND shelter_id IN ($in) GROUP BY shelter_id") as $r) {
        $out[$r['shelter_id']]['busy'] = (int)$r['c']; $out[$r['shelter_id']]['persons'] = (int)$r['p'];
    }
    return $out;
}
function hs_add_rooms($sid, $floors, $per, $from_floor = 1)
{
    for ($f = $from_floor; $f < $from_floor + $floors; $f++) hs_add_floor($sid, $f, $per);
}
// افزودن $count واحد به طبقه‌ی $floor؛ شماره = طبقه×۱۰۰ + ترتیب (شماره‌ی تکراری در همان ساختمان ساخته نمی‌شود)
function hs_add_floor($sid, $floor, $count)
{
    $have = db()->prepare("SELECT number FROM hs_rooms WHERE shelter_id = ?");
    $have->execute([(int)$sid]);
    $used = array_flip($have->fetchAll(PDO::FETCH_COLUMN));
    $ins = db()->prepare("INSERT INTO hs_rooms (shelter_id, floor, number) VALUES (?, ?, ?)");
    $made = 0;
    for ($i = 1; $made < $count && $i < 1000; $i++) {
        $no = (string)($floor * 100 + $i);
        if (isset($used[$no])) continue;
        $ins->execute([(int)$sid, (int)$floor, $no]); $made++;
    }
    return $made;
}

// شخصِ انتخاب‌شده از هسته (جدول persons) ← [شناسه, نام] یا null
function hs_person($id)
{
    $q = db()->prepare("SELECT * FROM persons WHERE id = ?");
    $q->execute([(int)$id]);
    $p = $q->fetch();
    return $p ? [(int)$p['id'], mb_substr(person_name($p), 0, 120)] : null;
}
// اقامتِ مجاز برای این کاربر (مسئول فقط ساختمان خودش)؛ وگرنه false
function hs_stay_get($id)
{
    $q = db()->prepare("SELECT s.*, r.number, r.name room_name, r.floor FROM hs_stays s JOIN hs_rooms r ON r.id = s.room_id WHERE s.id = ?" . (hs_scope() ? ' AND s.shelter_id = ' . (int)hs_scope() : ''));
    $q->execute([(int)$id]);
    return $q->fetch();
}
// ثبت ورود: [ok, پیام]
function hs_checkin($d)
{
    if (!hs_can_write()) return [false, 'شما اجازه‌ی ثبت اقامت ندارید.'];
    $room = db()->prepare("SELECT * FROM hs_rooms WHERE id = ? AND active = 1");
    $room->execute([(int)($d['room_id'] ?? 0)]);
    $room = $room->fetch();
    if (!$room) return [false, 'واحد را انتخاب کنید.'];
    if (hs_scope() && (int)$room['shelter_id'] !== hs_scope()) return [false, 'واحد انتخاب‌شده معتبر نیست.'];
    $per = hs_person($d['person_id'] ?? 0);
    if (!$per) return [false, 'تحویل‌گیرنده را از بانک اطلاعات انتخاب کنید (یا با «+ شخص جدید» ثبت کنید).'];
    $phone = hs_phone($d['phone'] ?? '');
    if ($phone === false) return [false, 'شماره موبایل اجباری است و باید ۱۱ رقم و با ۰۹ شروع شود.'];
    try {
        db()->prepare("INSERT INTO hs_stays (room_id, shelter_id, user_id, person_id, guest_name, patient_name, phone, persons, note, check_in, active_room) VALUES (?,?,?,?,?,?,?,?,?,NOW(),?)")
            ->execute([$room['id'], $room['shelter_id'], me_id(), $per[0], $per[1], mb_substr(trim((string)($d['patient_name'] ?? '')), 0, 120), $phone,
                       max(1, min(50, (int)fa_to_en((string)($d['persons'] ?? 1)))), trim((string)($d['note'] ?? '')), $room['id']]);
    } catch (PDOException $e) { return [false, 'این واحد همین الان توسط فرد دیگری ثبت شد.']; }
    log_action('همراه‌سرا: ثبت ورود', $per[1] . ' - واحد ' . hs_room_label($room));
    return [true, 'اقامت ثبت شد.'];
}
function hs_checkout($stay_id)
{
    if (!hs_can_write()) return [false, 'شما اجازه‌ی تخلیه ندارید.'];
    $st = db()->prepare("UPDATE hs_stays SET check_out = NOW(), check_out_by = ?, active_room = NULL WHERE id = ? AND check_out IS NULL" . (hs_scope() ? ' AND shelter_id = ' . (int)hs_scope() : ''));
    $st->execute([me_id(), (int)$stay_id]);
    if ($st->rowCount()) log_action('همراه‌سرا: تخلیه', '#' . (int)$stay_id);
    return $st->rowCount() ? [true, 'تخلیه ثبت شد و واحد آزاد شد.'] : [false, 'این اقامت پیدا نشد.'];
}
// ویرایش اقامت (تحویل‌گیرنده، بیمار، موبایل، نفرات، توضیح)؛ اگر شخص انتخاب نشود و اقامت قدیمی (بدون اتصال) باشد، نام قبلی می‌ماند
function hs_stay_update($id, $d)
{
    if (!hs_can_write()) return [false, 'شما اجازه‌ی ویرایش ندارید.'];
    $stay = hs_stay_get($id);
    if (!$stay) return [false, 'این اقامت پیدا نشد.'];
    $per = hs_person($d['person_id'] ?? 0);
    if (!$per) {
        if ($stay['person_id']) return [false, 'تحویل‌گیرنده را از بانک اطلاعات انتخاب کنید.'];
        $per = [null, (string)$stay['guest_name']];
    }
    $phone = hs_phone($d['phone'] ?? '');
    if ($phone === false) return [false, 'شماره موبایل باید ۱۱ رقم و با ۰۹ شروع شود.'];
    db()->prepare("UPDATE hs_stays SET person_id = ?, guest_name = ?, patient_name = ?, phone = ?, persons = ?, note = ? WHERE id = ?")
        ->execute([$per[0], $per[1], mb_substr(trim((string)($d['patient_name'] ?? '')), 0, 120), $phone,
                   max(1, min(50, (int)fa_to_en((string)($d['persons'] ?? 1)))), trim((string)($d['note'] ?? '')), (int)$id]);
    log_action('همراه‌سرا: ویرایش اقامت', '#' . (int)$id . ' ' . $per[1]);
    return [true, 'تغییرات ذخیره شد.'];
}
function hs_stay_delete($id)
{
    if (!hs_can_write()) return [false, 'شما اجازه‌ی حذف ندارید.'];
    $stay = hs_stay_get($id);
    if (!$stay) return [false, 'این اقامت پیدا نشد.'];
    db()->prepare("DELETE FROM hs_stays WHERE id = ?")->execute([(int)$id]);
    log_action('همراه‌سرا: حذف اقامت', '#' . (int)$id . ' ' . $stay['guest_name']);
    return [true, 'اقامت حذف شد.'];
}
// واحدهای خالیِ قابل‌ثبت برای این کاربر: [shelter_id => ['name'=>…, 'rooms'=>[ردیف‌ها]]] (برای لیست انتخاب)
function hs_free_rooms()
{
    $out = [];
    foreach (db()->query("SELECT r.id, r.shelter_id, r.floor, r.number, r.name, h.name AS shelter FROM hs_rooms r JOIN hs_shelters h ON h.id = r.shelter_id
            LEFT JOIN hs_stays s ON s.room_id = r.id AND s.check_out IS NULL
            WHERE r.active = 1 AND h.active = 1 AND s.id IS NULL" . (hs_scope() ? ' AND r.shelter_id = ' . (int)hs_scope() : '') . "
            ORDER BY h.id, r.floor, r.number")->fetchAll() as $r) {
        $out[$r['shelter_id']]['name'] = $r['shelter'];
        $out[$r['shelter_id']]['rooms'][] = $r;
    }
    return $out;
}

require_once __DIR__ . '/facade.php';
// اتاق‌های فعال هر ساختمان همراه با اقامت باز: [shelter_id => [طبقه (از بالا) => [اتاق‌ها]]]
function hs_rooms_by_floor(array $stats)
{
    $out = [];
    if (!$stats) return $out;
    $in = implode(',', array_map('intval', array_keys($stats)));
    foreach (db()->query("SELECT r.id, r.shelter_id, r.floor, r.number, r.name, s.id stay_id, s.guest_name, s.patient_name, s.phone, s.persons, s.note, s.check_in
            FROM hs_rooms r LEFT JOIN hs_stays s ON s.room_id = r.id AND s.check_out IS NULL
            WHERE r.active = 1 AND r.shelter_id IN ($in) ORDER BY r.shelter_id, r.floor DESC, r.number")->fetchAll() as $r) {
        $r['check_in_t'] = $r['check_in'] ? hs_dt($r['check_in']) : '';
        $out[$r['shelter_id']][$r['floor']][] = $r;
    }
    return $out;
}
// آیا این کاربر (ردیف جدول users) به ماژول همراه‌سرا دسترسی دارد؟ مدیر و modules=NULL همه چیز؛ وگرنه نام ماژول در فهرست باشد
function hs_user_allowed($u)
{
    if (($u['role'] ?? '') === 'admin' || ($u['modules'] ?? null) === null) return true;
    return in_array('hamrahsara', array_filter(explode(',', (string)$u['modules']), 'strlen'), true);
}
