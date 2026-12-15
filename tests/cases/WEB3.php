<?php
/* Web front end: colour themes (ORG_THEMES, wa_theme, api/v1/prefs.php) */
require_once WN_ROOT . '/lib/web_api.php';
t('WEB18 every theme is a choice on Organisation settings, and every colour is #RRGGBB', array_keys(ORG_THEMES) === array_keys(ORG_FIELDS['web_theme']['choices'])
    && !array_filter(array_slice(ORG_THEMES, 1), fn($t) => !preg_match('/^#[0-9A-F]{6}$/i', $t[1]) || !preg_match('/^#[0-9A-F]{6}$/i', $t[2]))
    && org_check('web_theme', 'green')[1] === null && org_check('web_theme', 'pink')[1] !== null);
$t = wa_theme('teal', [], '#112233', '#445566');
t('WEB19 organisation default applies until the login picks; mode defaults to auto', $t['key'] === 'teal' && $t['primary'] === ORG_THEMES['teal'][1] && $t['mode'] === 'auto' && $t['orgDefault'] === 'teal' && count($t['choices']) === count(ORG_THEMES));
$m = wa_theme('teal', ['theme' => 'brand', 'mode' => 'dark'], '#112233', 'bad');
t('WEB20 own pick wins; brand = organisation colours (bad colour falls back)', $m['key'] === 'brand' && $m['primary'] === '#112233' && $m['accent'] === '#F2B705' && $m['mode'] === 'dark'
    && wa_theme('nope', [], '#112233', '#445566')['key'] === 'brand');
t('WEB21 saved look keeps only known theme / mode', wa_pref_clean(['theme' => 'green', 'mode' => 'dark', 'x' => 1]) === ['theme' => 'green', 'mode' => 'dark']
    && wa_pref_clean(['theme' => '<b>', 'mode' => 'night']) === [] && wa_pref_clean(['theme' => ['green']]) === []);
$pf = file_get_contents(WN_ROOT . '/api/v1/prefs.php'); $me = file_get_contents(WN_ROOT . '/api/v1/me.php');
t('WEB22 prefs API: POST + CSRF, own login only; a preview never reads a real login\'s pick', str_contains($pf, "api_start('POST')") && str_contains($pf, 'api_input()')
    && str_contains($pf, "wa_pref_set(pdo(), (int)\$u['id']") && str_contains($me, "empty(\$u['preview']) ? wa_pref_get("));
t('WEB28 Home screen choice: login pick, else organisation default (auto); unknown values dropped', wa_theme('brand', [], '#112233', '#445566')['home'] === 'auto'
    && wa_theme('brand', [], '#112233', '#445566', 'myday')['home'] === 'myday' && wa_theme('brand', ['home' => 'simple'], '#112233', '#445566', 'myday')['home'] === 'simple'
    && wa_theme('brand', [], '#112233', '#445566', 'bogus')['home'] === 'auto' && wa_pref_clean(['home' => 'cockpit', 'x' => 1]) === ['home' => 'cockpit'] && wa_pref_clean(['home' => 'nope']) === []
    && array_keys(ORG_FIELDS['web_home']['choices']) === WA_HOMES);
