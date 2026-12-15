<?php
/**
 * WorkNest web front end (Ant Design Pro, `web/` → built to `app/`) — what the shell is told about the signed-in login.
 *
 * Rules:
 *  - Signed-in only (`api/v1/me.php` calls require_login(true)); nothing here for a signed-out visitor.
 *  - The menu is exactly `module_menu($u)`: the same gate as the classic side menu, nothing extra.
 *  - About the login: display name, username, roles, owner flag and the access-preview role — never email, employee
 *    code, branches, pay or any sealed field.
 *  - About the organisation: name, logo (data: images only) and the two brand colours from `org()`.
 *  - Links are site-relative paths from the catalog (`entry`); the shell opens them as classic pages until a module
 *    gets its own Pro screen (listed in WA_PRO_PAGES, which maps a module key to its route in the web app).
 */
declare(strict_types=1);

/** Modules that have their own screen in the web app: key => route (hash path). Grows one line per rebuilt screen. */
const WA_PRO_PAGES = [
    'employees' => '/people/employees',
];

/** Pure: the menu for the web shell from module_menu() output and the group labels. */
function wa_menu(array $menu, array $groups, array $pro = WA_PRO_PAGES): array {
    $out = [];
    foreach ($menu as $g => $items) {
        if (!is_array($items) || !$items) continue;
        $kids = [];
        foreach ($items as $k => $m) {
            $entry = (string)($m['entry'] ?? '');
            if ($entry === '' || str_contains($entry, '..') || preg_match('#^[a-z]+:|^//#i', $entry)) continue;   // site-relative only
            $base = (string)strtok((string)$k, ':');
            $kids[] = isset($pro[$base]) && !str_ends_with((string)$k, ':self')
                ? ['key' => (string)$k, 'name' => (string)($m['name'] ?? $k), 'route' => (string)$pro[$base]]
                : ['key' => (string)$k, 'name' => (string)($m['name'] ?? $k), 'href' => ltrim($entry, '/')];
        }
        if ($kids) $out[] = ['key' => (string)$g, 'name' => (string)($groups[$g] ?? $g), 'items' => $kids];
    }
    return $out;
}

/** Pure: the login as the web shell may see it. */
function wa_user(array $u): array {
    return [
        'name'     => (string)($u['name'] ?? '') !== '' ? (string)$u['name'] : (string)($u['username'] ?? ''),
        'username' => (string)($u['username'] ?? ''),
        'roles'    => array_values(array_map('strval', (array)($u['roles'] ?? []))),
        'owner'    => !empty($u['is_owner']),
        'preview'  => !empty($u['preview']) ? (string)($u['preview']['role'] ?? '') : null,
    ];
}

/** Pure: organisation look. Colours must be #RRGGBB, the logo a data: image; anything else falls back. */
function wa_org(string $name, string $logo, string $primary, string $accent): array {
    $hex = fn(string $c, string $d) => preg_match('/^#[0-9A-Fa-f]{6}$/', $c) ? $c : $d;
    return [
        'name'    => $name,
        'logo'    => str_starts_with($logo, 'data:image/') ? $logo : '',
        'primary' => $hex($primary, '#13265C'),
        'accent'  => $hex($accent, '#F2B705'),
    ];
}
