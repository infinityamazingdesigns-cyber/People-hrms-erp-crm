<?php
// Celebration cards (lib/celebrate.php) — synthetic data only.
require_once WN_ROOT . '/lib/celebrate.php';
t('CEL01 first name without a title; {first} and {years} filled',
    cel_first('Dr. TEST Asha Rao') === 'TEST' && cel_first('TEST') === 'TEST' && cel_fill('Hi {first}, {years}!', 'Mr TEST Ravi', 1) === 'Hi TEST, 1 year!' && cel_fill('{years}', 'X', 5) === '5 years');
t('CEL02 next date of a yearly day; 29 Feb on 28 Feb in other years',
    cel_next('12-20', '2026-12-15') === '2026-12-20' && cel_next('01-05', '2026-12-15') === '2027-01-05' && cel_next('12-15', '2026-12-15') === '2026-12-15'
    && cel_next('02-29', '2027-02-01') === '2027-02-28' && cel_next('02-29', '2028-02-01') === '2028-02-29');
$pp = [['code' => 'TST1', 'name' => 'TEST Asha', 'dob' => '1990-12-20', 'doj' => '2020-12-16'], ['code' => 'TST2', 'name' => 'TEST Ravi', 'dob' => '1985-03-01', 'doj' => '2026-12-17'], ['code' => 'TST3', 'name' => 'TEST Mina', 'dob' => null, 'doj' => '2019-01-30']];
$up = cel_upcoming($pp, '2026-12-15', 10);
t('CEL03 coming up: soonest first; work anniversaries only from one full year; birthdays carry no year or age',
    count($up) === 2 && $up[0]['occasion'] === 'work' && $up[0]['years'] === 6 && $up[0]['in'] === 1 && $up[1]['occasion'] === 'birthday' && $up[1]['years'] === 0
    && !array_key_exists('dob', $up[1]) && count(cel_upcoming($pp, '2026-12-15', 60)) === 3);
t('CEL04 one live card per person + occasion + year; no code = no key', cel_live_key('tst1', 'birthday', '2026-12-20') === 'TST1|birthday|2026' && cel_live_key('', 'birthday', '2026-12-20') === null && cel_live_key('A', 'work', '2026-01-01') !== cel_live_key('A', 'birthday', '2026-01-01'));
[$c, $e] = cel_card_input(['occasion' => 'work', 'person_name' => ' TEST Asha ', 'on_day' => '2026-12-16', 'message' => "Hi {first}\n\n\n\nThanks", 'design' => 'nope', 'opening' => 'zoom', 'effect' => 'x', 'years' => '200'], '2026-12-15');
t('CEL05 card input: unknown choices fall back, years clamped, blank lines tidied; other occasions need a title',
    $e === '' && $c['design'] === 'navy' && $c['opening'] === 'zoom' && $c['effect'] === 'confetti' && $c['years'] === 80 && $c['message'] === "Hi {first}\n\nThanks" && $c['person_name'] === 'TEST Asha'
    && cel_card_input(['occasion' => 'other', 'person_name' => 'X', 'on_day' => '2026-12-16', 'message' => 'm'], '2026-12-15')[1] !== ''
    && cel_card_input(['occasion' => 'birthday', 'person_name' => 'X', 'on_day' => '2026-02-30', 'message' => 'm'], '2026-12-15')[1] !== '');
$card = ['archived_at' => null, 'wishes_open' => 1, 'wishes_till' => '2026-12-18'];
t('CEL06 links: ended, withdrawn or archived never open',
    cel_link_state(['expires' => '2026-12-20', 'withdrawn_at' => null], $card, '2026-12-15') === 'ok' && cel_link_state(['expires' => '2026-12-14', 'withdrawn_at' => null], $card, '2026-12-15') === 'expired'
    && cel_link_state(['expires' => '2026-12-20', 'withdrawn_at' => '2026-12-15'], $card, '2026-12-15') === 'withdrawn' && cel_link_state(['expires' => '2026-12-20', 'withdrawn_at' => null], ['archived_at' => 'x'] + $card, '2026-12-15') === 'archived'
    && strlen(cel_token_hash('abc')) === 64);
t('CEL07 wishes: never on your own card, only while open, a flagged word waits for HR',
    cel_wish_check('Happy day', true, true, [])[2] !== '' && cel_wish_check('Happy day', false, false, [])[2] !== '' && cel_wish_check(' ', false, true, [])[2] !== ''
    && cel_wish_check('Happy day!', false, true, ['silly'])[1] === false && cel_wish_check('A silly wish', false, true, ['silly'])[1] === true
    && cel_wishes_open($card, '2026-12-18') && !cel_wishes_open($card, '2026-12-19') && !cel_wishes_open(['wishes_open' => 0] + $card, '2026-12-15'));
$v = cel_view(['occasion' => 'birthday', 'person_name' => 'TEST Asha', 'years' => 0, 'message' => 'Hi {first}', 'signed' => 'HR', 'design' => 'blush', 'opening' => 'fold', 'effect' => 'balloons', 'emp_code' => 'TST1', 'title' => ''], 'TEST Co', [['author' => 'TEST Ravi Kumar', 'text' => 'Cheers', 'user_id' => 9]]);
t('CEL08 what the browser gets: headline, filled message, design colours, wishes with the first name only — never a code',
    $v['headline'] === 'Happy Birthday' && $v['message'] === 'Hi TEST' && $v['design']['accent'] === CEL_DESIGNS['blush']['accent'] && $v['wishes'] === [['by' => 'TEST', 'text' => 'Cheers']]
    && !str_contains(json_encode($v), 'TST1') && !isset($v['wishes'][0]['user_id']));
$src = (string)file_get_contents(WN_ROOT . '/lib/celebrate.php');
t('CEL09 nothing deleted; only the link hash kept; no picture stored', !preg_match('/\bDELETE\s+FROM\b|\bDROP\b|\bTRUNCATE\b/i', $src) && str_contains($src, 'cel_token_hash($t)') && !preg_match('/token\s*[,)].*INSERT/i', $src)
    && !str_contains((string)file_get_contents(WN_ROOT . '/db/migrations/0067_celebrate.sql'), 'BLOB'));
