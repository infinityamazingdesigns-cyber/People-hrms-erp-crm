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
    $mail = false; $job = null;
    try { require_once WN_ROOT . '/lib/mail.php'; $mail = in_array(true, mail_ready(), true); $job = mail_job_running($db); } catch (Throwable $e) {}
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
        'mail' => $mail, 'mail_job' => $job, 'legal' => $n('SELECT COUNT(*) FROM legal_version'),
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
        ['Employees on the list', $f['employees'] > 0, '../modules/employees/', 'Import the employee list or add people.'],
        ['Employees linked to their logins', $f['employees'] > 0 && $f['linked'] >= min($f['employees'], 1), 'users.php', 'A login sees its own records only once linked to its employee code.'],
    ];
    $t = [];
    if ($f['leave_on']) $t[] = ['Leave types and their rules', $f['leave_types'] > 0, '../modules/leave/', 'Paid / unpaid, yearly days, carry forward.'];
    if ($f['holidays_on']) $t[] = ['This year\'s holidays per branch', $f['holidays'] > 0, '../modules/holidays/', 'Attendance and payroll count them.'];
    if ($f['payroll_on']) $t[] = ['Monthly CTC for everyone on payroll', $f['employees'] > 0 && $f['ctc'] >= $f['employees'], '../modules/payroll/', 'Payroll cannot be checked while anyone has no CTC.'];
    if ($f['finance_on']) $t[] = ['Finance: bank accounts and voucher approval rule', $f['fin_banks'] > 0 && $f['fin_rule'] > 0, '../modules/finance/index.php?v=setup', 'Until the rule is set every voucher waits for the setup roles.'];
    if ($t) $S['Rules'] = $t;
    $S['Email and jobs'] = [
        ['Email service set in config.php', $f['mail'], 'guide.php#mail', 'Sign-in codes, letters and notices go by email (docs/DEPLOY.md).'],
        ['Scheduled jobs running', $f['mail_job'], 'guide.php#cron', 'Queued email, reminders and alerts are sent by the cron jobs (docs/SETUP.md).'],
    ];
    $S['Security and legal'] = [
        ['Served over HTTPS', $f['https'], '', 'Passwords and records must never travel in the clear.'],
        ['Not a test machine (dev off) and not a staging copy', !$f['dev'] && !$f['stage'], '', 'A staging copy sends nothing; dev allows plain http.'],
        ['Sealing key in config.php, with a backup kept safe', $f['seal_key'], '', 'Losing it makes sealed ID and bank details unreadable.'],
        ['Privacy notice and terms saved', $f['legal'] > 0, 'legal.php', 'Until saved, a neutral starting text is shown.'],
        ['Audit log recording', $f['audit_ok'], 'audit.php', 'Every sign-in and change is kept.'],
    ];
    return $S;
}

/** [done, total] over the steps that can be told here (null steps left out). Pure. */
function gl_score(array $S): array {
    $d = 0; $t = 0;
    foreach ($S as $rows) foreach ($rows as $r) { if ($r[1] === null) continue; $t++; if ($r[1]) $d++; }
    return [$d, $t];
}
