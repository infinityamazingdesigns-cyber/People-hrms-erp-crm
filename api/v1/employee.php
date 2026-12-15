<?php
// Web front end: one Employee master record (lib/employees.php — the classic page's own rules and writers).
//  GET ?id=N        -> {record, status, statusLabel, active, offReason, team, history, options, canEdit, editable, seePersonal}
//  GET ?new=1       -> {options, ...} (editors only)
//  POST {a: save, id?, fields}            -> {ok, id}      emp_check() + emp_save() (scope, personal right, field log, audit)
//  POST {a: recode, id, new_code, reason} -> {ok}          emp_recode()
//  POST {a: switch, id, on, reason}       -> {ok}          emp_switch()
// Behind module_require('employees', true); branch scope as the list; personal fields only with that right.
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
require_once WN_ROOT . '/lib/api.php';
require_once WN_ROOT . '/lib/employees.php';
api_start('GET,POST');
$u = module_require('employees', true);
$db = pdo();
$today = date('Y-m-d');
$fmt = org('date_format') ?: 'd M Y';
$canEdit = emp_can_edit($u);
$seePersonal = data_allowed($u, 'personal');
$brs = branches(false);

$load = function (int $id) use ($db, $u): ?array {
    $s = $db->prepare('SELECT * FROM employee WHERE id = ?'); $s->execute([$id]);
    $e = $s->fetch();
    return $e && emp_in_scope($u, $e) ? $e : null;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $in = api_input();
    session_write_close();
    if (!$canEdit) api_fail('You can view the employee master but not change it.', 403);
    $a = (string)($in['a'] ?? ''); $id = (int)($in['id'] ?? 0);
    if ($a === 'save') {
        $f = array_intersect_key(is_array($in['fields'] ?? null) ? $in['fields'] : [], EMP_FIELDS);
        $f = array_map(fn($v) => is_scalar($v) || $v === null ? (string)$v : '', $f);
        if ($id) {
            $old = $load($id);
            if (!$old) api_fail('Record not found.', 404);
            if (!$old['active']) api_fail('This record is switched off. Switch it back on first.');
            unset($f['code']); $f['_doj'] = (string)$old['doj'];
        }
        [$clean, $err] = emp_check($f, $brs);
        if ($err) api_fail(implode(' ', $err), 422);
        [$nid, $e] = emp_save($db, $u, $id ?: null, $clean);
        if ($e) api_fail($e, 422);
        api_out(['ok' => true, 'id' => $nid]);
    }
    if ($a === 'recode') { $e = emp_recode($db, $u, $id, trim((string)($in['new_code'] ?? '')), (string)($in['reason'] ?? '')); if ($e) api_fail($e, 422); api_out(['ok' => true]); }
    if ($a === 'switch') { $e = emp_switch($db, $u, $id, !empty($in['on']), (string)($in['reason'] ?? '')); if ($e) api_fail($e, 422); api_out(['ok' => true]); }
    api_fail('Bad request');
}

session_write_close();
$id = (int)($_GET['id'] ?? 0);
$e = null;
if ($id) { $e = $load($id); if (!$e) api_fail('Record not found.', 404); }
elseif (!isset($_GET['new']) || !$canEdit) api_fail('Record not found.', 404);

$self = (string)($e['code'] ?? '');
$options = [
    'branches'     => array_values(array_map(fn($b) => ['id' => (int)$b['id'], 'name' => (string)$b['name']], array_filter($brs, fn($b) => emp_in_scope($u, ['branch_id' => $b['id']])))),
    'managers'     => array_values(array_map(fn($p) => ['code' => (string)$p['code'], 'name' => (string)$p['name']], array_filter(emp_on_roll($db, $u, $today), fn($p) => $p['code'] !== $self))),
    'departments'  => array_column($db->query('SELECT name FROM department WHERE active = 1 ORDER BY name')->fetchAll(), 'name'),
    'designations' => array_column($db->query('SELECT name FROM designation WHERE active = 1 ORDER BY name')->fetchAll(), 'name'),
    'genders'      => EMP_GENDERS,
    'exitTypes'    => EMP_EXIT_TYPES,
];
$out = ['options' => $options, 'canEdit' => $canEdit, 'seePersonal' => $seePersonal, 'editable' => $canEdit && (!$e || (bool)$e['active'])];
if ($e) {
    $team = $db->prepare('SELECT id, code, name, designation, branch_id FROM employee WHERE manager_code = ? AND active = 1 ORDER BY name');
    $team->execute([$e['code']]);
    $hist = $db->prepare('SELECT l.*, us.name AS by_name FROM employee_log l LEFT JOIN users us ON us.id = l.by_id WHERE emp_id = ? ORDER BY l.id DESC LIMIT 200');
    $hist->execute([$id]);
    $out += [
        'record'      => emp_record_fields($e, $seePersonal),
        'status'      => $e['active'] ? emp_status($e, $today) : 'off',
        'statusLabel' => emp_status_label($e, $today, $fmt),
        'active'      => (bool)$e['active'],
        'offReason'   => $e['active'] ? '' : (string)($e['off_reason'] ?? ''),
        'team'        => array_values(array_map(fn($t) => ['id' => emp_in_scope($u, $t) ? (int)$t['id'] : 0, 'code' => (string)$t['code'], 'name' => (string)$t['name'], 'designation' => (string)$t['designation']], $team->fetchAll())),
        'history'     => array_map('emp_history_row', $hist->fetchAll()),
    ];
}
api_out($out);
