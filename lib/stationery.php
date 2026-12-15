<?php
// Stationery requests (ported from the reference build's stationery requisition). A login linked to an employee raises
// its own request (item lines from the catalogue or typed, quantity, needed by, purpose) and follows it on mine.php.
// Approval: when the Approval matrix module is on and a rule matches type `stationery`, the request waits there (the
// maker is never their own approver) and its decision is reflected back here; with no rule an approver role decides on
// the desk. The store then issues (what was really given per line). Nobody decides their own request. Nothing is
// deleted: a request is withdrawn or rejected with its reason kept. Audit `stn_` is chained.
declare(strict_types=1);

const STN_STATUS = ['pending' => 'Waiting for approval', 'approved' => 'Approved — to issue', 'rejected' => 'Not approved', 'issued' => 'Issued', 'withdrawn' => 'Withdrawn'];
const STN_LINES_MAX = 20;
const STN_DEFAULTS = ['approve_roles' => ['SUPERADMIN', 'HRMANAGER', 'HROPS'], 'issue_roles' => ['SUPERADMIN', 'HRMANAGER', 'STORE'],
    'catalogue' => "Pen (blue)\nPen (black)\nPencil\nEraser\nNotebook\nA4 paper (ream)\nStapler\nStapler pins\nFile folder\nHighlighter\nSticky notes\nEnvelope\nMarker\nCalculator", 'qty_max' => 200];

/* ---------------- settings, rights (pure where possible) ---------------- */

function stn_lines_of(string $t, int $max = 200): array { $o = []; foreach (preg_split('/\R/', $t) as $l) { $l = mb_substr(trim($l), 0, 80); if ($l !== '' && !in_array($l, $o, true)) $o[] = $l; } return array_slice($o, 0, $max); }
function stn_settings(): array { $s = module_states()['stationery']['settings'] ?? []; return array_replace(STN_DEFAULTS, array_intersect_key(is_array($s) ? $s : [], STN_DEFAULTS)); }
function stn_settings_check(array $in, array $roles): array {
    $o = []; $e = [];
    foreach (['approve_roles' => 'approving', 'issue_roles' => 'issuing'] as $k => $l) { $o[$k] = array_values(array_intersect(array_keys($roles), (array)($in[$k] ?? []))); if (!$o[$k]) $e[] = "Pick at least one role for $l."; }
    $o['catalogue'] = implode("\n", stn_lines_of((string)($in['catalogue'] ?? '')));
    $o['qty_max'] = max(1, min(10000, (int)($in['qty_max'] ?? 200)));
    return [$o, $e];
}
function stn_roles(array $u): array { return user_roles((int)$u['id'], !empty($u['is_owner'])); }
function stn_rights_for(array $roles, array $set): array {
    $h = fn(array $l) => (bool)array_intersect($roles, $l);
    return ['approve' => $h($set['approve_roles']), 'issue' => $h($set['issue_roles']), 'configure' => (bool)array_intersect($roles, ['SUPERADMIN', 'HRMANAGER'])];
}
function stn_rights(array $u): array { return stn_rights_for(stn_roles($u), stn_settings()); }
function stn_scope(array $u): ?array { if (array_intersect(stn_roles($u), ['SUPERADMIN', 'CEO'])) return null; $t = array_map('intval', $u['branches'] ?? []); return $t ?: null; }
function stn_in(?array $scope, ?int $b): bool { return $scope === null || ($b !== null && in_array($b, $scope, true)); }
function stn_clean($s, int $max): string { return mb_substr(trim((string)preg_replace('/\s+/u', ' ', strip_tags((string)$s))), 0, $max); }

/** Item lines from a posted form: [item, unit, qty, remarks], blanks skipped. Pure. Returns [lines, error]. */
function stn_lines_input(array $in, int $qtyMax): array {
    $o = [];
    foreach ((array)($in['item'] ?? []) as $i => $item) {
        $item = stn_clean($item, 80); $qty = (int)(($in['qty'] ?? [])[$i] ?? 0);
        if ($item === '' && $qty === 0) continue;
        if ($item === '') return [[], 'Name the item on every line with a quantity.'];
        if ($qty <= 0 || $qty > $qtyMax) return [[], "Quantity for $item must be 1 to $qtyMax."];
        $o[] = ['item' => $item, 'unit' => stn_clean(($in['unit'] ?? [])[$i] ?? 'pcs', 12) ?: 'pcs', 'qty' => $qty, 'remarks' => stn_clean(($in['remarks'] ?? [])[$i] ?? '', 160)];
    }
    if (!$o) return [[], 'Add at least one item.'];
    if (count($o) > STN_LINES_MAX) return [[], 'Up to ' . STN_LINES_MAX . ' lines on one request.'];
    return [$o, ''];
}
/** What may happen to a request now, for this login. Pure. */
function stn_can(array $r, int $uid, array $rights, bool $inMatrix, bool $cleared): array {
    $own = (int)$r['user_id'] === $uid;
    return ['withdraw' => $own && $r['status'] === 'pending' && !$inMatrix,
            'decide' => !$own && $rights['approve'] && $r['status'] === 'pending' && (!$inMatrix || $cleared),
            'issue' => !$own && $rights['issue'] && $r['status'] === 'approved'];
}
/** Issued quantities: blank = as asked, never more than asked, at least one line given. Pure. */
function stn_issue_check(array $lines, array $given): array {
    $o = []; $any = false;
    foreach ($lines as $l) { $raw = $given[$l['id']] ?? ''; $g = $raw === '' ? (int)$l['qty'] : (int)$raw;
        if ($g < 0 || $g > (int)$l['qty']) return [[], 'Give 0 to ' . (int)$l['qty'] . ' for ' . $l['item'] . '.'];
        $o[(int)$l['id']] = $g; if ($g > 0) $any = true; }
    return $any ? [$o, ''] : [[], 'Nothing given — reject or withdraw the request instead.'];
}
function stn_no(string $fy, int $n): string { return 'STN/' . $fy . '/' . str_pad((string)$n, 4, '0', STR_PAD_LEFT); }

/* ---------------- approval matrix ---------------- */

function stn_appr_lib(): bool { if (!function_exists('module_on') || !module_on('approvals')) return false; require_once __DIR__ . '/approvals.php'; return true; }
function stn_appr_ctx(array $r): array {
    return ['ref_kind' => 'stn_req', 'ref_id' => (string)$r['id'], 'title' => $r['req_no'] . ' · Stationery · ' . $r['emp_name'], 'link' => 'modules/stationery/index.php?view=one&id=' . (int)$r['id'],
            'branch' => $r['branch_id'] !== null ? (int)$r['branch_id'] : null, 'amount' => null, 'maker' => (int)$r['user_id']];
}
function stn_appr_req(PDO $db, int $id): ?array { if (!stn_appr_lib()) return null; try { return appr_request_for($db, 'stn_req', (string)$id); } catch (Throwable $e) { return null; } }
function stn_appr_begin(PDO $db, array $r): bool {
    if (!stn_appr_lib()) return false;
    try { return appr_begin($db, 'stationery', stn_appr_ctx($r))['engaged']; } catch (Throwable $e) { error_log('stn appr: ' . $e->getMessage()); return false; }
}
/** Bring matrix decisions back onto pending requests (only while still pending). Returns how many changed. */
function stn_reconcile(PDO $db, ?int $id = null): int {
    if (!stn_appr_lib()) return 0; $n = 0;
    try {
        $q = $db->prepare("SELECT r.id, a.status FROM stn_req r JOIN approval_request a ON a.ref_kind = 'stn_req' AND a.ref_id = CAST(r.id AS CHAR) WHERE r.status = 'pending' AND a.status IN ('approved','rejected','returned')" . ($id ? ' AND r.id = ?' : ''));
        $q->execute($id ? [$id] : []);
        foreach ($q->fetchAll() as $x) {
            $ok = $x['status'] === 'approved';
            $u = $db->prepare("UPDATE stn_req SET status = ?, decided_at = NOW(), decide_note = ? WHERE id = ? AND status = 'pending'");
            $u->execute([$ok ? 'approved' : 'rejected', $ok ? 'Cleared in the approval matrix' : 'Not approved in the approval matrix', (int)$x['id']]);
            if ($u->rowCount()) { $n++; audit(null, 'stn_matrix_' . ($ok ? 'approved' : 'rejected'), '#' . $x['id']); stn_tell($db, (int)$x['id'], $ok ? 'Stationery request approved' : 'Stationery request not approved'); }
        }
    } catch (Throwable $e) { error_log('stn reconcile: ' . $e->getMessage()); }
    return $n;
}

/* ---------------- reads ---------------- */

function stn_get(PDO $db, int $id): ?array { $s = $db->prepare('SELECT r.*, d.name AS decided_name, i.name AS issued_name FROM stn_req r LEFT JOIN users d ON d.id = r.decided_by LEFT JOIN users i ON i.id = r.issued_by WHERE r.id = ?'); $s->execute([$id]); return $s->fetch() ?: null; }
function stn_req_lines(PDO $db, int $id): array { $s = $db->prepare('SELECT * FROM stn_line WHERE req_id = ? ORDER BY id'); $s->execute([$id]); return $s->fetchAll(); }
function stn_list(PDO $db, ?array $scope, array $f = [], int $limit = 400): array {
    $w = ['1=1']; $p = [];
    if ($scope !== null) { if (!$scope) return []; $w[] = 'r.branch_id IN (' . implode(',', array_fill(0, count($scope), '?')) . ')'; array_push($p, ...$scope); }
    if (isset(STN_STATUS[$f['status'] ?? ''])) { $w[] = 'r.status = ?'; $p[] = $f['status']; }
    if (!empty($f['from'])) { $w[] = 'r.created_at >= ?'; $p[] = $f['from'] . ' 00:00:00'; }
    if (!empty($f['to'])) { $w[] = 'r.created_at <= ?'; $p[] = $f['to'] . ' 23:59:59'; }
    if (($q = trim((string)($f['q'] ?? ''))) !== '') { $l = '%' . addcslashes($q, '\\%_') . '%'; $w[] = '(r.req_no LIKE ? OR r.emp_name LIKE ? OR r.emp_code LIKE ? OR r.dept LIKE ?)'; array_push($p, $l, $l, $l, $l); }
    $s = $db->prepare('SELECT r.*, (SELECT COUNT(*) FROM stn_line l WHERE l.req_id = r.id) AS n_lines FROM stn_req r WHERE ' . implode(' AND ', $w) . ' ORDER BY r.id DESC LIMIT ' . max(1, min(5000, $limit)));
    $s->execute($p); return $s->fetchAll();
}
function stn_mine(PDO $db, int $uid): array { $s = $db->prepare('SELECT * FROM stn_req WHERE user_id = ? ORDER BY id DESC LIMIT 100'); $s->execute([$uid]); return $s->fetchAll(); }
/** Waiting counts for the home: to approve (not own, not held in the matrix) and to issue. Never creates tables. */
function stn_waiting(PDO $db, array $u): array {
    $R = stn_rights($u); $o = ['approve' => 0, 'issue' => 0]; if (!$R['approve'] && !$R['issue']) return $o;
    try {
        $held = [];
        if ($R['approve'] && stn_appr_lib()) { try { foreach ($db->query("SELECT ref_id FROM approval_request WHERE ref_kind = 'stn_req' AND status = 'open'") as $r) $held[(int)$r['ref_id']] = 1; } catch (Throwable $e) {} }
        foreach (stn_list($db, stn_scope($u), [], 2000) as $r) {
            if ((int)$r['user_id'] === (int)$u['id']) continue;
            if ($R['approve'] && $r['status'] === 'pending' && !isset($held[(int)$r['id']])) $o['approve']++;
            if ($R['issue'] && $r['status'] === 'approved') $o['issue']++;
        }
    } catch (PDOException $e) {}
    return $o;
}

/* ---------------- writes ---------------- */

function stn_tell(PDO $db, int $id, string $title): void {
    if (!module_on('notify')) return; require_once __DIR__ . '/push.php';
    try { $r = stn_get($db, $id); if ($r) notify_user($db, (int)$r['user_id'], 'stationery', $title, $r['req_no'], 'modules/stationery/mine.php'); } catch (Throwable $e) { error_log('stn notice: ' . $e->getMessage()); }
}
function stn_next_no(PDO $db): string {
    $start = max(1, min(12, (int)(org('fy_start_month') ?: 1))); $d = date('Y-m-d');
    $y = (int)substr($d, 0, 4); $m = (int)substr($d, 5, 2); $f = $m >= $start ? $y : $y - 1; $fy = $start === 1 ? (string)$f : $f . '-' . substr((string)($f + 1), 2);
    $db->prepare('INSERT INTO stn_seq (fy, last) VALUES (?, 0) ON DUPLICATE KEY UPDATE fy = fy')->execute([$fy]);
    $s = $db->prepare('SELECT last FROM stn_seq WHERE fy = ? FOR UPDATE'); $s->execute([$fy]); $n = (int)$s->fetchColumn() + 1;
    $db->prepare('UPDATE stn_seq SET last = ? WHERE fy = ?')->execute([$n, $fy]);
    return stn_no($fy, $n);
}
/** The login raises its own request. Returns the id. */
function stn_create(PDO $db, array $u, array $in): int {
    $uid = (int)$u['id']; $code = strtoupper(trim((string)($u['emp_code'] ?? '')));
    if ($code === '') throw new RuntimeException('Your login is not linked to an employee record — ask HR.');
    $tok = preg_match('/^[a-f0-9]{32}$/', (string)($in['form_token'] ?? '')) ? (string)$in['form_token'] : null;
    if ($tok) { $q = $db->prepare('SELECT id FROM stn_req WHERE form_token = ?'); $q->execute([$tok]); if ($x = $q->fetchColumn()) return (int)$x; }
    [$lines, $err] = stn_lines_input($in, (int)stn_settings()['qty_max']); if ($err) throw new RuntimeException($err);
    $need = (string)($in['needed_by'] ?? ''); if ($need !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $need) || $need < date('Y-m-d'))) throw new RuntimeException('"Needed by" cannot be in the past.');
    $e = $db->prepare('SELECT name, department, branch_id FROM employee WHERE code = ?'); $e->execute([$code]); $emp = $e->fetch() ?: ['name' => $u['name'] ?? '', 'department' => '', 'branch_id' => null];
    $db->beginTransaction();
    try {
        $no = stn_next_no($db);
        $db->prepare('INSERT INTO stn_req (req_no, user_id, emp_code, emp_name, branch_id, dept, needed_by, purpose, form_token) VALUES (?,?,?,?,?,?,?,?,?)')
           ->execute([$no, $uid, $code, (string)$emp['name'], $emp['branch_id'] !== null ? (int)$emp['branch_id'] : null, (string)$emp['department'], $need ?: null, stn_clean($in['purpose'] ?? '', 255), $tok]);
        $id = (int)$db->lastInsertId();
        $ins = $db->prepare('INSERT INTO stn_line (req_id, item, unit, qty, remarks) VALUES (?,?,?,?,?)');
        foreach ($lines as $l) $ins->execute([$id, $l['item'], $l['unit'], $l['qty'], $l['remarks']]);
        $db->commit();
    } catch (Throwable $x) { if ($db->inTransaction()) $db->rollBack(); throw $x; }
    audit($uid, 'stn_create', '#' . $id . ' ' . count($lines) . ' lines');
    stn_appr_begin($db, stn_get($db, $id));      // after the commit: may make tables
    return $id;
}
function stn_withdraw(PDO $db, array $u, int $id): void {
    $r = stn_get($db, $id); if (!$r || (int)$r['user_id'] !== (int)$u['id']) throw new RuntimeException('Request not found.');
    $c = stn_can($r, (int)$u['id'], stn_rights($u), (bool)stn_appr_req($db, $id), false);
    if (!$c['withdraw']) throw new RuntimeException('This request can no longer be withdrawn.');
    $db->prepare("UPDATE stn_req SET status = 'withdrawn' WHERE id = ? AND status = 'pending'")->execute([$id]);
    audit((int)$u['id'], 'stn_withdraw', '#' . $id);
}
function stn_decide(PDO $db, array $u, int $id, bool $ok, string $note): void {
    $uid = (int)$u['id']; $r = stn_get($db, $id); if (!$r || !stn_in(stn_scope($u), $r['branch_id'] !== null ? (int)$r['branch_id'] : null)) throw new RuntimeException('Request not found.');
    $ar = stn_appr_req($db, $id);
    $c = stn_can($r, $uid, stn_rights($u), (bool)$ar, $ar && $ar['status'] === 'approved');
    if ((int)$r['user_id'] === $uid) throw new RuntimeException('Nobody decides their own request.');
    if (!$c['decide']) throw new RuntimeException($ar && $ar['status'] === 'open' ? 'This request is waiting in the approval matrix. ' . appr_note($db, 'stn_req', (string)$id) : 'This request cannot be decided now.');
    $note = stn_clean($note, 255); if (!$ok && $note === '') throw new RuntimeException('Say why it is not approved.');
    $db->prepare("UPDATE stn_req SET status = ?, decided_by = ?, decided_at = NOW(), decide_note = ? WHERE id = ? AND status = 'pending'")->execute([$ok ? 'approved' : 'rejected', $uid, $note, $id]);
    audit($uid, $ok ? 'stn_approve' : 'stn_reject', '#' . $id);
    stn_tell($db, $id, $ok ? 'Stationery request approved' : 'Stationery request not approved');
}
function stn_issue(PDO $db, array $u, int $id, array $given, string $note): void {
    $uid = (int)$u['id']; $r = stn_get($db, $id); if (!$r || !stn_in(stn_scope($u), $r['branch_id'] !== null ? (int)$r['branch_id'] : null)) throw new RuntimeException('Request not found.');
    if (!stn_can($r, $uid, stn_rights($u), false, true)['issue']) throw new RuntimeException((int)$r['user_id'] === $uid ? 'Someone else issues your own request.' : 'Only an approved request is issued.');
    $lines = stn_req_lines($db, $id); [$g, $err] = stn_issue_check($lines, $given); if ($err) throw new RuntimeException($err);
    $db->beginTransaction();
    try {
        $q = $db->prepare('UPDATE stn_line SET issued_qty = ? WHERE id = ? AND req_id = ?'); foreach ($g as $lid => $n) $q->execute([$n, $lid, $id]);
        $up = $db->prepare("UPDATE stn_req SET status = 'issued', issued_by = ?, issued_at = NOW(), issue_note = ? WHERE id = ? AND status = 'approved'"); $up->execute([$uid, stn_clean($note, 255), $id]);
        if (!$up->rowCount()) throw new RuntimeException('Already issued.');
        $db->commit();
    } catch (Throwable $x) { if ($db->inTransaction()) $db->rollBack(); throw $x; }
    audit($uid, 'stn_issue', '#' . $id); stn_tell($db, $id, 'Stationery ready — collect it');
}
function stn_csv_cell($v): string { $s = (string)$v; if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) $s = "'" . $s; return '"' . str_replace('"', '""', $s) . '"'; }
