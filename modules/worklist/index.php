<?php
// HR worklist — what is missing or due across people's records, most urgent first; CSV; which checks are shown. Read only.
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
require_once WN_ROOT . '/lib/worklist.php';
$u = module_require('worklist');
$db = pdo(); $uid = (int)$u['id']; $today = date('Y-m-d'); $isAdmin = is_superadmin($u); $view = (string)($_GET['view'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    try {
        if (!$isAdmin) throw new RuntimeException('Only the Super Admin changes these.');
        [$new, $e] = wl_settings_check($_POST); if ($e) throw new RuntimeException(implode(' ', $e));
        $st = module_states()['worklist'] ?? ['roles' => module_roles('worklist')];
        $db->prepare('INSERT INTO module_state (module_key, enabled, roles, settings, updated_by) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE settings = VALUES(settings), updated_by = VALUES(updated_by)')
           ->execute(['worklist', 1, implode(',', $st['roles'] ?: module_roles('worklist')), json_encode($new), $uid]);
        audit($uid, 'module_settings', 'worklist'); flash('Settings saved.');
    } catch (Throwable $e) { flash($e->getMessage(), 'err'); }
    redirect('index.php?view=settings');
}

$F = ['b' => isset(WL_BUCKETS[(string)($_GET['b'] ?? '')]) ? (string)$_GET['b'] : '', 'branch' => (int)($_GET['branch'] ?? 0), 'q' => is_string($_GET['q'] ?? null) ? $_GET['q'] : ''];
$set = $view === 'settings' && $isAdmin; $W = $set ? null : wl_build($db, $u, $today);
$rows = $W ? wl_pick($W['rows'], $F) : []; $bn = array_column(branches(false), 'name', 'id');
if ($W && isset($_GET['csv'])) {
    audit($uid, 'wl_csv', count($rows) . ' rows');
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="hr-worklist-' . $today . '.csv"');
    $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF"); fputcsv($out, ['Code', 'Name', 'Department', 'Branch', 'To do'], ',', '"', '\\');
    foreach ($rows as $r) fputcsv($out, array_map(fn($v) => emp_csv_cell((string)$v), [$r['code'], $r['name'], $r['department'], $bn[$r['branch_id']] ?? '', implode('; ', array_map(fn($k) => WL_CHECKS[$k][0], $r['checks']))]), ',', '"', '\\');
    exit;
}
$url = fn(array $x) => '?' . http_build_query(array_filter(array_merge($F, $x)));
if ($W) audit($uid, 'wl_view', count($rows) . ' shown');

ui_head('HR worklist', $u, 'worklist'); ?>
<nav class="row" style="flex-wrap:wrap"><a class="btn sm<?= $set ? ' ghost' : '' ?>" href="index.php">To do</a> <a class="btn sm ghost" href="person.php">Employee 360</a><?php if ($isAdmin): ?> <a class="btn sm<?= $set ? '' : ' ghost' ?>" href="?view=settings">Settings</a><?php endif; ?></nav>
<?php if ($set): $off = wl_settings()['off']; ?>
<form method="post" class="card"><?= csrf_field() ?><h2>Checks shown on the list</h2>
<?php foreach (WL_BUCKETS as $b => $bl): ?><h3><?= h($bl) ?></h3><div class="row" style="flex-wrap:wrap"><?php foreach (WL_CHECKS as $k => $c) if ($c[2] === $b): ?><label><input type="checkbox" name="checks[]" value="<?= h($k) ?>"<?= in_array($k, $off, true) ? '' : ' checked' ?>> <?= h($c[0]) ?></label><?php endif; ?></div><?php endforeach; ?>
<p class="muted">Each person sees only the checks that come from modules open to them. Who may use this list is set on Admin → Modules.</p><button class="btn">Save</button></form>
<?php elseif (!$W['checks']): ?><div class="card">Nothing to check yet. The list is filled from My profile, KYC, Certifications, Family & nominations and Insurance, as far as they are switched on and open to you.</div>
<?php else: $N = wl_counts($W['rows']); $see = array_unique(array_map(fn($k) => WL_CHECKS[$k][2], $W['checks'])); ?>
<?php if ($W['renew']): ?><div class="card"><b>Insurance to renew:</b> <?= h(implode(', ', array_map(fn($p) => $p['name'] . ' (' . ($p['cover_till'] < $today ? 'ended ' : 'until ') . date(org('date_format') ?: 'd M Y', strtotime($p['cover_till'])) . ')', $W['renew']))) ?> · <a href="../insurance/index.php">Open Insurance</a></div><?php endif; ?>
<div class="wl-tiles"><a class="<?= $F['b'] === '' ? 'on' : '' ?>" href="<?= h($url(['b' => ''])) ?>"><b><?= count($W['rows']) ?></b><span>People to look at, of <?= (int)$W['people'] ?></span></a>
<?php foreach (WL_BUCKETS as $b => $bl) if (in_array($b, $see, true)): ?><a class="<?= $F['b'] === $b ? 'on' : '' ?>" href="<?= h($url(['b' => $b])) ?>"><b><?= $N[$b] ?></b><span><?= h($bl) ?></span></a><?php endif; ?></div>
<section class="card"><form class="row" style="flex-wrap:wrap"><input type="hidden" name="b" value="<?= h($F['b']) ?>"><input name="q" value="<?= h($F['q']) ?>" placeholder="Name, code or department" aria-label="Find a person">
<?php $bids = array_unique(array_column($W['rows'], 'branch_id')); if (count($bids) > 1): ?><select name="branch" aria-label="Branch"><option value="0">Every branch</option><?php foreach ($bids as $i) if ($i): ?><option value="<?= (int)$i ?>"<?= $F['branch'] === (int)$i ? ' selected' : '' ?>><?= h($bn[$i] ?? '') ?></option><?php endif; ?></select><?php endif; ?>
<button class="btn sm">Find</button> <a class="btn sm ghost" href="<?= h($url(['csv' => 1])) ?>">Download CSV</a></form>
<?php if (!$rows): ?><p>Nothing open here.</p><?php else: ?><table class="wl-list"><thead><tr><th>Name</th><th>Department</th><th>Branch</th><th>To do</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><a href="person.php?e=<?= $r['id'] ?>"><?= h($r['name']) ?></a> <span class="muted"><?= h($r['code']) ?></span></td><td><?= h($r['department']) ?></td><td><?= h($bn[$r['branch_id']] ?? '') ?></td><td><?php foreach ($r['checks'] as $k): $l = wl_link($k, $r); $cls = 'pill ' . (WL_CHECKS[$k][1] >= 40 ? 'off' : (WL_CHECKS[$k][1] >= 25 ? 'port' : 'planned')); ?><?= $l ? '<a class="' . $cls . '" href="../' . h($l) . '">' : '<span class="' . $cls . '">' ?><?= h(WL_CHECKS[$k][0]) ?><?= $l ? '</a>' : '</span>' ?> <?php endforeach; ?></td></tr><?php endforeach; ?></tbody></table>
<p class="muted">Bank, tax and personal details are filled in by the person under My profile and KYC. Anything underlined opens the screen where HR puts it right.</p><?php endif; ?></section>
<?php endif; ?>
<style>.wl-tiles{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(125px,100%),1fr));gap:10px;margin:14px 0}.wl-tiles a{display:block;padding:12px 14px;border:1px solid var(--line);border-radius:10px;background:var(--card);color:inherit;text-decoration:none}.wl-tiles a.on{border-color:var(--brand);box-shadow:inset 0 0 0 1px var(--brand)}.wl-tiles b{display:block;font-size:22px}.wl-tiles span{font-size:13px;color:var(--mu)}td a.pill{text-decoration:underline}td .pill{margin:2px 0}
@media (max-width:700px){.wl-list thead{display:none}.wl-list,.wl-list tbody,.wl-list tr,.wl-list td{display:block;width:auto}.wl-list tr{padding:10px 0;border-bottom:1px solid var(--line)}.wl-list td{border:0;padding:2px 0;background:none;position:static}.wl-list td:nth-child(2),.wl-list td:nth-child(3){display:inline-block;margin-right:12px;color:var(--mu);font-size:13px}}</style>
<?php ui_foot();
