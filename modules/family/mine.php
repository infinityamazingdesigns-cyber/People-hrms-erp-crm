<?php
// My family & nominees — only the login's own record (by its linked employee code): read it, confirm it, or ask for a correction.
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
require_once WN_ROOT . '/lib/family.php';
$u = module_require_self('family');
$db = pdo(); $code = (string)($u['emp_code'] ?? ''); $e = $code !== '' ? emp_by_code($db, $code) : null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    try { $ok = ($_POST['a'] ?? '') === 'ok'; fam_answer($db, $u, (int)($_POST['ver'] ?? 0), $ok, (string)($_POST['note'] ?? '')); flash($ok ? 'Confirmed. Thank you.' : 'Sent to HR.'); }
    catch (Throwable $x) { flash($x->getMessage(), 'err'); }
    redirect('mine.php');
}
$dt = fn($v) => $v ? date(org('date_format') ?: 'd M Y', strtotime((string)$v)) : '';
ui_head('My family & nominees', $u, 'family'); ?>
<section class="card"><h2>My family & nominees</h2>
<?php if (!$e): ?><p>Your login is not linked to an employee record yet — ask HR.</p>
<?php elseif (!($v = fam_now($db, (int)$e['id']))): ?><p>HR has nothing on file for you yet. Print the blank form, fill it in and give it to HR.</p><a class="btn sm" href="print.php?blank=1" target="_blank">Print a blank form</a>
<?php else: ?><p class="muted">This is what HR holds for you.</p><?= fam_tables_html($v, $dt) ?>
<?php if ($v['answer'] === 'ok'): ?><p><span class="pill on">You confirmed this on <?= h($dt($v['answered_at'])) ?></span></p>
<?php elseif ($v['answer'] === 'wrong'): ?><p class="note">You asked HR for a correction on <?= h($dt($v['answered_at'])) ?>: <?= h($v['answer_note']) ?></p><?php endif; ?>
<div class="row" style="flex-wrap:wrap"><?php if ($v['answer'] !== 'ok'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="ver" value="<?= (int)$v['id'] ?>"><button class="btn" name="a" value="ok">These details are correct</button></form><?php endif; ?>
<a class="btn ghost" href="print.php" target="_blank">Print the declaration</a></div>
<details><summary><?= $v['answer'] === 'ok' ? 'Something has changed' : 'Something is wrong or missing' ?></summary><form method="post"><?= csrf_field() ?><input type="hidden" name="ver" value="<?= (int)$v['id'] ?>">
<label>What should HR change? <textarea name="note" rows="3" maxlength="500" required></textarea></label><button class="btn sm" name="a" value="wrong">Send to HR</button></form></details>
<?php endif; ?></section>
<?php ui_foot();
