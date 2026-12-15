<?php
// Uniform, PPE & quarters (lib/uniform.php) — synthetic data only.
require_once WN_ROOT . '/lib/uniform.php';
t('UN01 stock and holding effect of each movement', unf_effect('in', 5) === [5, 0] && unf_effect('open', 3) === [3, 0] && unf_effect('issue', 2) === [-2, 2]
    && unf_effect('return', 1) === [1, -1] && unf_effect('adj', 4, -1) === [-4, 0] && unf_effect('adj', 4) === [4, 0]);
t('UN02 an issue above stock, a return above the holding, no instruction or no person are refused',
    unf_move_problem('issue', 6, 5, 0, 'TEST Boss', true) !== '' && unf_move_problem('return', 3, 9, 2, 'TEST Boss', true) !== ''
    && unf_move_problem('in', 2, 0, 0, '  ', false) !== '' && unf_move_problem('issue', 1, 5, 0, 'TEST Boss', false) !== ''
    && unf_move_problem('issue', 5, 5, 0, 'TEST Boss', true) === '' && unf_move_problem('return', 2, 0, 2, 'TEST Boss', true) === '' && unf_move_problem('rev', 1, 1, 1, 'x', true) !== '' && unf_move_problem('in', 0, 0, 0, 'x', false) !== '');
$iss = ['kind' => 'issue', 'qty' => 2, 'delta' => -2, 'hold' => 2, 'person_code' => 'TST1', 'reversed_by' => null];
t('UN03 reversal: opposite line; never twice, never a reversal, never below zero',
    unf_reverse_of($iss) === [2, -2] && unf_reverse_problem($iss, 0, 2) === '' && unf_reverse_problem($iss, 0, 1) !== ''
    && unf_reverse_problem(['reversed_by' => 5] + $iss, 0, 2) !== '' && unf_reverse_problem(['kind' => 'rev'] + $iss, 0, 2) !== ''
    && unf_reverse_problem(['kind' => 'in', 'qty' => 5, 'delta' => 5, 'hold' => 0, 'person_code' => '', 'reversed_by' => null], 3, 0) !== '');
t('UN04 next set due from the last issue; due / soon / not yet',
    unf_next_due('2026-01-15', 6) === '2026-07-15' && unf_next_due('2026-01-15', 0) === '' && unf_next_due('', 6) === ''
    && unf_due_state('2026-07-15', '2026-07-15', 30) === 'due' && unf_due_state('2026-08-01', '2026-07-15', 30) === 'soon' && unf_due_state('2026-12-01', '2026-07-15', 30) === '' && unf_due_state('', '2026-07-15', 30) === '');
t('UN05 a bed only in an open room with a free bed, on someone\'s instruction, one bed a person (family may share a name)',
    unf_stay_problem(true, 2, 1, false, 'emp', 'TEST A', 'TEST Boss') === '' && unf_stay_problem(true, 2, 2, false, 'emp', 'TEST A', 'TEST Boss') !== ''
    && unf_stay_problem(false, 2, 0, false, 'emp', 'TEST A', 'TEST Boss') !== '' && unf_stay_problem(true, 2, 0, true, 'emp', 'TEST A', 'TEST Boss') !== ''
    && unf_stay_problem(true, 2, 0, false, 'emp', 'TEST A', '') !== '' && unf_stay_problem(true, 2, 0, false, 'party', 'TEST A', 'x') !== '' && unf_stay_problem(true, 2, 0, true, 'family', 'TEST Kid', 'x') === '');
t('UN06 slip numbers by year (year start from settings)', unf_fy('2026-03-31', 4) === '2025-26' && unf_fy('2026-04-01', 4) === '2026-27' && unf_fy('2026-06-01', 1) === '2026' && unf_slip_no('2026-27', 7) === 'UNI/2026-27/0007');
$pp = [['kind' => 'emp', 'code' => 'TST1', 'name' => 'TEST Asha'], ['kind' => 'worker', 'code' => 'PW0002', 'name' => 'TEST Ravi'], ['kind' => 'emp', 'code' => 'TST3', 'name' => 'TEST Ravi']];
t('UN07 people found by "Name (CODE)", a code, or one exact name — never a guess',
    unf_find($pp, 'TEST Asha (TST1)')['code'] === 'TST1' && unf_find($pp, 'pw0002')['code'] === 'PW0002' && unf_find($pp, 'test asha')['code'] === 'TST1'
    && unf_find($pp, 'TEST Ravi') === null && unf_find($pp, 'TEST') === null && unf_find($pp, '') === null);
[$s, $e] = unf_settings_check(['stock_roles' => ['STORE', 'NOPE'], 'allot_roles' => [], 'confirm_roles' => ['SUPERADMIN'], 'soon_days' => '999'], ['STORE' => 's', 'SUPERADMIN' => 'x']);
t('UN08 rights from role lists; settings clean; employees hold no right by default',
    $s['stock_roles'] === ['STORE'] && count($e) === 1 && $s['soon_days'] === 120 && unf_rights_for(['EMPLOYEE'], UNF_DEFAULTS) === ['stock' => false, 'allot' => false, 'confirm' => false, 'configure' => false]
    && unf_rights_for(['STORE'], UNF_DEFAULTS)['allot'] && !unf_rights_for(['STORE'], UNF_DEFAULTS)['confirm'] && unf_rights_for(['HRMANAGER'], UNF_DEFAULTS)['configure']);
$src = (string)file_get_contents(WN_ROOT . '/lib/uniform.php');
t('UN09 nothing deleted; the ledger is only added to (reversal marks the original)', !preg_match('/\bDELETE\s+FROM\b|\bDROP\b|\bTRUNCATE\b/i', $src)
    && substr_count($src, 'UPDATE unf_move') === 1 && str_contains($src, 'UPDATE unf_move SET reversed_by') && in_array('unf_', AUDIT_CHAINED_PREFIXES, true));
