<?php
// Complaints & CAPA reminders (overdue actions, cases with no update, cases nobody took). Run hourly from cron:
//   php tools/qc_alerts.php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../lib/jobs.php';
// Same runner as the site and tools/jobs.php, so the Background jobs screen shows this run.
[$ran, $ok, $msg] = jobs_run_one(pdo(), 'quality', 'cron', true);
echo ($ran ? ($ok ? '' : 'FAILED ') : 'skipped – ') . $msg . "\n";
exit($ok ? 0 : 1);
