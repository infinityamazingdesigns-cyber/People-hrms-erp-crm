<?php
// Public: a celebration card by its private link. Shows the card and the wishes HR has let show — never a code, an age,
// a contact or anything else. Throttled on bad links; not indexed, not framed.
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
require_once WN_ROOT . '/lib/celebrate.php';
module_public('celebrate');
header('X-Robots-Tag: noindex'); header('X-Frame-Options: DENY'); header('Cache-Control: no-store'); header('Referrer-Policy: no-referrer');
$db = pdo(); $ip = (string)($_SERVER['REMOTE_ADDR'] ?? ''); $r = ['state' => 'bad'];
if (ip_throttled($db, 'cel:' . $ip)) $r = ['state' => 'busy'];
else { $r = cel_link_open($db, (string)($_GET['t'] ?? ''), date('Y-m-d')); if ($r['state'] === 'bad') ip_fail($db, 'cel:' . $ip); }
$b = wn_base(); $org = (string)org('name');
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title><?= h($org !== '' ? $org : 'A card for you') ?></title><link rel="stylesheet" href="<?= $b ?>assets/app.css?v=<?= h(WN_VERSION) ?>"><link rel="stylesheet" href="<?= $b ?>assets/celebrate.css?v=<?= h(WN_VERSION) ?>"></head>
<body><main class="cel-public">
<?php if ($r['state'] === 'ok'): ?><div class="cel-stage" data-cel="<?= h(json_encode(cel_view($r['card'], $org, $r['wishes']))) ?>"></div><script src="<?= $b ?>assets/celebrate.js?v=<?= h(WN_VERSION) ?>"></script>
<?php else: ?><div class="card" style="max-width:420px"><h2>This card is not available</h2><p><?= h(['expired' => 'The link has ended.', 'withdrawn' => 'The link was withdrawn.', 'archived' => 'The card is no longer shared.', 'busy' => 'Too many tries. Please wait a few minutes.'][$r['state']] ?? 'Check the link you were sent.') ?></p></div><?php endif; ?>
</main></body></html>
