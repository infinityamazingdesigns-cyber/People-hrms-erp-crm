-- Certifications & expiry: licences, permits and certificates a person holds, with the date each one ends, the scan in
-- the database, and one reminder per step. Linked by employee id, so a code change needs nothing. Nothing is deleted.
CREATE TABLE IF NOT EXISTS emp_cert (
  id INT AUTO_INCREMENT PRIMARY KEY,
  emp_id INT NOT NULL,
  kind VARCHAR(80) NOT NULL,
  number VARCHAR(60) NOT NULL DEFAULT '',
  issued_by VARCHAR(120) NOT NULL DEFAULT '',
  issued_on DATE NULL,
  expires_on DATE NULL,                               -- NULL = does not end
  note VARCHAR(400) NOT NULL DEFAULT '',
  file_id INT NULL,
  off_at DATETIME NULL, off_by INT NULL, off_reason VARCHAR(300) NOT NULL DEFAULT '',
  created_by INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY k_emp (emp_id), KEY k_exp (expires_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS emp_cert_file (
  id INT AUTO_INCREMENT PRIMARY KEY,
  cert_id INT NOT NULL,
  mime VARCHAR(40) NOT NULL, size INT NOT NULL, data LONGBLOB NOT NULL,
  created_by INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY k_cert (cert_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS emp_cert_alert (
  cert_id INT NOT NULL, expires_on DATE NOT NULL, days SMALLINT NOT NULL,  -- 0 = ended
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (cert_id, expires_on, days)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS emp_cert_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  cert_id INT NOT NULL, action VARCHAR(12) NOT NULL, fields VARCHAR(300) NOT NULL DEFAULT '',
  by_user INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY k_cert (cert_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
