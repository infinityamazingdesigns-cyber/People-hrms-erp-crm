<?php
/**
 * Make a ready-to-deploy project for one organisation from this master.
 *
 *   php tools/make_client.php "TheCompany" ../TheCompany [--modules=all|hr|none] [--slug=thecompany]
 *
 * Copies every tracked file (never config.php, data/, uploads/ or anything else Git ignores), sets the product identity
 * in config/product.php, writes the project's own README, CLIENT.md (go-live steps) and docs/UPSTREAM.md (how to take
 * master updates), records the master commit in client.json and starts a Git repository with one commit.
 * No organisation data is written: the organisation's name, branches and people are entered at install.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/** A safe slug from a product name: lower case letters, digits and hyphens. Pure. */
function mc_slug(string $name): string {
    $s = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
    return $s !== '' ? substr($s, 0, 40) : 'app';
}
/** config/product.php text for a client. Pure. */
function mc_product_php(string $name, string $slug, string $modules, array $hr): string {
    return "<?php\n/**\n * Product identity and install defaults for this project (made by tools/make_client.php from the master).\n"
        . " * No organisation data here: the organisation's own name, branches, people and rules are entered at install / in settings.\n */\n"
        . 'return ' . var_export(['name' => $name, 'slug' => $slug, 'modules_at_install' => $modules, 'hr_modules' => $hr], true) . ";\n";
}
/** Files of the master that stay behind (porting notes and the master's own log). Pure. */
function mc_skip(string $path): bool {
    return in_array($path, ['docs/SYNC_LOG.md', 'docs/PORTING.md'], true) || str_starts_with($path, 'dist/');
}

if (realpath($argv[0]) !== realpath(__FILE__)) return;   // loaded by the tests: functions only

$name = trim((string)($argv[1] ?? ''));
$dest = (string)($argv[2] ?? '');
$opt = []; foreach (array_slice($argv, 3) as $a) if (preg_match('/^--([a-z]+)=(.*)$/', $a, $m)) $opt[$m[1]] = $m[2];
if ($name === '' || $dest === '' || mb_strlen($name) > 60) { fwrite(STDERR, "Usage: php tools/make_client.php \"Product name\" <folder> [--modules=all|hr|none] [--slug=...]\n"); exit(1); }
$mods = in_array($opt['modules'] ?? 'all', ['all', 'hr', 'none'], true) ? ($opt['modules'] ?? 'all') : 'all';
$slug = mc_slug($opt['slug'] ?? $name);
$root = realpath(__DIR__ . '/..');
if (is_dir($dest) && count(scandir($dest)) > 2) { fwrite(STDERR, "$dest is not empty.\n"); exit(1); }
@mkdir($dest, 0775, true);
$dest = realpath($dest);

$files = array_filter(explode("\0", (string)shell_exec('git -C ' . escapeshellarg($root) . ' ls-files -z')));
$n = 0;
foreach ($files as $f) {
    if (mc_skip($f) || !is_file("$root/$f")) continue;
    @mkdir(dirname("$dest/$f"), 0775, true);
    copy("$root/$f", "$dest/$f");
    if (is_executable("$root/$f")) chmod("$dest/$f", 0755);
    $n++;
}
$master = trim((string)shell_exec('git -C ' . escapeshellarg($root) . ' rev-parse HEAD'));
$p = require "$root/config/product.php";
$ver = preg_match("/WN_VERSION = '([0-9.]+)'/", (string)file_get_contents("$root/lib/bootstrap.php"), $mm) ? $mm[1] : '0';
file_put_contents("$dest/config/product.php", mc_product_php($name, $slug, $mods, (array)$p['hr_modules']));
file_put_contents("$dest/client.json", json_encode(['product' => $name, 'slug' => $slug, 'master' => 'WorkNest HR', 'master_version' => $ver,
    'master_commit' => $master, 'made' => date('c'), 'modules_at_install' => $mods], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

$tpl = fn(string $t) => strtr($t, ['{{NAME}}' => $name, '{{SLUG}}' => $slug, '{{MODS}}' => $mods, '{{VER}}' => $ver, '{{COMMIT}}' => substr($master, 0, 12)]);
foreach (['README.md' => 'README', 'CLIENT.md' => 'CLIENT', 'docs/UPSTREAM.md' => 'UPSTREAM'] as $out => $t)
    file_put_contents("$dest/$out", $tpl((string)file_get_contents("$root/deploy/client/$t.md")));

$git = fn(string $c) => shell_exec('cd ' . escapeshellarg($dest) . ' && ' . $c . ' 2>&1');
$git('git init -q -b main && git add -A && git -c user.name="' . addslashes($name) . '" -c user.email="admin@example.com" commit -qm ' . escapeshellarg("$name — first version from the WorkNest HR master ($ver, " . substr($master, 0, 12) . ")"));
echo "$name: $n files in $dest (slug $slug, modules at install: $mods, master " . substr($master, 0, 12) . ")\n";
