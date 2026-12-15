<?php
/**
 * Approval matrix — a transaction from another module (vendor bill, expense claim …) is routed through an ordered
 * chain of approver steps chosen by its type, branch and amount. Ported as rules from the reference build; every
 * list, role and number is a setting.
 *
 *  - DORMANT by contract: a module calls appr_begin() when it sends a record; a request is opened only when a matrix
 *    rule matches. With no rule nothing is written and the module runs its own flow unchanged. appr_cleared() is the
 *    predicate the module checks before its own step: true when not engaged, else only once fully approved.
 *  - A step names a ROLE. Whoever holds that role and covers the request's branch (Super Admin / CEO or no ticked
 *    branches = every branch) clears it, or a login given a delegation for that role + branch (time-boxed, with an
 *    optional amount limit). The maker never approves their own record; one person never approves two steps of one
 *    request. A request with no branch needs an approver whose scope is every branch.
 *  - Reminders to the current approvers at fixed bands; escalation (off by default) to oversight and / or the next
 *    step; a weekly digest each approver opts in to — notices only, they never decide anything.
 *  - Nothing is deleted: rules and delegations are switched off with a reason, the step log is append-only.
 *    Audit lines (appr_ prefix, chained) carry ids and counts, never amounts.
 * Money is in minor units (paise / cents).
 */
declare(strict_types=1);

/** Transaction types a module may engage. Label per type; the module that owns the record. */
const APPR_TYPES = [
    'vendor_bill' => ['label' => 'Vendor bill', 'module' => 'vendorbills'],
    'claim'       => ['label' => 'Expense claim', 'module' => 'claims'],
    'pur_invoice' => ['label' => 'Purchase invoice (payment)', 'module' => 'purchase'],
    'quote_floor' => ['label' => 'Quotation below the price floor', 'module' => 'pricebook'],
    'stationery'  => ['label' => 'Stationery request', 'module' => 'stationery'],
];
const APPR_STATUS = ['open' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Rejected', 'returned' => 'Returned to the maker'];
const APPR_STEPS_MAX = 5;
const APPR_REMIND_DAYS = [2, 5, 9];
const APPR_ESC_MAX_BANDS = 6;
const APPR_ESC_TARGETS = ['oversight' => 'Oversight (the oversight roles)', 'next' => 'The next step\'s approvers', 'both' => 'Both'];
const APPR_DEFAULTS = [
    'admin_roles' => ['SUPERADMIN', 'CEO'],      // keep the matrix, delegations and the switches below
    'oversight_roles' => ['SUPERADMIN', 'CEO'],  // see every request (read), receive escalations
    'esc_on' => false, 'esc_days' => [9, 14], 'esc_to' => 'oversight',
    'digest_on' => false, 'digest_day' => 1, 'digest_hour' => 8,
];

/* ============================================================ settings (pure where possible) */

function appr_settings(): array {
    $s = function_exists('module_states') ? (module_states()['approvals']['settings'] ?? []) : [];
    return array_replace(APPR_DEFAULTS, array_intersect_key(is_array($s) ? $s : [], APPR_DEFAULTS));
}

/** Pure: clean posted settings. Roles are kept only when they exist; admin / oversight lists never empty. */
function appr_settings_check(array $in, array $roles): array {
    $o = []; $e = [];
    foreach (['admin_roles' => 'keeping the matrix', 'oversight_roles' => 'oversight'] as $k => $l) {
        $o[$k] = array_values(array_intersect(array_keys($roles), (array)($in[$k] ?? [])));
        if (!$o[$k]) $e[] = "Pick at least one role for $l.";
    }
    $o['esc_on'] = !empty($in['esc_on']);
    $days = [];
    foreach ((array)($in['esc_days'] ?? []) as $d) { $d = (int)$d; if ($d >= 1 && $d <= 365) $days[$d] = $d; }
    if (is_string($in['esc_days'] ?? null)) foreach (preg_split('/[\s,]+/', (string)$in['esc_days']) ?: [] as $d) { $d = (int)$d; if ($d >= 1 && $d <= 365) $days[$d] = $d; }
    sort($days);
    $o['esc_days'] = array_slice(array_values($days), 0, APPR_ESC_MAX_BANDS) ?: APPR_DEFAULTS['esc_days'];
    $o['esc_to'] = isset(APPR_ESC_TARGETS[$in['esc_to'] ?? '']) ? (string)$in['esc_to'] : 'oversight';
    $o['digest_on'] = !empty($in['digest_on']);
    $d = (int)($in['digest_day'] ?? 1); $o['digest_day'] = $d >= 1 && $d <= 7 ? $d : 1;
    $h = (int)($in['digest_hour'] ?? 8); $o['digest_hour'] = $h >= 0 && $h <= 23 ? $h : 8;
    return [$o, $e];
}

function appr_is_admin(array $u, ?array $set = null): bool { return has_role($u, ...($set ?? appr_settings())['admin_roles']); }
function appr_is_oversight(array $u, ?array $set = null): bool { return has_role($u, ...($set ?? appr_settings())['oversight_roles']); }

function appr_type_label(string $t): string { return APPR_TYPES[$t]['label'] ?? ucfirst(str_replace('_', ' ', $t)); }

/** Pure: a rule's / request's steps as [['role'=>, 'label'=>]]. */
function appr_steps(string $json): array {
    $d = json_decode($json, true);
    $o = [];
    if (is_array($d)) foreach ($d as $s) if (is_array($s) && !empty($s['role'])) $o[] = ['role' => (string)$s['role'], 'label' => (string)($s['label'] ?? $s['role'])];
    return $o;
}

/** Pure: money in minor units from a typed amount ("25,000.50"); null when blank. */
function appr_minor($v): ?int {
    $s = str_replace([',', ' '], '', trim((string)$v));
    if ($s === '') return null;
    if (!preg_match('/^\d+(\.\d{1,2})?$/', $s)) throw new InvalidArgumentException('Amounts are numbers, up to 2 decimals.');
    return (int)round((float)$s * 100);
}
function appr_money(?int $minor): string { return $minor === null ? '—' : number_format($minor / 100, 2); }

/* ============================================================ rule matching (pure) */

function appr_band_width(array $r): float { return $r['amount_max'] === null ? INF : (float)((int)$r['amount_max'] - (int)$r['amount_min']); }

/** Is rule $a a better match than $b? Branch-specific first, then the narrower band, newer start, higher id. */
function appr_more_specific(array $a, array $b): bool {
    $as = $a['branch_id'] !== null ? 1 : 0; $bs = $b['branch_id'] !== null ? 1 : 0;
    if ($as !== $bs) return $as > $bs;
    $aw = appr_band_width($a); $bw = appr_band_width($b);
    if ($aw !== $bw) return $aw < $bw;
    if ($a['effective_from'] !== $b['effective_from']) return $a['effective_from'] > $b['effective_from'];
    return (int)$a['id'] > (int)$b['id'];
}

/** Pure: the winning rule among $rules for (type, branch, amount) on $today, or null. Amount null matches any band. */
function appr_pick(array $rules, string $type, ?int $branch, ?int $amount, string $today): ?array {
    $best = null;
    foreach ($rules as $r) {
        if ((string)$r['txn_type'] !== $type || empty($r['active']) || (string)$r['effective_from'] > $today) continue;
        if ($r['branch_id'] !== null && ($branch === null || (int)$r['branch_id'] !== $branch)) continue;
        if ($amount !== null) {
            if ($amount < (int)$r['amount_min']) continue;
            if ($r['amount_max'] !== null && $amount > (int)$r['amount_max']) continue;
        }
        if (!appr_steps((string)$r['steps'])) continue;
        if ($best === null || appr_more_specific($r, $best)) $best = $r;
    }
    return $best;
}

/** Pure: check a new rule. Returns the cleaned row or throws. */
function appr_rule_input(array $in, array $roles, array $branchIds, string $today): array {
    $type = (string)($in['txn_type'] ?? '');
    if (!isset(APPR_TYPES[$type])) throw new InvalidArgumentException('Pick the kind of transaction.');
    $branch = ($in['branch'] ?? '') === '' ? null : (int)$in['branch'];
    if ($branch !== null && !in_array($branch, $branchIds, true)) throw new InvalidArgumentException('Pick a branch from the list.');
    $min = appr_minor($in['amount_min'] ?? '') ?? 0;
    $max = appr_minor($in['amount_max'] ?? '');
    if ($max !== null && $max < $min) throw new InvalidArgumentException('The upper amount is below the lower amount.');
    $steps = [];
    foreach ((array)($in['step_role'] ?? []) as $i => $role) {
        $role = (string)$role;
        if ($role === '') continue;
        if (!isset($roles[$role]) || $role === 'EMPLOYEE') throw new InvalidArgumentException('A step must name an approving role.');
        $label = trim(strip_tags((string)(($in['step_label'] ?? [])[$i] ?? '')));
        $steps[] = ['role' => $role, 'label' => mb_substr($label !== '' ? $label : $roles[$role], 0, 60)];
    }
    if (!$steps) throw new InvalidArgumentException('A rule needs at least one step.');
    if (count($steps) > APPR_STEPS_MAX) throw new InvalidArgumentException('Up to ' . APPR_STEPS_MAX . ' steps.');
    $from = (string)($in['effective_from'] ?? '') ?: $today;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) throw new InvalidArgumentException('Pick the date the rule starts.');
    return ['txn_type' => $type, 'branch_id' => $branch, 'amount_min' => $min, 'amount_max' => $max, 'steps' => $steps,
            'effective_from' => $from, 'note' => mb_substr(trim(strip_tags((string)($in['note'] ?? ''))), 0, 500)];
}

/* ============================================================ eligibility (pure) */

/** Pure: does this login's scope cover the branch? $branches null = every branch. A request with no branch needs every branch. */
function appr_covers(?array $branches, ?int $branch): bool {
    if ($branches === null) return true;
    return $branch !== null && in_array($branch, $branches, true);
}

/** Pure: the branch scope of a login for approvals: null = every branch (oversight roles or no ticked branches). */
function appr_scope(array $roles, array $ticked): ?array {
    if (array_intersect($roles, ['SUPERADMIN', 'CEO']) || !$ticked) return null;
    return array_values(array_map('intval', $ticked));
}

/** Pure: is a delegation live on $today and does it reach this role / branch / amount? */
function appr_deleg_reaches(array $d, string $role, ?int $branch, ?int $amount, string $today): bool {
    if (!empty($d['revoked_at']) || (string)$d['role_code'] !== $role) return false;
    if ((string)$d['valid_from'] > $today || (!empty($d['valid_till']) && (string)$d['valid_till'] < $today)) return false;
    if ($d['branch_id'] !== null && ($branch === null || (int)$d['branch_id'] !== $branch)) return false;
    if ($d['limit_amount'] !== null && $amount !== null && $amount > (int)$d['limit_amount']) return false;
    return true;
}

/**
 * Pure: may login $uid act on the request's current step now? $who = ['roles'=>[], 'scope'=>?array, 'delegations'=>[]],
 * $approvedBy = user ids who already approved a step this round.
 */
function appr_eligible(array $req, int $uid, array $who, array $approvedBy, string $today): bool {
    if (($req['status'] ?? '') !== 'open') return false;
    if ($req['maker_id'] !== null && (int)$req['maker_id'] === $uid) return false;
    if (in_array($uid, array_map('intval', $approvedBy), true)) return false;
    $steps = is_array($req['steps']) ? $req['steps'] : appr_steps((string)$req['steps']);
    $i = (int)$req['cur_step'];
    if (!isset($steps[$i])) return false;
    $role = $steps[$i]['role'];
    $branch = $req['branch_id'] !== null ? (int)$req['branch_id'] : null;
    $amount = $req['amount'] !== null ? (int)$req['amount'] : null;
    if (in_array($role, $who['roles'], true) && appr_covers($who['scope'], $branch)) return true;
    foreach ($who['delegations'] as $d) if (appr_deleg_reaches($d, $role, $branch, $amount, $today)) return true;
    return false;
}

/** Pure: the next state of a request after a decision on its current step. Throws when the decision is not allowed. */
function appr_next(array $req, string $decision, string $note): array {
    if (($req['status'] ?? '') !== 'open') throw new RuntimeException('This request is ' . mb_strtolower(APPR_STATUS[$req['status']] ?? (string)$req['status']) . ' — nothing to decide.');
    $steps = is_array($req['steps']) ? $req['steps'] : appr_steps((string)$req['steps']);
    $i = (int)$req['cur_step'];
    if (!isset($steps[$i])) throw new RuntimeException('No current step.');
    if (in_array($decision, ['reject', 'return'], true) && mb_strlen(trim($note)) < 3) throw new InvalidArgumentException('Give a reason.');
    return match ($decision) {
        'approve' => $i + 1 >= count($steps) ? ['status' => 'approved', 'cur_step' => $i + 1, 'done' => true] : ['status' => 'open', 'cur_step' => $i + 1, 'done' => false],
        'reject' => ['status' => 'rejected', 'cur_step' => $i, 'done' => true],
        'return' => ['status' => 'returned', 'cur_step' => $i, 'done' => true],
        default => throw new InvalidArgumentException('Unknown decision.'),
    };
}

/** Pure: check a delegation before it is given. */
function appr_deleg_input(array $in, array $roles, array $branchIds, int $byUid, string $today): array {
    $g = (int)($in['grantee'] ?? 0);
    if ($g <= 0) throw new InvalidArgumentException('Pick the person.');
    if ($g === $byUid) throw new InvalidArgumentException('You cannot give a delegation to yourself.');
    $role = (string)($in['role'] ?? '');
    if (!isset($roles[$role]) || in_array($role, ['SUPERADMIN', 'EMPLOYEE'], true)) throw new InvalidArgumentException('Pick the approving role to act for.');
    $branch = ($in['branch'] ?? '') === '' ? null : (int)$in['branch'];
    if ($branch !== null && !in_array($branch, $branchIds, true)) throw new InvalidArgumentException('Pick a branch from the list.');
    $from = (string)($in['valid_from'] ?? '') ?: $today;
    $till = (string)($in['valid_till'] ?? '');
    foreach ([$from, $till] as $d) if ($d !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) throw new InvalidArgumentException('Dates as YYYY-MM-DD.');
    if ($till !== '' && $till < $from) throw new InvalidArgumentException('The end date is before the start date.');
    $reason = mb_substr(trim(strip_tags((string)($in['reason'] ?? ''))), 0, 500);
    if (mb_strlen($reason) < 3) throw new InvalidArgumentException('Give the reason for the delegation.');
    return ['grantee_id' => $g, 'role_code' => $role, 'branch_id' => $branch, 'limit_amount' => appr_minor($in['limit'] ?? ''),
            'valid_from' => $from, 'valid_till' => $till !== '' ? $till : null, 'reason' => $reason];
}

/* ============================================================ reminders, escalation, digest (pure) */

function appr_age_days(?string $at, int $now): int {
    $t = $at ? strtotime($at) : false;
    return $t === false ? 0 : (int)max(0, floor(($now - $t) / 86400));
}

/** Pure: the highest band in $bands that $age has crossed, or 0. */
function appr_band(int $age, array $bands): int { $b = 0; foreach ($bands as $d) if ($age >= (int)$d) $b = (int)$d; return $b; }

/** Pure: which escalations are due — one per request, its highest crossed and unsent band. Off → []. */
function appr_escalate_due(array $rows, array $set, array $sent, int $now): array {
    if (empty($set['esc_on'])) return [];
    $o = [];
    foreach ($rows as $r) {
        $id = (int)$r['id']; $age = appr_age_days((string)$r['opened_at'], $now);
        $band = appr_band($age, (array)$set['esc_days']);
        if ($band === 0 || !empty($sent[$id . ':' . $band])) continue;
        $o[] = ['id' => $id, 'band' => $band, 'age' => $age];
    }
    return $o;
}

/** Pure: the ISO week a digest send would claim now, or ''. $force skips the day / hour gate. */
function appr_digest_due_week(array $set, string $lastSent, int $now, bool $force = false): string {
    if (empty($set['digest_on'])) return '';
    $week = date('o-W', $now);
    if ($lastSent === $week) return '';
    if ($force) return $week;
    if ((int)date('N', $now) !== (int)$set['digest_day'] || (int)date('G', $now) < (int)$set['digest_hour']) return '';
    return $week;
}

/** Pure: one recipient's digest line, '' when nothing waits. */
function appr_digest_line(int $pending, int $overdue, int $oldest): string {
    if ($pending <= 0) return '';
    $s = $pending . ' ' . ($pending === 1 ? 'approval is' : 'approvals are') . ' waiting';
    if ($overdue > 0) $s .= ' (' . $overdue . ' overdue)';
    if ($oldest > 0) $s .= ' — oldest ' . $oldest . ' day' . ($oldest === 1 ? '' : 's');
    return $s . '.';
}

/* ============================================================ report (pure) */

/**
 * Pure: the backlog report. $in: open, decided (rows), approvers (request id => [names]), overdue (days), now, month (Y-m).
 * Rows are already cut to what the viewer may see.
 */
function appr_report_compute(array $in): array {
    $now = (int)$in['now']; $od = (int)($in['overdue'] ?? max(APPR_REMIND_DAYS));
    $pending = []; $byBranch = []; $byApprover = []; $aging = ['0-1' => 0, '2-4' => 0, '5-8' => 0, '9+' => 0]; $noOne = 0;
    foreach ($in['open'] as $r) {
        $age = appr_age_days((string)$r['opened_at'], $now); $late = $age >= $od;
        $names = $in['approvers'][(int)$r['id']] ?? [];
        if (!$names) $noOne++;
        $pending[] = $r + ['age_days' => $age, 'overdue' => $late, 'approver_label' => $names ? implode(', ', $names) : 'No eligible approver'];
        $aging[$age <= 1 ? '0-1' : ($age <= 4 ? '2-4' : ($age <= 8 ? '5-8' : '9+'))]++;
        $b = (string)($r['branch_name'] ?? '') ?: 'No branch';
        $byBranch[$b] ??= ['pending' => 0, 'overdue' => 0, 'oldest' => 0];
        $byBranch[$b]['pending']++; if ($late) $byBranch[$b]['overdue']++; $byBranch[$b]['oldest'] = max($byBranch[$b]['oldest'], $age);
        foreach ($names ?: ['No eligible approver'] as $n) { $byApprover[$n] ??= ['pending' => 0, 'overdue' => 0]; $byApprover[$n]['pending']++; if ($late) $byApprover[$n]['overdue']++; }
    }
    usort($pending, fn($a, $b) => $b['age_days'] <=> $a['age_days']);
    $turns = []; $ap = 0; $rj = 0; $month = (string)($in['month'] ?? date('Y-m', $now)); $decided = [];
    foreach ($in['decided'] as $r) {
        $o = strtotime((string)$r['opened_at']); $d = strtotime((string)$r['decided_at']);
        $turn = ($o && $d) ? (int)max(0, floor(($d - $o) / 86400)) : null;
        if ($turn !== null) $turns[] = $turn;
        $decided[] = $r + ['turnaround_days' => $turn];
        if (str_starts_with((string)$r['decided_at'], $month)) { if ($r['status'] === 'approved') $ap++; elseif ($r['status'] === 'rejected') $rj++; }
    }
    $median = null;
    if ($turns) { sort($turns); $n = count($turns); $m = intdiv($n, 2); $median = $n % 2 ? (float)$turns[$m] : round(($turns[$m - 1] + $turns[$m]) / 2, 1); }
    ksort($byBranch); uasort($byApprover, fn($a, $b) => $b['pending'] <=> $a['pending']);
    return ['overdue_days' => $od,
        'tiles' => ['pending' => count($pending), 'overdue' => count(array_filter($pending, fn($p) => $p['overdue'])), 'no_approver' => $noOne,
                    'approved_month' => $ap, 'rejected_month' => $rj, 'median_days' => $median],
        'aging' => $aging, 'by_branch' => $byBranch, 'by_approver' => $byApprover, 'pending' => $pending, 'decided' => $decided];
}

function appr_csv_cell($v): string { $s = (string)$v; if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) $s = "'" . $s; return '"' . str_replace('"', '""', $s) . '"'; }

/** Pure: CSV of request rows (pending or decided). */
function appr_csv(array $rows): string {
    $o = [implode(',', array_map('appr_csv_cell', ['Id', 'Type', 'What', 'Branch', 'Amount', 'Raised by', 'Status', 'Opened', 'Decided', 'Days']))];
    foreach ($rows as $r) $o[] = implode(',', array_map('appr_csv_cell', [$r['id'], appr_type_label((string)$r['txn_type']), $r['title'] ?? '', $r['branch_name'] ?? '',
        appr_money($r['amount'] !== null ? (int)$r['amount'] : null), $r['maker_name'] ?? '', APPR_STATUS[$r['status']] ?? $r['status'], $r['opened_at'], $r['decided_at'] ?? '',
        $r['age_days'] ?? $r['turnaround_days'] ?? '']));
    return implode("\r\n", $o) . "\r\n";
}

/* ============================================================ database */

/** Is the matrix in use here? Module on and its tables present. */
function appr_available(PDO $db): bool {
    if (function_exists('module_on') && !module_on('approvals')) return false;
    static $have = false;
    if ($have) return true;
    try { $db->query('SELECT 1 FROM approval_matrix LIMIT 1'); return $have = true; } catch (Throwable $e) { return false; }
}

function appr_rules(PDO $db, bool $activeOnly = true): array {
    if (!appr_available($db)) return [];
    $rows = $db->query('SELECT * FROM approval_matrix' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY txn_type, (branch_id IS NULL), branch_id, amount_min, id DESC')->fetchAll();
    foreach ($rows as &$r) $r['steps_list'] = appr_steps((string)$r['steps']);
    return $rows;
}

function appr_match(PDO $db, string $type, ?int $branch, ?int $amount, ?string $today = null): ?array {
    return appr_available($db) ? appr_pick(appr_rules($db), $type, $branch, $amount, $today ?? date('Y-m-d')) : null;
}

function appr_rule_add(PDO $db, array $u, array $in): int {
    if (!appr_is_admin($u)) throw new RuntimeException('Only the matrix keepers add rules.');
    $r = appr_rule_input($in, role_labels(), array_map('intval', array_column(branches(false), 'id')), date('Y-m-d'));
    $db->prepare('INSERT INTO approval_matrix (txn_type, branch_id, amount_min, amount_max, steps, effective_from, note, created_by) VALUES (?,?,?,?,?,?,?,?)')
       ->execute([$r['txn_type'], $r['branch_id'], $r['amount_min'], $r['amount_max'], json_encode($r['steps']), $r['effective_from'], $r['note'], (int)$u['id']]);
    $id = (int)$db->lastInsertId();
    audit((int)$u['id'], 'appr_rule_add', 'rule ' . $id . ' ' . $r['txn_type'] . ' steps=' . count($r['steps']));
    return $id;
}

function appr_rule_off(PDO $db, array $u, int $id, string $reason): void {
    if (!appr_is_admin($u)) throw new RuntimeException('Only the matrix keepers switch rules off.');
    $reason = mb_substr(trim(strip_tags($reason)), 0, 500);
    if (mb_strlen($reason) < 3) throw new InvalidArgumentException('Give the reason.');
    $db->prepare('UPDATE approval_matrix SET active = 0, off_by = ?, off_at = NOW(), off_reason = ? WHERE id = ? AND active = 1')->execute([(int)$u['id'], $reason, $id]);
    audit((int)$u['id'], 'appr_rule_off', 'rule ' . $id);
}

function appr_request_for(PDO $db, string $refKind, string $refId): ?array {
    if (!appr_available($db) || $refKind === '' || $refId === '') return null;
    $s = $db->prepare('SELECT * FROM approval_request WHERE ref_kind = ? AND ref_id = ?');
    $s->execute([$refKind, $refId]);
    $r = $s->fetch();
    if (!$r) return null;
    $r['steps'] = appr_steps((string)$r['steps']);
    return $r;
}

function appr_get(PDO $db, int $id, bool $lock = false): ?array {
    $s = $db->prepare('SELECT * FROM approval_request WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''));
    $s->execute([$id]);
    $r = $s->fetch();
    if (!$r) return null;
    $r['steps'] = appr_steps((string)$r['steps']);
    return $r;
}

function appr_log(PDO $db, int $rid, int $round, int $step, string $action, ?int $by, string $note = ''): void {
    $db->prepare('INSERT INTO approval_step_log (request_id, round, step_no, action, by_user, note) VALUES (?,?,?,?,?,?)')->execute([$rid, $round, $step, $action, $by, mb_substr($note, 0, 500)]);
}

/**
 * Engage the matrix for a record (call AFTER the module's own transaction). $ctx: ref_kind, ref_id, title, link,
 * branch (id or null), amount (minor units or null), maker (user id). No matching rule → nothing written, engaged false.
 * A record sent again after its request was returned or rejected opens a fresh round under the rule in force now.
 * @return array{engaged:bool, request:?array}
 */
function appr_begin(PDO $db, string $type, array $ctx): array {
    if (!appr_available($db)) return ['engaged' => false, 'request' => null];
    $kind = (string)($ctx['ref_kind'] ?? ''); $ref = (string)($ctx['ref_id'] ?? '');
    $branch = isset($ctx['branch']) && $ctx['branch'] !== null && $ctx['branch'] !== '' ? (int)$ctx['branch'] : null;
    $amount = isset($ctx['amount']) && $ctx['amount'] !== null ? (int)$ctx['amount'] : null;
    $maker = isset($ctx['maker']) ? (int)$ctx['maker'] : null;
    $ex = appr_request_for($db, $kind, $ref);
    if ($ex && $ex['status'] !== 'returned' && $ex['status'] !== 'rejected') return ['engaged' => true, 'request' => $ex];
    $rule = appr_match($db, $type, $branch, $amount);
    if (!$rule) {
        if ($ex) return ['engaged' => true, 'request' => $ex];   // the rule has gone since — the earlier outcome stands until a rule exists again
        return ['engaged' => false, 'request' => null];
    }
    $steps = json_encode(appr_steps((string)$rule['steps']));
    $title = mb_substr(trim((string)($ctx['title'] ?? '')), 0, 200); $link = mb_substr((string)($ctx['link'] ?? ''), 0, 255);
    $db->beginTransaction();
    try {
        if ($ex) {
            $db->prepare("UPDATE approval_request SET status = 'open', cur_step = 0, round = round + 1, rule_id = ?, steps = ?, branch_id = ?, amount = ?, title = ?, link = ?, opened_at = NOW(), decided_at = NULL WHERE id = ?")
               ->execute([(int)$rule['id'], $steps, $branch, $amount, $title, $link, (int)$ex['id']]);
            $id = (int)$ex['id']; $round = (int)$ex['round'] + 1;
        } else {
            $db->prepare('INSERT INTO approval_request (txn_type, ref_kind, ref_id, title, link, branch_id, amount, maker_id, rule_id, steps) VALUES (?,?,?,?,?,?,?,?,?,?)')
               ->execute([$type, $kind, $ref, $title, $link, $branch, $amount, $maker, (int)$rule['id'], $steps]);
            $id = (int)$db->lastInsertId(); $round = 1;
        }
        appr_log($db, $id, $round, 0, 'open', $maker);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        if ($e instanceof PDOException && !$ex) { $again = appr_request_for($db, $kind, $ref); if ($again) return ['engaged' => true, 'request' => $again]; }   // a double send
        throw $e;
    }
    audit($maker, 'appr_open', 'request ' . $id . ' ' . $type . ' round ' . $round);
    $req = appr_get($db, $id);
    try { appr_notify_step($db, $req, 'An approval is waiting for you'); } catch (Throwable $e) { error_log('appr notify: ' . $e->getMessage()); }
    return ['engaged' => true, 'request' => $req];
}

/** The predicate a module checks before its own step: not engaged → true; engaged → only once approved. */
function appr_cleared(PDO $db, string $type, array $ctx): bool {
    if (!appr_available($db)) return true;
    $ex = appr_request_for($db, (string)($ctx['ref_kind'] ?? ''), (string)($ctx['ref_id'] ?? ''));
    if ($ex) return $ex['status'] === 'approved';
    $branch = isset($ctx['branch']) && $ctx['branch'] !== null && $ctx['branch'] !== '' ? (int)$ctx['branch'] : null;
    return appr_match($db, $type, $branch, isset($ctx['amount']) ? (int)$ctx['amount'] : null) === null;
}

/** A short line for the owning module's page: where the approval stands, or '' when not engaged. */
function appr_note(PDO $db, string $refKind, string $refId): string {
    $r = appr_request_for($db, $refKind, $refId);
    if (!$r) return '';
    if ($r['status'] === 'open') return 'Approval matrix: waiting at step ' . ((int)$r['cur_step'] + 1) . ' of ' . count($r['steps']) . ' (' . ($r['steps'][(int)$r['cur_step']]['label'] ?? '') . ').';
    return 'Approval matrix: ' . mb_strtolower(APPR_STATUS[$r['status']] ?? $r['status']) . '.';
}

/** Who a login is for approvals: roles, branch scope, live delegations. */
function appr_who(PDO $db, int $uid, ?bool $isOwner = null): array {
    if ($isOwner === null) { $s = $db->prepare('SELECT is_owner FROM users WHERE id = ?'); $s->execute([$uid]); $isOwner = (bool)$s->fetchColumn(); }
    $roles = user_roles($uid, $isOwner);
    $d = [];
    try { $s = $db->prepare('SELECT * FROM appr_delegation WHERE grantee_id = ? AND revoked_at IS NULL'); $s->execute([$uid]); $d = $s->fetchAll(); } catch (Throwable $e) {}
    return ['roles' => $roles, 'scope' => appr_scope($roles, user_branch_ids($uid)), 'delegations' => $d];
}

function appr_approved_by(PDO $db, array $req): array {
    $s = $db->prepare("SELECT by_user FROM approval_step_log WHERE request_id = ? AND round = ? AND action = 'approve'");
    $s->execute([(int)$req['id'], (int)$req['round']]);
    return array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
}

function appr_can_act(PDO $db, array $u, array $req): bool {
    return appr_eligible($req, (int)$u['id'], appr_who($db, (int)$u['id'], !empty($u['is_owner'])), appr_approved_by($db, $req), date('Y-m-d'));
}

/** Decide the current step: approve | reject | return. Re-checked under a row lock. */
function appr_decide(PDO $db, array $u, int $id, string $decision, string $note = ''): array {
    $uid = (int)$u['id']; $note = mb_substr(trim(strip_tags($note)), 0, 500);
    $who = appr_who($db, $uid, !empty($u['is_owner']));
    $db->beginTransaction();
    try {
        $r = appr_get($db, $id, true);
        if (!$r) throw new RuntimeException('Request not found.');
        if ($r['maker_id'] !== null && (int)$r['maker_id'] === $uid) throw new RuntimeException('You cannot approve a transaction you raised.');
        if (!appr_eligible($r, $uid, $who, appr_approved_by($db, $r), date('Y-m-d'))) throw new RuntimeException('You are not an approver for this step now.');
        $n = appr_next($r, $decision, $note);
        $db->prepare('UPDATE approval_request SET status = ?, cur_step = ?, decided_at = ' . ($n['done'] ? 'NOW()' : 'NULL') . ' WHERE id = ?')->execute([$n['status'], $n['cur_step'], $id]);
        appr_log($db, $id, (int)$r['round'], (int)$r['cur_step'], $decision, $uid, $note);
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    audit($uid, 'appr_' . $decision, 'request ' . $id . ' step ' . ((int)$r['cur_step'] + 1));
    $st = appr_get($db, $id);
    try {
        if ($st['status'] === 'open') appr_notify_step($db, $st, 'An approval is waiting for you');
        elseif ($st['maker_id'] !== null && (int)$st['maker_id'] !== $uid)
            appr_tell($db, [(int)$st['maker_id']], ['approved' => 'Your transaction is approved', 'rejected' => 'Your transaction was rejected', 'returned' => 'Your transaction was returned to you'][$st['status']] ?? 'Approval decided', appr_line($st, $db), (string)$st['link'] ?: 'modules/approvals/index.php?v=req&id=' . $id);
    } catch (Throwable $e) { error_log('appr after: ' . $e->getMessage()); }
    return $st;
}

/** Active logins who may act on the request's current step now (role holders covering the branch + delegates). */
function appr_step_approvers(PDO $db, array $req, ?int $stepNo = null): array {
    $steps = is_array($req['steps']) ? $req['steps'] : appr_steps((string)$req['steps']);
    $i = $stepNo ?? (int)$req['cur_step'];
    if (!isset($steps[$i])) return [];
    $role = $steps[$i]['role'];
    $cand = [];
    $s = $db->prepare('SELECT DISTINCT u.id, u.is_owner FROM users u LEFT JOIN user_role r ON r.user_id = u.id WHERE u.active = 1 AND (r.role_code = ? OR (u.is_owner = 1 AND ? = \'SUPERADMIN\'))');
    $s->execute([$role, $role]);
    foreach ($s->fetchAll() as $x) $cand[(int)$x['id']] = (bool)$x['is_owner'];
    try {
        $s = $db->prepare('SELECT d.grantee_id, u.is_owner FROM appr_delegation d JOIN users u ON u.id = d.grantee_id WHERE d.revoked_at IS NULL AND d.role_code = ? AND u.active = 1');
        $s->execute([$role]);
        foreach ($s->fetchAll() as $x) $cand[(int)$x['grantee_id']] = (bool)$x['is_owner'];
    } catch (Throwable $e) {}
    $probe = $req; $probe['cur_step'] = $i; $probe['status'] = 'open';
    $done = appr_approved_by($db, $req); $today = date('Y-m-d'); $o = [];
    foreach ($cand as $uid => $own) if (appr_eligible($probe, $uid, appr_who($db, $uid, $own), $done, $today)) $o[] = $uid;
    return $o;
}

function appr_line(array $r, ?PDO $db = null): string {
    $b = '';
    if ($r['branch_id'] !== null) foreach (branches(false) as $x) if ((int)$x['id'] === (int)$r['branch_id']) $b = ' · ' . $x['name'];
    return appr_type_label((string)$r['txn_type']) . ($r['title'] !== '' ? ' · ' . $r['title'] : '') . $b . ($r['amount'] !== null ? ' · ' . appr_money((int)$r['amount']) : '');
}

/** Notice (and email when on) to a list of logins. Never throws. */
function appr_tell(PDO $db, array $uids, string $title, string $body, string $url): void {
    $uids = array_values(array_unique(array_filter(array_map('intval', $uids))));
    if (!$uids) return;
    if (module_on('notify')) { require_once __DIR__ . '/push.php'; foreach ($uids as $id) notify_user($db, $id, 'approvals', $title, $body, $url); }
    if (!module_on('email') || !function_exists('mail_queue')) return;
    $s = $db->prepare('SELECT email FROM users WHERE id IN (' . implode(',', array_fill(0, count($uids), '?')) . ') AND active = 1');
    $s->execute($uids);
    foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $m) if (filter_var((string)$m, FILTER_VALIDATE_EMAIL)) {
        try { mail_queue($db, ['to' => $m, 'subject' => $title, 'text' => $body . "\n\nOpen Approvals in " . org('name') . '.'], 'notice', 'approvals'); } catch (Throwable $e) {}
    }
}

function appr_notify_step(PDO $db, array $req, string $title): void {
    appr_tell($db, appr_step_approvers($db, $req), $title, appr_line($req, $db), 'modules/approvals/index.php?v=req&id=' . (int)$req['id']);
}

/* ---------------- lists ---------------- */

function appr_rows(PDO $db, string $where, array $args = [], int $limit = 500): array {
    $s = $db->prepare("SELECT r.*, u.name AS maker_name, b.name AS branch_name FROM approval_request r LEFT JOIN users u ON u.id = r.maker_id LEFT JOIN branch b ON b.id = r.branch_id WHERE $where ORDER BY r.opened_at ASC, r.id ASC LIMIT " . max(1, min(2000, $limit)));
    $s->execute($args);
    $rows = $s->fetchAll();
    foreach ($rows as &$r) $r['steps'] = appr_steps((string)$r['steps']);
    return $rows;
}

/** What waits for this login now (mine = may act); oversight also sees the rest of the open queue. */
function appr_inbox(PDO $db, array $u): array {
    if (!appr_available($db)) return [];
    $who = appr_who($db, (int)$u['id'], !empty($u['is_owner'])); $over = appr_is_oversight($u); $today = date('Y-m-d'); $o = [];
    foreach (appr_rows($db, "r.status = 'open'") as $r) {
        $mine = appr_eligible($r, (int)$u['id'], $who, appr_approved_by($db, $r), $today);
        if (!$mine && !$over) continue;
        $o[] = $r + ['mine' => $mine];
    }
    return $o;
}

function appr_waiting(PDO $db, array $u): int { return count(array_filter(appr_inbox($db, $u), fn($r) => $r['mine'])); }

/** May this login read this request? Maker, anyone who acted on it, anyone who may act now, oversight. */
function appr_may_see(PDO $db, array $u, array $r): bool {
    if (appr_is_oversight($u) || ($r['maker_id'] !== null && (int)$r['maker_id'] === (int)$u['id'])) return true;
    $s = $db->prepare('SELECT 1 FROM approval_step_log WHERE request_id = ? AND by_user = ? LIMIT 1'); $s->execute([(int)$r['id'], (int)$u['id']]);
    return (bool)$s->fetchColumn() || appr_can_act($db, $u, $r);
}

function appr_trail(PDO $db, int $id): array {
    $s = $db->prepare('SELECT l.*, u.name AS who FROM approval_step_log l LEFT JOIN users u ON u.id = l.by_user WHERE l.request_id = ? ORDER BY l.id');
    $s->execute([$id]);
    return $s->fetchAll();
}

/** The report for a login: oversight sees every request; others what they raised, acted on or may act on. */
function appr_report(PDO $db, array $u, string $since): array {
    $over = appr_is_oversight($u); $uid = (int)$u['id'];
    $open = appr_rows($db, "r.status = 'open'", [], 1000);
    $dec = appr_rows($db, "r.status IN ('approved','rejected','returned') AND r.decided_at >= ?", [$since . ' 00:00:00'], 1000);
    $acted = [];
    if (!$over) { $s = $db->prepare('SELECT DISTINCT request_id FROM approval_step_log WHERE by_user = ?'); $s->execute([$uid]); $acted = array_flip(array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN))); }
    $who = appr_who($db, $uid, !empty($u['is_owner'])); $today = date('Y-m-d');
    $names = [];
    $nm = function (int $id) use ($db, &$names): string { if (!isset($names[$id])) { $s = $db->prepare('SELECT name FROM users WHERE id = ?'); $s->execute([$id]); $names[$id] = (string)$s->fetchColumn(); } return $names[$id]; };
    $keep = fn(array $r) => $over || ($r['maker_id'] !== null && (int)$r['maker_id'] === $uid) || isset($acted[(int)$r['id']]);
    $openKeep = []; $aps = [];
    foreach ($open as $r) {
        if (!$keep($r) && !appr_eligible($r, $uid, $who, appr_approved_by($db, $r), $today)) continue;
        $openKeep[] = $r; $aps[(int)$r['id']] = array_map($nm, appr_step_approvers($db, $r));
    }
    return appr_report_compute(['open' => $openKeep, 'decided' => array_values(array_filter($dec, $keep)), 'approvers' => $aps, 'now' => time()]) + ['scope' => $over ? 'all' : 'mine'];
}

/* ---------------- delegations ---------------- */

function appr_delegations(PDO $db, bool $activeOnly = true): array {
    try {
        return $db->query('SELECT d.*, g.name AS grantee_name, b.name AS branch_name, x.name AS granted_name FROM appr_delegation d LEFT JOIN users g ON g.id = d.grantee_id LEFT JOIN branch b ON b.id = d.branch_id LEFT JOIN users x ON x.id = d.granted_by'
            . ($activeOnly ? ' WHERE d.revoked_at IS NULL' : '') . ' ORDER BY d.id DESC')->fetchAll();
    } catch (Throwable $e) { return []; }
}

function appr_deleg_add(PDO $db, array $u, array $in): int {
    if (!appr_is_admin($u)) throw new RuntimeException('Only the matrix keepers give delegations.');
    $d = appr_deleg_input($in, role_labels(), array_map('intval', array_column(branches(false), 'id')), (int)$u['id'], date('Y-m-d'));
    $s = $db->prepare('SELECT active FROM users WHERE id = ?'); $s->execute([$d['grantee_id']]);
    if ((int)$s->fetchColumn() !== 1) throw new InvalidArgumentException('Pick an active login.');
    $db->prepare('INSERT INTO appr_delegation (grantee_id, role_code, branch_id, limit_amount, valid_from, valid_till, reason, granted_by) VALUES (?,?,?,?,?,?,?,?)')
       ->execute([$d['grantee_id'], $d['role_code'], $d['branch_id'], $d['limit_amount'], $d['valid_from'], $d['valid_till'], $d['reason'], (int)$u['id']]);
    $id = (int)$db->lastInsertId();
    audit((int)$u['id'], 'appr_deleg_grant', 'delegation ' . $id . ' to user ' . $d['grantee_id'] . ' as ' . $d['role_code']);
    return $id;
}

function appr_deleg_revoke(PDO $db, array $u, int $id, string $reason): void {
    if (!appr_is_admin($u)) throw new RuntimeException('Only the matrix keepers take delegations back.');
    $reason = mb_substr(trim(strip_tags($reason)), 0, 500);
    if (mb_strlen($reason) < 3) throw new InvalidArgumentException('Give the reason.');
    $db->prepare('UPDATE appr_delegation SET revoked_by = ?, revoked_at = NOW(), revoke_reason = ? WHERE id = ? AND revoked_at IS NULL')->execute([(int)$u['id'], $reason, $id]);
    audit((int)$u['id'], 'appr_deleg_revoke', 'delegation ' . $id);
}

/* ---------------- settings, digest opt-in ---------------- */

function appr_settings_save(PDO $db, array $u, array $in): array {
    if (!appr_is_admin($u)) throw new RuntimeException('Only the matrix keepers change these settings.');
    [$o, $e] = appr_settings_check($in, role_labels());
    if ($e) throw new InvalidArgumentException(implode(' ', $e));
    $db->prepare('INSERT INTO module_state (module_key, enabled, roles, settings, updated_by) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE settings = VALUES(settings), updated_by = VALUES(updated_by)')
       ->execute(['approvals', 1, implode(',', (module_states()['approvals']['roles'] ?? []) ?: module_roles('approvals')), json_encode($o), (int)$u['id']]);
    audit((int)$u['id'], 'appr_settings', 'escalation ' . ($o['esc_on'] ? 'on' : 'off') . ' digest ' . ($o['digest_on'] ? 'on' : 'off'));
    return $o;
}

function appr_digest_opted(PDO $db, int $uid): bool {
    try { $s = $db->prepare('SELECT on_flag FROM appr_digest_optin WHERE user_id = ?'); $s->execute([$uid]); return (int)$s->fetchColumn() === 1; } catch (Throwable $e) { return false; }
}
function appr_digest_optin(PDO $db, int $uid, bool $on): void {
    $db->prepare('INSERT INTO appr_digest_optin (user_id, on_flag) VALUES (?,?) ON DUPLICATE KEY UPDATE on_flag = VALUES(on_flag)')->execute([$uid, $on ? 1 : 0]);
}

/* ---------------- the hourly tick: reminders, escalation, digest ---------------- */

/** Returns [reminders, escalations, digests] sent. Never decides anything. */
function appr_tick(PDO $db, ?int $now = null, bool $forceDigest = false): array {
    if (!appr_available($db)) return [0, 0, 0];
    $now ??= time(); $set = appr_settings(); $rem = 0; $esc = 0;
    $open = appr_rows($db, "r.status = 'open'", [], 500);
    foreach ($open as $r) {
        $age = appr_age_days((string)$r['opened_at'], $now); $band = appr_band($age, APPR_REMIND_DAYS);
        if ($band === 0) continue;
        $ins = $db->prepare("INSERT IGNORE INTO appr_notice (request_id, kind, band) VALUES (?, 'remind', ?)"); $ins->execute([(int)$r['id'], $band * 100 + (int)$r['round']]);
        if ($ins->rowCount() !== 1) continue;
        appr_tell($db, appr_step_approvers($db, $r), 'An approval is still waiting', appr_line($r, $db) . ' — waiting ' . $age . ' days', 'modules/approvals/index.php?v=req&id=' . (int)$r['id']);
        $rem++;
    }
    if ($open && !empty($set['esc_on'])) {
        $sent = [];
        foreach ($db->query("SELECT request_id, band FROM appr_notice WHERE kind = 'escalate'") as $x) $sent[(int)$x['request_id'] . ':' . (int)$x['band']] = 1;
        $byId = array_column($open, null, 'id');
        foreach (appr_escalate_due($open, $set, $sent, $now) as $d) {
            $ins = $db->prepare("INSERT IGNORE INTO appr_notice (request_id, kind, band) VALUES (?, 'escalate', ?)"); $ins->execute([$d['id'], $d['band']]);
            if ($ins->rowCount() !== 1) continue;
            $r = $byId[$d['id']];
            appr_tell($db, appr_escalate_targets($db, $r, (string)$set['esc_to'], $set), 'An approval needs escalation', appr_line($r, $db) . ' — waiting ' . $d['age'] . ' days, not yet actioned', 'modules/approvals/index.php?v=req&id=' . $d['id']);
            $esc++;
        }
    }
    return [$rem, $esc, appr_digest_run($db, $set, $now, $forceDigest)];
}

function appr_escalate_targets(PDO $db, array $r, string $to, array $set): array {
    $ids = []; $over = $to === 'oversight' || $to === 'both';
    if ($to === 'next' || $to === 'both') {
        if ((int)$r['cur_step'] + 1 < count($r['steps'])) $ids = appr_step_approvers($db, $r, (int)$r['cur_step'] + 1); else $over = true;
    }
    if ($over && $set['oversight_roles']) {
        $s = $db->prepare('SELECT DISTINCT u.id FROM users u LEFT JOIN user_role r ON r.user_id = u.id WHERE u.active = 1 AND (r.role_code IN (' . implode(',', array_fill(0, count($set['oversight_roles']), '?')) . ')'
            . (in_array('SUPERADMIN', $set['oversight_roles'], true) ? ' OR u.is_owner = 1' : '') . ')');
        $s->execute($set['oversight_roles']);
        $ids = array_merge($ids, array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN)));
    }
    return array_values(array_diff(array_unique($ids), [(int)$r['maker_id']]));
}

function appr_digest_run(PDO $db, array $set, int $now, bool $force): int {
    if (empty($set['digest_on'])) return 0;
    $db->exec("INSERT IGNORE INTO appr_kv (k, v) VALUES ('digest_sent', '')");
    $last = (string)$db->query("SELECT v FROM appr_kv WHERE k = 'digest_sent'")->fetchColumn();
    $week = appr_digest_due_week($set, $last, $now, $force);
    if ($week === '') return 0;
    $c = $db->prepare("UPDATE appr_kv SET v = ? WHERE k = 'digest_sent' AND v = ?"); $c->execute([$week, $last]);
    if ($c->rowCount() !== 1) return 0;
    $n = 0;
    foreach ($db->query('SELECT o.user_id, u.* FROM appr_digest_optin o JOIN users u ON u.id = o.user_id WHERE o.on_flag = 1 AND u.active = 1 LIMIT 2000')->fetchAll() as $x) {
        try {
            $u = ['id' => (int)$x['user_id'], 'is_owner' => (int)$x['is_owner'], 'roles' => user_roles((int)$x['user_id'], (bool)$x['is_owner'])];
            $mine = array_filter(appr_inbox($db, $u), fn($r) => $r['mine']);
            $ages = array_map(fn($r) => appr_age_days((string)$r['opened_at'], $now), $mine);
            $line = appr_digest_line(count($mine), count(array_filter($ages, fn($a) => $a >= max(APPR_REMIND_DAYS))), $ages ? max($ages) : 0);
            if ($line === '') continue;
            appr_tell($db, [(int)$x['user_id']], 'Your weekly approvals summary', $line, 'modules/approvals/index.php');
            $n++;
        } catch (Throwable $e) { error_log('appr digest ' . $x['user_id'] . ': ' . $e->getMessage()); }
    }
    return $n;
}
