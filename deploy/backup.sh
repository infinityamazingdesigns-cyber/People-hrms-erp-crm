#!/bin/sh
# Usage: sh deploy/backup.sh <site folder> <backup folder>. Dumps the database named in config.php and copies config.php
# (it holds the sealing key — without it sealed ID / bank details cannot be read). Keeps 30 days.
set -e
SITE=${1:?site folder}; OUT=${2:?backup folder}; D=$(date +%Y%m%d-%H%M)
mkdir -p "$OUT"
eval "$(php -r '$c = require $argv[1]."/config.php"; foreach (["db_host","db_name","db_user","db_pass"] as $k) echo strtoupper($k)."=".escapeshellarg((string)$c[$k])."\n";' "$SITE")"
MYSQL_PWD="$DB_PASS" mysqldump --single-transaction --routines -h "$DB_HOST" -u "$DB_USER" "$DB_NAME" | gzip > "$OUT/db-$D.sql.gz"
cp "$SITE/config.php" "$OUT/config-$D.php"; chmod 600 "$OUT/config-$D.php"
[ -d "$SITE/uploads" ] && tar -czf "$OUT/uploads-$D.tgz" -C "$SITE" uploads
find "$OUT" -type f -mtime +30 -delete
# tell the site a backup was taken (the go-live checklist shows it)
MYSQL_PWD="$DB_PASS" mysql -h "$DB_HOST" -u "$DB_USER" "$DB_NAME" -e "INSERT INTO app_kv (k, v) VALUES ('backup_last', NOW()) ON DUPLICATE KEY UPDATE v = VALUES(v)" || true
echo "backup $D done"
