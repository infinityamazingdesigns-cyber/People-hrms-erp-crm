<?php
// Cron (hourly): approval reminders to the current approvers, escalation (when switched on) and the weekly summary
// (when switched on, to people who asked for it). Notices only — never decides anything. CLI only.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../lib/approvals.php';
if (!module_on('approvals')) exit;
[$r, $e, $d] = appr_tick(pdo());
echo "$r reminder(s), $e escalation(s), $d weekly summary(ies)\n";
