<?php
/**
 * Interviews, deeper — ported from the reference build as rules (interview panel, rounds, evaluation, calendar).
 *  - Hiring tracks (setting `tracks`): each has ordered rounds and the points an interviewer scores 1–5. An interview
 *    carries its track and the round's name; "Round n of m" is worked out from the track.
 *  - Evaluation per interviewer per interview: every point 1–5, an overall rating, a verdict, strengths, concerns,
 *    comments. The interviewer gives their own (only for an interview they sit on); the pipeline's HR roles may enter one
 *    for an interviewer they pick (shown as "entered by"). Opens `eval_open_min` before the start; never when cancelled.
 *  - Calendar: My interviews shows only the interviews the login sits on (month view + list, Google Calendar link,
 *    .ics); HR may look at one interviewer or everyone. Never the candidate's contacts, CV or pay on that page.
 *  - Moving / cancelling an interview, or a change of panel, tells the panel (notice + email when Email is on).
 *  - Tasks (when the Tasks module is on): each panel member gets "Interview: …" (due at the start) and "Evaluate
 *    interview: …" (due at the end) as their own tasks; they move with the interview, go when the person leaves the panel
 *    or the interview is cancelled, and close when the person's evaluation is saved.
 *  - "CV shared with another agency": agency (setting `agencies`, or typed), date, note; a wrong line is switched off with
 *    a reason, never deleted.
 */
declare(strict_types=1);

const RIV_PANEL_MAX = 8;
const RIV_AGENCY_MAX = 60;
/** Neutral starting tracks; the organisation writes its own on Settings. */
const RIV_TRACKS_DEFAULT = [
    ['key' => 'general', 'label' => 'General', 'rounds' => ['HR screening', 'Functional round', 'Final round'],
     'points' => ['Role knowledge & skills', 'Communication', 'Problem solving', 'Attitude & culture fit']],
    ['key' => 'sales', 'label' => 'Sales', 'rounds' => ['HR screening', 'Product & technical round', 'Customer case / role-play', 'Final round'],
     'points' => ['Product & technical knowledge', 'Understanding customer needs', 'Communication & presentation', 'Negotiation & closing', 'Ownership & follow-up']],
    ['key' => 'marketing', 'label' => 'Marketing', 'rounds' => ['HR screening', 'Portfolio & task review', 'Marketing head round', 'Final round'],
     'points' => ['Market understanding', 'Digital & content skills', 'Lead generation & campaign planning', 'Data, ROI & reporting', 'Creativity & communication']],
    ['key' => 'accounts', 'label' => 'Accounts', 'rounds' => ['HR screening', 'Practical test', 'Accounts head round', 'Final round'],
     'points' => ['Accounting & bookkeeping', 'Tax & statutory compliance', 'Accuracy & attention to detail', 'Spreadsheets & reporting', 'Integrity & ownership']],
];

/* ---------------- pure ---------------- */

function riv_line($s, int $max): string { return mb_substr(trim((string)preg_replace('/\s+/u', ' ', strip_tags((string)$s))), 0, $max); }

/** Tracks from settings, keyed: key => [label, rounds, points]. Pure. */
function riv_tracks(array $set): array {
    $o = [];
    foreach ((array)($set['tracks'] ?? RIV_TRACKS_DEFAULT) as $t) if (!empty($t['key'])) $o[(string)$t['key']] = $t;
    return $o ?: array_column(RIV_TRACKS_DEFAULT, null, 'key');
}

/**
 * Settings text → tracks. One line per track: "Label | round; round … | point; point …". Pure. Returns [tracks, errors].
 * Keys come from the label (letters and digits), unique.
 */
function riv_tracks_parse(string $text): array {
    $o = []; $e = []; $keys = [];
    foreach (preg_split('/\R/u', $text) as $n => $raw) {
        if (trim($raw) === '') continue;
        $p = array_map('trim', explode('|', $raw));
        $label = riv_line($p[0] ?? '', 40);
        $split = fn($s) => array_values(array_filter(array_map(fn($x) => riv_line($x, 80), explode(';', (string)$s)), fn($x) => $x !== ''));
        $rounds = array_slice($split($p[1] ?? ''), 0, 8); $points = array_slice($split($p[2] ?? ''), 0, 10);
        if ($label === '') { $e[] = 'Line ' . ($n + 1) . ': give the track a name.'; continue; }
        if (!$points) { $e[] = "$label: list at least one point to score (after the second |)."; continue; }
        $k = substr(strtolower(preg_replace('/[^A-Za-z0-9]/', '', $label)), 0, 20) ?: 'track';
        $base = $k; $i = 2; while (isset($keys[$k])) $k = substr($base, 0, 18) . $i++;
        $keys[$k] = true;
        $o[] = ['key' => $k, 'label' => $label, 'rounds' => $rounds, 'points' => $points];
        if (count($o) >= 20) break;
    }
    if (!$o && !$e) $e[] = 'Keep at least one hiring track.';
    return [$o, $e];
}

/** Tracks → settings text. Pure. */
function riv_tracks_text(array $tracks): string {
    return implode("\n", array_map(fn($t) => $t['label'] . ' | ' . implode('; ', $t['rounds']) . ' | ' . implode('; ', $t['points']), $tracks));
}

/** Agencies text (one per line) → list. Pure. */
function riv_agencies_parse(string $text): array {
    $o = [];
    foreach (preg_split('/\R/u', $text) as $l) { $l = riv_line($l, RIV_AGENCY_MAX); if ($l !== '' && !in_array($l, $o, true)) $o[] = $l; }
    return array_slice($o, 0, 30);
}

/** [track, round name] from the form: a known track, a round of it, or the typed one. Pure. */
function riv_round_pick(array $in, array $tracks): array {
    if (isset($in['round_sel']) && str_contains((string)$in['round_sel'], '::')) [$in['track'], $in['round_pick']] = explode('::', (string)$in['round_sel'], 2);
    $t = (string)($in['track'] ?? '');
    if (!isset($tracks[$t])) $t = (string)array_key_first($tracks);
    $pick = (string)($in['round_pick'] ?? '');
    if ($pick !== '' && $pick !== '_other' && in_array($pick, $tracks[$t]['rounds'], true)) return [$t, $pick];
    return [$t, riv_line($in['round_name'] ?? '', 80)];
}

/** "Round n of m" for a round of a track ('' when not one of its rounds). Pure. */
function riv_round_no(array $tracks, string $track, string $round): string {
    $r = $tracks[$track]['rounds'] ?? [];
    $i = array_search($round, $r, true);
    return $i === false ? '' : 'Round ' . ($i + 1) . ' of ' . count($r);
}

/** The points scored for a track (the first track's when unknown). Pure. */
function riv_points(array $tracks, string $track): array {
    return ($tracks[$track] ?? reset($tracks))['points'] ?? [];
}

/** Picked panel: real logins, unique, in order, at most RIV_PANEL_MAX. Pure. */
function riv_panel_clean($ids, array $people): array {
    $o = [];
    foreach ((array)$ids as $v) { $n = (int)$v; if ($n > 0 && isset($people[$n]) && !in_array($n, $o, true)) $o[] = $n; if (count($o) >= RIV_PANEL_MAX) break; }
    return $o;
}

/** [added, taken off]. Pure. */
function riv_panel_diff(array $old, array $new): array { return [array_values(array_diff($new, $old)), array_values(array_diff($old, $new))]; }

/** Panel ids from the stored CSV. Pure. */
function riv_panel_ids(string $csv): array { return array_values(array_unique(array_filter(array_map('intval', explode(',', $csv))))); }

/** Clean an evaluation. Pure. Returns [values, errors]. */
function riv_eval_clean(array $in, array $points): array {
    $e = []; $sc = [];
    foreach ($points as $i => $c) {
        $v = (int)($in['score'][$i] ?? 0);
        if ($v < 1 || $v > 5) { $e[] = 'Score every point (1 to 5).'; break; }
        $sc[$c] = $v;
    }
    $r = (int)($in['rating'] ?? 0);
    if ($r < 1 || $r > 5) $e[] = 'Give an overall rating (1 to 5).';
    $vd = (string)($in['verdict'] ?? '');
    if (!isset(RC_VERDICTS[$vd])) $e[] = 'Choose a recommendation.';
    $t = fn($s, $m) => mb_substr(trim(strip_tags((string)$s)), 0, $m);
    return [['scores' => $sc, 'rating' => $r, 'verdict' => $vd, 'strengths' => $t($in['strengths'] ?? '', 500),
             'concerns' => $t($in['concerns'] ?? '', 500), 'comments' => $t($in['comments'] ?? '', 3000)], $e];
}

/** The organisation's time zone (interview times are typed in it). */
function riv_tz(): string { try { $z = (string)(org('timezone') ?: 'UTC'); new DateTimeZone($z); return $z; } catch (Throwable $e) { return 'UTC'; } }

/** 'Y-m-d H:i:s' (or another format) now, in the organisation's time zone. */
function riv_now(string $fmt = 'Y-m-d H:i:s', ?string $tz = null): string { return (new DateTimeImmutable('now', new DateTimeZone($tz ?? riv_tz())))->format($fmt); }

/** May an evaluation be given now? $now = a unix time; the interview time is read in $tz. Pure. */
function riv_eval_open(array $iv, int $openMin, ?int $now = null, string $tz = 'UTC'): bool {
    $at = (new DateTimeImmutable((string)$iv['at'], new DateTimeZone($tz)))->getTimestamp();
    return ($iv['status'] ?? '') !== 'cancelled' && $at - $openMin * 60 <= ($now ?? time());
}

/** "2 of 3 evaluated · Take forward 1 · Hold 1 · avg 3.5/5". Pure. */
function riv_summary(array $evals, int $panel): string {
    if (!$evals) return $panel ? '0 of ' . $panel . ' evaluated' : '';
    $n = []; $sum = 0;
    foreach ($evals as $x) { $n[$x['verdict']] = ($n[$x['verdict']] ?? 0) + 1; $sum += (int)$x['rating']; }
    $p = [count($evals) . ' of ' . max($panel, count($evals)) . ' evaluated'];
    foreach (RC_VERDICTS as $k => $l) if (!empty($n[$k])) $p[] = "$l {$n[$k]}";
    $p[] = 'avg ' . rtrim(rtrim(number_format($sum / count($evals), 1), '0'), '.') . '/5';
    return implode(' · ', $p);
}

/** Start / end in UTC (Ymd\THis\Z). Pure. */
function riv_utc(string $at, int $mins, string $tz): array {
    $s = new DateTimeImmutable($at, new DateTimeZone($tz ?: 'UTC'));
    $e = $s->modify('+' . max(1, $mins) . ' minutes'); $u = new DateTimeZone('UTC');
    return [$s->setTimezone($u)->format('Ymd\THis\Z'), $e->setTimezone($u)->format('Ymd\THis\Z')];
}

/** Calendar title + details: names, position, round, how / where — never contacts or pay. Pure. */
function riv_event_text(array $r, array $tracks = []): array {
    $round = (string)($r['round_name'] ?? '') !== '' ? (string)$r['round_name'] : 'Round ' . (int)($r['round'] ?? 1);
    $d = [];
    if ((string)($r['req_title'] ?? '') !== '') $d[] = 'Position: ' . $r['req_title'];
    if (isset($tracks[$r['track'] ?? ''])) $d[] = 'Track: ' . $tracks[$r['track']]['label'];
    $d[] = 'Round: ' . $round;
    $d[] = 'How: ' . (RC_MODES[$r['mode'] ?? ''] ?? 'Interview') . ((string)($r['place'] ?? '') !== '' ? ' · ' . $r['place'] : '');
    if ((string)($r['panel_names'] ?? '') !== '') $d[] = 'Panel: ' . $r['panel_names'];
    return ['Interview · ' . (string)$r['name'] . ' · ' . $round, implode("\n", $d)];
}

/** Google Calendar "add event" link. Pure. */
function riv_gcal_url(array $r, string $tz, array $tracks = []): string {
    [$s, $e] = riv_utc((string)$r['at'], (int)($r['mins'] ?? 45), $tz);
    [$t, $d] = riv_event_text($r, $tracks);
    $q = ['action' => 'TEMPLATE', 'text' => $t, 'dates' => "$s/$e", 'details' => $d];
    if ((string)($r['place'] ?? '') !== '') $q['location'] = (string)$r['place'];
    return 'https://calendar.google.com/calendar/render?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986);
}

function riv_ics_text(string $s): string { return str_replace(["\\", ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\;', '\\,', '\\n', '\\n', ''], $s); }
function riv_ics_fold(string $line): string {
    if (strlen($line) <= 74) return $line;
    $out = ''; $cur = '';
    foreach (preg_split('//u', $line, -1, PREG_SPLIT_NO_EMPTY) as $ch) { if (strlen($cur) + strlen($ch) > 74) { $out .= $cur . "\r\n "; $cur = ''; } $cur .= $ch; }
    return $out . $cur;
}

/** .ics with one event per interview (cancelled ones as CANCELLED). Pure. */
function riv_ics(array $rows, string $host, string $tz, array $tracks = [], ?int $now = null): string {
    $L = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//WorkNest HR//Interviews//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH'];
    $stamp = gmdate('Ymd\THis\Z', $now ?? time());
    foreach ($rows as $r) {
        [$s, $e] = riv_utc((string)$r['at'], (int)($r['mins'] ?? 45), $tz);
        [$t, $d] = riv_event_text($r, $tracks);
        array_push($L, 'BEGIN:VEVENT', 'UID:iv-' . (int)$r['id'] . '@' . (preg_replace('/[^A-Za-z0-9.\-]/', '', $host) ?: 'worknest'), 'DTSTAMP:' . $stamp,
            'DTSTART:' . $s, 'DTEND:' . $e, 'SUMMARY:' . riv_ics_text($t), 'DESCRIPTION:' . riv_ics_text($d));
        if ((string)($r['place'] ?? '') !== '') $L[] = 'LOCATION:' . riv_ics_text((string)$r['place']);
        $L[] = 'STATUS:' . (($r['status'] ?? '') === 'cancelled' ? 'CANCELLED' : 'CONFIRMED');
        $L[] = 'END:VEVENT';
    }
    $L[] = 'END:VCALENDAR';
    return implode("\r\n", array_map('riv_ics_fold', $L)) . "\r\n";
}

/** Weeks (Monday first) of a month: [[Y-m-d|null × 7], …]. Pure. */
function riv_month_grid(int $y, int $m): array {
    $f = new DateTimeImmutable(sprintf('%04d-%02d-01', $y, $m));
    $cells = array_fill(0, (int)$f->format('N') - 1, null);
    for ($d = 1; $d <= (int)$f->format('t'); $d++) $cells[] = sprintf('%04d-%02d-%02d', $y, $m, $d);
    while (count($cells) % 7) $cells[] = null;
    return array_chunk($cells, 7);
}

/** 'YYYY-MM' from the address, else this month. Pure. */
function riv_month(string $s, ?int $now = null): array {
    if (preg_match('/^(\d{4})-(\d{2})$/', $s, $m) && (int)$m[2] >= 1 && (int)$m[2] <= 12 && (int)$m[1] >= 2000 && (int)$m[1] <= 2100) return [(int)$m[1], (int)$m[2]];
    $t = $now ?? time();
    return [(int)date('Y', $t), (int)date('n', $t)];
}

/** Task titles + notes for an interview. Pure. */
function riv_task_text(array $r): array {
    $round = (string)($r['round_name'] ?? '') !== '' ? (string)$r['round_name'] : 'round ' . (int)($r['round'] ?? 1);
    $who = (string)$r['name'] . ' · ' . $round;
    $notes = trim(((string)($r['req_title'] ?? '') !== '' ? 'Position: ' . $r['req_title'] . "\n" : '')
        . 'How: ' . (RC_MODES[$r['mode'] ?? ''] ?? 'Interview') . ((string)($r['place'] ?? '') !== '' ? ' · ' . $r['place'] : '')
        . "\nOpen My interviews to see the details and evaluate.");
    return ['take' => mb_substr('Interview: ' . $who, 0, 200), 'eval' => mb_substr('Evaluate interview: ' . $who, 0, 200), 'notes' => $notes];
}

/** Due [date, time, remind] per task kind. Pure. */
function riv_task_due(array $r): array {
    $s = strtotime((string)$r['at']); $e = $s + 60 * max(1, (int)($r['mins'] ?? 45));
    return ['take' => [date('Y-m-d', $s), date('H:i', $s), '1h'], 'eval' => [date('Y-m-d', $e), date('H:i', $e), 'at']];
}

/** Agency name: one of the list (any case) or the typed one. Pure. */
function riv_agency_pick(string $pick, string $typed, array $list): string {
    foreach ($list as $a) if (strcasecmp($a, trim($pick)) === 0) return $a;
    return riv_line($typed !== '' ? $typed : ($pick === '_other' ? '' : $pick), RIV_AGENCY_MAX);
}

/* ---------------- database ---------------- */

/** Active logins that can sit on a panel: id => name (never preview logins). */
function riv_people(PDO $db): array {
    $o = [];
    foreach ($db->query('SELECT id, name, username FROM users WHERE active = 1 ORDER BY name, id')->fetchAll() as $r)
        if (!str_starts_with((string)$r['username'], 'preview.')) $o[(int)$r['id']] = trim((string)$r['name']) !== '' ? (string)$r['name'] : (string)$r['username'];
    return $o;
}

/** One interview with what a panel member may see (name, position — never contacts, CV or pay). */
function riv_row(PDO $db, int $id): ?array {
    $s = $db->prepare("SELECT i.*, c.name, c.id AS candidate_id, COALESCE(r.title, '') AS req_title FROM rc_interview i JOIN rc_application a ON a.id = i.application_id
        JOIN rc_candidate c ON c.id = a.candidate_id LEFT JOIN rc_requisition r ON r.id = a.req_id WHERE i.id = ? AND c.removed_at IS NULL");
    $s->execute([$id]);
    $r = $s->fetch();
    return $r ?: null;
}

/** Interviews between two dates. $who = login id → only those it sits on; null → all (HR only, checked by the page). */
function riv_rows(PDO $db, ?int $who, string $from, string $to, bool $withCancelled = false): array {
    $w = ['i.at >= ?', 'i.at < ?', 'c.removed_at IS NULL']; $p = [$from . ' 00:00:00', date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00'];
    if ($who !== null) { $w[] = 'FIND_IN_SET(?, i.panel)'; $p[] = (string)$who; }
    if (!$withCancelled) $w[] = "i.status <> 'cancelled'";
    $s = $db->prepare("SELECT i.*, c.name, c.id AS candidate_id, COALESCE(r.title, '') AS req_title FROM rc_interview i JOIN rc_application a ON a.id = i.application_id
        JOIN rc_candidate c ON c.id = a.candidate_id LEFT JOIN rc_requisition r ON r.id = a.req_id WHERE " . implode(' AND ', $w) . ' ORDER BY i.at, i.id');
    $s->execute($p);
    return $s->fetchAll();
}

/** Panel names for a row. */
function riv_panel_names(array $row, array $people): string {
    return implode(', ', array_map(fn($p) => $people[$p] ?? '#' . $p, riv_panel_ids((string)$row['panel'])));
}

/** Schedule ($id 0) or change an interview with track, round, length and panel. Tells the panel; syncs the tasks. */
function riv_save(PDO $db, array $u, int $appId, array $in, int $id = 0): int {
    rc_need($u, 'manage');
    $set = rc_settings(); $tracks = riv_tracks($set); $people = riv_people($db);
    [$track, $round] = riv_round_pick($in, $tracks);
    $mins = (int)($in['mins'] ?? $set['iv_mins']); if ($mins < 10 || $mins > 480) throw new InvalidArgumentException('Length: 10 to 480 minutes.');
    $panel = riv_panel_clean($in['panel'] ?? [], $people);
    $before = null; $old = [];
    if ($id > 0) {
        $before = riv_row($db, $id);
        if (!$before || (int)$before['application_id'] !== $appId) throw new RuntimeException('Interview not found.');
        if ($before['status'] === 'cancelled') throw new RuntimeException('A cancelled interview is not changed; schedule a new one.');
        $at = str_replace('T', ' ', (string)($in['at'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $at)) throw new InvalidArgumentException('Pick the date and time.');
        $mode = isset(RC_MODES[$in['mode'] ?? '']) ? (string)$in['mode'] : 'person';
        $place = rc_text($in['place'] ?? '', 300);
        if ($mode === 'video' && $place !== '' && !preg_match('#^https://#i', $place)) throw new InvalidArgumentException('A video link must start with https://');
        $old = riv_panel_ids((string)$before['panel']);
        $db->prepare('UPDATE rc_interview SET at = ?, mode = ?, place = ?, panel = ?, track = ?, round_name = ?, mins = ?, updated_at = NOW() WHERE id = ?')
           ->execute([$at . ':00', $mode, $place, implode(',', $panel), $track, $round, $mins, $id]);
        rc_log($db, 'app', $appId, 'interview_change', (int)$u['id'], 'round ' . (int)$before['round']);
    } else {
        $in['panel'] = $panel;
        $id = rc_interview_add($db, $u, $appId, $in);
        $db->prepare('UPDATE rc_interview SET track = ?, round_name = ?, mins = ? WHERE id = ?')->execute([$track, $round, $mins, $id]);
    }
    $row = riv_row($db, $id);
    if ($row) {
        [$add, $off] = riv_panel_diff($old, $panel);
        $moved = $before && ($before['at'] !== $row['at'] || $before['mode'] !== $row['mode'] || $before['place'] !== $row['place'] || (int)$before['mins'] !== (int)$row['mins']);
        riv_tell($db, $u, $row, $add, 'added');
        if ($moved) riv_tell($db, $u, $row, array_values(array_diff($panel, $add)), 'changed');
        if ($off) riv_tell($db, $u, $row, $off, 'off');
        if ($add || $off) rc_log($db, 'app', $appId, 'interview_panel', (int)$u['id'], count($panel) . ' on the panel');
    }
    audit((int)$u['id'], 'rc_interview_save', 'iv#' . $id . ' panel ' . count($panel));
    riv_tasks_sync($db, $id);
    return $id;
}

/** Status change (rc_interview_status) — a cancel tells the panel and takes the tasks off; done closes "Interview" tasks. */
function riv_status(PDO $db, array $u, int $id, string $to): void {
    $before = riv_row($db, $id);
    rc_interview_status($db, $u, $id, $to);
    $row = riv_row($db, $id);
    if (!$row) return;
    if ($to === 'cancelled' && $before && $before['status'] !== 'cancelled') riv_tell($db, $u, $row, riv_panel_ids((string)$row['panel']), 'cancelled');
    if ($to === 'done' || $to === 'noshow') riv_tasks_close($db, $id, null, $to === 'noshow' ? ['take', 'eval'] : ['take'], (int)$u['id']);
    else riv_tasks_sync($db, $id);
}

/** Tell panel logins (notice, and an email when Email is on). Never throws. */
function riv_tell(PDO $db, array $u, array $row, array $uids, string $what): void {
    $uids = array_values(array_filter(array_map('intval', $uids), fn($x) => $x > 0 && $x !== (int)($u['id'] ?? 0)));
    if (!$uids) return;
    $title = ['added' => 'Interview with you', 'changed' => 'Interview moved', 'cancelled' => 'Interview cancelled', 'off' => 'Interview: you are off the panel'][$what] ?? 'Interview';
    $when = date('D j M Y, H:i', strtotime((string)$row['at']));
    $body = $row['name'] . ' · ' . $when;
    $url = 'modules/recruitment/panel.php?m=' . substr((string)$row['at'], 0, 7) . '#iv' . (int)$row['id'];
    foreach ($uids as $p) {
        try { if (module_on('notify')) { require_once WN_ROOT . '/lib/push.php'; notify_user($db, $p, 'interview', $title, $body, $url); } } catch (Throwable $e) {}
        try {
            if (!module_on('email')) continue;
            if (!function_exists('mail_queue')) require_once WN_ROOT . '/lib/mail.php';
            $s = $db->prepare('SELECT email FROM users WHERE id = ? AND active = 1'); $s->execute([$p]); $to = trim((string)$s->fetchColumn());
            if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) continue;
            [$t, $d] = riv_event_text($row, riv_tracks(rc_settings()));
            $txt = "$title\n\n$t\n$when (" . (int)$row['mins'] . " min)\n$d\n\n"
                 . (in_array($what, ['cancelled', 'off'], true) ? 'Please take it off your calendar.' : 'Add to Google Calendar: ' . riv_gcal_url($row, (string)org('timezone'), riv_tracks(rc_settings())))
                 . "\n\nYour interviews: " . wn_site_url() . '/' . $url;
            mail_queue($db, ['to' => $to, 'subject' => $title . ' · ' . $row['name'], 'text' => $txt], 'notice', 'rc_iv:' . (int)$row['id'], (int)($u['id'] ?? 0) ?: null);
        } catch (Throwable $e) {}
    }
}

/** Make / move / take off each panel member's two tasks. Never throws; nothing when Tasks is off. */
function riv_tasks_sync(PDO $db, int $id): void {
    try {
        if (!module_on('tasks')) return;
        require_once WN_ROOT . '/lib/tasks.php';
        $row = riv_row($db, $id); if (!$row) return;
        $panel = $row['status'] === 'cancelled' ? [] : riv_panel_ids((string)$row['panel']);
        $have = [];
        $s = $db->prepare('SELECT user_id, kind, task_id FROM rc_iv_task WHERE interview_id = ?'); $s->execute([$id]);
        foreach ($s->fetchAll() as $t) $have[(int)$t['user_id']][$t['kind']] = (int)$t['task_id'];
        $done = [];
        $q = $db->prepare('SELECT user_id FROM rc_feedback WHERE interview_id = ?'); $q->execute([$id]);
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $x) $done[(int)$x] = true;
        $txt = riv_task_text($row); $due = riv_task_due($row); $morning = (int)tk_settings()['morning'];
        foreach ($panel as $p) foreach (['take', 'eval'] as $k) {
            [$d, $t, $rem] = $due[$k];
            if (isset($have[$p][$k])) {
                $db->prepare('UPDATE task SET title = ?, notes = ?, due_date = ?, due_time = ?, remind = ?, remind_at = ?, reminded_at = NULL WHERE id = ? AND done_at IS NULL AND removed_at IS NULL')
                   ->execute([$txt[$k], $txt['notes'], $d, $t . ':00', $rem, tk_remind_when($rem, $d, $t . ':00', $morning), $have[$p][$k]]);
                continue;
            }
            if (!empty($done[$p]) || ($k === 'take' && $row['status'] !== 'scheduled')) continue;
            $f = tk_input(['title' => $txt[$k], 'notes' => $txt['notes'], 'prio' => 1, 'due_date' => $d, 'due_time' => $t, 'remind' => $rem, 'label' => 'Interviews'], $morning);
            $cols = $f + ['owner_id' => $p, 'assignee_id' => $p, 'grp' => null, 'peer' => 0];   // the person's own task: their tick closes it
            $db->prepare('INSERT INTO task (' . implode(', ', array_keys($cols)) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')->execute(array_values($cols));
            $tid = (int)$db->lastInsertId();
            tk_log($db, $tid, 0, 'added', $p, 'From an interview');
            tk_notice($db, $p, $tid, $txt[$k]);
            $db->prepare('INSERT IGNORE INTO rc_iv_task (interview_id, user_id, kind, task_id) VALUES (?,?,?,?)')->execute([$id, $p, $k, $tid]);
        }
        foreach ($have as $p => $ks) if (!in_array($p, $panel, true)) foreach ($ks as $tid)
            $db->prepare('UPDATE task SET removed_at = NOW() WHERE id = ? AND done_at IS NULL AND removed_at IS NULL')->execute([$tid]);
    } catch (Throwable $e) {}
}

/** Close open tasks of an interview: one person's or everyone's, given kinds. Never throws. */
function riv_tasks_close(PDO $db, int $id, ?int $uid, array $kinds, int $by): void {
    try {
        if (!module_on('tasks')) return;
        require_once WN_ROOT . '/lib/tasks.php';
        $s = $db->prepare('SELECT task_id FROM rc_iv_task WHERE interview_id = ? AND kind IN (' . implode(',', array_fill(0, count($kinds), '?')) . ')' . ($uid !== null ? ' AND user_id = ?' : ''));
        $s->execute(array_merge([$id], $kinds, $uid !== null ? [$uid] : []));
        $up = $db->prepare("UPDATE task SET done_at = NOW(), done_by = ?, review = '' WHERE id = ? AND done_at IS NULL AND removed_at IS NULL");
        foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $tid) { $up->execute([$by, (int)$tid]); if ($up->rowCount()) tk_log($db, (int)$tid, 0, 'done', $by, 'Closed by the interview'); }
    } catch (Throwable $e) {}
}

/**
 * Save an evaluation. $for = the interviewer: HR (manage) may pick anyone active; anyone else only themselves and only
 * when on the panel. Returns the feedback id.
 */
function riv_eval_save(PDO $db, array $u, int $id, array $in, ?int $for = null): int {
    $row = riv_row($db, $id);
    if (!$row) throw new RuntimeException('Interview not found.');
    $me = (int)$u['id']; $hr = rc_rights($u)['manage'];
    $who = $for && $for > 0 ? $for : $me;
    $panel = riv_panel_ids((string)$row['panel']);
    if ($who !== $me && !$hr) throw new RuntimeException('Only HR enters an evaluation for someone else.');
    if (!$hr && !in_array($me, $panel, true)) throw new RuntimeException('You are not on this interview panel.');
    $people = riv_people($db);
    if (!isset($people[$who])) throw new InvalidArgumentException('Pick the interviewer from the list.');
    $set = rc_settings();
    if (!riv_eval_open($row, (int)$set['eval_open_min'], null, riv_tz())) throw new RuntimeException($row['status'] === 'cancelled' ? 'This interview was cancelled.' : 'The evaluation opens when the interview starts.');
    [$v, $err] = riv_eval_clean($in, riv_points(riv_tracks($set), (string)$row['track']));
    if ($err) throw new InvalidArgumentException(implode(' ', $err));
    $s = $db->prepare('SELECT id FROM rc_feedback WHERE interview_id = ? AND user_id = ?'); $s->execute([$id, $who]); $old = (int)$s->fetchColumn();
    $vals = [(int)$v['rating'], $v['verdict'], json_encode($v['scores'], JSON_UNESCAPED_UNICODE), $v['strengths'], $v['concerns'], $v['comments'], $me];
    if ($old) {
        $db->prepare('UPDATE rc_feedback SET rating = ?, verdict = ?, scores = ?, strengths = ?, concerns = ?, comments = ?, entered_by = ?, updated_at = NOW() WHERE id = ?')->execute([...$vals, $old]);
        $fid = $old;
    } else {
        $db->prepare('INSERT INTO rc_feedback (rating, verdict, scores, strengths, concerns, comments, entered_by, interview_id, user_id) VALUES (?,?,?,?,?,?,?,?,?)')->execute([...$vals, $id, $who]);
        $fid = (int)$db->lastInsertId();
    }
    if (!in_array($who, $panel, true)) {   // HR entered it for someone not yet on the panel: they join it
        $panel[] = $who;
        $db->prepare('UPDATE rc_interview SET panel = ? WHERE id = ?')->execute([implode(',', $panel), $id]);
    }
    rc_log($db, 'app', (int)$row['application_id'], 'feedback', $me, 'round ' . (int)$row['round'] . ($who !== $me ? ' · entered by HR' : ''));
    audit($me, 'rc_iv_eval', 'iv#' . $id . ' eval#' . $fid);
    riv_tasks_close($db, $id, $who, ['take', 'eval'], $who);
    if (!$old && $who === $me && (int)$row['created_by'] !== $me) {
        try { if (module_on('notify')) { require_once WN_ROOT . '/lib/push.php';
            notify_user($db, (int)$row['created_by'], 'interview', 'Interview evaluated · ' . $row['name'], ($people[$me] ?? '') . ' · ' . RC_VERDICTS[$v['verdict']], 'modules/recruitment/index.php?view=cand&id=' . (int)$row['candidate_id']); } } catch (Throwable $e) {}
    }
    return $fid;
}

/** Interviews this login sat on (last 30 days, started, not cancelled) still without its evaluation. */
function riv_waiting(PDO $db, int $uid): int {
    $s = $db->prepare("SELECT COUNT(*) FROM rc_interview i JOIN rc_application a ON a.id = i.application_id JOIN rc_candidate c ON c.id = a.candidate_id
        WHERE FIND_IN_SET(?, i.panel) AND i.status IN ('scheduled', 'done') AND i.at <= ? AND i.at >= ? AND c.removed_at IS NULL
        AND NOT EXISTS (SELECT 1 FROM rc_feedback f WHERE f.interview_id = i.id AND f.user_id = ?)");
    $now = riv_now();
    $s->execute([(string)$uid, $now, date('Y-m-d H:i:s', strtotime($now . ' -30 days')), $uid]);
    return (int)$s->fetchColumn();
}

/** interview id => [evaluations with names]. */
function riv_evals(PDO $db, array $ids): array {
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if (!$ids) return [];
    $s = $db->prepare('SELECT f.*, u.name AS who, b.name AS by_name FROM rc_feedback f LEFT JOIN users u ON u.id = f.user_id LEFT JOIN users b ON b.id = f.entered_by
        WHERE f.interview_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY f.created_at');
    $s->execute($ids);
    $o = [];
    foreach ($s->fetchAll() as $r) { $r['scores'] = json_decode((string)$r['scores'], true) ?: []; $o[(int)$r['interview_id']][] = $r; }
    return $o;
}

/* ---------------- CV shared with another agency ---------------- */

function riv_agencies(PDO $db, int $cid, bool $withOff = false): array {
    $s = $db->prepare('SELECT s.*, u.name AS by_name FROM rc_agency_share s LEFT JOIN users u ON u.id = s.created_by WHERE s.candidate_id = ?' . ($withOff ? '' : ' AND s.off_at IS NULL') . ' ORDER BY s.off_at IS NOT NULL, s.shared_on DESC, s.id DESC');
    $s->execute([$cid]);
    return $s->fetchAll();
}

function riv_agency_add(PDO $db, array $u, int $cid, array $in): int {
    rc_need($u, 'manage');
    if (!rc_cand_get($db, $cid)) throw new RuntimeException('Candidate not found.');
    $ag = riv_agency_pick((string)($in['agency'] ?? ''), (string)($in['agency_other'] ?? ''), (array)rc_settings()['agencies']);
    if ($ag === '') throw new InvalidArgumentException('Choose the agency (or type its name).');
    $on = trim((string)($in['shared_on'] ?? ''));
    if ($on !== '') {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $on);
        if (!$d || $d->format('Y-m-d') !== $on) throw new InvalidArgumentException('Date shared: pick a date.');
        if ($on > riv_now('Y-m-d')) throw new InvalidArgumentException('Date shared cannot be in the future.');
    }
    $db->prepare('INSERT INTO rc_agency_share (candidate_id, agency, shared_on, note, created_by) VALUES (?,?,?,?,?)')->execute([$cid, $ag, $on !== '' ? $on : null, riv_line($in['note'] ?? '', 300), (int)$u['id']]);
    $n = (int)$db->lastInsertId();
    rc_log($db, 'cand', $cid, 'agency', (int)$u['id'], 'line #' . $n);
    audit((int)$u['id'], 'rc_agency_add', '#' . $cid);
    return $n;
}

function riv_agency_off(PDO $db, array $u, int $cid, int $line, string $reason): void {
    rc_need($u, 'manage');
    $reason = riv_line($reason, 200);
    if ($reason === '') throw new InvalidArgumentException('Say why this line is wrong.');
    $s = $db->prepare('UPDATE rc_agency_share SET off_at = NOW(), off_by = ?, off_reason = ? WHERE id = ? AND candidate_id = ? AND off_at IS NULL');
    $s->execute([(int)$u['id'], $reason, $line, $cid]);
    if (!$s->rowCount()) throw new RuntimeException('Line not found.');
    rc_log($db, 'cand', $cid, 'agency_off', (int)$u['id'], 'line #' . $line);
}

/** candidate id => [agency names] (live lines). */
function riv_agency_map(PDO $db, array $cids): array {
    $cids = array_values(array_filter(array_map('intval', $cids)));
    if (!$cids) return [];
    $s = $db->prepare('SELECT candidate_id, agency FROM rc_agency_share WHERE off_at IS NULL AND candidate_id IN (' . implode(',', array_fill(0, count($cids), '?')) . ') ORDER BY id');
    $s->execute($cids);
    $o = [];
    foreach ($s->fetchAll() as $r) if (!in_array($r['agency'], $o[(int)$r['candidate_id']] ?? [], true)) $o[(int)$r['candidate_id']][] = (string)$r['agency'];
    return $o;
}

/** One dropdown of every track's rounds (value "track::round", "track::_other" = typed). */
function riv_round_select(array $tracks, string $track = '', string $round = '', string $name = 'round_sel'): string {
    $h = '<select name="' . h($name) . '" aria-label="Track and round">';
    foreach ($tracks as $k => $t) {
        $h .= '<optgroup label="' . h($t['label']) . '">';
        $known = false;
        foreach ($t['rounds'] as $i => $r) { $on = $k === $track && $r === $round; $known = $known || $on; $h .= '<option value="' . h($k . '::' . $r) . '"' . ($on ? ' selected' : '') . '>' . h(($i + 1) . '. ' . $r) . '</option>'; }
        $h .= '<option value="' . h($k . '::_other') . '"' . ($k === $track && !$known && $round !== '' ? ' selected' : '') . '>' . h($t['label']) . ' · other round (type it)</option></optgroup>';
    }
    return $h . '</select>';
}

/** The evaluation fields (points 1–5, overall, verdict, notes). $pick = interviewer picker html or ''. */
function riv_eval_fields(array $points, ?array $cur = null, string $pick = ''): string {
    $h = $pick . '<div class="riv-grid">';
    foreach ($points as $i => $c) {
        $v = (int)($cur['scores'][$c] ?? 0);
        $h .= '<div class="riv-row"><span>' . h($c) . '</span><span class="riv-stars" role="radiogroup" aria-label="' . h($c) . '">';
        for ($n = 1; $n <= 5; $n++) $h .= '<label><input type="radio" name="score[' . $i . ']" value="' . $n . '"' . ($v === $n ? ' checked' : '') . ' required><b>' . $n . '</b></label>';
        $h .= '</span></div>';
    }
    $r = (int)($cur['rating'] ?? 0);
    $h .= '<div class="riv-row riv-all"><span>Overall rating</span><span class="riv-stars" role="radiogroup" aria-label="Overall rating">';
    for ($n = 1; $n <= 5; $n++) $h .= '<label><input type="radio" name="rating" value="' . $n . '"' . ($r === $n ? ' checked' : '') . ' required><b>' . $n . '</b></label>';
    $h .= '</span></div></div><div class="riv-verd">';
    foreach (RC_VERDICTS as $k => $l) $h .= '<label class="riv-v riv-' . $k . '"><input type="radio" name="verdict" value="' . $k . '"' . (($cur['verdict'] ?? '') === $k ? ' checked' : '') . ' required> ' . h($l) . '</label>';
    return $h . '</div><label>Strengths <textarea name="strengths" maxlength="500" rows="2">' . h($cur['strengths'] ?? '') . '</textarea></label>'
        . '<label>Concerns <textarea name="concerns" maxlength="500" rows="2">' . h($cur['concerns'] ?? '') . '</textarea></label>'
        . '<label>Comments <textarea name="comments" maxlength="3000" rows="2">' . h($cur['comments'] ?? '') . '</textarea></label>';
}

/** One evaluation as a small card. */
function riv_eval_card(array $f): string {
    $sc = '';
    foreach ((array)$f['scores'] as $c => $v) $sc .= '<span class="pill">' . h((string)$c) . ' ' . (int)$v . '</span> ';
    return '<div class="riv-card"><b>' . h((string)($f['who'] ?? '')) . '</b> · ' . str_repeat('★', (int)$f['rating']) . ' · <span class="riv-vb riv-' . h($f['verdict']) . '">' . h(RC_VERDICTS[$f['verdict']] ?? '') . '</span>'
        . ((int)($f['entered_by'] ?? 0) && (int)$f['entered_by'] !== (int)$f['user_id'] ? ' <span class="muted">· entered by ' . h((string)$f['by_name']) . '</span>' : '')
        . ($sc !== '' ? '<div>' . $sc . '</div>' : '')
        . ((string)($f['strengths'] ?? '') !== '' ? '<div><b>Strengths:</b> ' . h($f['strengths']) . '</div>' : '')
        . ((string)($f['concerns'] ?? '') !== '' ? '<div><b>Concerns:</b> ' . h($f['concerns']) . '</div>' : '')
        . ((string)$f['comments'] !== '' ? '<div class="muted">' . h($f['comments']) . '</div>' : '') . '</div>';
}
