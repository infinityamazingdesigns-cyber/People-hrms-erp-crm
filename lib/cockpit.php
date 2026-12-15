<?php
/**
 * Cockpit — the new look's Home (web/ → /home, api/v1/cockpit.php). Built only from rules that already decide access:
 *  - health index and scores, the brief and the low / medium alerts from the HR dashboard (mis_payload), only when the
 *    login may open the HR dashboard (module `mis`);
 *  - number cards from Dashboards (dash_allowed + dash_build: each card behind its source module, money cards only for
 *    money roles), only when the login may open Dashboards (module `dash`), in the login's own saved order;
 *  - "waiting for you" lines from hm_waiting() (each module's own waiting rule) — for every login.
 * Counts only, never a person's name or an amount beyond what those screens already show the same login.
 * Scores are rules, not AI: every score carries the line that says how it was worked out.
 */
declare(strict_types=1);
require_once __DIR__ . '/myday.php';

const CK_LEVELS = ['high', 'medium', 'low'];

/** 0–100, rounded; null in → null out. Pure. */
function ck_clamp(?float $v): ?int { return $v === null ? null : (int)max(0, min(100, round($v))); }

/**
 * Health scores from the HR dashboard payload: [key, label, score 0–100, how]. A score whose module is off is left out.
 * Pure.
 */
function ck_scores(array $P): array {
    $S = $P['sections'] ?? []; $roll = (int)($P['roll'] ?? 0); $o = [];
    if (isset($S['attendance']) && $roll > 0) {
        $expected = max(1, $roll - (int)($S['attendance']['leave'] ?? 0));
        $present = (int)$S['attendance']['present'];
        $o[] = ['attendance', 'Attendance', ck_clamp(100 * $present / $expected), "$present of $expected expected today (on the roll less on leave)"];
    }
    $att = $P['att']['attrition'] ?? null;
    if ($att !== null) $o[] = ['retention', 'Retention', ck_clamp(100 - 2 * (float)$att), 'attrition ' . $att . '% over the HR dashboard period; each 1% takes 2 points'];
    $desk = array_sum(array_map('intval', (array)($P['desks'] ?? [])));
    if ($roll > 0) $o[] = ['desks', 'Desks clear', ck_clamp(100 - 100 * $desk / max(10, $roll)), "$desk items waiting across HR desks for $roll people"];
    if (isset($S['probation'])) {
        $r = (int)$S['probation']['reviews']; $l = (int)$S['probation']['late'];
        $o[] = ['probation', 'Probation on time', $r ? ck_clamp(100 - 100 * $l / $r) : 100, $r ? "$l of $r open reviews past due" : 'no open reviews'];
    }
    if (isset($S['statutory'])) {
        $late = count(array_filter($S['statutory']['dues'], fn($d) => !empty($d['late'])));
        $o[] = ['statutory', 'Statutory dues', ck_clamp(100 - 25 * $late), $late ? "$late due date(s) passed" : 'nothing past due'];
    }
    return $o;
}

/** Overall index = plain average of the scores shown. Pure. */
function ck_index(array $scores): ?int {
    $v = array_values(array_filter(array_column($scores, 2), fn($s) => $s !== null));
    return $v ? (int)round(array_sum($v) / count($v)) : null;
}

/**
 * Alerts: [label, count, link, level]. High = something already late (statutory due passed, probation review past due);
 * medium = work waiting for this login (hm_waiting); low = coming up (probation ending, leave starting, people on notice).
 * Zero counts dropped; high first. Pure.
 */
function ck_alerts(array $waiting, ?array $P): array {
    $A = [];
    if ($P) {
        $S = $P['sections'] ?? [];
        if (isset($S['statutory'])) { $n = count(array_filter($S['statutory']['dues'], fn($d) => !empty($d['late']))); $A[] = ['Statutory dues past their date', $n, 'modules/mis/', 'high']; }
        if (isset($S['probation'])) {
            $A[] = ['Probation reviews past due', (int)$S['probation']['late'], 'modules/mis/', 'high'];
            $A[] = ['Probation ending in ' . (int)$S['probation']['days'] . ' days', (int)$S['probation']['ending'], 'modules/mis/', 'low'];
        }
        if (isset($S['leave'])) $A[] = ['Leave starting in the next 7 days', (int)$S['leave']['next7'], 'modules/mis/', 'low'];
        $A[] = ['People on notice', (int)($P['notice'] ?? 0), 'modules/mis/', 'low'];
    }
    foreach ($waiting as [$label, $n, $link]) $A[] = [(string)$label, (int)$n, (string)$link, 'medium'];
    $A = array_values(array_filter($A, fn($a) => $a[1] > 0));
    usort($A, fn($a, $b) => [array_search($a[3], CK_LEVELS, true), -$a[1]] <=> [array_search($b[3], CK_LEVELS, true), -$b[1]]);
    return $A;
}

/** Alert totals by level. Pure. */
function ck_alert_totals(array $alerts): array {
    $t = array_fill_keys(CK_LEVELS, 0);
    foreach ($alerts as $a) $t[$a[3]] += 1;
    return $t;
}

/** Up to four plain sentences for the brief, from the same numbers. Pure. */
function ck_brief(?array $P, array $scores, array $alerts): array {
    $o = [];
    $by = array_column($scores, null, 0);
    if (isset($by['attendance'])) $o[] = 'Attendance is ' . $by['attendance'][2] . '% today — ' . $by['attendance'][3] . '.';
    if ($P) {
        $m = $P['moves'] ?? ['joined' => 0, 'left' => 0];
        $o[] = (int)$P['roll'] . ' on the roll; ' . (int)$m['joined'] . ' joined and ' . (int)$m['left'] . ' left this month' . ((int)($P['notice'] ?? 0) ? ', ' . (int)$P['notice'] . ' on notice' : '') . '.';
    }
    $high = array_values(array_filter($alerts, fn($a) => $a[3] === 'high'));
    if ($high) $o[] = 'Needs attention now: ' . strtolower($high[0][0]) . ' (' . $high[0][1] . ').';
    $med = array_values(array_filter($alerts, fn($a) => $a[3] === 'medium'));
    if ($med) $o[] = 'Biggest queue for you: ' . strtolower($med[0][0]) . ' (' . $med[0][1] . ').';
    if (!$o) $o[] = 'Nothing is waiting for you right now.';
    return array_slice($o, 0, 4);
}

/** A dashboard card as the web app gets it. Pure. */
function ck_card(string $key, string $area, string $title, array $c): array {
    $tone = (string)($c['tone'] ?? 'ok');
    return ['key' => $key, 'area' => $area, 'title' => $title, 'value' => (string)$c['value'], 'sub' => (string)$c['sub'],
            'tone' => in_array($tone, ['ok', 'warn', 'bad'], true) ? $tone : 'ok',
            'bars' => array_map(fn($b) => [(string)$b[0], (int)$b[1]], array_slice((array)($c['bars'] ?? []), 0, 31)), 'link' => (string)($c['link'] ?? '')];
}

/** Roles that get the cockpit when the Home screen is "auto". */
const CK_LEADER_ROLES = ['SUPERADMIN', 'CEO'];

/** Pure: the Home screen "auto" means — cockpit for leaders and anyone who may open the HR dashboard, My day otherwise. */
function ck_auto_home(array $roles, bool $mis): string {
    return $mis || array_intersect(CK_LEADER_ROLES, $roles) ? 'cockpit' : 'myday';
}

/** Pure: the login's own day as the web app gets it (from hm_payload — own data only, never an amount). */
function ck_myday(array $hm): array {
    $t = $hm['today'] ?? null;
    return [
        'punch'    => !empty($hm['punch']) ? ['in' => $t['in'] ?? null, 'out' => $t['out'] ?? null, 'count' => (int)($t['n'] ?? 0), 'next' => (string)($t['next'] ?? 'in')] : null,
        'tasks'    => array_map(fn($x) => ['id' => (int)$x['id'], 'title' => (string)$x['title'], 'why' => (string)$x['why'], 'due' => (string)($x['due_date'] ?? '')], (array)($hm['tasks'] ?? [])),
        'requests' => array_map(fn($r) => ['id' => (string)$r['kind'] . '-' . (int)($r['id'] ?? 0), 'kind' => (string)(MD_KINDS[$r['kind']][0] ?? $r['kind']), 'what' => (string)$r['what'], 'line' => (string)($r['stage']['line'] ?? ''),
                                           'state' => (string)($r['stage']['state'] ?? ''), 'step' => (int)($r['stage']['at'] ?? 0), 'steps' => array_values((array)($r['stage']['steps'] ?? [])),
                                           'link' => (string)(MD_KINDS[$r['kind']][2] ?? '')], array_slice((array)($hm['requests'] ?? []), 0, 6)),
        'open'     => (int)($hm['open'] ?? 0),
        'notices'  => (int)($hm['notices'] ?? 0),
        'posts'    => array_map(fn($p) => ['id' => (int)$p['id'], 'title' => (string)$p['title'], 'at' => (string)$p['created_at']], (array)($hm['posts'] ?? [])),
        'links'    => array_map(fn($l) => ['label' => (string)$l[0], 'link' => (string)$l[1]], (array)($hm['links'] ?? [])),
    ];
}
