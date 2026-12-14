<?php
// Approval matrix rules (lib/approvals.php) — synthetic data only.
require_once WN_ROOT . '/lib/approvals.php';
require_once WN_ROOT . '/lib/claims.php';
$apE = function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };
$steps = json_encode([['role' => 'MANAGER', 'label' => 'Branch head'], ['role' => 'CEO', 'label' => 'CEO']]);
$rule = fn(int $id, ?int $br, int $min, ?int $max, string $from = '2026-01-01', int $active = 1, string $t = 'vendor_bill') =>
    ['id' => $id, 'txn_type' => $t, 'branch_id' => $br, 'amount_min' => $min, 'amount_max' => $max, 'effective_from' => $from, 'active' => $active, 'steps' => $steps];
$R = [$rule(1, null, 0, null), $rule(2, 3, 0, null), $rule(3, 3, 0, 1000000), $rule(4, null, 0, null, '2027-01-01'), $rule(5, 3, 0, 100, '2026-01-01', 0), $rule(6, null, 0, null, '2026-01-01', 1, 'claim')];
t('AP01 matching: branch rule beats every-branch, narrower band wins, future and switched-off rules ignored, other types apart',
    appr_pick($R, 'vendor_bill', 3, 500000, '2026-12-14')['id'] === 3 && appr_pick($R, 'vendor_bill', 3, 2000000, '2026-12-14')['id'] === 2
    && appr_pick($R, 'vendor_bill', 9, 50, '2026-12-14')['id'] === 1 && appr_pick($R, 'vendor_bill', null, 50, '2026-12-14')['id'] === 1
    && appr_pick($R, 'claim', 3, 50, '2026-12-14')['id'] === 6 && appr_pick([], 'claim', 3, 50, '2026-12-14') === null
    && appr_pick([$rule(7, null, 1000, 5000)], 'vendor_bill', null, 999, '2026-12-14') === null);

$req = ['id' => 1, 'status' => 'open', 'maker_id' => 7, 'steps' => appr_steps($steps), 'cur_step' => 0, 'branch_id' => 3, 'amount' => 50000];
$mgr3 = ['roles' => ['MANAGER'], 'scope' => [3], 'delegations' => []];
$mgr4 = ['roles' => ['MANAGER'], 'scope' => [4], 'delegations' => []];
$ceo = ['roles' => ['CEO'], 'scope' => null, 'delegations' => []];
$d = ['role_code' => 'MANAGER', 'branch_id' => 3, 'limit_amount' => 60000, 'valid_from' => '2026-12-01', 'valid_till' => '2026-12-31', 'revoked_at' => null];
$del = ['roles' => ['EMPLOYEE'], 'scope' => [3], 'delegations' => [$d]];
t('AP02 eligibility: role holder covering the branch; not another branch; not the maker; not twice; CEO only at the CEO step',
    appr_eligible($req, 9, $mgr3, [], '2026-12-14') && !appr_eligible($req, 9, $mgr4, [], '2026-12-14') && !appr_eligible($req, 7, $mgr3, [], '2026-12-14')
    && !appr_eligible($req, 9, $ceo, [], '2026-12-14') && appr_eligible(['cur_step' => 1] + $req, 10, $ceo, [9], '2026-12-14') && !appr_eligible(['cur_step' => 1] + $req, 9, $ceo, [9], '2026-12-14')
    && !appr_eligible(['status' => 'approved'] + $req, 9, $mgr3, [], '2026-12-14'));
t('AP03 delegations: live, right role and branch, within the limit; expired, revoked or over the limit do nothing',
    appr_eligible($req, 11, $del, [], '2026-12-14') && !appr_eligible($req, 11, $del, [], '2027-01-02') && !appr_eligible(['amount' => 70000] + $req, 11, $del, [], '2026-12-14')
    && !appr_eligible($req, 11, ['delegations' => [['revoked_at' => '2026-12-10'] + $d]] + $del, [], '2026-12-14') && !appr_eligible(['branch_id' => 4] + $req, 11, $del, [], '2026-12-14'));
t('AP04 a request with no branch needs a login whose scope is every branch', !appr_covers([3], null) && appr_covers(null, null) && appr_scope(['MANAGER'], []) === null && appr_scope(['CEO'], [3]) === null && appr_scope(['MANAGER'], [3, '4']) === [3, 4]);
t('AP05 decisions: approve walks the steps, the last one approves; reject and return need a reason and end the round',
    appr_next($req, 'approve', '')['cur_step'] === 1 && appr_next(['cur_step' => 1] + $req, 'approve', '')['status'] === 'approved'
    && appr_next($req, 'reject', 'TEST reason')['status'] === 'rejected' && appr_next($req, 'return', 'TEST reason')['status'] === 'returned'
    && $apE(fn() => appr_next($req, 'reject', '')) !== '' && $apE(fn() => appr_next(['status' => 'approved'] + $req, 'approve', '')) !== '' && $apE(fn() => appr_next($req, 'maybe', 'x')) !== '');
$roles = ['MANAGER' => 'Manager', 'CEO' => 'CEO', 'EMPLOYEE' => 'Employee', 'SUPERADMIN' => 'Super Admin'];
$ri = appr_rule_input(['txn_type' => 'claim', 'branch' => '3', 'amount_min' => '1,000', 'amount_max' => '', 'step_role' => ['MANAGER', '', 'CEO'], 'step_label' => ['', '', 'Director']], $roles, [3], '2026-12-14');
t('AP06 rule form: amounts in minor units, empty steps skipped, labels default to the role, an employee step and bad bands refused',
    $ri['amount_min'] === 100000 && $ri['amount_max'] === null && $ri['branch_id'] === 3 && count($ri['steps']) === 2 && $ri['steps'][0]['label'] === 'Manager' && $ri['steps'][1]['label'] === 'Director'
    && $apE(fn() => appr_rule_input(['txn_type' => 'claim', 'step_role' => ['EMPLOYEE']], $roles, [3], '2026-12-14')) !== ''
    && $apE(fn() => appr_rule_input(['txn_type' => 'claim', 'amount_min' => '5', 'amount_max' => '1', 'step_role' => ['CEO']], $roles, [3], '2026-12-14')) !== ''
    && $apE(fn() => appr_rule_input(['txn_type' => 'nope', 'step_role' => ['CEO']], $roles, [3], '2026-12-14')) !== ''
    && $apE(fn() => appr_rule_input(['txn_type' => 'claim'], $roles, [3], '2026-12-14')) !== '' && $apE(fn() => appr_minor('1.234')) !== '');
$di = appr_deleg_input(['grantee' => '9', 'role' => 'MANAGER', 'branch' => '', 'limit' => '500', 'reason' => 'TEST leave cover', 'valid_till' => '2026-12-31'], $roles, [3], 1, '2026-12-14');
t('AP07 delegations: never to yourself, never Super Admin, reason needed, end not before start',
    $di['limit_amount'] === 50000 && $di['branch_id'] === null && $di['valid_from'] === '2026-12-14'
    && $apE(fn() => appr_deleg_input(['grantee' => '1', 'role' => 'MANAGER', 'reason' => 'TEST x'], $roles, [3], 1, '2026-12-14')) !== ''
    && $apE(fn() => appr_deleg_input(['grantee' => '9', 'role' => 'SUPERADMIN', 'reason' => 'TEST x'], $roles, [3], 1, '2026-12-14')) !== ''
    && $apE(fn() => appr_deleg_input(['grantee' => '9', 'role' => 'MANAGER', 'reason' => ''], $roles, [3], 1, '2026-12-14')) !== ''
    && $apE(fn() => appr_deleg_input(['grantee' => '9', 'role' => 'MANAGER', 'reason' => 'TEST x', 'valid_from' => '2026-12-14', 'valid_till' => '2026-12-01'], $roles, [3], 1, '2026-12-14')) !== '');
$now = strtotime('2026-12-14 10:00:00');
$open = [['id' => 1, 'opened_at' => '2026-12-04 09:00:00'], ['id' => 2, 'opened_at' => '2026-12-13 09:00:00'], ['id' => 3, 'opened_at' => '2026-11-20 09:00:00']];
$esc = ['esc_on' => true, 'esc_days' => [9, 14]];
t('AP08 reminders and escalation: highest crossed band, once each; escalation off sends nothing',
    appr_band(10, APPR_REMIND_DAYS) === 9 && appr_band(1, APPR_REMIND_DAYS) === 0
    && array_column(appr_escalate_due($open, $esc, [], $now), 'band', 'id') === [1 => 9, 3 => 14]
    && array_column(appr_escalate_due($open, $esc, ['3:14' => 1], $now), 'id') === [1] && appr_escalate_due($open, ['esc_on' => false] + $esc, [], $now) === []);
$mon = strtotime('2026-12-14 09:00:00'); // a Monday
$dg = ['digest_on' => true, 'digest_day' => 1, 'digest_hour' => 8];
t('AP09 weekly summary: once a week on the day and hour; nothing when nothing waits',
    appr_digest_due_week($dg, '', $mon) === '2026-51' && appr_digest_due_week($dg, '2026-51', $mon) === '' && appr_digest_due_week(['digest_hour' => 10] + $dg, '', $mon) === ''
    && appr_digest_due_week(['digest_on' => false] + $dg, '', $mon, true) === '' && appr_digest_due_week(['digest_day' => 3] + $dg, '', $mon, true) === '2026-51'
    && appr_digest_line(0, 0, 0) === '' && appr_digest_line(2, 1, 10) === '2 approvals are waiting (1 overdue) — oldest 10 days.');
[$so, $se] = appr_settings_check(['admin_roles' => ['CEO', 'NOPE'], 'oversight_roles' => [], 'esc_days' => '14, 3, 3, 900', 'esc_to' => 'x', 'digest_day' => 9], $roles);
t('AP10 settings: unknown roles dropped, lists never empty, bands sorted and capped, bad values to safe defaults',
    $so['admin_roles'] === ['CEO'] && count($se) === 1 && $so['esc_days'] === [3, 14] && $so['esc_to'] === 'oversight' && $so['digest_day'] === 1 && $so['esc_on'] === false);
$rep = appr_report_compute(['open' => [['id' => 1, 'opened_at' => '2026-12-01 09:00:00', 'branch_name' => 'TEST North'], ['id' => 2, 'opened_at' => '2026-12-13 09:00:00', 'branch_name' => 'TEST North']],
    'decided' => [['id' => 3, 'status' => 'approved', 'opened_at' => '2026-12-01 09:00:00', 'decided_at' => '2026-12-05 09:00:00'], ['id' => 4, 'status' => 'rejected', 'opened_at' => '2026-12-01 09:00:00', 'decided_at' => '2026-12-03 09:00:00']],
    'approvers' => [1 => ['TEST – A']], 'now' => $now, 'month' => '2026-12']);
t('AP11 report: waiting, overdue, no eligible approver, aging, by branch and approver, month outcome, median turnaround',
    $rep['tiles']['pending'] === 2 && $rep['tiles']['overdue'] === 1 && $rep['tiles']['no_approver'] === 1 && $rep['tiles']['approved_month'] === 1 && $rep['tiles']['rejected_month'] === 1
    && $rep['tiles']['median_days'] === 3.0 && $rep['aging']['9+'] === 1 && $rep['by_branch']['TEST North']['pending'] === 2 && $rep['by_approver']['No eligible approver']['pending'] === 1 && $rep['pending'][0]['id'] === 1);
$src = file_get_contents(WN_ROOT . '/lib/approvals.php');
t('AP12 nothing deleted, audit chained, CSV made safe, money in minor units', !preg_match('/\b(DELETE\s+FROM|TRUNCATE|DROP\s+TABLE)\b/i', $src) && audit_is_sensitive('appr_decide')
    && appr_csv_cell('=1') === "\"'=1\"" && appr_minor('25,000.5') === 2500050 && appr_minor('') === null && appr_money(2500050) === '25,000.50');
t('AP13 modules engage the matrix only after their own transaction, and gate only their first step', ec_appr_branch([['branch_id' => 3], ['branch_id' => 3]]) === 3 && ec_appr_branch([['branch_id' => 3], ['branch_id' => 4]]) === null
    && str_contains(file_get_contents(WN_ROOT . '/lib/vendorbills.php'), "if (\"\$step:\$decision\" === 'check:ok' && !vb_appr_cleared(") && str_contains(file_get_contents(WN_ROOT . '/lib/claims.php'), "if (\"\$step:\$decision\" === 'audit:ok' && !ec_appr_cleared("));
