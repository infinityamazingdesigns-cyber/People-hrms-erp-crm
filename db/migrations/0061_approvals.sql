-- Approval matrix: rules by transaction type, branch and amount band; requests with frozen steps; append-only step log;
-- delegations (a named login may act for a step role in a branch, time-boxed, with an optional limit); reminder /
-- escalation marks; weekly digest opt-in. Nothing is deleted: rules and delegations are switched off with a reason.
CREATE TABLE IF NOT EXISTS approval_matrix (
  id INT AUTO_INCREMENT PRIMARY KEY,
  txn_type VARCHAR(40) NOT NULL,
  branch_id INT NULL,
  amount_min BIGINT NOT NULL DEFAULT 0,
  amount_max BIGINT NULL,
  steps TEXT NOT NULL,
  active TINYINT NOT NULL DEFAULT 1,
  effective_from DATE NOT NULL,
  note VARCHAR(500) NOT NULL DEFAULT '',
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  off_by INT NULL, off_at DATETIME NULL, off_reason VARCHAR(500) NOT NULL DEFAULT '',
  KEY k_am (txn_type, active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS approval_request (
  id INT AUTO_INCREMENT PRIMARY KEY,
  txn_type VARCHAR(40) NOT NULL,
  ref_kind VARCHAR(40) NOT NULL,
  ref_id VARCHAR(60) NOT NULL,
  title VARCHAR(200) NOT NULL DEFAULT '',
  link VARCHAR(255) NOT NULL DEFAULT '',
  branch_id INT NULL,
  amount BIGINT NULL,
  maker_id INT NULL,
  rule_id INT NULL,
  steps TEXT NOT NULL,
  cur_step INT NOT NULL DEFAULT 0,
  round INT NOT NULL DEFAULT 1,
  status VARCHAR(12) NOT NULL DEFAULT 'open',
  opened_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  decided_at DATETIME NULL,
  UNIQUE KEY uq_ar_ref (ref_kind, ref_id),
  KEY k_ar_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS approval_step_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  request_id INT NOT NULL,
  round INT NOT NULL DEFAULT 1,
  step_no INT NOT NULL,
  action VARCHAR(12) NOT NULL,
  by_user INT NULL,
  at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  note VARCHAR(500) NOT NULL DEFAULT '',
  KEY k_asl_req (request_id),
  KEY k_asl_by (by_user)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS appr_delegation (
  id INT AUTO_INCREMENT PRIMARY KEY,
  grantee_id INT NOT NULL,
  role_code VARCHAR(20) NOT NULL,
  branch_id INT NULL,
  limit_amount BIGINT NULL,
  valid_from DATE NOT NULL,
  valid_till DATE NULL,
  reason VARCHAR(500) NOT NULL,
  granted_by INT NULL,
  granted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  revoked_by INT NULL, revoked_at DATETIME NULL, revoke_reason VARCHAR(500) NOT NULL DEFAULT '',
  KEY k_ad_grantee (grantee_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS appr_notice (
  request_id INT NOT NULL, kind VARCHAR(10) NOT NULL, band INT NOT NULL,
  at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (request_id, kind, band)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS appr_digest_optin (
  user_id INT NOT NULL PRIMARY KEY, on_flag TINYINT NOT NULL DEFAULT 1,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS appr_kv (
  k VARCHAR(40) NOT NULL PRIMARY KEY, v VARCHAR(200) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
