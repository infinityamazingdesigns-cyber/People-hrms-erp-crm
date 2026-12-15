<?php
// Web front end: Employee master list (lib/employees.php → emp_list(), the classic page's own rule).
//  GET ?q=&b=&d=&s=roll|notice|left|all|off -> {rows, counts, branches, departments, canEdit}
// Behind module_require('employees', true); basic data class columns only; branch scope as the classic list.
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
require_once WN_ROOT . '/lib/api.php';
require_once WN_ROOT . '/lib/employees.php';
api_start('GET');
$u = module_require('employees', true);
session_write_close();
$db = pdo();
$today = date('Y-m-d');
$fmt = org('date_format') ?: 'd M Y';
$canEdit = emp_can_edit($u);
$brs = branches(false);
$brName = array_column($brs, 'name', 'id');
[$rows, $counts] = emp_list($db->query('SELECT * FROM employee ORDER BY name')->fetchAll(), $u, $today, $_GET, $canEdit);
$depts = array_values(array_unique(array_filter(array_column($db->query('SELECT department FROM employee')->fetchAll(), 'department'))));
sort($depts);
api_out([
    'rows'        => array_map(fn($e) => emp_list_row($e, $brName, $today, $fmt), $rows),
    'counts'      => $counts,
    'branches'    => array_values(array_map(fn($b) => ['id' => (int)$b['id'], 'name' => (string)$b['name']],
                        array_filter($brs, fn($b) => emp_in_scope($u, ['branch_id' => $b['id']])))),
    'departments' => $depts,
    'canEdit'     => $canEdit,
]);
