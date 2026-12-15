<?php
// Courier register (lib/courier.php) — synthetic data only.
require_once WN_ROOT . '/lib/courier.php';
t('CO01 desk scope: Super Admin / CEO every branch; ticked branches only; a desk-only login with none ticked sees none',
    cour_scope_for(['SUPERADMIN'], [2]) === null && cour_scope_for(['CEO'], []) === null && cour_scope_for(['RECEPTION'], ['3']) === [3] && cour_scope_for(['RECEPTION'], []) === [] && cour_scope_for(['HRMANAGER'], []) === null
    && cour_in(null, 9) && !cour_in([], 9) && cour_scope_sql([])[0] === '1=0' && cour_scope_sql([1, 2])[1] === [1, 2]);
t('CO02 rights come from the role lists',
    cour_rights_for(['RECEPTION'], COUR_DEFAULTS) === ['desk' => true, 'report' => false, 'configure' => false] && cour_rights_for(['CEO'], COUR_DEFAULTS) === ['desk' => true, 'report' => true, 'configure' => true] && cour_rights_for(['EMPLOYEE'], COUR_DEFAULTS)['desk'] === false);
t('CO03 one entry per direction + branch + courier + AWB, spacing and case ignored; no AWB = no check',
    cour_awb_key('in', 1, 'TEST Post', 'ab 12-3') === cour_awb_key('in', 1, 'test post ', 'AB123') && cour_awb_key('in', 1, 'X', 'A1') !== cour_awb_key('out', 1, 'X', 'A1')
    && cour_awb_key('in', 1, 'X', 'A1') !== cour_awb_key('in', 2, 'X', 'A1') && cour_awb_key('in', 1, 'X', ' -- ') === null && cour_awb_clean('ab#1/2') === 'AB1/2');
t('CO04 entry numbers by direction and month', cour_entry_no('in', '2026-11-05 10:00:00', 42) === 'CIN2611-00042' && cour_entry_no('out', '2026-01-31 23:00:00', 7) === 'COUT2601-00007');
$now = strtotime('2026-11-05 12:00:00');
t('CO05 a parcel at reception turns red past the limit; a handed-over one never does',
    cour_flags(['at' => '2026-11-04 11:00:00', 'status' => 'received'], 24, $now) === ['hours' => 25, 'late' => true] && !cour_flags(['at' => '2026-11-04 13:00:00', 'status' => 'received'], 24, $now)['late'] && !cour_flags(['at' => '2026-11-01 00:00:00', 'status' => 'handed'], 24, $now)['late']);
[$s, $e] = cour_settings_check(['desk_roles' => ['RECEPTION', 'NOPE'], 'report_roles' => [], 'configure_roles' => ['SUPERADMIN'], 'pending_hours' => '900', 'keep_months' => '0', 'companies' => "TEST Post\n\nTEST Post\nTEST Air", 'addr_to' => ''], ['RECEPTION' => 'r', 'SUPERADMIN' => 's']);
t('CO06 settings: roles from the list (each needs one), limits clamped, lists tidy and never empty for "For"',
    $s['desk_roles'] === ['RECEPTION'] && count($e) === 1 && $s['pending_hours'] === 240 && $s['keep_months'] === 1 && $s['companies'] === "TEST Post\nTEST Air" && $s['addr_to'] === 'General'
    && !preg_match('/[A-Z][a-z]+ (Express|Couriers?)\b/', COUR_DEFAULTS['companies']));
t('CO07 photo retention cut-off counts back from today', cour_purge_before('2026-11-05', 12) === '2025-11-05' && cour_purge_before('2026-03-31', 1) === '2026-03-03');
$src = file_get_contents(WN_ROOT . '/lib/courier.php'); $mig = file_get_contents(WN_ROOT . '/db/migrations/0064_courier.sql');
t('CO08 nothing deleted (only photo bytes by retention); hand-over and dispatch happen once; tables utf8mb4; no delivery-person fields',
    !preg_match('/\bDELETE\s+FROM\b|\bDROP\b|\bTRUNCATE\b/i', $src) && str_contains($src, "WHERE id = ? AND status = 'received'") && str_contains($src, "WHERE id = ? AND status = 'booked'")
    && substr_count($mig, 'DEFAULT CHARSET=utf8mb4') === 3 && !preg_match('/delivery_?(person|boy|phone|mobile)|courier_charge|charges?\s+DECIMAL/i', $mig));
$ui = file_get_contents(WN_ROOT . '/lib/ui.php'); $mine = file_get_contents(WN_ROOT . '/modules/courier/mine.php'); $js = file_get_contents(WN_ROOT . '/assets/courier-say.js');
t('CO09 own parcels only on My couriers; the voice check sends only a count and id and speaks with the browser\'s own voice; audit chained',
    str_contains($mine, "module_require_self('courier')") && str_contains($mine, '(e.emp_code = ? OR e.taken_code = ?)') && str_contains($src, "function cour_waiting_mine") && str_contains($ui, "module_self_allowed(\$u, 'courier')")
    && str_contains($js, 'speechSynthesis') && !preg_match('/method:\s*"POST"/', $js) && in_array('cour_', AUDIT_CHAINED_PREFIXES, true));
