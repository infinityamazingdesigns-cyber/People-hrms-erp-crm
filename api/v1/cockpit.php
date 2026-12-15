<?php
// Web front end: the cockpit Home (lib/cockpit.php). Every signed-in login; each part behind the rule that already governs it.
//  GET ?p=today|7d|month|lmonth|quarter|fy -> {index, scores, alerts, totals, brief, cards, period, parts, myday, auto}
// myday = the login's own day (hm_payload: own punches, tasks, requests, notices) — for every login.
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
require_once WN_ROOT . '/lib/api.php';
require_once WN_ROOT . '/lib/cockpit.php';
require_once WN_ROOT . '/lib/home.php';
api_start('GET');
$u = require_login(true);
session_write_close();
$db = pdo(); $today = date('Y-m-d'); $uid = (int)$u['id'];

$hm = [];
try { $hm = hm_payload($db, $u, $today); } catch (Throwable $e) { error_log('cockpit my day: ' . $e->getMessage()); }
$waiting = (array)($hm['waiting'] ?? []);

$P = null;
if (module_allowed($u, 'mis')) {
    require_once WN_ROOT . '/lib/employees.php';
    require_once WN_ROOT . '/lib/mis.php';
    try { $P = mis_payload($db, $u, $today); } catch (Throwable $e) { error_log('cockpit mis: ' . $e->getMessage()); }
}

$cards = []; $period = null;
if (module_allowed($u, 'dash')) {
    require_once WN_ROOT . '/lib/employees.php';
    require_once WN_ROOT . '/lib/dash.php';
    $per = isset(DASH_PERIODS[$_GET['p'] ?? '']) && ($_GET['p'] ?? '') !== 'custom' ? (string)$_GET['p'] : 'month';
    [$from, $to] = dash_period($per, $today, max(1, (int)org('fy_start_month')));
    $ctx = ['u' => $u, 'uid' => $uid, 'today' => $today, 'from' => $from, 'to' => $to, 'branch' => 0, 'scope' => emp_scope($u), 'money' => dash_money($u)];
    $allowed = dash_allowed($u);
    [$order] = dash_layout(dash_pref_get($db, $uid), array_keys($allowed));
    foreach ($order as $k) {
        [$area, $title, $fn] = $allowed[$k];
        $c = dash_build($db, $fn, $ctx);
        if ($c) $cards[] = ck_card($k, $area, $title, $c);
    }
    $period = ['key' => $per, 'label' => DASH_PERIODS[$per], 'from' => $from, 'to' => $to];
}

$scores = $P ? ck_scores($P) : [];
$alerts = ck_alerts($waiting, $P);
api_out([
    'index'  => $P ? ck_index($scores) : null,
    'scores' => array_map(fn($s) => ['key' => $s[0], 'label' => $s[1], 'score' => $s[2], 'how' => $s[3]], $scores),
    'alerts' => array_map(fn($a) => ['label' => $a[0], 'count' => $a[1], 'link' => $a[2], 'level' => $a[3]], $alerts),
    'totals' => ck_alert_totals($alerts),
    'brief'  => ck_brief($P, $scores, $alerts),
    'cards'  => $cards,
    'period' => $period,
    'parts'  => ['health' => $P !== null, 'cards' => module_allowed($u, 'dash')],
    'myday'  => ck_myday($hm),
    'auto'   => ck_auto_home((array)$u['roles'], module_allowed($u, 'mis')),
]);
