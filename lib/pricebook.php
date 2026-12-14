<?php
// Price book (ported from the reference build's master price list, margin cushion and commodity costing).
// One price line per CRM product: cost + margin % → list rate (else a printed rate). A margin LADDER on top — company →
// category → branch → customer → branch + customer, the most specific wins; a rule SETs the margin or adds a +/- DELTA and
// may carry a FLOOR (the lowest margin a quotation may keep after its discount). Costs may be built from commodities
// (recipe: quantity per unit + wastage, plus conversion and bought-out); a commodity rate change never reprices anything
// by itself — the repricing review lists the drift and a person applies it. Quotations get advice per line (suggested
// rate, floor, below the floor) for price-book logins only; the floor rule (setting `enforce`: off / flag / approve)
// can hold Mark sent until an Approval matrix rule (type quote_floor) clears it — the salesperson is never told the
// figures. Money in minor units, percentages in basis points; nothing is deleted; every change in pb_log + audit `pb_`.
declare(strict_types=1);
require_once __DIR__ . '/crm.php';

const PB_SCOPES = ['global' => 'Company', 'category' => 'Category', 'branch' => 'Branch', 'customer' => 'Customer', 'branch_customer' => 'Branch + customer'];
const PB_MODES = ['set' => 'Set the margin to', 'delta' => 'Add / take off'];
const PB_ENFORCE = ['off' => 'Off — no advice on quotations', 'flag' => 'Advise and flag below the floor', 'approve' => 'Below the floor needs approval before it is sent'];
const PB_DEFAULTS = ['edit_roles' => ['SUPERADMIN'], 'enforce' => 'flag'];
const PB_REPRICE_MAX = 1000;
const PB_IMPORT_MAX = 5000;

/* ---------------- pure ---------------- */

/** Money text → minor units ("1,234.50" → 123450; blank / junk = 0). */
function pb_minor($v): int { $s = preg_replace('/[^0-9.\-]/', '', (string)$v); return $s === '' || $s === '-' || $s === '.' ? 0 : (int)round((float)$s * 100); }
/** Percent text → basis points ("25" → 2500, "-3.5" → -350). */
function pb_bps($v): int { return pb_minor($v); }
/** Quantity text → millionths ("1.5" → 1500000). */
function pb_micro($v): int { $s = preg_replace('/[^0-9.]/', '', (string)$v); return $s === '' || $s === '.' ? 0 : (int)round((float)$s * 1000000); }
function pb_money(int $minor): string { return number_format($minor / 100, 2); }
function pb_pct(int $bps): string { return rtrim(rtrim(number_format($bps / 100, 2, '.', ''), '0'), '.') . '%'; }
/** List rate: cost × (1 + margin) when there is a cost, else the printed rate. */
function pb_list_rate(int $cost, int $marginBps, int $printed): int { return $cost > 0 ? (int)round($cost * (10000 + $marginBps) / 10000) : $printed; }

/** Margin ladder, pure. $rules: id, scope, category, branch_id, customer_id, mode, margin_bps, floor_bps (active only).
 *  $ctx: base_bps, category, branch_id, customer_id. Least specific first; set replaces, delta adds; floor = the highest. */
function pb_pick(array $rules, array $ctx): array {
    $cat = (string)($ctx['category'] ?? ''); $br = (int)($ctx['branch_id'] ?? 0); $cu = (int)($ctx['customer_id'] ?? 0);
    $by = [];
    foreach ($rules as $r) {
        $s = (string)($r['scope'] ?? ''); if (!isset(PB_SCOPES[$s])) continue;
        $ok = match ($s) { 'global' => true, 'category' => $cat !== '' && (string)$r['category'] === $cat, 'branch' => $br > 0 && (int)$r['branch_id'] === $br,
            'customer' => $cu > 0 && (int)$r['customer_id'] === $cu, 'branch_customer' => $br > 0 && $cu > 0 && (int)$r['branch_id'] === $br && (int)$r['customer_id'] === $cu };
        if ($ok && (!isset($by[$s]) || (int)$r['id'] > (int)$by[$s]['id'])) $by[$s] = $r;
    }
    $m = (int)($ctx['base_bps'] ?? 0); $floor = 0; $decided = '';
    foreach (array_keys(PB_SCOPES) as $s) {
        if (!isset($by[$s])) continue; $r = $by[$s];
        $m = $r['mode'] === 'delta' ? $m + (int)$r['margin_bps'] : (int)$r['margin_bps']; $decided = $s;
        $floor = max($floor, (int)$r['floor_bps']);
    }
    if ($floor > 0 && $m < $floor) $m = $floor;
    return ['margin_bps' => max(0, $m), 'floor_bps' => $floor, 'scope' => $decided];
}

/** Commodity cost, pure: Σ rate × qty × (1 + wastage) + conversion + bought-out, integer steps, never float. */
function pb_cost_calc(array $parts, int $conv, int $bought): int {
    $c = max(0, $conv) + max(0, $bought);
    foreach ($parts as $p) {
        $rate = max(0, (int)($p['rate'] ?? 0)); $q = max(0, (int)($p['qty_micro'] ?? 0)); $w = max(0, (int)($p['wastage_bps'] ?? 0));
        if (!$rate || !$q) continue;
        $c += intdiv(intdiv($rate * $q, 1000000) * (10000 + $w), 10000);
    }
    return $c;
}

/** Advice for one quotation line, pure. $rate, $discountPct as typed on the line. A floor needs a cost. */
function pb_advice_calc(int $cost, int $printed, int $marginBps, int $floorBps, float $rate, float $discountPct): array {
    $net = (int)round($rate * (1 - $discountPct / 100) * 100);
    $list = pb_list_rate($cost, $marginBps, $printed); $floor = $cost > 0 ? (int)round($cost * (10000 + $floorBps) / 10000) : 0;
    return ['suggested' => $list, 'floor' => $floor, 'net' => $net, 'cost' => $cost, 'margin_bps' => $marginBps, 'floor_bps' => $floorBps,
            'has_cost' => $cost > 0, 'below_floor' => $cost > 0 && $net < $floor];
}

/** A fingerprint of a quotation's priced lines — an approval holds for exactly these lines. */
function pb_lines_sig(array $lines): string {
    $k = array_map(fn($l) => (int)($l['product_id'] ?? 0) . ':' . number_format((float)($l['rate'] ?? 0), 2, '.', '') . ':' . number_format((float)($l['discount_pct'] ?? 0), 2, '.', ''), array_values(array_filter($lines, fn($l) => !empty($l['product_id']))));
    return substr(hash('sha256', implode('|', $k)), 0, 16);
}

/** Rule form → clean values + problems. */
function pb_rule_input(array $in): array {
    $s = (string)($in['scope'] ?? ''); $e = [];
    if (!isset(PB_SCOPES[$s])) { $e[] = 'Pick who the rule is for.'; $s = 'global'; }
    $v = ['scope' => $s, 'category' => in_array($s, ['category'], true) ? mb_substr(trim((string)($in['category'] ?? '')), 0, 80) : '',
          'branch_id' => in_array($s, ['branch', 'branch_customer'], true) ? (int)($in['branch_id'] ?? 0) : 0,
          'customer_id' => in_array($s, ['customer', 'branch_customer'], true) ? (int)($in['customer_id'] ?? 0) : 0,
          'mode' => ($in['mode'] ?? '') === 'delta' ? 'delta' : 'set', 'margin_bps' => pb_bps($in['margin'] ?? ''), 'floor_bps' => max(0, pb_bps($in['floor'] ?? '')),
          'note' => mb_substr(trim(strip_tags((string)($in['note'] ?? ''))), 0, 300)];
    if ($s === 'category' && $v['category'] === '') $e[] = 'Pick the category.';
    if (in_array($s, ['branch', 'branch_customer'], true) && !$v['branch_id']) $e[] = 'Pick the branch.';
    if (in_array($s, ['customer', 'branch_customer'], true) && !$v['customer_id']) $e[] = 'Pick the customer.';
    if ($v['mode'] === 'set' && ($v['margin_bps'] < 0 || $v['margin_bps'] > 50000)) $e[] = 'A margin is 0–500%.';
    if ($v['mode'] === 'delta' && ($v['margin_bps'] < -5000 || $v['margin_bps'] > 50000)) $e[] = 'A change is between -50% and +500%.';
    if ($v['floor_bps'] > 50000) $e[] = 'A floor is 0–500%.';
    return [$v, $e];
}
function pb_settings_check(array $in, array $roles): array {
    $o = ['edit_roles' => array_values(array_intersect(array_keys($roles), (array)($in['edit_roles'] ?? []))), 'enforce' => isset(PB_ENFORCE[$in['enforce'] ?? '']) ? (string)$in['enforce'] : 'flag'];
    return [$o, $o['edit_roles'] ? [] : ['Pick at least one role that changes the price book.']];
}

/* ---------------- settings and rights ---------------- */

function pb_settings(): array { $s = module_states()['pricebook']['settings'] ?? []; return array_replace(PB_DEFAULTS, array_intersect_key($s, PB_DEFAULTS)); }
/** view = the module's own gate; edit = an edit role (Super Admin always). */
function pb_rights(array $u): array {
    $view = module_allowed($u, 'pricebook'); $r = user_roles((int)$u['id'], !empty($u['is_owner']));
    return ['view' => $view, 'edit' => $view && (in_array('SUPERADMIN', $r, true) || (bool)array_intersect($r, pb_settings()['edit_roles']))];
}
function pb_need(array $u, string $what = 'edit'): void { if (!pb_rights($u)[$what]) throw new RuntimeException('Your role does not change the price book.'); }
function pb_log(PDO $db, ?int $uid, string $what, string $ref = '', string $note = ''): void { $db->prepare('INSERT INTO pb_log (by_user, what, ref, note) VALUES (?,?,?,?)')->execute([$uid, $what, mb_substr($ref, 0, 60), mb_substr($note, 0, 300)]); }
/** Is the price book live for quotations (module on and the floor rule not off)? */
function pb_live(): bool { return function_exists('module_on') && module_on('pricebook') && pb_settings()['enforce'] !== 'off'; }

/* ---------------- items ---------------- */

function pb_items(PDO $db, array $f = []): array {
    $w = ['1=1']; $p = [];
    if (empty($f['archived'])) $w[] = 'i.active = 1';
    if (($f['cat'] ?? '') !== '') { $w[] = 'pr.category = ?'; $p[] = $f['cat']; }
    if (($f['q'] ?? '') !== '') { $w[] = '(pr.sku LIKE ? OR pr.name LIKE ?)'; $p[] = '%' . $f['q'] . '%'; $p[] = '%' . $f['q'] . '%'; }
    $s = $db->prepare('SELECT i.*, pr.sku, pr.name, pr.category, pr.unit, pr.tax_pct, pr.rate AS product_rate FROM pb_item i JOIN crm_product pr ON pr.id = i.product_id WHERE ' . implode(' AND ', $w) . ' ORDER BY pr.category, pr.name LIMIT 3000');
    $s->execute($p); $o = [];
    foreach ($s->fetchAll() as $r) { $r['list'] = pb_list_rate((int)$r['cost'], (int)$r['margin_bps'], (int)$r['printed']); $o[] = $r; }
    return $o;
}
function pb_item_get(PDO $db, int $id): ?array {
    $s = $db->prepare('SELECT i.*, pr.sku, pr.name, pr.category, pr.unit, pr.tax_pct FROM pb_item i JOIN crm_product pr ON pr.id = i.product_id WHERE i.id = ?'); $s->execute([$id]);
    if (!$i = $s->fetch()) return null;
    $i['list'] = pb_list_rate((int)$i['cost'], (int)$i['margin_bps'], (int)$i['printed']);
    $r = $db->prepare('SELECT r.*, u.name AS by_name FROM pb_rev r LEFT JOIN users u ON u.id = r.by_user WHERE r.item_id = ? ORDER BY r.id DESC LIMIT 60'); $r->execute([$id]); $i['revs'] = $r->fetchAll();
    $i['parts'] = pb_parts($db, $id);
    return $i;
}
function pb_rev(PDO $db, int $id, int $uid, string $note): void {
    $db->prepare('INSERT INTO pb_rev (item_id, cost, printed, margin_bps, valid_from, note, by_user) SELECT id, cost, printed, margin_bps, valid_from, ?, ? FROM pb_item WHERE id = ?')->execute([mb_substr($note, 0, 300), $uid, $id]);
}
/** Add (product_id) or change a price line. A changed figure writes a revision; the old one is always kept. */
function pb_item_save(PDO $db, array $u, int $id, array $in): int {
    pb_need($u); $uid = (int)$u['id'];
    $v = ['cost' => pb_minor($in['cost'] ?? ''), 'printed' => pb_minor($in['printed'] ?? ''), 'margin_bps' => pb_bps($in['margin'] ?? ''),
          'valid_from' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($in['valid_from'] ?? '')) ? (string)$in['valid_from'] : null, 'note' => mb_substr(trim(strip_tags((string)($in['note'] ?? ''))), 0, 500)];
    if ($v['cost'] < 0 || $v['printed'] < 0) throw new RuntimeException('Amounts cannot be below 0.');
    if ($v['margin_bps'] < 0 || $v['margin_bps'] > 50000) throw new RuntimeException('Margin is 0–500%.');
    if ($v['cost'] === 0 && $v['printed'] === 0) throw new RuntimeException('Give a cost (with a margin) or a printed rate.');
    $old = $id ? pb_item_get($db, $id) : null;
    if ($id && !$old) throw new RuntimeException('Price line not found.');
    if ($old && $old['cost_src'] === 'recipe') $v['cost'] = (int)$old['cost'];   // a recipe item's cost comes from its recipe
    if (!$old) {
        $pid = (int)($in['product_id'] ?? 0); $p = $db->prepare('SELECT id FROM crm_product WHERE id = ? AND active = 1 AND merged_into IS NULL'); $p->execute([$pid]);
        if (!$p->fetchColumn()) throw new RuntimeException('Pick an active product.');
        $x = $db->prepare('SELECT id FROM pb_item WHERE product_id = ?'); $x->execute([$pid]); if ($x->fetchColumn()) throw new RuntimeException('That product already has a price line — open it.');
        $db->prepare('INSERT INTO pb_item (product_id, cost, printed, margin_bps, valid_from, note, created_by) VALUES (?,?,?,?,?,?,?)')->execute([$pid, $v['cost'], $v['printed'], $v['margin_bps'], $v['valid_from'], $v['note'], $uid]);
        $id = (int)$db->lastInsertId(); pb_rev($db, $id, $uid, 'Added'); pb_log($db, $uid, 'item_add', 'P' . $id);
    } else {
        $changed = (int)$old['cost'] !== $v['cost'] || (int)$old['printed'] !== $v['printed'] || (int)$old['margin_bps'] !== $v['margin_bps'] || (string)$old['valid_from'] !== (string)$v['valid_from'];
        $db->prepare('UPDATE pb_item SET cost = ?, printed = ?, margin_bps = ?, valid_from = ?, note = ?, updated_by = ?, updated_at = NOW() WHERE id = ?')->execute([$v['cost'], $v['printed'], $v['margin_bps'], $v['valid_from'], $v['note'], $uid, $id]);
        if ($changed) { pb_rev($db, $id, $uid, mb_substr(trim((string)($in['why'] ?? '')) ?: 'Changed', 0, 300)); pb_log($db, $uid, 'item_edit', 'P' . $id); }
    }
    audit($uid, 'pb_item_save', '#' . $id);
    return $id;
}
function pb_item_active(PDO $db, array $u, int $id, bool $on, string $why): void {
    pb_need($u); $why = mb_substr(trim(strip_tags($why)), 0, 300);
    if (!$on && $why === '') throw new RuntimeException('Write why it is switched off.');
    $db->prepare('UPDATE pb_item SET active = ?, off_reason = ?, updated_by = ?, updated_at = NOW() WHERE id = ?')->execute([$on ? 1 : 0, $on ? '' : $why, (int)$u['id'], $id]);
    pb_log($db, (int)$u['id'], $on ? 'item_on' : 'item_off', 'P' . $id, $why); audit((int)$u['id'], $on ? 'pb_item_on' : 'pb_item_off', '#' . $id);
}

/* ---------------- margin ladder ---------------- */

function pb_rules(PDO $db, bool $all = false): array {
    return $db->query('SELECT r.*, c.name AS customer, u.name AS by_name FROM pb_rule r LEFT JOIN crm_customer c ON c.id = r.customer_id LEFT JOIN users u ON u.id = r.created_by'
        . ($all ? '' : ' WHERE r.active = 1') . ' ORDER BY r.active DESC, FIELD(r.scope, "global","category","branch","customer","branch_customer"), r.id DESC')->fetchAll();
}
/** Add a rule. A live rule for exactly the same target is switched off ("replaced"), so one rule stands per target. */
function pb_rule_add(PDO $db, array $u, array $in): int {
    pb_need($u); [$v, $e] = pb_rule_input($in); if ($e) throw new RuntimeException(implode(' ', $e));
    if ($v['customer_id']) { $c = $db->prepare('SELECT id FROM crm_customer WHERE id = ?'); $c->execute([$v['customer_id']]); if (!$c->fetchColumn()) throw new RuntimeException('Customer not found.'); }
    $uid = (int)$u['id'];
    $db->beginTransaction();
    try {
        $db->prepare("UPDATE pb_rule SET active = 0, off_reason = 'Replaced by a newer rule', off_by = ?, off_at = NOW() WHERE active = 1 AND scope = ? AND category = ? AND branch_id = ? AND customer_id = ?")
           ->execute([$uid, $v['scope'], $v['category'], $v['branch_id'], $v['customer_id']]);
        $db->prepare('INSERT INTO pb_rule (scope, category, branch_id, customer_id, mode, margin_bps, floor_bps, note, created_by) VALUES (?,?,?,?,?,?,?,?,?)')
           ->execute([$v['scope'], $v['category'], $v['branch_id'], $v['customer_id'], $v['mode'], $v['margin_bps'], $v['floor_bps'], $v['note'], $uid]);
        $id = (int)$db->lastInsertId(); pb_log($db, $uid, 'rule_add', 'R' . $id, $v['scope']);
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    audit($uid, 'pb_rule_add', '#' . $id . ' ' . $v['scope']);
    return $id;
}
function pb_rule_off(PDO $db, array $u, int $id, string $why): void {
    pb_need($u); $why = mb_substr(trim(strip_tags($why)), 0, 300); if ($why === '') throw new RuntimeException('Write why the rule is switched off.');
    $db->prepare('UPDATE pb_rule SET active = 0, off_reason = ?, off_by = ?, off_at = NOW() WHERE id = ? AND active = 1')->execute([$why, (int)$u['id'], $id]);
    pb_log($db, (int)$u['id'], 'rule_off', 'R' . $id, $why); audit((int)$u['id'], 'pb_rule_off', '#' . $id);
}
function pb_resolve(PDO $db, array $item, int $branch, int $customer): array {
    $s = $db->prepare("SELECT id, scope, category, branch_id, customer_id, mode, margin_bps, floor_bps FROM pb_rule WHERE active = 1 AND (scope = 'global' OR (scope = 'category' AND category = ?) OR branch_id = ? OR customer_id = ?)");
    $s->execute([(string)($item['category'] ?? ''), $branch ?: -1, $customer ?: -1]);
    return pb_pick($s->fetchAll(), ['base_bps' => (int)$item['margin_bps'], 'category' => (string)($item['category'] ?? ''), 'branch_id' => $branch, 'customer_id' => $customer]);
}

/* ---------------- quotation advice and the floor rule ---------------- */

/** Advice per line (keyed by line key / index) for lines whose product has an active price line. Rights-free core. */
function pb_advise(PDO $db, ?int $branch, int $customer, array $lines): array {
    $ids = array_values(array_unique(array_filter(array_map(fn($l) => (int)($l['product_id'] ?? 0), $lines)))); if (!$ids) return [];
    try { $s = $db->prepare('SELECT i.*, pr.category FROM pb_item i JOIN crm_product pr ON pr.id = i.product_id WHERE i.active = 1 AND i.product_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')'); $s->execute($ids); }
    catch (PDOException $e) { return []; }
    $by = array_column($s->fetchAll(), null, 'product_id'); $o = [];
    foreach ($lines as $k => $l) {
        $it = $by[(int)($l['product_id'] ?? 0)] ?? null; if (!$it) continue;
        $res = pb_resolve($db, $it, (int)$branch, $customer);
        $a = pb_advice_calc((int)$it['cost'], (int)$it['printed'], $res['margin_bps'], $res['floor_bps'], (float)($l['rate'] ?? 0), (float)($l['discount_pct'] ?? 0));
        $o[(string)($l['line_no'] ?? $k)] = $a + ['decided_by' => $res['scope'] ? PB_SCOPES[$res['scope']] : 'Product margin', 'item_id' => (int)$it['id']];
    }
    return $o;
}
/** For display: only a price-book login gets the figures. */
function pb_quote_advice(PDO $db, array $u, array $q): array {
    if (!pb_live() || !pb_rights($u)['view']) return [];
    return pb_advise($db, $q['branch_id'] !== null ? (int)$q['branch_id'] : null, (int)$q['customer_id'], $q['lines']);
}
function pb_floor_breaches(PDO $db, array $q): int {
    if (!pb_live()) return 0;
    return count(array_filter(pb_advise($db, $q['branch_id'] !== null ? (int)$q['branch_id'] : null, (int)$q['customer_id'], $q['lines']), fn($a) => $a['below_floor']));
}
function pb_floor_ctx(array $q): array {
    return ['ref_kind' => 'qt_floor', 'ref_id' => $q['id'] . ':' . pb_lines_sig($q['lines']), 'title' => 'Quotation ' . qt_display_no($q) . ' below the price floor',
            'link' => 'modules/quotes/index.php?view=q&id=' . (int)$q['id'], 'branch' => $q['branch_id'] !== null ? (int)$q['branch_id'] : null,
            'amount' => (int)round((float)$q['total'] * 100), 'maker' => (int)($q['salesperson_id'] ?: $q['created_by'])];
}
/** Called by qt_send() before it locks the quotation. Throws when a below-floor quotation may not go yet. Never names figures. */
function pb_send_gate(PDO $db, array $q): void {
    if (!pb_live() || pb_settings()['enforce'] !== 'approve' || !pb_floor_breaches($db, $q)) return;
    if (!function_exists('module_on') || !module_on('approvals')) throw new RuntimeException('This quotation needs approval before it can be sent — switch on the Approval matrix and add a rule for "Quotation below the price floor".');
    require_once __DIR__ . '/approvals.php';
    $ctx = pb_floor_ctx($q);
    $r = appr_begin($db, 'quote_floor', $ctx);
    if (!$r['engaged']) throw new RuntimeException('This quotation needs approval before it can be sent — add an Approval matrix rule for "Quotation below the price floor".');
    if (!appr_cleared($db, 'quote_floor', $ctx)) throw new RuntimeException('This quotation needs approval before it can be sent. It has gone to the approvers.');
}
function pb_floor_note(PDO $db, array $q): string {
    if (!pb_live() || pb_settings()['enforce'] !== 'approve' || !function_exists('module_on') || !module_on('approvals')) return '';
    require_once __DIR__ . '/approvals.php';
    return appr_note($db, 'qt_floor', pb_floor_ctx($q)['ref_id']);
}

/* ---------------- commodities, recipes, repricing ---------------- */

function pb_commodities(PDO $db, bool $all = false): array {
    return $db->query('SELECT c.*, (SELECT COUNT(DISTINCT p.item_id) FROM pb_part p JOIN pb_item i ON i.id = p.item_id WHERE p.commodity_id = c.id AND p.active = 1 AND i.active = 1) AS used FROM pb_commodity c' . ($all ? '' : ' WHERE c.active = 1') . ' ORDER BY c.active DESC, c.name')->fetchAll();
}
function pb_commodity_add(PDO $db, array $u, array $in): int {
    pb_need($u); $n = mb_substr(trim(strip_tags((string)($in['name'] ?? ''))), 0, 80); if ($n === '') throw new RuntimeException('Name the commodity.');
    $rate = pb_minor($in['rate'] ?? ''); if ($rate < 0) throw new RuntimeException('Check the rate.');
    try { $db->prepare('INSERT INTO pb_commodity (name, unit, rate, source, created_by) VALUES (?,?,?,?,?)')->execute([$n, mb_substr(trim((string)($in['unit'] ?? '')) ?: 'kg', 0, 12), $rate, mb_substr(trim((string)($in['source'] ?? '')), 0, 120), (int)$u['id']]); }
    catch (PDOException $e) { if ($e->getCode() === '23000') throw new RuntimeException('A commodity with that name is there already.'); throw $e; }
    $id = (int)$db->lastInsertId();
    $db->prepare('INSERT INTO pb_commodity_rate (commodity_id, rate, source, note, by_user) VALUES (?,?,?,?,?)')->execute([$id, $rate, mb_substr(trim((string)($in['source'] ?? '')), 0, 120), 'First rate', (int)$u['id']]);
    pb_log($db, (int)$u['id'], 'com_add', 'C' . $id, $n); audit((int)$u['id'], 'pb_commodity_add', '#' . $id);
    return $id;
}
/** Record a new rate. Reprices nothing — the repricing review shows what drifted. */
function pb_commodity_rate(PDO $db, array $u, int $id, $rate, string $source, string $note): void {
    pb_need($u); $r = pb_minor($rate); if ($r <= 0) throw new RuntimeException('Write the new rate.');
    $c = $db->prepare('SELECT id FROM pb_commodity WHERE id = ? AND active = 1'); $c->execute([$id]); if (!$c->fetchColumn()) throw new RuntimeException('Commodity not found.');
    $db->prepare('UPDATE pb_commodity SET rate = ?, source = ? WHERE id = ?')->execute([$r, mb_substr(trim($source), 0, 120), $id]);
    $db->prepare('INSERT INTO pb_commodity_rate (commodity_id, rate, source, note, by_user) VALUES (?,?,?,?,?)')->execute([$id, $r, mb_substr(trim($source), 0, 120), mb_substr(trim(strip_tags($note)), 0, 300), (int)$u['id']]);
    pb_log($db, (int)$u['id'], 'com_rate', 'C' . $id); audit((int)$u['id'], 'pb_commodity_rate', '#' . $id);
}
function pb_commodity_off(PDO $db, array $u, int $id, string $why): void {
    pb_need($u); $why = mb_substr(trim(strip_tags($why)), 0, 300); if ($why === '') throw new RuntimeException('Write why it is switched off.');
    $c = $db->prepare('SELECT COUNT(*) FROM pb_part p JOIN pb_item i ON i.id = p.item_id WHERE p.commodity_id = ? AND p.active = 1 AND i.active = 1'); $c->execute([$id]);
    if ((int)$c->fetchColumn()) throw new RuntimeException('Products still use it in their recipe — change those first.');
    $db->prepare('UPDATE pb_commodity SET active = 0, off_reason = ? WHERE id = ?')->execute([$why, $id]);
    pb_log($db, (int)$u['id'], 'com_off', 'C' . $id, $why); audit((int)$u['id'], 'pb_commodity_off', '#' . $id);
}
function pb_rate_history(PDO $db, int $id): array { $s = $db->prepare('SELECT r.*, u.name AS by_name FROM pb_commodity_rate r LEFT JOIN users u ON u.id = r.by_user WHERE r.commodity_id = ? ORDER BY r.id DESC LIMIT 40'); $s->execute([$id]); return $s->fetchAll(); }
function pb_parts(PDO $db, int $itemId): array { $s = $db->prepare('SELECT p.*, c.name, c.unit, c.rate FROM pb_part p JOIN pb_commodity c ON c.id = p.commodity_id WHERE p.item_id = ? AND p.active = 1 ORDER BY p.id'); $s->execute([$itemId]); return $s->fetchAll(); }
function pb_built_cost(PDO $db, array $item): int { return pb_cost_calc(pb_parts($db, (int)$item['id']), (int)$item['conv'], (int)$item['bought']); }
/** Save a recipe (replaces the active parts; old ones kept switched off) and rebuild the cost. No parts = back to a typed cost. */
function pb_recipe_save(PDO $db, array $u, int $id, array $in): void {
    pb_need($u); $it = pb_item_get($db, $id); if (!$it) throw new RuntimeException('Price line not found.');
    $live = array_column(pb_commodities($db), null, 'id'); $parts = [];
    foreach ((array)($in['com'] ?? []) as $k => $cid) {
        if (!(int)$cid) continue; if (!isset($live[(int)$cid])) throw new RuntimeException('Pick an active commodity.');
        $q = pb_micro($in['qty'][$k] ?? ''); if ($q <= 0) throw new RuntimeException($live[(int)$cid]['name'] . ': give the quantity per unit.');
        $w = pb_bps($in['wastage'][$k] ?? ''); if ($w < 0 || $w > 10000) throw new RuntimeException('Wastage is 0–100%.');
        $parts[] = [(int)$cid, $q, $w];
    }
    $conv = max(0, pb_minor($in['conv'] ?? '')); $bought = max(0, pb_minor($in['bought'] ?? ''));
    $db->beginTransaction();
    try {
        $db->prepare('UPDATE pb_part SET active = 0 WHERE item_id = ? AND active = 1')->execute([$id]);
        $ins = $db->prepare('INSERT INTO pb_part (item_id, commodity_id, qty_micro, wastage_bps) VALUES (?,?,?,?)');
        foreach ($parts as $p) $ins->execute([$id, ...$p]);
        $db->prepare('UPDATE pb_item SET cost_src = ?, conv = ?, bought = ?, updated_by = ?, updated_at = NOW() WHERE id = ?')->execute([$parts ? 'recipe' : 'typed', $conv, $bought, (int)$u['id'], $id]);
        if ($parts) { $c = pb_cost_calc(array_map(fn($p) => ['rate' => $live[$p[0]]['rate'], 'qty_micro' => $p[1], 'wastage_bps' => $p[2]], $parts), $conv, $bought);
            if ($c !== (int)$it['cost']) { $db->prepare('UPDATE pb_item SET cost = ? WHERE id = ?')->execute([$c, $id]); pb_rev($db, $id, (int)$u['id'], 'Cost built from the recipe'); } }
        pb_log($db, (int)$u['id'], 'recipe', 'P' . $id, count($parts) . ' part(s)');
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    audit((int)$u['id'], 'pb_recipe_save', '#' . $id);
}
/** Recipe items whose built cost differs from the stored cost (read only). */
function pb_reprice_review(PDO $db): array {
    $o = [];
    foreach ($db->query("SELECT i.*, pr.sku, pr.name FROM pb_item i JOIN crm_product pr ON pr.id = i.product_id WHERE i.active = 1 AND i.cost_src = 'recipe'")->fetchAll() as $it) {
        $b = pb_built_cost($db, $it); if ($b === (int)$it['cost']) continue;
        $o[] = $it + ['built' => $b, 'new_list' => pb_list_rate($b, (int)$it['margin_bps'], (int)$it['printed']), 'old_list' => pb_list_rate((int)$it['cost'], (int)$it['margin_bps'], (int)$it['printed'])];
    }
    return $o;
}
/** Reprice the ticked items in one go; one that no longer drifted or is no longer a recipe item is skipped. */
function pb_reprice_apply(PDO $db, array $u, array $ids, string $why): array {
    pb_need($u); $ids = array_slice(array_values(array_unique(array_map('intval', $ids))), 0, PB_REPRICE_MAX);
    $done = 0; $skip = 0; $note = mb_substr(trim(strip_tags($why)) ?: 'Repriced from commodity rates', 0, 300);
    $db->beginTransaction();
    try {
        foreach ($ids as $id) {
            $s = $db->prepare("SELECT * FROM pb_item WHERE id = ? AND active = 1 AND cost_src = 'recipe' FOR UPDATE"); $s->execute([$id]); $it = $s->fetch();
            if (!$it) { $skip++; continue; } $b = pb_built_cost($db, $it); if ($b === (int)$it['cost']) { $skip++; continue; }
            $db->prepare('UPDATE pb_item SET cost = ?, updated_by = ?, updated_at = NOW() WHERE id = ?')->execute([$b, (int)$u['id'], $id]); pb_rev($db, $id, (int)$u['id'], $note); $done++;
        }
        pb_log($db, (int)$u['id'], 'reprice', '', $done . ' repriced, ' . $skip . ' skipped');
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    audit((int)$u['id'], 'pb_reprice', $done . ' repriced');
    return ['done' => $done, 'skipped' => $skip];
}

/* ---------------- import ---------------- */

/** CSV rows (header: sku, cost, margin, printed, valid_from, note) → a plan. Check writes nothing. */
function pb_import_plan(PDO $db, array $rows): array {
    $plan = []; $prod = []; foreach ($db->query('SELECT id, sku, name FROM crm_product WHERE active = 1 AND merged_into IS NULL') as $p) $prod[mb_strtolower(trim((string)$p['sku']))] = $p;
    $have = array_column($db->query('SELECT id, product_id, cost, printed, margin_bps, cost_src FROM pb_item')->fetchAll(), null, 'product_id');
    foreach (array_slice($rows, 0, PB_IMPORT_MAX) as $i => $r) {
        $sku = trim((string)($r['sku'] ?? '')); $p = $prod[mb_strtolower($sku)] ?? null;
        $v = ['cost' => pb_minor($r['cost'] ?? ''), 'printed' => pb_minor($r['printed'] ?? ''), 'margin_bps' => pb_bps($r['margin'] ?? ''), 'valid_from' => (string)($r['valid_from'] ?? ''), 'note' => (string)($r['note'] ?? '')];
        $st = 'new'; $why = '';
        if ($sku === '') { $st = 'error'; $why = 'No product code'; }
        elseif (!$p) { $st = 'error'; $why = 'No active product with this code'; }
        elseif ($v['cost'] <= 0 && $v['printed'] <= 0) { $st = 'error'; $why = 'No cost or printed rate'; }
        elseif ($v['margin_bps'] < 0 || $v['margin_bps'] > 50000) { $st = 'error'; $why = 'Margin out of range'; }
        elseif (isset($have[(int)$p['id']])) { $h = $have[(int)$p['id']]; $st = ((int)$h['cost'] === $v['cost'] || $h['cost_src'] === 'recipe') && (int)$h['printed'] === $v['printed'] && (int)$h['margin_bps'] === $v['margin_bps'] ? 'same' : 'change'; $v['id'] = (int)$h['id']; }
        $plan[] = ['row' => $i + 2, 'sku' => $sku, 'name' => $p['name'] ?? '', 'product_id' => (int)($p['id'] ?? 0), 'state' => $st, 'why' => $why] + $v;
    }
    return $plan;
}
function pb_import_save(PDO $db, array $u, array $plan): array {
    pb_need($u); $n = ['new' => 0, 'change' => 0];
    foreach ($plan as $l) {
        if (!in_array($l['state'], ['new', 'change'], true)) continue;
        $in = ['product_id' => $l['product_id'], 'cost' => $l['cost'] / 100, 'printed' => $l['printed'] / 100, 'margin' => $l['margin_bps'] / 100, 'valid_from' => $l['valid_from'], 'note' => $l['note'], 'why' => 'Imported'];
        pb_item_save($db, $u, $l['state'] === 'change' ? (int)$l['id'] : 0, $in); $n[$l['state']]++;
    }
    pb_log($db, (int)$u['id'], 'import', '', $n['new'] . ' new, ' . $n['change'] . ' changed');
    return $n;
}

/** Raw table rows (first row = titles) → rows keyed sku / cost / margin / printed / valid_from / note. Pure. */
function pb_rows_from_table(array $raw): array {
    if (!$raw) return [];
    $map = ['sku' => ['sku', 'code', 'product code', 'item code'], 'cost' => ['cost', 'cost price', 'unit cost'], 'margin' => ['margin', 'margin %', 'margin pct'],
            'printed' => ['printed', 'printed rate', 'list rate', 'rate', 'price'], 'valid_from' => ['valid from', 'from', 'effective from'], 'note' => ['note', 'notes', 'remarks']];
    $col = [];
    foreach (array_shift($raw) as $i => $h) { $h = mb_strtolower(trim(preg_replace('/\s+/', ' ', (string)$h))); foreach ($map as $k => $names) if (!isset($col[$k]) && in_array($h, $names, true)) $col[$k] = $i; }
    $o = [];
    foreach ($raw as $r) { if (!array_filter($r, fn($c) => trim((string)$c) !== '')) continue; $x = []; foreach ($col as $k => $i) $x[$k] = trim((string)($r[$i] ?? '')); $o[] = $x; }
    return $o;
}
