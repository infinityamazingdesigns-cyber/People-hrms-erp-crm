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

const WA_MODES = ['light', 'dark', 'auto'];
const WA_HOMES = ['auto', 'cockpit', 'myday', 'simple'];

/** Pure: a login's saved look ({theme, mode}) cleaned; unknown values dropped. */
function wa_pref_clean(array $in): array {
    $out = [];
    if (isset($in['theme']) && is_string($in['theme']) && isset(ORG_THEMES[$in['theme']])) $out['theme'] = $in['theme'];
    if (isset($in['mode']) && is_string($in['mode']) && in_array($in['mode'], WA_MODES, true)) $out['mode'] = $in['mode'];
    if (isset($in['home']) && is_string($in['home']) && in_array($in['home'], WA_HOMES, true)) $out['home'] = $in['home'];
    return $out;
}

/** Pure: the look to draw — the login's own pick, else the organisation's default theme; brand = organisation colours. */
function wa_theme(string $orgTheme, array $mine, string $orgPrimary, string $orgAccent, string $orgHome = 'auto'): array {
    $key = $mine['theme'] ?? (isset(ORG_THEMES[$orgTheme]) ? $orgTheme : 'brand');
    $org = wa_org('', '', $orgPrimary, $orgAccent);
    $choices = [];
    foreach (ORG_THEMES as $k => [$label, $p, $a]) $choices[] = ['key' => $k, 'label' => $label, 'primary' => $k === 'brand' ? $org['primary'] : $p, 'accent' => $k === 'brand' ? $org['accent'] : $a];
    $pick = array_values(array_filter($choices, fn($c) => $c['key'] === $key))[0];
    return ['key' => $key, 'primary' => $pick['primary'], 'accent' => $pick['accent'], 'mode' => $mine['mode'] ?? 'auto',
            'orgDefault' => isset(ORG_THEMES[$orgTheme]) ? $orgTheme : 'brand', 'choices' => $choices,
            'home' => $mine['home'] ?? (in_array($orgHome, WA_HOMES, true) ? $orgHome : 'auto'), 'orgHome' => in_array($orgHome, WA_HOMES, true) ? $orgHome : 'auto'];
}

/** The login's saved look (user_pref k = 'web_look'). */
function wa_pref_get(PDO $db, int $uid): array {
    try { $q = $db->prepare("SELECT v FROM user_pref WHERE user_id = ? AND k = 'web_look'"); $q->execute([$uid]); return wa_pref_clean((array)(json_decode((string)$q->fetchColumn(), true) ?: [])); }
    catch (Throwable $e) { return []; }
}

function wa_pref_set(PDO $db, int $uid, array $pref): void {
    $db->prepare("INSERT INTO user_pref (user_id, k, v) VALUES (?, 'web_look', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)")->execute([$uid, json_encode(wa_pref_clean($pref))]);
}
