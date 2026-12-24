<?php
// Recruitment — hiring insights: funnel, time in each stage, where and why applications end, offers, sources, and how
// long positions have been open. Read only. Counts and days: never a name, a contact, a rating or pay. The stage path
// comes from rc_log, so applications from before this screen are covered too. Pure functions first.
declare(strict_types=1);

const RCI_MONTHS = [3 => 'Last 3 months', 6 => 'Last 6 months', 12 => 'Last 12 months', 24 => 'Last 24 months'];
const RCI_AGE = ['0–30 days' => 30, '31–60 days' => 60, '61–90 days' => 90, 'Over 90 days' => PHP_INT_MAX];

function rci_median(array $n): ?float {
    $n = array_values(array_filter($n, 'is_numeric')); $c = count($n); if (!$c) return null;
    sort($n); $m = intdiv($c, 2);
    return round($c % 2 ? (float)$n[$m] : ($n[$m - 1] + $n[$m]) / 2, 1);
}
/** Days between two times, one decimal; null when either is missing or they run backwards. Pure. */
function rci_days(?string $a, ?string $b): ?float {
    if (!$a || !$b) return null;
    $d = strtotime($b) - strtotime($a);
    return $d < 0 ? null : round($d / 86400, 1);
}

/** The stages one application went through: [[stage, since], …]. $logs = its rc_log rows, oldest first. Pure. */
function rci_path(array $app, array $logs): array {
    $p = [['new', (string)$app['created_at']]];
    foreach ($logs as $l) {
        $a = (string)$l['action']; $now = $p[count($p) - 1][0]; $to = null;
        if (preg_match('/^stage:[a-z]+>([a-z]+)$/', $a, $m)) $to = $m[1];
        elseif ($a === 'interview' && in_array($now, ['new', 'screening', 'shortlisted', 'hold'], true)) $to = 'interview';
        elseif ($a === 'offer') $to = 'offer';
        elseif (preg_match('/^offer:(accepted|declined|withdrawn)$/', $a, $m)) $to = ['accepted' => 'accepted', 'declined' => 'withdrawn', 'withdrawn' => 'rejected'][$m[1]];
        if ($to !== null && $to !== $now && isset(RC_STAGES[$to])) $p[] = [$to, (string)$l['created_at']];
    }
    if ($p[count($p) - 1][0] !== $app['stage']) $p[] = [(string)$app['stage'], (string)$app['stage_at']];
    return $p;
}
/** The furthest step of the normal flow a path reached (0 = New application). Pure. */
function rci_reached(array $path): int {
    $o = array_flip(RC_FLOW); $m = 0;
    foreach ($path as [$s]) $m = max($m, $o[$s] ?? 0);
    return $m;
}

/** The figures from application rows, each with 'path'. A stage that was skipped counts as passed. Pure. */
function rci_build(array $apps, array $offers): array {
    $reach = array_fill(0, count(RC_FLOW), 0); $time = []; $toOffer = []; $toJoin = []; $src = []; $from = []; $why = ['rejected' => [], 'withdrawn' => []]; $ended = 0;
    foreach ($apps as $a) {
        $path = $a['path']; $far = rci_reached($path);
        for ($i = 0; $i <= $far; $i++) $reach[$i]++;
        foreach ($path as $i => [$st, $at]) {
            if (isset($path[$i + 1]) && ($d = rci_days($at, $path[$i + 1][1])) !== null) $time[$st][] = $d;
            if ($st === 'offer') $toOffer[$a['id']] ??= rci_days((string)$a['created_at'], $at);
            if ($st === 'joined') $toJoin[$a['id']] ??= rci_days((string)$a['created_at'], $at);
        }
        $s = (string)$a['source'] !== '' ? (string)$a['source'] : 'Other';
        $src[$s] ??= ['n' => 0, 'interview' => 0, 'offer' => 0, 'joined' => 0]; $src[$s]['n']++;
        foreach (['interview', 'offer', 'joined'] as $k) if ($far >= array_search($k, RC_FLOW, true)) $src[$s][$k]++;
        if (in_array($a['stage'], ['rejected', 'withdrawn'], true)) {
            $ended++; $last = 'new';
            foreach ($path as [$st]) if (in_array($st, RC_FLOW, true)) $last = $st;
            $from[$last] = ($from[$last] ?? 0) + 1;
            $w = (string)$a['end_reason'] !== '' ? (string)$a['end_reason'] : 'Reason not picked';
            $why[$a['stage']][$w] = ($why[$a['stage']][$w] ?? 0) + 1;
        }
    }
    $f = [];
    foreach (RC_FLOW as $i => $k) $f[] = ['key' => $k, 'label' => RC_STAGES[$k], 'n' => $reach[$i], 'pass' => $i && $reach[$i - 1] ? (int)round($reach[$i] * 100 / $reach[$i - 1]) : null, 'days' => rci_median($time[$k] ?? [])];
    $o = ['made' => count($offers), 'open' => 0, 'accepted' => 0, 'declined' => 0, 'withdrawn' => 0]; $dec = []; $dd = [];
    foreach ($offers as $x) {
        $o[$x['status'] === 'made' ? 'open' : (string)$x['status']]++;
        if ($x['status'] === 'declined') { $w = (string)$x['decline_reason'] !== '' ? (string)$x['decline_reason'] : 'Reason not picked'; $dec[$w] = ($dec[$w] ?? 0) + 1; }
        if (in_array($x['status'], ['accepted', 'declined'], true)) $dd[] = rci_days((string)$x['created_at'], $x['decided_at']);
    }
    $ans = $o['accepted'] + $o['declined'];
    uasort($src, fn($a, $b) => $b['n'] <=> $a['n']); arsort($dec); arsort($why['rejected']); arsort($why['withdrawn']);
    $ord = array_flip(RC_FLOW); uksort($from, fn($a, $b) => $ord[$a] <=> $ord[$b]);
    return ['apps' => count($apps), 'funnel' => $f, 'to_offer' => rci_median($toOffer), 'to_join' => rci_median($toJoin), 'sources' => $src, 'ended' => $ended, 'ended_from' => $from, 'why' => $why,
            'offers' => $o + ['rate' => $ans ? (int)round($o['accepted'] * 100 / $ans) : null, 'days' => rci_median($dd)], 'declined' => $dec];
}

/** Open positions by age, those past their hire-by date, and days to fill. Rows: status, since, filled_at, hire_by. Pure. */
function rci_ageing(array $reqs, string $today): array {
    $b = array_fill_keys(array_keys(RCI_AGE), 0); $rows = []; $late = 0; $fill = [];
    foreach ($reqs as $r) {
        if ($r['status'] === 'filled' && $r['filled_at']) $fill[] = rci_days((string)$r['since'], (string)$r['filled_at']);
        if (!in_array($r['status'], ['open', 'hold'], true)) continue;
        $d = max(0, (int)floor((strtotime($today) - strtotime(substr((string)$r['since'], 0, 10))) / 86400));
        foreach (RCI_AGE as $l => $max) if ($d <= $max) { $b[$l]++; break; }
        $r['late'] = !empty($r['hire_by']) && $r['hire_by'] < $today; if ($r['late']) $late++;
        $rows[] = $r + ['days' => $d];
    }
    usort($rows, fn($x, $y) => $y['days'] <=> $x['days']);
    return ['bands' => $b, 'rows' => $rows, 'late' => $late, 'fill_days' => rci_median($fill), 'filled' => count($fill)];
}

// ---------- database ----------

/** Everything the screen shows, inside the login's branch scope. */
function rci_payload(PDO $db, array $u, int $months, string $today): array {
    $R = rc_rights($u);
    if (!$R['manage'] && !$R['approve']) throw new RuntimeException('Your role cannot see this.');
    $from = date('Y-m-d', strtotime("$today -$months months"));
    $s = $db->prepare('SELECT a.id, a.stage, a.stage_at, a.end_reason, a.created_at, c.source, r.branch_id FROM rc_application a JOIN rc_candidate c ON c.id = a.candidate_id
                       LEFT JOIN rc_requisition r ON r.id = a.req_id WHERE a.created_at >= ?');
    $s->execute([$from]);
    $apps = [];
    foreach ($s as $a) if ($a['branch_id'] === null || emp_in_scope($u, $a)) $apps[(int)$a['id']] = $a;
    $logs = [];
    $s = $db->prepare("SELECT ref_id, action, created_at FROM rc_log WHERE kind = 'app' AND created_at >= ? ORDER BY id"); $s->execute([$from]);
    foreach ($s as $l) if (isset($apps[(int)$l['ref_id']])) $logs[(int)$l['ref_id']][] = $l;
    foreach ($apps as $id => &$a) $a['path'] = rci_path($a, $logs[$id] ?? []);
    unset($a);
    $s = $db->prepare('SELECT o.application_id, o.status, o.decline_reason, o.created_at, o.decided_at FROM rc_offer o JOIN rc_application a ON a.id = o.application_id WHERE a.created_at >= ?'); $s->execute([$from]);
    $offers = array_values(array_filter($s->fetchAll(), fn($o) => isset($apps[(int)$o['application_id']])));
    $filled = [];
    foreach ($db->query("SELECT ref_id, MAX(created_at) AS at FROM rc_log WHERE kind = 'req' AND action = 'status:filled' GROUP BY ref_id") as $l) $filled[(int)$l['ref_id']] = $l['at'];
    $reqs = [];
    foreach (rc_req_list($db, $u) as $r) {
        $at = $filled[(int)$r['id']] ?? null;
        if ($r['status'] === 'filled' && ($at === null || $at < $from)) continue;
        $reqs[] = ['id' => $r['id'], 'ref' => $r['ref'], 'title' => $r['title'], 'branch_id' => $r['branch_id'], 'status' => $r['status'], 'openings' => $r['openings'], 'joined' => $r['joined'],
                   'active' => $r['active'], 'hire_by' => $r['hire_by'], 'since' => $r['approved_at'] ?: $r['created_at'], 'filled_at' => $at];
    }
    return rci_build(array_values($apps), $offers) + ['ageing' => rci_ageing($reqs, $today)];
}

/** The figures as CSV rows. Pure. */
function rci_csv(array $d): array {
    $o = [['Section', 'Item', 'Count', 'Note']];
    foreach ($d['funnel'] as $f) $o[] = ['Funnel', $f['label'], $f['n'], ($f['pass'] !== null ? $f['pass'] . '% of the step before' : '') . ($f['days'] !== null ? ' · ' . $f['days'] . ' days in stage' : '')];
    foreach ($d['sources'] as $k => $s) $o[] = ['Source', $k, $s['n'], "interviewed {$s['interview']}, offered {$s['offer']}, joined {$s['joined']}"];
    foreach ($d['ended_from'] as $k => $n) $o[] = ['Ended at', RC_STAGES[$k], $n, ''];
    foreach (['rejected' => 'Not taken forward', 'withdrawn' => 'Withdrew'] as $k => $l) foreach ($d['why'][$k] as $w => $n) $o[] = [$l, $w, $n, ''];
    foreach (['made' => 'Made', 'accepted' => 'Accepted', 'declined' => 'Declined', 'withdrawn' => 'Withdrawn by us', 'open' => 'Waiting for an answer'] as $k => $l) $o[] = ['Offers', $l, $d['offers'][$k], ''];
    foreach ($d['declined'] as $w => $n) $o[] = ['Offer declined', $w, $n, ''];
    foreach ($d['ageing']['bands'] as $k => $n) $o[] = ['Open positions', $k, $n, ''];
    return array_map(fn($r) => array_map(fn($v) => is_int($v) ? $v : emp_csv_cell((string)$v), $r), $o);
}
