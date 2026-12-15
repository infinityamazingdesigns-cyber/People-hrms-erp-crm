<?php
// Stationery requests — desk: waiting to approve, approved to issue, one request (approve / not approve / issue),
// register + CSV, settings. Matrix decisions are brought back on every open. Rules in lib/stationery.php.
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
require_once WN_ROOT . '/lib/stationery.php';
$u = module_require('stationery');
$db = pdo(); $S = stn_settings(); $R = stn_rights($u); $scope = stn_scope($u); $uid = (int)$u['id'];
$view = (string)($_GET['view'] ?? 'desk'); $id = (int)($_GET['id'] ?? 0);
$bn = []; foreach (branches(false) as $b) $bn[(int)$b['id']] = $b['name'];
stn_reconcile($db);

if ($view === 'csv') {
    $rows = stn_list($db, $scope, $_GET, 5000);
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="stationery-requests-' . date('Ymd') . '.csv"');
    echo "\xEF\xBB\xBF" . implode(',', array_map('stn_csv_cell', ['Request', 'Date', 'Person', 'Code', 'Department', 'Branch', 'Item', 'Unit', 'Asked', 'Given', 'Status', 'Decided', 'Issued'])) . "\r\n";
    foreach ($rows as $r) foreach (stn_req_lines($db, (int)$r['id']) as $l) echo implode(',', array_map('stn_csv_cell', [$r['req_no'], substr($r['created_at'], 0, 10), $r['emp_name'], $r['emp_code'], $r['dept'], $bn[(int)$r['branch_id']] ?? '', $l['item'], $l['unit'], $l['qty'], $l['issued_qty'] ?? '', STN_STATUS[$r['status']] ?? '', $r['decided_at'] ?? '', $r['issued_at'] ?? ''])) . "\r\n";
    audit($uid, 'stn_export', count($rows) . ' requests'); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf(); $a = (string)($_POST['a'] ?? ''); $pid = (int)($_POST['id'] ?? 0); $to = '?view=one&id=' . $pid;
    try {
        switch ($a) {
            case 'approve': stn_decide($db, $u, $pid, true, (string)($_POST['note'] ?? '')); flash('Approved.'); break;
            case 'reject': stn_decide($db, $u, $pid, false, (string)($_POST['note'] ?? '')); flash('Not approved — the person is told.'); break;
            case 'issue': stn_issue($db, $u, $pid, (array)($_POST['given'] ?? []), (string)($_POST['note'] ?? '')); flash('Issued — the person is told.'); break;
            case 'settings':
                if (!$R['configure']) throw new RuntimeException('Your role cannot do this.');
                [$new, $err] = stn_settings_check($_POST, role_labels()); if ($err) throw new RuntimeException(implode(' ', $err));
                $st = module_states()['stationery'] ?? [];
                $db->prepare('INSERT INTO module_state (module_key, enabled, roles, settings, updated_by) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE settings = VALUES(settings), updated_by = VALUES(updated_by)')
                   ->execute(['stationery', 1, implode(',', ($st['roles'] ?? []) ?: module_roles('stationery')), json_encode($new), $uid]);
                audit($uid, 'module_settings', 'stationery'); flash('Settings saved.'); $to = '?view=settings'; break;
            default: throw new RuntimeException('Unknown action.');
        }
    } catch (Throwable $e) { flash($e->getMessage(), 'err'); }
    redirect('index.php' . $to);
}
$opts = fn(array $o, string $c = '', string $none = '') => ($none !== '' ? '<option value="">' . h($none) . '</option>' : '') . implode('', array_map(fn($k, $l) => '<option value="' . h((string)$k) . '"' . ((string)$k === $c ? ' selected' : '') . '>' . h((string)$l) . '</option>', array_keys($o), $o));
$hid = fn(string $a, int $i = 0) => csrf_field() . '<input type="hidden" name="a" value="' . $a . '">' . ($i ? '<input type="hidden" name="id" value="' . $i . '">' : '');
$tab = fn(string $v, string $l) => ' <a class="btn sm' . ($view === $v ? '' : ' ghost') . '" href="?view=' . $v . '">' . h($l) . '</a>';
$row = fn(array $r) => '<tr><td><a href="?view=one&id=' . (int)$r['id'] . '">' . h($r['req_no']) . '</a></td><td>' . h(substr($r['created_at'], 0, 10)) . '</td><td>' . h($r['emp_name']) . '<div class="muted">' . h($r['dept']) . '</div></td><td>' . h($bn[(int)$r['branch_id']] ?? '') . '</td><td>' . (int)$r['n_lines'] . '</td><td>' . h((string)($r['needed_by'] ?? '')) . '</td><td>' . h(STN_STATUS[$r['status']] ?? '') . '</td></tr>';
$head = '<tr><th>Request</th><th>Date</th><th>Person</th><th>Branch</th><th>Lines</th><th>Needed by</th><th>Status</th></tr>';
ui_head('Stationery requests', $u, 'stationery'); ?>
<nav class="row" style="flex-wrap:wrap"><?= $tab('desk', 'Desk') . $tab('list', 'Register') ?><?php if ($R['configure']): ?><?= $tab('settings', 'Settings') ?><?php endif; ?> <a class="btn sm ghost" href="mine.php">My requests</a></nav>

<?php if ($view === 'desk'): $all = stn_list($db, $scope, [], 2000); $pend = array_filter($all, fn($r) => $r['status'] === 'pending'); $appr = array_filter($all, fn($r) => $r['status'] === 'approved'); ?>
<div class="card"><h2>Waiting for approval (<?= count($pend) ?>)</h2><table><?= $head ?><?php foreach (array_reverse($pend) as $r) echo $row($r); ?><?php if (!$pend): ?><tr><td colspan="7" class="muted">Nothing waiting.</td></tr><?php endif; ?></table></div>
<div class="card"><h2>Approved, to issue (<?= count($appr) ?>)</h2><table><?= $head ?><?php foreach (array_reverse($appr) as $r) echo $row($r); ?><?php if (!$appr): ?><tr><td colspan="7" class="muted">Nothing to issue.</td></tr><?php endif; ?></table></div>

<?php elseif ($view === 'one'): $r = stn_get($db, $id); if (!$r || !stn_in($scope, $r['branch_id'] !== null ? (int)$r['branch_id'] : null)): ?><div class="card">Request not found.</div><?php else:
    $L = stn_req_lines($db, $id); $ar = stn_appr_req($db, $id); $C = stn_can($r, $uid, $R, (bool)$ar, $ar && $ar['status'] === 'approved'); ?>
<div class="card"><h2><?= h($r['req_no']) ?> · <?= h(STN_STATUS[$r['status']] ?? '') ?></h2>
<p><?= h($r['emp_name']) ?> (<?= h($r['emp_code']) ?>) · <?= h($r['dept']) ?> · <?= h($bn[(int)$r['branch_id']] ?? '') ?> · raised <?= h(substr($r['created_at'], 0, 16)) ?><?= $r['needed_by'] ? ' · needed by ' . h($r['needed_by']) : '' ?></p>
<?= $r['purpose'] !== '' ? '<p>Purpose: ' . h($r['purpose']) . '</p>' : '' ?>
<?= $ar ? '<p class="muted">' . h(appr_note($db, 'stn_req', (string)$id)) . '</p>' : '' ?>
<?= $r['decided_at'] ? '<p>' . ($r['status'] === 'rejected' ? 'Not approved' : 'Approved') . ' ' . h(substr($r['decided_at'], 0, 16)) . ($r['decided_name'] ? ' by ' . h($r['decided_name']) : '') . ($r['decide_note'] !== '' ? ' — ' . h($r['decide_note']) : '') . '</p>' : '' ?>
<?= $r['issued_at'] ? '<p>Issued ' . h(substr($r['issued_at'], 0, 16)) . ' by ' . h((string)$r['issued_name']) . ($r['issue_note'] !== '' ? ' — ' . h($r['issue_note']) : '') . '</p>' : '' ?>
<form method="post"><?= $hid('issue', $id) ?><table class="no-tools"><tr><th>Item</th><th>Asked</th><th>Given</th><th>Remarks</th></tr>
<?php foreach ($L as $l): ?><tr><td><?= h($l['item']) ?></td><td><?= (int)$l['qty'] ?> <?= h($l['unit']) ?></td><td><?= $C['issue'] ? '<input name="given[' . (int)$l['id'] . ']" size="4" placeholder="' . (int)$l['qty'] . '" aria-label="Given">' : h((string)($l['issued_qty'] ?? '—')) ?></td><td><?= h($l['remarks']) ?></td></tr><?php endforeach; ?></table>
<?php if ($C['issue']): ?><p class="row"><input name="note" placeholder="Note (optional)"><button class="btn">Issue</button></p><p class="muted">Leave "Given" blank to give what was asked.</p><?php endif; ?></form></div>
<?php if ($C['decide']): ?><div class="card row" style="flex-wrap:wrap"><form method="post" class="row"><?= $hid('approve', $id) ?><input name="note" placeholder="Note (optional)"><button class="btn">Approve</button></form><form method="post" class="row"><?= $hid('reject', $id) ?><input name="note" placeholder="Why not" required><button class="btn ghost">Not approve</button></form></div>
<?php elseif ($r['status'] === 'pending' && (int)$r['user_id'] === $uid): ?><div class="card muted">This is your own request — someone else decides it.</div><?php endif; ?>
<?php endif; ?>

<?php elseif ($view === 'list'): $fl = ['status' => (string)($_GET['status'] ?? ''), 'from' => (string)($_GET['from'] ?? date('Y-m-01', strtotime('-2 months'))), 'to' => (string)($_GET['to'] ?? date('Y-m-d')), 'q' => (string)($_GET['q'] ?? '')]; $rows = stn_list($db, $scope, $fl); ?>
<form class="card row" style="flex-wrap:wrap"><input type="hidden" name="view" value="list"><select name="status" aria-label="Status"><?= $opts(STN_STATUS, $fl['status'], 'Any status') ?></select><input type="date" name="from" value="<?= h($fl['from']) ?>" aria-label="From"><input type="date" name="to" value="<?= h($fl['to']) ?>" aria-label="To"><input name="q" placeholder="Request, name, department" value="<?= h($fl['q']) ?>"><button class="btn sm">Show</button> <a class="btn sm ghost" href="?<?= h(http_build_query(['view' => 'csv'] + $fl)) ?>">CSV</a></form>
<div class="card"><table><?= $head ?><?php foreach ($rows as $r) echo $row($r); ?><?php if (!$rows): ?><tr><td colspan="7" class="muted">No requests.</td></tr><?php endif; ?></table></div>

<?php elseif ($view === 'settings' && $R['configure']): $rl = role_labels(); ?>
<form method="post" class="card"><?= $hid('settings') ?><h2>Stationery settings</h2>
<?php foreach (['approve_roles' => 'Approve requests (when no approval-matrix rule applies)', 'issue_roles' => 'Issue approved requests'] as $k => $l): ?><p><b><?= h($l) ?></b><br><?php foreach ($rl as $c => $n): ?><label><input type="checkbox" name="<?= $k ?>[]" value="<?= h($c) ?>"<?= in_array($c, $S[$k], true) ? ' checked' : '' ?>> <?= h($n) ?></label> <?php endforeach; ?></p><?php endforeach; ?>
<p><label>Items people pick from (one per line; they may also type their own)<br><textarea name="catalogue" rows="10" cols="40"><?= h($S['catalogue']) ?></textarea></label></p>
<p><label>Most of one item on a line <input name="qty_max" size="5" value="<?= (int)$S['qty_max'] ?>"></label></p>
<p class="muted">To route requests through approvers step by step, add a rule for "Stationery request" on Approval matrix.</p><button class="btn">Save</button></form>
<?php else: ?><div class="card">Your role does not see this.</div><?php endif; ?>
<?php ui_foot();
