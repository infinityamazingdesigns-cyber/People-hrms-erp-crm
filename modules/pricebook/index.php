<?php
declare(strict_types=1);
// Price book — price lines per product (cost + margin, printed rate, revisions), margin ladder with floors, commodities and
// recipes, repricing review, preview, import, settings. Rules in lib/pricebook.php.
require __DIR__ . '/../../lib/bootstrap.php';
require_once WN_ROOT . '/lib/pricebook.php';
require_once WN_ROOT . '/lib/table_read.php';
$u = module_require('pricebook');
$db = pdo(); $R = pb_rights($u); $S = pb_settings(); $uid = (int)$u['id'];
$view = (string)($_GET['view'] ?? 'items'); $id = (int)($_GET['id'] ?? 0);
$isAdmin = in_array('SUPERADMIN', user_roles($uid, !empty($u['is_owner'])), true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $a = (string)($_POST['a'] ?? ''); $pid = (int)($_POST['id'] ?? 0); $to = 'index.php';
    try {
        switch ($a) {
            case 'item': $nid = pb_item_save($db, $u, $pid, $_POST); flash('Price line saved.'); $to = '?view=item&id=' . $nid; break;
            case 'itemoff': pb_item_active($db, $u, $pid, false, (string)($_POST['why'] ?? '')); flash('Switched off.'); $to = '?view=item&id=' . $pid; break;
            case 'itemon': pb_item_active($db, $u, $pid, true, ''); flash('Switched on again.'); $to = '?view=item&id=' . $pid; break;
            case 'recipe': pb_recipe_save($db, $u, $pid, $_POST); flash('Recipe saved.'); $to = '?view=item&id=' . $pid; break;
            case 'rule': pb_rule_add($db, $u, $_POST); flash('Rule added.'); $to = '?view=rules'; break;
            case 'ruleoff': pb_rule_off($db, $u, $pid, (string)($_POST['why'] ?? '')); flash('Rule switched off.'); $to = '?view=rules'; break;
            case 'com': pb_commodity_add($db, $u, $_POST); flash('Commodity added.'); $to = '?view=coms'; break;
            case 'comrate': pb_commodity_rate($db, $u, $pid, $_POST['rate'] ?? '', (string)($_POST['source'] ?? ''), (string)($_POST['note'] ?? '')); flash('Rate recorded — nothing repriced. See the repricing review.'); $to = '?view=coms'; break;
            case 'comoff': pb_commodity_off($db, $u, $pid, (string)($_POST['why'] ?? '')); flash('Switched off.'); $to = '?view=coms'; break;
            case 'reprice': $r = pb_reprice_apply($db, $u, (array)($_POST['ids'] ?? []), (string)($_POST['why'] ?? '')); flash($r['done'] . ' repriced' . ($r['skipped'] ? ', ' . $r['skipped'] . ' skipped' : '') . '.'); $to = '?view=reprice'; break;
            case 'import':
                pb_need($u);
                $t = $_FILES['f']['tmp_name'] ?? ''; if (!is_string($t) || $t === '' || !is_uploaded_file($t)) throw new RuntimeException('Pick a file.');
                $rows = pb_rows_from_table(tbl_read($t, (string)$_FILES['f']['name'])); @unlink($t);
                $_SESSION['pb_plan'] = ['at' => time(), 'uid' => $uid, 'plan' => pb_import_plan($db, $rows)]; flash('File checked — nothing saved yet.'); $to = '?view=import'; break;
            case 'importsave':
                $p = $_SESSION['pb_plan'] ?? null; if (!$p || (int)$p['uid'] !== $uid || time() - (int)$p['at'] > 3600) throw new RuntimeException('Check the file again.');
                $n = pb_import_save($db, $u, $p['plan']); unset($_SESSION['pb_plan']); flash($n['new'] . ' added, ' . $n['change'] . ' changed.'); $to = '?view=items'; break;
            case 'settings':
                if (!$isAdmin) throw new RuntimeException('Only the Super Admin changes these.');
                [$new, $err] = pb_settings_check($_POST, role_labels()); if ($err) throw new RuntimeException(implode(' ', $err));
                $st = module_states()['pricebook'] ?? ['roles' => module_roles('pricebook')];
                $db->prepare('INSERT INTO module_state (module_key, enabled, roles, settings, updated_by) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE settings = VALUES(settings), updated_by = VALUES(updated_by)')
                   ->execute(['pricebook', 1, implode(',', $st['roles'] ?: module_roles('pricebook')), json_encode($new), $uid]);
                audit($uid, 'module_settings', 'pricebook'); flash('Settings saved.'); $to = '?view=settings'; break;
            default: throw new RuntimeException('Unknown action.');
        }
    } catch (Throwable $e) {
        flash($e->getMessage(), 'err');
        $to = ['item' => $pid ? '?view=item&id=' . $pid : '?view=items', 'itemoff' => '?view=item&id=' . $pid, 'recipe' => '?view=item&id=' . $pid, 'rule' => '?view=rules', 'ruleoff' => '?view=rules',
               'com' => '?view=coms', 'comrate' => '?view=coms', 'comoff' => '?view=coms', 'reprice' => '?view=reprice', 'import' => '?view=import', 'importsave' => '?view=import', 'settings' => '?view=settings'][$a] ?? '';
    }
    redirect('index.php' . $to);
}

$opts = fn(array $o, string $c = '', string $none = '') => ($none !== '' ? '<option value="">' . h($none) . '</option>' : '') . implode('', array_map(fn($k, $l) => '<option value="' . h((string)$k) . '"' . ((string)$k === $c ? ' selected' : '') . '>' . h((string)$l) . '</option>', array_keys($o), $o));
$hid = fn(string $a, int $i = 0) => csrf_field() . '<input type="hidden" name="a" value="' . $a . '">' . ($i ? '<input type="hidden" name="id" value="' . $i . '">' : '');
$mny = fn($v) => pb_money((int)$v); $in2 = fn($v) => number_format((int)$v / 100, 2, '.', '');
$brs = array_column(branches(false), 'name', 'id');
$cats = $db->query("SELECT DISTINCT category FROM crm_product WHERE category <> '' ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);
$tab = fn(string $v, string $l) => ' <a class="btn sm' . ($view === $v ? '' : ' ghost') . '" href="?view=' . $v . '">' . h($l) . '</a>';
ui_head('Price book', $u, 'pricebook'); ?>
<nav class="row" style="flex-wrap:wrap"><?= $tab('items', 'Price lines') . $tab('rules', 'Margin ladder') . $tab('preview', 'Preview a price') . $tab('coms', 'Commodities') . $tab('reprice', 'Repricing review') ?><?php if ($R['edit']): ?><?= $tab('import', 'Import') ?><?php endif; ?><?= $tab('log', 'History') ?><?php if ($isAdmin): ?><?= $tab('settings', 'Settings') ?><?php endif; ?></nav>

<?php if ($view === 'items'): $f = ['q' => (string)($_GET['q'] ?? ''), 'cat' => (string)($_GET['cat'] ?? ''), 'archived' => !empty($_GET['arch'])]; $its = pb_items($db, $f); ?>
<form class="card row" style="flex-wrap:wrap"><input type="hidden" name="view" value="items"><input name="q" placeholder="Find code or name" value="<?= h($f['q']) ?>"><select name="cat" aria-label="Category"><?= $opts(array_combine($cats, $cats) ?: [], $f['cat'], 'Every category') ?></select><label><input type="checkbox" name="arch" value="1"<?= $f['archived'] ? ' checked' : '' ?>> switched-off too</label><button class="btn sm">Show</button></form>
<div class="card"><table><tr><th>Code</th><th>Product</th><th>Category</th><th>Cost</th><th>Margin</th><th>List rate</th><th>Product list rate</th><th>From</th><th></th></tr>
<?php foreach ($its as $i): ?><tr><td><a href="?view=item&id=<?= (int)$i['id'] ?>"><?= h($i['sku']) ?></a></td><td><?= h($i['name']) ?></td><td><?= h($i['category']) ?></td><td><?= (int)$i['cost'] ? $mny($i['cost']) . ($i['cost_src'] === 'recipe' ? ' <span class="pill">recipe</span>' : '') : '' ?></td><td><?= (int)$i['cost'] ? pb_pct((int)$i['margin_bps']) : '' ?></td><td><b><?= $mny($i['list']) ?></b></td><td><?= $i['product_rate'] === null ? '' : number_format((float)$i['product_rate'], 2) ?></td><td><?= h((string)$i['valid_from']) ?></td><td><?= (int)$i['active'] ? '' : '<span class="pill off">off</span>' ?></td></tr><?php endforeach; ?>
<?php if (!$its): ?><tr><td colspan="9" class="muted">No price lines yet.</td></tr><?php endif; ?></table></div>
<?php if ($R['edit']): $free = $db->query('SELECT p.id, p.sku, p.name FROM crm_product p LEFT JOIN pb_item i ON i.product_id = p.id WHERE p.active = 1 AND p.merged_into IS NULL AND i.id IS NULL ORDER BY p.name LIMIT 2000')->fetchAll(); ?>
<form method="post" class="card"><?= $hid('item') ?><h2>Add a price line</h2>
<p class="row" style="flex-wrap:wrap"><label>Product <select name="product_id" required><?= $opts(array_column(array_map(fn($p) => ['id' => $p['id'], 'l' => $p['sku'] . ' · ' . $p['name']], $free), 'l', 'id'), '', 'Pick…') ?></select></label> <label>Cost <input name="cost" size="10" inputmode="decimal"></label> <label>Margin % <input name="margin" size="6" inputmode="decimal"></label> <label>Printed rate (when no cost) <input name="printed" size="10" inputmode="decimal"></label> <label>Valid from <input type="date" name="valid_from"></label></p>
<p><label>Note <input name="note" style="width:100%"></label></p><button class="btn">Add</button></form><?php endif; ?>

<?php elseif ($view === 'item'): $i = pb_item_get($db, $id); if (!$i): ?><div class="card">Not found.</div><?php else: $coms = pb_commodities($db); $built = $i['parts'] ? pb_built_cost($db, $i) : null; ?>
<div class="card"><h2><?= h($i['sku'] . ' · ' . $i['name']) ?><?= (int)$i['active'] ? '' : ' · switched off' ?></h2>
<p><?= h($i['category']) ?> · <?= h($i['unit']) ?> · tax <?= h(rtrim(rtrim((string)$i['tax_pct'], '0'), '.')) ?>%</p>
<p>List rate <b><?= $mny($i['list']) ?></b><?= (int)$i['cost'] ? ' = cost ' . $mny($i['cost']) . ' + ' . pb_pct((int)$i['margin_bps']) : ' (printed rate)' ?><?= $i['valid_from'] ? ' · from ' . h($i['valid_from']) : '' ?></p>
<?php if ($built !== null && $built !== (int)$i['cost']): ?><p class="muted">The recipe now builds <?= $mny($built) ?> — reprice it on the repricing review.</p><?php endif; ?>
<?= $i['off_reason'] !== '' ? '<p class="muted">Switched off: ' . h($i['off_reason']) . '</p>' : '' ?></div>
<?php if ($R['edit']): ?><form method="post" class="card"><?= $hid('item', (int)$i['id']) ?><h3>Change the price</h3>
<p class="row" style="flex-wrap:wrap"><label>Cost <input name="cost" size="10" inputmode="decimal" value="<?= $in2($i['cost']) ?>"<?= $i['cost_src'] === 'recipe' ? ' readonly title="Built from the recipe"' : '' ?>></label> <label>Margin % <input name="margin" size="6" value="<?= $in2($i['margin_bps']) ?>"></label> <label>Printed rate <input name="printed" size="10" value="<?= $in2($i['printed']) ?>"></label> <label>Valid from <input type="date" name="valid_from" value="<?= h((string)$i['valid_from']) ?>"></label></p>
<p class="row"><input name="note" placeholder="Note" value="<?= h($i['note']) ?>" style="flex:1"><input name="why" placeholder="Why it changed (kept with the revision)" style="flex:1"><button class="btn sm">Save</button></p></form>
<form method="post" class="card"><?= $hid('recipe', (int)$i['id']) ?><h3>Cost from commodities (recipe)</h3><table><tr><th>Commodity</th><th>Quantity per unit</th><th>Wastage %</th></tr>
<?php $rows = array_values($i['parts']); for ($k = 0; $k < max(3, count($rows) + 1); $k++): $p = $rows[$k] ?? null; ?><tr><td><select name="com[<?= $k ?>]" aria-label="Commodity"><?= $opts(array_column(array_map(fn($c) => ['id' => $c['id'], 'l' => $c['name'] . ' (' . pb_money((int)$c['rate']) . '/' . $c['unit'] . ')'], $coms), 'l', 'id'), $p ? (string)$p['commodity_id'] : '', '—') ?></select></td><td><input name="qty[<?= $k ?>]" size="9" value="<?= $p ? rtrim(rtrim(number_format((int)$p['qty_micro'] / 1000000, 6, '.', ''), '0'), '.') : '' ?>" aria-label="Quantity"></td><td><input name="wastage[<?= $k ?>]" size="5" value="<?= $p ? $in2($p['wastage_bps']) : '' ?>" aria-label="Wastage"></td></tr><?php endfor; ?></table>
<p class="row" style="flex-wrap:wrap"><label>Conversion / labour per unit <input name="conv" size="9" value="<?= $in2($i['conv']) ?>"></label> <label>Bought-out per unit <input name="bought" size="9" value="<?= $in2($i['bought']) ?>"></label> <button class="btn sm">Save recipe and build the cost</button></p><p class="muted">Leave every commodity empty to go back to a typed cost.</p></form>
<?php if ((int)$i['active']): ?><form method="post" class="card row"><?= $hid('itemoff', (int)$i['id']) ?><input name="why" placeholder="Why switch off" style="flex:1" required><button class="btn ghost">Switch off</button></form><?php else: ?><form method="post" class="card"><?= $hid('itemon', (int)$i['id']) ?><button class="btn">Switch on again</button></form><?php endif; ?><?php endif; ?>
<div class="card"><h3>Revisions (kept)</h3><table><tr><th>When</th><th>Cost</th><th>Margin</th><th>Printed</th><th>From</th><th>Why</th><th>By</th></tr><?php foreach ($i['revs'] as $r): ?><tr><td><?= h($r['at']) ?></td><td><?= $mny($r['cost']) ?></td><td><?= pb_pct((int)$r['margin_bps']) ?></td><td><?= $mny($r['printed']) ?></td><td><?= h((string)$r['valid_from']) ?></td><td><?= h($r['note']) ?></td><td><?= h((string)$r['by_name']) ?></td></tr><?php endforeach; ?></table></div>
<?php endif; ?>

<?php elseif ($view === 'rules'): $rs = pb_rules($db, !empty($_GET['all'])); $cus = $db->query("SELECT id, name FROM crm_customer WHERE status = 'active' ORDER BY name LIMIT 3000")->fetchAll(); ?>
<div class="card"><p class="muted">Each price line has its own margin. Rules sit on top, least to most specific: company → category → branch → customer → branch + customer. "Set" replaces the margin, "Add / take off" changes the margin reached so far. A floor is the lowest margin a quotation may keep after its discount; the highest floor that applies counts.</p>
<table><tr><th>For</th><th>Rule</th><th>Floor</th><th>Note</th><th>By</th><th></th></tr>
<?php foreach ($rs as $r): $who = PB_SCOPES[$r['scope']] . ($r['category'] !== '' ? ': ' . $r['category'] : '') . ((int)$r['branch_id'] ? ': ' . ($brs[(int)$r['branch_id']] ?? '#' . $r['branch_id']) : '') . ((int)$r['customer_id'] ? ($r['scope'] === 'branch_customer' ? ' + ' : ': ') . $r['customer'] : ''); ?><tr><td><?= h($who) ?></td><td><?= $r['mode'] === 'delta' ? ((int)$r['margin_bps'] >= 0 ? '+' : '') . pb_pct((int)$r['margin_bps']) : 'margin ' . pb_pct((int)$r['margin_bps']) ?></td><td><?= (int)$r['floor_bps'] ? pb_pct((int)$r['floor_bps']) : '' ?></td><td><?= h($r['note']) ?><?= !(int)$r['active'] ? ' <span class="muted">off: ' . h($r['off_reason']) . '</span>' : '' ?></td><td><?= h((string)$r['by_name']) ?></td>
<td><?php if ($R['edit'] && (int)$r['active']): ?><form method="post" class="row"><?= $hid('ruleoff', (int)$r['id']) ?><input name="why" placeholder="Why" required size="12"><button class="btn sm ghost">Switch off</button></form><?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$rs): ?><tr><td colspan="6" class="muted">No rules — each price line's own margin counts.</td></tr><?php endif; ?></table><p><a href="?view=rules<?= empty($_GET['all']) ? '&all=1' : '' ?>"><?= empty($_GET['all']) ? 'Show switched-off rules too' : 'Live rules only' ?></a></p></div>
<?php if ($R['edit']): ?><form method="post" class="card"><?= $hid('rule') ?><h2>Add a rule</h2>
<p class="row" style="flex-wrap:wrap"><label>For <select name="scope"><?= $opts(PB_SCOPES, 'global') ?></select></label> <label>Category <select name="category"><?= $opts(array_combine($cats, $cats) ?: [], '', '—') ?></select></label> <label>Branch <select name="branch_id"><?= $opts($brs, '', '—') ?></select></label> <label>Customer <select name="customer_id"><?= $opts(array_column($cus, 'name', 'id'), '', '—') ?></select></label></p>
<p class="row" style="flex-wrap:wrap"><select name="mode" aria-label="Kind"><?= $opts(PB_MODES, 'set') ?></select> <label>Margin % <input name="margin" size="6" required></label> <label>Floor % <input name="floor" size="6"></label> <input name="note" placeholder="Note" style="flex:1"> <button class="btn">Add rule</button></p><p class="muted">A rule for exactly the same target replaces the live one (kept, switched off).</p></form><?php endif; ?>

<?php elseif ($view === 'preview'): $prods = $db->query('SELECT i.id, pr.sku, pr.name FROM pb_item i JOIN crm_product pr ON pr.id = i.product_id WHERE i.active = 1 ORDER BY pr.name')->fetchAll(); $cus = $db->query("SELECT id, name FROM crm_customer WHERE status = 'active' ORDER BY name LIMIT 3000")->fetchAll();
    $pi = (int)($_GET['item'] ?? 0); $pb = (int)($_GET['branch'] ?? 0); $pc = (int)($_GET['cust'] ?? 0); $it = $pi ? pb_item_get($db, $pi) : null; ?>
<form class="card row" style="flex-wrap:wrap"><input type="hidden" name="view" value="preview"><select name="item" aria-label="Product"><?= $opts(array_column(array_map(fn($p) => ['id' => $p['id'], 'l' => $p['sku'] . ' · ' . $p['name']], $prods), 'l', 'id'), (string)$pi, 'Product…') ?></select><select name="branch" aria-label="Branch"><?= $opts($brs, (string)$pb, 'Any branch') ?></select><select name="cust" aria-label="Customer"><?= $opts(array_column($cus, 'name', 'id'), (string)$pc, 'Any customer') ?></select><button class="btn sm">Work it out</button></form>
<?php if ($it): $res = pb_resolve($db, $it, $pb, $pc); $list = pb_list_rate((int)$it['cost'], $res['margin_bps'], (int)$it['printed']); $fl = (int)$it['cost'] ? (int)round((int)$it['cost'] * (10000 + $res['floor_bps']) / 10000) : 0; ?>
<div class="card"><h2><?= h($it['name']) ?></h2><p>Margin <b><?= pb_pct($res['margin_bps']) ?></b> (decided by <?= h($res['scope'] ? PB_SCOPES[$res['scope']] : 'the product margin') ?>) · list rate <b><?= $mny($list) ?></b><?= $res['floor_bps'] ? ' · floor ' . pb_pct($res['floor_bps']) . ' = lowest net rate ' . $mny($fl) : ' · no floor' ?></p><?= (int)$it['cost'] ? '' : '<p class="muted">No cost on this line, so the printed rate counts and there is no floor.</p>' ?></div><?php endif; ?>

<?php elseif ($view === 'coms'): $cs = pb_commodities($db, !empty($_GET['all'])); $h = (int)($_GET['hist'] ?? 0); ?>
<div class="card"><table><tr><th>Commodity</th><th>Rate</th><th>Source</th><th>Used by</th><th></th></tr>
<?php foreach ($cs as $c): ?><tr><td><?= h($c['name']) ?><?= (int)$c['active'] ? '' : ' <span class="pill off">off</span>' ?></td><td><?= $mny($c['rate']) ?> / <?= h($c['unit']) ?></td><td><?= h($c['source']) ?></td><td><?= (int)$c['used'] ?> product(s) · <a href="?view=coms&hist=<?= (int)$c['id'] ?>">rate history</a></td>
<td><?php if ($R['edit'] && (int)$c['active']): ?><form method="post" class="row"><?= $hid('comrate', (int)$c['id']) ?><input name="rate" size="8" placeholder="New rate" required><input name="source" size="10" placeholder="Source" value="<?= h($c['source']) ?>"><button class="btn sm">Record rate</button></form><form method="post" class="row"><?= $hid('comoff', (int)$c['id']) ?><input name="why" size="10" placeholder="Why off" required><button class="btn sm ghost">Switch off</button></form><?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$cs): ?><tr><td colspan="5" class="muted">No commodities yet.</td></tr><?php endif; ?></table></div>
<?php if ($h): ?><div class="card"><h3>Rate history (kept)</h3><table><tr><th>When</th><th>Rate</th><th>Source</th><th>Note</th><th>By</th></tr><?php foreach (pb_rate_history($db, $h) as $r): ?><tr><td><?= h($r['at']) ?></td><td><?= $mny($r['rate']) ?></td><td><?= h($r['source']) ?></td><td><?= h($r['note']) ?></td><td><?= h((string)$r['by_name']) ?></td></tr><?php endforeach; ?></table></div><?php endif; ?>
<?php if ($R['edit']): ?><form method="post" class="card row" style="flex-wrap:wrap"><?= $hid('com') ?><input name="name" placeholder="Commodity (e.g. a metal or resin)" required><input name="unit" size="5" value="kg" aria-label="Unit"><input name="rate" size="8" placeholder="Rate per unit" required><input name="source" placeholder="Source"><button class="btn sm">Add commodity</button></form><?php endif; ?>
<p class="muted">Recording a rate never reprices a product by itself — the repricing review lists what drifted.</p>

<?php elseif ($view === 'reprice'): $rv = pb_reprice_review($db); ?>
<form method="post" class="card"><?= $hid('reprice') ?><h2>Repricing review</h2><p class="muted">Recipe products whose cost, built from today's commodity rates, differs from the stored cost.</p>
<table><tr><th></th><th>Product</th><th>Stored cost</th><th>Built cost</th><th>Change</th><th>List rate now</th><th>List rate after</th></tr>
<?php foreach ($rv as $r): $d = (int)$r['built'] - (int)$r['cost']; ?><tr><td><input type="checkbox" name="ids[]" value="<?= (int)$r['id'] ?>" checked aria-label="Pick"></td><td><a href="?view=item&id=<?= (int)$r['id'] ?>"><?= h($r['sku'] . ' · ' . $r['name']) ?></a></td><td><?= $mny($r['cost']) ?></td><td><?= $mny($r['built']) ?></td><td><?= ($d > 0 ? '+' : '') . $mny($d) ?><?= (int)$r['cost'] ? ' (' . ($d > 0 ? '+' : '') . number_format(100 * $d / (int)$r['cost'], 1) . '%)' : '' ?></td><td><?= $mny($r['old_list']) ?></td><td><b><?= $mny($r['new_list']) ?></b></td></tr><?php endforeach; ?>
<?php if (!$rv): ?><tr><td colspan="7" class="muted">Nothing has drifted.</td></tr><?php endif; ?></table>
<?php if ($rv && $R['edit']): ?><p class="row"><input name="why" placeholder="Reason (kept with each revision)" style="flex:1"><button class="btn">Reprice ticked</button></p><?php endif; ?></form>

<?php elseif ($view === 'import' && $R['edit']): $p = $_SESSION['pb_plan'] ?? null; if ($p && (int)$p['uid'] !== $uid) $p = null; ?>
<form method="post" enctype="multipart/form-data" class="card"><?= $hid('import') ?><h2>Import price lines</h2><p class="muted">CSV or Excel with the columns <b>code</b>, <b>cost</b>, <b>margin</b>, <b>printed</b>, <b>valid from</b>, <b>note</b> (titles read by name). Matched to products by code. Check writes nothing; the file is not kept.</p><input type="file" name="f" accept=".csv,.xlsx,.txt" required> <button class="btn sm">Check the file</button></form>
<?php if ($p): $c = array_count_values(array_column($p['plan'], 'state')); ?><form method="post" class="card"><?= $hid('importsave') ?><h3>Checked: <?= (int)($c['new'] ?? 0) ?> new · <?= (int)($c['change'] ?? 0) ?> to change · <?= (int)($c['same'] ?? 0) ?> the same · <?= (int)($c['error'] ?? 0) ?> not read</h3>
<table><tr><th>Row</th><th>Code</th><th>Product</th><th>Cost</th><th>Margin</th><th>Printed</th><th>State</th></tr><?php foreach (array_slice($p['plan'], 0, 400) as $l): ?><tr><td><?= (int)$l['row'] ?></td><td><?= h($l['sku']) ?></td><td><?= h($l['name']) ?></td><td><?= $mny($l['cost']) ?></td><td><?= pb_pct((int)$l['margin_bps']) ?></td><td><?= $mny($l['printed']) ?></td><td><?= h(['new' => 'New', 'change' => 'Change', 'same' => 'Same', 'error' => 'Not read: ' . $l['why']][$l['state']]) ?></td></tr><?php endforeach; ?></table>
<button class="btn"<?= ($c['new'] ?? 0) + ($c['change'] ?? 0) ? '' : ' disabled' ?>>Save new and changed lines</button></form><?php endif; ?>

<?php elseif ($view === 'log'): $ls = $db->query('SELECT l.*, u.name AS by_name FROM pb_log l LEFT JOIN users u ON u.id = l.by_user ORDER BY l.id DESC LIMIT 300')->fetchAll(); ?>
<div class="card"><table><tr><th>When</th><th>What</th><th>Ref</th><th>Note</th><th>By</th></tr><?php foreach ($ls as $l): ?><tr><td><?= h($l['at']) ?></td><td><?= h($l['what']) ?></td><td><?= h($l['ref']) ?></td><td><?= h($l['note']) ?></td><td><?= h((string)$l['by_name']) ?></td></tr><?php endforeach; ?></table></div>

<?php elseif ($view === 'settings' && $isAdmin): $rl = role_labels(); ?>
<form method="post" class="card"><?= $hid('settings') ?><h2>Price book settings</h2><p class="muted">Who sees the price book is set on Admin → Modules. Only the roles below change it.</p>
<p><b>Change prices, rules and commodities</b><br><?php foreach ($rl as $c => $n): ?><label><input type="checkbox" name="edit_roles[]" value="<?= h($c) ?>"<?= in_array($c, $S['edit_roles'], true) ? ' checked' : '' ?>> <?= h($n) ?></label> <?php endforeach; ?></p>
<p><b>On quotations</b><br><?php foreach (PB_ENFORCE as $k => $l): ?><label><input type="radio" name="enforce" value="<?= $k ?>"<?= $S['enforce'] === $k ? ' checked' : '' ?>> <?= h($l) ?></label><br><?php endforeach; ?></p>
<p class="muted">Advice (suggested rate, floor, below the floor) shows on a quotation only to logins that see the price book. With "needs approval", a quotation below a floor cannot be marked sent until an Approval matrix rule for "Quotation below the price floor" has cleared it; the salesperson is told only that it needs approval.</p><button class="btn">Save</button></form>
<?php else: ?><div class="card">Your role does not see this.</div><?php endif; ?>
<?php ui_foot();
