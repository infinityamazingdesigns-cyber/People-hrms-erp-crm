<?php
// My stationery requests — raise a request (items from the list or typed), follow where it stands, withdraw while
// it waits. Own requests only.
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
require_once WN_ROOT . '/lib/stationery.php';
$u = module_require_self('stationery');
$db = pdo(); $S = stn_settings(); $uid = (int)$u['id']; $code = strtoupper(trim((string)($u['emp_code'] ?? '')));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf(); $a = (string)($_POST['a'] ?? '');
    try {
        if ($a === 'new') { $id = stn_create($db, $u, $_POST); flash('Request sent.'); redirect('mine.php?id=' . $id); }
        if ($a === 'withdraw') { stn_withdraw($db, $u, (int)($_POST['id'] ?? 0)); flash('Withdrawn.'); }
    } catch (Throwable $e) { flash($e->getMessage(), 'err'); $_SESSION['stn_form'] = array_diff_key($_POST, ['form_token' => 1]); }
    redirect('mine.php');
}
stn_reconcile($db);
$f = $_SESSION['stn_form'] ?? []; unset($_SESSION['stn_form']);
$rows = stn_mine($db, $uid); $cat = stn_lines_of((string)$S['catalogue']);
ui_head('My stationery requests', $u, 'stationery'); ?>
<?php if ($code === ''): ?><div class="card muted">Your login is not linked to an employee record, so you cannot raise a request yet — ask HR.</div><?php else: ?>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="a" value="new"><input type="hidden" name="form_token" value="<?= bin2hex(random_bytes(16)) ?>"><h2>New stationery request</h2>
<datalist id="stnCat"><?php foreach ($cat as $c): ?><option value="<?= h($c) ?>"><?php endforeach; ?></datalist>
<table class="no-tools"><tr><th>Item</th><th>Qty</th><th>Unit</th><th>Remarks</th></tr><?php for ($i = 0; $i < 6; $i++): ?><tr><td><input name="item[]" list="stnCat" value="<?= h((string)(($f['item'] ?? [])[$i] ?? '')) ?>" aria-label="Item"></td><td><input name="qty[]" size="4" inputmode="numeric" value="<?= h((string)(($f['qty'] ?? [])[$i] ?? '')) ?>" aria-label="Quantity"></td><td><input name="unit[]" size="5" value="<?= h((string)(($f['unit'] ?? [])[$i] ?? 'pcs')) ?>" aria-label="Unit"></td><td><input name="remarks[]" value="<?= h((string)(($f['remarks'] ?? [])[$i] ?? '')) ?>" aria-label="Remarks"></td></tr><?php endfor; ?></table>
<p class="row" style="flex-wrap:wrap"><label>Needed by <input type="date" name="needed_by" min="<?= date('Y-m-d') ?>" value="<?= h((string)($f['needed_by'] ?? '')) ?>"></label><input name="purpose" placeholder="Purpose (optional)" size="40" value="<?= h((string)($f['purpose'] ?? '')) ?>"><button class="btn">Send request</button></p></form>
<?php endif; ?>
<div class="card"><h2>My requests</h2><table class="no-tools"><tr><th>Request</th><th>Date</th><th>Items</th><th>Where it stands</th><th></th></tr>
<?php foreach ($rows as $r): $L = stn_req_lines($db, (int)$r['id']); $ar = stn_appr_req($db, (int)$r['id']); $C = stn_can($r, $uid, ['approve' => false, 'issue' => false], (bool)$ar, false); ?><tr<?= (int)($_GET['id'] ?? 0) === (int)$r['id'] ? ' style="outline:2px solid var(--accent,#f5b400)"' : '' ?>><td><?= h($r['req_no']) ?></td><td><?= h(substr($r['created_at'], 0, 10)) ?></td><td><?= h(implode(', ', array_map(fn($l) => $l['item'] . ' × ' . ($l['issued_qty'] !== null ? $l['issued_qty'] . ' of ' : '') . $l['qty'], $L))) ?></td>
<td><?= h(STN_STATUS[$r['status']] ?? '') ?><?= $ar && $r['status'] === 'pending' ? '<div class="muted">' . h(appr_note($db, 'stn_req', (string)$r['id'])) . '</div>' : '' ?><?= $r['decide_note'] !== '' ? '<div class="muted">' . h($r['decide_note']) . '</div>' : '' ?><?= $r['status'] === 'issued' ? '<div class="muted">collect it from the store</div>' : '' ?></td>
<td><?php if ($C['withdraw']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="a" value="withdraw"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn sm ghost">Withdraw</button></form><?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="5" class="muted">No requests yet.</td></tr><?php endif; ?></table></div>
<?php ui_foot();
