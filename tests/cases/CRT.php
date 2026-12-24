<?php
// CRT01–CRT08 · Certifications & expiry (lib/certs.php) — synthetic data only.
require_once WN_ROOT . '/lib/certs.php';
t('CRT01 state by the end date: today is not ended, blank never ends', crt_state('2026-12-24', '2026-12-24', 60) === ['soon', 0] && crt_state('2026-12-23', '2026-12-24', 60) === ['ended', -1]
    && crt_state('2027-02-22', '2026-12-24', 60) === ['soon', 60] && crt_state('2027-02-23', '2026-12-24', 60) === ['ok', 61] && crt_state(null, '2026-12-24', 60) === ['none', null]);
$ctS = fn(?string $d) => crt_step($d, '2026-12-24', [60, 30, 7]);
t('CRT02 one reminder step at a time, 0 once ended', $ctS('2027-02-01') === 60 && $ctS('2027-01-20') === 30 && $ctS('2026-12-31') === 7 && $ctS('2026-12-24') === 7 && $ctS('2026-12-01') === 0 && $ctS('2027-06-01') === null && $ctS(null) === null);
$ctBad = function (array $in): bool { try { crt_check($in, ['Passport']); return false; } catch (InvalidArgumentException $e) { return true; } };
t('CRT03 cleaned: from the list or typed under Other, real dates, end not before issue', crt_check(['kind' => 'Passport', 'expires_on' => ''], ['Passport'])['expires_on'] === null && crt_check(['kind' => '_other', 'kind_other' => ' TEST  licence '], [])['kind'] === 'TEST licence'
    && $ctBad(['kind' => 'Nope']) && $ctBad(['kind' => '_other']) && $ctBad(['kind' => 'Passport', 'expires_on' => '2026-02-30']) && $ctBad(['kind' => 'Passport', 'issued_on' => '2026-05-01', 'expires_on' => '2026-04-01']));
t('CRT04 a kind taken off the list later can still be saved on its own line', crt_check(['kind' => 'Old kind', '_was' => 'Old kind'], ['Passport'])['kind'] === 'Old kind');
[$ctO, $ctE] = crt_settings_check(['edit_roles' => ['HRMANAGER', 'NOPE'], 'alert_days' => '7, 90 30, 30, 900', 'kinds' => "Passport\npassport\n\nVisa"], ['HRMANAGER' => 'x']);
t('CRT05 settings: known roles, days sorted without repeats, kinds without repeats', !$ctE && $ctO === ['edit_roles' => ['HRMANAGER'], 'alert_days' => [90, 30, 7], 'kinds' => ['Passport', 'Visa']] && count(crt_settings_check([], ['HRMANAGER' => 'x'])[1]) === 2);
$ctU = ['id' => 5, 'is_owner' => 0, 'roles' => ['HRMANAGER'], 'branches' => [2], 'emp_code' => 'T1'];
t('CRT06 kept in branch scope, never one\'s own, never by an employee', crt_may($ctU, ['code' => 'T2', 'branch_id' => 2]) && !crt_may($ctU, ['code' => 't1', 'branch_id' => 2]) && !crt_may($ctU, ['code' => 'T3', 'branch_id' => 9])
    && !crt_may(['roles' => ['EMPLOYEE']] + $ctU, ['code' => 'T2', 'branch_id' => 2]) && !crt_may($ctU, null));
t('CRT07 scans by their own bytes; changes to certificates are in the chained log; reminder job listed', crt_mime('%PDF-1.7') === 'application/pdf' && crt_mime("\xFF\xD8\xFFx") === 'image/jpeg' && crt_mime('<html>') === null && crt_mime('RIFFxxxxWAVE') === null
    && audit_is_sensitive('crt_edit') && (require_once WN_ROOT . '/lib/jobs.php') && jobs_catalog()['certs'][1] === 'certs');
t('CRT08 reminders go through module_notify(), which loads the notices library itself', !str_contains(file_get_contents(WN_ROOT . '/lib/certs.php'), 'notify_user(') && !str_contains(file_get_contents(WN_ROOT . '/lib/family.php'), 'notify_user(')
    && str_contains(file_get_contents(WN_ROOT . '/lib/modules.php'), "require_once __DIR__ . '/push.php'; notify_user("));
