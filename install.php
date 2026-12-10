<?php
/**
 * One-time installer: database connection, organisation (name, country, time zone, currency, year start, branches),
 * the modules switched on at launch, and the permanent owner.
 * Answers "Not found" once config.php exists — that is the guard. Never make this file delete itself
 * (hosting malware scanners remove self-deleting PHP files).
 */
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';
require_once __DIR__ . '/lib/install_plan.php';

if (wn_installed()) { http_response_code(404); exit('Not found'); }

$err = null;
$v = fn(string $k, string $d = '') => trim((string)($_POST[$k] ?? $d));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower($v('owner_email'));
    $pass = (string)($_POST['owner_pass'] ?? '');
    if ($v('org_name') === '' || $v('owner_name') === '') $err = 'Fill in the organisation and owner names.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'The owner email is not valid.';
    elseif ($p = pw_problem($pass)) $err = 'Owner password: ' . $p;
    elseif ($pass !== (string)($_POST['owner_pass2'] ?? '')) $err = 'The two passwords differ.';
    elseif (($bp = inst_branches_parse($v('branches')))[1]) $err = implode(' ', $bp[1]);
    else {
        $orgIn = [];
        foreach (['country', 'timezone', 'currency', 'fy_start_month'] as $k) { [$val, $e] = org_check($k, $v($k, ORG_DEFAULTS[$k])); if ($e) { $err = $e; break; } $orgIn[$k] = $val; }
        $mods = in_array($v('modules', (string)product('modules_at_install')), ['all', 'hr', 'none'], true) ? $v('modules', (string)product('modules_at_install')) : 'all';
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $err === null) {
        try {
            $cfg = ['db_host' => $v('db_host', 'localhost'), 'db_name' => $v('db_name'), 'db_user' => $v('db_user'),
                    'db_pass' => (string)($_POST['db_pass'] ?? ''), 'owner_email' => $email,
                    'seal_key' => bin2hex(random_bytes(32)), 'dev' => !empty($_POST['dev']), 'stage' => false];
            $db = new PDO('mysql:host=' . $cfg['db_host'] . ';dbname=' . $cfg['db_name'] . ';charset=utf8mb4', $cfg['db_user'], $cfg['db_pass'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
            $GLOBALS['WN_CFG'] = $cfg;
            $GLOBALS['WN_TEST_PDO'] = $db;
            migrate($db);
            if ((int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) throw new RuntimeException('This database already has logins — use a new database.');
            $db->prepare('INSERT INTO users (username, email, name, pass_hash, active, must_change, is_owner) VALUES (?,?,?,?,1,0,1)')
               ->execute([$email, $email, $v('owner_name'), pw_hash($pass)]);
            $uid = (int)$db->lastInsertId();
            $db->prepare('INSERT INTO user_role (user_id, role_code, given_by) VALUES (?,?,?)')->execute([$uid, 'SUPERADMIN', $uid]);
            $os = $db->prepare('INSERT INTO org_setting (k, v, updated_by) VALUES (?,?,?)');
            $os->execute(['name', $v('org_name'), $uid]);
            foreach ($orgIn as $k => $val) $os->execute([$k, $val, $uid]);
            $br = $db->prepare('INSERT INTO branch (code, name, state, city) VALUES (?,?,?,?)');
            foreach ($bp[0] as $row) $br->execute($row);
            $ms = $db->prepare('INSERT INTO module_state (module_key, enabled, roles, updated_by) VALUES (?,1,?,?) ON DUPLICATE KEY UPDATE enabled = 1');
            foreach (inst_modules($mods, module_catalog(), (array)product('hr_modules')) as $k) $ms->execute([$k, implode(',', (array)(module_catalog()[$k]['roles'] ?? [])), $uid]);
            $body = "<?php\n// Written by install.php. Never commit this file.\nreturn " . var_export($cfg, true) . ";\n";
            if (@file_put_contents(__DIR__ . '/config.php', $body, LOCK_EX) === false)
                throw new RuntimeException('Could not write config.php — check folder permissions.');
            @chmod(__DIR__ . '/config.php', 0600);
            audit($uid, 'owner_created', 'install · ' . count($bp[0]) . ' branches · modules ' . $mods);
            header('Location: login.php?installed=1'); exit;
        } catch (Throwable $e) { $err = $e->getMessage(); }
    }
}
ui_head('Install');
?>
<form method="post" class="card narrow" autocomplete="off">
  <h2>Set up <?= h(product('name')) ?></h2>
  <?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>
  <fieldset><legend>Database (MySQL / MariaDB, empty database)</legend>
    <label>Host <input name="db_host" value="<?= h($v('db_host', 'localhost')) ?>" required></label>
    <label>Database <input name="db_name" value="<?= h($v('db_name')) ?>" required></label>
    <label>User <input name="db_user" value="<?= h($v('db_user')) ?>" required></label>
    <label>Password <input name="db_pass" type="password"></label>
  </fieldset>
  <fieldset><legend>Organisation</legend>
    <label>Display name <input name="org_name" value="<?= h($v('org_name')) ?>" required maxlength="80"></label>
    <?php foreach (['country', 'currency', 'fy_start_month'] as $k): ?><label><?= h(ORG_FIELDS[$k]['label']) ?> <select name="<?= $k ?>"><?php foreach (ORG_FIELDS[$k]['choices'] as $c => $l): ?><option value="<?= h($c) ?>"<?= $v($k, ORG_DEFAULTS[$k]) === (string)$c ? ' selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?></select></label><?php endforeach; ?>
    <label>Time zone <input name="timezone" value="<?= h($v('timezone', ORG_DEFAULTS['timezone'])) ?>" list="tzs" required></label>
    <datalist id="tzs"><?php foreach (timezone_identifiers_list() as $z): ?><option value="<?= h($z) ?>"><?php endforeach; ?></datalist>
    <label>Branches — one per line: Name | State / region | City <textarea name="branches" rows="4" placeholder="Head office | State | City"><?= h($v('branches')) ?></textarea></label>
  </fieldset>
  <fieldset><legend>Modules at launch</legend>
    <?php foreach (['all' => 'Every module (switch off what you do not need later)', 'hr' => 'HR and payroll only', 'none' => 'Only administration — choose later'] as $c => $l): ?>
    <label class="tick"><input type="radio" name="modules" value="<?= $c ?>"<?= $v('modules', (string)product('modules_at_install')) === $c ? ' checked' : '' ?>> <?= h($l) ?></label><?php endforeach; ?>
  </fieldset>
  <fieldset><legend>Owner — permanent Super Admin</legend>
    <label>Full name <input name="owner_name" value="<?= h($v('owner_name')) ?>" required></label>
    <label>Email (sign-in) <input name="owner_email" type="email" value="<?= h($v('owner_email')) ?>" required></label>
    <label>Password <input name="owner_pass" type="password" required minlength="10"></label>
    <label>Password again <input name="owner_pass2" type="password" required minlength="10"></label>
  </fieldset>
  <label class="tick"><input type="checkbox" name="dev" value="1"> Local test machine over plain http</label>
  <button class="btn">Install</button>
</form>
<?php ui_foot();
