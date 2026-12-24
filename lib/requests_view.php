<?php
// Request desk — parts shared by the desk and "My requests": status pill, history, files, styles.
declare(strict_types=1);

function rq_when(?string $v, bool $time = true): string { return $v ? date((org('date_format') ?: 'd M Y') . ($time ? ', H:i' : ''), strtotime($v)) : ''; }
function rq_pill(array $t, bool $team): string {
    $b = rq_bucket((string)$t['status']); $l = $team || in_array($t['status'], ['rejected', 'cancelled'], true) ? RQ_STATUS[$t['status']] : RQ_BUCKET[$b];
    if ($t['closed_how'] === 'silent') $l = 'Closed, no reply';
    return '<span class="pill ' . ['submitted' => 'planned', 'progress' => 'port', 'input' => 'off', 'confirm' => 'on', 'closed' => ''][$b] . '">' . h($l) . '</span>';
}
function rq_flag_pill(string $f, array $t): string {
    if ($f === 'paused') return '<span class="pill">Clock stopped</span>';
    $due = empty($t['answered_at']) && $t['answer_due'] < $t['solve_due'] ? $t['answer_due'] : $t['solve_due'];
    return $f === '' ? '' : '<span class="pill ' . ($f === 'over' ? 'off">Late' : 'port">Due') . ' · ' . h(rq_when($due)) . '</span>';
}
function rq_files_html(array $files, int $ev, string $page): string {
    $o = ''; foreach ($files as $f) if ((int)$f['event_id'] === $ev) $o .= '<a class="btn sm ghost" href="' . $page . '?file=' . (int)$f['id'] . '" target="_blank" rel="noopener">' . h($f['name']) . '</a> ';
    return $o;
}
/** What was asked, and everything that happened since. $team = the desk's view (internal lines too). */
function rq_story(PDO $db, array $t, bool $team, string $page): string {
    $ev = rq_events($db, (int)$t['id'], $team); $files = rq_files($db, (int)$t['id'], $team);
    $o = '<div class="rq-body">' . nl2br(h($t['body'])) . '</div>' . ($ev ? rq_files_html($files, (int)$ev[0]['id'], $page) : '') . '<ol class="rq-tl">';
    foreach ($ev as $i => $e) {
        $what = ['raised' => 'Request sent', 'solve' => 'Answer', 'confirm' => 'Marked as solved', 'reopen' => 'Not solved yet', 'cancel' => 'Cancelled', 'reject' => 'Not accepted', 'note' => 'Note for the team', 'refer' => 'With HR', 'close' => 'Closed'][$e['kind']] ?? '';
        if ($what === '' && $e['from_status'] !== $e['to_status']) $what = $team ? RQ_STATUS[$e['to_status']] ?? '' : RQ_BUCKET[rq_bucket($e['to_status'])];
        if (!$team && $e['kind'] === 'move' && $e['note'] === '' && $i && rq_bucket($e['from_status']) === rq_bucket($e['to_status'])) continue;
        $o .= '<li class="' . ($e['internal'] ? 'int' : '') . ($e['kind'] === 'solve' ? ' sol' : '') . '"><small>' . h(rq_when($e['at'])) . ' · ' . h($e['by_name'] ?? 'Automatic') . ($e['internal'] ? ' · team only' : '') . '</small>'
            . ($what !== '' ? '<b>' . h($what) . '</b>' : '') . ($e['note'] !== '' ? '<div>' . nl2br(h($e['note'])) . '</div>' : '') . ($i ? rq_files_html($files, (int)$e['id'], $page) : '') . '</li>';
    }
    return $o . '</ol>';
}
/** Send one file and stop. */
function rq_send_file(PDO $db, array $c, int $fid): never {
    if (!($f = rq_file($db, $c, $fid))) { http_response_code(404); exit('Not found'); }
    audit($c['uid'], 'rq_file_view', '#' . $f[3] . ' file #' . $fid);
    header('Content-Type: ' . $f[1]); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store');
    header('Content-Disposition: inline; filename="file"; filename*=UTF-8\'\'' . rawurlencode($f[2]));
    header("Content-Security-Policy: sandbox; default-src 'none'; img-src 'self'; style-src 'unsafe-inline'"); echo $f[0]; exit;
}
function rq_style(): string {
    return '<style>.rq-body{white-space:normal;overflow-wrap:anywhere;margin:12px 0}.rq-tl{list-style:none;margin:16px 0 0;padding:0}.rq-tl li{border-left:2px solid var(--line);padding:0 0 14px 14px;overflow-wrap:anywhere}.rq-tl li:last-child{padding-bottom:0}.rq-tl small{display:block;color:var(--mu);font-size:12px}.rq-tl b{display:block}'
        . '.rq-tl .int{border-color:var(--warn)}.rq-tl .int>div{color:var(--mu)}.rq-tl .sol{border-color:var(--ok)}.rq-tiles{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(130px,100%),1fr));gap:10px;margin:14px 0}.rq-tiles a{display:block;padding:12px 14px;border:1px solid var(--line);border-radius:10px;background:var(--card);color:inherit;text-decoration:none}'
        . '.rq-tiles a.on{border-color:var(--brand);box-shadow:inset 0 0 0 1px var(--brand)}.rq-tiles b{display:block;font-size:22px}.rq-tiles span{font-size:13px;color:var(--mu)}.rq-tiles .bad b{color:var(--bad)}textarea.full{width:100%}.rq-2{display:grid;grid-template-columns:minmax(0,3fr) minmax(0,2fr);gap:16px;align-items:start}label.tick{flex-direction:row;align-items:center;gap:8px}'
        . '.rq-list td{overflow-wrap:anywhere}@media (max-width:900px){.rq-2{grid-template-columns:minmax(0,1fr)}}@media (max-width:700px){.rq-list thead{display:none}.rq-list,.rq-list tbody,.rq-list tr,.rq-list td{display:block;width:auto}.rq-list tr{padding:10px 0;border-bottom:1px solid var(--line)}.rq-list td{border:0;padding:2px 0;background:none;position:static}.rq-list td:empty{display:none}}</style>';
}
