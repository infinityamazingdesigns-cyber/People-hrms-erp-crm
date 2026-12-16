<?php
/* Ready-to-deploy kit: installer rules, go-live checklist, client builder, packaging. Pure / file checks. */
require_once WN_ROOT . '/lib/install_plan.php';
require_once WN_ROOT . '/lib/golive.php';
require_once WN_ROOT . '/tools/make_client.php';
[$b, $e] = inst_branches_parse("TEST – Head office | TEST State | TEST City\n\n  TEST – Plant 2 |  | \nTEST – Head office | x\n | x");
t('GL01 install branches: one per line, codes made unique, duplicates and blanks named', count($b) === 2 && $b[0][1] === 'TEST – Head office' && $b[0][2] === 'TEST State'
    && $b[0][0] !== $b[1][0] && preg_match('/^[A-Z0-9]{1,12}$/', $b[1][0]) && count($e) === 2 && inst_branches_parse('')[0] === []);
$cat = module_catalog(); $core = array_keys(array_filter($cat, fn($m) => !empty($m['core'])));
$all = inst_modules('all', $cat, []); $none = inst_modules('none', $cat, []); $hr = inst_modules('hr', $cat, (array)product('hr_modules'));
$closed = function (array $on) use ($cat) { foreach ($on as $k) foreach ((array)($cat[$k]['needs'] ?? []) as $n) if (!in_array($n, $on, true)) return false; return true; };
t('GL02 modules at install: all = every module; hr = the HR list with what it needs; none = core only', count($all) === count($cat) && !array_diff($core, $none) && count($none) === count($core)
    && $closed($hr) && in_array('payroll', $hr, true) && !in_array('crm', $hr, true) && !array_diff($core, $hr) && inst_modules('nope', $cat, []) === $none);
$f = ['org_named' => true, 'legal_name' => true, 'address' => true, 'logo' => true, 'support_email' => true, 'branches' => 2, 'branch_shift' => 2, 'departments' => 1, 'designations' => 1,
    'modules_on' => 5, 'hr_manager' => 1, 'approvers' => 2, 'employees' => 3, 'linked' => 3, 'leave_on' => true, 'leave_types' => 2, 'holidays_on' => false, 'holidays' => 0,
    'payroll_on' => true, 'ctc' => 3, 'finance_on' => false, 'fin_banks' => 0, 'fin_rule' => 0, 'mail' => true, 'mail_job' => null, 'legal' => 1, 'seal_key' => true,
    'stage' => false, 'dev' => false, 'https' => true, 'audit_ok' => true,
    'roles_given' => 2, 'leave_open' => 3, 'mail_sent' => 1, 'jobs' => true, 'attendance_on' => true, 'branch_geo' => 2, 'kyc_on' => true, 'kyc_hr' => 2, 'bank_ok' => 3,
    'backup' => 1_800_000_000 - 3600, 'now' => 1_800_000_000];
$S = gl_steps($f); [$d, $tt] = gl_score($S); $labels = array_merge(...array_map(fn($r) => array_column($r, 0), array_values($S)));
t('GL03 go-live checklist: off modules left out, unknown steps not counted, every step has a reason', $d === $tt && !in_array("This year's holidays per branch", $labels, true)
    && in_array('Monthly CTC for everyone on payroll', $labels, true) && !array_filter(array_merge(...array_values($S)), fn($r) => $r[3] === ''));
$S2 = gl_steps(['ctc' => 1, 'stage' => true, 'logo' => false] + $f); [$d2, $t2] = gl_score($S2);
t('GL04 a missing CTC, staging copy or logo keeps the checklist open', $d2 === $t2 - 3);
t('GL05 client slug and product file', mc_slug('TheCompany') === 'thecompany' && mc_slug('  Acme & Sons Pvt. Ltd ') === 'acme-sons-pvt-ltd' && mc_slug('—') === 'app'
    && ($p = eval('?>' . mc_product_php('TEST – Co', 'test-co', 'hr', ['leave']))) && $p['name'] === 'TEST – Co' && $p['modules_at_install'] === 'hr'
    && mc_skip('docs/SYNC_LOG.md') && !mc_skip('lib/finance.php'));
t('GL06 product identity from config/product.php; no hard-coded product name left in pages', product('name') !== '' && in_array(product('modules_at_install'), ['all', 'hr', 'none'], true)
    && !preg_match("/'WorkNest HR'/", file_get_contents(WN_ROOT . '/lib/ui.php') . file_get_contents(WN_ROOT . '/install.php') . file_get_contents(WN_ROOT . '/lib/mail.php')));
$ht = file_get_contents(WN_ROOT . '/.htaccess'); $ga = file_get_contents(WN_ROOT . '/.gitattributes');
t('GL07 deploy kit: internals blocked on the web, tests left out of packages, jobs and backup scripts present', str_contains($ht, 'deploy/') && str_contains($ht, 'Dockerfile')
    && str_contains($ga, 'tests/ export-ignore') && is_file(WN_ROOT . '/docker-compose.yml') && is_file(WN_ROOT . '/deploy/backup.sh') && is_file(WN_ROOT . '/deploy/cron-loop.sh')
    && str_contains(file_get_contents(WN_ROOT . '/deploy/cron-loop.sh'), 'php tools/jobs.php') && is_file(WN_ROOT . '/tools/jobs.php'));
$dw = file_get_contents(WN_ROOT . '/.github/workflows/deploy.yml');
t('GL08 deploy workflow never copies config.php, data or uploads and does nothing without its secrets', str_contains($dw, '--exclude config.php') && str_contains($dw, '--exclude uploads/') && str_contains($dw, '--exclude data/') && str_contains($dw, 'nothing to do'));
require_once WN_ROOT . '/lib/jobs.php';
$S3 = gl_steps(['kyc_hr' => 1, 'bank_ok' => 2, 'branch_geo' => 1, 'leave_open' => 0, 'backup' => null, 'jobs' => false, 'mail_sent' => 0] + $f); [$d3, $t3] = gl_score($S3);
$S4 = gl_steps(['kyc_on' => false, 'attendance_on' => false, 'payroll_on' => false, 'jobs' => null] + $f); $l4 = array_merge(...array_map(fn($r) => array_column($r, 0), array_values($S4)));
$jc = jobs_catalog(); $now = 1_800_000_000;
t('GL09 new lines: one HR person, unverified bank accounts, branches without a map point, no opening balances, no recent backup, failing jobs and no email sent keep it open; off modules drop their lines',
    $d3 === $t3 - 7 && !in_array('Two people on the HR desk', $l4, true) && !in_array('Verified bank account for everyone on payroll', $l4, true)
    && !in_array('Office location on every branch (for phone punches)', $l4, true) && gl_score($S4)[1] === gl_score($S)[1] - 5);
t('GL10 jobs line: none on = cannot tell; a failing or never-run job = not done; all run = done',
    gl_jobs_state($jc, [], [], $now) === null && gl_jobs_state($jc, [], ['tasks'], $now) === false
    && gl_jobs_state($jc, ['tasks' => ['last_at' => date('Y-m-d H:i:s', $now - 30), 'last_ok' => 0]], ['tasks'], $now) === false
    && gl_jobs_state($jc, ['tasks' => ['last_at' => date('Y-m-d H:i:s', $now - 30), 'last_ok' => 1]], ['tasks'], $now) === true);
$gd = (string)file_get_contents(WN_ROOT . '/admin/guide.php');
t('GL11 guide shows the no-cron jobs and the backup line, never the old cron scripts; backup.sh tells the site', str_contains($gd, 'tools/jobs.php') && !str_contains($gd, 'mail_drain')
    && str_contains($gd, 'deploy/backup.sh') && str_contains((string)file_get_contents(WN_ROOT . '/deploy/backup.sh'), "'backup_last'"));
