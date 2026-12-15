<?php
/* Interviews: tracks, rounds, scored evaluations, calendar, tasks, agency lines (lib/rc_interviews.php). No database. */
require_once WN_ROOT . '/lib/recruitment.php';
$lib = (string)file_get_contents(WN_ROOT . '/lib/rc_interviews.php');
$panel = (string)file_get_contents(WN_ROOT . '/modules/recruitment/panel.php');
$T = riv_tracks(RC_DEFAULTS);
[$pt, $pe] = riv_tracks_parse("Sales | HR screening; Final round | Product; Closing\n\nTech | | Coding; Design\nSales | A | B\n | x | y\nEmpty | x |");
t('IV01 tracks from settings text: rounds optional, points needed, keys unique; text goes back the same way',
    count($pt) === 3 && $pt[0]['key'] === 'sales' && $pt[1]['rounds'] === [] && $pt[2]['key'] === 'sales2' && count($pe) === 2
    && riv_tracks_parse('')[1] !== [] && riv_tracks_parse(riv_tracks_text($pt))[0] === $pt && isset($T['general']) && !preg_match('/crane|tally|\bGST\b/i', json_encode(RIV_TRACKS_DEFAULT)));
t('IV02 one dropdown picks track + round; a typed round; unknown track falls back to the first',
    riv_round_pick(['round_sel' => 'sales::Final round'], $T) === ['sales', 'Final round'] && riv_round_pick(['round_sel' => 'sales::_other', 'round_name' => ' Owner  chat '], $T) === ['sales', 'Owner chat']
    && riv_round_pick(['track' => 'nope', 'round_name' => 'x'], $T)[0] === 'general' && riv_round_no($T, 'sales', 'Final round') === 'Round 4 of 4' && riv_round_no($T, 'sales', 'x') === '');
$people = [3 => 'TEST A', 5 => 'TEST B', 9 => 'TEST C'];
t('IV03 panel: real logins only, unique, in order, capped; diff and CSV', riv_panel_clean(['5', 3, 5, 77, 0], $people) === [5, 3]
    && count(riv_panel_clean(range(1, 20), array_fill_keys(range(1, 20), 'x'))) === RIV_PANEL_MAX && riv_panel_diff([3, 5], [5, 9]) === [[9], [3]] && riv_panel_ids('3,,5,3') === [3, 5]);
$pts = riv_points($T, 'general');
[$ev, $ee] = riv_eval_clean(['score' => [5, 4, 3, 2], 'rating' => 4, 'verdict' => 'yes', 'strengths' => '<b>Good</b>'], $pts);
t('IV04 evaluation: every point 1–5, overall, verdict; tags stripped', !$ee && $ev['scores'][$pts[0]] === 5 && $ev['strengths'] === 'Good'
    && riv_eval_clean(['score' => [5, 4, 3], 'rating' => 4, 'verdict' => 'yes'], $pts)[1] !== [] && riv_eval_clean(['score' => [5, 4, 3, 9], 'rating' => 0, 'verdict' => 'x'], $pts)[1] !== []);
$now = strtotime('2026-12-15 10:00:00');
t('IV05 evaluation opens before the start, never when cancelled', riv_eval_open(['at' => '2026-12-15 10:20:00', 'status' => 'scheduled'], 30, $now) && riv_eval_open(['at' => '2026-12-15 15:40:00', 'status' => 'scheduled'], 30, $now, 'Asia/Kolkata') && !riv_eval_open(['at' => '2026-12-15 16:20:00', 'status' => 'scheduled'], 30, $now, 'Asia/Kolkata')
    && !riv_eval_open(['at' => '2026-12-15 11:00:00', 'status' => 'scheduled'], 30, $now) && !riv_eval_open(['at' => '2026-12-15 09:00:00', 'status' => 'cancelled'], 30, $now));
t('IV06 summary of the panel', riv_summary([['verdict' => 'yes', 'rating' => 4], ['verdict' => 'hold', 'rating' => 3]], 3) === '2 of 3 evaluated · Take forward 1 · Hold 1 · avg 3.5/5' && riv_summary([], 2) === '0 of 2 evaluated');
$row = ['id' => 7, 'name' => 'TEST – Asha', 'round' => 2, 'round_name' => 'Final round', 'track' => 'sales', 'at' => '2026-12-20 15:30:00', 'mins' => 60, 'mode' => 'video', 'place' => 'https://example.com/m', 'req_title' => 'TEST Sales executive', 'panel_names' => 'TEST A, TEST B', 'status' => 'scheduled', 'email' => 'x@example.com', 'phone' => '000'];
[$et, $ed] = riv_event_text($row, $T);
$g = riv_gcal_url($row, 'Asia/Kolkata', $T);
t('IV07 calendar text and Google link: names, round, how — never contacts', $et === 'Interview · TEST – Asha · Final round' && str_contains($ed, 'Track: Sales') && str_contains($g, 'location=')
    && str_contains($g, 'dates=20261220T100000Z%2F20261220T110000Z') && !str_contains($g . $ed, 'x@example.com') && !str_contains($g, '000&'));
$ics = riv_ics([$row, ['status' => 'cancelled', 'id' => 8, 'mins' => 30] + $row], 'hr.example.com', 'Asia/Kolkata', $T, 0);
t('IV08 .ics: one event each, CRLF, folded, cancelled marked', substr_count($ics, 'BEGIN:VEVENT') === 2 && str_contains($ics, "DTSTART:20261220T100000Z\r\n") && str_contains($ics, 'STATUS:CANCELLED')
    && str_contains($ics, 'UID:iv-7@hr.example.com') && !preg_match('/^[^\r\n]{76,}/m', $ics) && riv_ics_text('a;b,c') === 'a\;b\\,c');
$grid = riv_month_grid(2026, 12);
t('IV09 month grid Monday first; month from the address', $grid[0][0] === null && $grid[0][1] === '2026-12-01' && count($grid[0]) === 7 && riv_month('2026-02') === [2026, 2] && riv_month('2026-13', $now) === [2026, 12]);
$due = riv_task_due($row); $tt = riv_task_text($row);
t('IV10 tasks: Interview due at the start (1 h reminder), Evaluate at the end; the person\'s own task; closed by the evaluation; never when Tasks is off',
    $due['take'] === ['2026-12-20', '15:30', '1h'] && $due['eval'] === ['2026-12-20', '16:30', 'at'] && str_starts_with($tt['eval'], 'Evaluate interview: TEST – Asha')
    && str_contains($lib, "'owner_id' => \$p, 'assignee_id' => \$p") && str_contains($lib, "riv_tasks_close(\$db, \$id, \$who, ['take', 'eval'], \$who);") && substr_count($lib, "if (!module_on('tasks')) return;") === 2);
t('IV11 who may evaluate: own only on the panel; HR for someone picked; HR\'s pick joins the panel',
    str_contains($lib, "if (\$who !== \$me && !\$hr) throw") && str_contains($lib, "if (!\$hr && !in_array(\$me, \$panel, true)) throw") && str_contains($lib, 'UPDATE rc_interview SET panel = ?'));
t('IV12 agency lines: list or typed, no future date, taken off with a reason, never deleted',
    riv_agency_pick('ACME', '', ['Acme']) === 'Acme' && riv_agency_pick('_other', ' New  Co ', ['Acme']) === 'New Co' && riv_agency_pick('_other', '', []) === ''
    && riv_agencies_parse("A\nA\n \nB") === ['A', 'B'] && !preg_match('/\bDELETE\s+FROM\b/i', $lib) && RC_DEFAULTS['agencies'] === []);
t('IV13 My interviews: own interviews only unless HR; .ics and page show no contacts',
    str_contains($panel, "module_require_self('recruitment')") && str_contains($panel, "if (\$hr && \$whoIn === 'all') \$who = null;") && str_contains($panel, "(!\$hr && !in_array(\$uid, riv_panel_ids")
    && !preg_match('/\[\'(email|phone|cv_text|cur_ctc|exp_ctc)\'\]/', $panel));
[$s1, $se1] = rc_settings_check(['manage_roles' => ['HRRECRUIT'], 'approve_roles' => ['HRRECRUIT'], 'raise_roles' => ['HRRECRUIT'], 'tracks_text' => 'X | a | b', 'agencies_text' => "P\nQ", 'iv_mins' => '60', 'eval_open_min' => '999'], ['HRRECRUIT' => 'a']);
t('IV14 settings: tracks, agencies, lengths checked', $s1['tracks'][0]['key'] === 'x' && $s1['agencies'] === ['P', 'Q'] && $s1['iv_mins'] === 60 && $se1 !== []);
