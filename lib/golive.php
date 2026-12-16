<?php
/**
 * Go-live checklist (Project guide): every step an organisation finishes before people use the site. Each line closes by
 * itself from what is in the database or config.php — nothing is ticked by hand. Facts first (database), then the pure
 * steps, so the rule is testable.
 */
declare(strict_types=1);

/** What the checklist looks at. Every read is guarded: a module not installed yet counts as "not done". */
function gl_facts(PDO $db): array {
    $n = function (string $sql) use ($db): int { try { return (int)$db->query($sql)->fetchColumn(); } catch (Throwable $e) { return 0; } };
    $on = fn(string $k) => module_on($k);
    $mail = false; $jobs = null; $backup = null;
    try { require_once WN_ROOT . '/lib/mail.php'; $mail = in_array(true, mail_ready(), true); $b = kv_get($db, 'backup_last'); $backup = $b ? strtotime((string)$b) : null; } catch (Throwable $e) {}
    try { require_once WN_ROOT . '/lib/jobs.php'; $jobs = gl_jobs_state(jobs_catalog(), jobs_rows($db), jobs_mods_on(), time()); } catch (Throwable $e) {}
    $kycHr = $n("SELECT COUNT(DISTINCT r.user_id) FROM user_role r JOIN users u ON u.id = r.user_id AND u.active = 1 WHERE r.role_code IN ('SUPERADMIN','HRMANAGER','HROPS')");
    $bankOk = 0;
    try { foreach ($db->query("SELECT k.verified FROM employee_kyc k JOIN pay_ctc c ON c.emp_code = k.emp_code JOIN employee e ON e.code = k.emp_code AND e.active = 1 GROUP BY k.emp_code, k.verified") as $r)
        if (isset((json_decode((string)$r['verified'], true) ?: [])['bank_acct'])) $bankOk++; } catch (Throwable $e) {}
    $y = date('Y');
    return [
        'org_named' => org('name') !== ORG_DEFAULTS['name'], 'legal_name' => org('legal_name') !== '', 'address' => org('address') !== '',
        'logo' => org('logo') !== '', 'support_email' => org('support_email') !== '',
        'branches' => $n('SELECT COUNT(*) FROM branch WHERE active = 1'), 'branch_shift' => $n('SELECT COUNT(*) FROM branch WHERE active = 1 AND shift_start IS NOT NULL'),
        'departments' => $n('SELECT COUNT(*) FROM department WHERE active = 1'), 'designations' => $n('SELECT COUNT(*) FROM designation WHERE active = 1'),
        'modules_on' => $n('SELECT COUNT(*) FROM module_state WHERE enabled = 1'),
        'hr_manager' => $n("SELECT COUNT(*) FROM user_role WHERE role_code = 'HRMANAGER'"),
        'approvers' => $n("SELECT COUNT(DISTINCT user_id) FROM user_role WHERE role_code IN ('SUPERADMIN','CEO')"),
        'employees' => $n('SELECT COUNT(*) FROM employee WHERE active = 1'), 'linked' => $n('SELECT COUNT(*) FROM users WHERE active = 1 AND emp_code IS NOT NULL'),
        'leave_on' => $on('leave'), 'leave_types' => $n('SELECT COUNT(*) FROM leave_type WHERE active = 1'),
        'holidays_on' => $on('holidays'), 'holidays' => $n("SELECT COUNT(*) FROM holiday WHERE active = 1 AND YEAR(day) = $y"),
        'payroll_on' => $on('payroll'), 'ctc' => $n('SELECT COUNT(DISTINCT emp_code) FROM pay_ctc'),
        'finance_on' => $on('finance'), 'fin_banks' => $n('SELECT COUNT(*) FROM fin_bank WHERE active = 1'), 'fin_rule' => $n('SELECT COUNT(*) FROM fin_approval'),
        'mail' => $mail, 'mail_sent' => $n("SELECT COUNT(*) FROM mail_out WHERE status = 'sent'"), 'jobs' => $jobs, 'legal' => $n('SELECT COUNT(*) FROM legal_version'),
        'attendance_on' => $on('attendance'), 'branch_geo' => $n('SELECT COUNT(*) FROM branch WHERE active = 1 AND lat IS NOT NULL AND lng IS NOT NULL AND radius_m > 0'),
        'kyc_on' => $on('kyc'), 'kyc_hr' => $kycHr, 'bank_ok' => $bankOk,
        'leave_open' => $n('SELECT COUNT(*) FROM leave_adjust') + $n("SELECT COUNT(*) FROM data_import WHERE kind = 'leave' AND saved > 0"),
        'roles_given' => $n("SELECT COUNT(DISTINCT r.user_id) FROM user_role r JOIN users u ON u.id = r.user_id AND u.active = 1 WHERE r.role_code NOT IN ('EMPLOYEE','SUPERADMIN')"),
        'backup' => $backup,
        'seal_key' => strlen((string)cfg('seal_key', '')) >= 32, 'stage' => (bool)cfg('stage', false), 'dev' => (bool)cfg('dev', false),
        'https' => PHP_SAPI === 'cli' ? null : (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https',
        'audit_ok' => $n('SELECT COUNT(*) FROM audit') > 0,
    ];
}

/**
 * The checklist from the facts: section => [[label, done (true / false / null = cannot tell here), link, why]].
 * Steps of a module that is switched off are left out. Pure.
 */
function gl_steps(array $f): array {
    $S = [];
    $S['Organisation'] = [
        ['Organisation name and legal name', $f['org_named'] && $f['legal_name'], 'organization.php', 'Printed on letters, payslips and the footer.'],
        ['Registered address', $f['address'], 'organization.php', 'Printed on letters and documents.'],
        ['Logo and colours', $f['logo'], 'organization.php', 'Shown in the header, documents and sign-in page.'],
        ['HR support email', $f['support_email'], 'organization.php', 'Where people write; also the privacy contact unless one is set.'],
        ['Branches listed', $f['branches'] > 0, 'organization.php', 'Branches drive scope, holidays and statutory rules.'],
        ['Shift and weekly off on every branch', $f['branches'] > 0 && $f['branch_shift'] >= $f['branches'], 'organization.php', 'Late / early marks and payroll days need them.'],
        ['Departments and designations', $f['departments'] > 0 && $f['designations'] > 0, 'organization.php', 'Used by the employee list, org chart and reports.'],
    ];
    $S['People and access'] = [
        ['Modules chosen', $f['modules_on'] > 0, 'modules.php', 'Switch off what this organisation will not use.'],
        ['HR Manager login', $f['hr_manager'] > 0, 'users.php', 'Runs the HR desks.'],
        ['A second Super Admin or CEO', $f['approvers'] > 1, 'users.php', 'Nobody approves their own work; a second person keeps approvals moving.'],
        ['Roles given to the people who run each desk', ($f['roles_given'] ?? 0) > 0, 'users.php', 'HR, payroll, finance and managers each need their role; everyone else is Employee.'],
        ['Employees on the list', $f['employees'] > 0, 'data_import.php', 'Bring in the employee list with reporting lines, or add people.', $f['employees'] . ' on the list'],
        ['Employees linked to their logins', $f['employees'] > 0 && $f['linked'] >= min($f['employees'], 1), 'users.php', 'A login sees its own records only once linked to its employee code.', $f['linked'] . ' of ' . $f['employees'] . ' linked'],
    ];
    if (!empty($f['kyc_on'])) $S['People and access'][] = ['Two people on the HR desk', ($f['kyc_hr'] ?? 0) >= 2, 'users.php', 'Bank and ID details brought in from a file are verified by someone other than the person who brought them in.', ($f['kyc_hr'] ?? 0) . ' with an HR desk role'];
    $t = [];
    if (!empty($f['attendance_on'])) $t[] = ['Office location on every branch (for phone punches)', $f['branches'] > 0 && ($f['branch_geo'] ?? 0) >= $f['branches'], 'organization.php', 'Map point and radius, so a punch shows whether the person was at the office.', ($f['branch_geo'] ?? 0) . ' of ' . $f['branches'] . ' branches'];
    if ($f['leave_on']) $t[] = ['Leave types and their rules', $f['leave_types'] > 0, '../modules/leave/', 'Paid / unpaid, yearly days, carry forward.'];
    if ($f['leave_on']) $t[] = ['Opening leave balances brought in', $f['employees'] > 0 && ($f['leave_open'] ?? 0) > 0, 'data_import.php', 'Each person\'s balance left this year, so nobody starts at the full year by mistake.'];
    if ($f['holidays_on']) $t[] = ['This year\'s holidays per branch', $f['holidays'] > 0, '../modules/holidays/', 'Attendance and payroll count them.'];
    if ($f['payroll_on']) $t[] = ['Monthly CTC for everyone on payroll', $f['employees'] > 0 && $f['ctc'] >= $f['employees'], 'data_import.php', 'Payroll cannot be checked while anyone has no CTC.', $f['ctc'] . ' of ' . $f['employees'] . ' with a CTC'];
    if ($f['payroll_on'] && !empty($f['kyc_on'])) $t[] = ['Verified bank account for everyone on payroll', $f['ctc'] > 0 && ($f['bank_ok'] ?? 0) >= $f['ctc'], '../modules/kyc/index.php?view=hr', 'The salary bank file leaves out anyone without a verified account.', ($f['bank_ok'] ?? 0) . ' of ' . $f['ctc'] . ' verified'];
    if ($f['finance_on']) $t[] = ['Finance: bank accounts and voucher approval rule', $f['fin_banks'] > 0 && $f['fin_rule'] > 0, '../modules/finance/index.php?v=setup', 'Until the rule is set every voucher waits for the setup roles.'];
    if ($t) $S['Rules'] = $t;
    $S['Email and jobs'] = [
        ['Email service set in config.php', $f['mail'], 'guide.php#mail', 'Sign-in codes, letters and notices go by email (docs/DEPLOY.md).'],
        ['An email has gone out', $f['mail'] ? ($f['mail_sent'] ?? 0) > 0 : false, '../modules/email/', 'Send a test email to prove the service works.'],
        ['Background jobs healthy', $f['jobs'] ?? null, 'jobs.php', 'Reminders, alerts and the email outbox run after pages (no cron needed); none may be failing.'],
    ];
    $S['Security and legal'] = [
        ['Served over HTTPS', $f['https'], '', 'Passwords and records must never travel in the clear.'],
        ['Not a test machine (dev off) and not a staging copy', !$f['dev'] && !$f['stage'], '', 'A staging copy sends nothing; dev allows plain http.'],
        ['Sealing key in config.php, with a backup kept safe', $f['seal_key'], '', 'Losing it makes sealed ID and bank details unreadable.'],
        ['A backup in the last 3 days', array_key_exists('backup', $f) ? ($f['backup'] !== null && $f['backup'] >= ($f['now'] ?? time()) - 3 * 86400) : null, 'backup.php', 'Download an encrypted backup (Admin → Backup & restore) or run the nightly deploy/backup.sh.'],
        ['Privacy notice and terms saved', $f['legal'] > 0, 'legal.php', 'Until saved, a neutral starting text is shown.'],
        ['Audit log recording', $f['audit_ok'], 'audit.php', 'Every sign-in and change is kept.'],
    ];
    return $S;
}

/**
 * Background jobs for the checklist: null = no job module is on (nothing to run), false = a job is failing or none has
 * ever run, true = every job whose module is on has run and none is failing. Pure.
 */
function gl_jobs_state(array $catalog, array $rows, array $modsOn, int $now): ?bool {
    $any = false;
    foreach ($catalog as $k => $j) {
        if (!in_array($j[1], $modsOn, true)) continue;
        $any = true; $st = jobs_state($j, $rows[$k] ?? null, true, $now);
        if ($st === 'failing' || $st === 'never') return false;
    }
    return $any ? true : null;
}

/** [done, total] over the steps that can be told here (null steps left out). Pure. */
function gl_score(array $S): array {
    $d = 0; $t = 0;
    foreach ($S as $rows) foreach ($rows as $r) { if ($r[1] === null) continue; $t++; if ($r[1]) $d++; }
    return [$d, $t];
}
