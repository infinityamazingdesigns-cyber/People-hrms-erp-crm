<?php
// Family & nomination declaration to print and sign: the person's own, or one kept by HR (?e=). ?blank=1 = to fill by hand.
declare(strict_types=1);
require __DIR__ . '/../../lib/bootstrap.php';
require_once WN_ROOT . '/lib/family.php';
require_once WN_ROOT . '/lib/payroll.php';
$u = module_require_self('family');
$db = pdo(); $eid = (int)($_GET['e'] ?? 0); $blank = isset($_GET['blank']);
if ($eid) { $e = fam_emp($db, $eid); if (!module_allowed($u, 'family') || !fam_may($u, $e)) $e = null; }
else $e = (string)($u['emp_code'] ?? '') !== '' ? emp_by_code($db, (string)$u['emp_code']) : null;
$v = $e ? fam_now($db, (int)$e['id']) : null;
if (!$e || (!$v && !$blank)) { http_response_code(404); exit('Not found'); }
if (!$blank) audit((int)$u['id'], 'fam_print', '#' . (int)$v['id'] . ($eid ? '' : ' own'));
$W = fam_words(fam_settings(), pay_pack()); $logo = org('logo');
$dt = fn($x) => $x ? date(org('date_format') ?: 'd M Y', strtotime((string)$x)) : '';
$br = array_column(branches(false), 'name', 'id')[$e['branch_id']] ?? '';
header('Cache-Control: no-store');
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= h('Family and nominations · ' . $e['name']) ?></title>
<style>
@page{size:A4;margin:14mm}body{font:13px/1.45 Arial,Helvetica,sans-serif;color:#111;background:#fff;max-width:760px;margin:20px auto;padding:0 14px}
.lh{display:flex;gap:14px;align-items:center;border-bottom:2px solid #111;padding-bottom:10px;margin-bottom:12px}.lh img{max-height:50px}.lh b{font-size:17px;display:block}.lh small{color:#444}
h1{font-size:18px;margin:0}h3{font-size:13px;margin:16px 0 4px}.sub{color:#444;margin:2px 0 12px}table{width:100%;border-collapse:collapse}th,td{border:1px solid #aaa;padding:5px 6px;text-align:left;vertical-align:top;font-size:12px;overflow-wrap:anywhere}th{background:#f1f1f1}tr{break-inside:avoid}
.kv th{width:18%}.kv td{width:32%}.sig{display:flex;gap:30px;margin-top:44px;break-inside:avoid}.sig div{flex:1;border-top:1px solid #111;padding-top:4px}
.bar{margin-bottom:14px}@media print{.bar{display:none}body{margin:0;padding:0;max-width:none}}
@media screen and (max-width:640px){.fam-t thead{display:none}.fam-t tr{display:block;margin-bottom:8px}.fam-t td{display:block;border-bottom:0}.fam-t td:last-child{border-bottom:1px solid #aaa}.fam-t td::before{content:attr(data-l) ": ";font-weight:bold}.kv th,.kv td{display:block;width:auto}}
</style></head><body>
<div class="bar"><button onclick="print()">Print / save as PDF</button></div>
<div class="lh"><?php if ($logo !== '' && str_starts_with($logo, 'data:image/')): ?><img src="<?= h($logo) ?>" alt=""><?php endif; ?><div><b><?= h(org('legal_name') ?: org('name')) ?></b><small><?= h(org('address')) ?></small></div></div>
<h1>Family and nomination declaration</h1><?php if ($W['heading'] !== FAM_TEXT['heading']): ?><p class="sub"><?= h($W['heading']) ?></p><?php endif; ?>
<table class="kv"><tr><th>Name</th><td><?= h($e['name']) ?></td><th>Employee code</th><td><?= h($e['code']) ?></td></tr><tr><th>Designation</th><td><?= h($e['designation']) ?></td><th>Department</th><td><?= h($e['department']) ?></td></tr>
<tr><th>Branch</th><td><?= h($br) ?></td><th>Date of joining</th><td><?= h($dt($e['doj'])) ?></td></tr></table>
<?= fam_tables_html($v ?? ['family' => [], 'nominees' => []], $dt, $blank) ?>
<p><?= h($W['declaration']) ?></p>
<div class="sig"><div>Employee's signature and date</div><div>Checked by HR — name, signature and date</div></div>
</body></html>
