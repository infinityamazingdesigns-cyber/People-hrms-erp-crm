<?php
// Dashboards — cards from every module the login may open; period + branch filters; each login arranges its own cards.
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
require_once WN_ROOT . '/lib/dash.php';
require_once WN_ROOT . '/lib/employees.php';
$u = module_require('dash');
$db = pdo(); $uid = (int)$u['id']; $today = date('Y-m-d');
$cards = dash_allowed($u);
$pref = dash_pref_get($db, $uid);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    if (($_POST['a'] ?? '') === 'layout') {
        $order = array_values(array_filter((array)($_POST['order'] ?? []), fn($k) => isset($cards[$k])));
        $hidden = array_values(array_filter(array_keys($cards), fn($k) => empty($_POST['show'][$k])));
        try { dash_pref_set($db, $uid, ['order' => $order, 'hidden' => $hidden]); flash('Your dashboard is saved.'); } catch (Throwable $e) { flash('Could not save. Please try again.', 'err'); }
    } elseif (($_POST['a'] ?? '') === 'reset') { try { dash_pref_set($db, $uid, []); flash('Back to the standard layout.'); } catch (Throwable $e) {} }
    redirect('index.php');
}

$scope = emp_scope($u);
$brs = array_values(array_filter(branches(), fn($b) => $scope === null || in_array((int)$b['id'], $scope, true)));
$br = (int)($_GET['branch'] ?? 0); if ($br && !in_array($br, array_map(fn($b) => (int)$b['id'], $brs), true)) $br = 0;
$per = isset(DASH_PERIODS[$_GET['p'] ?? '']) ? (string)$_GET['p'] : 'month';
[$from, $to] = dash_period($per, $today, max(1, (int)org('fy_start_month')), (string)($_GET['from'] ?? ''), (string)($_GET['to'] ?? ''));
$area = isset(DASH_AREAS[$_GET['area'] ?? '']) ? (string)$_GET['area'] : '';
$ctx = ['u' => $u, 'uid' => $uid, 'today' => $today, 'from' => $from, 'to' => $to, 'branch' => $br, 'scope' => $scope, 'money' => dash_money($u)];
[$order, $hidden] = dash_layout($pref, array_keys($cards));
$edit = isset($_GET['edit']);
$q = fn(array $x) => '?' . http_build_query(array_filter(array_replace(['p' => $per, 'branch' => $br ?: null, 'area' => $area ?: null, 'from' => $per === 'custom' ? $from : null, 'to' => $per === 'custom' ? $to : null], $x), fn($v) => $v !== null && $v !== ''));
ui_head('Dashboards', $u, 'dash'); ?>
<form class="card row filters" style="flex-wrap:wrap">
  <label>Period <select name="p" onchange="this.form.querySelector('.cust').hidden=this.value!=='custom'"><?php foreach (DASH_PERIODS as $k => $l): ?><option value="<?= $k ?>"<?= $k === $per ? ' selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?></select></label>
  <span class="cust row"<?= $per === 'custom' ? '' : ' hidden' ?>><label>From <input type="date" name="from" value="<?= h($from) ?>"></label><label>To <input type="date" name="to" value="<?= h($to) ?>"></label></span>
  <?php if (count($brs) > 1): ?><label>Branch <select name="branch"><option value="">All<?= $scope === null ? '' : ' of mine' ?></option><?php foreach ($brs as $b): ?><option value="<?= (int)$b['id'] ?>"<?= (int)$b['id'] === $br ? ' selected' : '' ?>><?= h($b['name']) ?></option><?php endforeach; ?></select></label><?php endif; ?>
  <?php if ($area): ?><input type="hidden" name="area" value="<?= h($area) ?>"><?php endif; ?>
  <button class="btn sm">Show</button><span class="muted"><?= h(date('j M Y', strtotime($from))) ?> – <?= h(date('j M Y', strtotime($to))) ?></span>
  <a class="btn sm ghost" href="<?= h($q(['edit' => 1])) ?>">Arrange cards</a>
</form>
<nav class="row tabs"><a class="btn sm<?= $area === '' ? '' : ' ghost' ?>" href="<?= h($q(['area' => null])) ?>">All</a>
<?php foreach (DASH_AREAS as $k => $l) if (array_filter($cards, fn($c) => $c[0] === $k)): ?> <a class="btn sm<?= $area === $k ? '' : ' ghost' ?>" href="<?= h($q(['area' => $k])) ?>"><?= h($l) ?></a><?php endif; ?></nav>

<?php if ($edit): ?>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="a" value="layout"><h2>Arrange your cards</h2><p class="muted">Tick the cards to show; move them up or down. Only your own dashboard changes.</p>
<ol class="dash-arrange" id="dashArr"><?php foreach (array_merge($order, $hidden) as $k): ?><li><input type="hidden" name="order[]" value="<?= h($k) ?>"><label class="tick"><input type="checkbox" name="show[<?= h($k) ?>]" value="1"<?= in_array($k, $hidden, true) ? '' : ' checked' ?>> <?= h(DASH_AREAS[$cards[$k][0]] . ' · ' . $cards[$k][1]) ?></label>
<button type="button" class="btn sm ghost" data-mv="-1" aria-label="Move up">↑</button><button type="button" class="btn sm ghost" data-mv="1" aria-label="Move down">↓</button></li><?php endforeach; ?></ol>
<button class="btn">Save</button> <a class="btn ghost" href="<?= h($q(['edit' => null])) ?>">Cancel</a></form>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="a" value="reset"><button class="btn sm ghost">Back to the standard layout</button></form>
<script>document.getElementById('dashArr').addEventListener('click',function(e){var b=e.target.closest('[data-mv]');if(!b)return;var li=b.closest('li'),d=+b.dataset.mv;if(d<0&&li.previousElementSibling)li.parentNode.insertBefore(li,li.previousElementSibling);if(d>0&&li.nextElementSibling)li.parentNode.insertBefore(li.nextElementSibling,li);});</script>
<?php else: $shown = 0; ?>
<div class="dash-grid">
<?php foreach ($order as $k): [$ar, $title, $fn] = $cards[$k]; if ($area !== '' && $ar !== $area) continue; $c = dash_build($db, $fn, $ctx); if (!$c) continue; $shown++; ?>
<section class="card dash-card tone-<?= h($c['tone']) ?>"><div class="muted"><?= h(DASH_AREAS[$ar]) ?></div><h2><?= h($title) ?></h2><div class="dash-v"><?= h($c['value']) ?></div><p class="muted"><?= h($c['sub']) ?></p>
<?= dash_bars($c['bars']) ?><a class="dash-go" href="<?= h(wn_base() . $c['link']) ?>">Open ›</a></section>
<?php endforeach; ?></div>
<?php if (!$shown): ?><div class="card muted">No cards here yet: the modules behind them are off for you, or every card is hidden — Arrange cards.</div><?php endif; ?>
<?php if (module_allowed($u, 'mis')): ?><p class="muted">HR's own figures (attrition, retention, probation, desks): <a href="<?= wn_base() ?>modules/mis/">HR dashboard (MIS)</a>.</p><?php endif; ?>
<?php endif; ui_foot();
