<?php
// Recruitment — structured reference checks and the gate they put before an offer. The team contacts referees itself and
// records the answer here; nothing is sent. The gate is off until settings ask for a number of references (refs_min).
declare(strict_types=1);

const RCR_VERDICTS = ['yes' => 'Recommends', 'res' => 'With reservations', 'no' => 'Does not recommend'];
const RCR_RELATIONS = ['manager' => 'Reporting manager', 'peer' => 'Colleague', 'report' => 'Reported to them', 'client' => 'Client / customer', 'other' => 'Other'];
const RCR_REHIRE = ['yes' => 'Would work with them again', 'no' => 'Would not', 'unsure' => 'Not sure'];

/** What stops an offer: too few completed references, or one that does not recommend. [] = nothing. Pure. */
function rcr_gate(int $min, array $refs): array {
    if ($min < 1) return [];
    $done = array_filter($refs, fn($r) => ($r['status'] ?? '') === 'done' && empty($r['off_at']));
    $o = [];
    if (count($done) < $min) $o[] = "$min completed reference check" . ($min > 1 ? 's are' : ' is') . ' needed before an offer (' . count($done) . ' done).';
    if (array_filter($done, fn($r) => ($r['verdict'] ?? '') === 'no')) $o[] = 'A referee does not recommend this person.';
    return $o;
}

/** Clean one reference. Pure. A completed one needs the verdict and the candidate's consent. */
function rcr_check(array $in): array {
    $t = fn(string $k, int $n) => mb_substr(trim((string)preg_replace('/\s+/u', ' ', strip_tags((string)($in[$k] ?? '')))), 0, $n);
    $r = ['referee' => $t('referee', 120), 'relation' => isset(RCR_RELATIONS[$in['relation'] ?? '']) ? (string)$in['relation'] : 'other', 'company' => $t('company', 120),
          'contact' => $t('contact', 160), 'rehire' => isset(RCR_REHIRE[$in['rehire'] ?? '']) ? (string)$in['rehire'] : '',
          'verdict' => isset(RCR_VERDICTS[$in['verdict'] ?? '']) ? (string)$in['verdict'] : '', 'notes' => $t('notes', 2000),
          'status' => ($in['status'] ?? '') === 'done' ? 'done' : 'asked', 'consent' => empty($in['consent']) ? 0 : 1];
    if ($r['referee'] === '') throw new InvalidArgumentException('Give the referee\'s name.');
    if ($r['status'] === 'done' && $r['verdict'] === '') throw new InvalidArgumentException('Pick what the referee said overall.');
    if ($r['status'] === 'done' && !$r['consent']) throw new InvalidArgumentException('Tick that the candidate agreed to this check.');
    return $r;
}

function rcr_list(PDO $db, int $cid): array {
    $s = $db->prepare('SELECT r.*, u.name AS by_name FROM rc_reference r LEFT JOIN users u ON u.id = r.taken_by WHERE r.candidate_id = ? ORDER BY r.off_at IS NOT NULL, r.id');
    $s->execute([$cid]); return $s->fetchAll();
}

/** Add a reference, or change a live one of this candidate. */
function rcr_save(PDO $db, array $u, int $cid, int $id, array $in): void {
    rc_need($u, 'manage');
    $c = rc_cand_get($db, $cid);
    if (!$c || $c['removed_at'] !== null) throw new RuntimeException('Candidate not found.');
    $r = rcr_check($in); $r['taken_by'] = (int)$u['id'];
    if ($id) {
        $s = $db->prepare('SELECT id FROM rc_reference WHERE id = ? AND candidate_id = ? AND off_at IS NULL'); $s->execute([$id, $cid]);
        if (!$s->fetchColumn()) throw new RuntimeException('Reference not found.');
        $db->prepare('UPDATE rc_reference SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($r))) . ' WHERE id = ?')->execute([...array_values($r), $id]);
    } else {
        $db->prepare('INSERT INTO rc_reference (candidate_id, ' . implode(', ', array_keys($r)) . ') VALUES (?' . str_repeat(', ?', count($r)) . ')')->execute([$cid, ...array_values($r)]);
        $id = (int)$db->lastInsertId();
    }
    rc_log($db, 'cand', $cid, 'reference', (int)$u['id'], '#' . $id . ' ' . $r['status']);
    audit((int)$u['id'], 'rc_reference', '#' . $cid . ' ref ' . $id);
}

function rcr_off(PDO $db, array $u, int $cid, int $id, string $reason): void {
    rc_need($u, 'manage');
    if (trim($reason) === '') throw new RuntimeException('Say why.');
    $s = $db->prepare('UPDATE rc_reference SET off_at = NOW(), off_by = ?, off_reason = ? WHERE id = ? AND candidate_id = ? AND off_at IS NULL');
    $s->execute([(int)$u['id'], rc_text($reason, 300), $id, $cid]);
    if (!$s->rowCount()) throw new RuntimeException('Reference not found.');
    rc_log($db, 'cand', $cid, 'reference_off', (int)$u['id'], '#' . $id);
}

/** What stops an offer for this candidate now, by the settings. */
function rcr_blockers(PDO $db, int $cid): array {
    $min = (int)rc_settings()['refs_min'];
    return $min < 1 ? [] : rcr_gate($min, rcr_list($db, $cid));
}
