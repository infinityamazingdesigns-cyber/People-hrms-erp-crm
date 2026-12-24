<?php
// RCN01–RCN09 · Recruitment: hiring insights (lib/rc_insights.php) and reference checks (lib/rc_refs.php) — synthetic data only.
require_once WN_ROOT . '/lib/recruitment.php';
$rnA = fn(int $id, string $st, array $lg, string $src = 'Website', string $why = '') => (function () use ($id, $st, $lg, $src, $why) {
    $a = ['id' => $id, 'stage' => $st, 'stage_at' => '2026-12-20 10:00:00', 'created_at' => '2026-12-01 10:00:00', 'source' => $src, 'end_reason' => $why];
    $a['path'] = rci_path($a, array_map(fn($l) => ['action' => $l[0], 'created_at' => $l[1] . ' 10:00:00'], $lg)); return $a; })();
$rnJ = $rnA(1, 'joined', [['stage:new>screening', '2026-12-03'], ['interview', '2026-12-05'], ['interview', '2026-12-06'], ['offer', '2026-12-09'], ['offer:accepted', '2026-12-11'], ['stage:accepted>joined', '2026-12-21']], 'Referral');
$rnR = $rnA(2, 'rejected', [['stage:new>screening', '2026-12-05'], ['stage:screening>hold', '2026-12-06'], ['stage:hold>rejected', '2026-12-08']], 'Website', 'Skills gap');
$rnW = $rnA(3, 'withdrawn', [['interview', '2026-12-04'], ['offer', '2026-12-08'], ['offer:declined', '2026-12-10']], 'Website', 'Pay');
t('RCN01 stage path from the log: a second interview is not a new stage', array_column($rnJ['path'], 0) === ['new', 'screening', 'interview', 'offer', 'accepted', 'joined'] && $rnJ['path'][2][1] === '2026-12-05 10:00:00');
t('RCN02 a path that misses the current stage ends at it', array_column($rnA(9, 'shortlisted', [])['path'], 0) === ['new', 'shortlisted']);
$rnD = rci_build([$rnJ, $rnR, $rnW], [['status' => 'accepted', 'decline_reason' => '', 'created_at' => '2026-12-09 10:00:00', 'decided_at' => '2026-12-11 10:00:00'], ['status' => 'declined', 'decline_reason' => 'Pay', 'created_at' => '2026-12-08 10:00:00', 'decided_at' => '2026-12-10 10:00:00']]);
$rnF = array_column($rnD['funnel'], 'n', 'key');
t('RCN03 funnel: skipped stages count as reached, pass rate and time in stage', $rnF === ['new' => 3, 'screening' => 3, 'shortlisted' => 2, 'interview' => 2, 'offer' => 2, 'accepted' => 1, 'joined' => 1]
    && array_column($rnD['funnel'], 'pass', 'key')['shortlisted'] === 67 && array_column($rnD['funnel'], 'days', 'key')['new'] === 3.0 && $rnD['to_offer'] === 7.5 && $rnD['to_join'] === 20.0);
t('RCN04 where and why applications ended: hold is not the stage they left from', $rnD['ended'] === 2 && $rnD['ended_from'] === ['screening' => 1, 'offer' => 1] && $rnD['why'] === ['rejected' => ['Skills gap' => 1], 'withdrawn' => ['Pay' => 1]]);
t('RCN05 offers and sources', $rnD['offers']['rate'] === 50 && $rnD['offers']['days'] === 2.0 && $rnD['declined'] === ['Pay' => 1] && $rnD['sources']['Website'] === ['n' => 2, 'interview' => 1, 'offer' => 1, 'joined' => 0] && rci_build([], [])['offers']['rate'] === null);
$rnQ = rci_ageing([['id' => 1, 'status' => 'open', 'since' => '2026-12-14 18:00:00', 'filled_at' => null, 'hire_by' => null], ['id' => 2, 'status' => 'hold', 'since' => '2026-09-01 09:00:00', 'filled_at' => null, 'hire_by' => '2026-10-01'],
    ['id' => 3, 'status' => 'filled', 'since' => '2026-11-01 00:00:00', 'filled_at' => '2026-12-01 00:00:00', 'hire_by' => null], ['id' => 4, 'status' => 'closed', 'since' => '2026-01-01 00:00:00', 'filled_at' => null, 'hire_by' => null]], '2026-12-24');
t('RCN06 positions by age, late ones, days to fill', $rnQ['bands'] === ['0–30 days' => 1, '31–60 days' => 0, '61–90 days' => 0, 'Over 90 days' => 1] && $rnQ['rows'][0]['id'] === 2 && $rnQ['rows'][1]['days'] === 10 && $rnQ['late'] === 1 && $rnQ['fill_days'] === 30.0);
$rnRef = fn(string $v, string $s = 'done', ?string $off = null) => ['status' => $s, 'verdict' => $v, 'off_at' => $off];
t('RCN07 offer gate: off by default, counts completed live ones, a "no" stops it', rcr_gate(0, [$rnRef('no')]) === [] && count(rcr_gate(2, [$rnRef('yes'), $rnRef('yes', 'asked')])) === 1
    && rcr_gate(1, [$rnRef('res'), $rnRef('no', 'done', '2026-12-01')]) === [] && count(rcr_gate(1, [$rnRef('no')])) === 1 && RC_DEFAULTS['refs_min'] === 0);
$rnBad = function (array $in): bool { try { rcr_check($in); return false; } catch (InvalidArgumentException $e) { return true; } };
t('RCN08 a completed reference needs a verdict and consent', $rnBad([]) && $rnBad(['referee' => 'TEST – R', 'status' => 'done', 'consent' => 1]) && $rnBad(['referee' => 'TEST – R', 'status' => 'done', 'verdict' => 'yes'])
    && rcr_check(['referee' => ' TEST –  R ', 'relation' => 'nope'])['referee'] === 'TEST – R' && rcr_check(['referee' => 'x', 'status' => 'done', 'verdict' => 'res', 'consent' => 1])['consent'] === 1);
[$rnS] = rc_settings_check(['manage_roles' => ['HRMANAGER'], 'approve_roles' => ['CEO'], 'raise_roles' => ['MANAGER'], 'reject_reasons_text' => " Skills \nskills\n\nOther", 'decline_reasons_text' => '', 'refs_min' => '9'], ['HRMANAGER' => 'x', 'CEO' => 'x', 'MANAGER' => 'x']);
t('RCN09 reasons are settings: one per line, no repeats, blank goes back to the default; CSV is formula-safe', $rnS['reject_reasons'] === ['Skills', 'Other'] && $rnS['decline_reasons'] === RC_DECLINE_REASONS && $rnS['refs_min'] === 5
    && in_array("'=x", array_column(rci_csv(rci_build([$rnA(5, 'new', [], '=x')], []) + ['ageing' => $rnQ]), 1), true));
