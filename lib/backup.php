<?php
/**
 * Backup & restore inside the product. A backup is the whole database (files live in the database too) as one file,
 * encrypted with a passphrase the Super Admin types (libsodium: Argon2id key, XChaCha20-Poly1305 secretstream in 64 KB
 * chunks — a changed or cut file is refused). The passphrase is never stored. Optionally the file also carries the
 * sealing key, without which sealed ID and bank details cannot be read on another server.
 *
 * Restore (owner only): the file is checked, then loaded into copies (rst_<table>) while the live data stays untouched;
 * only then "Replace now" swaps every table at once (one RENAME), keeping the replaced data as old_<table> for Undo.
 * schema_migrations, backup_log and restore_state are never replaced. A backup from a newer version is refused.
 * Rows go back through prepared statements by column name — no SQL from the file is ever run.
 */
declare(strict_types=1);

const BK_MAGIC = "WNBK1\n";
const BK_CHUNK = 65536;
const BK_KEEP = ['schema_migrations', 'backup_log', 'restore_state'];   // never in a backup's restore, never swapped
const BK_PASS_MIN = 12;
const BK_BATCH = 400;

function bk_available(): bool { return function_exists('sodium_crypto_secretstream_xchacha20poly1305_init_push') && function_exists('sodium_crypto_pwhash'); }

/** A passphrase good enough for a backup. '' = fine. Pure. */
function bk_pass_problem(string $p): string {
    if (mb_strlen($p) < BK_PASS_MIN) return 'Use a passphrase of at least ' . BK_PASS_MIN . ' characters (a few words is easiest).';
    if (count(array_unique(mb_str_split($p))) < 6) return 'That passphrase repeats itself too much.';
    return '';
}
/** Fingerprint of a sealing key (safe to show / store). Pure. */
function bk_key_fp(string $k): string { return $k === '' ? '' : substr(hash('sha256', 'wn-seal:' . $k), 0, 16); }

/** A value as it goes into the file: text as is, anything that is not UTF-8 (pictures, files) as base64. Pure. */
function bk_enc_val($v) { return is_string($v) && !mb_check_encoding($v, 'UTF-8') ? ['b' => base64_encode($v)] : $v; }
function bk_dec_val($v) { return is_array($v) && isset($v['b']) ? (string)base64_decode((string)$v['b'], true) : $v; }

/** Tables that belong in a backup (base tables; not restore copies). */
function bk_tables(PDO $db): array {
    $o = [];
    foreach ($db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM) as $r) {
        $t = (string)$r[0];
        if (preg_match('/^(rst|old|bkx)_/', $t) || in_array($t, ['backup_log', 'restore_state'], true)) continue;
        $o[] = $t;
    }
    sort($o); return $o;
}
function bk_cols(PDO $db, string $t): array { return array_column($db->query('SHOW COLUMNS FROM `' . str_replace('`', '', $t) . '`')->fetchAll(), 'Field'); }
function bk_migrations(PDO $db): array { try { return array_column($db->query('SELECT name FROM schema_migrations ORDER BY name')->fetchAll(), 'name'); } catch (Throwable $e) { return []; } }

/** A second connection that streams rows (no buffering), so big tables never sit in memory. */
function bk_stream_pdo(): PDO {
    if (isset($GLOBALS['WN_TEST_PDO'])) return $GLOBALS['WN_TEST_PDO'];
    $p = new PDO('mysql:host=' . cfg('db_host', 'localhost') . ';dbname=' . cfg('db_name') . ';charset=utf8mb4', (string)cfg('db_user'), (string)cfg('db_pass'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_NUM, PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false]);
    $p->exec("SET time_zone = '" . wn_tz_offset(date_default_timezone_get()) . "'");
    return $p;
}

/* ---------------- writer / reader (pure over streams) ---------------- */

final class BkWriter {
    private $st; private string $buf = ''; private $out; public int $bytes = 0;
    /** @param resource $out */
    public function __construct($out, string $pass, array $head) {
        $salt = random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES);
        $ops = SODIUM_CRYPTO_PWHASH_OPSLIMIT_INTERACTIVE; $mem = SODIUM_CRYPTO_PWHASH_MEMLIMIT_INTERACTIVE;
        $key = sodium_crypto_pwhash(SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES, $pass, $salt, $ops, $mem, SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
        [$this->st, $hdr] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
        sodium_memzero($key);
        $this->out = $out;
        $line = json_encode($head + ['salt' => base64_encode($salt), 'ops' => $ops, 'mem' => $mem, 'hdr' => base64_encode($hdr)], JSON_UNESCAPED_SLASHES);
        $this->w(BK_MAGIC . $line . "\n");
    }
    private function w(string $s): void { fwrite($this->out, $s); $this->bytes += strlen($s); }
    private function push(string $plain, int $tag): void {
        $c = sodium_crypto_secretstream_xchacha20poly1305_push($this->st, $plain, '', $tag);
        $this->w(pack('N', strlen($c)) . $c);
    }
    public function rec(array $r): void {
        $this->buf .= json_encode($r, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
        while (strlen($this->buf) >= BK_CHUNK) { $this->push(substr($this->buf, 0, BK_CHUNK), SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE); $this->buf = substr($this->buf, BK_CHUNK); }
    }
    public function close(): void { $this->push($this->buf, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL); $this->buf = ''; }
}

/** The file's plain head (no secrets): product, when, migrations, key fingerprint. Throws when it is not a backup. */
function bk_head($in): array {
    if (fread($in, strlen(BK_MAGIC)) !== BK_MAGIC) throw new RuntimeException('This is not a backup file from this product.');
    $h = json_decode((string)fgets($in, 1 << 20), true);
    if (!is_array($h) || !isset($h['salt'], $h['hdr'], $h['ops'], $h['mem'])) throw new RuntimeException('The backup file is damaged (head).');
    return $h;
}

/**
 * Records of a backup file, decrypted and checked chunk by chunk. A wrong passphrase, a changed byte or a cut file
 * throws. The last record is only trusted after the final chunk.
 * @param resource $in
 */
function bk_records($in, string $pass): Generator {
    $h = bk_head($in);
    $key = sodium_crypto_pwhash(SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES, $pass, base64_decode($h['salt']), (int)$h['ops'], (int)$h['mem'], SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
    $st = sodium_crypto_secretstream_xchacha20poly1305_init_pull(base64_decode($h['hdr']), $key);
    sodium_memzero($key);
    $buf = ''; $final = false; $first = true;
    while (!$final) {
        $len = fread($in, 4);
        if ($len === false || strlen($len) < 4) throw new RuntimeException('The backup file is cut short — it was not fully downloaded or copied.');
        $n = unpack('N', $len)[1];
        if ($n > BK_CHUNK + 64) throw new RuntimeException('The backup file is damaged.');
        $c = $n > 0 ? (string)fread($in, $n) : '';
        if (strlen($c) !== $n) throw new RuntimeException('The backup file is cut short — it was not fully downloaded or copied.');
        $r = sodium_crypto_secretstream_xchacha20poly1305_pull($st, $c);
        if ($r === false) throw new RuntimeException($first ? 'Wrong passphrase, or the file was changed.' : 'The backup file was changed or damaged.');
        $first = false;
        [$plain, $tag] = $r; $final = $tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
        $buf .= $plain;
        while (($p = strpos($buf, "\n")) !== false) { yield json_decode(substr($buf, 0, $p), true, 512, JSON_THROW_ON_ERROR); $buf = substr($buf, $p + 1); }
    }
    if (!feof($in) && fread($in, 1) !== '') throw new RuntimeException('The backup file has extra bytes after its end.');
}

/* ---------------- backup ---------------- */

/**
 * Write the whole database to $out. Returns [tables, rows, bytes]. Records: meta, then per table {t:"table", name,
 * cols} + {r:[…]} rows, optional {t:"key"}, then {t:"end", counts}.
 */
function bk_create(PDO $db, $out, string $pass, bool $withKey, string $by = ''): array {
    if (!bk_available()) throw new RuntimeException('This server\'s PHP has no libsodium — backups cannot be encrypted here.');
    if ($e = bk_pass_problem($pass)) throw new RuntimeException($e);
    $key = (string)cfg('seal_key', '');
    // the plain head carries no names or data — only what is needed to open and check the file
    $w = new BkWriter($out, $pass, ['product' => (string)product('name'), 'v' => 1, 'key_fp' => bk_key_fp($key)]);
    $w->rec(['t' => 'meta', 'made' => date('c'), 'by' => $by, 'migrations' => bk_migrations($db), 'timezone' => date_default_timezone_get()]);
    $s = bk_stream_pdo(); $counts = []; $rows = 0;
    foreach (bk_tables($db) as $t) {
        $cols = bk_cols($db, $t);
        $w->rec(['t' => 'table', 'name' => $t, 'cols' => $cols]);
        $n = 0; $q = $s->query('SELECT * FROM `' . $t . '`');
        while (($r = $q->fetch(PDO::FETCH_NUM)) !== false) { $w->rec(['r' => array_map('bk_enc_val', $r)]); $n++; }
        $q->closeCursor(); $counts[$t] = $n; $rows += $n;
    }
    if ($withKey && $key !== '') $w->rec(['t' => 'key', 'seal_key' => $key]);
    $w->rec(['t' => 'end', 'counts' => $counts]);
    $w->close();
    return [count($counts), $rows, $w->bytes];
}

/** Make a backup into a temporary file; record it. Returns [path, sha, tables, rows, bytes]. */
function bk_make_file(PDO $db, array $u, string $pass, bool $withKey): array {
    @set_time_limit(0);
    $path = tempnam(sys_get_temp_dir(), 'wnbk'); $f = fopen($path, 'wb');
    try { [$t, $r, $b] = bk_create($db, $f, $pass, $withKey, (string)$u['name']); } catch (Throwable $e) { fclose($f); @unlink($path); throw $e; }
    fclose($f); $sha = (string)hash_file('sha256', $path);
    $db->prepare("INSERT INTO backup_log (kind, by_user, file_sha, size_bytes, tables_n, rows_n, note) VALUES ('backup',?,?,?,?,?,?)")
       ->execute([(int)$u['id'], $sha, $b, $t, $r, $withKey ? 'with the sealing key' : 'without the sealing key']);
    require_once __DIR__ . '/mail.php'; kv_set($db, 'backup_last', date('Y-m-d H:i:s'));
    audit((int)$u['id'], 'backup_made', $t . ' tables, ' . $r . ' rows' . ($withKey ? ', with key' : ''));
    return [$path, $sha, $t, $r, $b];
}

/* ---------------- check & restore ---------------- */

/**
 * Compare a backup's tables with this site's. Pure. Returns report: newer (backup made by a newer version → refuse),
 * unknown tables (skipped), columns the backup has that this site lacks (dropped), tables this site has that the
 * backup lacks (left as they are).
 */
function bk_compare(array $bkMigr, array $siteMigr, array $bkTables, array $siteTables): array {
    $newer = array_values(array_diff($bkMigr, $siteMigr));
    $rep = ['newer' => $newer, 'skip' => [], 'drop_cols' => [], 'keep' => [], 'tables' => []];
    foreach ($bkTables as $t => $cols) {
        if (in_array($t, BK_KEEP, true)) continue;
        if (!isset($siteTables[$t])) { $rep['skip'][] = $t; continue; }
        $rep['tables'][] = $t;
        if ($d = array_values(array_diff($cols, $siteTables[$t]))) $rep['drop_cols'][$t] = $d;
    }
    foreach (array_keys($siteTables) as $t) if (!isset($bkTables[$t]) && !in_array($t, BK_KEEP, true)) $rep['keep'][] = $t;
    return $rep;
}

/**
 * Read the whole file into copies (rst_<table>) — the live data is not touched. Returns the report. Any problem
 * (wrong passphrase, cut file, a row that will not go in) stops it and drops nothing live.
 */
function bk_stage(PDO $db, array $u, string $path, string $pass): array {
    if (!is_owner($u)) throw new RuntimeException('Only the owner restores a backup.');
    @set_time_limit(0);
    $site = []; foreach (bk_tables($db) as $t) $site[$t] = bk_cols($db, $t);
    $sha = (string)hash_file('sha256', $path);
    $in = fopen($path, 'rb'); $head = bk_head($in); rewind($in);
    // first pass: read and check everything (tables, migrations) before writing a single row
    $bk = []; $meta = null; $end = null; $key = null;
    foreach (bk_records($in, $pass) as $r) {
        if (($r['t'] ?? '') === 'meta') $meta = $r;
        elseif (($r['t'] ?? '') === 'table') $bk[(string)$r['name']] = (array)$r['cols'];
        elseif (($r['t'] ?? '') === 'key') $key = (string)$r['seal_key'];
        elseif (($r['t'] ?? '') === 'end') $end = $r;
    }
    fclose($in);
    if (!$meta || !$end) throw new RuntimeException('The backup file is not complete.');
    $rep = bk_compare((array)$meta['migrations'], bk_migrations($db), $bk, $site);
    if ($rep['newer']) throw new RuntimeException('This backup was made by a newer version (' . count($rep['newer']) . ' newer change(s)). Update this site first, then restore.');
    if (!in_array('users', $rep['tables'], true)) throw new RuntimeException('The backup has no logins table — it cannot be restored.');
    // second pass: load into copies
    foreach ($rep['tables'] as $t) { $db->exec("DROP TABLE IF EXISTS `rst_$t`"); $db->exec("CREATE TABLE `rst_$t` LIKE `$t`"); }
    $in = fopen($path, 'rb'); $cur = null; $keep = []; $ins = null; $batch = 0; $loaded = [];
    $db->exec('SET FOREIGN_KEY_CHECKS = 0');
    try {
        foreach (bk_records($in, $pass) as $r) {
            if (($r['t'] ?? '') === 'table') {
                if ($db->inTransaction()) $db->commit();
                $cur = in_array($r['name'], $rep['tables'], true) ? (string)$r['name'] : null; $ins = null;
                if ($cur) {
                    $cols = (array)$r['cols']; $keep = array_keys(array_intersect($cols, $site[$cur])); $use = array_values(array_intersect($cols, $site[$cur]));
                    $ins = $db->prepare('INSERT INTO `rst_' . $cur . '` (`' . implode('`,`', $use) . '`) VALUES (' . implode(',', array_fill(0, count($use), '?')) . ')');
                    $loaded[$cur] = 0; $db->beginTransaction(); $batch = 0;
                }
                continue;
            }
            if (isset($r['r']) && $ins) {
                $vals = []; foreach ($keep as $i) $vals[] = bk_dec_val($r['r'][$i] ?? null);
                $ins->execute($vals); $loaded[$cur]++;
                if (++$batch >= BK_BATCH) { $db->commit(); $db->beginTransaction(); $batch = 0; }
            }
        }
        if ($db->inTransaction()) $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        $db->exec('SET FOREIGN_KEY_CHECKS = 1'); fclose($in);
        foreach ($rep['tables'] as $t) $db->exec("DROP TABLE IF EXISTS `rst_$t`");
        $db->prepare("INSERT INTO backup_log (kind, by_user, file_sha, note) VALUES ('failed',?,?,?)")->execute([(int)$u['id'], $sha, mb_substr('Test restore stopped: ' . $e->getMessage(), 0, 400)]);
        throw new RuntimeException('Test restore stopped, nothing changed: ' . $e->getMessage());
    }
    $db->exec('SET FOREIGN_KEY_CHECKS = 1'); fclose($in);
    // every table's count must match what the backup wrote
    foreach ($loaded as $t => $n) if ((int)($end['counts'][$t] ?? -1) !== $n) throw new RuntimeException("Table $t: $n rows loaded, the backup says " . (int)($end['counts'][$t] ?? 0) . '.');
    $owners = (int)$db->query('SELECT COUNT(*) FROM `rst_users` WHERE is_owner = 1')->fetchColumn();
    $siteFp = bk_key_fp((string)cfg('seal_key', ''));
    $rep += ['made' => (string)($meta['made'] ?? ''), 'by' => (string)($meta['by'] ?? ''), 'rows' => array_sum($loaded), 'loaded' => $loaded, 'owners' => $owners,
        'key_same' => ($head['key_fp'] ?? '') === '' || $head['key_fp'] === $siteFp, 'has_key' => $key !== null, 'key_fp' => (string)($head['key_fp'] ?? '')];
    if ($owners < 1) { foreach ($rep['tables'] as $t) $db->exec("DROP TABLE IF EXISTS `rst_$t`"); throw new RuntimeException('The backup has no owner login — it cannot be restored.'); }
    $db->prepare('REPLACE INTO restore_state (id, stage, tables_json, file_sha, made_at, by_user, report) VALUES (1, \'staged\', ?, ?, NOW(), ?, ?)')
       ->execute([json_encode($rep['tables']), $sha, (int)$u['id'], json_encode($rep)]);
    $db->prepare("INSERT INTO backup_log (kind, by_user, file_sha, size_bytes, tables_n, rows_n, note) VALUES ('stage',?,?,?,?,?,?)")
       ->execute([(int)$u['id'], $sha, (int)filesize($path), count($rep['tables']), $rep['rows'], 'Backup of ' . date('j M Y H:i', strtotime($rep['made']) ?: time()) . ' loaded into copies']);
    audit((int)$u['id'], 'restore_staged', count($rep['tables']) . ' tables, ' . $rep['rows'] . ' rows');
    // the sealing key never goes to the page or the log; it is offered only when the site's key differs (see bk_staged_key)
    if ($key !== null && !$rep['key_same']) $_SESSION['bk_key'] = ['fp' => $rep['key_fp'], 'box' => seal($key), 'at' => time()];
    return $rep;
}

function bk_state(PDO $db): ?array { try { $r = $db->query('SELECT * FROM restore_state WHERE id = 1')->fetch(); } catch (Throwable $e) { return null; } return $r ?: null; }

/** One RENAME (atomic): live → old_<table>, copy → live. Pure. */
function bk_replace_sql(array $tables): string {
    return 'RENAME TABLE ' . implode(', ', array_map(fn($t) => "`$t` TO `old_$t`, `rst_$t` TO `$t`", $tables));
}
/** One RENAME (atomic) that swaps live and old_<table> both ways. Pure. */
function bk_swap_sql(array $tables): string {
    return 'RENAME TABLE ' . implode(', ', array_map(fn($t) => "`$t` TO `bkx_$t`, `old_$t` TO `$t`, `bkx_$t` TO `old_$t`", $tables));
}

/** Replace the live data with the staged copies. The owner only. */
function bk_replace(PDO $db, array $u): void {
    if (!is_owner($u)) throw new RuntimeException('Only the owner restores a backup.');
    $st = bk_state($db);
    if (!$st || $st['stage'] !== 'staged') throw new RuntimeException('Nothing is ready to restore — check a backup file first.');
    $tables = (array)json_decode((string)$st['tables_json'], true);
    foreach ($tables as $t) if (!(bool)$db->query("SHOW TABLES LIKE " . $db->quote("rst_$t"))->fetchColumn()) throw new RuntimeException("The copy of $t is missing — check the file again.");
    foreach ($tables as $t) $db->exec("DROP TABLE IF EXISTS `old_$t`");                    // the previous restore's undo copy
    $db->exec(bk_replace_sql($tables));                                                      // live → old_, copy → live, in one step
    $db->prepare("UPDATE restore_state SET stage = 'restored', made_at = NOW(), by_user = ? WHERE id = 1")->execute([(int)$u['id']]);
    $db->prepare("INSERT INTO backup_log (kind, by_user, file_sha, tables_n, note) VALUES ('restore',?,?,?,?)")->execute([(int)$u['id'], (string)$st['file_sha'], count($tables), 'Live data replaced; the data before is kept for Undo']);
    audit((int)$u['id'], 'restore_done', count($tables) . ' tables');
}

/** Put back the data from before the last restore (and keep the restored data for Redo). The owner only. */
function bk_undo(PDO $db, array $u): void {
    if (!is_owner($u)) throw new RuntimeException('Only the owner undoes a restore.');
    $st = bk_state($db);
    if (!$st || $st['stage'] !== 'restored') throw new RuntimeException('There is no restore to undo.');
    $tables = (array)json_decode((string)$st['tables_json'], true);
    foreach ($tables as $t) if (!(bool)$db->query("SHOW TABLES LIKE " . $db->quote("old_$t"))->fetchColumn()) throw new RuntimeException("The earlier copy of $t is missing — undo is not possible.");
    $db->exec(bk_swap_sql($tables));
    $db->prepare("INSERT INTO backup_log (kind, by_user, file_sha, tables_n, note) VALUES ('undo',?,?,?,?)")->execute([(int)$u['id'], (string)$st['file_sha'], count($tables), 'Data from before the restore put back (Undo again swaps back)']);
    audit((int)$u['id'], 'restore_undo', count($tables) . ' tables');
}

/** Drop the staged copies without restoring. */
function bk_cancel(PDO $db, array $u): void {
    $st = bk_state($db); if (!$st || $st['stage'] !== 'staged') return;
    foreach ((array)json_decode((string)$st['tables_json'], true) as $t) $db->exec("DROP TABLE IF EXISTS `rst_$t`");
    $db->exec('DELETE FROM restore_state WHERE id = 1');
    audit((int)$u['id'], 'restore_cancel', '');
    unset($_SESSION['bk_key']);
}

function bk_log(PDO $db, int $n = 30): array {
    try { return $db->query('SELECT b.*, u.name AS by_name FROM backup_log b LEFT JOIN users u ON u.id = b.by_user ORDER BY b.id DESC LIMIT ' . max(1, min(200, $n)))->fetchAll(); } catch (Throwable $e) { return []; }
}

/** Ask for the login's password again before a backup or restore (5 tries per 15 minutes). */
function bk_reauth(PDO $db, array $u, string $password): bool {
    $t = $_SESSION['bk_fail'] ?? ['n' => 0, 'at' => 0];
    if ($t['n'] >= 5 && time() - $t['at'] < 900) return false;
    $s = $db->prepare('SELECT pass_hash FROM users WHERE id = ?'); $s->execute([(int)$u['id']]);
    if (!password_verify($password, (string)$s->fetchColumn())) { $_SESSION['bk_fail'] = ['n' => $t['n'] + 1, 'at' => time()]; audit((int)$u['id'], 'backup_reauth_fail', ''); return false; }
    unset($_SESSION['bk_fail']); return true;
}
