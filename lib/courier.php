<?php
// Courier register (ported from the reference build's courier register). Parcels received at reception for people
// (inward: parcel photo needed, a damage photo when it is not OK; handed over once with a handover photo — to the person,
// or a colleague collecting for them — or returned / refused with a reason) and parcels sent by people (outward: booked
// with a parcel photo, dispatched once). Same desk roles and branch scope as Visitors by default (own settings).
// Never a photo, ID or phone of the delivery person; no courier charges. One entry per branch + company + AWB +
// direction unless a reason keeps both; the same form sent twice gives back the first entry. Photos re-drawn on the
// server (≤ 1600 px, camera details dropped), stamped with the entry number and time, kept in the database, removed
// after `keep_months` from closing (the entry stays). The person sees only their own parcels (mine.php) and may have
// "Courier received" said aloud on their device. Nothing else is deleted; audit `cour_` is chained.
declare(strict_types=1);
require_once __DIR__ . '/mail.php';   // kv_get / kv_set

const COUR_KINDS = ['doc' => 'Document', 'small' => 'Small parcel', 'large' => 'Large parcel', 'material' => 'Material / spares', 'financial' => 'Cheque / financial document'];
const COUR_COND = ['ok' => 'OK', 'damaged' => 'Damaged', 'opened' => 'Opened', 'wet' => 'Wet'];
const COUR_STATUS = ['received' => 'At reception', 'handed' => 'Handed over', 'returned' => 'Returned to sender', 'refused' => 'Refused', 'booked' => 'Booked', 'dispatched' => 'Dispatched'];
const COUR_PHOTO_KINDS = ['parcel' => 'Parcel', 'label' => 'Label / AWB', 'damage' => 'Damage', 'handover' => 'Handover', 'receipt' => 'Booking receipt'];
const COUR_CORRECTABLE = ['awb' => 'AWB / docket no.', 'party_name' => 'Sender / recipient', 'party_city' => 'City', 'reference' => 'Reference', 'remarks' => 'Remarks'];
const COUR_MAX_PHOTOS = 4;
const COUR_PHOTO_MAX_BYTES = 12 * 1024 * 1024;
const COUR_DEFAULTS = ['desk_roles' => ['SUPERADMIN', 'HRMANAGER', 'CEO', 'RECEPTION'], 'report_roles' => ['SUPERADMIN', 'HRMANAGER', 'CEO'],
    'configure_roles' => ['SUPERADMIN', 'HRMANAGER', 'CEO'], 'pending_hours' => 24, 'keep_months' => 12,
    'companies' => "Postal service\nHand delivery", 'addr_to' => "General\nAccounts\nPurchase\nSales\nHR\nStores\nProduction"];

/* ---------------- settings, rights, scope (pure where possible) ---------------- */

function cour_lines(string $t, int $max = 40): array { $o = []; foreach (preg_split('/\R/', $t) as $l) { $l = mb_substr(trim($l), 0, 80); if ($l !== '' && !in_array($l, $o, true)) $o[] = $l; } return array_slice($o, 0, $max); }
function cour_settings(): array { $s = module_states()['courier']['settings'] ?? []; return array_replace(COUR_DEFAULTS, array_intersect_key($s, COUR_DEFAULTS)); }
function cour_settings_check(array $in, array $roles): array {
    $o = []; $e = [];
    foreach (['desk_roles' => 'the desk', 'report_roles' => 'the register and export', 'configure_roles' => 'settings and corrections'] as $k => $l) {
        $o[$k] = array_values(array_intersect(array_keys($roles), (array)($in[$k] ?? []))); if (!$o[$k]) $e[] = "Pick at least one role for $l.";
    }
    $o['pending_hours'] = max(1, min(240, (int)($in['pending_hours'] ?? 24)));
    $o['keep_months'] = max(1, min(120, (int)($in['keep_months'] ?? 12)));
    $o['companies'] = implode("\n", cour_lines((string)($in['companies'] ?? '')));
    $o['addr_to'] = implode("\n", cour_lines((string)($in['addr_to'] ?? ''))) ?: 'General';
    return [$o, $e];
}
function cour_rights_for(array $roles, array $set): array {
    $h = fn(array $l) => (bool)array_intersect($roles, $l);
    return ['desk' => $h($set['desk_roles']), 'report' => $h($set['report_roles']), 'configure' => $h($set['configure_roles'])];
}
/** Branch scope: null = every branch (Super Admin, CEO, or nothing ticked for others); a desk-only login with nothing ticked gets none. */
function cour_scope_for(array $roles, array $ticked): ?array {
    if (array_intersect($roles, ['SUPERADMIN', 'CEO'])) return null;
    if ($ticked) return array_map('intval', $ticked);
    return array_diff($roles, ['RECEPTION', 'EMPLOYEE']) ? null : [];
}
function cour_in(?array $scope, int $b): bool { return $scope === null || in_array($b, $scope, true); }
function cour_roles(array $u): array { return user_roles((int)$u['id'], !empty($u['is_owner'])); }
function cour_rights(array $u): array { return cour_rights_for(cour_roles($u), cour_settings()); }
function cour_scope(array $u): ?array { return cour_scope_for(cour_roles($u), $u['branches'] ?? []); }
function cour_need(array $u, string $r): void { if (!cour_rights($u)[$r]) throw new RuntimeException('Your role cannot do this.'); }
function cour_scope_sql(?array $scope, string $col = 'e.branch_id'): array {
    if ($scope === null) return ['1=1', []];
    if (!$scope) return ['1=0', []];
    return [$col . ' IN (' . implode(',', array_fill(0, count($scope), '?')) . ')', $scope];
}
function cour_clean($s, int $max): string { return mb_substr(trim((string)preg_replace('/\s+/u', ' ', strip_tags((string)$s))), 0, $max); }
function cour_awb_clean(string $awb): string { return strtoupper((string)preg_replace('/[^A-Za-z0-9\/ -]/', '', cour_clean($awb, 40))); }
/** One entry per direction + branch + company + AWB ('' AWB = no key). Pure. */
function cour_awb_key(string $dir, int $branch, string $company, string $awb): ?string {
    $a = strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', $awb));
    return $a === '' ? null : mb_substr($dir . '|' . $branch . '|' . mb_strtolower(trim($company)) . '|' . $a, 0, 160);
}
function cour_entry_no(string $dir, string $at, int $id): string { return ($dir === 'in' ? 'CIN' : 'COUT') . date('ym', strtotime($at)) . '-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT); }
/** Hours at reception and whether it is past the limit. Pure. */
function cour_flags(array $e, int $limit, int $now): array {
    $h = (int)floor(($now - strtotime((string)$e['at'])) / 3600);
    return ['hours' => $h, 'late' => $e['status'] === 'received' && $h >= $limit];
}
/** Photos are kept until this moment after closing. Pure. */
function cour_purge_before(string $today, int $months): string { return date('Y-m-d', strtotime("$today -$months months")); }

/* ---------------- people and photos ---------------- */

/** People on the roll in the scope: code, name, department, branch. */
function cour_people(PDO $db, ?array $scope): array {
    [$w, $p] = cour_scope_sql($scope, 'branch_id');
    $s = $db->prepare("SELECT code, name, department AS dept, branch_id FROM employee WHERE active = 1 AND (last_day IS NULL OR last_day >= CURDATE()) AND branch_id IS NOT NULL AND $w ORDER BY name");
    $s->execute($p); return $s->fetchAll();
}
function cour_person(array $people, string $code): ?array { $c = strtoupper(trim($code)); if ($c === '') return null; foreach ($people as $p) if (strtoupper((string)$p['code']) === $c) return $p; return null; }

/** Uploaded picture → JPEG ≤ 1600 px, camera details dropped, a stamp band at the foot. */
function cour_jpeg(string $tmp, string $stamp): string {
    if (!is_file($tmp) || filesize($tmp) <= 0 || filesize($tmp) > COUR_PHOTO_MAX_BYTES) throw new RuntimeException('Photo too large or empty — take the picture again.');
    if (!function_exists('imagecreatefromstring')) throw new RuntimeException('Photos cannot be saved on this server (PHP GD is missing).');
    $info = @getimagesize($tmp); if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) throw new RuntimeException('That is not a photo — use the camera or a JPG / PNG.');
    $im = @imagecreatefromstring((string)file_get_contents($tmp)); if (!$im) throw new RuntimeException('Photo not readable — take the picture again.');
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) { $rot = [3 => 180, 6 => -90, 8 => 90][(int)(@exif_read_data($tmp)['Orientation'] ?? 1)] ?? 0; if ($rot && ($r = imagerotate($im, $rot, 0))) { imagedestroy($im); $im = $r; } }
    $w = imagesx($im); $h = imagesy($im); $k = min(1, 1600 / max($w, $h));
    $out = imagecreatetruecolor(max(1, (int)round($w * $k)), max(1, (int)round($h * $k))); imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
    imagecopyresampled($out, $im, 0, 0, 0, 0, imagesx($out), imagesy($out), $w, $h); imagedestroy($im); $w = imagesx($out); $h = imagesy($out);
    if ($stamp !== '') { imagefilledrectangle($out, 0, max(0, $h - 22), $w, $h, imagecolorallocatealpha($out, 0, 0, 0, 40)); imagestring($out, 4, 6, max(0, $h - 19), mb_substr((string)preg_replace('/[^\x20-\x7E]/', '?', $stamp), 0, 120), imagecolorallocate($out, 255, 255, 255)); }
    ob_start(); imagejpeg($out, null, 82); $b = (string)ob_get_clean(); imagedestroy($out);
    return $b;
}
/** The uploaded file of field $name, or '' when none was sent. */
function cour_upload(array $files, string $name): string {
    $f = $files[$name] ?? null; if (!$f || (int)($f['error'] ?? 4) === UPLOAD_ERR_NO_FILE) return '';
    if ((int)$f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string)$f['tmp_name'])) throw new RuntimeException('The photo did not upload — try again.');
    return (string)$f['tmp_name'];
}
function cour_photo_add(PDO $db, int $uid, int $entryId, string $kind, string $tmp, string $no): int {
    $n = $db->prepare('SELECT COUNT(*) FROM cour_photo WHERE entry_id = ?'); $n->execute([$entryId]);
    if ((int)$n->fetchColumn() >= COUR_MAX_PHOTOS) throw new RuntimeException('Up to ' . COUR_MAX_PHOTOS . ' photos per entry.');
    $b = cour_jpeg($tmp, $no . ' · ' . COUR_PHOTO_KINDS[$kind] . ' · ' . date('d/m/Y H:i'));
    $db->prepare('INSERT INTO cour_photo (entry_id, kind, bytes, size, by_user) VALUES (?,?,?,?,?)')->execute([$entryId, $kind, $b, strlen($b), $uid]);
    return (int)$db->lastInsertId();
}
function cour_photos(PDO $db, int $id): array { $s = $db->prepare('SELECT id, kind, taken_at, purged_at FROM cour_photo WHERE entry_id = ? ORDER BY id'); $s->execute([$id]); return $s->fetchAll(); }
function cour_photo_get(PDO $db, int $pid): ?array { $s = $db->prepare('SELECT p.bytes, e.branch_id, e.emp_code FROM cour_photo p JOIN cour_entry e ON e.id = p.entry_id WHERE p.id = ? AND p.bytes IS NOT NULL'); $s->execute([$pid]); return $s->fetch() ?: null; }

/* ---------------- writes ---------------- */

function cour_by_token(PDO $db, ?string $t): ?int { if (!$t) return null; $s = $db->prepare('SELECT id FROM cour_entry WHERE form_token = ?'); $s->execute([$t]); return ($id = $s->fetchColumn()) ? (int)$id : null; }
function cour_company_in(array $in): string {
    $c = cour_clean($in['company'] ?? '', 80); if ($c === 'other') $c = ''; $o = cour_clean($in['company_other'] ?? '', 80);
    $c = $c !== '' ? $c : $o; if ($c === '') throw new RuntimeException('Pick the courier company (or type it under Other).');
    return $c;
}
function cour_kind_in(array $in): array {
    $k = (string)($in['kind'] ?? ''); if (!isset(COUR_KINDS[$k])) throw new RuntimeException('Pick what it is (document, parcel …).');
    $pc = (int)($in['pieces'] ?? 1); if ($pc < 1 || $pc > 999) throw new RuntimeException('Pieces is 1–999.');
    return [$k, $pc];
}
function cour_dup_msg(): string { return 'This AWB is already in the register for this courier and branch. If it really is a second parcel, give a reason to keep both.'; }
/** Tell the person's own login. Returns sent / nologin (no active login linked to the code) / off (notices module off) / error. */
function cour_notify_code(PDO $db, string $code, string $title, string $body): string {
    if (!module_on('notify')) return 'off';
    require_once __DIR__ . '/push.php';
    try {
        $s = $db->prepare('SELECT id FROM users WHERE emp_code = ? AND active = 1'); $s->execute([$code]);
        if (!($uid = (int)$s->fetchColumn())) return 'nologin';
        notify_user($db, $uid, 'courier', $title, $body, 'modules/courier/mine.php'); return 'sent';
    } catch (Throwable $e) { error_log('courier notice: ' . $e->getMessage()); return 'error'; }
}
/** Employee codes that have an active login (upper case => true), for the picker's "no login" mark. */
function cour_linked_codes(PDO $db): array {
    $o = []; foreach ($db->query("SELECT emp_code FROM users WHERE active = 1 AND emp_code IS NOT NULL AND emp_code <> ''")->fetchAll(PDO::FETCH_COLUMN) as $c) $o[strtoupper((string)$c)] = true; return $o;
}
/** The desk's line after saving: was the receiver told? Pure. */
function cour_notified_msg(?string $st, string $name): string {
    return match ($st) {
        'sent' => $name . ' was notified.',
        'nologin' => $name . ' was NOT notified: no login is linked to their employee code. Tell them in person, or link a login on Users & access.',
        'off' => 'Nobody was notified: notices are switched off (Admin → Modules).',
        'error' => $name . ' could not be notified just now. Tell them in person.',
        default => '',
    };
}
/** Courier received at reception. Returns the entry id. */
function cour_receive(PDO $db, array $u, array $in, array $files): int {
    cour_need($u, 'desk'); $uid = (int)$u['id']; $scope = cour_scope($u);
    $token = preg_match('/^[0-9a-f]{32}$/', (string)($in['token'] ?? '')) ? (string)$in['token'] : null;
    if ($id = cour_by_token($db, $token)) return $id;
    $people = cour_people($db, $scope);
    $p = cour_person($people, (string)($in['emp_code'] ?? ''));
    if (trim((string)($in['emp_code'] ?? '')) !== '' && !$p) throw new RuntimeException('Pick the person from the list.');
    $addr = $p ? '' : cour_clean($in['addr_to'] ?? '', 80);
    if (!$p && $addr === '') throw new RuntimeException('Who is it for? Pick the person, or a department / General when no name is on it.');
    $branch = $p ? (int)$p['branch_id'] : (int)($in['branch_id'] ?? 0);
    if (!$branch || !cour_in($scope, $branch)) throw new RuntimeException('Pick one of your branches.');
    $company = cour_company_in($in); [$kind, $pieces] = cour_kind_in($in);
    $cond = (string)($in['cond'] ?? 'ok'); if (!isset(COUR_COND[$cond])) throw new RuntimeException('Pick the condition.');
    $sender = cour_clean($in['party_name'] ?? '', 160); if ($sender === '') throw new RuntimeException('Who sent it? Type the sender.');
    $ph = cour_upload($files, 'photo_parcel'); if ($ph === '') throw new RuntimeException('Take a photo of the parcel.');
    $dm = cour_upload($files, 'photo_damage'); if ($cond !== 'ok' && $dm === '') throw new RuntimeException('The parcel is not OK — take a photo of the damage.');
    $lb = cour_upload($files, 'photo_label');
    $awb = cour_awb_clean((string)($in['awb'] ?? '')); $dup = cour_clean($in['dup_reason'] ?? '', 300);
    $key = $dup !== '' ? null : cour_awb_key('in', $branch, $company, $awb);
    $db->beginTransaction();
    try {
        $db->prepare("INSERT INTO cour_entry (dir, branch_id, company, awb, awb_key, dup_reason, party_name, party_city, emp_code, emp_name, emp_dept, addr_to, kind, pieces, cond, remarks, status, at, form_token, created_by)
                      VALUES ('in',?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'received',NOW(),?,?)")
           ->execute([$branch, $company, $awb, $key, $dup, $sender, cour_clean($in['party_city'] ?? '', 80), $p ? strtoupper((string)$p['code']) : null, $p['name'] ?? '', $p['dept'] ?? '', $addr, $kind, $pieces, $cond, cour_clean($in['remarks'] ?? '', 300), $token, $uid]);
        $id = (int)$db->lastInsertId(); $no = cour_entry_no('in', date('Y-m-d H:i:s'), $id);
        $db->prepare('UPDATE cour_entry SET entry_no = ? WHERE id = ?')->execute([$no, $id]);
        cour_photo_add($db, $uid, $id, 'parcel', $ph, $no);
        if ($lb !== '') cour_photo_add($db, $uid, $id, 'label', $lb, $no);
        if ($cond !== 'ok') cour_photo_add($db, $uid, $id, 'damage', $dm, $no);
        $db->commit();
    } catch (PDOException $e) {
        if ($db->inTransaction()) $db->rollBack();
        if ($token && str_contains($e->getMessage(), 'uk_token') && ($id = cour_by_token($db, $token))) return $id;
        if (str_contains($e->getMessage(), 'uk_awb')) throw new RuntimeException(cour_dup_msg());
        throw $e;
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    audit($uid, 'cour_in', '#' . $id . ($cond !== 'ok' ? ' ' . $cond : '') . ($dup !== '' ? ' second AWB kept' : ''));
    $GLOBALS['COUR_NOTIFIED'] = null;
    if ($p) $GLOBALS['COUR_NOTIFIED'] = [cour_notify_code($db, strtoupper((string)$p['code']), 'Courier received', 'A ' . mb_strtolower(COUR_KINDS[$kind]) . ' from ' . $sender . ' is waiting for you at reception (' . $no . ').'), (string)$p['name']];
    return $id;
}
function cour_get(PDO $db, int $id, ?array $scope): ?array {
    $s = $db->prepare('SELECT * FROM cour_entry WHERE id = ?'); $s->execute([$id]); $e = $s->fetch();
    return $e && cour_in($scope, (int)$e['branch_id']) ? $e : null;
}
/** Hand an inward parcel over, once, with a handover photo. A colleague may collect for the addressee. */
function cour_handover(PDO $db, array $u, int $id, string $takenCode, array $files): void {
    cour_need($u, 'desk'); $uid = (int)$u['id']; $scope = cour_scope($u);
    $e = cour_get($db, $id, $scope); if (!$e || $e['dir'] !== 'in') throw new RuntimeException('Courier not found.');
    if ($e['status'] !== 'received') throw new RuntimeException('This courier is already ' . mb_strtolower(COUR_STATUS[$e['status']]) . '.');
    $t = cour_person(cour_people($db, $scope), $takenCode); if (!$t) throw new RuntimeException('Pick who is taking it from the list.');
    $ph = cour_upload($files, 'photo_handover'); if ($ph === '') throw new RuntimeException('Take a photo of the parcel being handed over.');
    $db->beginTransaction();
    try {
        $q = $db->prepare("UPDATE cour_entry SET status = 'handed', handed_at = NOW(), taken_code = ?, taken_name = ?, handed_by = ? WHERE id = ? AND status = 'received'");
        $q->execute([strtoupper((string)$t['code']), $t['name'], $uid, $id]);
        if (!$q->rowCount()) throw new RuntimeException('Someone else has just handed this courier over.');
        cour_photo_add($db, $uid, $id, 'handover', $ph, (string)$e['entry_no']);
        $db->commit();
    } catch (Throwable $x) { if ($db->inTransaction()) $db->rollBack(); throw $x; }
    audit($uid, 'cour_handover', '#' . $id);
    if ($e['emp_code'] && strtoupper((string)$t['code']) !== strtoupper((string)$e['emp_code']))
        cour_notify_code($db, (string)$e['emp_code'], 'Your courier was collected', $t['name'] . ' collected your courier ' . $e['entry_no'] . ' for you at reception.');
}
function cour_close(PDO $db, array $u, int $id, string $how, string $reason): void {
    cour_need($u, 'desk'); if (!in_array($how, ['returned', 'refused'], true)) throw new RuntimeException('Unknown action.');
    $reason = cour_clean($reason, 300); if ($reason === '') throw new RuntimeException('Give the reason.');
    $e = cour_get($db, $id, cour_scope($u)); if (!$e || $e['dir'] !== 'in') throw new RuntimeException('Courier not found.');
    $q = $db->prepare("UPDATE cour_entry SET status = ?, closed_at = NOW(), close_reason = ? WHERE id = ? AND status = 'received'"); $q->execute([$how, $reason, $id]);
    if (!$q->rowCount()) throw new RuntimeException('Only a courier still at reception can be returned or refused.');
    audit((int)$u['id'], 'cour_' . $how, '#' . $id);
}
/** Courier booked to go out. Returns the entry id. */
function cour_book(PDO $db, array $u, array $in, array $files): int {
    cour_need($u, 'desk'); $uid = (int)$u['id']; $scope = cour_scope($u);
    $token = preg_match('/^[0-9a-f]{32}$/', (string)($in['token'] ?? '')) ? (string)$in['token'] : null;
    if ($id = cour_by_token($db, $token)) return $id;
    $p = cour_person(cour_people($db, $scope), (string)($in['emp_code'] ?? '')); if (!$p) throw new RuntimeException('Pick the person sending it from the list.');
    $to = cour_clean($in['party_name'] ?? '', 160); if ($to === '') throw new RuntimeException('Type the recipient.');
    $company = cour_company_in($in); [$kind, $pieces] = cour_kind_in($in);
    $ph = cour_upload($files, 'photo_parcel'); if ($ph === '') throw new RuntimeException('Take a photo of the parcel.');
    $awb = cour_awb_clean((string)($in['awb'] ?? '')); $dup = cour_clean($in['dup_reason'] ?? '', 300);
    $key = $dup !== '' ? null : cour_awb_key('out', (int)$p['branch_id'], $company, $awb);
    $db->beginTransaction();
    try {
        $db->prepare("INSERT INTO cour_entry (dir, branch_id, company, awb, awb_key, dup_reason, party_name, party_city, postcode, reference, emp_code, emp_name, emp_dept, kind, pieces, remarks, status, at, form_token, created_by)
                      VALUES ('out',?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'booked',NOW(),?,?)")
           ->execute([(int)$p['branch_id'], $company, $awb, $key, $dup, $to, cour_clean($in['party_city'] ?? '', 80), cour_clean($in['postcode'] ?? '', 12), cour_clean($in['reference'] ?? '', 120),
                      strtoupper((string)$p['code']), $p['name'], $p['dept'], $kind, $pieces, cour_clean($in['remarks'] ?? '', 300), $token, $uid]);
        $id = (int)$db->lastInsertId(); $no = cour_entry_no('out', date('Y-m-d H:i:s'), $id);
        $db->prepare('UPDATE cour_entry SET entry_no = ? WHERE id = ?')->execute([$no, $id]);
        cour_photo_add($db, $uid, $id, 'parcel', $ph, $no);
        $db->commit();
    } catch (PDOException $e) {
        if ($db->inTransaction()) $db->rollBack();
        if ($token && str_contains($e->getMessage(), 'uk_token') && ($id = cour_by_token($db, $token))) return $id;
        if (str_contains($e->getMessage(), 'uk_awb')) throw new RuntimeException(cour_dup_msg());
        throw $e;
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    audit($uid, 'cour_out', '#' . $id);
    return $id;
}
function cour_dispatch(PDO $db, array $u, int $id, array $in, array $files): void {
    cour_need($u, 'desk'); $uid = (int)$u['id'];
    $e = cour_get($db, $id, cour_scope($u)); if (!$e || $e['dir'] !== 'out') throw new RuntimeException('Courier not found.');
    if ($e['status'] !== 'booked') throw new RuntimeException('This courier is already dispatched.');
    $awb = cour_awb_clean((string)($in['awb'] ?? '')) ?: (string)$e['awb']; $dup = cour_clean($in['dup_reason'] ?? '', 300);
    $key = $dup !== '' || ($e['awb_key'] === null && $e['dup_reason'] !== '') ? null : cour_awb_key('out', (int)$e['branch_id'], (string)$e['company'], $awb);
    $rc = cour_upload($files, 'photo_receipt');
    $db->beginTransaction();
    try {
        $q = $db->prepare("UPDATE cour_entry SET status = 'dispatched', dispatched_at = NOW(), awb = ?, awb_key = ?, dup_reason = IF(? <> '', ?, dup_reason) WHERE id = ? AND status = 'booked'");
        $q->execute([$awb, $key, $dup, $dup, $id]); if (!$q->rowCount()) throw new RuntimeException('Someone else has just dispatched this courier.');
        if ($rc !== '') cour_photo_add($db, $uid, $id, 'receipt', $rc, (string)$e['entry_no']);
        $db->commit();
    } catch (PDOException $x) { if ($db->inTransaction()) $db->rollBack(); if (str_contains($x->getMessage(), 'uk_awb')) throw new RuntimeException(cour_dup_msg()); throw $x; }
    catch (Throwable $x) { if ($db->inTransaction()) $db->rollBack(); throw $x; }
    audit($uid, 'cour_dispatch', '#' . $id);
}
/** Correct a detail (configure right); the earlier value is kept. */
function cour_correct(PDO $db, array $u, int $id, string $field, string $value, string $reason): void {
    cour_need($u, 'configure'); if (!isset(COUR_CORRECTABLE[$field])) throw new RuntimeException('That detail cannot be corrected here.');
    $reason = cour_clean($reason, 300); if ($reason === '') throw new RuntimeException('Give the reason.');
    $e = cour_get($db, $id, cour_scope($u)); if (!$e) throw new RuntimeException('Courier not found.');
    $v = $field === 'awb' ? cour_awb_clean($value) : cour_clean($value, $field === 'party_name' ? 160 : ($field === 'remarks' ? 300 : 120));
    if ($v === (string)$e[$field]) throw new RuntimeException('Nothing changed.');
    $db->beginTransaction();
    try {
        $key = $field === 'awb' && $e['awb_key'] !== null ? cour_awb_key($e['dir'], (int)$e['branch_id'], (string)$e['company'], $v) : $e['awb_key'];
        $db->prepare("UPDATE cour_entry SET $field = ?, awb_key = ? WHERE id = ?")->execute([$v, $key, $id]);
        $db->prepare('INSERT INTO cour_correction (entry_id, field, old_value, new_value, reason, by_user) VALUES (?,?,?,?,?,?)')->execute([$id, $field, $e[$field], $v, $reason, (int)$u['id']]);
        $db->commit();
    } catch (PDOException $x) { if ($db->inTransaction()) $db->rollBack(); if (str_contains($x->getMessage(), 'uk_awb')) throw new RuntimeException(cour_dup_msg()); throw $x; }
    audit((int)$u['id'], 'cour_correct', '#' . $id . ' ' . $field);
}
/** Remove photo bytes of entries closed before the retention cut-off (the rows stay). At most every 6 h. */
function cour_purge(PDO $db, bool $force = false): int {
    $now = time(); $last = (int)(kv_get($db, 'cour_purge_at') ?? 0);
    if (!$force && $now - $last < 6 * 3600) return 0;
    kv_set($db, 'cour_purge_at', (string)$now);
    $cut = cour_purge_before(date('Y-m-d'), (int)cour_settings()['keep_months']);
    $q = $db->prepare("UPDATE cour_photo p JOIN cour_entry e ON e.id = p.entry_id SET p.bytes = NULL, p.purged_at = NOW()
                       WHERE p.bytes IS NOT NULL AND e.status IN ('handed','returned','refused','dispatched') AND COALESCE(e.handed_at, e.dispatched_at, e.closed_at) < ?");
    $q->execute([$cut . ' 00:00:00']); $n = $q->rowCount();
    if ($n) audit(null, 'cour_photo_purge', $n . ' photos');
    return $n;
}

/* ---------------- reads ---------------- */

function cour_list(PDO $db, ?array $scope, array $f = [], int $limit = 400): array {
    [$w, $p] = cour_scope_sql($scope); $where = [$w];
    if (in_array($f['dir'] ?? '', ['in', 'out'], true)) { $where[] = 'e.dir = ?'; $p[] = $f['dir']; }
    if (isset(COUR_STATUS[$f['status'] ?? ''])) { $where[] = 'e.status = ?'; $p[] = $f['status']; }
    if (!empty($f['from'])) { $where[] = 'e.at >= ?'; $p[] = $f['from'] . ' 00:00:00'; }
    if (!empty($f['to'])) { $where[] = 'e.at <= ?'; $p[] = $f['to'] . ' 23:59:59'; }
    if (!empty($f['branch'])) { $where[] = 'e.branch_id = ?'; $p[] = (int)$f['branch']; }
    if (($q = trim((string)($f['q'] ?? ''))) !== '') { $l = '%' . addcslashes($q, '\\%_') . '%'; $where[] = '(e.entry_no LIKE ? OR e.awb LIKE ? OR e.party_name LIKE ? OR e.emp_name LIKE ? OR e.emp_code LIKE ? OR e.addr_to LIKE ? OR e.reference LIKE ?)'; array_push($p, $l, $l, $l, $l, $l, $l, $l); }
    $s = $db->prepare('SELECT e.* FROM cour_entry e WHERE ' . implode(' AND ', $where) . ' ORDER BY e.id DESC LIMIT ' . max(1, min(5000, $limit))); $s->execute($p);
    return $s->fetchAll();
}
function cour_desk(PDO $db, ?array $scope, int $branch = 0): array {
    $f = $branch ? ['branch' => $branch] : []; $lim = (int)cour_settings()['pending_hours']; $now = time();
    $wait = array_map(fn($e) => $e + cour_flags($e, $lim, $now), array_reverse(cour_list($db, $scope, $f + ['dir' => 'in', 'status' => 'received'], 500)));
    $booked = array_reverse(cour_list($db, $scope, $f + ['dir' => 'out', 'status' => 'booked'], 500));
    [$w, $p] = cour_scope_sql($scope); if ($branch) { $w .= ' AND e.branch_id = ?'; $p[] = $branch; } $d = date('Y-m-d') . ' 00:00:00';
    $c = function (string $cond) use ($db, $w, $p, $d) { $s = $db->prepare("SELECT COUNT(*) FROM cour_entry e WHERE $w AND $cond"); $s->execute([...$p, $d]); return (int)$s->fetchColumn(); };
    return ['waiting' => $wait, 'late' => count(array_filter($wait, fn($e) => $e['late'])), 'booked' => $booked, 'in_today' => $c("e.dir = 'in' AND e.at >= ?"),
            'handed_today' => $c('e.handed_at >= ?'), 'out_today' => $c("e.dir = 'out' AND e.at >= ?"), 'dispatched_today' => $c('e.dispatched_at >= ?')];
}
/** The login's own parcels (addressee, sender, or collected by them), newest first. */
function cour_mine(PDO $db, array $u, int $limit = 100): array {
    $code = strtoupper(trim((string)($u['emp_code'] ?? ''))); if ($code === '') return [];
    $s = $db->prepare('SELECT * FROM cour_entry WHERE emp_code = ? OR taken_code = ? ORDER BY id DESC LIMIT ' . max(1, min(500, $limit))); $s->execute([$code, $code]);
    return $s->fetchAll();
}
/** Inward parcels still at reception for the login's own code: count and newest id (for the "Courier received" voice). Reads only. */
function cour_waiting_mine(PDO $db, array $u): array {
    $code = strtoupper(trim((string)($u['emp_code'] ?? ''))); if ($code === '') return ['n' => 0, 'last' => 0];
    try { $s = $db->prepare("SELECT COUNT(*), COALESCE(MAX(id), 0) FROM cour_entry WHERE dir = 'in' AND status = 'received' AND emp_code = ?"); $s->execute([$code]); [$n, $m] = $s->fetch(PDO::FETCH_NUM); }
    catch (PDOException $e) { return ['n' => 0, 'last' => 0]; }
    return ['n' => (int)$n, 'last' => (int)$m];
}
function cour_corrections(PDO $db, int $id): array { $s = $db->prepare('SELECT c.*, u.name AS by_name FROM cour_correction c LEFT JOIN users u ON u.id = c.by_user WHERE c.entry_id = ? ORDER BY c.id'); $s->execute([$id]); return $s->fetchAll(); }
function cour_csv_cell($v): string { $s = (string)$v; if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) $s = "'" . $s; return '"' . str_replace('"', '""', $s) . '"'; }
