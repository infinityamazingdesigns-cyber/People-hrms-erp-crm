-- Bring in data: who sent an imported KYC change (user_id stays 0 for those, so the person's own change is never
-- withdrawn by an import), and an append-only record of every saved import (counts only, never values).
ALTER TABLE employee_kyc_change ADD COLUMN sent_by INT NULL AFTER user_id;
CREATE TABLE IF NOT EXISTS data_import (
  id INT AUTO_INCREMENT PRIMARY KEY,
  kind VARCHAR(16) NOT NULL,
  file_name VARCHAR(160) NOT NULL DEFAULT '',
  file_sha CHAR(64) NOT NULL DEFAULT '',
  rows_read INT NOT NULL DEFAULT 0,
  saved INT NOT NULL DEFAULT 0,
  skipped INT NOT NULL DEFAULT 0,
  by_user INT NOT NULL,
  at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY k_kind (kind, id)
) DEFAULT CHARSET=utf8mb4;
