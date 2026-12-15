-- Uniform, PPE & quarters: one stock line per item + size + branch, a ledger of movements (stock is the sum of the
-- ledger, never stored), staff quarters rooms and bed stays. Stationery requests with item lines.
-- Nothing is deleted: a wrong movement is reversed by an opposite line; rooms / items are switched off with a reason;
-- a stay is ended (vacated), never removed.
CREATE TABLE IF NOT EXISTS unf_item (
  id INT AUTO_INCREMENT PRIMARY KEY,
  branch_id INT NOT NULL,
  category VARCHAR(12) NOT NULL,                    -- uniform, ppe, bag, diary, other
  name VARCHAR(80) NOT NULL,
  size VARCHAR(20) NOT NULL DEFAULT '',
  unit VARCHAR(12) NOT NULL DEFAULT 'pcs',
  reorder_at INT NOT NULL DEFAULT 0,
  life_months SMALLINT NOT NULL DEFAULT 0,          -- next set due after this many months (0 = none)
  active TINYINT(1) NOT NULL DEFAULT 1,
  off_reason VARCHAR(255) NOT NULL DEFAULT '',
  created_by INT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_item (branch_id, name, size)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS unf_move (
  id INT AUTO_INCREMENT PRIMARY KEY,
  item_id INT NOT NULL,
  kind VARCHAR(8) NOT NULL,                         -- open, in, issue, return, adj, rev
  qty INT NOT NULL,                                 -- always positive as entered
  delta INT NOT NULL,                               -- what it does to stock (signed)
  hold INT NOT NULL DEFAULT 0,                      -- what it does to the person's holding (signed)
  person_kind VARCHAR(6) NOT NULL DEFAULT '',       -- emp, worker, party, ''
  person_code VARCHAR(32) NOT NULL DEFAULT '',
  person_name VARCHAR(120) NOT NULL DEFAULT '',
  slip_no VARCHAR(30) NOT NULL DEFAULT '',
  inst_by VARCHAR(120) NOT NULL DEFAULT '',         -- on whose instruction
  inst_how VARCHAR(40) NOT NULL DEFAULT '',
  inst_ref VARCHAR(120) NOT NULL DEFAULT '',
  note VARCHAR(255) NOT NULL DEFAULT '',
  on_day DATE NOT NULL,
  rev_of INT NULL, reversed_by INT NULL,
  by_user INT NOT NULL, at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  conf_by INT NULL, conf_at DATETIME NULL,
  form_token CHAR(32) NULL,
  KEY k_item (item_id), KEY k_person (person_code), KEY k_conf (conf_at), UNIQUE KEY uk_token (form_token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS unf_seq (
  fy VARCHAR(9) NOT NULL PRIMARY KEY,
  last INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS unf_room (
  id INT AUTO_INCREMENT PRIMARY KEY,
  branch_id INT NOT NULL,
  block VARCHAR(40) NOT NULL DEFAULT '',
  name VARCHAR(40) NOT NULL,
  beds SMALLINT NOT NULL DEFAULT 1,
  members SMALLINT NOT NULL DEFAULT 0,              -- total staying incl. family (0 = only the beds listed)
  facilities VARCHAR(255) NOT NULL DEFAULT '',
  note VARCHAR(255) NOT NULL DEFAULT '',
  active TINYINT(1) NOT NULL DEFAULT 1,
  off_reason VARCHAR(255) NOT NULL DEFAULT '',
  created_by INT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_room (branch_id, block, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS unf_stay (
  id INT AUTO_INCREMENT PRIMARY KEY,
  room_id INT NOT NULL,
  person_kind VARCHAR(6) NOT NULL,                  -- emp, worker, family
  person_code VARCHAR(32) NOT NULL DEFAULT '',
  person_name VARCHAR(120) NOT NULL,
  since DATE NOT NULL,
  till DATE NULL,
  inst_by VARCHAR(120) NOT NULL DEFAULT '',
  end_note VARCHAR(255) NOT NULL DEFAULT '',
  end_by INT NULL,
  by_user INT NOT NULL, at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  conf_by INT NULL, conf_at DATETIME NULL,
  KEY k_room (room_id, till), KEY k_person (person_code, till)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS stn_req (
  id INT AUTO_INCREMENT PRIMARY KEY,
  req_no VARCHAR(30) NOT NULL DEFAULT '',
  user_id INT NOT NULL,
  emp_code VARCHAR(32) NOT NULL DEFAULT '',
  emp_name VARCHAR(120) NOT NULL DEFAULT '',
  branch_id INT NULL,
  dept VARCHAR(80) NOT NULL DEFAULT '',
  needed_by DATE NULL,
  purpose VARCHAR(255) NOT NULL DEFAULT '',
  status VARCHAR(10) NOT NULL DEFAULT 'pending',    -- pending, approved, rejected, issued, withdrawn
  decided_by INT NULL, decided_at DATETIME NULL, decide_note VARCHAR(255) NOT NULL DEFAULT '',
  issued_by INT NULL, issued_at DATETIME NULL, issue_note VARCHAR(255) NOT NULL DEFAULT '',
  form_token CHAR(32) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY k_user (user_id), KEY k_status (status), UNIQUE KEY uk_token (form_token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS stn_line (
  id INT AUTO_INCREMENT PRIMARY KEY,
  req_id INT NOT NULL,
  item VARCHAR(80) NOT NULL,
  unit VARCHAR(12) NOT NULL DEFAULT 'pcs',
  qty INT NOT NULL,
  issued_qty INT NULL,
  remarks VARCHAR(160) NOT NULL DEFAULT '',
  KEY k_req (req_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS stn_seq (
  fy VARCHAR(9) NOT NULL PRIMARY KEY,
  last INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
