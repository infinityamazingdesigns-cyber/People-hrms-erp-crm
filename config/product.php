<?php
/**
 * Product identity and install defaults. The one file a client build changes (tools/make_client.php).
 * No organisation data here: the organisation's own name, branches, people and rules are entered at install / in settings.
 */
return [
    'name' => 'WorkNest HR',          // product name in the header, footer, installer and mail fallback
    'slug' => 'worknest',             // file names of packages and calendar ids
    'modules_at_install' => 'all',    // all | hr | none — which modules the installer switches on
    'hr_modules' => ['employees', 'orgchart', 'profile', 'kyc', 'letters', 'insurance', 'certs', 'family', 'worklist', 'requests', 'recruitment', 'careers', 'candidates',
        'onboarding', 'probation', 'induction', 'training', 'attendance', 'shifts', 'holidays', 'leave', 'payroll', 'payslips',
        'fnf', 'statutory', 'claims', 'pms', 'conduct', 'assets', 'board', 'talk', 'tasks', 'helpdesk', 'notify', 'myday', 'mis'],
];
