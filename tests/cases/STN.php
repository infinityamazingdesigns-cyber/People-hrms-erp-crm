<?php
// Stationery requests (lib/stationery.php) — synthetic data only.
require_once WN_ROOT . '/lib/stationery.php';
[$l, $e] = stn_lines_input(['item' => ['TEST Pen', '', 'TEST Pad'], 'qty' => ['3', '', '1'], 'unit' => ['pcs', '', ''], 'remarks' => ['blue', '', '']], 200);
t('STN01 item lines: blanks skipped, unit defaults, one line needed, quantity in range',
    $e === '' && count($l) === 2 && $l[1]['unit'] === 'pcs' && $l[0]['remarks'] === 'blue'
    && stn_lines_input(['item' => [''], 'qty' => ['']], 200)[1] !== '' && stn_lines_input(['item' => ['TEST Pen'], 'qty' => ['0']], 200)[1] !== ''
    && stn_lines_input(['item' => [''], 'qty' => ['2']], 200)[1] !== '' && stn_lines_input(['item' => ['TEST Pen'], 'qty' => ['201']], 200)[1] !== '');
$r = ['user_id' => 5, 'status' => 'pending']; $rt = ['approve' => true, 'issue' => true];
t('STN02 nobody decides or issues their own; the matrix holds the desk until it clears; withdraw only while free',
    stn_can($r, 5, $rt, false, false) === ['withdraw' => true, 'decide' => false, 'issue' => false]
    && stn_can($r, 9, $rt, false, false)['decide'] && !stn_can($r, 9, $rt, true, false)['decide'] && stn_can($r, 9, $rt, true, true)['decide']
    && !stn_can($r, 5, $rt, true, false)['withdraw'] && stn_can(['status' => 'approved'] + $r, 9, $rt, false, true)['issue'] && !stn_can(['status' => 'approved'] + $r, 5, $rt, false, true)['issue']
    && !stn_can($r, 9, ['approve' => false, 'issue' => true], false, false)['decide']);
$L = [['id' => 1, 'item' => 'TEST Pen', 'qty' => 3], ['id' => 2, 'item' => 'TEST Pad', 'qty' => 2]];
t('STN03 issuing: blank = as asked, never more than asked, something must be given',
    stn_issue_check($L, [])[0] === [1 => 3, 2 => 2] && stn_issue_check($L, [1 => '1', 2 => '0'])[0] === [1 => 1, 2 => 0]
    && stn_issue_check($L, [1 => '4'])[1] !== '' && stn_issue_check($L, [1 => '0', 2 => '0'])[1] !== '');
[$s, $e] = stn_settings_check(['approve_roles' => ['HROPS', 'NOPE'], 'issue_roles' => [], 'catalogue' => "TEST Pen\n\nTEST Pen\nTEST Pad", 'qty_max' => '0'], ['HROPS' => 'h']);
t('STN04 settings and rights', $s['approve_roles'] === ['HROPS'] && count($e) === 1 && $s['catalogue'] === "TEST Pen\nTEST Pad" && $s['qty_max'] === 1
    && stn_rights_for(['EMPLOYEE'], STN_DEFAULTS) === ['approve' => false, 'issue' => false, 'configure' => false] && stn_rights_for(['STORE'], STN_DEFAULTS)['issue'] && stn_no('2026-27', 12) === 'STN/2026-27/0012');
$src = (string)file_get_contents(WN_ROOT . '/lib/stationery.php');
t('STN05 joins the approval matrix as type stationery; nothing deleted; audit chained',
    isset(APPR_TYPES['stationery']) || str_contains((string)file_get_contents(WN_ROOT . '/lib/approvals.php'), "'stationery'  => ['label' => 'Stationery request'")
    && str_contains($src, "appr_begin(\$db, 'stationery'") && !preg_match('/\bDELETE\s+FROM\b|\bDROP\b|\bTRUNCATE\b/i', $src) && in_array('stn_', AUDIT_CHAINED_PREFIXES, true));
