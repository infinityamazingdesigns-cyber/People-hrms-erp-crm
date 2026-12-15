<?php
// Web front end: the login's own look (lib/web_api.php → user_pref 'web_look').
//  POST JSON {theme?, mode?}  header X-CSRF -> {ok, theme}
// Own setting only; an access preview is read-only (va_guard), so its picks stay in that browser.
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
require_once WN_ROOT . '/lib/api.php';
require_once WN_ROOT . '/lib/web_api.php';
api_start('POST');
$u = require_login(true);
$in = api_input();
session_write_close();
$pref = wa_pref_clean($in) + wa_pref_get(pdo(), (int)$u['id']);
wa_pref_set(pdo(), (int)$u['id'], $pref);
api_out(['ok' => true, 'theme' => wa_theme(org('web_theme'), $pref, org('color_primary'), org('color_accent'), org('web_home'))]);
