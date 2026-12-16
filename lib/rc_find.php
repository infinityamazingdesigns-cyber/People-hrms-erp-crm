<?php
/**
 * Recruitment: several filters at once and sort options over candidates (All candidates and each position's board).
 * Pure filter / sort over rows already in the login's scope; nothing written. Pay (current / expected) is a filter and
 * a sort only for logins that may see pay (`data_allowed($u, 'pay')`). Blanks never match a range and always sort last;
 * ties keep the board's own order (newest stage change first).
 */
declare(strict_types=1);

/** key => [label, field, direction, pay only?]. */
const RCF_SORTS = [
    '' => ['Latest stage change first', '', 0, false],
    'received_new' => ['Date received: newest', 'created_at', -1, false], 'received_old' => ['Date received: oldest', 'created_at', 1, false],
    'name' => ['Name A–Z', 'name', 1, false], 'position' => ['Position A–Z', 'pos_title', 1, false], 'city' => ['Location A–Z', 'city', 1, false],
    'exp_most' => ['Experience: most', 'total_exp', -1, false], 'exp_least' => ['Experience: least', 'total_exp', 1, false],
    'notice' => ['Notice period: shortest', 'notice_days', 1, false], 'source' => ['Received from A–Z', 'source', 1, false],
    'ats' => ['ATS match: best', 'ats_pct', -1, false],
    'cur_hi' => ['Current pay: high', 'cur_ctc', -1, true], 'cur_lo' => ['Current pay: low', 'cur_ctc', 1, true],
    'expc_hi' => ['Expected pay: high', 'exp_ctc', -1, true], 'expc_lo' => ['Expected pay: low', 'exp_ctc', 1, true],
];
const RCF_LISTS = ['pos', 'branch', 'stage', 'source'];
const RCF_RANGES = ['exp' => 'total_exp', 'notice' => 'notice_days', 'cur' => 'cur_ctc', 'expc' => 'exp_ctc'];
const RCF_PAY = ['cur', 'expc'];

/** Clean filters from the query string. Pure. */
function rcf_filters(array $g, bool $money): array {
    $f = ['q' => mb_substr(trim((string)($g['q'] ?? '')), 0, 80), 'city' => mb_substr(trim((string)($g['city'] ?? '')), 0, 60)];
    foreach (RCF_LISTS as $k) $f[$k] = array_values(array_unique(array_filter(array_map(fn($v) => mb_substr(trim((string)$v), 0, 60), (array)($g[$k] ?? [])), fn($v) => $v !== '')));
    foreach (RCF_RANGES as $k => $_) {
        if (in_array($k, RCF_PAY, true) && !$money) continue;
        foreach (['from', 'to'] as $e) { $v = str_replace(',', '', trim((string)($g[$k . '_' . $e] ?? ''))); if ($v !== '' && is_numeric($v)) $f[$k . '_' . $e] = (float)$v; }
    }
    foreach (['from', 'to'] as $e) { $d = (string)($g['rcv_' . $e] ?? ''); if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) $f['rcv_' . $e] = $d; }
    $s = (string)($g['sort'] ?? ''); $f['sort'] = isset(RCF_SORTS[$s]) && (!RCF_SORTS[$s][3] || $money) ? $s : '';
    return $f;
}

/** How many filters are set (sort not counted). Pure. */
function rcf_count(array $f): int {
    $n = ($f['q'] !== '' ? 1 : 0) + ($f['city'] !== '' ? 1 : 0);
    foreach (RCF_LISTS as $k) $n += $f[$k] ? 1 : 0;
    foreach (array_keys(RCF_RANGES) as $k) $n += (isset($f[$k . '_from']) || isset($f[$k . '_to'])) ? 1 : 0;
    return $n + ((isset($f['rcv_from']) || isset($f['rcv_to'])) ? 1 : 0);
}

/** Rows that match every filter set. A row: candidate fields + pos_key, branch_key, stage, ats_pct. Pure. */
function rcf_apply(array $rows, array $f): array {
    $q = mb_strtolower($f['q']); $qd = preg_replace('/\D/', '', $f['q']);
    return array_values(array_filter($rows, function ($r) use ($f, $q, $qd) {
        if ($q !== '' && !str_contains(mb_strtolower($r['name'] . ' ' . $r['email'] . ' ' . $r['cur_title'] . ' ' . $r['skills']), $q)
            && !(strlen($qd) >= 4 && str_contains((string)($r['phone_key'] ?? preg_replace('/\D/', '', (string)($r['phone'] ?? ''))), $qd))) return false;
        if ($f['city'] !== '' && !str_contains(mb_strtolower((string)$r['city']), mb_strtolower($f['city']))) return false;
        $map = ['pos' => 'pos_key', 'branch' => 'branch_key', 'stage' => 'stage', 'source' => 'source'];
        foreach ($map as $k => $col) if ($f[$k] && !in_array((string)$r[$col], $f[$k], true)) return false;
        foreach (RCF_RANGES as $k => $col) {
            if (!isset($f[$k . '_from']) && !isset($f[$k . '_to'])) continue;
            if ($r[$col] === null || $r[$col] === '') return false;                     // blanks never match a range
            $v = (float)$r[$col];
            if (isset($f[$k . '_from']) && $v < $f[$k . '_from']) return false;
            if (isset($f[$k . '_to']) && $v > $f[$k . '_to']) return false;
        }
        $d = substr((string)$r['created_at'], 0, 10);
        if (isset($f['rcv_from']) && $d < $f['rcv_from']) return false;
        if (isset($f['rcv_to']) && $d > $f['rcv_to']) return false;
        return true;
    }));
}

/** Sort: blanks last, ties keep the incoming order. Pure. */
function rcf_sort(array $rows, string $key): array {
    if (!isset(RCF_SORTS[$key]) || RCF_SORTS[$key][1] === '') return $rows;
    [, $col, $dir] = RCF_SORTS[$key];
    $i = 0; foreach ($rows as &$r) $r['_i'] = $i++; unset($r);
    usort($rows, function ($a, $b) use ($col, $dir) {
        $x = $a[$col] ?? null; $y = $b[$col] ?? null;
        $bx = $x === null || $x === ''; $by = $y === null || $y === '';
        if ($bx !== $by) return $bx ? 1 : -1;
        if (!$bx) { $c = is_numeric($x) && is_numeric($y) ? ((float)$x <=> (float)$y) : strcasecmp((string)$x, (string)$y); if ($c !== 0) return $c * $dir; }
        return $a['_i'] <=> $b['_i'];
    });
    return array_map(function ($r) { unset($r['_i']); return $r; }, $rows);
}

/** The value a card shows for the sort in use ("" when the sort has no value of its own). Pure. */
function rcf_sort_value(array $r, string $key): string {
    if (!isset(RCF_SORTS[$key]) || RCF_SORTS[$key][1] === '' || in_array($key, ['name'], true)) return '';
    $v = $r[RCF_SORTS[$key][1]] ?? null;
    if ($v === null || $v === '') return RCF_SORTS[$key][0] . ': —';
    return match (RCF_SORTS[$key][1]) {
        'total_exp' => (float)$v . ' yrs', 'notice_days' => (int)$v . ' days', 'created_at' => date('j M Y', strtotime((string)$v)),
        'ats_pct' => (int)$v . '%', 'cur_ctc', 'exp_ctc' => number_format((float)$v), default => (string)$v,
    };
}

/** Every application the login may see, as rows for the filters (position title, branch, ATS %). */
function rcf_rows(PDO $db, array $u, string $today): array {
    $reqs = []; foreach (rc_req_list($db, $u) as $r) $reqs[(int)$r['id']] = $r;
    $rows = [];
    foreach ($db->query('SELECT a.id AS app_id, a.stage, a.stage_at, a.req_id, a.rating, a.onb_id, c.* FROM rc_application a JOIN rc_candidate c ON c.id = a.candidate_id
                         WHERE c.removed_at IS NULL ORDER BY a.stage_at DESC') as $x) {
        $rq = $x['req_id'] === null ? null : ($reqs[(int)$x['req_id']] ?? false);
        if ($rq === false) continue;                                                  // a position outside the login's scope
        $x['pos_key'] = $rq ? (string)$rq['id'] : 'pool'; $x['pos_title'] = $rq ? $rq['title'] : 'Talent pool';
        $x['branch_key'] = $rq && $rq['branch_id'] !== null ? (string)$rq['branch_id'] : '';
        $x['ats'] = $rq ? rc_ats($x, $rq, $today) : null; $x['ats_pct'] = $x['ats']['pct'] ?? null;
        $rows[] = $x;
    }
    return $rows;
}

/** The query string for the same view with one filter value taken off (for the × on a chip). Pure. */
function rcf_without(array $g, string $k, ?string $v = null): string {
    if ($v !== null && is_array($g[$k] ?? null)) $g[$k] = array_values(array_filter($g[$k], fn($x) => (string)$x !== $v));
    else unset($g[$k]);
    return http_build_query($g);
}

/** Same as rcf_without() but returns the array (to take off several keys). Pure. */
function rcf_without_q(array $g, string $k): array { unset($g[$k]); return $g; }
