<?php
// Cron (optional, every minute): run every background job that is due. Without cron the site runs them after pages.
//   php tools/jobs.php            due jobs only
//   php tools/jobs.php --now      every job whose module is on, now
//   php tools/jobs.php --job=mail one job, now
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../lib/jobs.php';
$db = pdo(); $opt = getopt('', ['now', 'job:']);
if (isset($opt['job'])) { [$ran, $ok, $msg] = jobs_run_one($db, (string)$opt['job'], 'cron', true); echo ($ran ? ($ok ? 'ok' : 'FAILED') : 'skipped') . ": $msg\n"; exit($ok ? 0 : 1); }
if (isset($opt['now'])) { foreach (array_keys(jobs_catalog()) as $k) { [$ran, $ok, $msg] = jobs_run_one($db, $k, 'cron', true); echo "$k: " . ($ran ? ($ok ? '' : 'FAILED ') : 'skipped – ') . "$msg\n"; } exit; }
foreach (jobs_run_due($db, 'cron', 50) as $k => $msg) echo "$k: $msg\n";
