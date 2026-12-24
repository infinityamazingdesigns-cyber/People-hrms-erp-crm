<?php
// Family & nominations — where every record stands, one person's family members and nominees with earlier versions, settings.
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
require_once WN_ROOT . '/lib/family.php';
require_once WN_ROOT . '/lib/payroll.php';
$u = module_require('family');
$db = pdo(); $S = fam_settings(); $can = fam_can($u); $uid = (int)$u['id']; $today = date('Y-m-d'); $isAdmin = is_superadmin($u);
$view = (string)($_GET['view'] ?? ''); $eid = (int)($_GET['e'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $a = (string)($_POST['a'] ?? ''); $emp = (int)($_POST['emp'] ?? 0); $to = $emp ? '?e=' . $emp : '';
    try {
        if ($a === 'save') {
            try { flash(fam_save($db, $u, $emp, (int)($_POST['base'] ?? 0), $_POST) ? 'Saved. The person is asked to check it.' : 'Nothing changed.'); }
            catch (InvalidArgumentException $e) { $_SESSION['fam_draft'] = ['emp' => $emp, 'at' => time(), 'in' => ['family' => (array)($_POST['family'] ?? []), 'nominees' => (array)($_POST['nominees'] ?? [])]]; throw $e; }
        } elseif ($a === 'settings') {
            $to = '?view=settings';
            if (!$isAdmin) throw new RuntimeException('Only the Super Admin changes these.');
            [$new, $e] = fam_settings_check($_POST, role_labels()); if ($e) throw new RuntimeException(implode(' ', $e));
            $st = module_states()['family'] ?? ['roles' => module_roles('family')];
            $db->prepare('INSERT INTO module_state (module_key, enabled, roles, settings, updated_by) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE settings = VALUES(settings), updated_by = VALUES(updated_by)')
               ->execute(['family', 1, implode(',', $st['roles'] ?: module_roles('family')), json_encode($new, JSON_UNESCAPED_UNICODE), $uid]);
            audit($uid, 'module_settings', 'family'); flash('Settings saved.');
        }
    } catch (Throwable $e) { flash($e->getMessage(), 'err'); }
    redirect('index.php' . $to);
}
$dt = fn($v) => $v ? date(org('date_format') ?: 'd M Y', strtotime((string)$v)) : '';
$pill = fn(string $s) => '<span class="pill ' . (['ok' => 'on', 'none' => 'off', 'wrong' => 'off'][$s] ?? '') . '">' . h(FAM_STATES[$s]) . '</span>';
$F = ['q' => (string)($_GET['q'] ?? ''), 'state' => (string)($_GET['state'] ?? '')];
if (isset($_GET['csv']) && $can) {
    $rows = fam_list($db, $u, $F); audit($uid, 'fam_csv', count($rows) . ' rows');
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="family-nominations-' . $today . '.csv"');
    $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF"); fputcsv($out, ['Code', 'Name', 'Department', 'Family members', 'Nominees', 'Status', 'Saved on', 'Confirmed on'], ',', '"', '\\');
    foreach ($rows as $r) fputcsv($out, array_map(fn($v) => emp_csv_cell((string)$v), [$r['code'], $r['name'], $r['department'], $r['family_n'], $r['nominee_n'], FAM_STATES[$r['state']], $r['saved_on'], $r['confirmed_on']]), ',', '"', '\\');
    exit;
}

ui_head('Family & nominations', $u, 'family'); ?>
<nav class="row" style="flex-wrap:wrap"><a class="btn sm<?= $view === '' && !$eid ? '' : ' ghost' ?>" href="index.php">Everyone</a><?php if ($isAdmin): ?> <a class="btn sm<?= $view === 'settings' ? '' : ' ghost' ?>" href="?view=settings">Settings</a><?php endif; ?></nav>
<?php if ($view === 'settings' && $isAdmin): $W = fam_words(['heading' => '', 'declaration' => ''], pay_pack()); ?>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="a" value="settings"><h2>Settings</h2><h3>Who keeps the records</h3>
<div class="row" style="flex-wrap:wrap"><?php foreach (role_labels() as $c => $n): ?><label><input type="checkbox" name="edit_roles[]" value="<?= h($c) ?>"<?= in_array($c, $S['edit_roles'], true) ? ' checked' : '' ?>> <?= h($n) ?></label><?php endforeach; ?></div>
<p class="muted">Only roles that may see personal details can open a record.</p>
<div class="grid"><label>Most nominees per person <input type="number" name="max_nominees" min="1" max="8" value="<?= (int)$S['max_nominees'] ?>"></label>
<label>A nominee younger than this needs a guardian <input type="number" name="minor_age" min="14" max="25" value="<?= (int)$S['minor_age'] ?>"></label></div>
<label>Relations to pick from (one per line) <textarea name="relations" rows="8"><?= h(implode("\n", $S['relations'])) ?></textarea></label>
<label>Line under the title of the printed declaration (blank = the wording below) <input name="heading" maxlength="160" value="<?= h($S['heading']) ?>"></label><p class="muted"><?= h($W['heading']) ?></p>
<label>Declaration above the signature (blank = the wording below) <textarea name="declaration" rows="4" maxlength="1200"><?= h($S['declaration']) ?></textarea></label><p class="muted"><?= h($W['declaration']) ?></p>
<button class="btn">Save</button></form>
<?php elseif (!$can): ?><div class="card">Your role does not keep these records. Your own is under <a href="mine.php">My family & nominees</a>.</div>
<?php elseif ($eid): $e = fam_emp($db, $eid);
    if (!$e || !emp_in_scope($u, $e)): ?><div class="card">Not found.</div>
<?php elseif (!fam_may($u, $e)): ?><div class="card">Someone else in HR keeps your own record. You can see it under <a href="mine.php">My family & nominees</a>.</div>
<?php else:
    $V = fam_versions($db, $eid); $now = $V[0] ?? null; audit($uid, 'fam_view', 'employee #' . $eid);
    $d = $_SESSION['fam_draft'] ?? null; unset($_SESSION['fam_draft']); $draft = $d && $d['emp'] === $eid && time() - $d['at'] < 600 ? $d['in'] : null; $sug = null;
    if ($draft) $cur = $draft; elseif ($now) $cur = $now;
    else { require_once WN_ROOT . '/lib/profile.php'; $sug = $cur = fam_suggest(pf_profile($db, (string)$e['code']), $S['relations']); }
    $rel = $S['relations']; foreach (['family', 'nominees'] as $p) foreach ($now[$p] ?? [] as $r) if ($r['relation'] !== '' && !in_array($r['relation'], $rel, true)) $rel[] = $r['relation'];
    $val = fn(array $r, string $k) => h(is_scalar($r[$k] ?? '') ? (string)($r[$k] ?? '') : '');
    $sel = function (string $name, array $opts, string $v) { $o = '<select name="' . $name . '"><option value="">—</option>'; foreach ($opts as $x) $o .= '<option' . ($x === $v ? ' selected' : '') . '>' . h($x) . '</option>'; return $o . '</select>'; };
    $fam = array_values(array_filter($cur['family'], 'is_array')); $nom = array_values(array_filter($cur['nominees'], 'is_array'));
    $fn = min(FAM_MAX, max(count($fam) + 2, 3)); $nn = min(max((int)$S['max_nominees'], count($nom)), max(count($nom) + 1, 2)); ?>
<div class="card"><h2><?= h($e['name']) ?> <span class="muted"><?= h($e['code'] . ($e['designation'] ? ' · ' . $e['designation'] : '')) ?></span></h2>
<p><?= $pill(fam_state($now)) ?><?php if ($now && $now['answer'] !== null): ?> <span class="muted"><?= h($dt($now['answered_at'])) ?></span><?php endif; ?></p>
<?php if ($now && $now['answer'] === 'wrong'): ?><p class="note"><b>They wrote:</b> <?= h($now['answer_note']) ?></p><?php endif; ?>
<?php if ($sug && ($sug['family'] || $sug['nominees'])): ?><p class="note">Filled in from their profile. Check it before you save.</p><?php endif; ?>
<div class="row" style="flex-wrap:wrap"><?php if ($now): ?><a class="btn sm ghost" href="print.php?e=<?= $eid ?>" target="_blank">Print the declaration</a><?php endif; ?> <a class="btn sm ghost" href="print.php?e=<?= $eid ?>&amp;blank=1" target="_blank">Print a blank form</a></div></div>
<form method="post" class="card" id="famF"><?= csrf_field() ?><input type="hidden" name="a" value="save"><input type="hidden" name="emp" value="<?= $eid ?>"><input type="hidden" name="base" value="<?= (int)($now['id'] ?? 0) ?>">
<h2>Family members</h2>
<?php for ($i = 0; $i < $fn; $i++): $r = $fam[$i] ?? []; ?><fieldset><legend><?= $i + 1 ?></legend><div class="grid">
<label>Name <input name="family[<?= $i ?>][name]" maxlength="80" value="<?= $val($r, 'name') ?>"></label><label>Relation <?= $sel("family[$i][relation]", $rel, (string)($r['relation'] ?? '')) ?></label>
<label>Date of birth <input type="date" name="family[<?= $i ?>][dob]" max="<?= $today ?>" value="<?= $val($r, 'dob') ?>"></label><label>Dependent <?= $sel("family[$i][dependent]", ['Yes', 'No'], (string)($r['dependent'] ?? '')) ?></label>
<label>Lives together <?= $sel("family[$i][lives]", ['Yes', 'No'], (string)($r['lives'] ?? '')) ?></label><label>If not, where <input name="family[<?= $i ?>][place]" maxlength="80" value="<?= $val($r, 'place') ?>"></label></div></fieldset><?php endfor; ?>
<h2>Nominees</h2><p class="muted">Shares add up to 100. One nominee gets 100. A nominee under <?= (int)$S['minor_age'] ?> needs a guardian.</p>
<?php for ($i = 0; $i < $nn; $i++): $r = $nom[$i] ?? []; $sh = $draft || !isset($r['share']) ? $val($r, 'share') : h(fam_pct((int)$r['share'])); ?><fieldset><legend><?= $i + 1 ?></legend><div class="grid">
<label>Name <input name="nominees[<?= $i ?>][name]" maxlength="80" value="<?= $val($r, 'name') ?>"></label><label>Relation <?= $sel("nominees[$i][relation]", $rel, (string)($r['relation'] ?? '')) ?></label>
<label>Date of birth <input type="date" name="nominees[<?= $i ?>][dob]" max="<?= $today ?>" value="<?= $val($r, 'dob') ?>"></label><label>Share % <input name="nominees[<?= $i ?>][share]" inputmode="decimal" maxlength="7" value="<?= $sh ?>"></label>
<label>Guardian <input name="nominees[<?= $i ?>][guardian]" maxlength="80" value="<?= $val($r, 'guardian') ?>"></label><label>Phone <input name="nominees[<?= $i ?>][phone]" inputmode="tel" maxlength="20" value="<?= $val($r, 'phone') ?>"></label>
<label>Address <input name="nominees[<?= $i ?>][address]" maxlength="200" value="<?= $val($r, 'address') ?>"></label></div></fieldset><?php endfor; ?>
<p class="muted">Clear every box of a line to take that person off. Need more lines? Save, and new ones appear.</p><button class="btn">Save</button></form>
<?php if ($V): ?><div class="card"><h2>History</h2>
<?php foreach ($V as $i => $v): ?><details style="border-top:1px solid var(--line,#ddd);padding:8px 0"><summary><?= h($dt($v['created_at']) . ' · ' . ($v['by_name'] ?? 'HR') . ' · ' . (int)$v['family_n'] . ' family, ' . (int)$v['nominee_n'] . ' nominee' . ((int)$v['nominee_n'] === 1 ? '' : 's')
    . ($i === 0 ? ' · current' : '') . ($v['answer'] === 'ok' ? ' · confirmed ' . $dt($v['answered_at']) : ($v['answer'] === 'wrong' ? ' · correction asked ' . $dt($v['answered_at']) : ''))) ?></summary><?php if ($v['answer'] === 'wrong'): ?><p><b>They wrote:</b> <?= h($v['answer_note']) ?></p><?php endif; ?><?= fam_tables_html($v, $dt) ?></details><?php endforeach; ?></div><?php endif; endif; ?>
<?php else: $all = fam_list($db, $u); $n = array_count_values(array_column($all, 'state')); $rows = $F['q'] === '' && $F['state'] === '' ? $all : fam_list($db, $u, $F); ?>
<nav class="row" style="flex-wrap:wrap"><?php foreach (['' => 'All', 'todo' => 'Still to finish'] + FAM_STATES as $k => $l): $c = $k === '' ? count($all) : ($k === 'todo' ? count($all) - ($n['ok'] ?? 0) : ($n[$k] ?? 0)); ?><a class="btn sm<?= $F['state'] === $k ? '' : ' ghost' ?>" href="?<?= h(http_build_query(array_filter(['state' => $k, 'q' => $F['q']], 'strlen'))) ?>"><?= h($l) ?> · <?= $c ?></a> <?php endforeach; ?></nav>
<section class="card"><form class="row" style="flex-wrap:wrap"><input type="hidden" name="state" value="<?= h($F['state']) ?>"><input name="q" value="<?= h($F['q']) ?>" placeholder="Name, code or department" aria-label="Find a person"><button class="btn sm">Find</button>
<a class="btn sm ghost" href="?<?= h(http_build_query(array_filter($F, 'strlen') + ['csv' => 1])) ?>">Download CSV</a></form>
<?php if (!$rows): ?><p>Nobody here.</p><?php else: ?><table><thead><tr><th>Name</th><th>Department</th><th>Family</th><th>Nominees</th><th>Status</th><th>Saved</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><a href="<?= $r['own'] ? 'mine.php' : '?e=' . $r['id'] ?>"><?= h($r['name']) ?></a> <span class="muted"><?= h($r['code']) ?></span></td><td><?= h($r['department']) ?></td><td><?= $r['family_n'] ?></td><td><?= $r['nominee_n'] ?></td><td><?= $pill($r['state']) ?></td><td><?= h($dt($r['saved_on'])) ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></section>
<?php endif; ui_foot();
