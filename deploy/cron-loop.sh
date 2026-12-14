#!/bin/sh
# The scheduled jobs for Docker (no crontab inside the container). Same schedule as docs/SETUP.md.
cd /var/www/html || exit 1
while :; do
  m=$(date +%M); h=$(date +%H)
  if [ -s config.php ]; then
    php tools/task_remind.php
    [ $(expr $m % 5) -eq 0 ] && { php tools/mail_drain.php; php tools/mv_alerts.php; }
    [ "$m" = "07" ] && php tools/vb_repeat.php
    [ "$m" = "17" ] && php tools/appr_tick.php
    [ "$m" = "13" ] && php tools/qc_alerts.php
    [ "$h$m" = "0620" ] && php tools/ct_alerts.php
  fi
  sleep $((60 - $(date +%S)))
done
