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
<style>.gl-bar{height:8px;border-radius:6px;background:#E6E9EF;overflow:hidden;margin:6px 0 14px}.gl-bar i{display:block;height:100%;background:#1F8A4C}
.gl-sec{display:grid;grid-template-columns:repeat(auto-fill,minmax(340px,1fr));gap:12px}.gl-sec section{margin:0}
.gl-li{display:grid;grid-template-columns:22px 1fr auto;gap:8px;padding:8px 0;border-top:1px solid #EEF0F3;align-items:start}.gl-li:first-of-type{border-top:0}
.gl-i{width:20px;height:20px;border-radius:50%;display:grid;place-items:center;font-size:12px;font-weight:700;border:2px solid #C5CBD6;color:#6B7486}
.gl-li.ok .gl-i{background:#1F8A4C;border-color:#1F8A4C;color:#fff}.gl-li.unk .gl-i{border-style:dashed}.gl-li.ok .gl-t{color:#5A6372}
.gl-w{display:block;font-size:12.5px;color:#6B7486;margin-top:2px}.gl-d{font-size:12px;color:#5A6372;white-space:nowrap}</style>
<section class="card"><h2>Go-live checklist · <?= $done ?> of <?= $total ?> done</h2>
<div class="gl-bar" role="progressbar" aria-valuemin="0" aria-valuemax="<?= $total ?>" aria-valuenow="<?= $done ?>"><i style="width:<?= $total ? round($done * 100 / $total) : 0 ?>%"></i></div>
<p class="muted">Each line closes by itself once the step is done. Open goes straight to where it is done.<?= $done === $total ? ' <b>Everything is ready.</b>' : '' ?></p></section>
<div class="gl-sec"><?php foreach ($S as $sec => $rows): $sd = count(array_filter($rows, fn($r) => $r[1] === true)); ?>
<section class="card"><h3><?= h($sec) ?> <small class="muted"><?= $sd ?> / <?= count(array_filter($rows, fn($r) => $r[1] !== null)) ?></small></h3>
<?php foreach ($rows as $r): [$label, $ok, $href, $why] = $r; $detail = $r[4] ?? ''; ?>
  <div class="gl-li <?= $ok ? 'ok' : ($ok === null ? 'unk' : '') ?>"><span class="gl-i" aria-hidden="true"><?= $ok ? '✓' : ($ok === null ? '?' : '') ?></span>
  <span class="gl-t"><?= h($label) ?><?= $ok === null ? ' <small class="muted">(cannot tell from here)</small>' : '' ?><?php if (!$ok): ?><span class="gl-w"><?= h($why) ?></span><?php endif; ?></span>
  <span><?php if ($detail !== ''): ?><span class="gl-d"><?= h($detail) ?></span> <?php endif; ?><?php if (!$ok && $href !== ''): ?><a class="btn sm" href="<?= h($href) ?>">Open</a><?php endif; ?></span></div>
<?php endforeach; ?></section><?php endforeach; ?></div>

<section class="card" id="mail"><h2>Email</h2><p>Set one service in <code>config.php</code> (never in the repository): SMTP <code>mail_smtp_host</code>, <code>mail_smtp_port</code>, <code>mail_smtp_secure</code>, <code>mail_smtp_user</code>, <code>mail_smtp_pass</code>, <code>mail_from</code>; or a Google service account <code>mail_google_sa</code> + <code>mail_from</code>. Then test it on Email &amp; 2-step.</p></section>
<section class="card" id="cron"><h2>Background jobs</h2><p>Reminders, alerts and the email outbox run by themselves after pages — no cron needed. See <a href="jobs.php">Background jobs</a>.
An optional cron line runs them on time even when nobody is using the site:</p><pre><?= h('* * * * *    php ' . realpath(WN_ROOT) . '/tools/jobs.php') ?></pre></section>
<section class="card" id="backup"><h2>Backup</h2><p>Any time: <a href="backup.php">Backup &amp; restore</a> downloads an encrypted backup of everything (and restores one, with Undo). Every night, on the server (keeps 30 days; the database, config.php with the sealing key, and uploads). Keep a copy off the server.</p>
<pre><?= h('30 2 * * *   sh ' . realpath(WN_ROOT) . '/deploy/backup.sh ' . realpath(WN_ROOT) . ' /path/to/backups') ?></pre></section>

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
