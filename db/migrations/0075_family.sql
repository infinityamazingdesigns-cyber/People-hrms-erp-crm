-- Family & nominations: each save is a new version (the newest counts, earlier ones stay), linked by employee id so a
-- code change needs nothing. The person answers each version once or more: confirmed, or asks HR for a correction.
CREATE TABLE IF NOT EXISTS emp_family_ver (
  id INT AUTO_INCREMENT PRIMARY KEY,
  emp_id INT NOT NULL,
  data TEXT NOT NULL,                                 -- JSON {family:[…], nominees:[…]}
  family_n TINYINT NOT NULL DEFAULT 0,
  nominee_n TINYINT NOT NULL DEFAULT 0,
  created_by INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY k_emp (emp_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS emp_family_answer (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ver_id INT NOT NULL,
  answer VARCHAR(10) NOT NULL,                        -- ok | wrong
  note VARCHAR(500) NOT NULL DEFAULT '',
  by_user INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY k_ver (ver_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
