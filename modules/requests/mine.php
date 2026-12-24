<?php
// My requests — what this login asked for (or raised for someone else): send, follow, reply, confirm, reopen, cancel, rate.
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
require_once WN_ROOT . '/lib/requests.php';
require_once WN_ROOT . '/lib/requests_view.php';
$u = module_require_self('requests');
$db = pdo(); $c = rq_ctx($db, $u); $S = rq_settings(); $id = (int)($_GET['id'] ?? 0); $new = isset($_GET['new']);
if (isset($_GET['file'])) rq_send_file($db, $c, (int)$_GET['file']);
$K = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf(); $a = (string)($_POST['a'] ?? ''); $pid = (int)($_POST['id'] ?? 0);
    try {
        if ($a === 'raise') { $pid = rq_create($db, $u, $_POST, rq_upload($_FILES['files'] ?? null)); $t = rq_get($db, $pid); flash('Sent. Your request number is ' . $t['ref'] . '.'); redirect(rq_is_mine($c, $t) ? "mine.php?id=$pid" : 'mine.php'); }
        rq_person($db, $u, $pid, $a, $_POST, in_array($a, ['reply', 'reopen'], true) ? rq_upload($_FILES['files'] ?? null, count(rq_files($db, $pid, true))) : []);
        flash(['confirm' => 'Closed. Glad it is solved.', 'cancel' => 'Cancelled.', 'rate' => 'Thank you.'][$a] ?? 'Sent.');
        redirect("mine.php?id=$pid");
    } catch (RuntimeException $e) { if ($a !== 'raise') { flash($e->getMessage(), 'err'); redirect("mine.php?id=$pid"); } $K = $_POST; $new = true; $id = 0; $err = $e->getMessage(); }
}
$t = $id ? rq_get($db, $id) : null; if ($t && !rq_is_mine($c, $t)) $t = null;
$hid = fn(string $a) => csrf_field() . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="a" value="' . $a . '">';
$filebox = '<label>Files (PDF or picture, up to 5 MB each) <input type="file" name="files[]" multiple accept="application/pdf,image/jpeg,image/png,image/webp"></label>';
ui_head('My requests', $u, 'requests'); ?>
<nav class="row"><a class="btn sm<?= $new ? ' ghost' : '' ?>" href="mine.php">My requests</a> <a class="btn sm<?= $new ? '' : ' ghost' ?>" href="?new=1">New request</a><?php if (rq_is_handler($c)): ?> <a class="btn sm ghost" href="index.php">Request desk</a><?php endif; ?></nav>
<?php if ($new): $cats = rq_categories($db); $v = fn(string $k) => h((string)($K[$k] ?? '')); $go = []; foreach ($cats as $x) foreach ($x['topics'] as $p) if (($g = rq_go($u, $p['go_module'])) !== '') $go[(int)$p['id']] = wn_base() . $g; ?>
<?php if (!empty($err)): ?><div class="flash err" role="alert"><?= h($err) ?><?= !empty($_FILES['files']['name'][0]) ? ' Please attach your files again.' : '' ?></div><?php endif; ?>
<form method="post" action="mine.php" enctype="multipart/form-data" class="card" id="rqNew"><?= csrf_field() ?><input type="hidden" name="a" value="raise"><input type="hidden" name="req_key" value="<?= $K ? $v('req_key') : bin2hex(random_bytes(12)) ?>"><h2>New request</h2>
<div class="grid"><?php if ($c['behalf']): ?><label>For <select name="for_emp"><option value="0">Myself</option><?php foreach (emp_on_roll($db, $u) as $e) if (strcasecmp((string)$e['code'], $c['code']) !== 0): ?><option value="<?= (int)$e['id'] ?>"<?= (int)($K['for_emp'] ?? 0) === (int)$e['id'] ? ' selected' : '' ?>><?= h($e['name'] . ' · ' . $e['code']) ?></option><?php endif; ?></select></label><?php endif; ?>
<label>What is it about? <select name="category" required><option value="">Pick…</option><?php foreach ($cats as $x): ?><option value="<?= (int)$x['id'] ?>" data-conf="<?= (int)$x['always_conf'] ?>"<?= (int)($K['category'] ?? 0) === (int)$x['id'] ? ' selected' : '' ?>><?= h($x['name']) ?></option><?php endforeach; ?></select></label>
<label id="rqTop">Topic <select name="topic"><option value="">Pick…</option><?php foreach ($cats as $x) foreach ($x['topics'] as $p): ?><option value="<?= (int)$p['id'] ?>" data-cat="<?= (int)$x['id'] ?>" data-go="<?= h($go[(int)$p['id']] ?? '') ?>"<?= (int)($K['topic'] ?? 0) === (int)$p['id'] ? ' selected' : '' ?>><?= h($x['name'] . ' — ' . $p['name']) ?></option><?php endforeach; ?></select></label></div>
<div class="note" id="rqGo" hidden>This has its own screen. <a class="btn sm" href="#">Open it</a></div>
<div id="rqRest"><label>In a few words <input name="subject" maxlength="160" value="<?= $v('subject') ?>"></label>
<label>What do you need? <textarea name="body" rows="5" maxlength="8000" required><?= $v('body') ?></textarea></label>
<div class="grid"><label>How urgent <select name="priority"><?php foreach (RQ_PRIORITY as $k => $l) if ($k !== 'critical' || rq_is_handler($c)): ?><option value="<?= $k ?>"<?= $k === ($K['priority'] ?? 'medium') ? ' selected' : '' ?>><?= h($l) ?></option><?php endif; ?></select></label><?= $filebox ?></div>
<label class="tick" id="rqConf"><input type="checkbox" name="confidential" value="1"<?= !empty($K['confidential']) ? ' checked' : '' ?>> Confidential: only the person handling it, the team's lead and HR can read it</label>
<p class="muted" id="rqAlways" hidden>Requests here are always confidential: only the person handling it, the team's lead and HR can read them.</p>
<button class="btn">Send</button></div></form>
<script>(()=>{const f=document.getElementById('rqNew'),c=f.category,t=f.topic,all=[...t.options].slice(1),go=document.getElementById('rqGo'),rest=document.getElementById('rqRest'),who=f.for_emp;
const d=()=>{const cid=c.value,keep=t.value;all.forEach(o=>o.remove());const mine=all.filter(o=>o.dataset.cat===cid);mine.forEach(o=>{o.textContent=o.textContent.split(' — ').pop();t.append(o)});t.value=mine.some(o=>o.value===keep)?keep:'';
document.getElementById('rqTop').hidden=!mine.length;t.required=!!mine.length;const o=t.selectedOptions[0],u=o&&o.dataset.go&&(!who||who.value==='0')?o.dataset.go:'';go.hidden=!u;if(u)go.querySelector('a').href=u;rest.hidden=!!u;
const k=c.selectedOptions[0]?.dataset.conf==='1';document.getElementById('rqConf').hidden=k;document.getElementById('rqAlways').hidden=!k};
c.onchange=t.onchange=d;if(who)who.onchange=d;d();f.addEventListener('submit',()=>setTimeout(()=>f.querySelectorAll('button').forEach(b=>b.disabled=true)))})()</script>
<?php elseif ($id && !$t): ?><div class="card">Request not found.</div>
<?php elseif ($t): $s = $t['status']; $open = in_array($s, RQ_OPEN, true); $me = rq_about_me($c, $t); $again = $s === 'closed' && strtotime((string)$t['closed_at']) >= time() - $S['reopen_days'] * 86400; ?>
<section class="card"><p class="row"><b><?= h($t['ref']) ?></b> <?= rq_pill($t, false) ?><?= $t['confidential'] ? ' <span class="pill planned">Confidential</span>' : '' ?></p><h2><?= h($t['subject']) ?></h2>
<p class="muted"><?= h($t['category'] . ($t['topic'] ? ' · ' . $t['topic'] : '')) ?> · sent <?= h(rq_when($t['created_at'])) ?><?= !$me ? ' for ' . h($t['person']) : '' ?> · with <?= h($t['team']) ?><?= $open && !in_array($s, RQ_PAUSED, true) && $t['solve_due'] > date('Y-m-d H:i:s') ? ' · expected by ' . h(rq_when($t['solve_due'], false)) : '' ?></p>
<?php if ($s === 'solution_provided'): ?><div class="note"><b>Is it solved?</b> If we hear nothing, it closes by itself after <?= (int)$S['close_days'] ?> working day<?= (int)$S['close_days'] === 1 ? '' : 's' ?>.<form method="post"><?= $hid('confirm') ?><button class="btn sm">Yes, it is solved</button></form></div><?php endif; ?>
<?= rq_story($db, $t, false, 'mine.php') ?></section>
<?php if ($open || $s === 'solution_provided' || $again): $re = !$open; ?><form method="post" enctype="multipart/form-data" class="card"><?= $hid($re ? 'reopen' : 'reply') ?><label><?= $re ? 'Not solved? Say what is still missing' : ($s === 'waiting_info' ? 'Your reply' : 'Add something') ?> <textarea name="note" rows="3" maxlength="4000"<?= $re ? ' required' : '' ?>></textarea></label><?= $filebox ?><button class="btn<?= $re ? ' ghost' : '' ?>"><?= $re ? 'Reopen' : 'Send' ?></button></form><?php endif; ?>
<?php if ($s === 'closed' && $t['rating'] === null): ?><form method="post" class="card"><?= $hid('rate') ?><h2>How did it go?</h2><div class="row"><?php foreach ([1 => 'Poor', 2 => 'Weak', 3 => 'Fine', 4 => 'Good', 5 => 'Very good'] as $n => $l): ?><label class="tick"><input type="radio" name="rating" value="<?= $n ?>" required> <?= $n ?> · <?= $l ?></label><?php endforeach; ?></div><label>A comment (optional) <input name="note" maxlength="500"></label><button class="btn sm">Send</button></form><?php endif; ?>
<?php if ($open): ?><form method="post" onsubmit="return confirm('Cancel this request?')"><?= $hid('cancel') ?><button class="btn sm ghost">Cancel this request</button></form><?php endif; ?>
<?php else: $l = rq_mine($db, $c); ?><section class="card"><h2>My requests</h2><?php if (!$l): ?><p>Nothing yet. Ask HR, IT, accounts or the office here and follow the answer.</p><a class="btn" href="?new=1">New request</a><?php else: ?>
<table class="rq-list"><thead><tr><th>Number</th><th>What</th><th>Status</th><th>Sent</th></tr></thead><tbody><?php foreach ($l as $r): ?><tr><td><a href="?id=<?= (int)$r['id'] ?>"><?= h($r['ref']) ?></a></td><td><b><?= h($r['subject']) ?></b><div class="muted"><?= h($r['category']) ?><?= rq_about_me($c, $r) ? '' : ' · for ' . h($r['person']) ?></div></td><td><?= rq_pill($r, false) ?></td><td><?= h(rq_when($r['created_at'], false)) ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></section>
<?php endif; echo rq_style(); ui_foot();
