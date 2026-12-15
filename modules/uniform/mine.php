<?php
// My kit & room — the login's own items (what they hold, when the next set is due), their own issue / return slips
// and their bed in the quarters. Own records only; nobody else's.
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
require_once WN_ROOT . '/lib/uniform.php';
$u = module_require_self('uniform');
$db = pdo(); $code = strtoupper(trim((string)($u['emp_code'] ?? ''))); $S = unf_settings(); $today = date('Y-m-d');
$hold = $code !== '' ? unf_holdings($db, null, $code) : [];
$bed = unf_bed_of($db, $code);
$slips = [];
if ($code !== '') { $s = $db->prepare('SELECT m.on_day, m.slip_no, m.kind, m.qty, i.name, i.size, i.unit FROM unf_move m JOIN unf_item i ON i.id = m.item_id WHERE m.person_code = ? ORDER BY m.id DESC LIMIT 100'); $s->execute([$code]); $slips = $s->fetchAll(); }
ui_head('My kit & room', $u, 'uniform'); ?>
<div class="card"><h2>My kit & room</h2><?php if ($code === ''): ?><p class="muted">Your login is not linked to an employee record, so nothing can be shown.</p><?php endif; ?>
<?php if ($bed): ?><p>Room <b><?= h(trim($bed['block'] . ' ' . $bed['room_name'])) ?></b> since <?= h($bed['since']) ?><?= $bed['facilities'] !== '' ? ' · ' . h($bed['facilities']) : '' ?></p><?php endif; ?></div>
<div class="card"><h3>What I hold</h3><table class="no-tools"><tr><th>Item</th><th>Qty</th><th>Last issued</th><th>Next set</th></tr>
<?php foreach ($hold as $h): $due = unf_next_due((string)$h['last_issue'], (int)$h['life_months']); $st = unf_due_state($due, $today, (int)$S['soon_days']); ?><tr><td><?= h($h['item_name'] . ($h['size'] !== '' ? ' (' . $h['size'] . ')' : '')) ?></td><td><?= (int)$h['held'] ?> <?= h($h['unit']) ?></td><td><?= h((string)$h['last_issue']) ?></td><td><?= $due === '' ? '—' : ($st === 'due' ? '<b>Due — ask HR / the store</b>' : h($due)) ?></td></tr><?php endforeach; ?>
<?php if (!$hold): ?><tr><td colspan="4" class="muted">Nothing issued to you.</td></tr><?php endif; ?></table></div>
<?php if ($slips): ?><div class="card"><h3>My slips</h3><table class="no-tools"><tr><th>Date</th><th>Slip</th><th>What</th><th>Item</th></tr><?php foreach ($slips as $m): ?><tr><td><?= h($m['on_day']) ?></td><td><?= h($m['slip_no']) ?></td><td><?= h(UNF_KINDS[$m['kind']] ?? '') ?></td><td><?= h($m['name'] . ($m['size'] !== '' ? ' (' . $m['size'] . ')' : '')) ?> × <?= (int)$m['qty'] ?></td></tr><?php endforeach; ?></table></div><?php endif; ?>
<?php ui_foot();
