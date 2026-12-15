-- Documents before the offer: HR asks a candidate (on the candidate portal) for documents and bank details; HR checks
-- each one; verified ones are copied into the joiner's KYC (bank details go to the KYC desk to verify). Files live in
-- the database; nothing is deleted (a file taken back is switched off); bank details are sealed.
CREATE TABLE IF NOT EXISTS cand_doc_req (
  access_id INT NOT NULL PRIMARY KEY,
  items VARCHAR(300) NOT NULL,
  due DATE NULL,
  note VARCHAR(500) NOT NULL DEFAULT '',
  asked_by INT NULL, asked_at DATETIME NOT NULL,
  sent_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cand_doc_item (
  access_id INT NOT NULL,
  item VARCHAR(16) NOT NULL,
  state VARCHAR(10) NOT NULL DEFAULT '',            -- '' | sent | na | verified | redo
  na_why VARCHAR(200) NOT NULL DEFAULT '',
  hr_note VARCHAR(300) NOT NULL DEFAULT '',
  hr_by INT NULL, hr_at DATETIME NULL, updated_at DATETIME NULL,
  PRIMARY KEY (access_id, item)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cand_doc_file (
  id INT AUTO_INCREMENT PRIMARY KEY,
  access_id INT NOT NULL,
  item VARCHAR(16) NOT NULL,
  name VARCHAR(200) NOT NULL,
  mime VARCHAR(40) NOT NULL,
  size INT NOT NULL,
  sha256 CHAR(64) NOT NULL,
  data LONGBLOB NOT NULL,
  uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  off_at DATETIME NULL,
  KEY k_cdf (access_id, item)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cand_bank (
  access_id INT NOT NULL PRIMARY KEY,
  box TEXT NOT NULL,                                -- seal(JSON)
  hint VARCHAR(200) NOT NULL DEFAULT '',
  saved_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cand_doc_kyc (
  file_id INT NOT NULL PRIMARY KEY,                 -- each candidate file copied once
  access_id INT NOT NULL,
  emp_code VARCHAR(32) NOT NULL,
  doc_id INT NULL,
  by_user INT NOT NULL,
  at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cand_bank_kyc (
  access_id INT NOT NULL,
  box_sha CHAR(64) NOT NULL,                        -- the saved bank details sent to the KYC desk once
  emp_code VARCHAR(32) NOT NULL,
  change_id INT NULL,
  by_user INT NOT NULL,
  at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (access_id, box_sha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
