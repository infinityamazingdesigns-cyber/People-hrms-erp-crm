<?php
/**
 * Bring in data — one place to load a new organisation's records from its spreadsheets (lib/data_import.php).
 * Employees with reporting lines and holidays open their modules' own imports; leave balances, salary, shifts and
 * bank & ID details are checked here first (nothing written) and saved through each module's own rules.
 */
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';
require_once WN_ROOT . '/lib/data_import.php';
require_once WN_ROOT . '/lib/holidays.php';
$u = module_require('employees');
$db = pdo();
$kinds = array_filter(array_keys(DI_KINDS), fn($k) => di_can($u, $k));
$empOk = emp_can_edit($u); $holOk = module_allowed($u, 'holidays') && hol_can_edit($u);
if (!$kinds && !$empOk && !$holOk) { http_response_code(403); ui_head('Bring in data', $u); echo '<div class="card">Bringing in data is for HR.</div>'; ui_foot(); exit; }
$country = kyc_country();

if (isset($_GET['template']) && in_array($_GET['template'], $kinds, true)) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $_GET['template'] . '-template.csv"');
    echo "\xEF\xBB\xBF"; $o = fopen('php://output', 'w'); fputcsv($o, di_template((string)$_GET['template'], $country), ',', '"', ''); exit;
}

$sess = $_SESSION['di'] ?? null;
if ($sess && ($sess['uid'] !== (int)$u['id'] || time() - $sess['at'] > DI_TTL)) { unset($_SESSION['di']); $sess = null; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $a = (string)($_POST['a'] ?? ''); $k = (string)($_POST['kind'] ?? '');
    if ($a === 'check' && in_array($k, $kinds, true)) {
        $f = $_FILES['file'] ?? null;
        if (!$f || !is_uploaded_file((string)$f['tmp_name'])) { flash('Choose a CSV or Excel file.', 'err'); redirect('data_import.php#k-' . $k); }
        if ((int)$f['size'] > 10 * 1024 * 1024) { @unlink($f['tmp_name']); flash('The file is over 10 MB.', 'err'); redirect('data_import.php#k-' . $k); }
        $sha = hash_file('sha256', (string)$f['tmp_name']) ?: '';
        [$plan, $err] = di_check($db, $u, $k, (string)$f['tmp_name'], (string)$f['name']);
        if ($err) { flash($err, 'err'); redirect('data_import.php#k-' . $k); }
        // sealed: bank and ID values never sit in the session in the clear
        $_SESSION['di'] = ['uid' => (int)$u['id'], 'at' => time(), 'kind' => $k, 'file' => mb_substr((string)$f['name'], 0, 160), 'sha' => $sha, 'box' => seal(json_encode($plan))];
        redirect('data_import.php?k=' . $k);
    }
    if ($a === 'save' && $sess && in_array($sess['kind'], $kinds, true)) {
        $plan = json_decode(unseal((string)$sess['box']), true) ?: [];
        [$n, $errs] = di_save($db, $u, $sess['kind'], $plan, array_map('intval', (array)($_POST['row'] ?? [])), $sess['file'], $sess['sha']);
        unset($_SESSION['di']);
        flash('Saved ' . $n . ' row' . ($n === 1 ? '' : 's') . '.' . ($errs ? ' Not saved: ' . implode('; ', array_slice($errs, 0, 5)) . (count($errs) > 5 ? ' …' : '') : ''), $errs ? 'err' : 'ok');
        redirect('data_import.php');
    }
    if ($a === 'cancel') { unset($_SESSION['di']); redirect('data_import.php'); }
    redirect('data_import.php');
}

ui_head('Bring in data', $u, 'employees');
?>
<style>.di-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:12px}.di-grid .card{margin:0}
.di-st{display:inline-block;padding:1px 8px;border-radius:10px;font-size:12px;font-weight:600}.di-New{background:#E3F5EA;color:#17663A}.di-Update{background:#E6EEFF;color:#1D3A8A}
.di-Same{background:#EEF0F3;color:#5A6372}.di-Error{background:#FDE5E5;color:#A32020}.di-step{color:#6B7486;font-size:13px}</style>
<?php if ($sess && isset($_GET['k']) && $_GET['k'] === $sess['kind']):
    $plan = json_decode(unseal((string)$sess['box']), true) ?: []; $c = di_counts($plan); $K = DI_KINDS[$sess['kind']]; ?>
<section class="card"><h2><?= h($K[0]) ?> · check</h2>
<p><?= h($sess['file']) ?> · <?= count($plan) ?> rows: <b><?= $c['New'] ?></b> new, <b><?= $c['Update'] ?></b> to update, <?= $c['Same'] ?> already the same, <b><?= $c['Error'] ?></b> with a problem.
Nothing has been written yet. Untick a row to leave it out.</p>
<?php if ($sess['kind'] === 'kyc'): ?><p class="di-step">Saved details go to the KYC desk as changes to verify — another person on the HR desk verifies them, not you. Verified details are never replaced from a file.</p><?php endif; ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="a" value="save">
<table class="tbl"><thead><tr><th></th><th>Line</th><th>Status</th><th>Code</th><th>Name</th><th>What will happen</th><th>Note</th></tr></thead><tbody>
<?php foreach ($plan as $i => $p): $can = in_array($p['status'], ['New', 'Update'], true); ?>
<tr><td><?php if ($can): ?><input type="checkbox" name="row[]" value="<?= $i ?>" checked aria-label="Save line <?= (int)$p['line'] ?>"><?php endif; ?></td>
<td><?= (int)$p['line'] ?></td><td><span class="di-st di-<?= h($p['status']) ?>"><?= h($p['status']) ?></span></td><td><?= h($p['code']) ?></td><td><?= h($p['name']) ?></td>
<td><?= h($p['show']) ?></td><td><?= h($p['why']) ?></td></tr>
<?php endforeach; ?></tbody></table>
<p class="row"><button class="btn"<?= $c['New'] + $c['Update'] ? '' : ' disabled' ?>>Save the ticked rows</button></p></form>
<form method="post"><?= csrf_field() ?><input type="hidden" name="a" value="cancel"><button class="btn ghost sm">Cancel</button></form>
</section>
<?php else: ?>
<section class="card"><p>Load your people's records from your own spreadsheets. Start from each template (CSV — open it in Excel and save as CSV or .xlsx).
Each file is checked first and nothing is written until you save; saving the same file again adds nothing. Bring them in in this order:
employees, then everything else.</p></section>
<div class="di-grid">
<?php if ($empOk): ?><section class="card"><h3>Employees and reporting lines</h3><p class="di-step">Codes, names, branch, department, designation, joining date and who each person reports to.</p>
<a class="btn sm" href="../modules/employees/index.php?import=1">Open the employee import</a></section><?php endif; ?>
<?php if ($holOk): ?><section class="card"><h3>Holidays</h3><p class="di-step">The holiday calendar by branch.</p>
<a class="btn sm" href="../modules/holidays/index.php#import">Open the holiday import</a></section><?php endif; ?>
<?php foreach (DI_KINDS as $k => $K): if (!in_array($k, $kinds, true)) continue; ?>
<section class="card" id="k-<?= h($k) ?>"><h3><?= h($K[0]) ?></h3><p class="di-step"><?= h($K[2]) ?></p>
<p class="di-step">Columns: <?= h(implode(' · ', di_template($k, $country))) ?></p>
<p><a href="?template=<?= h($k) ?>">Download the template</a></p>
<form method="post" enctype="multipart/form-data" class="row"><?= csrf_field() ?><input type="hidden" name="a" value="check"><input type="hidden" name="kind" value="<?= h($k) ?>">
<input type="file" name="file" accept=".csv,.txt,.xlsx" required aria-label="<?= h($K[0]) ?> file"><button class="btn sm">Check the file</button></form></section>
<?php endforeach; ?>
</div>
<?php $hist = di_history($db); if ($hist): ?>
<section class="card"><h2>Brought in so far</h2><table class="tbl"><thead><tr><th>When</th><th>What</th><th>File</th><th>Rows</th><th>Saved</th><th>By</th></tr></thead><tbody>
<?php foreach ($hist as $r): ?><tr><td><?= h($r['at']) ?></td><td><?= h(DI_KINDS[$r['kind']][0] ?? $r['kind']) ?></td><td><?= h($r['file_name']) ?></td><td><?= (int)$r['rows_read'] ?></td><td><?= (int)$r['saved'] ?></td><td><?= h((string)$r['by_name']) ?></td></tr><?php endforeach; ?>
</tbody></table></section>
<?php endif; endif; ui_foot();
