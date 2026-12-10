<?php
/** Project guide inside the product: setup checklist (each line closes by itself) + module catalog. */
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';
$u = module_require('guide');
$db = pdo();

require_once WN_ROOT . '/lib/golive.php';
$S = gl_steps(gl_facts($db));
[$done, $total] = gl_score($S);
if ($done === $total && org('setup_done') !== '1') org_set('setup_done', '1', (int)$u['id']);

ui_head('Project guide', $u, 'guide');
?>
<section class="card"><h2>Go-live checklist · <?= $done ?> of <?= $total ?></h2><p class="muted">Each line closes by itself once the step is done.</p>
<?php foreach ($S as $sec => $rows): ?><h3><?= h($sec) ?></h3><ol class="check"><?php foreach ($rows as [$label, $ok, $href, $why]): ?>
  <li class="<?= $ok ? 'ok' : '' ?>"><?= $ok === null ? '?' : ($ok ? '✓' : '○') ?> <?= h($label) ?><?php if (!$ok && $href !== ''): ?> <a href="<?= h($href) ?>">Open</a><?php endif; ?><?php if (!$ok): ?> <small class="muted"><?= h($why) ?></small><?php endif; ?></li>
<?php endforeach; ?></ol><?php endforeach; ?></section>

<section class="card" id="mail"><h2>Email</h2><p>Set one service in <code>config.php</code> (never in the repository): SMTP <code>mail_smtp_host</code>, <code>mail_smtp_port</code>, <code>mail_smtp_secure</code>, <code>mail_smtp_user</code>, <code>mail_smtp_pass</code>, <code>mail_from</code>; or a Google service account <code>mail_google_sa</code> + <code>mail_from</code>. Then test it on Email &amp; 2-step.</p></section>
<section class="card" id="cron"><h2>Scheduled jobs</h2><pre><?php foreach ([['*/5 * * * *', 'mail_drain'], ['* * * * *', 'task_remind'], ['*/5 * * * *', 'mv_alerts'], ['7 * * * *', 'vb_repeat'], ['13 * * * *', 'qc_alerts'], ['20 6 * * *', 'ct_alerts']] as [$w, $j]) echo h(str_pad($w, 12) . ' php ' . realpath(WN_ROOT) . '/tools/' . $j . '.php') . "\n"; ?></pre></section>

<section class="card"><h2>How access works</h2>
<ol>
  <li><b>Owner</b> — the person who installed the product. Always Super Admin; nobody can switch the login off or take the role away.</li>
  <li><b>Modules</b> — the Super Admin switches modules on for the organisation and ticks which roles may use each.</li>
  <li><b>Roles</b> — each login holds one or more roles (Users & access). Employee-only logins see only their own records.</li>
  <li><b>Per-person exceptions</b> — allow one module to someone whose roles do not open it, or deny one they do.</li>
  <li><b>Branches</b> — a login tied to branches sees only those branches; none ticked = every branch.</li>
</ol></section>

<section class="card"><h2>Modules</h2>
<?php foreach (MODULE_GROUPS as $g => $gl): ?><h3><?= h($gl) ?></h3><table><tbody>
<?php foreach (module_catalog() as $k => $m): if ($m['group'] !== $g) continue; ?>
  <tr><td><b><?= h($m['name']) ?></b></td><td><?= h($m['about']) ?></td>
  <td><span class="pill <?= h($m['status']) ?>"><?= ['built' => 'Ready', 'port' => 'Porting', 'planned' => 'Planned'][$m['status']] ?></span></td>
  <td><?= module_on($k) ? '<span class="pill on">On</span>' : '<span class="pill off">Off</span>' ?></td></tr>
<?php endforeach; ?></tbody></table><?php endforeach; ?>
<p class="muted">Full guide: <code>docs/PROJECT_GUIDE.md</code> in the repository.</p></section>
<?php ui_foot();
