<?php
// Write wishes — cards open for wishes that the login may write on (never a card about themselves), one wish each.
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
require_once WN_ROOT . '/lib/celebrate.php';
$u = module_require_self('celebrate');
$db = pdo(); $today = date('Y-m-d');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    try { $held = cel_wish_add($db, $u, (int)($_POST['id'] ?? 0), (string)($_POST['text'] ?? '')); flash($held ? 'Thank you — HR will check your wish before it shows.' : 'Thank you — your wish is on the card.'); }
    catch (Throwable $e) { flash($e->getMessage(), 'err'); }
    redirect('wishes.php');
}
$cards = cel_wish_cards($db, $u, $today);
ui_head('Write wishes', $u, 'celebrate'); ?>
<div class="card"><h2>Write wishes</h2><p class="muted">Colleagues celebrating now. Your wish goes on their card; you can write one per card.</p></div>
<?php foreach ($cards as $c): ?><div class="card"><h3><?= h(cel_headline($c)) ?>, <?= h($c['person_name']) ?></h3><p class="muted"><?= h(date('j F', strtotime($c['on_day']))) ?> · open until <?= h((string)$c['wishes_till']) ?></p>
<?php if ($c['my_wish'] !== null): ?><p>Your wish: <?= h($c['my_wish']) ?></p><?php else: ?><form method="post" class="row" style="flex-wrap:wrap"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input name="text" maxlength="<?= CEL_WISH_MAX ?>" required placeholder="Your wish" style="flex:1;min-width:220px"><button class="btn sm">Send</button></form><?php endif; ?></div><?php endforeach; ?>
<?php if (!$cards): ?><div class="card muted">No celebrations open for wishes right now.</div><?php endif; ?>
<?php ui_foot();
