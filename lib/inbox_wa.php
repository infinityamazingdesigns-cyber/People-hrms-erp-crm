<?php
// Inbox → WhatsApp, the chat screen (WhatsApp Web-like): chat list + conversation as JSON for assets/inbox-wa.js,
// media opened from Meta when clicked (never kept), read receipts when a chat is opened, approved templates once the
// 24-hour window has closed, each login's own quick replies, and who a number belongs to — only records this login may
// already open. Everything is the login's own (ib_me()); every outside call goes through ib_http() (injectable).
declare(strict_types=1);
require_once __DIR__ . '/inbox.php';

const IB_WA_MEDIA_MAX = 25 * 1024 * 1024;
const IB_WA_INLINE = ['image/jpeg', 'image/png', 'image/webp', 'audio/ogg', 'audio/mpeg', 'audio/aac', 'audio/mp4', 'audio/amr', 'video/mp4', 'video/3gpp', 'application/pdf'];
const IB_WA_QUICK_MAX = 100;
const IB_WA_TPL_VARS = 10;

/* ---------------- pure ---------------- */

/** How a message's ticks read: sent / delivered / read / failed / '' (incoming or not known). Pure. */
function ib_wa_tick(array $m): string {
    if (($m['dir'] ?? '') !== 'out') return '';
    $s = (string)($m['status'] ?? '');
    return in_array($s, ['sent', 'delivered', 'read', 'failed'], true) ? $s : 'sent';
}
/** Seconds left in the 24-hour window (0 = closed). Pure. */
function ib_wa_left(array $thread, int $now): int {
    $last = 0; foreach ($thread as $m) if (($m['dir'] ?? '') === 'in') $last = max($last, (int)$m['ts']);
    return $last > 0 ? max(0, IB_WA_WINDOW - ($now - $last)) : 0;
}
/** A message as the browser gets it (no Meta ids, no other login). Pure. */
function ib_wa_view(array $m): array {
    return ['id' => (int)$m['id'], 'dir' => (string)$m['dir'], 'src' => (string)$m['src'], 'type' => (string)$m['type'], 'body' => (string)$m['body'],
            'ts' => (int)$m['ts'], 'tick' => ib_wa_tick($m), 'media' => ($m['media_id'] ?? '') !== '', 'mime' => (string)($m['mime'] ?? ''), 'fname' => (string)($m['fname'] ?? '')];
}
/** Serve a media file inline only for these types; anything else downloads. Pure. */
function ib_wa_inline(string $mime): bool { return in_array(strtolower($mime), IB_WA_INLINE, true); }
/**
 * Meta's template list → the ones this screen can send: approved, no media / location header, body variables counted.
 * Each: name, lang, category, body, vars, header (text, no variables). Pure.
 */
function ib_wa_tpl_parse(array $j): array {
    $o = [];
    foreach ($j['data'] ?? [] as $t) {
        if (($t['status'] ?? '') !== 'APPROVED') continue;
        $body = ''; $head = ''; $ok = true; $vars = 0;
        foreach ($t['components'] ?? [] as $c) {
            $type = strtoupper((string)($c['type'] ?? ''));
            if ($type === 'BODY') { $body = (string)($c['text'] ?? ''); preg_match_all('/\{\{(\d+)\}\}/', $body, $mm); $vars = $mm[1] ? max(array_map('intval', $mm[1])) : 0; }
            elseif ($type === 'HEADER') { if (strtoupper((string)($c['format'] ?? 'TEXT')) !== 'TEXT' || str_contains((string)($c['text'] ?? ''), '{{')) $ok = false; else $head = (string)($c['text'] ?? ''); }
            elseif ($type === 'BUTTONS') { foreach ($c['buttons'] ?? [] as $bt) if (str_contains((string)($bt['url'] ?? ''), '{{')) $ok = false; }
        }
        if (!$ok || $body === '' || $vars > IB_WA_TPL_VARS || !preg_match('/^[a-z0-9_]{1,512}$/', (string)($t['name'] ?? ''))) continue;
        $o[] = ['name' => (string)$t['name'], 'lang' => (string)($t['language'] ?? 'en'), 'category' => (string)($t['category'] ?? ''), 'body' => $body, 'head' => $head, 'vars' => $vars];
    }
    usort($o, fn($a, $b) => [$a['name'], $a['lang']] <=> [$b['name'], $b['lang']]);
    return $o;
}
/** Fill {{1}}… with the typed values; every value needed, none over 1,000 characters or with new lines / 4+ spaces (Meta's rule). Pure. */
function ib_wa_tpl_fill(array $tpl, array $vals): array {
    $v = [];
    for ($i = 1; $i <= (int)$tpl['vars']; $i++) {
        $x = trim((string)($vals[$i - 1] ?? ''));
        if ($x === '') return ['', [], 'Fill in value ' . $i . '.'];
        if (mb_strlen($x) > 1000 || preg_match('/[\r\n\t]| {4,}/', $x)) return ['', [], 'Value ' . $i . ' cannot have new lines, tabs or long spaces.'];
        $v[] = $x;
    }
    $text = preg_replace_callback('/\{\{(\d+)\}\}/', fn($m) => $v[(int)$m[1] - 1] ?? $m[0], (string)$tpl['body']);
    return [($tpl['head'] !== '' ? $tpl['head'] . "\n" : '') . $text, $v, ''];
}
/** Quick reply input. Pure. */
function ib_wa_quick_check(string $short, string $text): array {
    $s = strtolower(trim($short, " /\t")); $t = trim(str_replace("\r", '', $text));
    if (!preg_match('/^[a-z0-9_-]{1,30}$/', $s)) return ['', '', 'A shortcut is letters, digits, - or _ (up to 30).'];
    if ($t === '' || mb_strlen($t) > 1000) return ['', '', 'The reply text is 1 to 1,000 characters.'];
    return [$s, $t, ''];
}
/** Last 10 digits, for matching numbers stored in different shapes. Pure. */
function ib_wa_key(string $n): string { $d = preg_replace('/\D/', '', $n) ?? ''; return strlen($d) >= 10 ? substr($d, -10) : ''; }

/* ---------------- reads ---------------- */

/** Chats with the last message's direction and tick (for the list). */
function ib_wa_chat_list(PDO $db): array {
    $chats = ib_wa_chats($db);
    if (!$chats) return [];
    $s = $db->prepare('SELECT peer, dir, status FROM ib_wa_msg WHERE uid = ? AND id IN (SELECT MAX(id) FROM ib_wa_msg WHERE uid = ? GROUP BY peer)');
    $s->execute([ib_me(), ib_me()]); $last = [];
    foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) $last[$r['peer']] = ib_wa_tick($r);
    return array_map(fn($c) => $c + ['tick' => $last[$c['peer']] ?? ''], $chats);
}
/** One conversation as JSON-ready data; marks it seen and sends one read receipt for the newest unread message. */
function ib_wa_thread_view(PDO $db, string $peer, ?callable $t = null): array {
    $peer = ib_wa_num($peer); if ($peer === '') return ['peer' => '', 'msgs' => []];
    $u = $db->prepare("SELECT mid FROM ib_wa_msg WHERE uid = ? AND peer = ? AND dir = 'in' AND seen = 0 AND read_sent = 0 ORDER BY ts DESC, id DESC LIMIT 1"); $u->execute([ib_me(), $peer]);
    $toRead = (string)($u->fetchColumn() ?: '');
    $th = ib_wa_thread($db, $peer);
    if ($toRead !== '') ib_wa_mark_read($db, $toRead, $t);
    $n = $db->prepare("SELECT MAX(name) FROM ib_wa_msg WHERE uid = ? AND peer = ? AND name <> ''"); $n->execute([ib_me(), $peer]);
    return ['peer' => $peer, 'name' => (string)($n->fetchColumn() ?: ''), 'left' => ib_wa_left($th, time()), 'msgs' => array_map('ib_wa_view', $th)];
}
/** Who a number is, among the records this login may already open (name + where to open it). */
function ib_wa_who(PDO $db, array $u, string $peer): array {
    $k = ib_wa_key($peer); if ($k === '') return [];
    $o = [];
    try {
        if (module_allowed($u, 'employees')) {
            require_once __DIR__ . '/employees.php';
            $s = $db->prepare("SELECT id, name, designation, branch_id FROM employee WHERE active = 1 AND RIGHT(REGEXP_REPLACE(work_phone, '[^0-9]', ''), 10) = ? LIMIT 3"); $s->execute([$k]);
            foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $e) if (emp_in_scope($u, $e)) $o[] = ['kind' => 'Employee', 'name' => $e['name'], 'note' => (string)$e['designation'], 'url' => 'modules/employees/index.php?e=' . (int)$e['id']];
        }
    } catch (Throwable $e) {}
    try {
        if (module_allowed($u, 'recruitment')) {
            $s = $db->prepare("SELECT id, name FROM rc_candidate WHERE phone_key = ? ORDER BY id DESC LIMIT 3"); $s->execute([$k]);
            foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $c) $o[] = ['kind' => 'Candidate', 'name' => $c['name'], 'note' => '', 'url' => 'modules/recruitment/index.php?view=cand&id=' . (int)$c['id']];
        }
    } catch (Throwable $e) {}
    try {
        if (module_allowed($u, 'crm')) {
            require_once __DIR__ . '/crm.php';
            $s = $db->prepare("SELECT DISTINCT c.* FROM crm_phone p JOIN crm_customer c ON c.id = p.customer_id WHERE p.active = 1 AND c.status = 'active' AND RIGHT(REGEXP_REPLACE(p.number, '[^0-9]', ''), 10) = ? LIMIT 3"); $s->execute([$k]);
            foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $c) if (crm_can($u, $c)) $o[] = ['kind' => 'Customer', 'name' => $c['name'], 'note' => (string)$c['category'], 'url' => 'modules/crm/index.php?view=cust&id=' . (int)$c['id']];
        }
    } catch (Throwable $e) {}
    return $o;
}
function ib_wa_quick_list(PDO $db): array { $s = $db->prepare('SELECT id, shortcut, text FROM ib_wa_quick WHERE uid = ? AND active = 1 ORDER BY shortcut'); $s->execute([ib_me()]); return $s->fetchAll(PDO::FETCH_ASSOC); }

/* ---------------- outside calls ---------------- */

function ib_wa_auth(PDO $db): array {
    $c = ib_conn($db, 'wa'); $S = ib_secret($db, 'wa');
    if (!$c['connected'] || ($S['token'] ?? '') === '' || ($c['info']['phone_id'] ?? '') === '') throw new RuntimeException('WhatsApp is not connected yet');
    return [$c, $S['token']];
}
/** Tell WhatsApp the customer's message was read (blue ticks on their side). Best effort; never on a staging copy. */
function ib_wa_mark_read(PDO $db, string $mid, ?callable $t = null): bool {
    if (is_stage()) return false;
    try {
        [$c, $tok] = ib_wa_auth($db);
        ib_json(($t ?? 'ib_http')('POST', ib_graph($c['info']['phone_id'] . '/messages'), ['Authorization: Bearer ' . $tok, 'Content-Type: application/json'],
            json_encode(['messaging_product' => 'whatsapp', 'status' => 'read', 'message_id' => $mid])), 'WhatsApp');
        $db->prepare('UPDATE ib_wa_msg SET read_sent = 1 WHERE uid = ? AND mid = ?')->execute([ib_me(), $mid]);
        return true;
    } catch (Throwable $e) { return false; }
}
/** A message's file, fetched from Meta now (not kept): [bytes, mime, file name]. Own messages only. */
function ib_wa_media_get(PDO $db, int $id, ?callable $t = null): array {
    $t ??= 'ib_http';
    $s = $db->prepare("SELECT media_id, mime, fname, type FROM ib_wa_msg WHERE uid = ? AND id = ? AND media_id <> ''"); $s->execute([ib_me(), $id]); $m = $s->fetch(PDO::FETCH_ASSOC);
    if (!$m) throw new RuntimeException('Not found');
    [, $tok] = ib_wa_auth($db);
    $j = ib_json($t('GET', ib_graph($m['media_id']), ['Authorization: Bearer ' . $tok]), 'WhatsApp');
    $url = (string)($j['url'] ?? '');
    if ($url === '' || !preg_match('#^https://[a-z0-9.-]+\.(fbsbx|facebook|whatsapp)\.(com|net)/#i', $url)) throw new RuntimeException('WhatsApp gave no file address');
    if ((int)($j['file_size'] ?? 0) > IB_WA_MEDIA_MAX) throw new RuntimeException('The file is too large to open here — open it on the phone');
    $r = $t('GET', $url, ['Authorization: Bearer ' . $tok]);
    if ((int)$r['code'] !== 200 || $r['body'] === '' || strlen($r['body']) > IB_WA_MEDIA_MAX) throw new RuntimeException('WhatsApp did not send the file (it may have expired)');
    $mime = (string)($j['mime_type'] ?? $m['mime']); $mime = preg_match('#^[a-z]+/[A-Za-z0-9.+-]+#', $mime, $mm) ? strtolower($mm[0]) : 'application/octet-stream';
    $fn = $m['fname'] !== '' ? $m['fname'] : $m['type'] . '-' . $id;
    return [$r['body'], $mime, $fn];
}
/** Approved templates of the connected account, kept for 10 minutes in the session. */
function ib_wa_templates(PDO $db, ?callable $t = null, bool $fresh = false): array {
    $k = 'ib_wa_tpl_' . ib_me();
    if (!$fresh && isset($_SESSION[$k]) && time() - (int)$_SESSION[$k][0] < 600) return $_SESSION[$k][1];
    [$c, $tok] = ib_wa_auth($db);
    $waba = (string)($c['info']['waba'] ?? ''); if ($waba === '') throw new RuntimeException('The business account is not known — connect WhatsApp again');
    $j = ib_json(($t ?? 'ib_http')('GET', ib_graph($waba . '/message_templates') . '?' . http_build_query(['fields' => 'name,language,status,category,components', 'limit' => 200]), ['Authorization: Bearer ' . $tok]), 'WhatsApp');
    $o = ib_wa_tpl_parse($j);
    $_SESSION[$k] = [time(), $o];
    return $o;
}
/** Send an approved template (any time, also after the 24-hour window). */
function ib_wa_send_tpl(PDO $db, string $peer, string $name, string $lang, array $vals, int $by, ?callable $t = null): void {
    ib_no_stage();
    $peer = ib_wa_num($peer); if ($peer === '') throw new RuntimeException('No number');
    $tpl = null; foreach (ib_wa_templates($db, $t) as $x) if ($x['name'] === $name && $x['lang'] === $lang) $tpl = $x;
    if (!$tpl) throw new RuntimeException('That template is not approved for this number');
    [$text, $v, $err] = ib_wa_tpl_fill($tpl, $vals); if ($err) throw new RuntimeException($err);
    [$c, $tok] = ib_wa_auth($db);
    $body = ['messaging_product' => 'whatsapp', 'to' => $peer, 'type' => 'template', 'template' => ['name' => $name, 'language' => ['code' => $lang]]];
    if ($v) $body['template']['components'] = [['type' => 'body', 'parameters' => array_map(fn($x) => ['type' => 'text', 'text' => $x], $v)]];
    $j = ib_json(($t ?? 'ib_http')('POST', ib_graph($c['info']['phone_id'] . '/messages'), ['Authorization: Bearer ' . $tok, 'Content-Type: application/json'], json_encode($body)), 'WhatsApp');
    $mid = (string)($j['messages'][0]['id'] ?? ('local-' . bin2hex(random_bytes(8))));
    ib_wa_store($db, ['id' => $mid, 'type' => 'text', 'text' => ['body' => $text], 'timestamp' => time()], $peer, 'out', 'site');
    $db->prepare("UPDATE ib_wa_msg SET by_user = ?, type = 'template' WHERE uid = ? AND mid = ?")->execute([$by, ib_me(), $mid]);
    ib_log($db, 'wa', 'wa_template', $by, $name);
}

/* ---------------- quick replies ---------------- */

function ib_wa_quick_save(PDO $db, int $id, string $short, string $text): void {
    [$s, $x, $err] = ib_wa_quick_check($short, $text); if ($err) throw new RuntimeException($err);
    $d = $db->prepare('SELECT id FROM ib_wa_quick WHERE uid = ? AND shortcut = ? AND active = 1 AND id <> ?'); $d->execute([ib_me(), $s, $id]);
    if ($d->fetchColumn()) throw new RuntimeException('You already have /' . $s . '.');
    if ($id) { $q = $db->prepare('UPDATE ib_wa_quick SET shortcut = ?, text = ?, updated_at = NOW() WHERE id = ? AND uid = ? AND active = 1'); $q->execute([$s, $x, $id, ib_me()]); if (!$q->rowCount()) throw new RuntimeException('Quick reply not found.'); return; }
    $n = $db->prepare('SELECT COUNT(*) FROM ib_wa_quick WHERE uid = ? AND active = 1'); $n->execute([ib_me()]);
    if ((int)$n->fetchColumn() >= IB_WA_QUICK_MAX) throw new RuntimeException('Up to ' . IB_WA_QUICK_MAX . ' quick replies.');
    $db->prepare('INSERT INTO ib_wa_quick (uid, shortcut, text) VALUES (?,?,?)')->execute([ib_me(), $s, $x]);
}
function ib_wa_quick_off(PDO $db, int $id): void { $db->prepare('UPDATE ib_wa_quick SET active = 0, updated_at = NOW() WHERE id = ? AND uid = ?')->execute([$id, ib_me()]); }
