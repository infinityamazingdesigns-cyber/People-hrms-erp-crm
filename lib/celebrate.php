<?php
// Celebration cards (ported from the reference build's birthday card / Celebration Studio). HR makes a card for a
// birthday, a work anniversary or another occasion: design, opening, effect, message ({first} = the person's first
// name), signed-by line. The card is drawn in the browser (assets/celebrate.js) and downloaded as a picture there — no
// picture is uploaded or kept. One live card per person + occasion + year. A private link (only its SHA-256 kept, ends on
// its date, withdrawn any time, views counted, never who) opens the card on the public greet page. Colleagues may add one
// wish each while wishes are open (never on a card about themselves); a flagged word waits for HR; HR shows / hides.
// Birthdays never show a year or an age. Nothing is deleted: cards are archived, links withdrawn, wishes hidden.
declare(strict_types=1);

const CEL_OCCASIONS = ['birthday' => 'Birthday', 'work' => 'Work anniversary', 'other' => 'Other occasion'];
const CEL_DESIGNS = [
    'navy'    => ['label' => 'Navy & gold',    'bg' => ['#13265C', '#0B1736'], 'ink' => '#FFFFFF', 'accent' => '#D9B25F'],
    'confetti'=> ['label' => 'Confetti pop',   'bg' => ['#FFF6E5', '#FFE3EC'], 'ink' => '#2B2140', 'accent' => '#FF5C8A'],
    'blush'   => ['label' => 'Blush floral',   'bg' => ['#FCE8EC', '#F7D3DC'], 'ink' => '#4A2330', 'accent' => '#C8557A'],
    'sunset'  => ['label' => 'Sunset glow',    'bg' => ['#FF8A4C', '#C2416B'], 'ink' => '#FFFFFF', 'accent' => '#FFE08A'],
    'emerald' => ['label' => 'Emerald',        'bg' => ['#0F5C4A', '#08372D'], 'ink' => '#FFFFFF', 'accent' => '#9FE3C5'],
    'minimal' => ['label' => 'Minimal white',  'bg' => ['#FFFFFF', '#F2F3F6'], 'ink' => '#1B2333', 'accent' => '#3D5AFE'],
];
const CEL_OPENINGS = ['fold' => 'Card opens', 'flip' => 'Flip', 'zoom' => 'Zoom in', 'slide' => 'Slide up', 'fade' => 'Fade in'];
const CEL_EFFECTS = ['confetti' => 'Confetti', 'balloons' => 'Balloons', 'sparkles' => 'Sparkles', 'none' => 'None'];
const CEL_TEMPLATES = [
    'birthday' => ["Happy birthday, {first}! Wishing you a wonderful year ahead.", "Many happy returns of the day, {first}. Thank you for all you bring to the team.", "{first}, may this year bring you joy, good health and success."],
    'work'     => ["Congratulations on {years}, {first}! Thank you for your hard work and commitment.", "Happy work anniversary, {first}. Here's to many more years together."],
    'other'    => ["Congratulations, {first}!", "Best wishes, {first}, from all of us."],
];
const CEL_WISH_MAX = 300;
const CEL_WISHES_SHOWN = 12;
const CEL_DEFAULTS = ['days_ahead' => 30, 'link_days' => 14, 'wish_days' => 3, 'signed' => 'With best wishes from all of us',
    'flag_words' => '', 'wish_roles' => []];

/* ---------------- settings, scope (pure where possible) ---------------- */

function cel_settings(): array { $s = module_states()['celebrate']['settings'] ?? []; return array_replace(CEL_DEFAULTS, array_intersect_key(is_array($s) ? $s : [], CEL_DEFAULTS)); }
function cel_settings_check(array $in): array {
    return ['days_ahead' => max(1, min(90, (int)($in['days_ahead'] ?? 30))), 'link_days' => max(1, min(90, (int)($in['link_days'] ?? 14))),
            'wish_days' => max(0, min(30, (int)($in['wish_days'] ?? 3))), 'signed' => cel_clean($in['signed'] ?? '', 160),
            'flag_words' => implode("\n", array_slice(array_values(array_unique(array_filter(array_map(fn($w) => mb_strtolower(trim($w)), preg_split('/[\r\n,]+/', (string)($in['flag_words'] ?? '')))))), 0, 200)), 'wish_roles' => []];
}
function cel_clean($s, int $max): string { return mb_substr(trim((string)preg_replace('/[ \t]+/u', ' ', strip_tags((string)$s))), 0, $max); }
function cel_text($s, int $max): string { $t = str_replace("\r", '', strip_tags((string)$s)); $t = (string)preg_replace("/\n{3,}/", "\n\n", $t); return mb_substr(trim($t), 0, $max); }
function cel_scope(array $u): ?array { $r = user_roles((int)$u['id'], !empty($u['is_owner'])); if (array_intersect($r, ['SUPERADMIN', 'CEO'])) return null; $t = array_map('intval', $u['branches'] ?? []); return $t ?: null; }
function cel_in(?array $scope, ?int $b): bool { return $scope === null || $b === null || in_array($b, $scope, true); }

/** First name for {first}: the first word, without a title. Pure. */
function cel_first(string $name): string {
    $w = preg_split('/\s+/u', trim($name)) ?: [];
    while ($w && preg_match('/^(mr|mrs|ms|miss|dr|er|shri|smt)\.?$/i', $w[0])) array_shift($w);
    return $w[0] ?? trim($name);
}
/** Fill {first} and {years}. Pure. */
function cel_fill(string $tpl, string $name, int $years = 0): string {
    return strtr($tpl, ['{first}' => cel_first($name), '{years}' => $years . ' ' . ($years === 1 ? 'year' : 'years')]);
}
/** The next date of a yearly day on or after $today; 29 Feb falls on 28 Feb in other years. Pure. */
function cel_next(string $md, string $today): string {
    $y = (int)substr($today, 0, 4);
    foreach ([$y, $y + 1] as $yy) {
        $d = $md === '02-29' && !checkdate(2, 29, $yy) ? "$yy-02-28" : "$yy-$md";
        if ($d >= $today) return $d;
    }
    return ($y + 1) . '-' . $md;
}
/**
 * Birthdays and work anniversaries in the next $days days, soonest first. Pure.
 * $people: [code, name, department, designation, branch_id, dob, doj]. Birthdays carry no year or age.
 */
function cel_upcoming(array $people, string $today, int $days): array {
    $end = date('Y-m-d', strtotime("$today +$days days")); $o = [];
    foreach ($people as $p) {
        foreach (['birthday' => $p['dob'] ?? null, 'work' => $p['doj'] ?? null] as $k => $d) {
            if (!$d || !preg_match('/^\d{4}-(\d{2}-\d{2})/', (string)$d, $m)) continue;
            $on = cel_next($m[1], $today); if ($on > $end) continue;
            $years = $k === 'work' ? (int)substr($on, 0, 4) - (int)substr((string)$d, 0, 4) : 0;
            if ($k === 'work' && $years < 1) continue;
            $o[] = ['occasion' => $k, 'on' => $on, 'in' => (int)round((strtotime($on) - strtotime($today)) / 86400), 'years' => $years,
                    'code' => (string)$p['code'], 'name' => (string)$p['name'], 'dept' => (string)($p['department'] ?? ''), 'designation' => (string)($p['designation'] ?? ''),
                    'branch_id' => isset($p['branch_id']) ? (int)$p['branch_id'] : null];
        }
    }
    usort($o, fn($a, $b) => [$a['on'], $a['name']] <=> [$b['on'], $b['name']]);
    return $o;
}
function cel_live_key(string $code, string $occasion, string $onDay): ?string { return $code === '' ? null : mb_substr(strtoupper($code) . '|' . $occasion . '|' . substr($onDay, 0, 4), 0, 80); }
/** The headline a card shows. Pure. */
function cel_headline(array $c): string {
    return match ($c['occasion']) { 'birthday' => 'Happy Birthday', 'work' => 'Happy Work Anniversary', default => ($c['title'] ?? '') !== '' ? (string)$c['title'] : 'Congratulations' };
}
/** Card input → clean card fields, or an error. Pure. */
function cel_card_input(array $in, string $today): array {
    $occ = (string)($in['occasion'] ?? ''); if (!isset(CEL_OCCASIONS[$occ])) return [null, 'Pick the occasion.'];
    $name = cel_clean($in['person_name'] ?? '', 120); if ($name === '') return [null, 'Name the person.'];
    $day = (string)($in['on_day'] ?? ''); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) || !checkdate((int)substr($day, 5, 2), (int)substr($day, 8, 2), (int)substr($day, 0, 4))) return [null, 'Give the day of the occasion.'];
    $msg = cel_text($in['message'] ?? '', 600); if ($msg === '') return [null, 'Write the message.'];
    $c = ['occasion' => $occ, 'person_name' => $name, 'on_day' => $day, 'message' => $msg,
          'design' => isset(CEL_DESIGNS[$in['design'] ?? '']) ? (string)$in['design'] : 'navy',
          'opening' => isset(CEL_OPENINGS[$in['opening'] ?? '']) ? (string)$in['opening'] : 'fold',
          'effect' => isset(CEL_EFFECTS[$in['effect'] ?? '']) ? (string)$in['effect'] : 'confetti',
          'signed' => cel_text($in['signed'] ?? '', 160), 'title' => $occ === 'other' ? cel_clean($in['title'] ?? '', 80) : '',
          'years' => $occ === 'work' ? max(1, min(80, (int)($in['years'] ?? 1))) : 0];
    if ($occ === 'other' && $c['title'] === '') return [null, 'Give the occasion a title (e.g. Promotion, Wedding).'];
    return [$c, ''];
}
/** What a private link may do now: ok, expired, withdrawn, archived. Pure. */
function cel_link_state(array $link, array $card, string $today): string {
    if (!empty($card['archived_at'])) return 'archived';
    if (!empty($link['withdrawn_at'])) return 'withdrawn';
    return (string)$link['expires'] < $today ? 'expired' : 'ok';
}
function cel_token_hash(string $t): string { return hash('sha256', $t); }
/** May this wish be added? Returns [clean text, held, error]. Pure. */
function cel_wish_check(string $text, bool $aboutSelf, bool $open, array $flagWords): array {
    if ($aboutSelf) return ['', false, 'This card is for you — your colleagues write the wishes.'];
    if (!$open) return ['', false, 'Wishes for this card are closed.'];
    $t = cel_text($text, CEL_WISH_MAX); if (mb_strlen($t) < 2) return ['', false, 'Write a short wish.'];
    $low = mb_strtolower($t); $held = false;
    foreach ($flagWords as $w) if ($w !== '' && preg_match('/\b' . preg_quote($w, '/') . '\b/u', $low)) { $held = true; break; }
    return [$t, $held, ''];
}
/** Wishes are open while the switch is on and today is on or before the last day. Pure. */
function cel_wishes_open(array $c, string $today): bool { return empty($c['archived_at']) && (int)$c['wishes_open'] === 1 && ($c['wishes_till'] === null || (string)$c['wishes_till'] >= $today); }
/** What the browser needs to draw a card (never a code, year of birth or anyone's contact). Pure. */
function cel_view(array $c, string $org, array $wishes = []): array {
    $d = CEL_DESIGNS[$c['design']] ?? CEL_DESIGNS['navy'];
    return ['headline' => cel_headline($c), 'name' => (string)$c['person_name'], 'years' => $c['occasion'] === 'work' ? (int)$c['years'] : 0,
            'message' => cel_fill((string)$c['message'], (string)$c['person_name'], (int)$c['years']), 'signed' => (string)$c['signed'], 'org' => $org,
            'design' => ['key' => $c['design'], 'bg' => $d['bg'], 'ink' => $d['ink'], 'accent' => $d['accent']], 'opening' => (string)$c['opening'], 'effect' => (string)$c['effect'],
            'occasion' => (string)$c['occasion'], 'wishes' => array_values(array_map(fn($w) => ['by' => cel_first((string)$w['author']), 'text' => (string)$w['text']], $wishes))];
}

/* ---------------- reads ---------------- */

function cel_people(PDO $db, ?array $scope): array {
    $w = 'active = 1 AND (last_day IS NULL OR last_day >= CURDATE())'; $p = [];
    if ($scope !== null) { if (!$scope) return []; $w .= ' AND branch_id IN (' . implode(',', array_fill(0, count($scope), '?')) . ')'; $p = $scope; }
    $s = $db->prepare("SELECT code, name, department, designation, branch_id, dob, doj FROM employee WHERE $w ORDER BY name"); $s->execute($p);
    return $s->fetchAll();
}
function cel_get(PDO $db, int $id): ?array { $s = $db->prepare('SELECT * FROM cel_card WHERE id = ?'); $s->execute([$id]); return $s->fetch() ?: null; }
function cel_cards(PDO $db, ?array $scope, bool $archived = false, int $limit = 300): array {
    $w = $archived ? 'archived_at IS NOT NULL' : 'archived_at IS NULL'; $p = [];
    if ($scope !== null) { if (!$scope) return []; $w .= ' AND (branch_id IS NULL OR branch_id IN (' . implode(',', array_fill(0, count($scope), '?')) . '))'; $p = $scope; }
    $s = $db->prepare("SELECT c.*, (SELECT COUNT(*) FROM cel_wish w WHERE w.card_id = c.id) AS n_wishes FROM cel_card c WHERE $w ORDER BY on_day DESC, id DESC LIMIT " . max(1, min(2000, $limit))); $s->execute($p);
    return $s->fetchAll();
}
/** Live cards by live key, to show "Open card" on the upcoming list. */
function cel_live_map(PDO $db): array { $o = []; try { foreach ($db->query('SELECT id, live_key FROM cel_card WHERE live_key IS NOT NULL') as $r) $o[$r['live_key']] = (int)$r['id']; } catch (PDOException $e) {} return $o; }
function cel_links(PDO $db, int $card): array { $s = $db->prepare('SELECT * FROM cel_link WHERE card_id = ? ORDER BY id DESC'); $s->execute([$card]); return $s->fetchAll(); }
function cel_wishes(PDO $db, int $card, bool $shownOnly = false): array {
    $s = $db->prepare('SELECT * FROM cel_wish WHERE card_id = ?' . ($shownOnly ? ' AND shown = 1 AND held = 0' : '') . ' ORDER BY id' . ($shownOnly ? ' LIMIT ' . CEL_WISHES_SHOWN : '')); $s->execute([$card]);
    return $s->fetchAll();
}
/** Cards open for wishes that this login may write on (not about themselves). Never creates tables. */
function cel_wish_cards(PDO $db, array $u, string $today): array {
    $code = strtoupper(trim((string)($u['emp_code'] ?? '')));
    try { $s = $db->prepare('SELECT c.*, (SELECT text FROM cel_wish w WHERE w.card_id = c.id AND w.user_id = ?) AS my_wish FROM cel_card c WHERE c.archived_at IS NULL AND c.wishes_open = 1 AND (c.wishes_till IS NULL OR c.wishes_till >= ?) ORDER BY c.on_day'); $s->execute([(int)$u['id'], $today]); }
    catch (PDOException $e) { return []; }
    return array_values(array_filter($s->fetchAll(), fn($c) => $code === '' || strtoupper((string)$c['emp_code']) !== $code));
}
/** Celebrations today in the scope that have no card yet (for the home "Waiting for you"). */
function cel_today_missing(PDO $db, array $u): int {
    $today = date('Y-m-d'); $live = cel_live_map($db); $n = 0;
    foreach (cel_upcoming(cel_people($db, cel_scope($u)), $today, 0) as $e) if (!isset($live[cel_live_key($e['code'], $e['occasion'], $e['on'])])) $n++;
    return $n;
}
/** A private link → its card and wishes, or why not. Counts a view only when it opens. */
function cel_link_open(PDO $db, string $token, string $today): array {
    if (!preg_match('/^[A-Za-z0-9_-]{20,80}$/', $token)) return ['state' => 'bad'];
    $s = $db->prepare('SELECT * FROM cel_link WHERE token_hash = ?'); $s->execute([cel_token_hash($token)]); $l = $s->fetch();
    if (!$l) return ['state' => 'bad'];
    $c = cel_get($db, (int)$l['card_id']); if (!$c) return ['state' => 'bad'];
    $st = cel_link_state($l, $c, $today); if ($st !== 'ok') return ['state' => $st];
    $db->prepare('UPDATE cel_link SET views = views + 1 WHERE id = ?')->execute([(int)$l['id']]);
    return ['state' => 'ok', 'card' => $c, 'wishes' => cel_wishes($db, (int)$c['id'], true)];
}

/* ---------------- writes ---------------- */

function cel_save(PDO $db, array $u, int $id, array $in): int {
    $uid = (int)$u['id']; $scope = cel_scope($u);
    [$c, $err] = cel_card_input($in, date('Y-m-d')); if ($err) throw new RuntimeException($err);
    $code = strtoupper(cel_clean($in['emp_code'] ?? '', 32)); $branch = null;
    if ($code !== '') {
        $e = $db->prepare('SELECT branch_id FROM employee WHERE code = ?'); $e->execute([$code]); $row = $e->fetch();
        if (!$row) throw new RuntimeException('That employee is not on the list.');
        $branch = $row['branch_id'] !== null ? (int)$row['branch_id'] : null;
        if (!cel_in($scope, $branch)) throw new RuntimeException('That person is outside your branches.');
    }
    $key = cel_live_key($code, $c['occasion'], $c['on_day']);
    $wOpen = !empty($in['wishes_open']) ? 1 : 0; $wDays = (int)cel_settings()['wish_days'];
    $till = $wOpen ? date('Y-m-d', strtotime($c['on_day'] . " +$wDays days")) : null;
    try {
        if ($id) {
            $old = cel_get($db, $id); if (!$old || !cel_in($scope, $old['branch_id'] !== null ? (int)$old['branch_id'] : null)) throw new RuntimeException('Card not found.');
            if ($old['archived_at']) throw new RuntimeException('This card is archived.');
            $db->prepare('UPDATE cel_card SET occasion=?, emp_code=?, person_name=?, branch_id=?, on_day=?, years=?, title=?, design=?, opening=?, effect=?, message=?, signed=?, wishes_open=?, wishes_till=?, live_key=?, updated_by=?, updated_at=NOW() WHERE id=?')
               ->execute([$c['occasion'], $code, $c['person_name'], $branch, $c['on_day'], $c['years'], $c['title'], $c['design'], $c['opening'], $c['effect'], $c['message'], $c['signed'], $wOpen, $till, $key, $uid, $id]);
            audit($uid, 'cel_card_edit', '#' . $id); return $id;
        }
        $db->prepare('INSERT INTO cel_card (occasion, emp_code, person_name, branch_id, on_day, years, title, design, opening, effect, message, signed, wishes_open, wishes_till, live_key, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
           ->execute([$c['occasion'], $code, $c['person_name'], $branch, $c['on_day'], $c['years'], $c['title'], $c['design'], $c['opening'], $c['effect'], $c['message'], $c['signed'], $wOpen, $till, $key, $uid]);
    } catch (PDOException $e) {
        if (str_contains($e->getMessage(), 'uk_live')) throw new RuntimeException('This person already has a card for this occasion this year — open it from the list.');
        throw $e;
    }
    $id = (int)$db->lastInsertId(); audit($uid, 'cel_card_add', '#' . $id); return $id;
}
function cel_archive(PDO $db, array $u, int $id, string $reason): void {
    $c = cel_get($db, $id); if (!$c || !cel_in(cel_scope($u), $c['branch_id'] !== null ? (int)$c['branch_id'] : null)) throw new RuntimeException('Card not found.');
    $reason = cel_clean($reason, 255); if ($reason === '') throw new RuntimeException('Give the reason.');
    $db->prepare('UPDATE cel_card SET archived_at = NOW(), archived_by = ?, archive_reason = ?, live_key = NULL WHERE id = ? AND archived_at IS NULL')->execute([(int)$u['id'], $reason, $id]);
    audit((int)$u['id'], 'cel_card_archive', '#' . $id);
}
/** A new private link; returns the token (shown once — only its hash is kept). */
function cel_link_make(PDO $db, array $u, int $id): string {
    $c = cel_get($db, $id); if (!$c || $c['archived_at'] || !cel_in(cel_scope($u), $c['branch_id'] !== null ? (int)$c['branch_id'] : null)) throw new RuntimeException('Card not found.');
    $t = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
    $exp = date('Y-m-d', strtotime('+' . (int)cel_settings()['link_days'] . ' days'));
    $db->prepare('INSERT INTO cel_link (card_id, token_hash, expires, created_by) VALUES (?,?,?,?)')->execute([$id, cel_token_hash($t), $exp, (int)$u['id']]);
    audit((int)$u['id'], 'cel_link_make', '#' . $id); return $t;
}
function cel_link_withdraw(PDO $db, array $u, int $linkId): int {
    $s = $db->prepare('SELECT l.card_id, c.branch_id FROM cel_link l JOIN cel_card c ON c.id = l.card_id WHERE l.id = ?'); $s->execute([$linkId]); $r = $s->fetch();
    if (!$r || !cel_in(cel_scope($u), $r['branch_id'] !== null ? (int)$r['branch_id'] : null)) throw new RuntimeException('Link not found.');
    $db->prepare('UPDATE cel_link SET withdrawn_at = NOW(), withdrawn_by = ? WHERE id = ? AND withdrawn_at IS NULL')->execute([(int)$u['id'], $linkId]);
    audit((int)$u['id'], 'cel_link_withdraw', '#' . $linkId); return (int)$r['card_id'];
}
function cel_wish_add(PDO $db, array $u, int $cardId, string $text): bool {
    $c = cel_get($db, $cardId); if (!$c) throw new RuntimeException('Card not found.');
    $code = strtoupper(trim((string)($u['emp_code'] ?? '')));
    $flags = array_filter(preg_split('/\R/', (string)cel_settings()['flag_words']));
    [$t, $held, $err] = cel_wish_check($text, $code !== '' && strtoupper((string)$c['emp_code']) === $code, cel_wishes_open($c, date('Y-m-d')), $flags);
    if ($err) throw new RuntimeException($err);
    $day = $db->prepare('SELECT COUNT(*) FROM cel_wish WHERE user_id = ? AND created_at >= CURDATE()'); $day->execute([(int)$u['id']]);
    if ((int)$day->fetchColumn() >= 20) throw new RuntimeException('That is enough wishes for today.');
    try { $db->prepare('INSERT INTO cel_wish (card_id, user_id, author, text, held) VALUES (?,?,?,?,?)')->execute([$cardId, (int)$u['id'], (string)($u['name'] ?? ''), $t, $held ? 1 : 0]); }
    catch (PDOException $e) { if (str_contains($e->getMessage(), 'uk_one')) throw new RuntimeException('You have already written a wish on this card.'); throw $e; }
    audit((int)$u['id'], 'cel_wish', '#' . $cardId); return $held;
}
function cel_wish_set(PDO $db, array $u, int $wishId, bool $show): int {
    $s = $db->prepare('SELECT w.card_id, c.branch_id FROM cel_wish w JOIN cel_card c ON c.id = w.card_id WHERE w.id = ?'); $s->execute([$wishId]); $r = $s->fetch();
    if (!$r || !cel_in(cel_scope($u), $r['branch_id'] !== null ? (int)$r['branch_id'] : null)) throw new RuntimeException('Wish not found.');
    $db->prepare('UPDATE cel_wish SET shown = ?, held = 0, decided_by = ?, decided_at = NOW() WHERE id = ?')->execute([$show ? 1 : 0, (int)$u['id'], $wishId]);
    audit((int)$u['id'], $show ? 'cel_wish_show' : 'cel_wish_hide', '#' . $wishId); return (int)$r['card_id'];
}
