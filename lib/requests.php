<?php
// Request desk — a person asks HR, payroll, IT or the office for something and follows it to an answer.
// Teams (members, leads) handle the requests of their categories; the HR desk roles see every team's. Nobody handles a
// request about themselves, the handler never closes one (the person does, or it closes by itself after no answer), a
// confidential one is seen only by its handler, the team's leads and the HR desk, and a salary one only by people who
// may see pay. Targets run in office hours and stop while the person or an approval is awaited. Nothing is deleted.
// Pure functions first.
declare(strict_types=1);
require_once __DIR__ . '/employees.php';
require_once __DIR__ . '/shifts.php';
require_once __DIR__ . '/holidays.php';
require_once __DIR__ . '/attendance.php';

const RQ_STATUS = ['new' => 'New', 'acknowledged' => 'Seen', 'review' => 'Being reviewed', 'assigned' => 'Assigned', 'in_progress' => 'In progress', 'waiting_info' => 'Waiting for the person',
    'pending_approval' => 'Waiting for an approval', 'solution_provided' => 'Answered', 'reopened' => 'Reopened', 'closed' => 'Closed', 'rejected' => 'Not accepted', 'cancelled' => 'Cancelled'];
const RQ_OPEN = ['new', 'acknowledged', 'review', 'assigned', 'in_progress', 'waiting_info', 'pending_approval', 'reopened'];
const RQ_PAUSED = ['waiting_info', 'pending_approval'];
const RQ_WORK = ['acknowledged', 'review', 'in_progress', 'waiting_info', 'pending_approval'];   // what a handler may move an open request to
/** What the person sees: one of five. */
const RQ_BUCKET = ['submitted' => 'Sent', 'progress' => 'Being worked on', 'input' => 'Needs your reply', 'confirm' => 'Answered — is it solved?', 'closed' => 'Closed'];
const RQ_PRIORITY = ['low' => 'Low', 'medium' => 'Normal', 'high' => 'High', 'critical' => 'Critical'];
const RQ_LINKS = ['related' => 'Related', 'same' => 'Same problem'];
const RQ_FILE_BYTES = 5 * 1024 * 1024;
const RQ_FILES = 10;
const RQ_DEFAULTS = [
    'desk_roles' => ['SUPERADMIN', 'HRMANAGER', 'HROPS'], 'behalf_roles' => ['RECEPTION'], 'top_roles' => ['CEO'],
    'day_start' => '09:30', 'day_end' => '18:30',
    'targets' => ['low' => [27, 63], 'medium' => [18, 45], 'high' => [9, 27], 'critical' => [4, 9]],   // working hours: [first answer, solution]
    'close_days' => 3, 'reopen_days' => 15,
];

function rq_settings(): array { $s = module_states()['requests']['settings'] ?? []; return array_replace(RQ_DEFAULTS, array_intersect_key(is_array($s) ? $s : [], RQ_DEFAULTS)); }

/** Targets and days from the form. Pure. Roles are kept from $old unless $roles is given (Super Admin). @return array{0:array,1:list<string>} */
function rq_settings_check(array $in, array $old, ?array $roles = null): array {
    $e = []; $o = $old;
    if ($roles !== null) {
        foreach (['desk_roles', 'behalf_roles', 'top_roles'] as $k) $o[$k] = array_values(array_intersect(array_keys($roles), (array)($in[$k] ?? [])));
        if (!$o['desk_roles']) $e[] = 'Pick at least one HR desk role.';
    }
    foreach (['day_start', 'day_end'] as $k) if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)($in[$k] ?? ''))) $o[$k] = (string)$in[$k]; else $e[] = 'Office hours: times like 09:30.';
    if (!$e && $o['day_end'] <= $o['day_start']) $e[] = 'Office hours end before they start.';
    foreach (RQ_PRIORITY as $p => $l) {
        $a = (int)($in['answer'][$p] ?? 0); $s = (int)($in['solve'][$p] ?? 0);
        if ($a < 1 || $s < 1 || $s > 400) $e[] = "$l: targets are 1 to 400 working hours.";
        elseif ($a > $s) $e[] = "$l: the first answer cannot be due after the solution.";
        else $o['targets'][$p] = [$a, $s];
    }
    foreach (['close_days' => [1, 30], 'reopen_days' => [0, 90]] as $k => [$lo, $hi]) { $n = (int)($in[$k] ?? -1); if ($n < $lo || $n > $hi) $e[] = ($k === 'close_days' ? 'Close by itself after' : 'Reopen within') . ": $lo to $hi days."; else $o[$k] = $n; }
    return [$o, array_values(array_unique($e))];
}

function rq_bucket(string $s): string {
    return match (true) { $s === 'new' => 'submitted', $s === 'waiting_info' => 'input', $s === 'solution_provided' => 'confirm', in_array($s, ['closed', 'rejected', 'cancelled'], true) => 'closed', default => 'progress' };
}
/** May the desk move a request from one status to another? Pure. */
function rq_can_move(string $from, string $to): bool {
    return in_array($from, RQ_OPEN, true) && $from !== $to && in_array($to, [...RQ_WORK, 'assigned', 'solution_provided', 'rejected'], true);
}
function rq_text($v, int $max): string { return mb_substr(trim((string)preg_replace('/\s+/u', ' ', strip_tags((string)$v))), 0, $max); }
/** Longer text: line breaks stay. */
function rq_body($v, int $max = 8000): string { return mb_substr(trim((string)preg_replace(["/\r\n?/", "/\n{4,}/"], ["\n", "\n\n\n"], (string)$v)), 0, $max); }
function rq_ref(string $fy, int $n): string { return 'RQ/' . $fy . '/' . str_pad((string)$n, 5, '0', STR_PAD_LEFT); }
function rq_csv_cell($v): string { $v = is_string($v) && !is_numeric($v) ? emp_csv_cell($v) : (string)$v; return preg_match('/[",\r\n]/', $v) ? '"' . str_replace('"', '""', $v) . '"' : $v; }

// ---------- the working clock (pure) ----------

/** Working minutes between two times: office hours only, off days skipped. */
function rq_minutes(string $from, string $to, callable $off, string $start, string $end): int {
    $a = strtotime($from); $b = strtotime($to); $n = 0;
    if ($b <= $a) return 0;
    for ($i = 0, $d = date('Y-m-d', $a), $last = date('Y-m-d', $b); $i < 800 && $d <= $last; $i++, $d = date('Y-m-d', strtotime("$d +1 day"))) {
        if ($off($d)) continue;
        $s = max($a, strtotime("$d $start")); $e = min($b, strtotime("$d $end"));
        if ($e > $s) $n += intdiv($e - $s, 60);
    }
    return $n;
}
/** The time at which $min working minutes have passed since $from. */
function rq_add(string $from, int $min, callable $off, string $start, string $end): string {
    $t = strtotime($from); $left = max(0, $min);
    for ($i = 0, $d = date('Y-m-d', $t); $i < 800; $i++, $d = date('Y-m-d', strtotime("$d +1 day"))) {
        if ($off($d)) continue;
        $s = max($t, strtotime("$d $start")); $e = strtotime("$d $end");
        if ($e <= $s) continue;
        $can = intdiv($e - $s, 60);
        if ($left <= $can) return date('Y-m-d H:i:s', $s + $left * 60);
        $left -= $can;
    }
    return date('Y-m-d H:i:s', $t + $min * 60);   // no working day at all: plain hours
}
function rq_day_minutes(array $S): int { return max(1, intdiv(strtotime('2000-01-01 ' . $S['day_end']) - strtotime('2000-01-01 ' . $S['day_start']), 60)); }

/** Answer and solution times of a request, from when its clock started and how long it stood still. */
function rq_due(array $t, array $S, callable $off): array {
    [$a, $s] = $S['targets'][$t['priority']] ?? $S['targets']['medium'];
    return ['answer_due' => rq_add((string)$t['created_at'], $a * 60, $off, $S['day_start'], $S['day_end']),
        'solve_due' => rq_add((string)$t['clock_from'], $s * 60 + (int)$t['paused_min'], $off, $S['day_start'], $S['day_end'])];
}
/** '' | paused | soon | over for an open request. The first answer counts until it is given. */
function rq_flag(array $t, string $now): string {
    if (!in_array($t['status'], RQ_OPEN, true)) return '';
    if (in_array($t['status'], RQ_PAUSED, true)) return 'paused';
    $due = empty($t['answered_at']) && !empty($t['answer_due']) ? $t['answer_due'] : ($t['solve_due'] ?? null);
    if (!empty($t['solve_due']) && $now > $t['solve_due']) return 'over';
    if (!$due) return '';
    if ($now > $due) return 'over';
    $from = strtotime((string)($due === $t['solve_due'] ? $t['clock_from'] : $t['created_at']));
    return strtotime($due) - strtotime($now) <= max(3600, intdiv(strtotime($due) - $from, 4)) ? 'soon' : '';
}
/** Reminder steps due now, mildest first: soon → over → desk (a working day over) → top (two, high / critical only). */
function rq_steps(array $t, string $now, callable $off, array $S): array {
    if (!in_array($t['status'], RQ_OPEN, true) || in_array($t['status'], RQ_PAUSED, true) || empty($t['solve_due'])) return [];
    $o = []; $day = rq_day_minutes($S); $min = fn($a, $b) => rq_minutes((string)$a, (string)$b, $off, $S['day_start'], $S['day_end']);
    if (empty($t['answered_at']) && !empty($t['answer_due']) && $now > $t['answer_due']) $o[] = 'answer';
    $left = $now > $t['solve_due'] ? -$min($t['solve_due'], $now) : $min($now, $t['solve_due']);
    $total = max(1, $min($t['clock_from'], $t['solve_due']) - (int)$t['paused_min']);
    if ($left * 4 <= $total) $o[] = 'soon';
    if ($now > $t['solve_due']) $o[] = 'over';
    if (-$left >= $day) $o[] = 'desk';
    if (-$left >= 2 * $day && in_array($t['priority'], ['high', 'critical'], true)) $o[] = 'top';
    return $o;
}

// ---------- who sees and who works (pure) ----------
// $c = ['uid','code','admin' (HR desk),'pay','teams' => [team id => is lead],'scope' => branch ids or null]

function rq_about_me(array $c, array $t): bool {
    return ((int)($t['for_user'] ?? 0) === $c['uid'] && $c['uid'] > 0) || ($c['code'] !== '' && strcasecmp($c['code'], (string)($t['emp_code'] ?? '')) === 0);
}
/** The team side: everything except one's own request. */
function rq_can_work(array $c, array $t): bool {
    if (rq_about_me($c, $t)) return false;
    if (!empty($t['pay_only']) && !$c['pay']) return false;
    if ($c['scope'] !== null && !empty($t['branch_id']) && !in_array((int)$t['branch_id'], $c['scope'], true)) return false;
    if ($c['admin']) return true;
    if (!empty($t['referred']) || !array_key_exists((int)$t['team_id'], $c['teams'])) return false;
    return empty($t['confidential']) || $c['teams'][(int)$t['team_id']] || (int)($t['assignee_id'] ?? 0) === $c['uid'];
}
/** The person's side: their own; one they raised for someone else unless it is confidential or about salary. */
function rq_is_mine(array $c, array $t): bool {
    return rq_about_me($c, $t) || ((int)$t['raised_by'] === $c['uid'] && empty($t['confidential']) && empty($t['referred']) && empty($t['pay_only']));
}
function rq_can_see(array $c, array $t): bool { return rq_is_mine($c, $t) || rq_can_work($c, $t); }
function rq_is_handler(array $c): bool { return $c['admin'] || (bool)$c['teams']; }
function rq_can_report(array $c): bool { return $c['admin'] || in_array(true, $c['teams'], true); }

// ---------- reports (pure) ----------

/** Figures for a list of requests, in total and by month / category / team / branch. */
function rq_figures(array $rows, string $now): array {
    $z = ['raised' => 0, 'closed' => 0, 'open' => 0, 'met' => 0, 'missed' => 0, 'ans' => [], 'sol' => [], 'reopened' => 0, 'silent' => 0, 'rate' => []];
    $all = $z; $by = ['Month' => [], 'Category' => [], 'Team' => [], 'Branch' => []];
    $add = function (array &$a, array $t) use ($now): void {
        $done = in_array($t['status'], ['closed', 'rejected', 'cancelled'], true); $a['raised']++; $a[$done ? 'closed' : 'open']++;
        if ($t['closed_how'] === 'silent') $a['silent']++;
        if ((int)$t['reopen_n'] > 0) $a['reopened']++;
        if ($t['answered_at']) $a['ans'][] = (strtotime($t['answered_at']) - strtotime($t['created_at'])) / 3600;
        if ($t['solved_at']) { $a['sol'][] = (strtotime($t['solved_at']) - strtotime($t['created_at'])) / 86400; $a[$t['solved_at'] <= $t['solve_due'] ? 'met' : 'missed']++; }
        elseif (rq_flag($t, $now) === 'over') $a['missed']++;
        if ($t['rating'] !== null) $a['rate'][] = (int)$t['rating'];
    };
    foreach ($rows as $t) {
        $add($all, $t);
        foreach (['Month' => substr($t['created_at'], 0, 7), 'Category' => (string)$t['category'], 'Team' => (string)$t['team'], 'Branch' => (string)($t['branch'] ?? '') ?: 'No branch'] as $g => $k) { $by[$g][$k] ??= $z; $add($by[$g][$k], $t); }
    }
    $fin = function (array $a): array {
        $avg = fn(array $x) => $x ? round(array_sum($x) / count($x), 1) : null; $n = $a['met'] + $a['missed'];
        return ['raised' => $a['raised'], 'open' => $a['open'], 'closed' => $a['closed'], 'on_time' => $n ? (int)round(100 * $a['met'] / $n) : null, 'late' => $a['missed'], 'answer_h' => $avg($a['ans']), 'solve_d' => $avg($a['sol']),
            'reopened' => $a['reopened'], 'silent' => $a['silent'], 'rating' => $avg($a['rate']), 'rated' => count($a['rate'])];
    };
    $o = ['Total' => ['All requests' => $fin($all)]];
    foreach ($by as $g => $l) { ksort($l, SORT_NATURAL | SORT_FLAG_CASE); $o[$g] = array_map($fin, $l); }
    return $o;
}
const RQ_FIGURES = ['raised' => 'Raised', 'open' => 'Open', 'closed' => 'Closed', 'on_time' => 'Solved on time %', 'late' => 'Late', 'answer_h' => 'First answer (hours)', 'solve_d' => 'Solved in (days)', 'reopened' => 'Reopened', 'silent' => 'Closed without a reply', 'rating' => 'Rating (of 5)', 'rated' => 'Rated'];

// ---------- database: people ----------

function rq_ctx(PDO $db, array $u): array {
    $s = $db->prepare('SELECT m.team_id, m.is_lead FROM rq_member m JOIN rq_team t ON t.id = m.team_id WHERE m.user_id = ? AND m.active = 1 AND t.active = 1'); $s->execute([(int)$u['id']]);
    $teams = []; foreach ($s as $r) $teams[(int)$r['team_id']] = (bool)$r['is_lead'];
    $S = rq_settings(); $admin = module_allowed($u, 'requests') && has_role($u, ...$S['desk_roles']);
    return ['uid' => (int)$u['id'], 'code' => (string)($u['emp_code'] ?? ''), 'admin' => $admin, 'pay' => data_allowed($u, 'pay') || module_allowed($u, 'payroll'), 'teams' => $teams, 'scope' => emp_scope($u + ['branches' => []]),
        'behalf' => $admin || $teams || ($S['behalf_roles'] && has_role($u, ...$S['behalf_roles']))];
}
/** The same for any login, to check that a notice may go to it. */
function rq_ctx_of(PDO $db, int $uid): ?array {
    $s = $db->prepare('SELECT id, emp_code, is_owner FROM users WHERE id = ? AND active = 1'); $s->execute([$uid]);
    if (!($u = $s->fetch())) return null;
    return rq_ctx($db, $u + ['roles' => user_roles($uid, (bool)$u['is_owner']), 'branches' => user_branch_ids($uid)]);
}
function rq_team_ids(PDO $db, int $team, bool $leads): array {
    $s = $db->prepare('SELECT m.user_id FROM rq_member m JOIN users u ON u.id = m.user_id WHERE m.team_id = ? AND m.active = 1 AND u.active = 1' . ($leads ? ' AND m.is_lead = 1' : '')); $s->execute([$team]);
    return array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
}
function rq_desk_ids(PDO $db): array { return array_map(fn($k) => (int)$k['id'], module_logins($db, 'requests', rq_settings()['desk_roles'])); }

/** Active logins that hold one of these roles. */
function rq_role_ids(PDO $db, array $roles): array {
    if (!$roles) return [];
    $s = $db->prepare('SELECT DISTINCT u.id FROM users u JOIN user_role r ON r.user_id = u.id WHERE u.active = 1 AND r.role_code IN (' . implode(',', array_fill(0, count($roles), '?')) . ')'); $s->execute(array_values($roles));
    return array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
}

/** Teams with their people. */
function rq_teams(PDO $db, bool $off = false): array {
    $o = []; foreach ($db->query('SELECT * FROM rq_team' . ($off ? '' : ' WHERE active = 1') . ' ORDER BY active DESC, is_hr DESC, name') as $t) $o[(int)$t['id']] = $t + ['people' => []];
    foreach ($db->query('SELECT m.*, u.name, u.active AS login_on FROM rq_member m JOIN users u ON u.id = m.user_id WHERE m.active = 1 ORDER BY m.is_lead DESC, u.name') as $m) if (isset($o[(int)$m['team_id']])) $o[(int)$m['team_id']]['people'][] = $m;
    return $o;
}
/** Categories with their topics. */
function rq_categories(PDO $db, bool $off = false): array {
    $o = []; $w = $off ? '' : ' AND active = 1';
    foreach ($db->query("SELECT * FROM rq_category WHERE parent_id IS NULL$w ORDER BY active DESC, sort, id") as $c) $o[(int)$c['id']] = $c + ['topics' => []];
    foreach ($db->query("SELECT * FROM rq_category WHERE parent_id IS NOT NULL$w ORDER BY active DESC, sort, id") as $c) if (isset($o[(int)$c['parent_id']])) $o[(int)$c['parent_id']]['topics'][(int)$c['id']] = $c;
    return $o;
}
/** The screen a topic opens instead of a request, when this login has it; else ''. */
function rq_go(array $u, string $module): string {
    $m = $module !== '' ? (module_catalog()[$module] ?? null) : null;
    if (!$m) return '';
    if (!empty($m['self']) && module_self_allowed($u, $module)) return $m['self'][1];
    return module_allowed($u, $module) ? $m['entry'] : '';
}

/** Is a day off for a branch? Its weekly offs, and its holidays while the calendar is on. */
function rq_off(PDO $db, ?int $branch, string $from): callable {
    static $c = [];
    $k = $branch . '|' . substr($from, 0, 7);
    if (!isset($c[$k])) $c[$k] = [(string)(shift_branch($branch)['weekoffs'] ?? 'Sun'), module_on('holidays') ? hol_rows($db, date('Y-m-d', strtotime("$from -40 days")), date('Y-m-d', strtotime("$from +400 days"))) : []];
    [$w, $h] = $c[$k];
    return fn(string $d): bool => att_is_weekoff($d, $w) || hol_for($h, $d, $branch) !== null;
}

// ---------- database: requests ----------

const RQ_SELECT = 'SELECT t.*, c.name AS category, c.pay_only, s.name AS topic, tm.name AS team, b.name AS branch, e.code AS emp_code, COALESCE(e.name, fu.name, "") AS person, e.department, a.name AS assignee, r.name AS raiser
    FROM rq_ticket t JOIN rq_category c ON c.id = t.category_id JOIN rq_team tm ON tm.id = t.team_id LEFT JOIN rq_category s ON s.id = t.topic_id LEFT JOIN branch b ON b.id = t.branch_id
    LEFT JOIN employee e ON e.id = t.emp_id LEFT JOIN users fu ON fu.id = t.for_user LEFT JOIN users a ON a.id = t.assignee_id LEFT JOIN users r ON r.id = t.raised_by';

function rq_get(PDO $db, int $id, bool $lock = false): ?array {
    if ($lock) { $l = $db->prepare('SELECT id FROM rq_ticket WHERE id = ? FOR UPDATE'); $l->execute([$id]); $l->fetch(); }
    $s = $db->prepare(RQ_SELECT . ' WHERE t.id = ?'); $s->execute([$id]); return $s->fetch() ?: null;
}
function rq_events(PDO $db, int $id, bool $team): array {
    $s = $db->prepare('SELECT e.*, u.name AS by_name FROM rq_event e LEFT JOIN users u ON u.id = e.by_user WHERE e.ticket_id = ?' . ($team ? '' : ' AND e.internal = 0') . ' ORDER BY e.id'); $s->execute([$id]); return $s->fetchAll();
}
function rq_files(PDO $db, int $id, bool $team): array {
    $s = $db->prepare('SELECT f.id, f.event_id, f.name, f.size FROM rq_file f JOIN rq_event e ON e.id = f.event_id WHERE f.ticket_id = ?' . ($team ? '' : ' AND e.internal = 0') . ' ORDER BY f.id'); $s->execute([$id]); return $s->fetchAll();
}
/** One file for someone who may see the request (team-only files for the team). [bytes, mime, name] or null. */
function rq_file(PDO $db, array $c, int $fid): ?array {
    $s = $db->prepare('SELECT f.ticket_id, f.data, f.mime, f.name, e.internal FROM rq_file f JOIN rq_event e ON e.id = f.event_id WHERE f.id = ?'); $s->execute([$fid]); $f = $s->fetch();
    $t = $f ? rq_get($db, (int)$f['ticket_id']) : null;
    return $t && ($f['internal'] ? rq_can_work($c, $t) : rq_can_see($c, $t)) ? [is_resource($f['data']) ? (string)stream_get_contents($f['data']) : (string)$f['data'], $f['mime'], $f['name'], (int)$t['id']] : null;
}
/** Files from a form: type by their own bytes, size and number checked. @return list<array{name:string,mime:string,data:string}> */
function rq_upload(?array $f, int $have = 0): array {
    $o = [];
    foreach ((array)($f['error'] ?? []) as $i => $err) {
        if ($err === UPLOAD_ERR_NO_FILE) continue;
        $n = rq_text(preg_replace('/[^\p{L}\p{M}\p{N}._ ()-]+/u', '_', basename((string)$f['name'][$i])), 120) ?: 'file';
        if ($err !== UPLOAD_ERR_OK || (int)$f['size'][$i] > RQ_FILE_BYTES) throw new RuntimeException("$n: files can be up to 5 MB.");
        $b = (string)file_get_contents((string)$f['tmp_name'][$i]);
        $o[] = ['name' => $n, 'mime' => rq_mime($b) ?? throw new RuntimeException("$n: attach a PDF or a picture (JPEG, PNG, WebP)."), 'data' => $b];
    }
    if ($have + count($o) > RQ_FILES) throw new RuntimeException('Up to ' . RQ_FILES . ' files on one request.');
    return $o;
}
function rq_mime(string $b): ?string {
    return match (true) { str_starts_with($b, '%PDF-') => 'application/pdf', str_starts_with($b, "\xFF\xD8\xFF") => 'image/jpeg', str_starts_with($b, "\x89PNG\r\n\x1a\n") => 'image/png', str_starts_with($b, 'RIFF') && substr($b, 8, 4) === 'WEBP' => 'image/webp', default => null };
}

function rq_log(PDO $db, int $id, ?int $by, string $kind, string $from, string $to, string $note, bool $internal = false, array $files = []): int {
    $db->prepare('INSERT INTO rq_event (ticket_id, by_user, kind, from_status, to_status, note, internal, at) VALUES (?,?,?,?,?,?,?,?)')->execute([$id, $by, $kind, $from, $to, $note, $internal ? 1 : 0, date('Y-m-d H:i:s')]);
    $ev = (int)$db->lastInsertId();
    foreach ($files as $f) $db->prepare('INSERT INTO rq_file (ticket_id, event_id, name, mime, size, data) VALUES (?,?,?,?,?,?)')->execute([$id, $ev, $f['name'], $f['mime'], strlen($f['data']), $f['data']]);
    return $ev;
}
function rq_next_ref(PDO $db): string {
    $st = max(1, min(12, (int)(org('fy_start_month') ?: 1))); $y = (int)date('Y') - ((int)date('n') < $st ? 1 : 0); $fy = $st === 1 ? (string)$y : $y . '-' . substr((string)($y + 1), 2);
    $db->prepare('INSERT INTO rq_seq (fy, n) VALUES (?, 0) ON DUPLICATE KEY UPDATE fy = fy')->execute([$fy]);
    $s = $db->prepare('SELECT n FROM rq_seq WHERE fy = ? FOR UPDATE'); $s->execute([$fy]); $n = (int)$s->fetchColumn() + 1;
    $db->prepare('UPDATE rq_seq SET n = ? WHERE fy = ?')->execute([$n, $fy]);
    return rq_ref($fy, $n);
}
/** Write status and its clock. $x = more columns. The row must be locked by the caller. Returns the row as it now is. */
function rq_set(PDO $db, array $t, string $to, array $x = []): array {
    $now = date('Y-m-d H:i:s'); $S = rq_settings(); $off = rq_off($db, $t['branch_id'] !== null ? (int)$t['branch_id'] : null, (string)$t['created_at']);
    $was = in_array($t['status'], RQ_PAUSED, true); $is = in_array($to, RQ_PAUSED, true);
    if ($is && !$was) $x['paused_at'] = $now;
    if ($was && !$is) { $x['paused_min'] = (int)$t['paused_min'] + ($t['paused_at'] ? rq_minutes($t['paused_at'], $now, $off, $S['day_start'], $S['day_end']) : 0); $x['paused_at'] = null; }
    if ($to === 'reopened') $x += ['clock_from' => $now, 'paused_min' => 0, 'paused_at' => null, 'solved_at' => null, 'closed_at' => null, 'closed_how' => '', 'reopen_n' => (int)$t['reopen_n'] + 1];
    $x['status'] = $to; $n = $x + $t;
    if (($was && !$is) || $to === 'reopened' || isset($x['priority'])) { $d = rq_due($n, $S, $off); if ($n['answered_at']) unset($d['answer_due']); $x = $d + $x; }
    $db->prepare('UPDATE rq_ticket SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($x))) . ' WHERE id = ?')->execute([...array_values($x), (int)$t['id']]);
    return $x + $t;
}
function rq_tx(PDO $db, callable $f) {
    $db->beginTransaction();
    try { $r = $f(); $db->commit(); return $r; } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
}

/** A notice to people of the team side. Each must still be allowed to see it; a confidential one names no subject. */
function rq_tell_team(PDO $db, array $t, array $uids, string $title, int $not = 0): int {
    $n = 0;
    foreach (array_unique(array_map('intval', $uids)) as $id) {
        if ($id === $not || !($c = rq_ctx_of($db, $id)) || !rq_can_work($c, $t)) continue;
        module_notify($db, $id, 'requests', $title, $t['ref'] . ' · ' . ($t['confidential'] ? 'Confidential' : $t['subject']), 'modules/requests/index.php?id=' . (int)$t['id']); $n++;
    }
    return $n;
}
/** Tell the person (their login, else the one who raised it when they may follow it), with an email that carries no details. */
function rq_tell_person(PDO $db, array $t, string $title, int $not = 0): void {
    $id = (int)($t['for_user'] ?? 0);
    if (!$id && $t['emp_code']) { $s = $db->prepare('SELECT id FROM users WHERE emp_code = ? AND active = 1'); $s->execute([$t['emp_code']]); $id = (int)$s->fetchColumn(); }
    if (!$id && !$t['confidential'] && !$t['pay_only']) $id = (int)$t['raised_by'];
    if (!$id || $id === $not) return;
    $url = 'modules/requests/mine.php?id=' . (int)$t['id'];
    module_notify($db, $id, 'requests', $title, (string)$t['ref'], $url);
    if (!module_on('email')) return;
    try {
        require_once __DIR__ . '/mail.php';
        $s = $db->prepare('SELECT email FROM users WHERE id = ? AND active = 1'); $s->execute([$id]); $to = trim((string)$s->fetchColumn());
        if (filter_var($to, FILTER_VALIDATE_EMAIL)) mail_queue($db, ['to' => $to, 'subject' => $title . ' · ' . $t['ref'], 'text' => "$title.\n\nOpen it: " . wn_site_url() . $url], 'notice', 'rq:' . (int)$t['id']);
    } catch (Throwable $e) { error_log('requests mail: ' . $e->getMessage()); }
}

/** Raise a request, for oneself or for someone on the roll. The same key returns the same request. */
function rq_create(PDO $db, array $u, array $in, array $files): int {
    $c = rq_ctx($db, $u); $uid = $c['uid']; $key = preg_match('/^[a-f0-9]{24}$/', (string)($in['req_key'] ?? '')) ? (string)$in['req_key'] : null;
    $again = function () use ($db, $uid, $key): int { if (!$key) return 0; $s = $db->prepare('SELECT id FROM rq_ticket WHERE raised_by = ? AND req_key = ?'); $s->execute([$uid, $key]); return (int)$s->fetchColumn(); };
    if ($id = $again()) return $id;
    $emp = $c['code'] !== '' ? emp_by_code($db, $c['code']) : null; $for = $uid;
    if ($who = (int)($in['for_emp'] ?? 0)) {
        if (!$c['behalf']) throw new RuntimeException('You can raise a request for yourself only.');
        $emp = null; foreach (emp_on_roll($db, $u) as $e) if ((int)$e['id'] === $who) $emp = $e;
        if (!$emp) throw new RuntimeException('Pick a person who is on the roll.');
        $s = $db->prepare('SELECT id FROM users WHERE emp_code = ? AND active = 1'); $s->execute([$emp['code']]); $for = (int)$s->fetchColumn() ?: null;
    }
    $cats = rq_categories($db); $cat = $cats[(int)($in['category'] ?? 0)] ?? throw new RuntimeException('Pick what it is about.');
    $top = null;
    if ($cat['topics']) { $top = $cat['topics'][(int)($in['topic'] ?? 0)] ?? throw new RuntimeException('Pick the topic.'); if ($for === $uid && ($go = rq_go($u, $top['go_module'])) !== '') throw new RuntimeException('"' . $top['name'] . '" has its own screen — please use it.'); }
    $body = rq_body($in['body'] ?? ''); if (mb_strlen($body) < 5) throw new RuntimeException('Say what you need.');
    $sub = rq_text($in['subject'] ?? '', 160) ?: mb_substr(rq_text($body, 160), 0, 80);
    $pr = (string)($in['priority'] ?? 'medium'); if (!isset(RQ_PRIORITY[$pr]) || ($pr === 'critical' && !rq_is_handler($c))) $pr = 'medium';
    $conf = !empty($in['confidential']) || $cat['always_conf'] ? 1 : 0; $now = date('Y-m-d H:i:s'); $br = $emp && $emp['branch_id'] ? (int)$emp['branch_id'] : null;
    $d = rq_due(['priority' => $pr, 'created_at' => $now, 'clock_from' => $now, 'paused_min' => 0], rq_settings(), rq_off($db, $br, $now));
    try {
        $id = rq_tx($db, function () use ($db, $key, $emp, $for, $uid, $br, $cat, $top, $sub, $body, $pr, $conf, $now, $d, $files): int {
            $db->prepare('INSERT INTO rq_ticket (ref, req_key, emp_id, for_user, raised_by, branch_id, category_id, topic_id, team_id, subject, body, priority, confidential, clock_from, created_at, answer_due, solve_due) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
               ->execute([rq_next_ref($db), $key, $emp ? (int)$emp['id'] : null, $for, $uid, $br, (int)$cat['id'], $top ? (int)$top['id'] : null, (int)$cat['team_id'], $sub, $body, $pr, $conf, $now, $now, $d['answer_due'], $d['solve_due']]);
            $id = (int)$db->lastInsertId(); rq_log($db, $id, $uid, 'raised', '', 'new', '', false, $files); return $id;
        });
    } catch (PDOException $e) { if ($id = $again()) return $id; throw $e; }
    $t = rq_get($db, $id); audit($uid, 'rq_raise', $t['ref'] . ($conf ? ' confidential' : '') . ($files ? ' files ' . count($files) : ''));
    if (!rq_tell_team($db, $t, rq_team_ids($db, (int)$t['team_id'], (bool)$conf), 'New request', $uid)) rq_tell_team($db, $t, rq_desk_ids($db), 'New request, nobody in its team can take it', $uid);
    if ($for !== $uid) rq_tell_person($db, $t, 'A request was raised for you', $uid);
    return $id;
}

/** The person: reply · confirm · reopen · cancel · rate. */
function rq_person(PDO $db, array $u, int $id, string $a, array $in, array $files = []): void {
    $c = rq_ctx($db, $u); $note = rq_body($in['note'] ?? '', 4000); $S = rq_settings();
    [$t, $to] = rq_tx($db, function () use ($db, $c, $id, $a, $in, $files, $note, $S): array {
        $t = rq_get($db, $id, true); $s = (string)($t['status'] ?? '');
        if (!$t || !rq_is_mine($c, $t)) throw new RuntimeException('Request not found.');
        $open = in_array($s, RQ_OPEN, true);
        switch ($a) {
            case 'reply':
                if (!$open) throw new RuntimeException('This request is not open any more.');
                if ($note === '' && !$files) throw new RuntimeException('Write your reply.');
                $to = $s === 'waiting_info' ? ($t['assignee_id'] ? 'in_progress' : 'review') : $s;
                if ($to !== $s) rq_set($db, $t, $to);
                rq_log($db, $id, $c['uid'], 'reply', $s, $to, $note, false, $files); break;
            case 'confirm':
                if ($s !== 'solution_provided') throw new RuntimeException('There is no answer to confirm yet.');
                rq_set($db, $t, $to = 'closed', ['closed_at' => date('Y-m-d H:i:s'), 'closed_how' => 'confirmed']); rq_log($db, $id, $c['uid'], 'confirm', $s, $to, $note); break;
            case 'reopen':
                if ($s !== 'solution_provided' && !($s === 'closed' && strtotime((string)$t['closed_at']) >= time() - $S['reopen_days'] * 86400)) throw new RuntimeException('This can no longer be reopened — please raise a new request.');
                if (mb_strlen($note) < 3) throw new RuntimeException('Say what is still not solved.');
                rq_set($db, $t, $to = 'reopened'); rq_log($db, $id, $c['uid'], 'reopen', $s, $to, $note, false, $files); break;
            case 'cancel':
                if (!$open) throw new RuntimeException('This request is not open any more.');
                rq_set($db, $t, $to = 'cancelled', ['closed_at' => date('Y-m-d H:i:s'), 'closed_how' => 'cancelled']); rq_log($db, $id, $c['uid'], 'cancel', $s, $to, $note); break;
            case 'rate':
                $n = (int)($in['rating'] ?? 0); if ($s !== 'closed' || $n < 1 || $n > 5) throw new RuntimeException('Pick 1 to 5 once the request is closed.');
                $db->prepare('UPDATE rq_ticket SET rating = ?, rating_note = ? WHERE id = ?')->execute([$n, rq_text($note, 500), $id]); $to = $s; break;
            default: throw new RuntimeException('Unknown action.');
        }
        return [$t, $to];
    });
    audit($c['uid'], 'rq_' . $a, $t['ref']);
    if (in_array($a, ['reply', 'reopen'], true)) rq_tell_team($db, ['status' => $to] + $t, $t['assignee_id'] ? [(int)$t['assignee_id']] : rq_team_ids($db, (int)$t['team_id'], (bool)$t['confidential']), $a === 'reply' ? 'Reply on a request' : 'Request reopened', $c['uid']);
}

/** The team: move · assign · transfer · priority · note (team only) · reply · solve · reject · refer (HR desk). */
function rq_work(PDO $db, array $u, int $id, string $a, array $in, array $files = []): void {
    $c = rq_ctx($db, $u); $uid = $c['uid']; $note = rq_body($in['note'] ?? ''); $now = date('Y-m-d H:i:s'); $need = function (string $m, int $n = 3) use ($note): void { if (mb_strlen($note) < $n) throw new RuntimeException($m); };
    [$old, $kb] = rq_tx($db, function () use ($db, $c, $uid, $id, $a, $in, $files, $note, $now, $need): array {
        $t = rq_get($db, $id, true); $s = (string)($t['status'] ?? ''); $kb = 0;
        if (!$t || !rq_can_work($c, $t)) throw new RuntimeException('Request not found.');
        $open = in_array($s, RQ_OPEN, true); if (!$open && !in_array($a, ['note', 'refer'], true)) throw new RuntimeException('This request is not open any more.');
        $first = $t['answered_at'] ? [] : ['answered_at' => $now];
        switch ($a) {
            case 'move':
                $to = (string)($in['to'] ?? ''); if (!in_array($to, RQ_WORK, true) || !rq_can_move($s, $to)) throw new RuntimeException('Pick the next step.');
                if (in_array($to, RQ_PAUSED, true)) $need($to === 'waiting_info' ? 'Write what you need from the person.' : 'Write which approval it waits for.');
                rq_set($db, $t, $to, $note !== '' ? $first : []); rq_log($db, $id, $uid, 'move', $s, $to, $note, false, $files); break;
            case 'assign':
                $p = (int)($in['assignee'] ?? 0); $pc = rq_ctx_of($db, $p);
                if (!$pc || !rq_can_work($pc, ['assignee_id' => $p] + $t) || !(isset($pc['teams'][(int)$t['team_id']]) || $pc['admin'])) throw new RuntimeException('Pick someone of the team who may work on this request.');
                $to = in_array($s, ['new', 'acknowledged', 'review', 'reopened'], true) ? 'assigned' : $s; rq_set($db, $t, $to, ['assignee_id' => $p]);
                $n = $db->prepare('SELECT name FROM users WHERE id = ?'); $n->execute([$p]); rq_log($db, $id, $uid, 'assign', $s, $to, 'Given to ' . $n->fetchColumn(), true); break;
            case 'transfer':
                $tm = rq_teams($db)[(int)($in['team'] ?? 0)] ?? null; if (!$tm || (int)$tm['id'] === (int)$t['team_id']) throw new RuntimeException('Pick the other team.');
                if ($t['referred']) throw new RuntimeException('A request referred to HR stays with HR.');
                $need('Say why it goes to another team.');
                rq_set($db, $t, $to = $s === 'assigned' ? 'review' : $s, ['team_id' => (int)$tm['id'], 'assignee_id' => null]); rq_log($db, $id, $uid, 'transfer', $s, $to, 'Passed to ' . $tm['name']); rq_log($db, $id, $uid, 'note', $to, $to, $note, true); break;
            case 'priority':
                $p = (string)($in['priority'] ?? ''); if (!isset(RQ_PRIORITY[$p]) || $p === $t['priority']) throw new RuntimeException('Pick another priority.');
                rq_set($db, $t, $s, ['priority' => $p]); rq_log($db, $id, $uid, 'priority', $s, $s, RQ_PRIORITY[$t['priority']] . ' → ' . RQ_PRIORITY[$p], true); break;
            case 'note': case 'reply':
                if ($note === '' && !$files) throw new RuntimeException('Write something first.');
                if ($a === 'reply' && $first) rq_set($db, $t, $s, $first);
                rq_log($db, $id, $uid, $a, $s, $s, $note, $a === 'note', $files); break;
            case 'solve':
                $need('Write the answer.', 5);
                rq_set($db, $t, 'solution_provided', $first + ['solution' => $note, 'solved_at' => $now, 'assignee_id' => $t['assignee_id'] ?: $uid]); rq_log($db, $id, $uid, 'solve', $s, 'solution_provided', $note, false, $files);
                if (($k = (int)($in['kb'] ?? 0)) > 0) $db->prepare('UPDATE rq_solution SET uses = uses + 1 WHERE id = ? AND off_at IS NULL')->execute([$k]);
                if (!empty($in['kb_save'])) $kb = rq_solution_add($db, $uid, (int)$t['category_id'], (string)($in['kb_title'] ?? '') ?: (string)$t['topic'], $note); break;
            case 'reject':
                $need('Give the reason — the person sees it.', 5);
                rq_set($db, $t, 'rejected', $first + ['closed_at' => $now, 'closed_how' => 'rejected']); rq_log($db, $id, $uid, 'reject', $s, 'rejected', $note, false, $files); break;
            case 'refer':
                if (!$c['admin']) throw new RuntimeException('Only the HR desk refers a request.');
                if ($t['referred']) throw new RuntimeException('Already referred to HR.');
                $need('Say why it needs a confidential review.', 5);
                $hr = (int)$db->query('SELECT id FROM rq_team WHERE is_hr = 1 AND active = 1 ORDER BY id LIMIT 1')->fetchColumn(); $to = $open ? 'review' : $s;
                rq_set($db, $t, $to, ['referred' => 1, 'confidential' => 1, 'team_id' => $hr ?: (int)$t['team_id'], 'assignee_id' => $uid]); rq_log($db, $id, $uid, 'refer', $s, $to, 'HR looks at this confidentially.'); rq_log($db, $id, $uid, 'note', $to, $to, $note, true); break;
            default: throw new RuntimeException('Unknown action.');
        }
        return [$t, $kb];
    });
    $t = rq_get($db, $id); audit($uid, 'rq_' . $a, $t['ref'] . ($old['status'] !== $t['status'] ? " {$old['status']}→{$t['status']}" : '') . ($kb ? " solution #$kb" : ''));
    if ($a === 'assign') rq_tell_team($db, $t, [(int)$t['assignee_id']], 'A request was given to you', $uid);
    if ($a === 'transfer' && !rq_tell_team($db, $t, rq_team_ids($db, (int)$t['team_id'], (bool)$t['confidential']), 'A request came to your team', $uid)) rq_tell_team($db, $t, rq_desk_ids($db), 'A request nobody in its team can take', $uid);
    $say = ['reply' => 'A reply on your request', 'solve' => 'Your request is answered', 'reject' => 'Your request was not accepted', 'refer' => 'HR is looking at your request'][$a] ?? ($a === 'move' && $t['status'] === 'waiting_info' ? 'We need something from you' : ($a === 'move' && $note !== '' ? 'News on your request' : null));
    if ($say) rq_tell_person($db, $t, $say, $uid);
}

/** One's own requests, open first. */
function rq_mine(PDO $db, array $c): array {
    $s = $db->prepare(RQ_SELECT . ' WHERE t.for_user = ? OR t.raised_by = ? OR (e.code IS NOT NULL AND e.code = ?) ORDER BY t.id DESC LIMIT 300'); $s->execute([$c['uid'], $c['uid'], $c['code']]);
    $l = array_values(array_filter($s->fetchAll(), fn($t) => rq_is_mine($c, $t)));
    usort($l, fn($a, $b) => (rq_bucket($a['status']) === 'closed') <=> (rq_bucket($b['status']) === 'closed'));
    return $l;
}
/** The desk list this login may work on. $f: s (open | closed | all | a status), team, mine, free, late, q. */
function rq_list(PDO $db, array $c, array $f, ?string $now = null): array {
    if (!rq_is_handler($c)) return [];
    $now ??= date('Y-m-d H:i:s'); $s = (string)($f['s'] ?? 'open'); $w = []; $p = [];
    if (!$c['admin']) { $w[] = 't.team_id IN (' . implode(',', array_map('intval', array_keys($c['teams']))) . ')'; }
    $in = isset(RQ_STATUS[$s]) ? [$s] : ($s === 'closed' ? ['closed', 'rejected', 'cancelled'] : ($s === 'all' ? [] : [...RQ_OPEN, 'solution_provided']));
    if ($in) { $w[] = 't.status IN (' . implode(',', array_fill(0, count($in), '?')) . ')'; $p = $in; }
    if ($x = (int)($f['team'] ?? 0)) $w[] = 't.team_id = ' . $x;
    if (!empty($f['mine'])) $w[] = 't.assignee_id = ' . $c['uid'];
    if (!empty($f['free'])) $w[] = 't.assignee_id IS NULL';
    if (($q = trim((string)($f['q'] ?? ''))) !== '') { $w[] = '(t.ref LIKE ? OR t.subject LIKE ? OR e.name LIKE ? OR e.code LIKE ? OR fu.name LIKE ?)'; $l = '%' . addcslashes($q, '%_\\') . '%'; array_push($p, $l, $l, $l, $l, $l); }
    $st = $db->prepare(RQ_SELECT . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY t.solved_at IS NOT NULL, t.solve_due, t.id DESC LIMIT 3000'); $st->execute($p);
    $o = array_values(array_filter($st->fetchAll(), fn($t) => rq_can_work($c, $t)));
    foreach ($o as &$t) $t['flag'] = rq_flag($t, $now);
    unset($t);
    return !empty($f['late']) ? array_values(array_filter($o, fn($t) => $t['flag'] === 'over')) : $o;
}
/** For the home page: [given to me or free in my teams and moving, needs my reply or confirmation]. */
function rq_waiting(PDO $db, array $u): array {
    $c = rq_ctx($db, $u); $l = $c['teams'] || $c['admin'] ? rq_list($db, $c, ['s' => 'open']) : [];
    $desk = count(array_filter($l, fn($t) => in_array($t['status'], RQ_OPEN, true) && !in_array($t['status'], RQ_PAUSED, true) && ((int)$t['assignee_id'] === $c['uid'] || (!$t['assignee_id'] && isset($c['teams'][(int)$t['team_id']])) || ($c['admin'] && $t['flag'] === 'over'))));
    return ['desk' => $desk, 'mine' => count(array_filter(rq_mine($db, $c), fn($t) => in_array(rq_bucket($t['status']), ['input', 'confirm'], true)))];
}

// ---------- solutions, links ----------

function rq_solution_add(PDO $db, int $uid, int $cat, string $title, string $body): int {
    $title = rq_text($title, 160); if (mb_strlen($title) < 4) throw new RuntimeException('Give the saved answer a short title.');
    if (mb_strlen($body) < 5) throw new RuntimeException('Write the answer.');
    $db->prepare('INSERT INTO rq_solution (category_id, title, body, created_by, created_at) VALUES (?,?,?,?,?)')->execute([$cat ?: null, $title, rq_body($body), $uid, date('Y-m-d H:i:s')]);
    return (int)$db->lastInsertId();
}
/** Saved answers with these words, the same category first. */
function rq_solutions(PDO $db, string $q, int $cat = 0, int $max = 100, bool $any = false): array {
    $w = []; $p = []; $words = array_slice(array_filter(preg_split('/[^\p{L}\p{M}\p{N}]+/u', $q) ?: [], fn($x) => mb_strlen($x) >= ($any ? 4 : 2)), 0, 6);
    foreach ($words as $x) { $w[] = '(k.title LIKE ? OR k.body LIKE ?)'; $l = '%' . addcslashes($x, '%_\\') . '%'; array_push($p, $l, $l); }
    if ($any) $w[] = 'k.category_id = ' . $cat;
    $s = $db->prepare('SELECT k.*, c.name AS category FROM rq_solution k LEFT JOIN rq_category c ON c.id = k.category_id WHERE k.off_at IS NULL' . ($w ? ' AND (' . implode($any ? ' OR ' : ' AND ', $w) . ')' : '') . ' ORDER BY k.category_id <=> ' . $cat . ' DESC, k.uses DESC, k.id DESC LIMIT ' . $max);
    $s->execute($p); return $s->fetchAll();
}
function rq_solution_off(PDO $db, array $c, int $id, string $why): void {
    if (!rq_can_report($c)) throw new RuntimeException('Only the HR desk or a team lead takes a saved answer off.');
    if (mb_strlen(rq_text($why, 300)) < 3) throw new RuntimeException('Say why.');
    $db->prepare('UPDATE rq_solution SET off_by = ?, off_at = ?, off_reason = ? WHERE id = ? AND off_at IS NULL')->execute([$c['uid'], date('Y-m-d H:i:s'), rq_text($why, 300), $id]); audit($c['uid'], 'rq_solution_off', '#' . $id);
}
function rq_link(PDO $db, array $c, int $id, string $ref, string $kind): void {
    $t = rq_get($db, $id); $s = $db->prepare('SELECT id FROM rq_ticket WHERE ref = ?'); $s->execute([strtoupper(trim($ref))]); $o = ($x = (int)$s->fetchColumn()) ? rq_get($db, $x) : null;
    if (!$t || !rq_can_work($c, $t)) throw new RuntimeException('Request not found.');
    if (!$o || !rq_can_work($c, $o) || $x === $id) throw new RuntimeException('No other request with that number that you can open.');
    $db->prepare('INSERT INTO rq_link (a_id, b_id, kind, by_user, at) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE kind = VALUES(kind)')->execute([min($id, $x), max($id, $x), isset(RQ_LINKS[$kind]) ? $kind : 'related', $c['uid'], date('Y-m-d H:i:s')]);
    rq_log($db, $id, $c['uid'], 'link', $t['status'], $t['status'], 'Linked to ' . $o['ref'], true); audit($c['uid'], 'rq_link', $t['ref'] . ' ' . $o['ref']);
}
function rq_links(PDO $db, array $c, int $id): array {
    $s = $db->prepare('SELECT IF(a_id = ?, b_id, a_id) AS o, kind FROM rq_link WHERE a_id = ? OR b_id = ?'); $s->execute([$id, $id, $id]); $l = [];
    foreach ($s->fetchAll() as $r) if (($t = rq_get($db, (int)$r['o'])) && rq_can_work($c, $t)) $l[] = ['kind' => $r['kind']] + $t;
    return $l;
}

// ---------- reports ----------

/** Requests raised in the period that this login may count: the HR desk its branches, a lead their own teams. */
function rq_report_rows(PDO $db, array $c, string $from, string $to): array {
    if (!rq_can_report($c)) return [];
    $s = $db->prepare(RQ_SELECT . ' WHERE t.created_at BETWEEN ? AND ? ORDER BY t.id LIMIT 20000'); $s->execute(["$from 00:00:00", "$to 23:59:59"]);
    return array_values(array_filter($s->fetchAll(), fn($t) => ($c['admin'] || !empty($c['teams'][(int)$t['team_id']])) && rq_can_work($c, $t)));
}

// ---------- settings: teams and categories ----------

function rq_team_save(PDO $db, array $c, int $id, array $in): void {
    if (!$c['admin']) throw new RuntimeException('Only the HR desk changes teams.');
    $n = rq_text($in['name'] ?? '', 80); if (mb_strlen($n) < 2) throw new RuntimeException('Name the team.');
    $s = $db->prepare('SELECT id FROM rq_team WHERE name = ? AND id <> ?'); $s->execute([$n, $id]); if ($s->fetchColumn()) throw new RuntimeException('There is already a team with that name.');
    if (!$id) { $db->prepare('INSERT INTO rq_team (name) VALUES (?)')->execute([$n]); $id = (int)$db->lastInsertId(); }
    else {
        $on = !empty($in['active']) ? 1 : 0;
        if (!$on) {
            $q = $db->prepare('SELECT (SELECT COUNT(*) FROM rq_category WHERE team_id = ? AND active = 1) + (SELECT COUNT(*) FROM rq_ticket WHERE team_id = ? AND status IN (\'' . implode("','", RQ_OPEN) . '\')) + (SELECT is_hr FROM rq_team WHERE id = ?)'); $q->execute([$id, $id, $id]);
            if ((int)$q->fetchColumn() > 0) throw new RuntimeException('Move its categories and open requests to another team first. The HR team always stays.');
        }
        $db->prepare('UPDATE rq_team SET name = ?, active = ? WHERE id = ?')->execute([$n, $on, $id]);
    }
    audit($c['uid'], 'rq_team', "#$id");
}
/** Put a login in a team, change lead, or take it out. Nobody adds themselves to a team that handles salary. */
function rq_member_save(PDO $db, array $c, int $team, int $uid, bool $lead, bool $on): void {
    if (!$c['admin']) throw new RuntimeException('Only the HR desk changes teams.');
    $x = rq_ctx_of($db, $uid); if (!isset(rq_teams($db)[$team]) || ($on && !$x)) throw new RuntimeException('Pick the team and an active login.');
    $db->prepare('INSERT INTO rq_member (team_id, user_id, is_lead, active) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE is_lead = VALUES(is_lead), active = VALUES(active)')->execute([$team, $uid, $lead ? 1 : 0, $on ? 1 : 0]);
    audit($c['uid'], 'rq_member', "team #$team login #$uid " . ($on ? ($lead ? 'lead' : 'member') : 'out'));
}
function rq_category_save(PDO $db, array $c, int $id, array $in): void {
    if (!$c['admin']) throw new RuntimeException('Only the HR desk changes categories.');
    $n = rq_text($in['name'] ?? '', 80); if (mb_strlen($n) < 2) throw new RuntimeException('Name it.');
    $old = null; if ($id) { $s = $db->prepare('SELECT * FROM rq_category WHERE id = ?'); $s->execute([$id]); $old = $s->fetch() ?: throw new RuntimeException('Not found.'); }
    $parent = $old ? $old['parent_id'] : ((int)($in['parent'] ?? 0) ?: null); $on = !$old || !empty($in['active']) ? 1 : 0; $sort = max(0, min(999, (int)($in['sort'] ?? 0)));
    if ($parent === null) {
        $team = (int)($in['team'] ?? 0); if (!isset(rq_teams($db)[$team])) throw new RuntimeException('Pick the team that handles it.');
        $pay = !empty($in['pay_only']) ? 1 : 0;
        if ($old && $old['pay_only'] && !$pay && !$c['pay']) throw new RuntimeException('Only someone who may see salaries opens a salary category to others.');
        $v = [$n, $team, $pay, !empty($in['always_conf']) ? 1 : 0, '', $sort, $on];
    } else {
        $g = (string)($in['go'] ?? ''); $v = [$n, null, 0, 0, isset(module_catalog()[$g]) ? $g : '', $sort, $on];
        $s = $db->prepare('SELECT id FROM rq_category WHERE id = ? AND parent_id IS NULL'); $s->execute([(int)$parent]); if (!$s->fetchColumn()) throw new RuntimeException('Pick the category.');
    }
    if ($old) $db->prepare('UPDATE rq_category SET name = ?, team_id = ?, pay_only = ?, always_conf = ?, go_module = ?, sort = ?, active = ? WHERE id = ?')->execute([...$v, $id]);
    else { $db->prepare('INSERT INTO rq_category (name, team_id, pay_only, always_conf, go_module, sort, active, parent_id) VALUES (?,?,?,?,?,?,?,?)')->execute([...$v, $parent]); $id = (int)$db->lastInsertId(); }
    audit($c['uid'], 'rq_category', "#$id" . ($on ? '' : ' off'));
}

// ---------- the job ----------

/** Reminders, late steps, and closing answers nobody replied to. Each step once per round. Office hours only. Returns [notices, closed]. */
function rq_tick(PDO $db, ?string $now = null): array {
    $now ??= date('Y-m-d H:i:s'); $S = rq_settings(); $n = 0; $closed = 0; $hm = substr($now, 11, 5);
    if ($hm < $S['day_start'] || $hm >= $S['day_end']) return [0, 0];
    $mark = $db->prepare('INSERT IGNORE INTO rq_mark (ticket_id, step, round, at) VALUES (?,?,?,?)'); $first = function (array $t, string $s) use ($mark, $now): bool { $mark->execute([(int)$t['id'], $s, (int)$t['reopen_n'], $now]); return $mark->rowCount() === 1; };
    $q = $db->prepare(RQ_SELECT . ' WHERE t.status IN (' . implode(',', array_fill(0, count(RQ_OPEN), '?')) . ') AND t.answer_due IS NOT NULL ORDER BY t.id LIMIT 5000'); $q->execute(RQ_OPEN);
    foreach ($q->fetchAll() as $t) {
        $off = rq_off($db, $t['branch_id'] !== null ? (int)$t['branch_id'] : null, (string)$t['created_at']); if ($off(substr($now, 0, 10))) continue;
        $new = array_values(array_filter(rq_steps($t, $now, $off, $S), fn($s) => $first($t, $s))); if (!$new) continue;
        $team = $t['assignee_id'] ? [(int)$t['assignee_id']] : rq_team_ids($db, (int)$t['team_id'], (bool)$t['confidential']); $lead = rq_team_ids($db, (int)$t['team_id'], true);
        $s = end($new);   // several at once (after a pause of the job): one notice, for the furthest step
        if ($s === 'answer') $n += rq_tell_team($db, $t, $team, 'First answer is late');
        elseif ($s === 'soon') $n += rq_tell_team($db, $t, $team, 'Due soon');
        elseif ($s === 'over') $n += rq_tell_team($db, $t, [...$team, ...$lead], 'Late');
        else {
            $n += rq_tell_team($db, $t, [...$team, ...$lead, ...rq_desk_ids($db)], $s === 'desk' ? 'A working day late' : 'Two working days late');
            if ($s === 'top' && $S['top_roles']) foreach (rq_role_ids($db, $S['top_roles']) as $id) { module_notify($db, $id, 'requests', 'A request is two working days late', $t['ref'] . ' · ' . $t['team'] . ' · ' . RQ_PRIORITY[$t['priority']], 'index.php'); $n++; }
        }
        rq_log($db, (int)$t['id'], null, 'late', $t['status'], $t['status'], ['answer' => 'First answer is late', 'soon' => 'Due soon', 'over' => 'Late: leads told', 'desk' => 'A working day late: HR desk told', 'top' => 'Two working days late: management told'][$s], true);
    }
    foreach ($db->query(RQ_SELECT . " WHERE t.status = 'solution_provided' ORDER BY t.id LIMIT 5000")->fetchAll() as $t) {
        $off = rq_off($db, $t['branch_id'] !== null ? (int)$t['branch_id'] : null, (string)$t['created_at']); if ($off(substr($now, 0, 10))) continue;
        $days = intdiv(rq_minutes((string)$t['solved_at'], $now, $off, $S['day_start'], $S['day_end']), rq_day_minutes($S));
        if ($days >= $S['close_days']) {
            $ok = rq_tx($db, function () use ($db, $t, $now): bool {
                $x = rq_get($db, (int)$t['id'], true); if ($x['status'] !== 'solution_provided') return false;
                rq_set($db, $x, 'closed', ['closed_at' => $now, 'closed_how' => 'silent']); rq_log($db, (int)$x['id'], null, 'close', 'solution_provided', 'closed', 'Closed: no reply to the answer.'); return true;
            });
            if ($ok) { $closed++; audit(null, 'rq_auto_close', $t['ref']); rq_tell_person($db, $t, 'Your request was closed'); }
        } elseif ($days >= 1 && $first($t, 'ask' . $days)) { rq_tell_person($db, $t, 'Is your request solved?'); $n++; }
    }
    return [$n, $closed];
}
