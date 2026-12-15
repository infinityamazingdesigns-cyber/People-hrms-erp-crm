<?php
// My interviews — the interviewer's calendar. Every login sees only the interviews it sits on (month calendar + list:
// time, candidate name, position, track and round, how / where, the rest of the panel) and gives its own scored
// evaluation. The pipeline's HR roles may also look at one interviewer or everyone. Google Calendar link per interview,
// .ics per interview or for every upcoming one. Never the candidate's contacts, CV or pay on this page.
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
require_once WN_ROOT . '/lib/recruitment.php';
$u = module_require_self('recruitment');
$db = pdo(); $uid = (int)$u['id'];
$set = rc_settings(); $tracks = riv_tracks($set); $tz = (string)org('timezone');
$hr = rc_rights($u)['manage'];
$people = riv_people($db);

$whoIn = (string)($_GET['who'] ?? '');
$who = $uid;
if ($hr && $whoIn === 'all') $who = null;
elseif ($hr && ctype_digit($whoIn) && isset($people[(int)$whoIn])) $who = (int)$whoIn;
$whoQ = $who === null ? 'all' : ($who === $uid ? '' : (string)$who);
$named = fn(array $r) => $r + ['panel_names' => riv_panel_names($r, $people)];

if (isset($_GET['ics'])) {
    $k = (string)$_GET['ics'];
    if ($k === 'up') { $d0 = riv_now('Y-m-d', $tz); $rows = riv_rows($db, $who, $d0, date('Y-m-d', strtotime($d0 . ' +180 days'))); }
    else {
        $r = ctype_digit($k) ? riv_row($db, (int)$k) : null;
        if (!$r || (!$hr && !in_array($uid, riv_panel_ids((string)$r['panel']), true))) { http_response_code(404); exit('Not found'); }
        $rows = [$r];
    }
    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . ($k === 'up' ? 'interviews' : 'interview-' . (int)$k) . '.ics"');
    header('X-Content-Type-Options: nosniff');
    echo riv_ics(array_map($named, $rows), (string)($_SERVER['HTTP_HOST'] ?? ''), $tz, $tracks);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $iv = (int)($_POST['id'] ?? 0); $back = 'panel.php' . (($m = (string)($_POST['m'] ?? '')) !== '' && preg_match('/^\d{4}-\d{2}$/', $m) ? '?m=' . $m : '') . '#iv' . $iv;
    try { riv_eval_save($db, $u, $iv, $_POST); flash('Thank you — evaluation saved.'); } catch (Throwable $e) { flash($e->getMessage(), 'err'); }
    redirect($back);
}

[$y, $mo] = riv_month((string)($_GET['m'] ?? ''), strtotime(riv_now('Y-m-d', $tz)));
$first = sprintf('%04d-%02d-01', $y, $mo); $last = date('Y-m-t', strtotime($first));
$rows = riv_rows($db, $who, $first, $last, true);
$byDay = []; foreach ($rows as $r) $byDay[substr((string)$r['at'], 0, 10)][] = $r;
$evs = riv_evals($db, array_column($rows, 'id'));
$todayL = riv_now('Y-m-d', $tz); $upcoming = riv_rows($db, $who, $todayL, date('Y-m-d', strtotime($todayL . ' +60 days')));
$prev = date('Y-m', strtotime("$first -1 month")); $next = date('Y-m', strtotime("$first +1 month"));
$q = fn(array $x) => 'panel.php?' . http_build_query(array_filter($x + ['who' => $whoQ], fn($v) => $v !== ''));
$today = $todayL;
$title = $who === null ? 'Interview calendar · everyone' : ($who === $uid ? 'My interviews' : 'Interviews · ' . $people[$who]);

ui_head('My interviews', $u, 'recruitment'); ?>
<link rel="stylesheet" href="<?= wn_base() ?>assets/interviews.css?v=<?= h(WN_VERSION) ?>">
<div class="card"><div class="row" style="flex-wrap:wrap;align-items:center"><h2 style="margin:0 auto 0 0"><?= h($title) ?> · <?= h(date('F Y', strtotime($first))) ?></h2>
<?php if ($hr): ?><form method="get" class="row" style="margin:0"><input type="hidden" name="m" value="<?= h(sprintf('%04d-%02d', $y, $mo)) ?>"><label for="ivwho" class="muted">Calendar of</label>
<select id="ivwho" name="who" onchange="this.form.submit()"><option value="">Me</option><option value="all"<?= $who === null ? ' selected' : '' ?>>Everyone</option>
<?php foreach ($people as $pid => $pn): if ($pid === $uid) continue; ?><option value="<?= (int)$pid ?>"<?= $who === $pid ? ' selected' : '' ?>><?= h($pn) ?></option><?php endforeach; ?></select><noscript><button class="btn sm">Show</button></noscript></form><?php endif; ?>
<a class="btn sm ghost" href="<?= h($q(['m' => $prev])) ?>" aria-label="Previous month">‹</a><a class="btn sm ghost" href="<?= h($q(['m' => riv_now('Y-m', $tz)])) ?>">Today</a><a class="btn sm ghost" href="<?= h($q(['m' => $next])) ?>" aria-label="Next month">›</a>
<?php if ($upcoming): ?><a class="btn sm ghost" href="<?= h($q(['ics' => 'up'])) ?>">All upcoming (.ics)</a><?php endif; ?></div>
<div style="overflow-x:auto"><table class="riv-cal no-tools"><tr><?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $d): ?><th><?= $d ?></th><?php endforeach; ?></tr>
<?php foreach (riv_month_grid($y, $mo) as $wk): ?><tr><?php foreach ($wk as $d): ?><?php if ($d === null): ?><td class="out"></td><?php else: ?>
<td class="<?= $d === $today ? 'today' : '' ?>"><span class="dn"><?= (int)substr($d, 8) ?></span><?php foreach ($byDay[$d] ?? [] as $r): ?><a class="riv-ev<?= $r['status'] === 'cancelled' ? ' x' : ($r['status'] === 'done' ? ' done' : '') ?>" href="#iv<?= (int)$r['id'] ?>" title="<?= h(date('H:i', strtotime((string)$r['at'])) . ' · ' . $r['name']) ?>"><b><?= h(date('H:i', strtotime((string)$r['at']))) ?></b> <?= h($r['name']) ?></a><?php endforeach; ?></td><?php endif; ?>
<?php endforeach; ?></tr><?php endforeach; ?></table></div></div>

<?php if (!$rows): ?><div class="card muted"><?= $who === $uid ? 'No interviews with you this month. When HR puts you on an interview panel it shows here.' : 'No interviews this month.' ?></div><?php endif; ?>
<?php foreach ($rows as $r): $ts = strtotime((string)$r['at']); $pids = riv_panel_ids((string)$r['panel']); $tk = (string)$r['track']; $rn = riv_round_no($tracks, $tk, (string)$r['round_name']);
    $mine = null; foreach ($evs[(int)$r['id']] ?? [] as $f) if ((int)$f['user_id'] === $uid) $mine = $f;
    $onPanel = in_array($uid, $pids, true); $open = riv_eval_open($r, (int)$set['eval_open_min'], null, $tz); ?>
<div class="card riv-li" id="iv<?= (int)$r['id'] ?>"><div class="riv-d"><small><?= h(date('D', $ts)) ?></small><b><?= h(date('j', $ts)) ?></b><small><?= h(date('M', $ts)) ?></small></div>
<div><h3 style="margin:0"><?= h(date('H:i', $ts)) ?>–<?= h(date('H:i', $ts + 60 * (int)$r['mins'])) ?> · <?= h($r['name']) ?></h3>
<p class="muted" style="margin:4px 0"><?= isset($tracks[$tk]) ? '<span class="pill">' . h($tracks[$tk]['label']) . '</span> ' : '' ?><?= h($r['round_name'] !== '' ? $r['round_name'] : 'Round ' . (int)$r['round']) ?><?= $rn !== '' ? ' · ' . h($rn) : '' ?>
 · <?= h($r['req_title'] !== '' ? $r['req_title'] : 'Talent pool') ?> · <?= h(RC_MODES[$r['mode']] ?? '') ?><?= $r['place'] !== '' ? ' · ' . h($r['place']) : '' ?> · <b><?= h($r['status']) ?></b><br>Panel: <?= h(riv_panel_names($r, $people)) ?></p>
<?php if ($r['status'] !== 'cancelled'): ?><div class="row" style="flex-wrap:wrap"><a class="btn sm ghost" href="<?= h(riv_gcal_url($named($r), $tz, $tracks)) ?>" target="_blank" rel="noopener">Add to Google Calendar</a><a class="btn sm ghost" href="<?= h($q(['ics' => (string)$r['id']])) ?>">.ics</a>
<?php if ($hr): ?><a class="btn sm ghost" href="index.php?view=cand&id=<?= (int)$r['candidate_id'] ?>#iv<?= (int)$r['id'] ?>">Open the candidate</a><?php endif; ?></div><?php endif; ?>
<?php if ($hr && $who !== $uid): ?><div class="riv-sum"><?= h(riv_summary($evs[(int)$r['id']] ?? [], count($pids))) ?></div><?php foreach ($evs[(int)$r['id']] ?? [] as $f) echo riv_eval_card($f); ?><?php endif; ?>
<?php if ($onPanel && $r['status'] !== 'cancelled'): ?>
<?php if (!$open): ?><p class="muted">Your evaluation opens <?= (int)$set['eval_open_min'] ?> minutes before the start.</p>
<?php else: ?><details<?= $mine ? '' : ' open' ?>><summary><?= $mine ? 'Your evaluation — change it' : 'Give your evaluation' ?></summary><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="m" value="<?= h(sprintf('%04d-%02d', $y, $mo)) ?>">
<?= riv_eval_fields(riv_points($tracks, $tk), $mine) ?><button class="btn sm"><?= $mine ? 'Update evaluation' : 'Save evaluation' ?></button></form></details><?php endif; ?>
<?php endif; ?></div></div>
<?php endforeach;
ui_foot();
