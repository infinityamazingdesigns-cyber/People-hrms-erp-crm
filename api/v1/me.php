<?php
// Web front end (web/ → app/): the signed-in login, its menu and the organisation look (lib/web_api.php).
//  GET -> {user, org, menu, csrf, version}     401 {error: signed_out} when not signed in
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
require_once WN_ROOT . '/lib/web_api.php';
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') { http_response_code(405); echo json_encode(['error' => 'method']); exit; }
$u = require_login(true);
$csrf = csrf_token();
session_write_close();
echo json_encode([
    'user'    => wa_user($u),
    'org'     => wa_org(org('name'), org('logo'), org('color_primary'), org('color_accent')),
    'menu'    => wa_menu(module_menu($u), MODULE_GROUPS),
    'theme'   => wa_theme(org('web_theme'), empty($u['preview']) ? wa_pref_get(pdo(), (int)$u['id']) : [], org('color_primary'), org('color_accent'), org('web_home')),
    'csrf'    => $csrf,
    'version' => WN_VERSION,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
