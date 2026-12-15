<?php
// Uniform, PPE & quarters — stock (items, receive, opening, count), issue & return on a slip, the ledger + CSV,
// employee-wise holdings with next set due and leavers still holding, staff quarters (rooms, beds, vacate),
// entries to confirm, settings. Rules in lib/uniform.php; the person's own kit and bed are on mine.php.
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
require_once WN_ROOT . '/lib/uniform.php';
$u = module_require('uniform');
$db = pdo(); $S = unf_settings(); $R = unf_rights($u); $scope = unf_scope($u); $uid = (int)$u['id'];
$view = (string)($_GET['view'] ?? 'stock'); $id = (int)($_GET['id'] ?? 0);
$bn = []; foreach (branches(false) as $b) if (unf_in($scope, (int)$b['id'])) $bn[(int)$b['id']] = $b['name'];

if ($view === 'csv') {
    $rows = unf_moves($db, $scope, $_GET, 5000);
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="uniform-ledger-' . date('Ymd') . '.csv"');
    echo "\xEF\xBB\xBF" . implode(',', array_map('unf_csv_cell', ['Line', 'Date', 'Slip', 'Branch', 'Item', 'Size', 'What', 'Qty', 'Stock change', 'Person / place', 'Code', 'On whose instruction', 'How', 'Reference', 'Note', 'Entered by', 'Confirmed by', 'Reversed'])) . "\r\n";
    foreach ($rows as $m) echo implode(',', array_map('unf_csv_cell', [$m['id'], $m['on_day'], $m['slip_no'], $bn[(int)$m['branch_id']] ?? '', $m['item_name'], $m['size'], UNF_KINDS[$m['kind']] ?? $m['kind'], $m['qty'], $m['delta'], $m['person_name'], $m['person_code'], $m['inst_by'], UNF_INST_HOW[$m['inst_how']] ?? '', $m['inst_ref'], $m['note'], $m['by_name'], $m['conf_name'] ?? '', $m['reversed_by'] ? 'yes' : ''])) . "\r\n";
    audit($uid, 'unf_export', count($rows) . ' rows'); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $a = (string)($_POST['a'] ?? ''); $pid = (int)($_POST['id'] ?? 0); $to = '?view=' . rawurlencode((string)($_POST['back'] ?? 'stock'));
    try {
        switch ($a) {
            case 'item': unf_item_save($db, $u, $_POST); flash('Item saved.'); break;
            case 'item_off': unf_item_switch($db, $u, $pid, false, (string)($_POST['reason'] ?? '')); flash('Item switched off.'); break;
            case 'item_on': unf_item_switch($db, $u, $pid, true, ''); flash('Item switched on.'); break;
            case 'move': $slip = unf_move_add($db, $u, $_POST); flash('Saved' . ($slip !== '' ? ' on slip ' . $slip : '') . '.'); if ($slip !== '') $to = '?view=slip&no=' . rawurlencode($slip); break;
            case 'reverse': unf_reverse($db, $u, $pid, (string)($_POST['reason'] ?? '')); flash('Reversed — the original line stays in the ledger.'); break;
            case 'confirm': $n = unf_confirm($db, $u, (string)($_POST['what'] ?? 'move'), (array)($_POST['ids'] ?? [])); flash($n ? "Confirmed $n." : 'Nothing confirmed — your own entries wait for someone else.'); $to = '?view=confirm'; break;
            case 'room': $rid = unf_room_save($db, $u, $_POST); flash('Room saved.'); $to = '?view=room&id=' . $rid; break;
            case 'room_off': unf_room_switch($db, $u, $pid, false, (string)($_POST['reason'] ?? '')); flash('Room switched off.'); $to = '?view=rooms'; break;
            case 'room_on': unf_room_switch($db, $u, $pid, true, ''); flash('Room switched on.'); $to = '?view=rooms'; break;
            case 'stay': unf_stay_add($db, $u, $pid, $_POST); flash('Bed allotted.'); $to = '?view=room&id=' . $pid; break;
            case 'vacate': unf_stay_end($db, $u, $pid, (string)($_POST['till'] ?? ''), (string)($_POST['note'] ?? '')); flash('Vacated — the stay stays in the history.'); $to = '?view=room&id=' . (int)($_POST['room'] ?? 0); break;
            case 'settings':
                unf_need($u, 'configure'); [$new, $err] = unf_settings_check($_POST, role_labels()); if ($err) throw new RuntimeException(implode(' ', $err));
                $st = module_states()['uniform'] ?? [];
                $db->prepare('INSERT INTO module_state (module_key, enabled, roles, settings, updated_by) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE settings = VALUES(settings), updated_by = VALUES(updated_by)')
                   ->execute(['uniform', 1, implode(',', ($st['roles'] ?? []) ?: module_roles('uniform')), json_encode($new), $uid]);
                audit($uid, 'module_settings', 'uniform'); flash('Settings saved.'); $to = '?view=settings'; break;
            default: throw new RuntimeException('Unknown action.');
        }
    } catch (Throwable $e) { flash($e->getMessage(), 'err'); if ($a === 'move') $_SESSION['unf_form'] = array_diff_key($_POST, ['form_token' => 1]); }
    redirect('index.php' . $to);
}

$f = $_SESSION['unf_form'] ?? []; unset($_SESSION['unf_form']);
$opts = fn(array $o, string $c = '', string $none = '') => ($none !== '' ? '<option value="">' . h($none) . '</option>' : '') . implode('', array_map(fn($k, $l) => '<option value="' . h((string)$k) . '"' . ((string)$k === $c ? ' selected' : '') . '>' . h((string)$l) . '</option>', array_keys($o), $o));
$hid = fn(string $a, int $i = 0, string $back = '') => csrf_field() . '<input type="hidden" name="a" value="' . $a . '">' . ($i ? '<input type="hidden" name="id" value="' . $i . '">' : '') . ($back !== '' ? '<input type="hidden" name="back" value="' . h($back) . '">' : '');
$tab = fn(string $v, string $l) => ' <a class="btn sm' . ($view === $v ? '' : ' ghost') . '" href="?view=' . $v . '">' . h($l) . '</a>';
$itemName = fn(array $i) => $i['name'] . ($i['size'] !== '' ? ' (' . $i['size'] . ')' : '');
$items = unf_items($db, $scope);
$itemOpts = fn() => implode('', array_map(fn($i) => '<option value="' . (int)$i['id'] . '">' . h($itemName($i) . ' · ' . ($bn[(int)$i['branch_id']] ?? '') . ' · in stock ' . $i['stock']) . '</option>', $items));
$inst = function () use ($opts, $f) {
    return '<fieldset class="row" style="flex-wrap:wrap;border:1px solid var(--line,#ddd);border-radius:8px;padding:8px"><legend>On whose instruction *</legend>'
        . '<input name="inst_by" required placeholder="Name of the person who asked" value="' . h((string)($f['inst_by'] ?? '')) . '">'
        . '<select name="inst_how" aria-label="How">' . $opts(UNF_INST_HOW, (string)($f['inst_how'] ?? ''), 'How they asked…') . '</select>'
        . '<input name="inst_ref" placeholder="Reference (message, note no.)" value="' . h((string)($f['inst_ref'] ?? '')) . '"></fieldset>';
};
$lines = fn(int $n = 4) => '<table class="no-tools"><tr><th>Item</th><th>Qty</th></tr>' . str_repeat('<tr><td><select name="item[]" aria-label="Item"><option value="">—</option>' . $itemOpts() . '</select></td><td><input name="qty[]" size="4" inputmode="numeric" aria-label="Quantity"></td></tr>', $n) . '</table>';
$wait = $R['confirm'] ? unf_waiting($db, $u) : 0;
ui_head('Uniform, PPE & quarters', $u, 'uniform'); ?>
<nav class="row" style="flex-wrap:wrap"><?= $tab('stock', 'Stock') . $tab('allot', 'Issue & return') . $tab('ledger', 'Ledger') . $tab('people', 'Employee-wise') . $tab('rooms', 'Quarters') ?><?php if ($R['confirm']): ?><?= $tab('confirm', 'To confirm' . ($wait ? " ($wait)" : '')) ?><?php endif; ?><?php if ($R['configure']): ?><?= $tab('settings', 'Settings') ?><?php endif; ?></nav>

<?php if ($view === 'stock'): $all = unf_items($db, $scope, isset($_GET['all'])); ?>
<div class="card"><h2>Stock</h2><table><tr><th>Item</th><th>Category</th><th>Branch</th><th>In stock</th><th>With people</th><th>Reorder at</th><th>Next set after</th><th></th></tr>
<?php foreach ($all as $i): $low = (int)$i['reorder_at'] > 0 && (int)$i['stock'] <= (int)$i['reorder_at']; ?><tr><td><?= h($itemName($i)) ?><?= !(int)$i['active'] ? ' <span class="muted">(off: ' . h($i['off_reason']) . ')</span>' : '' ?></td><td><?= h(UNF_CATS[$i['category']] ?? '') ?></td><td><?= h($bn[(int)$i['branch_id']] ?? '') ?></td><td><?= $low ? '<b>' . (int)$i['stock'] . ' · reorder</b>' : (int)$i['stock'] ?> <?= h($i['unit']) ?></td><td><?= (int)$i['issued'] ?></td><td><?= (int)$i['reorder_at'] ?: '—' ?></td><td><?= (int)$i['life_months'] ? (int)$i['life_months'] . ' months' : '—' ?></td>
<td><?php if ($R['stock']): ?><?php if ((int)$i['active']): ?><details><summary>Change</summary><form method="post" class="row" style="flex-wrap:wrap"><?= $hid('item', (int)$i['id']) ?><select name="category" aria-label="Category"><?= $opts(UNF_CATS, $i['category']) ?></select><input name="name" value="<?= h($i['name']) ?>" aria-label="Name"><input name="size" size="5" value="<?= h($i['size']) ?>" aria-label="Size"><input name="unit" size="4" value="<?= h($i['unit']) ?>" aria-label="Unit"><input name="reorder_at" size="4" value="<?= (int)$i['reorder_at'] ?>" aria-label="Reorder at"><input name="life_months" size="3" value="<?= (int)$i['life_months'] ?>" aria-label="Months to next set"><button class="btn sm">Save</button></form>
<form method="post" class="row"><?= $hid('item_off', (int)$i['id']) ?><input name="reason" placeholder="Why switch off" required><button class="btn sm ghost">Switch off</button></form></details><?php else: ?><form method="post"><?= $hid('item_on', (int)$i['id']) ?><button class="btn sm ghost">Switch on</button></form><?php endif; ?><?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$all): ?><tr><td colspan="8" class="muted">No items yet<?= $R['stock'] ? ' — add the first one below' : '' ?>.</td></tr><?php endif; ?></table>
<p><a href="?view=stock<?= isset($_GET['all']) ? '' : '&all=1' ?>"><?= isset($_GET['all']) ? 'Hide switched-off items' : 'Show switched-off items' ?></a></p></div>
<?php if ($R['stock']): ?>
<form method="post" class="card"><?= $hid('item') ?><h3>Add an item</h3><p class="row" style="flex-wrap:wrap"><select name="branch_id" required aria-label="Branch"><?= $opts($bn, '', 'Branch…') ?></select><select name="category" aria-label="Category"><?= $opts(UNF_CATS) ?></select><input name="name" required placeholder="Item (e.g. Shirt, Safety shoes)"><input name="size" size="6" placeholder="Size"><input name="unit" size="5" value="pcs" aria-label="Unit"><label>Reorder at <input name="reorder_at" size="4" value="0"></label><label>Next set after (months) <input name="life_months" size="3" value="0"></label><button class="btn sm">Add</button></p>
<p class="muted">Each size is its own line, so stock is counted per size.</p></form>
<?php if ($items): ?><form method="post" class="card"><?= $hid('move', 0, 'stock') ?><input type="hidden" name="form_token" value="<?= bin2hex(random_bytes(16)) ?>"><h3>Stock in</h3>
<p class="row" style="flex-wrap:wrap"><select name="kind" aria-label="What"><?= $opts(['in' => 'Received', 'open' => 'Opening stock', 'adj' => 'Count adjustment'], (string)($f['kind'] ?? 'in')) ?></select><select name="adj_dir" aria-label="Adjustment"><option value="+">+ (more than the books)</option><option value="-">− (less than the books)</option></select><input type="date" name="on_day" value="<?= h((string)($f['on_day'] ?? date('Y-m-d'))) ?>" aria-label="Date"><input name="note" placeholder="Note (supplier, bill, count)" value="<?= h((string)($f['note'] ?? '')) ?>"></p>
<?= $lines() ?><?= $inst() ?><p><button class="btn">Save</button></p></form><?php endif; ?>
<?php endif; ?>

<?php elseif ($view === 'allot'): ?>
<?php if (!$R['allot']): ?><div class="card">Your role cannot issue items.</div><?php elseif (!$items): ?><div class="card">Add items on Stock first.</div><?php else: $pp = unf_people($db, $scope, true); ?>
<datalist id="unfPeople"><?php foreach ($pp as $p): ?><option value="<?= h($p['name'] . ' (' . $p['code'] . ')') ?>"><?= h(($p['kind'] === 'worker' ? 'Production · ' : '') . $p['dept'] . ' · ' . ($bn[(int)$p['branch_id']] ?? '') . (!(int)$p['on_roll'] ? ' · left' : '')) ?></option><?php endforeach; ?></datalist>
<form method="post" class="card"><?= $hid('move', 0, 'allot') ?><input type="hidden" name="form_token" value="<?= bin2hex(random_bytes(16)) ?>"><h2>Issue or take back</h2>
<p class="row" style="flex-wrap:wrap"><select name="kind" aria-label="What"><?= $opts(['issue' => 'Issue', 'return' => 'Take back (return)'], (string)($f['kind'] ?? 'issue')) ?></select>
<select name="person_kind" aria-label="To"><?= $opts(['emp' => 'A person', 'party' => 'A branch / exhibition / other'], (string)($f['person_kind'] ?? 'emp')) ?></select>
<input name="person" list="unfPeople" size="28" placeholder="Person (type a name or code)" value="<?= h((string)($f['person'] ?? '')) ?>"><input name="party" placeholder="Or the place it went to" value="<?= h((string)($f['party'] ?? '')) ?>"><input type="date" name="on_day" value="<?= h((string)($f['on_day'] ?? date('Y-m-d'))) ?>" aria-label="Date"></p>
<?= $lines() ?><?= $inst() ?><p><input name="note" placeholder="Note" style="width:100%" value="<?= h((string)($f['note'] ?? '')) ?>"></p><button class="btn">Save slip</button></form>
<?php endif; ?>

<?php elseif ($view === 'slip'): $no = (string)($_GET['no'] ?? ''); $ms = array_values(array_filter(unf_moves($db, $scope, [], 5000), fn($m) => $m['slip_no'] === $no)); ?>
<div class="card"><?php if (!$ms): ?>Slip not found.<?php else: $m0 = end($ms); ?><h2>Slip <?= h($no) ?></h2>
<p><?= h(UNF_KINDS[$m0['kind']] ?? '') ?> · <?= h($m0['on_day']) ?> · <?= h($bn[(int)$m0['branch_id']] ?? '') ?></p><p><b><?= h($m0['person_name']) ?></b><?= $m0['person_code'] !== '' ? ' (' . h($m0['person_code']) . ')' : '' ?></p>
<table class="no-tools"><tr><th>Item</th><th>Qty</th><th></th></tr><?php foreach (array_reverse($ms) as $m): ?><tr><td><?= h($itemName(['name' => $m['item_name'], 'size' => $m['size']])) ?></td><td><?= (int)$m['qty'] ?> <?= h($m['unit']) ?></td><td><?= $m['kind'] === 'rev' ? 'reversal' : ($m['reversed_by'] ? 'reversed' : '') ?></td></tr><?php endforeach; ?></table>
<p>On the instruction of <b><?= h($m0['inst_by']) ?></b><?= $m0['inst_how'] !== '' ? ' (' . h(UNF_INST_HOW[$m0['inst_how']] ?? '') . ')' : '' ?><?= $m0['inst_ref'] !== '' ? ' · ' . h($m0['inst_ref']) : '' ?></p>
<p>Entered by <?= h((string)$m0['by_name']) ?> · <?= $m0['conf_at'] ? 'confirmed by ' . h((string)$m0['conf_name']) : 'waiting for confirmation' ?></p>
<p style="margin-top:40px" class="row"><span style="flex:1">Received by ____________________</span><span style="flex:1">Issued by ____________________</span></p>
<button class="btn sm ghost" onclick="window.print()">Print</button><?php endif; ?></div>

<?php elseif ($view === 'ledger'): $fl = ['item' => (int)($_GET['item'] ?? 0), 'kind' => (string)($_GET['kind'] ?? ''), 'from' => (string)($_GET['from'] ?? date('Y-m-01', strtotime('-2 months'))), 'to' => (string)($_GET['to'] ?? date('Y-m-d'))]; $rows = unf_moves($db, $scope, $fl); ?>
<form class="card row" style="flex-wrap:wrap"><input type="hidden" name="view" value="ledger"><select name="item" aria-label="Item"><option value="">Every item</option><?php foreach ($items as $i): ?><option value="<?= (int)$i['id'] ?>"<?= $fl['item'] === (int)$i['id'] ? ' selected' : '' ?>><?= h($itemName($i)) ?></option><?php endforeach; ?></select><select name="kind" aria-label="What"><?= $opts(UNF_KINDS, $fl['kind'], 'Everything') ?></select><input type="date" name="from" value="<?= h($fl['from']) ?>" aria-label="From"><input type="date" name="to" value="<?= h($fl['to']) ?>" aria-label="To"><button class="btn sm">Show</button> <a class="btn sm ghost" href="?<?= h(http_build_query(['view' => 'csv'] + $fl)) ?>">CSV</a></form>
<div class="card"><table><tr><th>Date</th><th>Slip</th><th>Item</th><th>What</th><th>Qty</th><th>Person / place</th><th>Instruction</th><th>Entered / confirmed</th><th></th></tr>
<?php foreach ($rows as $m): ?><tr><td><?= h($m['on_day']) ?></td><td><?= $m['slip_no'] !== '' ? '<a href="?view=slip&no=' . h(rawurlencode($m['slip_no'])) . '">' . h($m['slip_no']) . '</a>' : '' ?></td><td><?= h($itemName(['name' => $m['item_name'], 'size' => $m['size']])) ?></td><td><?= h(UNF_KINDS[$m['kind']] ?? '') ?><?= $m['reversed_by'] ? ' <span class="muted">(reversed)</span>' : '' ?></td><td><?= (int)$m['delta'] > 0 ? '+' : '' ?><?= (int)$m['delta'] ?: (int)$m['qty'] ?></td><td><?= h($m['person_name']) ?></td><td><?= h($m['inst_by']) ?><div class="muted"><?= h($m['note']) ?></div></td><td><?= h((string)$m['by_name']) ?><div class="muted"><?= $m['conf_at'] ? '✓ ' . h((string)$m['conf_name']) : 'to confirm' ?></div></td>
<td><?php if (!$m['reversed_by'] && $m['kind'] !== 'rev' && ($R['stock'] || $R['allot'])): ?><details><summary>Reverse</summary><form method="post" class="row"><?= $hid('reverse', (int)$m['id'], 'ledger') ?><input name="reason" placeholder="Why" required><button class="btn sm ghost">Reverse</button></form></details><?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="9" class="muted">Nothing in this period.</td></tr><?php endif; ?></table></div>

<?php elseif ($view === 'people'): $H = unf_holdings($db, $scope); $lv = unf_leavers($db, $scope); $today = date('Y-m-d'); $by = []; foreach ($H as $h) $by[$h['person_code']][] = $h; ?>
<?php if ($lv): ?><div class="card"><h2>Left, still holding (<?= count($lv) ?>)</h2><table><tr><th>Person</th><th>Items</th><th>Bed</th></tr><?php foreach ($lv as $c => $l): ?><tr><td><?= h($l['name']) ?> (<?= h((string)$c) ?>)</td><td><?= h(implode(', ', $l['items'] ?? [])) ?></td><td><?= h($l['bed'] ?? '') ?></td></tr><?php endforeach; ?></table></div><?php endif; ?>
<div class="card"><h2>Employee-wise</h2><table><tr><th>Person</th><th>Holds</th><th>Last issued</th><th>Next set</th></tr>
<?php foreach ($by as $c => $hs): foreach ($hs as $k => $h): $due = unf_next_due((string)$h['last_issue'], (int)$h['life_months']); $st = unf_due_state($due, $today, (int)$S['soon_days']); ?><tr><td><?= $k === 0 ? h($h['person_name']) . ' (' . h((string)$c) . ')' . ($h['person_kind'] === 'worker' ? ' <span class="muted">production</span>' : '') : '' ?></td><td><?= h($itemName(['name' => $h['item_name'], 'size' => $h['size']])) ?> × <?= (int)$h['held'] ?></td><td><?= h((string)$h['last_issue']) ?></td><td><?= $due === '' ? '—' : ($st === 'due' ? '<b>Due ' . h($due) . '</b>' : ($st === 'soon' ? 'Soon · ' . h($due) : h($due))) ?></td></tr><?php endforeach; endforeach; ?>
<?php if (!$by): ?><tr><td colspan="4" class="muted">Nothing issued yet.</td></tr><?php endif; ?></table></div>

<?php elseif ($view === 'rooms'): $rooms = unf_rooms($db, $scope, isset($_GET['all'])); $tb = array_sum(array_column($rooms, 'beds')); $tt = array_sum(array_column($rooms, 'taken')); ?>
<div class="card"><h2>Quarters</h2><p><?= count($rooms) ?> rooms · <?= $tt ?> of <?= $tb ?> beds taken · <?= max(0, $tb - $tt) ?> free</p>
<table><tr><th>Room</th><th>Branch</th><th>Beds</th><th>Staying</th><th>Facilities</th></tr><?php foreach ($rooms as $r): ?><tr><td><a href="?view=room&id=<?= (int)$r['id'] ?>"><?= h(trim($r['block'] . ' ' . $r['name'])) ?></a><?= !(int)$r['active'] ? ' <span class="muted">(off)</span>' : '' ?></td><td><?= h($bn[(int)$r['branch_id']] ?? '') ?></td><td><?= (int)$r['taken'] ?> / <?= (int)$r['beds'] ?><?= (int)$r['taken'] >= (int)$r['beds'] ? ' · full' : '' ?></td><td><?= (int)$r['members'] ? (int)$r['members'] . ' in all' : '' ?></td><td><?= h($r['facilities']) ?></td></tr><?php endforeach; ?>
<?php if (!$rooms): ?><tr><td colspan="5" class="muted">No rooms yet.</td></tr><?php endif; ?></table><p><a href="?view=rooms<?= isset($_GET['all']) ? '' : '&all=1' ?>"><?= isset($_GET['all']) ? 'Hide switched-off rooms' : 'Show switched-off rooms' ?></a></p></div>
<?php if ($R['stock']): ?><form method="post" class="card"><?= $hid('room') ?><h3>Add a room</h3><p class="row" style="flex-wrap:wrap"><select name="branch_id" required aria-label="Branch"><?= $opts($bn, '', 'Branch…') ?></select><input name="block" placeholder="Block / building" size="12"><input name="name" placeholder="Room no." size="8" required><label>Beds <input name="beds" size="3" value="2"></label><label>Total staying incl. family <input name="members" size="3" value="0"></label><input name="facilities" placeholder="Facilities (gas, fan, cooler…)" size="28"><button class="btn sm">Add</button></p></form><?php endif; ?>

<?php elseif ($view === 'room'): $r = unf_room_get($db, $id); if (!$r || !unf_in($scope, (int)$r['branch_id'])): ?><div class="card">Room not found.</div><?php else: $cur = unf_stays($db, $id); $all = unf_stays($db, $id, false); $pp = unf_people($db, $scope); ?>
<div class="card"><h2><?= h(trim($r['block'] . ' ' . $r['name'])) ?> · <?= h($bn[(int)$r['branch_id']] ?? '') ?></h2><p><?= (int)$r['taken'] ?> of <?= (int)$r['beds'] ?> beds taken<?= (int)$r['members'] ? ' · ' . (int)$r['members'] . ' staying in all' : '' ?><?= $r['facilities'] !== '' ? ' · ' . h($r['facilities']) : '' ?></p>
<table class="no-tools"><tr><th>Staying</th><th>Since</th><th>On whose instruction</th><th>Confirmed</th><th></th></tr><?php foreach ($cur as $s): ?><tr><td><?= h($s['person_name']) ?><?= $s['person_code'] !== '' ? ' (' . h($s['person_code']) . ')' : ' <span class="muted">' . h(UNF_PERSON_KINDS[$s['person_kind']] ?? '') . '</span>' ?></td><td><?= h($s['since']) ?></td><td><?= h($s['inst_by']) ?></td><td><?= $s['conf_at'] ? '✓ ' . h((string)$s['conf_name']) : 'to confirm' ?></td>
<td><?php if ($R['allot']): ?><form method="post" class="row"><?= $hid('vacate', (int)$s['id']) ?><input type="hidden" name="room" value="<?= (int)$r['id'] ?>"><input type="date" name="till" value="<?= date('Y-m-d') ?>" aria-label="Left on"><input name="note" placeholder="Note"><button class="btn sm ghost">Vacate</button></form><?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$cur): ?><tr><td colspan="5" class="muted">Nobody stays here now.</td></tr><?php endif; ?></table></div>
<?php if ($R['allot'] && (int)$r['active'] && (int)$r['taken'] < (int)$r['beds']): ?><datalist id="unfPeople"><?php foreach ($pp as $p): ?><option value="<?= h($p['name'] . ' (' . $p['code'] . ')') ?>"><?= h(($p['kind'] === 'worker' ? 'Production · ' : '') . $p['dept']) ?></option><?php endforeach; ?></datalist>
<form method="post" class="card"><?= $hid('stay', (int)$r['id']) ?><h3>Allot a bed</h3><p class="row" style="flex-wrap:wrap"><input name="person" list="unfPeople" size="28" placeholder="Person (name or code)"><label><input type="checkbox" name="family" value="1"> Family / not on the list:</label><input name="name" placeholder="Their name"><input type="date" name="since" value="<?= date('Y-m-d') ?>" aria-label="Since"><input name="inst_by" required placeholder="On whose instruction *"><button class="btn sm">Allot</button></p></form><?php endif; ?>
<?php if ($R['stock']): ?><details class="card"><summary>Change the room</summary><form method="post" class="row" style="flex-wrap:wrap"><?= $hid('room', (int)$r['id']) ?><input name="block" value="<?= h($r['block']) ?>" aria-label="Block"><input name="name" value="<?= h($r['name']) ?>" aria-label="Room"><label>Beds <input name="beds" size="3" value="<?= (int)$r['beds'] ?>"></label><label>Total staying <input name="members" size="3" value="<?= (int)$r['members'] ?>"></label><input name="facilities" value="<?= h($r['facilities']) ?>" aria-label="Facilities"><input name="note" value="<?= h($r['note']) ?>" aria-label="Note"><button class="btn sm">Save</button></form>
<?php if ((int)$r['active']): ?><form method="post" class="row"><?= $hid('room_off', (int)$r['id']) ?><input name="reason" placeholder="Why switch off" required><button class="btn sm ghost">Switch off</button></form><?php else: ?><form method="post"><?= $hid('room_on', (int)$r['id']) ?><button class="btn sm ghost">Switch on</button></form><?php endif; ?></details><?php endif; ?>
<?php $past = array_filter($all, fn($s) => $s['till'] !== null); if ($past): ?><div class="card"><h3>Earlier stays</h3><?php foreach ($past as $s): ?><div class="muted"><?= h($s['person_name']) ?> · <?= h($s['since']) ?> → <?= h((string)$s['till']) ?><?= $s['end_note'] !== '' ? ' · ' . h($s['end_note']) : '' ?></div><?php endforeach; ?></div><?php endif; ?>
<?php endif; ?>

<?php elseif ($view === 'confirm' && $R['confirm']): $W = unf_unconfirmed($db, $scope); $super = in_array('SUPERADMIN', unf_roles($u), true); ?>
<form method="post" class="card"><?= $hid('confirm') ?><input type="hidden" name="what" value="move"><h2>Movements to confirm</h2><table class="no-tools"><tr><th></th><th>Date</th><th>Item</th><th>What</th><th>Person</th><th>Instruction</th><th>Entered by</th></tr>
<?php foreach ($W['moves'] as $m): $own = !$super && (int)$m['by_user'] === $uid; ?><tr><td><input type="checkbox" name="ids[]" value="<?= (int)$m['id'] ?>"<?= $own ? ' disabled title="Your own entry"' : '' ?> aria-label="Confirm"></td><td><?= h($m['on_day']) ?></td><td><?= h($itemName(['name' => $m['item_name'], 'size' => $m['size']])) ?> × <?= (int)$m['qty'] ?></td><td><?= h(UNF_KINDS[$m['kind']] ?? '') ?></td><td><?= h($m['person_name']) ?></td><td><?= h($m['inst_by']) ?></td><td><?= h((string)$m['by_name']) ?><?= $own ? ' <span class="muted">(yours)</span>' : '' ?></td></tr><?php endforeach; ?>
<?php if (!$W['moves']): ?><tr><td colspan="7" class="muted">Nothing to confirm.</td></tr><?php endif; ?></table><?php if ($W['moves']): ?><button class="btn sm">Confirm ticked</button><?php endif; ?></form>
<form method="post" class="card"><?= $hid('confirm') ?><input type="hidden" name="what" value="stay"><h2>Beds to confirm</h2><table class="no-tools"><tr><th></th><th>Room</th><th>Staying</th><th>Since</th><th>Instruction</th><th>Entered by</th></tr>
<?php foreach ($W['stays'] as $s): $own = !$super && (int)$s['by_user'] === $uid; ?><tr><td><input type="checkbox" name="ids[]" value="<?= (int)$s['id'] ?>"<?= $own ? ' disabled' : '' ?> aria-label="Confirm"></td><td><?= h(trim($s['block'] . ' ' . $s['room_name'])) ?></td><td><?= h($s['person_name']) ?></td><td><?= h($s['since']) ?></td><td><?= h($s['inst_by']) ?></td><td><?= h((string)$s['by_name']) ?></td></tr><?php endforeach; ?>
<?php if (!$W['stays']): ?><tr><td colspan="6" class="muted">Nothing to confirm.</td></tr><?php endif; ?></table><?php if ($W['stays']): ?><button class="btn sm">Confirm ticked</button><?php endif; ?></form>

<?php elseif ($view === 'settings' && $R['configure']): $rl = role_labels(); ?>
<form method="post" class="card"><?= $hid('settings') ?><h2>Uniform, PPE & quarters settings</h2>
<?php foreach (['stock_roles' => 'Add stock, items and rooms', 'allot_roles' => 'Issue, take back, allot and vacate beds', 'confirm_roles' => 'Confirm others\' entries (their own are confirmed at once)'] as $k => $l): ?><p><b><?= h($l) ?></b><br><?php foreach ($rl as $c => $n): ?><label><input type="checkbox" name="<?= $k ?>[]" value="<?= h($c) ?>"<?= in_array($c, $S[$k], true) ? ' checked' : '' ?>> <?= h($n) ?></label> <?php endforeach; ?></p><?php endforeach; ?>
<p><label>"Next set soon" starts this many days before it is due <input name="soon_days" size="4" value="<?= (int)$S['soon_days'] ?>"></label></p>
<p class="muted">Who sees the module at all is set on Admin → Modules. Branch scope follows the login's ticked branches.</p><button class="btn">Save</button></form>
<?php else: ?><div class="card">Your role does not see this.</div><?php endif; ?>
<?php ui_foot();
