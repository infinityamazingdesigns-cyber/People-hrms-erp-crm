<?php
/**
 * Backup & restore (lib/backup.php). Super Admin: download an encrypted backup of everything. Owner only: restore —
 * checked and loaded into copies first, then replace in one step, with Undo.
 */
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';
require_once WN_ROOT . '/lib/backup.php';
$u = module_require('modules');
if (!is_superadmin($u)) { http_response_code(403); ui_head('Backup & restore', $u); echo '<div class="card">Only a Super Admin makes backups.</div>'; ui_foot(); exit; }
$db = pdo(); $owner = is_owner($u);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $a = (string)($_POST['a'] ?? '');
    try {
        if (in_array($a, ['make', 'stage', 'replace', 'undo', 'showkey'], true) && !bk_reauth($db, $u, (string)($_POST['password'] ?? '')))
            throw new RuntimeException('Your password was not right (5 tries per 15 minutes).');
        if ($a === 'make') {
            $p = (string)($_POST['pass'] ?? '');
            if ($p !== (string)($_POST['pass2'] ?? '')) throw new RuntimeException('The two passphrases are not the same.');
            [$path, , $t, $r] = bk_make_file($db, $u, $p, !empty($_POST['with_key']));
            $name = preg_replace('/[^a-z0-9]+/', '-', strtolower((string)org('name'))) . '-backup-' . date('Ymd-Hi') . '.wnbk';
            header('Content-Type: application/octet-stream'); header('Content-Disposition: attachment; filename="' . $name . '"');
            header('Content-Length: ' . filesize($path)); header('Cache-Control: no-store');
            readfile($path); @unlink($path); exit;
        }
        if ($a === 'stage') {
            if (!$owner) throw new RuntimeException('Only the owner restores a backup.');
            $f = $_FILES['file'] ?? null;
            if (!$f || !is_uploaded_file((string)$f['tmp_name'])) throw new RuntimeException('Choose the backup file (it may be larger than this server accepts: ' . ini_get('upload_max_filesize') . ').');
            try { $rep = bk_stage($db, $u, (string)$f['tmp_name'], (string)($_POST['pass'] ?? '')); } finally { @unlink((string)$f['tmp_name']); }
            flash('Checked and loaded into copies: ' . count($rep['tables']) . ' tables, ' . number_format($rep['rows']) . ' rows. Nothing live has changed yet.', 'ok');
        }
        if ($a === 'replace') {
            if (trim((string)($_POST['confirm'] ?? '')) !== 'RESTORE') throw new RuntimeException('Type RESTORE to replace the live data.');
            bk_replace($db, $u);
            $_SESSION = []; session_destroy();
            header('Location: ' . wn_base() . 'login.php?restored=1'); exit;
        }
        if ($a === 'undo') { bk_undo($db, $u); $_SESSION = []; session_destroy(); header('Location: ' . wn_base() . 'login.php?restored=1'); exit; }
        if ($a === 'cancel') { bk_cancel($db, $u); flash('The copies were removed. Nothing live changed.', 'ok'); }
        if ($a === 'showkey') {
            $k = $_SESSION['bk_key'] ?? null;
            if (!$owner || !$k || time() - $k['at'] > 3600) throw new RuntimeException('No sealing key to show — check the backup file again.');
            $_SESSION['bk_key_show'] = unseal((string)$k['box']); audit((int)$u['id'], 'restore_key_shown', $k['fp']);
        }
    } catch (Throwable $e) { flash($e->getMessage(), 'err'); }
    redirect('backup.php');
}

$st = bk_state($db); $rep = $st ? json_decode((string)$st['report'], true) : null;
$showKey = $_SESSION['bk_key_show'] ?? null; unset($_SESSION['bk_key_show']);
$pw = '<label>Your password<input type="password" name="password" required autocomplete="current-password"></label>';
ui_head('Backup & restore', $u, 'modules');
?>
<style>.bk-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(360px,1fr));gap:12px}.bk-grid .card{margin:0}.bk-grid form label{display:block;margin:8px 0}
.bk-grid input[type=password],.bk-grid input[type=text]{width:100%}.bk-warn{background:#FFF6E0;border:1px solid #F0D48A;padding:10px 12px;border-radius:8px}.bk-key{font-family:ui-monospace,monospace;word-break:break-all;background:#F3F4F7;padding:8px;border-radius:6px}</style>
<p><a href="modules.php">← Modules</a></p>
<?php if (!bk_available()): ?><section class="card"><p><b>This server's PHP has no libsodium</b>, so backups cannot be encrypted here. Ask the host to enable the sodium extension, or use <code>deploy/backup.sh</code> on the server.</p></section>
<?php else: ?>
<div class="bk-grid">
<section class="card"><h2>Make a backup</h2>
<p>Everything — records, settings and stored files — in one file, encrypted with a passphrase you choose. Keep the file somewhere off this server. <b>Without the passphrase nobody can open it, including you</b>; it is never stored.</p>
<form method="post"><?= csrf_field() ?><input type="hidden" name="a" value="make">
<label>Passphrase (at least <?= BK_PASS_MIN ?> characters)<input type="password" name="pass" required minlength="<?= BK_PASS_MIN ?>" autocomplete="new-password"></label>
<label>Passphrase again<input type="password" name="pass2" required minlength="<?= BK_PASS_MIN ?>" autocomplete="new-password"></label>
<label><input type="checkbox" name="with_key" value="1" checked> Include the sealing key (needed to read ID and bank details on another server)</label>
<?= $pw ?><button class="btn">Download the backup</button></form></section>

<section class="card"><h2>Restore a backup</h2>
<?php if (!$owner): ?><p>Only the owner (the person who installed the site) restores a backup.</p>
<?php elseif ($st && $st['stage'] === 'staged' && $rep): ?>
<p class="bk-warn">Backup made <b><?= h(date('j M Y H:i', strtotime((string)$rep['made']))) ?></b><?= $rep['by'] ? ' by ' . h($rep['by']) : '' ?> is checked and loaded into copies:
<b><?= count($rep['tables']) ?></b> tables, <b><?= number_format((int)$rep['rows']) ?></b> rows. The live data has not changed.</p>
<ul>
<?php if ($rep['skip']): ?><li>Left out (not in this version): <?= h(implode(', ', $rep['skip'])) ?></li><?php endif; ?>
<?php if ($rep['keep']): ?><li>Kept as they are (not in the backup): <?= h(implode(', ', array_slice($rep['keep'], 0, 12))) ?><?= count($rep['keep']) > 12 ? ' …' : '' ?></li><?php endif; ?>
<?php foreach ($rep['drop_cols'] as $t => $c): ?><li><?= h($t) ?>: columns no longer used, left out — <?= h(implode(', ', $c)) ?></li><?php endforeach; ?>
<?php if (!$rep['key_same']): ?><li><b>The backup's ID and bank details were sealed with a different key from this site's.</b>
<?= $rep['has_key'] ? 'The key is in the file: show it below and put it in config.php as seal_key before people use the site.' : 'The file does not carry the key; without the old seal_key those details cannot be read.' ?></li><?php endif; ?>
</ul>
<p>Replacing signs everybody out; sign in with a login from the backup. The data from before is kept so you can <b>Undo</b>.</p>
<form method="post"><?= csrf_field() ?><input type="hidden" name="a" value="replace">
<label>Type RESTORE<input type="text" name="confirm" required autocomplete="off"></label><?= $pw ?><button class="btn">Replace the live data now</button></form>
<form method="post" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="a" value="cancel"><button class="btn ghost sm">Cancel — remove the copies</button></form>
<?php if (!$rep['key_same'] && $rep['has_key']): ?>
<form method="post" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="a" value="showkey"><?= $pw ?><button class="btn ghost sm">Show the sealing key from this backup</button></form>
<?php if ($showKey): ?><p>Put this line in config.php, then delete this page from your screen: <span class="bk-key">'seal_key' => '<?= h($showKey) ?>',</span></p><?php endif; ?>
<?php endif; ?>
<?php else: ?>
<p>The file is checked and loaded into copies first — the live data is not touched until you press Replace, and the data from before is kept for Undo.
Largest file this server accepts: <b><?= h((string)ini_get('upload_max_filesize')) ?></b>.</p>
<form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="a" value="stage">
<label>Backup file (.wnbk)<input type="file" name="file" accept=".wnbk" required></label>
<label>The backup's passphrase<input type="password" name="pass" required autocomplete="off"></label><?= $pw ?>
<button class="btn">Check the file</button></form>
<?php if ($st && $st['stage'] === 'restored'): ?>
<form method="post" style="margin-top:14px"><?= csrf_field() ?><input type="hidden" name="a" value="undo">
<p>The last restore (<?= h((string)$st['made_at']) ?>) can be undone — this puts back the data from before it, and signs everybody out.</p><?= $pw ?><button class="btn ghost">Undo the last restore</button></form>
<?php endif; endif; ?>
</section></div>
<?php endif; ?>
<section class="card"><h2>History</h2><?php $log = bk_log($db); if (!$log): ?><p>No backups yet.</p><?php else: ?>
<table class="tbl"><thead><tr><th>When</th><th>What</th><th>By</th><th>Tables</th><th>Rows</th><th>Size</th><th>Note</th></tr></thead><tbody>
<?php foreach ($log as $l): ?><tr><td><?= h($l['at']) ?></td><td><?= h(['backup' => 'Backup', 'stage' => 'Checked a file', 'restore' => 'Restored', 'undo' => 'Undo', 'failed' => 'Check stopped'][$l['kind']] ?? $l['kind']) ?></td>
<td><?= h((string)$l['by_name']) ?></td><td><?= (int)$l['tables_n'] ?: '' ?></td><td><?= (int)$l['rows_n'] ? number_format((int)$l['rows_n']) : '' ?></td><td><?= (int)$l['size_bytes'] ? number_format((int)$l['size_bytes'] / 1048576, 1) . ' MB' : '' ?></td><td><?= h($l['note']) ?></td></tr><?php endforeach; ?>
</tbody></table><?php endif; ?></section>
<?php ui_foot();
