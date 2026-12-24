<?php
// HR worklist & Employee 360 — one to-do list across people's records, and one read-only overview of a person. Nothing is
// stored here: each check and each card comes from its own module, and only when that module is on and open to this login
// under that module's own rule. Branch scope as the employee list, never the viewer's own record, people who left are out.
// No amounts and no ID numbers: only what is missing, counts and dates. Pure functions first.
declare(strict_types=1);
require_once __DIR__ . '/employees.php';

const WL_BUCKETS = ['pay' => 'Payroll details', 'certs' => 'Certificates', 'safety' => 'Emergency & safety', 'cover' => 'Insurance', 'profile' => 'Personal details', 'waiting' => 'Waiting for HR'];
/** key => [label, how urgent, bucket, source module] */
const WL_CHECKS = [
    'cert_ended' => ['Certificate ended', 50, 'certs', 'certs'],
    'bank' => ['No bank details', 40, 'pay', 'kyc'],
    'fund_id' => ['Provident fund: no number', 40, 'pay', 'kyc'],
    'emergency' => ['No emergency contact', 30, 'safety', 'profile'],
    'cert_soon' => ['Certificate ending soon', 25, 'certs', 'certs'],
    'tax_id' => ['No tax number', 20, 'pay', 'kyc'],
    'fund_nominee' => ['Provident fund: no nominee', 15, 'pay', 'family'],
    'blood' => ['Blood group missing', 15, 'safety', 'profile'],
    'card' => ['Insured, no card number', 15, 'cover', 'insurance'],
    'waiting' => ['Change waiting for HR', 15, 'waiting', 'employees'],
    'profile' => ['Personal details not complete', 10, 'profile', 'profile'],
];
const WL_DEFAULTS = ['off' => []];

function wl_settings(): array { $s = module_states()['worklist']['settings'] ?? []; return array_replace(WL_DEFAULTS, array_intersect_key($s, WL_DEFAULTS)); }
/** Settings from the form: ticked checks are shown, the rest are off. Pure. @return array{0:array,1:list<string>} */
function wl_settings_check(array $in): array {
    $on = array_intersect(array_keys(WL_CHECKS), array_filter((array)($in['checks'] ?? []), 'is_string'));
    return [['off' => array_values(array_diff(array_keys(WL_CHECKS), $on))], $on ? [] : ['Keep at least one check.']];
}

/**
 * What is open for one person. $f holds only the facts this login may see; a fact that is not there raises nothing.
 * kyc = keys on file (or already sent to HR), fund = in the provident fund, nominee = has a nominee, profile = saved
 * details, filled = [filled, total], cover = [insured, has a card], certs = [state, …], waiting = number of changes. Pure.
 * @return list<string> check keys, most urgent first
 */
function wl_checks_of(array $f, array $off = []): array {
    $o = []; $no = fn(string $k) => isset($f['kyc']) && !in_array($k, $f['kyc'], true); $blank = fn(string $k) => isset($f['profile']) && trim((string)($f['profile'][$k] ?? '')) === '';
    if ($no('bank_acct')) $o[] = 'bank';
    if ($no('tax_id')) $o[] = 'tax_id';
    if (!empty($f['fund'])) { if ($no('social_id')) $o[] = 'fund_id'; if (isset($f['nominee']) && !$f['nominee']) $o[] = 'fund_nominee'; }
    if ($blank('em_name') || $blank('em_phone')) $o[] = 'emergency';
    if ($blank('blood')) $o[] = 'blood';
    if (isset($f['filled']) && $f['filled'][0] < $f['filled'][1]) $o[] = 'profile';
    if (isset($f['cover']) && $f['cover'][0] && !$f['cover'][1]) $o[] = 'card';
    if (in_array('ended', $f['certs'] ?? [], true)) $o[] = 'cert_ended';
    if (in_array('soon', $f['certs'] ?? [], true)) $o[] = 'cert_soon';
    if (($f['waiting'] ?? 0) > 0) $o[] = 'waiting';
    return array_values(array_intersect(array_keys(WL_CHECKS), array_diff($o, $off)));
}
function wl_weight(array $checks): int { return array_sum(array_map(fn($c) => WL_CHECKS[$c][1], $checks)); }
/** People per heading, each person once however many things are open under it. Pure. */
function wl_counts(array $rows): array {
    $o = array_fill_keys(array_keys(WL_BUCKETS), 0);
    foreach ($rows as $r) foreach (array_unique(array_map(fn($c) => WL_CHECKS[$c][2], $r['checks'])) as $b) $o[$b]++;
    return $o;
}
/** Filter by heading, branch and words, then most urgent first. Pure. */
function wl_pick(array $rows, array $f): array {
    $q = trim((string)($f['q'] ?? '')); $b = (string)($f['b'] ?? ''); $br = (int)($f['branch'] ?? 0);
    $rows = array_filter($rows, fn($r) => ($b === '' || in_array($b, array_map(fn($c) => WL_CHECKS[$c][2], $r['checks']), true)) && (!$br || (int)$r['branch_id'] === $br)
        && ($q === '' || mb_stripos($r['name'] . ' ' . $r['code'] . ' ' . $r['department'], $q) !== false));
    usort($rows, fn($x, $y) => [$y['weight'], $x['name'], $x['code']] <=> [$x['weight'], $y['name'], $y['code']]);
    return $rows;
}

/* ---------------- database ---------------- */

/** Run a source module's reader only when the module is on and open to this login; a fault in one never stops the rest. */
function wl_from(array $u, string $key, string $lib, callable $f) {
    if (!module_allowed($u, $key)) return null;
    try { require_once WN_ROOT . '/lib/' . $lib . '.php'; return $f(); } catch (Throwable $e) { error_log("worklist $key: " . $e->getMessage()); return null; }
}
function wl_upper(array $rows, string $k = 'emp_code'): array { $o = []; foreach ($rows as $r) $o[strtoupper((string)$r[$k])][] = $r; return $o; }

/** The provident fund applies here (country rules) and these codes are in it: yes / no only, never an amount. null = not known. */
function wl_fund(PDO $db): ?array {
    if (!module_on('payroll')) return null;
    try {
        require_once WN_ROOT . '/lib/payroll.php';
        if (empty(pay_rules($db, date('Y-m'))['pf']['on'])) return null;
        return array_map('strtoupper', $db->query('SELECT emp_code FROM pay_emp WHERE pf_on = 1 AND active = 1')->fetchAll(PDO::FETCH_COLUMN));
    } catch (Throwable $e) { error_log('worklist payroll: ' . $e->getMessage()); return null; }
}

/** Everyone in scope with something open, plus how many people were looked at and which checks this login can see. */
function wl_build(PDO $db, array $u, ?string $today = null): array {
    $today ??= date('Y-m-d'); $me = strtoupper((string)($u['emp_code'] ?? '')); $off = wl_settings()['off']; $S = []; $wait = [];
    $people = array_values(array_filter(emp_on_roll($db, $u, $today), fn($e) => $me === '' || strtoupper($e['code']) !== $me));
    $addWait = function (array $codes) use (&$wait) { foreach ($codes as $c) $wait[strtoupper((string)$c)] = ($wait[strtoupper((string)$c)] ?? 0) + 1; };

    $kyc = wl_from($u, 'kyc', 'kyc', function () use ($db, $u, $addWait) {
        if (!kyc_is_hr($u)) return null; $o = [];
        foreach ($db->query('SELECT emp_code, hints FROM employee_kyc') as $r) $o[strtoupper($r['emp_code'])] = array_keys(array_filter(json_decode((string)$r['hints'], true) ?: [], fn($v) => (string)$v !== ''));
        foreach ($db->query("SELECT emp_code, hints FROM employee_kyc_change WHERE status = 'hr'") as $r) $o[strtoupper($r['emp_code'])] = array_merge($o[strtoupper($r['emp_code'])] ?? [], array_keys(json_decode((string)$r['hints'], true) ?: []));
        $addWait(array_column(kyc_waiting($db, $u), 'emp_code')); return $o;
    });
    $pf = wl_from($u, 'profile', 'profile', function () use ($db, $u, $addWait) {
        if (!pf_is_hr($u) || !data_allowed($u, 'personal')) return null; $o = [];
        foreach ($db->query('SELECT emp_code, data FROM employee_profile') as $r) $o[strtoupper($r['emp_code'])] = json_decode((string)$r['data'], true) ?: [];
        $addWait(array_column(pf_waiting($db, $u), 'emp_code')); return $o;
    });
    $fam = wl_from($u, 'family', 'family', function () use ($db, $u, $addWait) {
        if (!fam_can($u)) return null; $o = [];
        foreach (fam_list($db, $u) as $r) { $o[strtoupper($r['code'])] = $r['nominee_n'] > 0; if ($r['state'] === 'wrong') $addWait([$r['code']]); }
        return $o;
    });
    $cert = wl_from($u, 'certs', 'certs', function () use ($db, $u, $today) {
        if (!crt_can($u)) return null; $o = [];
        foreach (crt_list($db, $u, $today) as $r) $o[strtoupper($r['code'])][] = $r['state'];
        return $o;
    });
    $ins = wl_from($u, 'insurance', 'insurance', function () use ($db, $u, $today) {
        if (!ins_can($u)) return null; $o = []; $days = (int)ins_settings()['renew_days']; $L = [];
        foreach (ins_policies($db) as $p) if (!in_array(ins_period_state($p['cover_from'], $p['cover_till'], $today, $days), ['over', 'future'], true)) $L[(int)$p['id']] = true;
        foreach ($db->query('SELECT policy_id, emp_code, card_no FROM ins_member WHERE covered = 1') as $r) if (isset($L[(int)$r['policy_id']])) $o[strtoupper($r['emp_code'])][] = trim((string)$r['card_no']) !== '';
        return ['people' => $o, 'renew' => ins_renewals($db, $today)];
    });
    $fund = $kyc !== null || $fam !== null ? wl_fund($db) : null;

    $rows = [];
    foreach ($people as $e) {
        $c = strtoupper($e['code']); $f = ['waiting' => $wait[$c] ?? 0];
        if ($kyc !== null) $f['kyc'] = $kyc[$c] ?? [];
        if ($pf !== null) { $f['profile'] = $pf[$c] ?? []; $f['filled'] = pf_completeness($f['profile']); }
        if ($fam !== null) $f['nominee'] = $fam[$c] ?? false;
        if ($cert !== null) $f['certs'] = $cert[$c] ?? [];
        if ($ins !== null && isset($ins['people'][$c])) $f['cover'] = [true, !in_array(false, $ins['people'][$c], true)];
        if ($fund !== null) $f['fund'] = in_array($c, $fund, true);
        if ($k = wl_checks_of($f, $off)) $rows[] = ['id' => (int)$e['id'], 'code' => $e['code'], 'name' => $e['name'], 'department' => (string)$e['department'], 'branch_id' => (int)$e['branch_id'], 'checks' => $k, 'weight' => wl_weight($k)];
    }
    $src = ['kyc' => $kyc !== null, 'profile' => $pf !== null, 'family' => $fam !== null, 'certs' => $cert !== null, 'insurance' => $ins !== null];
    $src['employees'] = $src['kyc'] || $src['profile'] || $src['family'];
    $on = array_filter(array_keys(WL_CHECKS), fn($k) => !in_array($k, $off, true) && !empty($src[WL_CHECKS[$k][3]]) && (!str_starts_with($k, 'fund_') || $fund !== null));
    return ['rows' => $rows, 'people' => count($people), 'checks' => array_values($on), 'renew' => $ins['renew'] ?? []];
}

/** The screen where HR puts a check right; '' = the person fills it in under My profile or My KYC. */
function wl_link(string $check, array $r): string {
    return match (WL_CHECKS[$check][3]) {
        'certs' => 'certs/index.php?e=' . (int)$r['id'], 'family' => 'family/index.php?e=' . (int)$r['id'], 'insurance' => 'insurance/index.php',
        'employees' => 'worklist/person.php?e=' . (int)$r['id'], default => '',
    };
}

/** May this login open the overview of this person? In scope, never their own, not someone who left. */
function wl_may(array $u, ?array $e, string $today): bool {
    return $e && (int)$e['active'] && emp_status($e, $today) !== 'left' && emp_in_scope($u, $e) && strcasecmp((string)($u['emp_code'] ?? ''), (string)$e['code']) !== 0;
}

/**
 * The cards of one person: [title, lines, link, tone]. A card is left out when its module is off or closed to this login.
 * Lines are counts, names of things and dates — never an amount, an ID number, a note or a rating.
 */
function wl_cards(PDO $db, array $u, array $e, ?string $today = null): array {
    $today ??= date('Y-m-d'); $c = strtoupper((string)$e['code']); $id = (int)$e['id']; $C = [];
    $dt = fn($v) => $v ? date(org('date_format') ?: 'd M Y', strtotime((string)$v)) : '';
    $n = fn(int $k, string $one, string $many) => $k . ' ' . ($k === 1 ? $one : $many);
    $add = function (string $key, string $lib, callable $f) use ($u, &$C) { $x = wl_from($u, $key, $lib, $f); if ($x) $C[$key] = $x; };

    $add('profile', 'profile', function () use ($db, $u, $c, $n) {
        if (!pf_is_hr($u) || !data_allowed($u, 'personal')) return null;
        $p = pf_profile($db, $c); [$a, $t] = pf_completeness($p); $w = count(array_filter(pf_waiting($db, $u), fn($r) => strtoupper((string)$r['emp_code']) === $c));
        $em = trim((string)($p['em_name'] ?? '')) !== '' && trim((string)($p['em_phone'] ?? '')) !== '';
        return ['Personal details', array_filter(["$a of $t filled in", $em ? 'Emergency contact on file' : 'No emergency contact', $w ? $n($w, 'change', 'changes') . ' waiting for HR' : '']), 'profile/index.php?view=hr', $em && $a === $t ? 'ok' : 'todo'];
    });
    $add('kyc', 'kyc', function () use ($db, $u, $c) {
        if (!kyc_is_hr($u)) return null;
        $r = kyc_record($db, $c); $h = array_filter($r['hints'], fn($v) => (string)$v !== ''); $L = [];
        foreach (['tax_id', 'bank_acct'] as $k) $L[] = kyc_label($k, kyc_country()) . ': ' . (!isset($h[$k]) ? 'missing' : (isset($r['verified'][$k]) ? 'verified' : 'on file, not verified'));
        if (array_filter(kyc_waiting($db, $u), fn($x) => strtoupper((string)$x['emp_code']) === $c)) $L[] = 'A change is waiting for HR';
        return ['ID & bank details', $L, 'kyc/index.php?view=hr', isset($r['verified']['tax_id'], $r['verified']['bank_acct']) ? 'ok' : 'todo'];
    });
    $add('family', 'family', function () use ($db, $u, $e, $id, $n) {
        if (!fam_may($u, $e)) return null; $v = fam_now($db, $id); $s = fam_state($v);
        return ['Family & nominations', $v ? [$n((int)$v['family_n'], 'family member', 'family members'), $n((int)$v['nominee_n'], 'nominee', 'nominees'), FAM_STATES[$s]] : [FAM_STATES[$s]], 'family/index.php?e=' . $id, $s === 'ok' ? 'ok' : 'todo'];
    });
    $add('certs', 'certs', function () use ($db, $u, $e, $id, $today, $dt) {
        if (!crt_may($u, $e)) return null; $soon = max(crt_settings()['alert_days']); $L = []; $bad = false;
        foreach (crt_of($db, $id) as $r) { [$s] = crt_state($r['expires_on'], $today, $soon); $bad = $bad || in_array($s, ['ended', 'soon'], true); $L[] = $r['kind'] . ' · ' . ($s === 'none' ? 'no end date' : ($s === 'ended' ? 'ended ' : 'until ') . $dt($r['expires_on'])); }
        return ['Certificates', $L ?: ['None on file'], 'certs/index.php?e=' . $id, $bad ? 'bad' : ($L ? 'ok' : '')];
    });
    $add('insurance', 'insurance', function () use ($db, $u, $e, $c, $today) {
        if (!ins_may_person($u, $e)) return null; $L = []; $miss = false; $days = (int)ins_settings()['renew_days'];
        foreach (ins_policies($db) as $p) {
            if (in_array(ins_period_state($p['cover_from'], $p['cover_till'], $today, $days), ['over', 'future'], true)) continue;
            $m = ins_member_get($db, (int)$p['id'], $c); if (!$m || !(int)$m['covered']) continue;
            $has = trim((string)$m['card_no']) !== ''; $miss = $miss || !$has; $L[] = $p['name'] . ' · ' . ($has ? 'card on file' : 'no card number');
        }
        return ['Insurance', $L ?: ['Not insured under a policy in force'], 'insurance/index.php', $miss ? 'todo' : ($L ? 'ok' : '')];
    });
    $add('leave', 'leave', function () use ($db, $u, $e, $n) {
        if (!lv_is_hr($u)) return null; $L = []; $f = fn($x) => rtrim(rtrim(number_format((float)$x, 2, '.', ''), '0'), '.'); $names = array_column(lv_types($db), 'name', 'code');
        foreach (lv_balance_for($db, $e)['rows'] as $k => $r) if ($r['left'] !== null) $L[] = ($names[$k] ?? $k) . ': ' . $f($r['left']) . ' left' . ($r['waiting'] > 0 ? ', ' . $f($r['waiting']) . ' waiting' : '');
        return ['Leave this year', $L ?: ['No leave type with a yearly limit'], 'leave/index.php?view=balances&code=' . urlencode($e['code']), ''];
    });
    $add('probation', 'probation', function () use ($db, $u, $e, $today, $dt) {
        if (!pr_can($db, $u, $e) || !$e['doj']) return null;
        $end = pr_end($e, (int)pr_settings()['months']); $d = pr_decided($db, $e['code']); $o = pr_open_of($db, $e['code']);
        $L = [$d ? ($d['decision'] === 'confirm' ? 'Confirmed' : 'Not confirmed') : ($end > $today ? 'On probation until ' . $dt($end) : 'Probation ended ' . $dt($end))]; if ($o) $L[] = 'Review: ' . PR_STATUS[$o['status']];
        return ['Probation', $L, 'probation/index.php?code=' . urlencode($e['code']), $o ? 'todo' : ''];
    });
    $add('training', 'training', function () use ($db, $u, $e, $n) {
        if (!tr_can_see($db, $u, $e['code'])) return null; $T = tr_of($db, $e['code']); $k = fn(string $s) => count(array_filter($T, fn($r) => $r['status'] === $s));
        return ['Training', $T ? array_filter([$n($k('completed'), 'training', 'trainings') . ' completed', $k('enrolled') ? $k('enrolled') . ' under way' : '']) : ['None recorded'], 'training/index.php?view=people&code=' . urlencode($e['code']), ''];
    });
    $add('pms', 'pms', function () use ($db, $u, $e) {
        if (!pms_is_hr($u)) return null; $T = pms_holdings($db, $e['code']);
        return ['Performance sheets', $T ? array_map(fn($r) => $r['title'] . ' · ' . (int)$r['share'] . '%', $T) : ['No sheet linked'], 'pms/index.php?view=sheets', ''];
    });
    $add('conduct', 'conduct', function () use ($db, $u, $e, $today) {
        if (!dc_can_see($db, $u, $e['code'])) return null; $A = array_filter(dc_cases_of($db, $e['code']), fn($r) => !empty($r['issued_at'])); $o = count(dc_open_of($A, $today, dc_settings()['lapse']));
        return ['Feedback & conduct', $A ? [count($A) . ' issued in all, ' . $o . ' still counting'] : ['No cases issued'], 'conduct/index.php?view=person&code=' . urlencode($e['code']), $o ? 'todo' : ''];
    });
    $add('assets', 'assets', function () use ($db, $e, $n) {
        $H = as_mine($db, $e['code'])['held']; $w = count(array_filter($H, fn($r) => $r['needs_ack']));
        return ['Company assets', $H ? array_filter([implode(', ', array_map(fn($r) => $r['cat'] . ' ' . $r['tag'], array_slice($H, 0, 6))) . (count($H) > 6 ? ' and ' . (count($H) - 6) . ' more' : ''), $w ? $w . ' not confirmed by the person' : '']) : ['Nothing held'], 'assets/index.php?q=' . urlencode($e['code']), $w ? 'todo' : ''];
    });
    $add('uniform', 'uniform', function () use ($db, $u, $c) {
        $r = unf_rights($u); if (!$r['stock'] && !$r['allot'] && !$r['confirm']) return null; $H = unf_holdings($db, unf_scope($u), $c);
        return ['Uniform & safety gear', $H ? array_map(fn($x) => trim($x['item_name'] . ' ' . $x['size']) . ' × ' . (int)$x['held'], $H) : ['Nothing held'], 'uniform/index.php', ''];
    });
    return $C;
}
