<?php
/* Uniform shell, list tools and dashboards (lib/ui.php, assets/shell.js, assets/tables.js, lib/dash.php). */
require_once WN_ROOT . '/lib/dash.php';
t('UX201 dashboard periods', dash_period('today', '2026-12-10', 4) === ['2026-12-10', '2026-12-10'] && dash_period('7d', '2026-12-10', 4) === ['2026-12-04', '2026-12-10']
    && dash_period('lmonth', '2026-12-10', 4) === ['2026-11-01', '2026-11-30'] && dash_period('quarter', '2026-12-10', 4) === ['2026-10-01', '2026-12-10']
    && dash_period('fy', '2026-12-10', 4) === ['2026-04-01', '2026-12-10'] && dash_period('fy', '2027-02-01', 4) === ['2026-04-01', '2027-02-01'] && dash_period('fy', '2026-12-10', 1) === ['2026-01-01', '2026-12-10']
    && dash_period('custom', '2026-12-10', 4, '2026-12-05', '2026-12-01') === ['2026-12-01', '2026-12-10'] && dash_period('custom', '2026-12-10', 4, '2026-11-01', '2026-11-15') === ['2026-11-01', '2026-11-15']);
t('UX202 each login arranges its own cards: unknown keys dropped, new cards added at the end, hidden ones kept apart',
    dash_layout(['order' => ['b', 'zz', 'a'], 'hidden' => ['c', 'nope']], ['a', 'b', 'c', 'd']) === [['b', 'a', 'd'], ['c']] && dash_layout([], ['a', 'b']) === [['a', 'b'], []]);
$svg = dash_bars([['<b>', 3], ['Two', 6]]);
t('UX203 bars are escaped, scaled to the largest and named for screen readers', str_contains($svg, '&lt;b&gt;') && !str_contains($svg, '<b>') && str_contains($svg, 'height="70"') && str_contains($svg, 'aria-label') && dash_bars([]) === '');
$C = dash_cards(); $areas = array_unique(array_column($C, 0));
t('UX204 every card names an area and a real module; money cards are only payroll, books, claims and bills', !array_diff($areas, array_keys(DASH_AREAS)) && !array_filter($C, fn($c) => !isset(module_catalog()[$c[2]]))
    && array_keys(array_filter($C, fn($c) => $c[3])) == ['money.claims', 'money.bills', 'money.payroll', 'money.books']);
$src = file_get_contents(WN_ROOT . '/lib/dash.php');
t('UX205 dashboards read only and follow the payroll pay-data rule', !preg_match('/\b(INSERT INTO (?!user_pref)|(?<!KEY )UPDATE |DELETE FROM)/i', $src) && str_contains($src, "data_allowed(\$c['u'], 'pay')"));
$ui = file_get_contents(WN_ROOT . '/lib/ui.php');
t('UX206 one shell on every page: side menu with find + folding groups, where-you-are line, light / dark, account menu, phone dock, list tools',
    str_contains($ui, 'data-side-find') && str_contains($ui, 'grp-d') && str_contains($ui, 'class="crumb"') && str_contains($ui, 'data-theme') && str_contains($ui, 'class="who"') && str_contains($ui, 'class="dock"') && str_contains($ui, 'tables.js'));
$tj = file_get_contents(WN_ROOT . '/assets/tables.js');
t('UX207 list tools: 5 / 15 / 20 / All per page, several filters, columns, sort, CSV guarded against formulas, nothing sent', str_contains($tj, 'SIZES = [5, 15, 20, 50, 0]') && str_contains($tj, 'Filters') && str_contains($tj, 'Columns')
    && str_contains($tj, 'aria-sort') && str_contains($tj, "/^[=+\\-@]/") && !preg_match('/fetch\(|XMLHttpRequest|sendBeacon/', $tj));
$seen = []; $dup = [];
foreach (module_catalog() as $k => $m) foreach (array_filter([$m['entry'], $m['self'][1] ?? null]) as $p) { $p = rtrim(preg_replace('#/index\.php$#', '', $p), '/'); if (isset($seen[$p]) && $seen[$p] !== $k) $dup[] = $p; $seen[$p] = $k; }
$ms = file_get_contents(WN_ROOT . '/lib/modules.php');
t('UX208 no two modules open the same screen, and a module\'s own "for me" entry is not listed twice', $dup === [] && str_contains($ms, 'never the same screen twice'));
