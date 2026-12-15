<?php
// Uniform, PPE & quarters (ported from the reference build's uniform / PPE / quarters register). One stock line per item
// + size + branch; every movement is a ledger line (opening, received, issued, returned, count adjustment, reversal) and
// stock is the sum of the ledger, never stored — so an issue lowers stock by itself. An issue above stock or a return
// above what the person holds is refused. Every new movement and bed names ON WHOSE INSTRUCTION it was done; entries by a
// confirm-role holder are confirmed at once, the rest wait on "To confirm" (never confirmed by the person who entered
// them). Nothing is deleted: a wrong line is reversed by an opposite line; items and rooms are switched off with a reason;
// a stay is vacated with a date. People = the employee list plus active production workers (code, name, department,
// branch only). The person sees their own kit and bed (mine.php). Audit `unf_` is chained.
declare(strict_types=1);

const UNF_CATS = ['uniform' => 'Uniform', 'ppe' => 'Safety gear (PPE)', 'bag' => 'Bag', 'diary' => 'Diary', 'other' => 'Other'];
const UNF_KINDS = ['open' => 'Opening stock', 'in' => 'Received', 'issue' => 'Issued', 'return' => 'Returned', 'adj' => 'Count adjustment', 'rev' => 'Reversal'];
const UNF_INST_HOW = ['verbal' => 'Told in person', 'phone' => 'Phone', 'message' => 'Message / chat', 'email' => 'Email', 'note' => 'Written note'];
const UNF_PERSON_KINDS = ['emp' => 'Employee', 'worker' => 'Production worker', 'party' => 'Branch / event / other', 'family' => 'Family / not on the list'];
const UNF_DEFAULTS = ['stock_roles' => ['SUPERADMIN', 'HRMANAGER', 'STORE'], 'allot_roles' => ['SUPERADMIN', 'HRMANAGER', 'HROPS', 'STORE'],
    'confirm_roles' => ['SUPERADMIN', 'HRMANAGER', 'CEO'], 'soon_days' => 30];

/* ---------------- settings, rights (pure where possible) ---------------- */

function unf_settings(): array { $s = module_states()['uniform']['settings'] ?? []; return array_replace(UNF_DEFAULTS, array_intersect_key(is_array($s) ? $s : [], UNF_DEFAULTS)); }
function unf_settings_check(array $in, array $roles): array {
    $o = []; $e = [];
    foreach (['stock_roles' => 'adding stock and rooms', 'allot_roles' => 'issuing and beds', 'confirm_roles' => 'confirming others\' entries'] as $k => $l) {
        $o[$k] = array_values(array_intersect(array_keys($roles), (array)($in[$k] ?? []))); if (!$o[$k]) $e[] = "Pick at least one role for $l.";
    }
    $o['soon_days'] = max(1, min(120, (int)($in['soon_days'] ?? 30)));
    return [$o, $e];
}
function unf_rights_for(array $roles, array $set): array {
    $h = fn(array $l) => (bool)array_intersect($roles, $l);
    return ['stock' => $h($set['stock_roles']), 'allot' => $h($set['allot_roles']), 'confirm' => $h($set['confirm_roles']), 'configure' => (bool)array_intersect($roles, ['SUPERADMIN', 'HRMANAGER'])];
}
function unf_roles(array $u): array { return user_roles((int)$u['id'], !empty($u['is_owner'])); }
function unf_rights(array $u): array { return unf_rights_for(unf_roles($u), unf_settings()); }
function unf_need(array $u, string $r): void { if (!unf_rights($u)[$r]) throw new RuntimeException('Your role cannot do this.'); }
/** Branch scope: null = every branch; otherwise the ticked branches (nothing ticked = every branch for these desks). */
function unf_scope(array $u): ?array { if (array_intersect(unf_roles($u), ['SUPERADMIN', 'CEO'])) return null; $t = array_map('intval', $u['branches'] ?? []); return $t ?: null; }
function unf_in(?array $scope, int $b): bool { return $scope === null || in_array($b, $scope, true); }
function unf_scope_sql(?array $scope, string $col): array { if ($scope === null) return ['1=1', []]; if (!$scope) return ['1=0', []]; return [$col . ' IN (' . implode(',', array_fill(0, count($scope), '?')) . ')', $scope]; }
function unf_clean($s, int $max): string { return mb_substr(trim((string)preg_replace('/\s+/u', ' ', strip_tags((string)$s))), 0, $max); }

/** What a movement does to stock and to the person's holding. Pure. $qty is positive; adj takes a sign from $dir. */
function unf_effect(string $kind, int $qty, int $dir = 1): array {
    return match ($kind) {
        'open', 'in' => [$qty, 0],
        'issue' => [-$qty, $qty],
        'return' => [$qty, -$qty],
        'adj' => [$dir < 0 ? -$qty : $qty, 0],
        default => throw new InvalidArgumentException('Unknown movement.'),
    };
}
/** Check a movement against stock and holding. Pure. Returns an error or ''. */
function unf_move_problem(string $kind, int $qty, int $stock, int $holding, string $inst, bool $person): string {
    if (!isset(UNF_KINDS[$kind]) || $kind === 'rev') return 'Pick what happened.';
    if ($qty <= 0 || $qty > 100000) return 'Give a quantity above 0.';
    if (trim($inst) === '') return 'Say on whose instruction this was done.';
    if (in_array($kind, ['issue', 'return'], true) && !$person) return 'Pick the person (or the branch / event) it went to.';
    if ($kind === 'issue' && $qty > $stock) return "Only $stock in stock — receive more first.";
    if ($kind === 'return' && $qty > $holding) return "They hold only $holding of this item.";
    return '';
}
/** The reversal of a ledger line: opposite stock and holding. Pure. */
function unf_reverse_of(array $m): array { return [-(int)$m['delta'], -(int)$m['hold']]; }
/** A reversal must not push stock or a holding below zero. Pure. */
function unf_reverse_problem(array $m, int $stock, int $holding): string {
    if (!empty($m['reversed_by'])) return 'This line is already reversed.';
    if ($m['kind'] === 'rev') return 'A reversal cannot be reversed — enter the movement again.';
    [$d, $h] = unf_reverse_of($m);
    if ($stock + $d < 0) return 'Reversing this would take stock below zero.';
    if ($m['person_code'] !== '' && $holding + $h < 0) return 'Reversing this would take the person\'s holding below zero.';
    return '';
}
/** Next set due date from the last issue and the item's life. Pure; '' when the item has no life. */
function unf_next_due(string $lastIssue, int $lifeMonths): string { return $lifeMonths > 0 && $lastIssue !== '' ? date('Y-m-d', strtotime(substr($lastIssue, 0, 10) . " +$lifeMonths months")) : ''; }
/** due / soon / '' for a next-set date. Pure. */
function unf_due_state(string $due, string $today, int $soonDays): string {
    if ($due === '') return '';
    if ($due <= $today) return 'due';
    return $due <= date('Y-m-d', strtotime("$today +$soonDays days")) ? 'soon' : '';
}
/** Bed check: room open, a free bed, the person not in another bed. Pure. */
function unf_stay_problem(bool $roomActive, int $beds, int $taken, bool $personHasBed, string $kind, string $name, string $inst): string {
    if (!$roomActive) return 'This room is switched off.';
    if (!isset(UNF_PERSON_KINDS[$kind]) || $kind === 'party') return 'Pick who stays.';
    if (trim($name) === '') return 'Pick the person.';
    if (trim($inst) === '') return 'Say on whose instruction the bed was given.';
    if ($taken >= $beds) return 'No free bed in this room.';
    if ($personHasBed && $kind !== 'family') return 'This person already has a bed — vacate it first.';
    return '';
}
/** The year label for slip numbers ("2026-27", or "2026" for a January start). Pure. */
function unf_fy(string $day, int $start): string {
    $y = (int)substr($day, 0, 4); $m = (int)substr($day, 5, 2); $f = $m >= $start ? $y : $y - 1;
    return $start === 1 ? (string)$f : $f . '-' . substr((string)($f + 1), 2);
}
function unf_slip_no(string $fy, int $n): string { return 'UNI/' . $fy . '/' . str_pad((string)$n, 4, '0', STR_PAD_LEFT); }

/* ---------------- people ---------------- */

/** Employees on the roll and active production workers within the scope: kind, code, name, dept, branch_id. */
function unf_people(PDO $db, ?array $scope, bool $withLeavers = false): array {
    [$w, $p] = unf_scope_sql($scope, 'branch_id');
    $roll = $withLeavers ? '1=1' : 'active = 1 AND (last_day IS NULL OR last_day >= CURDATE())';
    $s = $db->prepare("SELECT 'emp' AS kind, code, name, department AS dept, branch_id, (active = 1 AND (last_day IS NULL OR last_day >= CURDATE())) AS on_roll FROM employee WHERE $roll AND $w ORDER BY name");
    $s->execute($p); $o = $s->fetchAll();
    if (module_on('production')) {
        try { $q = $db->prepare("SELECT 'worker' AS kind, code, name, dept, branch_id, active AS on_roll FROM prd_worker WHERE " . ($withLeavers ? '1=1' : 'active = 1') . " AND $w ORDER BY name"); $q->execute($p);
              $have = array_flip(array_map(fn($r) => strtoupper((string)$r['code']), $o));
              foreach ($q->fetchAll() as $r) if (!isset($have[strtoupper((string)$r['code'])])) $o[] = $r; } catch (Throwable $e) {}
    }
    return $o;
}
/** Find a person by "Name (CODE)", a bare code, or one exact name. Pure. */
function unf_find(array $people, string $typed): ?array {
    $t = trim($typed); if ($t === '') return null;
    if (preg_match('/\(([^()]+)\)\s*$/', $t, $m)) $t = trim($m[1]);
    foreach ($people as $p) if (strcasecmp((string)$p['code'], $t) === 0) return $p;
    $hit = array_values(array_filter($people, fn($p) => mb_strtolower(trim((string)$p['name'])) === mb_strtolower(trim($typed))));
    return count($hit) === 1 ? $hit[0] : null;
}

/* ---------------- reads ---------------- */

function unf_item_get(PDO $db, int $id): ?array { $s = $db->prepare('SELECT * FROM unf_item WHERE id = ?'); $s->execute([$id]); return $s->fetch() ?: null; }
function unf_stock(PDO $db, int $itemId): int { $s = $db->prepare('SELECT COALESCE(SUM(delta), 0) FROM unf_move WHERE item_id = ?'); $s->execute([$itemId]); return (int)$s->fetchColumn(); }
function unf_holding(PDO $db, int $itemId, string $code): int { if ($code === '') return 0; $s = $db->prepare('SELECT COALESCE(SUM(hold), 0) FROM unf_move WHERE item_id = ? AND person_code = ?'); $s->execute([$itemId, $code]); return (int)$s->fetchColumn(); }
/** Stock lines in the scope with stock and issued counts. */
function unf_items(PDO $db, ?array $scope, bool $all = false): array {
    [$w, $p] = unf_scope_sql($scope, 'i.branch_id');
    $s = $db->prepare('SELECT i.*, COALESCE(SUM(m.delta), 0) AS stock, COALESCE(SUM(CASE WHEN m.hold > 0 THEN m.hold ELSE 0 END), 0) AS issued
        FROM unf_item i LEFT JOIN unf_move m ON m.item_id = i.id WHERE ' . $w . ($all ? '' : ' AND i.active = 1') . ' GROUP BY i.id ORDER BY i.active DESC, i.category, i.name, i.size');
    $s->execute($p); return $s->fetchAll();
}
function unf_moves(PDO $db, ?array $scope, array $f = [], int $limit = 500): array {
    [$w, $p] = unf_scope_sql($scope, 'i.branch_id'); $where = [$w];
    if (!empty($f['item'])) { $where[] = 'm.item_id = ?'; $p[] = (int)$f['item']; }
    if (!empty($f['person'])) { $where[] = 'm.person_code = ?'; $p[] = (string)$f['person']; }
    if (!empty($f['kind']) && isset(UNF_KINDS[$f['kind']])) { $where[] = 'm.kind = ?'; $p[] = $f['kind']; }
    if (!empty($f['unconfirmed'])) $where[] = 'm.conf_at IS NULL';
    if (!empty($f['from'])) { $where[] = 'm.on_day >= ?'; $p[] = $f['from']; }
    if (!empty($f['to'])) { $where[] = 'm.on_day <= ?'; $p[] = $f['to']; }
    $s = $db->prepare('SELECT m.*, i.name AS item_name, i.size, i.unit, i.category, i.branch_id, u.name AS by_name, c.name AS conf_name
        FROM unf_move m JOIN unf_item i ON i.id = m.item_id LEFT JOIN users u ON u.id = m.by_user LEFT JOIN users c ON c.id = m.conf_by
        WHERE ' . implode(' AND ', $where) . ' ORDER BY m.id DESC LIMIT ' . max(1, min(5000, $limit)));
    $s->execute($p); return $s->fetchAll();
}
/** What each person holds (issued − returned − reversals) by item, with the last issue day. */
function unf_holdings(PDO $db, ?array $scope, string $code = ''): array {
    [$w, $p] = unf_scope_sql($scope, 'i.branch_id');
    if ($code !== '') { $w .= ' AND m.person_code = ?'; $p[] = $code; }
    $s = $db->prepare("SELECT m.person_code, MAX(m.person_name) AS person_name, MAX(m.person_kind) AS person_kind, i.id AS item_id, i.name AS item_name, i.size, i.unit, i.category, i.life_months, i.branch_id,
        SUM(m.hold) AS held, MAX(CASE WHEN m.kind = 'issue' AND m.reversed_by IS NULL THEN m.on_day END) AS last_issue
        FROM unf_move m JOIN unf_item i ON i.id = m.item_id WHERE m.person_code <> '' AND m.person_kind IN ('emp','worker') AND $w
        GROUP BY m.person_code, i.id HAVING held > 0 ORDER BY person_name, i.name");
    $s->execute($p); return $s->fetchAll();
}
function unf_rooms(PDO $db, ?array $scope, bool $all = false): array {
    [$w, $p] = unf_scope_sql($scope, 'r.branch_id');
    $s = $db->prepare('SELECT r.*, (SELECT COUNT(*) FROM unf_stay s WHERE s.room_id = r.id AND s.till IS NULL) AS taken FROM unf_room r WHERE ' . $w . ($all ? '' : ' AND r.active = 1') . ' ORDER BY r.active DESC, r.block, r.name');
    $s->execute($p); return $s->fetchAll();
}
function unf_room_get(PDO $db, int $id): ?array { $s = $db->prepare('SELECT r.*, (SELECT COUNT(*) FROM unf_stay s WHERE s.room_id = r.id AND s.till IS NULL) AS taken FROM unf_room r WHERE r.id = ?'); $s->execute([$id]); return $s->fetch() ?: null; }
function unf_stays(PDO $db, int $roomId, bool $current = true): array {
    $s = $db->prepare('SELECT s.*, u.name AS by_name, c.name AS conf_name FROM unf_stay s LEFT JOIN users u ON u.id = s.by_user LEFT JOIN users c ON c.id = s.conf_by WHERE s.room_id = ?' . ($current ? ' AND s.till IS NULL' : '') . ' ORDER BY s.till IS NULL DESC, s.since DESC');
    $s->execute([$roomId]); return $s->fetchAll();
}
function unf_bed_of(PDO $db, string $code): ?array {
    if ($code === '') return null;
    $s = $db->prepare('SELECT s.*, r.name AS room_name, r.block, r.branch_id, r.facilities FROM unf_stay s JOIN unf_room r ON r.id = s.room_id WHERE s.person_code = ? AND s.till IS NULL LIMIT 1'); $s->execute([$code]);
    return $s->fetch() ?: null;
}
/** Entries waiting for confirmation in the scope (movements and beds). Never creates tables. */
function unf_unconfirmed(PDO $db, ?array $scope): array {
    try {
        [$w, $p] = unf_scope_sql($scope, 'i.branch_id');
        $m = $db->prepare("SELECT m.*, i.name AS item_name, i.size, i.branch_id, u.name AS by_name FROM unf_move m JOIN unf_item i ON i.id = m.item_id LEFT JOIN users u ON u.id = m.by_user WHERE m.conf_at IS NULL AND $w ORDER BY m.id"); $m->execute($p);
        [$w2, $p2] = unf_scope_sql($scope, 'r.branch_id');
        $s = $db->prepare("SELECT s.*, r.name AS room_name, r.block, r.branch_id, u.name AS by_name FROM unf_stay s JOIN unf_room r ON r.id = s.room_id LEFT JOIN users u ON u.id = s.by_user WHERE s.conf_at IS NULL AND $w2 ORDER BY s.id"); $s->execute($p2);
        return ['moves' => $m->fetchAll(), 'stays' => $s->fetchAll()];
    } catch (PDOException $e) { return ['moves' => [], 'stays' => []]; }
}
function unf_waiting(PDO $db, array $u): int {
    if (!unf_rights($u)['confirm']) return 0;
    $w = unf_unconfirmed($db, unf_scope($u)); $uid = (int)$u['id']; $super = in_array('SUPERADMIN', unf_roles($u), true);
    return count(array_filter([...$w['moves'], ...$w['stays']], fn($r) => $super || (int)$r['by_user'] !== $uid));
}
/** People no longer on the roll who still hold items or a bed. */
function unf_leavers(PDO $db, ?array $scope): array {
    $people = []; foreach (unf_people($db, $scope, true) as $p) $people[strtoupper((string)$p['code'])] = $p;
    $o = [];
    foreach (unf_holdings($db, $scope) as $h) { $p = $people[strtoupper((string)$h['person_code'])] ?? null; if ($p && !(int)$p['on_roll']) $o[$h['person_code']]['items'][] = $h['item_name'] . ($h['size'] !== '' ? ' (' . $h['size'] . ')' : '') . ' × ' . $h['held']; }
    try {
        [$w, $p] = unf_scope_sql($scope, 'r.branch_id');
        $s = $db->prepare("SELECT s.person_code, r.name, r.block FROM unf_stay s JOIN unf_room r ON r.id = s.room_id WHERE s.till IS NULL AND s.person_code <> '' AND $w"); $s->execute($p);
        foreach ($s->fetchAll() as $b) { $pp = $people[strtoupper((string)$b['person_code'])] ?? null; if ($pp && !(int)$pp['on_roll']) $o[$b['person_code']]['bed'] = trim($b['block'] . ' ' . $b['name']); }
    } catch (PDOException $e) {}
    foreach ($o as $c => &$v) { $v['name'] = $people[strtoupper((string)$c)]['name'] ?? $c; } unset($v);
    return $o;
}

/* ---------------- writes ---------------- */

function unf_item_save(PDO $db, array $u, array $in): int {
    unf_need($u, 'stock'); $scope = unf_scope($u); $uid = (int)$u['id'];
    $b = (int)($in['branch_id'] ?? 0); if (!$b || !unf_in($scope, $b)) throw new RuntimeException('Pick a branch you look after.');
    $cat = (string)($in['category'] ?? ''); if (!isset(UNF_CATS[$cat])) throw new RuntimeException('Pick a category.');
    $name = unf_clean($in['name'] ?? '', 80); if ($name === '') throw new RuntimeException('Name the item.');
    $size = unf_clean($in['size'] ?? '', 20); $unit = unf_clean($in['unit'] ?? 'pcs', 12) ?: 'pcs';
    $re = max(0, min(100000, (int)($in['reorder_at'] ?? 0))); $life = max(0, min(120, (int)($in['life_months'] ?? 0)));
    $id = (int)($in['id'] ?? 0);
    try {
        if ($id) {
            $it = unf_item_get($db, $id); if (!$it || !unf_in($scope, (int)$it['branch_id'])) throw new RuntimeException('Item not found.');
            $db->prepare('UPDATE unf_item SET category = ?, name = ?, size = ?, unit = ?, reorder_at = ?, life_months = ? WHERE id = ?')->execute([$cat, $name, $size, $unit, $re, $life, $id]);
            audit($uid, 'unf_item_edit', '#' . $id); return $id;
        }
        $db->prepare('INSERT INTO unf_item (branch_id, category, name, size, unit, reorder_at, life_months, created_by) VALUES (?,?,?,?,?,?,?,?)')->execute([$b, $cat, $name, $size, $unit, $re, $life, $uid]);
    } catch (PDOException $e) { if (str_contains($e->getMessage(), 'uk_item')) throw new RuntimeException('This item and size are already on the list for that branch.'); throw $e; }
    $id = (int)$db->lastInsertId(); audit($uid, 'unf_item_add', '#' . $id); return $id;
}
function unf_item_switch(PDO $db, array $u, int $id, bool $on, string $reason): void {
    unf_need($u, 'stock'); $it = unf_item_get($db, $id); if (!$it || !unf_in(unf_scope($u), (int)$it['branch_id'])) throw new RuntimeException('Item not found.');
    $reason = unf_clean($reason, 255); if (!$on && $reason === '') throw new RuntimeException('Give the reason.');
    if (!$on && unf_stock($db, $id) !== 0) throw new RuntimeException('Bring the stock to zero first (issue it or enter a count adjustment).');
    $db->prepare('UPDATE unf_item SET active = ?, off_reason = ? WHERE id = ?')->execute([$on ? 1 : 0, $on ? '' : $reason, $id]);
    audit((int)$u['id'], $on ? 'unf_item_on' : 'unf_item_off', '#' . $id);
}
function unf_next_slip(PDO $db, string $day): string {
    $fy = unf_fy($day, max(1, min(12, (int)(org('fy_start_month') ?: 1))));
    $db->prepare('INSERT INTO unf_seq (fy, last) VALUES (?, 0) ON DUPLICATE KEY UPDATE fy = fy')->execute([$fy]);
    $s = $db->prepare('SELECT last FROM unf_seq WHERE fy = ? FOR UPDATE'); $s->execute([$fy]); $n = (int)$s->fetchColumn() + 1;
    $db->prepare('UPDATE unf_seq SET last = ? WHERE fy = ?')->execute([$n, $fy]);
    return unf_slip_no($fy, $n);
}
/**
 * Record movements on one slip: one or more [item_id, qty] lines of the same kind for the same person.
 * Returns the slip number ('' for stock-only movements without a person).
 */
function unf_move_add(PDO $db, array $u, array $in): string {
    $kind = (string)($in['kind'] ?? ''); $uid = (int)$u['id']; $scope = unf_scope($u); $R = unf_rights($u);
    if (in_array($kind, ['open', 'in', 'adj'], true)) { if (!$R['stock']) throw new RuntimeException('Your role cannot add stock.'); }
    elseif (in_array($kind, ['issue', 'return'], true)) { if (!$R['allot']) throw new RuntimeException('Your role cannot issue or take back items.'); }
    else throw new RuntimeException('Pick what happened.');
    $tok = preg_match('/^[a-f0-9]{32}$/', (string)($in['form_token'] ?? '')) ? (string)$in['form_token'] : null;
    if ($tok) { $q = $db->prepare('SELECT slip_no FROM unf_move WHERE form_token = ? LIMIT 1'); $q->execute([$tok]); if (($sn = $q->fetchColumn()) !== false) return (string)$sn; }
    $inst = unf_clean($in['inst_by'] ?? '', 120); $how = isset(UNF_INST_HOW[$in['inst_how'] ?? '']) ? (string)$in['inst_how'] : '';
    $ref = unf_clean($in['inst_ref'] ?? '', 120); $note = unf_clean($in['note'] ?? '', 255);
    $day = (string)($in['on_day'] ?? date('Y-m-d')); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) || $day > date('Y-m-d')) throw new RuntimeException('Give a date that is not in the future.');
    $pk = ''; $pc = ''; $pn = '';
    if (in_array($kind, ['issue', 'return'], true)) {
        $pk = (string)($in['person_kind'] ?? 'emp');
        if ($pk === 'party') { $pn = unf_clean($in['party'] ?? '', 120); if ($pn === '') throw new RuntimeException('Name the branch, exhibition or other place it went to.'); if ($kind === 'return') throw new RuntimeException('A return comes from a person — pick them.'); }
        else { $p = unf_find(unf_people($db, $scope, $kind === 'return'), (string)($in['person'] ?? '')); if (!$p) throw new RuntimeException('Pick the person from the list.'); $pk = $p['kind']; $pc = (string)$p['code']; $pn = (string)$p['name']; }
    }
    $lines = [];
    foreach ((array)($in['item'] ?? []) as $i => $iid) { $q = (int)(($in['qty'] ?? [])[$i] ?? 0); if ((int)$iid && $q) $lines[] = [(int)$iid, $q]; }
    if (!$lines) throw new RuntimeException('Add at least one item with a quantity.');
    $dir = ($in['adj_dir'] ?? '+') === '-' ? -1 : 1;
    $confNow = $R['confirm'];
    $db->beginTransaction();
    try {
        $slip = ($pc !== '' || $pk === 'party') ? unf_next_slip($db, $day) : '';
        foreach ($lines as $n => [$iid, $q]) {
            $l = $db->prepare('SELECT * FROM unf_item WHERE id = ? FOR UPDATE'); $l->execute([$iid]); $it = $l->fetch();
            if (!$it || !unf_in($scope, (int)$it['branch_id'])) throw new RuntimeException('Item not found.');
            if (!(int)$it['active']) throw new RuntimeException($it['name'] . ' is switched off.');
            if ($kind === 'open' && unf_stock($db, $iid) !== 0) throw new RuntimeException('Opening stock only for an item with no stock yet — use Received or a count adjustment.');
            $err = unf_move_problem($kind, $q, unf_stock($db, $iid), unf_holding($db, $iid, $pc), $inst, $pc !== '' || $pk === 'party');
            if ($err) throw new RuntimeException($it['name'] . ($it['size'] !== '' ? ' (' . $it['size'] . ')' : '') . ': ' . $err);
            [$d, $h] = unf_effect($kind, $q, $dir); if ($pk === 'party') $h = 0;
            if (unf_stock($db, $iid) + $d < 0) throw new RuntimeException($it['name'] . ': a count adjustment cannot take stock below zero.');
            $db->prepare('INSERT INTO unf_move (item_id, kind, qty, delta, hold, person_kind, person_code, person_name, slip_no, inst_by, inst_how, inst_ref, note, on_day, by_user, conf_by, conf_at, form_token) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
               ->execute([$iid, $kind, $q, $d, $h, $pk, $pc, $pn, $slip, $inst, $how, $ref, $note, $day, $uid, $confNow ? $uid : null, $confNow ? date('Y-m-d H:i:s') : null, $n === 0 ? $tok : null]);
        }
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    audit($uid, 'unf_move', $kind . ' ' . count($lines) . ' line(s)' . ($slip ? ' ' . $slip : ''));
    return $slip;
}
function unf_reverse(PDO $db, array $u, int $id, string $reason): void {
    $uid = (int)$u['id']; $reason = unf_clean($reason, 255); if ($reason === '') throw new RuntimeException('Give the reason.');
    $R = unf_rights($u);
    $db->beginTransaction();
    try {
        $s = $db->prepare('SELECT m.*, i.branch_id FROM unf_move m JOIN unf_item i ON i.id = m.item_id WHERE m.id = ? FOR UPDATE'); $s->execute([$id]); $m = $s->fetch();
        if (!$m || !unf_in(unf_scope($u), (int)$m['branch_id'])) throw new RuntimeException('Line not found.');
        if (!($R[in_array($m['kind'], ['issue', 'return'], true) ? 'allot' : 'stock'])) throw new RuntimeException('Your role cannot reverse this line.');
        $err = unf_reverse_problem($m, unf_stock($db, (int)$m['item_id']), unf_holding($db, (int)$m['item_id'], (string)$m['person_code'])); if ($err) throw new RuntimeException($err);
        [$d, $h] = unf_reverse_of($m);
        $db->prepare('INSERT INTO unf_move (item_id, kind, qty, delta, hold, person_kind, person_code, person_name, slip_no, inst_by, note, on_day, rev_of, by_user, conf_by, conf_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
           ->execute([(int)$m['item_id'], 'rev', (int)$m['qty'], $d, $h, $m['person_kind'], $m['person_code'], $m['person_name'], $m['slip_no'], $m['inst_by'], $reason, date('Y-m-d'), $id, $uid, $R['confirm'] ? $uid : null, $R['confirm'] ? date('Y-m-d H:i:s') : null]);
        $db->prepare('UPDATE unf_move SET reversed_by = ? WHERE id = ?')->execute([(int)$db->lastInsertId(), $id]);
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    audit($uid, 'unf_reverse', '#' . $id);
}
/** Confirm others' entries ('move' / 'stay' ids). Never one's own unless Super Admin. Returns how many. */
function unf_confirm(PDO $db, array $u, string $what, array $ids): int {
    unf_need($u, 'confirm'); $uid = (int)$u['id']; $super = in_array('SUPERADMIN', unf_roles($u), true); $scope = unf_scope($u); $n = 0;
    $t = $what === 'stay' ? ['unf_stay', 'SELECT s.by_user, r.branch_id FROM unf_stay s JOIN unf_room r ON r.id = s.room_id WHERE s.id = ? AND s.conf_at IS NULL']
                          : ['unf_move', 'SELECT m.by_user, i.branch_id FROM unf_move m JOIN unf_item i ON i.id = m.item_id WHERE m.id = ? AND m.conf_at IS NULL'];
    foreach (array_unique(array_map('intval', $ids)) as $id) {
        $s = $db->prepare($t[1]); $s->execute([$id]); $r = $s->fetch();
        if (!$r || !unf_in($scope, (int)$r['branch_id']) || (!$super && (int)$r['by_user'] === $uid)) continue;
        $q = $db->prepare("UPDATE {$t[0]} SET conf_by = ?, conf_at = NOW() WHERE id = ? AND conf_at IS NULL"); $q->execute([$uid, $id]); $n += $q->rowCount();
    }
    if ($n) audit($uid, 'unf_confirm', $what . ' ' . $n);
    return $n;
}
function unf_room_save(PDO $db, array $u, array $in): int {
    unf_need($u, 'stock'); $scope = unf_scope($u); $uid = (int)$u['id'];
    $b = (int)($in['branch_id'] ?? 0); $id = (int)($in['id'] ?? 0);
    $name = unf_clean($in['name'] ?? '', 40); if ($name === '') throw new RuntimeException('Name the room.');
    $block = unf_clean($in['block'] ?? '', 40); $beds = max(1, min(50, (int)($in['beds'] ?? 1))); $mem = max(0, min(50, (int)($in['members'] ?? 0)));
    $fac = unf_clean($in['facilities'] ?? '', 255); $note = unf_clean($in['note'] ?? '', 255);
    try {
        if ($id) {
            $r = unf_room_get($db, $id); if (!$r || !unf_in($scope, (int)$r['branch_id'])) throw new RuntimeException('Room not found.');
            if ($beds < (int)$r['taken']) throw new RuntimeException('More people stay here than that — vacate a bed first.');
            $db->prepare('UPDATE unf_room SET block = ?, name = ?, beds = ?, members = ?, facilities = ?, note = ? WHERE id = ?')->execute([$block, $name, $beds, $mem, $fac, $note, $id]);
            audit($uid, 'unf_room_edit', '#' . $id); return $id;
        }
        if (!$b || !unf_in($scope, $b)) throw new RuntimeException('Pick a branch you look after.');
        $db->prepare('INSERT INTO unf_room (branch_id, block, name, beds, members, facilities, note, created_by) VALUES (?,?,?,?,?,?,?,?)')->execute([$b, $block, $name, $beds, $mem, $fac, $note, $uid]);
    } catch (PDOException $e) { if (str_contains($e->getMessage(), 'uk_room')) throw new RuntimeException('A room with that block and name is already there.'); throw $e; }
    $id = (int)$db->lastInsertId(); audit($uid, 'unf_room_add', '#' . $id); return $id;
}
function unf_room_switch(PDO $db, array $u, int $id, bool $on, string $reason): void {
    unf_need($u, 'stock'); $r = unf_room_get($db, $id); if (!$r || !unf_in(unf_scope($u), (int)$r['branch_id'])) throw new RuntimeException('Room not found.');
    $reason = unf_clean($reason, 255); if (!$on && $reason === '') throw new RuntimeException('Give the reason.');
    if (!$on && (int)$r['taken'] > 0) throw new RuntimeException('Someone still stays here — vacate the beds first.');
    $db->prepare('UPDATE unf_room SET active = ?, off_reason = ? WHERE id = ?')->execute([$on ? 1 : 0, $on ? '' : $reason, $id]);
    audit((int)$u['id'], $on ? 'unf_room_on' : 'unf_room_off', '#' . $id);
}
function unf_stay_add(PDO $db, array $u, int $roomId, array $in): int {
    unf_need($u, 'allot'); $uid = (int)$u['id']; $scope = unf_scope($u);
    $kind = ($in['family'] ?? '') === '1' ? 'family' : 'emp'; $code = ''; $name = '';
    if ($kind === 'family') $name = unf_clean($in['name'] ?? '', 120);
    else { $p = unf_find(unf_people($db, $scope), (string)($in['person'] ?? '')); if ($p) { $kind = $p['kind']; $code = (string)$p['code']; $name = (string)$p['name']; } }
    $inst = unf_clean($in['inst_by'] ?? '', 120);
    $since = (string)($in['since'] ?? date('Y-m-d')); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $since) || $since > date('Y-m-d')) throw new RuntimeException('Give a date that is not in the future.');
    $db->beginTransaction();
    try {
        $s = $db->prepare('SELECT * FROM unf_room WHERE id = ? FOR UPDATE'); $s->execute([$roomId]); $r = $s->fetch();
        if (!$r || !unf_in($scope, (int)$r['branch_id'])) throw new RuntimeException('Room not found.');
        $t = $db->prepare('SELECT COUNT(*) FROM unf_stay WHERE room_id = ? AND till IS NULL'); $t->execute([$roomId]);
        $err = unf_stay_problem((bool)$r['active'], (int)$r['beds'], (int)$t->fetchColumn(), (bool)unf_bed_of($db, $code), $kind, $name, $inst); if ($err) throw new RuntimeException($err);
        $c = unf_rights($u)['confirm'];
        $db->prepare('INSERT INTO unf_stay (room_id, person_kind, person_code, person_name, since, inst_by, by_user, conf_by, conf_at) VALUES (?,?,?,?,?,?,?,?,?)')
           ->execute([$roomId, $kind, $code, $name, $since, $inst, $uid, $c ? $uid : null, $c ? date('Y-m-d H:i:s') : null]);
        $id = (int)$db->lastInsertId(); $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    audit($uid, 'unf_stay_add', '#' . $id); return $id;
}
function unf_stay_end(PDO $db, array $u, int $id, string $till, string $note): void {
    unf_need($u, 'allot'); $uid = (int)$u['id'];
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $till) || $till > date('Y-m-d')) throw new RuntimeException('Give the day they left (not in the future).');
    $s = $db->prepare('SELECT s.*, r.branch_id FROM unf_stay s JOIN unf_room r ON r.id = s.room_id WHERE s.id = ?'); $s->execute([$id]); $st = $s->fetch();
    if (!$st || !unf_in(unf_scope($u), (int)$st['branch_id'])) throw new RuntimeException('Stay not found.');
    if ($st['till'] !== null) throw new RuntimeException('Already vacated.');
    if ($till < $st['since']) throw new RuntimeException('The day they left is before they moved in.');
    $db->prepare('UPDATE unf_stay SET till = ?, end_note = ?, end_by = ? WHERE id = ? AND till IS NULL')->execute([$till, unf_clean($note, 255), $uid, $id]);
    audit($uid, 'unf_stay_end', '#' . $id);
}
function unf_csv_cell($v): string { $s = (string)$v; if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) $s = "'" . $s; return '"' . str_replace('"', '""', $s) . '"'; }
