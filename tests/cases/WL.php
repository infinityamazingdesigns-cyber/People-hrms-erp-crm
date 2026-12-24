<?php
// WL01–WL09 · HR worklist & Employee 360 (lib/worklist.php) — synthetic data only.
require_once WN_ROOT . '/lib/worklist.php';
$wlAll = ['kyc' => ['bank_acct', 'tax_id', 'social_id'], 'fund' => true, 'nominee' => true, 'profile' => ['em_name' => 'TEST E', 'em_phone' => '1', 'blood' => 'O+'], 'filled' => [18, 18], 'cover' => [true, true], 'certs' => ['ok', 'none'], 'waiting' => 0];
t('WL01 a complete record raises nothing', wl_checks_of($wlAll) === []);
t('WL02 a fact this login may not see raises nothing', wl_checks_of([]) === [] && wl_checks_of(['fund' => true]) === [] && wl_checks_of(['kyc' => []]) === ['bank', 'tax_id']);
t('WL03 fund checks only for people in the fund', wl_checks_of(['kyc' => ['bank_acct', 'tax_id'], 'nominee' => false, 'fund' => false]) === [] && wl_checks_of(['kyc' => ['bank_acct', 'tax_id'], 'nominee' => false, 'fund' => true]) === ['fund_id', 'fund_nominee']);
t('WL04 half an emergency contact is none; a card only for the insured', wl_checks_of(['profile' => ['em_name' => 'TEST E', 'em_phone' => ' ', 'blood' => 'O+']]) === ['emergency'] && wl_checks_of(['cover' => [false, false]]) === [] && wl_checks_of(['cover' => [true, false]]) === ['card']);
t('WL05 every check is listed by urgency, and a check switched off stays away', wl_checks_of(['certs' => ['soon', 'ended'], 'kyc' => [], 'waiting' => 2]) === ['cert_ended', 'bank', 'cert_soon', 'tax_id', 'waiting'] && wl_checks_of(['kyc' => []], ['bank']) === ['tax_id']
    && array_column(WL_CHECKS, 1) === (function ($w) { rsort($w); return $w; })(array_column(WL_CHECKS, 1)) && array_diff(array_column(WL_CHECKS, 2), array_keys(WL_BUCKETS)) === []);
$wlR = [['id' => 1, 'code' => 'T1', 'name' => 'TEST B', 'department' => 'Office', 'branch_id' => 1, 'checks' => ['bank', 'tax_id'], 'weight' => 60], ['id' => 2, 'code' => 'T2', 'name' => 'TEST A', 'department' => 'Store', 'branch_id' => 2, 'checks' => ['cert_ended', 'bank'], 'weight' => 90], ['id' => 3, 'code' => 'T3', 'name' => 'TEST A', 'department' => 'Store', 'branch_id' => 1, 'checks' => ['bank', 'tax_id'], 'weight' => 60]];
t('WL06 a person counts once per heading', wl_counts($wlR)['pay'] === 3 && wl_counts($wlR)['certs'] === 1 && wl_counts([])['pay'] === 0);
t('WL07 most urgent first, then by name; filters by heading, branch and words', array_column(wl_pick($wlR, []), 'id') === [2, 3, 1] && array_column(wl_pick($wlR, ['b' => 'certs']), 'id') === [2] && array_column(wl_pick($wlR, ['branch' => 1, 'q' => 'office']), 'id') === [1]);
$wlE = ['code' => 'T9', 'active' => 1, 'last_day' => null, 'resign_date' => null, 'branch_id' => 1]; $wlU = ['id' => 0, 'emp_code' => 'T1', 'roles' => ['HRMANAGER'], 'branches' => [1]];
t('WL08 the overview refuses one\'s own record, another branch, people who left and nobody', wl_may($wlU, $wlE, '2026-12-24') && !wl_may(['emp_code' => 't9'] + $wlU, $wlE, '2026-12-24') && !wl_may($wlU, ['branch_id' => 2] + $wlE, '2026-12-24')
    && !wl_may($wlU, ['last_day' => '2026-12-23'] + $wlE, '2026-12-24') && !wl_may($wlU, ['active' => 0] + $wlE, '2026-12-24') && !wl_may($wlU, null, '2026-12-24'));
$wlSrc = (string)file_get_contents(WN_ROOT . '/lib/worklist.php');
t('WL09 settings keep known checks, every source sits behind module_allowed(), and nothing is written', wl_settings_check(['checks' => ['bank', 'x']])[0]['off'] === array_values(array_diff(array_keys(WL_CHECKS), ['bank'])) && wl_settings_check([])[1] !== []
    && str_contains($wlSrc, 'if (!module_allowed($u, $key)) return null;') && !preg_match('/\b(INSERT|UPDATE|DELETE|REPLACE)\b/', $wlSrc));
