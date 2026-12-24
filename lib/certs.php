<?php
// Certifications & expiry — licences, permits and certificates people hold, with the date each one ends. HR keeps them in
// branch scope and never their own; the person sees their own. Reminders go out once per step before the end and once
// when it has ended. Pure functions first.
declare(strict_types=1);
require_once __DIR__ . '/employees.php';

const CRT_FILE_BYTES = 5 * 1024 * 1024;
const CRT_FIELDS = ['kind' => 'Certificate', 'number' => 'Number', 'issued_by' => 'Issued by', 'issued_on' => 'Issued on', 'expires_on' => 'Ends on', 'note' => 'Note'];
const CRT_DEFAULTS = ['edit_roles' => ['SUPERADMIN', 'HRMANAGER', 'HROPS'], 'alert_days' => [60, 30, 7],
    'kinds' => ['Driving licence', 'Equipment operator licence', 'Electrical licence', 'Medical fitness certificate', 'Safety training', 'First-aid certificate', 'Professional registration', 'Passport', 'Visa', 'Work permit']];

function crt_settings(): array { $s = module_states()['certs']['settings'] ?? []; return array_replace(CRT_DEFAULTS, array_intersect_key($s, CRT_DEFAULTS)); }

/** Settings from the form. Pure. @return array{0:array,1:list<string>} */
function crt_settings_check(array $in, array $roles): array {
    $e = []; $o = ['edit_roles' => array_values(array_intersect(array_keys($roles), (array)($in['edit_roles'] ?? [])))];
    if (!$o['edit_roles']) $e[] = 'Pick at least one role that keeps the certificates.';
    $d = array_values(array_unique(array_filter(array_map('intval', preg_split('/[^0-9]+/', (string)($in['alert_days'] ?? '')) ?: []), fn($n) => $n >= 1 && $n <= 365)));
    rsort($d); $o['alert_days'] = array_slice($d, 0, 5);
    if (!$d) $e[] = 'Reminder days: numbers from 1 to 365, like 60, 30, 7.';
    $k = [];
    foreach (preg_split('/\R/u', (string)($in['kinds'] ?? '')) ?: [] as $l) if (($l = crt_text($l, 80)) !== '') $k[mb_strtolower($l)] ??= $l;
    $o['kinds'] = array_slice(array_values($k), 0, 60) ?: CRT_DEFAULTS['kinds'];
    return [$o, $e];
}
function crt_text($v, int $max): string { return mb_substr(trim((string)preg_replace('/\s+/u', ' ', strip_tags((string)$v))), 0, $max); }

/** none (does not end) | ok | soon | ended, with the days left (minus = ended). Pure. */
function crt_state(?string $end, string $today, int $soon): array {
    if (!$end) return ['none', null];
    $d = (int)round((strtotime($end . ' 12:00') - strtotime($today . ' 12:00')) / 86400);
    return [$d < 0 ? 'ended' : ($d <= $soon ? 'soon' : 'ok'), $d];
}
/** The reminder step a certificate is in: the smallest step it fits, 0 once ended, null when nothing is due. Pure. */
function crt_step(?string $end, string $today, array $steps): ?int {
    if (!$end || !$steps) return null;
    [$st, $d] = crt_state($end, $today, max($steps));
    if ($st === 'ended') return 0;
    if ($st !== 'soon') return null;
    return min(array_filter($steps, fn($s) => $d <= $s));
}
/** Clean one certificate. Pure. $kinds = the list in settings; anything else is typed under "Other". */
function crt_check(array $in, array $kinds): array {
    $k = crt_text($in['kind'] ?? '', 80);
    if ($k === '_other') $k = crt_text($in['kind_other'] ?? '', 80);
    elseif ($k !== '' && !in_array($k, $kinds, true) && $k !== ($in['_was'] ?? null)) $k = '';
    if ($k === '') throw new InvalidArgumentException('Say which certificate it is.');
    $o = ['kind' => $k, 'number' => crt_text($in['number'] ?? '', 60), 'issued_by' => crt_text($in['issued_by'] ?? '', 120), 'note' => crt_text($in['note'] ?? '', 400)];
    foreach (['issued_on' => 'Issued on', 'expires_on' => 'Ends on'] as $f => $l) {
        $v = trim((string)($in[$f] ?? ''));
        if ($v !== '' && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1]))) throw new InvalidArgumentException("$l: not a date.");
        $o[$f] = $v !== '' ? $v : null;
    }
    if ($o['issued_on'] && $o['expires_on'] && $o['expires_on'] < $o['issued_on']) throw new InvalidArgumentException('It ends before it was issued — check the dates.');
    return $o;
}
/** File type by its own bytes. Pure. */
function crt_mime(string $b): ?string {
    if (str_starts_with($b, '%PDF-')) return 'application/pdf';
    if (str_starts_with($b, "\xFF\xD8\xFF")) return 'image/jpeg';
    if (str_starts_with($b, "\x89PNG\r\n\x1a\n")) return 'image/png';
    return str_starts_with($b, 'RIFF') && substr($b, 8, 4) === 'WEBP' ? 'image/webp' : null;
}

// ---------- database ----------

function crt_can(array $u): bool { return has_role($u, ...crt_settings()['edit_roles']); }
/** May this login keep this person's certificates? In scope, and never their own. */
function crt_may(array $u, ?array $emp): bool { return $emp && crt_can($u) && emp_in_scope($u, $emp) && strcasecmp((string)($u['emp_code'] ?? ''), (string)$emp['code']) !== 0; }
function crt_emp(PDO $db, int $id): ?array { $s = $db->prepare('SELECT * FROM employee WHERE id = ?'); $s->execute([$id]); return $s->fetch() ?: null; }
function crt_get(PDO $db, int $id): ?array { $s = $db->prepare('SELECT * FROM emp_cert WHERE id = ?'); $s->execute([$id]); return $s->fetch() ?: null; }
function crt_log(PDO $db, int $id, string $a, array $f, int $uid): void { $db->prepare('INSERT INTO emp_cert_log (cert_id, action, fields, by_user) VALUES (?,?,?,?)')->execute([$id, $a, mb_substr(implode(', ', $f), 0, 300), $uid]); }

/** Add or change a certificate, with its scan when given. Returns the id. */
function crt_save(PDO $db, array $u, int $id, int $empId, array $in, ?string $bytes): int {
    $old = $id ? crt_get($db, $id) : null;
    if ($id && (!$old || $old['off_at'] !== null)) throw new RuntimeException('Certificate not found.');
    if ($old) $empId = (int)$old['emp_id'];
    if (!crt_may($u, crt_emp($db, $empId))) throw new RuntimeException('You cannot keep certificates for this person.');
    if ($bytes !== null) {
        if (strlen($bytes) > CRT_FILE_BYTES) throw new RuntimeException('The scan can be up to 5 MB.');
        $mime = crt_mime($bytes) ?? throw new RuntimeException('The scan must be a PDF or a picture (JPEG, PNG, WebP).');
    }
    $c = crt_check(['_was' => $old['kind'] ?? null] + $in, crt_settings()['kinds']);
    $db->beginTransaction();
    try {
        if ($old) {
            $ch = array_values(array_filter(array_keys($c), fn($k) => (string)$c[$k] !== (string)$old[$k]));
            if ($ch) $db->prepare('UPDATE emp_cert SET ' . implode(', ', array_map(fn($k) => "$k = ?", $ch)) . ' WHERE id = ?')->execute([...array_map(fn($k) => $c[$k], $ch), $id]);
        } else {
            $ch = [];
            $db->prepare('INSERT INTO emp_cert (emp_id, created_by, ' . implode(', ', array_keys($c)) . ') VALUES (?, ?' . str_repeat(', ?', count($c)) . ')')->execute([$empId, (int)$u['id'], ...array_values($c)]);
            $id = (int)$db->lastInsertId();
        }
        if ($bytes !== null) {
            $db->prepare('INSERT INTO emp_cert_file (cert_id, mime, size, data, created_by) VALUES (?,?,?,?,?)')->execute([$id, $mime, strlen($bytes), $bytes, (int)$u['id']]);
            $db->prepare('UPDATE emp_cert SET file_id = ? WHERE id = ?')->execute([(int)$db->lastInsertId(), $id]); $ch[] = 'scan';
        }
        if (!$old || $ch) crt_log($db, $id, $old ? 'edit' : 'add', $ch, (int)$u['id']);
        $db->commit();
    } catch (Throwable $e) { $db->rollBack(); throw $e; }
    audit((int)$u['id'], 'crt_' . ($old ? 'edit' : 'add'), '#' . $id . ' ' . implode(',', $ch));
    return $id;
}

/** Switch a wrong certificate off with a reason, or back on. */
function crt_switch(PDO $db, array $u, int $id, bool $on, string $reason): void {
    $c = crt_get($db, $id);
    if (!$c || !crt_may($u, crt_emp($db, (int)$c['emp_id']))) throw new RuntimeException('Certificate not found.');
    if (!$on && trim($reason) === '') throw new RuntimeException('Say why.');
    $db->prepare('UPDATE emp_cert SET off_at = ' . ($on ? 'NULL' : 'NOW()') . ', off_by = ?, off_reason = ? WHERE id = ?')->execute([$on ? null : (int)$u['id'], $on ? '' : crt_text($reason, 300), $id]);
    crt_log($db, $id, $on ? 'on' : 'off', [], (int)$u['id']);
    audit((int)$u['id'], $on ? 'crt_on' : 'crt_off', '#' . $id);
}

function crt_of(PDO $db, int $empId, bool $withOff = false): array {
    $s = $db->prepare('SELECT * FROM emp_cert WHERE emp_id = ?' . ($withOff ? '' : ' AND off_at IS NULL') . ' ORDER BY off_at IS NOT NULL, expires_on IS NULL, expires_on, id'); $s->execute([$empId]); return $s->fetchAll();
}

/** Live certificates of people on the roll in this login's scope, soonest end first. $f: q, kind, state. */
function crt_list(PDO $db, array $u, string $today, array $f = []): array {
    $soon = max(crt_settings()['alert_days']); $o = [];
    foreach ($db->query('SELECT c.*, e.code, e.name, e.branch_id, e.department, e.active, e.last_day, e.resign_date FROM emp_cert c JOIN employee e ON e.id = c.emp_id WHERE c.off_at IS NULL ORDER BY c.expires_on IS NULL, c.expires_on, e.name') as $r) {
        if (!(int)$r['active'] || emp_status($r, $today) === 'left' || !emp_in_scope($u, $r)) continue;
        [$r['state'], $r['days']] = crt_state($r['expires_on'], $today, $soon);
        if (($f['kind'] ?? '') !== '' && $r['kind'] !== $f['kind']) continue;
        if (($f['state'] ?? '') !== '' && $r['state'] !== $f['state']) continue;
        if (($q = trim((string)($f['q'] ?? ''))) !== '' && mb_stripos($r['name'] . ' ' . $r['code'] . ' ' . $r['department'], $q) === false) continue;
        $o[] = $r;
    }
    return $o;
}
/** Ended or ending soon, for the home page. */
function crt_waiting(PDO $db, array $u): int { return crt_can($u) ? count(array_filter(crt_list($db, $u, date('Y-m-d')), fn($r) => in_array($r['state'], ['ended', 'soon'], true))) : 0; }

/** The scan, for its keeper or the person. [bytes, mime] or null. */
function crt_file(PDO $db, array $u, int $id): ?array {
    $c = crt_get($db, $id); $e = $c ? crt_emp($db, (int)$c['emp_id']) : null;
    if (!$c || !$c['file_id'] || !$e) return null;
    $own = (string)($u['emp_code'] ?? '') !== '' && strcasecmp((string)$u['emp_code'], (string)$e['code']) === 0 && $c['off_at'] === null;
    if (!$own && !(module_allowed($u, 'certs') && crt_may($u, $e))) return null;
    $s = $db->prepare('SELECT data, mime FROM emp_cert_file WHERE id = ? AND cert_id = ?'); $s->execute([(int)$c['file_id'], $id]); $r = $s->fetch();
    return $r ? [is_resource($r['data']) ? (string)stream_get_contents($r['data']) : (string)$r['data'], (string)$r['mime']] : null;
}

/** Reminders: once per step for the keepers (in their branches) and the person. Leavers are skipped. Returns notices sent. */
function crt_alert_tick(PDO $db, string $today): int {
    $S = crt_settings(); $n = 0; $keep = null;
    $s = $db->prepare('SELECT e.*, c.id AS cert_id, c.kind, c.expires_on FROM emp_cert c JOIN employee e ON e.id = c.emp_id WHERE c.off_at IS NULL AND e.active = 1 AND c.expires_on IS NOT NULL AND c.expires_on <= DATE_ADD(?, INTERVAL ? DAY)');
    $s->execute([$today, max($S['alert_days'])]);
    $ins = $db->prepare('INSERT IGNORE INTO emp_cert_alert (cert_id, expires_on, days) VALUES (?,?,?)');
    foreach ($s->fetchAll() as $r) {
        if (emp_status($r, $today) === 'left' || ($step = crt_step($r['expires_on'], $today, $S['alert_days'])) === null) continue;
        $ins->execute([$r['cert_id'], $r['expires_on'], $step]); if (!$ins->rowCount()) continue;
        if ($keep === null) {
            $q = $db->prepare('SELECT DISTINCT u.id, u.emp_code, u.is_owner FROM users u LEFT JOIN user_role r ON r.user_id = u.id WHERE u.active = 1 AND (r.role_code IN (' . implode(',', array_fill(0, count($S['edit_roles']), '?')) . ')' . (in_array('SUPERADMIN', $S['edit_roles'], true) ? ' OR u.is_owner = 1' : '') . ')');
            $q->execute($S['edit_roles']);
            $keep = array_map(fn($k) => $k + ['roles' => user_roles((int)$k['id'], (bool)$k['is_owner']), 'branches' => user_branch_ids((int)$k['id'])], $q->fetchAll());
            $keep = array_values(array_filter($keep, fn($k) => module_allowed($k, 'certs')));
        }
        $when = date('j M Y', strtotime((string)$r['expires_on'])); $end = $step === 0 ? "ended on $when" : "ends on $when";
        foreach ($keep as $k) if (crt_may($k, $r)) { notify_user($db, (int)$k['id'], 'certs', $step === 0 ? 'Certificate ended' : 'Certificate ending', $r['name'] . ' · ' . $r['kind'] . ' ' . $end, 'modules/certs/index.php?e=' . (int)$r['id']); $n++; }
        $q = $db->prepare("SELECT id FROM users WHERE active = 1 AND emp_code <> '' AND emp_code = ?"); $q->execute([$r['code']]);
        foreach ($q->fetchAll() as $o) { notify_user($db, (int)$o['id'], 'certs', $step === 0 ? 'Your certificate ended' : 'Your certificate is ending', $r['kind'] . ' ' . $end . '. Please renew it and give HR the new copy.', 'modules/certs/mine.php'); $n++; }
    }
    return $n;
}
