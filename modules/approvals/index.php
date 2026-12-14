<?php
// Approvals — what waits for me, one request (trail + decide), report with CSV, the matrix, delegations, settings.
// Every signed-in login may open it while the module is on (own inbox); the matrix, delegations and switches are for
// the matrix keepers; oversight roles read every request. Rules in lib/approvals.php.
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
require_once WN_ROOT . '/lib/approvals.php';
$u = module_require_self('approvals');
$db = pdo(); $uid = (int)$u['id']; $set = appr_settings();
$admin = appr_is_admin($u, $set); $over = appr_is_oversight($u, $set);
$view = (string)($_GET['v'] ?? 'inbox');
$roles = role_labels();
$allBn = []; foreach (branches(false) as $b) $allBn[(int)$b['id']] = $b['name'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $a = (string)($_POST['a'] ?? ''); $id = (int)($_POST['id'] ?? 0); $to = 'index.php';
    try {
        switch ($a) {
            case 'decide':
                $st = appr_decide($db, $u, $id, (string)($_POST['decision'] ?? ''), (string)($_POST['note'] ?? ''));
                flash(['open' => 'Approved — passed to the next step.', 'approved' => 'Approved — the last step is done.', 'rejected' => 'Rejected.', 'returned' => 'Returned to the maker.'][$st['status']] ?? 'Done.');
                $to = 'index.php?v=req&id=' . $id; break;
            case 'rule': appr_rule_add($db, $u, $_POST); flash('Rule added. Records sent from now on follow it.'); $to = 'index.php?v=matrix'; break;
            case 'rule_off': appr_rule_off($db, $u, $id, (string)($_POST['reason'] ?? '')); flash('Rule switched off; it is kept. Requests already open keep their steps.'); $to = 'index.php?v=matrix'; break;
            case 'deleg': appr_deleg_add($db, $u, $_POST); flash('Delegation given.'); $to = 'index.php?v=deleg'; break;
            case 'deleg_off': appr_deleg_revoke($db, $u, $id, (string)($_POST['reason'] ?? '')); flash('Delegation taken back; it is kept in the list.'); $to = 'index.php?v=deleg'; break;
            case 'settings': appr_settings_save($db, $u, $_POST); flash('Settings saved.'); $to = 'index.php?v=settings'; break;
            case 'digest_me': appr_digest_optin($db, $uid, !empty($_POST['on'])); flash(!empty($_POST['on']) ? 'You will get the weekly summary.' : 'Weekly summary off for you.'); $to = 'index.php?v=settings'; break;
            case 'digest_now':
                if (!$admin) throw new RuntimeException('Only the matrix keepers run this.');
                [, , $n] = appr_tick($db, null, true); flash($n . ' weekly ' . ($n === 1 ? 'summary' : 'summaries') . ' sent (only to people with something waiting, once a week).'); $to = 'index.php?v=settings'; break;
        }
    } catch (Throwable $e) { flash($e->getMessage(), 'err'); if (in_array($a, ['rule', 'rule_off'], true)) $to = 'index.php?v=matrix'; elseif (in_array($a, ['deleg', 'deleg_off'], true)) $to = 'index.php?v=deleg'; elseif ($a === 'decide') $to = 'index.php?v=req&id=' . $id; }
    redirect($to);
}

$since = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['since'] ?? '')) ? (string)$_GET['since'] : date('Y-m-d', strtotime('-90 days'));
if ($view === 'csv') {
    $R = appr_report($db, $u, $since); $which = (string)($_GET['which'] ?? 'pending') === 'decided' ? 'decided' : 'pending';
    header('Content-Type: text/csv; charset=utf-8'); header('Cache-Control: no-store'); header('Content-Disposition: attachment; filename="approvals-' . $which . '-' . date('Y-m-d') . '.csv"');
    audit($uid, 'appr_export', count($R[$which]) . ' rows ' . $which); echo "\xEF\xBB\xBF" . appr_csv($R[$which]); exit;
}

$inbox = appr_available($db) ? appr_inbox($db, $u) : [];
$mine = array_values(array_filter($inbox, fn($r) => $r['mine']));
$hid = fn(string $a, int $id = 0) => csrf_field() . '<input type="hidden" name="a" value="' . h($a) . '"><input type="hidden" name="id" value="' . $id . '">';
$sel = fn(array $o, string $n, string $cur = '', string $blank = '—') => '<select name="' . $n . '">' . ($blank !== '' ? '<option value="">' . h($blank) . '</option>' : '') . implode('', array_map(fn($k, $l) => '<option value="' . h((string)$k) . '"' . ((string)$k === $cur ? ' selected' : '') . '>' . h((string)$l) . '</option>', array_keys($o), $o)) . '</select>';
$tab = fn(string $k, string $l, int $n = 0) => ' <a class="btn sm' . ($view === $k ? '' : ' ghost') . '" href="?v=' . $k . '">' . h($l) . ($n ? ' <b>' . $n . '</b>' : '') . '</a>';
$step = fn(array $r) => $r['status'] === 'open' ? 'Step ' . ((int)$r['cur_step'] + 1) . ' of ' . count($r['steps']) . ' · ' . h($r['steps'][(int)$r['cur_step']]['label'] ?? '') : h(APPR_STATUS[$r['status']] ?? $r['status']);
$row = fn(array $r) => '<tr><td><a href="?v=req&id=' . (int)$r['id'] . '">#' . (int)$r['id'] . '</a></td><td>' . h(appr_type_label((string)$r['txn_type'])) . '<div class="muted">' . h($r['title']) . '</div></td><td>' . h((string)($r['branch_name'] ?? '')) . '</td><td>' . h(appr_money($r['amount'] !== null ? (int)$r['amount'] : null)) . '</td><td>' . h((string)($r['maker_name'] ?? '')) . '</td><td>' . $step($r) . '</td><td>' . appr_age_days((string)$r['opened_at'], time()) . ' d</td></tr>';
$head = '<tr><th>#</th><th>What</th><th>Branch</th><th>Amount</th><th>Raised by</th><th>Where it stands</th><th>Waiting</th></tr>';
ui_head('Approvals', $u, 'approvals'); ?>
<nav class="row" style="flex-wrap:wrap"><?= $tab('inbox', 'Waiting for me', count($mine)) ?><?= $over ? $tab('all', 'All open', count($inbox)) : '' ?><?= $tab('report', 'Report') ?>
<?= $admin ? $tab('matrix', 'Matrix') . $tab('deleg', 'Delegations') : '' ?><?= $tab('settings', 'Settings') ?></nav>

<?php if (!appr_available($db)): ?><div class="card"><p class="muted">The approval matrix is not set up yet.</p></div>
<?php elseif ($view === 'inbox' || ($view === 'all' && $over)): $rows = $view === 'all' ? $inbox : $mine; ?>
<div class="card"><h2><?= $view === 'all' ? 'Every open request' : 'Waiting for you' ?></h2>
<?php if (!$rows): ?><p class="muted"><?= $view === 'all' ? 'Nothing is open.' : 'Nothing waits for you.' ?></p><?php else: ?><table><?= $head ?><?php foreach ($rows as $r) echo $row($r); ?></table><?php endif; ?>
<p class="muted">Records you raised are never yours to approve; someone else decides on them.</p></div>

<?php elseif ($view === 'req' && ($r = appr_get($db, (int)($_GET['id'] ?? 0))) && appr_may_see($db, $u, $r)):
    $can = appr_can_act($db, $u, $r); $line = appr_rows($db, 'r.id = ?', [(int)$r['id']])[0] ?? $r; ?>
<div class="card"><h2>#<?= (int)$r['id'] ?> · <?= h(appr_type_label((string)$r['txn_type'])) ?></h2>
<table><tr><th>What</th><td><?= h($r['title']) ?><?= $r['link'] !== '' ? ' · <a href="' . h(wn_base() . '/' . ltrim((string)$r['link'], '/')) . '">Open the record</a>' : '' ?></td></tr>
<tr><th>Branch</th><td><?= h((string)($line['branch_name'] ?? '') ?: '—') ?></td></tr><tr><th>Amount</th><td><?= h(appr_money($r['amount'] !== null ? (int)$r['amount'] : null)) ?></td></tr>
<tr><th>Raised by</th><td><?= h((string)($line['maker_name'] ?? '')) ?></td></tr><tr><th>Where it stands</th><td><b><?= $step($r) ?></b><?= (int)$r['round'] > 1 ? ' · sent ' . (int)$r['round'] . ' times' : '' ?></td></tr></table>
<h3>Steps</h3><ol><?php foreach ($r['steps'] as $i => $s): ?><li><?= h($s['label']) ?> <span class="muted">(<?= h($roles[$s['role']] ?? $s['role']) ?>)</span><?= $r['status'] === 'open' && $i === (int)$r['cur_step'] ? ' — <b>now</b>' : ($i < (int)$r['cur_step'] || $r['status'] === 'approved' ? ' — done' : '') ?></li><?php endforeach; ?></ol>
<?php if ($r['status'] === 'open'): $ap = appr_step_approvers($db, $r); $nm = []; if ($ap) { $s = $db->prepare('SELECT name FROM users WHERE id IN (' . implode(',', array_fill(0, count($ap), '?')) . ')'); $s->execute($ap); $nm = $s->fetchAll(PDO::FETCH_COLUMN); } ?>
<p class="muted">Who may decide this step: <?= $nm ? h(implode(', ', $nm)) : '<b>nobody yet</b> — give the role for this branch, or a delegation' ?>.</p><?php endif; ?></div>
<?php if ($can): ?><form method="post" class="card"><?= $hid('decide', (int)$r['id']) ?><h3>Your decision</h3><label>Note (needed to reject or return) <input name="note" maxlength="500"></label>
<div class="row"><button class="btn" name="decision" value="approve">Approve</button> <button class="btn ghost" name="decision" value="return">Return to the maker</button> <button class="btn ghost" name="decision" value="reject">Reject</button></div></form><?php endif; ?>
<div class="card"><h3>Trail</h3><table><tr><th>When</th><th>Who</th><th>Round</th><th>Step</th><th>What</th><th>Note</th></tr><?php foreach (appr_trail($db, (int)$r['id']) as $l): ?>
<tr><td><?= h((string)$l['at']) ?></td><td><?= h((string)($l['who'] ?? 'System')) ?></td><td><?= (int)$l['round'] ?></td><td><?= (int)$l['step_no'] + 1 ?></td><td><?= h(['open' => 'Sent for approval', 'approve' => 'Approved', 'reject' => 'Rejected', 'return' => 'Returned'][$l['action']] ?? $l['action']) ?></td><td><?= h($l['note']) ?></td></tr><?php endforeach; ?></table></div>

<?php elseif ($view === 'report'): $R = appr_report($db, $u, $since); $T = $R['tiles']; ?>
<form class="card row" style="flex-wrap:wrap"><input type="hidden" name="v" value="report"><label>Decided since <input type="date" name="since" value="<?= h($since) ?>"></label><button class="btn sm">Show</button>
<a class="btn sm ghost" href="?<?= h(http_build_query(['v' => 'csv', 'which' => 'pending', 'since' => $since])) ?>">CSV · waiting</a> <a class="btn sm ghost" href="?<?= h(http_build_query(['v' => 'csv', 'which' => 'decided', 'since' => $since])) ?>">CSV · decided</a>
<span class="muted"><?= $R['scope'] === 'all' ? 'Every request.' : 'Requests you raised, acted on or may act on.' ?></span></form>
<div class="card"><div class="grid"><?php foreach (['pending' => 'Waiting', 'overdue' => 'Overdue (' . $R['overdue_days'] . '+ days)', 'no_approver' => 'No eligible approver', 'approved_month' => 'Approved this month', 'rejected_month' => 'Rejected this month', 'median_days' => 'Median days to decide'] as $k => $l): ?>
<div><div class="muted"><?= h($l) ?></div><b style="font-size:1.4em"><?= h((string)($T[$k] ?? '—')) ?></b></div><?php endforeach; ?></div></div>
<div class="grid"><div class="card"><h3>How long they wait</h3><table><?php foreach ($R['aging'] as $k => $n): ?><tr><td><?= h($k) ?> days</td><td><?= $n ?></td></tr><?php endforeach; ?></table></div>
<div class="card"><h3>By branch</h3><table><tr><th>Branch</th><th>Waiting</th><th>Overdue</th><th>Oldest</th></tr><?php foreach ($R['by_branch'] as $b => $x): ?><tr><td><?= h($b) ?></td><td><?= $x['pending'] ?></td><td><?= $x['overdue'] ?></td><td><?= $x['oldest'] ?> d</td></tr><?php endforeach; ?></table></div>
<div class="card"><h3>By approver</h3><table><tr><th>Approver</th><th>Waiting</th><th>Overdue</th></tr><?php foreach ($R['by_approver'] as $b => $x): ?><tr><td><?= h($b) ?></td><td><?= $x['pending'] ?></td><td><?= $x['overdue'] ?></td></tr><?php endforeach; ?></table></div></div>
<div class="card"><h3>Waiting</h3><?php if (!$R['pending']): ?><p class="muted">Nothing.</p><?php else: ?><table><tr><th>#</th><th>What</th><th>Branch</th><th>Amount</th><th>Who may decide</th><th>Waiting</th></tr><?php foreach ($R['pending'] as $p): ?>
<tr><td><a href="?v=req&id=<?= (int)$p['id'] ?>">#<?= (int)$p['id'] ?></a></td><td><?= h(appr_type_label((string)$p['txn_type'])) ?> · <?= h($p['title']) ?></td><td><?= h((string)($p['branch_name'] ?? '')) ?></td><td><?= h(appr_money($p['amount'] !== null ? (int)$p['amount'] : null)) ?></td><td><?= h($p['approver_label']) ?></td><td<?= $p['overdue'] ? ' style="color:#b42318"' : '' ?>><?= (int)$p['age_days'] ?> d</td></tr><?php endforeach; ?></table><?php endif; ?></div>
<div class="card"><h3>Decided</h3><?php if (!$R['decided']): ?><p class="muted">Nothing decided in these dates.</p><?php else: ?><table><tr><th>#</th><th>What</th><th>Branch</th><th>Amount</th><th>Outcome</th><th>Decided</th><th>Days</th></tr><?php foreach (array_reverse($R['decided']) as $p): ?>
<tr><td><a href="?v=req&id=<?= (int)$p['id'] ?>">#<?= (int)$p['id'] ?></a></td><td><?= h(appr_type_label((string)$p['txn_type'])) ?> · <?= h($p['title']) ?></td><td><?= h((string)($p['branch_name'] ?? '')) ?></td><td><?= h(appr_money($p['amount'] !== null ? (int)$p['amount'] : null)) ?></td><td><?= h(APPR_STATUS[$p['status']] ?? $p['status']) ?></td><td><?= h((string)$p['decided_at']) ?></td><td><?= h((string)($p['turnaround_days'] ?? '')) ?></td></tr><?php endforeach; ?></table><?php endif; ?></div>

<?php elseif ($view === 'matrix' && $admin): $stepRoles = array_diff_key($roles, ['EMPLOYEE' => 1]); ?>
<div class="card"><h2>Approval matrix</h2><p class="muted">A record is routed only when a rule here matches its kind, branch and amount; with no rule its module works as before. A rule for one branch beats an every-branch rule; then the narrower amount band wins.</p>
<?php $rules = appr_rules($db, false); if (!$rules): ?><p class="muted">No rules yet.</p><?php else: ?><table><tr><th>Kind</th><th>Branch</th><th>Amount from – to</th><th>Steps</th><th>From</th><th></th></tr><?php foreach ($rules as $r): ?>
<tr<?= $r['active'] ? '' : ' class="muted"' ?>><td><?= h(appr_type_label((string)$r['txn_type'])) ?></td><td><?= h($r['branch_id'] !== null ? ($allBn[(int)$r['branch_id']] ?? '') : 'Every branch') ?></td><td><?= h(appr_money((int)$r['amount_min'])) ?> – <?= h($r['amount_max'] !== null ? appr_money((int)$r['amount_max']) : 'no limit') ?></td>
<td><?= h(implode(' → ', array_column($r['steps_list'], 'label'))) ?><?= $r['note'] !== '' ? '<div class="muted">' . h($r['note']) . '</div>' : '' ?></td><td><?= h($r['effective_from']) ?></td>
<td><?php if ($r['active']): ?><form method="post" class="row"><?= $hid('rule_off', (int)$r['id']) ?><input name="reason" placeholder="Why switch off" aria-label="Reason" required><button class="btn sm ghost">Switch off</button></form><?php else: ?>Off: <?= h($r['off_reason']) ?><?php endif; ?></td></tr><?php endforeach; ?></table><?php endif; ?></div>
<form method="post" class="card"><?= $hid('rule') ?><h3>Add a rule</h3><div class="grid"><label>Kind * <?= $sel(array_map(fn($t) => $t['label'], APPR_TYPES), 'txn_type', '', '') ?></label><label>Branch <?= $sel($allBn, 'branch', '', 'Every branch') ?></label>
<label>Amount from <input name="amount_min" inputmode="decimal" placeholder="0"></label><label>Amount up to <input name="amount_max" inputmode="decimal" placeholder="no limit"></label><label>Starts on <input type="date" name="effective_from" value="<?= date('Y-m-d') ?>"></label></div>
<table class="no-tools"><tr><th>Step</th><th>Approving role</th><th>Shown as</th></tr><?php for ($i = 0; $i < APPR_STEPS_MAX; $i++): ?><tr><td><?= $i + 1 ?></td><td><?= $sel($stepRoles, 'step_role[' . $i . ']', '', $i ? '—' : 'Pick a role') ?></td><td><input name="step_label[<?= $i ?>]" maxlength="60" aria-label="Step <?= $i + 1 ?> label"></td></tr><?php endfor; ?></table>
<label>Note <input name="note" maxlength="500"></label><button class="btn">Add rule</button></form>

<?php elseif ($view === 'deleg' && $admin): $people = $db->query('SELECT id, name FROM users WHERE active = 1 ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR); unset($people[$uid]); ?>
<div class="card"><h2>Delegations</h2><p class="muted">A named login may act for an approving role in a branch for a time — for leave, or to share the load — within an optional amount limit. It opens approval steps only, never any other screen or data.</p>
<?php $ds = appr_delegations($db, false); if (!$ds): ?><p class="muted">None.</p><?php else: ?><table><tr><th>Person</th><th>Acts as</th><th>Branch</th><th>Up to</th><th>From – till</th><th>Why</th><th></th></tr><?php foreach ($ds as $d): ?>
<tr<?= $d['revoked_at'] ? ' class="muted"' : '' ?>><td><?= h((string)$d['grantee_name']) ?></td><td><?= h($roles[$d['role_code']] ?? $d['role_code']) ?></td><td><?= h((string)($d['branch_name'] ?? 'Every branch')) ?></td><td><?= h($d['limit_amount'] !== null ? appr_money((int)$d['limit_amount']) : 'no limit') ?></td>
<td><?= h($d['valid_from']) ?> – <?= h((string)($d['valid_till'] ?? 'open')) ?></td><td><?= h($d['reason']) ?><div class="muted">by <?= h((string)$d['granted_name']) ?></div></td>
<td><?php if (!$d['revoked_at']): ?><form method="post" class="row"><?= $hid('deleg_off', (int)$d['id']) ?><input name="reason" placeholder="Why take back" aria-label="Reason" required><button class="btn sm ghost">Take back</button></form><?php else: ?>Taken back: <?= h($d['revoke_reason']) ?><?php endif; ?></td></tr><?php endforeach; ?></table><?php endif; ?></div>
<form method="post" class="card"><?= $hid('deleg') ?><h3>Give a delegation</h3><div class="grid"><label>Person * <?= $sel($people, 'grantee', '', 'Pick') ?></label><label>Acts as * <?= $sel(array_diff_key($roles, ['SUPERADMIN' => 1, 'EMPLOYEE' => 1]), 'role', '', 'Pick') ?></label>
<label>Branch <?= $sel($allBn, 'branch', '', 'Every branch') ?></label><label>Up to amount <input name="limit" inputmode="decimal" placeholder="no limit"></label><label>From <input type="date" name="valid_from" value="<?= date('Y-m-d') ?>"></label><label>Till <input type="date" name="valid_till"></label></div>
<label>Reason * <input name="reason" maxlength="500" required></label><button class="btn">Give</button></form>

<?php elseif ($view === 'settings'): $me = appr_digest_opted($db, $uid); ?>
<form method="post" class="card row"><?= $hid('digest_me') ?><h3 style="flex-basis:100%">Weekly summary for me</h3><label><input type="checkbox" name="on" value="1"<?= $me ? ' checked' : '' ?>> Send me a weekly summary of what waits for me</label><button class="btn sm">Save</button>
<?= !$set['digest_on'] ? '<span class="muted">(the weekly summary is switched off for everyone at the moment)</span>' : '' ?></form>
<?php if ($admin): ?><form method="post" class="card"><?= $hid('settings') ?><h2>Settings</h2>
<div class="grid"><fieldset><legend>Keep the matrix and delegations</legend><?php foreach ($roles as $k => $l): ?><label><input type="checkbox" name="admin_roles[]" value="<?= h($k) ?>"<?= in_array($k, $set['admin_roles'], true) ? ' checked' : '' ?>> <?= h($l) ?></label><?php endforeach; ?></fieldset>
<fieldset><legend>Oversight: see every request, get escalations</legend><?php foreach ($roles as $k => $l): ?><label><input type="checkbox" name="oversight_roles[]" value="<?= h($k) ?>"<?= in_array($k, $set['oversight_roles'], true) ? ' checked' : '' ?>> <?= h($l) ?></label><?php endforeach; ?></fieldset></div>
<h3>Escalation</h3><p class="muted">Reminders go to the current approvers after <?= implode(', ', APPR_REMIND_DAYS) ?> days. Escalation goes further up when a request still waits.</p>
<div class="grid"><label><input type="checkbox" name="esc_on" value="1"<?= $set['esc_on'] ? ' checked' : '' ?>> Escalate</label><label>After days (comma separated) <input name="esc_days" value="<?= h(implode(', ', $set['esc_days'])) ?>"></label><label>To <?= $sel(APPR_ESC_TARGETS, 'esc_to', $set['esc_to'], '') ?></label></div>
<h3>Weekly summary</h3><div class="grid"><label><input type="checkbox" name="digest_on" value="1"<?= $set['digest_on'] ? ' checked' : '' ?>> Send to people who ask for it</label>
<label>Day <?= $sel([1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'], 'digest_day', (string)$set['digest_day'], '') ?></label><label>From hour <input type="number" name="digest_hour" min="0" max="23" value="<?= (int)$set['digest_hour'] ?>"></label></div>
<button class="btn">Save</button></form>
<form method="post" class="card row"><?= $hid('digest_now') ?><button class="btn sm ghost">Send this week's summary now</button><span class="muted">Once a week at most.</span></form><?php endif; ?>
<?php else: ?><div class="card"><p class="muted">Not found, or not yours to see.</p></div><?php endif; ?>
<?php ui_foot();
