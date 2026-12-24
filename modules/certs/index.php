<?php
// Certifications & expiry — who holds what and when it ends; one person's certificates with their scans; settings.
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
require_once WN_ROOT . '/lib/certs.php';
$u = module_require('certs');
$db = pdo(); $S = crt_settings(); $can = crt_can($u); $uid = (int)$u['id']; $today = date('Y-m-d'); $isAdmin = is_superadmin($u);
$view = (string)($_GET['view'] ?? ''); $eid = (int)($_GET['e'] ?? 0);

if (isset($_GET['scan'])) {
    if (!($f = crt_file($db, $u, (int)$_GET['scan']))) { http_response_code(404); exit('Not found'); }
    audit($uid, 'crt_scan_view', '#' . (int)$_GET['scan']);
    header('Content-Type: ' . $f[1]); header('Content-Disposition: inline'); header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: sandbox; default-src 'none'; img-src 'self'"); header('Cache-Control: private, no-store'); echo $f[0]; exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $a = (string)($_POST['a'] ?? ''); $emp = (int)($_POST['emp'] ?? 0); $to = $emp ? '?e=' . $emp : '';
    try {
        if ($a === 'save') {
            $err = (int)($_FILES['scan']['error'] ?? UPLOAD_ERR_NO_FILE); $b = null;
            if ($err === UPLOAD_ERR_OK && is_uploaded_file($_FILES['scan']['tmp_name'])) { $b = (string)file_get_contents($_FILES['scan']['tmp_name']); @unlink($_FILES['scan']['tmp_name']); }
            elseif ($err !== UPLOAD_ERR_NO_FILE) throw new RuntimeException('The scan did not upload — up to 5 MB.');
            crt_save($db, $u, (int)($_POST['id'] ?? 0), $emp, $_POST, $b); flash('Certificate saved.');
        } elseif ($a === 'switch') { crt_switch($db, $u, (int)($_POST['id'] ?? 0), ($_POST['on'] ?? '') === '1', (string)($_POST['reason'] ?? '')); flash('Saved.'); }
        elseif ($a === 'settings') {
            $to = '?view=settings';
            if (!$isAdmin) throw new RuntimeException('Only the Super Admin changes these.');
            [$new, $e] = crt_settings_check($_POST, role_labels()); if ($e) throw new RuntimeException(implode(' ', $e));
            $st = module_states()['certs'] ?? ['roles' => module_roles('certs')];
            $db->prepare('INSERT INTO module_state (module_key, enabled, roles, settings, updated_by) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE settings = VALUES(settings), updated_by = VALUES(updated_by)')
               ->execute(['certs', 1, implode(',', $st['roles'] ?: module_roles('certs')), json_encode($new), $uid]);
            audit($uid, 'module_settings', 'certs'); flash('Settings saved.');
        }
    } catch (Throwable $e) { flash($e->getMessage(), 'err'); }
    redirect('index.php' . $to);
}
$F = ['q' => (string)($_GET['q'] ?? ''), 'kind' => (string)($_GET['kind'] ?? ''), 'state' => (string)($_GET['state'] ?? '')];
$LB = ['ended' => 'Ended', 'soon' => 'Ending soon', 'ok' => 'In date', 'none' => 'Does not end'];
$dt = fn($v) => $v ? date(org('date_format') ?: 'd M Y', strtotime((string)$v)) : '';
if (isset($_GET['csv']) && $can) {
    $rows = crt_list($db, $u, $today, $F); audit($uid, 'crt_csv', count($rows) . ' rows');
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="certificates-' . $today . '.csv"');
    $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF"); fputcsv($out, ['Code', 'Name', 'Department', 'Certificate', 'Number', 'Issued by', 'Issued on', 'Ends on', 'Status'], ',', '"', '\\');
    foreach ($rows as $r) fputcsv($out, array_map(fn($v) => emp_csv_cell((string)$v), [$r['code'], $r['name'], $r['department'], $r['kind'], $r['number'], $r['issued_by'], $r['issued_on'], $r['expires_on'], $LB[$r['state']]]), ',', '"', '\\');
    exit;
}
$pill = function (?string $end) use ($today, $S, $LB) { [$s, $d] = crt_state($end, $today, max($S['alert_days']));
    return '<span class="pill ' . (['ended' => 'off', 'ok' => 'on'][$s] ?? '') . '">' . h($s === 'ended' ? 'Ended ' . -$d . ' day' . ($d === -1 ? '' : 's') . ' ago' : ($s === 'soon' ? ($d === 0 ? 'Ends today' : "Ends in $d day" . ($d === 1 ? '' : 's')) : $LB[$s])) . '</span>'; };
$form = function (int $emp, ?array $c) use ($S) { $c ??= ['id' => 0, 'kind' => '', 'number' => '', 'issued_by' => '', 'issued_on' => '', 'expires_on' => '', 'note' => '']; $ks = $S['kinds']; if ($c['kind'] !== '' && !in_array($c['kind'], $ks, true)) $ks[] = $c['kind']; ?>
<form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="a" value="save"><input type="hidden" name="emp" value="<?= $emp ?>"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><div class="grid">
<label>Certificate <select name="kind" required><option value="">Pick one</option><?php foreach ($ks as $k): ?><option<?= $k === $c['kind'] ? ' selected' : '' ?>><?= h($k) ?></option><?php endforeach; ?><option value="_other">Other (type it)</option></select></label>
<label>If other, which <input name="kind_other" maxlength="80"></label><label>Number <input name="number" value="<?= h($c['number']) ?>" maxlength="60"></label><label>Issued by <input name="issued_by" value="<?= h($c['issued_by']) ?>" maxlength="120"></label>
<label>Issued on <input type="date" name="issued_on" value="<?= h((string)$c['issued_on']) ?>"></label><label>Ends on (blank = does not end) <input type="date" name="expires_on" value="<?= h((string)$c['expires_on']) ?>"></label>
<label>Scan (PDF or picture, 5 MB) <input type="file" name="scan" accept="application/pdf,image/jpeg,image/png,image/webp"></label></div>
<label>Note <input name="note" value="<?= h($c['note']) ?>" maxlength="400"></label><button class="btn sm">Save</button></form><?php };

ui_head('Certifications & expiry', $u, 'certs'); ?>
<nav class="row" style="flex-wrap:wrap"><a class="btn sm<?= $view === '' && !$eid ? '' : ' ghost' ?>" href="index.php">All certificates</a><?php if ($isAdmin): ?> <a class="btn sm<?= $view === 'settings' ? '' : ' ghost' ?>" href="?view=settings">Settings</a><?php endif; ?></nav>
<?php if ($view === 'settings' && $isAdmin): ?>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="a" value="settings"><h2>Settings</h2><h3>Who keeps the certificates</h3>
<div class="row" style="flex-wrap:wrap"><?php foreach (role_labels() as $c => $n): ?><label><input type="checkbox" name="edit_roles[]" value="<?= h($c) ?>"<?= in_array($c, $S['edit_roles'], true) ? ' checked' : '' ?>> <?= h($n) ?></label><?php endforeach; ?></div>
<label>Remind this many days before the end <input name="alert_days" value="<?= h(implode(', ', $S['alert_days'])) ?>"></label>
<label>Certificates to pick from (one per line) <textarea name="kinds" rows="10"><?= h(implode("\n", $S['kinds'])) ?></textarea></label><button class="btn">Save</button></form>
<?php elseif (!$can): ?><div class="card">Your role does not keep certificates. Your own are under My certificates.</div>
<?php elseif ($eid): $e = crt_emp($db, $eid);
    if (!$e || !emp_in_scope($u, $e)): ?><div class="card">Not found.</div>
<?php elseif (!crt_may($u, $e)): ?><div class="card">Someone else in HR keeps your own certificates. You can see them under <a href="mine.php">My certificates</a>.</div>
<?php else: ?><div class="card"><h2><?= h($e['name']) ?> <span class="muted"><?= h($e['code'] . ($e['designation'] ? ' · ' . $e['designation'] : '')) ?></span></h2>
<?php $L = crt_of($db, $eid, true); foreach ($L as $c): $off = $c['off_at'] !== null; ?><div class="<?= $off ? 'muted' : '' ?>" style="border-top:1px solid var(--line,#ddd);padding:8px 0"><b><?= h($c['kind']) ?></b> <?= $off ? '<span class="pill off">Switched off</span> ' . h($c['off_reason']) : $pill($c['expires_on']) ?>
<div class="muted"><?= h(implode(' · ', array_filter([$c['number'], $c['issued_by'], $c['issued_on'] ? 'issued ' . $dt($c['issued_on']) : '', $c['expires_on'] ? 'ends ' . $dt($c['expires_on']) : '', $c['note']]))) ?></div>
<div class="row" style="flex-wrap:wrap"><?php if ($c['file_id']): ?><a class="btn sm ghost" href="?scan=<?= (int)$c['id'] ?>" target="_blank">Open the scan</a><?php endif; ?>
<?php if ($off): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="a" value="switch"><input type="hidden" name="emp" value="<?= $eid ?>"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="on" value="1"><button class="btn sm ghost">Switch back on</button></form><?php endif; ?></div>
<?php if (!$off): ?><details><summary>Renew or change</summary><?php $form($eid, $c); ?><form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="a" value="switch"><input type="hidden" name="emp" value="<?= $eid ?>"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input name="reason" placeholder="Why it is wrong" required><button class="btn sm ghost">Switch off</button></form></details><?php endif; ?></div><?php endforeach; ?>
<?php if (!$L): ?><p class="muted">No certificates recorded yet.</p><?php endif; ?></div>
<div class="card"><h3>Add a certificate</h3><?php $form($eid, null); ?></div><?php endif; ?>
<?php else: $all = crt_list($db, $u, $today); $rows = crt_list($db, $u, $today, $F); $n = array_count_values(array_column($all, 'state')); $kinds = array_unique(array_column($all, 'kind')); sort($kinds); ?>
<div class="grid"><?php foreach ($LB as $k => $l): ?><a class="card" href="?state=<?= $k ?>"><b><?= $n[$k] ?? 0 ?></b><div class="muted"><?= h($l) ?></div></a><?php endforeach; ?></div>
<form method="get" class="card row" style="flex-wrap:wrap"><label>Add or see one person <select name="e" onchange="if(this.value)this.form.submit()"><option value="">Pick a person</option><?php foreach (emp_on_roll($db, $u, $today) as $p): if (!crt_may($u, $p)) continue; ?><option value="<?= (int)$p['id'] ?>"><?= h($p['name'] . ' · ' . $p['code']) ?></option><?php endforeach; ?></select></label><button class="btn sm">Open</button></form>
<div class="card"><form method="get" class="row" style="flex-wrap:wrap"><input name="q" value="<?= h($F['q']) ?>" placeholder="Name, code or department"><select name="kind" aria-label="Certificate"><option value="">Every certificate</option><?php foreach ($kinds as $k): ?><option<?= $k === $F['kind'] ? ' selected' : '' ?>><?= h($k) ?></option><?php endforeach; ?></select>
<select name="state" aria-label="Status"><option value="">Every status</option><?php foreach ($LB as $k => $l): ?><option value="<?= $k ?>"<?= $k === $F['state'] ? ' selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?></select><button class="btn sm">Show</button> <a class="btn sm ghost" href="?<?= h(http_build_query(array_filter($F) + ['csv' => 1])) ?>">CSV</a></form>
<table><thead><tr><th>Person</th><th>Certificate</th><th>Number</th><th>Ends on</th><th>Status</th><th>Scan</th></tr></thead><tbody><?php foreach ($rows as $r): ?><tr><td><a href="?e=<?= (int)$r['emp_id'] ?>"><?= h($r['name']) ?></a><div class="muted"><?= h($r['code'] . ($r['department'] ? ' · ' . $r['department'] : '')) ?></div></td><td><?= h($r['kind']) ?></td><td><?= h($r['number']) ?></td><td><?= h($dt($r['expires_on'])) ?></td><td><?= $pill($r['expires_on']) ?></td><td><?= $r['file_id'] ? 'Yes' : '<span class="muted">Missing</span>' ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="6" class="muted"><?= $all ? 'Nothing matches.' : 'No certificates yet — pick a person above to add the first one.' ?></td></tr><?php endif; ?></tbody></table></div>
<?php endif; ui_foot();
