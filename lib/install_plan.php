<?php
/** Installer rules (pure): branch lines and the modules switched on at install. Used by install.php and tools/make_client.php. */
declare(strict_types=1);

/**
 * Branch lines, one per line: "Name | State / region | City" (state and city optional). Returns [rows [code, name, state,
 * city], errors]. Codes are made from the name (letters and digits, up to 12) and kept unique. Pure.
 */
function inst_branches_parse(string $text): array {
    $rows = []; $err = []; $codes = [];
    foreach (preg_split('/\R/', $text) as $i => $line) {
        $line = trim($line);
        if ($line === '') continue;
        $p = array_map('trim', explode('|', $line));
        $name = mb_substr(preg_replace('/\s+/', ' ', $p[0]), 0, 80);
        if ($name === '') { $err[] = 'Line ' . ($i + 1) . ': a branch needs a name.'; continue; }
        $base = substr(strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $name)), 0, 12) ?: 'BR';
        $code = $base; $n = 2;
        while (isset($codes[$code])) $code = substr($base, 0, 10) . $n++;
        if (in_array(mb_strtolower($name), array_map(fn($r) => mb_strtolower($r[1]), $rows), true)) { $err[] = 'Line ' . ($i + 1) . ': "' . $name . '" is listed twice.'; continue; }
        $codes[$code] = 1;
        $rows[] = [$code, $name, mb_substr($p[1] ?? '', 0, 60), mb_substr($p[2] ?? '', 0, 80)];
        if (count($rows) > 200) { $err[] = 'At most 200 branches at install; add the rest in Organisation settings.'; break; }
    }
    return [$rows, $err];
}

/** Module keys to switch on: 'all', 'hr' (the product's HR list) or 'none' — always with core modules and every need. Pure. */
function inst_modules(string $choice, array $catalog, array $hr): array {
    $want = match ($choice) { 'all' => array_keys($catalog), 'hr' => array_values(array_intersect($hr, array_keys($catalog))), default => [] };
    foreach ($catalog as $k => $m) if (!empty($m['core'])) $want[] = $k;
    $out = [];
    $add = function (string $k) use (&$add, &$out, $catalog) {
        if (isset($out[$k]) || !isset($catalog[$k])) return;
        $out[$k] = 1;
        foreach ((array)($catalog[$k]['needs'] ?? []) as $n) $add($n);
    };
    foreach ($want as $k) $add($k);
    return array_keys($out);
}
