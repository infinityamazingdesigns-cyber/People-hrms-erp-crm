<?php
/* Cockpit Home of the new look (lib/cockpit.php, api/v1/cockpit.php) */
require_once WN_ROOT . '/lib/cockpit.php';
$P = ['roll' => 50, 'notice' => 3, 'moves' => ['joined' => 2, 'left' => 1], 'att' => ['attrition' => 6.0],
      'desks' => ['Leave waiting for HR' => 4, 'KYC & bank to verify' => 1],
      'sections' => ['attendance' => ['present' => 40, 'leave' => 5], 'probation' => ['reviews' => 4, 'late' => 1, 'ending' => 2, 'days' => 30],
                     'leave' => ['next7' => 0], 'statutory' => ['dues' => [['late' => true], ['late' => false]]]]];
$S = ck_scores($P); $by = array_column($S, 2, 0);
t('CKP01 scores: attendance vs expected, retention, desks, probation, statutory', $by === ['attendance' => 89, 'retention' => 88, 'desks' => 90, 'probation' => 75, 'statutory' => 75]
    && !array_filter($S, fn($s) => trim((string)$s[3]) === ''));
t('CKP02 a module that is off gives no score; index is the plain average', array_column(ck_scores(['roll' => 10, 'att' => ['attrition' => null], 'desks' => [], 'sections' => []]), 0) === ['desks']
    && ck_index($S) === 83 && ck_index([]) === null && ck_clamp(140.0) === 100 && ck_clamp(-3.0) === 0);
$A = ck_alerts([['Leave to decide', 2, 'modules/leave/index.php'], ['Nothing', 0, 'x']], $P);
t('CKP03 alerts: late = high, waiting = medium, coming up = low; zero dropped; high first', array_column($A, 3) === ['high', 'high', 'medium', 'low', 'low']
    && $A[0][0] === 'Statutory dues past their date' && !in_array('Nothing', array_column($A, 0), true) && ck_alert_totals($A) === ['high' => 2, 'medium' => 1, 'low' => 2]);
t('CKP04 without the HR dashboard only the login\'s own waiting lines', array_column(ck_alerts([['Leave to decide', 2, 'l']], null), 3) === ['medium']);
$B = ck_brief($P, $S, $A);
t('CKP05 brief: at most four plain lines from the same numbers', count($B) === 4 && str_starts_with($B[0], 'Attendance is 89%') && str_contains($B[1], '50 on the roll')
    && ck_brief(null, [], []) === ['Nothing is waiting for you right now.']);
$c = ck_card('x', 'people', 'T', ['value' => '5', 'sub' => 's', 'tone' => '<b>', 'bars' => array_fill(0, 40, ['a', '2'])]);
t('CKP06 card: tone limited (missing = ok), bars capped and typed', $c['tone'] === 'ok' && ck_card('y', 'a', 'T', ['value' => 1, 'sub' => ''])['tone'] === 'ok' && ck_card('y', 'a', 'T', ['value' => 1, 'sub' => '', 'tone' => 'bad', 'bars' => []])['tone'] === 'bad' && count($c['bars']) === 31 && $c['bars'][0] === ['a', 2]);
$api = file_get_contents(WN_ROOT . '/api/v1/cockpit.php');
t('CKP07 API: signed in; health only behind HR dashboard, cards only behind Dashboards (own rules + saved order), waiting for all',
    str_contains($api, 'require_login(true)') && str_contains($api, "module_allowed(\$u, 'mis')") && str_contains($api, "module_allowed(\$u, 'dash')")
    && str_contains($api, 'dash_allowed($u)') && str_contains($api, 'dash_layout(dash_pref_get(') && str_contains($api, 'hm_waiting($db, $u)'));
