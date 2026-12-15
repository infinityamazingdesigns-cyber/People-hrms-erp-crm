-- Courier register: parcels received for people (inward) and sent by people (outward), with photos kept in the database.
-- Nothing is deleted except photo bytes after the retention period; corrections keep the earlier value.
CREATE TABLE IF NOT EXISTS cour_entry (
  id INT AUTO_INCREMENT PRIMARY KEY,
  entry_no VARCHAR(24) NULL,
  dir VARCHAR(3) NOT NULL,                          -- in, out
  branch_id INT NOT NULL,
  company VARCHAR(80) NOT NULL DEFAULT '',
  awb VARCHAR(40) NOT NULL DEFAULT '',
  awb_key VARCHAR(160) NULL,
  dup_reason VARCHAR(300) NOT NULL DEFAULT '',
  party_name VARCHAR(160) NOT NULL DEFAULT '',      -- sender (in) / recipient (out)
  party_city VARCHAR(80) NOT NULL DEFAULT '',
  postcode VARCHAR(12) NOT NULL DEFAULT '',
  reference VARCHAR(120) NOT NULL DEFAULT '',
  emp_code VARCHAR(30) NULL,                        -- addressee (in) / sender (out)
  emp_name VARCHAR(120) NOT NULL DEFAULT '',
  emp_dept VARCHAR(80) NOT NULL DEFAULT '',
  addr_to VARCHAR(80) NOT NULL DEFAULT '',          -- a department / General when no name is on it
  kind VARCHAR(10) NOT NULL,
  pieces SMALLINT NOT NULL DEFAULT 1,
  cond VARCHAR(8) NOT NULL DEFAULT 'ok',
  remarks VARCHAR(300) NOT NULL DEFAULT '',
  status VARCHAR(10) NOT NULL,                      -- received, handed, returned, refused, booked, dispatched
  at DATETIME NOT NULL,
  handed_at DATETIME NULL, dispatched_at DATETIME NULL, closed_at DATETIME NULL,
  close_reason VARCHAR(300) NOT NULL DEFAULT '',
  taken_code VARCHAR(30) NULL, taken_name VARCHAR(120) NOT NULL DEFAULT '', handed_by INT NULL,
  form_token CHAR(32) NULL,
  created_by INT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_no (entry_no), UNIQUE KEY uk_awb (awb_key), UNIQUE KEY uk_token (form_token),
  KEY k_branch (branch_id, at), KEY k_status (status), KEY k_emp (emp_code, at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cour_photo (
  id INT AUTO_INCREMENT PRIMARY KEY,
  entry_id INT NOT NULL,
  kind VARCHAR(10) NOT NULL,                        -- parcel, label, damage, handover, receipt
  bytes MEDIUMBLOB NULL,
  size INT NOT NULL DEFAULT 0,
  by_user INT NULL, taken_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  purged_at DATETIME NULL,
  KEY k_entry (entry_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cour_correction (
  id INT AUTO_INCREMENT PRIMARY KEY,
  entry_id INT NOT NULL,
  field VARCHAR(16) NOT NULL,
  old_value VARCHAR(300) NULL, new_value VARCHAR(300) NULL,
  reason VARCHAR(300) NOT NULL,
  by_user INT NULL, at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY k_entry (entry_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
