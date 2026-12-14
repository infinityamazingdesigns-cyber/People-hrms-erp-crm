<?php
// Purchase — vendor invoices, 3-way match and payments (ported from the reference build's purchase bills).
// A vendor invoice is booked against issued order lines of that vendor. The match compares, per line, the invoice rate
// with the order rate and the invoiced quantity (with earlier invoices of that line) with the quantity the quality check
// accepted. A difference is a flag, never a block — Accounts decides. The due date is the invoice date + the vendor's
// credit days; a vendor marked as a small business is capped at the organisation's legal limit (setting `sb_days`,
// 0 = no cap). Payments close the invoice; a void reopens it. Nothing is deleted: invoices are cancelled and payments
// voided with a reason; every write goes to pur_log and the chained `pur_` audit. With an Approval matrix rule for
// purchase invoices, payment waits until the rule's approvers clear the invoice.
declare(strict_types=1);
require_once __DIR__ . '/purchase.php';

const PUR_INV_STATUS = ['open' => 'Open', 'paid' => 'Paid', 'cancelled' => 'Cancelled'];
const PUR_MATCH_LABELS = ['ok' => 'Matched', 'rate' => 'Rate differs', 'qty' => 'Over the accepted quantity', 'mixed' => 'Rate and quantity differ', 'open' => 'Waiting for receipt / check'];

/* ---------------- pure ---------------- */

/** Credit days and due date. A small-business vendor is capped at $sbDays when that is set (>0). */
function pur_inv_due(?int $payDays, bool $smallBiz, string $invDate, int $sbDays): array {
    $days = $payDays === null ? null : max(0, $payDays);
    $capped = false;
    if ($smallBiz && $sbDays > 0 && ($days === null || $days > $sbDays)) { $days = $sbDays; $capped = true; }
    $due = $days !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $invDate) ? date('Y-m-d', strtotime("$invDate +$days days")) : null;
    return ['days' => $days, 'due' => $due, 'capped' => $capped];
}

/** 3-way match of one line. $orderRate null = not tied to an order (open); $accepted null = nothing checked yet. */
function pur_match_calc(float $invQty, float $invRate, ?float $orderRate, ?float $accepted, float $alreadyInv, float $tol): array {
    if ($orderRate === null) return ['state' => 'open', 'rate_diff' => 0.0, 'over' => 0.0];
    $diff = round($invRate - $orderRate, 2);
    $rateBad = abs($diff) > $tol + 0.0001;
    $over = $accepted === null ? 0.0 : max(0.0, round($invQty + $alreadyInv - $accepted, 3));
    $qtyBad = $accepted !== null && $over > 0.0005;
    $state = $rateBad && $qtyBad ? 'mixed' : ($rateBad ? 'rate' : ($qtyBad ? 'qty' : ($accepted === null ? 'open' : 'ok')));
    return ['state' => $state, 'rate_diff' => $diff, 'over' => $over];
}
/** Worst state across lines: mixed > rate / qty (both = mixed) > open > ok. */
function pur_match_roll(array $states): string {
    if (!$states) return 'open';
    $has = fn($s) => in_array($s, $states, true);
    if ($has('mixed') || ($has('rate') && $has('qty'))) return 'mixed';
    foreach (['rate', 'qty', 'open'] as $s) if ($has($s)) return $s;
    return 'ok';
}
function pur_inv_overdue(?string $due, string $today, bool $paid): bool { return !$paid && $due !== null && $due !== '' && $due < $today; }
function pur_match_label(string $s): string { return PUR_MATCH_LABELS[$s] ?? $s; }
/** Payment modes from the settings text (one per line); always at least one. */
function pur_pay_modes(array $S): array { $m = crm_lines((string)($S['pay_modes'] ?? '')); return $m ?: ['Bank transfer']; }
/** Does this mode need a reference (transfer id, cheque no.)? Cash and adjustments do not. */
function pur_pay_needs_ref(string $mode): bool { return !preg_match('/\b(cash|adjust|adjusted|debit note)\b/i', $mode); }

/* ---------------- rights ---------------- */

/** inv = may book / cancel invoices (accounts roles or a buyer); pay = may record / void payments (accounts roles). */
function pur_inv_rights(array $u): array {
    $R = pur_rights($u); $S = pur_settings(); $r = user_roles((int)$u['id'], !empty($u['is_owner']));
    $acc = $R['admin'] || (bool)array_intersect($r, (array)$S['pay_roles']);
    return ['inv' => $acc || $R['buyer'], 'pay' => $acc, 'see' => $acc || $R['see']];
}

/* ---------------- reads ---------------- */

function pur_inv_paid(PDO $db, int $id): float {
    $s = $db->prepare("SELECT COALESCE(SUM(amount), 0) FROM pur_inv_pay WHERE inv_id = ? AND void_at IS NULL"); $s->execute([$id]);
    return round((float)$s->fetchColumn(), 2);
}
/** Issued order lines of one vendor in the login's branches: order rate, accepted quantity (checked receipts), already invoiced. */
function pur_inv_open_lines(PDO $db, array $u, int $vendorId): array {
    $brs = pur_branches($u); if (!$brs) return [];
    $s = $db->prepare("SELECT l.id, l.order_id, l.line_no, l.item, l.uom, l.qty, l.rate, l.tax_pct, l.qty_recv, o.no AS order_no, o.branch_id, o.d AS order_d,
            (SELECT COALESCE(SUM(g.acc_qty), 0) FROM pur_grn g WHERE g.order_line_id = l.id AND g.status = 'done') AS acc,
            (SELECT COUNT(*) FROM pur_grn g WHERE g.order_line_id = l.id AND g.status = 'done') AS checks,
            (SELECT COALESCE(SUM(il.qty), 0) FROM pur_inv_line il JOIN pur_inv i ON i.id = il.inv_id WHERE il.order_line_id = l.id AND il.active = 1 AND i.status <> 'cancelled') AS invoiced
        FROM pur_order_line l JOIN pur_order o ON o.id = l.order_id
        WHERE o.status = 'issued' AND o.vendor_id = ? AND l.active = 1 ORDER BY o.d DESC, o.id DESC, l.line_no LIMIT 300");
    $s->execute([$vendorId]);
    return array_values(array_filter($s->fetchAll(), fn($l) => isset($brs[(int)$l['branch_id']])));
}
/** Live match of an invoice (reads order lines and receipts; writes nothing). */
function pur_inv_match(PDO $db, int $id, float $tol): array {
    $s = $db->prepare('SELECT * FROM pur_inv_line WHERE inv_id = ? AND active = 1 ORDER BY line_no'); $s->execute([$id]);
    $out = ['state' => 'open', 'lines' => [], 'notes' => []]; $states = [];
    $ol = $db->prepare('SELECT rate FROM pur_order_line WHERE id = ?');
    $acc = $db->prepare("SELECT COALESCE(SUM(acc_qty), 0), COUNT(*) FROM pur_grn WHERE order_line_id = ? AND status = 'done'");
    $prev = $db->prepare("SELECT COALESCE(SUM(il.qty), 0) FROM pur_inv_line il JOIN pur_inv i ON i.id = il.inv_id WHERE il.order_line_id = ? AND il.active = 1 AND i.status <> 'cancelled' AND il.inv_id <> ?");
    foreach ($s->fetchAll() as $l) {
        $ol->execute([(int)$l['order_line_id']]); $r = $ol->fetchColumn(); $orate = $r === false ? null : (float)$r;
        $acc->execute([(int)$l['order_line_id']]); [$a, $n] = $acc->fetch(PDO::FETCH_NUM); $accepted = (int)$n ? (float)$a : null;
        $prev->execute([(int)$l['order_line_id'], $id]); $already = (float)$prev->fetchColumn();
        $m = pur_match_calc((float)$l['qty'], (float)$l['rate'], $orate, $accepted, $already, $tol);
        $states[] = $m['state'];
        $out['lines'][] = $l + $m + ['order_rate' => $orate, 'accepted' => $accepted, 'already' => $already];
        if (in_array($m['state'], ['rate', 'mixed'], true)) $out['notes'][] = $l['item'] . ': invoice rate ' . number_format((float)$l['rate'], 2) . ' against order ' . number_format((float)$orate, 2);
        if (in_array($m['state'], ['qty', 'mixed'], true)) $out['notes'][] = $l['item'] . ': ' . rtrim(rtrim(number_format($m['over'], 3, '.', ''), '0'), '.') . ' over the accepted quantity';
    }
    $out['state'] = pur_match_roll($states);
    return $out;
}
function pur_inv_get(PDO $db, int $id): ?array {
    $s = $db->prepare('SELECT i.*, v.name AS vendor, v.code AS vendor_code, u.name AS by_name, c.name AS cancel_name FROM pur_inv i JOIN pur_vendor v ON v.id = i.vendor_id
        LEFT JOIN users u ON u.id = i.created_by LEFT JOIN users c ON c.id = i.cancelled_by WHERE i.id = ?'); $s->execute([$id]);
    if (!$i = $s->fetch()) return null;
    $p = $db->prepare('SELECT p.*, u.name AS by_name, z.name AS void_name FROM pur_inv_pay p LEFT JOIN users u ON u.id = p.created_by LEFT JOIN users z ON z.id = p.void_by WHERE p.inv_id = ? ORDER BY p.d, p.id'); $p->execute([$id]);
    $i['pays'] = $p->fetchAll();
    $i['paid'] = pur_inv_paid($db, $id); $i['out'] = round((float)$i['total'] - $i['paid'], 2);
    return $i;
}
function pur_inv_can_see(array $u, array $i): bool { return pur_inv_rights($u)['see'] && isset(pur_branches($u)[(int)$i['branch_id']]); }
/** The register. $show: open (to match or to pay) | due (unpaid) | overdue | all. */
function pur_invs(PDO $db, array $u, string $show = 'open'): array {
    $brs = pur_branches($u); if (!$brs) return [];
    $s = $db->query("SELECT i.*, v.name AS vendor, COALESCE((SELECT SUM(p.amount) FROM pur_inv_pay p WHERE p.inv_id = i.id AND p.void_at IS NULL), 0) AS paid
        FROM pur_inv i JOIN pur_vendor v ON v.id = i.vendor_id ORDER BY i.due_date IS NULL, i.due_date, i.id DESC LIMIT 600");
    $today = date('Y-m-d'); $o = [];
    foreach ($s->fetchAll() as $i) {
        if (!isset($brs[(int)$i['branch_id']])) continue;
        $i['out'] = round((float)$i['total'] - (float)$i['paid'], 2); $i['is_paid'] = $i['out'] <= 0.005;
        $i['overdue'] = $i['status'] !== 'cancelled' && pur_inv_overdue($i['due_date'], $today, $i['is_paid']);
        if ($show !== 'all' && $i['status'] === 'cancelled') continue;
        if ($show === 'due' && $i['is_paid']) continue;
        if ($show === 'overdue' && !$i['overdue']) continue;
        if ($show === 'open' && $i['is_paid'] && $i['match_state'] === 'ok') continue;
        $o[] = $i;
    }
    return $o;
}
/** Counts for the waiting list: invoices with a match flag, unpaid, overdue small-business ones first. */
function pur_inv_counts(PDO $db, array $u): array {
    $c = ['flag' => 0, 'due' => 0, 'overdue' => 0, 'sb_overdue' => 0];
    foreach (pur_invs($db, $u, 'due') as $i) {
        $c['due']++; if (in_array($i['match_state'], ['rate', 'qty', 'mixed'], true)) $c['flag']++;
        if ($i['overdue']) { $c['overdue']++; if ((int)$i['small_biz']) $c['sb_overdue']++; }
    }
    return $c;
}

/* ---------------- approval matrix (dormant with no rule) ---------------- */

function pur_inv_appr_ctx(array $i): array {
    return ['ref_kind' => 'pur_inv', 'ref_id' => (string)$i['id'], 'title' => 'Invoice ' . $i['inv_no'] . ' · ' . ($i['vendor'] ?? ''),
            'link' => 'modules/purchase/index.php?view=inv&id=' . (int)$i['id'], 'branch' => (int)$i['branch_id'] ?: null,
            'amount' => (int)round((float)$i['total'] * 100), 'maker' => (int)$i['created_by']];
}
function pur_inv_appr_lib(): bool { if (!function_exists('module_on') || !module_on('approvals')) return false; require_once __DIR__ . '/approvals.php'; return true; }
function pur_inv_appr_begin(PDO $db, int $id): bool {
    if (!pur_inv_appr_lib()) return false;
    try { return appr_begin($db, 'pur_invoice', pur_inv_appr_ctx(pur_inv_get($db, $id)))['engaged']; } catch (Throwable $e) { error_log('pur inv appr: ' . $e->getMessage()); return false; }
}
function pur_inv_appr_cleared(PDO $db, int $id): bool {
    if (!pur_inv_appr_lib()) return true;
    try { return appr_cleared($db, 'pur_invoice', pur_inv_appr_ctx(pur_inv_get($db, $id))); } catch (Throwable $e) { error_log('pur inv appr: ' . $e->getMessage()); return true; }
}
function pur_inv_appr_note(PDO $db, int $id): string { return pur_inv_appr_lib() ? appr_note($db, 'pur_inv', (string)$id) : ''; }

/* ---------------- writes ---------------- */

/** Book an invoice. $in: vendor_id, inv_no, inv_date, recv_date, note, pick[line id] = 1, qty[line id], rate[line id], tax[line id]. */
function pur_inv_add(PDO $db, array $u, array $in): int {
    if (!pur_inv_rights($u)['inv']) throw new RuntimeException('Only Accounts or a buyer books a vendor invoice.');
    $S = pur_settings(); $uid = (int)$u['id'];
    $v = pur_vendor_get($db, (int)($in['vendor_id'] ?? 0)); if (!$v) throw new RuntimeException('Pick the vendor.');
    $no = mb_substr(trim(strip_tags((string)($in['inv_no'] ?? ''))), 0, 60); if ($no === '') throw new RuntimeException("Write the vendor's invoice number.");
    $d = (string)($in['inv_date'] ?? ''); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) throw new RuntimeException('Write the invoice date.');
    if ($d > date('Y-m-d')) throw new RuntimeException('The invoice date is in the future.');
    $rd = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($in['recv_date'] ?? '')) ? (string)$in['recv_date'] : null;
    $open = array_column(pur_inv_open_lines($db, $u, (int)$v['id']), null, 'id');
    $lines = []; $branch = null;
    foreach ((array)($in['pick'] ?? []) as $lid => $on) {
        if (!$on || !isset($open[(int)$lid])) continue; $l = $open[(int)$lid];
        if ($branch !== null && (int)$l['branch_id'] !== $branch) throw new RuntimeException('One invoice covers one branch — book the other branch separately.');
        $branch = (int)$l['branch_id'];
        $q = stk_q($in['qty'][$lid] ?? ''); $q = $q ?? max(0.0, (float)$l['acc'] - (float)$l['invoiced']);
        if ($q <= 0) throw new RuntimeException($l['item'] . ': give the invoiced quantity.');
        $r = stk_q($in['rate'][$lid] ?? ''); $r = $r ?? (float)$l['rate']; if ($r < 0) throw new RuntimeException($l['item'] . ': check the rate.');
        $t = stk_q(($in['tax'][$lid] ?? '') === '' ? (string)$l['tax_pct'] : $in['tax'][$lid]); if ($t === null || $t < 0 || $t > 100) throw new RuntimeException($l['item'] . ': tax % is 0–100.');
        $lines[] = ['order_id' => (int)$l['order_id'], 'order_line_id' => (int)$l['id'], 'item' => $l['item'], 'uom' => $l['uom'], 'qty' => $q, 'rate' => $r, 'tax_pct' => $t];
    }
    if (!$lines) throw new RuntimeException('Tick at least one order line.');
    $head = qt_head($db, $branch); $T = pur_totals($lines, qt_parts((string)$v['region'], qt_seller_region($head, $branch)), (int)$v['tax_none'] === 1);
    $sb = trim((string)$v['small_business']) !== '';
    $due = pur_inv_due($v['pay_days'] === null ? null : (int)$v['pay_days'], $sb, $d, (int)$S['sb_days']);
    $db->beginTransaction();
    try {
        $db->prepare('INSERT INTO pur_inv (vendor_id, branch_id, inv_no, inv_date, recv_date, sub, tax, round_off, total, pay_days, due_date, small_biz, note, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
           ->execute([(int)$v['id'], $branch, $no, $d, $rd, $T['sub'], $T['tax'], $T['round_off'], $T['total'], $due['days'], $due['due'], $sb ? 1 : 0, mb_substr(trim(strip_tags((string)($in['note'] ?? ''))), 0, 400), $uid]);
        $id = (int)$db->lastInsertId();
        $ins = $db->prepare('INSERT INTO pur_inv_line (inv_id, line_no, order_id, order_line_id, item, uom, qty, rate, tax_pct) VALUES (?,?,?,?,?,?,?,?,?)');
        foreach ($lines as $k => $l) $ins->execute([$id, $k + 1, $l['order_id'], $l['order_line_id'], $l['item'], $l['uom'], $l['qty'], $l['rate'], $l['tax_pct']]);
        pur_log($db, $uid, 'inv_add', 'I' . $id, $no . ' · ' . $v['name']);
        $db->commit();
    } catch (PDOException $e) { if ($db->inTransaction()) $db->rollBack(); if ($e->getCode() === '23000') throw new RuntimeException('That invoice number is already booked for this vendor.'); throw $e; }
    catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    $m = pur_inv_match($db, $id, (float)$S['match_tol']);
    $db->prepare('UPDATE pur_inv SET match_state = ?, match_note = ? WHERE id = ?')->execute([$m['state'], mb_substr(implode(' · ', $m['notes']), 0, 400), $id]);
    audit($uid, 'pur_inv_add', '#' . $id . ' match ' . $m['state']);
    pur_inv_appr_begin($db, $id);
    return $id;
}
/** Work the match out again (after a receipt was checked or a line changed). */
function pur_inv_rematch(PDO $db, array $u, int $id): string {
    $i = pur_inv_get($db, $id); if (!$i || !pur_inv_can_see($u, $i)) throw new RuntimeException('Invoice not found.');
    $m = pur_inv_match($db, $id, (float)pur_settings()['match_tol']);
    $db->prepare('UPDATE pur_inv SET match_state = ?, match_note = ? WHERE id = ?')->execute([$m['state'], mb_substr(implode(' · ', $m['notes']), 0, 400), $id]);
    return $m['state'];
}
function pur_inv_cancel(PDO $db, array $u, int $id, string $why): void {
    if (!pur_inv_rights($u)['inv']) throw new RuntimeException('Only Accounts or a buyer cancels an invoice.');
    $i = pur_inv_get($db, $id); if (!$i || !pur_inv_can_see($u, $i)) throw new RuntimeException('Invoice not found.');
    if ($i['status'] === 'cancelled') throw new RuntimeException('Already cancelled.');
    if ($i['paid'] > 0.005) throw new RuntimeException('Void its payments first.');
    $why = mb_substr(trim(strip_tags($why)), 0, 255); if ($why === '') throw new RuntimeException('Write why it is cancelled.');
    $db->prepare("UPDATE pur_inv SET status = 'cancelled', cancel_why = ?, cancelled_by = ?, cancelled_at = NOW() WHERE id = ?")->execute([$why, (int)$u['id'], $id]);
    pur_log($db, (int)$u['id'], 'inv_cancel', 'I' . $id, $why); audit((int)$u['id'], 'pur_inv_cancel', '#' . $id);
}
function pur_pay_add(PDO $db, array $u, int $id, array $in): void {
    if (!pur_inv_rights($u)['pay']) throw new RuntimeException('Only Accounts records a payment.');
    $i = pur_inv_get($db, $id); if (!$i || !pur_inv_can_see($u, $i)) throw new RuntimeException('Invoice not found.');
    if ($i['status'] === 'cancelled') throw new RuntimeException('The invoice is cancelled.');
    if (!pur_inv_appr_cleared($db, $id)) throw new RuntimeException('Waiting for approval on the Approval matrix — pay once its approvers have cleared it.');
    $S = pur_settings();
    $a = stk_q($in['amount'] ?? ''); if (!$a || $a <= 0) throw new RuntimeException('Write the amount paid.');
    if ($a > $i['out'] + (float)$S['match_tol']) throw new RuntimeException('That is more than the outstanding ' . number_format($i['out'], 2) . '.');
    $d = (string)($in['d'] ?? ''); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || $d > date('Y-m-d')) throw new RuntimeException('Write the payment date (not in the future).');
    $mode = (string)($in['mode'] ?? ''); if (!in_array($mode, pur_pay_modes($S), true)) throw new RuntimeException('Pick how it was paid.');
    $ref = mb_substr(trim(strip_tags((string)($in['ref'] ?? ''))), 0, 80); if ($ref === '' && pur_pay_needs_ref($mode)) throw new RuntimeException('Write the transfer / cheque reference.');
    $db->beginTransaction();
    try {
        $db->prepare('INSERT INTO pur_inv_pay (inv_id, d, amount, mode, ref, note, created_by) VALUES (?,?,?,?,?,?,?)')->execute([$id, $d, $a, $mode, $ref, mb_substr(trim(strip_tags((string)($in['note'] ?? ''))), 0, 255), (int)$u['id']]);
        if ((float)$i['total'] - pur_inv_paid($db, $id) <= 0.005) $db->prepare("UPDATE pur_inv SET status = 'paid' WHERE id = ?")->execute([$id]);
        pur_log($db, (int)$u['id'], 'inv_pay', 'I' . $id, $mode);
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    audit((int)$u['id'], 'pur_inv_pay', '#' . $id . ' ' . $mode);
}
function pur_pay_void(PDO $db, array $u, int $payId, string $why): int {
    if (!pur_inv_rights($u)['pay']) throw new RuntimeException('Only Accounts voids a payment.');
    $s = $db->prepare('SELECT inv_id FROM pur_inv_pay WHERE id = ? AND void_at IS NULL'); $s->execute([$payId]); $id = (int)$s->fetchColumn();
    $i = $id ? pur_inv_get($db, $id) : null; if (!$i || !pur_inv_can_see($u, $i)) throw new RuntimeException('Payment not found.');
    $why = mb_substr(trim(strip_tags($why)), 0, 255); if ($why === '') throw new RuntimeException('Write why the payment is voided.');
    $db->prepare('UPDATE pur_inv_pay SET void_why = ?, void_by = ?, void_at = NOW() WHERE id = ?')->execute([$why, (int)$u['id'], $payId]);
    if ((float)$i['total'] - pur_inv_paid($db, $id) > 0.005) $db->prepare("UPDATE pur_inv SET status = 'open' WHERE id = ? AND status = 'paid'")->execute([$id]);
    pur_log($db, (int)$u['id'], 'inv_pay_void', 'I' . $id, $why); audit((int)$u['id'], 'pur_inv_pay_void', '#' . $payId);
    return $id;
}
