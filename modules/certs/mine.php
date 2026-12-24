<?php
// My certificates — only the login's own (by its linked employee code): what is on file, when each ends, the scan.
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
require_once WN_ROOT . '/lib/certs.php';
$u = module_require_self('certs');
$db = pdo(); $code = (string)($u['emp_code'] ?? ''); $e = $code !== '' ? emp_by_code($db, $code) : null; $today = date('Y-m-d');
if (isset($_GET['scan'])) {
    $c = crt_get($db, (int)$_GET['scan']);
    if (!$e || !$c || (int)$c['emp_id'] !== (int)$e['id'] || !($f = crt_file($db, $u, (int)$c['id']))) { http_response_code(404); exit('Not found'); }
    audit((int)$u['id'], 'crt_scan_view', '#' . (int)$c['id'] . ' own');
    header('Content-Type: ' . $f[1]); header('Content-Disposition: inline'); header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: sandbox; default-src 'none'; img-src 'self'"); header('Cache-Control: private, no-store'); echo $f[0]; exit;
}
$dt = fn($v) => $v ? date(org('date_format') ?: 'd M Y', strtotime((string)$v)) : ''; $soon = max(crt_settings()['alert_days']);
ui_head('My certificates', $u, 'certs'); ?>
<section class="card"><h2>My certificates</h2>
<?php if (!$e): ?><p>Your login is not linked to an employee record yet — ask HR.</p><?php else: $L = crt_of($db, (int)$e['id']); ?>
<?php if (!$L): ?><p class="muted">Nothing on file yet. Give HR a copy of your licences and certificates.</p><?php endif; ?>
<?php foreach ($L as $c): [$s, $d] = crt_state($c['expires_on'], $today, $soon); ?><div style="border-top:1px solid var(--line,#ddd);padding:8px 0"><b><?= h($c['kind']) ?></b>
<span class="pill <?= $s === 'ended' ? 'off' : ($s === 'ok' ? 'on' : '') ?>"><?= h(['ended' => 'Ended', 'soon' => 'Ends in ' . (int)$d . ' day' . ($d === 1 ? '' : 's'), 'ok' => 'In date', 'none' => 'Does not end'][$s]) ?></span>
<div class="muted"><?= h(implode(' · ', array_filter([$c['number'], $c['issued_by'], $c['expires_on'] ? 'ends ' . $dt($c['expires_on']) : '']))) ?></div>
<?php if ($c['file_id']): ?><a class="btn sm ghost" href="?scan=<?= (int)$c['id'] ?>" target="_blank">Open the scan</a><?php endif; ?></div><?php endforeach; ?>
<?php if ($L): ?><p class="muted">Renewed one? Give HR the new copy so the date is changed.</p><?php endif; endif; ?></section>
<?php ui_foot();
