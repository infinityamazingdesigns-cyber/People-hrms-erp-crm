<?php
/* Backup & restore (lib/backup.php, admin/backup.php). Encryption round trips on memory streams; no database. */
require_once WN_ROOT . '/lib/backup.php';
$mk = function (string $pass, array $recs): string {
    $o = fopen('php://memory', 'w+b'); $w = new BkWriter($o, $pass, ['product' => 'TEST', 'key_fp' => 'abc']);
    foreach ($recs as $r) $w->rec($r); $w->close(); rewind($o); return (string)stream_get_contents($o);
};
$rd = function (string $file, string $pass): array { $i = fopen('php://memory', 'w+b'); fwrite($i, $file); rewind($i); return iterator_to_array(bk_records($i, $pass), false); };
$bin = random_bytes(300) . "\xff\xfe";
$big = []; for ($i = 0; $i < 3000; $i++) $big[] = ['r' => [(string)$i, 'TEST – row ' . $i, str_repeat('x', 40)]];
$recs = array_merge([['t' => 'meta', 'migrations' => ['0001_core.sql']], ['t' => 'table', 'name' => 'thing', 'cols' => ['id', 'name', 'pic']],
    ['r' => ['1', 'TEST – Asha', bk_enc_val($bin)]], ['r' => ['2', null, 'ಕನ್ನಡ ✓']]], $big, [['t' => 'end', 'counts' => ['thing' => 3002]]]);
$f = $mk('correct horse battery', $recs); $back = $rd($f, 'correct horse battery');
t('BK01 round trip: every record back, pictures (not text) kept byte for byte, other scripts kept, many chunks', bk_available() && count($back) === count($recs)
    && bk_dec_val($back[2]['r'][2]) === $bin && $back[3]['r'][2] === 'ಕನ್ನಡ ✓' && $back[3]['r'][1] === null && end($back)['t'] === 'end' && strlen($f) > 2 * BK_CHUNK
    && !str_contains($f, 'TEST – Asha') && !str_contains($f, 'row 2999'));
$err = function (callable $fn): string { try { $fn(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };
$bad = $f; $bad[intdiv(strlen($f), 2)] = chr(ord($bad[intdiv(strlen($f), 2)]) ^ 1);
t('BK02 a wrong passphrase, one changed byte, a cut file and extra bytes are all refused', str_contains($err(fn() => $rd($f, 'wrong horse battery')), 'Wrong passphrase')
    && str_contains($err(fn() => $rd($bad, 'correct horse battery')), 'changed') && str_contains($err(fn() => $rd(substr($f, 0, -100), 'correct horse battery')), 'cut short')
    && str_contains($err(fn() => $rd($f . 'x', 'correct horse battery')), 'extra') && str_contains($err(fn() => $rd('hello', 'x')), 'not a backup'));
t('BK03 passphrase rules and the key fingerprint', bk_pass_problem('short') !== '' && bk_pass_problem('aaaaaaaaaaaaaaaa') !== '' && bk_pass_problem('three green pianos') === ''
    && bk_key_fp('') === '' && strlen(bk_key_fp('k')) === 16 && bk_key_fp('k') !== bk_key_fp('j'));
$cmp = bk_compare(['0001.sql', '0002.sql'], ['0001.sql', '0002.sql', '0003.sql'], ['users' => ['id', 'name', 'gone'], 'old_mod' => ['id'], 'schema_migrations' => ['name']],
    ['users' => ['id', 'name'], 'newer' => ['id'], 'backup_log' => ['id'], 'schema_migrations' => ['name']]);
t('BK04 compare: older backup is fine; unknown tables skipped, old columns dropped, new tables kept, the version table never restored; a newer backup is flagged',
    $cmp['newer'] === [] && $cmp['tables'] === ['users'] && $cmp['skip'] === ['old_mod'] && $cmp['drop_cols'] === ['users' => ['gone']] && $cmp['keep'] === ['newer']
    && bk_compare(['0009.sql'], ['0001.sql'], [], [])['newer'] === ['0009.sql']);
t('BK05 replace and undo are each one RENAME (all tables at once); undo swaps both ways', bk_replace_sql(['users', 'task']) === 'RENAME TABLE `users` TO `old_users`, `rst_users` TO `users`, `task` TO `old_task`, `rst_task` TO `task`'
    && bk_swap_sql(['users']) === 'RENAME TABLE `users` TO `bkx_users`, `old_users` TO `users`, `bkx_users` TO `old_users`');
$lib = (string)file_get_contents(WN_ROOT . '/lib/backup.php'); $pg = (string)file_get_contents(WN_ROOT . '/admin/backup.php');
t('BK06 restore: owner only, checked and loaded into copies before anything live changes, counts must match, an owner login must be in it, rows go in by column name (no SQL from the file)',
    substr_count($lib, "if (!is_owner(\$u)) throw") >= 3 && str_contains($lib, 'CREATE TABLE `rst_$t` LIKE `$t`') && str_contains($lib, 'rows loaded, the backup says')
    && str_contains($lib, "is_owner = 1')->fetchColumn()") && str_contains($lib, '$ins->execute($vals)') && !preg_match('/->exec\(\s*\$r\[/', $lib)
    && str_contains($lib, "'newer'") && str_contains($lib, "foreach (\$rep['tables'] as \$t) \$db->exec(\"DROP TABLE IF EXISTS `rst_\$t`\")"));
t('BK07 page: Super Admin to back up, owner to restore; password again for every step; RESTORE typed; everyone signed out after; the passphrase and file contents never kept or logged',
    str_contains($pg, "if (!is_superadmin(\$u))") && str_contains($pg, "!bk_reauth(\$db, \$u,") && str_contains($pg, "!== 'RESTORE'") && substr_count($pg, 'session_destroy()') === 2
    && str_contains($pg, '@unlink($path)') && str_contains($pg, "@unlink((string)\$f['tmp_name'])") && !preg_match("/audit\([^;]*pass/", $lib . $pg) && !str_contains($lib, "kv_set(\$db, 'bk_pass"));
$h = bk_head((function ($s) { $i = fopen('php://memory', 'w+b'); fwrite($i, $s); rewind($i); return $i; })($f));
t('BK09 the plain head holds no names or data, only what opens the file', array_keys($h) == ['product', 'key_fp', 'salt', 'ops', 'mem', 'hdr'] && str_contains($lib, "'t' => 'meta', 'made' => date('c'), 'by' => \$by"));
t('BK08 the sealing key: only in the file when ticked, fingerprint in the head, shown to the owner only when the site\'s key differs, sealed in the session meanwhile',
    str_contains($lib, "if (\$withKey && \$key !== '') \$w->rec(['t' => 'key'") && str_contains($lib, "'key_fp' => bk_key_fp(\$key)") && str_contains($lib, "'box' => seal(\$key)")
    && str_contains($pg, "!\$owner || !\$k || time() - \$k['at'] > 3600"));
