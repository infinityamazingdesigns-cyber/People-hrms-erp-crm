<?php
// My couriers — the login's own parcels (addressed to them, sent by them, or collected by them) and the
// "Courier received" voice switch for this device. ?waiting=1 answers the voice check (count + newest id only).
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
require_once WN_ROOT . '/lib/courier.php';
$u = module_require_self('courier');
$db = pdo(); $code = strtoupper(trim((string)($u['emp_code'] ?? '')));
if (isset($_GET['waiting'])) { header('Content-Type: application/json'); header('Cache-Control: no-store'); echo json_encode(cour_waiting_mine($db, $u)); exit; }
if (isset($_GET['photo'])) {
    $p = cour_photo_get($db, (int)$_GET['photo']);
    $own = false;
    if ($p && $code !== '') { $s = $db->prepare('SELECT 1 FROM cour_photo ph JOIN cour_entry e ON e.id = ph.entry_id WHERE ph.id = ? AND (e.emp_code = ? OR e.taken_code = ?)'); $s->execute([(int)$_GET['photo'], $code, $code]); $own = (bool)$s->fetchColumn(); }
    if (!$own) { http_response_code(404); exit('Not found'); }
    header('Content-Type: image/jpeg'); header('X-Content-Type-Options: nosniff'); header("Content-Security-Policy: default-src 'none'; sandbox"); header('Cache-Control: private, no-store'); echo $p['bytes']; exit;
}
$rows = cour_mine($db, $u);
ui_head('My couriers', $u, 'courier'); ?>
<div class="card"><h2>My couriers</h2><?php if ($code === ''): ?><p class="muted">Your login is not linked to an employee record, so no parcels can be shown.</p><?php endif; ?>
<label><input type="checkbox" id="courVoice"> Say "Courier received" aloud on this device when a parcel waits for me</label></div>
<div class="card"><table><tr><th>Entry</th><th>Date</th><th>In / out</th><th>From / to</th><th>Courier</th><th>Status</th><th>Photos</th></tr>
<?php foreach ($rows as $e): $ph = cour_photos($db, (int)$e['id']); ?><tr><td><?= h($e['entry_no']) ?></td><td><?= h(substr($e['at'], 0, 16)) ?></td><td><?= $e['dir'] === 'in' ? 'Received' : 'Sent' ?></td><td><?= h($e['party_name']) ?><?= $e['dir'] === 'in' && $e['taken_code'] && $e['taken_code'] !== $code && $e['emp_code'] === $code ? '<div class="muted">collected for you by ' . h($e['taken_name']) . '</div>' : '' ?><?= $e['dir'] === 'in' && $e['taken_code'] === $code && $e['emp_code'] !== $code ? '<div class="muted">you collected it for ' . h($e['emp_name'] ?: $e['addr_to']) . '</div>' : '' ?></td><td><?= h($e['company'] . ($e['awb'] !== '' ? ' · ' . $e['awb'] : '')) ?></td><td><?= h(COUR_STATUS[$e['status']]) ?><?= $e['status'] === 'received' ? ' — collect it from reception' : '' ?></td>
<td><?php foreach ($ph as $p): if (!$p['purged_at']): ?><a href="?photo=<?= (int)$p['id'] ?>" target="_blank" rel="noopener"><?= h(COUR_PHOTO_KINDS[$p['kind']]) ?></a> <?php endif; endforeach; ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="7" class="muted">No couriers yet.</td></tr><?php endif; ?></table></div>
<script>(function(){var c=document.getElementById("courVoice");try{c.checked=localStorage.getItem("wn-cour-voice")!=="off";}catch(e){c.checked=true;}c.onchange=function(){try{localStorage.setItem("wn-cour-voice",c.checked?"on":"off");}catch(e){}};})();</script>
<?php ui_foot();
