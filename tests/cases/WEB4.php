<?php
/* Web front end: Employee record screen (api/v1/employee.php, emp_record_fields, emp_history_row) */
require_once WN_ROOT . '/lib/employees.php';
$e = ['id' => '7', 'code' => 'T7', 'name' => 'TEST – Seven', 'branch_id' => '2', 'dob' => '1990-01-01', 'gender' => 'Female', 'work_email' => 'seven@example.com',
      'salary' => 'x', 'pan' => 'x', 'manager_code' => null, 'off_reason' => 'x'];
$all = emp_record_fields($e, true); $basic = emp_record_fields($e, false);
t('WEB23 record fields: catalog fields only; personal only with that right', $all['dob'] === '1990-01-01' && $all['gender'] === 'Female' && !isset($basic['dob']) && !isset($basic['gender'])
    && $basic['work_email'] === 'seven@example.com' && !isset($all['salary']) && !isset($all['pan']) && !isset($all['off_reason']));
t('WEB24 record fields typed: id and branch as numbers, blanks as empty text', $all['id'] === 7 && $all['branch_id'] === 2 && $all['manager_code'] === '' && emp_record_fields(['branch_id' => null], false)['branch_id'] === null);
$h = emp_history_row(['at' => '2026-12-01 10:00:00', 'by_name' => 'TEST – HR', 'field' => 'dob', 'kind' => 'edit', 'old_value' => 'changed', 'new_value' => 'set', 'note' => '']);
t('WEB25 history line: field label, personal values stay changed / set', $h['field'] === 'Date of birth' && $h['from'] === 'changed' && $h['to'] === 'set'
    && emp_history_row(['at' => '', 'field' => 'active', 'kind' => 'off', 'old_value' => '1', 'new_value' => '0', 'note' => 'dup'])['field'] === 'Record on / off');
$api = file_get_contents(WN_ROOT . '/api/v1/employee.php');
t('WEB26 record API: module gate, branch scope, writes only through the classic writers', str_contains($api, "module_require('employees', true)") && str_contains($api, 'emp_in_scope($u, $e)')
    && str_contains($api, 'emp_check($f, $brs)') && str_contains($api, 'emp_save($db, $u') && str_contains($api, 'emp_recode($db, $u') && str_contains($api, 'emp_switch($db, $u')
    && !preg_match('/\b(UPDATE|INSERT INTO|DELETE FROM)\s+employee\b/i', $api));
t('WEB27 record API: POST needs CSRF and edit rights; code never changes on save; switched-off record not saved; new = editors only',
    str_contains($api, '$in = api_input();') && str_contains($api, "if (!\$canEdit) api_fail(") && str_contains($api, "unset(\$f['code'])")
    && str_contains($api, "if (!\$old['active']) api_fail(") && str_contains($api, "elseif (!isset(\$_GET['new']) || !\$canEdit)") && str_contains($api, 'data_allowed($u, \'personal\')'));
