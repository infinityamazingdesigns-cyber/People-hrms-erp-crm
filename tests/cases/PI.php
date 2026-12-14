<?php
// Purchase invoices, 3-way match and payments (lib/purchase_inv.php) — synthetic data only.
require_once WN_ROOT . '/lib/purchase.php';
$d1 = pur_inv_due(30, false, '2026-11-10', 0); $d2 = pur_inv_due(90, true, '2026-11-10', 45); $d3 = pur_inv_due(null, true, '2026-11-10', 45); $d4 = pur_inv_due(30, true, '2026-11-10', 45); $d5 = pur_inv_due(null, false, '2026-11-10', 45);
t('PI01 due date: invoice date + credit days; a small-business vendor is capped at the legal limit, never above it; no days = no due date',
    $d1['due'] === '2026-12-10' && !$d1['capped'] && $d2['days'] === 45 && $d2['due'] === '2026-12-25' && $d2['capped'] && $d3['days'] === 45 && $d4['days'] === 30 && !$d4['capped'] && $d5['due'] === null && pur_inv_due(90, true, '2026-11-10', 0)['days'] === 90);
t('PI02 match: rate within the allowance and quantity within what was accepted = matched',
    pur_match_calc(10, 100.5, 100, 10, 0, 1)['state'] === 'ok' && pur_match_calc(4, 100, 100, 10, 6, 1)['state'] === 'ok');
$r = pur_match_calc(10, 105, 100, 10, 0, 1); $q = pur_match_calc(6, 100, 100, 10, 5, 1); $x = pur_match_calc(12, 90, 100, 10, 0, 1);
t('PI03 match flags a rate difference, quantity over the accepted (counting earlier invoices), or both',
    $r['state'] === 'rate' && $r['rate_diff'] == 5.0 && $q['state'] === 'qty' && $q['over'] == 1.0 && $x['state'] === 'mixed' && $x['over'] == 2.0);
t('PI04 nothing checked yet or no order rate = waiting, not a difference',
    pur_match_calc(5, 100, 100, null, 0, 1)['state'] === 'open' && pur_match_calc(5, 100, null, 5, 0, 1)['state'] === 'open' && pur_match_calc(5, 120, 100, null, 0, 1)['state'] === 'rate');
t('PI05 an invoice takes its worst line; a rate line and a quantity line together = both',
    pur_match_roll(['ok', 'ok']) === 'ok' && pur_match_roll(['ok', 'open']) === 'open' && pur_match_roll(['ok', 'rate']) === 'rate' && pur_match_roll(['rate', 'qty']) === 'mixed' && pur_match_roll([]) === 'open' && pur_match_roll(['open', 'mixed']) === 'mixed');
t('PI06 overdue only when unpaid and the due date has passed',
    pur_inv_overdue('2026-11-01', '2026-11-02', false) && !pur_inv_overdue('2026-11-02', '2026-11-02', false) && !pur_inv_overdue('2026-11-01', '2026-11-02', true) && !pur_inv_overdue(null, '2026-11-02', false));
[$ps] = pur_settings_check(['buyer_roles' => ['BUYER'], 'approver_roles' => ['BUYER'], 'pay_roles' => ['ACCOUNTS', 'Z'], 'sb_days' => '999', 'match_tol' => '-3', 'pay_modes' => "Bank\n\nCash\nBank", 'w_price' => 1], ['BUYER' => 'b', 'ACCOUNTS' => 'a']);
t('PI07 settings: payment roles from the list, small-business cap 0–365 (default none), allowance not below 0, modes de-duplicated, never empty',
    $ps['pay_roles'] === ['ACCOUNTS'] && $ps['sb_days'] === 365 && $ps['match_tol'] == 0 && $ps['pay_modes'] === "Bank\nCash" && PUR_DEFAULTS['sb_days'] === 0 && pur_pay_modes(['pay_modes' => '']) === ['Bank transfer']
    && pur_pay_needs_ref('Bank transfer') && pur_pay_needs_ref('Cheque') && !pur_pay_needs_ref('Cash') && !pur_pay_needs_ref('Adjusted (debit note)'));
$src = file_get_contents(WN_ROOT . '/lib/purchase_inv.php'); $mig = file_get_contents(WN_ROOT . '/db/migrations/0062_purchase_invoices.sql'); $pg = file_get_contents(WN_ROOT . '/modules/purchase/index.php');
t('PI08 nothing is deleted; invoice numbers unique per vendor; payment waits for the approval matrix; audit chained; tables utf8mb4',
    !preg_match('/\bDELETE\s+FROM\b|\bDROP\b|\bTRUNCATE\b/i', $src) && str_contains($mig, 'UNIQUE KEY uk_vendor_no (vendor_id, inv_no)') && substr_count($mig, 'DEFAULT CHARSET=utf8mb4') === 3
    && str_contains($src, "pur_inv_appr_cleared(\$db, \$id)"));
t('PI09 wiring: page has the register, booking and invoice views behind their rights; approval type listed; pur_ audit chained',
    str_contains($pg, "\$view === 'invs' && \$IR['see']") && str_contains($pg, "\$view === 'newinv' && \$IR['inv']") && str_contains($pg, "case 'invpay'")
    && str_contains(file_get_contents(WN_ROOT . '/lib/approvals.php'), "'pur_invoice' =>") && in_array('pur_', AUDIT_CHAINED_PREFIXES, true));
