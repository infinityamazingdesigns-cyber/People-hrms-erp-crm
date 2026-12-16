<?php
// RCF01–RCF06 · Recruitment: several filters at once and sort (lib/rc_find.php); PW42 · worker bank letter (lib/prd_letter.php)
require_once WN_ROOT . '/lib/rc_find.php';
require_once WN_ROOT . '/lib/prd_letter.php';
require_once WN_ROOT . '/lib/courier.php';
$rcR = [
    ['id' => 1, 'name' => 'TEST – Asha', 'email' => 'a@example.com', 'phone' => '9000000001', 'cur_title' => 'Welder', 'skills' => 'MIG TIG', 'city' => 'Northtown', 'total_exp' => 5.0, 'notice_days' => 30, 'cur_ctc' => 30000, 'exp_ctc' => 36000, 'source' => 'Website', 'stage' => 'new', 'pos_key' => '7', 'pos_title' => 'Welder', 'branch_key' => '1', 'created_at' => '2026-11-01 10:00:00', 'ats_pct' => 80],
    ['id' => 2, 'name' => 'TEST – Bharat', 'email' => 'b@example.com', 'phone' => '9000000002', 'cur_title' => 'Fitter', 'skills' => '', 'city' => 'Southtown', 'total_exp' => null, 'notice_days' => 0, 'cur_ctc' => null, 'exp_ctc' => 25000, 'source' => 'Referral', 'stage' => 'screen', 'pos_key' => '7', 'pos_title' => 'Welder', 'branch_key' => '2', 'created_at' => '2026-12-01 10:00:00', 'ats_pct' => null],
    ['id' => 3, 'name' => 'TEST – Chirag', 'email' => 'c@example.com', 'phone' => '', 'cur_title' => 'Clerk', 'skills' => 'Excel', 'city' => 'Northtown', 'total_exp' => 2.0, 'notice_days' => 60, 'cur_ctc' => 20000, 'exp_ctc' => null, 'source' => 'Website', 'stage' => 'new', 'pos_key' => 'pool', 'pos_title' => 'Talent pool', 'branch_key' => '', 'created_at' => '2026-10-01 10:00:00', 'ats_pct' => 40],
];
$rcF = rcf_filters(['pos' => ['7'], 'source' => ['Website', 'Referral'], 'exp_from' => '1', 'cur_from' => '25000', 'sort' => 'cur_hi'], false);
t('RCF01 filters read; pay filter and pay sort dropped without the pay right', !isset($rcF['cur_from']) && $rcF['sort'] === '' && $rcF['pos'] === ['7'] && rcf_count($rcF) === 3);
$rcI = fn($r) => array_column($r, 'id');
t('RCF02 every filter must match; a blank never matches a range', $rcI(rcf_apply($rcR, $rcF)) === [1]);
t('RCF03 text search: name, skill, phone digits', $rcI(rcf_apply($rcR, rcf_filters(['q' => 'excel'], true))) === [3] && $rcI(rcf_apply($rcR, rcf_filters(['q' => '900 000 0002'], true))) === [2]);
t('RCF04 received dates and pay range for a pay login', $rcI(rcf_apply($rcR, rcf_filters(['rcv_from' => '2026-11-01', 'expc_to' => '30000'], true))) === [2]);
t('RCF05 sort with blanks last, both ways', $rcI(rcf_sort($rcR, 'exp_most')) === [1, 3, 2] && $rcI(rcf_sort($rcR, 'exp_least')) === [3, 1, 2] && $rcI(rcf_sort($rcR, 'received_new')) === [2, 1, 3]);
t('RCF06 sort pill and chip removal', rcf_sort_value($rcR[1], 'exp_most') === 'Experience: most: —' && rcf_sort_value($rcR[0], 'notice') === '30 days'
    && rcf_without(['pos' => ['7', 'pool'], 'q' => 'x'], 'pos', '7') === http_build_query(['pos' => ['pool'], 'q' => 'x']));
$pwW = ['code' => 'PW0001', 'name' => 'TEST – Worker', 'guardian' => 'TEST – Father', 'gender' => 'Female', 'dept' => 'Assembly', 'doj' => '2026-04-01', 'mobile' => ''];
$pwV = prd_letter_vars($pwW, ['Example Bank', 'Main branch'], 'TEST – Org', '2026-12-16');
$pwT = prd_letter_text('', $pwV);
t('PW42 bank letter filled from the worker; blanks named, nothing invented',
    str_contains($pwT, 'Ms. TEST – Worker') && str_contains($pwT, 'her salary') && str_contains($pwT, 'Example Bank') && str_contains($pwT, '1 April 2026') && str_contains($pwT, '[mobile]') && str_contains($pwT, '[address]')
    && prd_letter_text('{name} {unknown}', $pwV) === 'TEST – Worker {unknown}' && prd_letter_words('')['title'] === 'Mr. / Ms.'
    && prd_banks_parse("Example Bank | Main branch\n\n Other ") === [['Example Bank', 'Main branch'], ['Other', '']]);
t('CO12 courier: the desk is told plainly whether the receiver was notified',
    str_contains(cour_notified_msg('sent', 'TEST – A'), 'was notified') && str_contains(cour_notified_msg('nologin', 'TEST – A'), 'NOT notified')
    && cour_notified_msg(null, 'x') === '' && str_contains((string)file_get_contents(WN_ROOT . '/modules/courier/index.php'), 'no login, will not be notified'));
