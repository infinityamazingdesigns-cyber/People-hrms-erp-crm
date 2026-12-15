<?php
/* Background jobs without cron (lib/jobs.php, admin/jobs.php, tools/jobs.php). No database. */
require_once WN_ROOT . '/lib/jobs.php';
$cat = jobs_catalog(); $now = 1_800_000_000;
$rows = ['mail' => ['next_at' => $now - 5, 'claim_until' => 0], 'tasks' => ['next_at' => $now + 30, 'claim_until' => 0],
         'movement' => ['next_at' => 0, 'claim_until' => $now + 100]];
$due = jobs_due($cat, $rows, ['email', 'tasks', 'movement', 'quality'], $now);
t('JOB01 due = module on, its time has come, nobody running it; never-run jobs are due; most overdue first', $due === ['quality', 'mail']
    && jobs_due($cat, [], [], $now) === [] && in_array('contracts', jobs_due($cat, [], ['contracts'], $now), true));
t('JOB02 summary line: one line, capped', jobs_msg("a\n  b\tc") === 'a b c' && mb_strlen(jobs_msg(str_repeat('x', 900))) === 250);
$j = $cat['tasks'];
t('JOB03 state: off / never / failing / late / healthy', jobs_state($j, null, false, $now) === 'off' && jobs_state($j, null, true, $now) === 'never'
    && jobs_state($j, ['last_at' => date('Y-m-d H:i:s', $now - 30), 'last_ok' => 0], true, $now) === 'failing'
    && jobs_state($j, ['last_at' => date('Y-m-d H:i:s', $now - 3600), 'last_ok' => 1], true, $now) === 'late'
    && jobs_state($j, ['last_at' => date('Y-m-d H:i:s', $now - 60), 'last_ok' => 1], true, $now) === 'ok');
$mods = module_catalog(); $okCat = true;
foreach ($cat as $k => $c) {
    $src = (string)@file_get_contents(WN_ROOT . '/lib/' . $c[3]);
    if (!isset($mods[$c[1]]) || $src === '' || !is_callable($c[4]) || (int)$c[2] < 60 || strlen($k) > 24) $okCat = false;
}
t('JOB04 every job names a real module and lib, runs at most once a minute, key fits the table', $okCat);
$tools = ['mail_drain' => 'mail', 'task_remind' => 'tasks', 'mv_alerts' => 'movement', 'appr_tick' => 'approvals', 'vb_repeat' => 'vendorbills', 'qc_alerts' => 'quality', 'ct_alerts' => 'contracts'];
$okT = true; foreach ($tools as $f => $k) { $s = (string)file_get_contents(WN_ROOT . "/tools/$f.php"); if (!isset($cat[$k]) || !str_contains($s, "jobs_run_one(pdo(), '$k', 'cron', true)") || !str_contains($s, "PHP_SAPI !== 'cli'")) $okT = false; }
t('JOB05 every old cron script is still CLI-only and goes through the same runner', $okT && str_contains((string)file_get_contents(WN_ROOT . '/tools/jobs.php'), "PHP_SAPI !== 'cli'"));
$lib = (string)file_get_contents(WN_ROOT . '/lib/jobs.php'); $boot = (string)file_get_contents(WN_ROOT . '/lib/bootstrap.php');
$adm = (string)file_get_contents(WN_ROOT . '/admin/jobs.php');
t('JOB06 pages run jobs after the answer, once a minute site-wide, claimed atomically; never on install; a failure never breaks the page',
    str_contains($boot, 'jobs_after_response();') && str_contains($boot, "!== 'install.php'") && str_contains($lib, 'fastcgi_finish_request') && str_contains($lib, 'litespeed_finish_request') && str_contains($lib, "\$early ? 99 : 3")
    && str_contains($lib, "UPDATE job_run SET next_at = ? WHERE job = '_site' AND next_at <= ?") && str_contains($lib, 'UPDATE job_run SET claim_until = ? WHERE job = ? AND claim_until < ?')
    && str_contains($lib, "catch (Throwable \$e) { return; }") && !preg_match('/\bDELETE\b|\bTRUNCATE\b|\bDROP\b/i', $lib));
t('JOB07 status screen: Super Admin only, CSRF on Run now and the mode, both audited', str_contains($adm, "if (!is_superadmin(\$u))") && str_contains($adm, 'check_csrf();')
    && str_contains($adm, "'job_run_now'") && str_contains($adm, "'jobs_mode'") && substr_count($adm, 'csrf_field()') >= 2);
