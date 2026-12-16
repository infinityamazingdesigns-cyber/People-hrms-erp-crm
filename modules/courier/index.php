<?php
// Courier register — desk (waiting at reception, booked to go out), receive, book, one entry (photos, corrections),
// register + CSV, settings. The person's own parcels are mine.php. Rules in lib/courier.php.
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
require_once WN_ROOT . '/lib/courier.php';
$u = module_require('courier');
$db = pdo(); $S = cour_settings(); $R = cour_rights($u); $scope = cour_scope($u); $uid = (int)$u['id'];
$view = (string)($_GET['view'] ?? 'desk'); $id = (int)($_GET['id'] ?? 0);
$bn = []; foreach (branches(false) as $b) if (cour_in($scope, (int)$b['id'])) $bn[(int)$b['id']] = $b['name'];
cour_purge($db);

if (isset($_GET['photo'])) {
    $p = cour_photo_get($db, (int)$_GET['photo']);
    if (!$p || !cour_in($scope, (int)$p['branch_id'])) { http_response_code(404); exit('Not found'); }
    header('Content-Type: image/jpeg'); header('X-Content-Type-Options: nosniff'); header("Content-Security-Policy: default-src 'none'; sandbox"); header('Cache-Control: private, no-store');
    audit($uid, 'cour_photo_view', '#' . (int)$_GET['photo']); echo $p['bytes']; exit;
}
if ($view === 'csv') {
    if (!$R['report']) { http_response_code(403); exit('Not allowed'); }
    $rows = cour_list($db, $scope, $_GET, 5000);
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="courier-register-' . date('Ymd') . '.csv"');
    echo "\xEF\xBB\xBF" . implode(',', array_map('cour_csv_cell', ['Entry', 'In / out', 'Branch', 'Date', 'Courier', 'AWB', 'Sender / recipient', 'City', 'Person', 'Department', 'For', 'Kind', 'Pieces', 'Condition', 'Status', 'Handed / dispatched', 'Taken by', 'Reason'])) . "\r\n";
    foreach ($rows as $e) echo implode(',', array_map('cour_csv_cell', [$e['entry_no'], $e['dir'] === 'in' ? 'In' : 'Out', $bn[(int)$e['branch_id']] ?? '', $e['at'], $e['company'], $e['awb'], $e['party_name'], $e['party_city'], $e['emp_name'], $e['emp_dept'], $e['addr_to'],
        COUR_KINDS[$e['kind']] ?? $e['kind'], $e['pieces'], COUR_COND[$e['cond']] ?? '', COUR_STATUS[$e['status']] ?? '', $e['handed_at'] ?: $e['dispatched_at'], $e['taken_name'], $e['close_reason']])) . "\r\n";
    audit($uid, 'cour_export', count($rows) . ' rows'); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $a = (string)($_POST['a'] ?? ''); $pid = (int)($_POST['id'] ?? 0); $to = 'index.php';
    try {
        switch ($a) {
            case 'in': $nid = cour_receive($db, $u, $_POST, $_FILES); $nt = $GLOBALS['COUR_NOTIFIED'] ?? null;
                flash(trim('Courier recorded. ' . ($nt ? cour_notified_msg($nt[0], $nt[1]) : '')), $nt && $nt[0] !== 'sent' ? 'err' : 'ok'); $to = '?view=entry&id=' . $nid; break;
            case 'out': $nid = cour_book($db, $u, $_POST, $_FILES); flash('Courier booked.'); $to = '?view=entry&id=' . $nid; break;
            case 'hand': cour_handover($db, $u, $pid, (string)($_POST['taken_code'] ?? ''), $_FILES); flash('Handed over.'); $to = '?view=entry&id=' . $pid; break;
            case 'close': cour_close($db, $u, $pid, (string)($_POST['how'] ?? ''), (string)($_POST['reason'] ?? '')); flash('Saved.'); $to = '?view=entry&id=' . $pid; break;
            case 'dispatch': cour_dispatch($db, $u, $pid, $_POST, $_FILES); flash('Dispatched.'); $to = '?view=entry&id=' . $pid; break;
            case 'correct': cour_correct($db, $u, $pid, (string)($_POST['field'] ?? ''), (string)($_POST['value'] ?? ''), (string)($_POST['reason'] ?? '')); flash('Corrected — the earlier value is kept.'); $to = '?view=entry&id=' . $pid; break;
            case 'settings':
                cour_need($u, 'configure'); [$new, $err] = cour_settings_check($_POST, role_labels()); if ($err) throw new RuntimeException(implode(' ', $err));
                $st = module_states()['courier'] ?? [];
                $db->prepare('INSERT INTO module_state (module_key, enabled, roles, settings, updated_by) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE settings = VALUES(settings), updated_by = VALUES(updated_by)')
                   ->execute(['courier', 1, implode(',', ($st['roles'] ?? []) ?: module_roles('courier')), json_encode($new), $uid]);
                audit($uid, 'module_settings', 'courier'); flash('Settings saved.'); $to = '?view=settings'; break;
            default: throw new RuntimeException('Unknown action.');
        }
    } catch (Throwable $e) {
        flash($e->getMessage(), 'err');
        if (in_array($a, ['in', 'out'], true)) { $_SESSION['cour_form'] = array_diff_key($_POST, ['token' => 1]); $to = '?view=' . $a; }
        elseif ($pid) $to = '?view=entry&id=' . $pid; elseif ($a === 'settings') $to = '?view=settings';
    }
    redirect('index.php' . $to);
}

$f = $_SESSION['cour_form'] ?? []; unset($_SESSION['cour_form']);
$opts = fn(array $o, string $c = '', string $none = '') => ($none !== '' ? '<option value="">' . h($none) . '</option>' : '') . implode('', array_map(fn($k, $l) => '<option value="' . h((string)$k) . '"' . ((string)$k === $c ? ' selected' : '') . '>' . h((string)$l) . '</option>', array_keys($o), $o));
$hid = fn(string $a, int $i = 0) => csrf_field() . '<input type="hidden" name="a" value="' . $a . '">' . ($i ? '<input type="hidden" name="id" value="' . $i . '">' : '');
$people = $R['desk'] ? cour_people($db, $scope) : [];
$linked = $R['desk'] ? cour_linked_codes($db) : [];
$plist = '<datalist id="courPeople">' . implode('', array_map(fn($p) => '<option value="' . h((string)$p['code']) . '">' . h($p['name'] . ' · ' . $p['dept'] . ' · ' . ($bn[(int)$p['branch_id']] ?? '') . (isset($linked[strtoupper((string)$p['code'])]) ? '' : ' · no login, will not be notified')) . '</option>', $people)) . '</datalist>'
    // who the typed code is, shown under each person box (department, branch, and a warning when no login is linked)
    . '<script>(function(){var P=' . json_encode(array_combine(array_map(fn($p) => strtoupper((string)$p['code']), $people) ?: [], array_map(fn($p) => [$p['name'], (string)$p['dept'], $bn[(int)$p['branch_id']] ?? '', isset($linked[strtoupper((string)$p['code'])]) ? 1 : 0], $people) ?: []), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . ';'
    . 'function show(i){var n=i.nextElementSibling;if(!n||!n.classList.contains("cour-who")){n=document.createElement("small");n.className="cour-who";n.style.cssText="display:block;font-size:12.5px";i.after(n);}'
    . 'var p=P[(i.value||"").trim().toUpperCase()];if(!p){n.textContent=i.value?"Not on the list in your branches":"";n.style.color="";return;}'
    . 'n.textContent=p[0]+" · "+[p[1],p[2]].filter(Boolean).join(" · ")+(p[3]?"":" — no login linked: they will not be notified");n.style.color=p[3]?"":"#B42318";}'
    . 'document.addEventListener("input",function(e){if(e.target.matches("input[list=courPeople]"))show(e.target);});'
    . 'document.addEventListener("DOMContentLoaded",function(){document.querySelectorAll("input[list=courPeople]").forEach(function(i){if(i.value)show(i);});});})();</script>';
$cam = fn(string $name, string $label, bool $req = false) => '<label>' . h($label) . ($req ? ' *' : '') . ' <input type="file" name="' . $name . '" accept="image/*" capture="environment"' . ($req ? ' required' : '') . '></label>';
$companies = cour_lines((string)$S['companies']); $coSel = fn(string $c = '') => '<select name="company" aria-label="Courier company">' . $opts(array_combine($companies, $companies) ?: [], $c, 'Courier company…') . '<option value="other">Other (type it)</option></select> <input name="company_other" placeholder="Other courier" size="14">';
$tab = fn(string $v, string $l) => ' <a class="btn sm' . ($view === $v ? '' : ' ghost') . '" href="?view=' . $v . '">' . h($l) . '</a>';
ui_head('Courier register', $u, 'courier'); ?>
<nav class="row" style="flex-wrap:wrap"><?= $tab('desk', 'Desk') ?><?php if ($R['desk']): ?><?= $tab('in', 'Courier received') . $tab('out', 'Book a courier') ?><?php endif; ?><?php if ($R['report']): ?><?= $tab('list', 'Register') ?><?php endif; ?><?php if ($R['configure']): ?><?= $tab('settings', 'Settings') ?><?php endif; ?></nav>

<?php if ($view === 'desk'): $br = (int)($_GET['branch'] ?? 0); $D = cour_desk($db, $scope, $br); ?>
<?php if (count($bn) > 1): ?><form class="card row"><input type="hidden" name="view" value="desk"><select name="branch" aria-label="Branch"><?= $opts($bn, (string)$br, 'Every branch') ?></select><button class="btn sm">Show</button></form><?php endif; ?>
<div class="card"><p>Today: <b><?= $D['in_today'] ?></b> received · <b><?= $D['handed_today'] ?></b> handed over · <b><?= $D['out_today'] ?></b> booked · <b><?= $D['dispatched_today'] ?></b> dispatched<?= $D['late'] ? ' · <b>' . $D['late'] . ' waiting over ' . (int)$S['pending_hours'] . ' h</b>' : '' ?></p></div>
<div class="card"><h2>Waiting at reception (<?= count($D['waiting']) ?>)</h2><?= $plist ?><table><tr><th>Entry</th><th>For</th><th>From</th><th>What</th><th>Waiting</th><th>Hand over</th></tr>
<?php foreach ($D['waiting'] as $e): ?><tr><td><a href="?view=entry&id=<?= (int)$e['id'] ?>"><?= h($e['entry_no']) ?></a><div class="muted"><?= h($bn[(int)$e['branch_id']] ?? '') ?></div></td><td><?= h($e['emp_name'] !== '' ? $e['emp_name'] : 'For ' . $e['addr_to']) ?><div class="muted"><?= h($e['emp_dept']) ?></div></td><td><?= h($e['party_name']) ?><div class="muted"><?= h($e['company'] . ($e['awb'] !== '' ? ' · ' . $e['awb'] : '')) ?></div></td><td><?= h(COUR_KINDS[$e['kind']] ?? '') ?> × <?= (int)$e['pieces'] ?><?= $e['cond'] !== 'ok' ? ' <b>' . h(COUR_COND[$e['cond']]) . '</b>' : '' ?></td><td><?= $e['late'] ? '<b>' . (int)$e['hours'] . ' h</b>' : (int)$e['hours'] . ' h' ?></td>
<td><?php if ($R['desk']): ?><form method="post" enctype="multipart/form-data" class="row" style="flex-wrap:wrap"><?= $hid('hand', (int)$e['id']) ?><input name="taken_code" list="courPeople" size="10" placeholder="Taken by (code)" value="<?= h((string)$e['emp_code']) ?>" required><input type="file" name="photo_handover" accept="image/*" capture="environment" required aria-label="Handover photo"><button class="btn sm">Hand over</button></form><?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$D['waiting']): ?><tr><td colspan="6" class="muted">Nothing waiting.</td></tr><?php endif; ?></table></div>
<div class="card"><h2>Booked, not dispatched yet (<?= count($D['booked']) ?>)</h2><table><tr><th>Entry</th><th>From</th><th>To</th><th>Courier</th><th>Dispatch</th></tr>
<?php foreach ($D['booked'] as $e): ?><tr><td><a href="?view=entry&id=<?= (int)$e['id'] ?>"><?= h($e['entry_no']) ?></a></td><td><?= h($e['emp_name']) ?></td><td><?= h($e['party_name']) ?><div class="muted"><?= h($e['party_city']) ?></div></td><td><?= h($e['company']) ?></td>
<td><?php if ($R['desk']): ?><form method="post" enctype="multipart/form-data" class="row" style="flex-wrap:wrap"><?= $hid('dispatch', (int)$e['id']) ?><input name="awb" size="12" placeholder="AWB" value="<?= h($e['awb']) ?>"><input type="file" name="photo_receipt" accept="image/*" capture="environment" aria-label="Booking receipt photo"><button class="btn sm">Dispatched</button></form><?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$D['booked']): ?><tr><td colspan="5" class="muted">Nothing booked.</td></tr><?php endif; ?></table></div>

<?php elseif ($view === 'in' && $R['desk']): $addr = cour_lines((string)$S['addr_to']); ?>
<form method="post" enctype="multipart/form-data" class="card"><?= $hid('in') ?><input type="hidden" name="token" value="<?= bin2hex(random_bytes(16)) ?>"><?= $plist ?><h2>Courier received</h2>
<p class="row" style="flex-wrap:wrap"><label>For (person) <input name="emp_code" list="courPeople" size="12" value="<?= h((string)($f['emp_code'] ?? '')) ?>"></label> <label>or for <select name="addr_to"><?= $opts(array_combine($addr, $addr) ?: [], (string)($f['addr_to'] ?? ''), '—') ?></select></label> <label>Branch (when no person) <select name="branch_id"><?= $opts($bn, (string)($f['branch_id'] ?? ''), '—') ?></select></label></p>
<p class="row" style="flex-wrap:wrap"><label>Sender * <input name="party_name" required value="<?= h((string)($f['party_name'] ?? '')) ?>"></label> <label>City <input name="party_city" value="<?= h((string)($f['party_city'] ?? '')) ?>"></label> <?= $coSel((string)($f['company'] ?? '')) ?> <label>AWB / docket <input name="awb" size="14" value="<?= h((string)($f['awb'] ?? '')) ?>"></label></p>
<p class="row" style="flex-wrap:wrap"><select name="kind" aria-label="What it is"><?= $opts(COUR_KINDS, (string)($f['kind'] ?? 'doc')) ?></select> <label>Pieces <input name="pieces" size="3" value="<?= h((string)($f['pieces'] ?? '1')) ?>"></label> <label>Condition <select name="cond"><?= $opts(COUR_COND, (string)($f['cond'] ?? 'ok')) ?></select></label></p>
<p class="row" style="flex-wrap:wrap"><?= $cam('photo_parcel', 'Parcel photo', true) . ' ' . $cam('photo_label', 'Label photo') . ' ' . $cam('photo_damage', 'Damage photo (when not OK)') ?></p>
<p><label>Remarks <input name="remarks" style="width:100%" value="<?= h((string)($f['remarks'] ?? '')) ?>"></label></p>
<details><summary>Same AWB already in the register?</summary><input name="dup_reason" placeholder="Why both are kept" style="width:100%"></details>
<p class="muted">Never photograph the delivery person or note their ID or phone. The person's own login is told when a parcel waits for them.</p><button class="btn">Record</button></form>

<?php elseif ($view === 'out' && $R['desk']): ?>
<form method="post" enctype="multipart/form-data" class="card"><?= $hid('out') ?><input type="hidden" name="token" value="<?= bin2hex(random_bytes(16)) ?>"><?= $plist ?><h2>Book a courier</h2>
<p class="row" style="flex-wrap:wrap"><label>Sent by (person) * <input name="emp_code" list="courPeople" size="12" required value="<?= h((string)($f['emp_code'] ?? '')) ?>"></label> <label>Recipient * <input name="party_name" required value="<?= h((string)($f['party_name'] ?? '')) ?>"></label> <label>City <input name="party_city" value="<?= h((string)($f['party_city'] ?? '')) ?>"></label> <label>Postcode <input name="postcode" size="8" value="<?= h((string)($f['postcode'] ?? '')) ?>"></label></p>
<p class="row" style="flex-wrap:wrap"><?= $coSel((string)($f['company'] ?? '')) ?> <label>AWB (or at dispatch) <input name="awb" size="14" value="<?= h((string)($f['awb'] ?? '')) ?>"></label> <label>Reference <input name="reference" value="<?= h((string)($f['reference'] ?? '')) ?>"></label></p>
<p class="row" style="flex-wrap:wrap"><select name="kind" aria-label="What it is"><?= $opts(COUR_KINDS, (string)($f['kind'] ?? 'doc')) ?></select> <label>Pieces <input name="pieces" size="3" value="<?= h((string)($f['pieces'] ?? '1')) ?>"></label> <?= $cam('photo_parcel', 'Parcel photo', true) ?></p>
<p><label>Remarks <input name="remarks" style="width:100%" value="<?= h((string)($f['remarks'] ?? '')) ?>"></label></p>
<details><summary>Same AWB already in the register?</summary><input name="dup_reason" placeholder="Why both are kept" style="width:100%"></details><button class="btn">Book</button></form>

<?php elseif ($view === 'entry'): $e = cour_get($db, $id, $scope); if (!$e): ?><div class="card">Not found.</div><?php else: $ph = cour_photos($db, (int)$e['id']); $cx = cour_corrections($db, (int)$e['id']); ?>
<div class="card"><h2><?= h($e['entry_no']) ?> · <?= $e['dir'] === 'in' ? 'Received' : 'Outgoing' ?> · <?= h(COUR_STATUS[$e['status']]) ?></h2>
<p><?= h($bn[(int)$e['branch_id']] ?? '') ?> · <?= h($e['at']) ?> · <?= h($e['company']) ?><?= $e['awb'] !== '' ? ' · AWB ' . h($e['awb']) : '' ?><?= $e['dup_reason'] !== '' ? ' <span class="muted">(same AWB kept: ' . h($e['dup_reason']) . ')</span>' : '' ?></p>
<p><?= $e['dir'] === 'in' ? 'From ' . h($e['party_name']) . ($e['party_city'] !== '' ? ', ' . h($e['party_city']) : '') . ' · for ' . h($e['emp_name'] !== '' ? $e['emp_name'] . ' (' . $e['emp_code'] . ')' : $e['addr_to']) : 'From ' . h($e['emp_name'] . ' (' . $e['emp_code'] . ')') . ' · to ' . h($e['party_name']) . ($e['party_city'] !== '' ? ', ' . h($e['party_city']) : '') . ($e['postcode'] !== '' ? ' ' . h($e['postcode']) : '') ?></p>
<p><?= h(COUR_KINDS[$e['kind']]) ?> × <?= (int)$e['pieces'] ?><?= $e['dir'] === 'in' ? ' · condition ' . h(COUR_COND[$e['cond']]) : '' ?><?= $e['reference'] !== '' ? ' · ref ' . h($e['reference']) : '' ?><?= $e['remarks'] !== '' ? ' · ' . h($e['remarks']) : '' ?></p>
<?php if ($e['handed_at']): ?><p>Handed over <?= h($e['handed_at']) ?> to <?= h($e['taken_name']) ?><?= $e['emp_code'] && $e['taken_code'] !== $e['emp_code'] ? ' (collecting for ' . h($e['emp_name']) . ')' : '' ?></p><?php endif; ?>
<?= $e['dispatched_at'] ? '<p>Dispatched ' . h($e['dispatched_at']) . '</p>' : '' ?><?= $e['close_reason'] !== '' ? '<p>' . h(COUR_STATUS[$e['status']]) . ': ' . h($e['close_reason']) . '</p>' : '' ?></div>
<div class="card"><h3>Photos</h3><div class="row" style="flex-wrap:wrap"><?php foreach ($ph as $p): ?><figure style="margin:0"><?php if ($p['purged_at']): ?><div class="muted">photo removed (retention)</div><?php else: ?><a href="?photo=<?= (int)$p['id'] ?>" target="_blank" rel="noopener"><img src="?photo=<?= (int)$p['id'] ?>" alt="<?= h(COUR_PHOTO_KINDS[$p['kind']]) ?>" style="max-width:220px;max-height:180px;border-radius:8px"></a><?php endif; ?><figcaption class="muted"><?= h(COUR_PHOTO_KINDS[$p['kind']]) ?></figcaption></figure><?php endforeach; ?></div></div>
<?php if ($R['desk'] && $e['status'] === 'received'): ?><form method="post" class="card row" style="flex-wrap:wrap"><?= $hid('close', (int)$e['id']) ?><select name="how" aria-label="Outcome"><option value="returned">Returned to sender</option><option value="refused">Refused</option></select><input name="reason" placeholder="Reason" required style="flex:1"><button class="btn sm ghost">Save</button></form><?php endif; ?>
<?php if ($R['configure']): ?><form method="post" class="card row" style="flex-wrap:wrap"><?= $hid('correct', (int)$e['id']) ?><select name="field" aria-label="Detail"><?= $opts(COUR_CORRECTABLE) ?></select><input name="value" placeholder="Correct value"><input name="reason" placeholder="Reason" required><button class="btn sm ghost">Correct</button></form><?php endif; ?>
<?php if ($cx): ?><div class="card"><h3>Corrections (earlier values kept)</h3><?php foreach ($cx as $c): ?><div class="muted"><?= h(substr($c['at'], 0, 16)) ?> · <?= h((string)$c['by_name']) ?> · <?= h(COUR_CORRECTABLE[$c['field']] ?? $c['field']) ?>: <?= h((string)$c['old_value']) ?> → <?= h((string)$c['new_value']) ?> — <?= h($c['reason']) ?></div><?php endforeach; ?></div><?php endif; ?>
<?php endif; ?>

<?php elseif ($view === 'list' && $R['report']): $fl = ['dir' => (string)($_GET['dir'] ?? ''), 'status' => (string)($_GET['status'] ?? ''), 'from' => (string)($_GET['from'] ?? date('Y-m-01')), 'to' => (string)($_GET['to'] ?? date('Y-m-d')), 'branch' => (int)($_GET['branch'] ?? 0), 'q' => (string)($_GET['q'] ?? '')]; $rows = cour_list($db, $scope, $fl); ?>
<form class="card row" style="flex-wrap:wrap"><input type="hidden" name="view" value="list"><select name="dir" aria-label="In / out"><?= $opts(['in' => 'Received', 'out' => 'Outgoing'], $fl['dir'], 'In and out') ?></select><select name="status" aria-label="Status"><?= $opts(COUR_STATUS, $fl['status'], 'Any status') ?></select><input type="date" name="from" value="<?= h($fl['from']) ?>" aria-label="From"><input type="date" name="to" value="<?= h($fl['to']) ?>" aria-label="To"><?php if (count($bn) > 1): ?><select name="branch" aria-label="Branch"><?= $opts($bn, (string)$fl['branch'], 'Every branch') ?></select><?php endif; ?><input name="q" placeholder="Entry, AWB, name" value="<?= h($fl['q']) ?>"><button class="btn sm">Show</button> <a class="btn sm ghost" href="?<?= h(http_build_query(['view' => 'csv'] + $fl)) ?>">CSV</a></form>
<div class="card"><table><tr><th>Entry</th><th>Date</th><th>Branch</th><th>Person</th><th>Sender / recipient</th><th>Courier</th><th>Status</th></tr>
<?php foreach ($rows as $e): ?><tr><td><a href="?view=entry&id=<?= (int)$e['id'] ?>"><?= h($e['entry_no']) ?></a></td><td><?= h(substr($e['at'], 0, 16)) ?></td><td><?= h($bn[(int)$e['branch_id']] ?? '') ?></td><td><?= h($e['emp_name'] !== '' ? $e['emp_name'] : $e['addr_to']) ?></td><td><?= h($e['party_name']) ?></td><td><?= h($e['company'] . ($e['awb'] !== '' ? ' · ' . $e['awb'] : '')) ?></td><td><?= h(COUR_STATUS[$e['status']]) ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="7" class="muted">No entries.</td></tr><?php endif; ?></table></div>

<?php elseif ($view === 'settings' && $R['configure']): $rl = role_labels(); ?>
<form method="post" class="card"><?= $hid('settings') ?><h2>Courier register settings</h2>
<?php foreach (['desk_roles' => 'Desk (record, hand over, dispatch)', 'report_roles' => 'Register and export', 'configure_roles' => 'Settings and corrections'] as $k => $l): ?><p><b><?= h($l) ?></b><br><?php foreach ($rl as $c => $n): ?><label><input type="checkbox" name="<?= $k ?>[]" value="<?= h($c) ?>"<?= in_array($c, $S[$k], true) ? ' checked' : '' ?>> <?= h($n) ?></label> <?php endforeach; ?></p><?php endforeach; ?>
<p class="row" style="flex-wrap:wrap"><label>Waiting longer than (hours) turns red <input name="pending_hours" size="4" value="<?= (int)$S['pending_hours'] ?>"></label> <label>Keep photos after closing (months) <input name="keep_months" size="4" value="<?= (int)$S['keep_months'] ?>"></label></p>
<p class="row" style="align-items:flex-start"><label>Courier companies (one per line)<br><textarea name="companies" rows="6" cols="30"><?= h($S['companies']) ?></textarea></label> <label>"For" without a name (one per line)<br><textarea name="addr_to" rows="6" cols="24"><?= h($S['addr_to']) ?></textarea></label></p>
<p class="muted">Branch scope follows the login's ticked branches; a desk-only login with no branch ticked sees none.</p><button class="btn">Save</button></form>
<?php else: ?><div class="card">Your role does not see this.</div><?php endif; ?>
<?php ui_foot();
