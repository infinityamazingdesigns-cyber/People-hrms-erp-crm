<?php
// FAM01–FAM10 · Family & nominations (lib/family.php) — synthetic data only.
require_once WN_ROOT . '/lib/family.php'; require_once WN_ROOT . '/lib/payroll.php'; require_once WN_ROOT . '/lib/jobs.php';
$faS = FAM_DEFAULTS; $faT = '2026-12-24';
$faN = fn(string $n, $sh, array $x = []) => $x + ['name' => "TEST $n", 'relation' => 'Spouse', 'dob' => '1990-05-01', 'share' => $sh];
$faMsg = function (array $in, array $S = FAM_DEFAULTS, array $old = []) use ($faT): string { try { fam_check($in, $S, $faT, $old); return ''; } catch (InvalidArgumentException $e) { return $e->getMessage(); } };
$faOne = fam_check(['nominees' => [$faN('A', '')]], $faS, $faT);
t('FAM01 one nominee gets 100, anything else is refused', $faOne['nominees'][0]['share'] === 10000 && $faMsg(['nominees' => [$faN('A', '60')]]) === 'One nominee gets 100%.');
t('FAM02 shares of several add up to exactly 100, to two decimals', $faMsg(['nominees' => [$faN('A', '33.33'), $faN('B', '33.33'), $faN('C', '33,34')]]) === '' && str_contains($faMsg(['nominees' => [$faN('A', '50'), $faN('B', '40')]]), 'not 90')
    && str_contains($faMsg(['nominees' => [$faN('A', '100'), $faN('B', '')]]), 'every nominee') && str_contains($faMsg(['nominees' => [$faN('A', 'half'), $faN('B', '50')]]), 'percentage') && $faMsg(['nominees' => [$faN('A', '0'), $faN('B', '100')]]) !== '');
t('FAM03 a nominee under age needs a guardian; the birthday itself is of age', str_contains($faMsg(['nominees' => [$faN('A', '', ['dob' => '2008-12-25'])]]), 'guardian') && $faMsg(['nominees' => [$faN('A', '', ['dob' => '2008-12-24'])]]) === ''
    && $faMsg(['nominees' => [$faN('A', '', ['dob' => '2015-01-01', 'guardian' => 'TEST G'])]]) === '' && !fam_minor('', $faT, 18));
t('FAM04 names, relations and dates are checked; blank lines are left out', str_contains($faMsg(['family' => [['relation' => 'Father']]]), 'write the name') && str_contains($faMsg(['family' => [['name' => 'TEST X', 'relation' => 'Nope']]]), 'relation')
    && str_contains($faMsg(['family' => [['name' => 'TEST X', 'relation' => 'Father', 'dob' => '2027-01-01']]]), 'date of birth') && $faMsg(['family' => [['name' => ' ', 'relation' => '']]]) === 'Add a family member or a nominee first.'
    && count(fam_check(['family' => [['name' => ''], ['name' => 'TEST X', 'relation' => 'Father', 'lives' => 'Yes', 'place' => 'dropped']]], $faS, $faT)['family']) === 1);
t('FAM05 a relation taken off the list still saves on records that have it', $faMsg(['family' => [['name' => 'TEST X', 'relation' => 'Uncle']]], FAM_DEFAULTS, ['family' => [['relation' => 'Uncle']]]) === '');
t('FAM06 no more nominees than the setting', str_contains($faMsg(['nominees' => [$faN('A', '50'), $faN('B', '50')]], ['max_nominees' => 1] + FAM_DEFAULTS), 'Up to 1') && fam_pct(3333) === '33.33' && fam_pct(5000) === '50');
t('FAM07 where a record stands', array_map('fam_state', [null, ['nominee_n' => 0, 'answer' => 'ok'], ['nominee_n' => 1, 'answer' => null], ['nominee_n' => 1, 'answer' => 'ok'], ['nominee_n' => 0, 'answer' => 'wrong']]) === ['none', 'nonom', 'wait', 'ok', 'wrong']);
$faU = ['id' => 5, 'is_owner' => 0, 'roles' => ['HRMANAGER'], 'branches' => [2], 'emp_code' => 'T1'];
t('FAM08 kept in branch scope, never one\'s own, never by an employee', fam_may($faU, ['code' => 'T2', 'branch_id' => 2]) && !fam_may($faU, ['code' => 't1', 'branch_id' => 2]) && !fam_may($faU, ['code' => 'T3', 'branch_id' => 9]) && !fam_may(['roles' => ['EMPLOYEE']] + $faU, ['code' => 'T2', 'branch_id' => 2]) && !fam_may($faU, null));
t('FAM09 printed words: own, else the country pack\'s, else neutral', fam_words(['heading' => 'TEST own'], pay_pack('IN'))['heading'] === 'TEST own' && fam_words([], pay_pack('IN'))['heading'] === pay_pack('IN')['nomination']['heading'] && fam_words([], pay_pack('XX')) === FAM_TEXT
    && count(fam_settings_check(['minor_age' => 3], ['HRMANAGER' => 'x'])[1]) === 3);
t('FAM10 the profile only suggests; changes are in the chained log; tables escape', fam_suggest(['nom_name' => 'TEST N', 'nom_relation' => 'spouse'], $faS['relations'])['nominees'] === [['name' => 'TEST N', 'relation' => 'Spouse']] && audit_is_sensitive('fam_save')
    && !str_contains(fam_tables_html(['family' => [], 'nominees' => [['name' => '<b>x', 'relation' => '', 'dob' => '', 'share' => 10000, 'guardian' => '', 'phone' => '', 'address' => '']]], fn($d) => ''), '<b>x'));
