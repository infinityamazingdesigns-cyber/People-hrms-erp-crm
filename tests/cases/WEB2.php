<?php
/* Web front end step 2: API pattern (lib/api.php) and Employee master list (emp_list, api/v1/employees.php) */
require_once WN_ROOT . '/lib/api.php';
require_once WN_ROOT . '/lib/employees.php';
t('WEB10 API method list', api_method_ok('get', 'GET') && api_method_ok('POST', 'GET, POST') && !api_method_ok('DELETE', 'GET,POST') && !api_method_ok('', 'GET'));
$today = '2026-12-01';
$P = [
    ['id' => 1, 'code' => 'T1', 'name' => 'TEST – Asha', 'designation' => 'Engineer', 'department' => 'Ops', 'branch_id' => 1, 'active' => 1, 'doj' => '2024-01-02'],
    ['id' => 2, 'code' => 'T2', 'name' => 'TEST – Ben', 'designation' => 'Clerk', 'department' => 'Accounts', 'branch_id' => 2, 'active' => 1, 'resign_date' => '2026-11-20', 'last_day' => '2026-12-20'],
    ['id' => 3, 'code' => 'T3', 'name' => 'TEST – Cy', 'designation' => 'Driver', 'department' => 'Ops', 'branch_id' => 1, 'active' => 1, 'last_day' => '2026-10-01'],
    ['id' => 4, 'code' => 'T4', 'name' => 'TEST – Dee', 'designation' => 'Engineer', 'department' => 'Ops', 'branch_id' => 1, 'active' => 0],
];
$hr = ['id' => 9, 'roles' => ['HRMANAGER'], 'branches' => []];
[$r, $c] = emp_list($P, $hr, $today, [], true);
t('WEB11 default list = on the roll (active + notice); counts cover everyone', array_column($r, 'id') === [1, 2] && $c === ['active' => 1, 'notice' => 1, 'left' => 1, 'off' => 1]);
t('WEB12 filters: status, branch, department, text', array_column(emp_list($P, $hr, $today, ['s' => 'left'], true)[0], 'id') === [3]
    && array_column(emp_list($P, $hr, $today, ['s' => 'all', 'b' => 1], true)[0], 'id') === [1, 3]
    && array_column(emp_list($P, $hr, $today, ['d' => 'accounts'], true)[0], 'id') === [2]
    && array_column(emp_list($P, $hr, $today, ['q' => 'engineer', 's' => 'all'], true)[0], 'id') === [1]);
$view = ['id' => 8, 'roles' => ['MANAGER'], 'branches' => [2]];
[$r2, $c2] = emp_list($P, $view, $today, ['s' => 'off'], false);
t('WEB13 branch scope holds; switched-off people only for editors', array_column($r2, 'id') === [2] && !isset($c2['off'])
    && array_column(emp_list($P, $hr, $today, ['s' => 'off'], true)[0], 'id') === [4]);
$row = emp_list_row($P[1] + ['work_email' => 'b@example.com', 'dob' => '1990-01-01', 'work_phone' => '0'], [2 => 'TEST – Branch B'], $today, 'd M Y');
t('WEB14 list row carries basic columns only (no contact or personal fields)', array_keys($row) === ['id', 'code', 'name', 'designation', 'department', 'branch', 'doj', 'status', 'status_label']
    && $row['branch'] === 'TEST – Branch B' && $row['status'] === 'notice');
$api = file_get_contents(WN_ROOT . '/api/v1/employees.php');
t('WEB15 employees API: GET only, behind the module gate, uses the shared list rule', str_contains($api, "api_start('GET')") && str_contains($api, "module_require('employees', true)")
    && str_contains($api, 'emp_list(') && str_contains($api, 'emp_list_row(') && !str_contains($api, 'SELECT *  FROM employee WHERE'));
$cls = file_get_contents(WN_ROOT . '/modules/employees/index.php');
t('WEB16 classic list uses the same rule', str_contains($cls, '= emp_list($db->query('));
t('WEB17 Employee master opens its Pro screen in the web app', (WA_PRO_PAGES['employees'] ?? '') === '/people/employees'
    && str_contains(file_get_contents(WN_ROOT . '/web/config/routes.ts'), "'/people/employees'"));
