<?php
// Price book (lib/pricebook.php) — synthetic data only.
require_once WN_ROOT . '/lib/pricebook.php';
t('PBK01 money, percent and quantity text become whole units; list rate = cost + margin, else the printed rate',
    pb_minor('1,234.50') === 123450 && pb_minor('') === 0 && pb_bps('-3.5') === -350 && pb_micro('1.5') === 1500000 && pb_list_rate(10000, 2500, 999) === 12500 && pb_list_rate(0, 2500, 999) === 999 && pb_pct(2550) === '25.5%');
$rules = [['id' => 1, 'scope' => 'global', 'category' => '', 'branch_id' => 0, 'customer_id' => 0, 'mode' => 'set', 'margin_bps' => 2000, 'floor_bps' => 500],
          ['id' => 2, 'scope' => 'category', 'category' => 'TEST Cat', 'branch_id' => 0, 'customer_id' => 0, 'mode' => 'delta', 'margin_bps' => 300, 'floor_bps' => 0],
          ['id' => 3, 'scope' => 'branch', 'category' => '', 'branch_id' => 7, 'customer_id' => 0, 'mode' => 'delta', 'margin_bps' => -500, 'floor_bps' => 1000],
          ['id' => 4, 'scope' => 'customer', 'category' => '', 'branch_id' => 0, 'customer_id' => 9, 'mode' => 'set', 'margin_bps' => 1500, 'floor_bps' => 0],
          ['id' => 5, 'scope' => 'branch_customer', 'category' => '', 'branch_id' => 7, 'customer_id' => 9, 'mode' => 'delta', 'margin_bps' => 200, 'floor_bps' => 0]];
$a = pb_pick($rules, ['base_bps' => 3000, 'category' => 'TEST Cat', 'branch_id' => 7, 'customer_id' => 9]);
$b = pb_pick($rules, ['base_bps' => 3000, 'category' => 'Other', 'branch_id' => 0, 'customer_id' => 0]);
$c = pb_pick($rules, ['base_bps' => 3000, 'category' => 'TEST Cat', 'branch_id' => 7, 'customer_id' => 0]);
t('PBK02 ladder: least to most specific, set replaces, delta adds, the most specific scope is named',
    $a['margin_bps'] === 1700 && $a['scope'] === 'branch_customer' && $b['margin_bps'] === 2000 && $b['scope'] === 'global' && pb_pick([], ['base_bps' => 3000])['margin_bps'] === 3000);
t('PBK03 floor: the highest that applies, and the margin is never below it or below 0',
    $a['floor_bps'] === 1000 && $c['margin_bps'] === 1800 && $c['floor_bps'] === 1000
    && pb_pick([['id' => 1, 'scope' => 'global', 'category' => '', 'branch_id' => 0, 'customer_id' => 0, 'mode' => 'delta', 'margin_bps' => -5000, 'floor_bps' => 800]], ['base_bps' => 1000])['margin_bps'] === 800
    && pb_pick([['id' => 1, 'scope' => 'global', 'category' => '', 'branch_id' => 0, 'customer_id' => 0, 'mode' => 'delta', 'margin_bps' => -5000, 'floor_bps' => 0]], ['base_bps' => 1000])['margin_bps'] === 0);
t('PBK04 a newer rule at the same scope wins; a rule for another branch or customer is ignored',
    pb_pick([['id' => 1, 'scope' => 'global', 'category' => '', 'branch_id' => 0, 'customer_id' => 0, 'mode' => 'set', 'margin_bps' => 1000, 'floor_bps' => 0], ['id' => 2, 'scope' => 'global', 'category' => '', 'branch_id' => 0, 'customer_id' => 0, 'mode' => 'set', 'margin_bps' => 1200, 'floor_bps' => 0]], [])['margin_bps'] === 1200
    && pb_pick($rules, ['base_bps' => 3000, 'branch_id' => 8, 'customer_id' => 10])['margin_bps'] === 2000);
t('PBK05 commodity cost: rate × quantity × (1 + wastage) + conversion + bought-out, whole units, nothing negative',
    pb_cost_calc([['rate' => 80000, 'qty_micro' => 2500000, 'wastage_bps' => 500], ['rate' => 30000, 'qty_micro' => 500000, 'wastage_bps' => 0]], 5000, 1000) === 210000 + 15000 + 6000
    && pb_cost_calc([], 0, 0) === 0 && pb_cost_calc([['rate' => -5, 'qty_micro' => 9, 'wastage_bps' => 0]], -10, 0) === 0);
$ad = pb_advice_calc(10000, 0, 2500, 1000, 115.0, 5.0); $nc = pb_advice_calc(0, 15000, 2500, 1000, 100.0, 0);
t('PBK06 advice: suggested rate from the resolved margin, floor from the cost, below the floor after the discount; no cost = no floor',
    $ad['suggested'] === 12500 && $ad['floor'] === 11000 && $ad['net'] === 10925 && $ad['below_floor'] && !pb_advice_calc(10000, 0, 2500, 1000, 120.0, 0)['below_floor']
    && $nc['suggested'] === 15000 && $nc['floor'] === 0 && !$nc['below_floor']);
t('PBK07 the approval holds for exactly the priced lines — a changed rate or discount needs a new one',
    pb_lines_sig([['product_id' => 1, 'rate' => 100, 'discount_pct' => 0]]) === pb_lines_sig([['product_id' => 1, 'rate' => '100.00', 'discount_pct' => '0'], ['product_id' => null, 'rate' => 50]])
    && pb_lines_sig([['product_id' => 1, 'rate' => 100, 'discount_pct' => 0]]) !== pb_lines_sig([['product_id' => 1, 'rate' => 100, 'discount_pct' => 5]]));
[$v, $e] = pb_rule_input(['scope' => 'branch_customer', 'branch_id' => '3', 'customer_id' => '', 'mode' => 'set', 'margin' => '600', 'floor' => '-2']);
[$v2, $e2] = pb_rule_input(['scope' => 'category', 'category' => 'TEST Cat', 'mode' => 'delta', 'margin' => '-4', 'floor' => '8', 'branch_id' => 5]);
t('PBK08 rule form: target fields per scope, margin and change limits, floor never negative',
    count($e) === 2 && $v['floor_bps'] === 0 && $e2 === [] && $v2['branch_id'] === 0 && $v2['margin_bps'] === -400 && $v2['floor_bps'] === 800 && count(pb_rule_input(['scope' => 'nope'])[1]) === 1);
[$so, $se] = pb_settings_check(['edit_roles' => ['CEO', 'X'], 'enforce' => 'bogus'], ['CEO' => 'c']);
$rows = pb_rows_from_table([['Product Code', 'Cost', 'Margin %', 'List rate', 'Ignored'], ['TEST-1', '100', '25', '', 'x'], ['', '', '', '', '']]);
t('PBK09 settings default to advice + flag; import reads columns by their titles and skips empty rows',
    $so['edit_roles'] === ['CEO'] && $so['enforce'] === 'flag' && $se === [] && PB_DEFAULTS['enforce'] === 'flag' && count($rows) === 1 && $rows[0]['sku'] === 'TEST-1' && $rows[0]['margin'] === '25' && $rows[0]['printed'] === '');
$src = file_get_contents(WN_ROOT . '/lib/pricebook.php'); $mig = file_get_contents(WN_ROOT . '/db/migrations/0063_pricebook.sql'); $qs = file_get_contents(WN_ROOT . '/lib/quotes.php');
t('PBK10 nothing deleted; revisions and rate history append-only; the floor gate runs before Mark sent and names no figures; type and audit wired',
    !preg_match('/\bDELETE\s+FROM\b|\bDROP\b|\bTRUNCATE\b|UPDATE pb_rev|UPDATE pb_commodity_rate|UPDATE pb_log/i', $src) && substr_count($mig, 'DEFAULT CHARSET=utf8mb4') === 7
    && str_contains($qs, 'pb_send_gate($db, $q0)') && !preg_match('/needs approval[^\']*\$/', $src)
    && str_contains(file_get_contents(WN_ROOT . '/lib/approvals.php'), "'quote_floor' =>") && in_array('pb_', AUDIT_CHAINED_PREFIXES, true) && isset(module_catalog()['pricebook']));
