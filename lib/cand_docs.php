<?php
/**
 * Documents before the offer — part of the Candidate portal (ported from the reference build's candidate documents;
 * logic only, no data).
 *
 * HR (the portal's manage roles) asks one candidate for documents — which items, an optional "send by" date and a
 * message — and gets a fresh private link (the old one stops) to share, or emails it when email is set up. On their own
 * page the candidate uploads files for each item (PDF / JPEG / PNG / WebP by their own bytes) or — where allowed — says
 * it does not apply with a reason; types bank details (account twice, formats from the organisation's country, sealed,
 * only a masked hint shown); then **Send to HR**, which needs every required item. HR checks each item: **Verified** or
 * **Ask again** with a note. Verified items are copied once into the joiner's KYC: files as KYC documents, bank details
 * as a KYC change the KYC desk still verifies — never straight into verified values.
 *
 * Labels follow the organisation's country through the KYC packs (tax ID, national ID). Only the pictures of the
 * national ID are asked — never its number. Files live in the database; nothing is deleted (a file taken back is
 * switched off); log lines carry item names, never numbers.
 */
declare(strict_types=1);
require_once __DIR__ . '/candidates.php';
require_once __DIR__ . '/kyc.php';

const CD_KEYS = ['slips', 'bank', 'id_front', 'id_back', 'tax_id', 'edu_school', 'edu_grad', 'edu_pg', 'certs'];
const CD_FILES_TOTAL = 60;
const CD_STATES = ['' => 'Waiting', 'sent' => 'Sent', 'na' => 'Does not apply', 'verified' => 'Verified', 'redo' => 'Asked again'];
/** item => KYC document kind it becomes. */
const CD_TO_KYC = ['slips' => 'payslip', 'bank' => 'bank', 'id_front' => 'national_id', 'id_back' => 'national_id', 'tax_id' => 'tax_id',
                   'edu_school' => 'education', 'edu_grad' => 'education', 'edu_pg' => 'education', 'certs' => 'education'];
const CD_ICONS = ['slips' => 'receipt', 'bank' => 'bank', 'id_front' => 'person-vcard', 'id_back' => 'person-vcard-fill', 'tax_id' => 'credit-card-2-front',
                  'edu_school' => 'journal-text', 'edu_grad' => 'mortarboard', 'edu_pg' => 'mortarboard-fill', 'certs' => 'award'];
/** Bank fields the candidate types (KYC field keys). */
const CD_BANK_FIELDS = ['bank_holder', 'bank_name', 'bank_acct', 'bank_code'];

/* ---------------- pure ---------------- */

/** A KYC label without its note in brackets ("Aadhaar (last 4 digits kept)" → "Aadhaar"). */
function cd_plain(string $label): string { return trim((string)preg_replace('/\s*\(.*\)\s*$/', '', $label)); }

/** item => [label, help, required, may say "does not apply", most files] for a country. */
function cd_items(string $country): array {
    $tax = cd_plain(kyc_label('tax_id', $country)); $nid = cd_plain(kyc_label('national_id', $country));
    return [
        'slips'      => ['Salary slips — last 3 months', 'One file per month, or one PDF with all three.', true, true, 6],
        'bank'       => ['Cancelled cheque, passbook or bank statement', 'The page with your name and account details.', true, false, 2],
        'id_front'   => [$nid . ' card — front', 'A clear photo. A copy with most of the number hidden is fine.', true, false, 2],
        'id_back'    => [$nid . ' card — back', '', true, false, 2],
        'tax_id'     => [$tax . ' card', '', true, false, 2],
        'edu_school' => ['School-leaving certificate / marksheet', 'A diploma instead? Upload the diploma here.', true, false, 4],
        'edu_grad'   => ['Graduation — degree and marksheets', '', true, true, 8],
        'edu_pg'     => ['Post graduation — degree and marksheets', '', false, true, 8],
        'certs'      => ['Other certifications', '', false, true, 10],
    ];
}

/** Short names for chips. */
function cd_short(string $k, string $country): string {
    $nid = cd_plain(kyc_label('national_id', $country));
    return ['slips' => 'Salary slips', 'bank' => 'Bank', 'id_front' => $nid . ' front', 'id_back' => $nid . ' back', 'tax_id' => cd_plain(kyc_label('tax_id', $country)),
            'edu_school' => 'School', 'edu_grad' => 'Graduation', 'edu_pg' => 'Post graduation', 'certs' => 'Certifications'][$k] ?? $k;
}

/** The item keys HR picked, in the fixed order (none / unknown = $default). */
function cd_items_clean($in, array $default): array {
    $in = is_array($in) ? array_map('strval', $in) : [];
    $out = array_values(array_filter(CD_KEYS, fn($k) => in_array($k, $in, true)));
    return $out ?: array_values(array_intersect(CD_KEYS, $default)) ?: CD_KEYS;
}

/** What still stops "Send to HR": labels of required items with no file and no "does not apply", and the bank details. */
function cd_missing(array $state, bool $bankSaved, array $items): array {
    $m = [];
    foreach ($state as $k => $it) {
        if (!$items[$k][2] || $it['state'] === 'na' || $it['state'] === 'verified') continue;
        if (!$it['files'] || $it['state'] === 'redo') $m[] = $items[$k][0];
    }
    if (isset($state['bank']) && !$bankSaved) $m[] = 'Bank details';
    return $m;
}

/** Verified / total asked, and whether every required item is verified (or does not apply). */
function cd_progress(array $state, array $items): array {
    $ok = 0; $req = 0; $reqOk = 0;
    foreach ($state as $k => $it) {
        $done = $it['state'] === 'verified' || $it['state'] === 'na';
        if ($done) $ok++;
        if ($items[$k][2]) { $req++; if ($done) $reqOk++; }
    }
    return ['ok' => $ok, 'total' => count($state), 'all' => $req > 0 && $req === $reqOk];
}

/** Which verified files are still to copy into KYC: [[file id, kyc kind], …]; skipped = too big for KYC. */
function cd_kyc_plan(array $state, array $copied, int $max): array {
    $todo = []; $big = [];
    foreach ($state as $k => $it) {
        if ($it['state'] !== 'verified') continue;
        foreach ($it['files'] as $f) {
            if (in_array((int)$f['id'], $copied, true)) continue;
            if ((int)$f['size'] > $max) { $big[] = (string)$f['name']; continue; }
            $todo[] = [(int)$f['id'], CD_TO_KYC[$k]];
        }
    }
    return [$todo, $big];
}

/** Bank details: [clean values, error]. Account typed twice; formats from the country. */
function cd_bank_check(array $in, string $country): array {
    $o = [];
    foreach (CD_BANK_FIELDS as $k) {
        [$v, $e] = kyc_check($k, (string)($in[$k] ?? ''), $country);
        if ($e !== '') return [[], $e];
        if ($v === '') return [[], kyc_label($k, $country) . ': needed.'];
        $o[$k] = $v;
    }
    [$again] = kyc_check('bank_acct', (string)($in['bank_acct2'] ?? ''), $country);
    if ($again !== $o['bank_acct']) return [[], 'The two account numbers do not match.'];
    if (trim((string)($in['tax_id'] ?? '')) !== '') {
        [$v, $e] = kyc_check('tax_id', (string)$in['tax_id'], $country);
        if ($e !== '') return [[], $e];
        $o['tax_id'] = $v;
    }
    return [$o, ''];
}
function cd_bank_hint(array $v): string {
    return $v['bank_name'] . ' · ' . kyc_mask_one('bank_acct', $v['bank_acct']) . ' · ' . $v['bank_code'] . (isset($v['tax_id']) ? ' · ' . kyc_mask_one('tax_id', $v['tax_id']) : '');
}

/** The message that goes with the link. */
function cd_message(string $name, string $position, string $org, string $url, array $items, array $list, string $due, string $note): string {
    $first = explode(' ', trim($name))[0];
    $lines = array_map(fn($k) => '• ' . $items[$k][0] . ($items[$k][2] ? '' : ' (if any)'), $list);
    return "Dear $first,\n\nThank you for your time at the interview. Before we prepare your offer, please send these documents and your bank details"
        . ($position !== '' ? " for the $position position" : '') . ":\n\n" . implode("\n", $lines)
        . "\n\nUse this private link (please do not share it): $url"
        . ($due !== '' ? "\nPlease send them by " . date('j M Y', strtotime($due)) . '.' : '')
        . ($note !== '' ? "\n\n$note" : '') . "\n\nRegards,\nHR · $org";
}

/* ---------------- database ---------------- */

function cd_line($v, int $max): string { return mb_substr(trim((string)preg_replace('/\s+/u', ' ', strip_tags((string)$v))), 0, $max); }
function cd_country(): string { return kyc_country(); }
function cd_max(): int { return (int)cand_settings()['doc_file_mb'] * 1024 * 1024; }

function cd_req(PDO $db, int $id): ?array {
    $s = $db->prepare('SELECT * FROM cand_doc_req WHERE access_id = ?'); $s->execute([$id]);
    $r = $s->fetch();
    if (!$r) return null;
    $r['list'] = cd_items_clean(explode(',', (string)$r['items']), cand_settings()['doc_items']);
    return $r;
}

/** HR asks for documents (or changes what is asked). New link; returns [token, mail: sent | queued | off | no]. */
function cd_ask(PDO $db, array $u, int $id, array $in): array {
    cand_need($u);
    $x = cand_get($db, $id);
    if (!$x || $x['ended_at'] !== null) throw new RuntimeException('This access has ended.');
    $list = cd_items_clean($in['items'] ?? [], cand_settings()['doc_items']);
    $due = trim((string)($in['due'] ?? ''));
    if ($due !== '') {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $due);
        if (!$d || $d->format('Y-m-d') !== $due || $due < date('Y-m-d')) throw new RuntimeException('"Send by" must be today or later.');
    }
    $note = cd_line($in['note'] ?? '', 500);
    $db->prepare('INSERT INTO cand_doc_req (access_id, items, due, note, asked_by, asked_at) VALUES (?,?,?,?,?,NOW())
                  ON DUPLICATE KEY UPDATE items = VALUES(items), due = VALUES(due), note = VALUES(note), asked_by = VALUES(asked_by), asked_at = NOW()')
       ->execute([$id, implode(',', $list), $due ?: null, $note, (int)$u['id']]);
    cand_log($db, $id, (int)$u['id'], 'doc_ask', implode(', ', $list));
    audit((int)$u['id'], 'cand_docs_ask', '#' . $id . ' items:' . count($list));
    $tok = cand_new_link($db, $u, $id);
    $mail = !empty($in['mail']) ? cd_mail($db, $u, cand_get($db, $id), $tok, $list, $due, $note) : 'no';
    return [$tok, $mail];
}

/** Email the link to the candidate when email is set up. Never throws. */
function cd_mail(PDO $db, array $u, array $x, string $tok, array $list, string $due, string $note): string {
    try {
        if (!module_on('email')) return 'off';
        require_once __DIR__ . '/mail.php';
        if (!mail_can_send()) return 'off';
        $url = wn_site_url() . 'modules/candidates/portal.php?t=' . $tok;
        $text = cd_message((string)$x['name'], (string)($x['req_title'] ?? ''), (string)org('name'), $url, cd_items(cd_country()), $list, $due, $note);
        $mid = mail_queue($db, ['to' => (string)$x['email'], 'subject' => 'Documents for your offer — ' . org('name'),
                                'text' => $text, 'html' => mail_html($text, 'Documents for your offer', (string)org('name'))], 'notice', 'cand:' . (int)$x['id'], (int)$u['id']);
        $r = mail_drain($db, [$mid]);
        cand_log($db, (int)$x['id'], (int)$u['id'], 'doc_mail', 'Link emailed');
        return !empty($r['sent']) ? 'sent' : 'queued';
    } catch (Throwable $e) { return 'off'; }
}

/** item => ['state', 'na_why', 'hr_note', 'files' => [id, name, mime, size, uploaded_at]] for the items asked. */
function cd_state(PDO $db, int $id): array {
    $req = cd_req($db, $id);
    if (!$req) return [];
    $out = [];
    foreach ($req['list'] as $k) $out[$k] = ['state' => '', 'na_why' => '', 'hr_note' => '', 'files' => []];
    $s = $db->prepare('SELECT * FROM cand_doc_item WHERE access_id = ?'); $s->execute([$id]);
    foreach ($s->fetchAll() as $r) if (isset($out[$r['item']])) {
        $out[$r['item']]['state'] = (string)$r['state']; $out[$r['item']]['na_why'] = (string)$r['na_why']; $out[$r['item']]['hr_note'] = (string)$r['hr_note'];
    }
    $s = $db->prepare('SELECT id, item, name, mime, size, uploaded_at FROM cand_doc_file WHERE access_id = ? AND off_at IS NULL ORDER BY id'); $s->execute([$id]);
    foreach ($s->fetchAll() as $f) if (isset($out[$f['item']])) $out[$f['item']]['files'][] = $f;
    return $out;
}

function cd_set(PDO $db, int $id, string $item, array $vals): void {
    $db->prepare('INSERT INTO cand_doc_item (access_id, item) VALUES (?,?) ON DUPLICATE KEY UPDATE item = item')->execute([$id, $item]);
    $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($vals)));
    $db->prepare("UPDATE cand_doc_item SET $set, updated_at = NOW() WHERE access_id = ? AND item = ?")->execute([...array_values($vals), $id, $item]);
}
function cd_asked(PDO $db, int $id, string $item): array {
    $req = cd_req($db, $id);
    if (!$req) throw new RuntimeException('HR has not asked for documents yet.');
    if (!in_array($item, $req['list'], true)) throw new RuntimeException('Choose a document from the list.');
    return $req;
}

/** The candidate adds files to one item. $files: [[name, bytes], …]. Returns how many were added. */
function cd_add_files(PDO $db, array $x, string $item, array $files): int {
    $id = (int)$x['id']; cd_asked($db, $id, $item);
    $items = cd_items(cd_country()); $st = cd_state($db, $id)[$item]; $max = cd_max();
    if ($st['state'] === 'verified') throw new RuntimeException('HR has already verified this document.');
    if (!$files) throw new RuntimeException('Choose a file.');
    if (count($st['files']) + count($files) > $items[$item][4]) throw new RuntimeException('Up to ' . $items[$item][4] . ' files for "' . $items[$item][0] . '". Take one back first.');
    $s = $db->prepare('SELECT COUNT(*) FROM cand_doc_file WHERE access_id = ?'); $s->execute([$id]);
    if ((int)$s->fetchColumn() + count($files) > CD_FILES_TOTAL) throw new RuntimeException('Too many files sent. Please contact HR.');
    foreach ($files as [, $bytes]) {
        if ($bytes === '' || strlen($bytes) > $max) throw new RuntimeException('Each file up to ' . (int)cand_settings()['doc_file_mb'] . ' MB.');
        if (kyc_doc_mime($bytes) === null) throw new RuntimeException('Files: a PDF or a photo (JPEG, PNG, WebP).');
    }
    foreach ($files as [$name, $bytes]) {
        $clean = mb_substr((string)preg_replace('/[^\pL\pN ._()-]/u', '_', basename((string)$name)) ?: 'file', 0, 200);
        $db->prepare('INSERT INTO cand_doc_file (access_id, item, name, mime, size, sha256, data) VALUES (?,?,?,?,?,?,?)')
           ->execute([$id, $item, $clean, kyc_doc_mime($bytes), strlen($bytes), hash('sha256', $bytes), $bytes]);
    }
    cd_set($db, $id, $item, ['state' => 'sent', 'na_why' => '']);
    cand_log($db, $id, null, 'doc_file', $item . ': ' . count($files) . ' file(s)');
    return count($files);
}

/** Read the files of one upload field ($_FILES['f']) into [[name, bytes], …]. */
function cd_uploads(?array $f): array {
    $out = [];
    if (!$f) return $out;
    $names = (array)$f['name']; $tmps = (array)$f['tmp_name']; $errs = (array)$f['error'];
    foreach ($tmps as $i => $tmp) {
        if ((int)($errs[$i] ?? 4) === UPLOAD_ERR_NO_FILE) continue;
        if ((int)$errs[$i] !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) throw new RuntimeException('A file did not arrive. Please try again.');
        $out[] = [(string)$names[$i], (string)file_get_contents($tmp)];
        @unlink($tmp);
    }
    return $out;
}

/** The candidate takes back one of their files (kept, switched off) while the item is not verified. */
function cd_file_off(PDO $db, array $x, int $fileId): void {
    $id = (int)$x['id'];
    $s = $db->prepare('SELECT item FROM cand_doc_file WHERE id = ? AND access_id = ? AND off_at IS NULL'); $s->execute([$fileId, $id]);
    $item = $s->fetchColumn();
    if ($item === false) throw new RuntimeException('File not found.');
    $st = cd_state($db, $id)[$item] ?? null;
    if (($st['state'] ?? '') === 'verified') throw new RuntimeException('HR has already verified this document.');
    $db->prepare('UPDATE cand_doc_file SET off_at = NOW() WHERE id = ?')->execute([$fileId]);
    if (count($st['files'] ?? []) <= 1 && ($st['state'] ?? '') === 'sent') cd_set($db, $id, (string)$item, ['state' => '']);
    cand_log($db, $id, null, 'doc_off', $item . ': a file taken back');
}

/** The candidate says an item does not apply (only where allowed), with a reason. */
function cd_na(PDO $db, array $x, string $item, string $why): void {
    $id = (int)$x['id']; cd_asked($db, $id, $item); $items = cd_items(cd_country());
    if (!$items[$item][3]) throw new RuntimeException('"' . $items[$item][0] . '" is needed.');
    $why = cd_line($why, 200);
    if ($why === '') throw new RuntimeException('Say why it does not apply (for example: first job).');
    if ((cd_state($db, $id)[$item]['state'] ?? '') === 'verified') throw new RuntimeException('HR has already verified this document.');
    cd_set($db, $id, $item, ['state' => 'na', 'na_why' => $why]);
    cand_log($db, $id, null, 'doc_na', $item . ': does not apply');
}

/** The candidate saves bank details (sealed). Returns the masked hint. */
function cd_bank_save(PDO $db, array $x, array $in): string {
    $id = (int)$x['id']; cd_asked($db, $id, 'bank');
    [$v, $e] = cd_bank_check($in, cd_country());
    if ($e !== '') throw new RuntimeException($e);
    $hint = cd_bank_hint($v);
    $db->prepare('INSERT INTO cand_bank (access_id, box, hint, saved_at) VALUES (?,?,?,NOW()) ON DUPLICATE KEY UPDATE box = VALUES(box), hint = VALUES(hint), saved_at = NOW()')
       ->execute([$id, seal(json_encode($v)), $hint]);
    cand_log($db, $id, null, 'doc_bank', 'Bank details saved');   // never the numbers
    return $hint;
}
function cd_bank(PDO $db, int $id): ?array {
    $s = $db->prepare('SELECT hint, saved_at, box FROM cand_bank WHERE access_id = ?'); $s->execute([$id]);
    return $s->fetch() ?: null;
}

/** "Send to HR": every required item there. The HR login that gave access is told. */
function cd_submit(PDO $db, array $x): void {
    $id = (int)$x['id'];
    if (!cd_req($db, $id)) throw new RuntimeException('HR has not asked for documents yet.');
    $miss = cd_missing(cd_state($db, $id), cd_bank($db, $id) !== null, cd_items(cd_country()));
    if ($miss) throw new RuntimeException('Still needed: ' . implode(', ', $miss) . '.');
    $db->prepare('UPDATE cand_doc_req SET sent_at = NOW() WHERE access_id = ?')->execute([$id]);
    cand_log($db, $id, null, 'doc_submit', 'Documents sent to HR');
    cand_tell_hr($db, $x, 'sent the documents for the offer');
}

/** HR checks one item: 'verified' or 'redo' (note needed). */
function cd_decide(PDO $db, array $u, int $id, string $item, string $how, string $note): void {
    cand_need($u);
    if (!cand_get($db, $id)) throw new RuntimeException('Not found.');
    cd_asked($db, $id, $item);
    $note = cd_line($note, 300);
    if (!in_array($how, ['verified', 'redo'], true)) throw new RuntimeException('Choose Verified or Ask again.');
    $st = cd_state($db, $id)[$item];
    if ($how === 'verified' && !$st['files'] && $st['state'] !== 'na' && !($item === 'bank' && cd_bank($db, $id))) throw new RuntimeException('Nothing has been sent for this yet.');
    if ($how === 'redo' && $note === '') throw new RuntimeException('Say what is wrong, so the candidate can send it again.');
    cd_set($db, $id, $item, ['state' => $how, 'hr_note' => $note, 'hr_by' => (int)$u['id'], 'hr_at' => date('Y-m-d H:i:s')]);
    cand_log($db, $id, (int)$u['id'], 'doc_check', $item . ': ' . ($how === 'verified' ? 'verified' : 'asked again'));
}

/** Live accesses with documents sent and waiting for HR's check. */
function cd_waiting(PDO $db): int {
    return (int)$db->query("SELECT COUNT(DISTINCT i.access_id) FROM cand_doc_item i JOIN cand_access x ON x.id = i.access_id WHERE i.state = 'sent' AND x.ended_at IS NULL")->fetchColumn();
}

/** Documents state of every access in one read: id => [total, done, sent, redo, sent_at]. */
function cd_overview(PDO $db): array {
    $out = [];
    foreach ($db->query('SELECT access_id, items, sent_at FROM cand_doc_req') as $r)
        $out[(int)$r['access_id']] = ['total' => count(array_filter(explode(',', (string)$r['items']))), 'done' => 0, 'sent' => 0, 'redo' => 0, 'sent_at' => $r['sent_at']];
    foreach ($db->query('SELECT access_id, state FROM cand_doc_item') as $r) {
        $o = &$out[(int)$r['access_id']]; if ($o === null) { unset($o); continue; }
        if (in_array($r['state'], ['verified', 'na'], true)) $o['done']++; elseif ($r['state'] === 'sent') $o['sent']++; elseif ($r['state'] === 'redo') $o['redo']++;
        unset($o);
    }
    return $out;
}

/** HR / the candidate opens one file. The candidate only their own. Sandboxed. */
function cd_file_send(PDO $db, int $accessId, int $fileId): void {
    $s = $db->prepare('SELECT name, mime, data FROM cand_doc_file WHERE id = ? AND access_id = ? AND off_at IS NULL'); $s->execute([$fileId, $accessId]);
    $f = $s->fetch();
    if (!$f) { http_response_code(404); exit('Not found'); }
    header('Content-Type: ' . $f['mime']);
    header('Content-Disposition: inline; filename="' . rawurlencode((string)$f['name']) . '"');
    header("Content-Security-Policy: sandbox; default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'");
    header('X-Content-Type-Options: nosniff'); header('Cache-Control: no-store');
    echo $f['data']; exit;
}

/**
 * Copy what HR verified into an employee's KYC: files as KYC documents (each once), saved bank details as a KYC change
 * waiting on the KYC desk (once per saved version). Needs the KYC desk right and the employee in branch scope.
 * Returns ['files' => n, 'big' => [names], 'bank' => bool].
 */
function cd_to_kyc(PDO $db, array $u, int $id, string $code): array {
    cand_need($u);
    if (!kyc_is_hr($u)) throw new RuntimeException('Only the KYC desk copies documents into KYC.');
    $code = strtoupper(trim($code));
    $emp = $code !== '' ? emp_by_code($db, $code) : null;
    if (!$emp) throw new RuntimeException('Give the employee code of the joiner.');
    if (!emp_in_scope($u, $emp)) throw new RuntimeException('This person is outside your branches.');
    $state = cd_state($db, $id);
    $c = $db->prepare('SELECT file_id FROM cand_doc_kyc WHERE access_id = ?'); $c->execute([$id]);
    [$todo, $big] = cd_kyc_plan($state, array_map('intval', $c->fetchAll(PDO::FETCH_COLUMN)), KYC_DOC_MAX);
    $bank = cd_bank($db, $id); $sendBank = false;
    if ($bank && ($state['bank']['state'] ?? '') === 'verified') {
        $b = $db->prepare('SELECT 1 FROM cand_bank_kyc WHERE access_id = ? AND box_sha = ?'); $b->execute([$id, hash('sha256', (string)$bank['box'])]);
        $sendBank = !$b->fetchColumn();
    }
    if (!$todo && !$sendBank) return ['files' => 0, 'big' => $big, 'bank' => false];
    $db->beginTransaction();
    try {
        $get = $db->prepare('SELECT data, mime FROM cand_doc_file WHERE id = ?');
        $mark = $db->prepare('INSERT INTO cand_doc_kyc (file_id, access_id, emp_code, doc_id, by_user) VALUES (?,?,?,?,?)');
        foreach ($todo as [$fid, $kind]) {
            $get->execute([$fid]); $f = $get->fetch();
            $doc = kyc_doc_add($db, $code, $kind, (string)$f['data'], (string)$f['mime'], (int)$u['id']);
            $mark->execute([$fid, $id, $code, $doc, (int)$u['id']]);
        }
        if ($sendBank) {
            $vals = json_decode(unseal((string)$bank['box']), true) ?: [];
            $db->prepare("INSERT INTO employee_kyc_change (user_id, emp_code, branch_id, box, hints, status) VALUES (0,?,?,?,?,'hr')")
               ->execute([$code, $emp['branch_id'], seal(json_encode($vals)), json_encode(kyc_hints($vals))]);
            $db->prepare('INSERT INTO cand_bank_kyc (access_id, box_sha, emp_code, change_id, by_user) VALUES (?,?,?,?,?)')
               ->execute([$id, hash('sha256', (string)$bank['box']), $code, (int)$db->lastInsertId(), (int)$u['id']]);
        }
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    cand_log($db, $id, (int)$u['id'], 'doc_kyc', 'Copied to KYC of ' . $code . ': ' . count($todo) . ' file(s)' . ($sendBank ? ', bank details to verify' : ''));
    audit((int)$u['id'], 'cand_docs_kyc', '#' . $id . ' ' . $code . ' files:' . count($todo) . ' bank:' . ($sendBank ? 1 : 0));
    return ['files' => count($todo), 'big' => $big, 'bank' => $sendBank];
}
