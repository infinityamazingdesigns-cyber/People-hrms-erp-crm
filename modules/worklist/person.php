<?php
// Employee 360 — one person's records on one page, each card from its own module and only when that module is open to you. Read only.
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
require_once WN_ROOT . '/lib/worklist.php';
$u = module_require('worklist');
$db = pdo(); $today = date('Y-m-d'); $id = (int)($_GET['e'] ?? 0); $me = (string)($u['emp_code'] ?? '');
$e = null; if ($id) { $s = $db->prepare('SELECT * FROM employee WHERE id = ?'); $s->execute([$id]); $e = $s->fetch() ?: null; }
$ok = wl_may($u, $e, $today);
if ($id && !$ok) http_response_code(404);
$people = array_values(array_filter(emp_on_roll($db, $u, $today), fn($p) => $me === '' || strcasecmp($p['code'], $me) !== 0));
$dt = fn($v) => $v ? date(org('date_format') ?: 'd M Y', strtotime((string)$v)) : '';

ui_head('Employee 360', $u, 'worklist'); ?>
<nav class="row" style="flex-wrap:wrap"><a class="btn sm ghost" href="index.php">To do</a> <a class="btn sm" href="person.php">Employee 360</a></nav>
<form class="card row" style="flex-wrap:wrap"><select name="e" aria-label="Employee"><option value="">Pick a person…</option><?php foreach ($people as $p): ?><option value="<?= (int)$p['id'] ?>"<?= (int)$p['id'] === $id ? ' selected' : '' ?>><?= h($p['name'] . ' · ' . $p['code']) ?></option><?php endforeach; ?></select><button class="btn sm">Open</button></form>
<?php if ($id && !$ok): ?><div class="card"><?= $e && $me !== '' && strcasecmp($me, (string)$e['code']) === 0 ? 'This is your own record. Your details are under For me.' : 'Not found.' ?></div>
<?php elseif ($e): $C = wl_cards($db, $u, $e, $today); audit((int)$u['id'], 'wl_person', 'employee #' . $id);
    $mgr = $e['manager_code'] ? emp_by_code($db, (string)$e['manager_code']) : null; $bn = array_column(branches(false), 'name', 'id');
    $facts = array_filter(['Designation' => $e['designation'], 'Department' => $e['department'], 'Branch' => $bn[(int)$e['branch_id']] ?? '', 'Joined' => $dt($e['doj']), 'Reports to' => $mgr['name'] ?? ''], fn($v) => (string)$v !== ''); ?>
<section class="card"><h2><?= h($e['name']) ?> <span class="muted"><?= h($e['code']) ?></span> <span class="pill <?= emp_status($e, $today) === 'notice' ? 'port' : 'on' ?>"><?= h(emp_status_label($e, $today, org('date_format') ?: 'd M Y')) ?></span></h2>
<dl class="wl-facts"><?php foreach ($facts as $k => $v): ?><div><dt><?= h($k) ?></dt><dd><?= h((string)$v) ?></dd></div><?php endforeach; ?></dl>
<?php if (module_allowed($u, 'employees')): ?><a href="../employees/index.php?e=<?= $id ?>">Open the employee record</a><?php endif; ?></section>
<?php if (!$C): ?><div class="card">No other module about this person is open to you.</div><?php else: ?><div class="wl-cards"><?php foreach ($C as [$t, $lines, $link, $tone]): ?>
<section class="card"><h3><?= h($t) ?><?= $tone ? ' <span class="pill ' . ['ok' => 'on', 'todo' => 'port', 'bad' => 'off'][$tone] . '">' . ['ok' => 'In order', 'todo' => 'To do', 'bad' => 'Ended or ending'][$tone] . '</span>' : '' ?></h3><ul><?php foreach ($lines as $l): ?><li><?= h($l) ?></li><?php endforeach; ?></ul><a href="../<?= h($link) ?>">Open<span class="sr"> <?= h($t) ?></span></a></section><?php endforeach; ?></div><?php endif; ?>
<?php endif; ?>
<style>.wl-cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(270px,100%),1fr));gap:14px;align-items:start}.wl-cards .card{margin:0;overflow-wrap:anywhere}.wl-cards ul{margin:6px 0 10px;padding-left:18px}.wl-cards h3{margin-top:0}.wl-facts{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(160px,100%),1fr));gap:10px;margin:10px 0}.wl-facts dt{font-size:12px;color:var(--mu)}.wl-facts dd{margin:0}.sr{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}</style>
<?php ui_foot();
