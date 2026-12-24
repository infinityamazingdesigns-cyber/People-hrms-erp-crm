<?php
/**
 * Dashboards — one screen with cards from every module the login may open, by area (people, time, money, sales,
 * operations, service). Each card checks its own source module (module_allowed) and, for money, the money roles in
 * settings and the source's own data rule (pay data for payroll, Finance rights for the books). Counts follow the
 * login's branch scope. Filters: period and branch. Each login arranges its own cards (show / hide, order, saved in
 * user_pref). Read only; a card whose table is not there yet is left out. HR's own dashboard stays the MIS screen —
 * a card links there rather than repeating it.
 */
declare(strict_types=1);

const DASH_AREAS = ['people' => 'People', 'time' => 'Time & leave', 'money' => 'Money', 'sales' => 'Sales', 'ops' => 'Operations', 'service' => 'Service & front desk'];
const DASH_PERIODS = ['today' => 'Today', '7d' => 'Last 7 days', 'month' => 'This month', 'lmonth' => 'Last month', 'quarter' => 'This quarter', 'fy' => 'This year', 'custom' => 'Custom'];
const DASH_DEFAULTS = ['money_roles' => ['SUPERADMIN', 'CEO']];

/* ------------------------------------------------------------------ pure */

/** [from, to] for a period key. $fyStart = month the year starts. Pure. */
function dash_period(string $p, string $today, int $fyStart, string $from = '', string $to = ''): array {
    $t = strtotime($today);
    return match ($p) {
        'today' => [$today, $today],
        '7d' => [date('Y-m-d', strtotime('-6 day', $t)), $today],
        'lmonth' => [date('Y-m-01', strtotime('first day of last month', $t)), date('Y-m-t', strtotime('first day of last month', $t))],
        'quarter' => [date('Y-', $t) . sprintf('%02d', intdiv((int)date('n', $t) - 1, 3) * 3 + 1) . '-01', $today],
        'fy' => [((int)date('n', $t) >= $fyStart ? date('Y', $t) : (int)date('Y', $t) - 1) . '-' . sprintf('%02d', $fyStart) . '-01', $today],
        'custom' => (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) && $from <= $to) ? [$from, $to] : [date('Y-m-01', $t), $today],
        default => [date('Y-m-01', $t), $today],
    };
}
/** A login's saved layout cleaned against the cards it may see: [order of shown keys, hidden keys]. Unknown keys dropped; new cards appended. Pure. */
function dash_layout(array $saved, array $keys): array {
    $order = array_values(array_unique(array_filter((array)($saved['order'] ?? []), fn($k) => in_array($k, $keys, true))));
    foreach ($keys as $k) if (!in_array($k, $order, true)) $order[] = $k;
    $hidden = array_values(array_intersect((array)($saved['hidden'] ?? []), $keys));
    return [array_values(array_diff($order, $hidden)), $hidden];
}
/** Inline SVG bars for [[label, n]] — scaled to the largest, labels below. Pure (escapes labels). */
function dash_bars(array $bars, int $w = 260, int $h = 70): string {
    if (!$bars) return '';
    $max = max(1, ...array_map(fn($b) => (int)$b[1], $bars)); $n = count($bars); $bw = $w / $n;
    $o = '<svg class="dash-bars" viewBox="0 0 ' . $w . ' ' . ($h + 16) . '" role="img" aria-label="' . h(implode(', ', array_map(fn($b) => $b[0] . ' ' . $b[1], $bars))) . '">';
    foreach ($bars as $i => [$l, $v]) {
        $bh = max(1, (int)round((int)$v / $max * $h)); $x = $i * $bw + 2;
        $o .= '<rect x="' . round($x, 1) . '" y="' . ($h - $bh) . '" width="' . round(max(2, $bw - 4), 1) . '" height="' . $bh . '" rx="2"><title>' . h($l . ' — ' . $v) . '</title></rect>';
        if ($n <= 12) $o .= '<text x="' . round($x + ($bw - 4) / 2, 1) . '" y="' . ($h + 12) . '" text-anchor="middle">' . h(mb_strimwidth((string)$l, 0, 9, '…')) . '</text>';
    }
    return $o . '</svg>';
}
/** Whole number with grouping. Pure. */
function dash_n($n): string { return number_format((float)$n, 0); }

/* ------------------------------------------------------------------ database */

function dash_settings(): array { $s = module_states()['dash']['settings'] ?? []; return array_replace(DASH_DEFAULTS, array_intersect_key($s, DASH_DEFAULTS)); }
function dash_money(array $u): bool { return has_role($u, ...(array)dash_settings()['money_roles']); }
function dash_pref_get(PDO $db, int $uid): array {
    try { $q = $db->prepare("SELECT v FROM user_pref WHERE user_id = ? AND k = 'dash'"); $q->execute([$uid]); return json_decode((string)$q->fetchColumn(), true) ?: []; } catch (Throwable $e) { return []; }
}
function dash_pref_set(PDO $db, int $uid, array $v): void {
    $db->prepare("INSERT INTO user_pref (user_id, k, v) VALUES (?, 'dash', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)")->execute([$uid, json_encode($v)]);
}

/** SQL " AND <col> IN (...)" for the branch filter / the login's scope (null = every branch). */
function dash_br(array $c, string $col): string {
    $b = $c['branch'] ? [$c['branch']] : $c['scope'];
    if ($b === null) return '';
    return ' AND ' . $col . ' IN (' . (implode(',', array_map('intval', $b)) ?: '0') . ')';
}
function dash_one(PDO $db, string $sql, array $p = []) { $q = $db->prepare($sql); $q->execute($p); return $q->fetchColumn(); }
function dash_pairs(PDO $db, string $sql, array $p = []): array { $q = $db->prepare($sql); $q->execute($p); return array_map(fn($r) => [(string)$r[0], (int)$r[1]], $q->fetchAll(PDO::FETCH_NUM)); }

/**
 * The card catalogue: key => [area, title, source module, needs money?, builder]. A builder returns
 * ['value', 'sub', 'bars', 'link', 'tone'] or null.
 */
function dash_cards(): array {
    return [
        'people.head' => ['people', 'Headcount', 'employees', false, function (PDO $db, array $c) {
            $n = (int)dash_one($db, 'SELECT COUNT(*) FROM employee e WHERE e.active = 1 AND (e.last_day IS NULL OR e.last_day >= ?)' . dash_br($c, 'e.branch_id'), [$c['today']]);
            $by = dash_pairs($db, 'SELECT COALESCE(NULLIF(e.department, ""), "—"), COUNT(*) FROM employee e WHERE e.active = 1 AND (e.last_day IS NULL OR e.last_day >= ?)' . dash_br($c, 'e.branch_id') . ' GROUP BY 1 ORDER BY 2 DESC LIMIT 8', [$c['today']]);
            return ['value' => dash_n($n), 'sub' => 'on the roll today, by department', 'bars' => $by, 'link' => 'modules/employees/'];
        }],
        'people.moves' => ['people', 'Joiners and exits', 'employees', false, function (PDO $db, array $c) {
            $j = (int)dash_one($db, 'SELECT COUNT(*) FROM employee e WHERE e.doj BETWEEN ? AND ?' . dash_br($c, 'e.branch_id'), [$c['from'], $c['to']]);
            $x = (int)dash_one($db, 'SELECT COUNT(*) FROM employee e WHERE e.last_day BETWEEN ? AND ?' . dash_br($c, 'e.branch_id'), [$c['from'], $c['to']]);
            $nt = (int)dash_one($db, 'SELECT COUNT(*) FROM employee e WHERE e.resign_date IS NOT NULL AND e.last_day >= ?' . dash_br($c, 'e.branch_id'), [$c['today']]);
            return ['value' => "+$j / −$x", 'sub' => "joined / left in the period · $nt on notice", 'bars' => [['Joined', $j], ['Left', $x], ['On notice', $nt]], 'link' => 'modules/mis/', 'tone' => $x > $j ? 'warn' : 'ok'];
        }],
        'people.requests' => ['people', 'Requests', 'requests', false, function (PDO $db, array $c) {
            $by = dash_pairs($db, "SELECT m.name, COUNT(*) FROM rq_ticket t JOIN rq_team m ON m.id = t.team_id WHERE t.status NOT IN ('solution_provided','closed','rejected','cancelled')" . dash_br($c, 't.branch_id') . ' GROUP BY m.name ORDER BY 2 DESC LIMIT 8', []);
            $late = (int)dash_one($db, "SELECT COUNT(*) FROM rq_ticket t WHERE t.status NOT IN ('waiting_info','pending_approval','solution_provided','closed','rejected','cancelled') AND t.solve_due < NOW()" . dash_br($c, 't.branch_id'), []);
            return ['value' => dash_n(array_sum(array_column($by, 1))), 'sub' => "open requests, by team · $late late", 'bars' => $by, 'link' => 'modules/requests/', 'tone' => $late ? 'warn' : 'ok'];
        }],
        'time.today' => ['time', 'Present today', 'attendance', false, function (PDO $db, array $c) {
            $p = (int)dash_one($db, 'SELECT COUNT(DISTINCT p.emp_code) FROM attendance_punch p WHERE p.day = ?' . dash_br($c, 'p.branch_id'), [$c['today']]);
            $days = dash_pairs($db, 'SELECT DATE_FORMAT(p.day, "%d %b"), COUNT(DISTINCT p.emp_code) FROM attendance_punch p WHERE p.day BETWEEN ? AND ?' . dash_br($c, 'p.branch_id') . ' GROUP BY p.day ORDER BY p.day', [date('Y-m-d', strtotime($c['today'] . ' -13 day')), $c['today']]);
            return ['value' => dash_n($p), 'sub' => 'people who punched today · last 14 days', 'bars' => $days, 'link' => 'modules/attendance/'];
        }],
        'time.leave' => ['time', 'Leave', 'leave', false, function (PDO $db, array $c) {
            $on = (int)dash_one($db, "SELECT COUNT(DISTINCT r.emp_code) FROM leave_request r WHERE r.status = 'approved' AND ? BETWEEN r.from_date AND r.to_date" . dash_br($c, 'r.branch_id'), [$c['today']]);
            $w = dash_pairs($db, "SELECT r.status, COUNT(*) FROM leave_request r WHERE r.status IN ('manager','hr')" . dash_br($c, 'r.branch_id') . ' GROUP BY r.status');
            $t = dash_pairs($db, "SELECT COALESCE(NULLIF(r.leave_type, ''), 'No type yet'), ROUND(SUM(r.days)) FROM leave_request r WHERE r.status = 'approved' AND r.from_date BETWEEN ? AND ?" . dash_br($c, 'r.branch_id') . ' GROUP BY 1 ORDER BY 2 DESC LIMIT 8', [$c['from'], $c['to']]);
            $wait = array_sum(array_column($w, 1));
            return ['value' => dash_n($on), 'sub' => "on leave today · $wait waiting · days taken by type in the period", 'bars' => $t, 'link' => 'modules/leave/', 'tone' => $wait > 10 ? 'warn' : 'ok'];
        }],
        'money.claims' => ['money', 'Expense claims', 'claims', true, function (PDO $db, array $c) {
            $by = dash_pairs($db, "SELECT x.status, COUNT(*) FROM ec_claim x WHERE x.status IN ('submitted','audited','approved','returned') GROUP BY x.status");
            $amt = (float)dash_one($db, "SELECT COALESCE(SUM(COALESCE(x.approved_amount, x.amount)), 0) FROM ec_claim x WHERE x.status IN ('submitted','audited','approved')");
            $paid = (float)dash_one($db, "SELECT COALESCE(SUM(COALESCE(x.approved_amount, x.amount)), 0) FROM ec_claim x WHERE x.status = 'paid' AND x.paid_on BETWEEN ? AND ?", [$c['from'], $c['to']]);
            return ['value' => dash_n($amt), 'sub' => 'waiting to be paid · ' . dash_n($paid) . ' paid in the period', 'bars' => $by, 'link' => 'modules/claims/'];
        }],
        'money.bills' => ['money', 'Vendor bills', 'vendorbills', true, function (PDO $db, array $c) {
            $due = (float)dash_one($db, "SELECT COALESCE(SUM(b.amount), 0) FROM vb_bill b WHERE b.status IN ('submitted','checked','approved')" . dash_br($c, 'b.branch_id'));
            $late = (int)dash_one($db, "SELECT COUNT(*) FROM vb_bill b WHERE b.status IN ('submitted','checked','approved') AND b.due_date < ?" . dash_br($c, 'b.branch_id'), [$c['today']]);
            $by = dash_pairs($db, "SELECT b.kind, ROUND(SUM(b.amount)) FROM vb_bill b WHERE b.status = 'paid' AND b.paid_on BETWEEN ? AND ?" . dash_br($c, 'b.branch_id') . ' GROUP BY b.kind ORDER BY 2 DESC LIMIT 8', [$c['from'], $c['to']]);
            return ['value' => dash_n($due), 'sub' => "to pay · $late past due · paid in the period by kind", 'bars' => $by, 'link' => 'modules/vendorbills/', 'tone' => $late ? 'bad' : 'ok'];
        }],
        'money.payroll' => ['money', 'Payroll (last confirmed month)', 'payroll', true, function (PDO $db, array $c) {
            if (!data_allowed($c['u'], 'pay')) return null;
            $m = $db->query("SELECT ym, ver FROM pay_month WHERE status IN ('confirmed','released') ORDER BY ym DESC LIMIT 6")->fetchAll();
            if (!$m) return ['value' => '—', 'sub' => 'no confirmed month yet', 'bars' => [], 'link' => 'modules/payroll/'];
            $bars = []; $last = null;
            foreach (array_reverse($m) as $r) {
                $q = $db->prepare('SELECT data FROM pay_snapshot WHERE ym = ? AND ver = ?'); $q->execute([$r['ym'], (int)$r['ver']]);
                $cost = 0.0; $net = 0.0; $n = 0;
                foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $d) { $x = json_decode((string)$d, true) ?: []; $cost += (float)($x['cost'] ?? 0); $net += (float)($x['net'] ?? 0); $n++; }
                $bars[] = [date('M', strtotime($r['ym'] . '-01')), (int)round($cost)]; $last = [$r['ym'], $cost, $net, $n];
            }
            return ['value' => dash_n($last[1]), 'sub' => 'cost for ' . date('M Y', strtotime($last[0] . '-01')) . ' · net ' . dash_n($last[2]) . ' · ' . $last[3] . ' people · cost by month', 'bars' => $bars, 'link' => 'modules/payroll/'];
        }],
        'money.books' => ['money', 'Books', 'finance', true, function (PDO $db, array $c) {
            require_once WN_ROOT . '/lib/fin_more.php';
            $R = fin_rights($db, $c['u']);
            if (empty($R['view'])) return null;
            $M = fin_mgmt($db, $R, $c['u'], $c['today'], max(1, (int)org('fy_start_month')));
            $bars = array_map(fn($r) => [date('M', strtotime($r[0] . '-01')), (int)round($r[3] / 100)], $M['months']);
            return ['value' => fin_amt($M['cash'], org('currency') === 'INR'), 'sub' => 'bank and cash · profit by month · ' . (int)$M['open_lines'] . ' bank lines to reconcile', 'bars' => $bars, 'link' => 'modules/finance/index.php?v=mgmt'];
        }],
        'sales.orders' => ['sales', 'Orders', 'crm', false, function (PDO $db, array $c) {
            $n = (int)dash_one($db, "SELECT COUNT(*) FROM crm_order o WHERE o.status <> 'Draft' AND DATE(o.received_at) BETWEEN ? AND ?" . dash_br($c, 'o.branch_id'), [$c['from'], $c['to']]);
            $v = $c['money'] ? (float)dash_one($db, "SELECT COALESCE(SUM(o.order_value), 0) FROM crm_order o WHERE o.status NOT IN ('Draft','Cancelled') AND DATE(o.received_at) BETWEEN ? AND ?" . dash_br($c, 'o.branch_id'), [$c['from'], $c['to']]) : null;
            $by = dash_pairs($db, "SELECT o.status, COUNT(*) FROM crm_order o WHERE o.status NOT IN ('Draft','Closed','Cancelled')" . dash_br($c, 'o.branch_id') . ' GROUP BY o.status');
            return ['value' => dash_n($n), 'sub' => 'received in the period' . ($v !== null ? ' · value ' . dash_n($v) . ' before tax' : '') . ' · open orders by status', 'bars' => $by, 'link' => 'modules/crm/orders.php'];
        }],
        'sales.enquiries' => ['sales', 'Enquiry pipeline', 'enquiries', false, function (PDO $db, array $c) {
            $by = dash_pairs($db, 'SELECT q.status, COUNT(*) FROM enq_enquiry q WHERE q.removed_at IS NULL AND q.enquiry_date BETWEEN ? AND ?' . dash_br($c, 'q.branch_id') . ' GROUP BY q.status', [$c['from'], $c['to']]);
            $m = array_column($by, 1, 0); $tot = array_sum($m); $won = $m['won'] ?? 0; $lost = $m['lost'] ?? 0;
            $due = (int)dash_one($db, "SELECT COUNT(*) FROM enq_enquiry q WHERE q.removed_at IS NULL AND q.status IN ('new','contacted','quoted','negotiation') AND q.follow_up <= ?" . dash_br($c, 'q.branch_id'), [$c['today']]);
            $bars = []; foreach (['new' => 'New', 'contacted' => 'Contacted', 'quoted' => 'Quoted', 'negotiation' => 'Negotiation', 'won' => 'Won', 'lost' => 'Lost'] as $k => $l) $bars[] = [$l, (int)($m[$k] ?? 0)];
            return ['value' => dash_n($tot), 'sub' => 'enquiries in the period · win rate ' . ($won + $lost ? round($won * 100 / ($won + $lost)) . '%' : '—') . " · $due follow-ups due", 'bars' => $bars, 'link' => 'modules/enquiries/', 'tone' => $due > 0 ? 'warn' : 'ok'];
        }],
        'sales.quotes' => ['sales', 'Quotations', 'quotes', false, function (PDO $db, array $c) {
            $by = dash_pairs($db, 'SELECT q.status, COUNT(*) FROM qt_quote q WHERE q.quote_date BETWEEN ? AND ?' . dash_br($c, 'q.branch_id') . ' GROUP BY q.status', [$c['from'], $c['to']]);
            $m = array_column($by, 1, 0); $won = $m['Won'] ?? 0; $lost = $m['Lost'] ?? 0;
            return ['value' => dash_n(array_sum($m)), 'sub' => 'made in the period · won ' . $won . ' · lost ' . $lost . ($won + $lost ? ' · win rate ' . round($won * 100 / ($won + $lost)) . '%' : ''), 'bars' => $by, 'link' => 'modules/quotes/'];
        }],
        'sales.leads' => ['sales', 'Leads', 'marketing', false, function (PDO $db, array $c) {
            $by = dash_pairs($db, 'SELECT l.kind, COUNT(*) FROM mk_lead l WHERE DATE(l.lead_at) BETWEEN ? AND ? GROUP BY l.kind ORDER BY 2 DESC', [$c['from'], $c['to']]);
            $enq = (int)dash_one($db, 'SELECT COUNT(*) FROM mk_lead l WHERE l.enquiry_id IS NOT NULL AND DATE(l.lead_at) BETWEEN ? AND ?', [$c['from'], $c['to']]);
            return ['value' => dash_n(array_sum(array_column($by, 1))), 'sub' => "leads in the period · $enq became enquiries · by source", 'bars' => $by, 'link' => 'modules/marketing/'];
        }],
        'ops.purchase' => ['ops', 'Purchase orders', 'purchase', false, function (PDO $db, array $c) {
            $by = dash_pairs($db, "SELECT x.status, COUNT(*) FROM pur_order x WHERE x.status NOT IN ('cancelled')" . dash_br($c, 'x.branch_id') . ' AND (x.status <> "issued" OR DATE(x.issued_at) BETWEEN ? AND ?) GROUP BY x.status', [$c['from'], $c['to']]);
            $m = array_column($by, 1, 0); $wait = ($m['mgr'] ?? 0) + ($m['ceo'] ?? 0);
            return ['value' => dash_n($wait), 'sub' => 'waiting for approval · by status (issued in the period)', 'bars' => $by, 'link' => 'modules/purchase/', 'tone' => $wait ? 'warn' : 'ok'];
        }],
        'ops.stock' => ['ops', 'Stock below minimum', 'stock', false, function (PDO $db, array $c) {
            $rows = dash_pairs($db, 'SELECT i.name, 1 FROM stk_level l JOIN stk_item i ON i.id = l.item_id AND i.active = 1 LEFT JOIN stk_bal b ON b.branch_id = l.branch_id AND b.item_id = l.item_id WHERE l.min_qty > 0 AND COALESCE(b.qty, 0) < l.min_qty' . dash_br($c, 'l.branch_id') . ' LIMIT 500');
            return ['value' => dash_n(count($rows)), 'sub' => 'items under their minimum at a branch', 'bars' => [], 'link' => 'modules/stock/', 'tone' => $rows ? 'bad' : 'ok'];
        }],
        'ops.quality' => ['ops', 'Complaints & CAPA', 'quality', false, function (PDO $db, array $c) {
            $by = dash_pairs($db, "SELECT x.status, COUNT(*) FROM qc_case x WHERE x.status NOT IN ('Closed','Rejected','Draft')" . dash_br($c, 'x.branch_id') . ' GROUP BY x.status');
            $late = (int)dash_one($db, "SELECT COUNT(*) FROM qc_case x WHERE x.status NOT IN ('Closed','Rejected','Draft') AND x.target_close < ?" . dash_br($c, 'x.branch_id'), [$c['today']]);
            return ['value' => dash_n(array_sum(array_column($by, 1))), 'sub' => "open · $late past the target date", 'bars' => $by, 'link' => 'modules/quality/', 'tone' => $late ? 'bad' : 'ok'];
        }],
        'ops.assets' => ['ops', 'Assets', 'assets', false, function (PDO $db, array $c) {
            $by = dash_pairs($db, 'SELECT a.status, COUNT(*) FROM asset a WHERE 1' . dash_br($c, 'a.branch_id') . ' GROUP BY a.status ORDER BY 2 DESC');
            $w = (int)dash_one($db, 'SELECT COUNT(*) FROM asset a WHERE a.warranty_till BETWEEN ? AND ?' . dash_br($c, 'a.branch_id'), [$c['today'], date('Y-m-d', strtotime($c['today'] . ' +60 day'))]);
            return ['value' => dash_n(array_sum(array_column($by, 1))), 'sub' => "on the register · $w warranties ending in 60 days", 'bars' => $by, 'link' => 'modules/assets/'];
        }],
        'service.visitors' => ['service', 'Visitors', 'visitors', false, function (PDO $db, array $c) {
            $in = (int)dash_one($db, 'SELECT COUNT(*) FROM visit v WHERE v.check_in_at IS NOT NULL AND v.check_out_at IS NULL' . dash_br($c, 'v.branch_id'));
            $days = dash_pairs($db, 'SELECT DATE_FORMAT(DATE(v.check_in_at), "%d %b"), COUNT(*) FROM visit v WHERE DATE(v.check_in_at) BETWEEN ? AND ?' . dash_br($c, 'v.branch_id') . ' GROUP BY DATE(v.check_in_at) ORDER BY DATE(v.check_in_at) LIMIT 31', [$c['from'], $c['to']]);
            return ['value' => dash_n($in), 'sub' => 'inside now · visits by day in the period', 'bars' => $days, 'link' => 'modules/visitors/'];
        }],
        'service.tasks' => ['service', 'My tasks', 'tasks', false, function (PDO $db, array $c) {
            $o = (int)dash_one($db, 'SELECT COUNT(*) FROM task t WHERE t.removed_at IS NULL AND t.done_at IS NULL AND t.assignee_id = ?', [$c['uid']]);
            $late = (int)dash_one($db, 'SELECT COUNT(*) FROM task t WHERE t.removed_at IS NULL AND t.done_at IS NULL AND t.assignee_id = ? AND t.due_date < ?', [$c['uid'], $c['today']]);
            $given = (int)dash_one($db, 'SELECT COUNT(*) FROM task t WHERE t.removed_at IS NULL AND t.done_at IS NULL AND t.owner_id = ? AND t.assignee_id <> ?', [$c['uid'], $c['uid']]);
            return ['value' => dash_n($o), 'sub' => "open for you · $late overdue · $given you gave others", 'bars' => [['Open', $o], ['Overdue', $late], ['Given', $given]], 'link' => 'modules/tasks/', 'tone' => $late ? 'bad' : 'ok'];
        }],
        'service.training' => ['service', 'Training', 'training', false, function (PDO $db, array $c) {
            $by = dash_pairs($db, "SELECT t.kind, COUNT(*) FROM tr_record t WHERE t.removed_at IS NULL AND t.status = 'completed' AND t.end_on BETWEEN ? AND ? GROUP BY t.kind ORDER BY 2 DESC", [$c['from'], $c['to']]);
            $h = (float)dash_one($db, "SELECT COALESCE(SUM(COALESCE(t.hours, t.days * 8)), 0) FROM tr_record t WHERE t.removed_at IS NULL AND t.status = 'completed' AND t.end_on BETWEEN ? AND ?", [$c['from'], $c['to']]);
            return ['value' => dash_n(array_sum(array_column($by, 1))), 'sub' => 'completed in the period · ' . dash_n($h) . ' hours · by kind', 'bars' => $by, 'link' => 'modules/training/'];
        }],
    ];
}

/** The cards this login may see: key => [area, title, builder]. */
function dash_allowed(array $u): array {
    $money = dash_money($u); $o = [];
    foreach (dash_cards() as $k => [$area, $title, $mod, $needMoney, $fn]) {
        if (!module_allowed($u, $mod)) continue;
        if ($needMoney && !$money) continue;
        $o[$k] = [$area, $title, $fn];
    }
    return $o;
}
/** Build one card; null when its table is not there yet or its own rule says no. */
function dash_build(PDO $db, callable $fn, array $ctx): ?array {
    try { $r = $fn($db, $ctx); return $r ? $r + ['bars' => [], 'tone' => 'ok', 'sub' => ''] : null; } catch (Throwable $e) { return null; }
}
