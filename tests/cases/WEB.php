<?php
/* Web front end shell (lib/web_api.php, api/v1/me.php) */
require_once WN_ROOT . '/lib/web_api.php';
$menu = [
    'me'     => ['letters:self' => ['name' => 'My letters', 'entry' => 'modules/letters/mine.php']],
    'core'   => ['org' => ['name' => 'Organisation settings', 'entry' => 'admin/organization.php']],
    'people' => ['employees' => ['name' => 'Employee master', 'entry' => 'modules/employees/'], 'bad' => ['name' => 'X', 'entry' => 'https://example.com/'],
                 'up' => ['name' => 'Y', 'entry' => '../x.php']],
    'empty'  => [],
];
$w = wa_menu($menu, ['me' => 'For me', 'core' => 'Administration', 'people' => 'People'], []);
t('WEB01 menu keeps groups in order with labels; empty groups dropped', array_column($w, 'key') === ['me', 'core', 'people'] && $w[0]['name'] === 'For me');
t('WEB02 only site-relative entries; outside or parent links dropped', array_column($w[2]['items'], 'key') === ['employees'] && $w[2]['items'][0]['href'] === 'modules/employees/');
$w2 = wa_menu($menu, [], ['employees' => '/people/employees', 'letters' => '/letters']);
t('WEB03 a module with a Pro screen opens its route; own-records entries stay classic', ($w2[2]['items'][0]['route'] ?? '') === '/people/employees' && !isset($w2[2]['items'][0]['href'])
    && ($w2[0]['items'][0]['href'] ?? '') === 'modules/letters/mine.php');
$u = wa_user(['id' => 7, 'username' => 'test.one', 'name' => 'TEST – One', 'email' => 'one@example.com', 'emp_code' => 'T001', 'roles' => ['HRMANAGER'], 'is_owner' => 0, 'branches' => [1]]);
t('WEB04 the login is shown without email, employee code or branches', $u === ['name' => 'TEST – One', 'username' => 'test.one', 'roles' => ['HRMANAGER'], 'owner' => false, 'preview' => null]);
t('WEB05 access preview names the role', wa_user(['username' => 'preview.ceo', 'roles' => ['CEO'], 'preview' => ['role' => 'CEO', 'by' => 1]])['preview'] === 'CEO');
$o = wa_org('TEST – Org', 'https://example.com/l.png', 'red', '#00AA11');
t('WEB06 organisation look: data: logo only, bad colours fall back', $o['logo'] === '' && $o['primary'] === '#13265C' && $o['accent'] === '#00AA11'
    && wa_org('x', 'data:image/png;base64,AA', '#112233', '')['logo'] === 'data:image/png;base64,AA');
$api = file_get_contents(WN_ROOT . '/api/v1/me.php');
t('WEB07 me.php is signed-in only, GET only, no-store, menu from module_menu()', str_contains($api, 'require_login(true)') && str_contains($api, "!== 'GET'")
    && str_contains($api, 'no-store') && str_contains($api, 'wa_menu(module_menu($u)'));
$ui = file_get_contents(WN_ROOT . '/lib/ui.php');
t('WEB08 classic account menu links the new look only once it is built', str_contains($ui, "is_file(WN_ROOT . '/app/index.html')") && str_contains($ui, 'app/">New look (preview)</a>'));
$dep = file_get_contents(WN_ROOT . '/.github/workflows/deploy.yml');
t('WEB09 deploy builds web/ into app/ before copying, and never copies web/ sources', str_contains($dep, 'npm ci') && str_contains($dep, 'npm run build') && str_contains($dep, '--exclude web/')
    && strpos($dep, 'npm run build') < strpos($dep, 'rsync'));
