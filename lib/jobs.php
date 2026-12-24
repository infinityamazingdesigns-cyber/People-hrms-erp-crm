<?php
/**
 * Background jobs without cron. Every job that used to need a cron line runs right after a page has been sent
 * (`jobs_after_response()`), at most once per its interval for the whole site, one run at a time (claimed with an
 * atomic UPDATE). Cron still works and is the fastest: `php tools/jobs.php` runs whatever is due; the old one-job
 * scripts in tools/ go through the same runner. Setting `jobs_mode` (app_kv): page (default) / cron (pages never run jobs).
 * A failed job never breaks a page; it is logged and tried again on its next turn.
 */
declare(strict_types=1);

/** key => [label, module that must be on, seconds between runs, lib file, runner]. Runner returns a short summary. */
function jobs_catalog(): array {
    return [
        'mail' => ['Email outbox: send and retry', 'email', 120, 'mail.php', function (PDO $db): string {
            $r = mail_drain($db, null, null, 50); kv_set($db, 'mail_job_last', json_encode(['at' => time()] + $r));
            return "sent {$r['sent']}, failed {$r['failed']}, waiting {$r['waiting']}"; }],
        'tasks' => ['Task reminders', 'tasks', 60, 'tasks.php', fn(PDO $db): string => tk_remind_tick($db) . ' reminder(s)'],
        'movement' => ['Staff movement late alerts', 'movement', 300, 'movement.php', fn(PDO $db): string => mv_alert_tick($db) . ' alert(s)'],
        'approvals' => ['Approval reminders, escalation, weekly summary', 'approvals', 3600, 'approvals.php', function (PDO $db): string {
            [$r, $e, $d] = appr_tick($db); return "$r reminder(s), $e escalation(s), $d summary(ies)"; }],
        'vendorbills' => ['Repeating vendor bills, bills falling due', 'vendorbills', 3600, 'vendorbills.php', function (PDO $db): string {
            [$m, $t] = vb_repeat_tick($db); return "$m draft(s), $t due warning(s)"; }],
        'quality' => ['Complaints & CAPA reminders', 'quality', 3600, 'quality.php', fn(PDO $db): string => qc_alert_tick($db) . ' reminder(s)'],
        'contracts' => ['Agreements and documents ending soon', 'contracts', 6 * 3600, 'contracts.php', fn(PDO $db): string => ct_alert_tick($db, date('Y-m-d')) . ' reminder(s)'],
        'certs' => ['Certificates ending soon', 'certs', 6 * 3600, 'certs.php', fn(PDO $db): string => crt_alert_tick($db, date('Y-m-d')) . ' reminder(s)'],
        'requests' => ['Request desk reminders, late steps, closing', 'requests', 900, 'requests.php', function (PDO $db): string { [$n, $c] = rq_tick($db); return "$n notice(s), $c closed"; }],
        'courier' => ['Courier photos past retention', 'courier', 6 * 3600, 'courier.php', fn(PDO $db): string => cour_purge($db, true) . ' photo(s) cleared'],
    ];
}

const JOBS_SITE_GAP = 60;      // a page looks for due jobs at most once a minute (site-wide)
const JOBS_CLAIM_SECS = 300;   // a claimed run is someone else's for 5 minutes (a crashed run frees itself)
const JOBS_PAGE_BUDGET = 25;   // seconds of work after one page

/* ---------------- pure ---------------- */

/** Jobs due at $now from saved rows (job => ['next_at','claim_until']) and the modules that are on, most overdue first. Pure. */
function jobs_due(array $catalog, array $rows, array $modsOn, int $now): array {
    $o = [];
    foreach ($catalog as $k => $j) {
        if (!in_array($j[1], $modsOn, true)) continue;
        $r = $rows[$k] ?? ['next_at' => 0, 'claim_until' => 0];
        if ((int)$r['next_at'] <= $now && (int)$r['claim_until'] < $now) $o[$k] = (int)$r['next_at'];
    }
    asort($o);   // stable: equal times keep the catalog's order
    return array_keys($o);
}
/** A short, safe summary line (no newlines, capped). Pure. */
function jobs_msg(string $m): string { return mb_substr(trim(preg_replace('/\s+/', ' ', $m)), 0, 250); }
/** Healthy / late / failing / off / never for the status screen. Pure. */
function jobs_state(array $j, ?array $r, bool $on, int $now): string {
    if (!$on) return 'off';
    if (!$r || $r['last_at'] === null) return 'never';
    if ((int)$r['last_ok'] === 0) return 'failing';
    return $now - strtotime((string)$r['last_at']) > max(3 * (int)$j[2], 900) ? 'late' : 'ok';
}

/* ---------------- runner ---------------- */

function jobs_mode(PDO $db): string { require_once __DIR__ . '/mail.php'; $m = kv_get($db, 'jobs_mode'); return $m === 'cron' ? 'cron' : 'page'; }

function jobs_rows(PDO $db): array {
    $o = []; foreach ($db->query('SELECT * FROM job_run') as $r) $o[$r['job']] = $r; return $o;
}
function jobs_mods_on(): array { return array_values(array_filter(array_unique(array_column(jobs_catalog(), 1)), 'module_on')); }

/** Claim one job (atomic). $force ignores the interval but never a run already going. */
function jobs_claim(PDO $db, string $k, int $now, bool $force = false): bool {
    $db->prepare('INSERT IGNORE INTO job_run (job) VALUES (?)')->execute([$k]);
    $q = $db->prepare('UPDATE job_run SET claim_until = ? WHERE job = ? AND claim_until < ?' . ($force ? '' : ' AND next_at <= ?'));
    $q->execute($force ? [$now + JOBS_CLAIM_SECS, $k, $now] : [$now + JOBS_CLAIM_SECS, $k, $now, $now]);
    return $q->rowCount() === 1;
}

/** Run one job now (if it can be claimed). Returns [ran?, ok, message]. */
function jobs_run_one(PDO $db, string $k, string $via = 'page', bool $force = false): array {
    $cat = jobs_catalog(); if (!isset($cat[$k])) return [false, false, 'Unknown job'];
    $j = $cat[$k]; $now = time();
    if (!module_on($j[1])) return [false, true, 'Module is off'];
    if (!jobs_claim($db, $k, $now, $force)) return [false, true, 'Already running or not due'];
    $t0 = microtime(true); $ok = true;
    try { require_once __DIR__ . '/' . $j[3]; $msg = (string)($j[4])($db); }
    catch (Throwable $e) { $ok = false; $msg = 'Failed: ' . $e->getMessage(); error_log("job $k: " . $e->getMessage()); }
    if ($db->inTransaction()) { try { $db->rollBack(); } catch (Throwable $e) {} }
    $ms = (int)round((microtime(true) - $t0) * 1000); $msg = jobs_msg($msg);
    $db->prepare('UPDATE job_run SET last_at = NOW(), last_ok = ?, last_msg = ?, last_ms = ?, runs = runs + 1, fails = fails + ?, claim_until = 0, next_at = ? WHERE job = ?')
       ->execute([$ok ? 1 : 0, $msg, $ms, $ok ? 0 : 1, time() + (int)$j[2], $k]);
    // log only runs that did something or failed, so the log stays small
    if (!$ok || preg_match('/[1-9]/', $msg)) $db->prepare('INSERT INTO job_log (job, at, ok, msg, ms, via) VALUES (?, NOW(), ?, ?, ?, ?)')->execute([$k, $ok ? 1 : 0, $msg, $ms, $via]);
    return [true, $ok, $msg];
}

/** Run every due job within a time budget. Returns job => message for those that ran. */
function jobs_run_due(PDO $db, string $via = 'page', int $budget = JOBS_PAGE_BUDGET, int $max = 99): array {
    $t0 = time(); $out = [];
    foreach (jobs_due(jobs_catalog(), jobs_rows($db), jobs_mods_on(), time()) as $k) {
        if (time() - $t0 >= $budget || count($out) >= $max) break;
        [$ran, , $msg] = jobs_run_one($db, $k, $via);
        if ($ran) $out[$k] = $msg;
    }
    return $out;
}

/** Hand the finished page to the visitor before the jobs run (PHP-FPM, LiteSpeed). False when the server cannot. */
function jobs_finish_page(): bool {
    if (function_exists('fastcgi_finish_request')) return (bool)@fastcgi_finish_request();
    if (function_exists('litespeed_finish_request')) return (bool)@litespeed_finish_request();
    return false;
}

/** Called once per web request: at most once a minute site-wide, run due jobs after the page has been sent. Never throws. */
function jobs_after_response(): void {
    static $done = false; if ($done || PHP_SAPI === 'cli') return; $done = true;
    try {
        $db = pdo(); $now = time();
        if (jobs_mode($db) !== 'page') return;
        $db->exec("INSERT IGNORE INTO job_run (job) VALUES ('_site')");
        $q = $db->prepare("UPDATE job_run SET next_at = ? WHERE job = '_site' AND next_at <= ?");
        $q->execute([$now + JOBS_SITE_GAP, $now]);
        if ($q->rowCount() !== 1) return;
    } catch (Throwable $e) { return; }   // tables not made yet (before migration) or no database
    register_shutdown_function(function () {
        $early = jobs_finish_page();
        ignore_user_abort(true); @set_time_limit(JOBS_PAGE_BUDGET + 30);
        // a server that cannot hand the page over first runs a few quick jobs only, most overdue first, so nobody waits long
        try { jobs_run_due(pdo(), 'page', $early ? JOBS_PAGE_BUDGET : 2, $early ? 99 : 3); } catch (Throwable $e) { error_log('jobs: ' . $e->getMessage()); }
    });
}

function jobs_log(PDO $db, int $limit = 50): array {
    return $db->query('SELECT * FROM job_log ORDER BY id DESC LIMIT ' . max(1, min(500, $limit)))->fetchAll();
}
