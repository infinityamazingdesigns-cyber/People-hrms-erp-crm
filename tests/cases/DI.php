<?php
/* Bring in data: leave balances, salary, shifts, bank & ID details (lib/data_import.php, admin/data_import.php). No database. */
require_once WN_ROOT . '/lib/data_import.php';
t('DI01 months, dates, yes / no, amounts, weekly offs read the way people type them',
    di_month('2026-04') === '2026-04' && di_month('04/2026') === '2026-04' && di_month('Apr 2026') === '2026-04' && di_month('April-26') === '2026-04' && di_month('13/2026') === null
    && di_date('01/04/2026') === '2026-04-01' && di_date('2026-4-1') === '2026-04-01' && di_date('31/02/2026') === null
    && di_yes('Yes') === true && di_yes('N/A') === false && di_yes('maybe') === null && di_amount('₹ 45,000.50') === 45000.5 && di_amount('-5') === null
    && di_weekoffs('Saturday & Sunday') === ['sat', 'sun'] && di_weekoffs('Sun, Sun') === ['sun'] && di_weekoffs('none') === [] && di_weekoffs('Funday') === null && di_weekoffs('') === null);
$table = [['Leave balances as on 1 Apr'], ['Emp Code', 'Employee Name', 'Leave Type', 'Opening Balance'], ['E1', 'TEST – Asha Rao', 'CL', '6'], ['', '', '', ''], ['e2', 'TEST – Ben Das', 'sl', '3.5']];
$rows = di_rows($table, di_cols('leave'));
t('DI02 the title row is found below a heading, columns by their titles, blank rows dropped', count($rows) === 2 && $rows[0] === [3, ['code' => 'E1', 'name' => 'TEST – Asha Rao', 'type' => 'CL', 'days' => '6']] && $rows[1][0] === 5);
$emps = ['E1' => ['id' => 1, 'code' => 'E1', 'name' => 'TEST – Asha Rao', 'branch_id' => 1], 'E2' => ['id' => 2, 'code' => 'E2', 'name' => 'TEST – Ben Das', 'branch_id' => 1]];
$ctx = ['types' => ['CL' => [], 'SL' => [], 'LOP' => []], 'left' => ['E1' => ['CL' => 4.0, 'SL' => 8.0, 'LOP' => null], 'E2' => ['CL' => 6.0, 'SL' => 3.5]]];
$pl = di_plan('leave', array_merge($rows, [[6, ['code' => 'E1', 'type' => 'LOP', 'days' => '2']], [7, ['code' => 'E9', 'type' => 'CL', 'days' => '1']],
    [8, ['code' => 'E2', 'name' => 'TEST – Carla', 'type' => 'CL', 'days' => '1']], [9, ['code' => 'E1', 'type' => 'CL', 'days' => '2.25']], [10, ['code' => 'E1', 'type' => 'CL', 'days' => '5']]]), $emps, $ctx);
t('DI03 leave: balance set as a change (6 − 4 = +2); same balance = Same; no-limit type, unknown code, another person\'s code, quarter days and a repeat refused',
    $pl[0]['status'] === 'Update' && $pl[0]['data']['delta'] == 2.0 && $pl[1]['status'] === 'Same' && $pl[2]['status'] === 'Error' && str_contains($pl[3]['why'], 'not on the employee master')
    && str_contains($pl[4]['why'], 'belongs to TEST – Ben Das') && $pl[5]['status'] === 'Error' && str_contains($pl[6]['why'], 'twice') && di_counts($pl) === ['New' => 0, 'Update' => 1, 'Same' => 1, 'Error' => 5]);
$sctx = ['ctc' => ['E1' => ['2026-04' => 50000.0]], 'profile' => ['E1' => ['pf_on' => 1, 'pf_full' => 0, 'pt_exempt' => 0, 'esic_on' => null, 'pay_mode' => 'bank']], 'locked_after' => '2026-03', 'today_ym' => '2026-12'];
$sp = di_plan('salary', [[2, ['code' => 'E1', 'ctc' => '50,000', 'from' => 'Apr 2026']], [3, ['code' => 'E2', 'actc' => '6,00,000', 'from' => '2026-05', 'pf' => 'no', 'esic' => 'auto', 'mode' => 'NEFT']],
    [4, ['code' => 'E1', 'ctc' => '55000', 'from' => '03/2026']], [5, ['code' => 'E2', 'ctc' => '', 'from' => '2026-06']], [6, ['code' => 'E1', 'ctc' => '52000', 'from' => '2026-07', 'pf' => 'perhaps']]], $emps, $sctx);
t('DI04 salary: same CTC and settings = Same; annual ÷ 12; a month already confirmed, no CTC and unreadable yes / no refused',
    $sp[0]['status'] === 'Same' && $sp[1]['status'] === 'New' && $sp[1]['data']['ctc'] == 50000.0 && $sp[1]['data']['pf_on'] === 0 && $sp[1]['data']['esic_on'] === '' && $sp[1]['data']['pay_mode'] === 'bank'
    && str_contains($sp[2]['why'], 'confirmed up to 2026-03') && $sp[3]['status'] === 'Error' && $sp[4]['status'] === 'Error');
$hctx = ['rules' => ['E1' => ['2026-04-01' => ['start_time' => '09:30', 'end_time' => '18:30', 'flexible' => 0, 'use_branch_shift' => 0, 'weekoffs' => 'Sun']]], 'today' => '2026-12-15'];
$hp = di_plan('shifts', [[2, ['code' => 'E1', 'from' => '01/04/2026', 'start' => '09:30', 'end' => '18:30', 'wo' => 'Sun']], [3, ['code' => 'E2', 'from' => '2026-05-01', 'start' => 'Flexible', 'wo' => 'Sat, Sun']],
    [4, ['code' => 'E1', 'from' => '2026-04-01', 'start' => '9:30', 'end' => '9:30', 'wo' => 'Sun']], [5, ['code' => 'E2', 'from' => '2026-06-01', 'start' => '', 'end' => '', 'wo' => 'Fri']], [6, ['code' => 'E2', 'from' => '2026-07-01', 'start' => '10:00', 'end' => '19:00', 'wo' => 'Moonday']]], $emps, $hctx);
t('DI05 shifts: the same rule = Same; flexible; same start and end refused through the shift module\'s own check; branch hours with other offs; a wrong day refused',
    $hp[0]['status'] === 'Same' && $hp[1]['status'] === 'New' && $hp[1]['data']['in']['mode'] === 'flexible' && $hp[2]['status'] === 'Error' && str_contains($hp[2]['why'], 'same time')
    && $hp[3]['status'] === 'New' && $hp[3]['data']['in']['mode'] === 'branch' && $hp[4]['status'] === 'Error');
$kctx = ['country' => 'XX', 'values' => ['E1' => ['bank_acct' => 'ACC123456', 'tax_id' => 'TID-001']], 'verified' => ['E1' => ['bank_acct' => ['by' => 9]]], 'waiting' => ['E2' => ['bank_code' => 'BANK01']]];
$kp = di_plan('kyc', [[2, ['code' => 'E1', 'bank_acct' => 'ACC999999', 'tax_id' => 'TID-002', 'national_id' => 'X1234567']], [3, ['code' => 'E2', 'bank_code' => 'BANK01']], [4, ['code' => 'E2', 'bank_acct' => '12']]], $emps, $kctx);
t('DI06 bank & ID: a verified value is never replaced from a file; national ID cut to the last 4; already waiting = Same; shown masked only; wrong format refused',
    $kp[0]['status'] === 'Update' && !isset($kp[0]['data']['vals']['bank_acct']) && $kp[0]['data']['vals']['national_id'] === '4567' && str_contains($kp[0]['why'], 'Kept as verified')
    && !str_contains($kp[0]['show'], 'TID-002') && str_contains($kp[0]['show'], 'XXD002') && $kp[1]['status'] === 'Same' && $kp[2]['status'] === 'Error');
$page = (string)file_get_contents(WN_ROOT . '/admin/data_import.php'); $lib = (string)file_get_contents(WN_ROOT . '/lib/data_import.php'); $kyc = (string)file_get_contents(WN_ROOT . '/lib/kyc.php');
t('DI07 page: gated, CSRF, plan sealed in the session for one hour and own login only, the file deleted after reading, template has no data',
    str_contains($page, "module_require('employees')") && str_contains($page, 'check_csrf();') && str_contains($page, "'box' => seal(json_encode(\$plan))") && str_contains($page, "\$sess['uid'] !== (int)\$u['id'] || time() - \$sess['at'] > DI_TTL")
    && str_contains($lib, 'finally { @unlink($tmp); }') && str_contains($page, 'fputcsv($o, di_template('));
t('DI08 saves go through each module\'s own rules; imported bank / ID wait for the KYC desk and never by the importer; your own records are left out; counts only in the log',
    str_contains($lib, 'lv_adjust($db, $u, $e,') && str_contains($lib, 'pay_profile_save($db, $u,') && str_contains($lib, 'shift_save($db, $u, $e,') && str_contains($lib, 'VALUES (0,?,?,?,?,?)')
    && str_contains($kyc, "(int)(\$r['sent_by'] ?? 0) === (int)\$u['id']) throw") && str_contains($kyc, "(int)(\$r['sent_by'] ?? 0) === (int)\$u['id'] ||")
    && str_contains($lib, "strcasecmp(\$c, (string)(\$u['emp_code'] ?? '')) !== 0") && !preg_match("/audit\([^;]*\\\$vals\[/", $lib) && !preg_match('/\bDELETE\b|\bTRUNCATE\b/i', $lib));
