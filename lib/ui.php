<?php
/**
 * Page shell: side menu built only from the modules this login may open, header with the organisation's own
 * name, logo and colours (Admin → Organisation), light / dark, phone-friendly. No organisation name is ever
 * written in code.
 */
declare(strict_types=1);

function ui_color(string $k, string $fallback): string {
    $c = function_exists('org') && wn_installed() ? org($k) : '';
    return preg_match('/^#[0-9A-Fa-f]{6}$/', $c) ? $c : $fallback;
}

function ui_head(string $title, ?array $u = null, string $active = ''): void {
    $b = wn_base();
    $name = wn_installed() ? org('name') : product('name');
    $logo = wn_installed() ? org('logo') : '';
    $p = ui_color('color_primary', '#13265C');
    $a = ui_color('color_accent', '#F2B705');
    $f = flash();
    $GLOBALS['WN_UI_U'] = $u;
    ?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h($title . ' · ' . $name) ?></title>
<link rel="stylesheet" href="<?= $b ?>assets/app.css?v=<?= h(WN_VERSION) ?>"><link rel="stylesheet" href="<?= $b ?>assets/shell.css?v=<?= h(WN_VERSION) ?>">
<script>try{var t=localStorage.getItem("wn-theme");if(t)document.documentElement.dataset.theme=t;if(localStorage.getItem("wn-rail")==="1")document.documentElement.classList.add("rail")}catch(e){}</script>
<script src="<?= $b ?>assets/shell.js?v=<?= h(WN_VERSION) ?>" defer></script><script src="<?= $b ?>assets/tables.js?v=<?= h(WN_VERSION) ?>" defer></script>
<?php if ($u): ?><link rel="stylesheet" href="<?= $b ?>assets/cmdk.css?v=<?= h(WN_VERSION) ?>"><script src="<?= $b ?>assets/cmdk.js?v=<?= h(WN_VERSION) ?>" data-base="<?= h($b) ?>" data-csrf="<?= h(csrf_token()) ?>" data-talk="<?= wn_installed() && module_allowed($u, 'talk') && empty($u['preview']) ? '1' : '0' ?>" defer></script><?php endif; ?>
<style>:root{--brand:<?= h($p) ?>;--accent:<?= h($a) ?>}</style>
</head><body>
<?php if ($u && wn_installed() && module_allowed($u, 'meet') && !str_contains((string)($_SERVER['SCRIPT_NAME'] ?? ''), 'modules/meet/')): ?><link rel="stylesheet" href="<?= $b ?>assets/meet.css?v=<?= h(WN_VERSION) ?>"><script src="<?= $b ?>assets/meet-ring.js?v=<?= h(WN_VERSION) ?>" data-base="<?= h($b) ?>" data-csrf="<?= h(csrf_token()) ?>" defer></script><?php endif; ?>
<?php if ($u && wn_installed() && trim((string)($u['emp_code'] ?? '')) !== '' && module_self_allowed($u, 'courier')): ?><script src="<?= $b ?>assets/courier-say.js?v=<?= h(WN_VERSION) ?>" data-base="<?= h($b) ?>" defer></script><?php endif; ?>
<?php if (wn_installed() && is_stage()): ?><div class="stage-bar">Staging copy — no email, WhatsApp or notifications leave this site.</div><?php endif; ?>
<?php if ($u) echo va_banner($u); ?>
<div class="shell<?= $u ? '' : ' no-side' ?>">
<?php if ($u): ?>
<aside class="side" id="side" aria-label="Main menu">
  <div class="side-head"><a class="brand" href="<?= $b ?>index.php" title="Home">
    <?php if ($logo !== '' && str_starts_with($logo, 'data:image/')): ?><img src="<?= h($logo) ?>" alt=""><?php else: ?><span class="mark"><?= h(mb_strtoupper(mb_substr($name, 0, 1))) ?></span><?php endif; ?>
    <span class="bn"><b><?= h($name) ?></b><small><?= h(product('name')) ?></small></span>
  </a><button class="rail-btn" type="button" data-rail aria-label="Collapse the menu" title="Collapse / expand the menu">«</button></div>
  <input class="side-find" type="search" placeholder="Find in menu" aria-label="Find in menu" data-side-find>
  <nav>
  <?php $menu = module_menu($u); $grpOf = ''; foreach ($menu as $g => $mods) if (isset($mods[$active])) $grpOf = $g; ?>
  <?php foreach ($menu as $g => $mods): ?>
    <details class="grp-d" data-g="<?= h($g) ?>"<?= $g === $grpOf || $g === 'me' ? ' open' : '' ?>><summary class="grp"><?= h(MODULE_GROUPS[$g] ?? $g) ?> <span class="n"><?= count($mods) ?></span></summary>
    <?php foreach ($mods as $k => $m): ?>
      <a class="item<?= $active === $k ? ' on' : '' ?><?= $m['status'] !== 'built' ? ' soon' : '' ?>" href="<?= $b . h($m['entry']) ?>" title="<?= h($m['about'] ?? $m['name']) ?>"<?= $active === $k ? ' aria-current="page"' : '' ?>><span class="ic" aria-hidden="true"><?= h(mb_strtoupper(mb_substr(preg_replace('/^My\s+/i', '', $m['name']), 0, 1))) ?></span><span class="lb"><?= h($m['name']) ?></span><?php if ($m['status'] !== 'built'): ?><em><?= $m['status'] === 'port' ? 'porting' : 'planned' ?></em><?php endif; ?></a>
    <?php endforeach; ?>
    </details>
  <?php endforeach; ?>
  </nav>
</aside>
<div class="side-shade" data-side-close></div>
<?php endif; ?>
<main class="main">
  <header class="top">
    <?php if ($u): ?><button class="menu-btn" type="button" data-side-open aria-label="Menu">☰</button><?php endif; ?>
    <div class="ttl"><?php if ($u && $active !== '' && ($am = module_catalog()[explode(':', $active)[0]] ?? null)): ?><nav class="crumb" aria-label="Where you are"><a href="<?= $b ?>index.php">Home</a> › <?= h(MODULE_GROUPS[$am['group']] ?? '') ?> › <a href="<?= $b . h($am['entry']) ?>"><?= h($am['name']) ?></a></nav><?php endif; ?><h1><?= h($title) ?></h1></div>
    <?php if ($u): ?><button class="ck-open" type="button" data-ck-open aria-label="Search screens and people"><span>Search</span> <kbd>Ctrl K</kbd></button>
    <button class="theme-btn" type="button" data-theme aria-label="Light or dark" title="Light / dark / as the device"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="2"/><path d="M12 3a9 9 0 0 1 0 18z" fill="currentColor"/></svg></button>
    <details class="who"><summary><span class="av" aria-hidden="true"><?= h(mb_strtoupper(mb_substr((string)$u['name'], 0, 1))) ?></span><span class="wn"><?= h($u['name']) ?><small><?= h(implode(' · ', array_map(fn($r) => role_labels()[$r] ?? $r, $u['roles'])) ?: 'No role yet') ?><?= is_owner($u) ? ' · Owner' : '' ?></small></span></summary>
      <div class="who-m"><a href="<?= $b ?>index.php">Home</a><?php if (module_on('myday')): ?><a href="<?= $b ?>modules/myday/index.php">My day</a><?php endif; ?><?php if (module_allowed($u, 'dash')): ?><a href="<?= $b ?>modules/dash/">Dashboards</a><?php endif; ?><?php if (is_file(WN_ROOT . '/app/index.html')): ?><a href="<?= $b ?>app/">New look (preview)</a><?php endif; ?><a href="<?= $b ?>account.php">Account</a><a href="<?= $b ?>logout.php">Sign out</a></div></details><?php endif; ?>
  </header>
  <?php if ($f): ?><div class="flash <?= h($f[0]) ?>"><?= h($f[1]) ?></div><?php endif; ?>
<?php
}

function ui_foot(): void { ?>
  <script>(function(){   // every wide table scrolls inside its own box (first column stays in view); module tabs keep the open one in view
    function wrap(){document.querySelectorAll('main table').forEach(function(t){var p=t.parentElement;if(!p||p.classList.contains('tbl-wrap'))return;
      var cs=getComputedStyle(p);if(/(auto|scroll)/.test(cs.overflowX)){if(p.children.length===1)p.classList.add('tbl-wrap');return;}var w=document.createElement('div');w.className='tbl-wrap';p.insertBefore(w,t);w.appendChild(t);});
      document.querySelectorAll('.tbl-wrap').forEach(function(w){w.classList.toggle('scrolls',w.scrollWidth>w.clientWidth+2);});}
    function names(){document.querySelectorAll('main td input:not([type=hidden]),main td select,main td textarea').forEach(function(i){   // a field in a table cell is named by its column and row
      if((i.labels&&i.labels.length)||i.getAttribute('aria-label')||i.getAttribute('title'))return;var td=i.closest('td'),tr=td&&td.parentElement,tb=tr&&tr.closest('table');if(!tb)return;
      var hr=tb.querySelector('thead tr')||tb.rows[0],col=hr&&hr!==tr?hr.children[td.cellIndex]:null,row=tr.children[0]!==td?tr.children[0]:null,t=function(e){return e?(e.innerText||e.textContent).replace(/\s+/g,' ').trim():'';};
      var n=[t(col),t(row),i.getAttribute('placeholder')||''].filter(Boolean).join(' · ');if(n)i.setAttribute('aria-label',n.slice(0,80));});}
    var L={"b":"Branch","branch":"Branch","branch_id":"Branch","from":"From","to":"To","day":"Day","ym":"Month","kind":"Kind","status":"Status","st":"Status","sort":"Order","file":"File","f":"File","doc":"Document","uid":"Login","owner":"Owner","owner_id":"Owner","category":"Category","cat":"Category","type":"Type","priority":"Priority","severity":"Severity","due":"Due date","due_date":"Due date","due_time":"Due time","prio":"Priority","remind":"Reminder","rep":"Repeat","nag":"Remind again","label":"Label","value":"Value","field":"Field","reason":"Reason","scheme":"Scheme","state":"State","who":"Who","audience":"For","valid_till":"Valid till","valid_from":"Valid from","expires_on":"Expires on","manager":"Reports to","assigned":"Assigned to","attn":"Needs attention","by":"By","source":"Source","stage":"Stage","item":"Item","campaign":"Campaign","campaign_id":"Campaign","user":"Person","text":"Message","nom_relation":"Nominee relation","what":"What","from_day":"From","to_day":"To","photo":"Photo","key":"Module","mode":"Allow or deny","lvl_max":"Up to level","sec":"Section","name":"Name","only":"Show","w":"Which","ans":"Host answer","exp_on":"Expected on","exp_time":"Expected at","code":"Person","members":"Members","email":"Email","branches":"Branches","depts":"Departments","lines":"Pick this line","ship":"Pick this dispatch"};   // a field with no label at all is named from its field name (filters and short setting rows)
    function byName(){document.querySelectorAll('main input:not([type=hidden]):not([type=submit]):not([type=button]),main select,main textarea').forEach(function(i){
      if((i.labels&&i.labels.length)||i.getAttribute('aria-label')||i.getAttribute('title')||i.getAttribute('placeholder'))return;var n=(i.name||'').replace(/\[.*$/,'');if(L[n])i.setAttribute('aria-label',L[n]);});}
    wrap();names();byName();addEventListener('resize',wrap);document.addEventListener('toggle',wrap,true);
    var on=document.querySelector('.main>nav.row:first-of-type .btn:not(.ghost)');if(on&&on.scrollIntoView)on.scrollIntoView({block:'nearest',inline:'center'});
  })();</script>
  <?php if (!empty($GLOBALS['WN_UI_U'])): $du = $GLOBALS['WN_UI_U']; $b = wn_base(); ?><nav class="dock" aria-label="Quick links"><a href="<?= $b ?>index.php"><span aria-hidden="true">⌂</span>Home</a><button type="button" data-side-open><span aria-hidden="true">☰</span>Menu</button><button type="button" data-ck-open><span aria-hidden="true">⌕</span>Search</button><?php if (module_allowed($du, 'tasks')): ?><a href="<?= $b ?>modules/tasks/"><span aria-hidden="true">✓</span>Tasks</a><?php elseif (module_on('myday')): ?><a href="<?= $b ?>modules/myday/index.php"><span aria-hidden="true">☀</span>My day</a><?php endif; ?><a href="<?= $b ?>account.php"><span aria-hidden="true">☺</span>Account</a></nav><?php endif; ?>
  <footer class="foot">© <?= date('Y') ?> <?= h(wn_installed() ? (org('legal_name') ?: org('name')) : '') ?> · <?= h(product('name')) ?> <?= h(WN_VERSION) ?><?php if (wn_installed()): ?> · <a href="<?= wn_base() ?>privacy.php">Privacy</a> · <a href="<?= wn_base() ?>terms.php">Terms</a><?php endif; ?></footer>
</main></div></body></html>
<?php }
