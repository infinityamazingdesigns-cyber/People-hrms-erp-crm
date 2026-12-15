<?php
// Celebration cards — coming up (birthdays and work anniversaries), the card studio (design, opening, effect, message,
// live preview, download), private links, wishes from colleagues (show / hide), all cards, settings.
// Rules in lib/celebrate.php; drawing in assets/celebrate.js (in the browser — nothing is uploaded).
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
require_once WN_ROOT . '/lib/celebrate.php';
$u = module_require('celebrate');
$db = pdo(); $S = cel_settings(); $scope = cel_scope($u); $uid = (int)$u['id']; $today = date('Y-m-d');
$view = (string)($_GET['view'] ?? 'upcoming'); $id = (int)($_GET['id'] ?? 0);
$super = (bool)array_intersect(user_roles($uid, !empty($u['is_owner'])), ['SUPERADMIN', 'HRMANAGER']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf(); $a = (string)($_POST['a'] ?? ''); $pid = (int)($_POST['id'] ?? 0); $to = '?view=card&id=' . $pid;
    try {
        switch ($a) {
            case 'save': $nid = cel_save($db, $u, $pid, $_POST); flash('Card saved.'); $to = '?view=card&id=' . $nid; break;
            case 'link': $t = cel_link_make($db, $u, $pid); $_SESSION['cel_new_link'] = [$pid, $t]; flash('Link made — copy it now; it is shown only once.'); break;
            case 'unlink': $to = '?view=card&id=' . cel_link_withdraw($db, $u, $pid); flash('Link withdrawn.'); break;
            case 'archive': cel_archive($db, $u, $pid, (string)($_POST['reason'] ?? '')); flash('Card archived.'); $to = '?view=cards'; break;
            case 'wish_show': case 'wish_hide': $to = '?view=card&id=' . cel_wish_set($db, $u, $pid, $a === 'wish_show'); flash('Saved.'); break;
            case 'settings':
                if (!$super) throw new RuntimeException('Your role cannot do this.');
                $st = module_states()['celebrate'] ?? [];
                $db->prepare('INSERT INTO module_state (module_key, enabled, roles, settings, updated_by) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE settings = VALUES(settings), updated_by = VALUES(updated_by)')
                   ->execute(['celebrate', 1, implode(',', ($st['roles'] ?? []) ?: module_roles('celebrate')), json_encode(cel_settings_check($_POST)), $uid]);
                audit($uid, 'module_settings', 'celebrate'); flash('Settings saved.'); $to = '?view=settings'; break;
            default: throw new RuntimeException('Unknown action.');
        }
    } catch (Throwable $e) { flash($e->getMessage(), 'err'); if ($a === 'save') { $_SESSION['cel_form'] = $_POST; $to = $pid ? '?view=card&id=' . $pid : '?view=card'; } }
    redirect('index.php' . $to);
}
$b = wn_base(); $org = (string)org('name');
$opts = fn(array $o, string $c = '') => implode('', array_map(fn($k, $l) => '<option value="' . h((string)$k) . '"' . ((string)$k === $c ? ' selected' : '') . '>' . h(is_array($l) ? $l['label'] : (string)$l) . '</option>', array_keys($o), $o));
$hid = fn(string $a, int $i = 0) => csrf_field() . '<input type="hidden" name="a" value="' . $a . '"><input type="hidden" name="id" value="' . $i . '">';
$tab = fn(string $v, string $l) => ' <a class="btn sm' . ($view === $v ? '' : ' ghost') . '" href="?view=' . $v . '">' . h($l) . '</a>';
$ago = fn(int $n) => $n === 0 ? 'Today' : ($n === 1 ? 'Tomorrow' : "In $n days");
ui_head('Celebration cards', $u, 'celebrate'); ?>
<link rel="stylesheet" href="<?= $b ?>assets/celebrate.css?v=<?= h(WN_VERSION) ?>">
<nav class="row" style="flex-wrap:wrap"><?= $tab('upcoming', 'Coming up') . $tab('card', 'New card') . $tab('cards', 'All cards') ?><?php if ($super): ?><?= $tab('settings', 'Settings') ?><?php endif; ?> <a class="btn sm ghost" href="wishes.php">Write wishes</a></nav>

<?php if ($view === 'upcoming'): $up = cel_upcoming(cel_people($db, $scope), $today, (int)$S['days_ahead']); $live = cel_live_map($db); ?>
<div class="card"><h2>Coming up — next <?= (int)$S['days_ahead'] ?> days</h2><table><tr><th>When</th><th>Person</th><th>Occasion</th><th>Card</th></tr>
<?php foreach ($up as $e): $k = cel_live_key($e['code'], $e['occasion'], $e['on']); $cid = $live[$k] ?? 0; ?><tr><td><?= h($ago($e['in'])) ?><div class="muted"><?= h(date('j M', strtotime($e['on']))) ?></div></td><td><?= h($e['name']) ?><div class="muted"><?= h(trim($e['designation'] . ' · ' . $e['dept'], ' ·')) ?></div></td><td><?= h(CEL_OCCASIONS[$e['occasion']]) ?><?= $e['years'] ? ' · ' . (int)$e['years'] . ' years' : '' ?></td>
<td><?= $cid ? '<a class="btn sm ghost" href="?view=card&id=' . $cid . '">Open card</a>' : '<a class="btn sm" href="?view=card&' . h(http_build_query(['occasion' => $e['occasion'], 'code' => $e['code'], 'on' => $e['on'], 'years' => $e['years']])) . '">Make card</a>' ?></td></tr><?php endforeach; ?>
<?php if (!$up): ?><tr><td colspan="4" class="muted">Nothing coming up. Dates come from the employee list (date of birth, date of joining).</td></tr><?php endif; ?></table></div>

<?php elseif ($view === 'card'):
    $c = $id ? cel_get($db, $id) : null;
    if ($id && (!$c || !cel_in($scope, $c['branch_id'] !== null ? (int)$c['branch_id'] : null))): ?><div class="card">Card not found.</div><?php else:
    $f = $_SESSION['cel_form'] ?? null; unset($_SESSION['cel_form']);
    if (!$c) {
        $p = null; $code = (string)($_GET['code'] ?? '');
        if ($code !== '') { $q = $db->prepare('SELECT code, name, branch_id FROM employee WHERE code = ?'); $q->execute([$code]); $p = $q->fetch() ?: null; if ($p && !cel_in($scope, $p['branch_id'] !== null ? (int)$p['branch_id'] : null)) $p = null; }
        $occ = isset(CEL_OCCASIONS[$_GET['occasion'] ?? '']) ? (string)$_GET['occasion'] : 'birthday';
        $c = ['id' => 0, 'occasion' => $occ, 'emp_code' => $p['code'] ?? '', 'person_name' => $p['name'] ?? '', 'on_day' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['on'] ?? '')) ? $_GET['on'] : $today,
              'years' => max(1, (int)($_GET['years'] ?? 1)), 'title' => '', 'design' => 'navy', 'opening' => 'fold', 'effect' => $occ === 'birthday' ? 'balloons' : 'confetti',
              'message' => CEL_TEMPLATES[$occ][0], 'signed' => $S['signed'], 'wishes_open' => 1, 'archived_at' => null, 'wishes_till' => null];
    }
    if ($f) $c = array_replace($c, array_intersect_key($f, $c), ['wishes_open' => !empty($f['wishes_open']) ? 1 : 0]);
    $people = cel_people($db, $scope); ?>
<div class="cel-studio">
<form method="post" class="card" id="celForm"><?= $hid('save', (int)$c['id']) ?><h2><?= $c['id'] ? 'Card' : 'New card' ?><?= $c['archived_at'] ? ' (archived)' : '' ?></h2>
<p class="row" style="flex-wrap:wrap"><label>Occasion <select name="occasion" id="celOcc"><?= $opts(CEL_OCCASIONS, (string)$c['occasion']) ?></select></label>
<label>Day <input type="date" name="on_day" value="<?= h((string)$c['on_day']) ?>" required></label>
<label id="celYearsL">Years <input name="years" size="3" value="<?= (int)$c['years'] ?>"></label>
<label id="celTitleL">Title <input name="title" value="<?= h((string)$c['title']) ?>" placeholder="e.g. Promotion"></label></p>
<p class="row" style="flex-wrap:wrap"><label>From the employee list <select name="emp_code" id="celWho"><option value="">— not on the list —</option><?php foreach ($people as $p): ?><option value="<?= h($p['code']) ?>" data-name="<?= h($p['name']) ?>"<?= $p['code'] === $c['emp_code'] ? ' selected' : '' ?>><?= h($p['name'] . ($p['department'] !== '' ? ' · ' . $p['department'] : '')) ?></option><?php endforeach; ?></select></label>
<label>Name on the card <input name="person_name" id="celName" value="<?= h((string)$c['person_name']) ?>" required></label></p>
<p class="row" style="flex-wrap:wrap"><label>Design <select name="design"><?= $opts(CEL_DESIGNS, (string)$c['design']) ?></select></label><label>Opening <select name="opening"><?= $opts(CEL_OPENINGS, (string)$c['opening']) ?></select></label><label>Effect <select name="effect"><?= $opts(CEL_EFFECTS, (string)$c['effect']) ?></select></label></p>
<p><label>Message ({first} = first name<span id="celYearsHint">, {years} = years</span>)<br><textarea name="message" rows="4" style="width:100%" required><?= h((string)$c['message']) ?></textarea></label></p>
<p class="row" style="flex-wrap:wrap" id="celTpl"></p>
<p><label>Signed by<br><textarea name="signed" rows="2" style="width:100%"><?= h((string)$c['signed']) ?></textarea></label></p>
<p><label><input type="checkbox" name="wishes_open" value="1"<?= (int)$c['wishes_open'] ? ' checked' : '' ?>> Colleagues may add wishes (until <?= (int)$S['wish_days'] ?> days after the day)</label></p>
<?php if (!$c['archived_at']): ?><button class="btn">Save card</button><?php endif; ?></form>
<div><div class="cel-stage" id="celStage"></div><p class="muted">The picture is made in your browser; nothing is uploaded.</p></div>
</div>
<script>window.CEL_D=<?= json_encode(['designs' => CEL_DESIGNS, 'tpl' => CEL_TEMPLATES, 'org' => $org], JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<script src="<?= $b ?>assets/celebrate.js?v=<?= h(WN_VERSION) ?>"></script>
<script>(function(){var f=document.getElementById("celForm"),D=window.CEL_D,st=document.getElementById("celStage"),t;
function first(n){var w=(n||"").trim().split(/\s+/);while(w.length&&/^(mr|mrs|ms|miss|dr|er|shri|smt)\.?$/i.test(w[0]))w.shift();return w[0]||n;}
function v(){var o=f.occasion.value,y=+f.years.value||1,d=D.designs[f.design.value];var head=o==="birthday"?"Happy Birthday":o==="work"?"Happy Work Anniversary":(f.title.value||"Congratulations");
return{headline:head,name:f.person_name.value,years:o==="work"?y:0,message:f.message.value.split("{first}").join(first(f.person_name.value)).split("{years}").join(y+(y===1?" year":" years")),signed:f.signed.value,org:D.org,design:{key:f.design.value,bg:d.bg,ink:d.ink,accent:d.accent},opening:f.opening.value,effect:f.effect.value,occasion:o,wishes:[]};}
function show(){var o=f.occasion.value;document.getElementById("celYearsL").style.display=o==="work"?"":"none";document.getElementById("celYearsHint").style.display=o==="work"?"":"none";document.getElementById("celTitleL").style.display=o==="other"?"":"none";
var tp=document.getElementById("celTpl");tp.innerHTML="";(D.tpl[o]||[]).forEach(function(s,i){var b=document.createElement("button");b.type="button";b.className="btn sm ghost";b.textContent="Wording "+(i+1);b.title=s;b.onclick=function(){f.message.value=s;draw();};tp.appendChild(b);});}
function draw(){clearTimeout(t);t=setTimeout(function(){CEL.mount(st,v());},250);}
document.getElementById("celWho").onchange=function(){var o=this.selectedOptions[0];if(o&&o.dataset.name)f.person_name.value=o.dataset.name;draw();};
f.addEventListener("input",draw);f.addEventListener("change",function(){show();draw();});show();CEL.mount(st,v());})();</script>
<?php if ($c['id']): $links = cel_links($db, (int)$c['id']); $nl = $_SESSION['cel_new_link'] ?? null; unset($_SESSION['cel_new_link']); $ws = cel_wishes($db, (int)$c['id']); ?>
<div class="card"><h3>Private links</h3>
<?php if ($nl && (int)$nl[0] === (int)$c['id']): $url = wn_site_url() . 'modules/celebrate/greet.php?t=' . $nl[1]; ?><p><input readonly value="<?= h($url) ?>" style="width:100%" onclick="this.select()" id="celLink"> <button class="btn sm" type="button" onclick="navigator.clipboard&&navigator.clipboard.writeText(document.getElementById('celLink').value)">Copy</button> <a class="btn sm ghost" target="_blank" rel="noopener" href="https://wa.me/?text=<?= h(rawurlencode($url)) ?>">Share on WhatsApp</a></p><?php endif; ?>
<table class="no-tools"><tr><th>Made</th><th>Ends</th><th>Opened</th><th></th></tr><?php foreach ($links as $l): $stt = cel_link_state($l, $c, $today); ?><tr><td><?= h(substr($l['created_at'], 0, 16)) ?></td><td><?= h($l['expires']) ?></td><td><?= (int)$l['views'] ?> times</td><td><?= $stt === 'ok' ? '<form method="post">' . $hid('unlink', (int)$l['id']) . '<button class="btn sm ghost">Withdraw</button></form>' : h(['expired' => 'Ended', 'withdrawn' => 'Withdrawn', 'archived' => 'Card archived'][$stt]) ?></td></tr><?php endforeach; ?>
<?php if (!$links): ?><tr><td colspan="4" class="muted">No links yet.</td></tr><?php endif; ?></table>
<?php if (!$c['archived_at']): ?><form method="post"><?= $hid('link', (int)$c['id']) ?><button class="btn sm">Make a private link</button> <span class="muted">Ends after <?= (int)$S['link_days'] ?> days; only a hash of it is kept.</span></form><?php endif; ?></div>
<div class="card"><h3>Wishes (<?= count($ws) ?>)</h3><?= cel_wishes_open($c, $today) ? '<p class="muted">Open for wishes until ' . h((string)$c['wishes_till']) . '.</p>' : '<p class="muted">Closed for wishes.</p>' ?>
<table class="no-tools"><tr><th>From</th><th>Wish</th><th>State</th><th></th></tr><?php foreach ($ws as $w): ?><tr><td><?= h($w['author']) ?></td><td><?= h($w['text']) ?></td><td><?= (int)$w['held'] ? '<b>Waiting (flagged word)</b>' : ((int)$w['shown'] ? 'Shown' : 'Hidden') ?></td>
<td><form method="post"><?= $hid((int)$w['shown'] && !(int)$w['held'] ? 'wish_hide' : 'wish_show', (int)$w['id']) ?><button class="btn sm ghost"><?= (int)$w['shown'] && !(int)$w['held'] ? 'Hide' : 'Show' ?></button></form></td></tr><?php endforeach; ?>
<?php if (!$ws): ?><tr><td colspan="4" class="muted">No wishes yet.</td></tr><?php endif; ?></table></div>
<?php if (!$c['archived_at']): ?><form method="post" class="card row"><?= $hid('archive', (int)$c['id']) ?><input name="reason" placeholder="Why archive" required><button class="btn sm ghost">Archive card</button><span class="muted">Its links stop opening.</span></form><?php endif; ?>
<?php endif; endif; ?>

<?php elseif ($view === 'cards'): $arch = isset($_GET['archived']); $rows = cel_cards($db, $scope, $arch); ?>
<div class="card"><h2><?= $arch ? 'Archived cards' : 'Cards' ?></h2><table><tr><th>Day</th><th>Person</th><th>Occasion</th><th>Design</th><th>Wishes</th><?= $arch ? '<th>Reason</th>' : '' ?></tr>
<?php foreach ($rows as $r): ?><tr><td><?= h($r['on_day']) ?></td><td><a href="?view=card&id=<?= (int)$r['id'] ?>"><?= h($r['person_name']) ?></a></td><td><?= h(CEL_OCCASIONS[$r['occasion']] ?? '') ?></td><td><?= h(CEL_DESIGNS[$r['design']]['label'] ?? '') ?></td><td><?= (int)$r['n_wishes'] ?></td><?= $arch ? '<td>' . h($r['archive_reason']) . '</td>' : '' ?></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="6" class="muted">No cards.</td></tr><?php endif; ?></table><p><a href="?view=cards<?= $arch ? '' : '&archived=1' ?>"><?= $arch ? 'Show current cards' : 'Show archived cards' ?></a></p></div>

<?php elseif ($view === 'settings' && $super): ?>
<form method="post" class="card"><?= $hid('settings') ?><h2>Celebration card settings</h2>
<p class="row" style="flex-wrap:wrap"><label>Show what is coming up in the next (days) <input name="days_ahead" size="3" value="<?= (int)$S['days_ahead'] ?>"></label><label>Private links end after (days) <input name="link_days" size="3" value="<?= (int)$S['link_days'] ?>"></label><label>Wishes stay open after the day (days) <input name="wish_days" size="3" value="<?= (int)$S['wish_days'] ?>"></label></p>
<p><label>Default "signed by"<br><input name="signed" style="width:100%" value="<?= h($S['signed']) ?>"></label></p>
<p><label>Words that hold a wish for HR to check (one per line)<br><textarea name="flag_words" rows="5" cols="30"><?= h($S['flag_words']) ?></textarea></label></p><button class="btn">Save</button></form>
<?php else: ?><div class="card">Your role does not see this.</div><?php endif; ?>
<?php ui_foot();
