-- Recruitment: why an application ended (picked from the organisation's own list), why an offer was declined,
-- and structured reference checks. References are switched off with a reason, never deleted.
ALTER TABLE rc_application ADD COLUMN end_reason VARCHAR(80) NOT NULL DEFAULT '';
ALTER TABLE rc_offer ADD COLUMN decline_reason VARCHAR(80) NOT NULL DEFAULT '';
CREATE TABLE IF NOT EXISTS rc_reference (
  id INT AUTO_INCREMENT PRIMARY KEY,
  candidate_id INT NOT NULL,
  referee VARCHAR(120) NOT NULL,
  relation VARCHAR(12) NOT NULL DEFAULT 'other',      -- manager | peer | report | client | other
  company VARCHAR(120) NOT NULL DEFAULT '',
  contact VARCHAR(160) NOT NULL DEFAULT '',
  rehire VARCHAR(8) NOT NULL DEFAULT '',              -- yes | no | unsure
  verdict VARCHAR(4) NOT NULL DEFAULT '',             -- yes | res | no
  notes VARCHAR(2000) NOT NULL DEFAULT '',
  status VARCHAR(10) NOT NULL DEFAULT 'asked',        -- asked | done
  consent TINYINT(1) NOT NULL DEFAULT 0,
  taken_by INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  off_at DATETIME NULL, off_by INT NULL, off_reason VARCHAR(300) NOT NULL DEFAULT '',
  KEY k_cand (candidate_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
