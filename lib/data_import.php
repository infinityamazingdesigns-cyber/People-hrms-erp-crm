<?php
/**
 * Bring in data — one screen to load a new organisation's records from its own spreadsheets. Employees (with reporting
 * lines) and holidays use their modules' own imports; this file adds leave opening balances, salary (monthly CTC + pay
 * settings), shifts & weekly offs, and bank & ID details. Every import: template → Check (writes nothing) → Save the
 * ticked rows through the module's own save rules. A second save of the same file adds nothing ("Same"). Rows are
 * matched by employee code; a name in the file must be the same person. The file is never kept. Bank and ID values are
 * sealed in the session between Check and Save, shown masked, and go to the KYC desk as a change to verify (never
 * straight onto the record; never by the person who imported them). Audit lines carry counts only.
 */
declare(strict_types=1);
require_once __DIR__ . '/employees.php';
require_once __DIR__ . '/kyc.php';
require_once __DIR__ . '/leave.php';
require_once __DIR__ . '/payroll.php';
require_once __DIR__ . '/shifts.php';
require_once __DIR__ . '/table_read.php';

/** kind => [label, module, what it does, template columns]. */
const DI_KINDS = [
    'leave' => ['Leave opening balances', 'leave', 'Sets each person\'s balance left this leave year, by leave type (a balance change with a note).',
        ['Employee code', 'Name', 'Leave type', 'Balance']],
    'salary' => ['Salary and pay settings', 'payroll', 'Monthly CTC from a month, provident fund, state insurance, professional tax and how pay is made.',
        ['Employee code', 'Name', 'Monthly CTC', 'From month', 'PF', 'ESIC', 'PT exempt', 'Pay by']],
    'shifts' => ['Shifts and weekly offs', 'shifts', 'Each person\'s shift hours and weekly offs from a date (or the branch\'s hours with other weekly offs).',
        ['Employee code', 'Name', 'From date', 'Shift start', 'Shift end', 'Weekly offs']],
    'kyc' => ['Bank and ID details', 'kyc', 'ID numbers and the salary bank account, checked by the country\'s formats and sent to the KYC desk to verify.',
        ['Employee code', 'Name']],   // + the KYC pack's own field labels (di_template())
];
const DI_MAX_ROWS = 5000;
const DI_TTL = 3600;
const DI_DAYS = ['mon' => 'Mon', 'tue' => 'Tue', 'wed' => 'Wed', 'thu' => 'Thu', 'fri' => 'Fri', 'sat' => 'Sat', 'sun' => 'Sun'];

/* ---------------- pure ---------------- */

/** Column titles each field accepts (tbl_key form). */
function di_cols(string $kind, string $country = 'XX'): array {
    $base = ['code' => ['employeecode', 'empcode', 'code', 'employeeno', 'empno', 'employeeid', 'staffid'], 'name' => ['name', 'employeename', 'fullname']];
    return $base + match ($kind) {
        'leave' => ['type' => ['leavetype', 'type', 'leave', 'leavecode'], 'days' => ['balance', 'openingbalance', 'days', 'left', 'available', 'balancedays']],
        'salary' => ['ctc' => ['monthlyctc', 'ctc', 'ctcpermonth', 'monthlysalary'], 'actc' => ['annualctc', 'ctcperyear', 'yearlyctc', 'ctcannual'],
            'from' => ['frommonth', 'from', 'effectivefrom', 'month', 'fromym'], 'pf' => ['pf', 'providentfund', 'pfmember'], 'pf_full' => ['pffullwages', 'pfonfullwages', 'pffull'],
            'esic' => ['esic', 'esi', 'stateinsurance'], 'pt' => ['ptexempt', 'professionaltaxexempt', 'noprofessionaltax'], 'mode' => ['payby', 'paymode', 'paymentmode', 'mode']],
        'shifts' => ['from' => ['fromdate', 'from', 'effectivefrom', 'startdate'], 'start' => ['shiftstart', 'start', 'intime', 'fromtime', 'starttime'],
            'end' => ['shiftend', 'end', 'outtime', 'endtime'], 'wo' => ['weeklyoffs', 'weeklyoff', 'weekoffs', 'weekoff', 'offdays']],
        'kyc' => di_kyc_cols($country),
        default => [],
    };
}
/** KYC fields: their keys and the country pack's labels are both accepted as titles. */
function di_kyc_cols(string $country): array {
    $o = [];
    foreach (array_keys(KYC_FIELDS) as $k) {
        $lab = kyc_label($k, $country);
        $o[$k] = array_values(array_unique([tbl_key($k), tbl_key($lab), tbl_key(preg_replace('/\s*\(.*\)$/', '', $lab))]));
    }
    return $o;
}
/** Template columns for a kind (KYC: the pack's own labels). */
function di_template(string $kind, string $country = 'XX'): array {
    $h = DI_KINDS[$kind][3];
    if ($kind === 'kyc') foreach (array_keys(KYC_FIELDS) as $k) $h[] = preg_replace('/\s*\(.*\)$/', '', kyc_label($k, $country));
    return $h;
}

/** Rows of a read table → list of [line no, field => value]. Blank rows dropped. Pure. */
function di_rows(array $table, array $cols, int $need = 2): array {
    [$hi, $map] = tbl_map($table, $cols, $need);
    if ($hi < 0 || !isset($map['code'])) return [];
    $o = [];
    foreach (array_slice($table, $hi + 1, null, true) as $i => $r) {
        $x = []; foreach ($map as $f => $j) $x[$f] = trim((string)($r[$j] ?? ''));
        if (implode('', $x) === '') continue;
        $o[] = [$i + 1, $x];
        if (count($o) >= DI_MAX_ROWS) break;
    }
    return $o;
}

/** Yes / no words. null = blank or not understood. Pure. */
function di_yes(string $v): ?bool {
    $k = strtolower(trim($v));
    if (in_array($k, ['y', 'yes', '1', 'true', 'on', 'member', 'applicable'], true)) return true;
    if (in_array($k, ['n', 'no', '0', 'false', 'off', 'not applicable', 'na', 'n/a', 'exempt'], true)) return false;
    return null;
}
/** A month as YYYY-MM from "2026-04", "04/2026", "Apr 2026", "April-26". Pure. */
function di_month(string $v): ?string {
    $v = trim($v);
    if (preg_match('/^(\d{4})-(\d{1,2})(?:-\d{1,2})?$/', $v, $m) && (int)$m[2] >= 1 && (int)$m[2] <= 12) return sprintf('%04d-%02d', $m[1], $m[2]);
    if (preg_match('#^(\d{1,2})[/.-](\d{4})$#', $v, $m) && (int)$m[1] >= 1 && (int)$m[1] <= 12) return sprintf('%04d-%02d', $m[2], $m[1]);
    if (preg_match('/^([A-Za-z]{3,9})[\s\-\/]+(\d{2}|\d{4})$/', $v, $m)) {
        $t = strtotime('1 ' . $m[1] . ' ' . (strlen($m[2]) === 2 ? '20' . $m[2] : $m[2]));
        return $t ? date('Y-m', $t) : null;
    }
    return null;
}
/** A date as YYYY-MM-DD from ISO or day-first "15/04/2026". Pure. */
function di_date(string $v): ?string {
    $v = trim($v);
    if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $v, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) return sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
    if (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$#', $v, $m) && checkdate((int)$m[2], (int)$m[1], (int)$m[3])) return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    return null;
}
/** "Sun", "Sat, Sun", "Saturday & Sunday", "none" → list of day keys; null when a word is not a day. Pure. */
function di_weekoffs(string $v): ?array {
    $v = strtolower(trim($v));
    if ($v === '' ) return null;
    if (in_array($v, ['none', 'no', 'nil', '-'], true)) return [];
    $o = [];
    foreach (preg_split('/\s*(?:,|;|\/|&|\+|\band\b)\s*/', $v) ?: [] as $w) {
        $k = substr(trim($w), 0, 3);
        if ($k === '') continue;
        if (!isset(DI_DAYS[$k])) return null;
        $o[] = $k;
    }
    return array_values(array_unique($o));
}
/** A money figure: digits with commas / spaces / currency signs. Pure. */
function di_amount(string $v): ?float {
    $c = preg_replace('/[^\d.\-]/', '', str_replace(',', '', $v));
    return $c !== '' && is_numeric($c) && (float)$c >= 0 ? round((float)$c, 2) : null;
}

/** Common checks: the code exists and a name in the file is the same person. Returns [employee, error]. Pure. */
function di_person(array $x, array $emps): array {
    $code = strtoupper(trim((string)($x['code'] ?? '')));
    if ($code === '') return [null, 'No employee code.'];
    $e = $emps[$code] ?? null;
    if (!$e) return [null, 'Code ' . $code . ' is not on the employee master — add the person first.'];
    if (trim((string)($x['name'] ?? '')) !== '' && !emp_same_person((string)$e['name'], (string)$x['name'])) return [$e, 'Code ' . $code . ' belongs to ' . $e['name'] . ' here, not ' . $x['name'] . '.'];
    return [$e, ''];
}

/**
 * Plan rows. Each plan line: ['line', 'status' (New / Update / Same / Error), 'code', 'name', 'show' (safe text),
 * 'data' (what Save needs), 'why']. Pure: everything it compares against is passed in.
 *  leave:  $ctx = ['types' => code => [limit?], 'left' => code => type => days left]
 *  salary: $ctx = ['ctc' => code => [from_ym => ctc], 'profile' => code => pay_emp row, 'locked_after' => code => ?, 'today_ym']
 *  shifts: $ctx = ['rules' => code => from_day => row, 'today']
 *  kyc:    $ctx = ['country', 'values' => code => values on file, 'verified' => code => field => …, 'waiting' => code => values]
 */
function di_plan(string $kind, array $rows, array $emps, array $ctx): array {
    $plan = []; $seen = [];
    foreach ($rows as [$line, $x]) {
        [$e, $err] = di_person($x, $emps);
        $p = ['line' => $line, 'status' => 'Error', 'code' => $e['code'] ?? strtoupper((string)($x['code'] ?? '')), 'name' => $e['name'] ?? (string)($x['name'] ?? ''), 'show' => '', 'data' => [], 'why' => $err];
        if ($err === '') $p = match ($kind) {
            'leave' => di_plan_leave($p, $x, $ctx), 'salary' => di_plan_salary($p, $x, $ctx),
            'shifts' => di_plan_shift($p, $x, $ctx), 'kyc' => di_plan_kyc($p, $x, $ctx), default => $p,
        };
        if ($p['status'] !== 'Error') {
            $key = $p['code'] . '|' . ($p['data']['key'] ?? '');
            if (isset($seen[$key])) { $p['status'] = 'Error'; $p['why'] = 'Same person and ' . ($kind === 'leave' ? 'leave type' : ($kind === 'kyc' ? 'details' : 'date')) . ' twice in the file (line ' . $seen[$key] . ').'; }
            $seen[$key] ??= $line;
        }
        $plan[] = $p;
    }
    return $plan;
}

function di_plan_leave(array $p, array $x, array $ctx): array {
    $t = strtoupper(trim((string)($x['type'] ?? '')));
    if (!array_key_exists($t, $ctx['types'])) { $p['why'] = 'Leave type "' . ($x['type'] ?? '') . '" is not set up (use its code: ' . implode(', ', array_keys($ctx['types'])) . ').'; return $p; }
    $d = trim((string)($x['days'] ?? ''));
    if (!is_numeric($d) || (float)$d < 0 || (float)$d > 366 || fmod((float)$d * 2, 1) != 0) { $p['why'] = 'Balance: days in halves (e.g. 7.5).'; return $p; }
    $left = $ctx['left'][$p['code']][$t] ?? null;
    if ($left === null) { $p['why'] = $t . ' has no yearly limit, so it has no balance to set.'; return $p; }
    $delta = round((float)$d - (float)$left, 1);
    $p['show'] = $t . ': ' . rtrim(rtrim(number_format((float)$left, 1), '0'), '.') . ' → ' . rtrim(rtrim(number_format((float)$d, 1), '0'), '.') . ' days';
    $p['data'] = ['key' => $t, 'type' => $t, 'delta' => $delta];
    $p['status'] = $delta == 0.0 ? 'Same' : 'Update'; $p['why'] = '';
    return $p;
}

function di_plan_salary(array $p, array $x, array $ctx): array {
    $m = di_amount((string)($x['ctc'] ?? '')); $a = di_amount((string)($x['actc'] ?? ''));
    if ($m === null && $a !== null) $m = round($a / 12, 2);
    if ($m === null || $m <= 0 || $m > 100000000) { $p['why'] = 'Give a monthly CTC (or an annual CTC).'; return $p; }
    $from = di_month((string)($x['from'] ?? '')) ?? (string)$ctx['today_ym'];
    if (trim((string)($x['from'] ?? '')) !== '' && di_month((string)$x['from']) === null) { $p['why'] = 'From month: like 2026-04 or Apr 2026.'; return $p; }
    if (($la = $ctx['locked_after'] ?? null) && $from <= $la) { $p['why'] = 'Payroll is confirmed up to ' . $la . ' — the CTC must start after that.'; return $p; }
    $prof = $ctx['profile'][$p['code']] ?? null;
    $yn = fn(string $k, ?bool $def) => ($v = trim((string)($x[$k] ?? ''))) === '' ? $def : di_yes($v);
    $pf = $yn('pf', $prof ? (bool)$prof['pf_on'] : true); $pff = $yn('pf_full', $prof ? (bool)$prof['pf_full'] : false);
    $pt = $yn('pt', $prof ? (bool)$prof['pt_exempt'] : false);
    $ev = strtolower(trim((string)($x['esic'] ?? '')));
    $esic = $ev === '' ? ($prof ? $prof['esic_on'] : null) : (in_array($ev, ['auto', 'by ceiling', 'ceiling'], true) ? null : di_yes($ev));
    if ($pf === null || $pff === null || $pt === null || ($ev !== '' && !in_array($ev, ['auto', 'by ceiling', 'ceiling'], true) && $esic === null)) { $p['why'] = 'PF, ESIC and PT exempt: yes / no (ESIC may also be "auto").'; return $p; }
    $mv = strtolower(trim((string)($x['mode'] ?? '')));
    $mode = $mv === '' ? ($prof['pay_mode'] ?? 'bank') : (str_starts_with($mv, 'ch') ? 'cheque' : (str_starts_with($mv, 'ca') ? 'cash' : (str_starts_with($mv, 'b') || str_contains($mv, 'neft') ? 'bank' : '')));
    if ($mode === '') { $p['why'] = 'Pay by: bank, cheque or cash.'; return $p; }
    $esicN = $esic === null ? null : (int)$esic;
    $same = ($ctx['ctc'][$p['code']][$from] ?? null) !== null && abs((float)$ctx['ctc'][$p['code']][$from] - $m) < 0.005;
    $profSame = $prof && (int)$prof['pf_on'] === (int)$pf && (int)$prof['pf_full'] === (int)$pff && (int)$prof['pt_exempt'] === (int)$pt
        && ($prof['esic_on'] === null ? null : (int)$prof['esic_on']) === $esicN && $prof['pay_mode'] === $mode;
    $p['data'] = ['key' => $from, 'ctc' => $same ? '' : $m, 'from_ym' => $from, 'pf_on' => (int)$pf, 'pf_full' => (int)$pff, 'pt_exempt' => (int)$pt, 'esic_on' => $esicN === null ? '' : (string)$esicN, 'pay_mode' => $mode];
    $p['show'] = 'CTC ' . number_format($m, 2) . ' a month from ' . $from . ' · PF ' . ($pf ? 'yes' : 'no') . ' · ESIC ' . ($esicN === null ? 'auto' : ($esicN ? 'yes' : 'no')) . ' · ' . PAY_MODES[$mode];
    $p['status'] = $same && $profSame ? 'Same' : (isset($ctx['ctc'][$p['code']]) || $prof ? 'Update' : 'New'); $p['why'] = '';
    return $p;
}

function di_plan_shift(array $p, array $x, array $ctx): array {
    $from = di_date((string)($x['from'] ?? '')) ?? (trim((string)($x['from'] ?? '')) === '' ? (string)$ctx['today'] : null);
    if ($from === null) { $p['why'] = 'From date: like 2026-04-01 or 01/04/2026.'; return $p; }
    $s = strtolower(trim((string)($x['start'] ?? ''))); $e = trim((string)($x['end'] ?? ''));
    $mode = in_array($s, ['flexible', 'flexi', 'flex'], true) ? 'flexible' : (in_array($s, ['', 'branch', 'branch hours', 'as branch'], true) && $e === '' ? 'branch' : 'fixed');
    $wo = di_weekoffs((string)($x['wo'] ?? ''));
    if (trim((string)($x['wo'] ?? '')) !== '' && $wo === null) { $p['why'] = 'Weekly offs: day names like Sun or Sat, Sun (or none).'; return $p; }
    $in = ['from_day' => $from, 'mode' => $mode, 'start' => $s, 'end' => $e, 'weekoffs' => $wo ?? [], 'wo_branch' => $wo === null ? '1' : '', 'note' => 'Brought in from a file'];
    try { $row = shift_check($in, (string)$ctx['today']); } catch (Throwable $ex) { $p['why'] = $ex->getMessage(); return $p; }
    $cur = $ctx['rules'][$p['code']][$from] ?? null;
    $same = $cur && $cur['start_time'] === $row['start_time'] && $cur['end_time'] === $row['end_time'] && (int)$cur['flexible'] === $row['flexible']
        && (int)$cur['use_branch_shift'] === $row['use_branch_shift'] && $cur['weekoffs'] === $row['weekoffs'];
    $p['data'] = ['key' => $from, 'in' => $in];
    $p['show'] = 'From ' . $from . ': ' . ($mode === 'flexible' ? 'flexible hours' : ($mode === 'branch' ? 'branch hours' : $row['start_time'] . '–' . $row['end_time']))
        . ' · weekly off ' . ($row['weekoffs'] === null ? 'as the branch' : ($row['weekoffs'] === '' ? 'none' : $row['weekoffs']));
    $p['status'] = $same ? 'Same' : ($cur ? 'Update' : 'New'); $p['why'] = '';
    return $p;
}

function di_plan_kyc(array $p, array $x, array $ctx): array {
    $vals = []; $err = [];
    foreach (array_keys(KYC_FIELDS) as $k) {
        if (trim((string)($x[$k] ?? '')) === '') continue;
        [$v, $e] = kyc_check($k, (string)$x[$k], (string)$ctx['country']);
        if ($e) $err[] = $e; elseif ($v !== '') $vals[$k] = $v;
    }
    if ($err) { $p['why'] = implode(' ', $err); return $p; }
    if (!$vals) { $p['why'] = 'No details in this row.'; return $p; }
    $on = $ctx['values'][$p['code']] ?? []; $ver = $ctx['verified'][$p['code']] ?? []; $wait = $ctx['waiting'][$p['code']] ?? [];
    $send = []; $kept = [];
    foreach ($vals as $k => $v) {
        if (($on[$k] ?? null) === $v || ($wait[$k] ?? null) === $v) continue;          // already on file or already waiting
        if (isset($ver[$k]) && ($on[$k] ?? '') !== '') { $kept[] = kyc_label($k, (string)$ctx['country']); continue; }   // verified: the person sends a change
        $send[$k] = $v;
    }
    $p['data'] = ['key' => 'kyc', 'vals' => $send];
    $p['show'] = $send ? implode(' · ', array_map(fn($k, $v) => kyc_label($k, (string)$ctx['country']) . ' ' . kyc_mask_one($k, $v), array_keys($send), $send)) : 'Nothing new';
    $p['why'] = $kept ? 'Kept as verified (the person sends a change for these): ' . implode(', ', $kept) . '.' : '';
    $p['status'] = $send ? ($on ? 'Update' : 'New') : 'Same';
    return $p;
}

/** Counts by status. Pure. */
function di_counts(array $plan): array { $c = ['New' => 0, 'Update' => 0, 'Same' => 0, 'Error' => 0]; foreach ($plan as $p) $c[$p['status']]++; return $c; }

/* ---------------- database ---------------- */

/** May this login use the import of $kind? (Module on + the module's own HR rule.) */
function di_can(array $u, string $kind): bool {
    if (!isset(DI_KINDS[$kind]) || !module_allowed($u, DI_KINDS[$kind][1])) return false;
    return match ($kind) {
        'leave' => (require_once __DIR__ . '/leave.php') && lv_super($u),
        'salary' => (require_once __DIR__ . '/payroll.php') && pay_can($u),
        'shifts' => (require_once __DIR__ . '/shifts.php') && shift_can_edit($u),
        'kyc' => (require_once __DIR__ . '/kyc.php') && kyc_is_hr($u),
        default => false,
    };
}

/** Employees this login may bring data in for: code => record (branch scope; never their own). */
function di_emps(PDO $db, array $u): array {
    $o = [];
    foreach (emp_all($db) as $c => $e) if (emp_in_scope($u, $e) && strcasecmp($c, (string)($u['emp_code'] ?? '')) !== 0) $o[$c] = $e;
    return $o;
}

/** Everything di_plan() compares against, read for the employees in the file. */
function di_context(PDO $db, string $kind, array $emps, array $codes): array {
    $codes = array_values(array_intersect(array_keys($emps), array_map('strtoupper', $codes)));
    switch ($kind) {
        case 'leave':
            require_once __DIR__ . '/leave.php';
            $types = []; foreach (lv_types($db) as $t) $types[strtoupper($t['code'])] = $t;
            $left = [];
            foreach ($codes as $c) foreach (lv_balance_for($db, $emps[$c])['rows'] as $t => $r) $left[$c][$t] = $r['left'];
            return ['types' => $types, 'left' => $left];
        case 'salary':
            require_once __DIR__ . '/payroll.php';
            $ctc = []; foreach (pay_ctc_rows($db) as $c => $rs) foreach ($rs as $r) $ctc[$c][$r['from_ym']] = (float)$r['ctc'];
            $prof = []; foreach ($db->query('SELECT * FROM pay_emp') as $r) $prof[strtoupper($r['emp_code'])] = $r;
            $la = $db->query("SELECT MAX(ym) FROM pay_month WHERE status IN ('confirmed','released')")->fetchColumn();
            return ['ctc' => $ctc, 'profile' => $prof, 'locked_after' => $la ?: null, 'today_ym' => date('Y-m')];
        case 'shifts':
            require_once __DIR__ . '/shifts.php';
            $rules = []; foreach ($db->query('SELECT * FROM shift_rule WHERE removed_at IS NULL') as $r) $rules[strtoupper($r['emp_code'])][$r['from_day']] = $r;
            return ['rules' => $rules, 'today' => date('Y-m-d')];
        case 'kyc':
            require_once __DIR__ . '/kyc.php';
            $vals = []; $ver = []; $wait = [];
            foreach ($codes as $c) { $r = kyc_record($db, $c, true); $vals[$c] = $r['values']; $ver[$c] = $r['verified']; }
            foreach ($db->query("SELECT emp_code, box FROM employee_kyc_change WHERE status = 'hr' AND sent_by IS NOT NULL") as $r)
                $wait[strtoupper($r['emp_code'])] = array_merge($wait[strtoupper($r['emp_code'])] ?? [], json_decode(unseal((string)$r['box']), true) ?: []);
            return ['country' => kyc_country(), 'values' => $vals, 'verified' => $ver, 'waiting' => $wait];
    }
    return [];
}

/** Read an uploaded file and plan it. Returns [plan, error]. The file is never kept. */
function di_check(PDO $db, array $u, string $kind, string $tmp, string $name): array {
    try { $table = tbl_read($tmp, $name, DI_MAX_ROWS + 20); } catch (Throwable $e) { return [[], $e->getMessage()]; }
    finally { @unlink($tmp); }
    require_once __DIR__ . '/kyc.php';
    $rows = di_rows($table, di_cols($kind, kyc_country()));
    if (!$rows) return [[], 'No title row with an employee code column — start from the template.'];
    $emps = di_emps($db, $u);
    $plan = di_plan($kind, $rows, $emps, di_context($db, $kind, $emps, array_map(fn($r) => (string)($r[1]['code'] ?? ''), $rows)));
    return [$plan, ''];
}

/** Save the ticked New / Update lines through each module's own rules. Returns [saved, errors]. */
function di_save(PDO $db, array $u, string $kind, array $plan, array $ticked, string $fileName = '', string $sha = ''): array {
    if (!di_can($u, $kind)) return [0, ['Not allowed.']];
    $emps = di_emps($db, $u); $saved = 0; $errs = [];
    foreach ($plan as $i => $p) {
        if (!in_array($i, $ticked, true) || !in_array($p['status'], ['New', 'Update'], true)) continue;
        $e = $emps[$p['code']] ?? null;
        if (!$e) { $errs[] = $p['code'] . ': not in your scope.'; continue; }
        try {
            switch ($kind) {
                case 'leave': lv_adjust($db, $u, $e, $p['data']['type'], (float)$p['data']['delta'], 'Opening balance brought in from a file'); break;
                case 'salary': pay_profile_save($db, $u, $e['code'], $p['data'] + ['note' => 'Brought in from a file']); break;
                case 'shifts': shift_save($db, $u, $e, $p['data']['in']); break;
                case 'kyc': di_kyc_send($db, $u, $e, $p['data']['vals']); break;
            }
            $saved++;
        } catch (Throwable $ex) { $errs[] = $p['code'] . ': ' . $ex->getMessage(); }
    }
    $db->prepare('INSERT INTO data_import (kind, file_name, file_sha, rows_read, saved, skipped, by_user) VALUES (?,?,?,?,?,?,?)')
       ->execute([$kind, mb_substr($fileName, 0, 160), $sha, count($plan), $saved, count($plan) - $saved, (int)$u['id']]);
    audit((int)$u['id'], 'data_import', $kind . ': ' . $saved . ' saved of ' . count($plan) . ' rows');
    return [$saved, $errs];
}

/** Imported bank / ID values become a change waiting for the KYC desk (user_id 0, sent_by = the importer). */
function di_kyc_send(PDO $db, array $u, array $emp, array $vals): int {
    if (!$vals) throw new RuntimeException('Nothing new.');
    $db->prepare("INSERT INTO employee_kyc_change (user_id, sent_by, emp_code, branch_id, box, hints) VALUES (0,?,?,?,?,?)")
       ->execute([(int)$u['id'], strtoupper($emp['code']), $emp['branch_id'], seal(json_encode($vals)), json_encode(kyc_hints($vals))]);
    $id = (int)$db->lastInsertId();
    audit((int)$u['id'], 'kyc_imported', '#' . $id . ' ' . implode(',', array_keys($vals)));
    return $id;
}

/** The import log (counts only). */
function di_history(PDO $db, int $limit = 30): array {
    return $db->query('SELECT d.*, u.name AS by_name FROM data_import d LEFT JOIN users u ON u.id = d.by_user ORDER BY d.id DESC LIMIT ' . max(1, min(200, $limit)))->fetchAll();
}
