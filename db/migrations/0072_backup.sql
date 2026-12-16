-- Backup & restore: an append-only log (who, when, size, counts — never contents) and the one restore in progress.
-- Neither table is ever replaced by a restore, so the history and the undo survive it.
CREATE TABLE IF NOT EXISTS backup_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  kind VARCHAR(12) NOT NULL,            -- backup | check | stage | restore | undo | failed
  at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  by_user INT NOT NULL,
  file_sha CHAR(64) NOT NULL DEFAULT '',
  size_bytes BIGINT NOT NULL DEFAULT 0,
  tables_n INT NOT NULL DEFAULT 0,
  rows_n BIGINT NOT NULL DEFAULT 0,
  note VARCHAR(400) NOT NULL DEFAULT ''
) DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS restore_state (
  id TINYINT NOT NULL PRIMARY KEY,
  stage VARCHAR(12) NOT NULL,           -- staged | restored
  tables_json MEDIUMTEXT NOT NULL,
  file_sha CHAR(64) NOT NULL DEFAULT '',
  made_at DATETIME NOT NULL,
  by_user INT NOT NULL,
  report MEDIUMTEXT NOT NULL
) DEFAULT CHARSET=utf8mb4;
