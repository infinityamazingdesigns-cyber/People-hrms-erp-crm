<?php
/**
 * Background jobs — Super Admin only: each job's module, how often it runs, the last run and its result, failures,
 * Run now, and whether pages run the jobs (no cron needed) or only cron does.
 */
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';
require_once WN_ROOT . '/lib/jobs.php';
require_once WN_ROOT . '/lib/mail.php';
$u = module_require('modules');
if (!is_superadmin($u)) { http_response_code(403); ui_head('Background jobs', $u); echo '<div class="card">Only a Super Admin opens background jobs.</div>'; ui_foot(); exit; }
$db = pdo();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $a = (string)($_POST['a'] ?? '');
    if ($a === 'run') {
        $k = (string)($_POST['job'] ?? '');
        [$ran, $ok, $msg] = jobs_run_one($db, $k, 'admin', true);
        audit((int)$u['id'], 'job_run_now', $k . ' ' . ($ran ? ($ok ? 'ok' : 'failed') : 'skipped'));
        flash(($ran ? ($ok ? 'Ran: ' : 'Failed: ') : 'Not run: ') . $msg, $ran && $ok ? 'ok' : 'err');
    } elseif ($a === 'mode') {
        $m = ($_POST['mode'] ?? '') === 'cron' ? 'cron' : 'page';
        kv_set($db, 'jobs_mode', $m); audit((int)$u['id'], 'jobs_mode', $m);
        flash($m === 'cron' ? 'Pages no longer run jobs. Make sure the cron line is set.' : 'Pages run the jobs that are due.', 'ok');
    }
    redirect('jobs.php');
}
$cat = jobs_catalog(); $rows = jobs_rows($db); $mode = jobs_mode($db); $now = time();
$names = array_map(fn($m) => $m['name'], module_catalog());
$every = fn(int $s): string => $s < 3600 ? ($s / 60) . ' min' : ($s < 86400 ? ($s / 3600) . ' h' : ($s / 86400) . ' day');
$stLabel = ['ok' => ['Healthy', 'ok'], 'late' => ['Late', 'warn'], 'failing' => ['Failing', 'bad'], 'off' => ['Module off', ''], 'never' => ['Not run yet', '']];
ui_head('Background jobs', $u, 'modules');
?>
<style>.jb .pill,.jb .btn{white-space:nowrap}.pill.ok{background:#E3F5EA;color:#17663A}.pill.warn{background:#FFF3D6;color:#8A5A00}.pill.bad{background:#FDE5E5;color:#A32020}</style>
<p><a href="modules.php">← Modules</a></p>
<section class="card"><h2>How jobs run</h2>
<p>Reminders, alerts and the email outbox run in the background. With <b>Pages run them</b> the site runs whatever is due right after
someone opens a page — no cron needed, nobody waits. A cron line (<code>php tools/jobs.php</code> every minute) runs them on time even
when nobody is using the site; it can be added any time and works with either choice.</p>
<form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="a" value="mode">
<label><input type="radio" name="mode" value="page"<?= $mode === 'page' ? ' checked' : '' ?>> Pages run them (no cron needed)</label>
<label><input type="radio" name="mode" value="cron"<?= $mode === 'cron' ? ' checked' : '' ?>> Only cron runs them</label>
<button class="btn">Save</button></form></section>
<section class="card"><h2>Jobs</h2>
<table class="tbl no-tools jb"><thead><tr><th>Job</th><th>Module</th><th>Every</th><th>State</th><th>Last run</th><th>Result</th><th>Runs / failed</th><th></th></tr></thead><tbody>
<?php foreach ($cat as $k => $j): $r = $rows[$k] ?? null; $on = module_on($j[1]); [$sl, $sc] = $stLabel[jobs_state($j, $r, $on, $now)]; ?>
<tr><td><b><?= h($j[0]) ?></b></td><td><?= h($names[$j[1]] ?? $j[1]) ?></td><td><?= h($every((int)$j[2])) ?></td>
<td><span class="pill <?= h($sc) ?>"><?= h($sl) ?></span></td><td><?= $r && $r['last_at'] ? h((string)$r['last_at']) : '–' ?></td>
<td><?= $r ? h((string)$r['last_msg']) : '' ?></td><td><?= $r ? (int)$r['runs'] . ' / ' . (int)$r['fails'] : '0 / 0' ?></td>
<td><?php if ($on): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="a" value="run"><input type="hidden" name="job" value="<?= h($k) ?>"><button class="btn sm">Run now</button></form><?php endif; ?></td></tr>
<?php endforeach; ?>
</tbody></table></section>
<section class="card"><h2>Recent runs that did something</h2>
<?php $log = jobs_log($db, 40); if (!$log): ?><p>Nothing yet.</p><?php else: ?>
<table class="tbl"><thead><tr><th>When</th><th>Job</th><th>How</th><th>Result</th><th>Time</th></tr></thead><tbody>
<?php foreach ($log as $l): ?><tr><td><?= h($l['at']) ?></td><td><?= h($cat[$l['job']][0] ?? $l['job']) ?></td><td><?= h(['page' => 'after a page', 'cron' => 'cron', 'admin' => 'Run now'][$l['via']] ?? $l['via']) ?></td>
<td><?= (int)$l['ok'] ? '' : '<b>Failed</b> ' ?><?= h($l['msg']) ?></td><td><?= (int)$l['ms'] ?> ms</td></tr><?php endforeach; ?>
</tbody></table><?php endif; ?></section>
<?php ui_foot();
