<?php
// Cron (every minute): send task reminders that are due as notices (and emails when set). CLI only.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../lib/jobs.php';
// Same runner as the site and tools/jobs.php, so the Background jobs screen shows this run.
[$ran, $ok, $msg] = jobs_run_one(pdo(), 'tasks', 'cron', true);
echo ($ran ? ($ok ? '' : 'FAILED ') : 'skipped – ') . $msg . "\n";
exit($ok ? 0 : 1);
