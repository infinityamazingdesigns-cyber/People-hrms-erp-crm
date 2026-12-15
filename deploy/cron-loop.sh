#!/bin/sh
# The scheduled jobs for Docker (no crontab inside the container): every minute, run whatever is due (lib/jobs.php).
cd /var/www/html || exit 1
while :; do
  [ -s config.php ] && php tools/jobs.php
  sleep $((60 - $(date +%S)))
done
