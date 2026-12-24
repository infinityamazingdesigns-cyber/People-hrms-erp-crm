<?php
// Family & nominations — the family members and nominees HR holds for each person, the declaration to print and sign, and
// the person's own check of it. HR keeps it in branch scope and never their own; the person sees their own, confirms it
// or asks for a correction. Every save is a new version; nothing is changed in place or deleted. Pure functions first.
declare(strict_types=1);
require_once __DIR__ . '/employees.php';

const FAM_DEFAULTS = ['edit_roles' => ['SUPERADMIN', 'HRMANAGER', 'HROPS'], 'relations' => ['Father', 'Mother', 'Spouse', 'Son', 'Daughter', 'Brother', 'Sister', 'Other'],
    'max_nominees' => 4, 'minor_age' => 18, 'heading' => '', 'declaration' => ''];
const FAM_MAX = 12;
const FAM_TEXT = ['heading' => 'Family and nominations',
    'declaration' => 'I declare that the family members and nominees above are correct, and that I will tell the company of any change.'];
const FAM_STATES = ['none' => 'Nothing on file', 'nonom' => 'No nominee', 'wrong' => 'Correction asked', 'wait' => 'Not confirmed yet', 'ok' => 'Confirmed'];

function fam_settings(): array { $s = module_states()['family']['settings'] ?? []; return array_replace(FAM_DEFAULTS, array_intersect_key($s, FAM_DEFAULTS)); }

/** Heading and declaration to print: the organisation's own words, else the country pack's, else neutral ones. Pure. */
function fam_words(array $S, array $pack): array {
    $o = [];
    foreach (FAM_TEXT as $k => $d) $o[$k] = trim((string)($S[$k] ?? '')) ?: (string)($pack['nomination'][$k] ?? $d);
    return $o;
}
function fam_text($v, int $max): string { return mb_substr(trim((string)preg_replace('/\s+/u', ' ', strip_tags(is_scalar($v) ? (string)$v : ''))), 0, $max); }

/** Settings from the form. Pure. @return array{0:array,1:list<string>} */
function fam_settings_check(array $in, array $roles): array {
    $e = []; $o = ['edit_roles' => array_values(array_intersect(array_keys($roles), (array)($in['edit_roles'] ?? [])))];
    if (!$o['edit_roles']) $e[] = 'Pick at least one role that keeps the records.';
    $r = [];
    foreach (preg_split('/\R/u', (string)($in['relations'] ?? '')) ?: [] as $l) if (($l = fam_text($l, 40)) !== '') $r[mb_strtolower($l)] ??= $l;
    $o['relations'] = array_slice(array_values($r), 0, 30) ?: FAM_DEFAULTS['relations'];
    $o['max_nominees'] = (int)($in['max_nominees'] ?? 0); if ($o['max_nominees'] < 1 || $o['max_nominees'] > 8) $e[] = 'Nominees: from 1 to 8.';
    $o['minor_age'] = (int)($in['minor_age'] ?? 0); if ($o['minor_age'] < 14 || $o['minor_age'] > 25) $e[] = 'Age that needs no guardian: from 14 to 25.';
    $o['heading'] = fam_text($in['heading'] ?? '', 160); $o['declaration'] = fam_text($in['declaration'] ?? '', 1200);
    return [$o, $e];
}

/** A past date as Y-m-d, '' when blank. Pure. */
function fam_dob($v, string $today, string $who): string {
    $d = emp_date(is_scalar($v) ? (string)$v : '');
    if ($d === null) return '';
    if ($d === 'bad' || $d > $today || $d < '1900-01-01') throw new InvalidArgumentException("$who: check the date of birth.");
    return $d;
}
/** Under the age on that day? A blank date of birth is not known, so false. Pure. */
function fam_minor(string $dob, string $today, int $age): bool { return $dob !== '' && (new DateTime($dob))->diff(new DateTime($today))->y < $age; }

/** Share in hundredths of a percent, null when blank. Pure. */
function fam_share($v, string $who): ?int {
    $v = str_replace([',', '%', ' '], ['.', '', ''], is_scalar($v) ? (string)$v : '');
    if ($v === '') return null;
    if (!preg_match('/^\d{1,3}(\.\d{1,2})?$/', $v) || ($n = (int)round((float)$v * 100)) < 1 || $n > 10000) throw new InvalidArgumentException("$who: the share is a percentage, like 50 or 33.33.");
    return $n;
}
function fam_pct(int $h): string { return rtrim(rtrim(number_format($h / 100, 2, '.', ''), '0'), '.'); }

/**
 * Clean the family list and the nominees. A relation taken off the list later still saves on records that have it.
 * Nominees: a name when anything is given, a guardian when under age, shares of exactly 100 together (one = 100). Pure.
 */
function fam_check(array $in, array $S, string $today, array $old = []): array {
    $rel = $S['relations'];
    foreach (['family', 'nominees'] as $p) foreach ($old[$p] ?? [] as $r) if (($r['relation'] ?? '') !== '') $rel[] = $r['relation'];
    $yn = fn($v) => in_array($v, ['Yes', 'No'], true) ? $v : '';
    $rows = fn(string $p) => array_values(array_filter((array)($in[$p] ?? []), 'is_array'));
    $filled = fn(array $r) => trim(implode('', array_filter($r, 'is_scalar'))) !== '';
    $relOf = function (array $r, string $who) use ($rel) {
        if (!in_array($r['relation'] ?? '', $rel, true)) throw new InvalidArgumentException("$who: pick the relation.");
        return $r['relation'];
    };
    $o = ['family' => [], 'nominees' => []];
    foreach ($rows('family') as $i => $r) {
        if (!$filled($r)) continue;
        $n = fam_text($r['name'] ?? '', 80); $who = $n !== '' ? $n : 'Family member ' . ($i + 1);
        if ($n === '') throw new InvalidArgumentException("$who: write the name.");
        $o['family'][] = ['name' => $n, 'relation' => $relOf($r, $who), 'dob' => fam_dob($r['dob'] ?? '', $today, $who), 'dependent' => $yn($r['dependent'] ?? ''), 'lives' => $yn($r['lives'] ?? ''), 'place' => ($r['lives'] ?? '') === 'No' ? fam_text($r['place'] ?? '', 80) : ''];
    }
    if (count($o['family']) > FAM_MAX) throw new InvalidArgumentException('Up to ' . FAM_MAX . ' family members.');
    $sum = 0; $blank = false;
    foreach ($rows('nominees') as $i => $r) {
        if (!$filled($r)) continue;
        $n = fam_text($r['name'] ?? '', 80); $who = $n !== '' ? $n : 'Nominee ' . ($i + 1);
        if ($n === '') throw new InvalidArgumentException("$who: write the name.");
        $dob = fam_dob($r['dob'] ?? '', $today, $who); $g = fam_text($r['guardian'] ?? '', 80);
        if ($g === '' && fam_minor($dob, $today, (int)$S['minor_age'])) throw new InvalidArgumentException("$who is under {$S['minor_age']}: write the guardian.");
        $ph = fam_text($r['phone'] ?? '', 20);
        if ($ph !== '') { $ph = (string)preg_replace('/[\s().-]/', '', $ph); if (!preg_match('/^\+?\d{7,15}$/', $ph)) throw new InvalidArgumentException("$who: give a full phone number."); }
        $sh = fam_share($r['share'] ?? '', $who); $blank = $blank || $sh === null; $sum += (int)$sh;
        $o['nominees'][] = ['name' => $n, 'relation' => $relOf($r, $who), 'dob' => $dob, 'share' => (int)$sh, 'guardian' => $g, 'phone' => $ph, 'address' => fam_text($r['address'] ?? '', 200)];
    }
    if (($c = count($o['nominees'])) > (int)$S['max_nominees'] && $c > count($old['nominees'] ?? [])) throw new InvalidArgumentException('Up to ' . (int)$S['max_nominees'] . ' nominees.');
    if ($c === 1 && $blank) { $o['nominees'][0]['share'] = 10000; $sum = 10000; $blank = false; }
    if ($c && ($blank || $sum !== 10000)) throw new InvalidArgumentException($c === 1 ? 'One nominee gets 100%.' : 'The shares must add up to 100' . ($blank ? ' — give every nominee a share.' : ', not ' . fam_pct($sum) . '.'));
    if (!$o['family'] && !$o['nominees']) throw new InvalidArgumentException('Add a family member or a nominee first.');
    return $o;
}

/** Where a record stands. $v = the newest version with its last answer, or null. Pure. */
function fam_state(?array $v): string {
    if (!$v) return 'none';
    if (($v['answer'] ?? null) === 'wrong') return 'wrong';
    if (!(int)$v['nominee_n']) return 'nonom';
    return ($v['answer'] ?? null) === 'ok' ? 'ok' : 'wait';
}
/** First nominee offered from My profile when nothing is on file yet — only filled in the form, never saved by itself. Pure. */
function fam_suggest(array $profile, array $relations): array {
    $f = function (string $name, string $rel) use ($relations): array {
        foreach ($relations as $r) if (mb_strtolower($r) === mb_strtolower(trim($rel))) return ['name' => $name, 'relation' => $r];
        return ['name' => $name, 'relation' => ''];
    };
    $o = ['family' => [], 'nominees' => []];
    if (($n = trim((string)($profile['spouse_name'] ?? ''))) !== '') $o['family'][] = $f($n, 'Spouse');
    if (($n = trim((string)($profile['nom_name'] ?? ''))) !== '') $o['nominees'][] = $f($n, (string)($profile['nom_relation'] ?? ''));
    return $o;
}

// ---------- database ----------

/** HR roles in settings that may also see personal details. */
function fam_can(array $u): bool { return has_role($u, ...fam_settings()['edit_roles']) && data_allowed($u, 'personal'); }
/** May this login keep this person's record? In scope, and never their own. */
function fam_may(array $u, ?array $emp): bool { return $emp && fam_can($u) && emp_in_scope($u, $emp) && strcasecmp((string)($u['emp_code'] ?? ''), (string)$emp['code']) !== 0; }
function fam_emp(PDO $db, int $id): ?array { $s = $db->prepare('SELECT * FROM employee WHERE id = ?'); $s->execute([$id]); return $s->fetch() ?: null; }

/** Every version of one person, newest first, each with its last answer. */
function fam_versions(PDO $db, int $empId): array {
    $s = $db->prepare('SELECT v.*, us.name AS by_name, a.answer, a.note AS answer_note, a.created_at AS answered_at FROM emp_family_ver v LEFT JOIN users us ON us.id = v.created_by
        LEFT JOIN emp_family_answer a ON a.id = (SELECT MAX(x.id) FROM emp_family_answer x WHERE x.ver_id = v.id) WHERE v.emp_id = ? ORDER BY v.id DESC');
    $s->execute([$empId]);
    return array_map(function ($r) { $d = json_decode((string)$r['data'], true) ?: []; return ['family' => $d['family'] ?? [], 'nominees' => $d['nominees'] ?? []] + $r; }, $s->fetchAll());
}
function fam_now(PDO $db, int $empId): ?array { return fam_versions($db, $empId)[0] ?? null; }

/** Save a new version. $base = the version the form was opened on, so two people never overwrite each other. Returns the id, 0 when nothing changed. */
function fam_save(PDO $db, array $u, int $empId, int $base, array $in, ?string $today = null): int {
    $today ??= date('Y-m-d'); $e = fam_emp($db, $empId);
    if (!fam_may($u, $e)) throw new RuntimeException('You cannot keep this person\'s record.');
    $db->beginTransaction();
    try {
        $s = $db->prepare('SELECT id FROM employee WHERE id = ? FOR UPDATE'); $s->execute([$empId]);
        $old = fam_now($db, $empId);
        if ((int)($old['id'] ?? 0) !== $base) throw new RuntimeException('Someone else changed this record meanwhile. Open it again.');
        $c = fam_check($in, fam_settings(), $today, $old ?? []);
        if ($old && $c == ['family' => $old['family'], 'nominees' => $old['nominees']]) { $db->rollBack(); return 0; }
        $db->prepare('INSERT INTO emp_family_ver (emp_id, data, family_n, nominee_n, created_by) VALUES (?,?,?,?,?)')->execute([$empId, json_encode($c, JSON_UNESCAPED_UNICODE), count($c['family']), count($c['nominees']), (int)$u['id']]);
        $id = (int)$db->lastInsertId(); $db->commit();
    } catch (Throwable $x) { if ($db->inTransaction()) $db->rollBack(); throw $x; }
    audit((int)$u['id'], 'fam_save', '#' . $id . ' family ' . count($c['family']) . ', nominees ' . count($c['nominees']));
    foreach (fam_logins($db, (string)$e['code']) as $l) module_notify($db, $l, 'family', 'Please check your family details', 'HR saved your family members and nominees. Confirm them, or say what is wrong.', 'modules/family/mine.php');
    return $id;
}
function fam_logins(PDO $db, string $code): array { $q = $db->prepare('SELECT id FROM users WHERE active = 1 AND emp_code = ?'); $q->execute([$code]); return array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN)); }

/** The person answers their own newest version. */
function fam_answer(PDO $db, array $u, int $verId, bool $ok, string $note): void {
    $e = (string)($u['emp_code'] ?? '') !== '' ? emp_by_code($db, (string)$u['emp_code']) : null;
    $v = $e ? fam_now($db, (int)$e['id']) : null;
    if (!$v || (int)$v['id'] !== $verId) throw new RuntimeException('HR changed these details meanwhile. Please read them again.');
    $note = fam_text($note, 500);
    if (!$ok && $note === '') throw new RuntimeException('Say what is wrong or missing.');
    $db->prepare('INSERT INTO emp_family_answer (ver_id, answer, note, by_user) VALUES (?,?,?,?)')->execute([$verId, $ok ? 'ok' : 'wrong', $ok ? '' : $note, (int)$u['id']]);
    audit((int)$u['id'], $ok ? 'fam_confirm' : 'fam_wrong', '#' . $verId);
    if (!$ok) foreach (module_logins($db, 'family', fam_settings()['edit_roles']) as $k)
        if (fam_may($k, $e)) module_notify($db, (int)$k['id'], 'family', 'Family details to correct', $e['name'] . ' asked for a correction.', 'modules/family/index.php?e=' . (int)$e['id']);
}

/** People on the roll in scope with where each record stands. $f: q, state ('todo' = everything not confirmed). */
function fam_list(PDO $db, array $u, array $f = []): array {
    $V = [];
    foreach ($db->query('SELECT v.id, v.emp_id, v.family_n, v.nominee_n, v.created_at, a.answer, a.created_at AS answered_at FROM emp_family_ver v LEFT JOIN emp_family_answer a ON a.id = (SELECT MAX(x.id) FROM emp_family_answer x WHERE x.ver_id = v.id)
        WHERE v.id = (SELECT MAX(y.id) FROM emp_family_ver y WHERE y.emp_id = v.emp_id)') as $r) $V[(int)$r['emp_id']] = $r;
    $o = []; $q = trim((string)($f['q'] ?? '')); $st = (string)($f['state'] ?? '');
    foreach (emp_on_roll($db, $u) as $e) {
        $v = $V[(int)$e['id']] ?? null; $s = fam_state($v);
        if ($st === 'todo' ? $s === 'ok' : ($st !== '' && $s !== $st)) continue;
        if ($q !== '' && mb_stripos($e['name'] . ' ' . $e['code'] . ' ' . $e['department'], $q) === false) continue;
        $o[] = ['id' => (int)$e['id'], 'code' => $e['code'], 'name' => $e['name'], 'department' => $e['department'], 'branch_id' => $e['branch_id'], 'state' => $s, 'family_n' => (int)($v['family_n'] ?? 0), 'nominee_n' => (int)($v['nominee_n'] ?? 0),
            'saved_on' => substr((string)($v['created_at'] ?? ''), 0, 10), 'confirmed_on' => $s === 'ok' ? substr((string)$v['answered_at'], 0, 10) : '', 'own' => strcasecmp((string)($u['emp_code'] ?? ''), (string)$e['code']) === 0];
    }
    return $o;
}
/** Corrections asked for, for the home page of the people who keep the records. */
function fam_waiting(PDO $db, array $u): int { return fam_can($u) ? count(array_filter(fam_list($db, $u, ['state' => 'wrong']), fn($r) => !$r['own'])) : 0; }
/** 1 when the person has their own record to check. */
function fam_mine_waiting(PDO $db, array $u): int {
    $e = (string)($u['emp_code'] ?? '') !== '' ? emp_by_code($db, (string)$u['emp_code']) : null; $v = $e ? fam_now($db, (int)$e['id']) : null;
    return $v && $v['answer'] === null ? 1 : 0;
}

/** Family and nominee tables, read only (person's page, versions, declaration). $blank = empty rows to fill by hand. */
function fam_tables_html(array $v, callable $dt, bool $blank = false): string {
    $td = fn(array $c, array $l) => '<tr>' . implode('', array_map(fn($x, $y) => '<td data-l="' . h($y) . '">' . ($x === '' ? ($blank ? '&nbsp;' : '—') : h($x)) . '</td>', $c, $l)) . '</tr>';
    $th = fn(array $l) => '<thead><tr>' . implode('', array_map(fn($x) => '<th>' . h($x) . '</th>', $l)) . '</tr></thead>';
    $F = ['Name', 'Relation', 'Date of birth', 'Dependent', 'Lives together', 'If not, where']; $N = ['Name', 'Relation', 'Date of birth', 'Share', 'Guardian', 'Phone', 'Address'];
    $fr = $blank ? array_fill(0, 6, array_fill(0, 6, '')) : array_map(fn($r) => [$r['name'], $r['relation'], $dt($r['dob']), $r['dependent'], $r['lives'], $r['place']], $v['family']);
    $nr = $blank ? array_fill(0, 3, array_fill(0, 7, '')) : array_map(fn($r) => [$r['name'], $r['relation'], $dt($r['dob']), fam_pct((int)$r['share']) . '%', $r['guardian'], $r['phone'], $r['address']], $v['nominees']);
    $t = fn(array $l, array $rows, string $none) => $rows ? '<table class="no-tools fam-t">' . $th($l) . '<tbody>' . implode('', array_map(fn($r) => $td($r, $l), $rows)) . '</tbody></table>' : '<p class="muted">' . h($none) . '</p>';
    return '<h3>Family members</h3>' . $t($F, $fr, 'None on file.') . '<h3>Nominees</h3>' . $t($N, $nr, 'None on file.');
}
